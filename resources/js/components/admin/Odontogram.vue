<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import { computed, ref, useId } from 'vue';

import FormDialog from '@/components/admin/FormDialog.vue';
import FormInput from '@/components/admin/FormInput.vue';
import FormSelect from '@/components/admin/FormSelect.vue';
import { confirmDelete, enumOptions, formatDateTime, label } from '@/lib/admin';
import admin from '@/routes/admin';
import type { OdontogramEntryData, SelectOption } from '@/types/admin';

/**
 * Odontograma FDI. El estado de cada diente es el registro más reciente
 * del diente completo y de cada una de sus caras.
 */
const props = defineProps<{
    patientId: number;
    entries: OdontogramEntryData[];
    config: {
        surfaces: string[];
        surfaceConditions: string[];
        toothConditions: string[];
        permanentTeeth: number[];
        primaryTeeth: number[];
    };
    diagnosisOptions: SelectOption[];
    canEdit: boolean;
}>();

const showPrimary = ref(false);

/* ------------------------------- Estado actual ------------------------------- */

interface ToothState {
    whole: string | null;
    surfaces: Record<string, string>;
}

const state = computed<Record<string, ToothState>>(() => {
    const result: Record<string, ToothState> = {};

    // Las entradas llegan de la más reciente a la más antigua: gana la primera.
    for (const entry of props.entries) {
        const tooth = (result[entry.tooth] ??= { whole: null, surfaces: {} });

        if (entry.surface === null) {
            tooth.whole ??= entry.condition;
        } else {
            tooth.surfaces[entry.surface] ??= entry.condition;
        }
    }

    return result;
});

const rows = computed(() => {
    const split = (teeth: number[], half: number) => [
        teeth.slice(0, half),
        teeth.slice(half),
    ];
    const permanent = props.config.permanentTeeth;
    const primary = props.config.primaryTeeth;

    return showPrimary.value
        ? [split(primary.slice(0, 10), 5), split(primary.slice(10), 5)]
        : [split(permanent.slice(0, 16), 8), split(permanent.slice(16), 8)];
});

/* ------------------------------ Forma del diente ------------------------------ */

type ToothKind = 'incisor' | 'canine' | 'premolar' | 'molar';

/** Tipo por número FDI: en temporales (cuadrantes 5-8) el 4 y el 5 ya son molares. */
const kindOf = (tooth: number): ToothKind => {
    const position = tooth % 10;
    const primary = Math.floor(tooth / 10) >= 5;

    if (position <= 2) {
return 'incisor';
}

    if (position === 3) {
return 'canine';
}

    return !primary && position <= 5 ? 'premolar' : 'molar';
};

const isUpper = (tooth: number): boolean =>
    [1, 2, 5, 6].includes(Math.floor(tooth / 10));

/** Corona en una caja de 40×40: cuello arriba (y=0), borde oclusal o incisal abajo (y=40). */
const CROWNS: Record<ToothKind, string> = {
    incisor:
        'M8,0 L32,0 Q35,14 35,30 Q35,40 28,40 L12,40 Q5,40 5,30 Q5,14 8,0 Z',
    canine: 'M7,0 L33,0 Q37,16 34,28 Q29,36 20,40 Q11,36 6,28 Q3,16 7,0 Z',
    premolar:
        'M6,0 L34,0 Q38,14 36,30 Q34,36 28,37 Q24,40 20,37 Q16,40 12,37 Q6,36 4,30 Q2,14 6,0 Z',
    molar: 'M4,0 L36,0 Q40,14 38,32 Q36,38 31,37 Q27,40 23,37 Q20,39 17,37 Q13,40 9,37 Q4,38 2,32 Q0,14 4,0 Z',
};

/** Raíces en una caja de 40×30: ápice arriba (y≈0), cuello abajo (y=30). */
const ROOTS = {
    single: 'M11,30 Q12,12 17,3 Q20,0 23,3 Q28,12 29,30 Z',
    long: 'M11,30 Q12,8 18,1 Q20,0 22,1 Q28,8 29,30 Z',
    double: 'M5,30 Q6,12 11,3 Q14,1 15,5 Q16,16 20,22 Q24,16 25,5 Q26,1 29,3 Q34,12 35,30 Z',
    triple: 'M4,30 Q4,14 8,4 Q11,1 12,5 Q14,16 16,22 Q17,10 20,2 Q23,10 24,22 Q26,16 28,5 Q29,1 32,4 Q36,14 36,30 Z',
} as const;

