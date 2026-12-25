import { Head } from '@inertiajs/react';
import {
    Check,
    Copy,
    Download,
    MonitorSmartphone,
    Share2,
    ShieldCheck,
    Smartphone,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useTranslation } from '@/lib/i18n';
import { useInstallPrompt } from '@/lib/install-prompt';

type Props = {
    siteUrl: string;
    secure: boolean;
    android: {
        apkUrl: string | null;
        packageName: string;
        verified: boolean;
    };
};

export default function GetApp({ siteUrl, secure, android }: Props) {
    const { t } = useTranslation();
    const { canPrompt, installed, platform, install } = useInstallPrompt();
    const [copied, setCopied] = useState(false);
    const [outcome, setOutcome] = useState<string | null>(null);

    const copyLink = async () => {
        try {
            await navigator.clipboard.writeText(siteUrl);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            window.prompt(t('copyLink'), siteUrl);
        }
    };

    const share = async () => {
        if (navigator.share) {
            try {
                await navigator.share({
                    title: 'Nature Pest Services',
                    text: t('shareText'),
                    url: siteUrl,
                });
                return;
            } catch {
                // Cancelled; fall through to WhatsApp.
            }
        }
        window.open(
            `https://wa.me/?text=${encodeURIComponent(`${t('shareText')} ${siteUrl}`)}`,
            '_blank',
            'noopener',
        );
    };

    const steps: Record<typeof platform, string[]> = {
        android: [t('stepAndroid1'), t('stepAndroid2'), t('stepAndroid3')],
        ios: [t('stepIos1'), t('stepIos2'), t('stepIos3')],
        desktop: [t('stepDesktop1'), t('stepDesktop2')],
    };

    return (
        <div className="page-shell space-y-6 py-6">
            <Head title={t('getApp')} />

            <section className="grain relative overflow-hidden rounded-3xl hero-mesh p-6 text-white md:p-8">
                <div className="relative flex flex-col gap-6 md:flex-row md:items-center">
                    <img
                        src="/brand/natu-mascot.png"
                        alt=""
                        className="premium-float size-24 shrink-0 object-contain drop-shadow-lg md:size-32"
                    />
                    <div className="min-w-0 flex-1">
                        <p className="eyebrow text-emerald-100">
                            {t('getApp')}
                        </p>
                        <h1 className="mt-1 font-display text-3xl tracking-tight md:text-4xl">
                            {t('getAppTitle')}
                        </h1>
                        <p className="mt-2 max-w-xl text-emerald-50/90">
                            {t('getAppIntro')}
                        </p>
                        <div className="mt-5 flex flex-wrap gap-3">
                            {installed ? (
                                <span className="inline-flex min-h-11 items-center gap-2 rounded-full bg-white/15 px-4 text-sm font-semibold">
                                    <Check className="size-4" />{' '}
                                    {t('alreadyInstalled')}
                                </span>
                            ) : canPrompt ? (
                                <Button
                                    size="lg"
                                    className="bg-white text-emerald-900 hover:bg-emerald-50"
                                    onClick={async () =>
                                        setOutcome(await install())
                                    }
                                >
                                    <Download /> {t('installNow')}
                                </Button>
                            ) : null}
                            <Button
                                size="lg"
                                variant="outline"
                                className="border-white/40 bg-transparent text-white hover:bg-white/10 hover:text-white"
                                onClick={share}
                            >
                                <Share2 /> {t('sendLink')}
                            </Button>
                        </div>
                        {outcome === 'dismissed' && (
                            <p className="mt-2 text-sm text-emerald-100">
                                {t('installDismissed')}
                            </p>
                        )}
                        {!secure && (
                            <p className="mt-3 rounded-xl bg-amber-500/20 px-3 py-2 text-sm text-amber-50">
                                {t('needsHttps')}
                            </p>
                        )}
                    </div>
                </div>
            </section>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card className="panel-enter">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Smartphone className="size-5 text-emerald-700" />
                            {platform === 'ios'
                                ? t('installIphone')
                                : platform === 'android'
                                  ? t('installAndroid')
                                  : t('installDesktop')}
                        </CardTitle>
                        <CardDescription>
                            {platform === 'desktop'
                                ? t('installDesktopHint')
                                : t('installHint')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ol className="space-y-3">
                            {steps[platform].map((step, index) => (
                                <li key={index} className="flex gap-3">
                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-emerald-700 text-sm font-semibold text-white">
                                        {index + 1}
                                    </span>
                                    <span className="pt-0.5 text-[15px] leading-relaxed">
                                        {step}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </CardContent>
                </Card>

                <Card className="panel-enter">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <MonitorSmartphone className="size-5 text-emerald-700" />
                            {t('androidPackage')}
                        </CardTitle>
                        <CardDescription>
                            {android.apkUrl
                                ? t('androidPackageHint')
                                : t('androidPackageSoon')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {android.apkUrl ? (
                            <>
                                <Button
                                    asChild
                                    size="lg"
                                    className="w-full sm:w-auto"
                                >
                                    <a href={android.apkUrl} rel="noreferrer">
                                        <Download /> {t('downloadApk')}
                                    </a>
                                </Button>
                                <ol className="space-y-2 text-sm text-muted-foreground">
                                    <li>1. {t('apkStep1')}</li>
                                    <li>2. {t('apkStep2')}</li>
                                    <li>3. {t('apkStep3')}</li>
                                </ol>
                                {android.verified && (
                                    <p className="flex items-center gap-2 text-sm text-emerald-800">
                                        <ShieldCheck className="size-4" />{' '}
                                        {t('apkVerified')}
                                    </p>
                                )}
                            </>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {t('androidPackageSame')}
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="text-base">{t('appLink')}</CardTitle>
                    <CardDescription>{t('appLinkHint')}</CardDescription>
                </CardHeader>
                <CardContent className="flex flex-wrap items-center gap-2">
                    <code className="min-w-0 flex-1 truncate rounded-lg border bg-muted/40 px-3 py-2 text-sm">
                        {siteUrl}
                    </code>
                    <Button variant="outline" onClick={copyLink}>
                        <Copy /> {copied ? t('copied') : t('copyLink')}
                    </Button>
                </CardContent>
            </Card>
        </div>
    );
}

GetApp.layout = {
    breadcrumbs: [{ title: 'Get the app', href: '/get-app' }],
};
