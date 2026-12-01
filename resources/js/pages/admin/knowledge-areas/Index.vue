<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { BookOpen, Pencil, Plus } from 'lucide-vue-next';
import { ref } from 'vue';

import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import FilterChip from '@/components/admin/FilterChip.vue';
import FormDialog from '@/components/admin/FormDialog.vue';
import FormInput from '@/components/admin/FormInput.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import TableActions from '@/components/admin/TableActions.vue';
import { filterValue, useIndexFilters } from '@/composables/useIndexFilters';
import { confirmDelete } from '@/lib/admin';
import { can } from '@/lib/permissions';
import admin from '@/routes/admin';
import type { Paginated } from '@/types/admin';

interface KnowledgeArea {
    id: number;
    name: string;
    is_active: boolean;
    teachers_count: number;
}

const props = defineProps<{
    areas: Paginated<KnowledgeArea>;
    filters: { search?: string };
}>();

const { filters, hasFilters, submit: search, clear } = useIndexFilters(
    () => admin.knowledgeAreas.index().url,
    { search: filterValue(props.filters.search) },
);

const dialogOpen = ref(false);
const editing = ref<KnowledgeArea | null>(null);

const form = useForm({
    name: '',
    is_active: true,
});

const openCreate = (): void => {
    editing.value = null;
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
};

const openEdit = (area: KnowledgeArea): void => {
    editing.value = area;
    form.clearErrors();
    form.name = area.name;
    form.is_active = area.is_active;
    dialogOpen.value = true;
};

const submit = (): void => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    };

    if (editing.value) {
        form.put(admin.knowledgeAreas.update(editing.value.id).url, options);
    } else {
        form.post(admin.knowledgeAreas.store().url, options);
    }
};

const destroy = (area: KnowledgeArea): void => {
    confirmDelete(
        '¿Eliminar área?',
        `Se eliminará "${area.name}" y se quitará de los docentes que la tengan.`,
        admin.knowledgeAreas.destroy(area.id).url,
        { preserveState: true },
    );
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Áreas de conocimiento', href: admin.knowledgeAreas.index() },
        ],
    },
});
</script>

<template>
    <Head title="Áreas de conocimiento" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            title="Áreas de conocimiento"
            description="Catálogo de áreas que se asignan a docentes y especialistas."
            section="Docentes"
            :icon="BookOpen"
            :action-icon="Plus"
            action-label="Nueva área"
            @action="openCreate"
        />

        <DataTable
            v-model:search="filters.search"
            :pagination="areas"
            :is-empty="areas.data.length === 0"
            :empty-colspan="4"
            search-placeholder="Buscar por nombre..."
            :has-filters="hasFilters"
            @search="search"
            @clear-filters="clear"
        >
            <template #active-filters>
                <FilterChip v-if="filters.search">Búsqueda: {{ filters.search }}</FilterChip>
            </template>

            <template #table-head>
                <tr>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Área</th>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Docentes</th>
                    <th class="px-5 py-4 font-semibold text-[#383D43] sm:px-6">Estado</th>
                    <th class="px-5 py-4 text-right font-semibold text-[#383D43] sm:px-6">Acciones</th>
                </tr>
            </template>

            <template #table-body>
                <tr v-for="area in areas.data" :key="area.id" class="transition-colors hover:bg-[#F4F5F6]">
                    <td class="px-5 py-4 font-semibold text-[#292D32] sm:px-6">{{ area.name }}</td>
                    <td class="px-5 py-4 text-[#525960] sm:px-6">{{ area.teachers_count }}</td>
                    <td class="px-5 py-4 sm:px-6"><StatusBadge :value="area.is_active" /></td>

                    <TableActions
                        :show-view="false"
                        :show-edit="false"
                        item-name="área"
                        permission="knowledge-areas"
                        @delete="destroy(area)"
                    >
                        <!-- Editar abre el diálogo, no otra página -->
                        <button
                            v-if="can('knowledge-areas.edit')"
                            type="button"
                            title="Editar área"
                            aria-label="Editar área"
                            class="inline-flex h-9 items-center justify-center gap-1.5 rounded-full border border-[#E3E5E8] bg-white px-3 text-xs font-semibold text-[#383D43] transition-colors duration-[250ms] ease-in-out hover:border-[#B8BEC6] hover:bg-[#F1F2F4] hover:text-[#292D32] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#B50000] focus-visible:outline-offset-2 motion-reduce:transition-none"
                            @click="openEdit(area)"
                        >
                            <Pencil :size="15" :stroke-width="1.8" />
                            <span>Editar</span>
                        </button>
                    </TableActions>
                </tr>
            </template>

            <template #empty>
                <EmptyState
                    :icon="BookOpen"
                    title="No se encontraron áreas"
                    :description="hasFilters ? 'Prueba con otra búsqueda.' : 'Agrega la primera área de conocimiento.'"
                />
            </template>
        </DataTable>

        <FormDialog
            v-model:open="dialogOpen"
            :title="editing ? 'Editar área' : 'Nueva área'"
            :loading="form.processing"
            @submit="submit"
        >
            <div class="md:col-span-2">
                <FormInput
                    id="area_name"
                    v-model="form.name"
                    label="Nombre"
                    placeholder="Ej. Biomateriales"
                    :error="form.errors.name"
                    required
                />
            </div>

            <div class="md:col-span-2">
                <ActiveSwitch id="area_active" v-model="form.is_active" label="Área activa" />
            </div>
        </FormDialog>
    </div>
</template>
