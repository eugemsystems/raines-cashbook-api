import AppLogoIcon from '@/components/app-logo-icon';
import { useBrandLogo } from '@/hooks/use-brand-logo';
import { cn } from '@/lib/utils';

/**
 * The uploaded logo (light or dark-mode variant, see useBrandLogo), falling
 * back to the app's own mark when no logo has been uploaded. Must render
 * inside a ThemeProvider — it needs `isDark` to pick the right variant.
 */
export default function BrandLogo({ className }: { className?: string }) {
    const logoUrl = useBrandLogo();

    return logoUrl ? (
        <img src={logoUrl} alt="" className={cn('object-contain', className)} />
    ) : (
        <AppLogoIcon
            className={cn(
                'fill-current text-primary-600 dark:text-primary-400',
                className,
            )}
        />
    );
}
