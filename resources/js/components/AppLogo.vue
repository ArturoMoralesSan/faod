
<script setup lang="ts">
const logoUrl = '/logo-faod.png'
const logoIconUrl = '/faod-f.png'
</script>

<template>
    <div class="flex w-full items-center gap-3 overflow-hidden group-data-[collapsible=icon]:justify-center">
        <img
            :src="logoUrl"
            alt="Facultad de Odontología"
            class="h-11 w-auto max-w-24 shrink-0 object-contain group-data-[collapsible=icon]:hidden"
        />

        <img
            :src="logoIconUrl"
            alt="FAOD"
            class="hidden size-8 shrink-0 object-contain group-data-[collapsible=icon]:block"
        />

        <div class="flex min-w-0 flex-col leading-tight group-data-[collapsible=icon]:hidden">
            <span class="truncate text-[11px] font-extrabold tracking-wide text-[#B50000]">
                FACULTAD DE ODONTOLOGÍA
            </span>

            <span class="mt-1 text-[10px] font-medium leading-tight text-sidebar-foreground/70">
                Sistema Integral de
                <br />
                Gestión Interna
            </span>
        </div>
    </div>
</template>
