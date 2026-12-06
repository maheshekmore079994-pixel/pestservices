import { Head, router, usePage } from '@inertiajs/react';
import { Check, Languages } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

export default function LanguageSettings() {
    const { locale, supportedLocales } = usePage().props;

    const save = (nextLocale: string) => {
        router.patch(
            '/preferences/locale',
            { locale: nextLocale },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Language settings" />
            <h1 className="sr-only">Language settings</h1>
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Language"
                    description="Choose the interface language saved to your staff account. It follows you across supported devices."
                />
                <div className="grid gap-3">
                    {Object.entries(supportedLocales).map(([code, label]) => {
                        const active = locale === code;

                        return (
                            <Card
                                key={code}
                                className={
                                    active
                                        ? 'border-emerald-500 bg-emerald-50/60 py-0 dark:bg-emerald-950/30'
                                        : 'py-0 shadow-none'
                                }
                            >
                                <CardContent className="flex min-h-20 items-center gap-4 p-4">
                                    <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200">
                                        <Languages className="size-5" />
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <p className="font-medium">{label}</p>
                                        <p className="text-xs text-muted-foreground">
                                            {code.toUpperCase()} interface
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant={active ? 'default' : 'outline'}
                                        className={
                                            active
                                                ? 'bg-emerald-700 hover:bg-emerald-800'
                                                : ''
                                        }
                                        onClick={() => save(code)}
                                        disabled={active}
                                    >
                                        {active && <Check />}
                                        {active ? 'Selected' : 'Use language'}
                                    </Button>
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>
                <p className="text-xs leading-5 text-muted-foreground">
                    User-entered customer notes remain in their original
                    language. Controlled labels and generated documents will use
                    this saved preference where translations are available.
                </p>
            </div>
        </>
    );
}

LanguageSettings.layout = {
    breadcrumbs: [
        { title: 'Settings', href: '/settings/profile' },
        { title: 'Language', href: '/settings/language' },
    ],
};
