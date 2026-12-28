<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role?->value ?? $user->role,
                    'role_label' => $user->role?->label() ?? (string) $user->role,
                    'is_owner' => $user->isOwner(),
                    'is_admin_or_owner' => $user->isAdminOrOwner(),
                    'can_add_product' => $user->canAddProducts(),
                ] : null,
            ],
            'app' => [
                'name' => config('app.name', 'POS Kios'),
                'timezone' => config('app.timezone', 'Asia/Jayapura'),
                'locale' => config('app.locale', 'id'),
                'currency' => 'IDR',
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
