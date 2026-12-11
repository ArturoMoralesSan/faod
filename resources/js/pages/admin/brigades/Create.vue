<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Truck } from 'lucide-vue-next';

import FormActions from '@/components/admin/FormActions.vue';
import OutreachBrigadeForm from '@/components/admin/forms/OutreachBrigadeForm.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { todayInput } from '@/lib/admin';
import admin from '@/routes/admin';
import type { OutreachBrigadeFormData, OutreachBrigadeFormOptions } from '@/types/forms';

const options = defineProps<OutreachBrigadeFormOptions>();

const form = useForm<OutreachBrigadeFormData>({
    title: '',
    type: 'mixta',
    status: 'programada',
    date: todayInput(),
    start_time: '',
    end_time: '',
    place: '',
    municipality: 'Durango',
    audience: '',
    mobile_unit: true,
    coordinator_id: null,
    people_reached: null,
    patients_attended: null,
    services: '',
    notes: '',
    student_ids: [],
});

const submit = (): void => {
    form.post(admin.brigades.store().url);
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Brigadas extramuros', href: admin.brigades.index() },
            { title: 'Nueva', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Nueva brigada" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-auto bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Nueva brigada"
            description="Promoción y prevención de salud bucal en escuelas, colonias y fraccionamientos."
            section="Brigadas extramuros"
            :icon="Truck"
            :action-icon="ArrowLeft"
            action-label="Volver a brigadas"
            :action-href="admin.brigades.index().url"
        />

        <form class="flex flex-col gap-5" @submit.prevent="submit">
            <OutreachBrigadeForm :form="form" v-bind="options" />

            <FormActions :cancel-href="admin.brigades.index().url" submit-label="Registrar brigada" loading-text="Guardando..." :loading="form.processing" />
        </form>
    </div>
</template>
