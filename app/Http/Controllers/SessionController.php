<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class SessionController extends Controller
{
    /**
     * "Stay signed in" and activity on a page that makes no other requests (T-112):
     * any request starts the SESSION_LIFETIME idle time again, so this does nothing else.
     */
    public function keepAlive(): Response
    {
        return response()->noContent();
    }
}
