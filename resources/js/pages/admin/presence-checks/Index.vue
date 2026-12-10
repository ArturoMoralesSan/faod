<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { MapPinCheck, MessageCircle, TriangleAlert } from 'lucide-vue-next';
import { reactive, ref } from 'vue';

import AdminButton from '@/components/admin/AdminButton.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import AdminLink from '@/components/admin/AdminLink.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormTextarea from '@/components/admin/FormTextarea.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { formatDate, fullName, label } from '@/lib/admin';
import { can } from '@/lib/permissions';
import admin from '@/routes/admin';
import type { Paginated, PersonName } from '@/types/admin';

interface Check {
    id: number;
    status: string;
    scheduled_at: string;
    sent_at: string | null;
    checked_at: string | null;
    phone: string | null;
    notes: string | null;
    whatsapp_url: string | null;
    due: boolean;
    teacher: { id: number; people: PersonName & { phone: string | null } } | null;
    class_section: { subject: { name: string } | null; group: { code: string } | null } | null;
    sender: { name: string } | null;
    reviewer: { name: string } | null;
}

const props = defineProps<{
    checks: Paginated<Check>;
    counts: Record<string, number>;
    statuses: string[];
    markable: string[];
    justifiable: string[];
    filters: { date: string; status: string; search: string };
    config: { enabled: boolean; per_day: number };
}>();

/** Enviar, marcar y justificar: permiso de edición. */
const canEdit = can('presence-checks.edit');

const filters = reactive({ ...props.filters });

const apply = (changes: Partial<typeof filters> = {}): void => {
    Object.assign(filters, changes);
    router.get(admin.presenceChecks.index().url, { ...filters }, { preserveScroll: true, preserveState: true });
};

const total = (): number => Object.values(props.counts).reduce((sum, value) => sum + Number(value), 0);

const time = (value: string | null): string =>
    value ? new Date(value).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', hour12: false }) : '';

// Abre WhatsApp (pestaña nueva, desde el <a>) y deja el chequeo como enviado.
const markSent = (check: Check): void => {
    if (check.status === 'programada') {
        router.put(admin.presenceChecks.sent(check.id).url, {}, { preserveScroll: true, preserveState: true });
    }
};

const mark = (check: Check, status: 'checo' | 'no_checo'): void => {
    router.put(admin.presenceChecks.mark(check.id).url, { status }, { preserveScroll: true, preserveState: true });
};

const dialog = ref(false);
const current = ref<Check | null>(null);
const form = useForm({ notes: '' });

const openJustify = (check: Check): void => {
    current.value = check;
    form.clearErrors();
    form.notes = '';
    dialog.value = true;
};

