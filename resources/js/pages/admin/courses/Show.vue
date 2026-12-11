<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    BookOpenCheck,
    CalendarCheck,
    CalendarClock,
    ClipboardList,
    FileCheck2,
    History,
    ListChecks,
    Lock,
    Pencil,
    Plus,
    Save,
    Send,
    ShieldCheck,
    Trash2,
    TriangleAlert,
    Users,
} from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';

import AdminButton from '@/components/admin/AdminButton.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import ApprovalPanel from '@/components/admin/ApprovalPanel.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import FormTextarea from '@/components/admin/FormTextarea.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import PrintLink from '@/components/admin/PrintLink.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { confirmDelete, enumOptions, formatDate, formatDateTime, fullName, label, toDateInput, todayInput } from '@/lib/admin';
import admin from '@/routes/admin';
import type { ApprovalEvent, PersonName } from '@/types/admin';

interface Criterion {
    id: number;
    name: string;
    modality: string;
    weight: number;
}

interface Evaluation {
    id: number;
    evaluation_criterion_id: number;
    partial: number;
    name: string;
    applied_at: string | null;
}

interface AttendanceSession {
    id: number;
    date: string;
    topic: string | null;
    records: { id: number; course_enrollment_id: number; status: string }[];
    recorder: { id: number; name: string } | null;
}

interface Row {
    course_enrollment_id: number;
    student_profile_id: number;
    registration_number: string | null;
    name: string | null;
    type: string;
    scores: Record<string, number> | [];
    criteria: Record<string, number | null> | [];
    partials: Record<string, number | null> | [];
    theory: number | null;
    clinical: number | null;
    average: number | null;
    without_right: boolean;
    unmet: string[];
    final: number | null;
    missing: number;
    attendance: number | null;
}

interface Condition {
    id: number;
    type: string;
    evaluation_criterion_id: number | null;
    modality: string | null;
    minimum: number;
    description: string | null;
    criterion: { id: number; name: string } | null;
}

interface ReportEvent {
    id: number;
    action: string;
    comment: string | null;
    created_at: string;
    user: { id: number; name: string } | null;
}

const props = defineProps<{
    section: {
        id: number;
        partials: number;
        subject: { id: number; code: string; name: string; credits: number | null };
        group: {
            id: number;
            code: string;
            period_number: number;
            cohort: { name: string; academic_program: { name: string } | null } | null;
            academic_period: { id: number; name: string } | null;
        };
        teacher: { people: PersonName } | null;
        criteria: Criterion[];
        evaluations: Evaluation[];
        conditions: Condition[];
        attendance_sessions: AttendanceSession[];
    };
    report: {
        id: number;
        status: string;
        folio: string | null;
        version: number;
        submitted_at: string | null;
        authorized_at: string | null;
        submitter: { name: string } | null;
        authorizer: { name: string } | null;
        events: ReportEvent[];
    };
    rows: Row[];
    issues: string[];
    totalWeight: number;
    stats: { students: number; average: number | null; passing: number; failing: number; without_right: number };
    passingGrade: number;
    minAttendance: number;
    modalities: string[];
    conditionTypes: string[];
    attendanceStatuses: string[];
    canCapture: boolean;
    /** Periodos de captura que abre Control Escolar (App\Support\GradeCapture). */
    capture: {
        partials: number[];
        final: boolean;
        correction: boolean;
        windows: { id: number; partial: number | null; label: string; closes_at: string | null }[];
    };
    canAuthorize: boolean;
    canReviewPlan: boolean;
    plan: {
        id: number;
        status: string;
        approved_at: string | null;
        approval_events: ApprovalEvent[];
    };
}>();

const page = usePage();
const reportError = computed(() => {
    const errors = page.props.errors as Record<string, string> | undefined;

    return errors?.report ?? errors?.capture;
});

/** Solo el docente captura, y solo mientras el acta está en captura. */
const editable = computed(() => props.canCapture && props.report.status === 'captura');

/** Criterios, parciales y condiciones: solo antes de enviarlos a Secretaría Académica (o si los reabre). */
const configEditable = computed(() => editable.value && props.plan.status === 'captura');

/** Evaluaciones y calificaciones: después de que Secretaría Académica aprueba los criterios. */
const scoresEditable = computed(() => editable.value && Boolean(props.plan.approved_at));

/** Calificaciones de un parcial: solo con su periodo de captura abierto por Control Escolar. */
const partialOpen = (partial: number): boolean => props.capture.partials.includes(partial);
const captureOpen = computed(() => scoresEditable.value && props.capture.partials.length > 0);

const captureMessage = computed(() => {
    if (props.capture.correction) {
        return 'Control Escolar te devolvió o reabrió el acta: puedes corregir las calificaciones y enviarla aunque la captura esté cerrada.';
    }

    if (!props.capture.windows.length) {
        return 'La captura de calificaciones está cerrada. Control Escolar abre los periodos de captura; mientras tanto puedes preparar las evaluaciones.';
    }

    return 'Captura abierta: ' + props.capture.windows
        .map((window) => window.label + (window.closes_at ? ` (cierra ${formatDateTime(window.closes_at)})` : ''))
        .join(', ') + '.';
});

const planIssues = computed(() => {
    if (!props.section.criteria.length) {
        return ['Faltan los criterios de evaluación.'];
    }

    return Math.abs(Number(props.totalWeight) - 100) > 0.001 ? [`Los porcentajes suman ${Number(props.totalWeight)} %; deben sumar 100 %.`] : [];
});

const tab = ref<'grades' | 'attendance' | 'criteria' | 'report'>('grades');
const tabs = [
    { key: 'grades', label: 'Calificaciones', icon: ClipboardList },
    { key: 'attendance', label: 'Asistencia', icon: CalendarCheck },
    { key: 'criteria', label: 'Criterios y evaluaciones', icon: ListChecks },
    { key: 'report', label: 'Acta', icon: FileCheck2 },
] as const;

const value = (map: Record<string, number | null> | [], key: number | string): number | null =>
    Array.isArray(map) ? null : (map[String(key)] ?? null);

const fmt = (grade: number | null | undefined, decimals = 1): string =>
    grade === null || grade === undefined ? '—' : String(Number(grade.toFixed(decimals)));

const failing = (grade: number | null): boolean => grade !== null && grade < props.passingGrade;

