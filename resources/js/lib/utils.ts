import type { InertiaLinkProps } from '@inertiajs/vue3';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

/** URL de un enlace de Inertia (texto o par URL/método); '' si no tiene. */
export function toUrl(href: InertiaLinkProps['href'] | null): string {
    return typeof href === 'string' ? href : (href?.url ?? '');
}
