<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Calculator;
use App\Models\MonthlyRecord;
use App\Models\Setting;
use App\Models\User;
use App\Support\MonthlyRecords;
use App\Support\RecordExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Saved months of every user: list with filters, detail, delete, Excel and PDF export. */
class RecordController extends Controller
{
    /** PDF tables get slow and unreadable beyond this; Excel has no limit. */
    private const PDF_ROW_LIMIT = 1500;

    public function index(Request $request): View
    {
        $f = $this->filters($request);
        $base = MonthlyRecord::query()->filter($f);

        $records = (clone $base)->with(['calculator', 'user'])
            ->orderByDesc('month')->orderBy('user_name')->orderBy('calculator_id')
            ->paginate(50)->withQueryString();

        $totals = (clone $base)->selectRaw('count(*) as records, count(distinct user_email) as people, coalesce(sum(total),0) as total')->first();
        $top = (clone $base)->selectRaw('user_name, sum(total) as total')->groupBy('user_name')->orderByDesc('total')->first();

        return view('admin.records.index', [
            'records' => $records,
            'filters' => $f,
            'period' => $this->periodLabel($f),
            'chips' => $this->chips($f),
            'totals' => $totals,
            'top' => $top,
            'missing' => $this->missing($f),
            'calculators' => Calculator::orderBy('id')->get(),
            'people' => User::orderBy('name')->get(['id', 'name', 'email']),
            'currency' => (string) (Calculator::first()?->config['currency'] ?? 'PKR'),
        ]);
    }

    public function show(MonthlyRecord $record): View
    {
        $record->load(['calculator', 'user', 'version']);

        return view('admin.records.show', ['record' => $record]);
    }

    public function pdf(MonthlyRecord $record): Response
    {
        $record->load(['calculator', 'version']);

        return Pdf::loadView('admin.records.pdf-record', ['record' => $record, 'brand' => Setting::branding()])
            ->setPaper('a4')
            ->download(RecordExport::filename($record->user_name.' '.$record->month.' '.$record->calculator->key, 'pdf'));
    }

    public function destroy(MonthlyRecord $record): RedirectResponse
    {
        $record->load('calculator');
        $record->delete();
        AuditLog::record('record.deleted', $record->user_email, [
            'calculator' => $record->calculator?->title,
            'month' => $record->label(),
            'total' => $record->money('total'),
        ]);

        return redirect()->route('admin.records.index', ['from' => $record->month, 'to' => $record->month])
            ->with('status', 'Deleted '.$record->user_name.'’s '.$record->label().'.');
    }

    public function export(Request $request, string $format): Response
    {
        $f = $this->filters($request);
        $query = MonthlyRecord::query()->filter($f)->with('calculator')
            ->orderByDesc('month')->orderBy('user_name')->orderBy('calculator_id');
        $name = 'pos-records '.$this->periodLabel($f);

        AuditLog::record('records.exported', strtoupper($format), ['period' => $this->periodLabel($f), 'rows' => (clone $query)->count()]);

        if ($format === 'xlsx') {
            $path = RecordExport::xlsx($query->get(), $this->periodLabel($f), $this->missing($f), $request->user());

            return response()->download($path, RecordExport::filename($name, 'xlsx'))->deleteFileAfterSend();
        }

        $rows = (clone $query)->limit(self::PDF_ROW_LIMIT + 1)->get();
        $truncated = $rows->count() > self::PDF_ROW_LIMIT;

        return Pdf::loadView('admin.records.pdf-list', [
            'records' => $rows->take(self::PDF_ROW_LIMIT),
            'truncated' => $truncated,
            'limit' => self::PDF_ROW_LIMIT,
            'period' => $this->periodLabel($f),
            'filters' => $f,
            'calculator' => $f['calculator'] ? Calculator::where('key', $f['calculator'])->value('title') : null,
            'person' => $f['user'] ? User::whereKey($f['user'])->value('name') : null,
            'summary' => RecordExport::byPerson($query->get()),
            'missing' => $this->missing($f),
            'brand' => Setting::branding(),
            'by' => $request->user(),
        ])->setPaper('a4', 'landscape')->download(RecordExport::filename($name, 'pdf'));
    }

