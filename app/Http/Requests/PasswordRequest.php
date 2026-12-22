<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class PasswordRequest extends FormRequest
{
    /**
     * The route lets in the owner of the account and admins only.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Not asked when an admin helps somebody who forgot it.
            'current_password' => $this->changesOwnPassword() ? 'required|current_password' : 'exclude',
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

    public function changesOwnPassword(): bool
    {
        return $this->user()->is($this->route('user'));
    }

    /**
     * The form is at the end of a long page.
     */
    protected function getRedirectUrl(): string
    {
        return route('users.edit', $this->route('user')).'#change-password';
    }
}
