<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class PasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is($this->route('user'));
    }

    public function rules(): array
    {
        return [
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'أدخل كلمة المرور الحالية',
            'current_password' => 'كلمة المرور الحالية غير صحيحة',
            'password.required' => 'أدخل كلمة المرور الجديدة',
            'password.confirmed' => 'التأكيد لا يطابق كلمة المرور الجديدة',
            'password.min' => 'كلمة المرور قصيرة، أدخل :min أحرف على الأقل',
        ];
    }

    /**
     * The form is at the end of a long page.
     */
    protected function getRedirectUrl(): string
    {
        return route('users.edit', $this->route('user')).'#password';
    }
}
