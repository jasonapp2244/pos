<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\DemoAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DemoController extends Controller
{
    /** Remove every demo account in one step. Only a real (non-demo) admin can do this. */
    public function destroy(Request $request): RedirectResponse
    {
        abort_if($request->user()->is_demo, 403, 'Demo accounts cannot remove themselves.');

        try {
            $result = DemoAccounts::remove($request->boolean('reset_data'), $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['demo' => $e->getMessage()]);
        }

        return redirect()->route('admin.dashboard')->with('status', "Removed {$result['users']} demo account(s)."
            .($result['calculators'] ? ' Calculators and branding are back to the original values.' : ''));
    }
}
