import { useEffect, useRef } from 'react';

declare global {
    interface Window {
        grecaptcha?: {
            render: (
                container: HTMLElement,
                params: {
                    sitekey: string;
                    callback: (token: string) => void;
                    'expired-callback'?: () => void;
                },
            ) => number;
        };
        onRecaptchaApiLoad?: () => void;
    }
}

let scriptPromise: Promise<void> | null = null;

function loadRecaptchaScript(): Promise<void> {
    scriptPromise ??= new Promise((resolve) => {
        window.onRecaptchaApiLoad = () => resolve();

        const script = document.createElement('script');
        script.src =
            'https://www.google.com/recaptcha/api.js?onload=onRecaptchaApiLoad&render=explicit';
        script.async = true;
        script.defer = true;
        document.head.appendChild(script);
    });

    return scriptPromise;
}

type Props = {
    siteKey: string;
    onChange: (token: string | null) => void;
};

/**
 * Only rendered when a reCAPTCHA site key is configured (system settings,
 * build plan Section 9) — see login.tsx/register.tsx.
 */
export default function Recaptcha({ siteKey, onChange }: Props) {
    const containerRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        let cancelled = false;

        void loadRecaptchaScript().then(() => {
            if (cancelled || !containerRef.current || !window.grecaptcha) {
                return;
            }

            window.grecaptcha.render(containerRef.current, {
                sitekey: siteKey,
                callback: onChange,
                'expired-callback': () => onChange(null),
            });
        });

        return () => {
            cancelled = true;
        };
    }, [siteKey, onChange]);

    return <div ref={containerRef} />;
}
