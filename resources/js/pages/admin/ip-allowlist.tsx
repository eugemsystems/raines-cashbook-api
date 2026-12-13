import { Head } from '@inertiajs/react';
import clsx from 'clsx';
import { Network, Plus } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { DeleteAction, RestoreAction } from '@/components/action-icon';
import { DeletedToggle } from '@/components/deleted-toggle';
import { api, ApiError } from '@/lib/api';
import { edit } from '@/routes/admin/ip-allowlist';
import {
    Button,
    Card,
    Input,
    Spinner,
    TBody,
    THead,
    Table,
    Td,
    Th,
    Tr,
} from '@tailux/components/ui';

type IpAllowlistEntry = {
    id: number;
    cidr: string;
    label: string | null;
    created_by_name: string;
    created_at: string;
    deleted_at: string | null;
};

export default function IpAllowlist() {
    const [entries, setEntries] = useState<IpAllowlistEntry[]>([]);
    const [loading, setLoading] = useState(true);
    const [cidr, setCidr] = useState('');
    const [label, setLabel] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [showDeleted, setShowDeleted] = useState(false);

    const fetchEntries = useCallback(async () => {
        setLoading(true);

        try {
            const { data } = await api.get<{ data: IpAllowlistEntry[] }>(showDeleted ? '/admin/ip-allowlist?trashed=only' : '/admin/ip-allowlist');
            setEntries(data);
        } finally {
            setLoading(false);
        }
    }, [showDeleted]);

    useEffect(() => {
        void fetchEntries();
    }, [fetchEntries]);

    async function handleAdd() {
        setProcessing(true);
        setError(null);

        try {
            await api.post('/admin/ip-allowlist', { cidr, label: label || null });
            setCidr('');
            setLabel('');
            await fetchEntries();
        } catch (err) {
            setError(err instanceof ApiError ? err.fieldError('cidr') ?? err.message : 'Something went wrong.');
        } finally {
            setProcessing(false);
        }
    }

    async function handleRemove(entry: IpAllowlistEntry) {
        setError(null);

        try {
            await api.delete(`/admin/ip-allowlist/${entry.id}`);
            await fetchEntries();
        } catch (err) {
            setError(err instanceof ApiError ? err.message : 'Something went wrong.');
        }
    }

    async function handleRestore(entry: IpAllowlistEntry) {
        setError(null);

        try {
            await api.post(`/admin/ip-allowlist/${entry.id}/restore`, undefined, { successMessage: `${entry.cidr} restored.` });
            await fetchEntries();
        } catch (err) {
            setError(err instanceof ApiError ? err.message : 'Something went wrong.');
        }
    }

    return (
        <>
            <Head title="IP Allowlist" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">
                        IP Allowlist
                    </h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                        Restricts the admin panel to these networks. Super-admins always
                        get through regardless of this list — it only ever applies to more limited
                        admin roles (e.g. helpdesk). Leave it empty to disable the restriction
                        entirely, which is the default.
                    </p>
                </div>

                {error && (
                    <div className="text-error dark:text-error-lighter text-sm">
                        {error}
                    </div>
                )}

                <Card className="p-4 sm:p-5">
                    <div className="flex flex-wrap items-end gap-3">
                        <Input
                            label="IP or CIDR range"
                            placeholder="e.g. 203.0.113.4 or 203.0.113.0/24"
                            className="max-w-xs"
                            value={cidr}
                            onChange={(e) => setCidr(e.target.value)}
                        />
                        <Input
                            label="Label (optional)"
                            placeholder="e.g. Office network"
                            className="max-w-xs"
                            value={label}
                            onChange={(e) => setLabel(e.target.value)}
                        />
                        <Button color="primary" className="gap-2" disabled={processing || !cidr.trim()} onClick={handleAdd}>
                            {processing ? <Spinner className="size-4" /> : <Plus className="size-4" />}
                            Add
                        </Button>
                    </div>
                </Card>

                <DeletedToggle showDeleted={showDeleted} onChange={setShowDeleted} />

                {loading ? (
                    <div className="flex justify-center py-12">
                        <Spinner />
                    </div>
                ) : entries.length === 0 ? (
                    <Card className="p-8 text-center text-sm text-gray-500">
                        {showDeleted ? 'No removed entries.' : 'No entries — the admin panel is unrestricted.'}
                    </Card>
                ) : (
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {entries.map((entry) => (
                            <Card
                                key={entry.id}
                                className={clsx(
                                    'flex overflow-hidden p-0 transition-all hover:-translate-y-0.5 hover:shadow-lg',
                                    showDeleted && 'opacity-75',
                                )}
                            >
                                <div className="from-info to-primary-600 w-1.5 shrink-0 bg-gradient-to-b" />

                                <div className="flex min-w-0 flex-1 flex-col p-5">
                                    <div className="flex items-center gap-3">
                                        <div className="bg-info/10 text-info flex size-11 shrink-0 items-center justify-center rounded-xl">
                                            <Network className="size-5" />
                                        </div>
                                        <div className="min-w-0">
                                            <h3 className="dark:text-dark-50 truncate font-mono text-base font-semibold text-gray-800">
                                                {entry.cidr}
                                            </h3>
                                            <p className="dark:text-dark-300 truncate text-xs text-gray-500">
                                                {entry.label ?? 'No label'}
                                            </p>
                                        </div>
                                    </div>

                                    <p className="dark:text-dark-300 mt-4 text-xs text-gray-500">
                                        Added by <span className="font-medium">{entry.created_by_name}</span> ·{' '}
                                        {new Date(entry.created_at).toLocaleDateString()}
                                    </p>

                                    <div className="dark:border-dark-500 mt-4 flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                                        {showDeleted ? (
                                            <RestoreAction label={`Restore ${entry.cidr}`} onClick={() => handleRestore(entry)} />
                                        ) : (
                                            <DeleteAction label={`Remove ${entry.cidr}`} onClick={() => handleRemove(entry)} />
                                        )}
                                    </div>
                                </div>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

IpAllowlist.layout = {
    breadcrumbs: [
        {
            title: 'IP Allowlist',
            href: edit(),
        },
    ],
};
