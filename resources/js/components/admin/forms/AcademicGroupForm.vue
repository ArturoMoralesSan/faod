<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import {
    BookOpen,
    CalendarClock,
    GraduationCap,
    Hash,
    Search,
    Users,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

import AdminCard from '@/components/admin/AdminCard.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import { fullName } from '@/lib/admin';
import type {
    CohortOption,
    PlanSubjectRow,
    StudentOption,
    StudyPlanOption,
} from '@/types/admin';
import type { AcademicGroupFormData } from '@/types/forms';

const props = defineProps<{
    form: InertiaForm<AcademicGroupFormData>;
    periods: { id: number; name: string; is_current: boolean }[];
    cohorts: CohortOption[];
    students: StudentOption[];
    studyPlans: StudyPlanOption[];
    planSubjects: PlanSubjectRow[];
    /** Al crear se cargan las materias del plan; al editar se usa "Cargar materias del plan". */
    creating?: boolean;
}>();

const cohort = computed(
    () => props.cohorts.find((c) => c.id === props.form.cohort_id) ?? null,
);

// Solo los planes del programa de la generación.
const planOptions = computed(() =>
    props.studyPlans
        .filter(
            (plan) =>
                plan.academic_program_id === cohort.value?.academic_program_id,
        )
        .map((plan) => ({
            value: plan.id,
            label: `${plan.name} (v${plan.version})${plan.is_active ? '' : ' · no vigente'}${plan.id === cohort.value?.suggested_plan_id ? ' · el de la generación' : ''}`,
        })),
);

// Al cambiar la generación se propone su plan.
watch(
    () => props.form.cohort_id,
    () => {
        if (
            !planOptions.value.some(
                (option) => option.value === props.form.study_plan_id,
            )
        ) {
            props.form.study_plan_id =
                cohort.value?.suggested_plan_id ??
                (planOptions.value[0]?.value as number | undefined) ??
                null;
        }
    },
);

/** Materias del plan para el semestre elegido. */
const semesterSubjects = computed(() =>
    props.planSubjects.filter(
        (row) =>
            row.study_plan_id === props.form.study_plan_id &&
            row.period_number === Number(props.form.period_number),
    ),
);

const toLoad = computed(() =>
    semesterSubjects.value.filter(
        (row) => props.form.include_optional || Boolean(row.is_required),
    ),
);

const search = ref('');

const periodOptions = computed(() =>
    props.periods.map((period) => ({
        value: period.id,
        label: period.is_current ? `${period.name} (vigente)` : period.name,
    })),
);

const cohortOptions = computed(() =>
    props.cohorts.map((cohort) => ({
        value: cohort.id,
        label: `${cohort.academic_program?.code ?? ''} · ${cohort.name}`,
    })),
);

const filteredStudents = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return props.students;
    }

    return props.students.filter(
        (student) =>
            fullName(student.people).toLowerCase().includes(term) ||
            student.registration_number.toLowerCase().includes(term),
    );
});

const toggleStudent = (id: number): void => {
    const index = props.form.student_ids.indexOf(id);

    if (index === -1) {
        props.form.student_ids.push(id);
    } else {
        props.form.student_ids.splice(index, 1);
    }
};

const toggleAll = (): void => {
    const ids = filteredStudents.value.map((student) => student.id);
    const allSelected = ids.every((id) => props.form.student_ids.includes(id));

    props.form.student_ids = allSelected
        ? props.form.student_ids.filter((id) => !ids.includes(id))
        : [...new Set([...props.form.student_ids, ...ids])];
};
</script>

