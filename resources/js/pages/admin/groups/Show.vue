<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    BookOpen,
    CalendarClock,
    Download,
    Clock,
    GraduationCap,
    LayoutGrid,
    Pencil,
    Plus,
    Trash2,
    Users,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AdminButton from '@/components/admin/AdminButton.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import AdminLink from '@/components/admin/AdminLink.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import PrintLink from '@/components/admin/PrintLink.vue';
import WeeklySchedule from '@/components/admin/WeeklySchedule.vue';
import { confirmDelete, fullName } from '@/lib/admin';
import { can } from '@/lib/permissions';
import admin from '@/routes/admin';
import type {
    Days,
    Option,
    PersonName,
    ScheduleBlock,
    StudentOption,
} from '@/types/admin';

interface Schedule {
    id: number;
    class_section_id: number;
    space_id: number | null;
    day_of_week: number;
    start_time: string;
    end_time: string;
    space: { id: number; code: string; name: string } | null;
}

interface Section {
    id: number;
    subject_id: number;
    teacher_profile_id: number | null;
    subject: { id: number; code: string; name: string };
    teacher: { id: number; people: PersonName | null } | null;
    schedules: Schedule[];
}

/** Docentes y alumnos solo consultan el horario. */
const canSchedule = can('schedules.edit');

const props = defineProps<{
    group: {
        id: number;
        code: string;
        period_number: number;
        capacity: number | null;
        cohort: {
            id: number;
            name: string;
            academic_program: { id: number; name: string; code: string };
        };
        academic_period: Option;
        study_plan: { id: number; name: string; version: string } | null;
        students: StudentOption[];
        class_sections: Section[];
    };
    days: Days;
    planSubjects: { id: number; code: string; name: string }[];
}>();

// Materias del plan que aún no están asignadas al grupo.
const availableSubjects = computed(() =>
    props.planSubjects.filter(
        (subject) =>
            !props.group.class_sections.some(
                (section) => section.subject_id === subject.id,
            ),
    ),
);

const blocks = computed<ScheduleBlock[]>(() =>
    props.group.class_sections.flatMap((section) =>
        section.schedules.map((schedule) => ({
            id: schedule.id,
            day_of_week: schedule.day_of_week,
            start_time: schedule.start_time,
            end_time: schedule.end_time,
            title: section.subject.name,
            subtitle: section.teacher
                ? fullName(section.teacher.people)
                : 'Sin docente',
            meta: schedule.space
                ? `${schedule.space.code} · ${schedule.space.name}`
                : 'Sin aula',
            colorKey: section.subject_id,
        })),
    ),
);

const weeklyHours = (section: Section): number =>
    section.schedules.reduce((total, schedule) => {
        const [sh, sm] = schedule.start_time.split(':').map(Number);
        const [eh, em] = schedule.end_time.split(':').map(Number);

        return total + (eh * 60 + em - (sh * 60 + sm)) / 60;
    }, 0);

/* ------------------------------ Materias ------------------------------ */

// El docente se asigna en "Armar horario", donde se ve quién puede darla.
const sectionDialog = ref(false);
const sectionForm = useForm({
    subject_id: null as number | null,
});

const openSection = (): void => {
    sectionForm.reset();
    sectionForm.clearErrors();
    sectionDialog.value = true;
};

const submitSection = (): void => {
    sectionForm.post(admin.groups.sections.store(props.group.id).url, {
        preserveScroll: true,
        onSuccess: () => (sectionDialog.value = false),
    });
};

const destroySection = (section: Section): void => {
    confirmDelete(
        '¿Quitar materia?',
        `Se quitará "${section.subject.name}" del grupo junto con sus horarios.`,
        admin.classSections.destroy(section.id).url,
        { preserveState: true },
    );
};

