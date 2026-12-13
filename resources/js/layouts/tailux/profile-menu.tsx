import { Link, usePage } from '@inertiajs/react';
import { LogOut, Settings } from 'lucide-react';
import { Avatar } from '@tailux/components/ui';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLogout } from '@/hooks/use-logout';
import { edit } from '@/routes/profile';

export default function ProfileMenu() {
    const { auth } = usePage().props;
    const user = auth.user;
    const logout = useLogout();

    if (!user) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger className="cursor-pointer outline-hidden">
                <Avatar
                    size={9}
                    src={user.avatar_url}
                    name={user.name}
                    initialColor="auto"
                />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-64">
                <div className="dark:bg-dark-800 -m-1 mb-1 flex items-center gap-4 rounded-t-md bg-gray-100 px-4 py-5">
                    <Avatar
                        size={14}
                        src={user.avatar_url}
                        name={user.name}
                        initialColor="auto"
                    />
                    <div className="min-w-0">
                        <p className="dark:text-dark-100 truncate text-base font-medium text-gray-700">
                            {user.name}
                        </p>
                        <p className="dark:text-dark-300 truncate text-xs text-gray-400">
                            {user.job_title || user.email}
                        </p>
                    </div>
                </div>

                <DropdownMenuItem asChild>
                    <Link href={edit()} className="cursor-pointer">
                        <Settings className="size-4" />
                        Settings
                    </Link>
                </DropdownMenuItem>

                <DropdownMenuSeparator />

                <DropdownMenuItem asChild>
                    <button
                        type="button"
                        onClick={logout}
                        className="w-full cursor-pointer"
                        data-test="logout-button"
                    >
                        <LogOut className="size-4" />
                        Log out
                    </button>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
