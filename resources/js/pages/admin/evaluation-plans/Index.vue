<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ListChecks, TriangleAlert } from 'lucide-vue-next';
import { ref } from 'vue';

import AdminCard from '@/components/admin/AdminCard.vue';
import AdminLink from '@/components/admin/AdminLink.vue';
import ApprovalPanel from '@/components/admin/ApprovalPanel.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Pagination from '@/components/admin/Pagination.vue';
import { formatDateTime, fullName, label, recordOptions } from '@/lib/admin';
import admin from '@/routes/admin';
import type { ApprovalEvent, Option, Paginated, PersonName } from '@/types/admin';

interface Section {
    id: number;
    partials: number;
    subject: { id: number; code: string; name: string };
    group: {
        id: number;
        code: string;
        period_number: number;
        academic_period: Option | null;
        cohort: { academic_program: { name: string; code: string } | null } | null;
    };
    teacher: { people: PersonName } | null;
    criteria: { id: number; name: string; modality: string; weight: number }[];
    condition_summaries: string[];
    evaluation_plan: {
        status: string;
        submitted_at: string | null;
        submitter: { name: string } | null;
        approval_events: ApprovalEvent[];
    } | null;
}

const props = defineProps<{
    sections: Paginated<Section>;
    counts: Record<string, number>;
    statuses: string[];
    filters: { status: string; academic_period_id: number | null; search?: string };
    periods: Option[];
}>();

const search = ref(props.filters.search ?? '');

const filter = (changes: Partial<typeof props.filters>): void => {
    router.get(admin.evaluationPlans.index().url, { ...props.filters, search: search.value || undefined, ...changes }, { preserveScroll: true });
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Criterios de evaluación', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Criterios de evaluación" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Criterios de evaluación"
            description="Cada docente define por materia sus criterios, porcentajes, parciales y condiciones para tener derecho. Al aprobarlos quedan bloqueados; si el docente reporta un error, decide si los reabres."
            section="Secretaría Académica"
            :icon="ListChecks"
        />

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

        <form class="grid gap-3 sm:grid-cols-[1fr_16rem]" @submit.prevent="filter({})">
            <FormInput id="search" v-model="search" label="Buscar" placeholder="Materia, docente o grupo (Enter)" />
            <FormSelect
                id="period"
                :model-value="filters.academic_period_id"
                label="Periodo"
                placeholder="Vigente y próximos"
                :options="recordOptions(periods)"
                nullable
                @update:model-value="filter({ academic_period_id: ($event as number | null) ?? null })"
            />
        </form>

        <AdminCard :padding="false">
            <ul v-if="sections.data.length" class="divide-y divide-[#E3E5E8]">
                <li v-for="section in sections.data" :key="section.id" class="grid gap-4 px-5 py-4 sm:px-6 lg:grid-cols-2">
                    <div class="min-w-0">
                        <p class="font-semibold text-[#292D32]">
                            <AdminLink :href="admin.courses.show(section.id).url" class="hover:underline">{{ section.subject.name }}</AdminLink>
                        </p>
                        <p class="text-xs text-[#858B93]">
                            {{ section.subject.code }} · Grupo {{ section.group.code }} · {{ section.group.academic_period?.name }} ·
                            {{ section.group.cohort?.academic_program?.name }} ·
                            {{ section.teacher ? fullName(section.teacher.people) : 'Sin docente' }}
                        </p>
                        <p v-if="section.evaluation_plan?.submitted_at" class="text-xs text-[#858B93]">
                            Enviados {{ formatDateTime(section.evaluation_plan.submitted_at) }}
                        </p>

                        <ul v-if="section.criteria.length" class="mt-2 flex flex-wrap gap-2">
                            <li v-for="criterion in section.criteria" :key="criterion.id" class="rounded-full border border-[#E3E5E8] bg-white px-3 py-1 text-xs text-[#383D43]">
                                {{ criterion.name }} · {{ label(criterion.modality) }} · <strong>{{ Number(criterion.weight) }} %</strong>
                            </li>
                        </ul>
                        <p v-else class="mt-2 text-xs italic text-[#858B93]">Sin criterios capturados.</p>
                        <p class="mt-1 text-xs text-[#525960]">{{ section.partials }} {{ section.partials === 1 ? 'parcial' : 'parciales' }}</p>
                        <ul v-if="section.condition_summaries.length" class="mt-1 flex flex-col gap-0.5">
                            <li v-for="condition in section.condition_summaries" :key="condition" class="inline-flex items-center gap-1 text-xs text-[#8A5A00]">
                                <TriangleAlert class="h-3.5 w-3.5" /> {{ condition }}
                            </li>
                        </ul>
                    </div>
                    <ApprovalPanel
                        :status="section.evaluation_plan?.status ?? 'captura'"
                        subject="los criterios"
                        :events="section.evaluation_plan?.approval_events ?? []"
                        reviewer
                        :review-url="admin.courses.plan.review(section.id).url"
                    />
                </li>
            </ul>
            <EmptyState v-else :icon="ListChecks" title="Sin materias" :description="`No hay materias con criterios en estado ${label(filters.status).toLowerCase()}.`" />
        </AdminCard>

        <Pagination :links="sections.links" />
    </div>
</template>
