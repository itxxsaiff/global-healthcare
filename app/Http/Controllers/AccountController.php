<?php

namespace App\Http\Controllers;

use App\Services\Accounts\AccountRemover;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Account & security screen. Form posts go to Fortify's endpoints, except deleting the account. */
class AccountController extends Controller
{
    public function edit(Request $request, AccountRemover $remover): View
    {
        return view('account.edit', [
            'user' => $request->user(),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'deleteBlocker' => $remover->blocker($request->user()),
        ]);
    }

    /** "Delete my account": confirmed with the password. */
    public function destroy(Request $request, AccountRemover $remover): RedirectResponse
    {
        $request->validateWithBag('deleteAccount', [
            'password' => ['required', 'current_password'],
        ], [
            'password.current_password' => "That password isn't right.",
            'password.required' => 'Please enter your password to confirm.',
        ]);

        $user = $request->user();
        if ($reason = $remover->blocker($user)) {
            return back()->withErrors(['password' => $reason], 'deleteAccount');
        }

        Auth::guard('web')->logout();
        $remover->close($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Your account has been deleted. Thank you for trying Allbari.');
    }
}
