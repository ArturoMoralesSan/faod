<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/** Paginación para listas que no usan DataTable. */
defineProps<{
    links: { url: string | null; label: string; active: boolean }[];
}>();
</script>

<template>
    <nav v-if="links.length > 3" class="flex flex-wrap justify-center gap-1" aria-label="Paginación">
        <template v-for="(link, index) in links" :key="`${index}-${link.label}`">
            <Link
                v-if="link.url"
                :href="link.url"
                preserve-scroll
                preserve-state
                :aria-current="link.active ? 'page' : undefined"
                class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg border px-3 text-sm"
                :class="link.active ? 'border-[#B50000] bg-[#B50000] font-semibold text-white' : 'border-[#E3E5E8] bg-white text-[#383D43] hover:bg-[#F1F2F4]'"
            >
                <span v-html="link.label" />
            </Link>
            <span v-else class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg border border-[#E3E5E8] px-3 text-sm text-[#858B93] opacity-60">
                <span v-html="link.label" />
            </span>
        </template>
    </nav>
</template>
