<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plus, Truck } from 'lucide-vue-next';

import DataTable from '@/components/admin/DataTable.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FilterChip from '@/components/admin/FilterChip.vue';
import FilterSelect from '@/components/admin/FilterSelect.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import TableActions from '@/components/admin/TableActions.vue';
import { filterValue, useIndexFilters } from '@/composables/useIndexFilters';
import { confirmDelete, enumOptions, formatDate, fullName, label } from '@/lib/admin';
import admin from '@/routes/admin';
import type { Paginated, PersonName } from '@/types/admin';

interface Brigade {
    id: number;
    title: string;
    type: string;
    status: string;
    date: string;
    place: string;
    municipality: string | null;
    mobile_unit: boolean;
    people_reached: number | null;
    patients_attended: number | null;
    students_count: number;
    coordinator: { people: PersonName } | null;
}

const props = defineProps<{
    brigades: Paginated<Brigade>;
    totals: { brigades: number; people: number; patients: number };
    filters: { search?: string; status?: string; type?: string; year?: string };
    years: number[];
    types: string[];
    statuses: string[];
}>();

const { filters, hasFilters, submit, clear } = useIndexFilters(() => admin.brigades.index().url, {
    search: filterValue(props.filters.search),
    status: filterValue(props.filters.status),
    type: filterValue(props.filters.type),
    year: filterValue(props.filters.year),
});

const yearOptions = props.years.map((year) => ({ value: String(year), label: String(year) }));

const destroy = (brigade: Brigade): void => {
    confirmDelete('¿Eliminar brigada?', `Se eliminará "${brigade.title}".`, admin.brigades.destroy(brigade.id).url);
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Brigadas extramuros', href: admin.brigades.index() },
        ],
    },
});
</script>

<template>
    <Head title="Brigadas extramuros" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Brigadas extramuros"
            description="Pláticas y atención de salud bucal en escuelas, colonias y fraccionamientos, con la Unidad Móvil Dental."
            section="Clínicas"
            :icon="Truck"
            :action-icon="Plus"
            action-label="Nueva brigada"
            :action-href="admin.brigades.create().url"
        />

        <!-- Totales de las brigadas realizadas (con los filtros aplicados). -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border border-[#E3E5E8] bg-white p-5">
                <p class="text-sm text-[#858B93]">Brigadas realizadas</p>
                <p class="mt-1 text-2xl font-bold text-[#292D32]">{{ totals.brigades }}</p>
            </div>
            <div class="rounded-2xl border border-[#E3E5E8] bg-white p-5">
                <p class="text-sm text-[#858B93]">Personas en pláticas</p>
                <p class="mt-1 text-2xl font-bold text-[#292D32]">{{ totals.people.toLocaleString('es-MX') }}</p>
            </div>
            <div class="rounded-2xl border border-[#E3E5E8] bg-white p-5">
                <p class="text-sm text-[#858B93]">Pacientes atendidos</p>
                <p class="mt-1 text-2xl font-bold text-[#292D32]">{{ totals.patients.toLocaleString('es-MX') }}</p>
            </div>
        </div>

        <DataTable
            v-model:search="filters.search"
            :pagination="brigades"
            :is-empty="brigades.data.length === 0"
            :empty-colspan="5"
            search-placeholder="Buscar por nombre, lugar o municipio..."
            :has-filters="hasFilters"
            @search="submit"
            @clear-filters="clear"
        >
            <template #filters>
                <FilterSelect v-model="filters.status" placeholder="Todos los estados" :options="enumOptions(statuses)" @change="submit" />
                <FilterSelect v-model="filters.type" placeholder="Todos los tipos" :options="enumOptions(types)" @change="submit" />
                <FilterSelect v-model="filters.year" placeholder="Todos los años" :options="yearOptions" @change="submit" />
            </template>

            <template #active-filters>
                <FilterChip v-if="filters.search">Búsqueda: {{ filters.search }}</FilterChip>
                <FilterChip v-if="filters.status">Estado: {{ label(filters.status) }}</FilterChip>
                <FilterChip v-if="filters.type">Tipo: {{ label(filters.type) }}</FilterChip>
                <FilterChip v-if="filters.year">Año: {{ filters.year }}</FilterChip>
            </template>

            <template #table-head>
                <tr>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Brigada</th>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Fecha</th>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Resultados</th>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Estado</th>
                    <th class="px-5 py-4 text-right font-semibold text-[#383D43] sm:px-6">Acciones</th>
                </tr>
            </template>

            <template #table-body>
                <tr v-for="brigade in brigades.data" :key="brigade.id" class="transition-colors hover:bg-[#F4F5F6]">
                    <td class="px-5 py-4 sm:px-6">
                        <p class="font-semibold text-[#292D32]">{{ brigade.title }}</p>
                        <p class="mt-0.5 text-xs text-[#858B93]">
                            {{
                                [
                                    label(brigade.type),
                                    [brigade.place, brigade.municipality].filter(Boolean).join(', '),
                                    brigade.mobile_unit ? 'Unidad Móvil' : null,
                                    brigade.coordinator ? fullName(brigade.coordinator.people) : null,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </p>
                    </td>
                    <td class="px-5 py-4 text-[#525960] sm:px-6">{{ formatDate(brigade.date) }}</td>
                    <td class="px-5 py-4 text-sm text-[#525960] sm:px-6">
                        <template v-if="brigade.status === 'realizada'">
                            {{ brigade.people_reached ?? 0 }} en pláticas · {{ brigade.patients_attended ?? 0 }} pacientes
                        </template>
                        <span v-else class="text-[#858B93]">—</span>
                        <p class="text-xs text-[#858B93]">{{ brigade.students_count }} alumnos</p>
                    </td>
                    <td class="px-5 py-4 sm:px-6"><StatusBadge :value="brigade.status" /></td>

                    <TableActions
                        :view-url="admin.brigades.show(brigade.id).url"
                        :edit-url="admin.brigades.edit(brigade.id).url"
                        item-name="brigada"
                        @delete="destroy(brigade)"
                    />
                </tr>
            </template>

            <template #empty>
                <EmptyState :icon="Truck" title="No se encontraron brigadas" :description="hasFilters ? 'Prueba con otros filtros.' : 'Todavía no hay brigadas registradas.'" />
            </template>
        </DataTable>
    </div>
</template>
