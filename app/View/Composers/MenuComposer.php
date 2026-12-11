<?php

namespace App\View\Composers;

use App\Models\Menu;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class MenuComposer
{
    public function getMenus()
    {
        $user = Auth::user();

        if (! $user) {
            return collect();
        }

        // El menú se arma con los permisos del rol activo (selector de rol),
        // no con la suma de todos los roles del usuario.
        $activeRole = $user->currentRole();
        $isSuperAdmin = $activeRole?->name === 'SuperAdmin';

        $canSee = fn (string $permission) => $activeRole
            ? $activeRole->hasPermissionTo($permission)
            : $user->can($permission);

        $menus = Menu::with([
            'links' => function ($query) {
                $query->orderBy('order');
            },
            'links.permission',
        ])
            ->orderBy('order')
            ->get();

        return $menus
            ->map(function ($menu) use ($canSee, $isSuperAdmin) {

                /*
                |--------------------------------------------------------------------------
                | SUBMENÚ
                |--------------------------------------------------------------------------
                */
                if ($menu->is_submenu) {

                    // setRelation y no "$menu->links = ...": asignarlo como atributo
                    // dejaba la relación sin filtrar al serializar, y los enlaces sin
                    // permiso llegaban al menú sin URL (renglones vacíos en el sidebar).
                    if (! $isSuperAdmin) {
                        $menu->setRelation('links', $menu->links
                            ->filter(function ($link) use ($canSee) {

                                // Sin permiso = visible
                                if (! $link->permission_id) {
                                    return true;
                                }

                                // Con permiso = verificar contra el rol activo
                                return $link->permission
                                    && $canSee($link->permission->name);
                            })
                            ->values());
                    }

                    // Si después del filtro no tiene links, ocultar menú
                    if ($menu->links->isEmpty()) {
                        return null;
                    }

                    // Generar URLs
                    $menu->links->each(function ($link) {

                        if (
                            $link->route &&
                            Route::has($link->route)
                        ) {
                            $link->url = route($link->route);
                        } else {
                            $link->url = '#';
                        }
                    });
                }

                /*
                |--------------------------------------------------------------------------
                | MENÚ SIMPLE
                |--------------------------------------------------------------------------
                */
                if (! $menu->is_submenu) {

                    if (
                        $menu->route &&
                        Route::has($menu->route)
                    ) {
                        $menu->url = route($menu->route);
                    } else {
                        $menu->url = '#';
                    }
                }

                return $menu;
            })
            ->filter()
            ->values();
    }

    public function compose(View $view)
    {
        $view->with(
            'menus',
            $this->getMenus()
        );
    }
}
