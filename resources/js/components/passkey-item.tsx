import { DeleteAction } from '@/components/action-icon';
import { KeyRound, Trash2 } from 'lucide-react';
import { useState } from 'react';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import type { Passkey } from '@/types/auth';
import { Button } from '@tailux/components/ui';

type Props = {
    passkey: Passkey;
    onDelete: (id: number, onError: () => void) => void;
};

export default function PasskeyItem({ passkey, onDelete }: Props) {
    const [isDeleting, setIsDeleting] = useState(false);

    const handleDelete = () => {
        setIsDeleting(true);
        onDelete(passkey.id, () => setIsDeleting(false));
    };

    return (
        <div className="dark:border-dark-500 flex items-center justify-between border-b border-gray-200 p-4 last:border-b-0">
            <div className="flex items-center gap-4">
                <div className="dark:bg-dark-600 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gray-100">
                    <KeyRound className="dark:text-dark-300 h-5 w-5 text-gray-400" />
                </div>
                <div className="space-y-1">
                    <div className="flex items-center gap-2.5">
                        <p className="dark:text-dark-100 font-medium tracking-tight text-gray-800">
                            {passkey.name}
                        </p>
                        {passkey.authenticator && (
                            <span className="dark:bg-dark-600 dark:text-dark-300 dark:ring-dark-500 inline-flex items-center gap-1 rounded-md bg-gray-100 px-2 py-0.5 text-[11px] font-medium tracking-wide text-gray-500 uppercase ring-1 ring-gray-200 ring-inset">
                                {passkey.authenticator}
                            </span>
                        )}
                    </div>
                    <p className="dark:text-dark-300 text-sm text-gray-500">
                        Added {passkey.created_at_diff}
                        {passkey.last_used_at_diff && (
                            <>
                                <span className="mx-1 opacity-50">/</span>
                                Last used {passkey.last_used_at_diff}
                            </>
                        )}
                    </p>
                </div>
            </div>

            <Dialog>
                <DialogTrigger asChild>
                    <DeleteAction label="Remove passkey" />
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>Remove passkey</DialogTitle>
                    <DialogDescription>
                        Are you sure you want to remove the "{passkey.name}"
                        passkey? You will no longer be able to use it to sign
                        in.
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="outlined">Cancel</Button>
                        </DialogClose>
                        <Button
                            color="error"
                            onClick={handleDelete}
                            disabled={isDeleting}
                        >
                            {isDeleting ? 'Removing...' : 'Remove passkey'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
