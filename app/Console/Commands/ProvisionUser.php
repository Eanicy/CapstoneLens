<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class ProvisionUser extends Command
{
    protected $signature = 'app:provision-user
                            {email : The account email address}
                            {--name= : The account holder name}
                            {--role=administrator : student, faculty, or administrator}';

    protected $description = 'Create or update a privileged CapstoneLens account and assign a role.';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $name = (string) ($this->option('name') ?: $this->ask('Full name'));
        $roleName = (string) $this->option('role');

        $validator = Validator::make([
            'email' => $email,
            'name' => $name,
        ], [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $role = Role::query()->where('name', $roleName)->first();

        if (! $role) {
            $this->error("The '{$roleName}' role does not exist. Run php artisan db:seed first.");

            return self::FAILURE;
        }

        $password = $this->secret('Set a password (minimum 12 characters)');

        if (! is_string($password) || mb_strlen($password) < 12) {
            $this->error('Password must contain at least 12 characters.');

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $user->name = $name;
        $user->password = Hash::make($password);
        $user->is_active = true;
        $user->save();
        $user->roles()->syncWithoutDetaching([$role->id]);

        $this->info("{$role->label} account provisioned for {$user->email}.");

        return self::SUCCESS;
    }
}
