<?php

namespace App\Console;

use Illuminate\Support\Str;

/**
 * Asks for a new password without showing it, or generates one.
 */
trait AsksForPassword
{
    private ?string $generatedPassword = null;

    /**
     * @return array{password: string, password_confirmation: string} ready for the "confirmed" rule
     */
    private function askForPassword(string $question): array
    {
        $password = (string) $this->secret("$question (leave empty to generate one)");
        if ($password !== '') {
            return ['password' => $password, 'password_confirmation' => (string) $this->secret('Repeat the password')];
        }

        $this->generatedPassword = Str::password(16, symbols: false);

        return ['password' => $this->generatedPassword, 'password_confirmation' => $this->generatedPassword];
    }

    private function showGeneratedPassword(): void
    {
        if ($this->generatedPassword !== null) {
            $this->line("Password: $this->generatedPassword");
            $this->line('It is not shown again. Change it after signing in.');
        }
    }
}
