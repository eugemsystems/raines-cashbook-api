import { Head } from '@inertiajs/react';
import { Code2, Plus, RefreshCw, Save, ShieldAlert, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { api } from '@/lib/api';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Badge, Button, Card, Input, Select, Spinner, Switch, Textarea } from '@tailux/components/ui';

type Placement = 'head' | 'body';
type Pages = 'home' | 'website' | 'everywhere';
type SiteScript = {
    id: string;
    name: string;
    code: string;
    placement: Placement;
    pages: Pages;
    needs_consent: boolean;
    is_enabled: boolean;
    sort: number;
    updated_at: string | null;
    updated_by: string | null;
};
type Meta = { placements: Record<Placement, string>; pages: Record<Pages, string> };
type Draft = Omit<SiteScript, 'id' | 'updated_at' | 'updated_by'>;

const BLANK: Draft = { name: '', code: '', placement: 'body', pages: 'home', needs_consent: true, is_enabled: true, sort: 0 };
const when = (value: string | null) => (value ? new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : '—');
const muted = 'dark:text-dark-300 text-xs text-gray-500';
const strong = 'dark:text-dark-100 text-gray-800';
const options = (entries: [string, string][]) => entries.map(([value, label]) => ({ value, label }));

function problem(e: unknown, fallback: string): string {
    const err = e as { status?: number; message?: string };

    if (err?.status === 423) {
        return 'Your admin session needs a fresh password confirmation. Reload the page, confirm your password, and save again.';
    }

    return err?.message || fallback;
}

/**
 * Code pasted here, such as a chat widget, is added to the customer website within about a minute, without
 * rebuilding it. It runs in every visitor's browser, so paste only code from providers you trust.
 */
