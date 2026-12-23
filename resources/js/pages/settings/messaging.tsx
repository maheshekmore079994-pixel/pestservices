import { Head, router, useForm } from '@inertiajs/react';
import {
    MessageSquareText,
    Radio,
    Send,
    ShieldAlert,
    ShieldCheck,
} from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Props = {
    settings: {
        enabled: boolean;
        channel: string;
        events: Record<string, boolean>;
        sender_name: string;
    };
    events: Record<string, string>;
    channels: string[];
    gateway: { name: string; delivers: boolean };
    organizationName: string;
};

const channelLabel: Record<string, string> = {
    sms: 'SMS',
    whatsapp: 'WhatsApp',
};

export default function MessagingSettings({
    settings,
    events,
    channels,
    gateway,
    organizationName,
}: Props) {
    const form = useForm({
        enabled: settings.enabled,
        channel: settings.channel,
        sender_name: settings.sender_name,
        events: settings.events,
    });
    const [testPhone, setTestPhone] = useState('');
    const [testError, setTestError] = useState<string | null>(null);
    const [testing, setTesting] = useState(false);

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            events: Object.keys(data.events).filter((key) => data.events[key]),
        }));
        form.put('/settings/messaging', { preserveScroll: true });
    };

    const sendTest = () => {
        setTesting(true);
        setTestError(null);
        router.post(
            '/settings/messaging/test',
            { phone: testPhone },
            {
                preserveScroll: true,
                onError: (errors) => setTestError(errors.phone ?? null),
                onFinish: () => setTesting(false),
            },
        );
    };

    return (
        <>
            <Head title="Messaging settings" />
            <h1 className="sr-only">Messaging settings</h1>
            <div className="space-y-8">
                <Heading
                    variant="small"
                    title="Client & staff messages"
                    description="Short texts that go out automatically when visits are booked, moved, on the way, or done. Clients get them on the number saved on their record; technicians on their mobile number."
                />

                <Card
                    className={
                        gateway.delivers
                            ? 'border-emerald-300 bg-emerald-50/60 py-0 shadow-none dark:bg-emerald-950/30'
                            : 'border-amber-300 bg-amber-50/70 py-0 shadow-none dark:bg-amber-950/30'
                    }
                >
                    <CardContent className="flex items-start gap-3 p-4 text-sm">
                        {gateway.delivers ? (
                            <ShieldCheck className="mt-0.5 size-5 shrink-0 text-emerald-700" />
                        ) : (
                            <ShieldAlert className="mt-0.5 size-5 shrink-0 text-amber-700" />
                        )}
                        <div>
                            <p className="font-semibold">
                                {gateway.delivers
                                    ? `Delivery is live through ${gateway.name}.`
                                    : 'Delivery is not connected yet.'}
                            </p>
                            <p className="mt-0.5 text-muted-foreground">
                                {gateway.delivers
                                    ? 'Messages reach real phones. Every send and its result is listed under Messages sent.'
                                    : 'Messages are written to the application log only, so nothing reaches a phone. You can still choose events and test the wording. Connecting an SMS provider is a server setting; see the messaging runbook.'}
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <form onSubmit={save} className="space-y-6">
                    <div className="flex items-center gap-3 rounded-xl border p-4">
                        <Checkbox
                            id="enabled"
                            aria-label="Send automatic messages"
                            checked={form.data.enabled}
                            onCheckedChange={(checked) =>
                                form.setData('enabled', checked === true)
                            }
                        />
                        <div className="flex-1">
                            <Label htmlFor="enabled" className="font-semibold">
                                Send automatic messages
                            </Label>
                            <p className="text-xs text-muted-foreground">
                                Master switch. Turn off to pause every message
                                without losing the settings below.
                            </p>
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>Channel</Label>
                            <Select
                                value={form.data.channel}
                                onValueChange={(value) =>
                                    form.setData('channel', value)
                                }
                            >
                                <SelectTrigger aria-label="Channel">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {channels.map((channel) => (
                                        <SelectItem
                                            key={channel}
                                            value={channel}
                                        >
                                            {channelLabel[channel] ?? channel}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <p className="text-xs text-muted-foreground">
                                WhatsApp needs approved templates from the
                                provider; SMS works with a registered sender id.
                            </p>
                            <InputError message={form.errors.channel} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="sender_name">
                                Name shown in messages
                            </Label>
                            <Input
                                id="sender_name"
                                value={form.data.sender_name}
                                maxLength={40}
                                onChange={(event) =>
                                    form.setData(
                                        'sender_name',
                                        event.target.value,
                                    )
                                }
                                placeholder={organizationName}
                            />
                            <p className="text-xs text-muted-foreground">
                                Starts every message, e.g. “{organizationName}:
                                …”.
                            </p>
                            <InputError message={form.errors.sender_name} />
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label>Which moments send a message</Label>
                        <div className="divide-y rounded-xl border">
                            {Object.entries(events).map(([key, label]) => (
                                <label
                                    key={key}
                                    className="flex min-h-12 cursor-pointer items-center gap-3 px-4 py-2"
                                >
                                    <Checkbox
                                        aria-label={label}
                                        checked={form.data.events[key] ?? false}
                                        onCheckedChange={(checked) =>
                                            form.setData('events', {
                                                ...form.data.events,
                                                [key]: checked === true,
                                            })
                                        }
                                    />
                                    <span className="text-sm">{label}</span>
                                </label>
                            ))}
                        </div>
                    </div>

                    <Button
                        type="submit"
                        disabled={form.processing}
                        className="bg-emerald-700 hover:bg-emerald-800"
                    >
                        <MessageSquareText /> Save messaging settings
                    </Button>
                    {form.recentlySuccessful && (
                        <span className="ml-3 text-sm text-emerald-700">
                            Saved.
                        </span>
                    )}
                </form>

                <div className="space-y-3 rounded-xl border p-4">
                    <div className="flex items-center gap-2">
                        <Radio className="size-4 text-emerald-700" />
                        <p className="font-semibold">Send a test</p>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Sends one test message to a number you choose, using the
                        channel above. Useful after the provider is connected.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Input
                            value={testPhone}
                            onChange={(event) =>
                                setTestPhone(event.target.value)
                            }
                            inputMode="tel"
                            placeholder="98765 43210"
                            className="w-56"
                            aria-label="Test mobile number"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            onClick={sendTest}
                            disabled={testing || testPhone.trim() === ''}
                        >
                            <Send /> Send test
                        </Button>
                    </div>
                    <InputError message={testError ?? undefined} />
                </div>
            </div>
        </>
    );
}

MessagingSettings.layout = {
    breadcrumbs: [
        { title: 'Settings', href: '/settings' },
        { title: 'Messaging', href: '/settings/messaging' },
    ],
};
