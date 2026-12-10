<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { BookOpenCheck, ChevronRight, Clock, TriangleAlert, Users } from 'lucide-vue-next';
import { ref } from 'vue';

import AdminCard from '@/components/admin/AdminCard.vue';
import AdminLink from '@/components/admin/AdminLink.vue';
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
    evaluation_plan: { status: string; reviewed_at: string | null; approved_at: string | null } | null;
    course_enrollments_count: number;
}

/** Estado de los criterios de la materia, como lo ve el docente. */
const criteria = (section: Section): { text: string; tone: string } => {
    const plan = section.evaluation_plan;

    switch (plan?.status) {
        case 'enviada':
            return { text: 'Criterios en revisión', tone: 'border-[#F1DDB0] bg-[#FDF6E7] text-[#8A5A00]' };
        case 'aprobada':
            return { text: 'Criterios aprobados', tone: 'border-[#BFE3CC] bg-[#E2F3E8] text-[#187744]' };
        case 'correccion_solicitada':
            return { text: 'Error reportado', tone: 'border-[#F1DDB0] bg-[#FDF6E7] text-[#8A5A00]' };
        default:
            // En captura: devueltos o reabiertos si Secretaría ya los revisó.
            return plan?.reviewed_at
                ? { text: 'Criterios por corregir', tone: 'border-[#F3C7C7] bg-[#FBEBEB] text-[#B50000]' }
                : { text: 'Criterios sin enviar', tone: 'border-[#F3C7C7] bg-[#FBEBEB] text-[#B50000]' };
    }
};

const props = defineProps<{
    sections: Section[];
    days: Days;
    hasProfile: boolean;
    academicPeriodId: number | null;
    periods: Option[];
    pendingCriteria: { id: number; name: string; count: number }[];
}>();

const pendingTotal = props.pendingCriteria.reduce((total, period) => total + period.count, 0);

const showPeriod = (id: number) => {
    period.value = String(id);
    changePeriod();
};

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

        <div v-if="hasProfile && pendingTotal" class="rounded-2xl border border-[#F3C7C7] bg-[#FBEBEB] p-4 text-sm text-[#B50000] sm:px-6">
            <p class="inline-flex items-center gap-2 font-semibold">
                <TriangleAlert class="h-4 w-4" />
                {{ pendingTotal === 1 ? 'Tienes 1 materia' : `Tienes ${pendingTotal} materias` }} sin criterios aprobados: no podrás calificar en
                {{ pendingTotal === 1 ? 'ella' : 'ellas' }} hasta que Secretaría Académica los apruebe.
            </p>
            <p class="mt-1 text-[#7A1F1F]">
                Entra a cada materia, captura sus criterios en "Criterios y evaluaciones" y envíalos.
                <template v-for="(item, index) in pendingCriteria" :key="item.id">
                    <button type="button" class="font-semibold underline" @click="showPeriod(item.id)">{{ item.name }}: {{ item.count }}</button><template v-if="index < pendingCriteria.length - 1"> · </template>
                </template>
            </p>
        </div>

        <AdminCard v-if="!hasProfile" title="Sin expediente de docente" :icon="BookOpenCheck">
            <p class="text-sm text-[#525960]">Tu cuenta no está ligada a un expediente de docente. Pide a Control Escolar que la vincule.</p>
        </AdminCard>

        <AdminCard v-else :padding="false">
            <ul v-if="sections.length" class="divide-y divide-[#E3E5E8]">
                <li v-for="section in sections" :key="section.id">
                    <AdminLink :href="admin.courses.show(section.id).url" class="flex items-center gap-4 px-5 py-4 hover:bg-[#F4F5F6] sm:px-6">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#FBEBEB] text-[#B50000]">
                            <BookOpenCheck class="h-5 w-5" />
                        </div>

                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-[#292D32]">{{ section.subject.name }}</p>
                            <p class="text-xs text-[#858B93]">
                                {{ section.subject.code }} · Grupo {{ section.group.code }} · Semestre {{ section.group.period_number }}
                                <template v-if="section.group.cohort?.academic_program"> · {{ section.group.cohort.academic_program.name }}</template>
                            </p>
                            <span class="mt-1 inline-block rounded-full border px-2 py-0.5 text-xs font-semibold md:hidden" :class="criteria(section).tone">
                                {{ criteria(section).text }}
                            </span>
                            <p v-if="section.schedules.length" class="mt-1 inline-flex items-center gap-1.5 text-xs text-[#525960]">
                                <Clock class="h-3.5 w-3.5" /> {{ schedule(section) }}
                            </p>
                        </div>

                        <div class="hidden items-center gap-1.5 text-sm text-[#525960] sm:flex">
                            <Users class="h-4 w-4 text-[#858B93]" /> {{ section.course_enrollments_count }}
                        </div>

                        <span class="hidden rounded-full border px-2.5 py-1 text-xs font-semibold md:inline" :class="criteria(section).tone">
                            {{ criteria(section).text }}
                        </span>
                        <span title="Estado del acta"><StatusBadge :value="section.grade_report?.status ?? 'captura'" /></span>
                        <ChevronRight class="h-4 w-4 text-[#858B93]" />
                    </AdminLink>
                </li>
            </ul>

            <EmptyState v-else :icon="BookOpenCheck" title="Sin materias" description="No tienes materias asignadas en este periodo." />
        </AdminCard>
    </div>
</template>
