<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdminUser extends Command
{
    protected $signature = 'gogate:create-admin
                            {--name= : Administrator full name}
                            {--email= : Administrator email address}
                            {--password= : Administrator password (min 8 chars)}';

    protected $description = 'Create or promote an administrator user for the GoGate Control Plane';

    public function handle(): int
    {
        $name = (string) ($this->option('name') ?: $this->ask('Administrator name', 'GoGate Admin'));
        $email = (string) ($this->option('email') ?: $this->ask('Administrator email'));
        $password = (string) ($this->option('password') ?: $this->secret('Administrator password (min 8 chars)'));

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'is_admin' => true,
            ]
        );

        $this->info("Administrator ready: {$user->email} (ID: {$user->id})");

        return self::SUCCESS;
    }
}
