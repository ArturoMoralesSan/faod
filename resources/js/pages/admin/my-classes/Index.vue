<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { BookOpenCheck, ChevronRight, Clock, Users } from 'lucide-vue-next';
import { ref } from 'vue';

import AdminCard from '@/components/admin/AdminCard.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FilterSelect from '@/components/admin/FilterSelect.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { formatTime, recordOptions } from '@/lib/admin';
import admin from '@/routes/admin';
import type { Days, Option } from '@/types/admin';

interface Section {
    id: number;
    subject: { id: number; code: string; name: string };
    group: { id: number; code: string; period_number: number; cohort: { academic_program: { name: string } | null } | null };
    schedules: { id: number; day_of_week: number; start_time: string; end_time: string; space: { code: string } | null }[];
    grade_report: { status: string; folio: string | null } | null;
    course_enrollments_count: number;
}

const props = defineProps<{
    sections: Section[];
    days: Days;
    hasProfile: boolean;
    academicPeriodId: number | null;
    periods: Option[];
}>();

const period = ref<string>(props.academicPeriodId ? String(props.academicPeriodId) : '');

const changePeriod = () =>
    router.get(admin.myClasses.index().url, { academic_period_id: period.value || undefined }, { preserveScroll: true });

const schedule = (section: Section): string =>
    section.schedules
        .map((s) => `${props.days[s.day_of_week]?.slice(0, 3)} ${formatTime(s.start_time)}–${formatTime(s.end_time)}${s.space ? ` (${s.space.code})` : ''}`)
        .join(' · ');

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Mis materias', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Mis materias" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Mis materias"
            description="Tus grupos del periodo: lista de alumnos, asistencia, criterios de evaluación, calificaciones y acta."
            section="Académico"
            :icon="BookOpenCheck"
        />

        <div class="max-w-xs">
            <FilterSelect v-model="period" placeholder="Selecciona un periodo" :options="recordOptions(periods)" @change="changePeriod" />
        </div>

        <AdminCard v-if="!hasProfile" title="Sin expediente de docente" :icon="BookOpenCheck">
            <p class="text-sm text-[#525960]">Tu cuenta no está ligada a un expediente de docente. Pide a Control Escolar que la vincule.</p>
        </AdminCard>

        <AdminCard v-else :padding="false">
            <ul v-if="sections.length" class="divide-y divide-[#E3E5E8]">
                <li v-for="section in sections" :key="section.id">
                    <Link :href="admin.courses.show(section.id).url" class="flex items-center gap-4 px-5 py-4 hover:bg-[#F4F5F6] sm:px-6">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#FBEBEB] text-[#B50000]">
                            <BookOpenCheck class="h-5 w-5" />
                        </div>

                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-[#292D32]">{{ section.subject.name }}</p>
                            <p class="text-xs text-[#858B93]">
                                {{ section.subject.code }} · Grupo {{ section.group.code }} · Semestre {{ section.group.period_number }}
                                <template v-if="section.group.cohort?.academic_program"> · {{ section.group.cohort.academic_program.name }}</template>
                            </p>
                            <p v-if="section.schedules.length" class="mt-1 inline-flex items-center gap-1.5 text-xs text-[#525960]">
                                <Clock class="h-3.5 w-3.5" /> {{ schedule(section) }}
                            </p>
                        </div>

                        <div class="hidden items-center gap-1.5 text-sm text-[#525960] sm:flex">
                            <Users class="h-4 w-4 text-[#858B93]" /> {{ section.course_enrollments_count }}
                        </div>

                        <StatusBadge :value="section.grade_report?.status ?? 'captura'" />
                        <ChevronRight class="h-4 w-4 text-[#858B93]" />
                    </Link>
                </li>
            </ul>

            <EmptyState v-else :icon="BookOpenCheck" title="Sin materias" description="No tienes materias asignadas en este periodo." />
        </AdminCard>
    </div>
</template>