const partials = computed(() => Array.from({ length: props.section.partials }, (_, index) => index + 1));
const hasTheory = computed(() => props.section.criteria.some((criterion) => criterion.modality === 'teorica'));
const hasClinical = computed(() => props.section.criteria.some((criterion) => criterion.modality === 'clinica'));

/** Evaluaciones agrupadas por criterio, para los encabezados de la tabla. */
const columns = computed(() =>
    props.section.criteria
        .map((criterion) => ({
            criterion,
            evaluations: props.section.evaluations.filter((evaluation) => evaluation.evaluation_criterion_id === criterion.id),
        }))
        .filter((group) => group.evaluations.length),
);

const teacherName = computed(() => (props.section.teacher ? fullName(props.section.teacher.people) : 'Sin docente'));

/* --------------------------- Calificaciones --------------------------- */

const cellKey = (courseId: number, evaluationId: number): string => `${courseId}-${evaluationId}`;

const original = computed(() => {
    const map: Record<string, string> = {};

    for (const row of props.rows) {
        for (const evaluation of props.section.evaluations) {
            const score = value(row.scores, evaluation.id);
            map[cellKey(row.course_enrollment_id, evaluation.id)] = score === null ? '' : String(Number(score));
        }
    }

    return map;
});

const grid = reactive<Record<string, string>>({});

watch(
    original,
    (map) => {
        for (const key of Object.keys(grid)) {
            delete grid[key];
        }

        Object.assign(grid, map);
    },
    { immediate: true },
);

const changed = computed(() => Object.keys(grid).filter((key) => (grid[key] ?? '').trim() !== (original.value[key] ?? '')));

const invalid = (key: string): boolean => {
    const raw = (grid[key] ?? '').trim();

    if (raw === '') {
        return false;
    }

    const number = Number(raw);

    return Number.isNaN(number) || number < 0 || number > 10;
};

const savingScores = ref(false);

const saveScores = (): void => {
    if (changed.value.some(invalid)) {
        return;
    }

    const scores = changed.value.map((key) => {
        const [course, evaluation] = key.split('-').map(Number);
        const raw = (grid[key] ?? '').trim();

        return { course_enrollment_id: course, evaluation_id: evaluation, score: raw === '' ? null : Number(raw) };
    });

    router.put(admin.courses.scores.update(props.section.id).url, { scores }, {
        preserveScroll: true,
        onStart: () => (savingScores.value = true),
        onFinish: () => (savingScores.value = false),
    });
};

/* ---------------------------- Asistencia ---------------------------- */

const attendanceDialog = ref(false);
const editingAttendance = ref<AttendanceSession | null>(null);
const attendanceForm = useForm({
    date: todayInput(),
    topic: '',
    records: {} as Record<number, string>,
});

const openAttendance = (session: AttendanceSession | null = null): void => {
    editingAttendance.value = session;
    attendanceForm.clearErrors();
    attendanceForm.date = session ? toDateInput(session.date) : todayInput();
    attendanceForm.topic = session?.topic ?? '';
    attendanceForm.records = Object.fromEntries(
        props.rows.map((row) => [
            row.course_enrollment_id,
            session?.records.find((record) => record.course_enrollment_id === row.course_enrollment_id)?.status ?? 'presente',
        ]),
    );
    attendanceDialog.value = true;
};

const submitAttendance = (): void => {
    const options = { preserveScroll: true, onSuccess: () => (attendanceDialog.value = false) };

    if (editingAttendance.value) {
        attendanceForm.put(admin.attendance.update(editingAttendance.value.id).url, options);
    } else {
        attendanceForm.post(admin.courses.attendance.store(props.section.id).url, options);
    }
};

const destroyAttendance = (session: AttendanceSession): void => {
    confirmDelete('¿Eliminar lista?', `Se eliminará la asistencia del ${formatDate(session.date)}.`, admin.attendance.destroy(session.id).url, {
        preserveState: true,
    });
};

const countStatus = (session: AttendanceSession, status: string): number =>
    session.records.filter((record) => record.status === status).length;

const statusTone: Record<string, string> = {
    presente: 'border-[#187744] bg-[#E2F3E8] text-[#187744]',
    retardo: 'border-[#B7791F] bg-[#FDF6E7] text-[#8A5A00]',
    falta: 'border-[#B50000] bg-[#FBEBEB] text-[#B50000]',
    justificada: 'border-[#525960] bg-[#F1F2F4] text-[#383D43]',
};

const markAll = (status: string): void => {
    for (const row of props.rows) {
        attendanceForm.records[row.course_enrollment_id] = status;
    }
};

/* ------------------------ Criterios y evaluaciones ------------------------ */

const criterionDialog = ref(false);
const editingCriterion = ref<Criterion | null>(null);
const criterionForm = useForm({ name: '', modality: 'teorica', weight: '' as string | number });

const openCriterion = (criterion: Criterion | null = null): void => {
    editingCriterion.value = criterion;
    criterionForm.clearErrors();
    criterionForm.name = criterion?.name ?? '';
    criterionForm.modality = criterion?.modality ?? 'teorica';
    criterionForm.weight = criterion ? Number(criterion.weight) : Math.max(0, 100 - props.totalWeight);
    criterionDialog.value = true;
};

const submitCriterion = (): void => {
    const options = { preserveScroll: true, onSuccess: () => (criterionDialog.value = false) };

    if (editingCriterion.value) {
        criterionForm.put(admin.evaluationCriteria.update(editingCriterion.value.id).url, options);
    } else {
        criterionForm.post(admin.courses.criteria.store(props.section.id).url, options);
    }
};

const destroyCriterion = (criterion: Criterion): void => {
    confirmDelete('¿Eliminar criterio?', `Se eliminará "${criterion.name}".`, admin.evaluationCriteria.destroy(criterion.id).url, {
        preserveState: true,
    });
};

const loadTemplate = (): void => {
    router.post(admin.courses.criteria.template(props.section.id).url, {}, { preserveScroll: true });
};

const evaluationDialog = ref(false);
const editingEvaluation = ref<Evaluation | null>(null);
const evaluationForm = useForm({
    evaluation_criterion_id: null as number | null,
    partial: 1 as number | null,
    name: '',
    applied_at: '',
});

const openEvaluation = (evaluation: Evaluation | null = null, criterionId: number | null = null): void => {
    editingEvaluation.value = evaluation;
    evaluationForm.clearErrors();
    evaluationForm.evaluation_criterion_id = evaluation?.evaluation_criterion_id ?? criterionId;
    evaluationForm.partial = evaluation?.partial ?? 1;
    evaluationForm.name = evaluation?.name ?? '';
    evaluationForm.applied_at = toDateInput(evaluation?.applied_at);
    evaluationDialog.value = true;
};

