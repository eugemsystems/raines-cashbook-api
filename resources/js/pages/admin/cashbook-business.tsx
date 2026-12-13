import { Head, Link, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { DeleteAction, EditAction } from '@/components/action-icon';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { api, ApiError } from '@/lib/api';
import { userCan } from '@/lib/permissions';
import { index } from '@/routes/admin/cashbooks';
import { Badge, Button, Card, Input, Spinner, TBody, THead, Table, Td, Th, Tr } from '@tailux/components/ui';

type Money = { amount_minor: number; currency: string; formatted: string };

type Book = {
    id: string;
    name: string;
    description: string | null;
    currency: string;
    archived_at: string | null;
    locked_until: string | null;
    entries_count: number;
    totals: { cash_in: Money; cash_out: Money; net: Money } | null;
};

type BusinessDetail = {
    id: string;
    name: string;
    currency: string;
    owner: { name: string; email: string } | null;
    members_count: number;
    books: Book[];
};

type EntryRow = {
    id: string;
    version: number;
    type: 'in' | 'out';
    amount: Money;
    entry_at: string;
    remarks: string | null;
    category: { name: string } | null;
    contact: { name: string } | null;
    payment_mode: { name: string } | null;
    created_by: { name: string } | null;
    is_transfer: boolean;
};

type EntryPage = { data: EntryRow[]; meta: { next_cursor: string | null } };

export default function AdminCashbookBusiness({ businessId }: { businessId: string }) {
    const { auth } = usePage().props;
    const canManage = userCan(auth.user, 'cashbooks.admin.manage');

    const [business, setBusiness] = useState<BusinessDetail | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [bookId, setBookId] = useState<string | null>(null);

    const [entries, setEntries] = useState<EntryRow[]>([]);
    const [cursor, setCursor] = useState<string | null>(null);
    const [loadingEntries, setLoadingEntries] = useState(false);
    const [search, setSearch] = useState('');

    const [editBook, setEditBook] = useState<Book | null>(null);
    const [bookForm, setBookForm] = useState({ name: '', description: '', locked_until: '' });
    const [editEntry, setEditEntry] = useState<EntryRow | null>(null);
    const [entryForm, setEntryForm] = useState({ type: 'in', amount: '', entry_at: '', remarks: '' });
    const [toDelete, setToDelete] = useState<EntryRow | null>(null);
    const [busy, setBusy] = useState(false);
    const [formError, setFormError] = useState<string | null>(null);

    const loadBusiness = useCallback(async () => {
        try {
            const { data } = await api.get<{ data: BusinessDetail }>(`/admin/cashbooks/${businessId}`);
            setBusiness(data);
            setBookId((current) => current ?? data.books[0]?.id ?? null);
        } catch (err) {
            setError(err instanceof ApiError ? err.message : 'Could not load this business.');
        }
    }, [businessId]);

    const loadEntries = useCallback(
        async (append: boolean, from: string | null) => {
            if (!bookId) {
                return;
            }

            setLoadingEntries(true);

            try {
                const params = new URLSearchParams({ limit: '50' });

                if (search.trim()) {
                    params.set('q', search.trim());
                }

                if (append && from) {
                    params.set('cursor', from);
                }

                const page = await api.get<EntryPage>(`/admin/cashbooks/${businessId}/books/${bookId}/entries?${params}`);
                setEntries((prev) => (append ? [...prev, ...page.data] : page.data));
                setCursor(page.meta?.next_cursor ?? null);
            } finally {
                setLoadingEntries(false);
            }
        },
        [bookId, businessId, search],
    );

    useEffect(() => {
        void loadBusiness();
    }, [loadBusiness]);

    useEffect(() => {
        const timer = setTimeout(() => void loadEntries(false, null), 250);

        return () => clearTimeout(timer);
    }, [loadEntries]);

    function openBook(book: Book) {
        setFormError(null);
        setEditBook(book);
        setBookForm({ name: book.name, description: book.description ?? '', locked_until: book.locked_until ?? '' });
    }

    function openEntry(entry: EntryRow) {
        setFormError(null);
        setEditEntry(entry);
        setEntryForm({ type: entry.type, amount: entry.amount.formatted, entry_at: entry.entry_at.slice(0, 16), remarks: entry.remarks ?? '' });
    }

    async function saveBook(bookToSave: Book, patch: Record<string, unknown>, message: string) {
        setBusy(true);
        setFormError(null);

        try {
            await api.patch(`/admin/cashbooks/${businessId}/books/${bookToSave.id}`, patch, { successMessage: message });
            setEditBook(null);
            await loadBusiness();
        } catch (err) {
            if (!(err instanceof ApiError)) {
                throw err;
            }

            setFormError(err.validationErrors ? Object.values(err.validationErrors)[0][0] : err.message);
        } finally {
            setBusy(false);
        }
    }

    async function saveEntry() {
        if (!editEntry || !bookId) {
            return;
        }

        setBusy(true);
        setFormError(null);

        try {
            await api.patch(
                `/admin/cashbooks/${businessId}/books/${bookId}/entries/${editEntry.id}`,
                { version: editEntry.version, type: entryForm.type, amount: entryForm.amount, entry_at: entryForm.entry_at, remarks: entryForm.remarks || null },
                { successMessage: 'Entry updated.' },
            );
            setEditEntry(null);
            await Promise.all([loadEntries(false, null), loadBusiness()]);
        } catch (err) {
            if (!(err instanceof ApiError)) {
                throw err;
            }

            setFormError(err.validationErrors ? Object.values(err.validationErrors)[0][0] : err.message);
        } finally {
            setBusy(false);
        }
    }

    async function removeEntry() {
        if (!toDelete || !bookId) {
            return;
        }

        setBusy(true);

        try {
            await api.delete(`/admin/cashbooks/${businessId}/books/${bookId}/entries/${toDelete.id}`, { successMessage: 'Entry deleted.' });
            setToDelete(null);
            await Promise.all([loadEntries(false, null), loadBusiness()]);
        } catch (err) {
            if (!(err instanceof ApiError)) {
                throw err;
            }

            setToDelete(null);
            setError(err.message);
        } finally {
            setBusy(false);
        }
    }

    const book = business?.books.find((b) => b.id === bookId) ?? null;

    return (
        <>
            <Head title={business?.name ?? 'Cashbooks'} />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">{business?.name ?? 'Loading…'}</h1>
                    {business && (
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                            {business.owner ? `${business.owner.name} · ${business.owner.email} · ` : ''}
                            {business.members_count} {business.members_count === 1 ? 'person' : 'people'} · {business.currency}
                        </p>
                    )}
                </div>

                {error && <div className="text-error dark:text-error-lighter text-sm">{error}</div>}

                {!business && !error && <Spinner />}

                {business && (
                    <>
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {business.books.map((b) => (
                                <Card
                                    key={b.id}
                                    className={`cursor-pointer p-4 ${b.id === bookId ? 'ring-primary-500 ring-2' : ''}`}
                                    onClick={() => setBookId(b.id)}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <div className="dark:text-dark-100 font-medium text-gray-800">{b.name}</div>
                                            <div className="dark:text-dark-300 text-xs text-gray-500">
                                                {b.entries_count} entries · {b.currency}
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-1">
                                            {b.archived_at && <Badge variant="soft" color="neutral">Archived</Badge>}
                                            {b.locked_until && <Badge variant="soft" color="warning">Locked to {b.locked_until}</Badge>}
                                            {canManage && (
                                                <span onClick={(e) => e.stopPropagation()}>
                                                    <EditAction label={`Edit ${b.name}`} onClick={() => openBook(b)} />
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                    {b.totals && (
                                        <div className="mt-3 grid grid-cols-3 gap-2 text-xs">
                                            <div><div className="text-gray-500">In</div><div className="font-medium">{b.totals.cash_in.formatted}</div></div>
                                            <div><div className="text-gray-500">Out</div><div className="font-medium">{b.totals.cash_out.formatted}</div></div>
                                            <div><div className="text-gray-500">Net</div><div className="font-medium">{b.totals.net.formatted}</div></div>
                                        </div>
                                    )}
                                </Card>
                            ))}
                            {business.books.length === 0 && <div className="text-sm text-gray-500">This business has no cashbooks yet.</div>}
                        </div>

                        {book && (
                            <Card className="p-4">
                                <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                                    <h2 className="dark:text-dark-100 text-base font-medium text-gray-800">Entries in {book.name}</h2>
                                    <div className="w-64">
                                        <Input placeholder="Search entries…" value={search} onChange={(e) => setSearch(e.target.value)} />
                                    </div>
                                </div>

                                <div className="overflow-x-auto">
                                    <Table>
                                        <THead>
                                            <Tr>
                                                <Th>Date</Th>
                                                <Th>Type</Th>
                                                <Th>Amount</Th>
                                                <Th>Category</Th>
                                                <Th>Contact</Th>
                                                <Th>Remarks</Th>
                                                <Th>By</Th>
                                                <Th />
                                            </Tr>
                                        </THead>
                                        <TBody>
                                            {entries.map((e) => (
                                                <Tr key={e.id}>
                                                    <Td className="whitespace-nowrap">{new Date(e.entry_at).toLocaleString()}</Td>
                                                    <Td>
                                                        <Badge variant="soft" color={e.type === 'in' ? 'success' : 'error'}>
                                                            {e.type === 'in' ? 'Cash in' : 'Cash out'}
                                                        </Badge>
                                                    </Td>
                                                    <Td className="font-mono whitespace-nowrap">{e.amount.formatted} {e.amount.currency}</Td>
                                                    <Td>{e.category?.name ?? '—'}</Td>
                                                    <Td>{e.contact?.name ?? '—'}</Td>
                                                    <Td className="max-w-xs truncate">{e.remarks ?? ''}</Td>
                                                    <Td>{e.created_by?.name ?? '—'}</Td>
                                                    <Td className="text-right whitespace-nowrap">
                                                        {canManage && !e.is_transfer && (
                                                            <div className="flex justify-end gap-1">
                                                                <EditAction label="Edit entry" onClick={() => openEntry(e)} />
                                                                <DeleteAction label="Delete entry" onClick={() => setToDelete(e)} />
                                                            </div>
                                                        )}
                                                    </Td>
                                                </Tr>
                                            ))}
                                            {!loadingEntries && entries.length === 0 && (
                                                <Tr><Td colSpan={8} className="py-6 text-center text-sm text-gray-500">No entries.</Td></Tr>
                                            )}
                                        </TBody>
                                    </Table>
                                </div>

                                <div className="mt-3 flex items-center gap-3">
                                    {loadingEntries && <Spinner />}
                                    {cursor && !loadingEntries && (
                                        <Button variant="outlined" onClick={() => void loadEntries(true, cursor)}>
                                            Load more
                                        </Button>
                                    )}
                                </div>
                            </Card>
                        )}
                    </>
                )}
            </div>

            <Dialog open={editBook !== null} onOpenChange={(open) => !open && setEditBook(null)}>
                <DialogContent>
                    <DialogTitle>Edit cashbook</DialogTitle>
                    <DialogDescription>Changes are saved to the audit log under your name.</DialogDescription>
                    <div className="space-y-3">
                        <Input label="Name" value={bookForm.name} onChange={(e) => setBookForm({ ...bookForm, name: e.target.value })} />
                        <Input label="Description" value={bookForm.description} onChange={(e) => setBookForm({ ...bookForm, description: e.target.value })} />
                        <Input
                            label="Locked up to (nothing on or before this date can change)"
                            type="date"
                            value={bookForm.locked_until}
                            onChange={(e) => setBookForm({ ...bookForm, locked_until: e.target.value })}
                        />
                        {formError && <div className="text-error text-sm">{formError}</div>}
                    </div>
                    <DialogFooter>
                        {editBook && (
                            <Button
                                variant="outlined"
                                disabled={busy}
                                onClick={() => void saveBook(editBook, { archived: editBook.archived_at === null }, editBook.archived_at === null ? 'Cashbook archived.' : 'Cashbook restored.')}
                            >
                                {editBook.archived_at === null ? 'Archive' : 'Unarchive'}
                            </Button>
                        )}
                        <DialogClose asChild>
                            <Button variant="outlined">Cancel</Button>
                        </DialogClose>
                        <Button
                            color="primary"
                            disabled={busy || bookForm.name.trim() === ''}
                            onClick={() => editBook && void saveBook(editBook, { name: bookForm.name, description: bookForm.description || null, locked_until: bookForm.locked_until || null }, 'Cashbook updated.')}
                        >
                            {busy ? <Spinner /> : 'Save'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={editEntry !== null} onOpenChange={(open) => !open && setEditEntry(null)}>
                <DialogContent>
                    <DialogTitle>Edit entry</DialogTitle>
                    <DialogDescription>The old values are kept in the entry's history.</DialogDescription>
                    <div className="space-y-3">
                        <div className="flex gap-4 text-sm">
                            {(['in', 'out'] as const).map((t) => (
                                <label key={t} className="flex items-center gap-2">
                                    <input type="radio" checked={entryForm.type === t} onChange={() => setEntryForm({ ...entryForm, type: t })} />
                                    {t === 'in' ? 'Cash in' : 'Cash out'}
                                </label>
                            ))}
                        </div>
                        <Input label="Amount" value={entryForm.amount} onChange={(e) => setEntryForm({ ...entryForm, amount: e.target.value })} />
                        <Input label="Date and time" type="datetime-local" value={entryForm.entry_at} onChange={(e) => setEntryForm({ ...entryForm, entry_at: e.target.value })} />
                        <Input label="Remarks" value={entryForm.remarks} onChange={(e) => setEntryForm({ ...entryForm, remarks: e.target.value })} />
                        {formError && <div className="text-error text-sm">{formError}</div>}
                    </div>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="outlined">Cancel</Button>
                        </DialogClose>
                        <Button color="primary" disabled={busy || entryForm.amount.trim() === ''} onClick={() => void saveEntry()}>
                            {busy ? <Spinner /> : 'Save'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={toDelete !== null}
                onOpenChange={(open) => !open && setToDelete(null)}
                title="Delete this entry?"
                description={toDelete ? `${toDelete.amount.formatted} ${toDelete.amount.currency} will be removed from the cashbook. It can be restored from the entry history.` : ''}
                confirmLabel="Delete"
                processing={busy}
                onConfirm={() => void removeEntry()}
            />
        </>
    );
}

AdminCashbookBusiness.layout = {
    breadcrumbs: [{ title: 'All Cashbooks', href: index() }],
};

