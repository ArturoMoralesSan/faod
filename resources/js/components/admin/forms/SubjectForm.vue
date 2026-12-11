<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { BookOpen, Hash, Lightbulb } from 'lucide-vue-next';

import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import AdminCard from '@/components/admin/AdminCard.vue';
import AdminLink from '@/components/admin/AdminLink.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormTextarea from '@/components/admin/FormTextarea.vue';
import admin from '@/routes/admin';
import type { Option } from '@/types/admin';
import type { SubjectFormData } from '@/types/forms';

const props = defineProps<{
    form: InertiaForm<SubjectFormData>;
    knowledgeAreas: Option[];
}>();

const toggleArea = (id: number): void => {
    const ids = props.form.knowledge_area_ids;
    props.form.knowledge_area_ids = ids.includes(id)
        ? ids.filter((value) => value !== id)
        : [...ids, id];
};
</script>

<template>
    <AdminCard
        title="Información de la asignatura"
        description="Las asignaturas se organizan por semestre dentro de cada plan académico."
        :icon="BookOpen"
    >
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <FormInput
                id="name"
                v-model="form.name"
                label="Nombre"
                placeholder="Ej. Biomecánica ortodóncica"
                :icon="BookOpen"
                :error="form.errors.name"
                required
            />

            <FormInput
                id="code"
                v-model="form.code"
                label="Clave"
                placeholder="Ej. ORT-101"
                :icon="Hash"
                :error="form.errors.code"
                required
            />

            <FormInput
                id="credits"
                v-model="form.credits"
                type="number"
                step="0.01"
                min="0"
                label="Créditos"
                :error="form.errors.credits"
            />

            <div class="grid grid-cols-2 gap-5">
                <FormInput
                    id="theory_hours"
                    v-model="form.theory_hours"
                    type="number"
                    min="0"
                    label="Horas teoría"
                    :error="form.errors.theory_hours"
                />

                <FormInput
                    id="practice_hours"
                    v-model="form.practice_hours"
                    type="number"
                    min="0"
                    label="Horas práctica"
                    :error="form.errors.practice_hours"
                />
            </div>

            <div class="md:col-span-2">
                <FormTextarea
                    id="description"
                    v-model="form.description"
                    label="Descripción"
                    :error="form.errors.description"
                    :rows="3"
                />
            </div>

            <div class="md:col-span-2">
                <ActiveSwitch
                    v-model="form.is_active"
                    label="Asignatura activa"
                    :error="form.errors.is_active"
                />
            </div>
        </div>
    </AdminCard>

    <AdminCard
        title="Quién puede darla"
        description="La pueden dar los docentes que tengan alguna de estas áreas de conocimiento en su expediente. Se usa al asignar docentes en el horario."
        :icon="Lightbulb"
    >
        <div class="flex flex-wrap gap-2">
            <button
                v-for="area in knowledgeAreas"
                :key="area.id"
                type="button"
                :class="[
                    'rounded-full border px-3 py-1.5 text-xs font-semibold transition',
                    form.knowledge_area_ids.includes(area.id)
                        ? 'border-[#B50000] bg-[#B50000] text-white'
                        : 'border-[#E3E5E8] bg-white text-[#383D43] hover:border-[#B8BEC6]',
                ]"
                @click="toggleArea(area.id)"
            >
                {{ area.name }}
            </button>
            <AdminLink
                v-if="!knowledgeAreas.length"
                hide-when-denied
                :href="admin.knowledgeAreas.index().url"
                class="text-xs text-[#B50000] hover:underline"
            >
                Registrar áreas de conocimiento
            </AdminLink>
        </div>
        <p v-if="form.errors.knowledge_area_ids" class="form-error">
            {{ form.errors.knowledge_area_ids }}
        </p>
    </AdminCard>
</template>
