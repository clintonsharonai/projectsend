<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Social\SocialAccount;
use App\Modules\Identity\Social\SocialProvider;
use App\Modules\Identity\Social\SocialSettings;
use App\Modules\Platform\Settings\Setting;
use App\Modules\Platform\Settings\Settings;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

/*
 * SharonAI fork: config/sharonai.php `login.provider_first`. The sign-in page
 * leads with the staff provider only while staff are actually held to a
 * working provider; otherwise it is the stock page, so the break-glass route
 * (`projectsend:staff-passwords-on`) always has a password form. Server-side
 * sign-in rules are upstream's and are not changed by the switch.
 */

beforeEach(function () {
    // An installation with no users answers every page with first-run setup.
    User::factory()->create();

    config([
        'sharonai.login.provider_first' => true,
        'sharonai.login.provider_label' => 'Sign in with SharonAI',
    ]);

    SocialSettings::for(SocialProvider::Microsoft)->forceFill([
        'provider' => SocialProvider::Microsoft->value,
        'enabled' => true,
        'client_id' => 'client-id',
        'client_secret' => 'client-secret',
        'tenant_id' => 'tenant-abc',
    ])->save();
});

function requireStaffProvider(?SocialProvider $provider): void
{
    app(Settings::class)->set(Setting::StaffSignInProvider, $provider->value ?? '');
}

test('with staff held to Microsoft, the page leads with the labelled provider button', function () {
    requireStaffProvider(SocialProvider::Microsoft);

    $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('auth/login')
        ->where('providerFirst.provider', 'microsoft')
        ->where('providerFirst.label', 'Sign in with SharonAI'));
});

test('an empty label falls back to the stock provider wording', function () {
    config(['sharonai.login.provider_label' => null]);
    requireStaffProvider(SocialProvider::Microsoft);

    $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('providerFirst.provider', 'microsoft')
        ->where('providerFirst.label', null));
});

test('without the staff requirement the page is the stock one', function () {
    requireStaffProvider(null);

    $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->where('providerFirst', null));
});

test('a broken provider brings the stock page back, so passwords have a form', function () {
    requireStaffProvider(SocialProvider::Microsoft);
    SocialSettings::for(SocialProvider::Microsoft)->forceFill(['client_secret' => null])->save();

    $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->where('providerFirst', null));
});

test('the break-glass command brings the stock page back', function () {
    requireStaffProvider(SocialProvider::Microsoft);

    $this->artisan('projectsend:staff-passwords-on')->assertSuccessful();

    $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->where('providerFirst', null));
});

test('with the switch off the page is the stock one even while staff are held to a provider', function () {
    config(['sharonai.login.provider_first' => false]);
    requireStaffProvider(SocialProvider::Microsoft);

    $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->where('providerFirst', null));
});

test('clients still sign in with a password while the page leads with the provider', function () {
    requireStaffProvider(SocialProvider::Microsoft);
    $client = User::factory()->client()->create(['email' => 'client@example.test', 'password' => Hash::make('client-password')]);

    $this->post('/login', ['email' => 'client@example.test', 'password' => 'client-password']);

    expect(auth()->id())->toBe($client->id);
});

test('staff passwords are still refused while the page leads with the provider', function () {
    requireStaffProvider(SocialProvider::Microsoft);
    $staff = User::factory()->create(['email' => 'staff@example.test', 'password' => Hash::make('staff-password')]);
    SocialAccount::query()->create([
        'user_id' => $staff->id,
        'provider' => SocialProvider::Microsoft->value,
        'provider_user_id' => 'staff-subject',
        'email' => $staff->email,
    ]);

    $this->post('/login', ['email' => 'staff@example.test', 'password' => 'staff-password'])->assertSessionHasErrors('email');

    expect(auth()->check())->toBeFalse();
});
