<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CalendarClock, CheckCircle2, ClipboardCheck, FileText, Pencil, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AdminButton from '@/components/admin/AdminButton.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FilterSelect from '@/components/admin/FilterSelect.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormTextarea from '@/components/admin/FormTextarea.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { enumOptions, formatDate, formatDateTime, fullName, label, recordOptions, toDateTimeInput, todayInput } from '@/lib/admin';
import admin from '@/routes/admin';
import type { Option, PersonName } from '@/types/admin';

interface Student {
    id: number;
    registration_number: string;
    people: PersonName;
}

interface Slot {
    id: number;
    starts_at: string;
    average: number | null;
    position: number;
    student: Student;
    enrolled: boolean;
}

interface EnrollmentRequestRow {
    id: number;
    status: string;
    owes_subjects: boolean;
    owed_subjects_detail: string | null;
    advanced_intersemestral: boolean;
    advanced_detail: string | null;
    regularized_intersemestral: boolean;
    regularized_detail: string | null;
    requires_commitment: boolean;
    submitted_at: string | null;
    documents_submitted_at: string | null;
    reviewed_at: string | null;
    review_notes: string | null;
    payment_reference: string | null;
    payment_date: string | null;
    payment_amount: string | null;
    student: Student;
    group: { id: number; code: string } | null;
    reviewer: { id: number; name: string } | null;
    documents: Record<string, boolean>;
}

const props = defineProps<{
    period: { id: number; name: string; enrollment_slot_minutes: number } | null;
    periods: Option[];
    requests: EnrollmentRequestRow[];
    slots: Slot[];
    eligible: number;
    statuses: string[];
    filters: { status?: string };
}>();

const tab = ref<'requests' | 'slots'>(props.slots.length ? 'requests' : 'slots');

const periodId = ref(props.period ? String(props.period.id) : '');
const status = ref(props.filters.status ?? '');

const reload = (): void => {
    router.get(admin.enrollments.index().url, { academic_period_id: periodId.value || undefined, status: status.value || undefined }, { preserveScroll: true });
};

/* ------------------------------- Turnos ------------------------------- */

const generateDialog = ref(false);
const generateForm = useForm({
    starts_on: todayInput(),
    day_start: '09:00',
    day_end: '14:00',
    per_slot: 5,
    slot_minutes: props.period?.enrollment_slot_minutes ?? 20,
    skip_weekends: true,
    recalculate: false,
});

const submitGenerate = (): void => {
    if (!props.period) {
        return;
    }

    generateForm.post(admin.enrollments.slots.generate(props.period.id).url, {
        preserveScroll: true,
        onSuccess: () => (generateDialog.value = false),
    });
};

const slotDialog = ref(false);
const editingSlot = ref<Slot | null>(null);
const slotForm = useForm({ starts_at: '', average: '' as string | number | null });

const openSlot = (slot: Slot): void => {
    editingSlot.value = slot;
    slotForm.clearErrors();
    slotForm.starts_at = toDateTimeInput(slot.starts_at);
    slotForm.average = slot.average;
    slotDialog.value = true;
};

const submitSlot = (): void => {
    if (!editingSlot.value) {
        return;
    }

    slotForm.put(admin.enrollmentSlots.update(editingSlot.value.id).url, {
        preserveScroll: true,
        onSuccess: () => (slotDialog.value = false),
    });
};

/** Turnos agrupados por hora de inicio. */
const slotGroups = computed(() => {
    const groups: { time: string; slots: Slot[] }[] = [];

    for (const slot of props.slots) {
        const last = groups[groups.length - 1];

        if (last && last.time === slot.starts_at) {
            last.slots.push(slot);
        } else {
            groups.push({ time: slot.starts_at, slots: [slot] });
        }
    }

    return groups;
});

/* ----------------------------- Solicitudes ----------------------------- */

const reviewDialog = ref(false);
const reviewing = ref<EnrollmentRequestRow | null>(null);
const reviewForm = useForm({ action: 'validate', review_notes: '', payment_reference: '', payment_date: '', payment_amount: '' });