const submit = (): void => {
    if (!current.value) {
        return;
    }

    form.put(admin.presenceChecks.justify(current.value.id).url, { preserveScroll: true, onSuccess: () => (dialog.value = false) });
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Permanencia docente', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Permanencia docente" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Permanencia docente"
            :description="`Durante su horario de clase, a ${config.per_day} hora(s) en punto elegida(s) al azar, se le manda al docente un WhatsApp para que acuda a checar su permanencia al checador escolar más cercano. Después se marca si checó.`"
            section="Secretaría Académica"
            :icon="MapPinCheck"
        />

        <div v-if="!config.enabled" class="flex gap-3 rounded-lg border border-[#F1DDB0] bg-[#FDF6E7] p-4 text-sm text-[#8A5A00]">
            <TriangleAlert class="size-5 shrink-0" />
            <p>Los chequeos no se están programando. Actívalos en Configuración → Permanencia.</p>
        </div>

        <div class="flex flex-wrap items-end gap-3">
            <label class="flex flex-col gap-1 text-xs font-semibold text-[#525960]">
                Fecha
                <input
                    type="date"
                    :value="filters.date"
                    class="h-10 rounded-md border border-[#E3E5E8] bg-white px-3 text-sm text-[#292D32]"
                    @change="apply({ date: ($event.target as HTMLInputElement).value })"
                />
            </label>
            <label class="flex min-w-56 flex-1 flex-col gap-1 text-xs font-semibold text-[#525960]">
                Docente
                <input
                    v-model="filters.search"
                    type="search"
                    placeholder="Buscar por nombre o teléfono..."
                    class="h-10 rounded-md border border-[#E3E5E8] bg-white px-3 text-sm text-[#292D32]"
                    @keyup.enter="apply()"
                    @search="apply()"
                />
            </label>
        </div>

        <div class="flex flex-wrap gap-2">
            <button
                type="button"
                class="rounded-full border px-4 py-2 text-sm font-semibold"
                :class="filters.status === '' ? 'border-[#B50000] bg-[#B50000] text-white' : 'border-[#E3E5E8] bg-white text-[#383D43] hover:bg-[#F1F2F4]'"
                @click="apply({ status: '' })"
            >
                Todos ({{ total() }})
            </button>
            <button
                v-for="status in statuses"
                :key="status"
                type="button"
                class="rounded-full border px-4 py-2 text-sm font-semibold"
                :class="filters.status === status ? 'border-[#B50000] bg-[#B50000] text-white' : 'border-[#E3E5E8] bg-white text-[#383D43] hover:bg-[#F1F2F4]'"
                @click="apply({ status })"
            >
                {{ label(status) }} ({{ counts[status] ?? 0 }})
            </button>
        </div>

        <AdminCard :padding="false">
            <ul v-if="checks.data.length" class="divide-y divide-[#E3E5E8]">
                <li v-for="check in checks.data" :key="check.id" class="flex flex-wrap items-start gap-4 px-5 py-4 sm:px-6">
                    <div class="w-14 shrink-0 text-lg font-bold text-[#292D32]">{{ time(check.scheduled_at) }}</div>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-[#292D32]">
                            <AdminLink v-if="check.teacher" :href="admin.teachers.show(check.teacher.id).url" class="hover:underline">
                                {{ fullName(check.teacher.people) }}
                            </AdminLink>
                        </p>
                        <p v-if="check.class_section" class="text-sm text-[#525960]">
                            {{ check.class_section.subject?.name }}<template v-if="check.class_section.group"> · Grupo {{ check.class_section.group.code }}</template>
                        </p>
                        <p class="text-xs text-[#858B93]">
                            WhatsApp {{ check.phone }}
                            <template v-if="check.sent_at"> · enviado {{ time(check.sent_at) }}<template v-if="check.sender"> por {{ check.sender.name }}</template></template>
                            <template v-if="check.checked_at"> · resultado capturado {{ time(check.checked_at) }}</template>
                        </p>
                        <p v-if="check.notes" class="mt-1 text-sm text-[#525960]">
                            <strong>Justificación:</strong> {{ check.notes }}
                            <span v-if="check.reviewer" class="text-xs text-[#858B93]">({{ check.reviewer.name }})</span>
                        </p>
                    </div>
                    <div class="flex flex-col items-end gap-2">
                        <StatusBadge :value="check.status" />
                        <a
                            v-if="canEdit && check.whatsapp_url && (check.status === 'enviada' || (check.status === 'programada' && check.due))"
                            :href="check.whatsapp_url"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex h-9 items-center gap-2 rounded-md bg-[#1F8F4E] px-3 text-sm font-semibold text-white hover:bg-[#187540]"
                            @click="markSent(check)"
                        >
                            <MessageCircle class="size-4" />
                            {{ check.status === 'enviada' ? 'Reenviar WhatsApp' : 'Enviar WhatsApp' }}
                        </a>
                        <span v-else-if="check.status === 'programada'" class="text-xs text-[#858B93]">Se envía a las {{ time(check.scheduled_at) }}</span>
                        <div v-if="canEdit && markable.includes(check.status)" class="flex gap-2">
                            <AdminButton v-if="check.status !== 'checo'" variant="secondary" @click="mark(check, 'checo')">Checó</AdminButton>
                            <AdminButton v-if="check.status !== 'no_checo'" variant="secondary" @click="mark(check, 'no_checo')">No checó</AdminButton>
                        </div>
                        <AdminButton v-if="canEdit && justifiable.includes(check.status)" variant="secondary" @click="openJustify(check)">Justificar</AdminButton>
                    </div>
                </li>
            </ul>
            <EmptyState
                v-else
                :icon="MapPinCheck"
                title="Sin chequeos"
                :description="`No hay chequeos de permanencia el ${formatDate(filters.date)}${filters.status ? ` con estado ${label(filters.status).toLowerCase()}` : ''}.`"
            />
        </AdminCard>

        <div v-if="checks.last_page > 1" class="flex justify-center gap-2">
            <AdminLink
                v-for="link in checks.links"
                :key="link.label"
                :href="link.url ?? '#'"
                class="rounded-md border px-3 py-1.5 text-sm"
                :class="link.active ? 'border-[#B50000] bg-[#B50000] text-white' : 'border-[#E3E5E8] bg-white text-[#383D43]'"
                preserve-scroll
            >
                <span v-html="link.label" />
            </AdminLink>
        </div>

        <FormDialog
            v-model:open="dialog"
            title="Justificar chequeo"
            description="Por ejemplo: comisión, práctica fuera de la facultad o no vio el mensaje a tiempo."
            submit-label="Justificar"
            :loading="form.processing"
            @submit="submit"
        >
            <div class="md:col-span-2">
                <FormTextarea id="notes" v-model="form.notes" label="Motivo" :rows="3" :error="form.errors.notes" required />
            </div>
        </FormDialog>
    </div>
</template>
