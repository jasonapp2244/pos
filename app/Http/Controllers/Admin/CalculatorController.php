<?php

namespace App\Http\Controllers\Admin;

use App\Calculators\ConfigValidator;
use App\Calculators\Definitions;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Calculator;
use App\Models\CalculatorVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CalculatorController extends Controller
{
    public function index(): View
    {
        return view('admin.calculators.index', [
            'calculators' => Calculator::withCount('users')->with('editor')->orderBy('id')->get(),
        ]);
    }

    public function edit(Calculator $calculator): View
    {
        return view('admin.calculators.edit', [
            'calculator' => $calculator,
            'schema' => Definitions::schema($calculator->key),
            'defaults' => Definitions::defaults($calculator->key),
            'config' => $calculator->config,
            'versions' => $calculator->versions()->with('author')->limit(30)->get(),
        ]);
    }

    public function update(Request $request, Calculator $calculator): RedirectResponse
    {
        $data = ConfigValidator::validate($calculator->key, $request->only(['title', 'is_active', 'config']));

        $changed = $this->changedKeys($calculator, $data);
        $this->apply($calculator, $data, $request);
        $calculator->snapshot($request->user(), 'Saved');
        AuditLog::record('calculator.updated', $calculator->key, ['changed' => $changed]);

        return redirect()->route('admin.calculators.edit', $calculator)
            ->with('status', $changed ? 'Saved. Users see the new rules on their next page load.' : 'Saved (no changes).');
    }

    /** Render the calculator with unsaved form values, without saving anything. */
    public function preview(Request $request, Calculator $calculator): View
    {
        $data = ConfigValidator::validate($calculator->key, $request->only(['title', 'is_active', 'config']));
        $preview = $calculator->replicate();
        $preview->key = $calculator->key;
        $preview->title = $data['title'];

        return view('calculators.'.$calculator->key, [
            'pageTitle' => 'Preview · '.$data['title'],
            'calculator' => $preview,
            'config' => $data['config'],
            'designation' => $request->user()->designation_key,
            'preview' => true,
        ]);
    }

    /** Admin view of the live calculator (works even when it is switched off for users). */
    public function show(Request $request, Calculator $calculator): View
    {
        return view('calculators.'.$calculator->key, [
            'pageTitle' => $calculator->title,
            'calculator' => $calculator,
            'config' => $calculator->config,
            'designation' => $request->user()->designation_key,
            'preview' => false,
        ]);
    }

    public function restore(Request $request, Calculator $calculator, CalculatorVersion $version): RedirectResponse
    {
        abort_unless($version->calculator_id === $calculator->id, 404);

        $this->apply($calculator, ['title' => $version->title, 'is_active' => $version->is_active, 'config' => $version->config], $request);
        $calculator->snapshot($request->user(), "Restored version #{$version->id}");
        AuditLog::record('calculator.restored', $calculator->key, ['version' => $version->id]);

        return redirect()->route('admin.calculators.edit', $calculator)->with('status', "Version #{$version->id} restored.");
    }

    public function reset(Request $request, Calculator $calculator): RedirectResponse
    {
        $this->apply($calculator, [
            'title' => Definitions::titles()[$calculator->key],
            'is_active' => $calculator->is_active,
            'config' => Definitions::defaults($calculator->key),
        ], $request);
        $calculator->snapshot($request->user(), 'Reset to original values');
        AuditLog::record('calculator.reset', $calculator->key);

        return redirect()->route('admin.calculators.edit', $calculator)->with('status', 'All values reset to the original calculator. The previous state is kept in the history.');
    }

    private function apply(Calculator $calculator, array $data, Request $request): void
    {
        $calculator->title = $data['title'];
        $calculator->is_active = $data['is_active'];
        $calculator->config = $data['config'];
        $calculator->updated_by = $request->user()->id;
        $calculator->save();
    }

    /** Top-level config keys (and text keys) that differ, for the audit log. */
    private function changedKeys(Calculator $calculator, array $data): array
    {
        $old = $calculator->config;
        $new = $data['config'];
        $changed = [];
        foreach ($new as $k => $v) {
            if ($k === 'texts') {
                foreach ($v as $tk => $tv) {
                    if (($old['texts'][$tk] ?? null) !== $tv) {
                        $changed[] = "texts.$tk";
                    }
                }
            } elseif (($old[$k] ?? null) != $v) {
                $changed[] = $k;
            }
        }
        if ($calculator->title !== $data['title']) {
            $changed[] = 'title';
        }
        if ($calculator->is_active !== $data['is_active']) {
            $changed[] = 'is_active';
        }

        return $changed;
    }
}
