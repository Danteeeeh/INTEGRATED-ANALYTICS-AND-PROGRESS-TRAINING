<?php

namespace App\Http\Controllers;

use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Tiny endpoints that used to be route closures. Closures prevent
 * `php artisan route:cache`, which production needs for fast routing.
 */
class MiscController extends Controller
{
    public function home(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        $routeName = match ($user->role?->slug) {
            Role::ADMIN => 'admin.dashboard',
            Role::INSTRUCTOR => 'instructor.dashboard',
            Role::AA_STAFF => 'aa.dashboard',
            Role::STUDENT => 'student.dashboard',
            default => 'login',
        };

        return redirect()->route($routeName);
    }

    public function refreshCsrf(): JsonResponse
    {
        return response()->json(['token' => csrf_token()]);
    }
}