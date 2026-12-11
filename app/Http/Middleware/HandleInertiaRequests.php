<?php

namespace App\Http\Middleware;

use App\View\Composers\MenuComposer;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Spatie\Permission\Models\Role;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),

            'name' => config('app.name'),

            'auth' => [
                'user' => $request->user(),

                // Roles disponibles para el selector de menú.
                'roles' => fn () => $request->user()?->roles
                    ->map(fn ($role) => ['id' => $role->id, 'name' => $role->name])
                    ->values() ?? [],

                'activeRole' => fn () => ($role = $request->user()?->currentRole())
                    ? ['id' => $role->id, 'name' => $role->name]
                    : null,

                // "Ver como": roles que no tiene pero puede usar (solo quien tiene SuperAdmin).
                'viewAsRoles' => fn () => $request->user()?->canViewAsAnyRole()
                    ? Role::whereNotIn('id', $request->user()->roles->pluck('id'))
                        ->orderBy('name')
                        ->get(['id', 'name'])
                        ->map(fn ($role) => ['id' => $role->id, 'name' => $role->name])
                        ->values()
                    : [],

                'viewingAs' => fn () => (bool) $request->user()?->isViewingAs(),

                // Para ocultar botones sin permiso (el servidor valida de nuevo).
                'permissions' => fn () => match (true) {
                    ! $request->user() => [],
                    $request->user()->isSuperAdmin() => ['*'],
                    default => $request->user()->getAllPermissions()->pluck('name')->values(),
                },
            ],

            // Foto de perfil (la de su ficha de persona) para el menú y Mi cuenta.
            'profile' => fn () => ($people = $request->user()?->people) && $people->photo_path
                ? ['avatar_url' => route('admin.people.photo.show', [$people, 'v' => $people->updated_at?->timestamp])]
                : null,

            'sidebarOpen' => ! $request->hasCookie('sidebar_state')
                || $request->cookie('sidebar_state') === 'true',

            'menus' => fn () => app(MenuComposer::class)->getMenus(),
        ];
    }
}
