<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Truck } from 'lucide-vue-next';

import FormActions from '@/components/admin/FormActions.vue';
import OutreachBrigadeForm from '@/components/admin/forms/OutreachBrigadeForm.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import admin from '@/routes/admin';
import type { OutreachBrigadeFormData, OutreachBrigadeFormOptions } from '@/types/forms';

const props = defineProps<OutreachBrigadeFormOptions & {
    brigade: Omit<OutreachBrigadeFormData, 'start_time' | 'end_time' | 'municipality' | 'audience' | 'services' | 'notes'> & {
        id: number;
        start_time: string | null;
        end_time: string | null;
        municipality: string | null;
        audience: string | null;
        services: string | null;
        notes: string | null;
    };
}>();

const { brigade, ...options } = props;

const form = useForm<OutreachBrigadeFormData>({
    title: brigade.title,
    type: brigade.type,
    status: brigade.status,
    date: brigade.date,
    start_time: brigade.start_time?.slice(0, 5) ?? '',
    end_time: brigade.end_time?.slice(0, 5) ?? '',
    place: brigade.place,
    municipality: brigade.municipality ?? '',
    audience: brigade.audience ?? '',
    mobile_unit: brigade.mobile_unit,
    coordinator_id: brigade.coordinator_id,
    people_reached: brigade.people_reached,
    patients_attended: brigade.patients_attended,
    services: brigade.services ?? '',
    notes: brigade.notes ?? '',
    student_ids: [...brigade.student_ids],
});

const submit = (): void => {
    form.put(admin.brigades.update(brigade.id).url);
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Brigadas extramuros', href: admin.brigades.index() },
            { title: 'Editar', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Editar brigada" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-auto bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            :title="brigade.title"
            description="Actualiza los datos o registra los resultados de la brigada."
            section="Brigadas extramuros"
            :icon="Truck"
            :action-icon="ArrowLeft"
            action-label="Volver a la brigada"
            :action-href="admin.brigades.show(brigade.id).url"
        />

        <form class="flex flex-col gap-5" @submit.prevent="submit">
            <OutreachBrigadeForm :form="form" v-bind="options" />

            <FormActions :cancel-href="admin.brigades.show(brigade.id).url" submit-label="Guardar cambios" loading-text="Guardando..." :loading="form.processing" />
        </form>
    </div>
</template>
