<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class AddManager extends Command
{
    protected $signature = 'fairshare:manager {email} {--token= : Make an API token with this name instead of a password}';

    protected $description = 'Let someone sign in, or give a program access. Run it again for a new password.';

    public function handle(): int
    {
        $user = User::query()->firstOrNew(['email' => (string) $this->argument('email')]);
        $password = Str::password(20, symbols: false);
        if (! $user->exists || ! $this->option('token')) {
            $user->fill(['password' => $password])->save();
        }

        // Shown once. Only a hash is kept.
        $this->line($this->option('token')
            ? 'Token: '.$user->createToken((string) $this->option('token'))->plainTextToken
            : "Password: $password");

        return self::SUCCESS;
    }
}
