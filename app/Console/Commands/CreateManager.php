<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class CreateManager extends Command
{
    protected $signature = 'manager:create
                            {email : The address the manager signs in with}
                            {--name= : The name shown in the app}
                            {--password= : The password; one is generated if you leave it out}';

    protected $description = 'Create a manager account, or give an existing account the manager role';

    public function handle(): int
    {
        $email = trim((string) $this->argument('email'));
        $name = trim((string) ($this->option('name') ?: Str::before($email, '@')));
        $password = (string) ($this->option('password') ?: Str::password(16));

        $role = Role::query()->where('name', 'manager')->first();

        if (! $role instanceof Role) {
            $this->components->error('There is no manager role yet. Run: php artisan db:seed --class=RBACSeeder');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user instanceof User) {
            $user->fill([
                'name' => $name,
                'password' => $password,
            ]);

            $user->email_verified_at = Carbon::now();
            $user->save();

            $user->assignRole($role);

            $this->components->info('The existing account now holds the manager role.');
        } else {
            $user = new User([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            $user->email_verified_at = Carbon::now();
            $user->save();

            $user->assignRole($role);

            $this->components->info('Manager account created.');
        }

        $this->components->twoColumnDetail('Email', $email);
        $this->components->twoColumnDetail('Password', $password);
        $this->components->info('The email is marked as verified, so the account can sign straight in.');

        return self::SUCCESS;
    }
}
