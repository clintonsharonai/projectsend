<?php

declare(strict_types=1);

/*
 * Settings that exist only in the SharonAI fork. Kept in one file, read from
 * the environment, so upstream merges never touch them.
 */

return [
    'login' => [
        // While staff must sign in through a provider (Settings → Social
        // login → Staff sign-in) and that provider works, the sign-in page
        // leads with that provider's button and folds the email/password
        // form behind a "Client sign-in" link. Nothing changes on the
        // server: staff passwords are already refused by StaffSignInPolicy,
        // clients keep theirs. When the requirement is off or the provider
        // breaks (or `projectsend:staff-passwords-on` runs), the page goes
        // back to the stock layout, so the break-glass route still has a form.
        'provider_first' => (bool) env('SHARONAI_LOGIN_PROVIDER_FIRST', false),

        // The text on that button, e.g. "Sign in with SharonAI". Empty keeps
        // the stock "Continue with <provider>".
        'provider_label' => env('SHARONAI_LOGIN_PROVIDER_LABEL') ?: null,
    ],
];
