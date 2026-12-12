<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('users:make-admin {email}')]
#[Description('Give a user access to the admin report')]
final class MakeAdmin extends Command
{
    public function handle(): int
    {
        $user = User::query()
            ->firstWhere('email', $this->argument('email'));

        if ($user === null) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $user->update(['is_admin' => true]);
        $this->info($user->email.' is now an admin.');

        return self::SUCCESS;
    }
}
