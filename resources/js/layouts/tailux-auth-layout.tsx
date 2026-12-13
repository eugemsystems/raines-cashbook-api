import AppToaster from '@/components/app-toaster';
import BrandLogo from '@/components/brand-logo';
import ImpersonationBanner from '@/components/impersonation-banner';
import { Card } from '@tailux/components/ui';
import { ThemeProvider } from '@tailux/app/contexts/theme/Provider';
import type { AuthLayoutProps } from '@/types';

/**
 * The Tailux theme's own sign-in/sign-up page shell (demots/src/app/pages/Auth),
 * ported to Inertia — see routes/auth.php's ->rootView('app-guest') and
 * resources/views/app-guest.blade.php for the matching stylesheet swap.
 */
export default function TailuxAuthLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <ThemeProvider>
            {/* Defense in depth: a few of these "guest" pages (email
             * verification, password confirmation, 2FA challenge) are
             * reachable while impersonating someone — this is the only
             * way back if one of them ever strands an impersonating admin. */}
            {/* Without this, every toast fired on a sign-in page (a failed or
                successful password reset, a wrong code...) had nowhere to render. */}
            <AppToaster />
            <ImpersonationBanner />
            <main className="grid min-h-svh w-full grow grid-cols-1 place-items-center">
                <div className="w-full max-w-[26rem] p-4 sm:px-5">
                    <div className="text-center">
                        <BrandLogo className="mx-auto size-20" />
                        <div className="mt-4">
                            <h2 className="dark:text-dark-100 text-2xl font-semibold text-gray-600">
                                {title}
                            </h2>
                            <p className="dark:text-dark-300 text-gray-400">
                                {description}
                            </p>
                        </div>
                    </div>
                    <Card className="mt-5 rounded-lg p-5 lg:p-7">
                        {children}
                    </Card>
                </div>
            </main>
        </ThemeProvider>
    );
}
