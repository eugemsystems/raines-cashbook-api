import { createPortal } from 'react-dom';
import { Toaster } from 'sonner';
import { useThemeContext } from '@tailux/app/contexts/theme/context';

/**
 * The one toast host for every layout (app shell and sign-in pages alike).
 * Portalled to <body>: Sonner renders an in-flow <section>, and as a direct
 * child of the app shell's grid it would become a row of its own and push the
 * header/main into the wrong rows. Must sit inside a ThemeProvider.
 */
export default function AppToaster() {
    const { isDark } = useThemeContext();

    if (typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <Toaster richColors closeButton position="top-right" theme={isDark ? 'dark' : 'light'} />,
        document.body,
    );
}
