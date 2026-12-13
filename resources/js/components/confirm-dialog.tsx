import { AlertTriangle } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import clsx from 'clsx';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Button, Spinner } from '@tailux/components/ui';
import type { ActionTone } from '@/components/action-icon';

const ICON_TONES: Record<ActionTone, string> = {
    danger: 'bg-error/10 text-error',
    success: 'bg-success/10 text-success',
    warning: 'bg-warning/15 text-warning-darker',
    info: 'bg-info/10 text-info',
    primary: 'bg-primary-500/10 text-primary-600',
    neutral: 'bg-gray-100 text-gray-600',
    orange: 'bg-orange-500/10 text-orange-600',
    purple: 'bg-purple-500/10 text-purple-600',
    pink: 'bg-pink-500/10 text-pink-600',
    teal: 'bg-teal-500/10 text-teal-600',
    indigo: 'bg-indigo-500/10 text-indigo-600',
    cyan: 'bg-cyan-500/10 text-cyan-600',
    rose: 'bg-rose-500/10 text-rose-600',
};

/**
 * "Are you sure?" gate for anything that acts on someone else's account —
 * nothing runs until the person explicitly confirms, so a stray click can't
 * trigger it.
 */
export function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    tone = 'danger',
    icon: Icon = AlertTriangle,
    processing = false,
    onConfirm,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    confirmLabel: string;
    tone?: ActionTone;
    icon?: LucideIcon;
    processing?: boolean;
    onConfirm: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <div className="flex items-start gap-4">
                    <div className={clsx('flex size-11 shrink-0 items-center justify-center rounded-xl', ICON_TONES[tone])}>
                        <Icon className="size-5" />
                    </div>
                    <div className="min-w-0">
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription className="mt-1">{description}</DialogDescription>
                    </div>
                </div>

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="outlined" disabled={processing}>
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        color={tone === 'danger' ? 'error' : tone === 'success' ? 'success' : tone === 'warning' ? 'warning' : 'primary'}
                        disabled={processing}
                        onClick={onConfirm}
                    >
                        {processing && <Spinner className="size-4" />}
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
