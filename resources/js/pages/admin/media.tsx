import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { DeleteAction, ViewAction } from '@/components/action-icon';
import { DataTable } from '@/components/data-table';
import type { DataTableColumn, ServerQuery } from '@/components/data-table';
import { FileUpload } from '@/components/media/file-upload';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { api } from '@/lib/api';
import { userCan } from '@/lib/permissions';
import { edit } from '@/routes/admin/media';
import { Button } from '@tailux/components/ui';

type Attachment = {
    id: string;
    url: string;
    original_name: string;
    mime_type: string;
    size: number;
    disk: string;
    uploader: { id: number; name: string } | null;
    created_at: string;
};

type Paginated<T> = {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
};

function formatSize(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export default function Media() {
    const { auth } = usePage().props;
    const canUpload = userCan(auth.user, 'media.attachments.upload');
    const canDelete = userCan(auth.user, 'media.attachments.delete');

    const [attachments, setAttachments] = useState<Attachment[]>([]);
    const [total, setTotal] = useState(0);
    const [loading, setLoading] = useState(true);
    const [query, setQuery] = useState<ServerQuery | null>(null);
    const [preview, setPreview] = useState<Attachment | null>(null);

    const fetchAttachments = useCallback(async () => {
        if (!query) {
            return;
        }

        setLoading(true);

        try {
            const params = new URLSearchParams({ page: String(query.page), per_page: String(query.pageSize) });

            if (query.search) {
                params.set('search', query.search);
            }

            const { data, meta } = await api.get<Paginated<Attachment>>(`/admin/media?${params}`);
            setAttachments(data);
            setTotal(meta.total);
        } finally {
            setLoading(false);
        }
    }, [query]);

    useEffect(() => {
        void fetchAttachments();
    }, [fetchAttachments]);

    async function handleDelete(attachment: Attachment) {
        await api.delete(`/admin/media/${attachment.id}`, { successMessage: `${attachment.original_name} deleted.` });
        await fetchAttachments();
    }

    const columns: DataTableColumn<Attachment>[] = [
        {
            id: 'original_name',
            header: 'File',
            accessor: (attachment) => attachment.original_name,
            filter: { type: 'text', serverKey: 'search' },
            cell: (attachment) => <span className="text-sm font-medium">{attachment.original_name}</span>,
        },
        {
            id: 'uploader',
            header: 'Uploaded by',
            accessor: (attachment) => attachment.uploader?.name ?? '',
            cell: (attachment) => <span className="text-sm">{attachment.uploader?.name ?? <span className="text-gray-400">—</span>}</span>,
        },
        {
            id: 'disk',
            header: 'Disk',
            accessor: (attachment) => attachment.disk,
            cell: (attachment) => <span className="text-sm">{attachment.disk}</span>,
        },
        {
            id: 'size',
            header: 'Size',
            accessor: (attachment) => String(attachment.size),
            cell: (attachment) => <span className="dark:text-dark-300 text-sm text-gray-500">{formatSize(attachment.size)}</span>,
        },
        {
            id: 'created_at',
            header: 'Uploaded',
            accessor: (attachment) => attachment.created_at,
            cell: (attachment) => (
                <span className="dark:text-dark-300 text-xs whitespace-nowrap text-gray-500">
                    {new Date(attachment.created_at).toLocaleString()}
                </span>
            ),
        },
        {
            id: 'actions',
            header: '',
            locked: true,
            className: 'py-3 text-right',
            cell: (attachment) => (
                <div className="flex justify-end gap-1">
                    <ViewAction label={`View ${attachment.original_name}`} onClick={() => setPreview(attachment)} />
                    {canDelete && <DeleteAction label={`Delete ${attachment.original_name}`} onClick={() => handleDelete(attachment)} />}
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Media Library" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Media Library</h1>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Every file uploaded across every module.</p>
                    </div>
                    {canUpload && <FileUpload label="Upload file" onUploaded={() => fetchAttachments()} />}
                </div>

                <DataTable
                    id="media-library"
                    columns={columns}
                    data={attachments}
                    rowKey={(attachment) => attachment.id}
                    loading={loading}
                    searchPlaceholder="Search filenames…"
                    emptyMessage="No attachments yet."
                    server={{ total, onQueryChange: setQuery }}
                />
            </div>

            <Dialog open={preview !== null} onOpenChange={(open) => !open && setPreview(null)}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogTitle className="truncate">{preview?.original_name}</DialogTitle>
                    <DialogDescription>
                        {preview && formatSize(preview.size)} · {preview?.mime_type}
                    </DialogDescription>

                    {preview?.mime_type.startsWith('image/') ? (
                        <img src={preview.url} alt={preview.original_name} className="max-h-[60vh] w-full rounded-lg object-contain" />
                    ) : preview?.mime_type === 'application/pdf' ? (
                        <iframe src={preview.url} title={preview.original_name} className="h-[60vh] w-full rounded-lg border" />
                    ) : (
                        <p className="dark:text-dark-300 py-2 text-sm text-gray-500">No inline preview for this file type.</p>
                    )}

                    {preview && (
                        <a href={preview.url} target="_blank" rel="noreferrer" className="self-start">
                            <Button variant="outlined">Open in new tab</Button>
                        </a>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

Media.layout = {
    breadcrumbs: [
        {
            title: 'Media Library',
            href: edit(),
        },
    ],
};
