<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

#[Signature('sarh:staff {email? : Staff email address} {--role= : owner, admin, sales or editor} {--name= : Display name}')]
#[Description('Create a staff account (or change its role) for the /admin panel')]
class CreateStaffUser extends Command
{
    public function handle(): int
    {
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
            $secret = password('Password (min. 12 characters)', required: true, validate: fn (string $v) => strlen($v) < 12 ? 'Use at least 12 characters.' : null);

            $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => $secret]);
            $this->components->info("Created {$email}.");
        }

        $user->syncRoles([$role]);
        $this->components->info("{$email} now has the {$role} role.".($user->mustUseTwoFactor() ? ' Two-factor sign-in will be required at first login.' : ''));

        return self::SUCCESS;
    }
}
