<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\UserStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('make:super-admin')]
#[Description('Create or promote a user to the super-admin role')]
class MakeSuperAdmin extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $superAdminRole = Role::where('name', 'super-admin')->first();

        $existingSuperAdmins = $superAdminRole
            ? User::role($superAdminRole)->pluck('email')
            : collect();

        if ($existingSuperAdmins->isNotEmpty()) {
            $this->warn('A super-admin already exists: '.$existingSuperAdmins->join(', '));

            if (! confirm('Create another super-admin anyway?', default: false)) {
                $this->info('Aborted.');

                return self::SUCCESS;
            }
        }

        $email = text(
            label: 'Email address',
            required: true,
            validate: fn (string $value) => Validator::make(
                ['email' => $value],
                ['email' => ['required', 'email']],
            )->errors()->first('email'),
        );

        $user = User::firstWhere('email', $email);

        if ($user && ! confirm("A user with email [{$email}] already exists. Promote them to super-admin?")) {
            $this->info('Aborted.');

            return self::SUCCESS;
        }

        if (! $user) {
            $name = text(label: 'Name', required: true);

            $plainPassword = password(
                label: 'Password',
                required: true,
                validate: fn (string $value) => Validator::make(
                    ['password' => $value],
                    ['password' => ['required', Password::default()]],
                )->errors()->first('password'),
            );

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($plainPassword),
            ]);
        }

        $user->forceFill([
            'status' => UserStatus::Active,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        $user->assignRole(Role::findOrCreate('super-admin'));

        $this->info("[{$user->email}] is now a super-admin.");

        return self::SUCCESS;
    }
}