export default function SiteScripts() {
    const [rows, setRows] = useState<SiteScript[]>([]);
    const [meta, setMeta] = useState<Meta | null>(null);
    const [openId, setOpenId] = useState<string | 'new' | null>(null);
    const [draft, setDraft] = useState<Draft>(BLANK);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [confirmDelete, setConfirmDelete] = useState(false);

    const load = useCallback(async () => {
        try {
            const response = await api.get<{ data: SiteScript[]; meta: Meta }>('/admin/site-scripts');
            setRows(response.data);
            setMeta(response.meta);
            setError(null);
        } catch (e) {
            setError(problem(e, 'Could not load the scripts.'));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => void load(), [load]);

    const open = openId === 'new' ? null : (rows.find((r) => r.id === openId) ?? null);

    const pick = (id: string | 'new') => {
        const row = rows.find((r) => r.id === id);
        setOpenId(id);
        setNotice(null);
        setDraft(row ? { name: row.name, code: row.code, placement: row.placement, pages: row.pages, needs_consent: row.needs_consent, is_enabled: row.is_enabled, sort: row.sort } : BLANK);
    };

    const save = async () => {
        setBusy(true);
        setNotice(null);

        try {
            const response = open
                ? await api.patch<{ data: SiteScript }>(`/admin/site-scripts/${open.id}`, draft)
                : await api.post<{ data: SiteScript }>('/admin/site-scripts', draft);
            setRows((previous) => (open ? previous.map((r) => (r.id === open.id ? response.data : r)) : [...previous, response.data]));
            setOpenId(response.data.id);
            setError(null);
            setNotice(draft.is_enabled ? 'Saved. The website shows the change within about a minute.' : 'Saved. This script is switched off, so the website does not load it.');
        } catch (e) {
            setError(problem(e, 'Could not save the script.'));
        } finally {
            setBusy(false);
        }
    };

    const remove = async () => {
        if (!open) {
            return;
        }

        setBusy(true);

        try {
            await api.delete(`/admin/site-scripts/${open.id}`);
            setRows((previous) => previous.filter((r) => r.id !== open.id));
            setOpenId(null);
            setNotice(`${open.name} deleted.`);
        } catch (e) {
            setError(problem(e, 'Could not delete the script.'));
        } finally {
            setBusy(false);
            setConfirmDelete(false);
        }
    };

    return (
        <>
            <Head title="Website scripts" />
            <ConfirmDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                title={`Delete ${open?.name ?? 'this script'}?`}
                description="The website stops loading it within about a minute. To pause it instead, switch it off and keep the code."
                confirmLabel="Delete script"
                tone="danger"
                icon={Trash2}
                processing={busy}
                onConfirm={() => void remove()}
            />

            <div className="space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className={`${strong} text-xl font-semibold`}>Website scripts</h1>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                            Paste code from a provider, such as a chat widget, and the website adds it to its pages. No rebuild is needed.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button variant="outlined" className="gap-2" onClick={() => void load()}>
                            <RefreshCw className="size-4" />
                            Refresh
                        </Button>
                        <Button color="primary" className="gap-2" onClick={() => pick('new')}>
                            <Plus className="size-4" />
                            Add script
                        </Button>
                    </div>
                </div>

                <div className="flex gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                    <ShieldAlert className="mt-0.5 size-5 shrink-0" />
                    <p>
                        Code here runs in every visitor&apos;s browser and can read what they type on the page. Paste only code from providers you trust, and keep
                        &quot;Wait for cookie consent&quot; on for anything that tracks visitors or sets its own cookies, such as chat widgets and analytics. Add the
                        provider to the Service Providers legal page too.
                    </p>
                </div>

                {error && (
                    <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
                        {error}
                    </div>
                )}
                {notice && (
                    <div role="status" className="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
                        {notice}
                    </div>
                )}

                {loading ? (
                    <div className="flex justify-center py-16">
                        <Spinner />
                    </div>
                ) : (
                    <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                        <Card className="dark:divide-dark-500 divide-y divide-gray-200 overflow-hidden">
                            {rows.length === 0 && (
                                <div className="p-8 text-center">
                                    <Code2 className="mx-auto size-8 text-gray-400" />
                                    <p className={`${strong} mt-3 font-medium`}>No scripts yet</p>
                                    <p className={`${muted} mt-1`}>Press Add script and paste the code your chat or analytics provider gave you.</p>
                                </div>
                            )}
                            {rows.map((r) => (
                                <button
                                    key={r.id}
                                    type="button"
                                    onClick={() => pick(r.id)}
                                    className={`dark:hover:bg-dark-600 flex w-full items-start gap-3 p-4 text-left hover:bg-gray-50 ${openId === r.id ? 'bg-primary-50 dark:bg-dark-600' : ''}`}
                                >
                                    <Code2 className="text-primary-600 mt-0.5 size-4 shrink-0" />
                                    <span className="min-w-0 flex-1">
                                        <span className={`${strong} block text-sm font-medium`}>{r.name}</span>
                                        <span className={muted}>
                                            {meta?.pages[r.pages] ?? r.pages} · {r.needs_consent ? 'after cookie consent' : 'always'}
                                        </span>
                                    </span>
                                    <Badge color={r.is_enabled ? 'success' : 'neutral'}>{r.is_enabled ? 'On' : 'Off'}</Badge>
                                </button>
                            ))}
                        </Card>

                        {openId !== null && (
                            <Card className="space-y-4 p-5">
                                <div className="flex items-start justify-between gap-3">
                                    <h2 className={`${strong} text-base font-semibold`}>{open ? open.name : 'New script'}</h2>
                                    {open && (
                                        <p className={muted}>
                                            Changed {when(open.updated_at)}
                                            {open.updated_by ? ` by ${open.updated_by}` : ''}
                                        </p>
                                    )}
                                </div>

                                <Input label="Name" placeholder="For example: Chat widget" value={draft.name} onChange={(e) => setDraft({ ...draft, name: e.target.value })} />
                                <Textarea
                                    label="Code"
                                    rows={10}
                                    className="font-mono text-[13px]"
                                    placeholder={'<script src="https://example-chat.com/widget.js" data-id="..." async></script>'}
                                    value={draft.code}
                                    onChange={(e) => setDraft({ ...draft, code: e.target.value })}
                                />
                                <p className={muted}>Paste the code exactly as the provider gives it, including the &lt;script&gt; tags.</p>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Select label="Show on" value={draft.pages} onChange={(e) => setDraft({ ...draft, pages: e.target.value as Pages })} data={options(Object.entries(meta?.pages ?? {}))} />
                                    <Select label="Where in the page" value={draft.placement} onChange={(e) => setDraft({ ...draft, placement: e.target.value as Placement })} data={options(Object.entries(meta?.placements ?? {}))} />
                                </div>

                                <div className="flex flex-col gap-3">
                                    <Switch
                                        label="Wait for cookie consent (load only after the visitor presses Accept all)"
                                        checked={draft.needs_consent}
                                        onChange={(e) => setDraft({ ...draft, needs_consent: e.target.checked })}
                                    />
                                    <Switch label="Switched on" checked={draft.is_enabled} onChange={(e) => setDraft({ ...draft, is_enabled: e.target.checked })} />
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    {open ? (
                                        <Button variant="outlined" color="error" className="gap-2" disabled={busy} onClick={() => setConfirmDelete(true)}>
                                            <Trash2 className="size-4" />
                                            Delete
                                        </Button>
                                    ) : (
                                        <span />
                                    )}
                                    <Button color="primary" className="gap-2" disabled={busy || !draft.name.trim() || !draft.code.trim()} onClick={() => void save()}>
                                        <Save className="size-4" />
                                        {busy ? 'Saving…' : 'Save'}
                                    </Button>
                                </div>
                            </Card>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}
