<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { CheckCircle2, Lock, Pencil, Send, TriangleAlert } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AdminButton from '@/components/admin/AdminButton.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormTextarea from '@/components/admin/FormTextarea.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { formatDateTime } from '@/lib/admin';
import type { ApprovalEvent } from '@/types/admin';

/**
 * Estado y acciones de algo que el docente envía y Secretaría Académica
 * aprueba (restricciones de horario del semestre, criterios de una materia).
 * Aprobado queda bloqueado: el docente solo puede reportar un error.
 */
const props = withDefaults(
    defineProps<{
        status: string;
        /** "los criterios", "las restricciones"… */
        subject: string;
        events?: ApprovalEvent[];
        /** El docente dueño puede enviar y reportar errores. */
        owner?: boolean;
        /** Secretaría Académica. */
        reviewer?: boolean;
        submitUrl?: string;
        correctionUrl?: string;
        reviewUrl?: string;
        /** Lo que falta para poder enviar. */
        issues?: string[];
        /** Oculta el historial (cuando la página ya lo muestra). */
        compact?: boolean;
    }>(),
    { events: () => [], owner: false, reviewer: false, issues: () => [], compact: false },
);

type Action = 'submit' | 'request-correction' | 'approve' | 'return' | 'reopen' | 'reject_correction';

const info = computed<Record<Action, { title: string; description: string; required: boolean; submit: string }>>(() => ({
    submit: {
        title: 'Enviar a Secretaría Académica',
        description: `Una vez enviados no podrás modificar ${props.subject}. Si Secretaría Académica los aprueba quedarán bloqueados.`,
        required: false,
        submit: 'Enviar',
    },
    'request-correction': {
        title: 'Reportar un error',
        description: `Explica en qué te equivocaste. Secretaría Académica decidirá si reabre ${props.subject} para que los corrijas.`,
        required: true,
        submit: 'Enviar reporte',
    },
    approve: {
        title: 'Aprobar',
        description: `Al aprobar ${props.subject} quedan bloqueados para el docente.`,
        required: false,
        submit: 'Aprobar',
    },
    return: {
        title: 'Devolver al docente',
        description: 'Vuelven a captura para que el docente los corrija. Indica qué debe cambiar.',
        required: true,
        submit: 'Devolver',
    },
    reopen: {
        title: 'Reabrir para corrección',
        description: 'Vuelven a captura: el docente los corrige y los envía de nuevo. Mientras tanto dejan de estar aprobados.',
        required: true,
        submit: 'Reabrir',
    },
    reject_correction: {
        title: 'Rechazar el reporte',
        description: 'Siguen aprobados y bloqueados. Indica el motivo al docente.',
        required: true,
        submit: 'Rechazar',
    },
}));

const dialog = ref(false);
const current = ref<Action>('submit');
const form = useForm({ comment: '', action: '' });

const open = (action: Action): void => {
    current.value = action;
    form.clearErrors();
    form.comment = '';
    form.action = action;
    dialog.value = true;
};

const submit = (): void => {
    const options = { preserveScroll: true, onSuccess: () => (dialog.value = false) };
    const action = current.value;

    if (action === 'submit' && props.submitUrl) {
        form.transform(({ comment }) => ({ comment })).post(props.submitUrl, options);
    } else if (action === 'request-correction' && props.correctionUrl) {
        form.transform(({ comment }) => ({ comment })).post(props.correctionUrl, options);
    } else if (props.reviewUrl) {
        form.transform((data) => data).post(props.reviewUrl, options);
    }
};

const page = usePage();
const approvalError = computed(() => (page.props.errors as Record<string, string> | undefined)?.approval);

/** Último comentario relevante para el estado actual. */
const note = computed(() => {
    const find = (actions: string[]) => props.events.find((event) => actions.includes(event.action));

    if (props.status === 'correccion_solicitada') {
        return { tone: 'warn', title: 'Error reportado por el docente', event: find(['correccion_solicitada']) };
    }

    if (props.status === 'captura') {
        const event = props.events[0];

        return event && ['devuelta', 'reabierta'].includes(event.action)
            ? { tone: 'warn', title: event.action === 'devuelta' ? 'Devueltos por Secretaría Académica' : 'Reabiertos para corrección', event }
            : undefined;
    }

    if (props.status === 'aprobada') {
        const event = props.events[0];

        return event?.action === 'correccion_rechazada' ? { tone: 'info', title: 'Reporte de error rechazado', event } : undefined;
    }

    return undefined;
});

