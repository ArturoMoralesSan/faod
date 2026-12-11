<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import {
    Banknote,
    BookOpenCheck,
    CalendarCheck,
    CalendarClock,
    CalendarRange,
    ChevronRight,
    FileCheck2,
    ClipboardList,
    Contact,
    GraduationCap,
    LayoutGrid,
    ListChecks,
    MapPin,
    Package,
    PencilLine,
    Receipt,
    Sparkles,
    TriangleAlert,
    UserRoundCheck,
    Users,
    Wrench,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';

import AdminLink from '@/components/admin/AdminLink.vue';
import SeverityBadge from '@/components/admin/SeverityBadge.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { formatDate, formatDateTime, formatMoney, formatTime, fullName, label } from '@/lib/admin';
import admin from '@/routes/admin';
import type { Option, PersonName } from '@/types/admin';

/**
 * Panel de inicio, el mismo para todos los roles: cada bloque aparece según
 * los permisos de quien entra (el servidor manda null o vacío si no aplica).
 */
interface Stat {
    label: string;
    value: number;
    url: string;
    icon: string;
    tone?: string;
    format?: 'money';
}

interface ClassToday {
    id: number;
    start: string;
    end: string;
    subject: string | null;
    group: string | null;
    space: string | null;
    teacher: string | null;
    url: string | null;
}

const props = defineProps<{
    period: { id: number; name: string } | null;
    stats: Stat[];
    classesToday: ClassToday[] | null;
    gradeCapture: { label: string; closes_at: string | null }[];
    todayAppointments: {
        id: number;
        start_time: string;
        status: string;
        reason: string | null;
        patient: { people: PersonName };
        clinic: Option;
        space: { code: string } | null;
    }[] | null;
    todaySessions: {
        id: number;
        start_time: string;
        end_time: string;
        status: string;
        topic: string | null;
        clinic: Option;
        space: { code: string; name: string } | null;
        group: { code: string } | null;
        supervisor: { people: PersonName | null } | null;
    }[] | null;
    openIncidents: { id: number; title: string; severity: string; status: string; occurred_at: string; clinic: Option }[] | null;
    maintenanceDue: { id: number; code: string; name: string; next_maintenance_at: string; clinic: Option }[] | null;
}>();

const icons: Record<string, Component> = {
    Banknote,
    BookOpenCheck,
    CalendarCheck,
    CalendarClock,
    CalendarRange,
    ClipboardList,
    Contact,
    FileCheck2,
    GraduationCap,
    ListChecks,
    Package,
    Receipt,
    TriangleAlert,
    UserRoundCheck,
    Users,
};

/* ------------------------------ Saludo ------------------------------ */

const page = usePage();
const firstName = computed(() => ((page.props.auth.user as { name: string }).name ?? '').split(/\s+/)[0]);
const activeRole = computed(() => (page.props.auth as { activeRole?: { name: string } | null }).activeRole?.name ?? null);

const now = ref(new Date());
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (timer = setInterval(() => (now.value = new Date()), 60_000)));
onUnmounted(() => clearInterval(timer));

const greeting = computed(() => {
    const hour = now.value.getHours();

    return hour < 12 ? 'Buenos días' : hour < 19 ? 'Buenas tardes' : 'Buenas noches';
});

const todayLabel = computed(() => {
    const text = now.value.toLocaleDateString('es-MX', { weekday: 'long', day: 'numeric', month: 'long' });

    return text.charAt(0).toUpperCase() + text.slice(1);
});

/* --------------------------- Indicadores --------------------------- */

/** Lo que pide atención (alertas con algo pendiente) va aparte y primero. */
const pending = computed(() => props.stats.filter((stat) => stat.tone === 'alert' && stat.value > 0));
const summary = computed(() => props.stats.filter((stat) => !(stat.tone === 'alert' && stat.value > 0)));
const statValue = (stat: Stat): string => (stat.format === 'money' ? formatMoney(stat.value) : stat.value.toLocaleString('es-MX'));

/* -------------------------- Clases de hoy -------------------------- */

const palette = ['#2F5DA8', '#187744', '#8A5A00', '#7A3FA0', '#0F7C86', '#B4462B'];
const colorOf = (subject: string | null): string =>
    palette[[...(subject ?? '')].reduce((sum, char) => sum + char.charCodeAt(0), 0) % palette.length];

const minutes = (time: string): number => {
    const [hours, mins] = time.split(':').map(Number);

    return hours * 60 + mins;
};

const classState = (item: ClassToday): 'ahora' | 'despues' | 'termino' => {
    const current = now.value.getHours() * 60 + now.value.getMinutes();

    return current >= minutes(item.end) ? 'termino' : current >= minutes(item.start) ? 'ahora' : 'despues';
};

