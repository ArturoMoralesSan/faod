import { usePage } from '@inertiajs/vue3';

import routePermissions from '@/lib/route-permissions.json';

/**
 * ¿El usuario tiene el permiso? Solo sirve para ocultar botones: el servidor
 * valida de nuevo cada acción. "*" = SuperAdmin.
 */
export function can(permission: string): boolean {
    const permissions = usePage().props.auth?.permissions ?? [];

    return permissions.includes('*') || permission.split('|').some((p) => permissions.includes(p));
}

type Entry = [methods: string, pattern: string, permission: string];

/** Rutas con su patrón compilado; las más específicas (menos comodines) primero. */
const compiled = (routePermissions as Entry[])
    .map(([methods, pattern, permission]) => ({
        methods: methods.split('|'),
        regex: new RegExp(`^/${pattern.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '[^/]+')}/?$`),
        wildcards: (pattern.match(/\*/g) ?? []).length,
        permission,
    }))
    .sort((a, b) => a.wildcards - b.wildcards);

/** Permiso que exige la URL (resources/js/lib/route-permissions.json), o null si no exige ninguno. */
export function permissionFor(url: string, method = 'GET'): string | null {
    let path: string;

    try {
        path = new URL(url, window.location.origin).pathname;
    } catch {
        return null;
    }

    const verb = method.toUpperCase();

    return compiled.find((route) => route.methods.includes(verb) && route.regex.test(path))?.permission ?? null;
}

/**
 * ¿Puede abrir la URL sin recibir un 403? Para ocultar enlaces y botones.
 * Las reglas extra de cada controlador (p. ej. "solo el docente de la materia")
 * no están aquí: esas se resuelven con props como canCapture.
 */
export function canVisit(url: string | null | undefined, method = 'GET'): boolean {
    if (!url || url === '#') {
        return true;
    }

    const permission = permissionFor(url, method);

    return permission === null || can(permission);
}
