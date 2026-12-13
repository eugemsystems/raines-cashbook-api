import { useCallback, useEffect, useState } from 'react';
import type { LucideIcon } from 'lucide-react';
import { SettingsSubsection } from '@/components/settings-section';
import type { ActionTone } from '@/components/action-icon';
import { api, ApiError } from '@/lib/api';
import { Button, Checkbox, Input, Select, Spinner } from '@tailux/components/ui';

export type SettingField = {
    label: string;
    type: string;
    secret: boolean;
    value: string | null;
    has_value: boolean;
    options?: string[];
};

export type SystemSettings = Record<string, Record<string, SettingField>>;

/**
 * Every system-settings page (Branding, Mail, Sign-in, Compliance, Security
 * Policy, Communications — one page each, not the single crowded page this
 * used to be) reads from the same GET /settings/system response and only
 * renders the one or two groups it cares about, so this hook is shared
 * rather than each page re-fetching/re-typing the same thing.
 */
export function useSystemSettings() {
    const [settings, setSettings] = useState<SystemSettings>({});
    const [loading, setLoading] = useState(true);

    const fetchSettings = useCallback(async () => {
        try {
            const { data } = await api.get<{ data: SystemSettings }>('/settings/system');
            setSettings(data);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchSettings();
    }, [fetchSettings]);

    return { settings, loading, refetch: fetchSettings };
}

/**
 * Laravel's validator treats a dotted rule key like `mail.host` as a path
 * into a nested array, not a literal field name — so a flat
 * `{ 'mail.host': 'x' }` payload validates nothing. This turns the flat,
 * dotted setting keys used everywhere else into the nested shape
 * `{ mail: { host: 'x' } }` that UpdateSettingsRequest actually expects.
 */
export function nestKeys(flat: Record<string, string | boolean>): Record<string, unknown> {
    const result: Record<string, unknown> = {};

    for (const [dottedKey, value] of Object.entries(flat)) {
        const parts = dottedKey.split('.');
        let cursor = result;

        parts.forEach((part, index) => {
            if (index === parts.length - 1) {
                cursor[part] = value;
            } else {
                cursor[part] = (cursor[part] as Record<string, unknown>) ?? {};
                cursor = cursor[part] as Record<string, unknown>;
            }
        });
    }

    return result;
}

/**
 * The backend groups settings by module (e.g. every `communications.*`
 * field lands in one flat `settings.communications` object), but a single
 * flat grid mixing Slack/SMS/WhatsApp/Telegram fields together would be
 * unreadable — this splits one group into per-channel subsections for
 * display, purely a presentation concern (each still saves through the
 * same PUT /settings/system endpoint as every other group).
 */
export function pickFields(
    fields: Record<string, SettingField> | undefined,
    keys: string[],
): Record<string, SettingField> {
    if (!fields) {
        return {};
    }

    return Object.fromEntries(keys.filter((key) => key in fields).map((key) => [key, fields[key]]));
}

export function SettingsGroupForm({
    title,
    description,
    icon,
    tone,
    fields,
    onSaved,
}: {
    title: string;
    description: string;
    icon?: LucideIcon;
    tone?: ActionTone;
    fields?: Record<string, SettingField>;
    onSaved: () => void | Promise<void>;
}) {
    const [values, setValues] = useState<Record<string, string | boolean>>({});
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saved, setSaved] = useState(false);

    if (!fields || Object.keys(fields).length === 0) {
        return null;
    }

    async function handleSubmit(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});
        setSaved(false);

        try {
            await api.put('/settings/system', nestKeys(values), { successMessage: `${title} saved.` });
            // Re-read the stored values BEFORE dropping the local edits, so the
            // inputs go straight from what was typed to what is now saved.
            await onSaved();
            setValues({});
            setSaved(true);
        } catch (error) {
            if (error instanceof ApiError) {
                setErrors(
                    Object.fromEntries(
                        Object.entries(error.validationErrors ?? {}).map(
                            ([key, messages]) => [key, messages[0]],
                        ),
                    ),
                );
            }
        } finally {
            setProcessing(false);
        }
    }

    return (
        <SettingsSubsection title={title} description={description} icon={icon} tone={tone}>
            <form onSubmit={handleSubmit} className="mt-4 space-y-6">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {Object.entries(fields).map(([key, field]) =>
                        field.type === 'select' ? (
                            <Select
                                key={key}
                                label={field.label}
                                data={(field.options ?? []).map((option) => ({ value: option, label: option }))}
                                value={(values[key] as string | undefined) ?? field.value ?? ''}
                                onChange={(e) => setValues((prev) => ({ ...prev, [key]: e.target.value }))}
                                error={errors[key]}
                            />
                        ) : field.type === 'boolean' ? (
                            <Checkbox
                                key={key}
                                label={field.label}
                                checked={
                                    typeof values[key] === 'boolean'
                                        ? (values[key] as boolean)
                                        : field.value === '1'
                                }
                                onChange={(e) =>
                                    setValues((prev) => ({
                                        ...prev,
                                        [key]: e.target.checked,
                                    }))
                                }
                            />
                        ) : (
                            <Input
                                key={key}
                                label={field.label}
                                className="rounded-xl"
                                type={
                                    field.type === 'password'
                                        ? 'password'
                                        : field.type
                                }
                                placeholder={
                                    field.secret && field.has_value
                                        ? 'Saved — leave blank to keep it'
                                        : undefined
                                }
                                // The stored value, unless the admin has typed over it — a secret's
                                // value is never sent to the browser, so it shows a placeholder instead.
                                value={(values[key] as string | undefined) ?? field.value ?? ''}
                                onChange={(e) =>
                                    setValues((prev) => ({
                                        ...prev,
                                        [key]: e.target.value,
                                    }))
                                }
                                error={errors[key]}
                            />
                        ),
                    )}
                </div>

                <div className="flex items-center gap-4">
                    <Button
                        type="submit"
                        color="primary"
                        disabled={processing}
                    >
                        {processing && <Spinner className="size-4" />}
                        Save
                    </Button>
                    {saved && Object.keys(values).length === 0 && <p className="text-success text-sm">Saved — the fields above show the stored values.</p>}
                    {Object.keys(values).length > 0 && !saved && (
                        <p className="dark:text-dark-300 text-sm text-gray-500">Unsaved changes</p>
                    )}
                </div>
            </form>
        </SettingsSubsection>
    );
}

