<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, BriefcaseBusiness, Camera, CircleAlert, Eye, FileText, GraduationCap, IdCard, Mail, Save, Trash2, Upload, UserRound, UserRoundCheck } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import AdminButton from '@/components/admin/AdminButton.vue';
import FormInput from '@/components/admin/FormInput.vue';
import { formatDate, formatDateTime, label } from '@/lib/admin';
import { edit } from '@/routes/profile';
import cv from '@/routes/profile/cv';
import photo from '@/routes/profile/photo';
import { send } from '@/routes/verification';

interface Person {
    full_name: string;
    curp: string | null;
    phone: string | null;
    personal_email: string | null;
    birth_date: string | null;
    photo_url: string | null;
    cv: { name: string | null; uploaded_at: string | null; url: string } | null;
    student: { registration_number: string; program: string | null; cohort: string | null; status: string | null } | null;
    teacher: { employee_number: string | null; title: string | null } | null;
    staff: { employee_number: string | null; position: string | null; department: string | null } | null;
}

const props = defineProps<{
    mustVerifyEmail: boolean;
    status?: string;
    person: Person | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Mi cuenta', href: edit() }],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user as { name: string; email: string; email_verified_at: string | null });
const roles = computed(() => ((page.props.auth as { roles?: { id: number; name: string }[] }).roles ?? []));
const activeRole = computed(() => (page.props.auth as { activeRole?: { name: string } | null }).activeRole?.name);

const form = useForm({ name: user.value.name, email: user.value.email });

/* ---------------------------- Foto de perfil ---------------------------- */

const photoUrl = computed(() => (page.props.profile as { avatar_url?: string | null } | null | undefined)?.avatar_url ?? null);
const photoInput = ref<HTMLInputElement | null>(null);
const photoForm = useForm<{ photo: File | null }>({ photo: null });

const initials = computed(() =>
    user.value.name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase())
        .join(''),
);

/** Al elegir el archivo se sube de inmediato. */
const uploadPhoto = (event: Event): void => {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (!file) {
        return;
    }

    photoForm.photo = file;
    photoForm.post(photo.update().url, {
        preserveScroll: true,
        forceFormData: true,
        onFinish: () => {
            photoForm.reset();

            if (photoInput.value) {
                photoInput.value.value = '';
            }
        },
    });
};

const removePhoto = (): void => {
    if (confirm('¿Quitar tu foto de perfil?')) {
        router.delete(photo.destroy().url, { preserveScroll: true });
    }
};

/* ------------------------------ Currículum ------------------------------ */

const cvInput = ref<HTMLInputElement | null>(null);
const cvForm = useForm<{ cv: File | null }>({ cv: null });

const uploadCv = (event: Event): void => {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (!file) {
        return;
    }

    cvForm.cv = file;
    cvForm.post(cv.update().url, {
        preserveScroll: true,
        forceFormData: true,
        onFinish: () => {
            cvForm.reset();

            if (cvInput.value) {
                cvInput.value.value = '';
            }
        },
    });
};

const removeCv = (): void => {
    if (confirm('¿Quitar tu currículum?')) {
        router.delete(cv.destroy().url, { preserveScroll: true });
    }
};

/** Datos principales junto a la foto: matrícula, puesto o número de empleado. */
const mainFacts = computed(() => {
    const person = props.person;

    return [
        person?.student ? `Matrícula ${person.student.registration_number}` : null,
        person?.student?.program ?? null,
        person?.teacher ? `Docente${person.teacher.employee_number ? ' · ' + person.teacher.employee_number : ''}` : null,
        person?.staff?.position ?? null,
    ].filter(Boolean) as string[];
});

const submit = (): void => {
    form.patch(ProfileController.update.url(), { preserveScroll: true });
};

