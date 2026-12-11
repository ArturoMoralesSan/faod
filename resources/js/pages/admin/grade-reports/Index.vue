<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChevronRight, FileCheck2 } from 'lucide-vue-next';

import AdminLink from '@/components/admin/AdminLink.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FilterChip from '@/components/admin/FilterChip.vue';
import FilterSelect from '@/components/admin/FilterSelect.vue';
import GradeCapturePanel from '@/components/admin/GradeCapturePanel.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { filterValue, useIndexFilters } from '@/composables/useIndexFilters';
import { enumOptions, formatDateTime, fullName, label, recordOptions } from '@/lib/admin';
import admin from '@/routes/admin';
import type { GradeCaptureState, Option, Paginated, PersonName } from '@/types/admin';

interface Section {
    id: number;
    subject: { code: string; name: string };
    group: { code: string; period_number: number; cohort: { academic_program: { code: string; name: string } | null } | null };
    teacher: { people: PersonName } | null;
    grade_report: { status: string; folio: string | null; submitted_at: string | null; authorized_at: string | null } | null;
    course_enrollments_count: number;
}

const props = defineProps<{
    sections: Paginated<Section>;
    counts: Record<string, number>;
    statuses: string[];
    filters: { status?: string; search?: string; academic_program_id?: string; academic_period_id?: number | string | null };
    periods: Option[];
    programs: Option[];
    capture: GradeCaptureState | null;
}>();

const { filters, hasFilters, submit, clear } = useIndexFilters(() => admin.gradeReports.index().url, {
    search: filterValue(props.filters.search),
    status: filterValue(props.filters.status),
    academic_program_id: filterValue(props.filters.academic_program_id),
    academic_period_id: filterValue(props.filters.academic_period_id),
});

const filterStatus = (status: string): void => {
    filters.status = filters.status === status ? '' : status;
    submit();
};

const nameOf = (list: Option[], id: string) => list.find((item) => String(item.id) === id)?.name;

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Actas y calificaciones', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Actas y calificaciones" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Actas y calificaciones"
            description="Control Escolar abre y cierra los periodos de captura, revisa las actas que envían los docentes, las autoriza o las devuelve, y atiende las solicitudes de corrección."
            section="Control Escolar"
            :icon="FileCheck2"
        />

        <GradeCapturePanel v-if="capture" :capture="capture" />

        <!-- Conteo por estado -->
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <button
                v-for="status in statuses"
                :key="status"
                type="button"
                class="rounded-2xl border bg-white px-5 py-4 text-left transition-colors hover:border-[#B8BEC6]"
                :class="filters.status === status ? 'border-[#B50000] ring-2 ring-[#EEC7C7]' : 'border-[#E3E5E8]'"
                @click="filterStatus(status)"
            >
                <p class="text-xs text-[#858B93]">{{ label(status) }}</p>
                <p class="text-2xl font-semibold text-[#292D32]">{{ counts[status] ?? 0 }}</p>
            </button>
        </div>

        <DataTable
            v-model:search="filters.search"
            :pagination="sections"
            :is-empty="sections.data.length === 0"
            :empty-colspan="6"
            search-placeholder="Materia, docente o grupo..."
            :has-filters="hasFilters"
            @search="submit"
            @clear-filters="clear"
        >
            <template #filters>
                <FilterSelect v-model="filters.academic_period_id" placeholder="Periodo vigente" :options="recordOptions(periods)" @change="submit" />
                <FilterSelect v-model="filters.academic_program_id" placeholder="Todos los programas" :options="recordOptions(programs)" @change="submit" />
                <FilterSelect v-model="filters.status" placeholder="Cualquier estado" :options="enumOptions(statuses)" @change="submit" />
            </template>

            <template #active-filters>
                <FilterChip v-if="filters.search">Búsqueda: {{ filters.search }}</FilterChip>
                <FilterChip v-if="filters.academic_period_id">Periodo: {{ nameOf(periods, filters.academic_period_id) }}</FilterChip>
                <FilterChip v-if="filters.academic_program_id">Programa: {{ nameOf(programs, filters.academic_program_id) }}</FilterChip>
                <FilterChip v-if="filters.status">Estado: {{ label(filters.status) }}</FilterChip>
            </template>

            <template #table-head>
                <tr>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Materia</th>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Grupo</th>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Docente</th>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Alumnos</th>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Acta</th>
                    <th class="px-5 py-4 sm:px-6"></th>
                </tr>
            </template>

            <template #table-body>
                <tr v-for="section in sections.data" :key="section.id" class="hover:bg-[#F4F5F6]">
                    <td class="px-5 py-4 sm:px-6">
                        <p class="font-semibold text-[#292D32]">{{ section.subject.name }}</p>
                        <p class="text-xs text-[#858B93]">{{ section.subject.code }}</p>
                    </td>
                    <td class="px-5 py-4 text-[#525960] sm:px-6">
                        {{ section.group.code }}
                        <p class="text-xs text-[#858B93]">
                            Semestre {{ section.group.period_number }}<template v-if="section.group.cohort?.academic_program"> · {{ section.group.cohort.academic_program.code }}</template>
                        </p>
                    </td>
                    <td class="px-5 py-4 text-[#525960] sm:px-6">
                        <template v-if="section.teacher">{{ fullName(section.teacher.people) }}</template>
                        <span v-else class="text-xs italic text-[#858B93]">Sin docente</span>
                    </td>
                    <td class="px-5 py-4 text-[#525960] sm:px-6">{{ section.course_enrollments_count }}</td>
                    <td class="px-5 py-4 sm:px-6">
                        <StatusBadge :value="section.grade_report?.status ?? 'captura'" />
                        <p v-if="section.grade_report?.folio" class="mt-1 text-xs text-[#858B93]">{{ section.grade_report.folio }}</p>
                        <p v-else-if="section.grade_report?.submitted_at" class="mt-1 text-xs text-[#858B93]">
                            Enviada {{ formatDateTime(section.grade_report.submitted_at) }}
                        </p>
                    </td>
                    <td class="px-5 py-4 text-right sm:px-6">
                        <AdminLink hide-when-denied :href="admin.courses.show(section.id).url" class="inline-flex items-center gap-1 text-sm font-semibold text-[#B50000] hover:underline">
                            Revisar <ChevronRight class="h-4 w-4" />
                        </AdminLink>
                    </td>
                </tr>
            </template>

            <template #empty>
                <EmptyState :icon="FileCheck2" title="Sin materias" :description="hasFilters ? 'Prueba con otros filtros.' : 'No hay materias asignadas en el periodo.'" />
            </template>
        </DataTable>
    </div>
</template>