const statusText = computed(() => {
    switch (props.status) {
        case 'enviada':
            return 'Enviados: esperan la aprobación de Secretaría Académica.';
        case 'aprobada':
            return 'Aprobados por Secretaría Académica. Están bloqueados; si hay un error, el docente lo reporta.';
        case 'correccion_solicitada':
            return 'Siguen aprobados mientras Secretaría Académica revisa el reporte de error.';
        default:
            return 'En captura: el docente los puede modificar y enviar.';
    }
});
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <StatusBadge :value="status" />
            <span class="inline-flex items-center gap-1 text-sm text-[#525960]">
                <Lock v-if="status !== 'captura'" class="h-3.5 w-3.5" />
                {{ statusText }}
            </span>
        </div>

        <div
            v-if="note?.event"
            class="rounded-xl border p-3 text-sm"
            :class="note.tone === 'warn' ? 'border-[#F1DDB0] bg-[#FDF6E7] text-[#8A5A00]' : 'border-[#E3E5E8] bg-[#F7F8FA] text-[#383D43]'"
        >
            <strong>{{ note.title }}</strong>
            <span class="text-xs"> · {{ note.event.user?.name }} · {{ formatDateTime(note.event.created_at) }}</span>
            <p v-if="note.event.comment" class="mt-1 whitespace-pre-line">{{ note.event.comment }}</p>
        </div>

        <div v-if="owner && status === 'captura' && issues.length" class="rounded-xl border border-[#F1DDB0] bg-[#FDF6E7] p-3 text-sm text-[#8A5A00]">
            <p class="mb-1 inline-flex items-center gap-1.5 font-semibold"><TriangleAlert class="h-4 w-4" /> Para enviar falta:</p>
            <ul class="list-disc pl-6">
                <li v-for="issue in issues" :key="issue">{{ issue }}</li>
            </ul>
        </div>

        <p v-if="approvalError" class="rounded-xl border border-[#F3C7C7] bg-[#FBEBEB] p-3 text-sm text-[#B50000]">{{ approvalError }}</p>

        <div class="flex flex-wrap gap-2">
            <template v-if="owner">
                <AdminButton v-if="status === 'captura' && submitUrl" :icon="Send" :disabled="issues.length > 0" @click="open('submit')">
                    Enviar a Secretaría Académica
                </AdminButton>
                <AdminButton v-if="status === 'aprobada' && correctionUrl" variant="secondary" :icon="Pencil" @click="open('request-correction')">
                    Reportar un error
                </AdminButton>
            </template>

            <template v-if="reviewer && reviewUrl">
                <AdminButton v-if="status === 'enviada'" :icon="CheckCircle2" @click="open('approve')">Aprobar</AdminButton>
                <AdminButton v-if="status === 'enviada'" variant="secondary" @click="open('return')">Devolver</AdminButton>
                <AdminButton v-if="status === 'correccion_solicitada'" @click="open('reopen')">Reabrir para corrección</AdminButton>
                <AdminButton v-if="status === 'correccion_solicitada'" variant="secondary" @click="open('reject_correction')">Rechazar reporte</AdminButton>
                <AdminButton v-if="status === 'aprobada'" variant="secondary" @click="open('reopen')">Reabrir</AdminButton>
            </template>
        </div>

        <details v-if="!compact && events.length" class="text-sm">
            <summary class="cursor-pointer text-xs font-semibold text-[#525960]">Historial ({{ events.length }})</summary>
            <ol class="mt-2 flex flex-col gap-2 border-l border-[#E3E5E8] pl-3">
                <li v-for="event in events" :key="event.id">
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusBadge :value="event.action" />
                        <span class="text-xs text-[#858B93]">{{ event.user?.name ?? 'Sistema' }} · {{ formatDateTime(event.created_at) }}</span>
                    </div>
                    <p v-if="event.comment" class="mt-0.5 whitespace-pre-line text-[#525960]">{{ event.comment }}</p>
                </li>
            </ol>
        </details>

        <FormDialog
            v-model:open="dialog"
            :title="info[current].title"
            :description="info[current].description"
            :submit-label="info[current].submit"
            :loading="form.processing"
            @submit="submit"
        >
            <div class="md:col-span-2">
                <FormTextarea
                    id="approval_comment"
                    v-model="form.comment"
                    :label="info[current].required ? 'Motivo' : 'Comentario (opcional)'"
                    :rows="3"
                    :error="form.errors.comment ?? approvalError"
                    :required="info[current].required"
                />
            </div>
        </FormDialog>
    </div>
</template>
