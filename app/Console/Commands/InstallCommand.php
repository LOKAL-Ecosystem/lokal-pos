<?php

namespace App\Console\Commands;

use App\Domain\Identity\Actions\InstallOrganization;
use App\Domain\Identity\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class InstallCommand extends Command
{
    protected $signature = 'lokal:install';

    protected $description = 'Create the business and its first owner account';

    public function handle(InstallOrganization $install): int
    {
        if (Organization::query()->exists()) {
            $this->error('This installation already has an organization.');

            return self::FAILURE;
        }

        $validator = Validator::make([
            'organization' => $this->ask('Business name'),
            'name' => $this->ask('Owner name'),
            'email' => Str::lower((string) $this->ask('Owner email')),
            'password' => $this->secret('Owner password'),
            'password_confirmation' => $this->secret('Repeat the password'),
        ], [
            'organization' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::default()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $data = $validator->validated();
        $install($data['organization'], $data['name'], $data['email'], $data['password']);
        $this->info('Done. Sign in with the owner email.');

        return self::SUCCESS;
    }
}
