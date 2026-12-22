<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { CalendarClock, CheckCircle2, ClipboardCheck, Clock, FileUp, TriangleAlert, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AcademicHistoryCard from '@/components/admin/AcademicHistoryCard.vue';
import AdminButton from '@/components/admin/AdminButton.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormTextarea from '@/components/admin/FormTextarea.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import PrintLink from '@/components/admin/PrintLink.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import WeeklySchedule from '@/components/admin/WeeklySchedule.vue';
import { formatDate, formatDateTime, fullName, label } from '@/lib/admin';
import admin from '@/routes/admin';
import type { AcademicHistoryData, Days, PersonName, ScheduleBlock } from '@/types/admin';

interface Schedule {
    id: number;
    day_of_week: number;
    start_time: string;
    end_time: string;
    space: { code: string; name: string } | null;
}

interface Section {
    id: number;
    subject: { id: number; code: string; name: string; credits?: number | null };
    teacher: { people: PersonName } | null;
    schedules: Schedule[];
}

interface Group {
    id: number;
    code: string;
    period_number: number;
    capacity: number | null;
    students_count: number;
    cohort: { academic_program: { name: string } | null } | null;
    class_sections: Section[];
}

interface Course {
    id: number;
    type: string;
    status: string;
    final_grade: number | null;
    class_section: Section & { group: { code: string } };
}

const props = defineProps<{
    hasProfile: boolean;
    enrollment: { academic_program: { name: string }; cohort: { name: string } | null } | null;
    period: {
        id: number;
        name: string;
        enrollment_starts_at: string | null;
        enrollment_ends_at: string | null;
        enrollment_slot_minutes: number;
    } | null;
    usesSlots: boolean;
    slot: { starts_at: string; ends_at: string; average: number | null } | null;
    canSelect: boolean;
    blocker: string | null;
    currentGroupId: number | null;
    request: {
        id: number;
        status: string;
        requires_commitment: boolean;
        submitted_at: string | null;
        review_notes: string | null;
        payment_reference: string | null;
        payment_date: string | null;
        group: { id: number; code: string } | null;
        documents: Record<string, boolean>;
        required: string[];
        accepts_documents: boolean;
    } | null;
    owed: { subject: string; attempts: number }[];
    intersemestral: Record<string, string[]>;
    groups: Group[];
    courses: Course[];
    days: Days;
    history: AcademicHistoryData | null;
}>();

const page = usePage();
const groupError = computed(() => (page.props.errors as Record<string, string> | undefined)?.group);

const full = (group: Group): boolean => group.capacity !== null && group.students_count >= group.capacity;

const blocks = (sections: Section[]): ScheduleBlock[] =>
    sections.flatMap((section) =>
        section.schedules.map((schedule) => ({
            id: schedule.id,
            day_of_week: schedule.day_of_week,
            start_time: schedule.start_time,
            end_time: schedule.end_time,
            title: section.subject.name,
            subtitle: section.teacher ? fullName(section.teacher.people) : 'Sin docente',
            meta: schedule.space?.code,
            colorKey: section.subject.id,
        })),
    );

const preview = ref<number | null>(null);

/* --------------------- Elegir grupo y declarar --------------------- */

const chosen = ref<Group | null>(null);
const selectDialog = ref(false);

const owedText = props.owed.map((owed) => `${owed.subject} (${owed.attempts} ${owed.attempts === 1 ? 'vez' : 'veces'})`).join(', ');

const selectForm = useForm({
    owes_subjects: props.owed.length > 0,
    owed_subjects_detail: owedText,
    advanced_intersemestral: (props.intersemestral.adelanto ?? []).length > 0,
    advanced_detail: (props.intersemestral.adelanto ?? []).join(', '),
    regularized_intersemestral: (props.intersemestral.regularizacion ?? []).length > 0,
    regularized_detail: (props.intersemestral.regularizacion ?? []).join(', '),
    third_opportunity: props.owed.some((owed) => owed.attempts >= 2),
});

const openSelect = (group: Group): void => {
    chosen.value = group;
    selectForm.clearErrors();
    selectDialog.value = true;
};

const submitSelect = (): void => {
    if (!chosen.value) {
        return;
    }

    selectForm.post(admin.myEnrollment.select(chosen.value.id).url, {
        preserveScroll: true,
        onSuccess: () => (selectDialog.value = false),
    });
};

const questions = [
    { key: 'owes_subjects', detail: 'owed_subjects_detail', text: '¿Adeudas alguna materia de un semestre anterior?', help: '¿Qué materia o materias adeudas y cuántas veces la has llevado?' },
    { key: 'advanced_intersemestral', detail: 'advanced_detail', text: '¿Adelantaste materias en intersemestral?', help: '¿Cuál materia o materias adelantaste?' },
    { key: 'regularized_intersemestral', detail: 'regularized_detail', text: '¿Regularizaste alguna materia en intersemestral?', help: '¿Cuál materia o materias regularizaste?' },
] as const;

/* ------------------------------ Documentos ------------------------------ */

const documentHelp: Record<string, string> = {
    receipt: 'Imagen de tu recibo de cuota interna. En el mismo recibo escribe el grupo al que te inscribes.',
    schedule_letter: 'Descarga la carta, llénala con tinta azul, fírmala y súbela.',
    commitment: 'Es tu tercera oportunidad en una materia: sube la carta compromiso firmada con tu identificación y la de tu testigo, de preferencia en un solo PDF.',
};

const uploading = ref<string | null>(null);

const upload = (document: string, event: Event): void => {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (!file) {
        return;
    }

    router.post(admin.myEnrollment.upload(document).url, { file }, {
        forceFormData: true,
        preserveScroll: true,
        onStart: () => (uploading.value = document),
        onFinish: () => {
            uploading.value = null;
            (event.target as HTMLInputElement).value = '';
        },
    });
};

const fileError = computed(() => (page.props.errors as Record<string, string> | undefined)?.file);

const courseSections = computed(() => props.courses.map((course) => course.class_section));

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Inscripción y calificaciones', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Inscripción y calificaciones" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Inscripción y calificaciones"
            :description="enrollment ? `${enrollment.academic_program.name}${enrollment.cohort ? ` · Generación ${enrollment.cohort.name}` : ''}` : 'Elige tu grupo y consulta tu carga e historial académico.'"
            section="Académico"
            :icon="ClipboardCheck"
        />

        <AdminCard v-if="!hasProfile" title="Sin expediente de alumno" :icon="ClipboardCheck">
            <p class="text-sm text-[#525960]">Tu cuenta no está ligada a un expediente de alumno. Pide a Control Escolar que la vincule.</p>
        </AdminCard>

        <template v-else>
            <!-- Inscripción del periodo -->
            <AdminCard
                :title="period ? `Inscripción ${period.name}` : 'Sin periodo'"
                :description="
                    usesSlots
                        ? `Turnos de ${period?.enrollment_slot_minutes} minutos, por promedio: el mejor promedio elige primero.`
                        : period?.enrollment_starts_at
                          ? `Selección de grupo del ${formatDate(period.enrollment_starts_at)} al ${formatDate(period.enrollment_ends_at)}`
                          : 'Control Escolar todavía no abre la inscripción.'
                "
                :icon="Users"
            >
                <div v-if="slot && !request" class="mb-4 flex items-start gap-3 rounded-xl border border-[#E3E5E8] bg-[#F7F8FA] p-4">
                    <Clock class="mt-0.5 h-5 w-5 shrink-0 text-[#B50000]" />
                    <div class="text-sm text-[#525960]">
                        <p class="font-semibold text-[#292D32]">Tu turno: {{ formatDateTime(slot.starts_at) }} a {{ formatDateTime(slot.ends_at).slice(-5) }}</p>
                        <p>Tienes {{ period?.enrollment_slot_minutes }} minutos para elegir grupo.<template v-if="slot.average !== null"> Promedio considerado: {{ slot.average }}.</template></p>
                        <p class="mt-1 text-xs">Una vez inscrito no podrás cambiar de grupo. Asegúrate de que es el grupo correcto.</p>
                    </div>
                </div>

                <p v-if="groupError" class="mb-4 rounded-xl border border-[#EEC7C7] bg-[#FBEBEB] p-4 text-sm text-[#910000]">{{ groupError }}</p>

                <p v-if="!enrollment" class="text-sm text-[#525960]">No tienes una inscripción activa a un programa.</p>

                <p v-else-if="blocker && !request" class="flex items-start gap-2 rounded-xl border border-[#F1DDB0] bg-[#FDF6E7] p-4 text-sm text-[#8A5A00]">
                    <TriangleAlert class="mt-0.5 h-4 w-4 shrink-0" /> {{ blocker }}
                </p>

                <p v-if="owed.length && !request" class="mt-3 text-sm text-[#B50000]">
                    Materias que adeudas según tu historial: {{ owedText }}.
                </p>

                <div v-if="enrollment && groups.length" class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <div
                        v-for="group in groups"
                        :key="group.id"
                        class="flex flex-col gap-3 rounded-2xl border p-4"
                        :class="group.id === currentGroupId ? 'border-[#187744] bg-[#E2F3E8]/40' : 'border-[#E3E5E8]'"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="text-lg font-semibold text-[#292D32]">Grupo {{ group.code }}</p>
                                <p class="text-xs text-[#858B93]">Semestre {{ group.period_number }} · {{ group.class_sections.length }} materias</p>
                            </div>
                            <span v-if="group.id === currentGroupId" class="inline-flex items-center gap-1 text-sm font-semibold text-[#187744]">
                                <CheckCircle2 class="h-4 w-4" /> Tu grupo
                            </span>
                        </div>

                        <p class="text-sm" :class="full(group) ? 'font-semibold text-[#B50000]' : 'text-[#525960]'">
                            <template v-if="group.capacity !== null">
                                {{ full(group) ? 'Sin lugares' : `${group.capacity - group.students_count} lugares disponibles de ${group.capacity}` }}
                            </template>
                            <template v-else>{{ group.students_count }} inscritos</template>
                        </p>

                        <ul class="flex flex-col gap-1 text-xs text-[#525960]">
                            <li v-for="section in group.class_sections" :key="section.id">
                                <span class="font-semibold text-[#292D32]">{{ section.subject.name }}</span>
                                · {{ section.teacher ? fullName(section.teacher.people) : 'Sin docente' }}
                            </li>
                        </ul>

                        <div class="mt-auto flex flex-wrap gap-2">
                            <AdminButton v-if="canSelect" :disabled="full(group)" @click="openSelect(group)">Inscribirme en este grupo</AdminButton>
                            <AdminButton variant="secondary" @click="preview = preview === group.id ? null : group.id">
                                {{ preview === group.id ? 'Ocultar horario' : 'Ver horario' }}
                            </AdminButton>
                        </div>
                    </div>
                </div>

                <template v-for="group in groups" :key="`preview-${group.id}`">
                    <div v-if="preview === group.id" class="mt-5">
                        <p class="mb-2 text-sm font-semibold text-[#292D32]">Horario del grupo {{ group.code }}</p>
                        <WeeklySchedule :blocks="blocks(group.class_sections)" :days="days" />
                    </div>
                </template>

                <EmptyState v-if="enrollment && !groups.length" :icon="Users" title="Sin grupos" description="Todavía no hay grupos de tu generación en este periodo." />
            </AdminCard>

            <!-- Documentos de la inscripción -->
            <AdminCard
                v-if="request"
                :title="`Documentos de tu inscripción · Grupo ${request.group?.code ?? ''}`"
                :description="request.submitted_at ? `Inscrito el ${formatDateTime(request.submitted_at)}` : ''"
                :icon="FileUp"
            >
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    <StatusBadge :value="request.status" />
                    <span v-if="request.status === 'en_revision'" class="text-sm text-[#525960]">Control Escolar está revisando tus documentos.</span>
                    <span v-if="request.status === 'validada'" class="text-sm text-[#187744]">
                        Tu inscripción está completa.<template v-if="request.payment_reference"> Pago registrado: folio {{ request.payment_reference }}.</template>
                    </span>
                </div>

                <p v-if="request.review_notes && request.status === 'con_observaciones'" class="mb-4 rounded-xl border border-[#EEC7C7] bg-[#FBEBEB] p-4 text-sm text-[#910000]">
                    <strong>Observaciones de Control Escolar:</strong> {{ request.review_notes }}
                </p>

                <p v-if="fileError" class="mb-4 text-sm text-[#B50000]">{{ fileError }}</p>

                <ul class="flex flex-col gap-3">
                    <li v-for="document in request.required" :key="document" class="flex flex-wrap items-center gap-3 rounded-xl border border-[#E3E5E8] p-4">
                        <CheckCircle2 v-if="request.documents[document]" class="h-5 w-5 shrink-0 text-[#187744]" />
                        <FileUp v-else class="h-5 w-5 shrink-0 text-[#858B93]" />

                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-[#292D32]">{{ label(document) }}</p>
                            <p class="text-xs text-[#858B93]">{{ documentHelp[document] }}</p>
                            <a
                                v-if="request.documents[document]"
                                :href="admin.enrollmentRequests.document({ enrollmentRequest: request.id, document }).url"
                                target="_blank"
                                class="text-xs font-semibold text-[#B50000] hover:underline"
                            >
                                Ver archivo cargado
                            </a>
                        </div>

                        <PrintLink v-if="document === 'schedule_letter'" :href="admin.myEnrollment.scheduleLetter().url" label="Descargar carta" />

                        <label
                            v-if="request.accepts_documents"
                            class="inline-flex min-h-12 cursor-pointer items-center gap-2 rounded-full border border-[#B50000] bg-[#B50000] px-5 text-[13px] font-semibold text-white hover:bg-white hover:text-[#292D32]"
                        >
                            <FileUp class="h-4 w-4" />
                            {{ uploading === document ? 'Subiendo...' : request.documents[document] ? 'Reemplazar' : 'Subir archivo' }}
                            <input type="file" class="hidden" accept="image/*,.pdf" :disabled="uploading !== null" @change="upload(document, $event)" />
                        </label>
                    </li>
                </ul>

                <p class="mt-3 text-xs text-[#858B93]">Imagen o PDF, máximo 10 MB por archivo.</p>
            </AdminCard>

            <!-- Carga académica del periodo -->
            <AdminCard
                title="Mi carga académica"
                :description="period ? `Materias que cursas en ${period.name}` : ''"
                :icon="CalendarClock"
                :padding="false"
            >
                <table v-if="courses.length" class="w-full border-collapse text-left text-sm">
                    <thead class="bg-[#F7F8FA] text-xs font-semibold uppercase tracking-wide text-[#383D43]">
                        <tr>
                            <th class="px-5 py-3 sm:px-6">Materia</th>
                            <th class="px-5 py-3 sm:px-6">Grupo</th>
                            <th class="px-5 py-3 sm:px-6">Docente</th>
                            <th class="px-5 py-3 sm:px-6">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E3E5E8]">
                        <tr v-for="course in courses" :key="course.id">
                            <td class="px-5 py-3 sm:px-6">
                                <p class="font-semibold text-[#292D32]">{{ course.class_section.subject.name }}</p>
                                <p class="text-xs text-[#858B93]">
                                    {{ course.class_section.subject.code }}<template v-if="course.type === 'recursamiento'"> · Recursamiento</template>
                                </p>
                            </td>
                            <td class="px-5 py-3 text-[#525960] sm:px-6">{{ course.class_section.group.code }}</td>
                            <td class="px-5 py-3 text-[#525960] sm:px-6">
                                {{ course.class_section.teacher ? fullName(course.class_section.teacher.people) : 'Sin docente' }}
                            </td>
                            <td class="px-5 py-3 sm:px-6">
                                <StatusBadge :value="course.status" />
                                <span v-if="course.final_grade !== null" class="ml-2 font-semibold text-[#292D32]">{{ Number(course.final_grade) }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else :icon="CalendarClock" title="Sin materias" description="Tu carga se genera al elegir grupo." />

                <div v-if="courses.length" class="border-t border-[#E3E5E8] p-5 sm:p-6">
                    <WeeklySchedule :blocks="blocks(courseSections)" :days="days" />
                </div>
            </AdminCard>

            <!-- Historial académico -->
            <AcademicHistoryCard v-if="history" :history="history" :pdf-href="admin.myEnrollment.historyPdf().url" />
        </template>

        <!-- Diálogo: inscribirse y declarar -->
        <FormDialog
            v-model:open="selectDialog"
            :title="`Inscribirme en el grupo ${chosen?.code ?? ''}`"
            description="Una vez inscrito no podrás cambiar de grupo ni volver a inscribirte en este periodo."
            submit-label="Confirmar inscripción"
            :loading="selectForm.processing"
            @submit="submitSelect"
        >
            <div v-for="question in questions" :key="question.key" class="md:col-span-2">
                <p class="mb-2 text-sm font-semibold text-[#292D32]">{{ question.text }} <span class="text-red-500">*</span></p>
                <div class="flex gap-2">
                    <button
                        v-for="option in [true, false]"
                        :key="String(option)"
                        type="button"
                        class="rounded-full border px-4 py-1.5 text-sm font-semibold"
                        :class="selectForm[question.key] === option ? 'border-[#B50000] bg-[#B50000] text-white' : 'border-[#E3E5E8] bg-white text-[#383D43]'"
                        @click="selectForm[question.key] = option"
                    >
                        {{ option ? 'Sí' : 'No' }}
                    </button>
                </div>
                <div v-if="selectForm[question.key]" class="mt-3">
                    <FormTextarea
                        :id="question.detail"
                        v-model="selectForm[question.detail]"
                        :label="question.help"
                        :rows="2"
                        :error="selectForm.errors[question.detail]"
                        required
                    />
                </div>
            </div>

            <div class="md:col-span-2">
                <label class="flex items-start gap-2 text-sm text-[#292D32]">
                    <input v-model="selectForm.third_opportunity" type="checkbox" class="mt-1" />
                    <span>Es mi tercera oportunidad en alguna materia (tendrás que subir la carta compromiso con identificaciones).</span>
                </label>
            </div>

            <p v-if="groupError" class="text-sm text-[#B50000] md:col-span-2">{{ groupError }}</p>
        </FormDialog>
    </div>
</template>
