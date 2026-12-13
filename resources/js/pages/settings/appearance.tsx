import { userCan } from '@/lib/permissions';
import { Head, usePage } from '@inertiajs/react';
import clsx from 'clsx';
import type { ReactNode } from 'react';
import RoleLayoutSettings from '@/components/role-layout-settings';
import SettingsSection, {
    SettingsDivider,
} from '@/components/settings-section';
import { edit as editAppearance } from '@/routes/appearance';
import { useThemeContext } from '@tailux/app/contexts/theme/context';
import { colors } from '@tailux/constants/colors';
import type {
    DarkColor,
    LightColor,
    Notification,
    PrimaryColor,
    ThemeLayout,
} from '@tailux/configs/@types/theme';
import { Button, Select, Switch } from '@tailux/components/ui';

const themeLayouts: { value: ThemeLayout; label: string }[] = [
    { value: 'sideblock', label: 'Sideblock' },
    { value: 'main-layout', label: 'Main Layout' },
];

const primaryColors: PrimaryColor[] = [
    'indigo',
    'blue',
    'green',
    'amber',
    'purple',
    'rose',
];
const lightColors: LightColor[] = ['slate', 'gray', 'neutral'];
const darkColors: DarkColor[] = ['mint', 'navy', 'mirage', 'cinder', 'black'];

const cardSkins = [
    { value: 'shadow', label: 'Shadow' },
    { value: 'bordered', label: 'Bordered' },
];

const notificationPos: {
    value: NonNullable<Notification['position']>;
    label: string;
}[] = [
        { value: 'top-left', label: 'Top Left' },
        { value: 'top-center', label: 'Top Center' },
        { value: 'top-right', label: 'Top Right' },
        { value: 'bottom-left', label: 'Bottom Left' },
        { value: 'bottom-center', label: 'Bottom Center' },
        { value: 'bottom-right', label: 'Bottom Right' },
    ];

const MAX_NOTIFICATION_COUNT = 5;

function RadioCard({
    name,
    value,
    checked,
    onChange,
    className,
    children,
}: {
    name: string;
    value: string;
    checked: boolean;
    onChange: (value: string) => void;
    className?: string;
    children: ReactNode;
}) {
    return (
        <label className={clsx('cursor-pointer outline-hidden', className)}>
            <input
                type="radio"
                name={name}
                value={value}
                checked={checked}
                onChange={() => onChange(value)}
                className="peer sr-only"
            />
            {children}
        </label>
    );
}

const ringClass =
    'peer-checked:ring-primary-600 dark:peer-checked:ring-primary-500 dark:peer-checked:ring-offset-dark-700 peer-checked:ring-2 peer-checked:ring-offset-2 peer-checked:ring-offset-white transition-all';

