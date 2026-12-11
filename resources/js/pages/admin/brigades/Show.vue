<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ClipboardCheck, Info, Pencil, Truck, Users } from 'lucide-vue-next';

import AdminCard from '@/components/admin/AdminCard.vue';
import AdminLink from '@/components/admin/AdminLink.vue';
import AttachmentsCard from '@/components/admin/AttachmentsCard.vue';
import DetailItem from '@/components/admin/DetailItem.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { formatDate, formatTime, fullName, label } from '@/lib/admin';
import admin from '@/routes/admin';
import type { Attachment, PersonName } from '@/types/admin';

defineProps<{
    brigade: {
        id: number;
        title: string;
        type: string;
        status: string;
        date: string;
        start_time: string | null;
        end_time: string | null;
        place: string;
        municipality: string | null;
        audience: string | null;
        mobile_unit: boolean;
        people_reached: number | null;
        patients_attended: number | null;
        services: string | null;
        notes: string | null;
        coordinator: { id: number; people: PersonName } | null;
        students: { id: number; registration_number: string; people: PersonName }[];
        creator: { name: string } | null;
        attachments: Attachment[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panel', href: admin.dashboard() },
            { title: 'Brigadas extramuros', href: admin.brigades.index() },
            { title: 'Detalle', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="brigade.title" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-hidden bg-[#F7F8FA] p-4 sm:p-6">
        <PageHeader
            :title="brigade.title"
            :description="`${label(brigade.type)} · ${[brigade.place, brigade.municipality].filter(Boolean).join(', ')}`"
            section="Brigadas extramuros"
            :icon="Truck"
            :action-icon="Pencil"
            :action-label="brigade.status === 'programada' ? 'Editar / registrar resultados' : 'Editar'"
            :action-href="admin.brigades.edit(brigade.id).url"
        >
            <template #details>
                <div class="mt-2 flex gap-2"><StatusBadge :value="brigade.status" /></div>
            </template>
        </PageHeader>

        <div class="grid gap-5 xl:grid-cols-3">
            <div class="flex flex-col gap-5 xl:col-span-2">
                <AdminCard title="Detalle" :icon="Info">
                    <dl class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <DetailItem label="Fecha" :value="formatDate(brigade.date)" />
                        <DetailItem
                            label="Horario"
                            :value="brigade.start_time ? `${formatTime(brigade.start_time)}${brigade.end_time ? ' a ' + formatTime(brigade.end_time) : ''}` : null"
                        />
                        <DetailItem label="Unidad Móvil Dental" :value="brigade.mobile_unit ? 'Sí' : 'No'" />
                        <DetailItem label="Lugar" :value="brigade.place" />
                        <DetailItem label="Municipio" :value="brigade.municipality" />
                        <DetailItem label="Dirigida a" :value="brigade.audience" />
                        <DetailItem label="Docente responsable">
                            <AdminLink
                                v-if="brigade.coordinator"
                                :href="admin.teachers.show(brigade.coordinator.id).url"
                                class="text-sm font-semibold text-[#B50000] hover:underline"
                                hide-when-denied
                            >
                                {{ fullName(brigade.coordinator.people) }}
                            </AdminLink>
                            <span v-else class="text-sm text-[#858B93]">—</span>
                        </DetailItem>
                        <DetailItem label="Registró" :value="brigade.creator?.name" />
                    </dl>
                </AdminCard>

                <AdminCard title="Resultados" :icon="ClipboardCheck">
                    <template v-if="brigade.status === 'realizada'">
                        <div class="grid grid-cols-2 gap-4">
                            <div class="rounded-xl bg-[#F7F8FA] p-4">
                                <p class="text-xs text-[#858B93]">Personas en pláticas</p>
                                <p class="text-2xl font-bold text-[#292D32]">{{ brigade.people_reached ?? 0 }}</p>
                            </div>
                            <div class="rounded-xl bg-[#F7F8FA] p-4">
                                <p class="text-xs text-[#858B93]">Pacientes atendidos</p>
                                <p class="text-2xl font-bold text-[#292D32]">{{ brigade.patients_attended ?? 0 }}</p>
                            </div>
                        </div>
                        <p v-if="brigade.services" class="mt-4 whitespace-pre-line text-sm leading-6 text-[#525960]">{{ brigade.services }}</p>
                    </template>
                    <p v-else-if="brigade.status === 'cancelada'" class="text-sm text-[#858B93]">La brigada se canceló.</p>
                    <p v-else class="text-sm italic text-[#858B93]">Pendiente. Cuando se realice, usa "Editar / registrar resultados".</p>
                    <p v-if="brigade.notes" class="mt-4 whitespace-pre-line text-sm leading-6 text-[#525960]"><strong>Observaciones:</strong> {{ brigade.notes }}</p>
                </AdminCard>

                <AdminCard title="Alumnos participantes" :description="`${brigade.students.length} alumnos`" :icon="Users">
                    <ul v-if="brigade.students.length" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <li v-for="student in brigade.students" :key="student.id" class="flex items-center justify-between rounded-lg border border-[#E3E5E8] px-3 py-2 text-sm">
                            <span class="text-[#292D32]">{{ fullName(student.people) }}</span>
                            <span class="text-xs text-[#858B93]">{{ student.registration_number }}</span>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-[#858B93]">Sin alumnos registrados.</p>
                </AdminCard>
            </div>

            <AttachmentsCard
                attachable-type="outreach_brigade"
                :attachable-id="brigade.id"
                :attachments="brigade.attachments"
                title="Evidencias"
                description="Fotografías, listas de asistencia u oficios de la escuela o colonia."
            />
        </div>
    </div>
</template>
