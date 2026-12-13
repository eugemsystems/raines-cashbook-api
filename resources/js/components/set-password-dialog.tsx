import { Check, Copy, Eye, EyeOff, Wand2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { ApiError } from '@/lib/api';
import { Button, Input, Spinner } from '@tailux/components/ui';

const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%^&*-_';

/** A random password from the browser's crypto source, guaranteed to mix cases, digits and symbols. */
function generatePassword(length = 18): string {
    const bytes = crypto.getRandomValues(new Uint32Array(length));
    let password = Array.from(bytes, (byte) => ALPHABET[byte % ALPHABET.length]).join('');

    if (!/[a-z]/.test(password) || !/[A-Z]/.test(password) || !/\d/.test(password) || !/[^A-Za-z0-9]/.test(password)) {
        password = `${password.slice(0, length - 4)}aZ7!`;
    }

    return password;
}

/**
 * Set someone's password directly. The admin picks (or generates) it and has
 * to pass it on, so it is shown in plain text here — the user is signed out
 * everywhere and told their password changed as soon as it is saved.
 */
export function SetPasswordDialog({
    open,
    onOpenChange,
    userName,
    onSubmit,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    userName: string;
    onSubmit: (password: string, confirmation: string) => Promise<void>;
}) {
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const [visible, setVisible] = useState(false);
    const [copied, setCopied] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function reset() {
        setPassword('');
        setConfirmation('');
        setVisible(false);
        setCopied(false);
        setError(null);
    }

    function handleGenerate() {
        const generated = generatePassword();
        setPassword(generated);
        setConfirmation(generated);
        setVisible(true);
        setCopied(false);
    }

    async function handleCopy() {
        try {
            await navigator.clipboard.writeText(password);
            setCopied(true);
            toast.success('Password copied.');
        } catch {
            toast.error('Could not copy — select the text and copy it manually.');
        }
    }

    async function handleSubmit(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setError(null);

        try {
            await onSubmit(password, confirmation);
            reset();
            onOpenChange(false);
        } catch (err) {
            if (err instanceof ApiError) {
                setError(err.fieldError('password') ?? err.message);
            } else {
                throw err;
            }
        } finally {
            setProcessing(false);
        }
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                onOpenChange(next);
                if (!next) {
                    reset();
                }
            }}
        >
            <DialogContent>
                <DialogTitle>Set a password for {userName}</DialogTitle>
                <DialogDescription>
                    They&apos;re signed out everywhere and emailed that their password changed. You&apos;ll need to
                    pass the new password on to them yourself.
                </DialogDescription>

                <form onSubmit={handleSubmit} className="space-y-4">
                    <Input
                        label="New password"
                        type={visible ? 'text' : 'password'}
                        autoComplete="new-password"
                        value={password}
                        onChange={(event) => setPassword(event.target.value)}
                        error={error ?? undefined}
                        suffix={
                            <button
                                type="button"
                                onClick={() => setVisible((current) => !current)}
                                className="cursor-pointer text-gray-500"
                                aria-label={visible ? 'Hide password' : 'Show password'}
                            >
                                {visible ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                            </button>
                        }
                    />
                    <Input
                        label="Confirm password"
                        type={visible ? 'text' : 'password'}
                        autoComplete="new-password"
                        value={confirmation}
                        onChange={(event) => setConfirmation(event.target.value)}
                    />

                    <div className="flex flex-wrap gap-2">
                        <Button type="button" variant="outlined" className="gap-2" onClick={handleGenerate}>
                            <Wand2 className="size-4" />
                            Generate a strong password
                        </Button>
                        {password && (
                            <Button type="button" variant="flat" className="gap-2" onClick={handleCopy}>
                                {copied ? <Check className="size-4" /> : <Copy className="size-4" />}
                                {copied ? 'Copied' : 'Copy'}
                            </Button>
                        )}
                    </div>

                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="outlined" disabled={processing}>
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button type="submit" color="primary" disabled={processing || !password}>
                            {processing && <Spinner className="size-4" />}
                            Set password
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
