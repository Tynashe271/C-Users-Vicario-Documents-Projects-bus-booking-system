<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('app:create-platform-administrator {email : Login email of the administrator} {--name=Platform Administrator : Display name}')]
#[Description('Create (or reset) the platform super administrator who approves operators and manages stations')]
class CreatePlatformAdministrator extends Command
{
    public function handle(): int
    {
        $email = Str::lower((string) $this->argument('email'));
        if (Validator::make(['email' => $email], ['email' => ['required', 'email']])->fails()) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        $existing = User::query()->where('email', $email)->first();
        if ($existing && $existing->company_id !== null) {
            $this->error('That email belongs to an operator staff account. Use a different email for the platform administrator.');

            return self::FAILURE;
        }

        $password = Str::password(20);
        $user = User::query()->updateOrCreate(['email' => $email], [
            'name' => (string) $this->option('name'),
            'role' => 'super_administrator',
            'company_id' => null,
            'password' => Hash::make($password),
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $user->syncRoles(['super_administrator']);

        $this->info(($existing ? 'Reset' : 'Created')." platform administrator {$email}.");
        $this->line("Temporary password: {$password}");
        $this->warn('Sign in, change this password under Account, and turn on two-factor authentication.');

        return self::SUCCESS;
    }
}
