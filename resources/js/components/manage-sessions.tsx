import { Laptop, Smartphone } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { SettingsSubsection } from '@/components/settings-section';
import { api } from '@/lib/api';
import { Avatar } from '@tailux/components/ui';

type Session = {
    id: string;
    type: 'web' | 'token';
    device: string;
    ip_address: string | null;
    last_active_at: string;
    is_current: boolean;
};

export default function ManageSessions() {
    const [sessions, setSessions] = useState<Session[]>([]);
    const [revokingId, setRevokingId] = useState<string | null>(null);
    const [revokingOthers, setRevokingOthers] = useState(false);

    const fetchSessions = useCallback(async () => {
        const { data } = await api.get<{ data: Session[] }>('/sessions');
        setSessions(data);
    }, []);

    useEffect(() => {
        void fetchSessions();
    }, [fetchSessions]);

    async function handleRevoke(id: string) {
        setRevokingId(id);

        try {
            await api.delete(`/sessions/${id}`);
            await fetchSessions();
        } finally {
            setRevokingId(null);
        }
    }

    async function handleRevokeOthers() {
        setRevokingOthers(true);

        try {
            await api.post('/sessions/revoke-others');
            await fetchSessions();
        } finally {
            setRevokingOthers(false);
        }
    }

    const current = sessions.find((session) => session.is_current);
    const others = sessions.filter((session) => !session.is_current);

    return (
        <SettingsSubsection
            title="Active Sessions"
            description="List of active sessions. You can terminate them by clicking on the remove button."
        >
            {current && (
                <>
                    <p className="mt-4 font-medium">Current Session</p>
                    <div className="dark:border-dark-500 mt-2 flex items-start gap-3 rounded-lg border-gray-200 sm:border sm:p-4">
                        <Avatar size={12} initialColor="primary">
                            {current.type === 'token' ? (
                                <Smartphone className="size-6" />
                            ) : (
                                <Laptop className="size-6" />
                            )}
                        </Avatar>
                        <div>
                            <p className="dark:text-dark-100 text-sm font-medium text-gray-800">
                                {current.device}
                            </p>
                            <div className="dark:text-dark-300 mt-1 flex text-xs text-gray-400">
                                {current.ip_address && (
                                    <>
                                        <p>{current.ip_address}</p>
                                        <div className="dark:bg-dark-500 mx-2 my-0.5 w-px bg-gray-200" />
                                    </>
                                )}
                                <p>Online</p>
                            </div>
                        </div>
                    </div>
                </>
            )}

            {others.length > 0 && (
                <>
                    <div className="mt-6 flex items-center justify-between">
                        <p className="font-medium">Other Active Sessions</p>
                        <button
                            type="button"
                            className="text-primary-600 dark:text-primary-400 text-xs-plus disabled:opacity-50"
                            disabled={revokingOthers}
                            onClick={handleRevokeOthers}
                        >
                            Log out of all others
                        </button>
                    </div>
                    <div className="dark:divide-dark-500 flex flex-col space-y-4 divide-y divide-gray-200">
                        {others.map((session) => (
                            <div
                                key={session.id}
                                className="flex items-start justify-between pt-4"
                            >
                                <div className="flex items-start gap-3">
                                    <Avatar size={12}>
                                        {session.type === 'token' ? (
                                            <Smartphone className="size-6" />
                                        ) : (
                                            <Laptop className="size-6" />
                                        )}
                                    </Avatar>
                                    <div>
                                        <p className="dark:text-dark-100 text-sm font-medium text-gray-800">
                                            {session.device}
                                        </p>
                                        <div className="dark:text-dark-300 mt-1 flex text-xs text-gray-400">
                                            {session.ip_address && (
                                                <>
                                                    <p>{session.ip_address}</p>
                                                    <div className="dark:bg-dark-500 mx-2 my-0.5 w-px bg-gray-200" />
                                                </>
                                            )}
                                            <p>
                                                {new Date(
                                                    session.last_active_at,
                                                ).toLocaleString()}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    className="text-error dark:text-error-light shrink-0 hover:opacity-90 disabled:opacity-50"
                                    disabled={revokingId === session.id}
                                    onClick={() => handleRevoke(session.id)}
                                >
                                    Terminate
                                </button>
                            </div>
                        ))}
                    </div>
                </>
            )}
        </SettingsSubsection>
    );
}
