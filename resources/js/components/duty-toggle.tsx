import { Loader2, LocateFixed, LocateOff, LogIn, LogOut } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useDutyTracking } from '@/hooks/use-duty-tracking';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';

function sinceLabel(since: string | null, locale: string): string {
    if (!since) return '';
    return new Intl.DateTimeFormat(
        locale === 'hi' ? 'hi-IN' : locale === 'mr' ? 'mr-IN' : 'en-IN',
        { hour: 'numeric', minute: '2-digit' },
    ).format(new Date(since));
}

/**
 * The big duty switch on the technician home. Starting duty is one tap;
 * ending duty asks once, because it stops location sharing and closes the
 * day's record.
 */
export function DutyToggle({ className }: { className?: string }) {
    const duty = useDutyTracking();
    const { t, locale } = useTranslation();
    const [confirm, setConfirm] = useState(false);

    if (!duty.allowed) return null;

    const sharingText =
        duty.sharing === 'live'
            ? t('sharingLive')
            : duty.sharing === 'denied'
              ? t('sharingDenied')
              : duty.sharing === 'waiting'
                ? t('sharingWaiting')
                : t('sharingOff');

    return (
        <div
            className={cn(
                'rounded-2xl p-4 ring-1 backdrop-blur-sm',
                duty.onDuty
                    ? 'bg-lime-300/15 ring-lime-200/40'
                    : 'bg-white/10 ring-white/15',
                className,
            )}
        >
            <div className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                    <p className="flex items-center gap-2 text-sm font-semibold">
                        {duty.onDuty ? (
                            <LocateFixed className="size-4 text-lime-300" />
                        ) : (
                            <LocateOff className="size-4 text-emerald-100/70" />
                        )}
                        {duty.onDuty
                            ? `${t('onDutySince')} ${sinceLabel(duty.since, locale)}`
                            : t('offDuty')}
                    </p>
                    <p className="mt-0.5 text-xs text-emerald-100/80">
                        {duty.onDuty ? sharingText : t('dutyExplainer')}
                    </p>
                </div>
                {duty.onDuty ? (
                    <Button
                        type="button"
                        variant="secondary"
                        className="min-h-12 shrink-0 rounded-xl px-4"
                        disabled={duty.busy}
                        onClick={() => setConfirm(true)}
                    >
                        {duty.busy ? (
                            <Loader2 className="animate-spin" />
                        ) : (
                            <LogOut />
                        )}
                        {t('endDuty')}
                    </Button>
                ) : (
                    <Button
                        type="button"
                        className="min-h-12 shrink-0 rounded-xl bg-lime-300 px-4 text-emerald-950 hover:bg-lime-200"
                        disabled={duty.busy}
                        onClick={() => void duty.start()}
                    >
                        {duty.busy ? (
                            <Loader2 className="animate-spin" />
                        ) : (
                            <LogIn />
                        )}
                        {t('startDuty')}
                    </Button>
                )}
            </div>
            <Dialog open={confirm} onOpenChange={setConfirm}>
                <DialogContent className="max-w-sm">
                    <DialogHeader>
                        <DialogTitle>{t('endDuty')}?</DialogTitle>
                        <DialogDescription>
                            {t('endDutyHint')}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="outline"
                            className="min-h-11"
                            onClick={() => setConfirm(false)}
                        >
                            {t('keepWorking')}
                        </Button>
                        <Button
                            className="min-h-11"
                            onClick={() => {
                                setConfirm(false);
                                void duty.end();
                            }}
                        >
                            <LogOut /> {t('endDuty')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

/** Small header chip so the technician always sees whether location is being shared. */
export function DutyChip() {
    const duty = useDutyTracking();
    const { t } = useTranslation();

    if (!duty.allowed || !duty.onDuty) return null;

    return (
        <span
            className="hidden h-9 items-center gap-1.5 rounded-full border border-lime-300/50 bg-lime-300/15 px-3 text-xs font-medium text-emerald-900 sm:flex dark:text-lime-200"
            title={t('sharingLive')}
        >
            <span className="live-dot" aria-hidden="true" />
            {t('onDuty')}
        </span>
    );
}
