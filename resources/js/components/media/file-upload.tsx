import { usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Upload } from 'lucide-react';
import { isModuleEnabled } from '@/lib/permissions';
import { api } from '@/lib/api';
import { Button, Spinner } from '@tailux/components/ui';

export type UploadedAttachment = {
    id: string;
    url: string;
    original_name: string;
    mime_type: string;
    size: number;
};

/**
 * Whether the Media Library module is on — call this before rendering
 * `<FileUpload>` (or any of your own upload UI), per the kit's module
 * contract: a disabled module's functionality must degrade gracefully.
 */
export function useMediaModuleEnabled(): boolean {
    const { modules } = usePage().props as { modules?: string[] };

    return isModuleEnabled(modules, 'media');
}

/**
 * Drop this into any module's page to let a user attach a file to one of
 * its records — nothing here is Notes/Todos-specific. Pass the morph alias
 * registered in config/media.php (not a raw class name) plus the record's
 * id, or omit both to upload to the standalone library unattached.
 */
export function FileUpload({
    attachableType,
    attachableId,
    accept,
    label = 'Upload file',
    onUploaded,
}: {
    attachableType?: string;
    attachableId?: number;
    accept?: string;
    label?: string;
    onUploaded: (attachment: UploadedAttachment) => void;
}) {
    const mediaEnabled = useMediaModuleEnabled();
    const inputRef = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);

    if (!mediaEnabled) {
        return null;
    }

    async function handleChange(event: React.ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];

        if (!file) {
            return;
        }

        setUploading(true);

        try {
            const formData = new FormData();
            formData.append('file', file);

            if (attachableType) {
                formData.append('attachable_type', attachableType);
            }

            if (attachableId !== undefined) {
                formData.append('attachable_id', String(attachableId));
            }

            const { data } = await api.post<{ data: UploadedAttachment }>('/media', formData, {
                successMessage: `${file.name} uploaded.`,
            });

            onUploaded(data);
        } finally {
            setUploading(false);
            event.target.value = '';
        }
    }

    return (
        <Button variant="outlined" disabled={uploading} className="gap-2" onClick={() => inputRef.current?.click()}>
            {uploading ? <Spinner className="size-4" /> : <Upload className="size-4" />}
            {label}
            <input ref={inputRef} type="file" accept={accept} className="hidden" disabled={uploading} onChange={handleChange} />
        </Button>
    );
}
