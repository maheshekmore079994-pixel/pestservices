import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Camera,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    Clock3,
    FileCheck2,
    FileText,
    MapPin,
    Navigation,
    Phone,
    Paperclip,
    Play,
    RotateCcw,
    Search,
    ShieldCheck,
    UserRound,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { currentPosition, directionsUrl } from '@/lib/geolocation';
import { useTranslation } from '@/lib/i18n';
import { enqueue, type OutboxCommandType } from '@/lib/outbox';
import { cn } from '@/lib/utils';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type VisitRow = {
    id: string | null;
    workOrderId: string;
    number: string;
    status: string;
    workOrderStatus: string;
    branch: { id: string; code: string; name: string };
    technician: { id: number; name: string; active: boolean };
    appointment: {
        id: string;
        number: string;
        serviceType: string;
        scheduledStart: string;
        scheduledEnd: string | null;
        priority: string | null;
        instructions: string | null;
        routeSequence: number | null;
    };
    client: {
        code: string;
        name: string;
        phone: string | null;
        contactName: string | null;
    };
    site: {
        code: string;
        name: string;
        city: string;
        address: string;
        phone: string | null;
        contactName: string | null;
        latitude: number | null;
        longitude: number | null;
        accessInstructions: string | null;
    };
    startedAt: string | null;
    submittedAt: string | null;
    completedAt: string | null;
    revision: number | null;
    evidence: Record<string, unknown> | null;
    evidenceHash?: string | null;
    materials: { total: number; open: number };
    documents: { total: number; open: number };
    attachments: AttachmentRow[];
};

export type AttachmentRow = {
    id: string;
    kind: string;
    name: string;
    mimeType: string;
    sizeBytes: number;
    sha256: string;
    width: number | null;
    height: number | null;
    caption: string | null;
    capturedAt: string | null;
    uploadedAt: string;
    uploadedBy: string;
    scanEngine: string;
    supersedesId: string | null;
    supersededById: string | null;
    url: string;
};

