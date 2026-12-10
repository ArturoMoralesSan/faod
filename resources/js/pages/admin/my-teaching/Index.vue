<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { BookOpenCheck, CalendarClock, CalendarRange, Clock, Stethoscope, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AdminCard from '@/components/admin/AdminCard.vue';
import AdminLink from '@/components/admin/AdminLink.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FilterSelect from '@/components/admin/FilterSelect.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import PrintLink from '@/components/admin/PrintLink.vue';
import WeeklySchedule from '@/components/admin/WeeklySchedule.vue';
import { recordOptions } from '@/lib/admin';
import admin from '@/routes/admin';
import type { Days, Option, ScheduleBlock } from '@/types/admin';

interface Section {
    id: number;
    subject: { id: number; code: string; name: string; theory_hours: number | null; practice_hours: number | null } | null;
    group: string | null;
    semester: number | null;
    program: string | null;
    students: number;
    weekly_hours: number;
    schedules: { id: number; day_of_week: number; start_time: string; end_time: string; hours: number; space: string | null }[];
}

const props = defineProps<{
    hasProfile: boolean;
    period: { id: number; name: string } | null;
    periods: Option[];
    summary: {
        weekly_hours: number;
        subjects: number;
        sections: number;
        groups: number;
        students: number;
        days: number;
        clinical_sessions: number;
        clinical_hours: number;
    } | null;
    sections: Section[];
    byDay: { day_of_week: number; hours: number; classes: number; from: string; to: string }[];
    availability: { id: number; day_of_week: number; start_time: string; end_time: string }[];
    days: Days;
}>();

const periodId = ref<string>(props.period ? String(props.period.id) : '');
const changePeriod = () => router.get(admin.myTeachingLoad.index().url, { academic_period_id: periodId.value || undefined }, { preserveScroll: true });

/** 7.5 → "7.5 h"; 8 → "8 h". */
const h = (hours: number): string => `${Number(hours.toFixed(2)).toLocaleString('es-MX')} h`;

const blocks = computed<ScheduleBlock[]>(() =>
    props.sections.flatMap((section) =>
        section.schedules.map((schedule) => ({
            id: schedule.id,
            day_of_week: schedule.day_of_week,
            start_time: schedule.start_time,
            end_time: schedule.end_time,
            title: section.subject?.name ?? 'Materia',
            subtitle: `Grupo ${section.group}`,
            meta: schedule.space ?? undefined,
            colorKey: section.subject?.id,
        })),
    ),
);

const maxDayHours = computed(() => Math.max(1, ...props.byDay.map((day) => day.hours)));

const schedulePdf = computed(() => admin.myRecord.schedulePdf({ query: { academic_period_id: props.period?.id } }).url);

const stats = computed(() =>
    props.summary
        ? [
              { label: 'Horas de clase por semana', value: h(props.summary.weekly_hours), hint: '', icon: Clock },
              {
                  label: 'Materias',
                  value: `${props.summary.sections}`,
                  hint: `${props.summary.subjects} distintas · ${props.summary.groups} ${props.summary.groups === 1 ? 'grupo' : 'grupos'}`,
                  icon: BookOpenCheck,
              },
              { label: 'Alumnos', value: props.summary.students.toLocaleString('es-MX'), hint: '', icon: Users },
              { label: 'Días con clase', value: `${props.summary.days}`, hint: '', icon: CalendarRange },
              {
                  label: 'Supervisión clínica',
                  value: h(props.summary.clinical_hours),
                  hint: `${props.summary.clinical_sessions} sesiones en el periodo`,
                  icon: Stethoscope,
              },
          ]
        : [],
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Mi horario y carga', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Mi horario y carga" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Mi horario y carga"
            description="Tus clases de la semana y tu carga horaria del periodo: horas por día y por materia, grupos, alumnos y supervisión clínica."
            section="Académico"
            :icon="CalendarClock"
        />

        <div class="max-w-xs">
            <FilterSelect v-model="periodId" placeholder="Selecciona un periodo" :options="recordOptions(periods)" @change="changePeriod" />
        </div>

        <AdminCard v-if="!hasProfile" title="Sin expediente de docente" :icon="CalendarClock">
            <p class="text-sm text-[#525960]">Tu cuenta no está ligada a un expediente de docente. Pide a Control Escolar que la vincule.</p>
        </AdminCard>

        <template v-else-if="summary">
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                <div v-for="stat in stats" :key="stat.label" class="rounded-2xl border border-[#E3E5E8] bg-white px-5 py-4">
                    <p class="inline-flex items-center gap-1.5 text-xs text-[#858B93]"><component :is="stat.icon" class="h-3.5 w-3.5" /> {{ stat.label }}</p>
                    <p class="mt-1 text-2xl font-semibold text-[#292D32]">{{ stat.value }}</p>
                    <p v-if="stat.hint" class="text-xs text-[#858B93]">{{ stat.hint }}</p>
                </div>
            </div>

            <AdminCard :title="`Horario de la semana · ${period?.name ?? ''}`" :icon="CalendarClock">
                <WeeklySchedule v-if="blocks.length" :blocks="blocks" :days="days" />
                <EmptyState v-else :icon="CalendarClock" title="Sin clases" description="No tienes clases programadas en este periodo." />

                <template v-if="blocks.length" #footer>
                    <PrintLink :href="schedulePdf" label="Imprimir mi horario" />
                </template>
            </AdminCard>

            <div class="grid gap-5 xl:grid-cols-3">
                <AdminCard
                    class="xl:col-span-2"
                    title="Carga por materia"
                    description="Horas de clase programadas por semana en cada grupo."
                    :icon="BookOpenCheck"
                    :padding="false"
                >
                    <div v-if="sections.length" class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-[#F7F8FA] text-xs font-semibold uppercase tracking-wide text-[#383D43]">
                                <tr>
                                    <th class="px-5 py-3 sm:px-6">Materia</th>
                                    <th class="px-3 py-3">Grupo</th>
                                    <th class="px-3 py-3">Días y horas</th>
                                    <th class="px-3 py-3 text-right">Alumnos</th>
                                    <th class="px-5 py-3 text-right sm:px-6">Horas / semana</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E3E5E8]">
                                <tr v-for="section in sections" :key="section.id">
                                    <td class="px-5 py-3 sm:px-6">
                                        <AdminLink :href="admin.courses.show(section.id).url" class="font-semibold text-[#292D32] hover:underline">
                                            {{ section.subject?.name }}
                                        </AdminLink>
                                        <p class="text-xs text-[#858B93]">
                                            {{ section.subject?.code
                                            }}<template v-if="section.subject?.theory_hours || section.subject?.practice_hours">
                                                · Plan: {{ section.subject?.theory_hours ?? 0 }} h teoría, {{ section.subject?.practice_hours ?? 0 }} h práctica</template
                                            >
                                        </p>
                                    </td>
                                    <td class="px-3 py-3">
                                        <p class="text-[#292D32]">{{ section.group }}</p>
                                        <p class="text-xs text-[#858B93]">
                                            Semestre {{ section.semester }}<template v-if="section.program"> · {{ section.program }}</template>
                                        </p>
                                    </td>
                                    <td class="px-3 py-3 text-xs text-[#525960]">
                                        <p v-for="schedule in section.schedules" :key="schedule.id">
                                            {{ days[schedule.day_of_week] }} {{ schedule.start_time }}–{{ schedule.end_time
                                            }}<template v-if="schedule.space"> · {{ schedule.space }}</template>
                                        </p>
                                        <p v-if="!section.schedules.length" class="italic text-[#858B93]">Sin horario asignado</p>
                                    </td>
                                    <td class="px-3 py-3 text-right text-[#525960]">{{ section.students }}</td>
                                    <td class="px-5 py-3 text-right font-semibold text-[#292D32] sm:px-6">{{ h(section.weekly_hours) }}</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="border-t border-[#E3E5E8] bg-[#F7F8FA]">
                                    <td class="px-5 py-3 font-semibold text-[#292D32] sm:px-6" colspan="3">Total</td>
                                    <td class="px-3 py-3 text-right text-[#525960]" title="Alumnos distintos">{{ summary.students }}</td>
                                    <td class="px-5 py-3 text-right font-bold text-[#B50000] sm:px-6">{{ h(summary.weekly_hours) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <EmptyState v-else :icon="BookOpenCheck" title="Sin materias" description="No tienes materias asignadas en este periodo." />
                </AdminCard>

                <div class="flex flex-col gap-5">
                    <AdminCard title="Horas por día" :icon="CalendarRange">
                        <ul v-if="byDay.length" class="flex flex-col gap-3">
                            <li v-for="day in byDay" :key="day.day_of_week">
                                <div class="flex items-baseline justify-between gap-2 text-sm">
                                    <span class="font-semibold text-[#292D32]">{{ days[day.day_of_week] }}</span>
                                    <span class="text-[#525960]">{{ h(day.hours) }} · {{ day.from }}–{{ day.to }}</span>
                                </div>
                                <div class="mt-1 h-2 rounded-full bg-[#F1F2F4]">
                                    <div class="h-2 rounded-full bg-[#B50000]" :style="{ width: `${(day.hours / maxDayHours) * 100}%` }" />
                                </div>
                                <p class="mt-0.5 text-xs text-[#858B93]">{{ day.classes }} {{ day.classes === 1 ? 'clase' : 'clases' }}</p>
                            </li>
                        </ul>
                        <p v-else class="text-sm italic text-[#858B93]">Sin clases en la semana.</p>
                    </AdminCard>

                    <AdminCard title="Mis horarios disponibles" description="Restricciones aprobadas por Secretaría Académica para este periodo." :icon="Clock">
                        <ul v-if="availability.length" class="flex flex-col gap-1 text-sm text-[#292D32]">
                            <li v-for="block in availability" :key="block.id">{{ days[block.day_of_week] }} {{ block.start_time }}–{{ block.end_time }}</li>
                        </ul>
                        <p v-else class="text-sm text-[#525960]">Sin restricciones aprobadas: se te puede programar en cualquier horario.</p>

                        <template #footer>
                            <AdminLink
                                hide-when-denied
                                :href="admin.myRestrictions.index({ query: { academic_period_id: period?.id } }).url"
                                class="text-sm font-semibold text-[#B50000] hover:underline"
                            >
                                Mis restricciones de horario
                            </AdminLink>
                        </template>
                    </AdminCard>
                </div>
            </div>
        </template>

        <EmptyState v-else :icon="CalendarClock" title="Sin periodo" description="Elige un periodo para ver tu horario." />
    </div>
</template>
