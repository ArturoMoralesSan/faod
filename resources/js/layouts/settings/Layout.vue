<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ShieldCheck, UserRound } from 'lucide-vue-next';

import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

/**
 * Configuración de la cuenta: secciones a la izquierda y la elegida a la derecha. Mismo lenguaje visual que el resto del sistema (neutro + rojo FAOD).
 */
const sidebarNavItems: (NavItem & { description: string })[] = [
    { title: 'Perfil', description: 'Tus datos y tu información en la facultad', href: editProfile(), icon: UserRound },
    { title: 'Seguridad', description: 'Contraseña y métodos de acceso', href: editSecurity(), icon: ShieldCheck },
];

const { isCurrentOrParentUrl } = useCurrentUrl();

</script>

<template>
    <div class="flex h-full flex-1 flex-col bg-[#F7F8FA] p-4 sm:p-6">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 lg:flex-row lg:items-start">
            <!-- Identidad y navegación -->
            <aside class="w-full shrink-0 lg:sticky lg:top-6 lg:w-64">
                <div class="overflow-hidden rounded-2xl border border-[#E3E5E8] bg-white">
                    <p class="px-4 pb-1 pt-4 text-xs font-semibold uppercase tracking-wider text-[#858B93]">Mi cuenta</p>
                    <nav class="flex flex-col gap-1 p-2" aria-label="Configuración">
                        <Link
                            v-for="item in sidebarNavItems"
                            :key="toUrl(item.href)"
                            :href="item.href"
                            class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-colors"
                            :class="isCurrentOrParentUrl(item.href) ? 'bg-[#FBEBEB]' : 'hover:bg-[#F4F5F6]'"
                            :aria-current="isCurrentOrParentUrl(item.href) ? 'page' : undefined"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-lg transition-colors"
                                :class="isCurrentOrParentUrl(item.href) ? 'bg-[#B50000] text-white' : 'bg-[#F1F2F4] text-[#525960] group-hover:text-[#B50000]'"
                            >
                                <component :is="item.icon" :size="18" />
                            </span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold" :class="isCurrentOrParentUrl(item.href) ? 'text-[#B50000]' : 'text-[#292D32]'">{{ item.title }}</span>
                                <span class="block truncate text-xs text-[#858B93]">{{ item.description }}</span>
                            </span>
                        </Link>
                    </nav>
                </div>
            </aside>

            <main class="min-w-0 flex-1">
                <slot />
            </main>
        </div>
    </div>
</template>