export type VisitWorkspaceProps = {
    visits: {
        data: VisitRow[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    filters: { search?: string; status?: string; branchId?: string };
    fieldMode?: boolean;
    options?: { branches?: { id: string; code: string; name: string }[] };
    summary?: {
        ready?: number;
        inProgress?: number;
        submitted?: number;
        awaitingReview?: number;
        correctionRequired?: number;
        reviewed?: number;
        readyToComplete?: number;
        completed?: number;
    };
    permissions: {
        execute?: boolean;
        takeover?: boolean;
        review: boolean;
        complete: boolean;
    };
};

type EvidenceDraft = {
    areas: string;
    pests: string;
    methods: string;
    findings: string;
    actions: string;
    recommendations: string;
    checklistLabel: string;
    checklistResult: string;
    acknowledgementType: string;
    acknowledgementName: string;
    acknowledgementRole: string;
    acknowledgementReason: string;
    actualEndedAt: string;
    reason: string;
};

const initialEvidence = (): EvidenceDraft => ({
    areas: '',
    pests: '',
    methods: '',
    findings: '',
    actions: '',
    recommendations: '',
    checklistLabel: 'Site contact briefed',
    checklistResult: 'pass',
    acknowledgementType: 'typed_name',
    acknowledgementName: '',
    acknowledgementRole: '',
    acknowledgementReason: '',
    actualEndedAt: new Date(
        Date.now() - new Date().getTimezoneOffset() * 60_000,
    )
        .toISOString()
        .slice(0, 16),
    reason: 'Submitted complete field evidence for independent review.',
});

function lines(value: string): string[] {
    return value
        .split('\n')
        .map((item) => item.trim())
        .filter(Boolean);
}

function commandEvidence(draft: EvidenceDraft) {
    const endedAt = new Date(draft.actualEndedAt);

    return {
        actual_ended_at: Number.isNaN(endedAt.getTime())
            ? ''
            : endedAt.toISOString(),
        areas: lines(draft.areas),
        pests: lines(draft.pests),
        methods: lines(draft.methods),
        findings: lines(draft.findings),
        actions: lines(draft.actions),
        recommendations: lines(draft.recommendations),
        checklist: [
            {
                label: draft.checklistLabel.trim(),
                result: draft.checklistResult,
            },
        ],
        acknowledgement:
            draft.acknowledgementType === 'typed_name'
                ? {
                      type: 'typed_name',
                      name: draft.acknowledgementName.trim(),
                      role: draft.acknowledgementRole.trim(),
                  }
                : {
                      type: 'refused',
                      reason: draft.acknowledgementReason.trim(),
                  },
    };
}

function readable(value: string) {
    return value.replaceAll('_', ' ');
}

function translatedStatus(
    status: string,
    t: ReturnType<typeof useTranslation>['t'],
) {
    const keys = {
        ready: 'ready',
        in_progress: 'inProgressStatus',
        correction_required: 'correctionRequired',
        submitted: 'submitted',
        reviewed: 'reviewed',
        completed: 'completed',
    } as const;
    return status in keys
        ? t(keys[status as keyof typeof keys])
        : readable(status);
}

function validDateTime(value: string) {
    return value.trim() !== '' && !Number.isNaN(new Date(value).getTime());
}

function dateTime(value: string | null, locale: string) {
    if (!value) return 'Not recorded';
    return new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function evidenceList(value: unknown): string[] {
    return Array.isArray(value)
        ? value.filter((item): item is string => typeof item === 'string')
        : [];
}

function evidenceText(value: unknown, fallback: string) {
    return typeof value === 'string' && value.trim() !== '' ? value : fallback;
}

function EvidenceSummary({ visit }: { visit: VisitRow }) {
    const { locale } = useTranslation();
    const evidence = visit.evidence ?? {};
    const acknowledgement =
        typeof evidence.acknowledgement === 'object' &&
        evidence.acknowledgement !== null
            ? (evidence.acknowledgement as Record<string, unknown>)
            : {};
    const checklist = Array.isArray(evidence.checklist)
        ? (evidence.checklist as Record<string, unknown>[])
        : [];
    const groups = [
        ['Areas treated', evidenceList(evidence.areas)],
        ['Pests / activity', evidenceList(evidence.pests)],
        ['Methods', evidenceList(evidence.methods)],
        ['Findings', evidenceList(evidence.findings)],
        ['Actions', evidenceList(evidence.actions)],
        ['Recommendations', evidenceList(evidence.recommendations)],
    ] as const;

    if (!visit.evidence) return null;

    return (
        <div className="space-y-3 rounded-lg border bg-muted/20 p-3 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-semibold">
                    Evidence revision {visit.revision}
                </p>
                {visit.evidenceHash && (
                    <code
                        className="max-w-52 truncate text-[10px] text-muted-foreground"
                        title={visit.evidenceHash}
                    >
                        SHA {visit.evidenceHash}
                    </code>
                )}
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                {groups.map(([label, items]) => (
                    <div key={label}>
                        <p className="text-xs font-semibold text-muted-foreground">
                            {label}
                        </p>
                        <p>
                            {items.length ? items.join(' · ') : 'None recorded'}
                        </p>
                    </div>
                ))}
                <div>
                    <p className="text-xs font-semibold text-muted-foreground">
                        Checklist
                    </p>
                    <p>
                        {checklist.length
                            ? checklist
                                  .map(
                                      (item) =>
                                          `${evidenceText(item.label, 'Item')}: ${readable(evidenceText(item.result, 'unknown'))}`,
                                  )
                                  .join(' · ')
                            : 'None recorded'}
                    </p>
                </div>
                <div>
                    <p className="text-xs font-semibold text-muted-foreground">
                        Customer acknowledgement
                    </p>
                    <p>
                        {acknowledgement.type === 'typed_name'
                            ? `${evidenceText(acknowledgement.name, 'Name not recorded')} · ${evidenceText(acknowledgement.role, 'Role not recorded')}`
                            : `Refused · ${evidenceText(acknowledgement.reason, 'Reason not recorded')}`}
                    </p>
                </div>
                <div className="sm:col-span-2">
                    <p className="text-xs font-semibold text-muted-foreground">
                        Actual service time
                    </p>
                    <p>
                        {dateTime(
                            typeof evidence.actual_started_at === 'string'
                                ? evidence.actual_started_at
                                : null,
                            locale,
                        )}{' '}
                        –{' '}
                        {dateTime(
                            typeof evidence.actual_ended_at === 'string'
                                ? evidence.actual_ended_at
                                : null,
                            locale,
                        )}
                    </p>
                </div>
            </div>
        </div>
    );
}

function statusTone(status: string) {
    if (['completed', 'reviewed'].includes(status))
        return 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300';
    if (['in_progress', 'ready'].includes(status))
        return 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-300';
    if (['submitted'].includes(status))
        return 'border-violet-200 bg-violet-50 text-violet-800 dark:border-violet-900 dark:bg-violet-950/40 dark:text-violet-300';
    return 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300';
}

type OfflineCommand = {
    type: OutboxCommandType;
    label: string;
    params?: Record<string, string>;
};

function useCommand() {
    const key = useRef(crypto.randomUUID());
    const busy = useRef(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const reset = () => {
        if (!busy.current) key.current = crypto.randomUUID();
        setError(null);
    };
    const queueOffline = async (
        offline: OfflineCommand,
        payload: Record<string, unknown>,
        capturedAt: string,
        done?: () => void,
    ) => {
        await enqueue({
            type: offline.type,
            label: offline.label,
            params: offline.params,
            payload,
            deviceCapturedAt: capturedAt,
        });
        key.current = crypto.randomUUID();
        setError(null);
        toast.info(
            'No connection: saved to the encrypted outbox. It will be replayed with a server receipt when you are back online.',
        );
        done?.();
    };
    const post = (
        url: string,
        data: Record<string, unknown>,
        done?: () => void,
        offline?: OfflineCommand,
    ) => {
        if (busy.current) return;
        busy.current = true;
        setProcessing(true);
        setError(null);
        const capturedAt = new Date().toISOString();
        const payload = {
            ...data,
            idempotency_key: key.current,
            device_captured_at: capturedAt,
        };
        if (offline && typeof navigator !== 'undefined' && !navigator.onLine) {
            void queueOffline(offline, payload, capturedAt, done).finally(
                () => {
                    busy.current = false;
                    setProcessing(false);
                },
            );
            return;
        }
        let settled = false;
        router.post(url, payload, {
            preserveScroll: true,
            onSuccess: () => {
                settled = true;
                key.current = crypto.randomUUID();
                setError(null);
                done?.();
            },
            onError: (errors) => {
                settled = true;
                setError(
                    Object.values(errors).find(
                        (message): message is string =>
                            typeof message === 'string' && message !== '',
                    ) ?? 'The action could not be saved.',
                );
            },
            onFinish: () => {
                busy.current = false;
                setProcessing(false);
                if (settled) return;
                // Neither success nor validation error: the request never reached
                // the server. Keep the command instead of losing it.
                if (offline) {
                    void queueOffline(offline, payload, capturedAt, done);
                } else {
                    setError(
                        'The server could not be reached. Check the connection and retry.',
                    );
                }
            },
        });
    };
    return { post, processing, reset, error };
}

function CommandError({ message }: { message: string | null }) {
    const { t } = useTranslation();

    if (!message) return null;

    return (
        <div
            role="alert"
            className="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
        >
            <p className="font-semibold">{t('actionCouldNotBeSaved')}</p>
            <p className="mt-1">{message}</p>
        </div>
    );
}

function EvidenceDialog({
    visit,
    large = false,
}: {
    visit: VisitRow;
    large?: boolean;
}) {
    const { t } = useTranslation();
    const currentUserId = usePage().props.auth.user.id;
    const isTakeover =
        currentUserId !== visit.technician.id && !visit.technician.active;
    const command = useCommand();
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState(initialEvidence);
    const update = (field: keyof EvidenceDraft, value: string) =>
        setDraft((current) => ({ ...current, [field]: value }));

    return (
        <>
            <Button
                className={large ? 'min-h-14 text-base' : 'min-h-11'}
                onClick={() => setOpen(true)}
            >
                <ClipboardCheck /> {t('submitEvidence')}
            </Button>
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    if (!next) command.reset();
                    setOpen(next);
                }}
            >
                <DialogContent className="max-h-[94vh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>{t('serviceEvidence')}</DialogTitle>
                        <DialogDescription>
                            One meaningful entry per line. This becomes an
                            immutable, independently reviewed revision.
                        </DialogDescription>
                    </DialogHeader>
                    {visit.materials.open > 0 && (
                        <div className="flex gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                            {t('openMaterialWarning')}
                        </div>
                    )}
                    {isTakeover && (
                        <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                            Office takeover: the assigned technician is
                            unavailable. Your submission remains attributed to
                            you and still requires independent review.
                        </div>
                    )}
                    <CommandError message={command.error} />
                    <div className="grid gap-4 sm:grid-cols-2">
                        {(
                            [
                                ['areas', 'Areas treated'],
                                ['pests', 'Pests / activity'],
                                ['methods', 'Treatment methods'],
                                ['findings', 'Findings'],
                                ['actions', 'Actions completed'],
                                [
                                    'recommendations',
                                    'Recommendations (optional)',
                                ],
                            ] as const
                        ).map(([field, label]) => (
                            <div className="grid gap-2" key={field}>
                                <Label htmlFor={`evidence-${field}`}>
                                    {label}
                                </Label>
                                <textarea
                                    id={`evidence-${field}`}
                                    value={draft[field]}
                                    onChange={(event) =>
                                        update(field, event.target.value)
                                    }
                                    rows={3}
                                    className="min-h-24 rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                />
                            </div>
                        ))}
                    </div>
                    <div className="grid gap-4 rounded-lg border p-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="checklist-label">
                                Checklist item
                            </Label>
                            <Input
                                id="checklist-label"
                                value={draft.checklistLabel}
                                onChange={(event) =>
                                    update('checklistLabel', event.target.value)
                                }
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label>Result</Label>
                            <Select
                                value={draft.checklistResult}
                                onValueChange={(value) =>
                                    update('checklistResult', value)
                                }
                            >
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="Checklist result"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="pass">Pass</SelectItem>
                                    <SelectItem value="fail">Fail</SelectItem>
                                    <SelectItem value="not_applicable">
                                        Not applicable
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div className="grid gap-4 rounded-lg border p-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>Customer acknowledgement</Label>
                            <Select
                                value={draft.acknowledgementType}
                                onValueChange={(value) =>
                                    update('acknowledgementType', value)
                                }
                            >
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="Customer acknowledgement type"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="typed_name">
                                        Typed name
                                    </SelectItem>
                                    <SelectItem value="refused">
                                        Refused (document reason)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        {draft.acknowledgementType === 'typed_name' ? (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="ack-name">
                                        Customer name
                                    </Label>
                                    <Input
                                        id="ack-name"
                                        value={draft.acknowledgementName}
                                        onChange={(event) =>
                                            update(
                                                'acknowledgementName',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="ack-role">
                                        Role / designation
                                    </Label>
                                    <Input
                                        id="ack-role"
                                        value={draft.acknowledgementRole}
                                        onChange={(event) =>
                                            update(
                                                'acknowledgementRole',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </>
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor="ack-reason">
                                    Refusal reason
                                </Label>
                                <Input
                                    id="ack-reason"
                                    value={draft.acknowledgementReason}
                                    onChange={(event) =>
                                        update(
                                            'acknowledgementReason',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor="ended-at">Service ended at</Label>
                            <Input
                                id="ended-at"
                                type="datetime-local"
                                value={draft.actualEndedAt}
                                aria-invalid={
                                    !validDateTime(draft.actualEndedAt)
                                }
                                onChange={(event) =>
                                    update('actualEndedAt', event.target.value)
                                }
                            />
                            {!validDateTime(draft.actualEndedAt) && (
                                <p className="text-xs text-destructive">
                                    {t('validServiceEndRequired')}
                                </p>
                            )}
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="submit-reason">Submission note</Label>
                        <Input
                            id="submit-reason"
                            value={draft.reason}
                            onChange={(event) =>
                                update('reason', event.target.value)
                            }
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            disabled={
                                !visit.id ||
                                !validDateTime(draft.actualEndedAt) ||
                                command.processing
                            }
                            onClick={async () => {
                                const location = await currentPosition(4000);
                                command.post(
                                    `/service-visits/${visit.id}/submit`,
                                    {
                                        location,
                                        reason: draft.reason,
                                        takeover_reason: isTakeover
                                            ? 'Assigned technician is unavailable; office evidence takeover recorded.'
                                            : null,
                                        evidence: commandEvidence(draft),
                                    },
                                    () => setOpen(false),
                                    {
                                        type: 'service_visits.submit',
                                        label: `Submit evidence `,
                                        params: { visit: visit.id ?? '' },
                                    },
                                );
                            }}
                        >
                            Submit for review
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function ReviewDialog({ visit }: { visit: VisitRow }) {
    const { t } = useTranslation();
    const command = useCommand();
    const [open, setOpen] = useState(false);
    const [decision, setDecision] = useState('approved');
    const [reason, setReason] = useState(
        'Evidence independently verified against visit and material records.',
    );
    return (
        <>
            <Button className="min-h-11" onClick={() => setOpen(true)}>
                <ShieldCheck /> {t('reviewEvidence')}
            </Button>
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    if (!next) command.reset();
                    setOpen(next);
                }}
            >
                <DialogContent className="max-h-[94vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{t('independentReview')}</DialogTitle>
                        <DialogDescription>
                            Approve the current immutable revision or return it
                            for a new corrected revision.
                        </DialogDescription>
                    </DialogHeader>
                    <CommandError message={command.error} />
                    <EvidenceSummary visit={visit} />
                    <div className="grid gap-2">
                        <Label>Decision</Label>
                        <Select value={decision} onValueChange={setDecision}>
                            <SelectTrigger
                                className="min-h-11 w-full"
                                aria-label="Evidence review decision"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="approved">
                                    Approve evidence
                                </SelectItem>
                                <SelectItem value="correction_required">
                                    Correction required
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="review-reason">Review reason</Label>
                        <textarea
                            id="review-reason"
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            rows={4}
                            className="rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            disabled={
                                !visit.id ||
                                reason.trim().length < 5 ||
                                command.processing
                            }
                            onClick={() =>
                                command.post(
                                    `/service-visits/${visit.id}/review`,
                                    { decision, reason },
                                    () => setOpen(false),
                                )
                            }
                        >
                            {decision === 'approved'
                                ? 'Approve revision'
                                : 'Request correction'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

const attachmentKinds: [string, string][] = [
    ['photo_before', 'Photo · before'],
    ['photo_after', 'Photo · after'],
    ['photo_issue', 'Photo · issue found'],
    ['signature', 'Customer signature'],
    ['document', 'Document (PDF)'],
];

function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function AttachmentPanel({
    visit,
    canUpload,
}: {
    visit: VisitRow;
    canUpload: boolean;
}) {
    const { locale, t } = useTranslation();
    const command = useCommand();
    const inputRef = useRef<HTMLInputElement>(null);
    const [kind, setKind] = useState('photo_before');
    const [caption, setCaption] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [replacing, setReplacing] = useState<string | null>(null);
    const attachments = visit.attachments ?? [];
    const current = attachments.filter((item) => !item.supersededById);
    const superseded = attachments.length - current.length;

    if (!canUpload && attachments.length === 0) return null;

    const upload = () => {
        if (!file || !visit.id) return;
        command.post(
            `/service-visits/${visit.id}/attachments`,
            {
                file,
                kind,
                caption: caption.trim() === '' ? null : caption.trim(),
                supersedes_id: replacing,
            },
            () => {
                setFile(null);
                setCaption('');
                setReplacing(null);
                if (inputRef.current) inputRef.current.value = '';
            },
        );
    };

    return (
        <div className="border-t bg-muted/10 px-4 py-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="flex items-center gap-2 text-xs font-semibold">
                    <Camera className="size-4 text-primary" />
                    {t('photos')}
                    <Badge variant="outline" className="tabular">
                        {current.length}
                    </Badge>
                    {superseded > 0 && (
                        <span className="text-muted-foreground">
                            · {superseded} replaced
                        </span>
                    )}
                </p>
                <p className="text-[11px] text-muted-foreground">
                    Files are checked and locked into the submitted report.
                </p>
            </div>
            {attachments.length > 0 && (
                <ul className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                    {attachments.map((item) => (
                        <li
                            key={item.id}
                            className={`group relative overflow-hidden rounded-lg border bg-card ${
                                item.supersededById ? 'opacity-50' : ''
                            }`}
                        >
                            <a
                                href={item.url}
                                target="_blank"
                                rel="noreferrer"
                                className="block"
                            >
                                {item.mimeType.startsWith('image/') ? (
                                    <img
                                        src={item.url}
                                        alt={item.caption ?? item.name}
                                        loading="lazy"
                                        className="aspect-[4/3] w-full object-cover"
                                    />
                                ) : (
                                    <div className="flex aspect-[4/3] items-center justify-center bg-muted">
                                        <FileText className="size-8 text-muted-foreground" />
                                    </div>
                                )}
                            </a>
                            <div className="space-y-0.5 p-2 text-[11px]">
                                <p className="flex items-center justify-between gap-1 font-semibold">
                                    <span className="truncate">
                                        {readable(item.kind)}
                                    </span>
                                    {item.supersededById ? (
                                        <Badge
                                            variant="outline"
                                            className="px-1 py-0 text-[9px]"
                                        >
                                            replaced
                                        </Badge>
                                    ) : null}
                                </p>
                                {item.caption && (
                                    <p className="truncate text-muted-foreground">
                                        {item.caption}
                                    </p>
                                )}
                                <p className="truncate text-muted-foreground">
                                    {dateTime(
                                        item.capturedAt ?? item.uploadedAt,
                                        locale,
                                    )}{' '}
                                    · {formatBytes(item.sizeBytes)}
                                </p>
                                <p
                                    className="truncate font-mono text-[10px] text-muted-foreground"
                                    title={item.sha256}
                                >
                                    sha {item.sha256.slice(0, 16)}…
                                </p>
                                {canUpload && !item.supersededById && (
                                    <button
                                        type="button"
                                        className="text-[10px] text-primary underline-offset-2 hover:underline"
                                        onClick={() => {
                                            setReplacing(item.id);
                                            setKind(item.kind);
                                            inputRef.current?.focus();
                                        }}
                                    >
                                        Replace with retake
                                    </button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {canUpload && (
                <div className="mt-3 grid gap-2 rounded-lg border bg-background p-3 sm:grid-cols-[180px_minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
                    <div className="grid gap-1.5">
                        <Label className="text-xs">Kind</Label>
                        <Select value={kind} onValueChange={setKind}>
                            <SelectTrigger className="min-h-10 w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {attachmentKinds.map(([value, label]) => (
                                    <SelectItem key={value} value={value}>
                                        {label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label
                            htmlFor={`attachment-file-${visit.id}`}
                            className="text-xs"
                        >
                            {replacing
                                ? 'Retake file'
                                : 'Capture or choose file'}
                        </Label>
                        <Input
                            ref={inputRef}
                            id={`attachment-file-${visit.id}`}
                            type="file"
                            accept="image/jpeg,image/png,image/webp,application/pdf"
                            capture="environment"
                            className="min-h-10 file:mr-2 file:rounded file:border-0 file:bg-muted file:px-2 file:text-xs"
                            onChange={(event) =>
                                setFile(event.target.files?.[0] ?? null)
                            }
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label
                            htmlFor={`attachment-caption-${visit.id}`}
                            className="text-xs"
                        >
                            Caption (optional)
                        </Label>
                        <Input
                            id={`attachment-caption-${visit.id}`}
                            value={caption}
                            maxLength={500}
                            placeholder="Where and what this shows"
                            className="min-h-10"
                            onChange={(event) => setCaption(event.target.value)}
                        />
                    </div>
                    <Button
                        className="min-h-10"
                        disabled={!file || command.processing}
                        onClick={upload}
                    >
                        <Paperclip />{' '}
                        {command.processing
                            ? 'Sealing…'
                            : replacing
                              ? 'Attach retake'
                              : 'Attach'}
                    </Button>
                    {replacing && (
                        <p className="text-[11px] text-muted-foreground sm:col-span-4">
                            This upload replaces an earlier file. The original
                            stays on record as superseded.{' '}
                            <button
                                type="button"
                                className="underline"
                                onClick={() => setReplacing(null)}
                            >
                                Cancel replacement
                            </button>
                        </p>
                    )}
                    <div className="sm:col-span-4">
                        <CommandError message={command.error} />
                    </div>
                </div>
            )}
        </div>
    );
}

const journeySteps = [
    'ready',
    'in_progress',
    'submitted',
    'reviewed',
    'completed',
] as const;

/** Five dots that tell a technician where this visit is, without any ledger words. */
export function JourneyStrip({ status }: { status: string }) {
    const { t } = useTranslation();
    const labels: Record<(typeof journeySteps)[number], string> = {
        ready: t('stepReady'),
        in_progress: t('stepWorking'),
        submitted: t('stepSent'),
        reviewed: t('stepChecked'),
        completed: t('stepDone'),
    };
    const needsFix = status === 'correction_required';
    const index = needsFix
        ? 1
        : Math.max(
              0,
              journeySteps.indexOf(status as (typeof journeySteps)[number]),
          );

    return (
        <ol
            className="flex items-center gap-1"
            aria-label={`Progress: ${needsFix ? t('needsFix') : labels[journeySteps[index]]}`}
        >
            {journeySteps.map((step, position) => {
                const reached = position <= index;
                const current = position === index;
                return (
                    <li
                        key={step}
                        className="flex min-w-0 flex-1 flex-col items-center gap-1"
                    >
                        <span
                            className={cn(
                                'h-1.5 w-full rounded-full transition-colors',
                                reached
                                    ? needsFix && current
                                        ? 'bg-amber-500'
                                        : 'bg-primary'
                                    : 'bg-muted',
                            )}
                        />
                        <span
                            className={cn(
                                'truncate text-[10px] leading-3',
                                current
                                    ? 'font-semibold text-foreground'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {current && needsFix ? t('needsFix') : labels[step]}
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

export function VisitCard({
    row,
    mode,
    permissions,
    fieldMode = false,
}: {
    row: VisitRow;
    mode: 'field' | 'review';
    permissions: VisitWorkspaceProps['permissions'];
    fieldMode?: boolean;
}) {
    const { t, locale } = useTranslation();
    const currentUserId = usePage().props.auth.user.id;
    const canAssignedExecute =
        permissions.execute === true &&
        currentUserId === row.technician.id &&
        row.technician.active;
    const canSubmitEvidence =
        permissions.execute === true &&
        (currentUserId === row.technician.id ||
            (permissions.takeover === true && !row.technician.active));
    const command = useCommand();
    const start = async () => {
        const location = await currentPosition();
        command.post(
            '/service-visits/start',
            {
                work_order_id: row.workOrderId,
                reason: 'Technician arrived and began the assigned service.',
                location,
            },
            undefined,
            {
                type: 'service_visits.start',
                label: `Start visit ${row.number}`,
            },
        );
    };
    const complete = () =>
        command.post(`/service-visits/${row.id}/complete`, {
            reason: 'Evidence, materials, and document custody independently verified.',
        });
    return (
        <Card className="overflow-hidden transition-shadow hover:shadow-md">
            <CardContent className="p-0">
                <div className="grid gap-4 p-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_auto] lg:items-center">
                    <div className="min-w-0 space-y-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-mono text-xs font-semibold text-muted-foreground">
                                {row.number}
                            </span>
                            <Badge
                                variant="outline"
                                className={statusTone(row.status)}
                            >
                                {translatedStatus(row.status, t)}
                            </Badge>
                            {!fieldMode && (
                                <Badge variant="outline">
                                    WO {readable(row.workOrderStatus)}
                                </Badge>
                            )}
                        </div>
                        <div>
                            <h3 className="truncate font-semibold">
                                {row.client.name}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {row.appointment.serviceType}
                            </p>
                        </div>
                        {fieldMode && <JourneyStrip status={row.status} />}
                        <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                            <span className="inline-flex items-center gap-1">
                                <MapPin className="size-3.5" /> {row.site.name},{' '}
                                {row.site.city}
                            </span>
                            <span className="inline-flex items-center gap-1">
                                <Clock3 className="size-3.5" />{' '}
                                {dateTime(
                                    row.appointment.scheduledStart,
                                    locale,
                                )}
                            </span>
                            {!fieldMode && (
                                <span className="inline-flex items-center gap-1">
                                    <UserRound className="size-3.5" />{' '}
                                    {row.technician.name}
                                </span>
                            )}
                        </div>
                    </div>
                    <div className="grid grid-cols-2 gap-2 text-sm">
                        <div className="rounded-lg border bg-muted/25 p-3">
                            <p className="text-xs text-muted-foreground">
                                {t('materials')}
                            </p>
                            <p className="mt-1 font-semibold">
                                {fieldMode
                                    ? row.materials.open > 0
                                        ? `${row.materials.open} ${t('materialsToAccount')}`
                                        : t('allMaterialsDone')
                                    : `${row.materials.total - row.materials.open}/${row.materials.total} reconciled`}
                            </p>
                        </div>
                        <div className="rounded-lg border bg-muted/25 p-3">
                            <p className="text-xs text-muted-foreground">
                                {fieldMode ? 'Report' : 'Evidence'}
                            </p>
                            <p className="mt-1 font-semibold">
                                {fieldMode
                                    ? row.revision
                                        ? row.status === 'submitted'
                                            ? t('waitingForOffice')
                                            : t('reportSubmitted')
                                        : t('reportNotSubmitted')
                                    : row.revision
                                      ? `Revision ${row.revision}`
                                      : 'Not submitted'}
                            </p>
                        </div>
                        {row.materials.open > 0 && !fieldMode && (
                            <div className="col-span-2 flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 p-2 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                                <AlertTriangle className="size-4" />{' '}
                                {row.materials.open} material allocation(s)
                                remain open.
                            </div>
                        )}
                    </div>
                    <div className="flex min-w-48 flex-col gap-2">
                        {mode === 'field' &&
                            canAssignedExecute &&
                            row.status === 'ready' && (
                                <Button
                                    className={
                                        fieldMode
                                            ? 'min-h-14 text-base'
                                            : 'min-h-11'
                                    }
                                    disabled={command.processing}
                                    onClick={() => void start()}
                                >
                                    <Play /> {t('startVisit')}
                                </Button>
                            )}
                        {mode === 'field' &&
                            canSubmitEvidence &&
                            ['in_progress', 'correction_required'].includes(
                                row.status,
                            ) && (
                                <EvidenceDialog visit={row} large={fieldMode} />
                            )}
                        {mode === 'review' &&
                            permissions.review &&
                            row.status === 'submitted' && (
                                <ReviewDialog visit={row} />
                            )}
                        {mode === 'review' &&
                            permissions.complete &&
                            row.status === 'reviewed' && (
                                <Button
                                    className="min-h-11"
                                    disabled={command.processing}
                                    onClick={complete}
                                >
                                    <CheckCircle2 /> {t('completeVisit')}
                                </Button>
                            )}
                        {fieldMode &&
                            ['ready', 'in_progress'].includes(row.status) && (
                                <div className="grid grid-cols-2 gap-2">
                                    <Button
                                        variant="outline"
                                        className="min-h-11"
                                        asChild
                                    >
                                        <a
                                            href={directionsUrl(row.site)}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <Navigation /> {t('navigate')}
                                        </a>
                                    </Button>
                                    <Button
                                        variant="outline"
                                        className="min-h-11"
                                        disabled={!row.site.phone}
                                        asChild={Boolean(row.site.phone)}
                                    >
                                        {row.site.phone ? (
                                            <a href={`tel:${row.site.phone}`}>
                                                <Phone /> {t('call')}
                                            </a>
                                        ) : (
                                            <span>
                                                <Phone /> {t('call')}
                                            </span>
                                        )}
                                    </Button>
                                </div>
                            )}
                        {!fieldMode && (
                            <Button
                                variant="outline"
                                className="min-h-11"
                                asChild
                            >
                                <Link
                                    href={`/work-orders?selected=${row.workOrderId}`}
                                >
                                    <FileCheck2 /> Work-order evidence
                                </Link>
                            </Button>
                        )}
                        <CommandError message={command.error} />
                    </div>
                </div>
                {fieldMode ? (
                    (row.attachments.length > 0 ||
                        (canSubmitEvidence &&
                            ['in_progress', 'correction_required'].includes(
                                row.status,
                            ))) && (
                        <details className="group border-t">
                            <summary className="flex min-h-12 cursor-pointer list-none items-center gap-2 px-4 text-sm font-semibold">
                                <Camera className="size-4 text-primary" />
                                {t('photos')}
                                <Badge variant="outline" className="tabular">
                                    {
                                        row.attachments.filter(
                                            (item) => !item.supersededById,
                                        ).length
                                    }
                                </Badge>
                                <ChevronRight className="ml-auto size-4 transition-transform group-open:rotate-90" />
                            </summary>
                            <AttachmentPanel
                                visit={row}
                                canUpload={
                                    canSubmitEvidence &&
                                    [
                                        'in_progress',
                                        'correction_required',
                                    ].includes(row.status)
                                }
                            />
                        </details>
                    )
                ) : (
                    <AttachmentPanel
                        visit={row}
                        canUpload={
                            mode === 'field' &&
                            canSubmitEvidence &&
                            ['in_progress', 'correction_required'].includes(
                                row.status,
                            )
                        }
                    />
                )}
                {row.evidence &&
                    ['submitted', 'reviewed', 'completed'].includes(
                        row.status,
                    ) && (
                        <details className="border-t bg-muted/10 px-4 py-3">
                            <summary className="cursor-pointer text-xs font-semibold">
                                View submitted evidence
                            </summary>
                            <div className="mt-3">
                                <EvidenceSummary visit={row} />
                            </div>
                        </details>
                    )}
            </CardContent>
        </Card>
    );
}

export default function VisitWorkspace({
    visits,
    filters,
    summary = {},
    options,
    permissions,
    mode,
    fieldMode = false,
}: VisitWorkspaceProps & { mode: 'field' | 'review' }) {
    const { t } = useTranslation();
    const visitActions = usePage().props.authorization.actions.visits as
        | {
              view?: boolean;
              review?: boolean;
              complete?: boolean;
          }
        | undefined;
    const canViewFieldQueue = visitActions?.view === true;
    const canViewReviewQueue =
        visitActions?.review === true || visitActions?.complete === true;
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? 'all');
    const [branchId, setBranchId] = useState(filters.branchId ?? 'all');
    const title = fieldMode
        ? t('myVisits')
        : mode === 'field'
          ? t('fieldVisits')
          : t('visitReviewClose');
    const subtitle = fieldMode
        ? t('fieldQueueHint')
        : mode === 'field'
          ? 'Execute assigned work, reconcile every material, and submit complete service evidence.'
          : 'Independently review evidence, resolve exceptions, and close only audit-ready visits.';
    const chips: [string, string][] = [
        ['all', t('allWork')],
        ['ready', t('toDo')],
        ['in_progress', t('inProgressStatus')],
        ['correction_required', t('needsFix')],
        ['submitted', t('submitted')],
    ];
    const cards = useMemo(
        () =>
            mode === 'field'
                ? ([
                      [t('ready'), summary.ready ?? 0, Play],
                      [t('inProgressStatus'), summary.inProgress ?? 0, Clock3],
                      [
                          t('correctionRequired'),
                          summary.correctionRequired ?? 0,
                          RotateCcw,
                      ],
                  ] as const)
                : ([
                      [
                          t('reviewQueue'),
                          summary.awaitingReview ?? summary.submitted ?? 0,
                          ClipboardCheck,
                      ],
                      [
                          t('correctionRequired'),
                          summary.correctionRequired ?? 0,
                          RotateCcw,
                      ],
                      [
                          t('reviewed'),
                          summary.readyToComplete ?? summary.reviewed ?? 0,
                          ShieldCheck,
                      ],
                  ] as const),
        [mode, summary, t],
    );
    const apply = (page?: number) =>
        router.get(
            mode === 'field' ? '/visits' : '/visit-reviews',
            { search: search || undefined, status, branch_id: branchId, page },
            { preserveState: true, replace: true },
        );

    return (
        <div className="space-y-5 p-4 md:p-6">
            <Head title={title} />
            <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p className="text-xs font-semibold tracking-[0.18em] text-emerald-600 uppercase">
                        {fieldMode ? t('myWork') : 'Service control'}
                    </p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-tight md:text-3xl">
                        {title}
                    </h1>
                    <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                        {subtitle}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {canViewFieldQueue && !fieldMode && (
                        <Button
                            variant={mode === 'field' ? 'default' : 'outline'}
                            asChild
                        >
                            <Link href="/visits">{t('fieldQueue')}</Link>
                        </Button>
                    )}
                    {canViewReviewQueue && (
                        <Button
                            variant={mode === 'review' ? 'default' : 'outline'}
                            asChild
                        >
                            <Link href="/visit-reviews">
                                {t('reviewQueue')}
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
            {fieldMode && (
                <div
                    className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 md:mx-0 md:px-0"
                    role="tablist"
                    aria-label="Filter my visits"
                >
                    {chips.map(([value, label]) => (
                        <Button
                            key={value}
                            type="button"
                            role="tab"
                            aria-selected={status === value}
                            variant={status === value ? 'default' : 'outline'}
                            className="min-h-12 shrink-0 rounded-full px-5 text-sm"
                            onClick={() => {
                                setStatus(value);
                                router.get(
                                    '/visits',
                                    { status: value },
                                    { preserveState: true, replace: true },
                                );
                            }}
                        >
                            {label}
                        </Button>
                    ))}
                </div>
            )}
            <div className={fieldMode ? 'hidden' : 'grid gap-3 sm:grid-cols-3'}>
                {cards.map(([label, value, Icon]) => (
                    <Card key={label}>
                        <CardContent className="flex items-center gap-3 p-4">
                            <div className="rounded-lg bg-emerald-500/10 p-2 text-emerald-600">
                                <Icon className="size-5" />
                            </div>
                            <div>
                                <p className="text-2xl font-semibold tabular-nums">
                                    {value}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {label}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>
            <Card className={fieldMode ? 'hidden' : undefined}>
                <CardContent className="p-3">
                    <form
                        className="grid gap-2 md:grid-cols-[minmax(240px,1fr)_190px_190px_auto]"
                        onSubmit={(event) => {
                            event.preventDefault();
                            apply();
                        }}
                    >
                        <div className="relative">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                className="min-h-11 pl-9"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Search work order, client, site, technician…"
                            />
                        </div>
                        <Select value={status} onValueChange={setStatus}>
                            <SelectTrigger
                                className="min-h-11 w-full"
                                aria-label="Visit status"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {(mode === 'field'
                                    ? [
                                          'all',
                                          'ready',
                                          'in_progress',
                                          'correction_required',
                                          'submitted',
                                          'reviewed',
                                          'completed',
                                      ]
                                    : [
                                          'all',
                                          'submitted',
                                          'reviewed',
                                          'correction_required',
                                          'completed',
                                      ]
                                ).map((value) => (
                                    <SelectItem key={value} value={value}>
                                        {value === 'all'
                                            ? t('allStatuses')
                                            : translatedStatus(value, t)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select value={branchId} onValueChange={setBranchId}>
                            <SelectTrigger
                                className="min-h-11 w-full"
                                aria-label="Branch"
                            >
                                <SelectValue placeholder="All branches" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All branches
                                </SelectItem>
                                {(options?.branches ?? []).map((branch) => (
                                    <SelectItem
                                        key={branch.id}
                                        value={branch.id}
                                    >
                                        {branch.code} · {branch.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Button className="min-h-11" type="submit">
                            {t('apply')}
                        </Button>
                    </form>
                </CardContent>
            </Card>
            <div className="space-y-3">
                {visits.data.length ? (
                    visits.data.map((row) => (
                        <VisitCard
                            key={`${row.workOrderId}-${row.id ?? 'ready'}`}
                            row={row}
                            mode={mode}
                            permissions={permissions}
                            fieldMode={fieldMode}
                        />
                    ))
                ) : (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 py-14 text-center">
                            <ClipboardCheck className="size-8 text-muted-foreground" />
                            <h2 className="font-semibold">
                                {t('emptyVisits')}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {fieldMode
                                    ? t('nothingTodayHint')
                                    : 'Try another filter or prepare and issue a work order first.'}
                            </p>
                        </CardContent>
                    </Card>
                )}
            </div>
            {visits.meta.lastPage > 1 && (
                <div className="flex items-center justify-between gap-3">
                    <p className="text-sm text-muted-foreground">
                        Showing {visits.meta.from ?? 0}–{visits.meta.to ?? 0} of{' '}
                        {visits.meta.total}
                    </p>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Previous page"
                            disabled={visits.meta.currentPage <= 1}
                            onClick={() => apply(visits.meta.currentPage - 1)}
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Next page"
                            disabled={
                                visits.meta.currentPage >= visits.meta.lastPage
                            }
                            onClick={() => apply(visits.meta.currentPage + 1)}
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                </div>
            )}
            <div className="flex gap-3 rounded-lg border bg-muted/25 p-3 text-xs text-muted-foreground">
                <ShieldCheck className="size-4 shrink-0 text-emerald-600" />
                <p>
                    {fieldMode
                        ? t('offlineHint')
                        : 'The server checks assignment, scope, material reconciliation, independent review, and replay safety before any visit counts as complete.'}
                </p>
            </div>
        </div>
    );
}
