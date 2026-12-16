<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Modules\Identity\Ldap\LdapSettings;
use App\Modules\Identity\StaffSignInPolicy;
use App\Modules\Identity\StartPages;
use App\Modules\Platform\Settings\Setting;
use App\Modules\Platform\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'canRegister' => app(Settings::class)->get(Setting::ClientsCanRegister) === true,
            'status' => $request->session()->get('status'),
            'usernameSignIn' => LdapSettings::current()->allowsUsernameSignIn(),
            // Said to everybody, because the password form refuses staff
            // without saying why (StaffSignInPolicy): this is where they
            // learn which button is theirs.
            'staffSignInProvider' => app(StaffSignInPolicy::class)->provider()?->label(),
            // SharonAI fork: see config/sharonai.php.
            'providerFirst' => $this->providerFirst(),
        ]);
    }

    /**
     * The provider to lead with, or null for the stock layout: only while
     * the fork's switch is on and staff are actually held to a working
     * provider, so a broken provider or the break-glass command brings the
     * password form straight back.
     *
     * @return array{provider: string, label: string|null}|null
     */
    private function providerFirst(): ?array
    {
        $provider = app(StaffSignInPolicy::class)->provider();

        if ($provider === null || config('sharonai.login.provider_first') !== true) {
            return null;
        }

        $label = config('sharonai.login.provider_label');

        return [
            'provider' => $provider->value,
            'label' => is_string($label) ? $label : null,
        ];
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request, StartPages $startPages): RedirectResponse
    {
        if ($request->authenticate()) {
            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();

        $user = $request->user();
        assert($user !== null);

        return redirect()->intended($startPages->pathFor($user));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
