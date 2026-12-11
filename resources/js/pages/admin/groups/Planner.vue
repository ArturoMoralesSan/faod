<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    BookOpen,
    CalendarClock,
    CheckCircle2,
    Clock,
    Trash2,
    UserRound,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

import AdminCard from '@/components/admin/AdminCard.vue';
import AdminLink from '@/components/admin/AdminLink.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { confirmDelete, formatTime, fullName, label } from '@/lib/admin';
import admin from '@/routes/admin';
import type { Days, PersonName } from '@/types/admin';

/* --------------------------------- Tipos --------------------------------- */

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
    subject: {
        id: number;
        code: string;
        name: string;
        theory_hours: number | null;
        practice_hours: number | null;
        knowledge_areas: { id: number; name: string }[];
    };
    teacher: { id: number; people: PersonName | null } | null;
    schedules: Schedule[];
}

/** Bloque ocupado en la agenda de un docente o aula (de cualquier grupo del periodo). */
interface BusySlot {
    id: number;
    day_of_week: number;
    start_time: string;
    end_time: string;
    label: string;
    group_id: number;
}

interface Range {
    day_of_week: number;
    start_time: string;
    end_time: string;
}

interface Teacher {
    id: number;
    people: PersonName | null;
    /** null: sin restricciones aprobadas (puede a cualquier hora). */
    availability: Range[] | null;
    busy: BusySlot[];
    knowledge_area_ids: number[];
}

interface SpaceOption {
    id: number;
    code: string;
    name: string;
    type: string;
    busy: BusySlot[];
}

const props = defineProps<{
    group: {
        id: number;
        code: string;
        period_number: number;
        cohort: {
            id: number;
            name: string;
            academic_program: { id: number; name: string; code: string };
        };
        academic_period: { id: number; name: string };
        study_plan: { id: number; name: string; version: string } | null;
        class_sections: Section[];
    };
    days: Days;
    /** Semanas del periodo, para pasar las horas del plan a horas por semana. */
    weeks: number;
    teachers: Teacher[];
    spaces: SpaceOption[];
}>();

/* -------------------------------- Tiempo --------------------------------- */

const SLOT = 30; // minutos por renglón
const ROW_PX = 24; // alto de cada renglón

const toMin = (time: string): number => {
    const [h, m] = time.split(':').map(Number);

    return h * 60 + m;
};

