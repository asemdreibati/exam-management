<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession as Middleware;

/**
 * Ends a session when the password of its account has been changed elsewhere.
 */
class AuthenticateSession extends Middleware
{
    protected function redirectTo(Request $request)
    {
        return route('login.show');
    }
}