/** Conductos que se marcan con endodoncia: [x arriba, x abajo]. */
const CANALS = {
    single: [[20, 20]],
    long: [[20, 20]],
    double: [
        [12, 15],
        [28, 25],
    ],
    triple: [
        [9, 14],
        [20, 20],
        [31, 26],
    ],
} as const;

const rootKind = (tooth: number): keyof typeof ROOTS => {
    const kind = kindOf(tooth);

    if (kind === 'molar') {
return isUpper(tooth) ? 'triple' : 'double';
}

    return kind === 'canine' ? 'long' : 'single';
};

/**
 * Dibujo de 40×70. Superiores: raíz arriba y corona abajo; inferiores al revés,
 * así los bordes de mordida quedan frente a frente.
 */
const ROOT_BOX = 30;

const crownTransform = (tooth: number): string =>
    isUpper(tooth) ? `translate(0 ${ROOT_BOX})` : 'matrix(1 0 0 -1 0 40)';
const rootTransform = (tooth: number): string =>
    isUpper(tooth) ? '' : `matrix(1 0 0 -1 0 ${40 + ROOT_BOX})`;
const crownOffset = (tooth: number): number => (isUpper(tooth) ? ROOT_BOX : 0);

/** Id único por diente para el recorte de las caras dentro de la corona. */
const uid = useId();
const clipId = (tooth: number): string => `crown-${uid}-${tooth}`;

const whole = (tooth: number): string =>
    state.value[String(tooth)]?.whole ?? '';

/* --------------------------- Geometría de cada cara --------------------------- */

const POLYGONS = {
    top: '0,0 40,0 28,12 12,12',
    bottom: '0,40 40,40 28,28 12,28',
    left: '0,0 12,12 12,28 0,40',
    right: '40,0 28,12 28,28 40,40',
    center: '12,12 28,12 28,28 12,28',
} as const;

type Region = keyof typeof POLYGONS;

/**
 * Cara que corresponde a cada región según el cuadrante:
 * superiores con vestibular arriba; inferiores con vestibular abajo;
 * mesial hacia la línea media.
 */
const surfaceAt = (tooth: number, region: Region): string => {
    const quadrant = Math.floor(tooth / 10);
    const upper = [1, 2, 5, 6].includes(quadrant);
    const rightSide = [1, 4, 5, 8].includes(quadrant); // lado derecho del paciente = izquierda en pantalla

    return {
        center: 'O',
        top: upper ? 'V' : 'L',
        bottom: upper ? 'L' : 'V',
        left: rightSide ? 'D' : 'M',
        right: rightSide ? 'M' : 'D',
    }[region];
};

const COLORS: Record<string, string> = {
    caries: '#DC2626',
    obturado: '#2563EB',
    sellador: '#16A34A',
    fractura: '#EA580C',
};

const WHOLE_MARKS: Record<string, { text: string; color: string }> = {
    ausente: { text: 'AUS', color: '#858B93' },
    extraccion_indicada: { text: 'EXT', color: '#DC2626' },
    corona: { text: 'COR', color: '#2563EB' },
    endodoncia: { text: 'ENDO', color: '#7C3AED' },
    implante: { text: 'IMP', color: '#0891B2' },
    protesis: { text: 'PROT', color: '#2563EB' },
    fractura: { text: 'FX', color: '#EA580C' },
};

const fill = (tooth: number, region: Region) => {
    const condition =
        state.value[String(tooth)]?.surfaces[surfaceAt(tooth, region)];

    return condition ? (COLORS[condition] ?? '#FFFFFF') : '#FFFFFF';
};

const wholeMark = (tooth: number) => {
    const whole = state.value[String(tooth)]?.whole;

    return whole ? WHOLE_MARKS[whole] : undefined;
};

const legend = computed<
    {
        condition: string;
        color: string;
        kind: 'surface' | 'whole';
        text?: string;
    }[]
>(() => [
    ...Object.entries(COLORS).map(([condition, color]) => ({
        condition,
        color,
        kind: 'surface' as const,
    })),
    ...Object.entries(WHOLE_MARKS)
        .filter(([condition]) => condition !== 'fractura')
        .map(([condition, mark]) => ({
            condition,
            color: mark.color,
            kind: 'whole' as const,
            text: mark.text,
        })),
]);