/** Perfiles de la persona en la facultad, como tarjetas. */
const profiles = computed(() => {
    const person = props.person;

    if (!person) {
        return [];
    }

    return [
        person.student && {
            key: 'student',
            icon: GraduationCap,
            title: 'Alumno',
            tone: 'bg-[#EEF3FB] text-[#2F5DA8]',
            facts: [
                ['Matrícula', person.student.registration_number],
                ['Programa', person.student.program],
                ['Generación', person.student.cohort],
                ['Situación', person.student.status ? label(person.student.status) : null],
            ],
        },
        person.teacher && {
            key: 'teacher',
            icon: UserRoundCheck,
            title: 'Docente',
            tone: 'bg-[#EAF6EF] text-[#187744]',
            facts: [
                ['No. de empleado', person.teacher.employee_number],
                ['Título', person.teacher.title],
            ],
        },
        person.staff && {
            key: 'staff',
            icon: BriefcaseBusiness,
            title: 'Personal administrativo',
            tone: 'bg-[#FDF6E7] text-[#8A5A00]',
            facts: [
                ['Puesto', person.staff.position],
                ['Departamento', person.staff.department],
                ['No. de empleado', person.staff.employee_number],
            ],
        },
    ].filter(Boolean) as { key: string; icon: typeof GraduationCap; title: string; tone: string; facts: [string, string | null][] }[];
});

const personalFacts = computed(() =>
    props.person
        ? ([
              ['Nombre completo', props.person.full_name],
              ['CURP', props.person.curp],
              ['Teléfono', props.person.phone],
              ['Correo personal', props.person.personal_email],
              ['Fecha de nacimiento', props.person.birth_date ? formatDate(props.person.birth_date) : null],
          ] as [string, string | null][])
        : [],
);
</script>

