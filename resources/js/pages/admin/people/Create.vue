<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Users } from 'lucide-vue-next';

import FormActions from '@/components/admin/FormActions.vue';
import PeopleForm from '@/components/admin/forms/PeopleForm.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { peopleFormDefaults, peoplePayload } from '@/lib/people';
import admin from '@/routes/admin';
import type { Option } from '@/types/admin';
import type { PeopleFormData } from '@/types/forms';

defineProps<{
    departments: Option[];
}>();

// Se llega desde "Nuevo alumno", "Nuevo docente" o "Nuevo administrativo" con ?profile=...
const params = new URLSearchParams(usePage().url.split('?')[1] ?? '');
const defaults = peopleFormDefaults();

defaults.has_student_profile = params.get('profile') === 'student';
defaults.has_teacher_profile = params.get('profile') === 'teacher';
defaults.has_staff_profile = params.get('profile') === 'staff';

const form = useForm<PeopleFormData>(defaults);

/** Volver a la lista desde la que se llegó. */
const origin = (() => {
    switch (params.get('profile')) {
        case 'student':
            return { title: 'Nuevo alumno', label: 'Volver a alumnos', href: admin.students.index().url };
        case 'teacher':
            return { title: 'Nuevo docente', label: 'Volver a docentes', href: admin.teachers.index().url };
        case 'staff':
            return { title: 'Nuevo administrativo', label: 'Volver a personal administrativo', href: admin.staff.index().url };
        default:
            return { title: 'Nueva persona', label: 'Volver a personas', href: admin.people.index().url };
    }
})();

const submit = (): void => {
    form.transform((data) => peoplePayload(data)).post(admin.people.store().url);
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Personas', href: admin.people.index() },
            { title: 'Nueva', href: admin.people.create() },
        ],
    },
});
</script>

<template>
    <Head :title="origin.title" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-auto bg-[#F7F8FA] p-4 sm:p-5">
        <PageHeader
            :title="origin.title"
            description="Registra a un alumno, docente o administrativo; una misma persona puede tener varios perfiles."
            section="Comunidad"
            :icon="Users"
            :action-icon="ArrowLeft"
            :action-label="origin.label"
            :action-href="origin.href"
        />

        <form class="flex flex-col gap-5" @submit.prevent="submit">
            <PeopleForm :form="form" :departments="departments" />

            <FormActions
                :cancel-href="origin.href"
                submit-label="Registrar persona"
                loading-text="Registrando..."
                :loading="form.processing"
            />
        </form>
    </div>
</template>
