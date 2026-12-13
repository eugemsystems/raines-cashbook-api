import { usePage } from '@inertiajs/react';
import { useThemeContext } from '@tailux/app/contexts/theme/context';

/**
 * The full/wordmark logo to show in a header or sidebar — the dark-mode
 * variant (branding.logo_dark_path) when one's been uploaded and the app
 * is in dark mode, else the default logo, else null (render a fallback icon).
 */
export function useBrandLogo(): string | null {
    const { logoUrl, logoUrlDark } = usePage().props;
    const { isDark } = useThemeContext();

    return (isDark ? logoUrlDark : null) ?? logoUrl;
}
