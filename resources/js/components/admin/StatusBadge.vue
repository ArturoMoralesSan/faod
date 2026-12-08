<script setup lang="ts">
import { computed } from 'vue';

import { label as labelFor } from '@/lib/admin';

const props = withDefaults(
    defineProps<{
        value?: string | boolean | null;
        label?: string;
    }>(),
    {
        value: null,
        label: '',
    },
);

// Verde = activo/positivo, gris = neutro, rojo = baja/negativo, ámbar = pendiente.
const tone = computed(() => {
    const value = props.value;

    const positive = ['activo', 'active', 'inscrito', 'en_curso', 'egresado', 'operativo', 'concluida', 'asistio', 'resuelta', 'cerrada', 'autorizado', 'concluido', 'realizado', 'confirmada', 'atendida', 'pagado', 'acreditado', 'becado', 'vigente', 'suficiente', 'entrada', 'aprobado', 'autorizada', 'presente', 'regular', 'validada', 'aprobada', 'checo'];
    const negative = ['baja', 'inactive', 'no_inscrito', 'fuera_servicio', 'cancelada', 'falta', 'abierta', 'rechazado', 'cancelado', 'suspendido', 'no_asistio', 'no_acreditado', 'vencido', 'sin_existencia', 'critica', 'reprobado', 'irregular', 'devuelta', 'con_observaciones', 'rechazada', 'sin_derecho', 'no_checo'];
    const pending = ['pendiente', 'planeada', 'programada', 'mantenimiento', 'en_proceso', 'justificada', 'correcciones', 'planeado', 'parcial', 'bajo_minimo', 'captura', 'enviada', 'correccion_solicitada', 'cursando', 'retardo', 'documentos_pendientes', 'en_revision', 'pendiente_revision'];

    if (value === true || positive.includes(String(value))) {
        return 'border-[#BFE3CC] bg-[#E2F3E8] text-[#187744]';
    }

    if (value === false || negative.includes(String(value))) {
        return 'border-[#EEC7C7] bg-[#FBEBEB] text-[#B50000]';
    }

    if (pending.includes(String(value))) {
        return 'border-[#F1DDB0] bg-[#FDF6E7] text-[#8A5A00]';
    }

    return 'border-[#E3E5E8] bg-[#F7F8FA] text-[#525960]';
});

const text = computed(() => {
    if (props.label) {
        return props.label;
    }

    if (typeof props.value === 'boolean') {
        return props.value ? 'Activo' : 'Inactivo';
    }

    return labelFor(props.value);
});
</script>

<template>
    <span
        :class="[
            'inline-flex items-center whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-semibold',
            tone,
        ]"
    >
        {{ text }}
    </span>
</template>