const submitEvaluation = (): void => {
    const options = { preserveScroll: true, onSuccess: () => (evaluationDialog.value = false) };

    if (editingEvaluation.value) {
        evaluationForm.put(admin.evaluations.update(editingEvaluation.value.id).url, options);
    } else {
        evaluationForm.post(admin.courses.evaluations.store(props.section.id).url, options);
    }
};

const destroyEvaluation = (evaluation: Evaluation): void => {
    confirmDelete(
        '¿Eliminar evaluación?',
        `Se eliminará "${evaluation.name}" con todas sus calificaciones.`,
        admin.evaluations.destroy(evaluation.id).url,
        { preserveState: true },
    );
};

const partialsForm = useForm({ partials: props.section.partials });

watch(
    () => props.section.partials,
    (partials) => (partialsForm.partials = partials),
);

const savePartials = (): void => {
    partialsForm.put(admin.courses.update(props.section.id).url, { preserveScroll: true });
};

const criterionOptions = computed(() =>
    props.section.criteria.map((criterion) => ({ value: criterion.id, label: `${criterion.name} (${Number(criterion.weight)} %)` })),
);

const partialOptions = computed(() => partials.value.map((partial) => ({ value: partial, label: `Parcial ${partial}` })));

/* ----------------------- Condiciones de evaluación ----------------------- */

const conditionSummary = (condition: Condition): string => {
    const minimum = Number(condition.minimum);

    if (condition.type === 'asistencia') {
        return `Asistencia mínima de ${minimum} %`;
    }

    if (condition.type === 'criterio') {
        return `Mínimo ${minimum} en ${condition.criterion?.name ?? 'el criterio'}`;
    }

    return `Mínimo ${minimum} en la evaluación ${condition.modality === 'clinica' ? 'clínica' : 'teórica'}`;
};

const conditionDialog = ref(false);
const conditionForm = useForm({
    type: 'asistencia',
    evaluation_criterion_id: null as number | null,
    modality: 'clinica',
    minimum: 80 as number | string,
    description: '',
});

const openCondition = (): void => {
    conditionForm.reset();
    conditionForm.clearErrors();
    conditionDialog.value = true;
};

watch(
    () => conditionForm.type,
    (type) => (conditionForm.minimum = type === 'asistencia' ? 80 : props.passingGrade),
);

const submitCondition = (): void => {
    conditionForm.post(admin.courses.conditions.store(props.section.id).url, {
        preserveScroll: true,
        onSuccess: () => (conditionDialog.value = false),
    });
};

const destroyCondition = (condition: Condition): void => {
    confirmDelete('¿Quitar condición?', `Se quitará "${conditionSummary(condition)}".`, admin.evaluationConditions.destroy(condition.id).url, {
        preserveState: true,
    });
};

const conditionTypeLabels: Record<string, string> = {
    asistencia: 'Asistencia mínima',
    criterio: 'Mínimo en un criterio',
    modalidad: 'Mínimo en la parte teórica o clínica',
};

/* ------------------------------- Acta ------------------------------- */

type ReportAction = 'submit' | 'request-correction' | 'authorize' | 'return' | 'reopen' | 'reject_correction';

const actionInfo: Record<ReportAction, { title: string; description: string; required: boolean; submit: string }> = {
    submit: {
        title: 'Enviar acta a Control Escolar',
        description: 'Después de enviarla ya no podrás modificar calificaciones, criterios ni asistencias, salvo que Control Escolar te la devuelva.',
        required: false,
        submit: 'Enviar acta',
    },
    'request-correction': {
        title: 'Solicitar corrección',
        description: 'El acta está autorizada y bloqueada. Explica qué hay que corregir; Control Escolar decidirá si la reabre.',
        required: true,
        submit: 'Enviar solicitud',
    },
    authorize: {
        title: 'Autorizar acta',
        description: 'Se asignará folio, las calificaciones finales quedarán en el historial de cada alumno y el acta se bloqueará.',
        required: false,
        submit: 'Autorizar',
    },
    return: {
        title: 'Devolver al docente',
        description: 'El acta vuelve a captura para que el docente la corrija. Indica el motivo.',
        required: true,
        submit: 'Devolver',
    },
    reopen: {
        title: 'Reabrir acta',
        description: 'El acta vuelve a captura. Las calificaciones finales actuales se conservan hasta que se autorice de nuevo.',
        required: true,
        submit: 'Reabrir',
    },
    reject_correction: {
        title: 'Rechazar solicitud de corrección',
        description: 'El acta sigue autorizada y bloqueada. Indica el motivo al docente.',
        required: true,
        submit: 'Rechazar',
    },
};

const actionDialog = ref(false);
const currentAction = ref<ReportAction>('submit');
const actionForm = useForm({ comment: '', action: '' });

const openAction = (action: ReportAction): void => {
    currentAction.value = action;
    actionForm.clearErrors();
    actionForm.comment = '';
    actionForm.action = action;
    actionDialog.value = true;
};

const submitAction = (): void => {
    const action = currentAction.value;
    const options = { preserveScroll: true, onSuccess: () => (actionDialog.value = false) };

    if (action === 'submit') {
        actionForm.transform(({ comment }) => ({ comment })).post(admin.courses.submit(props.section.id).url, options);
    } else if (action === 'request-correction') {
        actionForm.transform(({ comment }) => ({ comment })).post(admin.courses.requestCorrection(props.section.id).url, options);
    } else {
        actionForm.transform((data) => data).post(admin.courses.review(props.section.id).url, options);
    }
};

const lastReturn = computed(() =>
    props.report.status === 'captura' ? props.report.events.find((event) => ['devuelta', 'reabierta'].includes(event.action)) : undefined,
);

