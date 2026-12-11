<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowLeft, CalendarClock } from 'lucide-vue-next';

import FormActions from '@/components/admin/FormActions.vue';
import AcademicGroupForm from '@/components/admin/forms/AcademicGroupForm.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import admin from '@/routes/admin';
import type {
    CohortOption,
    PlanSubjectRow,
    StudentOption,
    StudyPlanOption,
} from '@/types/admin';
import type { AcademicGroupFormData } from '@/types/forms';

const props = defineProps<{
    periods: { id: number; name: string; is_current: boolean }[];
    cohorts: CohortOption[];
    students: StudentOption[];
    studyPlans: StudyPlanOption[];
    planSubjects: PlanSubjectRow[];
}>();

const form = useForm<AcademicGroupFormData>({
    cohort_id: null,
    academic_period_id:
        props.periods.find((period) => period.is_current)?.id ?? null,
    period_number: 1,
    code: '',
    capacity: null,
    student_ids: [],
    study_plan_id: null,
    include_optional: false,
});

const submit = (): void => {
    form.post(admin.groups.store().url);
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Grupos', href: admin.groups.index() },
            { title: 'Nuevo', href: admin.groups.create() },
        ],
    },
});
</script>

<template>
    <Head title="Nuevo grupo" />

    <div
        class="flex h-full flex-1 flex-col gap-5 overflow-x-auto bg-[#F7F8FA] p-4 sm:p-5"
    >
        <PageHeader
            title="Nuevo grupo"
            description="Elige el plan de estudios: sus materias del semestre se cargan solas y luego acomodas horario y docentes."
            section="Grupos y horarios"
            :icon="CalendarClock"
            :action-icon="ArrowLeft"
            action-label="Volver a grupos"
            :action-href="admin.groups.index().url"
        />

        <form class="flex flex-col gap-5" @submit.prevent="submit">
            <AcademicGroupForm
                :form="form"
                :periods="periods"
                :cohorts="cohorts"
                :students="students"
                :study-plans="studyPlans"
                :plan-subjects="planSubjects"
                creating
            />

            <FormActions
                :cancel-href="admin.groups.index().url"
                submit-label="Crear grupo"
                loading-text="Creando..."
                :loading="form.processing"
            />
        </form>
    </div>
</template>