/** Agrega de una vez las materias del plan que le faltan al grupo (incluye optativas). */
const loadingPlan = ref(false);
const loadPlanSubjects = (): void => {
    router.post(
        admin.groups.loadPlanSubjects(props.group.id).url,
        { include_optional: true },
        {
            preserveScroll: true,
            onStart: () => (loadingPlan.value = true),
            onFinish: () => (loadingPlan.value = false),
        },
    );
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Grupos', href: admin.groups.index() },
            { title: 'Detalle', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Grupo ${group.code}`" />

    <div
        class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6"
    >
        <PageHeader
            :title="`Grupo ${group.code}`"
            :description="`${group.cohort.academic_program.name} · Generación ${group.cohort.name} · Semestre ${group.period_number} · ${group.academic_period.name} · ${group.study_plan ? `Plan ${group.study_plan.name} (v${group.study_plan.version})` : 'Sin plan de estudios'}`"
            section="Grupos y horarios"
            :icon="CalendarClock"
            :action-icon="Pencil"
            action-label="Editar grupo"
            :action-href="admin.groups.edit(group.id).url"
            action-permission="groups.edit"
        />

        <!-- Horario semanal -->
        <AdminCard
            title="Horario semanal"
            :description="
                canSchedule
                    ? 'Clases de la semana. Para agregar o cambiar horarios y docentes usa Armar horario.'
                    : 'Clases de la semana.'
            "
            :icon="Clock"
        >
            <WeeklySchedule :blocks="blocks" :days="days" />

            <template #footer>
                <div class="flex flex-wrap gap-3">
                    <AdminLink
                        v-if="canSchedule && group.class_sections.length"
                        hide-when-denied
                        :href="admin.groups.planner(group.id).url"
                        class="inline-flex min-h-12 items-center gap-2 rounded-full border border-[#B50000] bg-[#B50000] px-[23px] text-[13px] font-semibold text-white hover:bg-white hover:text-[#292D32]"
                    >
                        <LayoutGrid class="h-4 w-4" /> Armar horario
                    </AdminLink>
                    <PrintLink
                        v-if="blocks.length"
                        :href="admin.groups.schedulePdf(group.id).url"
                    />
                </div>
            </template>
        </AdminCard>

        <div class="grid gap-5 xl:grid-cols-3">
            <!-- Materias -->
            <AdminCard
                class="xl:col-span-2"
                title="Materias y docentes"
                :description="`${group.class_sections.length} materias asignadas`"
                :icon="BookOpen"
                :padding="false"
            >
                <table
                    v-if="group.class_sections.length"
                    class="w-full border-collapse text-left text-sm"
                >
                    <thead
                        class="bg-[#F7F8FA] text-xs font-semibold tracking-wide text-[#383D43] uppercase"
                    >
                        <tr>
                            <th class="px-5 py-3 sm:px-6">Materia</th>
                            <th class="px-5 py-3 sm:px-6">Docente</th>
                            <th class="px-5 py-3 sm:px-6">Horas / semana</th>
                            <th
                                v-if="canSchedule"
                                class="px-5 py-3 text-right sm:px-6"
                            >
                                Acciones
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-[#E3E5E8]">
                        <tr
                            v-for="section in group.class_sections"
                            :key="section.id"
                            class="hover:bg-[#F4F5F6]"
                        >
                            <td class="px-5 py-3 sm:px-6">
                                <p class="font-semibold text-[#292D32]">
                                    {{ section.subject.name }}
                                </p>
                                <p class="text-xs text-[#858B93]">
                                    {{ section.subject.code }}
                                </p>
                            </td>

                            <td class="px-5 py-3 text-[#525960] sm:px-6">
                                <template v-if="section.teacher">{{
                                    fullName(section.teacher.people)
                                }}</template>
                                <span
                                    v-else
                                    class="text-xs text-[#858B93] italic"
                                    >Sin docente</span
                                >
                            </td>

                            <td class="px-5 py-3 text-[#525960] sm:px-6">
                                {{ weeklyHours(section) }}
                            </td>

                            <td v-if="canSchedule" class="px-5 py-3 sm:px-6">
                                <div class="flex justify-end gap-1.5">
                                    <button
                                        type="button"
                                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#B50000] hover:bg-[#F1F2F4]"
                                        title="Quitar"
                                        @click="destroySection(section)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <EmptyState
                    v-else
                    :icon="BookOpen"
                    title="Sin materias"
                    description="Asigna las materias del plan que cursará este grupo."
                />

                <template v-if="canSchedule" #footer>
                    <div class="flex flex-wrap gap-3">
                        <AdminButton
                            v-if="group.study_plan && availableSubjects.length"
                            :icon="Download"
                            :loading="loadingPlan"
                            loading-text="Cargando..."
                            @click="loadPlanSubjects"
                        >
                            Cargar materias del plan ({{
                                availableSubjects.length
                            }})
                        </AdminButton>
                        <AdminButton
                            variant="secondary"
                            :icon="Plus"
                            :disabled="!availableSubjects.length"
                            @click="openSection()"
                        >
                            Asignar materia
                        </AdminButton>
                    </div>
                </template>
            </AdminCard>

            <!-- Alumnos -->
            <AdminCard
                :title="`Alumnos (${group.students.length}${group.capacity ? ` / ${group.capacity}` : ''})`"
                :icon="Users"
                :padding="false"
            >
                <ul
                    v-if="group.students.length"
                    class="max-h-[480px] divide-y divide-[#E3E5E8] overflow-y-auto"
                >
                    <li
                        v-for="student in group.students"
                        :key="student.id"
                        class="flex items-center gap-3 px-5 py-3 sm:px-6"
                    >
                        <div
                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#FBEBEB] text-[#B50000]"
                        >
                            <GraduationCap class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <p
                                class="truncate text-sm font-semibold text-[#292D32]"
                            >
                                {{ fullName(student.people) }}
                            </p>
                            <p class="text-xs text-[#858B93]">
                                {{ student.registration_number }}
                            </p>
                        </div>
                    </li>
                </ul>

                <EmptyState
                    v-else
                    :icon="Users"
                    title="Sin alumnos"
                    description="Agrega alumnos editando el grupo."
                />

                <template v-if="can('groups.edit')" #footer>
                    <AdminLink
                        hide-when-denied
                        :href="admin.groups.edit(group.id).url"
                        class="text-sm font-semibold text-[#B50000] hover:underline"
                    >
                        Administrar alumnos
                    </AdminLink>
                </template>
            </AdminCard>
        </div>

        <!-- Diálogo: materia -->
        <FormDialog
            v-model:open="sectionDialog"
            title="Asignar materia"
            :loading="sectionForm.processing"
            @submit="submitSection"
        >
            <div class="md:col-span-2">
                <FormSelect
                    id="section_subject"
                    v-model="sectionForm.subject_id"
                    label="Materia del plan"
                    :options="
                        availableSubjects.map((s) => ({
                            value: s.id,
                            label: `${s.code} · ${s.name}`,
                        }))
                    "
                    :error="sectionForm.errors.subject_id"
                    help="Materias del plan de la generación para este semestre."
                    required
                />
            </div>
        </FormDialog>
    </div>
</template>