const nextClass = computed(() => props.classesToday?.find((item) => classState(item) !== 'termino') ?? null);

/* ------------------------------ Listas ------------------------------ */

const today = new Date().toISOString().substring(0, 10);
const overdue = (date: string) => date.substring(0, 10) < today;

const hasClinicLists = computed(() => [props.todayAppointments, props.todaySessions].some((list) => list !== null));
const hasFollowUp = computed(() => [props.openIncidents, props.maintenanceDue].some((list) => list !== null));
const isEmpty = computed(() => !props.stats.length && props.classesToday === null && !hasClinicLists.value && !hasFollowUp.value);
</script>

<template>
    <Head title="Panel" />

    <div class="flex h-full flex-1 flex-col gap-6 overflow-x-auto bg-[#F7F8FA] p-4 sm:p-6 lg:px-8">
        <!-- Saludo -->
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="text-sm font-medium text-[#858B93]">{{ todayLabel }}</p>
                <h1 class="mt-1 font-['Manrope',sans-serif] text-2xl font-bold tracking-tight text-[#292D32] sm:text-3xl">
                    {{ greeting }}, {{ firstName }}
                </h1>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                    <span v-if="activeRole" class="rounded-full bg-[#FBEBEB] px-2.5 py-1 font-semibold text-[#B50000]">{{ label(activeRole) }}</span>
                    <span v-if="period" class="rounded-full border border-[#E3E5E8] bg-white px-2.5 py-1 font-medium text-[#525960]">Periodo {{ period.name }}</span>
                </div>
            </div>

            <!-- Captura de calificaciones abierta -->
            <div v-if="gradeCapture.length" class="flex items-start gap-3 rounded-2xl border border-[#BFE3CD] bg-[#EAF6EF] px-4 py-3 text-sm text-[#187744] lg:max-w-md">
                <PencilLine class="mt-0.5 size-4 shrink-0" />
                <div>
                    <p class="font-semibold">Captura de calificaciones abierta</p>
                    <p class="text-xs">
                        <template v-for="(window, index) in gradeCapture" :key="window.label">
                            {{ index ? ' · ' : '' }}{{ window.label }}<template v-if="window.closes_at"> hasta {{ formatDateTime(window.closes_at) }}</template>
                        </template>
                    </p>
                </div>
            </div>
        </div>

        <!-- Pendientes -->
        <section v-if="pending.length" class="space-y-3">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-[#858B93]">Requiere tu atención</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <AdminLink
                    v-for="stat in pending"
                    :key="stat.label"
                    :href="stat.url"
                    class="group flex items-center gap-4 rounded-2xl border border-[#EEC7C7] bg-white p-4 transition hover:-translate-y-0.5 hover:shadow-md"
                >
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#B50000] text-white">
                        <component :is="icons[stat.icon] ?? LayoutGrid" class="size-5" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-2xl font-bold leading-tight text-[#292D32]">{{ statValue(stat) }}</span>
                        <span class="block text-xs font-medium text-[#737982]">{{ stat.label }}</span>
                    </span>
                    <ChevronRight class="size-4 text-[#B8BEC6] transition group-hover:translate-x-0.5 group-hover:text-[#B50000]" />
                </AdminLink>
            </div>
        </section>

        <div class="grid gap-6" :class="classesToday !== null ? 'xl:grid-cols-[minmax(0,1fr)_380px]' : ''">
            <div class="flex min-w-0 flex-col gap-6">
                <!-- Resumen -->
                <section v-if="summary.length" class="space-y-3">
                    <h2 class="text-sm font-semibold uppercase tracking-wider text-[#858B93]">Resumen</h2>
                    <div class="grid grid-cols-2 gap-3 md:grid-cols-3" :class="classesToday === null ? 'xl:grid-cols-5' : ''">
                        <AdminLink
                            v-for="stat in summary"
                            :key="stat.label"
                            :href="stat.url"
                            class="group rounded-2xl border border-[#E3E5E8] bg-white p-4 transition hover:-translate-y-0.5 hover:border-[#D5D8DC] hover:shadow-md"
                        >
                            <div class="flex items-center justify-between">
                                <span class="flex size-9 items-center justify-center rounded-xl bg-[#F4F5F6] text-[#525960] transition group-hover:bg-[#FBEBEB] group-hover:text-[#B50000]">
                                    <component :is="icons[stat.icon] ?? LayoutGrid" class="size-[18px]" />
                                </span>
                                <ChevronRight class="size-4 text-transparent transition group-hover:text-[#B50000]" />
                            </div>
                            <p class="mt-3 text-2xl font-bold text-[#292D32]">{{ statValue(stat) }}</p>
                            <p class="text-xs font-medium text-[#737982]">{{ stat.label }}</p>
                        </AdminLink>
                    </div>
                </section>

                <!-- Clínica de hoy -->
                <section v-if="hasClinicLists" class="grid gap-4 lg:grid-cols-2">
                    <article v-if="todayAppointments !== null" class="rounded-2xl border border-[#E3E5E8] bg-white">
                        <div class="flex items-center justify-between border-b border-[#E3E5E8] px-5 py-3.5">
                            <h3 class="flex items-center gap-2 text-sm font-bold text-[#292D32]"><CalendarRange class="size-4 text-[#B50000]" /> Citas de hoy</h3>
                            <AdminLink hide-when-denied :href="admin.appointments.index().url" class="text-xs font-semibold text-[#B50000] hover:underline">Ver agenda</AdminLink>
                        </div>
                        <ul v-if="todayAppointments.length" class="divide-y divide-[#F1F2F4] px-2 py-1">
                            <li v-for="a in todayAppointments" :key="a.id">
                                <AdminLink :href="admin.appointments.index().url" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-[#F7F8FA]">
                                    <span class="w-12 shrink-0 text-sm font-bold text-[#292D32]">{{ formatTime(a.start_time) }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-[#292D32]">{{ fullName(a.patient.people) }}</span>
                                        <span class="block truncate text-xs text-[#858B93]">{{ [a.clinic.name, a.space?.code, a.reason].filter(Boolean).join(' · ') }}</span>
                                    </span>
                                    <StatusBadge :value="a.status" />
                                </AdminLink>
                            </li>
                        </ul>
                        <p v-else class="px-5 py-6 text-center text-sm text-[#858B93]">No hay citas para hoy.</p>
                    </article>

                    <article v-if="todaySessions !== null" class="rounded-2xl border border-[#E3E5E8] bg-white">
                        <div class="flex items-center border-b border-[#E3E5E8] px-5 py-3.5">
                            <h3 class="flex items-center gap-2 text-sm font-bold text-[#292D32]"><CalendarCheck class="size-4 text-[#B50000]" /> Sesiones clínicas de hoy</h3>
                        </div>
                        <ul v-if="todaySessions.length" class="divide-y divide-[#F1F2F4] px-2 py-1">
                            <li v-for="session in todaySessions" :key="session.id">
                                <AdminLink :href="admin.clinicalSessions.show(session.id).url" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-[#F7F8FA]">
                                    <span class="w-12 shrink-0 text-sm font-bold text-[#292D32]">{{ formatTime(session.start_time) }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-[#292D32]">{{ session.clinic.name }}</span>
                                        <span class="block truncate text-xs text-[#858B93]">
                                            {{ [session.space?.name, session.group ? `Grupo ${session.group.code}` : null, session.supervisor ? fullName(session.supervisor.people) : null, session.topic].filter(Boolean).join(' · ') }}
                                        </span>
                                    </span>
                                    <StatusBadge :value="session.status" />
                                </AdminLink>
                            </li>
                        </ul>
                        <p v-else class="px-5 py-6 text-center text-sm text-[#858B93]">No hay sesiones programadas para hoy.</p>
                    </article>
                </section>

                <!-- Seguimiento de clínicas -->
                <section v-if="hasFollowUp" class="grid gap-4 lg:grid-cols-2">
                    <article v-if="openIncidents !== null" class="rounded-2xl border border-[#E3E5E8] bg-white">
                        <div class="flex items-center border-b border-[#E3E5E8] px-5 py-3.5">
                            <h3 class="flex items-center gap-2 text-sm font-bold text-[#292D32]"><TriangleAlert class="size-4 text-[#B50000]" /> Incidencias abiertas</h3>
                        </div>
                        <ul v-if="openIncidents.length" class="divide-y divide-[#F1F2F4] px-2 py-1">
                            <li v-for="incident in openIncidents" :key="incident.id">
                                <AdminLink :href="admin.clinicIncidents.show(incident.id).url" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-[#F7F8FA]">
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-[#292D32]">{{ incident.title }}</span>
                                        <span class="block text-xs text-[#858B93]">{{ incident.clinic.name }} · {{ formatDateTime(incident.occurred_at) }}</span>
                                    </span>
                                    <SeverityBadge :value="incident.severity" />
                                </AdminLink>
                            </li>
                        </ul>
                        <p v-else class="px-5 py-6 text-center text-sm text-[#858B93]">Sin incidencias pendientes.</p>
                    </article>

                    <article v-if="maintenanceDue !== null" class="rounded-2xl border border-[#E3E5E8] bg-white">
                        <div class="flex items-center border-b border-[#E3E5E8] px-5 py-3.5">
                            <h3 class="flex items-center gap-2 text-sm font-bold text-[#292D32]"><Wrench class="size-4 text-[#B50000]" /> Mantenimiento próximo o vencido</h3>
                        </div>
                        <ul v-if="maintenanceDue.length" class="divide-y divide-[#F1F2F4] px-2 py-1">
                            <li v-for="item in maintenanceDue" :key="item.id">
                                <AdminLink :href="admin.clinics.show(item.clinic.id).url" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-[#F7F8FA]">
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-[#292D32]">{{ item.name }}</span>
                                        <span class="block text-xs text-[#858B93]">{{ item.code }} · {{ item.clinic.name }}</span>
                                    </span>
                                    <span :class="['whitespace-nowrap text-xs font-semibold', overdue(item.next_maintenance_at) ? 'text-[#B50000]' : 'text-[#8A5A00]']">
                                        {{ overdue(item.next_maintenance_at) ? 'Vencido' : 'Vence' }} {{ formatDate(item.next_maintenance_at) }}
                                    </span>
                                </AdminLink>
                            </li>
                        </ul>
                        <p v-else class="px-5 py-6 text-center text-sm text-[#858B93]">Ningún equipo requiere mantenimiento pronto.</p>
                    </article>
                </section>
            </div>

            <!-- Mis clases de hoy (docente o alumno) -->
            <aside v-if="classesToday !== null" class="h-fit rounded-2xl border border-[#E3E5E8] bg-white xl:sticky xl:top-6">
                <div class="border-b border-[#E3E5E8] px-5 py-4">
                    <h2 class="flex items-center gap-2 text-sm font-bold text-[#292D32]"><CalendarClock class="size-4 text-[#B50000]" /> Mis clases de hoy</h2>
                    <p class="mt-0.5 text-xs text-[#858B93]">
                        <template v-if="!classesToday.length">Hoy no tienes clases.</template>
                        <template v-else-if="nextClass">{{ classState(nextClass) === 'ahora' ? 'En curso' : 'Sigue' }}: {{ nextClass.subject }} a las {{ nextClass.start }}</template>
                        <template v-else>Terminaste tus clases de hoy.</template>
                    </p>
                </div>

                <ol v-if="classesToday.length" class="flex flex-col gap-2 p-3">
                    <li v-for="item in classesToday" :key="item.id">
                        <component
                            :is="item.url ? AdminLink : 'div'"
                            v-bind="item.url ? { href: item.url } : {}"
                            class="flex gap-3 rounded-xl border-l-4 px-3 py-2.5 transition"
                            :class="[
                                classState(item) === 'ahora' ? 'bg-[#F7F8FA] shadow-sm' : '',
                                classState(item) === 'termino' ? 'opacity-50' : '',
                                item.url ? 'hover:bg-[#F7F8FA]' : '',
                            ]"
                            :style="{ borderLeftColor: colorOf(item.subject) }"
                        >
                            <span class="w-12 shrink-0 text-xs leading-5 text-[#525960]">
                                <span class="block font-bold text-[#292D32]">{{ item.start }}</span>{{ item.end }}
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-2">
                                    <span class="truncate text-sm font-semibold text-[#292D32]">{{ item.subject }}</span>
                                    <span v-if="classState(item) === 'ahora'" class="shrink-0 rounded-full bg-[#B50000] px-2 py-0.5 text-[10px] font-bold uppercase text-white">Ahora</span>
                                </span>
                                <span class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-[#858B93]">
                                    <span v-if="item.group">Grupo {{ item.group }}</span>
                                    <span v-if="item.space" class="inline-flex items-center gap-0.5"><MapPin class="size-3" />{{ item.space }}</span>
                                    <span v-if="item.teacher">{{ item.teacher }}</span>
                                </span>
                            </span>
                        </component>
                    </li>
                </ol>

                <div v-else class="flex flex-col items-center gap-2 px-5 py-8 text-center text-sm text-[#858B93]">
                    <Sparkles class="size-6 text-[#D5D8DC]" />
                    Día libre de clases.
                </div>
            </aside>
        </div>

        <div v-if="isEmpty" class="rounded-2xl border border-dashed border-[#D5D8DC] bg-white px-6 py-12 text-center">
            <Sparkles class="mx-auto size-8 text-[#D5D8DC]" />
            <p class="mt-3 font-semibold text-[#292D32]">Todo en orden</p>
            <p class="text-sm text-[#858B93]">Usa el menú de la izquierda para ir a tus módulos.</p>
        </div>
    </div>
</template>
