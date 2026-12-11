<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { CalendarClock, Lock, Pencil, Play, RotateCcw } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AdminButton from '@/components/admin/AdminButton.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import { formatDateTime, toDateTimeInput } from '@/lib/admin';
import admin from '@/routes/admin';
import type { CaptureWindow, GradeCaptureState } from '@/types/admin';

const props = defineProps<{
    capture: GradeCaptureState;
}>();

const stateTone: Record<CaptureWindow['state'], string> = {
    abierto: 'border-[#BFE3CD] bg-[#EAF6EF] text-[#187744]',
    programado: 'border-[#F1DDB0] bg-[#FDF6E7] text-[#8A5A00]',
    cerrado: 'border-[#E3E5E8] bg-[#F1F2F4] text-[#525960]',
};

const stateLabel: Record<CaptureWindow['state'], string> = {
    abierto: 'Abierta',
    programado: 'Programada',
    cerrado: 'Cerrada',
};

/** Una fila por parcial y la captura final, existan o no. */
const rows = computed(() => {
    const keys: (number | null)[] = [...props.capture.partials, null];

    for (const window of props.capture.windows) {
        if (!keys.includes(window.partial)) {
            keys.splice(keys.length - 1, 0, window.partial);
        }
    }

    return keys.map((partial) => ({
        partial,
        label: partial === null ? 'Captura final' : `Parcial ${partial}`,
        help: partial === null ? 'Todos los parciales y el envío del acta' : 'Solo las calificaciones de este parcial',
        window: props.capture.windows.find((window) => window.partial === partial) ?? null,
    }));
});

const dialog = ref(false);
const editing = ref<CaptureWindow | null>(null);
const form = useForm({ partial: 'final' as string, opens_at: '', closes_at: '' });

const partialOptions = computed(() => [
    ...props.capture.partials.map((partial) => ({ value: String(partial), label: `Parcial ${partial}` })),
    { value: 'final', label: 'Captura final (todos los parciales y el acta)' },
]);

/** Al reactivar una captura cerrada, su nombre (para el título del diálogo). */
const reopening = ref<string | null>(null);

const open = (partial: number | null, window: CaptureWindow | null = null): void => {
    editing.value = window && window.state !== 'cerrado' ? window : null;
    reopening.value = props.capture.windows.find((item) => item.partial === partial && item.state === 'cerrado')?.label ?? null;
    form.clearErrors();
    form.partial = partial === null ? 'final' : String(partial);
    form.opens_at = editing.value ? toDateTimeInput(editing.value.opens_at) : '';
    form.closes_at = editing.value ? toDateTimeInput(editing.value.closes_at) : '';
    dialog.value = true;
};

const submit = (): void => {
    const options = { preserveScroll: true, onSuccess: () => (dialog.value = false) };

    if (editing.value) {
        form.transform((data) => ({ opens_at: data.opens_at || null, closes_at: data.closes_at || null }))
            .put(admin.gradeCapture.update(editing.value.id).url, options);

        return;
    }

    form.transform((data) => ({
        partial: data.partial === 'final' ? null : Number(data.partial),
        opens_at: data.opens_at || null,
        closes_at: data.closes_at || null,
    })).post(admin.gradeCapture.store(props.capture.period.id).url, options);
};

const close = (window: CaptureWindow): void => {
    if (!confirm(`¿Cerrar la captura de ${window.label}? Los docentes ya no podrán guardar esas calificaciones.`)) {
        return;
    }

    router.post(admin.gradeCapture.close(window.id).url, {}, { preserveScroll: true });
};
</script>

<template>
    <AdminCard
        title="Periodos de captura de calificaciones"
        :description="`${capture.period.name}. El docente solo guarda calificaciones de un parcial con su captura abierta, y envía el acta con la captura final abierta. Las actas devueltas o reabiertas se pueden corregir aunque la captura esté cerrada.`"
        :icon="CalendarClock"
        :padding="false"
    >
        <div class="divide-y divide-[#E3E5E8]">
            <div v-for="row in rows" :key="row.partial ?? 'final'" class="flex flex-wrap items-center gap-3 px-5 py-3 sm:px-6">
                <div class="min-w-48 flex-1">
                    <p class="font-semibold text-[#292D32]">{{ row.label }}</p>
                    <p class="text-xs text-[#858B93]">{{ row.help }}</p>
                </div>

                <div class="min-w-56 flex-1 text-xs text-[#525960]">
                    <template v-if="!row.window">Sin activar</template>
                    <template v-else-if="row.window.state === 'cerrado'">
                        Cerrada {{ formatDateTime(row.window.closed_at ?? row.window.closes_at) }}<template v-if="row.window.closer"> por {{ row.window.closer.name }}</template>
                    </template>
                    <template v-else>
                        <template v-if="row.window.state === 'programado'">Abre {{ formatDateTime(row.window.opens_at) }}</template>
                        <template v-else>Abierta desde {{ formatDateTime(row.window.opens_at ?? row.window.opened_at) }}</template>
                        · {{ row.window.closes_at ? `cierra ${formatDateTime(row.window.closes_at)}` : 'sin fecha de cierre' }}
                    </template>
                </div>

                <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold" :class="row.window ? stateTone[row.window.state] : stateTone.cerrado">
                    {{ row.window ? stateLabel[row.window.state] : 'Cerrada' }}
                </span>

                <div v-if="capture.canManage" class="flex gap-2">
                    <template v-if="row.window && row.window.state !== 'cerrado'">
                        <AdminButton variant="secondary" :icon="Pencil" @click="open(row.partial, row.window)">Fechas</AdminButton>
                        <AdminButton variant="danger" :icon="Lock" @click="close(row.window)">Cerrar</AdminButton>
                    </template>
                    <!-- Cerrada: se vuelve a abrir con el mismo botón; si ya estuvo abierta dice "Reactivar". -->
                    <AdminButton v-else :icon="row.window ? RotateCcw : Play" @click="open(row.partial)">{{ row.window ? 'Reactivar' : 'Activar' }}</AdminButton>
                </div>
            </div>
        </div>
    </AdminCard>

    <FormDialog
        v-model:open="dialog"
        :title="editing ? `Fechas de la captura: ${editing.label}` : reopening ? `Reactivar captura: ${reopening}` : 'Activar captura de calificaciones'"
        description="Sin fecha de inicio se abre en este momento. Sin fecha de cierre queda abierta hasta que la cierres."
        :loading="form.processing"
        :submit-label="editing ? 'Guardar' : reopening ? 'Reactivar' : 'Activar'"
        @submit="submit"
    >
        <FormSelect v-if="!editing && !reopening" id="capture_partial" v-model="form.partial" label="Qué se captura" :options="partialOptions" :error="form.errors.partial" required />
        <FormInput id="capture_opens_at" v-model="form.opens_at" type="datetime-local" label="Abre (opcional)" :error="form.errors.opens_at" />
        <FormInput id="capture_closes_at" v-model="form.closes_at" type="datetime-local" label="Cierra (opcional)" :error="form.errors.closes_at" />
    </FormDialog>
</template>
