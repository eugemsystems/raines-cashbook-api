import { Button } from '@tailux/components/ui';

/**
 * Plain <a> links, not api.ts fetch calls: signing in with a provider is a
 * full-page browser redirect (to the provider's consent screen and back),
 * not an XHR request. Logos match the Tailux theme's own (demots/public/images/logos).
 */
export default function SocialLoginButtons() {
    return (
        <div className="flex gap-4">
            <Button
                component="a"
                href="/api/v1/auth/google/redirect"
                className="h-10 flex-1 gap-3"
                variant="outlined"
            >
                <img
                    className="size-5.5"
                    src="/images/logos/google.svg"
                    alt="Google"
                />
                <span>Google</span>
            </Button>

            <Button
                component="a"
                href="/api/v1/auth/github/redirect"
                className="h-10 flex-1 gap-3"
                variant="outlined"
            >
                <img
                    className="size-5.5"
                    src="/images/logos/github.svg"
                    alt="GitHub"
                />
                <span>GitHub</span>
            </Button>
        </div>
    );
}
