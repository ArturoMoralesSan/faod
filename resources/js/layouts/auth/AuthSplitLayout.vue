<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';

import { IMAGES, INSTITUTION } from '@/lib/institution';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div class="flex min-h-svh flex-col bg-gradient-to-br from-white via-[#F8F1F1] to-[#E9BFBF] font-['DM_Sans',sans-serif] text-[#292D32]">
        <!-- Formulario -->
        <main class="flex flex-1 flex-col items-center justify-center px-5 py-10">
            <Link :href="home()" class="mb-8 flex flex-col items-center gap-3 text-center">
                <img :src="IMAGES.logoFaod" alt="" class="h-16 w-auto" />
                <span>
                    <span class="block font-['Manrope',sans-serif] text-base font-bold leading-tight">{{ INSTITUTION.name }}</span>
                    <span class="mt-1 block text-[13px] text-[#525960]">{{ INSTITUTION.university }}</span>
                </span>
            </Link>

            <div class="w-full max-w-[440px] rounded-[28px] bg-white px-6 py-9 shadow-[0_24px_64px_-16px_rgb(31_34_38/0.22)] sm:px-11 sm:py-11">
                <h1 v-if="title" class="text-balance text-center font-['Manrope',sans-serif] text-[28px] font-bold leading-tight tracking-[-0.03em] text-[#1F2226]">{{ title }}</h1>
                <p v-if="description" class="mx-auto mt-2.5 max-w-[34ch] text-balance text-center text-[15px] leading-6 text-[#656B73]">{{ description }}</p>

                <div class="auth-form mt-8">
                    <slot />
                </div>
            </div>

            <Link :href="home()" class="mt-6 inline-flex h-10 items-center gap-2 rounded-full px-4 text-sm font-medium text-[#454B52] transition-colors hover:bg-white/70 hover:text-[#292D32]">
                <ArrowLeft class="size-4" /> Ir al sitio
            </Link>
        </main>
    </div>
</template>

<style>
/* Formularios de acceso con los colores de la facultad. */
.auth-form label {
    color: #383d43;
    font-weight: 600;
}

.auth-form input[type='email'],
.auth-form input[type='password'],
.auth-form input[type='text'] {
    height: 3rem;
    border-radius: 0.75rem;
    border-color: #e3e5e8;
    background: #f7f8fa;
    box-shadow: none;
}

.auth-form input:hover:not(:focus) {
    background: #f1f2f4;
}

.auth-form input:focus-visible {
    background: #ffffff;
    border-color: #B50000;
    box-shadow: 0 0 0 3px rgb(181 0 0 / 0.12);
}

.auth-form form [data-slot='button']:not([type='button']) {
    height: 3rem;
    border-radius: 0.75rem;
    background-color: #B50000;
    border-color: #B50000;
    color: #ffffff;
    font-weight: 600;
    transition: background-color 180ms ease, color 180ms ease;
}

.auth-form form [data-slot='button']:not([type='button']):hover {
    background-color: #ffffff;
    color: #292D32;
}

.auth-form form [data-slot='button']:not([type='button']):focus-visible {
    outline: 3px solid #EEC7C7;
    outline-offset: 2px;
}

.auth-form a {
    color: #525960;
    font-weight: 500;
}

.auth-form a:hover {
    color: #292D32;
}

.auth-form [data-slot='button'][type='button'] {
    background-color: #ffffff;
    box-shadow: none;
    height: 3rem;
    border-radius: 0.75rem;
}

.auth-form [data-slot='button'][type='button']:hover {
    background-color: #f1f2f4;
}

/* El separador tapa la línea con el mismo blanco de la página. */
.auth-form span.bg-background {
    background-color: #ffffff;
}

.auth-form button[role='checkbox'][data-state='checked'] {
    background-color: #B50000;
    border-color: #B50000;
}
</style>
