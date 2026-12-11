<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        /*
        |--------------------------------------------------------------------------
        | Roles administrativos
        |--------------------------------------------------------------------------
        */

        $superadmin = Role::firstOrCreate([
            'name' => 'SuperAdmin',
            'guard_name' => 'web',
        ]);

        $admin = Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Permisos
        |--------------------------------------------------------------------------
        */

        $permissions = [
            // Usuarios
            'users.view',
            'users.create',
            'users.edit',
            'users.delete',

            // Roles
            'roles.view',
            'roles.create',
            'roles.edit',
            'roles.delete',

            // Permisos
            'permissions.view',
            'permissions.create',
            'permissions.edit',
            'permissions.delete',

            // Personas
            'people.view',
            'people.create',
            'people.edit',
            'people.delete',

            // Configuración general
            'settings.view',
            'settings.edit',

            // Historial de cambios (solo consulta)
            'activity-log.view',

            // Reportes (cada uno exige además el permiso de consulta de su módulo)
            'reports.view',
        ];

        // Módulos con CRUD completo: modulo.view|create|edit|delete
        $crudModules = [
            'departments',
            'catalogs',
            'specialties',
            'academic-programs',
            'academic-periods',
            'cohorts',
            'subjects',
            'study-plans',
            'clinics',
            'spaces',
            'groups',
            'students',
            'knowledge-areas',
            'clinical-sessions',
            'clinic-incidents',
            'patients',
            'diagnosis-catalog',
            'diagnoses',
            'procedure-catalog',
            'treatments',
            'appointments',
            'inventory',
            'suppliers',
            'fee-concepts',
            'charges',
            'payments',
            'expenses',
            'activities',
            'brigades',
        ];

        foreach ($crudModules as $module) {
            foreach (['view', 'create', 'edit', 'delete'] as $action) {
                $permissions[] = "{$module}.{$action}";
            }
        }

        // Módulos sin alta/baja propia
        array_push(
            $permissions,
            'schedules.edit',
            'teachers.view',
            'teachers.edit',
            // Revisión docente de registros clínicos.
            'reviews.view',
            'reviews.create',
            // Horario propio del alumno y expediente propio del docente.
            'my-schedule.view',
            'my-record.view',
            // Caja: consultar cortes y operar (abrir, cerrar).
            'cash.view',
            'cash.operate',
            // Inscripción y calificaciones.
            'my-enrollment.view',     // alumno: elegir grupo, su carga e historial
            'my-classes.view',        // docente: sus materias
            'grades.capture',         // docente: asistencia, criterios y calificaciones de sus materias
            'grades.view',            // consultar cualquier materia y las actas
            'grades.authorize',       // Control Escolar: autorizar, devolver y reabrir actas
            'grade-capture.manage',   // Control Escolar: activar y cerrar los periodos de captura de calificaciones
            'academic-load.edit',     // Control Escolar: ajustar la carga de un alumno
            'academic-history.view',  // historial académico (kárdex) de cualquier alumno
            // Restricciones de horario de los docentes.
            'schedule-restrictions.request', // docente: solicitar
            'schedule-restrictions.review',  // Secretaría Académica: aprobar, devolver o reabrir
            'evaluation-plans.review',       // Secretaría Académica: aprobar los criterios de evaluación de cada materia
            // Chequeo de permanencia de docentes por WhatsApp.
            'presence-checks.view',
            'presence-checks.edit',          // justificar
        );

        /*
        |--------------------------------------------------------------------------
        | Crear permisos
        |--------------------------------------------------------------------------
        */

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | SuperAdmin
        |--------------------------------------------------------------------------
        |
        | El acceso total se administra mediante Gate::before().
        | No necesita permisos asignados directamente.
        |
        */

        $superadmin->syncPermissions([]);

        /*
        |--------------------------------------------------------------------------
        | Admin
        |--------------------------------------------------------------------------
        |
        | Puede administrar los módulos y registros del sistema.
        |
        */

        $admin->syncPermissions($permissions);

        /*
        |--------------------------------------------------------------------------
        | Roles de perfil
        |--------------------------------------------------------------------------
        |
        | PeopleController los asigna al crear perfiles de alumno, docente o
        | personal administrativo. Un usuario puede tener varios y elegir con
        | cuál navegar desde el selector de rol.
        |
        */

        $roles = [
            'alumno' => [
                // Solo su horario; no ve la gestión de grupos.
                'my-schedule.view',
                // Elige su grupo y consulta su carga e historial académico.
                'my-enrollment.view',
                // Atiende pacientes en clínica bajo supervisión. El alta de
                // pacientes y de citas la hacen recepción y los docentes.
                'patients.view',
                'patients.edit',
                'diagnoses.view',
                'diagnoses.create',
                'diagnoses.edit',
                'treatments.view',
                'treatments.create',
                'treatments.edit',
                'appointments.view',
                'appointments.edit',
            ],
            // Solo consulta, y solo lo suyo (App\Support\TeacherScope): sus grupos,
            // los alumnos de esos grupos, los pacientes que supervisa, sus
            // clínicas y su propio expediente.
            'docente' => [
                'my-record.view',
                // Portal del docente: sus materias, asistencia, criterios y calificaciones.
                'my-classes.view',
                'grades.capture',
                'schedule-restrictions.request',
                // Solo sus grupos (TeacherScope). Sin el módulo Alumnos: a sus
                // alumnos los ve en sus grupos y en sus materias.
                'groups.view',
                'study-plans.view',
                'academic-programs.view',
                'clinics.view',
                'patients.view',
                // Para ver el expediente del paciente completo.
                'diagnoses.view',
                'treatments.view',
                'activities.view',
                // Brigadas extramuros (coordina o participa).
                'brigades.view',
            ],
            // Revisa y autoriza diagnósticos, planes de tratamiento y
            // procedimientos de los alumnos. Ve todos los pacientes (no solo
            // los suyos) para poder abrir cualquier registro por revisar. Se
            // asigna a mano desde Usuarios, junto con el rol docente si aplica.
            'supervisor_clinico' => [
                'reviews.view',
                'reviews.create',
                'patients.view',
                'diagnoses.view',
                'treatments.view',
                'appointments.view',
                'clinics.view',
                'clinical-sessions.view',
                'clinic-incidents.view',
                'clinic-incidents.create',
            ],
            // Servicios Escolares: alumnos, docentes, materias, grupos, carga
            // académica, revisión y autorización de actas e historial académico.
            'control_escolar' => [
                'people.view',
                'people.create',
                'people.edit',
                'students.view',
                'students.create',
                'students.edit',
                'teachers.view',
                'teachers.edit',
                'academic-programs.view',
                'academic-periods.view',
                'academic-periods.create',
                'academic-periods.edit',
                'cohorts.view',
                'cohorts.create',
                'cohorts.edit',
                'subjects.view',
                'subjects.create',
                'subjects.edit',
                'study-plans.view',
                'study-plans.create',
                'study-plans.edit',
                'groups.view',
                'groups.create',
                'groups.edit',
                'schedules.edit',
                'spaces.view',
                'grades.view',
                'grades.authorize',
                'grade-capture.manage',
                'academic-load.edit',
                'academic-history.view',
                'reports.view',
            ],
            // Secretaría Académica: aprueba las restricciones de horario y los
            // criterios de evaluación de los docentes, y consulta la información
            // académica para evaluarlos.
            'secretaria_academica' => [
                'schedule-restrictions.review',
                'evaluation-plans.review',
                'presence-checks.view',
                'presence-checks.edit',
                'teachers.view',
                'groups.view',
                'academic-programs.view',
                'academic-periods.view',
                'cohorts.view',
                'subjects.view',
                'study-plans.view',
                'spaces.view',
                'grades.view',
                'reports.view',
            ],
            'personal_administrativo' => [
                'people.view',
                'people.create',
                'people.edit',
                'students.view',
                'students.create',
                'students.edit',
                'teachers.view',
                'teachers.edit',
                'groups.view',
                'groups.create',
                'groups.edit',
                'schedules.edit',
                'cohorts.view',
                'academic-programs.view',
                'study-plans.view',
                'spaces.view',
                'clinics.view',
                'clinical-sessions.view',
                'clinical-sessions.create',
                'clinical-sessions.edit',
                'clinic-incidents.view',
                'clinic-incidents.create',
                'clinic-incidents.edit',
                'patients.view',
                'patients.create',
                'patients.edit',
                'appointments.view',
                'appointments.create',
                'appointments.edit',
                'appointments.delete',
                'inventory.view',
                'inventory.create',
                'inventory.edit',
                'suppliers.view',
                'suppliers.create',
                'suppliers.edit',
                'fee-concepts.view',
                'charges.view',
                'charges.create',
                'charges.edit',
                'payments.view',
                'payments.create',
                'expenses.view',
                'expenses.create',
                'expenses.edit',
                'cash.view',
                'cash.operate',
                'activities.view',
                'activities.create',
                'activities.edit',
                // Servicios extramuros con la Unidad Móvil Dental.
                'brigades.view',
                'brigades.create',
                'brigades.edit',
            ],
        ];

        foreach ($roles as $name => $rolePermissions) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'])
                ->givePermissionTo($rolePermissions);
        }

        // Alumno, docente, supervisor clínico, Control Escolar y Secretaría Académica quedan exactamente con su lista
        // (se quitan los que se les retiraron o agregaron a mano).
        foreach (['alumno', 'docente', 'supervisor_clinico', 'control_escolar', 'secretaria_academica'] as $name) {
            Role::findByName($name, 'web')->syncPermissions($roles[$name]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
