<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { ClipboardCheck, Truck, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AdminCard from '@/components/admin/AdminCard.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import FormTextarea from '@/components/admin/FormTextarea.vue';
import { enumOptions, fullName } from '@/lib/admin';
import type { OutreachBrigadeFormData, OutreachBrigadeFormOptions } from '@/types/forms';

const props = defineProps<{
    form: InertiaForm<OutreachBrigadeFormData>;
} & OutreachBrigadeFormOptions>();

const teacherOptions = computed(() => props.teachers.map((teacher) => ({ value: teacher.id, label: fullName(teacher.people) })));

/* Alumnos participantes: lista con búsqueda local y casillas. */
const studentSearch = ref('');
const students = computed(() =>
    props.students
        .map((student) => ({ id: student.id, name: fullName(student.people), registration: student.registration_number }))
        .sort((a, b) => a.name.localeCompare(b.name, 'es')),
);
const filteredStudents = computed(() => {
    const term = studentSearch.value.trim().toLowerCase();

    return term ? students.value.filter((s) => s.name.toLowerCase().includes(term) || s.registration.includes(term)) : students.value;
});

const toggleStudent = (id: number): void => {
    const index = props.form.student_ids.indexOf(id);

    if (index === -1) {
        props.form.student_ids.push(id);
    } else {
        props.form.student_ids.splice(index, 1);
    }
};

const isDone = computed(() => props.form.status === 'realizada');
</script>

<template>
    <AdminCard title="Datos de la brigada" description="Qué, cuándo y dónde." :icon="Truck">
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <div class="md:col-span-2">
                <FormInput id="title" v-model="form.title" label="Nombre" placeholder="Ej. Brigada de salud bucal en Primaria Benito Juárez" :error="form.errors.title" required />
            </div>

            <FormSelect id="type" v-model="form.type" label="Tipo" :options="enumOptions(types)" :error="form.errors.type" required />
            <FormSelect id="status" v-model="form.status" label="Estado" :options="enumOptions(statuses)" :error="form.errors.status" required />

            <FormInput id="date" v-model="form.date" type="date" label="Fecha" :error="form.errors.date" required />
            <div class="grid grid-cols-2 gap-3">
                <FormInput id="start_time" v-model="form.start_time" type="time" label="Inicio" :error="form.errors.start_time" />
                <FormInput id="end_time" v-model="form.end_time" type="time" label="Término" :error="form.errors.end_time" />
            </div>

            <FormInput id="place" v-model="form.place" label="Lugar" placeholder="Escuela, colonia o fraccionamiento" :error="form.errors.place" required />
            <FormInput id="municipality" v-model="form.municipality" label="Municipio" placeholder="Ej. Durango" :error="form.errors.municipality" />

            <FormInput id="audience" v-model="form.audience" label="Dirigida a" placeholder="Ej. Alumnos de 3.º y 4.º de primaria" :error="form.errors.audience" />
            <FormSelect
                id="coordinator_id"
                v-model="form.coordinator_id"
                label="Docente responsable"
                placeholder="Sin asignar"
                :options="teacherOptions"
                :error="form.errors.coordinator_id"
                nullable
            />

            <label class="flex items-center gap-2 text-sm text-[#292D32] md:col-span-2">
                <input v-model="form.mobile_unit" type="checkbox" class="form-checkbox" />
                Se usa la Unidad Móvil Dental
            </label>
        </div>
    </AdminCard>

    <AdminCard title="Resultados" :description="isDone ? 'A cuántas personas se llegó y qué se hizo.' : 'Se llenan cuando la brigada se realiza.'" :icon="ClipboardCheck">
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <FormInput id="people_reached" v-model="form.people_reached" type="number" min="0" label="Personas que asistieron a las pláticas" :error="form.errors.people_reached" />
            <FormInput id="patients_attended" v-model="form.patients_attended" type="number" min="0" label="Pacientes atendidos" :error="form.errors.patients_attended" />
            <div class="md:col-span-2">
                <FormTextarea
                    id="services"
                    v-model="form.services"
                    label="Servicios realizados"
                    placeholder="Ej. 45 revisiones, 30 aplicaciones de flúor, técnica de cepillado"
                    :rows="3"
                    :error="form.errors.services"
                />
            </div>
            <div class="md:col-span-2">
                <FormTextarea id="notes" v-model="form.notes" label="Observaciones" :rows="3" :error="form.errors.notes" />
            </div>
        </div>
    </AdminCard>

    <AdminCard title="Alumnos participantes" :description="`${form.student_ids.length} seleccionados`" :icon="Users">
        <FormInput id="student_search" v-model="studentSearch" label="Buscar alumno" placeholder="Nombre o matrícula" />
        <p v-if="form.errors.student_ids" class="mt-2 text-sm text-[#B50000]">{{ form.errors.student_ids }}</p>
        <ul class="mt-3 grid max-h-80 grid-cols-1 gap-1 overflow-y-auto rounded-xl border border-[#E3E5E8] p-2 sm:grid-cols-2">
            <li v-for="student in filteredStudents" :key="student.id">
                <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-[#F4F5F6]">
                    <input type="checkbox" class="form-checkbox" :checked="form.student_ids.includes(student.id)" @change="toggleStudent(student.id)" />
                    <span class="truncate text-[#292D32]">{{ student.name }}</span>
                    <span class="ml-auto shrink-0 text-xs text-[#858B93]">{{ student.registration }}</span>
                </label>
            </li>
            <li v-if="filteredStudents.length === 0" class="px-2 py-3 text-sm text-[#858B93]">Sin resultados.</li>
        </ul>
    </AdminCard>
</template>
