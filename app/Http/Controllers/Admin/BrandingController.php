<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BrandingController extends Controller
{
    public function edit(): View
    {
        return view('admin.branding', ['branding' => Setting::branding()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $hex = ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $data = $request->validate([
            'brand_name' => ['required', 'string', 'max:60'],
            'light_teal' => $hex,
            'light_gold' => $hex,
            'dark_teal' => $hex,
            'dark_gold' => $hex,
        ]);

        Setting::putBranding($data);
        AuditLog::record('branding.updated', null, $data);

        return back()->with('status', 'Branding saved.');
    }
}
