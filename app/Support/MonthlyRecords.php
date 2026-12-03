<?php

namespace App\Support;

use App\Calculators\Engine;
use App\Models\AuditLog;
use App\Models\Calculator;
use App\Models\MonthlyRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Saving a user's month. Only the raw inputs come from the browser; every figure is
 * computed here with the calculator's current config, so totals cannot be edited.
 */
class MonthlyRecords
{
    /** Validation rules for the inputs the calculator page posts. */
    public static function rules(string $key): array
    {
        $max = 'max:1000000000';
        $rules = [
            'month' => ['required', 'date_format:Y-m', 'after_or_equal:2020-01', 'before_or_equal:'.now()->addYear()->format('Y-m')],
            'designation' => ['nullable', 'string', 'max:60'],
            'past' => ['nullable', 'array', 'max:12'],
            'past.*' => ['nullable', 'numeric', 'min:0', $max],
            'rental' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'buyouts' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];

        if ($key === 'leadgen') {
            return $rules + [
                'apl' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
                'leases' => ['nullable', 'array', 'max:200'],
                'leases.*' => ['nullable', 'numeric', 'min:0', $max],
            ];
        }

        return $rules + [
            'deals' => ['nullable', 'array', 'max:200'],
            'deals.*.v' => ['nullable', 'numeric', 'min:0', $max],
            'deals.*.kept' => ['required_with:deals.*.v', 'boolean'],
            'rentalOwn' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'buyoutsOwn' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];
    }

    /** Create or update the user's record for that month. */
    public static function save(User $user, Calculator $calculator, array $raw): MonthlyRecord
    {
        $data = Validator::make($raw, self::rules($calculator->key), [
            'month.required' => 'Pick the month first.',
            'month.date_format' => 'Pick the month first.',
            'month.before_or_equal' => 'That month is too far ahead.',
            'month.after_or_equal' => 'That month is too far back.',
        ])->validate();

        $config = $calculator->config;
        $inputs = Engine::normalise($calculator->key, $config, $data);
        $results = Engine::compute($calculator->key, $config, $inputs);

        return DB::transaction(function () use ($user, $calculator, $inputs, $results) {
            $record = MonthlyRecord::where('user_id', $user->id)
                ->where('calculator_id', $calculator->id)
                ->where('month', $inputs['month'])
                ->lockForUpdate()
                ->first();
            $previous = $record?->total;

            $record ??= new MonthlyRecord(['user_id' => $user->id, 'calculator_id' => $calculator->id, 'month' => $inputs['month'], 'save_count' => 0]);
            $record->fill([
                'user_name' => $user->name,
                'user_email' => $user->email,
                'calculator_version_id' => $calculator->versions()->value('id'),
                'designation_key' => $inputs['designation'],
                'designation_name' => $results['designation_name'],
                'inputs' => $inputs,
                'results' => $results,
                'total' => $results['total'],
                'is_demo' => $user->is_demo,
            ]);
            $record->save_count += 1;
            $record->save();

            AuditLog::record('record.saved', $user->email, array_filter([
                'calculator' => $calculator->title,
                'month' => $record->label(),
                'total' => MonthlyRecord::format($record->total, $results['currency']),
                'previous_total' => $previous !== null ? MonthlyRecord::format($previous, $results['currency']) : null,
            ], fn ($v) => $v !== null), $user);

            return $record;
        });
    }

    /** The user's saved months for one calculator, newest first, for the page's "Saved months" list. */
    public static function forPage(User $user, Calculator $calculator): array
    {
        return MonthlyRecord::where('user_id', $user->id)
            ->where('calculator_id', $calculator->id)
            ->orderByDesc('month')
            ->limit(36)
            ->get()
            ->map(fn (MonthlyRecord $r) => self::pageItem($r))
            ->all();
    }

    public static function pageItem(MonthlyRecord $r): array
    {
        return [
            'month' => $r->month,
            'label' => $r->label(),
            'total' => $r->money('total'),
            'saved' => $r->updated_at?->format('d M Y, H:i'),
            'inputs' => $r->inputs,
        ];
    }

    /** Default admin period: the previous calendar month. */
    public static function previousMonth(): string
    {
        return CarbonImmutable::now()->startOfMonth()->subMonth()->format('Y-m');
    }
}