/* ---------------------------------- Captura ---------------------------------- */

const dialogOpen = ref(false);
const selectedTooth = ref<number | null>(null);

const form = useForm({
    tooth: '',
    whole: '',
    surfaces: {} as Record<string, string>,
    patient_diagnosis_id: null as number | null,
    notes: '',
});

// Errores de los campos anidados (entries.N.condition) que no están en el tipo del formulario.
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const history = computed(() =>
    props.entries.filter((e) => e.tooth === String(selectedTooth.value)),
);

const SURFACE_NAMES: Record<string, string> = {
    O: 'Oclusal / incisal',
    M: 'Mesial',
    D: 'Distal',
    V: 'Vestibular',
    L: 'Lingual / palatina',
};

const openTooth = (tooth: number): void => {
    selectedTooth.value = tooth;
    form.reset();
    form.clearErrors();
    form.tooth = String(tooth);
    form.surfaces = Object.fromEntries(
        props.config.surfaces.map((s) => [s, '']),
    );
    dialogOpen.value = true;
};

const hasChanges = computed(
    () =>
        form.whole !== '' || Object.values(form.surfaces).some((v) => v !== ''),
);

const submit = (): void => {
    form.transform((data) => ({
        tooth: data.tooth,
        patient_diagnosis_id: data.patient_diagnosis_id,
        notes: data.notes || null,
        entries: [
            ...(data.whole ? [{ surface: null, condition: data.whole }] : []),
            ...Object.entries(data.surfaces)
                .filter(([, condition]) => condition)
                .map(([surface, condition]) => ({ surface, condition })),
        ],
    })).post(admin.patients.odontogram.store(props.patientId).url, {
        preserveScroll: true,
        onSuccess: () => (dialogOpen.value = false),
    });
};

const removeEntry = (id: number): void => {
    confirmDelete(
        '¿Eliminar registro del odontograma?',
        'Úsalo solo para corregir una captura equivocada.',
        admin.patients.odontogram.destroy({
            patient: props.patientId,
            entry: id,
        }).url,
        { preserveState: true },
    );
};
</script>

