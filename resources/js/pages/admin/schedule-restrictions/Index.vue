<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarCheck } from 'lucide-vue-next';
import { ref } from 'vue';

import AdminButton from '@/components/admin/AdminButton.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormTextarea from '@/components/admin/FormTextarea.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { formatDateTime, formatTime, fullName, label } from '@/lib/admin';
import admin from '@/routes/admin';
import type { Days, Option, Paginated, PersonName } from '@/types/admin';

interface Restriction {
    id: number;
    day_of_week: number;
    start_time: string;
    end_time: string;
    status: string;
    reason: string | null;
    review_notes: string | null;
    reviewed_at: string | null;
    created_at: string;
    teacher: { id: number; people: PersonName } | null;
    academic_period: Option | null;
    reviewer: { name: string } | null;
}

defineProps<{
    restrictions: Paginated<Restriction>;
    counts: Record<string, number>;
    statuses: string[];
    filters: { status: string };
    days: Days;
}>();

const filter = (status: string): void => {
    router.get(admin.scheduleRestrictions.index().url, { status }, { preserveScroll: true });
};

const dialog = ref(false);
const current = ref<Restriction | null>(null);
const form = useForm({ status: 'aprobada', review_notes: '' });

const open = (restriction: Restriction, status: 'aprobada' | 'rechazada'): void => {
    current.value = restriction;
    form.clearErrors();
    form.status = status;
    form.review_notes = '';
    dialog.value = true;
};

const submit = (): void => {
    if (!current.value) {
        return;
    }

    form.put(admin.scheduleRestrictions.review(current.value.id).url, { preserveScroll: true, onSuccess: () => (dialog.value = false) });
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Restricciones de horario', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Restricciones de horario" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Restricciones de horario"
            description="Solicitudes de los docentes sobre los días y horas en que pueden dar clase. Las aprobadas se aplican al armar los horarios de los grupos."
            section="Secretaría Académica"
            :icon="CalendarCheck"
        />

        <div class="flex flex-wrap gap-2">
            <button
                v-for="status in statuses"
                :key="status"
                type="button"
                class="rounded-full border px-4 py-2 text-sm font-semibold"
                :class="filters.status === status ? 'border-[#B50000] bg-[#B50000] text-white' : 'border-[#E3E5E8] bg-white text-[#383D43] hover:bg-[#F1F2F4]'"
                @click="filter(status)"
            >
                {{ label(status) }} ({{ counts[status] ?? 0 }})
            </button>
        </div>

        <AdminCard :padding="false">
            <ul v-if="restrictions.data.length" class="divide-y divide-[#E3E5E8]">
                <li v-for="restriction in restrictions.data" :key="restriction.id" class="flex flex-wrap items-start gap-4 px-5 py-4 sm:px-6">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-[#292D32]">
                            <Link v-if="restriction.teacher" :href="admin.teachers.show(restriction.teacher.id).url" class="hover:underline">
                                {{ fullName(restriction.teacher.people) }}
                            </Link>
                        </p>
                        <p class="text-sm text-[#292D32]">
                            {{ days[restriction.day_of_week] }} {{ formatTime(restriction.start_time) }}–{{ formatTime(restriction.end_time) }}
                            <span class="text-xs text-[#858B93]">· {{ restriction.academic_period?.name ?? 'Todos los periodos' }}</span>
                        </p>
                        <p v-if="restriction.reason" class="mt-1 text-sm text-[#525960]"><strong>Motivo:</strong> {{ restriction.reason }}</p>
                        <p class="text-xs text-[#858B93]">Solicitada {{ formatDateTime(restriction.created_at) }}</p>
                        <p v-if="restriction.reviewer" class="text-xs text-[#858B93]">
                            Revisó {{ restriction.reviewer.name }} · {{ formatDateTime(restriction.reviewed_at) }}<template v-if="restriction.review_notes"> · {{ restriction.review_notes }}</template>
                        </p>
                    </div>
                    <div class="flex flex-col items-end gap-2">
                        <StatusBadge :value="restriction.status" />
                        <div class="flex gap-2">
                            <AdminButton v-if="restriction.status !== 'rechazada'" variant="secondary" @click="open(restriction, 'rechazada')">Rechazar</AdminButton>
                            <AdminButton v-if="restriction.status !== 'aprobada'" @click="open(restriction, 'aprobada')">Aprobar</AdminButton>
                        </div>
                    </div>
                </li>
            </ul>
            <EmptyState v-else :icon="CalendarCheck" title="Sin solicitudes" :description="`No hay solicitudes ${label(filters.status).toLowerCase()}.`" />
        </AdminCard>

        <FormDialog
            v-model:open="dialog"
            :title="form.status === 'aprobada' ? 'Aprobar restricción' : 'Rechazar restricción'"
            :description="form.status === 'aprobada' ? 'El docente solo se podrá programar dentro de sus horarios aprobados.' : 'El docente verá el motivo.'"
            :submit-label="form.status === 'aprobada' ? 'Aprobar' : 'Rechazar'"
            :loading="form.processing"
            @submit="submit"
        >
            <div class="md:col-span-2">
                <FormTextarea
                    id="review_notes"
                    v-model="form.review_notes"
                    :label="form.status === 'aprobada' ? 'Comentario (opcional)' : 'Motivo del rechazo'"
                    :rows="3"
                    :error="form.errors.review_notes"
                    :required="form.status === 'rechazada'"
                />
            </div>
        </FormDialog>
    </div>
</template>
