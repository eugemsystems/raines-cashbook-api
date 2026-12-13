import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { DataTable } from '@/components/data-table';
import type { DataTableColumn, ServerQuery } from '@/components/data-table';
import { api } from '@/lib/api';
import { edit } from '@/routes/admin/audit-log';
import { Badge } from '@tailux/components/ui';

type AuditLogEntry = {
    id: number;
    event: string;
    causer: { id: number; name: string; email: string } | null;
    subject: { type: string; id: number; label: string } | null;
    properties: Record<string, unknown> | null;
    ip_address: string | null;
    created_at: string;
};

type Paginated<T> = {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
};

const columns: DataTableColumn<AuditLogEntry>[] = [
    {
        id: 'when',
        header: 'When',
        locked: true,
        accessor: (entry) => entry.created_at,
        className: 'dark:text-dark-300 py-3 text-xs whitespace-nowrap text-gray-500',
        cell: (entry) => new Date(entry.created_at).toLocaleString(),
    },
    {
        id: 'event',
        header: 'Event',
        accessor: (entry) => entry.event,
        filter: { type: 'text', serverKey: 'event' },
        cell: (entry) => (
            <Badge variant="soft" color="primary">
                {entry.event}
            </Badge>
        ),
    },
    {
        id: 'causer',
        header: 'Causer',
        accessor: (entry) => `${entry.causer?.name ?? ''} ${entry.causer?.email ?? ''}`,
        cell: (entry) =>
            entry.causer ? (
                <>
                    <p className="dark:text-dark-100 text-sm font-medium text-gray-800">{entry.causer.name}</p>
                    <p className="dark:text-dark-300 text-xs text-gray-400">{entry.causer.email}</p>
                </>
            ) : (
                <span className="text-sm text-gray-400">System</span>
            ),
    },
    {
        id: 'subject',
        header: 'Subject',
        accessor: (entry) => entry.subject?.label ?? '',
        cell: (entry) => <span className="text-sm">{entry.subject?.label ?? <span className="text-gray-400">—</span>}</span>,
    },
    {
        id: 'ip',
        header: 'IP',
        accessor: (entry) => entry.ip_address ?? '',
        className: 'dark:text-dark-300 py-3 text-xs text-gray-500',
        cell: (entry) => entry.ip_address ?? '—',
    },
];

export default function AuditLog() {
    const [entries, setEntries] = useState<AuditLogEntry[]>([]);
    const [total, setTotal] = useState(0);
    const [loading, setLoading] = useState(true);
    const [query, setQuery] = useState<ServerQuery | null>(null);

    const fetchEntries = useCallback(async () => {
        if (!query) {
            return;
        }

        setLoading(true);

        try {
            const params = new URLSearchParams({ page: String(query.page), per_page: String(query.pageSize) });

            if (query.search) {
                params.set('search', query.search);
            }

            for (const [key, value] of Object.entries(query.filters)) {
                params.set(key, value);
            }

            const { data, meta } = await api.get<Paginated<AuditLogEntry>>(`/admin/audit-log?${params}`);
            setEntries(data);
            setTotal(meta.total);
        } finally {
            setLoading(false);
        }
    }, [query]);

    useEffect(() => {
        void fetchEntries();
    }, [fetchEntries]);

    return (
        <>
            <Head title="Audit Log" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Audit Log</h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Every security and administrative event, in order.</p>
                </div>

                <DataTable
                    id="audit-log"
                    columns={columns}
                    data={entries}
                    rowKey={(entry) => entry.id}
                    loading={loading}
                    searchPlaceholder="Search events, people, IPs…"
                    emptyMessage="No matching entries."
                    server={{ total, onQueryChange: setQuery }}
                />
            </div>
        </>
    );
}

AuditLog.layout = {
    breadcrumbs: [
        {
            title: 'Audit Log',
            href: edit(),
        },
    ],
};
