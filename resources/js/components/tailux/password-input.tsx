import { Eye, EyeOff, LockKeyhole } from 'lucide-react';
import type { Ref } from 'react';
import { useState } from 'react';
import { Input, type InputProps } from '@tailux/components/ui';

export default function TailuxPasswordInput({
    ref,
    ...props
}: Omit<InputProps<'input'>, 'type' | 'prefix' | 'suffix'> & {
    ref?: Ref<HTMLInputElement>;
}) {
    const [showPassword, setShowPassword] = useState(false);

    return (
        <Input
            ref={ref}
            type={showPassword ? 'text' : 'password'}
            prefix={<LockKeyhole className="size-5" strokeWidth={1.5} />}
            suffix={
                <button
                    type="button"
                    tabIndex={-1}
                    onClick={() => setShowPassword((prev) => !prev)}
                    aria-label={
                        showPassword ? 'Hide password' : 'Show password'
                    }
                >
                    {showPassword ? (
                        <EyeOff className="size-4" />
                    ) : (
                        <Eye className="size-4" />
                    )}
                </button>
            }
            {...props}
        />
    );
}
