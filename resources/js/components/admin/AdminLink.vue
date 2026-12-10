<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { computed } from 'vue';

import { canVisit } from '@/lib/permissions';

/**
 * Enlace del panel que solo es enlace si el usuario tiene el permiso de la
 * ruta: sin él se muestra el mismo contenido como texto, en vez de llevarlo a
 * un 403. Acepta los mismos atributos que el Link de Inertia.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    href: NonNullable<InertiaLinkProps['href']>;
    method?: string;
    /** Sin permiso, no muestra nada (para botones) en vez del texto. */
    hideWhenDenied?: boolean;
}>();

const url = computed(() => (typeof props.href === 'string' ? props.href : props.href.url));
const verb = computed(() => props.method ?? (typeof props.href === 'string' ? 'get' : props.href.method));
const allowed = computed(() => canVisit(url.value, verb.value));
</script>

<template>
    <Link v-if="allowed" :href="href" :method="method as InertiaLinkProps['method']" v-bind="$attrs"><slot /></Link>
    <span v-else-if="!hideWhenDenied" v-bind="$attrs"><slot /></span>
</template>
