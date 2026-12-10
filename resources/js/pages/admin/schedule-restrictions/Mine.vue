<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CalendarClock, Copy, History, Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AdminButton from '@/components/admin/AdminButton.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import ApprovalPanel from '@/components/admin/ApprovalPanel.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import FormTextarea from '@/components/admin/FormTextarea.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { confirmDelete, formatDate, formatTime } from '@/lib/admin';
import admin from '@/routes/admin';
import type { ApprovalEvent, Days, Option } from '@/types/admin';

interface Block {
    id: number;
    day_of_week: number;
    start_time: string;
    end_time: string;
    reason: string | null;
}

interface Period {
    id: number;
    name: string;
    starts_at: string | null;
    ends_at: string | null;
}

interface RestrictionSet {
    id: number;
    status: string;
    blocks: Block[];
    approval_events: ApprovalEvent[];
}

const props = defineProps<{
    hasProfile: boolean;
    periods: Period[];
    period: Period | null;
    set: RestrictionSet | null;
    canCopy: boolean;
    history: { id: number; status: string; blocks_count: number; academic_period: Option | null }[];
    registered: { id: number; day_of_week: number; start_time: string; end_time: string; academic_period: Option | null }[];
    days: Days;
}>();

const status = computed(() => props.set?.status ?? 'captura');
const editable = computed(() => status.value === 'captura');
const blocks = computed(() => props.set?.blocks ?? []);

const changePeriod = (id: number | null): void => {
    router.get(admin.myRestrictions.index().url, { academic_period_id: id }, { preserveScroll: true });
};

const dialog = ref(false);
const editing = ref<Block | null>(null);
const form = useForm({
    academic_period_id: null as number | null,
    day_of_week: 1 as number | null,
    start_time: '08:00',
    end_time: '12:00',
    reason: '',
});

const open = (block: Block | null = null): void => {
    editing.value = block;
    form.clearErrors();
    form.academic_period_id = props.period?.id ?? null;
    form.day_of_week = block?.day_of_week ?? 1;
    form.start_time = block ? formatTime(block.start_time) : '08:00';
    form.end_time = block ? formatTime(block.end_time) : '12:00';
    form.reason = block?.reason ?? '';
    dialog.value = true;
};

const submit = (): void => {
    const options = { preserveScroll: true, onSuccess: () => (dialog.value = false) };

    if (editing.value) {
        form.put(admin.myRestrictions.update(editing.value.id).url, options);
    } else {
        form.post(admin.myRestrictions.store().url, options);
    }
};

const remove = (block: Block): void => {
    confirmDelete('¿Eliminar horario?', 'Se quitará de tus restricciones del semestre.', admin.myRestrictions.destroy(block.id).url, { preserveState: true });
};

const copyPrevious = (): void => {
    if (props.period) {
        router.post(admin.myRestrictions.copy(props.period.id).url, {}, { preserveScroll: true });
    }
};

