<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { CalendarClock, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AdminButton from '@/components/admin/AdminButton.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import FormTextarea from '@/components/admin/FormTextarea.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { confirmDelete, formatDateTime, formatTime, recordOptions } from '@/lib/admin';
import admin from '@/routes/admin';
import type { Days, Option } from '@/types/admin';

interface Restriction {
    id: number;
    day_of_week: number;
    start_time: string;
    end_time: string;
    status: string;
    reason: string | null;
    review_notes: string | null;
    reviewed_at: string | null;
    requested_by: number | null;
    academic_period: Option | null;
    reviewer: { name: string } | null;
}

const props = defineProps<{
    hasProfile: boolean;
    restrictions: Restriction[];
    periods: Option[];
    days: Days;
}>();

const dialog = ref(false);
const form = useForm({
    academic_period_id: null as number | null,
    day_of_week: 1 as number | null,
    start_time: '08:00',
    end_time: '12:00',
    reason: '',
});

const open = (): void => {
    form.reset();
    form.clearErrors();
    dialog.value = true;
};

const submit = (): void => {
    form.post(admin.myRestrictions.store().url, { preserveScroll: true, onSuccess: () => (dialog.value = false) });
};

const withdraw = (restriction: Restriction): void => {
    confirmDelete('¿Retirar solicitud?', 'La solicitud se eliminará.', admin.myRestrictions.destroy(restriction.id).url, { preserveState: true });
};

const dayOptions = computed(() => Object.entries(props.days).map(([value, name]) => ({ value: Number(value), label: name })));

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Mis restricciones de horario', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Mis restricciones de horario" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Mis restricciones de horario"
            description="Indica los días y horas en que puedes dar clase y el motivo. Secretaría Académica las revisa; solo las aprobadas se toman en cuenta al armar los horarios."
            section="Académico"
            :icon="CalendarClock"
        />

        <AdminCard v-if="!hasProfile" title="Sin expediente de docente" :icon="CalendarClock">
            <p class="text-sm text-[#525960]">Tu cuenta no está ligada a un expediente de docente.</p>
        </AdminCard>

        <AdminCard v-else title="Mis horarios disponibles" :icon="CalendarClock" :padding="false">
            <ul v-if="restrictions.length" class="divide-y divide-[#E3E5E8]">
                <li v-for="restriction in restrictions" :key="restriction.id" class="flex flex-wrap items-start gap-3 px-5 py-3 sm:px-6">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-[#292D32]">
                            {{ days[restriction.day_of_week] }} {{ formatTime(restriction.start_time) }}–{{ formatTime(restriction.end_time) }}
                            <span class="text-xs font-normal text-[#858B93]">· {{ restriction.academic_period?.name ?? 'Todos los periodos' }}</span>
                        </p>
                        <p v-if="restriction.reason" class="text-sm text-[#525960]">{{ restriction.reason }}</p>
                        <p v-if="restriction.review_notes" class="text-xs text-[#8A5A00]">Secretaría Académica: {{ restriction.review_notes }}</p>
                        <p v-if="restriction.reviewer" class="text-xs text-[#858B93]">Revisó {{ restriction.reviewer.name }} · {{ formatDateTime(restriction.reviewed_at) }}</p>
                        <p v-if="!restriction.requested_by" class="text-xs text-[#858B93]">Registrada por administración.</p>
                    </div>
                    <StatusBadge :value="restriction.status" />
                    <button
                        v-if="restriction.status === 'pendiente_revision'"
                        type="button"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#B50000] hover:bg-[#F1F2F4]"
                        title="Retirar"
                        @click="withdraw(restriction)"
                    >
                        <Trash2 class="h-4 w-4" />
                    </button>
                </li>
            </ul>
            <EmptyState v-else :icon="CalendarClock" title="Sin restricciones" description="Sin restricciones aprobadas, se te puede programar a cualquier hora." />

            <template #footer>
                <AdminButton :icon="Plus" @click="open">Solicitar restricción</AdminButton>
            </template>
        </AdminCard>

        <FormDialog v-model:open="dialog" title="Solicitar restricción de horario" description="Agrega un bloque por cada día y horario en que puedes dar clase." :loading="form.processing" @submit="submit">
            <FormSelect id="day" v-model="form.day_of_week" label="Día" :options="dayOptions" :error="form.errors.day_of_week" required />
            <FormSelect
                id="period"
                v-model="form.academic_period_id"
                label="Periodo"
                placeholder="Todos los periodos"
                :options="recordOptions(periods)"
                :error="form.errors.academic_period_id"
                nullable
            />
            <FormInput id="start" v-model="form.start_time" type="time" label="Desde" :error="form.errors.start_time" required />
            <FormInput id="end" v-model="form.end_time" type="time" label="Hasta" :error="form.errors.end_time" required />
            <div class="md:col-span-2">
                <FormTextarea id="reason" v-model="form.reason" label="Motivo" :rows="2" :error="form.errors.reason" required />
            </div>
        </FormDialog>
    </div>
</template>
