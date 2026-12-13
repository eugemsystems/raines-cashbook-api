import { Check, ChevronsUpDown } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';

export type ComboboxOption = {
    value: string;
    label: string;
    icon?: React.ReactNode;
};

/**
 * A searchable, single-select dropdown — the "Select2-style" picker for
 * fields with too many options for a plain native `<select>` to stay
 * usable (e.g. picking one user out of a large team).
 */
export function Combobox({
    options,
    value,
    onChange,
    placeholder = 'Select…',
    searchPlaceholder = 'Search…',
    emptyMessage = 'Nothing found.',
    disabled,
    label,
}: {
    options: ComboboxOption[];
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyMessage?: string;
    disabled?: boolean;
    label?: string;
}) {
    const [open, setOpen] = useState(false);
    const selected = options.find((option) => option.value === value);

    return (
        <div className="input-root">
            {label && <span className="input-label">{label}</span>}

            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger
                    disabled={disabled}
                    className={cn(
                        'dark:border-dark-450 dark:bg-dark-700 dark:text-dark-100 dark:hover:border-dark-400 flex h-10 w-full items-center justify-between gap-2 rounded-lg border border-gray-300 bg-white px-3 text-sm hover:border-gray-400 disabled:cursor-not-allowed disabled:opacity-60',
                        label && 'mt-1.5',
                    )}
                >
                    <span className={cn('flex min-w-0 items-center gap-2 truncate', !selected && 'dark:text-dark-400 text-gray-400')}>
                        {selected?.icon}
                        {selected ? selected.label : placeholder}
                    </span>
                    <ChevronsUpDown className="dark:text-dark-400 size-4 shrink-0 text-gray-400" />
                </PopoverTrigger>

                <PopoverContent className="p-0" style={{ width: 'var(--radix-popover-trigger-width)' }}>
                    <Command>
                        <CommandInput placeholder={searchPlaceholder} />
                        <CommandList>
                            <CommandEmpty>{emptyMessage}</CommandEmpty>
                            <CommandGroup>
                                {options.map((option) => (
                                    <CommandItem
                                        key={option.value}
                                        value={option.label}
                                        onSelect={() => {
                                            onChange(option.value);
                                            setOpen(false);
                                        }}
                                    >
                                        {option.icon}
                                        <span className="min-w-0 flex-1 truncate">{option.label}</span>
                                        {option.value === value && <Check className="size-4 shrink-0" />}
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                        </CommandList>
                    </Command>
                </PopoverContent>
            </Popover>
        </div>
    );
}
