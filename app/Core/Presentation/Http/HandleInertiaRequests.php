<?php

namespace App\Core\Presentation\Http;

use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [...parent::share($request), 'demostracion' => app()->environment('local')];
    }
}
