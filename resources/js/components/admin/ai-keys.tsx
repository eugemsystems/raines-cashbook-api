import { KeyRound, Plus, RefreshCw, RotateCcw, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { api } from '@/lib/api';
import { Badge, Button, Card, Input, Select, Spinner, Switch } from '@tailux/components/ui';

type Key = {
    id: string | null;
    provider: string;
    label: string;
    ending: string;
    is_active: boolean;
    rest_until: string | null;
    last_error: string | null;
    uses_today: number;
    last_used_at: string | null;
    from_settings: boolean;
};

const muted = 'dark:text-dark-300 text-xs text-gray-500';
const strong = 'dark:text-dark-100 text-gray-800';
const when = (v: string) => new Date(v).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });

function problem(e: unknown, fallback: string): string {
    const err = e as { status?: number; message?: string };

    return err?.status === 423 ? 'Your admin session needs a fresh password confirmation. Reload the page, confirm your password, and try again.' : err?.message || fallback;
}

/** Several keys per provider: each question goes to the key used least today, and a key that reaches its limit rests. */
export function AiKeys() {
    const [rows, setRows] = useState<Key[]>([]);
    const [providers, setProviders] = useState<Record<string, string>>({});
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [adding, setAdding] = useState(false);
    const [draft, setDraft] = useState({ provider: 'gemini', label: '', key: '' });
    const [removing, setRemoving] = useState<Key | null>(null);

    const load = useCallback(async () => {
        try {
            const r = await api.get<{ data: Key[]; meta: { providers: Record<string, string> } }>('/admin/ai-keys');
            setRows(r.data);
            setProviders(r.meta.providers);
            setError(null);
        } catch (e) {
            setError(problem(e, 'Could not load the keys.'));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => void load(), [load]);

    const add = async () => {
        setBusy(true);

        try {
            await api.post('/admin/ai-keys', draft);
            setDraft({ provider: draft.provider, label: '', key: '' });
            setAdding(false);
            await load();
        } catch (e) {
            setError(problem(e, 'Could not add the key.'));
        } finally {
            setBusy(false);
        }
    };

    const change = async (k: Key, body: Record<string, unknown>) => {
        try {
            await api.patch(`/admin/ai-keys/${k.id}`, body);
            await load();
        } catch (e) {
            setError(problem(e, 'Could not change the key.'));
        }
    };

    const remove = async () => {
        if (!removing) {
            return;
        }

        setBusy(true);

        try {
            await api.delete(`/admin/ai-keys/${removing.id}`);
            await load();
        } catch (e) {
            setError(problem(e, 'Could not delete the key.'));
        } finally {
            setBusy(false);
            setRemoving(null);
        }
    };

    const state = (k: Key) => {
        if (!k.is_active) {
            return <Badge color="neutral">Off</Badge>;
        }

        if (k.rest_until) {
            return <Badge color="warning">Resting until {when(k.rest_until)}</Badge>;
        }

        return <Badge color="success">Ready</Badge>;
    };

    return (
        <Card className="space-y-4 p-5">
            <ConfirmDialog
                open={removing !== null}
                onOpenChange={(open) => !open && setRemoving(null)}
                title={`Delete ${removing?.label ?? 'this key'}?`}
                description="Questions stop using it straight away. To pause it instead, switch it off."
                confirmLabel="Delete key"
                tone="danger"
                icon={Trash2}
                processing={busy}
                onConfirm={() => void remove()}
            />
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className={`${strong} flex items-center gap-2 text-base font-semibold`}>
                        <KeyRound className="size-4" /> API keys
                    </h2>
                    <p className={`${muted} mt-1 max-w-2xl`}>
                        Add several keys for a provider and requests are spread across them: each goes to the key used least today. When a key reaches its limit it
                        rests, and the next key answers straight away. Free limits are counted per Google Cloud project, so keys only add capacity when each comes from a
                        different project. One chat question can use several requests (reading your data, then answering), so it may show on more than one key.
                    </p>
                </div>
                <div className="flex gap-2">
                    <Button variant="outlined" className="gap-2" onClick={() => void load()}>
                        <RefreshCw className="size-4" />
                        Refresh
                    </Button>
                    <Button color="primary" className="gap-2" onClick={() => setAdding(true)}>
                        <Plus className="size-4" />
                        Add key
                    </Button>
                </div>
            </div>

            {error && (
                <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
                    {error}
                </div>
            )}

            {adding && (
                <div className="dark:border-dark-500 grid gap-3 rounded-lg border border-gray-200 p-4 sm:grid-cols-[180px_1fr_2fr_auto] sm:items-end">
                    <Select label="Provider" value={draft.provider} onChange={(e) => setDraft({ ...draft, provider: e.target.value })} data={Object.entries(providers).map(([value, label]) => ({ value, label }))} />
                    <Input label="Name (optional)" placeholder="For example: Project 2" value={draft.label} onChange={(e) => setDraft({ ...draft, label: e.target.value })} />
                    <Input label="API key" type="password" autoComplete="off" value={draft.key} onChange={(e) => setDraft({ ...draft, key: e.target.value.trim() })} />
                    <div className="flex gap-2">
                        <Button variant="outlined" onClick={() => setAdding(false)}>
                            Cancel
                        </Button>
                        <Button color="primary" disabled={busy || draft.key.length < 10} onClick={() => void add()}>
                            {busy ? 'Saving…' : 'Save'}
                        </Button>
                    </div>
                </div>
            )}

            {loading ? (
                <div className="flex justify-center py-8">
                    <Spinner />
                </div>
            ) : rows.length === 0 ? (
                <p className={muted}>No keys yet. Press Add key, or enter one in the fields below.</p>
            ) : (
                <div className="dark:divide-dark-500 divide-y divide-gray-200">
                    {rows.map((k) => (
                        <div key={k.id ?? `${k.provider}-${k.ending}`} className="flex flex-wrap items-center gap-3 py-3">
                            <div className="min-w-0 flex-1">
                                <p className={`${strong} text-sm font-medium`}>
                                    {k.label} <span className={muted}>· {providers[k.provider] ?? k.provider} · ends in {k.ending}</span>
                                </p>
                                <p className={muted}>
                                    {k.uses_today} {k.uses_today === 1 ? 'request' : 'requests'} today
                                    {k.last_used_at ? ` · last used ${when(k.last_used_at)}` : ''}
                                    {k.last_error ? ` · ${k.last_error}` : ''}
                                    {k.from_settings ? ' · change it in the fields below' : ''}
                                </p>
                            </div>
                            {state(k)}
                            {!k.from_settings && (
                                <div className="flex items-center gap-2">
                                    {k.rest_until && (
                                        <Button variant="outlined" className="gap-1" onClick={() => void change(k, { retry: true })}>
                                            <RotateCcw className="size-4" />
                                            Try now
                                        </Button>
                                    )}
                                    <Switch label="On" checked={k.is_active} onChange={(e) => void change(k, { is_active: e.target.checked })} />
                                    <Button variant="outlined" color="error" isIcon aria-label={`Delete ${k.label}`} onClick={() => setRemoving(k)}>
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                            )}
                        </div>
                    ))}
                </div>
            )}
        </Card>
    );
}
