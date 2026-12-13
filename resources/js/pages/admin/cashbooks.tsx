import { Head, Link, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { ViewAction } from '@/components/action-icon';
import { DataTable } from '@/components/data-table';
import type { DataTableColumn, ServerQuery } from '@/components/data-table';
import { api } from '@/lib/api';
import { index, show } from '@/routes/admin/cashbooks';
import { Badge } from '@tailux/components/ui';

type AdminBusiness = {
    id: string;
    name: string;
    currency: string;
    country: string | null;
    owner: { name: string; email: string } | null;
    books_count: number;
    members_count: number;
    created_at: string;
};

export default function AdminCashbooks() {
    usePage();
    const [rows, setRows] = useState<AdminBusiness[]>([]);
    const [total, setTotal] = useState(0);
    const [loading, setLoading] = useState(true);
    const [query, setQuery] = useState<ServerQuery | null>(null);

    const load = useCallback(async () => {
        if (!query) {
            return;
        }

        setLoading(true);

        try {
            const params = new URLSearchParams({ page: String(query.page), per_page: String(query.pageSize) });

            if (query.search) {
                params.set('search', query.search);
            }

            const { data, meta } = await api.get<{ data: AdminBusiness[]; meta: { total: number } }>(`/admin/cashbooks?${params}`);
            setRows(data);
            setTotal(meta.total);
        } finally {
            setLoading(false);
        }
    }, [query]);

    useEffect(() => {
        void load();
    }, [load]);

    const columns: DataTableColumn<AdminBusiness>[] = [
        {
            id: 'name',
            header: 'Business',
            cell: (b) => (
                <Link href={show(b.id)} className="text-primary-600 hover:text-primary-800 text-sm font-medium">
                    {b.name}
                </Link>
            ),
        },
        {
            id: 'owner',
            header: 'Owner',
            cell: (b) =>
                b.owner ? (
                    <div>
                        <div className="text-sm">{b.owner.name}</div>
                        <div className="dark:text-dark-300 text-xs text-gray-500">{b.owner.email}</div>
                    </div>
                ) : (
                    <span className="text-xs text-gray-400">—</span>
                ),
        },
        { id: 'currency', header: 'Currency', cell: (b) => <Badge variant="soft">{b.currency}</Badge> },
        { id: 'books', header: 'Cashbooks', cell: (b) => <span className="text-sm">{b.books_count}</span> },
        { id: 'members', header: 'People', cell: (b) => <span className="text-sm">{b.members_count}</span> },
        { id: 'created', header: 'Created', cell: (b) => <span className="text-sm whitespace-nowrap">{new Date(b.created_at).toLocaleDateString()}</span> },
        {
            id: 'actions',
            header: '',
            locked: true,
            className: 'py-3 text-right',
            cell: (b) => (
                <div className="flex justify-end">
                    <Link href={show(b.id)}>
                        <ViewAction label={`Open ${b.name}`} />
                    </Link>
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="All Cashbooks" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">All Cashbooks</h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Every business and its cashbooks. Open one to view or amend it.</p>
                </div>

                <DataTable
                    id="admin-cashbooks"
                    columns={columns}
                    data={rows}
                    rowKey={(b) => b.id}
                    loading={loading}
                    searchPlaceholder="Search by business or owner…"
                    emptyMessage="No businesses found."
                    server={{ total, onQueryChange: setQuery }}
                />
            </div>
        </>
    );
}

AdminCashbooks.layout = {
    breadcrumbs: [{ title: 'All Cashbooks', href: index() }],
};
