import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { DeleteAction } from '@/components/action-icon';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable } from '@/components/data-table';
import type { DataTableColumn } from '@/components/data-table';
import { api, ApiError } from '@/lib/api';
import { userCan } from '@/lib/permissions';
import { edit } from '@/routes/admin/fx-rates';
import { Badge, Button, Card, Input, Select, Spinner } from '@tailux/components/ui';

type FxRate = {
    id: number;
    date: string;
    base: string;
    quote: string;
    rate: string;
    source: string;
};

export default function FxRates() {
    const { auth } = usePage().props;
    const canManage = userCan(auth.user, 'insights.fx.manage');

    const [rates, setRates] = useState<FxRate[]>([]);
    const [loading, setLoading] = useState(true);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [quoteFilter, setQuoteFilter] = useState('');
    const [sourceFilter, setSourceFilter] = useState('');

    const [base, setBase] = useState('');
    const [quote, setQuote] = useState('');
    const [rate, setRate] = useState('');
    const [date, setDate] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const [toDelete, setToDelete] = useState<FxRate | null>(null);
    const [deleting, setDeleting] = useState(false);

    const fetchRates = useCallback(async () => {
        setLoading(true);
        setLoadError(null);

        try {
            const params = new URLSearchParams();

            if (quoteFilter.trim()) {
                params.set('quote', quoteFilter.trim());
            }

            if (sourceFilter) {
                params.set('source', sourceFilter);
            }

            const { data } = await api.get<{ data: FxRate[] }>(`/admin/fx-rates?${params}`);
            setRates(data);
        } catch (err) {
            setLoadError(err instanceof ApiError ? err.message : 'Could not load exchange rates.');
        } finally {
            setLoading(false);
        }
    }, [quoteFilter, sourceFilter]);

    useEffect(() => {
        const timeout = setTimeout(() => void fetchRates(), 300);

        return () => clearTimeout(timeout);
    }, [fetchRates]);

    async function handlePublish() {
        setProcessing(true);
        setErrors({});

        try {
            await api.put(
                '/admin/fx-rates',
                { base, quote, rate: Number(rate), ...(date ? { date } : {}) },
                { successMessage: 'Override published.', silent: true },
            );
            setBase('');
            setQuote('');
            setRate('');
            setDate('');
            await fetchRates();
        } catch (err) {
            if (err instanceof ApiError) {
                const next: Record<string, string> = {};

                for (const [key, messages] of Object.entries(err.validationErrors ?? {})) {
                    next[key] = messages[0];
                }

                if (Object.keys(next).length === 0) {
                    next.form = err.message;
                }

                setErrors(next);
            } else {
                throw err;
            }
        } finally {
            setProcessing(false);
        }
    }

    async function handleDelete() {
        if (!toDelete) {
            return;
        }

        setDeleting(true);

        try {
            await api.delete(`/admin/fx-rates/${toDelete.id}`, { successMessage: 'Override removed.' });
            setToDelete(null);
            await fetchRates();
        } catch (err) {
            if (!(err instanceof ApiError)) {
                throw err;
            }
        } finally {
            setDeleting(false);
        }
    }

    const columns: DataTableColumn<FxRate>[] = [
        {
            id: 'date',
            header: 'Date',
            accessor: (r) => r.date,
            cell: (r) => <span className="text-sm whitespace-nowrap">{r.date}</span>,
        },
        {
            id: 'pair',
            header: 'Pair',
            accessor: (r) => `${r.base}/${r.quote}`,
            cell: (r) => (
                <span className="font-mono text-sm font-medium">
                    {r.base}/{r.quote}
                </span>
            ),
        },
        {
            id: 'rate',
            header: 'Rate',
            accessor: (r) => r.rate,
            cell: (r) => <span className="font-mono text-sm">{r.rate}</span>,
        },
        {
            id: 'source',
            header: 'Source',
            accessor: (r) => r.source,
            cell: (r) => (
                <Badge variant="soft" color={r.source === 'admin' ? 'warning' : 'neutral'}>
                    {r.source === 'admin' ? 'Override' : 'Provider'}
                </Badge>
            ),
        },
        {
            id: 'actions',
            header: '',
            locked: true,
            className: 'py-3 text-right',
            cell: (r) =>
                canManage &&
                r.source === 'admin' && (
                    <div className="flex justify-end gap-1">
                        <DeleteAction label={`Remove override ${r.base}/${r.quote} ${r.date}`} onClick={() => setToDelete(r)} />
                    </div>
                ),
        },
    ];

    return (
        <>
            <Head title="Exchange Rates" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Exchange Rates</h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                        Platform reference rates. An admin override beats the provider feed for the same pair and date.
                    </p>
                </div>

                {canManage && (
                    <Card className="p-4 sm:p-5">
                        <h2 className="dark:text-dark-100 mb-3 text-sm font-semibold text-gray-800">Publish or override a rate</h2>
                        <div className="flex flex-wrap items-start gap-3">
                            <Input
                                label="Base"
                                placeholder="USD"
                                maxLength={3}
                                className="w-28"
                                value={base}
                                onChange={(e) => setBase(e.target.value.toUpperCase())}
                                error={errors.base}
                            />
                            <Input
                                label="Quote"
                                placeholder="ZAR"
                                maxLength={3}
                                className="w-28"
                                value={quote}
                                onChange={(e) => setQuote(e.target.value.toUpperCase())}
                                error={errors.quote}
                            />
                            <Input
                                label="Rate"
                                type="number"
                                step="any"
                                min="0"
                                className="w-40"
                                value={rate}
                                onChange={(e) => setRate(e.target.value)}
                                error={errors.rate}
                            />
                            <Input
                                label="Date (optional, defaults to today)"
                                type="date"
                                className="w-56"
                                value={date}
                                onChange={(e) => setDate(e.target.value)}
                                error={errors.date}
                            />
                            <Button
                                color="primary"
                                className="mt-6"
                                disabled={processing || base.length !== 3 || quote.length !== 3 || !rate}
                                onClick={handlePublish}
                            >
                                {processing && <Spinner className="size-4" />}
                                Publish
                            </Button>
                        </div>
                        {errors.form && <div className="text-error dark:text-error-lighter mt-2 text-sm">{errors.form}</div>}
                    </Card>
                )}

                <Card className="p-4 sm:p-5">
                    <div className="flex flex-wrap items-end gap-3">
                        <Input
                            label="Filter by quote currency"
                            placeholder="e.g. ZAR"
                            maxLength={3}
                            className="w-48"
                            value={quoteFilter}
                            onChange={(e) => setQuoteFilter(e.target.value.toUpperCase())}
                        />
                        <Select
                            label="Source"
                            data={[
                                { value: '', label: 'All' },
                                { value: 'admin', label: 'Override' },
                                { value: 'provider', label: 'Provider' },
                            ]}
                            value={sourceFilter}
                            onChange={(e) => setSourceFilter(e.target.value)}
                        />
                    </div>
                    <p className="dark:text-dark-300 mt-2 text-xs text-gray-500">Shows the 200 most recent rates.</p>
                </Card>

                {loadError && <div className="text-error dark:text-error-lighter text-sm">{loadError}</div>}

                <DataTable
                    id="admin-fx-rates"
                    columns={columns}
                    data={rates}
                    rowKey={(r) => r.id}
                    loading={loading}
                    searchPlaceholder="Search rates…"
                    emptyMessage="No exchange rates stored."
                />
            </div>

            <ConfirmDialog
                open={toDelete !== null}
                onOpenChange={(open) => !open && setToDelete(null)}
                title="Remove override?"
                description={
                    toDelete ? `The ${toDelete.base}/${toDelete.quote} override for ${toDelete.date} will be removed; the provider rate applies again.` : ''
                }
                confirmLabel="Remove"
                processing={deleting}
                onConfirm={() => void handleDelete()}
            />
        </>
    );
}

FxRates.layout = {
    breadcrumbs: [
        {
            title: 'Exchange Rates',
            href: edit(),
        },
    ],
};