    /**
     * Month range from the query string. No parameters at all → the previous month,
     * which is what admins check most. "all=1" → every month.
     */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m'],
            'to' => ['nullable', 'date_format:Y-m'],
            'all' => ['nullable', 'boolean'],
            'calculator' => ['nullable', 'in:'.implode(',', Calculator::KEYS)],
            'user' => ['nullable', 'integer'],
            'growth' => ['nullable', 'in:up,stay,down'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $from = $v['from'] ?? null;
        $to = $v['to'] ?? null;
        if (! empty($v['all'])) {
            $from = $to = null;
        } elseif (! $from && ! $to) {
            $from = $to = MonthlyRecords::previousMonth();
        }
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from,
            'to' => $to,
            'all' => ! $from && ! $to,
            'calculator' => $v['calculator'] ?? null,
            'user' => isset($v['user']) ? (int) $v['user'] : null,
            'growth' => $v['growth'] ?? null,
            'q' => isset($v['q']) ? trim($v['q']) : null,
        ];
    }

    private function periodLabel(array $f): string
    {
        if ($f['all']) {
            return 'All months';
        }
        if ($f['from'] === $f['to'] || ! $f['to']) {
            return MonthlyRecord::monthLabel($f['from'] ?? $f['to']).($f['to'] ? '' : ' onwards');
        }
        if (! $f['from']) {
            return 'Up to '.MonthlyRecord::monthLabel($f['to']);
        }

        return MonthlyRecord::monthLabel($f['from']).' – '.MonthlyRecord::monthLabel($f['to']);
    }

    /** Quick period links shown above the table. */
    private function chips(array $f): array
    {
        $now = CarbonImmutable::now()->startOfMonth();
        $ym = fn (CarbonImmutable $d) => $d->format('Y-m');
        $keep = array_filter(['calculator' => $f['calculator'], 'user' => $f['user'], 'growth' => $f['growth'], 'q' => $f['q']]);
        $list = [
            'Last month' => ['from' => $ym($now->subMonth()), 'to' => $ym($now->subMonth())],
            'This month' => ['from' => $ym($now), 'to' => $ym($now)],
            'Last 3 months' => ['from' => $ym($now->subMonths(3)), 'to' => $ym($now->subMonth())],
            'This year' => ['from' => $now->format('Y').'-01', 'to' => $ym($now)],
            'All months' => ['all' => 1],
        ];

        return collect($list)->map(fn ($range, $label) => [
            'label' => $label,
            'url' => route('admin.records.index', $range + $keep),
            'active' => isset($range['all']) ? $f['all'] : (! $f['all'] && $f['from'] === $range['from'] && $f['to'] === $range['to']),
        ])->values()->all();
    }

    /**
     * Active (non-admin) users who can use a calculator in the filter but saved nothing
     * for that month. Only meaningful for a single month.
     *
     * @return Collection<int,array{user:User,calculators:string}>
     */
    private function missing(array $f): Collection
    {
        if ($f['all'] || $f['from'] !== $f['to'] || ! $f['from'] || $f['growth']) {
            return collect();
        }

        $calcs = Calculator::where('is_active', true)
            ->when($f['calculator'], fn ($q, $v) => $q->where('key', $v))
            ->get();

        $saved = MonthlyRecord::where('month', $f['from'])
            ->whereIn('calculator_id', $calcs->pluck('id'))
            ->whereNotNull('user_id')
            ->get(['user_id', 'calculator_id'])
            ->map(fn ($r) => $r->user_id.'-'.$r->calculator_id)
            ->flip();

        return User::where('role', User::ROLE_USER)->where('is_active', true)
            ->when($f['user'], fn ($q, $v) => $q->whereKey($v))
            ->when($f['q'], fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%$v%")->orWhere('email', 'like', "%$v%")))
            ->with(['calculators' => fn ($q) => $q->whereIn('calculators.id', $calcs->pluck('id'))])
            ->orderBy('name')
            ->get()
            ->map(function (User $u) use ($saved) {
                $notSaved = $u->calculators->reject(fn ($c) => $saved->has($u->id.'-'.$c->id));

                return $notSaved->isEmpty() ? null : [
                    'user' => $u,
                    'calculators' => $notSaved->pluck('title')->map(fn ($t) => str_replace(' Earnings Calculator', '', $t))->join(', '),
                ];
            })
            ->filter()
            ->values();
    }
}
