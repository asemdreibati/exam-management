<?php

namespace App\Console\Commands;

use App\Console\AsksForPassword;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * The way back in when the only admin forgot their password. Everybody else
 * gets a new one from an admin, on the page of the account.
 */
class ResetPasswordCommand extends Command
{
    use AsksForPassword;

    protected $signature = 'exam:reset-password {account : Username or email of the account}';

    protected $description = 'Set a new password for an account, for example when the only admin forgot theirs';

    public function handle(): int
    {
        $account = $this->argument('account');
        $user = User::where('username', $account)->orWhere('email', $account)->first();
        if (! $user) {
            $this->error("There is no account \"$account\".");

            return self::FAILURE;
        }

        $input = $this->askForPassword("New password for \"$user->username\"");
        $validator = Validator::make($input, ['password' => ['required', 'confirmed', Password::defaults()]]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());
            $this->line('Nothing was changed.');

            return self::FAILURE;
        }

        $user->update(['password' => $input['password']]);

        $this->info("The password of \"$user->username\" was changed.");
        $this->showGeneratedPassword();

        return self::SUCCESS;
    }
}
