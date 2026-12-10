<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CalendarCheck } from 'lucide-vue-next';

import AdminCard from '@/components/admin/AdminCard.vue';
import AdminLink from '@/components/admin/AdminLink.vue';
import ApprovalPanel from '@/components/admin/ApprovalPanel.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Pagination from '@/components/admin/Pagination.vue';
import { formatDateTime, formatTime, fullName, label, recordOptions } from '@/lib/admin';
import admin from '@/routes/admin';
import type { ApprovalEvent, Days, Option, Paginated, PersonName } from '@/types/admin';

interface RestrictionSet {
    id: number;
    status: string;
    submitted_at: string | null;
    teacher: { id: number; people: PersonName } | null;
    academic_period: Option | null;
    blocks: { id: number; day_of_week: number; start_time: string; end_time: string; reason: string | null }[];
    approval_events: ApprovalEvent[];
}

const props = defineProps<{
    sets: Paginated<RestrictionSet>;
    counts: Record<string, number>;
    statuses: string[];
    filters: { status: string; academic_period_id: number | null };
    periods: Option[];
    days: Days;
}>();

const filter = (changes: Partial<typeof props.filters>): void => {
    router.get(admin.scheduleRestrictions.index().url, { ...props.filters, ...changes }, { preserveScroll: true });
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Restricciones de horario', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Restricciones de horario" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Restricciones de horario"
            description="Cada docente envía al inicio del semestre los días y horas en que puede dar clase. Al aprobarlas quedan bloqueadas y se respetan al armar los horarios; si el docente reporta un error, decide si las reabres."
            section="Secretaría Académica"
            :icon="CalendarCheck"
        />

        <div class="flex flex-wrap items-end gap-3">
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="status in statuses"
                    :key="status"
                    type="button"
                    class="rounded-full border px-4 py-2 text-sm font-semibold"
                    :class="filters.status === status ? 'border-[#B50000] bg-[#B50000] text-white' : 'border-[#E3E5E8] bg-white text-[#383D43] hover:bg-[#F1F2F4]'"
                    @click="filter({ status })"
                >
                    {{ label(status) }} ({{ counts[status] ?? 0 }})
                </button>
            </div>
            <div class="ml-auto w-64">
                <FormSelect
                    id="period"
                    :model-value="filters.academic_period_id"
                    label="Semestre"
                    placeholder="Todos"
                    :options="recordOptions(periods)"
                    nullable
                    @update:model-value="filter({ academic_period_id: ($event as number | null) ?? null })"
                />
            </div>
        </div>

        <AdminCard :padding="false">
            <ul v-if="sets.data.length" class="divide-y divide-[#E3E5E8]">
                <li v-for="set in sets.data" :key="set.id" class="grid gap-4 px-5 py-4 sm:px-6 lg:grid-cols-2">
                    <div class="min-w-0">
                        <p class="font-semibold text-[#292D32]">
                            <AdminLink v-if="set.teacher" :href="admin.teachers.show(set.teacher.id).url" class="hover:underline">
                                {{ fullName(set.teacher.people) }}
                            </AdminLink>
                            <span class="text-xs font-normal text-[#858B93]"> · {{ set.academic_period?.name }}</span>
                        </p>
                        <p v-if="set.submitted_at" class="text-xs text-[#858B93]">Enviadas {{ formatDateTime(set.submitted_at) }}</p>
                        <ul class="mt-2 flex flex-col gap-1.5">
                            <li v-for="block in set.blocks" :key="block.id" class="text-sm">
                                <span class="font-semibold text-[#292D32]">{{ days[block.day_of_week] }} {{ formatTime(block.start_time) }}–{{ formatTime(block.end_time) }}</span>
                                <span v-if="block.reason" class="text-[#525960]"> · {{ block.reason }}</span>
                            </li>
                        </ul>
                    </div>
                    <ApprovalPanel
                        :status="set.status"
                        subject="las restricciones"
                        :events="set.approval_events"
                        reviewer
                        :review-url="admin.restrictionSets.review(set.id).url"
                    />
                </li>
            </ul>
            <EmptyState v-else :icon="CalendarCheck" title="Sin restricciones" :description="`No hay restricciones en estado ${label(filters.status).toLowerCase()}.`" />
        </AdminCard>

        <Pagination :links="sets.links" />
    </div>
</template>