<template>
    <AdminCard
        title="Información del grupo"
        description="Un grupo reúne a alumnos de una generación que cursan el mismo semestre en un periodo."
        :icon="CalendarClock"
    >
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <FormSelect
                id="academic_period_id"
                v-model="form.academic_period_id"
                label="Periodo académico"
                :options="periodOptions"
                :error="form.errors.academic_period_id"
                required
            />

            <FormSelect
                id="cohort_id"
                v-model="form.cohort_id"
                label="Generación"
                :options="cohortOptions"
                :error="form.errors.cohort_id"
                required
            />

            <FormInput
                id="code"
                v-model="form.code"
                label="Clave del grupo"
                placeholder="Ej. ORTO-1A"
                :icon="Hash"
                :error="form.errors.code"
                required
            />

            <div class="grid grid-cols-2 gap-5">
                <FormInput
                    id="period_number"
                    v-model="form.period_number"
                    type="number"
                    min="1"
                    label="Semestre"
                    :icon="GraduationCap"
                    :error="form.errors.period_number"
                    required
                />

                <FormInput
                    id="capacity"
                    v-model="form.capacity"
                    type="number"
                    min="1"
                    label="Cupo"
                    :icon="Users"
                    :error="form.errors.capacity"
                />
            </div>
        </div>
    </AdminCard>

    <AdminCard
        title="Plan de estudios y materias"
        :description="
            creating
                ? 'Las materias del plan para el semestre del grupo se cargan solas, sin docente. Después las acomodas en el horario.'
                : 'Plan del que salen las materias del grupo.'
        "
        :icon="BookOpen"
    >
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <FormSelect
                id="study_plan_id"
                v-model="form.study_plan_id"
                label="Plan de estudios"
                :placeholder="
                    form.cohort_id ? 'Sin plan' : 'Elige primero la generación'
                "
                :options="planOptions"
                :error="form.errors.study_plan_id"
                :disabled="!form.cohort_id"
                nullable
            />

            <label
                v-if="creating"
                class="flex items-center gap-2 self-end pb-3 text-sm text-[#383D43]"
            >
                <input
                    v-model="form.include_optional"
                    type="checkbox"
                    class="form-checkbox"
                />
                Cargar también las optativas
            </label>
        </div>

        <div v-if="form.study_plan_id" class="mt-4">
            <p
                class="mb-2 text-xs font-semibold tracking-wide text-[#858B93] uppercase"
            >
                Semestre {{ form.period_number }}:
                {{ semesterSubjects.length }} materias en el plan<template
                    v-if="creating"
                >
                    · se cargarán {{ toLoad.length }}</template
                >
            </p>
            <div v-if="semesterSubjects.length" class="flex flex-wrap gap-2">
                <span
                    v-for="row in semesterSubjects"
                    :key="row.id"
                    :class="[
                        'rounded-full border px-3 py-1.5 text-xs font-semibold',
                        !creating || toLoad.includes(row)
                            ? 'border-[#EEC7C7] bg-[#FBEBEB] text-[#910000]'
                            : 'border-[#E3E5E8] bg-white text-[#858B93]',
                    ]"
                >
                    {{ row.code }} · {{ row.name
                    }}<template v-if="!row.is_required"> (optativa)</template>
                </span>
            </div>
            <p v-else class="text-sm text-[#858B93] italic">
                El plan no tiene materias para ese semestre.
            </p>
        </div>
    </AdminCard>

    <AdminCard
        title="Alumnos del grupo"
        description="Alumnos con inscripción activa. Selecciona a quienes integran el grupo."
        :icon="Users"
    >
        <div
            class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="relative w-full sm:max-w-sm">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-[#858B93]"
                />
                <input
                    v-model="search"
                    type="search"
                    placeholder="Buscar alumno o matrícula..."
                    class="form-input pl-10"
                />
            </div>

            <div class="flex items-center gap-3">
                <span
                    class="inline-flex items-center rounded-full bg-[#FBEBEB] px-3 py-1.5 text-sm font-semibold text-[#B50000]"
                    :class="{
                        'bg-[#FDF6E7] text-[#8A5A00]':
                            form.capacity &&
                            form.student_ids.length > form.capacity,
                    }"
                >
                    {{ form.student_ids.length
                    }}{{
                        form.capacity ? ` / ${form.capacity}` : ''
                    }}
                    seleccionados
                </span>

                <button
                    type="button"
                    class="text-sm font-semibold text-[#B50000] hover:underline"
                    @click="toggleAll"
                >
                    Seleccionar / quitar visibles
                </button>
            </div>
        </div>

        <div
            v-if="filteredStudents.length"
            class="grid max-h-[420px] gap-2 overflow-y-auto sm:grid-cols-2 lg:grid-cols-3"
        >
            <label
                v-for="student in filteredStudents"
                :key="student.id"
                class="flex cursor-pointer items-center gap-3 rounded-xl border border-[#E3E5E8] bg-white px-4 py-3 transition hover:border-[#B8BEC6] hover:bg-[#F4F5F6]"
                :class="{
                    'border-[#EEC7C7] bg-[#FDF8F8]': form.student_ids.includes(
                        student.id,
                    ),
                }"
            >
                <input
                    type="checkbox"
                    class="form-checkbox shrink-0"
                    :checked="form.student_ids.includes(student.id)"
                    @change="toggleStudent(student.id)"
                />

                <span class="min-w-0">
                    <span
                        class="block truncate text-sm font-semibold text-[#292D32]"
                        >{{ fullName(student.people) }}</span
                    >
                    <span class="block text-xs text-[#858B93]">{{
                        student.registration_number
                    }}</span>
                </span>
            </label>
        </div>

        <p v-else class="text-sm text-[#858B93] italic">
            No hay alumnos con inscripción activa{{
                search ? ' que coincidan con la búsqueda' : ''
            }}.
        </p>

        <p v-if="form.errors.student_ids" class="form-error">
            {{ form.errors.student_ids }}
        </p>
    </AdminCard>
</template>
