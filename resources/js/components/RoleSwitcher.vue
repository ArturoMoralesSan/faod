<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Check, ChevronsUpDown, Eye, ShieldCheck, Undo2 } from 'lucide-vue-next';
import { computed } from 'vue';

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { label } from '@/lib/admin';
import admin from '@/routes/admin';
import type { RoleSummary } from '@/types';

/**
 * Selector de rol: el menú lateral y los permisos se toman del rol elegido.
 * Aparece cuando el usuario tiene más de un rol, o cuando tiene SuperAdmin:
 * entonces la sección "Ver como" deja navegar con cualquier rol del sistema.
 */
const page = usePage();
const { isMobile, state } = useSidebar();

const roles = computed(() => (page.props.auth.roles ?? []) as RoleSummary[]);
const viewAsRoles = computed(() => (page.props.auth.viewAsRoles ?? []) as RoleSummary[]);
const activeRole = computed(() => page.props.auth.activeRole as RoleSummary | null);
const viewingAs = computed(() => Boolean(page.props.auth.viewingAs));
const superAdmin = computed(() => roles.value.find((role) => role.name === 'SuperAdmin'));

const switchRole = (role: RoleSummary): void => {
    if (role.id === activeRole.value?.id) {
        return;
    }

    router.put(admin.activeRole.update().url, { role_id: role.id });
};
</script>

<template>
    <SidebarMenu v-if="roles.length > 1 || viewAsRoles.length > 0">
        <SidebarMenuItem>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton
                        size="lg"
                        :class="
                            viewingAs
                                ? 'border border-[#F2D08A] bg-[#FFF6E0] data-[state=open]:bg-[#FCEFCB]'
                                : 'border border-[#EEC7C7] bg-[#FBEBEB]/60 data-[state=open]:bg-[#F1F2F4]'
                        "
                        :tooltip="viewingAs ? `Viendo como ${label(activeRole?.name)}` : 'Cambiar rol'"
                    >
                        <div
                            class="flex size-8 shrink-0 items-center justify-center rounded-lg text-white"
                            :class="viewingAs ? 'bg-[#B7791F]' : 'bg-[#B50000]'"
                        >
                            <Eye v-if="viewingAs" class="size-4" />
                            <ShieldCheck v-else class="size-4" />
                        </div>

                        <div class="grid flex-1 text-left leading-tight">
                            <span class="truncate text-[11px] font-medium uppercase tracking-wide text-[#858B93]">
                                {{ viewingAs ? 'Viendo como' : 'Navegando como' }}
                            </span>

                            <span
                                class="truncate text-sm font-semibold"
                                :class="viewingAs ? 'text-[#8A5A12]' : 'text-[#B50000]'"
                            >
                                {{ label(activeRole?.name) }}
                            </span>
                        </div>

                        <ChevronsUpDown
                            class="ml-auto size-4"
                            :class="viewingAs ? 'text-[#8A5A12]' : 'text-[#B50000]'"
                        />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>

                <DropdownMenuContent
                    class="max-h-[70vh] w-(--reka-dropdown-menu-trigger-width) min-w-56 overflow-y-auto rounded-lg font-['DM_Sans',sans-serif]"
                    :side="isMobile ? 'bottom' : state === 'collapsed' ? 'right' : 'bottom'"
                    align="start"
                    :side-offset="4"
                >
                    <template v-if="viewingAs && superAdmin">
                        <DropdownMenuItem
                            class="cursor-pointer gap-2 font-medium text-[#8A5A12]"
                            @click="switchRole(superAdmin)"
                        >
                            <Undo2 class="size-4" />
                            <span class="flex-1">Volver a {{ label(superAdmin.name) }}</span>
                        </DropdownMenuItem>

                        <DropdownMenuSeparator />
                    </template>

                    <DropdownMenuLabel class="text-xs text-[#737982]">
                        {{ viewAsRoles.length ? 'Mis roles' : 'Cambiar de rol' }}
                    </DropdownMenuLabel>

                    <DropdownMenuSeparator />

                    <DropdownMenuItem
                        v-for="role in roles"
                        :key="role.id"
                        class="cursor-pointer gap-2"
                        @click="switchRole(role)"
                    >
                        <ShieldCheck class="size-4 text-[#B50000]" />

                        <span class="flex-1">{{ label(role.name) }}</span>

                        <Check
                            v-if="role.id === activeRole?.id"
                            class="size-4 text-[#B50000]"
                        />
                    </DropdownMenuItem>

                    <template v-if="viewAsRoles.length">
                        <DropdownMenuSeparator />

                        <DropdownMenuLabel class="text-xs text-[#737982]">
                            Ver como
                        </DropdownMenuLabel>

                        <DropdownMenuItem
                            v-for="role in viewAsRoles"
                            :key="role.id"
                            class="cursor-pointer gap-2"
                            @click="switchRole(role)"
                        >
                            <Eye class="size-4 text-[#B7791F]" />

                            <span class="flex-1">{{ label(role.name) }}</span>

                            <Check
                                v-if="role.id === activeRole?.id"
                                class="size-4 text-[#B7791F]"
                            />
                        </DropdownMenuItem>
                    </template>
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
