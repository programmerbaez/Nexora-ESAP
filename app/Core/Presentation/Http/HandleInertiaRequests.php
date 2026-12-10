<?php

namespace App\Core\Presentation\Http;

use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';
}
