<?php

namespace App\Console\Commands;

use App\Models\Faculty;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Prepares a new installation: one faculty, its departments and the first
 * admin. That admin enters everything else in the browser.
 */
class SetupCommand extends Command
{
    protected $signature = 'exam:setup
        {--faculty= : Name of the faculty}
        {--department=* : Name of a department (repeat the option for several)}
        {--username= : Username of the first admin}
        {--email= : Email of the first admin}';

    protected $description = 'Create the faculty, its departments and the first admin of a new installation';

    public function handle(): int
    {
        if (User::admins()->exists()) {
            $this->error('This installation already has an admin. Nothing was changed.');

            return self::FAILURE;
        }

        $input = [
            'faculty' => $this->option('faculty') ?? $this->ask('Faculty name'),
            'departments' => $this->departments(),
            'username' => $this->option('username') ?? $this->ask('Admin username', 'admin'),
            'email' => $this->option('email') ?? $this->ask('Admin email'),
        ];
        $password = (string) $this->secret('Admin password (leave empty to generate one)');
        $generated = $password === '';
        $input['password'] = $generated ? Str::password(16, symbols: false) : $password;
        $input['password_confirmation'] = $generated ? $input['password'] : $this->secret('Repeat the password');

        $validator = Validator::make($input, [
            'faculty' => 'required|string|max:255',
            'departments' => 'required|array',
            'departments.*' => 'required|string|max:255|distinct',
            'username' => 'required|string|max:255|unique:users',
            'email' => 'required|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }
            $this->line('Nothing was changed.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($input) {
            $faculty = Faculty::firstOrCreate(['name' => $input['faculty']]);
            foreach ($input['departments'] as $department) {
                $faculty->departments()->firstOrCreate(['name' => $department]);
            }
            $faculty->users()->create([
                'username' => $input['username'],
                'email' => $input['email'],
                'password' => $input['password'],
                'role' => 'موظف إداري',
                'temporary_role' => 'رئيس شعبة الامتحانات',
                'number_of_observation' => 0,
            ]);
        });

        $this->info("Admin \"{$input['username']}\" created.");
        if ($generated) {
            $this->line("Password: {$input['password']}");
            $this->line('It is not shown again. Change it after signing in.');
        }
        $this->line('Next: sign in at '.route('login.show').', add the rooms and courses, then create a rotation.');

        return self::SUCCESS;
    }

    /**
     * @return string[]
     */
    private function departments(): array
    {
        $departments = $this->option('department')
            ?: explode(',', (string) $this->ask('Departments, separated by commas'));

        return array_values(array_filter(array_map('trim', $departments), 'strlen'));
    }
}
