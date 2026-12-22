<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const FAILURES_PER_MINUTE = 5;

    protected $redirectRoute = 'login.show';

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'username' => 'required|string',
            'password' => 'required|string'
        ];
    }

    /**
     * Sign the user in, or return to the form with the reason.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $failures = $this->failuresKey();

        if (RateLimiter::tooManyAttempts($failures, self::FAILURES_PER_MINUTE)) {
            $this->refuse(trans('auth.throttle', ['seconds' => RateLimiter::availableIn($failures)]));
        }

        if (! Auth::attempt($this->getCredentials(), $this->boolean('remember'))) {
            RateLimiter::hit($failures);
            $this->refuse(trans('auth.failed'));
        }

        RateLimiter::clear($failures);
    }

    private function refuse(string $reason): never
    {
        throw ValidationException::withMessages(['username' => $reason])->redirectTo($this->getRedirectUrl());
    }

    /**
     * Failures are counted per account and address. The account is looked up
     * because the typed name is not reliable: the email works as well, and MySQL
     * treats several spellings as the same username.
     */
    private function failuresKey(): string
    {
        $account = Auth::getProvider()->retrieveByCredentials($this->getCredentials());

        return 'login|'.($account?->id ?? Str::lower($this->input('username'))).'|'.$this->ip();
    }

    /**
     * Get the needed authorization credentials from the request.
     *
     * @return array
     * @throws \Illuminate\Contracts\Container\BindingResolutionException
     */
    public function getCredentials()
    {
        // The form field for providing username or password
        // have name of "username", however, in order to support
        // logging users in with both (username and email)
        // we have to check if user has entered one or another
        $username = $this->get('username');

        if ($this->isEmail($username)) {
            return [
                'email' => $username,
                'password' => $this->get('password')
            ];
        }

        return $this->only('username', 'password');
    }

    /**
     * Validate if provided parameter is valid email.
     *
     * @param $param
     * @return bool
     * @throws \Illuminate\Contracts\Container\BindingResolutionException
     */
    private function isEmail($param)
    {
        $factory = $this->container->make(ValidationFactory::class);

        return ! $factory->make(
            ['username' => $param],
            ['username' => 'email']
        )->fails();
    }
}
