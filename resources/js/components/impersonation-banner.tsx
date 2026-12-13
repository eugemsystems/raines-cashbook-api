import { router, usePage } from '@inertiajs/react';
import { Eye, LogOut } from 'lucide-react';
import { useState } from 'react';
import { api } from '@/lib/api';
import { dashboard } from '@/routes';
import { Button } from '@tailux/components/ui';

/**
 * Persistent "you're impersonating someone" indicator (build plan Section
 * 6.5) — rendered on every authenticated page regardless of which theme
 * layout is active, with a one-click way back that works from anywhere,
 * not just wherever impersonation started.
 */
export default function ImpersonationBanner() {
    const { auth } = usePage().props;
    const [stopping, setStopping] = useState(false);

    if (!auth.impersonator) {
        return null;
    }

    async function handleStop() {
        setStopping(true);

        try {
            await api.post('/auth/impersonate/stop');
            router.visit(dashboard());
        } finally {
            setStopping(false);
        }
    }

    return (
        <div className="flex items-center justify-center gap-3 bg-amber-500 px-4 py-2 text-sm text-amber-950">
            <Eye className="size-4 shrink-0" />
            <p className="truncate">
                Viewing as <span className="font-medium">{auth.user.name}</span> —
                signed in as {auth.impersonator.name}
                {auth.impersonationMode === 'read_only' && ' (read-only)'}
            </p>
            <Button
                variant="outlined"
                className="border-amber-950/40 text-amber-950 hover:bg-amber-950/10 shrink-0 gap-1.5 py-1"
                disabled={stopping}
                onClick={handleStop}
            >
                <LogOut className="size-3.5" />
                Return to admin
            </Button>
        </div>
    );
}