const toTime = (minutes: number): string =>
    `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

const overlaps = (
    a: { start_time: string; end_time: string },
    start: number,
    end: number,
): boolean => toMin(a.start_time) < end && toMin(a.end_time) > start;

const hoursLabel = (minutes: number): string => {
    const h = minutes / 60;

    return `${Number.isInteger(h) ? h : h.toFixed(1)} h`;
};

/* ------------------------------- Selección ------------------------------- */

const teachersById = computed(
    () => new Map(props.teachers.map((t) => [t.id, t])),
);

const sectionMinutes = (section: Section): number =>
    section.schedules.reduce(
        (total, s) => total + toMin(s.end_time) - toMin(s.start_time),
        0,
    );

/**
 * Horas por semana según el plan: las del semestre (teoría + práctica) entre
 * las semanas del periodo, redondeadas a media hora. 0 si no tiene horas.
 */
const planMinutes = (section: Section): number => {
    const total =
        ((section.subject.theory_hours ?? 0) +
            (section.subject.practice_hours ?? 0)) *
        60;

    return Math.round(total / props.weeks / SLOT) * SLOT;
};

const pendingFirst = props.group.class_sections.find(
    (s) => planMinutes(s) > sectionMinutes(s),
);
const selectedId = ref<number | null>(
    pendingFirst?.id ?? props.group.class_sections[0]?.id ?? null,
);

const selected = computed(
    () =>
        props.group.class_sections.find((s) => s.id === selectedId.value) ??
        null,
);
const selectedTeacher = computed(() =>
    selected.value?.teacher_profile_id
        ? (teachersById.value.get(selected.value.teacher_profile_id) ?? null)
        : null,
);

/* ---------------------------- Bloques del grupo ---------------------------- */

const PALETTE = [
    'border-[#EEC7C7] bg-[#FBEBEB] text-[#910000]',
    'border-[#BFE3CC] bg-[#E2F3E8] text-[#145F37]',
    'border-[#C7D7EE] bg-[#EAF1FB] text-[#1F4F8F]',
    'border-[#F1DDB0] bg-[#FDF6E7] text-[#7A4F00]',
    'border-[#D9CCEB] bg-[#F3EEFA] text-[#523089]',
    'border-[#C3E4E6] bg-[#E8F6F7] text-[#145E63]',
];
const DOTS = [
    'bg-[#B50000]',
    'bg-[#1E7A47]',
    'bg-[#2F67B2]',
    'bg-[#A86F00]',
    'bg-[#6A44A8]',
    'bg-[#1D7A80]',
];

const colorIndex = (section: Section): number =>
    section.subject_id % PALETTE.length;

const groupBlocks = computed(() =>
    props.group.class_sections.flatMap((section) =>
        section.schedules.map((schedule) => ({ schedule, section })),
    ),
);

/** Problemas de un bloque contra el grupo, la agenda del docente y su disponibilidad. */
const issuesFor = (
    sectionId: number | null,
    day: number,
    start: number,
    end: number,
    ignoreId: number | null = null,
): string[] => {
    const section = props.group.class_sections.find((s) => s.id === sectionId);
    const issues: string[] = [];

    if (!section || end <= start) {
        return issues;
    }

    for (const { schedule, section: other } of groupBlocks.value) {
        if (
            schedule.id !== ignoreId &&
            schedule.day_of_week === day &&
            overlaps(schedule, start, end)
        ) {
            issues.push(
                `El grupo ya tiene ${other.subject.name} (${formatTime(schedule.start_time)}–${formatTime(schedule.end_time)}).`,
            );
        }
    }

    const teacher = section.teacher_profile_id
        ? teachersById.value.get(section.teacher_profile_id)
        : null;

    if (teacher) {
        for (const busy of teacher.busy) {
            if (
                busy.id !== ignoreId &&
                busy.group_id !== props.group.id &&
                busy.day_of_week === day &&
                overlaps(busy, start, end)
            ) {
                issues.push(
                    `El docente da ${busy.label} (${busy.start_time}–${busy.end_time}).`,
                );
            }
        }

        if (
            teacher.availability &&
            !teacher.availability.some(
                (b) =>
                    b.day_of_week === day &&
                    toMin(b.start_time) <= start &&
                    toMin(b.end_time) >= end,
            )
        ) {
            issues.push(
                'Queda fuera de la disponibilidad aprobada del docente.',
            );
        }
    }

    return issues;
};

/* ------------------------------ Cuadrícula ------------------------------- */

const showSaturday = ref(false);

const visibleDays = computed(() => {
    const usesSaturday =
        showSaturday.value ||
        groupBlocks.value.some(({ schedule }) => schedule.day_of_week === 6) ||
        !!selectedTeacher.value?.availability?.some((b) => b.day_of_week === 6);

    return Object.entries(props.days)
        .map(([day, name]) => ({ day: Number(day), name }))
        .filter(({ day }) => day <= 5 || (day === 6 && usesSaturday));
});

/** Rango de horas visible: 07:00–15:00 como mínimo, ampliado a lo que haya. */
const range = computed(() => {
    const times: string[] = groupBlocks.value.flatMap(({ schedule }) => [
        schedule.start_time,
        schedule.end_time,
    ]);

    if (selectedTeacher.value) {
        selectedTeacher.value.availability?.forEach((b) =>
            times.push(b.start_time, b.end_time),
        );
        selectedTeacher.value.busy.forEach((b) =>
            times.push(b.start_time, b.end_time),
        );
    }

    const minutes = times.map((t) => toMin(t));
    const start = Math.min(7 * 60, ...minutes);
    const end = Math.max(15 * 60, ...minutes);

    return {
        start: Math.floor(start / 60) * 60,
        end: Math.min(24 * 60, Math.ceil(end / 60) * 60),
    };
});

const rows = computed(() => (range.value.end - range.value.start) / SLOT);
const hourMarks = computed(() => {
    const marks: number[] = [];

    for (let m = range.value.start; m < range.value.end; m += 60) {
        marks.push(m);
    }

    return marks;
});

const top = (time: string | number): number =>
    (((typeof time === 'number' ? time : toMin(time)) - range.value.start) /
        SLOT) *
    ROW_PX;
const height = (start: string | number, end: string | number): number =>
    top(end) - top(start);

/** Tramos del día en los que el docente seleccionado no está disponible. */
const unavailable = (day: number): { start: number; end: number }[] => {
    const availability = selectedTeacher.value?.availability;

    if (!availability) {
        return [];
    }

    const blocks = availability
        .filter((b) => b.day_of_week === day)
        .map((b) => ({ start: toMin(b.start_time), end: toMin(b.end_time) }))
        .sort((a, b) => a.start - b.start);

    const result: { start: number; end: number }[] = [];
    let cursor = range.value.start;

    for (const block of blocks) {
        if (block.start > cursor) {
            result.push({
                start: cursor,
                end: Math.min(block.start, range.value.end),
            });
        }

        cursor = Math.max(cursor, block.end);
    }

    if (cursor < range.value.end) {
        result.push({ start: cursor, end: range.value.end });
    }

    return result;
};

/** Clases del docente seleccionado en otros grupos. */
const teacherBusy = (day: number): BusySlot[] =>
    selectedTeacher.value?.busy.filter(
        (b) => b.day_of_week === day && b.group_id !== props.group.id,
    ) ?? [];

/** Huecos entre clases del grupo en un día. */
const gapsOf = (day: number): { start: number; end: number }[] => {
    const blocks = groupBlocks.value
        .filter(({ schedule }) => schedule.day_of_week === day)
        .map(({ schedule }) => ({
            start: toMin(schedule.start_time),
            end: toMin(schedule.end_time),
        }))
        .sort((a, b) => a.start - b.start);

    const gaps: { start: number; end: number }[] = [];
    let lastEnd: number | null = null;

    for (const block of blocks) {
        if (lastEnd !== null && block.start > lastEnd) {
            gaps.push({ start: lastEnd, end: block.start });
        }

        lastEnd = Math.max(lastEnd ?? 0, block.end);
    }

    return gaps;
};

/* -------------------------- Arrastrar para crear -------------------------- */

const drag = ref<{ day: number; from: number; to: number } | null>(null);

const slotAt = (event: PointerEvent): number => {
    const rect = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const index = Math.floor((event.clientY - rect.top) / ROW_PX);

    return Math.max(0, Math.min(rows.value - 1, index));
};

const onPointerDown = (event: PointerEvent, day: number): void => {
    if (!selected.value || event.button !== 0) {
        return;
    }

    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
    const slot = slotAt(event);
    drag.value = { day, from: slot, to: slot };
};

const onPointerMove = (event: PointerEvent, day: number): void => {
    if (drag.value && drag.value.day === day) {
        drag.value.to = slotAt(event);
    }
};

const dragRange = computed(() => {
    if (!drag.value) {
        return null;
    }

    const first = Math.min(drag.value.from, drag.value.to);
    const last = Math.max(drag.value.from, drag.value.to);
    // Un clic sin arrastrar propone una hora.
    const slots = first === last ? 2 : last - first + 1;
    const start = range.value.start + first * SLOT;

    return {
        day: drag.value.day,
        start,
        end: Math.min(range.value.end, start + slots * SLOT),
    };
});

const dragIssues = computed(() =>
    dragRange.value
        ? issuesFor(
              selectedId.value,
              dragRange.value.day,
              dragRange.value.start,
              dragRange.value.end,
          )
        : [],
);

const onPointerUp = (): void => {
    if (!dragRange.value) {
        return;
    }

    const { day, start, end } = dragRange.value;
    drag.value = null;
    openSchedule(null, { day, start: toTime(start), end: toTime(end) });
};

/* ------------------------------- Diálogo -------------------------------- */

const dialog = ref(false);
const editing = ref<Schedule | null>(null);
const form = useForm({
    class_section_id: null as number | null,
    space_id: null as number | null,
    day_of_week: 1 as number | null,
    start_time: '08:00',
    end_time: '09:00',
});

const openSchedule = (
    schedule: Schedule | null,
    slot: { day: number; start: string; end: string } | null = null,
): void => {
    editing.value = schedule;
    form.clearErrors();
    form.class_section_id = schedule?.class_section_id ?? selectedId.value;
    // Al crear, se propone la misma aula que ya usa la materia.
    form.space_id =
        schedule?.space_id ??
        selected.value?.schedules.find((s) => s.space_id)?.space_id ??
        null;
    form.day_of_week = schedule?.day_of_week ?? slot?.day ?? 1;
    form.start_time = schedule
        ? formatTime(schedule.start_time)
        : (slot?.start ?? '08:00');
    form.end_time = schedule
        ? formatTime(schedule.end_time)
        : (slot?.end ?? '09:00');
    dialog.value = true;
};

const formIssues = computed(() => {
    if (
        !form.day_of_week ||
        !/^\d{2}:\d{2}$/.test(form.start_time) ||
        !/^\d{2}:\d{2}$/.test(form.end_time)
    ) {
        return [];
    }

    return issuesFor(
        form.class_section_id,
        form.day_of_week,
        toMin(form.start_time),
        toMin(form.end_time),
        editing.value?.id ?? null,
    );
});

/** Aulas libres primero; las ocupadas en ese horario se marcan. */
const spaceOptions = computed(() => {
    const day = form.day_of_week;
    const valid =
        /^\d{2}:\d{2}$/.test(form.start_time) &&
        /^\d{2}:\d{2}$/.test(form.end_time);
    const start = valid ? toMin(form.start_time) : 0;
    const end = valid ? toMin(form.end_time) : 0;

    return props.spaces
        .map((space) => {
            const taken = valid
                ? space.busy.find(
                      (b) =>
                          b.id !== editing.value?.id &&
                          b.day_of_week === day &&
                          overlaps(b, start, end),
                  )
                : undefined;

            return {
                value: space.id,
                label: `${space.code} · ${space.name} (${label(space.type)})${taken ? ` — ocupada: ${taken.label}` : ''}`,
                taken: !!taken,
            };
        })
        .sort((a, b) => Number(a.taken) - Number(b.taken));
});

const sectionOptions = computed(() =>
    props.group.class_sections.map((section) => ({
        value: section.id,
        label: section.subject.name,
    })),
);

const dayOptions = computed(() =>
    Object.entries(props.days).map(([value, name]) => ({
        value: Number(value),
        label: name,
    })),
);

const submit = (): void => {
    const options = {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (dialog.value = false),
    };

    if (editing.value) {
        form.put(admin.classSchedules.update(editing.value.id).url, options);
    } else {
        form.post(admin.classSchedules.store().url, options);
    }
};

const destroy = (): void => {
    if (!editing.value) {
        return;
    }

    const schedule = editing.value;
    dialog.value = false;

    confirmDelete(
        '¿Eliminar horario?',
        `Se eliminará el bloque de ${props.days[schedule.day_of_week]} ${formatTime(schedule.start_time)}–${formatTime(schedule.end_time)}.`,
        admin.classSchedules.destroy(schedule.id).url,
        { preserveState: true },
    );
};

const onBlockClick = (schedule: Schedule): void => {
    selectedId.value = schedule.class_section_id;
    openSchedule(schedule);
};

/* ---------------------------- Asignar docente ---------------------------- */

const teacherError = ref('');

/**
 * ¿Puede el docente dar la materia? null si la asignatura no tiene áreas de
 * conocimiento registradas (no se puede saber).
 */
const canTeach = (teacher: Teacher, section: Section): boolean | null =>
    section.subject.knowledge_areas.length
        ? section.subject.knowledge_areas.some((area) =>
              teacher.knowledge_area_ids.includes(area.id),
          )
        : null;

/** Horas libres de la semana: su disponibilidad (o 7–21 h de lunes a viernes) menos sus clases. */
const freeMinutes = (teacher: Teacher): number => {
    const available = teacher.availability
        ? teacher.availability.reduce(
              (total, b) => total + toMin(b.end_time) - toMin(b.start_time),
              0,
          )
        : 5 * 14 * 60;
    const load = teacher.busy.reduce(
        (total, b) => total + toMin(b.end_time) - toMin(b.start_time),
        0,
    );

    return Math.max(0, available - load);
};

/** Docentes con si pueden dar la materia y cuántos choques tendrían con su horario actual. */
const teacherFit = computed(() => {
    const section = selected.value;

    return props.teachers
        .map((teacher) => {
            let conflicts = 0;

            for (const s of section?.schedules ?? []) {
                const start = toMin(s.start_time);
                const end = toMin(s.end_time);
                const busy = teacher.busy.some(
                    (b) =>
                        b.id !== s.id &&
                        b.day_of_week === s.day_of_week &&
                        overlaps(b, start, end),
                );
                const outside =
                    teacher.availability &&
                    !teacher.availability.some(
                        (b) =>
                            b.day_of_week === s.day_of_week &&
                            toMin(b.start_time) <= start &&
                            toMin(b.end_time) >= end,
                    );

                if (busy || outside) {
                    conflicts++;
                }
            }

            const load = teacher.busy.reduce(
                (total, b) => total + toMin(b.end_time) - toMin(b.start_time),
                0,
            );
            const notes = [
                load ? `${hoursLabel(load)} asignadas` : 'sin clases',
                teacher.availability
                    ? 'con restricciones'
                    : 'sin restricciones',
            ];

            if (section?.schedules.length) {
                notes.unshift(
                    conflicts
                        ? `✗ ${conflicts} choque${conflicts > 1 ? 's' : ''} con el horario`
                        : '✓ le queda el horario',
                );
            }

            const qualified = section ? canTeach(teacher, section) : null;

            if (qualified !== null) {
                notes.unshift(qualified ? 'puede darla' : 'sin el área');
            }

            return {
                teacher,
                name: fullName(teacher.people),
                qualified,
                conflicts,
                free: freeMinutes(teacher),
                label: `${fullName(teacher.people)} — ${notes.join(' · ')}`,
            };
        })
        .sort(
            (a, b) =>
                Number(b.qualified === true) - Number(a.qualified === true) ||
                a.conflicts - b.conflicts ||
                b.free - a.free ||
                a.name.localeCompare(b.name),
        );
});

const teacherOptions = computed(() =>
    teacherFit.value.map((fit) => ({
        value: fit.teacher.id,
        label: fit.label,
    })),
);

/** Docentes que pueden dar la materia (por área), para asignarlos con un clic. */
const qualifiedTeachers = computed(() =>
    teacherFit.value.filter((fit) => fit.qualified === true),
);

const selectedHasAreas = computed(
    () => !!selected.value?.subject.knowledge_areas.length,
);

const teacherModel = ref<number | null>(
    selected.value?.teacher_profile_id ?? null,
);

watch(selected, (section) => {
    teacherModel.value = section?.teacher_profile_id ?? null;
    teacherError.value = '';
});

const assignTeacher = (value: string | number | null | undefined): void => {
    const section = selected.value;
    const teacherId =
        value === null || value === undefined || value === ''
            ? null
            : Number(value);

    if (!section || teacherId === section.teacher_profile_id) {
        return;
    }

    teacherError.value = '';
    router.put(
        admin.classSections.update(section.id).url,
        { teacher_profile_id: teacherId },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                teacherError.value =
                    errors.teacher_profile_id ??
                    'No se pudo asignar el docente.';
                teacherModel.value = section.teacher_profile_id;
            },
        },
    );
};

/* ------------------------------- Revisión -------------------------------- */

const warnings = computed(() => {
    const list: string[] = [];

    for (const section of props.group.class_sections) {
        const plan = planMinutes(section);
        const done = sectionMinutes(section);

        const teacher = section.teacher_profile_id
            ? teachersById.value.get(section.teacher_profile_id)
            : null;

        if (!section.teacher_profile_id) {
            list.push(`${section.subject.name}: sin docente.`);
        } else if (teacher && canTeach(teacher, section) === false) {
            list.push(
                `${section.subject.name}: ${fullName(teacher.people)} no tiene el área de conocimiento de la materia.`,
            );
        }

        if (plan && done < plan) {
            list.push(
                `${section.subject.name}: faltan ${hoursLabel(plan - done)} por programar.`,
            );
        } else if (plan && done > plan) {
            list.push(
                `${section.subject.name}: tiene ${hoursLabel(done - plan)} de más respecto al plan.`,
            );
        } else if (!plan && !done) {
            list.push(`${section.subject.name}: sin horario.`);
        }

        for (const s of section.schedules) {
            const issues = issuesFor(
                section.id,
                s.day_of_week,
                toMin(s.start_time),
                toMin(s.end_time),
                s.id,
            );

            if (issues.length) {
                list.push(
                    `${section.subject.name}, ${props.days[s.day_of_week]} ${formatTime(s.start_time)}: ${issues.join(' ')}`,
                );
            }
        }
    }

    for (const { day, name } of visibleDays.value) {
        for (const gap of gapsOf(day)) {
            list.push(
                `${name}: hueco de ${hoursLabel(gap.end - gap.start)} (${toTime(gap.start)}–${toTime(gap.end)}).`,
            );
        }
    }

    return list;
});

const totalMinutes = computed(() =>
    props.group.class_sections.reduce((t, s) => t + sectionMinutes(s), 0),
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Grupos', href: admin.groups.index() },
            { title: 'Armar horario', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Armar horario · Grupo ${group.code}`" />

    <div
        class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6"
    >
        <PageHeader
            :title="`Armar horario · Grupo ${group.code}`"
            :description="`${group.cohort.academic_program.name} · Semestre ${group.period_number} · ${group.academic_period.name}${group.study_plan ? ` · Plan ${group.study_plan.name}` : ''} · ${hoursLabel(totalMinutes)} programadas`"
            section="Grupos y horarios"
            :icon="CalendarClock"
            :action-icon="ArrowLeft"
            action-label="Volver al grupo"
            :action-href="admin.groups.show(group.id).url"
        />

        <EmptyState
            v-if="!group.class_sections.length"
            :icon="BookOpen"
            title="El grupo no tiene materias"
            :description="
                group.study_plan
                    ? 'Carga las materias de su plan de estudios desde la vista del grupo.'
                    : 'Elige el plan de estudios del grupo (Editar grupo) para cargar sus materias.'
            "
        />

        <div v-else class="grid gap-5 xl:grid-cols-[320px_minmax(0,1fr)]">
            <!-- Materias -->
            <div class="flex flex-col gap-5">
                <AdminCard
                    title="Materias"
                    description="Elige una materia y arrastra sobre la cuadrícula."
                    :icon="BookOpen"
                    :padding="false"
                >
                    <ul class="divide-y divide-[#E3E5E8]">
                        <li
                            v-for="section in group.class_sections"
                            :key="section.id"
                        >
                            <button
                                type="button"
                                :class="[
                                    'flex w-full items-start gap-3 px-5 py-3 text-left transition',
                                    section.id === selectedId
                                        ? 'bg-[#FBEBEB]'
                                        : 'hover:bg-[#F4F5F6]',
                                ]"
                                @click="selectedId = section.id"
                            >
                                <span
                                    :class="[
                                        'mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full',
                                        DOTS[colorIndex(section)],
                                    ]"
                                />
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block truncate text-sm font-semibold text-[#292D32]"
                                        >{{ section.subject.name }}</span
                                    >
                                    <span
                                        class="block truncate text-xs text-[#858B93]"
                                    >
                                        {{
                                            section.teacher
                                                ? fullName(
                                                      section.teacher.people,
                                                  )
                                                : 'Sin docente'
                                        }}
                                    </span>
                                    <span
                                        class="mt-1.5 flex items-center gap-2 text-xs text-[#525960]"
                                    >
                                        <span
                                            class="h-1.5 flex-1 overflow-hidden rounded-full bg-[#E3E5E8]"
                                        >
                                            <span
                                                :class="[
                                                    'block h-full rounded-full',
                                                    planMinutes(section) &&
                                                    sectionMinutes(section) >
                                                        planMinutes(section)
                                                        ? 'bg-[#A86F00]'
                                                        : 'bg-[#1E7A47]',
                                                ]"
                                                :style="{
                                                    width: `${planMinutes(section) ? Math.min(100, (sectionMinutes(section) / planMinutes(section)) * 100) : sectionMinutes(section) ? 100 : 0}%`,
                                                }"
                                            />
                                        </span>
                                        {{ hoursLabel(sectionMinutes(section))
                                        }}<template v-if="planMinutes(section)">
                                            /
                                            {{
                                                hoursLabel(planMinutes(section))
                                            }}</template
                                        >
                                    </span>
                                </span>
                            </button>
                        </li>
                    </ul>
                </AdminCard>

                <AdminCard
                    v-if="selected"
                    title="Docente de la materia"
                    :icon="UserRound"
                >
                    <FormSelect
                        id="planner_teacher"
                        v-model="teacherModel"
                        label="Docente"
                        placeholder="Sin docente por ahora"
                        :options="teacherOptions"
                        :error="teacherError"
                        help="Primero los que pueden darla y no chocan con su horario."
                        nullable
                        @update:model-value="assignTeacher"
                    />

                    <!-- Docentes que pueden dar la materia -->
                    <div class="mt-4">
                        <p
                            class="mb-2 text-xs font-semibold tracking-wide text-[#858B93] uppercase"
                        >
                            Pueden darla
                            <template v-if="selectedHasAreas"
                                >({{ qualifiedTeachers.length }})</template
                            >
                        </p>

                        <p
                            v-if="!selectedHasAreas"
                            class="text-xs text-[#525960]"
                        >
                            La materia no tiene áreas de conocimiento, así que
                            no se sabe quién puede darla.
                            <AdminLink
                                hide-when-denied
                                :href="
                                    admin.subjects.edit(selected.subject.id).url
                                "
                                class="font-semibold text-[#B50000] hover:underline"
                                >Asignar áreas</AdminLink
                            >
                        </p>

                        <p
                            v-else-if="!qualifiedTeachers.length"
                            class="text-xs text-[#525960]"
                        >
                            Ningún docente activo tiene
                            {{
                                selected.subject.knowledge_areas
                                    .map((a) => a.name)
                                    .join(' o ')
                            }}.
                        </p>

                        <ul v-else class="space-y-1.5">
                            <li
                                v-for="fit in qualifiedTeachers"
                                :key="fit.teacher.id"
                            >
                                <button
                                    type="button"
                                    :class="[
                                        'flex w-full items-center gap-2 rounded-lg border px-3 py-2 text-left text-xs transition',
                                        fit.teacher.id ===
                                        selected.teacher_profile_id
                                            ? 'border-[#B50000] bg-[#FBEBEB]'
                                            : 'border-[#E3E5E8] hover:border-[#B8BEC6] hover:bg-[#F4F5F6]',
                                    ]"
                                    :title="
                                        fit.teacher.id ===
                                        selected.teacher_profile_id
                                            ? 'Docente asignado'
                                            : 'Asignar a esta materia'
                                    "
                                    @click="assignTeacher(fit.teacher.id)"
                                >
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block truncate font-semibold text-[#292D32]"
                                            >{{ fit.name }}</span
                                        >
                                        <span class="block text-[#858B93]">
                                            {{
                                                fit.teacher.availability
                                                    ? 'Con restricciones'
                                                    : 'Sin restricciones'
                                            }}
                                            · {{ hoursLabel(fit.free) }} libres
                                        </span>
                                    </span>
                                    <span
                                        v-if="selected.schedules.length"
                                        :class="[
                                            'shrink-0 rounded-full px-2 py-0.5 font-semibold',
                                            fit.conflicts
                                                ? 'bg-[#FBEBEB] text-[#910000]'
                                                : 'bg-[#E2F3E8] text-[#145F37]',
                                        ]"
                                    >
                                        {{
                                            fit.conflicts
                                                ? `${fit.conflicts} choque${fit.conflicts > 1 ? 's' : ''}`
                                                : 'Le queda'
                                        }}
                                    </span>
                                </button>
                            </li>
                        </ul>
                    </div>

                    <p
                        v-if="selectedTeacher"
                        class="mt-3 text-xs text-[#525960]"
                    >
                        <template v-if="selectedTeacher.availability">
                            En verde, la disponibilidad aprobada; en gris
                            rayado, las horas en que no puede.
                        </template>
                        <template v-else
                            >Sin restricciones aprobadas: se le puede programar
                            a cualquier hora.</template
                        >
                        Sus clases en otros grupos aparecen con borde punteado.
                    </p>
                </AdminCard>
            </div>

            <div class="flex min-w-0 flex-col gap-5">
                <!-- Cuadrícula -->
                <AdminCard
                    title="Semana"
                    :description="
                        selected
                            ? `Arrastra para agregar ${selected.subject.name}. Haz clic en un bloque para editarlo.`
                            : 'Elige una materia.'
                    "
                    :icon="Clock"
                >
                    <div
                        class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-[#525960]"
                    >
                        <span class="flex items-center gap-1.5"
                            ><span
                                class="h-3 w-3 rounded bg-[#E2F3E8] ring-1 ring-[#BFE3CC]"
                            />
                            Disponible</span
                        >
                        <span class="flex items-center gap-1.5"
                            ><span
                                class="unavailable h-3 w-3 rounded ring-1 ring-[#D5D8DC]"
                            />
                            No disponible</span
                        >
                        <span class="flex items-center gap-1.5"
                            ><span
                                class="h-3 w-3 rounded border border-dashed border-[#858B93] bg-white"
                            />
                            Clase en otro grupo</span
                        >
                        <span class="flex items-center gap-1.5"
                            ><span
                                class="h-3 w-3 rounded border border-dashed border-[#D49B2A] bg-[#FDF6E7]"
                            />
                            Hueco</span
                        >
                        <label class="ml-auto flex items-center gap-1.5">
                            <input
                                v-model="showSaturday"
                                type="checkbox"
                                class="rounded border-[#C9CDD2]"
                            />
                            Sábado
                        </label>
                    </div>

                    <div class="overflow-x-auto">
                        <div
                            class="grid min-w-[720px] select-none"
                            :style="{
                                gridTemplateColumns: `52px repeat(${visibleDays.length}, minmax(0, 1fr))`,
                            }"
                        >
                            <div />
                            <p
                                v-for="{ day, name } in visibleDays"
                                :key="`h${day}`"
                                class="mx-0.5 mb-2 rounded-lg bg-[#F7F8FA] px-2 py-2 text-center text-xs font-semibold tracking-wide text-[#383D43] uppercase"
                            >
                                {{ name }}
                            </p>

                            <!-- Horas -->
                            <div
                                class="relative"
                                :style="{ height: `${rows * ROW_PX}px` }"
                            >
                                <span
                                    v-for="mark in hourMarks"
                                    :key="mark"
                                    class="absolute right-2 -translate-y-1/2 text-[11px] text-[#858B93]"
                                    :style="{ top: `${top(mark)}px` }"
                                >
                                    {{ toTime(mark) }}
                                </span>
                            </div>

                            <!-- Días -->
                            <div
                                v-for="{ day } in visibleDays"
                                :key="day"
                                :class="[
                                    'grid-lines relative mx-0.5 rounded-lg border border-[#E3E5E8]',
                                    selected ? 'cursor-crosshair' : '',
                                ]"
                                :style="{
                                    height: `${rows * ROW_PX}px`,
                                    '--row': `${ROW_PX}px`,
                                }"
                                @pointerdown="onPointerDown($event, day)"
                                @pointermove="onPointerMove($event, day)"
                                @pointerup="onPointerUp"
                                @pointercancel="drag = null"
                            >
                                <!-- Disponibilidad del docente -->
                                <template v-if="selectedTeacher?.availability">
                                    <div
                                        v-for="(
                                            b, i
                                        ) in selectedTeacher.availability.filter(
                                            (a) => a.day_of_week === day,
                                        )"
                                        :key="`a${i}`"
                                        class="pointer-events-none absolute inset-x-0 bg-[#E2F3E8]/70"
                                        :style="{
                                            top: `${top(b.start_time)}px`,
                                            height: `${height(b.start_time, b.end_time)}px`,
                                        }"
                                    />
                                    <div
                                        v-for="(u, i) in unavailable(day)"
                                        :key="`u${i}`"
                                        class="unavailable pointer-events-none absolute inset-x-0"
                                        :style="{
                                            top: `${top(u.start)}px`,
                                            height: `${height(u.start, u.end)}px`,
                                        }"
                                    />
                                </template>

                                <!-- Huecos del grupo -->
                                <div
                                    v-for="(g, i) in gapsOf(day)"
                                    :key="`g${i}`"
                                    class="pointer-events-none absolute inset-x-1 flex items-center justify-center rounded-md border border-dashed border-[#D49B2A] bg-[#FDF6E7]/80 text-[11px] font-semibold text-[#7A4F00]"
                                    :style="{
                                        top: `${top(g.start)}px`,
                                        height: `${height(g.start, g.end)}px`,
                                    }"
                                >
                                    Hueco {{ hoursLabel(g.end - g.start) }}
                                </div>

                                <!-- Clases del docente en otros grupos -->
                                <div
                                    v-for="b in teacherBusy(day)"
                                    :key="`b${b.id}`"
                                    class="pointer-events-none absolute inset-x-1 overflow-hidden rounded-md border border-dashed border-[#858B93] bg-white/90 px-1.5 py-0.5 text-[11px] leading-tight text-[#525960]"
                                    :style="{
                                        top: `${top(b.start_time)}px`,
                                        height: `${height(b.start_time, b.end_time)}px`,
                                    }"
                                >
                                    <span class="font-semibold"
                                        >{{ b.start_time }}–{{
                                            b.end_time
                                        }}</span
                                    >
                                    {{ b.label }}
                                </div>

                                <!-- Clases del grupo -->
                                <button
                                    v-for="{
                                        schedule,
                                        section,
                                    } in groupBlocks.filter(
                                        (g) => g.schedule.day_of_week === day,
                                    )"
                                    :key="schedule.id"
                                    type="button"
                                    :class="[
                                        'absolute inset-x-1 overflow-hidden rounded-md border px-1.5 py-0.5 text-left text-[11px] leading-tight shadow-sm transition hover:z-10 hover:shadow',
                                        PALETTE[colorIndex(section)],
                                        selectedId && section.id !== selectedId
                                            ? 'opacity-60'
                                            : 'ring-1 ring-black/10',
                                    ]"
                                    :style="{
                                        top: `${top(schedule.start_time)}px`,
                                        height: `${height(schedule.start_time, schedule.end_time)}px`,
                                    }"
                                    @pointerdown.stop
                                    @click="onBlockClick(schedule)"
                                >
                                    <span class="block font-semibold"
                                        >{{
                                            formatTime(schedule.start_time)
                                        }}–{{
                                            formatTime(schedule.end_time)
                                        }}</span
                                    >
                                    <span
                                        class="block truncate font-semibold"
                                        >{{ section.subject.name }}</span
                                    >
                                    <span
                                        v-if="schedule.space"
                                        class="block truncate opacity-75"
                                        >{{ schedule.space.code }}</span
                                    >
                                </button>

                                <!-- Bloque que se está arrastrando -->
                                <div
                                    v-if="dragRange && dragRange.day === day"
                                    :class="[
                                        'pointer-events-none absolute inset-x-1 z-20 rounded-md border-2 px-1.5 py-0.5 text-[11px] font-semibold',
                                        dragIssues.length
                                            ? 'border-[#B50000] bg-[#FBEBEB]/90 text-[#910000]'
                                            : 'border-[#1E7A47] bg-[#E2F3E8]/90 text-[#145F37]',
                                    ]"
                                    :style="{
                                        top: `${top(dragRange.start)}px`,
                                        height: `${height(dragRange.start, dragRange.end)}px`,
                                    }"
                                >
                                    {{ toTime(dragRange.start) }}–{{
                                        toTime(dragRange.end)
                                    }}
                                    <span
                                        v-if="dragIssues.length"
                                        class="block font-normal"
                                        >{{ dragIssues[0] }}</span
                                    >
                                </div>
                            </div>
                        </div>
                    </div>
                </AdminCard>

                <!-- Revisión -->
                <AdminCard
                    title="Revisión del horario"
                    :description="
                        warnings.length
                            ? `${warnings.length} punto${warnings.length > 1 ? 's' : ''} por revisar`
                            : 'Todo en orden'
                    "
                    :icon="warnings.length ? AlertTriangle : CheckCircle2"
                >
                    <ul
                        v-if="warnings.length"
                        class="space-y-1.5 text-sm text-[#525960]"
                    >
                        <li
                            v-for="(warning, i) in warnings"
                            :key="i"
                            class="flex gap-2"
                        >
                            <AlertTriangle
                                class="mt-0.5 h-4 w-4 shrink-0 text-[#A86F00]"
                            />
                            {{ warning }}
                        </li>
                    </ul>
                    <p v-else class="text-sm text-[#525960]">
                        Todas las materias tienen docente y sus horas completas,
                        sin choques ni huecos.
                    </p>

                    <template #footer>
                        <AdminLink
                            :href="admin.groups.show(group.id).url"
                            class="text-sm font-semibold text-[#B50000] hover:underline"
                        >
                            Volver al grupo
                        </AdminLink>
                    </template>
                </AdminCard>
            </div>
        </div>

        <!-- Diálogo: horario -->
        <FormDialog
            v-model:open="dialog"
            :title="editing ? 'Editar horario' : 'Nuevo horario'"
            :loading="form.processing"
            @submit="submit"
        >
            <div class="md:col-span-2">
                <FormSelect
                    id="planner_section"
                    v-model="form.class_section_id"
                    label="Materia"
                    :options="sectionOptions"
                    :error="form.errors.class_section_id"
                    required
                />
            </div>

            <FormSelect
                id="planner_day"
                v-model="form.day_of_week"
                label="Día"
                :options="dayOptions"
                :error="form.errors.day_of_week"
                required
            />

            <FormSelect
                id="planner_space"
                v-model="form.space_id"
                label="Aula o espacio"
                placeholder="Sin aula"
                :options="spaceOptions"
                :error="form.errors.space_id"
                nullable
            />

            <FormInput
                id="planner_start"
                v-model="form.start_time"
                type="time"
                label="Hora de inicio"
                :error="form.errors.start_time"
                required
            />
            <FormInput
                id="planner_end"
                v-model="form.end_time"
                type="time"
                label="Hora de término"
                :error="form.errors.end_time"
                required
            />

            <div
                v-if="formIssues.length"
                class="rounded-xl border border-[#EEC7C7] bg-[#FBEBEB] p-3 text-sm text-[#910000] md:col-span-2"
            >
                <p class="mb-1 flex items-center gap-1.5 font-semibold">
                    <AlertTriangle class="h-4 w-4" /> No se podrá guardar así:
                </p>
                <ul class="list-disc space-y-0.5 pl-5">
                    <li v-for="(issue, i) in formIssues" :key="i">
                        {{ issue }}
                    </li>
                </ul>
            </div>

            <div v-if="editing" class="md:col-span-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 text-sm font-semibold text-[#B50000] hover:underline"
                    @click="destroy"
                >
                    <Trash2 class="h-4 w-4" /> Eliminar este horario
                </button>
            </div>
        </FormDialog>
    </div>
</template>

<style scoped>
.grid-lines {
    background-image: repeating-linear-gradient(
        to bottom,
        transparent 0,
        transparent calc(var(--row) * 2 - 1px),
        #e3e5e8 calc(var(--row) * 2 - 1px),
        #e3e5e8 calc(var(--row) * 2)
    );
}

.unavailable {
    background-image: repeating-linear-gradient(
        135deg,
        #eef0f2 0,
        #eef0f2 6px,
        #f7f8fa 6px,
        #f7f8fa 12px
    );
    opacity: 0.9;
}
</style>