export default function Appearance() {
    const theme = useThemeContext();
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Appearance settings" />

            <SettingsSection
                title="Appearance"
                description="Customize the appearance of the app. Select theme colors and mode to change the look of the app."
            >
                <div className="space-y-8">
                    <div>
                        <p className="dark:text-dark-100 text-base font-medium text-gray-800">
                            Theme
                        </p>
                        <p className="mt-0.5 text-sm text-gray-500">
                            You can select a theme color from the list below.
                        </p>
                        <div className="mt-4 flex flex-wrap gap-6">
                            <RadioCard
                                name="theme-mode"
                                value="system"
                                checked={theme.themeMode === 'system'}
                                onChange={(v) =>
                                    theme.setThemeMode(
                                        v as (typeof theme)['themeMode'],
                                    )
                                }
                                className="w-44"
                            >
                                <div
                                    className={clsx(
                                        'bg-dark-900 relative overflow-hidden rounded-lg border-2 dark:border-transparent',
                                        ringClass,
                                    )}
                                >
                                    <div
                                        style={{
                                            clipPath:
                                                'polygon(50% 50%, 100% 0, 0 0, 0% 100%)',
                                        }}
                                        className="w-full space-y-2 bg-gray-50 p-1.5"
                                    >
                                        <div className="w-full space-y-2 rounded-sm bg-white p-2 shadow-xs">
                                            <div className="bg-gray-150 h-2 w-9/12 rounded-lg" />
                                            <div className="bg-gray-150 h-2 w-11/12 rounded-lg" />
                                        </div>
                                        <div className="flex items-center space-x-2 rounded-sm bg-white p-2 shadow-xs">
                                            <div className="bg-gray-150 size-4 shrink-0 rounded-full" />
                                            <div className="bg-gray-150 h-2 w-full rounded-lg" />
                                        </div>
                                        <div className="flex items-center space-x-2 rounded-sm bg-white p-2 shadow-xs">
                                            <div className="bg-gray-150 size-4 shrink-0 rounded-full" />
                                            <div className="bg-gray-150 h-2 w-9/12 rounded-lg" />
                                        </div>
                                    </div>
                                    <div
                                        style={{
                                            clipPath:
                                                'polygon(50% 50%, 100% 0, 100% 100%, 0% 100%)',
                                        }}
                                        className="absolute inset-0 space-y-2 p-1.5"
                                    >
                                        <div className="bg-dark-700 w-full space-y-2 rounded-sm p-2 shadow-xs">
                                            <div className="bg-dark-400 h-2 w-9/12 rounded-lg" />
                                            <div className="bg-dark-400 h-2 w-11/12 rounded-lg" />
                                        </div>
                                        <div className="bg-dark-700 flex items-center space-x-2 rounded-sm p-2 shadow-xs">
                                            <div className="bg-dark-400 size-4 shrink-0 rounded-full" />
                                            <div className="bg-dark-400 h-2 w-full rounded-lg" />
                                        </div>
                                        <div className="bg-dark-700 flex items-center space-x-2 rounded-sm p-2 shadow-xs">
                                            <div className="bg-dark-400 size-4 shrink-0 rounded-full" />
                                            <div className="bg-dark-400 h-2 w-9/12 rounded-lg" />
                                        </div>
                                    </div>
                                </div>
                                <p className="mt-1.5 text-center">System</p>
                            </RadioCard>

                            <RadioCard
                                name="theme-mode"
                                value="light"
                                checked={theme.themeMode === 'light'}
                                onChange={(v) =>
                                    theme.setThemeMode(
                                        v as (typeof theme)['themeMode'],
                                    )
                                }
                                className="w-44"
                            >
                                <div
                                    className={clsx(
                                        'relative overflow-hidden rounded-lg border-2 dark:border-transparent',
                                        ringClass,
                                    )}
                                >
                                    <div className="w-full space-y-2 bg-gray-50 p-1.5">
                                        <div className="w-full space-y-2 rounded-sm bg-white p-2 shadow-xs">
                                            <div className="bg-gray-150 h-2 w-9/12 rounded-lg" />
                                            <div className="bg-gray-150 h-2 w-11/12 rounded-lg" />
                                        </div>
                                        <div className="flex items-center space-x-2 rounded-sm bg-white p-2 shadow-xs">
                                            <div className="bg-gray-150 size-4 shrink-0 rounded-full" />
                                            <div className="bg-gray-150 h-2 w-full rounded-lg" />
                                        </div>
                                        <div className="flex items-center space-x-2 rounded-sm bg-white p-2 shadow-xs">
                                            <div className="bg-gray-150 size-4 shrink-0 rounded-full" />
                                            <div className="bg-gray-150 h-2 w-9/12 rounded-lg" />
                                        </div>
                                    </div>
                                </div>
                                <p className="mt-1.5 text-center">Light</p>
                            </RadioCard>

                            <RadioCard
                                name="theme-mode"
                                value="dark"
                                checked={theme.themeMode === 'dark'}
                                onChange={(v) =>
                                    theme.setThemeMode(
                                        v as (typeof theme)['themeMode'],
                                    )
                                }
                                className="w-44"
                            >
                                <div
                                    className={clsx(
                                        'bg-dark-900 relative overflow-hidden rounded-lg border border-transparent',
                                        ringClass,
                                    )}
                                >
                                    <div className="bg-dark-900 w-full space-y-2 p-1.5">
                                        <div className="bg-dark-700 w-full space-y-2 rounded-sm p-2 shadow-xs">
                                            <div className="bg-dark-400 h-2 w-9/12 rounded-lg" />
                                            <div className="bg-dark-400 h-2 w-11/12 rounded-lg" />
                                        </div>
                                        <div className="bg-dark-700 flex items-center space-x-2 rounded-sm p-2 shadow-xs">
                                            <div className="bg-dark-400 size-4 shrink-0 rounded-full" />
                                            <div className="bg-dark-400 h-2 w-full rounded-lg" />
                                        </div>
                                        <div className="bg-dark-700 flex items-center space-x-2 rounded-sm p-2 shadow-xs">
                                            <div className="bg-dark-400 size-4 shrink-0 rounded-full" />
                                            <div className="bg-dark-400 h-2 w-9/12 rounded-lg" />
                                        </div>
                                    </div>
                                </div>
                                <p className="mt-1.5 text-center">Dark</p>
                            </RadioCard>
                        </div>
                    </div>

                    <div>
                        <p className="dark:text-dark-100 text-base font-medium text-gray-800">
                            Layout
                        </p>
                        <p className="mt-0.5 text-sm text-gray-500">
                            Choose the sidebar navigation style for the app.
                        </p>
                        <div className="mt-4 flex flex-wrap gap-6">
                            {themeLayouts.map(({ value, label }) => (
                                <RadioCard
                                    key={value}
                                    name="theme-layout"
                                    value={value}
                                    checked={theme.themeLayout === value}
                                    onChange={(v) =>
                                        theme.setThemeLayout(v as ThemeLayout)
                                    }
                                    className="w-44"
                                >
                                    <div
                                        className={clsx(
                                            'dark:bg-dark-700 relative flex h-24 w-full gap-1 overflow-hidden rounded-lg border-2 bg-gray-50 p-1.5 dark:border-transparent',
                                            ringClass,
                                        )}
                                    >
                                        {value === 'sideblock' ? (
                                            <>
                                                <div className="bg-gray-150 dark:bg-dark-400 h-full w-6 rounded-sm" />
                                                <div className="dark:bg-dark-500 h-full flex-1 space-y-1.5 rounded-sm bg-white p-1.5">
                                                    <div className="bg-gray-150 dark:bg-dark-400 h-2 w-full rounded-full" />
                                                    <div className="bg-gray-150 dark:bg-dark-400 h-2 w-2/3 rounded-full" />
                                                </div>
                                            </>
                                        ) : (
                                            <>
                                                <div className="bg-gray-150 dark:bg-dark-400 h-full w-3 rounded-sm" />
                                                <div className="bg-gray-150 dark:bg-dark-400 h-full w-5 rounded-sm" />
                                                <div className="dark:bg-dark-500 h-full flex-1 space-y-1.5 rounded-sm bg-white p-1.5">
                                                    <div className="bg-gray-150 dark:bg-dark-400 h-2 w-full rounded-full" />
                                                    <div className="bg-gray-150 dark:bg-dark-400 h-2 w-2/3 rounded-full" />
                                                </div>
                                            </>
                                        )}
                                    </div>
                                    <p className="mt-1.5 text-center">
                                        {label}
                                    </p>
                                </RadioCard>
                            ))}
                        </div>
                    </div>

                    <div>
                        <p className="dark:text-dark-100 text-base font-medium text-gray-800">
                            Primary Color
                        </p>
                        <p className="mt-0.5 text-sm text-gray-500">
                            Choose a color that will be used as the primary
                            color for your theme.
                        </p>
                        <div className="mt-4 flex w-fit flex-wrap gap-4 sm:gap-5">
                            {primaryColors.map((color) => {
                                const checked =
                                    theme.primaryColorScheme.name === color;
                                return (
                                    <RadioCard
                                        key={color}
                                        name="primary-color"
                                        value={color}
                                        checked={checked}
                                        onChange={(v) =>
                                            theme.setPrimaryColorScheme(
                                                v as PrimaryColor,
                                            )
                                        }
                                        className={clsx(
                                            'flex h-14 w-16 items-center justify-center rounded-lg border',
                                            checked
                                                ? 'border-primary-500'
                                                : 'dark:border-dark-500 border-gray-200',
                                        )}
                                    >
                                        <div
                                            className={clsx(
                                                'mask is-diamond size-6 transition-all',
                                                checked &&
                                                    'scale-110 rotate-45',
                                            )}
                                            style={{
                                                backgroundColor:
                                                    colors[color][500],
                                            }}
                                        />
                                    </RadioCard>
                                );
                            })}
                        </div>
                    </div>

                    <div>
                        <p className="dark:text-dark-100 text-base font-medium text-gray-800">
                            Light Color Scheme
                        </p>
                        <p className="mt-0.5 text-sm text-gray-500">
                            Select light color scheme that will be used for
                            your theme.
                        </p>
                        <div className="mt-4 flex flex-wrap gap-4">
                            {lightColors.map((color) => (
                                <RadioCard
                                    key={color}
                                    name="light-color-scheme"
                                    value={color}
                                    checked={
                                        theme.lightColorScheme.name === color
                                    }
                                    onChange={(v) =>
                                        theme.setLightColorScheme(
                                            v as LightColor,
                                        )
                                    }
                                    className="w-32"
                                >
                                    <div
                                        className={clsx(
                                            'relative overflow-hidden rounded-lg border-2 dark:border-transparent',
                                            ringClass,
                                        )}
                                    >
                                        <div
                                            className="w-full space-y-2 p-1.5"
                                            style={{
                                                backgroundColor:
                                                    colors[color][200],
                                            }}
                                        >
                                            <div className="w-full space-y-2 rounded-sm bg-white p-2 shadow-xs">
                                                <div
                                                    className="h-2 w-9/12 rounded-lg"
                                                    style={{
                                                        backgroundColor:
                                                            colors[color][400],
                                                    }}
                                                />
                                                <div
                                                    className="h-2 w-11/12 rounded-lg"
                                                    style={{
                                                        backgroundColor:
                                                            colors[color][400],
                                                    }}
                                                />
                                            </div>
                                            <div className="flex items-center space-x-2 rounded-sm bg-white p-2 shadow-xs">
                                                <div
                                                    className="size-4 shrink-0 rounded-full"
                                                    style={{
                                                        backgroundColor:
                                                            colors[color][400],
                                                    }}
                                                />
                                                <div
                                                    className="h-2 w-full rounded-lg"
                                                    style={{
                                                        backgroundColor:
                                                            colors[color][400],
                                                    }}
                                                />
                                            </div>
                                        </div>
                                    </div>
                                    <p className="mt-1.5 text-center capitalize">
                                        {color}
                                    </p>
                                </RadioCard>
                            ))}
                        </div>
                    </div>

                    <div>
                        <p className="dark:text-dark-100 text-base font-medium text-gray-800">
                            Dark Color Scheme
                        </p>
                        <p className="mt-0.5 text-sm text-gray-500">
                            Select dark color scheme that will be used for
                            your theme.
                        </p>
                        <div className="mt-4 flex flex-wrap gap-4">
                            {darkColors.map((color) => (
                                <RadioCard
                                    key={color}
                                    name="dark-color-scheme"
                                    value={color}
                                    checked={
                                        theme.darkColorScheme.name === color
                                    }
                                    onChange={(v) =>
                                        theme.setDarkColorScheme(
                                            v as DarkColor,
                                        )
                                    }
                                    className="w-32"
                                >
                                    <div
                                        className={clsx(
                                            'relative overflow-hidden rounded-lg',
                                            ringClass,
                                        )}
                                    >
                                        <div
                                            className="w-full space-y-2 p-1.5"
                                            style={{
                                                backgroundColor:
                                                    colors[color][900],
                                            }}
                                        >
                                            <div
                                                className="w-full space-y-2 rounded-sm p-2 shadow-xs"
                                                style={{
                                                    backgroundColor:
                                                        colors[color][700],
                                                }}
                                            >
                                                <div
                                                    className="h-2 w-9/12 rounded-lg"
                                                    style={{
                                                        backgroundColor:
                                                            colors[color][400],
                                                    }}
                                                />
                                                <div
                                                    className="h-2 w-11/12 rounded-lg"
                                                    style={{
                                                        backgroundColor:
                                                            colors[color][400],
                                                    }}
                                                />
                                            </div>
                                            <div
                                                className="flex items-center space-x-2 rounded-sm p-2 shadow-xs"
                                                style={{
                                                    backgroundColor:
                                                        colors[color][700],
                                                }}
                                            >
                                                <div
                                                    className="size-4 shrink-0 rounded-full"
                                                    style={{
                                                        backgroundColor:
                                                            colors[color][400],
                                                    }}
                                                />
                                                <div
                                                    className="h-2 w-full rounded-lg"
                                                    style={{
                                                        backgroundColor:
                                                            colors[color][400],
                                                    }}
                                                />
                                            </div>
                                        </div>
                                    </div>
                                    <p className="mt-1.5 text-center capitalize">
                                        {color}
                                    </p>
                                </RadioCard>
                            ))}
                        </div>
                    </div>
                </div>

                <SettingsDivider />

                <div>
                    <p className="dark:text-dark-100 text-base font-medium text-gray-800">
                        Notification
                    </p>
                    <p className="mt-0.5 text-sm text-gray-500">
                        Choose notification position and group style for your
                        application.
                    </p>

                    <div className="mt-3">
                        <p className="text-sm text-gray-500">
                            Notification Group Style
                        </p>
                        <div className="mt-3 grid max-w-xl gap-4 text-center sm:grid-cols-2">
                            <RadioCard
                                name="notification-style"
                                value="stack"
                                checked={!theme.notification.isExpanded}
                                onChange={() =>
                                    theme.setNotificationExpand(false)
                                }
                            >
                                <div
                                    className={clsx(
                                        'dark:border-dark-500 relative flex h-52 w-full items-center rounded-lg border border-gray-200 px-3 py-4',
                                        ringClass,
                                    )}
                                >
                                    <div className="w-full -space-y-6">
                                        {[0.9, 0.95, 1].map((scale, i) => (
                                            <div
                                                key={i}
                                                className="dark:border-dark-500 dark:bg-dark-600 relative flex h-12 w-full flex-col justify-center space-y-2 rounded-sm border bg-white p-2 shadow-[0_4px_12px_#0000001a] dark:shadow-none"
                                                style={{
                                                    transform: `scale(${scale})`,
                                                }}
                                            >
                                                <div className="bg-gray-150 dark:bg-dark-400 h-2 w-11/12 rounded-lg" />
                                                <div className="bg-gray-150 dark:bg-dark-400 h-2 w-9/12 rounded-lg" />
                                            </div>
                                        ))}
                                    </div>
                                </div>
                                <p className="mt-2">Stacked</p>
                            </RadioCard>

                            <RadioCard
                                name="notification-style"
                                value="expand"
                                checked={theme.notification.isExpanded}
                                onChange={() =>
                                    theme.setNotificationExpand(true)
                                }
                            >
                                <div
                                    className={clsx(
                                        'dark:border-dark-500 relative flex h-52 w-full flex-col justify-between space-y-2 rounded-lg border border-gray-200 px-4 py-5',
                                        ringClass,
                                    )}
                                >
                                    {Array.from({ length: 3 }).map((_, i) => (
                                        <div
                                            key={i}
                                            className="dark:border-dark-500 dark:bg-dark-600 relative flex h-12 w-full flex-col justify-center space-y-2 rounded-sm border bg-white p-2 shadow-[0_4px_12px_#0000001a] dark:shadow-none"
                                        >
                                            <div className="bg-gray-150 dark:bg-dark-400 h-2 w-9/12 rounded-lg" />
                                            <div className="bg-gray-150 dark:bg-dark-400 h-2 w-11/12 rounded-lg" />
                                        </div>
                                    ))}
                                </div>
                                <p className="mt-2">Expanded</p>
                            </RadioCard>
                        </div>
                    </div>

                    <div className="mt-4">
                        <p className="text-sm text-gray-500">
                            Notification Max Count
                        </p>
                        <div className="mt-3 flex w-full max-w-sm space-x-0.5 text-center">
                            {Array.from({
                                length: MAX_NOTIFICATION_COUNT,
                            }).map((_, i) => {
                                const count = i + 1;
                                const checked =
                                    theme.notification.visibleToasts ===
                                    count;
                                return (
                                    <RadioCard
                                        key={count}
                                        name="notification-max-count"
                                        value={String(count)}
                                        checked={checked}
                                        onChange={() =>
                                            theme.setNotificationMaxCount(
                                                count,
                                            )
                                        }
                                        className={clsx(
                                            'flex-1 border-2 border-transparent border-b-current pb-1 text-base font-medium',
                                            checked
                                                ? 'text-primary-600 dark:text-primary-400'
                                                : 'dark:text-dark-300 text-gray-500',
                                        )}
                                    >
                                        {count}
                                    </RadioCard>
                                );
                            })}
                        </div>
                    </div>

                    <div className="mt-5 grid grid-cols-1 md:grid-cols-3">
                        <p className="my-auto">Notification Position:</p>
                        <Select
                            classNames={{
                                root: 'mt-1.5 flex-1 md:col-span-2 md:mt-0',
                            }}
                            data={notificationPos}
                            value={theme.notification.position}
                            onChange={(e) =>
                                theme.setNotificationPosition(
                                    e.target
                                        .value as Notification['position'],
                                )
                            }
                        />
                    </div>
                </div>

                <SettingsDivider />

                <div className="space-y-5">
                    <div className="grid grid-cols-1 md:grid-cols-3">
                        <p className="my-auto">Card Skin:</p>
                        <Select
                            classNames={{
                                root: 'mt-1.5 flex-1 md:col-span-2 md:mt-0',
                            }}
                            data={cardSkins}
                            value={theme.cardSkin}
                            onChange={(e) =>
                                theme.setCardSkin(
                                    e.target
                                        .value as (typeof theme)['cardSkin'],
                                )
                            }
                        />
                    </div>
                    <div className="grid grid-cols-1 md:grid-cols-3">
                        <p className="my-auto">Theme Chrome Mode:</p>
                        <div className="dark:border-dark-450 mt-1.5 flex flex-1 items-center justify-between space-x-2 rounded-lg border border-gray-300 px-3 py-2 md:col-span-2 md:mt-0">
                            <p className="dark:text-dark-100 text-gray-800">
                                Monochrome Mode
                            </p>
                            <Switch
                                checked={theme.isMonochrome}
                                onChange={(e) =>
                                    theme.setMonochromeMode(e.target.checked)
                                }
                            />
                        </div>
                    </div>
                </div>

                {userCan(auth.user, 'core.appearance.manage') && (
                    <>
                        <SettingsDivider />
                        <RoleLayoutSettings />
                    </>
                )}

                <div className="mt-10">
                    <Button color="primary" onClick={theme.resetTheme}>
                        Reset Theme
                    </Button>
                </div>
            </SettingsSection>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Appearance settings',
            href: editAppearance(),
        },
    ],
};
