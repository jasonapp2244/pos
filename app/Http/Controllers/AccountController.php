<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function edit(): View
    {
        return view('account.password');
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);

        $user = $request->user();
        $user->password = $request->string('password')->toString();
        $user->save();

        // Sign out every other browser that was using the old password.
        Auth::logoutOtherDevices($request->string('password')->toString());
        AuditLog::record('account.password_changed', $user->email);

        return back()->with('status', 'Your password has been changed.');
    }
}
