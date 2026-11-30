<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class PosInstall extends Command
{
    protected $signature = 'pos:install {--store=} {--name=} {--email=} {--password=}';

    protected $description = 'Create the roles, the first owner account and the store name';

    public function handle(): int
    {
        (new RoleSeeder)->run();

        if (User::role('owner')->exists()) {
            $this->error('An owner already exists. Manage staff from the admin panel.');

            return self::FAILURE;
        }

        $store = $this->option('store') ?: $this->ask('Store name', 'AracorpPOS');
        $name = $this->option('name') ?: $this->ask('Owner name');
        $email = $this->option('email') ?: $this->ask('Owner email');
        $password = $this->option('password') ?: $this->secret('Password (min 8 characters)');

        $validator = Validator::make(
            compact('store', 'name', 'email', 'password'),
            [
                'store' => ['required', 'string', 'max:255'],
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'min:8'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $owner = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_active' => true,
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();
        $owner->assignRole('owner');

        Settings::set('store_name', $store);

        $this->info('Installed. Sign in at '.rtrim(config('app.url'), '/').'/admin as '.$email);

        return self::SUCCESS;
    }
}
