import { Head, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useRef, useState } from 'react';

import AppLogoIcon from '@/components/app-logo-icon';
import BrandLogo from '@/components/brand-logo';
import { CaptchaWidget, type CaptchaHandle } from '@/components/captcha-widget';
import InputError from '@/components/input-error';
import { SocialLoginButtons } from '@/components/social-login-buttons';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import AuthLayout from '@/layouts/auth-layout';
import { type SharedData } from '@/types';

interface LoginForm {
    [key: string]: string | boolean;
    email: string;
    password: string;
    remember: boolean;
}

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
    canRegister: boolean;
    /** A directory username attribute is configured, so the field also takes a username. */
    usernameSignIn: boolean;
    /** Staff must use this provider; their password is refused. Null when passwords work for everybody. */
    staffSignInProvider: string | null;
    /**
     * SharonAI fork (config/sharonai.php): lead with the staff provider's
     * button and fold the password form behind "Client sign-in". Null for
     * the stock layout, which is also what a broken provider or the
     * break-glass command produces.
     */
    providerFirst: { provider: string; label: string | null } | null;
}

export default function Login({ status, canResetPassword, canRegister, usernameSignIn, staffSignInProvider, providerFirst }: LoginProps) {
    const { t } = useTranslation();
    const { flash, branding, errors: pageErrors } = usePage<SharedData & { errors?: Record<string, string> }>().props;
    // Open from the start when the page is answering a password attempt
    // (validation errors) or a reset (status), so a client is not sent back
    // to a folded form after typing something wrong.
    const [showPasswordForm, setShowPasswordForm] = useState(
        () => providerFirst === null || Object.keys(pageErrors ?? {}).length > 0 || Boolean(status),
    );
    const captcha = useRef<CaptchaHandle>(null);
    const captchaToken = useRef<string | null>(null);

    const { data, setData, post, processing, errors, reset, transform } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    // transform(), not setData() in the handler: setData is asynchronous,
    // so a token written there would not be in the payload this submit
    // sends. This runs against the data on its way out.
    transform((current) => ({ ...current, captcha_token: captchaToken.current ?? '' }));

    const submit: FormEventHandler = async (e) => {
        e.preventDefault();

        captchaToken.current = (await captcha.current?.execute()) ?? null;

        post(route('login'), {
            onFinish: () => reset('password'),
            // The token is spent whether or not the password was right, so
            // a wrong password must not leave a dead one in the form.
            onError: () => captcha.current?.reset(),
        });
    };

    return (
        <AuthLayout
            title={t('Log in to your account')}
            description={
                providerFirst !== null
                    ? t('Staff, use the button below.')
                    : usernameSignIn
                      ? t('Enter your email or username and password below to log in')
                      : t('Enter your email and password below to log in')
            }
        >
            <Head title={t('Log in')} />

            {/* The app-wide Toaster lives in the authenticated layout, so a
                flash that redirects here would otherwise be silent — and the
                messages that land here are refusals from a provider sign-in
                that tell somebody what to do next. They stay on screen. */}
            {flash?.error && (
                <Alert variant="destructive" className="mb-6">
                    <AlertDescription>{flash.error}</AlertDescription>
                </Alert>
            )}

            {providerFirst !== null && (
                <div className="mb-6 flex flex-col gap-4">
                    <Button variant="outline" size="lg" asChild className="w-full">
                        <a href={route('social.redirect', { provider: providerFirst.provider })}>
                            {branding?.logo_url ? (
                                <BrandLogo src={branding.logo_url} darkSrc={branding.logo_dark_url} alt="" className="size-5 object-contain" />
                            ) : (
                                <AppLogoIcon className="size-5" />
                            )}
                            {providerFirst.label ?? t('Continue with :provider', { provider: staffSignInProvider ?? '' })}
                        </a>
                    </Button>

                    {showPasswordForm ? (
                        <div className="relative">
                            <div className="absolute inset-0 flex items-center">
                                <span className="border-border w-full border-t" />
                            </div>
                            <div className="relative flex justify-center text-xs uppercase">
                                <span className="bg-background text-muted-foreground px-2">{t('Client sign-in')}</span>
                            </div>
                        </div>
                    ) : (
                        <button
                            type="button"
                            className="text-muted-foreground hover:text-foreground text-center text-sm underline-offset-4 hover:underline"
                            onClick={() => setShowPasswordForm(true)}
                        >
                            {t('Client sign-in')}
                        </button>
                    )}
                </div>
            )}

            {showPasswordForm && (
                <form className="flex flex-col gap-6" onSubmit={submit}>
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="email">{usernameSignIn ? t('Email or username') : t('Email address')}</Label>
                            <Input
                                id="email"
                                type={usernameSignIn ? 'text' : 'email'}
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete={usernameSignIn ? 'username' : 'email'}
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                placeholder="email@example.com"
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="grid gap-2">
                            <div className="flex items-center">
                                <Label htmlFor="password">{t('Password')}</Label>
                                {canResetPassword && (
                                    <TextLink href={route('password.request')} className="ml-auto text-sm" tabIndex={5}>
                                        {t('Forgot password?')}
                                    </TextLink>
                                )}
                            </div>
                            <Input
                                id="password"
                                type="password"
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                placeholder={t('Password')}
                            />
                            <InputError message={errors.password} />
                        </div>

                        <div className="flex items-center space-x-3">
                            <Checkbox id="remember" name="remember" tabIndex={3} />
                            <Label htmlFor="remember">{t('Remember me')}</Label>
                        </div>

                        <div>
                            <CaptchaWidget ref={captcha} action="login" />
                            <InputError message={errors.captcha_token} />
                        </div>

                        {/* Never disabled while the token is missing: a blocked
                        provider script would otherwise leave a dead button
                        and no explanation of why. */}
                        <Button type="submit" className="mt-4 w-full" tabIndex={4} disabled={processing}>
                            {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            {t('Log in')}
                        </Button>
                    </div>

                    {providerFirst === null && <SocialLoginButtons />}

                    {providerFirst === null && staffSignInProvider && (
                        <p className="text-muted-foreground text-center text-sm">
                            {t('Staff sign in with :provider.', { provider: staffSignInProvider })}
                        </p>
                    )}

                    {canRegister && (
                        <div className="text-muted-foreground text-center text-sm">
                            {t("Don't have an account?")} <TextLink href={route('register')}>{t('Register')}</TextLink>
                        </div>
                    )}
                </form>
            )}

            {status && <div className="mb-4 text-center text-sm font-medium text-green-600">{status}</div>}
        </AuthLayout>
    );
}
