<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

#[Signature('sarh:staff {email? : Staff email address} {--role= : owner, admin, sales or editor} {--name= : Display name} {--reset : New password, and set up the authenticator app again} {--remove : Take every role away: they can no longer open the admin}')]
#[Description('Create, change, reset or remove a staff account for the /admin panel')]
class CreateStaffUser extends Command
{
    public function handle(): int
    {
        if ($this->option('reset') || $this->option('remove')) {
            return $this->existing();
        }

        $roles = config('sarh.staff_roles');

        $email = $this->argument('email') ?: text('Email', required: true);
        $role = $this->option('role') ?: select('Role', $roles, default: 'sales');

        $validator = Validator::make(compact('email', 'role'), [
            'email' => ['required', 'email'],
            'role' => ['required', 'in:'.implode(',', $roles)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        Role::findOrCreate($role, 'web');

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $name = $this->option('name') ?: text('Name', required: true);

            $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => self::askPassword()]);
            $this->components->info("Created {$email}.");
        }

        $user->syncRoles([$role]);
        $this->components->info("{$email} now has the {$role} role.".($user->mustUseTwoFactor() ? ' Two-factor sign-in will be required at first login.' : ''));

        return self::SUCCESS;
    }

    /** For someone who left, or who lost the password, the phone with the codes, or both. */
    private function existing(): int
    {
        $email = $this->argument('email') ?: text('Email', required: true);
        $user = User::query()->where('email', $email)->first();

        if (! $user?->isStaff()) {
            $this->components->error("{$email} is not a staff account.");

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            if ($user->hasRole('owner') && User::role('owner')->count() === 1) {
                $this->components->error("{$email} is the only owner. Give someone else the owner role first.");

                return self::FAILURE;
            }

            $user->syncRoles([]);
            $this->components->info("{$email} can no longer open the admin. What they did stays in the records.");

            return self::SUCCESS;
        }

        // A new password also signs them out everywhere.
        $user->forceFill(['password' => self::askPassword(), 'remember_token' => Str::random(60)])->save();
        $user->saveAppAuthenticationSecret(null);
        $user->saveAppAuthenticationRecoveryCodes(null);
        $this->components->info("{$email} has a new password.".($user->mustUseTwoFactor() ? ' They set up the authenticator app again at the next sign-in.' : ''));

        return self::SUCCESS;
    }

    private static function askPassword(): string
    {
        return password('Password (min. 12 characters)', required: true, validate: fn (string $v) => strlen($v) < 12 ? 'Use at least 12 characters.' : null);
    }
}
