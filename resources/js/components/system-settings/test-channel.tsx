import { CheckCircle2, Send, XCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { api } from '@/lib/api';
import { Button, Input, Spinner } from '@tailux/components/ui';

type TestResult = { ok: boolean; message: string };

/**
 * "Send test" for a communication channel: sends one real message through
 * the SAVED settings and shows exactly what happened — the same error the
 * mail server or service returned, not a generic "failed".
 */
export function TestChannel({
    channel,
    label,
    withRecipient = false,
}: {
    channel: 'email' | 'slack' | 'sms' | 'whatsapp' | 'telegram';
    label: string;
    /** Email only: lets the admin pick who receives it (defaults to themselves). */
    withRecipient?: boolean;
}) {
    const [to, setTo] = useState('');
    const [testing, setTesting] = useState(false);
    const [result, setResult] = useState<TestResult | null>(null);

    async function handleTest() {
        setTesting(true);
        setResult(null);

        try {
            const { data } = await api.post<{ data: TestResult }>(
                `/settings/system/communications/${channel}/test`,
                withRecipient && to ? { to } : {},
                { silent: true },
            );
            setResult(data);
            (data.ok ? toast.success : toast.error)(data.ok ? `${label} test succeeded.` : `${label} test failed.`);
        } catch (error) {
            const message = error instanceof Error ? error.message : 'The test could not be started.';
            setResult({ ok: false, message });
            toast.error(message);
        } finally {
            setTesting(false);
        }
    }

    return (
        <div className="dark:bg-dark-800 mt-4 rounded-xl bg-gray-50 p-4">
            <p className="dark:text-dark-300 text-xs text-gray-500">
                Sends one real message using the settings you have <strong>saved</strong> — save your changes above first.
            </p>

            <div className="mt-3 flex flex-wrap items-end gap-3">
                {withRecipient && (
                    <Input
                        label="Send to (optional)"
                        type="email"
                        placeholder="Defaults to your own email"
                        className="w-72"
                        value={to}
                        onChange={(event) => setTo(event.target.value)}
                    />
                )}
                <Button variant="outlined" className="gap-2" disabled={testing} onClick={handleTest}>
                    {testing ? <Spinner className="size-4" /> : <Send className="size-4" />}
                    Send test {label.toLowerCase()}
                </Button>
            </div>

            {result && (
                <div
                    className={
                        result.ok
                            ? 'bg-success/10 text-success-darker dark:text-success-lighter mt-3 flex items-start gap-2 rounded-lg p-3 text-sm'
                            : 'bg-error/10 text-error-darker dark:text-error-lighter mt-3 flex items-start gap-2 rounded-lg p-3 text-sm'
                    }
                >
                    {result.ok ? <CheckCircle2 className="mt-0.5 size-4 shrink-0" /> : <XCircle className="mt-0.5 size-4 shrink-0" />}
                    <span className="break-words">{result.message}</span>
                </div>
            )}
        </div>
    );
}
