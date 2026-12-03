<?php

namespace App\Http\Controllers;

use App\Models\Calculator;
use App\Models\User;
use App\Support\MonthlyRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PortalController extends Controller
{
    public function root(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        return $user->isAdmin() ? redirect()->route('admin.dashboard') : redirect()->to($user->accessUrl());
    }

    public function index(Request $request, string $slug): View|RedirectResponse
    {
        $user = $this->owner($request, $slug);
        $calculators = $this->visibleCalculators($user);

        if ($calculators->count() === 1) {
            return redirect()->route('portal.calculator', [$slug, $calculators->first()->key]);
        }

        return view('portal.index', [
            'pageTitle' => 'Your calculators',
            'calculators' => $calculators,
            'navCalculators' => $calculators,
            'slug' => $slug,
        ]);
    }

    public function show(Request $request, string $slug, Calculator $calculator): View
    {
        $user = $this->owner($request, $slug);
        abort_unless(Gate::forUser($user)->allows('view', $calculator), 404);

        return view('calculators.'.$calculator->key, [
            'pageTitle' => $calculator->title,
            'calculator' => $calculator,
            'config' => $calculator->config,
            'designation' => $user->designation_key,
            'navCalculators' => $this->visibleCalculators($user),
            'preview' => false,
            'records' => [
                'save_url' => route('portal.records.store', [$slug, $calculator->key]),
                'items' => MonthlyRecords::forPage($user, $calculator),
            ],
        ]);
    }

    /** Save (or update) the signed-in user's month. Figures are computed on the server. */
    public function storeRecord(Request $request, string $slug, Calculator $calculator): JsonResponse
    {
        $user = $this->owner($request, $slug);
        abort_unless(Gate::forUser($user)->allows('view', $calculator), 404);

        $record = MonthlyRecords::save($user, $calculator, $request->all());

        return response()->json([
            'message' => 'Saved for '.$record->label().' · '.$record->money('total'),
            'record' => MonthlyRecords::pageItem($record),
            'updated' => $record->save_count > 1,
        ]);
    }

    /** The slug in the URL must be the signed-in user's own; otherwise the page does not exist. */
    private function owner(Request $request, string $slug): User
    {
        $user = $request->user();
        abort_unless(hash_equals($user->access_slug, $slug), 404);

        return $user;
    }

    private function visibleCalculators(User $user): Collection
    {
        $query = $user->isAdmin() ? Calculator::query() : $user->calculators()->where('is_active', true);

        return $query->orderBy('id')->get();
    }
}