const pendingCorrection = computed(() =>
    props.report.status === 'correccion_solicitada'
        ? props.report.events.find((event) => event.action === 'correccion_solicitada')
        : undefined,
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Materias', href: '#' },
            { title: 'Detalle', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="section.subject.name" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            :title="section.subject.name"
            :description="`${section.subject.code} · Grupo ${section.group.code} · Semestre ${section.group.period_number} · ${section.group.academic_period?.name ?? ''} · ${teacherName}`"
            section="Calificaciones"
            :icon="BookOpenCheck"
        >
            <template #details>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <StatusBadge :value="report.status" />
                    <span v-if="report.folio" class="text-xs font-semibold text-[#525960]">Folio {{ report.folio }}</span>
                    <span v-if="!editable && canCapture" class="inline-flex items-center gap-1 text-xs text-[#858B93]">
                        <Lock class="h-3.5 w-3.5" /> Calificaciones bloqueadas
                    </span>
                </div>
            </template>
        </PageHeader>

        <!-- Indicadores -->
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div class="rounded-2xl border border-[#E3E5E8] bg-white px-5 py-4">
                <p class="text-xs text-[#858B93]">Alumnos</p>
                <p class="text-2xl font-semibold text-[#292D32]">{{ stats.students }}</p>
            </div>
            <div class="rounded-2xl border border-[#E3E5E8] bg-white px-5 py-4">
                <p class="text-xs text-[#858B93]">Promedio del grupo</p>
                <p class="text-2xl font-semibold text-[#292D32]">{{ fmt(stats.average, 2) }}</p>
            </div>
            <div class="rounded-2xl border border-[#E3E5E8] bg-white px-5 py-4">
                <p class="text-xs text-[#858B93]">Aprobados (≥ {{ passingGrade }})</p>
                <p class="text-2xl font-semibold text-[#187744]">{{ stats.passing }}</p>
            </div>
            <div class="rounded-2xl border border-[#E3E5E8] bg-white px-5 py-4">
                <p class="text-xs text-[#858B93]">Reprobados<template v-if="stats.without_right"> (SD: {{ stats.without_right }})</template></p>
                <p class="text-2xl font-semibold text-[#B50000]">{{ stats.failing }}</p>
            </div>
        </div>

        <p
            v-if="scoresEditable"
            class="flex items-start gap-2 rounded-xl border p-4 text-sm"
            :class="captureOpen ? 'border-[#BFE3CD] bg-[#EAF6EF] text-[#187744]' : 'border-[#E3E5E8] bg-white text-[#525960]'"
        >
            <CalendarClock class="mt-0.5 h-4 w-4 shrink-0" />
            {{ captureMessage }}
        </p>

        <p v-if="reportError" class="rounded-xl border border-[#EEC7C7] bg-[#FBEBEB] p-4 text-sm text-[#910000]">{{ reportError }}</p>

        <p v-if="lastReturn" class="rounded-xl border border-[#F1DDB0] bg-[#FDF6E7] p-4 text-sm text-[#8A5A00]">
            <strong>{{ label(lastReturn.action) }} por {{ lastReturn.user?.name ?? 'Control Escolar' }}:</strong> {{ lastReturn.comment }}
        </p>

        <!-- Pestañas -->
        <div class="flex flex-wrap gap-2">
            <button
                v-for="item in tabs"
                :key="item.key"
                type="button"
                class="inline-flex items-center gap-2 rounded-full border px-4 py-2 text-sm font-semibold transition-colors"
                :class="tab === item.key ? 'border-[#B50000] bg-[#B50000] text-white' : 'border-[#E3E5E8] bg-white text-[#383D43] hover:bg-[#F1F2F4]'"
                @click="tab = item.key"
            >
                <component :is="item.icon" class="h-4 w-4" />
                {{ item.label }}
            </button>
        </div>

        <!-- ============================ Calificaciones ============================ -->
        <AdminCard
            v-if="tab === 'grades'"
            title="Calificaciones"
            :description="scoresEditable ? 'Captura de 0 a 10. Los promedios se calculan al guardar.' : 'Consulta de calificaciones y promedios.'"
            :icon="ClipboardList"
            :padding="false"
        >
            <div v-if="rows.length && columns.length" class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-[#F7F8FA] text-xs text-[#383D43]">
                        <tr>
                            <th rowspan="2" class="sticky left-0 z-10 min-w-56 bg-[#F7F8FA] px-4 py-2 text-left font-semibold uppercase tracking-wide">Alumno</th>
                            <th
                                v-for="group in columns"
                                :key="group.criterion.id"
                                :colspan="group.evaluations.length"
                                class="border-l border-[#E3E5E8] px-2 py-2 text-center font-semibold"
                            >
                                {{ group.criterion.name }} · {{ Number(group.criterion.weight) }} %
                                <span class="block text-[10px] font-normal text-[#858B93]">{{ label(group.criterion.modality) }}</span>
                            </th>
                            <th :colspan="partials.length" class="border-l border-[#E3E5E8] px-2 py-2 text-center font-semibold">Parciales</th>
                            <th v-if="hasTheory && hasClinical" colspan="2" class="border-l border-[#E3E5E8] px-2 py-2 text-center font-semibold">Evaluación</th>
                            <th rowspan="2" class="border-l border-[#E3E5E8] px-2 py-2 text-center font-semibold">Promedio</th>
                            <th rowspan="2" class="px-2 py-2 text-center font-semibold">Final</th>
                            <th rowspan="2" class="px-3 py-2 text-center font-semibold">Asist.</th>
                        </tr>
                        <tr>
                            <template v-for="group in columns" :key="`h-${group.criterion.id}`">
                                <th
                                    v-for="(evaluation, index) in group.evaluations"
                                    :key="evaluation.id"
                                    class="min-w-20 px-2 pb-2 text-center font-normal text-[#525960]"
                                    :class="index === 0 ? 'border-l border-[#E3E5E8]' : ''"
                                    :title="evaluation.applied_at ? formatDate(evaluation.applied_at) : ''"
                                >
                                    {{ evaluation.name }}
                                    <span class="block text-[10px] text-[#858B93]">P{{ evaluation.partial }}</span>
                                </th>
                            </template>
                            <th
                                v-for="(partial, index) in partials"
                                :key="`p-${partial}`"
                                class="px-2 pb-2 text-center font-normal text-[#525960]"
                                :class="index === 0 ? 'border-l border-[#E3E5E8]' : ''"
                            >
                                P{{ partial }}
                            </th>
                            <template v-if="hasTheory && hasClinical">
                                <th class="border-l border-[#E3E5E8] px-2 pb-2 text-center font-normal text-[#525960]">Teórica</th>
                                <th class="px-2 pb-2 text-center font-normal text-[#525960]">Clínica</th>
                            </template>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-[#E3E5E8]">
                        <tr v-for="row in rows" :key="row.course_enrollment_id" class="hover:bg-[#F4F5F6]">
                            <td class="sticky left-0 z-10 bg-white px-4 py-2">
                                <p class="font-semibold text-[#292D32]">{{ row.name }}</p>
                                <p class="text-xs text-[#858B93]">
                                    {{ row.registration_number }}<template v-if="row.type === 'recursamiento'"> · Recursa</template>
                                    <template v-if="row.missing && captureOpen"> · {{ row.missing }} sin capturar</template>
                                </p>
                                <p v-if="row.without_right" class="text-xs font-semibold text-[#B50000]">SD: {{ row.unmet.join('; ') }}</p>
                            </td>

                            <template v-for="group in columns" :key="`c-${row.course_enrollment_id}-${group.criterion.id}`">
                                <td
                                    v-for="(evaluation, index) in group.evaluations"
                                    :key="evaluation.id"
                                    class="px-1.5 py-1.5 text-center"
                                    :class="index === 0 ? 'border-l border-[#E3E5E8]' : ''"
                                >
                                    <input
                                        v-if="scoresEditable && partialOpen(evaluation.partial)"
                                        v-model="grid[cellKey(row.course_enrollment_id, evaluation.id)]"
                                        type="text"
                                        inputmode="decimal"
                                        class="h-9 w-16 rounded-lg border text-center text-sm focus:outline-none focus:ring-2 focus:ring-[#EEC7C7]"
                                        :class="[
                                            invalid(cellKey(row.course_enrollment_id, evaluation.id)) ? 'border-[#B50000] bg-[#FBEBEB]' : 'border-[#E3E5E8]',
                                            changed.includes(cellKey(row.course_enrollment_id, evaluation.id)) ? 'bg-[#FDF6E7]' : '',
                                        ]"
                                        :aria-label="`${row.name}: ${evaluation.name}`"
                                    />
                                    <span v-else :class="failing(value(row.scores, evaluation.id)) ? 'text-[#B50000]' : 'text-[#292D32]'">
                                        {{ fmt(value(row.scores, evaluation.id), 2) }}
                                    </span>
                                </td>
                            </template>

                            <td
                                v-for="(partial, index) in partials"
                                :key="`pv-${partial}`"
                                class="px-2 py-2 text-center text-[#525960]"
                                :class="[index === 0 ? 'border-l border-[#E3E5E8]' : '', failing(value(row.partials, partial)) ? 'text-[#B50000]' : '']"
                            >
                                {{ fmt(value(row.partials, partial)) }}
                            </td>

                            <template v-if="hasTheory && hasClinical">
                                <td class="border-l border-[#E3E5E8] px-2 py-2 text-center text-[#525960]">{{ fmt(row.theory) }}</td>
                                <td class="px-2 py-2 text-center text-[#525960]">{{ fmt(row.clinical) }}</td>
                            </template>

                            <td class="border-l border-[#E3E5E8] px-2 py-2 text-center text-[#525960]">{{ fmt(row.average, 2) }}</td>
                            <td
                                class="px-2 py-2 text-center text-base font-bold"
                                :class="row.without_right || failing(row.final) ? 'text-[#B50000]' : 'text-[#187744]'"
                                :title="row.unmet.join('. ')"
                            >
                                {{ row.without_right ? 'SD' : fmt(row.final) }}
                            </td>
                            <td
                                class="px-3 py-2 text-center text-xs"
                                :class="row.attendance !== null && row.attendance < minAttendance ? 'font-semibold text-[#B50000]' : 'text-[#525960]'"
                                :title="row.attendance !== null && row.attendance < minAttendance ? `Menos del ${minAttendance} % de asistencia` : ''"
                            >
                                {{ row.attendance === null ? '—' : `${fmt(row.attendance)} %` }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-else-if="!rows.length"
                :icon="Users"
                title="Sin alumnos"
                description="La lista se forma con los alumnos del grupo y los que recursan la materia."
            />
            <EmptyState
                v-else
                :icon="ListChecks"
                title="Sin evaluaciones"
                description="Define los criterios, envíalos a Secretaría Académica y, ya aprobados, agrega las evaluaciones en la pestaña Criterios y evaluaciones."
            />

            <template v-if="captureOpen && columns.length && rows.length" #footer>
                <div class="flex flex-wrap items-center gap-3">
                    <AdminButton :icon="Save" :loading="savingScores" loading-text="Guardando..." :disabled="!changed.length || changed.some(invalid)" @click="saveScores">
                        Guardar calificaciones
                    </AdminButton>
                    <span v-if="changed.length" class="text-sm text-[#8A5A00]">{{ changed.length }} cambios sin guardar</span>
                    <span v-if="changed.some(invalid)" class="text-sm text-[#B50000]">Las calificaciones van de 0 a 10.</span>
                </div>
            </template>
        </AdminCard>

        <!-- ============================== Asistencia ============================== -->
        <div v-if="tab === 'attendance'" class="grid gap-5 xl:grid-cols-3">
            <AdminCard
                class="xl:col-span-2"
                title="Listas de asistencia"
                :description="`${section.attendance_sessions.length} clases registradas`"
                :icon="CalendarCheck"
                :padding="false"
            >
                <ul v-if="section.attendance_sessions.length" class="divide-y divide-[#E3E5E8]">
                    <li v-for="session in [...section.attendance_sessions].reverse()" :key="session.id" class="flex items-center gap-4 px-5 py-3 sm:px-6">
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-[#292D32]">{{ formatDate(session.date) }}</p>
                            <p class="text-xs text-[#858B93]">
                                {{ session.topic || 'Sin tema' }}<template v-if="session.recorder"> · {{ session.recorder.name }}</template>
                            </p>
                        </div>
                        <div class="hidden gap-3 text-xs text-[#525960] sm:flex">
                            <span>{{ countStatus(session, 'presente') }} presentes</span>
                            <span>{{ countStatus(session, 'retardo') }} retardos</span>
                            <span class="text-[#B50000]">{{ countStatus(session, 'falta') }} faltas</span>
                        </div>
                        <div v-if="editable" class="flex gap-1">
                            <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#383D43] hover:bg-[#F1F2F4]" title="Editar" @click="openAttendance(session)">
                                <Pencil class="h-4 w-4" />
                            </button>
                            <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#B50000] hover:bg-[#F1F2F4]" title="Eliminar" @click="destroyAttendance(session)">
                                <Trash2 class="h-4 w-4" />
                            </button>
                        </div>
                    </li>
                </ul>

                <EmptyState v-else :icon="CalendarCheck" title="Sin listas" description="Registra la asistencia de cada clase." />

                <template v-if="editable && rows.length" #footer>
                    <AdminButton :icon="Plus" @click="openAttendance()">Tomar asistencia</AdminButton>
                </template>
            </AdminCard>

            <AdminCard title="Asistencia por alumno" :description="`Mínimo recomendado: ${minAttendance} %`" :icon="Users" :padding="false">
                <ul v-if="rows.length" class="max-h-[560px] divide-y divide-[#E3E5E8] overflow-y-auto">
                    <li v-for="row in rows" :key="row.course_enrollment_id" class="flex items-center justify-between gap-3 px-5 py-2.5 sm:px-6">
                        <span class="truncate text-sm text-[#292D32]">{{ row.name }}</span>
                        <span
                            class="text-sm font-semibold"
                            :class="row.attendance !== null && row.attendance < minAttendance ? 'text-[#B50000]' : 'text-[#187744]'"
                        >
                            {{ row.attendance === null ? '—' : `${fmt(row.attendance)} %` }}
                        </span>
                    </li>
                </ul>
                <EmptyState v-else :icon="Users" title="Sin alumnos" />
            </AdminCard>
        </div>

        <!-- ======================= Criterios y evaluaciones ======================= -->
        <div v-if="tab === 'criteria'" class="grid gap-5 xl:grid-cols-3">
            <AdminCard
                class="xl:col-span-3"
                title="Aprobación de Secretaría Académica"
                description="Criterios, porcentajes, parciales y condiciones. Aprobados quedan bloqueados; las evaluaciones y calificaciones se capturan después de la aprobación."
                :icon="ShieldCheck"
            >
                <ApprovalPanel
                    :status="plan.status"
                    subject="los criterios"
                    :events="plan.approval_events"
                    :owner="canCapture && report.status === 'captura'"
                    :reviewer="canReviewPlan && report.status === 'captura'"
                    :submit-url="admin.courses.plan.submit(section.id).url"
                    :correction-url="admin.courses.plan.requestCorrection(section.id).url"
                    :review-url="canReviewPlan ? admin.courses.plan.review(section.id).url : undefined"
                    :issues="planIssues"
                />
            </AdminCard>

            <AdminCard
                class="xl:col-span-2"
                title="Criterios de evaluación"
                :description="`Suman ${Number(totalWeight)} % de 100 %`"
                :icon="ListChecks"
                :padding="false"
            >
                <div v-if="section.criteria.length" class="divide-y divide-[#E3E5E8]">
                    <div v-for="criterion in section.criteria" :key="criterion.id" class="px-5 py-4 sm:px-6">
                        <div class="flex items-center gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-[#292D32]">{{ criterion.name }}</p>
                                <p class="text-xs text-[#858B93]">Evaluación {{ label(criterion.modality).toLowerCase() }}</p>
                            </div>
                            <span class="rounded-full bg-[#FBEBEB] px-3 py-1 text-sm font-bold text-[#B50000]">{{ Number(criterion.weight) }} %</span>
                            <div v-if="scoresEditable || configEditable" class="flex gap-1">
                                <button v-if="scoresEditable" type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#B50000] hover:bg-[#F1F2F4]" title="Agregar evaluación" @click="openEvaluation(null, criterion.id)">
                                    <Plus class="h-4 w-4" />
                                </button>
                                <template v-if="configEditable">
                                    <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#383D43] hover:bg-[#F1F2F4]" title="Editar" @click="openCriterion(criterion)">
                                        <Pencil class="h-4 w-4" />
                                    </button>
                                    <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#B50000] hover:bg-[#F1F2F4]" title="Eliminar" @click="destroyCriterion(criterion)">
                                        <Trash2 class="h-4 w-4" />
                                    </button>
                                </template>
                            </div>
                        </div>

                        <ul class="mt-2 flex flex-col gap-1 pl-3">
                            <li
                                v-for="evaluation in section.evaluations.filter((e) => e.evaluation_criterion_id === criterion.id)"
                                :key="evaluation.id"
                                class="flex items-center gap-2 text-sm text-[#525960]"
                            >
                                <span class="rounded bg-[#F1F2F4] px-1.5 text-xs">P{{ evaluation.partial }}</span>
                                <span class="flex-1">{{ evaluation.name }}<template v-if="evaluation.applied_at"> · {{ formatDate(evaluation.applied_at) }}</template></span>
                                <template v-if="scoresEditable">
                                    <button type="button" class="text-[#383D43] hover:text-[#292D32]" title="Editar" @click="openEvaluation(evaluation)">
                                        <Pencil class="h-3.5 w-3.5" />
                                    </button>
                                    <button type="button" class="text-[#B50000]" title="Eliminar" @click="destroyEvaluation(evaluation)">
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </template>
                            </li>
                            <li v-if="!section.evaluations.some((e) => e.evaluation_criterion_id === criterion.id)" class="text-xs italic text-[#858B93]">
                                Sin evaluaciones
                            </li>
                        </ul>
                    </div>
                </div>

                <EmptyState
                    v-else
                    :icon="ListChecks"
                    title="Sin criterios"
                    description="Define cómo se compone la calificación, por ejemplo Exámenes 40 %, Prácticas 30 %, Trabajos 20 % y Participación 10 %."
                />

                <template v-if="configEditable || scoresEditable" #footer>
                    <div class="flex flex-wrap gap-3">
                        <AdminButton v-if="configEditable" :icon="Plus" :disabled="totalWeight >= 100" @click="openCriterion()">Agregar criterio</AdminButton>
                        <AdminButton v-if="configEditable && !section.criteria.length" variant="secondary" :icon="ListChecks" @click="loadTemplate">Usar criterios sugeridos</AdminButton>
                        <AdminButton v-if="scoresEditable && section.criteria.length" variant="secondary" :icon="Plus" @click="openEvaluation()">Agregar evaluación</AdminButton>
                    </div>
                </template>
            </AdminCard>

            <AdminCard title="Parciales" description="Las evaluaciones se agrupan por parcial." :icon="CalendarCheck">
                <form v-if="configEditable" class="flex items-end gap-3" @submit.prevent="savePartials">
                    <div class="flex-1">
                        <FormInput id="partials" v-model="partialsForm.partials" type="number" min="1" max="6" label="Número de parciales" :error="partialsForm.errors.partials" />
                    </div>
                    <AdminButton type="submit" variant="secondary" :loading="partialsForm.processing">Guardar</AdminButton>
                </form>
                <p v-else class="text-sm text-[#525960]">{{ section.partials }} parciales.</p>

                <p class="mt-4 text-xs text-[#858B93]">
                    La calificación de cada parcial es el promedio ponderado de los criterios con evaluaciones en ese parcial. La final
                    pondera todas las evaluaciones. Calificación mínima aprobatoria: {{ passingGrade }}.
                </p>
            </AdminCard>

            <AdminCard
                class="xl:col-span-3"
                title="Condiciones para tener derecho a calificación"
                description="Quien no cumpla alguna queda SD (sin derecho) en el acta y la materia cuenta como reprobada."
                :icon="TriangleAlert"
                :padding="false"
            >
                <ul v-if="section.conditions.length" class="divide-y divide-[#E3E5E8]">
                    <li v-for="condition in section.conditions" :key="condition.id" class="flex items-center gap-3 px-5 py-3 sm:px-6">
                        <TriangleAlert class="h-4 w-4 shrink-0 text-[#8A5A00]" />
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-[#292D32]">{{ conditionSummary(condition) }}</p>
                            <p v-if="condition.description" class="text-xs text-[#858B93]">{{ condition.description }}</p>
                        </div>
                        <button v-if="configEditable" type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#B50000] hover:bg-[#F1F2F4]" title="Quitar" @click="destroyCondition(condition)">
                            <Trash2 class="h-4 w-4" />
                        </button>
                    </li>
                </ul>
                <EmptyState v-else :icon="TriangleAlert" title="Sin condiciones" description="Por ejemplo: asistencia mínima de 80 %, o aprobar la parte clínica con al menos 6." />

                <template v-if="configEditable" #footer>
                    <AdminButton variant="secondary" :icon="Plus" @click="openCondition">Agregar condición</AdminButton>
                </template>
            </AdminCard>
        </div>

        <!-- ================================= Acta ================================= -->
        <div v-if="tab === 'report'" class="grid gap-5 xl:grid-cols-3">
            <AdminCard class="xl:col-span-2" title="Acta de calificaciones" :icon="FileCheck2">
                <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-[#858B93]">Estado</dt>
                        <dd class="mt-1"><StatusBadge :value="report.status" /></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-[#858B93]">Folio</dt>
                        <dd class="mt-1 font-semibold text-[#292D32]">{{ report.folio ?? 'Se asigna al autorizar' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-[#858B93]">Versión</dt>
                        <dd class="mt-1 text-[#292D32]">{{ report.version || '—' }}</dd>
                    </div>
                    <div v-if="report.submitted_at">
                        <dt class="text-xs text-[#858B93]">Enviada</dt>
                        <dd class="mt-1 text-[#292D32]">{{ formatDateTime(report.submitted_at) }} · {{ report.submitter?.name }}</dd>
                    </div>
                    <div v-if="report.authorized_at">
                        <dt class="text-xs text-[#858B93]">Autorizada</dt>
                        <dd class="mt-1 text-[#292D32]">{{ formatDateTime(report.authorized_at) }} · {{ report.authorizer?.name }}</dd>
                    </div>
                </dl>

                <div v-if="report.status === 'captura' && issues.length" class="mt-5 rounded-xl border border-[#F1DDB0] bg-[#FDF6E7] p-4 text-sm text-[#8A5A00]">
                    <p class="mb-1 inline-flex items-center gap-1.5 font-semibold"><TriangleAlert class="h-4 w-4" /> Para enviar el acta falta:</p>
                    <ul class="list-disc pl-6">
                        <li v-for="issue in issues" :key="issue">{{ issue }}</li>
                    </ul>
                </div>

                <p v-if="pendingCorrection" class="mt-5 rounded-xl border border-[#F1DDB0] bg-[#FDF6E7] p-4 text-sm text-[#8A5A00]">
                    <strong>Corrección solicitada por {{ pendingCorrection.user?.name }}:</strong> {{ pendingCorrection.comment }}
                </p>

                <template #footer>
                    <div class="flex flex-wrap gap-3">
                        <AdminButton v-if="canCapture && report.status === 'captura'" :icon="Send" :disabled="issues.length > 0 || !capture.final" @click="openAction('submit')">
                            Enviar a Control Escolar
                        </AdminButton>
                        <span v-if="canCapture && report.status === 'captura' && !capture.final" class="self-center text-sm text-[#858B93]">
                            El acta se envía cuando Control Escolar abre la captura final.
                        </span>
                        <AdminButton v-if="canCapture && report.status === 'autorizada'" variant="secondary" :icon="Pencil" @click="openAction('request-correction')">
                            Solicitar corrección
                        </AdminButton>

                        <template v-if="canAuthorize">
                            <AdminButton v-if="report.status === 'enviada'" :icon="FileCheck2" @click="openAction('authorize')">Autorizar</AdminButton>
                            <AdminButton v-if="report.status === 'enviada'" variant="secondary" @click="openAction('return')">Devolver al docente</AdminButton>
                            <AdminButton v-if="report.status === 'correccion_solicitada'" @click="openAction('reopen')">Aprobar y reabrir</AdminButton>
                            <AdminButton v-if="report.status === 'correccion_solicitada'" variant="secondary" @click="openAction('reject_correction')">
                                Rechazar solicitud
                            </AdminButton>
                            <AdminButton v-if="report.status === 'autorizada'" variant="secondary" @click="openAction('reopen')">Reabrir acta</AdminButton>
                        </template>

                        <PrintLink :href="admin.courses.actaPdf(section.id).url" :label="report.folio ? 'Imprimir acta' : 'Vista previa del acta'" />
                    </div>
                </template>
            </AdminCard>

            <AdminCard title="Historial del acta" description="Envíos, autorizaciones y correcciones." :icon="History" :padding="false">
                <ol v-if="report.events.length" class="divide-y divide-[#E3E5E8]">
                    <li v-for="event in report.events" :key="event.id" class="px-5 py-3 sm:px-6">
                        <div class="flex items-center justify-between gap-2">
                            <StatusBadge :value="event.action" />
                            <span class="text-xs text-[#858B93]">{{ formatDateTime(event.created_at) }}</span>
                        </div>
                        <p class="mt-1 text-sm text-[#292D32]">{{ event.user?.name ?? 'Sistema' }}</p>
                        <p v-if="event.comment" class="mt-1 whitespace-pre-line text-sm text-[#525960]">{{ event.comment }}</p>
                    </li>
                </ol>
                <EmptyState v-else :icon="History" title="Sin movimientos" description="El acta todavía no se ha enviado." />
            </AdminCard>
        </div>

        <!-- Diálogo: asistencia -->
        <FormDialog
            v-model:open="attendanceDialog"
            :title="editingAttendance ? 'Editar asistencia' : 'Tomar asistencia'"
            :loading="attendanceForm.processing"
            @submit="submitAttendance"
        >
            <FormInput id="attendance_date" v-model="attendanceForm.date" type="date" label="Fecha" :error="attendanceForm.errors.date" required />
            <FormInput id="attendance_topic" v-model="attendanceForm.topic" label="Tema (opcional)" :error="attendanceForm.errors.topic" />

            <div class="md:col-span-2">
                <div class="mb-2 flex flex-wrap items-center gap-2 text-xs text-[#525960]">
                    Marcar a todos:
                    <button v-for="status in attendanceStatuses" :key="status" type="button" class="rounded-full border px-2.5 py-1" :class="statusTone[status]" @click="markAll(status)">
                        {{ label(status) }}
                    </button>
                </div>
                <ul class="max-h-[50vh] divide-y divide-[#E3E5E8] overflow-y-auto rounded-xl border border-[#E3E5E8]">
                    <li v-for="row in rows" :key="row.course_enrollment_id" class="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                        <span class="text-sm text-[#292D32]">{{ row.name }}</span>
                        <div class="flex gap-1">
                            <button
                                v-for="status in attendanceStatuses"
                                :key="status"
                                type="button"
                                class="rounded-full border px-2.5 py-1 text-xs font-semibold"
                                :class="attendanceForm.records[row.course_enrollment_id] === status ? statusTone[status] : 'border-[#E3E5E8] bg-white text-[#858B93]'"
                                @click="attendanceForm.records[row.course_enrollment_id] = status"
                            >
                                {{ label(status) }}
                            </button>
                        </div>
                    </li>
                </ul>
            </div>
        </FormDialog>

        <!-- Diálogo: criterio -->
        <FormDialog
            v-model:open="criterionDialog"
            :title="editingCriterion ? 'Editar criterio' : 'Nuevo criterio'"
            :loading="criterionForm.processing"
            @submit="submitCriterion"
        >
            <div class="md:col-span-2">
                <FormInput id="criterion_name" v-model="criterionForm.name" label="Nombre" placeholder="Ej. Exámenes" :error="criterionForm.errors.name" required />
            </div>
            <FormSelect
                id="criterion_modality"
                v-model="criterionForm.modality"
                label="Modalidad"
                :options="enumOptions(modalities)"
                :error="criterionForm.errors.modality"
                help="Teórica: exámenes, trabajos, exposiciones. Clínica: prácticas, procedimientos, competencias."
                required
            />
            <FormInput id="criterion_weight" v-model="criterionForm.weight" type="number" step="0.01" min="0" max="100" label="Porcentaje" :error="criterionForm.errors.weight" required />
        </FormDialog>

        <!-- Diálogo: evaluación -->
        <FormDialog
            v-model:open="evaluationDialog"
            :title="editingEvaluation ? 'Editar evaluación' : 'Nueva evaluación'"
            :loading="evaluationForm.processing"
            @submit="submitEvaluation"
        >
            <div class="md:col-span-2">
                <FormInput id="evaluation_name" v-model="evaluationForm.name" label="Nombre" placeholder="Ej. Examen parcial 1" :error="evaluationForm.errors.name" required />
            </div>
            <FormSelect
                id="evaluation_criterion"
                v-model="evaluationForm.evaluation_criterion_id"
                label="Criterio"
                :options="criterionOptions"
                :error="evaluationForm.errors.evaluation_criterion_id"
                required
            />
            <FormSelect id="evaluation_partial" v-model="evaluationForm.partial" label="Parcial" :options="partialOptions" :error="evaluationForm.errors.partial" required />
            <FormInput id="evaluation_date" v-model="evaluationForm.applied_at" type="date" label="Fecha (opcional)" :error="evaluationForm.errors.applied_at" />
        </FormDialog>

        <!-- Diálogo: condición -->
        <FormDialog v-model:open="conditionDialog" title="Nueva condición" :loading="conditionForm.processing" @submit="submitCondition">
            <div class="md:col-span-2">
                <FormSelect
                    id="condition_type"
                    v-model="conditionForm.type"
                    label="Tipo"
                    :options="conditionTypes.map((type) => ({ value: type, label: conditionTypeLabels[type] ?? type }))"
                    :error="conditionForm.errors.type"
                    required
                />
            </div>
            <FormSelect
                v-if="conditionForm.type === 'criterio'"
                id="condition_criterion"
                v-model="conditionForm.evaluation_criterion_id"
                label="Criterio"
                :options="criterionOptions"
                :error="conditionForm.errors.evaluation_criterion_id"
                required
            />
            <FormSelect
                v-if="conditionForm.type === 'modalidad'"
                id="condition_modality"
                v-model="conditionForm.modality"
                label="Modalidad"
                :options="enumOptions(modalities)"
                :error="conditionForm.errors.modality"
                required
            />
            <FormInput
                id="condition_minimum"
                v-model="conditionForm.minimum"
                type="number"
                step="0.1"
                min="0"
                :max="conditionForm.type === 'asistencia' ? 100 : 10"
                :label="conditionForm.type === 'asistencia' ? 'Asistencia mínima (%)' : 'Calificación mínima'"
                :error="conditionForm.errors.minimum"
                required
            />
            <div class="md:col-span-2">
                <FormInput id="condition_description" v-model="conditionForm.description" label="Nota para los alumnos (opcional)" :error="conditionForm.errors.description" />
            </div>
        </FormDialog>

        <!-- Diálogo: acciones del acta -->
        <FormDialog
            v-model:open="actionDialog"
            :title="actionInfo[currentAction].title"
            :description="actionInfo[currentAction].description"
            :submit-label="actionInfo[currentAction].submit"
            :loading="actionForm.processing"
            @submit="submitAction"
        >
            <div class="md:col-span-2">
                <FormTextarea
                    id="report_comment"
                    v-model="actionForm.comment"
                    :label="actionInfo[currentAction].required ? 'Motivo' : 'Comentario (opcional)'"
                    :rows="3"
                    :error="actionForm.errors.comment ?? reportError"
                    :required="actionInfo[currentAction].required"
                />
            </div>
        </FormDialog>
    </div>
</template>
