<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A month a user saved from a calculator: raw inputs plus the figures the server
 * computed from them (App\Calculators\Engine). Only admins can delete records;
 * deleting the user keeps the record (user_id becomes NULL, name and email stay).
 */
class MonthlyRecord extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'inputs' => 'array',
            'results' => 'array',
            'total' => 'integer',
            'save_count' => 'integer',
            'is_demo' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function calculator(): BelongsTo
    {
        return $this->belongsTo(Calculator::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(CalculatorVersion::class, 'calculator_version_id');
    }

    /** "March 2027" for a "2027-03" month. */
    public static function monthLabel(?string $ym): string
    {
        return $ym && preg_match('/^\d{4}-\d{2}$/', $ym) ? CarbonImmutable::createFromFormat('!Y-m', $ym)->format('F Y') : '—';
    }

    public function label(): string
    {
        return self::monthLabel($this->month);
    }

    /** Whole-unit amount with the record's currency, e.g. "PKR 84,000". */
    public function money(string $field): string
    {
        return self::format((int) ($this->results[$field] ?? 0), $this->results['currency'] ?? 'PKR');
    }

    public static function format(int|float $amount, string $currency = 'PKR'): string
    {
        return $currency.' '.number_format((float) $amount);
    }

    public function volumeText(): string
    {
        $r = $this->results;

        return ($r['volume_unit'] ?? '') === 'USD' ? '$'.number_format((float) ($r['volume'] ?? 0), 2) : number_format((float) ($r['volume'] ?? 0)).' APL';
    }

    public function growthTone(): string
    {
        return ['up' => 'success', 'stay' => 'info', 'down' => 'danger'][$this->results['growth'] ?? ''] ?? 'dark';
    }

    public function wasEdited(): bool
    {
        return $this->save_count > 1;
    }

    /**
     * Admin list filters. Months are "YYYY-MM"; an empty range means every month.
     *
     * @param  array{from?:?string,to?:?string,calculator?:?string,user?:?int,growth?:?string,q?:?string}  $f
     */
    public function scopeFilter(Builder $query, array $f): Builder
    {
        return $query
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('month', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('month', '<=', $v))
            ->when($f['calculator'] ?? null, fn ($q, $v) => $q->whereHas('calculator', fn ($c) => $c->where('key', $v)))
            ->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['growth'] ?? null, fn ($q, $v) => $q->where('results->growth', $v))
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v).'%';
                $q->where(fn ($w) => $w->where('user_name', 'like', $like)->orWhere('user_email', 'like', $like));
            });
    }
}
