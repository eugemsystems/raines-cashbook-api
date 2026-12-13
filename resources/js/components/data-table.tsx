import { usePage } from '@inertiajs/react';
import { Columns3, Filter, Search, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import type { ActionTone } from '@/components/action-icon';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Badge,
    Button,
    Card,
    Checkbox,
    Input,
    Pagination,
    Select,
    Spinner,
    TBody,
    THead,
    Table,
    Td,
    Th,
    Tr,
} from '@tailux/components/ui';

export type FilterOption = { value: string; label: string };

export type DataTableColumn<T> = {
    id: string;
    header: string;
    cell: (row: T) => ReactNode;
    /** Plain text for the row — used by search and by select/text filters (client mode). */
    accessor?: (row: T) => string;
    /** Adds a per-column filter. With `serverKey` (server mode) the value is sent to the API under that name. */
    filter?:
        | { type: 'select'; options?: FilterOption[]; serverKey?: string }
        | { type: 'text'; serverKey?: string };
    /** Hidden until someone turns it on from the Columns menu. */
    defaultHidden?: boolean;
    /** Always shown and not listed in the Columns menu. */
    locked?: boolean;
    className?: string;
};

export type BulkAction<T> = {
    key: string;
    label: string;
    icon?: LucideIcon;
    tone?: ActionTone;
    visible?: boolean;
    /** Ask before running; omit for harmless actions. */
    confirm?: { title: string; description: (rows: T[]) => string; confirmLabel: string };
    run: (rows: T[]) => Promise<void> | void;
};

export type ServerQuery = {
    page: number;
    pageSize: number;
    search: string;
    filters: Record<string, string>;
};

type ServerMode = {
    total: number;
    /** Called on mount and whenever the page, page size, search or a filter changes. */
    onQueryChange: (query: ServerQuery) => void;
};

type DataTableProps<T> = {
    /** Unique per table — column visibility and page size are remembered under it. */
    id: string;
    columns: DataTableColumn<T>[];
    data: T[];
    rowKey: (row: T) => string | number;
    loading?: boolean;
    searchPlaceholder?: string;
    emptyMessage?: string;
    bulkActions?: BulkAction<T>[];
    isRowSelectable?: (row: T) => boolean;
    /** Extra controls on the right of the toolbar (e.g. an Add button, an Active/Deleted toggle). */
    toolbar?: ReactNode;
    /** Change this (e.g. an Active/Deleted switch) to send the table back to page 1 and clear the selection. */
    resetKey?: unknown;
    /** Let the server search/paginate (large datasets). Without it everything happens in the browser. */
    server?: ServerMode;
};

const STORAGE_PREFIX = 'datatable:';

function readStored<V>(key: string, fallback: V): V {
    try {
        const raw = localStorage.getItem(STORAGE_PREFIX + key);

        return raw === null ? fallback : (JSON.parse(raw) as V);
    } catch {
        return fallback;
    }
}

function writeStored(key: string, value: unknown): void {
    try {
        localStorage.setItem(STORAGE_PREFIX + key, JSON.stringify(value));
    } catch {
        // Storage can be unavailable (private windows) — the table still works.
    }
}