<template>
    <Head title="Mi cuenta" />

    <div class="flex flex-col gap-6">
        <!-- Foto y datos principales -->
        <section class="overflow-hidden rounded-2xl border border-[#E3E5E8] bg-white">
            <div class="h-20 bg-gradient-to-r from-[#B50000] via-[#C93A3A] to-[#E07A7A]" aria-hidden="true" />
            <div class="flex flex-col gap-4 px-5 pb-5 sm:flex-row sm:items-end sm:px-6">
                <div class="relative -mt-12 shrink-0 self-center sm:self-auto">
                    <div class="flex size-28 items-center justify-center overflow-hidden rounded-full border-4 border-white bg-[#B50000] text-3xl font-semibold text-white shadow-md">
                        <img v-if="photoUrl" :src="photoUrl" alt="Tu foto de perfil" class="size-full object-cover" />
                        <span v-else>{{ initials }}</span>
                    </div>
                    <button
                        v-if="person"
                        type="button"
                        class="absolute bottom-1 right-1 flex size-9 items-center justify-center rounded-full border-2 border-white bg-[#292D32] text-white shadow transition hover:bg-[#B50000]"
                        :disabled="photoForm.processing"
                        title="Cambiar foto"
                        @click="photoInput?.click()"
                    >
                        <Camera :size="16" />
                    </button>
                    <input ref="photoInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="uploadPhoto" />
                </div>

                <div class="min-w-0 flex-1 text-center sm:pb-1 sm:text-left">
                    <h2 class="truncate font-['Manrope',sans-serif] text-xl font-bold text-[#292D32]">{{ person?.full_name ?? user.name }}</h2>
                    <p class="truncate text-sm text-[#858B93]">{{ user.email }}</p>
                    <div v-if="mainFacts.length || activeRole" class="mt-2 flex flex-wrap justify-center gap-1.5 sm:justify-start">
                        <span v-if="activeRole" class="rounded-full bg-[#FBEBEB] px-2.5 py-0.5 text-xs font-semibold text-[#B50000]">{{ label(activeRole) }}</span>
                        <span v-for="fact in mainFacts" :key="fact" class="rounded-full bg-[#F1F2F4] px-2.5 py-0.5 text-xs font-medium text-[#525960]">{{ fact }}</span>
                    </div>
                </div>

                <div v-if="person" class="flex justify-center gap-2 sm:pb-1">
                    <AdminButton variant="secondary" :icon="Camera" :loading="photoForm.processing" loading-text="Subiendo..." @click="photoInput?.click()">
                        {{ photoUrl ? 'Cambiar foto' : 'Agregar foto' }}
                    </AdminButton>
                    <AdminButton v-if="photoUrl" variant="secondary" :icon="Trash2" @click="removePhoto">Quitar</AdminButton>
                </div>
            </div>
            <p v-if="photoForm.errors.photo || page.props.errors?.photo" class="border-t border-[#EEC7C7] bg-[#FBEBEB] px-6 py-2 text-sm text-[#910000]">
                {{ photoForm.errors.photo ?? page.props.errors?.photo }}
            </p>
            <p v-else-if="person" class="border-t border-[#F1F2F4] px-6 py-2 text-xs text-[#858B93]">JPG, PNG o WebP de hasta 4 MB. Es la misma foto de tu expediente.</p>
        </section>

        <!-- Datos de la cuenta -->
        <section class="rounded-2xl border border-[#E3E5E8] bg-white">
            <header class="flex items-center gap-3 border-b border-[#E3E5E8] px-5 py-4 sm:px-6">
                <span class="flex size-9 items-center justify-center rounded-lg bg-[#FBEBEB] text-[#B50000]"><UserRound :size="18" /></span>
                <div>
                    <h2 class="font-['Manrope',sans-serif] text-base font-bold text-[#292D32]">Datos de la cuenta</h2>
                    <p class="text-xs text-[#858B93]">El nombre que ves en el sistema y el correo con el que entras.</p>
                </div>
            </header>

            <form class="grid gap-5 p-5 sm:grid-cols-2 sm:p-6" @submit.prevent="submit">
                <FormInput id="name" v-model="form.name" label="Nombre" autocomplete="name" :error="form.errors.name" required />
                <FormInput id="email" v-model="form.email" type="email" label="Correo de acceso" autocomplete="username" :error="form.errors.email" required />

                <div v-if="mustVerifyEmail && !user.email_verified_at" class="flex items-start gap-3 rounded-xl border border-[#F1DDB0] bg-[#FDF6E7] p-4 text-sm text-[#8A5A00] sm:col-span-2">
                    <Mail class="mt-0.5 size-4 shrink-0" />
                    <div>
                        Tu correo aún no está verificado.
                        <Link :href="send()" as="button" class="font-semibold underline underline-offset-4">Reenviar el correo de verificación</Link>
                        <p v-if="status === 'verification-link-sent'" class="mt-1 font-semibold">Te enviamos un nuevo enlace.</p>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-[#E3E5E8] pt-5 sm:col-span-2">
                    <span v-if="form.recentlySuccessful" class="inline-flex items-center gap-1 text-sm text-[#187744]"><BadgeCheck :size="16" /> Guardado</span>
                    <AdminButton type="submit" :icon="Save" :loading="form.processing" :disabled="!form.isDirty" loading-text="Guardando...">Guardar cambios</AdminButton>
                </div>
            </form>
        </section>

        <!-- Currículum -->
        <section v-if="person" class="rounded-2xl border border-[#E3E5E8] bg-white">
            <div class="flex items-center gap-3 border-b border-[#E3E5E8] px-5 py-4 sm:px-6">
                <span class="flex size-9 items-center justify-center rounded-lg bg-[#FBEBEB] text-[#B50000]"><FileText :size="18" /></span>
                <div>
                    <h2 class="font-['Manrope',sans-serif] text-base font-bold text-[#292D32]">Currículum (CV)</h2>
                    <p class="text-xs text-[#858B93]">En PDF, de hasta 10 MB. Lo pueden consultar Control Escolar y administración en tu expediente.</p>
                </div>
            </div>

            <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:p-6">
                <div v-if="person.cv" class="flex min-w-0 flex-1 items-center gap-3 rounded-xl border border-[#E3E5E8] bg-[#F7F8FA] px-4 py-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-white text-xs font-bold text-[#B50000] shadow-sm">PDF</span>
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-semibold text-[#292D32]">{{ person.cv.name ?? 'Currículum.pdf' }}</span>
                        <span class="block text-xs text-[#858B93]">Cargado {{ formatDateTime(person.cv.uploaded_at) }}</span>
                    </span>
                </div>
                <p v-else class="flex-1 text-sm text-[#858B93]">Todavía no has cargado tu currículum.</p>

                <div class="flex flex-wrap gap-2">
                    <a v-if="person.cv" :href="person.cv.url" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-[#E3E5E8] bg-white px-5 text-[13px] font-semibold text-[#383D43] hover:bg-[#F1F2F4]">
                        <Eye :size="16" /> Ver
                    </a>
                    <AdminButton :variant="person.cv ? 'secondary' : 'primary'" :icon="Upload" :loading="cvForm.processing" loading-text="Cargando..." @click="cvInput?.click()">
                        {{ person.cv ? 'Reemplazar' : 'Cargar CV' }}
                    </AdminButton>
                    <AdminButton v-if="person.cv" variant="secondary" :icon="Trash2" @click="removeCv">Quitar</AdminButton>
                    <input ref="cvInput" type="file" accept="application/pdf" class="hidden" @change="uploadCv" />
                </div>
            </div>
            <p v-if="cvForm.errors.cv || page.props.errors?.cv" class="border-t border-[#EEC7C7] bg-[#FBEBEB] px-6 py-2 text-sm text-[#910000]">
                {{ cvForm.errors.cv ?? page.props.errors?.cv }}
            </p>
        </section>

        <!-- En la facultad -->
        <section v-if="person" class="rounded-2xl border border-[#E3E5E8] bg-white">
            <header class="flex items-center gap-3 border-b border-[#E3E5E8] px-5 py-4 sm:px-6">
                <span class="flex size-9 items-center justify-center rounded-lg bg-[#FBEBEB] text-[#B50000]"><IdCard :size="18" /></span>
                <div>
                    <h2 class="font-['Manrope',sans-serif] text-base font-bold text-[#292D32]">Tu información en la facultad</h2>
                    <p class="text-xs text-[#858B93]">Solo consulta. Si algún dato es incorrecto, pide a Control Escolar o a administración que lo corrija.</p>
                </div>
            </header>

            <div class="flex flex-col gap-5 p-5 sm:p-6">
                <div v-if="profiles.length" class="grid gap-4 md:grid-cols-2">
                    <div v-for="profile in profiles" :key="profile.key" class="rounded-xl border border-[#E3E5E8] p-4">
                        <div class="mb-3 flex items-center gap-2">
                            <span class="flex size-8 items-center justify-center rounded-lg" :class="profile.tone"><component :is="profile.icon" :size="16" /></span>
                            <p class="text-sm font-semibold text-[#292D32]">{{ profile.title }}</p>
                        </div>
                        <dl class="grid gap-2">
                            <div v-for="[name, value] in profile.facts" :key="name" class="flex justify-between gap-4 text-sm">
                                <dt class="text-[#858B93]">{{ name }}</dt>
                                <dd class="text-right font-medium text-[#292D32]">{{ value || '—' }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <dl class="grid gap-x-8 gap-y-3 sm:grid-cols-2">
                    <div v-for="[name, value] in personalFacts" :key="name" class="border-b border-[#F1F2F4] pb-2">
                        <dt class="text-xs text-[#858B93]">{{ name }}</dt>
                        <dd class="text-sm font-medium text-[#292D32]">{{ value || '—' }}</dd>
                    </div>
                </dl>
            </div>
        </section>

        <p v-else class="flex items-start gap-2 rounded-xl border border-[#E3E5E8] bg-white p-4 text-sm text-[#525960]">
            <CircleAlert class="mt-0.5 size-4 shrink-0 text-[#858B93]" />
            Tu cuenta no está ligada a una persona registrada (alumno, docente o administrativo).
        </p>

        <!-- Roles -->
        <section v-if="roles.length" class="rounded-2xl border border-[#E3E5E8] bg-white p-5 sm:p-6">
            <h2 class="font-['Manrope',sans-serif] text-base font-bold text-[#292D32]">Tus roles</h2>
            <p class="text-xs text-[#858B93]">Cambia de rol con el selector debajo del logo; el menú muestra lo de cada rol.</p>
            <div class="mt-4 flex flex-wrap gap-2">
                <span
                    v-for="role in roles"
                    :key="role.id"
                    class="rounded-full border px-3 py-1 text-xs font-semibold"
                    :class="role.name === activeRole ? 'border-[#B50000] bg-[#FBEBEB] text-[#B50000]' : 'border-[#E3E5E8] text-[#525960]'"
                >
                    {{ label(role.name) }}<template v-if="role.name === activeRole"> · en uso</template>
                </span>
            </div>
        </section>
    </div>
</template>
