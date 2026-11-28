import { Form, Head } from '@inertiajs/react';
import {
    Building2,
    CheckCircle2,
    Languages,
    MapPin,
    ShieldCheck,
} from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';

type SetupProps = {
    locales: Record<string, string>;
    defaults: { timezone: string; currency: string; defaultLocale: string };
};

export default function OrganizationSetup({ locales, defaults }: SetupProps) {
    return (
        <>
            <Head title="Set up your workspace" />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="overflow-hidden rounded-2xl border bg-gradient-to-br from-emerald-950 via-emerald-900 to-teal-800 p-6 text-white shadow-sm md:p-8">
                    <div className="grid items-center gap-6 md:grid-cols-[1fr_auto]">
                        <div>
                            <div className="mb-3 flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-lime-300 uppercase">
                                <ShieldCheck className="size-4" /> Secure
                                first-time setup
                            </div>
                            <h1 className="text-3xl font-semibold tracking-tight">
                                Create your Nature Pest workspace
                            </h1>
                            <p className="mt-2 max-w-2xl text-sm text-emerald-100 md:text-base">
                                This company and branch become the security
                                boundary for clients, stock, visits, payments,
                                and audit evidence.
                            </p>
                        </div>
                        <img
                            src="/brand/natu-mascot.png"
                            alt="Natu mascot"
                            className="hidden h-36 w-36 object-contain md:block"
                        />
                    </div>
                </section>

                <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
                    <Card className="shadow-none">
                        <CardHeader>
                            <CardTitle>Company details</CardTitle>
                            <CardDescription>
                                You can add more branches and warehouses after
                                setup.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Form
                                action="/organization/setup"
                                method="post"
                                disableWhileProcessing
                                className="grid gap-5"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="name">
                                                Trading name
                                            </Label>
                                            <Input
                                                id="name"
                                                name="name"
                                                required
                                                autoFocus
                                                placeholder="Nature Pest Services"
                                            />
                                            <InputError message={errors.name} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="legal_name">
                                                Legal name{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    (optional)
                                                </span>
                                            </Label>
                                            <Input
                                                id="legal_name"
                                                name="legal_name"
                                                placeholder="Nature Pest Services Private Limited"
                                            />
                                            <InputError
                                                message={errors.legal_name}
                                            />
                                        </div>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="branch_name">
                                                    First branch
                                                </Label>
                                                <Input
                                                    id="branch_name"
                                                    name="branch_name"
                                                    required
                                                    defaultValue="Head Office"
                                                />
                                                <InputError
                                                    message={errors.branch_name}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="branch_code">
                                                    Branch code
                                                </Label>
                                                <Input
                                                    id="branch_code"
                                                    name="branch_code"
                                                    required
                                                    defaultValue="HO"
                                                    className="uppercase"
                                                />
                                                <InputError
                                                    message={errors.branch_code}
                                                />
                                            </div>
                                        </div>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="timezone">
                                                    Timezone
                                                </Label>
                                                <Select
                                                    name="timezone"
                                                    defaultValue={
                                                        defaults.timezone
                                                    }
                                                >
                                                    <SelectTrigger
                                                        id="timezone"
                                                        className="w-full"
                                                    >
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="Asia/Kolkata">
                                                            India Standard Time
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                                <InputError
                                                    message={errors.timezone}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="default_locale">
                                                    Default language
                                                </Label>
                                                <Select
                                                    name="default_locale"
                                                    defaultValue={
                                                        defaults.defaultLocale
                                                    }
                                                >
                                                    <SelectTrigger
                                                        id="default_locale"
                                                        className="w-full"
                                                    >
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {Object.entries(
                                                            locales,
                                                        ).map(
                                                            ([code, label]) => (
                                                                <SelectItem
                                                                    key={code}
                                                                    value={code}
                                                                >
                                                                    {label}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                                <InputError
                                                    message={
                                                        errors.default_locale
                                                    }
                                                />
                                            </div>
                                        </div>
                                        <input
                                            type="hidden"
                                            name="currency"
                                            value={defaults.currency}
                                        />
                                        <Button
                                            type="submit"
                                            className="mt-2 h-11 bg-emerald-700 hover:bg-emerald-800"
                                            disabled={processing}
                                        >
                                            {processing ? (
                                                <Spinner />
                                            ) : (
                                                <Building2 />
                                            )}{' '}
                                            Create workspace
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>

                    <div className="grid content-start gap-3">
                        {[
                            [
                                MapPin,
                                'Correct local time',
                                'Appointments and evidence use your organization timezone.',
                            ],
                            [
                                Languages,
                                'Multilingual ready',
                                'Each employee can use English, Hindi, or Marathi.',
                            ],
                            [
                                CheckCircle2,
                                'Auditable from day one',
                                'Setup and later changes are recorded as evidence.',
                            ],
                        ].map(([Icon, title, text]) => (
                            <div
                                key={String(title)}
                                className="rounded-xl border bg-card p-4"
                            >
                                <Icon className="mb-3 size-5 text-emerald-700" />
                                <p className="text-sm font-medium">
                                    {String(title)}
                                </p>
                                <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                    {String(text)}
                                </p>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </>
    );
}

OrganizationSetup.layout = {
    breadcrumbs: [{ title: 'Workspace setup', href: '/organization/setup' }],
};