const dayOptions = computed(() => Object.entries(props.days).map(([value, name]) => ({ value: Number(value), label: name })));
const periodOptions = computed(() =>
    props.periods.map((period) => ({ value: period.id, label: `${period.name}${period.starts_at ? ` (inicia ${formatDate(period.starts_at)})` : ''}` })),
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Mis restricciones de horario', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Mis restricciones de horario" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Mis restricciones de horario"
            description="Al inicio de cada semestre indica los días y horas en que puedes dar clase y el motivo, y envíalos a Secretaría Académica. Ya aprobados quedan bloqueados y son los que se respetan al armar los horarios; si te equivocaste, reporta el error."
            section="Académico"
            :icon="CalendarClock"
        />

        <AdminCard v-if="!hasProfile" title="Sin expediente de docente" :icon="CalendarClock">
            <p class="text-sm text-[#525960]">Tu cuenta no está ligada a un expediente de docente.</p>
        </AdminCard>

        <AdminCard v-else-if="!period" title="Sin semestres abiertos" :icon="CalendarClock">
            <p class="text-sm text-[#525960]">No hay semestres vigentes o próximos. Control Escolar debe darlos de alta.</p>
        </AdminCard>

        <template v-else>
            <div class="max-w-md">
                <FormSelect id="period_filter" :model-value="period.id" label="Semestre" :options="periodOptions" @update:model-value="changePeriod($event as number)" />
            </div>

            <div class="grid gap-5 xl:grid-cols-3">
                <AdminCard class="xl:col-span-2" :title="`Horarios en que puedo dar clase · ${period.name}`" :icon="CalendarClock" :padding="false">
                    <ul v-if="blocks.length" class="divide-y divide-[#E3E5E8]">
                        <li v-for="block in blocks" :key="block.id" class="flex flex-wrap items-start gap-3 px-5 py-3 sm:px-6">
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-[#292D32]">{{ days[block.day_of_week] }} {{ formatTime(block.start_time) }}–{{ formatTime(block.end_time) }}</p>
                                <p v-if="block.reason" class="text-sm text-[#525960]">{{ block.reason }}</p>
                            </div>
                            <div v-if="editable" class="flex gap-1">
                                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#383D43] hover:bg-[#F1F2F4]" title="Editar" @click="open(block)">
                                    <Pencil class="h-4 w-4" />
                                </button>
                                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#B50000] hover:bg-[#F1F2F4]" title="Eliminar" @click="remove(block)">
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </div>
                        </li>
                    </ul>
                    <EmptyState
                        v-else
                        :icon="CalendarClock"
                        title="Sin restricciones para este semestre"
                        description="Si no registras restricciones (o no se aprueban), se te puede programar a cualquier hora."
                    />

                    <template v-if="editable" #footer>
                        <div class="flex flex-wrap gap-3">
                            <AdminButton :icon="Plus" @click="open()">Agregar horario</AdminButton>
                            <AdminButton v-if="canCopy && !blocks.length" variant="secondary" :icon="Copy" @click="copyPrevious">Copiar del semestre anterior</AdminButton>
                        </div>
                    </template>
                </AdminCard>

                <div class="flex flex-col gap-5">
                    <AdminCard title="Aprobación" :icon="ShieldCheck">
                        <ApprovalPanel
                            :status="status"
                            subject="tus restricciones"
                            :events="set?.approval_events ?? []"
                            owner
                            :submit-url="set ? admin.restrictionSets.submit(set.id).url : undefined"
                            :correction-url="set ? admin.restrictionSets.requestCorrection(set.id).url : undefined"
                            :issues="blocks.length ? [] : ['Agrega al menos un horario.']"
                        />
                    </AdminCard>

                    <AdminCard v-if="history.length" title="Mis semestres" :icon="History" :padding="false">
                        <ul class="divide-y divide-[#E3E5E8]">
                            <li v-for="item in history" :key="item.id" class="flex items-center justify-between gap-2 px-5 py-3 text-sm sm:px-6">
                                <span class="text-[#292D32]">{{ item.academic_period?.name }} <span class="text-xs text-[#858B93]">· {{ item.blocks_count }} horarios</span></span>
                                <StatusBadge :value="item.status" />
                            </li>
                        </ul>
                    </AdminCard>

                    <AdminCard v-if="registered.length" title="Registradas por administración" description="Se capturaron en tu expediente y ya aplican." :icon="CalendarClock" :padding="false">
                        <ul class="divide-y divide-[#E3E5E8]">
                            <li v-for="item in registered" :key="item.id" class="px-5 py-3 text-sm text-[#292D32] sm:px-6">
                                {{ days[item.day_of_week] }} {{ formatTime(item.start_time) }}–{{ formatTime(item.end_time) }}
                                <span class="text-xs text-[#858B93]">· {{ item.academic_period?.name ?? 'Todos los periodos' }}</span>
                            </li>
                        </ul>
                    </AdminCard>
                </div>
            </div>
        </template>

        <FormDialog
            v-model:open="dialog"
            :title="editing ? 'Editar horario' : 'Agregar horario'"
            description="Un bloque por cada día y horario en que puedes dar clase."
            :loading="form.processing"
            @submit="submit"
        >
            <FormSelect id="day" v-model="form.day_of_week" label="Día" :options="dayOptions" :error="form.errors.day_of_week" required />
            <div />
            <FormInput id="start" v-model="form.start_time" type="time" label="Desde" :error="form.errors.start_time" required />
            <FormInput id="end" v-model="form.end_time" type="time" label="Hasta" :error="form.errors.end_time" required />
            <div class="md:col-span-2">
                <FormTextarea id="reason" v-model="form.reason" label="Motivo" :rows="2" :error="form.errors.reason ?? form.errors.academic_period_id ?? (form.errors as Record<string, string>).approval" required />
            </div>
        </FormDialog>
    </div>
</template>