const openReview = (row: EnrollmentRequestRow, action: 'validate' | 'observe'): void => {
    reviewing.value = row;
    reviewForm.clearErrors();
    reviewForm.action = action;
    reviewForm.review_notes = action === 'observe' ? (row.review_notes ?? '') : '';
    reviewForm.payment_reference = row.payment_reference ?? '';
    reviewForm.payment_date = row.payment_date ?? todayInput();
    reviewForm.payment_amount = row.payment_amount ?? '';
    reviewDialog.value = true;
};

const submitReview = (): void => {
    if (!reviewing.value) {
        return;
    }

    reviewForm.post(admin.enrollmentRequests.review(reviewing.value.id).url, {
        preserveScroll: true,
        onSuccess: () => (reviewDialog.value = false),
    });
};

const documentUrl = (row: EnrollmentRequestRow, document: string): string =>
    admin.enrollmentRequests.document({ enrollmentRequest: row.id, document }).url;

const requiredDocuments = (row: EnrollmentRequestRow): string[] =>
    row.requires_commitment ? ['receipt', 'schedule_letter', 'commitment'] : ['receipt', 'schedule_letter'];

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Inscripciones', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Inscripciones" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Inscripciones"
            description="Calendario de inscripciones por promedio (el mejor promedio elige grupo primero) y revisión de las solicitudes y documentos de los alumnos."
            section="Control Escolar"
            :icon="ClipboardCheck"
        />

        <div class="flex flex-wrap items-center gap-3">
            <div class="w-64">
                <FilterSelect v-model="periodId" placeholder="Selecciona un periodo" :options="recordOptions(periods)" @change="reload" />
            </div>

            <button
                v-for="item in [{ key: 'requests', label: `Solicitudes (${requests.length})` }, { key: 'slots', label: `Turnos (${slots.length})` }] as const"
                :key="item.key"
                type="button"
                class="rounded-full border px-4 py-2 text-sm font-semibold"
                :class="tab === item.key ? 'border-[#B50000] bg-[#B50000] text-white' : 'border-[#E3E5E8] bg-white text-[#383D43] hover:bg-[#F1F2F4]'"
                @click="tab = item.key"
            >
                {{ item.label }}
            </button>
        </div>

        <AdminCard v-if="!period" title="Sin periodo" :icon="ClipboardCheck">
            <p class="text-sm text-[#525960]">Selecciona un periodo.</p>
        </AdminCard>

        <!-- ============================== Turnos ============================== -->
        <AdminCard
            v-else-if="tab === 'slots'"
            title="Calendario de inscripciones"
            :description="`${slots.length} alumnos con turno de ${eligible} que pueden inscribirse · turnos de ${period.enrollment_slot_minutes} minutos`"
            :icon="CalendarClock"
            :padding="false"
        >
            <div v-if="slotGroups.length" class="divide-y divide-[#E3E5E8]">
                <div v-for="group in slotGroups" :key="group.time" class="px-5 py-3 sm:px-6">
                    <p class="mb-2 text-sm font-semibold text-[#B50000]">{{ formatDateTime(group.time) }}</p>
                    <ul class="flex flex-col gap-1.5">
                        <li v-for="slot in group.slots" :key="slot.id" class="flex items-center gap-3 text-sm">
                            <span class="w-14 text-right font-semibold text-[#292D32]">{{ slot.average ?? '—' }}</span>
                            <span class="flex-1 text-[#292D32]">
                                {{ fullName(slot.student.people) }} <span class="text-xs text-[#858B93]">{{ slot.student.registration_number }}</span>
                            </span>
                            <CheckCircle2 v-if="slot.enrolled" class="h-4 w-4 text-[#187744]" title="Ya se inscribió" />
                            <button type="button" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-[#383D43] hover:bg-[#F1F2F4]" title="Cambiar turno" @click="openSlot(slot)">
                                <Pencil class="h-4 w-4" />
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <EmptyState
                v-else
                :icon="CalendarClock"
                title="Sin turnos"
                description="Genera el calendario: los alumnos se ordenan por promedio y se reparten en turnos por día y hora. Sin turnos, la inscripción sigue las fechas del periodo."
            />

            <template #footer>
                <AdminButton :icon="CalendarClock" @click="generateDialog = true">
                    {{ slots.length ? 'Volver a generar turnos' : 'Generar turnos' }}
                </AdminButton>
            </template>
        </AdminCard>

        <!-- ============================ Solicitudes ============================ -->
        <template v-else>
            <div class="w-64">
                <FilterSelect v-model="status" placeholder="Cualquier estado" :options="enumOptions(statuses)" @change="reload" />
            </div>

            <AdminCard v-if="!requests.length" :padding="false">
                <EmptyState :icon="Users" title="Sin solicitudes" description="Aquí aparecen los alumnos que ya eligieron grupo." />
            </AdminCard>

            <AdminCard v-for="row in requests" :key="row.id" :padding="false">
                <div class="flex flex-wrap items-start gap-4 px-5 py-4 sm:px-6">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-[#292D32]">
                            {{ fullName(row.student.people) }}
                            <span class="text-xs font-normal text-[#858B93]">{{ row.student.registration_number }}</span>
                        </p>
                        <p class="text-sm text-[#525960]">
                            Grupo {{ row.group?.code ?? '—' }} · Inscrito {{ formatDateTime(row.submitted_at) }}
                        </p>

                        <dl class="mt-2 grid gap-1 text-sm text-[#525960]">
                            <div v-if="row.owes_subjects"><dt class="inline font-semibold text-[#B50000]">Adeuda:</dt> {{ row.owed_subjects_detail }}</div>
                            <div v-if="row.advanced_intersemestral"><dt class="inline font-semibold">Adelantó:</dt> {{ row.advanced_detail }}</div>
                            <div v-if="row.regularized_intersemestral"><dt class="inline font-semibold">Regularizó:</dt> {{ row.regularized_detail }}</div>
                            <div v-if="row.requires_commitment" class="font-semibold text-[#B50000]">Tercera oportunidad: requiere carta compromiso.</div>
                        </dl>

                        <div class="mt-3 flex flex-wrap gap-2">
                            <template v-for="document in requiredDocuments(row)" :key="document">
                                <a
                                    v-if="row.documents[document]"
                                    :href="documentUrl(row, document)"
                                    target="_blank"
                                    class="inline-flex items-center gap-1.5 rounded-full border border-[#E3E5E8] px-3 py-1 text-xs font-semibold text-[#383D43] hover:bg-[#F1F2F4]"
                                >
                                    <FileText class="h-3.5 w-3.5" /> {{ label(document) }}
                                </a>
                                <span v-else class="inline-flex items-center gap-1.5 rounded-full border border-dashed border-[#EEC7C7] px-3 py-1 text-xs text-[#B50000]">
                                    Falta: {{ label(document) }}
                                </span>
                            </template>
                        </div>

                        <p v-if="row.payment_reference" class="mt-2 text-xs text-[#187744]">
                            <strong>Pago:</strong> folio {{ row.payment_reference }} · {{ formatDate(row.payment_date) }}<template v-if="row.payment_amount"> · ${{ row.payment_amount }}</template>
                        </p>
                        <p v-if="row.review_notes" class="mt-2 text-xs text-[#8A5A00]">Observaciones: {{ row.review_notes }}</p>
                        <p v-if="row.reviewer" class="mt-1 text-xs text-[#858B93]">Revisó {{ row.reviewer.name }} · {{ formatDateTime(row.reviewed_at) }}</p>
                    </div>

                    <div class="flex flex-col items-end gap-2">
                        <StatusBadge :value="row.status" />
                        <div class="flex gap-2">
                            <AdminButton v-if="row.status !== 'validada'" variant="secondary" @click="openReview(row, 'observe')">Observaciones</AdminButton>
                            <AdminButton v-if="row.status === 'en_revision'" @click="openReview(row, 'validate')">Validar</AdminButton>
                        </div>
                    </div>
                </div>
            </AdminCard>
        </template>

        <!-- Diálogo: generar turnos -->
        <FormDialog
            v-model:open="generateDialog"
            title="Generar calendario de inscripciones"
            description="Se ordena a los alumnos por promedio general, de mayor a menor (sin calificaciones al final, por matrícula). Se reemplazan los turnos actuales."
            submit-label="Generar"
            :loading="generateForm.processing"
            @submit="submitGenerate"
        >
            <FormInput id="starts_on" v-model="generateForm.starts_on" type="date" label="Primer día" :error="generateForm.errors.starts_on" required />
            <FormInput id="per_slot" v-model="generateForm.per_slot" type="number" min="1" label="Alumnos por turno" :error="generateForm.errors.per_slot" required />
            <FormInput id="day_start" v-model="generateForm.day_start" type="time" label="Hora de inicio de cada día" :error="generateForm.errors.day_start" required />
            <FormInput id="day_end" v-model="generateForm.day_end" type="time" label="Hora de término de cada día" :error="generateForm.errors.day_end" required />
            <FormInput id="slot_minutes" v-model="generateForm.slot_minutes" type="number" min="5" label="Minutos por turno" :error="generateForm.errors.slot_minutes" required />
            <div class="flex flex-col gap-2 text-sm text-[#292D32]">
                <label class="flex items-center gap-2"><input v-model="generateForm.skip_weekends" type="checkbox" /> Saltar sábados y domingos</label>
                <label class="flex items-center gap-2"><input v-model="generateForm.recalculate" type="checkbox" /> Recalcular promedios (descarta los capturados a mano)</label>
            </div>
        </FormDialog>

        <!-- Diálogo: cambiar turno -->
        <FormDialog v-model:open="slotDialog" :title="`Turno de ${editingSlot ? fullName(editingSlot.student.people) : ''}`" :loading="slotForm.processing" @submit="submitSlot">
            <FormInput id="slot_starts_at" v-model="slotForm.starts_at" type="datetime-local" label="Fecha y hora" :error="slotForm.errors.starts_at" required />
            <FormInput
                id="slot_average"
                v-model="slotForm.average"
                type="number"
                step="0.01"
                min="0"
                max="10"
                label="Promedio"
                help="Si cambias promedios, vuelve a generar los turnos para reordenar."
                :error="slotForm.errors.average"
            />
        </FormDialog>

        <!-- Diálogo: revisión -->
        <FormDialog
            v-model:open="reviewDialog"
            :title="reviewForm.action === 'validate' ? 'Validar inscripción' : 'Regresar con observaciones'"
            :description="
                reviewForm.action === 'validate'
                    ? 'Revisa el recibo y la carta. Captura el folio del ticket o ficha de pago pagada para aprobar la inscripción.'
                    : 'El alumno podrá volver a subir sus documentos.'
            "
            :submit-label="reviewForm.action === 'validate' ? 'Aprobar inscripción' : 'Enviar observaciones'"
            :loading="reviewForm.processing"
            @submit="submitReview"
        >
            <template v-if="reviewForm.action === 'validate'">
                <FormInput
                    id="payment_reference"
                    v-model="reviewForm.payment_reference"
                    label="Folio del ticket o ficha pagada"
                    :error="reviewForm.errors.payment_reference"
                    required
                />
                <FormInput id="payment_date" v-model="reviewForm.payment_date" type="date" label="Fecha de pago" :error="reviewForm.errors.payment_date" required />
                <FormInput
                    id="payment_amount"
                    v-model="reviewForm.payment_amount"
                    type="number"
                    step="0.01"
                    min="0"
                    label="Monto (opcional)"
                    :error="reviewForm.errors.payment_amount"
                />
            </template>
            <div class="md:col-span-2">
                <FormTextarea
                    id="review_notes"
                    v-model="reviewForm.review_notes"
                    :label="reviewForm.action === 'validate' ? 'Comentario (opcional)' : 'Qué debe corregir'"
                    :rows="3"
                    :error="reviewForm.errors.review_notes"
                    :required="reviewForm.action === 'observe'"
                />
            </div>
        </FormDialog>
    </div>
</template>
