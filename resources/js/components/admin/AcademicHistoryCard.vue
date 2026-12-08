<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { BookMarked, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

import AdminButton from '@/components/admin/AdminButton.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import PrintLink from '@/components/admin/PrintLink.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { confirmDelete, enumOptions, label } from '@/lib/admin';
import admin from '@/routes/admin';
import type { AcademicHistoryData, HistoryCourse, SelectOption } from '@/types/admin';

/**
 * Carga e historial académico (kárdex) por periodo. Con studentEnrollmentId y
 * sectionOptions, Control Escolar puede agregar o dar de baja materias.
 */
const props = withDefaults(
    defineProps<{
        history: AcademicHistoryData;
        pdfHref?: string;
        studentEnrollmentId?: number | null;
        sectionOptions?: SelectOption[];
    }>(),
    {
        pdfHref: '',
        studentEnrollmentId: null,
        sectionOptions: () => [],
    },
);

const canManage = (): boolean => props.studentEnrollmentId !== null && props.sectionOptions.length > 0;

const grade = (value: number | null): string => (value === null ? '—' : String(Number(value)));

const dialog = ref(false);
const form = useForm({ class_section_id: null as number | null, type: 'recursamiento' });

const openAdd = (): void => {
    form.reset();
    form.clearErrors();
    dialog.value = true;
};

const submit = (): void => {
    if (props.studentEnrollmentId === null) {
        return;
    }

    form.post(admin.students.courses.store(props.studentEnrollmentId).url, {
        preserveScroll: true,
        onSuccess: () => (dialog.value = false),
    });
};

const drop = (course: HistoryCourse): void => {
    confirmDelete(
        '¿Dar de baja la materia?',
        `Se quitará "${course.subject}" de la carga del alumno. Si ya tiene asistencias o calificaciones queda registrada como baja.`,
        admin.courseEnrollments.destroy(course.id).url,
        { preserveState: true },
    );
};
</script>

<template>
    <AdminCard
        title="Carga e historial académico"
        :description="`Situación ${label(history.summary.standing).toLowerCase()} · Promedio ${history.summary.average ?? '—'} · ${history.summary.credits} créditos aprobados`"
        :icon="BookMarked"
        :padding="false"
    >
        <div class="grid grid-cols-2 gap-px border-b border-[#E3E5E8] bg-[#E3E5E8] sm:grid-cols-4">
            <div class="bg-white px-5 py-3">
                <p class="text-xs text-[#858B93]">Situación</p>
                <StatusBadge :value="history.summary.standing" />
            </div>
            <div class="bg-white px-5 py-3">
                <p class="text-xs text-[#858B93]">Aprobadas</p>
                <p class="text-lg font-semibold text-[#187744]">{{ history.summary.approved }}</p>
            </div>
            <div class="bg-white px-5 py-3">
                <p class="text-xs text-[#858B93]">Reprobadas</p>
                <p class="text-lg font-semibold text-[#B50000]">{{ history.summary.failed }}</p>
            </div>
            <div class="bg-white px-5 py-3">
                <p class="text-xs text-[#858B93]">Cursando</p>
                <p class="text-lg font-semibold text-[#292D32]">{{ history.summary.in_progress }}</p>
            </div>
        </div>

        <p v-if="history.summary.pending_subjects.length" class="border-b border-[#E3E5E8] bg-[#FBEBEB]/50 px-5 py-3 text-sm text-[#B50000] sm:px-6">
            Materias por acreditar: {{ history.summary.pending_subjects.join(', ') }}
        </p>

        <div v-if="history.periods.length" class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <template v-for="period in history.periods" :key="period.id ?? 'sin-periodo'">
                    <thead>
                        <tr class="bg-[#F7F8FA]">
                            <th colspan="7" class="px-5 py-2.5 text-xs font-semibold uppercase tracking-wide text-[#B50000] sm:px-6">
                                {{ period.name ?? 'Sin periodo' }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E3E5E8]">
                        <tr v-for="course in period.courses" :key="course.id" class="hover:bg-[#F4F5F6]">
                            <td class="px-5 py-2.5 sm:px-6">
                                <p class="font-semibold text-[#292D32]">{{ course.subject }}</p>
                                <p class="text-xs text-[#858B93]">
                                    {{ course.subject_code }} · Grupo {{ course.group }}<template v-if="course.teacher"> · {{ course.teacher }}</template>
                                </p>
                            </td>
                            <td class="px-3 py-2.5 text-xs text-[#525960]">{{ label(course.type) }}</td>
                            <td class="px-3 py-2.5 text-xs text-[#525960]">{{ course.credits ? `${Number(course.credits)} créd.` : '' }}</td>
                            <td class="px-3 py-2.5 text-right text-base font-semibold" :class="course.status === 'reprobado' ? 'text-[#B50000]' : 'text-[#292D32]'">
                                {{ course.without_right ? 'SD' : grade(course.final_grade) }}
                            </td>
                            <td class="px-3 py-2.5"><StatusBadge :value="course.status" /></td>
                            <td class="px-3 py-2.5 text-xs text-[#858B93]">{{ course.folio ?? '' }}</td>
                            <td class="px-5 py-2.5 text-right sm:px-6">
                                <button
                                    v-if="canManage() && course.status === 'cursando'"
                                    type="button"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-[#B50000] hover:bg-[#F1F2F4]"
                                    title="Dar de baja"
                                    @click="drop(course)"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </template>
            </table>
        </div>

        <EmptyState v-else :icon="BookMarked" title="Sin materias" description="La carga académica se genera al inscribirse en un grupo." />

        <template v-if="canManage() || pdfHref" #footer>
            <div class="flex flex-wrap gap-3">
                <AdminButton v-if="canManage()" variant="secondary" :icon="Plus" @click="openAdd">Agregar materia</AdminButton>
                <PrintLink v-if="pdfHref" :href="pdfHref" label="Imprimir historial" />
            </div>
        </template>

        <FormDialog v-model:open="dialog" title="Agregar materia a la carga" :loading="form.processing" @submit="submit">
            <div class="md:col-span-2">
                <FormSelect
                    id="course_section"
                    v-model="form.class_section_id"
                    label="Materia y grupo"
                    :options="sectionOptions"
                    :error="form.errors.class_section_id"
                    help="Para alumnos irregulares: la materia se toma con otro grupo."
                    required
                />
            </div>
            <div class="md:col-span-2">
                <FormSelect id="course_type" v-model="form.type" label="Tipo" :options="enumOptions(['recursamiento', 'ordinario'])" :error="form.errors.type" required />
            </div>
        </FormDialog>
    </AdminCard>
</template>