export function ImageUploadSetting({
    label,
    field,
    uploadPath,
    deletePath,
    formFieldName,
    accept = 'image/*',
    onChange,
}: {
    label: string;
    field?: SettingField;
    uploadPath: string;
    deletePath: string;
    formFieldName: string;
    accept?: string;
    onChange: () => void;
}) {
    const [processing, setProcessing] = useState(false);

    async function handleUpload(event: React.ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];
        if (!file) {
            return;
        }

        setProcessing(true);

        try {
            const formData = new FormData();
            formData.append(formFieldName, file);
            await api.post(uploadPath, formData, { successMessage: `${label} updated.` });
            onChange();
        } finally {
            setProcessing(false);
            event.target.value = '';
        }
    }

    async function handleRemove() {
        setProcessing(true);

        try {
            await api.delete(deletePath, { successMessage: `${label} removed.` });
            onChange();
        } finally {
            setProcessing(false);
        }
    }

    return (
        <div className="flex items-center gap-4">
            <div className="dark:bg-dark-600 flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-gray-100">
                {field?.value ? (
                    <img
                        src={field.value}
                        alt={`Current ${label.toLowerCase()}`}
                        className="h-full w-full object-contain"
                    />
                ) : (
                    <span className="dark:text-dark-300 text-xs text-gray-400">
                        None
                    </span>
                )}
            </div>

            <div className="flex items-center gap-2">
                <Button variant="outlined" className="gap-2">
                    {processing && <Spinner className="size-4" />}
                    <label className="cursor-pointer">
                        Upload {label.toLowerCase()}
                        <input
                            type="file"
                            accept={accept}
                            className="hidden"
                            disabled={processing}
                            onChange={handleUpload}
                        />
                    </label>
                </Button>

                {field?.has_value && (
                    <Button
                        variant="flat"
                        disabled={processing}
                        onClick={handleRemove}
                    >
                        Remove
                    </Button>
                )}
            </div>
        </div>
    );
}