export function DataTable<T>({
    id,
    columns,
    data,
    rowKey,
    loading = false,
    searchPlaceholder = 'Search…',
    emptyMessage = 'Nothing to show.',
    bulkActions = [],
    isRowSelectable = () => true,
    toolbar,
    resetKey,
    server,
}: DataTableProps<T>) {
    const { tableDefaults } = usePage().props;
    const pageSizes = tableDefaults?.pageSizes ?? [10, 25, 50, 100];
    const systemPageSize = tableDefaults?.pageSize ?? 25;

    // A person's own choice (remembered per table) wins over the system default.
    const [pageSize, setPageSize] = useState<number>(() => {
        const stored = readStored<number | null>(`${id}:pageSize`, null);

        return stored !== null && pageSizes.includes(stored) ? stored : systemPageSize;
    });
    const [page, setPage] = useState(1);
    const [search, setSearch] = useState('');
    const [debouncedSearch, setDebouncedSearch] = useState('');
    const [filters, setFilters] = useState<Record<string, string>>({});
    const [showFilters, setShowFilters] = useState(false);
    const [hiddenColumns, setHiddenColumns] = useState<string[]>(() =>
        readStored<string[]>(
            `${id}:hidden`,
            columns.filter((column) => column.defaultHidden).map((column) => column.id),
        ),
    );
    const [selected, setSelected] = useState<Map<string | number, T>>(new Map());
    const [pendingAction, setPendingAction] = useState<BulkAction<T> | null>(null);
    const [running, setRunning] = useState(false);

    useEffect(() => {
        const timeout = setTimeout(() => setDebouncedSearch(search), 300);

        return () => clearTimeout(timeout);
    }, [search]);

    // Any change to what is being asked for restarts at page 1.
    const firstRender = useRef(true);
    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        setPage(1);
    }, [debouncedSearch, filters, pageSize]);

    useEffect(() => {
        setPage(1);
        setSelected(new Map());
    }, [resetKey]);

    // A string, not an object: `columns` is a fresh array on every parent
    // render, so an object dependency would re-fire the query effect (and the
    // parent's fetch) in an endless loop.
    const serverFiltersKey = useMemo(() => {
        const result: Record<string, string> = {};

        for (const column of columns) {
            const key = column.filter?.serverKey;

            if (key && filters[column.id]) {
                result[key] = filters[column.id];
            }
        }

        return JSON.stringify(result);
    }, [columns, filters]);

    useEffect(() => {
        server?.onQueryChange({
            page,
            pageSize,
            search: debouncedSearch,
            filters: JSON.parse(serverFiltersKey) as Record<string, string>,
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [page, pageSize, debouncedSearch, serverFiltersKey]);

    const visibleColumns = columns.filter((column) => column.locked || !hiddenColumns.includes(column.id));

    // Client mode: search + column filters + slicing happen here. Server mode:
    // the API already did the search and the paging; only column filters
    // without a `serverKey` are applied to the rows we were given.
    const filteredRows = useMemo(() => {
        const term = debouncedSearch.trim().toLowerCase();

        return data.filter((row) => {
            if (!server && term) {
                const haystack = columns.map((column) => column.accessor?.(row) ?? '').join(' ').toLowerCase();

                if (!haystack.includes(term)) {
                    return false;
                }
            }

            return columns.every((column) => {
                const value = filters[column.id];

                if (!value || !column.filter || (server && column.filter.serverKey)) {
                    return true;
                }

                const cellText = (column.accessor?.(row) ?? '').toLowerCase();

                return column.filter.type === 'select' ? cellText === value.toLowerCase() : cellText.includes(value.toLowerCase());
            });
        });
    }, [data, columns, debouncedSearch, filters, server]);

    const total = server ? server.total : filteredRows.length;
    const pageCount = Math.max(1, Math.ceil(total / pageSize));
    const currentPage = Math.min(page, pageCount);
    const rows = server ? filteredRows : filteredRows.slice((currentPage - 1) * pageSize, currentPage * pageSize);
    const rangeStart = total === 0 ? 0 : (currentPage - 1) * pageSize + 1;
    const rangeEnd = Math.min(total, currentPage * pageSize);

    const selectableRows = rows.filter(isRowSelectable);
    const allOnPageSelected = selectableRows.length > 0 && selectableRows.every((row) => selected.has(rowKey(row)));
    const activeFilterCount = Object.values(filters).filter(Boolean).length;
    const filterableColumns = columns.filter((column) => column.filter);
    const visibleBulkActions = bulkActions.filter((action) => action.visible !== false);
    const selectable = visibleBulkActions.length > 0;

    function toggleRow(row: T) {
        setSelected((previous) => {
            const next = new Map(previous);

            if (next.has(rowKey(row))) {
                next.delete(rowKey(row));
            } else {
                next.set(rowKey(row), row);
            }

            return next;
        });
    }

    function togglePage() {
        setSelected((previous) => {
            const next = new Map(previous);

            for (const row of selectableRows) {
                if (allOnPageSelected) {
                    next.delete(rowKey(row));
                } else {
                    next.set(rowKey(row), row);
                }
            }

            return next;
        });
    }

    function toggleColumn(columnId: string, visible: boolean) {
        const next = visible ? hiddenColumns.filter((hidden) => hidden !== columnId) : [...hiddenColumns, columnId];

        setHiddenColumns(next);
        writeStored(`${id}:hidden`, next);
    }

    function changePageSize(size: number) {
        setPageSize(size);
        writeStored(`${id}:pageSize`, size);
    }

    async function runAction(action: BulkAction<T>) {
        setRunning(true);

        try {
            await action.run(Array.from(selected.values()));
            setSelected(new Map());
        } finally {
            setRunning(false);
            setPendingAction(null);
        }
    }

    function startAction(action: BulkAction<T>) {
        if (action.confirm) {
            setPendingAction(action);
        } else {
            void runAction(action);
        }
    }

    return (
        <Card className="p-4 sm:p-5">
            <div className="flex flex-wrap items-center gap-2">
                <div className="relative w-full sm:w-72">
                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-gray-400" />
                    <Input
                        placeholder={searchPlaceholder}
                        className="rounded-xl"
                        classNames={{ input: 'pl-9' }}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </div>

                {filterableColumns.length > 0 && (
                    <Button
                        variant={showFilters || activeFilterCount > 0 ? 'soft' : 'outlined'}
                        color={showFilters || activeFilterCount > 0 ? 'primary' : undefined}
                        className="h-9 gap-1.5"
                        onClick={() => setShowFilters((open) => !open)}
                    >
                        <Filter className="size-4" />
                        Filters
                        {activeFilterCount > 0 && <Badge color="primary">{activeFilterCount}</Badge>}
                    </Button>
                )}

                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="outlined" className="h-9 gap-1.5">
                            <Columns3 className="size-4" />
                            Columns
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start" className="w-48">
                        <DropdownMenuLabel>Show columns</DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        {columns
                            .filter((column) => !column.locked)
                            .map((column) => (
                                <DropdownMenuCheckboxItem
                                    key={column.id}
                                    checked={!hiddenColumns.includes(column.id)}
                                    onCheckedChange={(checked) => toggleColumn(column.id, checked)}
                                    onSelect={(event) => event.preventDefault()}
                                >
                                    {column.header}
                                </DropdownMenuCheckboxItem>
                            ))}
                    </DropdownMenuContent>
                </DropdownMenu>

                {toolbar && <div className="flex flex-wrap items-center gap-2 sm:ml-auto">{toolbar}</div>}
            </div>

            {showFilters && filterableColumns.length > 0 && (
                <div className="dark:bg-dark-800 mt-3 grid grid-cols-1 gap-3 rounded-xl bg-gray-50 p-3 sm:grid-cols-2 lg:grid-cols-4">
                    {filterableColumns.map((column) => {
                        const filter = column.filter!;
                        const value = filters[column.id] ?? '';
                        const options: FilterOption[] =
                            filter.type === 'select'
                                ? (filter.options ??
                                  Array.from(new Set(data.map((row) => column.accessor?.(row) ?? '').filter(Boolean)))
                                      .sort()
                                      .map((option) => ({ value: option, label: option })))
                                : [];

                        return filter.type === 'select' ? (
                            <Select
                                key={column.id}
                                label={column.header}
                                data={[{ value: '', label: 'All' }, ...options]}
                                value={value}
                                onChange={(event) => setFilters((previous) => ({ ...previous, [column.id]: event.target.value }))}
                            />
                        ) : (
                            <Input
                                key={column.id}
                                label={column.header}
                                value={value}
                                onChange={(event) => setFilters((previous) => ({ ...previous, [column.id]: event.target.value }))}
                            />
                        );
                    })}
                    {activeFilterCount > 0 && (
                        <div className="flex items-end">
                            <Button variant="flat" className="gap-1.5" onClick={() => setFilters({})}>
                                <X className="size-4" />
                                Clear filters
                            </Button>
                        </div>
                    )}
                </div>
            )}

            {selectable && selected.size > 0 && (
                <div className="bg-primary-500/10 mt-3 flex flex-wrap items-center gap-2 rounded-xl px-3 py-2">
                    <span className="text-primary-700 dark:text-primary-300 text-sm font-medium">{selected.size} selected</span>
                    {visibleBulkActions.map((action) => (
                        <Button
                            key={action.key}
                            variant="outlined"
                            color={action.tone === 'danger' ? 'error' : undefined}
                            className="h-8 gap-1.5 px-3 text-sm"
                            disabled={running}
                            onClick={() => startAction(action)}
                        >
                            {action.icon && <action.icon className="size-4" />}
                            {action.label}
                        </Button>
                    ))}
                    <Button variant="flat" className="h-8 px-3 text-sm" onClick={() => setSelected(new Map())}>
                        Clear
                    </Button>
                </div>
            )}

            <div className="mt-3 overflow-x-auto">
                {loading ? (
                    <div className="flex justify-center py-10">
                        <Spinner />
                    </div>
                ) : (
                    <Table hoverable className="w-full text-left">
                        <THead>
                            <Tr>
                                {selectable && (
                                    <Th className="w-10 py-2">
                                        <Checkbox checked={allOnPageSelected} onChange={togglePage} />
                                    </Th>
                                )}
                                {visibleColumns.map((column) => (
                                    <Th key={column.id} className="py-2">
                                        {column.header}
                                    </Th>
                                ))}
                            </Tr>
                        </THead>
                        <TBody>
                            {rows.map((row) => (
                                <Tr key={rowKey(row)}>
                                    {selectable && (
                                        <Td className="py-3">
                                            <Checkbox
                                                checked={selected.has(rowKey(row))}
                                                disabled={!isRowSelectable(row)}
                                                onChange={() => toggleRow(row)}
                                            />
                                        </Td>
                                    )}
                                    {visibleColumns.map((column) => (
                                        <Td key={column.id} className={column.className ?? 'py-3'}>
                                            {column.cell(row)}
                                        </Td>
                                    ))}
                                </Tr>
                            ))}
                            {rows.length === 0 && (
                                <Tr>
                                    <Td colSpan={visibleColumns.length + (selectable ? 1 : 0)} className="py-10 text-center text-gray-500">
                                        {emptyMessage}
                                    </Td>
                                </Tr>
                            )}
                        </TBody>
                    </Table>
                )}
            </div>

            <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                <div className="dark:text-dark-300 flex items-center gap-3 text-sm text-gray-500">
                    <span>
                        {rangeStart}–{rangeEnd} of {total}
                    </span>
                    <label className="flex items-center gap-2">
                        Rows per page
                        <Select
                            data={pageSizes.map((size) => ({ value: String(size), label: String(size) }))}
                            value={String(pageSize)}
                            onChange={(event) => changePageSize(Number(event.target.value))}
                            classNames={{ root: 'w-20' }}
                        />
                    </label>
                </div>

                {pageCount > 1 && <Pagination total={pageCount} value={currentPage} onChange={setPage} />}
            </div>

            <ConfirmDialog
                open={pendingAction !== null}
                onOpenChange={(open) => !open && setPendingAction(null)}
                title={pendingAction?.confirm?.title ?? ''}
                description={pendingAction?.confirm?.description(Array.from(selected.values())) ?? ''}
                confirmLabel={pendingAction?.confirm?.confirmLabel ?? 'Confirm'}
                tone={pendingAction?.tone ?? 'danger'}
                icon={pendingAction?.icon}
                processing={running}
                onConfirm={() => pendingAction && void runAction(pendingAction)}
            />
        </Card>
    );
}
