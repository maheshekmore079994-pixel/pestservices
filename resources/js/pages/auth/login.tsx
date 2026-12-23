import { Form, Head, router, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/lib/i18n';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

const languageLabels: Record<string, string> = {
    en: 'English',
    hi: 'हिंदी',
    mr: 'मराठी',
};

export default function Login({ status, canResetPassword }: Props) {
    const { t, locale } = useTranslation();
    const { supportedLocales } = usePage().props;

    return (
        <>
            <Head title={t('signIn')} />

            <PasskeyVerify />

            <div
                className="mb-5 flex flex-wrap items-center gap-2"
                role="group"
                aria-label={t('language')}
            >
                {Object.keys(supportedLocales).map((code) => (
                    <Button
                        key={code}
                        type="button"
                        size="sm"
                        variant={locale === code ? 'default' : 'outline'}
                        className="min-h-10 rounded-full px-4"
                        aria-pressed={locale === code}
                        onClick={() =>
                            router.patch(
                                '/locale',
                                { locale: code },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {languageLabels[code] ?? supportedLocales[code]}
                    </Button>
                ))}
            </div>

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {t('emailOrMobile')}
                                </Label>
                                <Input
                                    id="email"
                                    type="text"
                                    name="email"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="username"
                                    inputMode="email"
                                    className="min-h-12 text-base"
                                    placeholder="name@company.com / 98765 43210"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center">
                                    <Label htmlFor="password">
                                        {t('password')}
                                    </Label>
                                    {canResetPassword && (
                                        <TextLink
                                            href={request()}
                                            className="ml-auto text-sm"
                                            tabIndex={5}
                                        >
                                            {t('forgotPassword')}
                                        </TextLink>
                                    )}
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    tabIndex={2}
                                    autoComplete="current-password"
                                    placeholder={t('password')}
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="flex items-center space-x-3">
                                <Checkbox
                                    id="remember"
                                    name="remember"
                                    tabIndex={3}
                                    defaultChecked
                                />
                                <Label htmlFor="remember">
                                    {t('rememberMe')}
                                </Label>
                            </div>

                            <Button
                                type="submit"
                                className="mt-2 min-h-12 w-full text-base"
                                tabIndex={4}
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                {t('signIn')}
                            </Button>
                        </div>

                        <p className="text-center text-xs text-muted-foreground">
                            {t('loginHelp')}
                        </p>
                    </>
                )}
            </Form>

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Staff sign in',
    description: 'Nature Pest Services field and office app',
};
