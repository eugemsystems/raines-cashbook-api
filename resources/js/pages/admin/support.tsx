import { Head } from '@inertiajs/react';
import { ArrowLeft, Download, Lock, Paperclip, RefreshCw, Send, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { ApiError, api } from '@/lib/api';
import { index } from '@/routes/admin/support';
import { Badge, Button, Card, Checkbox, Input, Select, Spinner, Textarea } from '@tailux/components/ui';

type Status = 'open' | 'pending' | 'resolved' | 'closed';
type Priority = 'low' | 'normal' | 'high';
type TicketFile = { id: string; name: string; size: number };
type Message = { id: number; from: 'staff' | 'customer'; author: string | null; internal: boolean; body: string; files: TicketFile[]; created_at: string };
type Ticket = {
    id: string;
    subject: string;
    category: string;
    status: Status;
    priority: Priority;
    user: { id: string; name: string; email: string };
    business: { id: string; name: string } | null;
    assigned_to: string | null;
    last_reply_at: string | null;
    created_at: string;
    messages?: Message[];
};
type Meta = {
    counts: Record<Status, number>;
    categories: Record<string, string>;
    agents: { id: string; name: string }[];
    me: string;
    files: { max: number; max_mb: number; extensions: string[] };
};
type Filters = { status: string; priority: string; category: string; assigned: string; search: string };

// "open" means the customer is waiting for us; "pending" means we are waiting for the customer.
const STATUS: Record<Status, { label: string; color: 'warning' | 'info' | 'success' | 'neutral' }> = {
    open: { label: 'Needs reply', color: 'warning' },
    pending: { label: 'Waiting on customer', color: 'info' },
    resolved: { label: 'Resolved', color: 'success' },
    closed: { label: 'Closed', color: 'neutral' },
};
const PRIORITY: Record<Priority, { label: string; color: 'error' | 'info' | 'neutral' }> = {
    high: { label: 'High', color: 'error' },
    normal: { label: 'Normal', color: 'info' },
    low: { label: 'Low', color: 'neutral' },
};

const options = (all: string, entries: [string, string][]) => [{ value: '', label: all }, ...entries.map(([value, label]) => ({ value, label }))];
const when = (value: string | null) => (value ? new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : '—');
const size = (bytes: number) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
const muted = 'dark:text-dark-300 text-xs text-gray-500';
const strong = 'dark:text-dark-100 text-gray-800';

export default function Support() {
    const [filters, setFilters] = useState<Filters>({ status: '', priority: '', category: '', assigned: '', search: '' });
    const [tickets, setTickets] = useState<Ticket[]>([]);
    const [meta, setMeta] = useState<Meta | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [openId, setOpenId] = useState<string | null>(() => (typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('ticket')));

    const load = useCallback(async () => {
        const query = new URLSearchParams(Object.entries(filters).filter(([, v]) => v !== '')).toString();

        try {
            const response = await api.get<{ data: Ticket[]; meta: Meta }>(`/admin/support/tickets${query ? `?${query}` : ''}`);
            setTickets(response.data);
            setMeta(response.meta);
            setError(null);
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Could not load tickets.');
        } finally {
            setLoading(false);
        }
    }, [filters]);

    // Wait a moment after typing before searching.
    useEffect(() => {
        const timer = window.setTimeout(() => void load(), 250);

        return () => window.clearTimeout(timer);
    }, [load]);

    const set = (values: Partial<Filters>) => setFilters((previous) => ({ ...previous, ...values }));

    return (
        <>
            <Head title="Support tickets" />

            <div className="space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className={`${strong} text-xl font-semibold`}>Support tickets</h1>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Answer customers, share files, leave internal notes and close tickets.</p>
                    </div>
                    <Button variant="outlined" className="gap-2" onClick={() => void load()}>
                        <RefreshCw className="size-4" />
                        Refresh
                    </Button>
                </div>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {(Object.keys(STATUS) as Status[]).map((status) => (
                        <button key={status} type="button" onClick={() => set({ status: filters.status === status ? '' : status })} className="text-left" aria-pressed={filters.status === status}>
                            <Card className={`p-4 ${filters.status === status ? 'ring-primary-500 ring-2' : ''}`}>
                                <p className={muted}>{STATUS[status].label}</p>
                                <p className={`${strong} mt-1 text-2xl font-semibold`}>{meta?.counts[status] ?? '–'}</p>
                            </Card>
                        </button>
                    ))}
                </div>

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Input label="Search" placeholder="Subject, name or email" value={filters.search} onChange={(e) => set({ search: e.target.value })} />
                    <Select label="Priority" value={filters.priority} onChange={(e) => set({ priority: e.target.value })} data={options('All priorities', Object.entries(PRIORITY).map(([k, v]) => [k, v.label]))} />
                    <Select label="Topic" value={filters.category} onChange={(e) => set({ category: e.target.value })} data={options('All topics', Object.entries(meta?.categories ?? {}))} />
                    <Select label="Assigned" value={filters.assigned} onChange={(e) => set({ assigned: e.target.value })} data={options('Anyone', [['me', 'Assigned to me'], ['none', 'Unassigned']])} />
                </div>

                {error && (
                    <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
                        {error}
                    </div>
                )}

                <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                    <Card className={`divide-y divide-gray-200 overflow-hidden dark:divide-dark-500 ${openId ? 'hidden xl:block' : ''}`}>
                        {loading ? (
                            <div className="flex justify-center p-8"><Spinner /></div>
                        ) : tickets.length === 0 ? (
                            <p className="dark:text-dark-300 p-8 text-center text-sm text-gray-500">No tickets match.</p>
                        ) : (
                            tickets.map((ticket) => (
                                <button key={ticket.id} type="button" onClick={() => setOpenId(ticket.id)} className={`dark:hover:bg-dark-600 block w-full p-4 text-left hover:bg-gray-50 ${openId === ticket.id ? 'dark:bg-dark-600 bg-gray-100' : ''}`}>
                                    <div className="flex items-start justify-between gap-3">
                                        <p className={`${strong} min-w-0 truncate text-sm font-medium`}>{ticket.subject}</p>
                                        <Badge variant="soft" color={STATUS[ticket.status].color} className="shrink-0 whitespace-nowrap">{STATUS[ticket.status].label}</Badge>
                                    </div>
                                    <p className={`${muted} mt-1 truncate`}>{ticket.user.name} · {ticket.business?.name ?? ticket.user.email}</p>
                                    <div className="mt-2 flex items-center gap-2">
                                        <Badge variant="outlined" color={PRIORITY[ticket.priority].color}>{PRIORITY[ticket.priority].label}</Badge>
                                        <span className={muted}>{meta?.categories[ticket.category] ?? ticket.category} · {when(ticket.last_reply_at ?? ticket.created_at)}</span>
                                    </div>
                                </button>
                            ))
                        )}
                    </Card>

                    {openId && meta ? (
                        <Thread key={openId} id={openId} meta={meta} onBack={() => setOpenId(null)} onChanged={() => void load()} />
                    ) : (
                        <Card className="dark:text-dark-300 hidden p-10 text-center text-sm text-gray-500 xl:block">Choose a ticket to read it.</Card>
                    )}
                </div>
            </div>
        </>
    );
}

function Thread({ id, meta, onBack, onChanged }: { id: string; meta: Meta; onBack: () => void; onChanged: () => void }) {
    const [ticket, setTicket] = useState<Ticket | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [body, setBody] = useState('');
    const [internal, setInternal] = useState(false);
    const [files, setFiles] = useState<File[]>([]);
    const [sending, setSending] = useState(false);
    const picker = useRef<HTMLInputElement>(null);

    useEffect(() => {
        api.get<{ data: Ticket }>(`/admin/support/tickets/${id}`)
            .then((response) => setTicket(response.data))
            .catch((e) => setError(e instanceof Error ? e.message : 'Could not open the ticket.'));
    }, [id]);

    async function change(values: Record<string, string | null>) {
        try {
            const response = await api.patch<{ data: Ticket }>(`/admin/support/tickets/${id}`, values, { successMessage: 'Ticket updated.' });
            setTicket(response.data);
            onChanged();
        } catch {
            // The API client has already shown the reason.
        }
    }

    async function send(e: FormEvent) {
        e.preventDefault();
        setSending(true);
        setError(null);

        const form = new FormData();
        form.append('body', body);
        form.append('internal', internal ? '1' : '0');
        files.forEach((file) => form.append('files[]', file));

        try {
            const response = await api.post<{ data: Ticket }>(`/admin/support/tickets/${id}/messages`, form, { silent: true, successMessage: internal ? 'Note saved.' : 'Reply sent.' });
            setTicket(response.data);
            setBody('');
            setFiles([]);
            onChanged();
        } catch (err) {
            const first = err instanceof ApiError && err.validationErrors ? Object.values(err.validationErrors)[0]?.[0] : null;
            setError(first ?? (err instanceof ApiError && err.status === 413 ? 'The files are too large to upload.' : err instanceof Error ? err.message : 'Could not send.'));
        } finally {
            setSending(false);
        }
    }

    if (!ticket) {
        return (
            <Card className="p-8">
                {error ? <p className="text-sm text-red-600">{error} <button type="button" className="underline" onClick={onBack}>Back</button></p> : <div className="flex justify-center"><Spinner /></div>}
            </Card>
        );
    }

    const agents = meta.agents.map((agent) => [agent.id, agent.id === meta.me ? `${agent.name} (me)` : agent.name] as [string, string]);

    return (
        <Card className="space-y-4 p-4 sm:p-5">
            <div className="flex items-start gap-3">
                <Button variant="outlined" className="gap-1 xl:hidden" onClick={onBack}>
                    <ArrowLeft className="size-4" />
                    Back
                </Button>
                <div className="min-w-0">
                    <h2 className={`${strong} text-lg font-semibold break-words`}>{ticket.subject}</h2>
                    <p className={muted}>
                        {ticket.user.name} · <a className="underline" href={`mailto:${ticket.user.email}`}>{ticket.user.email}</a>
                        {ticket.business ? ` · ${ticket.business.name}` : ''} · {meta.categories[ticket.category] ?? ticket.category} · opened {when(ticket.created_at)}
                    </p>
                </div>
            </div>

            <div className="grid gap-3 sm:grid-cols-3">
                <Select label="Status" value={ticket.status} onChange={(e) => void change({ status: e.target.value })} data={Object.entries(STATUS).map(([value, s]) => ({ value, label: s.label }))} />
                <Select label="Priority" value={ticket.priority} onChange={(e) => void change({ priority: e.target.value })} data={Object.entries(PRIORITY).map(([value, p]) => ({ value, label: p.label }))} />
                <Select label="Assigned to" value={ticket.assigned_to ?? ''} onChange={(e) => void change({ assigned_to: e.target.value || null })} data={options('Unassigned', agents)} />
            </div>

            <ol className="max-h-[55vh] space-y-3 overflow-y-auto">
                {(ticket.messages ?? []).map((message) => (
                    <li
                        key={message.id}
                        className={`rounded-lg border p-3 ${message.internal ? 'border-amber-300 bg-amber-50 dark:border-amber-500/40 dark:bg-amber-500/10' : message.from === 'staff' ? 'border-primary-200 bg-primary-50 dark:border-primary-500/30 dark:bg-primary-500/10 sm:ml-8' : 'dark:border-dark-500 border-gray-200 sm:mr-8'}`}
                    >
                        <p className={`${muted} flex flex-wrap items-center gap-1`}>
                            {message.internal && <Lock className="size-3" />}
                            <strong>{message.author ?? 'Removed user'}</strong> · {message.internal ? 'Internal note' : message.from === 'staff' ? 'Support' : 'Customer'} · {when(message.created_at)}
                        </p>
                        {message.body && <p className={`${strong} mt-1 text-sm break-words whitespace-pre-wrap`}>{message.body}</p>}
                        {message.files.length > 0 && (
                            <ul className="mt-2 flex flex-wrap gap-2">
                                {message.files.map((file) => (
                                    <li key={file.id}>
                                        <a href={`/api/v1/admin/support/tickets/${ticket.id}/files/${file.id}`} download={file.name} className="dark:border-dark-500 dark:bg-dark-700 flex items-center gap-2 rounded-md border border-gray-300 bg-white px-2 py-1 text-xs">
                                            <Download className="size-3.5" />
                                            <span className="max-w-56 truncate">{file.name}</span>
                                            <span className={muted}>{size(file.size)}</span>
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </li>
                ))}
            </ol>

            <form onSubmit={send} className="space-y-3">
                <Textarea label={internal ? 'Internal note (the customer never sees it)' : 'Reply to the customer'} rows={4} maxLength={5000} value={body} onChange={(e) => setBody(e.target.value)} />

                {files.length > 0 && (
                    <ul className="flex flex-wrap gap-2">
                        {files.map((file, i) => (
                            <li key={`${file.name}-${i}`} className="dark:border-dark-500 flex items-center gap-2 rounded-md border border-gray-300 px-2 py-1 text-xs">
                                <span className="max-w-56 truncate">{file.name}</span>
                                <span className={muted}>{size(file.size)}</span>
                                <button type="button" aria-label={`Remove ${file.name}`} onClick={() => setFiles(files.filter((_, n) => n !== i))}><X className="size-3.5" /></button>
                            </li>
                        ))}
                    </ul>
                )}

                {error && <p role="alert" className="text-sm text-red-600 dark:text-red-400">{error}</p>}

                <input
                    ref={picker}
                    type="file"
                    multiple
                    hidden
                    accept={meta.files.extensions.map((x) => `.${x}`).join(',')}
                    onChange={(e) => {
                        const added = Array.from(e.target.files ?? []);
                        setFiles((previous) => [...previous, ...added].slice(0, meta.files.max));
                        e.target.value = '';
                    }}
                />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="button" variant="outlined" className="gap-2" onClick={() => picker.current?.click()}>
                            <Paperclip className="size-4" />
                            Attach files
                        </Button>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={internal} onChange={(e) => setInternal(e.target.checked)} />
                            Internal note
                        </label>
                        <span className={muted}>Up to {meta.files.max} files, {meta.files.max_mb} MB each</span>
                    </div>
                    <Button type="submit" color="primary" className="gap-2" disabled={sending || (body.trim() === '' && files.length === 0)}>
                        {sending ? <Spinner className="size-4" /> : <Send className="size-4" />}
                        {internal ? 'Save note' : 'Send reply'}
                    </Button>
                </div>
            </form>
        </Card>
    );
}

Support.layout = { breadcrumbs: [{ title: 'Support tickets', href: index() }] };