<template>
    <div>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div
                class="inline-flex rounded-xl border border-[#E3E5E8] bg-white p-1 text-xs font-semibold"
            >
                <button
                    type="button"
                    :class="[
                        'rounded-lg px-3 py-1.5',
                        !showPrimary
                            ? 'bg-[#B50000] text-white'
                            : 'text-[#525960]',
                    ]"
                    @click="showPrimary = false"
                >
                    Permanentes
                </button>
                <button
                    type="button"
                    :class="[
                        'rounded-lg px-3 py-1.5',
                        showPrimary
                            ? 'bg-[#B50000] text-white'
                            : 'text-[#525960]',
                    ]"
                    @click="showPrimary = true"
                >
                    Temporales
                </button>
            </div>
            <p v-if="canEdit" class="text-xs text-[#858B93]">
                Haz clic en un diente para registrar su estado.
            </p>
        </div>

        <div class="overflow-x-auto">
            <div class="mx-auto flex w-max flex-col gap-4">
                <div
                    v-for="(row, rowIndex) in rows"
                    :key="rowIndex"
                    class="flex gap-4"
                >
                    <div
                        v-for="(half, halfIndex) in row"
                        :key="halfIndex"
                        :class="[
                            'flex gap-1',
                            halfIndex === 0
                                ? 'border-r-2 border-[#E3E5E8] pr-4'
                                : '',
                        ]"
                    >
                        <button
                            v-for="tooth in half"
                            :key="tooth"
                            type="button"
                            :disabled="
                                !canEdit &&
                                !entries.some((e) => e.tooth === String(tooth))
                            "
                            :class="[
                                'flex flex-col items-center gap-1 rounded-lg p-1 transition',
                                rowIndex === 1 ? 'flex-col-reverse' : '',
                                'hover:bg-[#F1F2F4]',
                            ]"
                            :title="`Diente ${tooth}`"
                            @click="openTooth(tooth)"
                        >
                            <span
                                class="text-[11px] font-semibold text-[#525960]"
                                >{{ tooth }}</span
                            >
                            <svg
                                viewBox="0 0 40 70"
                                class="h-[63px] w-9"
                                aria-hidden="true"
                            >
                                <defs>
                                    <clipPath :id="clipId(tooth)">
                                        <path
                                            :d="CROWNS[kindOf(tooth)]"
                                            :transform="crownTransform(tooth)"
                                        />
                                    </clipPath>
                                </defs>

                                <g
                                    :opacity="
                                        whole(tooth) === 'ausente' ? 0.3 : 1
                                    "
                                >
                                    <!-- Raíz (o implante) -->
                                    <g :transform="rootTransform(tooth)">
                                        <template
                                            v-if="whole(tooth) === 'implante'"
                                        >
                                            <rect
                                                x="14"
                                                y="3"
                                                width="12"
                                                height="27"
                                                rx="3"
                                                fill="#E8F6F7"
                                                :stroke="
                                                    WHOLE_MARKS.implante.color
                                                "
                                                stroke-width="1.5"
                                            />
                                            <line
                                                v-for="y in [8, 13, 18, 23]"
                                                :key="y"
                                                x1="12"
                                                :y1="y"
                                                x2="28"
                                                :y2="y + 2"
                                                :stroke="
                                                    WHOLE_MARKS.implante.color
                                                "
                                                stroke-width="1.5"
                                            />
                                        </template>
                                        <template v-else>
                                            <path
                                                :d="ROOTS[rootKind(tooth)]"
                                                fill="#FBF6EA"
                                                stroke="#A9AFB7"
                                                stroke-width="1.2"
                                                stroke-linejoin="round"
                                            />
                                            <template
                                                v-if="
                                                    whole(tooth) ===
                                                    'endodoncia'
                                                "
                                            >
                                                <line
                                                    v-for="(
                                                        [top, bottom], i
                                                    ) in CANALS[
                                                        rootKind(tooth)
                                                    ]"
                                                    :key="i"
                                                    :x1="top"
                                                    y1="6"
                                                    :x2="bottom"
                                                    y2="30"
                                                    :stroke="
                                                        WHOLE_MARKS.endodoncia
                                                            .color
                                                    "
                                                    stroke-width="2.5"
                                                    stroke-linecap="round"
                                                />
                                            </template>
                                        </template>
                                    </g>

                                    <!-- Corona con sus cinco caras -->
                                    <path
                                        :d="CROWNS[kindOf(tooth)]"
                                        :transform="crownTransform(tooth)"
                                        fill="#FFFFFF"
                                    />
                                    <g :clip-path="`url(#${clipId(tooth)})`">
                                        <polygon
                                            v-for="(points, region) in POLYGONS"
                                            :key="region"
                                            :points="points"
                                            :transform="`translate(0 ${crownOffset(tooth)})`"
                                            :fill="fill(tooth, region)"
                                            stroke="#C9CDD2"
                                            stroke-width="0.8"
                                        />
                                    </g>
                                    <path
                                        :d="CROWNS[kindOf(tooth)]"
                                        :transform="crownTransform(tooth)"
                                        fill="none"
                                        :stroke="
                                            ['corona', 'protesis'].includes(
                                                whole(tooth),
                                            )
                                                ? WHOLE_MARKS.corona.color
                                                : '#858B93'
                                        "
                                        :stroke-width="
                                            ['corona', 'protesis'].includes(
                                                whole(tooth),
                                            )
                                                ? 3
                                                : 1.2
                                        "
                                        :stroke-dasharray="
                                            whole(tooth) === 'protesis'
                                                ? '4 2'
                                                : undefined
                                        "
                                        stroke-linejoin="round"
                                    />

                                    <!-- Fractura: zigzag sobre la corona -->
                                    <polyline
                                        v-if="whole(tooth) === 'fractura'"
                                        :points="`6,${crownOffset(tooth) + 12} 15,${crownOffset(tooth) + 22} 22,${crownOffset(tooth) + 14} 34,${crownOffset(tooth) + 28}`"
                                        fill="none"
                                        :stroke="WHOLE_MARKS.fractura.color"
                                        stroke-width="2.5"
                                        stroke-linejoin="round"
                                    />
                                </g>

                                <!-- Ausente o extracción indicada: tache sobre todo el diente -->
                                <template
                                    v-if="
                                        [
                                            'ausente',
                                            'extraccion_indicada',
                                        ].includes(whole(tooth))
                                    "
                                >
                                    <line
                                        x1="3"
                                        y1="4"
                                        x2="37"
                                        y2="66"
                                        :stroke="wholeMark(tooth)!.color"
                                        stroke-width="3"
                                        stroke-linecap="round"
                                    />
                                    <line
                                        x1="37"
                                        y1="4"
                                        x2="3"
                                        y2="66"
                                        :stroke="wholeMark(tooth)!.color"
                                        stroke-width="3"
                                        stroke-linecap="round"
                                    />
                                </template>
                            </svg>
                            <span
                                class="h-3 text-[9px] leading-3 font-bold"
                                :style="{ color: wholeMark(tooth)?.color }"
                                >{{ wholeMark(tooth)?.text }}</span
                            >
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Leyenda -->
        <div class="mt-4 flex flex-wrap gap-x-4 gap-y-2 text-xs text-[#525960]">
            <span
                v-for="item in legend"
                :key="item.condition"
                class="inline-flex items-center gap-1.5"
            >
                <span
                    v-if="item.kind === 'surface'"
                    class="h-3 w-3 rounded-sm border border-[#858B93]"
                    :style="{ backgroundColor: item.color }"
                />
                <span
                    v-else
                    class="text-[10px] font-bold"
                    :style="{ color: item.color }"
                    >{{ item.text }}</span
                >
                {{ label(item.condition) }}
            </span>
        </div>

        <!-- Diálogo del diente -->
        <FormDialog
            v-model:open="dialogOpen"
            :title="`Diente ${selectedTooth}`"
            description="Registra solo lo que cambió; lo demás conserva su estado anterior."
            :loading="form.processing"
            @submit="canEdit && hasChanges ? submit() : (dialogOpen = false)"
        >
            <template v-if="canEdit">
                <div class="md:col-span-2">
                    <FormSelect
                        id="odo_whole"
                        v-model="form.whole"
                        label="Diente completo"
                        placeholder="Sin cambio"
                        :options="enumOptions(config.toothConditions)"
                        :error="errors['entries.0.condition']"
                    />
                </div>

                <FormSelect
                    v-for="surface in config.surfaces"
                    :id="`odo_${surface}`"
                    :key="surface"
                    v-model="form.surfaces[surface]"
                    :label="`${surface} · ${SURFACE_NAMES[surface]}`"
                    placeholder="Sin cambio"
                    :options="enumOptions(config.surfaceConditions)"
                />

                <FormSelect
                    id="odo_diag"
                    v-model="form.patient_diagnosis_id"
                    label="Diagnóstico relacionado"
                    placeholder="Ninguno"
                    :options="diagnosisOptions"
                    nullable
                />

                <div class="md:col-span-2">
                    <FormInput
                        id="odo_notes"
                        v-model="form.notes"
                        label="Nota"
                        :error="form.errors.notes"
                    />
                </div>
                <p v-if="errors.entries" class="form-error md:col-span-2">
                    {{ errors.entries }}
                </p>
            </template>

            <div class="md:col-span-2">
                <p
                    class="mb-2 text-xs font-semibold tracking-wide text-[#858B93] uppercase"
                >
                    Historial del diente
                </p>
                <ul
                    v-if="history.length"
                    class="max-h-56 divide-y divide-[#E3E5E8] overflow-y-auto rounded-xl border border-[#E3E5E8]"
                >
                    <li
                        v-for="entry in history"
                        :key="entry.id"
                        class="flex items-center justify-between gap-2 px-3 py-2"
                    >
                        <div class="min-w-0 text-sm">
                            <p class="font-semibold text-[#292D32]">
                                {{
                                    entry.surface
                                        ? `${entry.surface} · `
                                        : 'Diente completo · '
                                }}{{ label(entry.condition) }}
                            </p>
                            <p class="text-xs text-[#858B93]">
                                {{ formatDateTime(entry.recorded_at)
                                }}<template v-if="entry.creator">
                                    · {{ entry.creator.name }}</template
                                ><template v-if="entry.notes">
                                    · {{ entry.notes }}</template
                                >
                            </p>
                        </div>
                        <button
                            v-if="canEdit"
                            type="button"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-[#B50000] hover:bg-[#F1F2F4]"
                            title="Eliminar registro"
                            @click="removeEntry(entry.id)"
                        >
                            <Trash2 class="h-4 w-4" />
                        </button>
                    </li>
                </ul>
                <p v-else class="text-sm text-[#858B93] italic">
                    Sin registros para este diente.
                </p>
            </div>
        </FormDialog>
    </div>
</template>
