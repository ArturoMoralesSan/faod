<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Parámetros generales y estructura organizacional base.
 * Ajusta nombres y claves a la estructura real de la facultad.
 */
class InstitutionSeeder extends Seeder
{
    public function run(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Parámetros generales
        |--------------------------------------------------------------------------
        |
        | updateOrCreate solo sobre la clave: si ya existe, NO se sobrescribe el
        | valor que el administrador haya cambiado desde la pantalla.
        |
        */

        $settings = [
            // Institución
            ['general', 'institution.name', 'Facultad de Odontología', 'Nombre de la institución'],
            ['general', 'institution.university', 'Universidad Juárez del Estado de Durango', 'Universidad'],
            ['general', 'institution.phone', '', 'Teléfono'],
            ['general', 'institution.email', '', 'Correo de contacto'],
            ['general', 'institution.address', '', 'Domicilio'],

            // Agenda
            ['agenda', 'appointments.default_minutes', 60, 'Duración de cita (minutos)'],
            ['agenda', 'appointments.reminder_hours', 24, 'Recordatorio antes de la cita (horas)'],

            // Alumnos
            ['alumnos', 'students.require_university_proof', true, 'Exigir comprobante de inscripción'],

            // Calificaciones
            ['calificaciones', 'grades.passing', 6, 'Calificación mínima aprobatoria (0 a 10)'],
            ['calificaciones', 'grades.round_final', true, 'Redondear la calificación final a entero'],
            ['calificaciones', 'grades.min_attendance', 80, 'Asistencia mínima recomendada (%)'],

            // Chequeo de permanencia de docentes (aviso por WhatsApp para checar en el checador escolar)
            ['permanencia', 'presence.enabled', false, 'Programar chequeos de permanencia cada mañana'],
            ['permanencia', 'presence.checks_per_day', 1, 'Chequeos por docente al día (a horas en punto al azar)'],
            ['permanencia', 'presence.response_minutes', 15, 'Minutos para llegar al checador (no se programan chequeos más cerca del fin de la clase)'],
            ['permanencia', 'presence.message', \App\Services\PresenceCheckService::DEFAULT_MESSAGE, 'Mensaje de WhatsApp ({nombre} = nombre del docente)'],
            ['permanencia', 'presence.country_code', '52', 'Lada del país para los teléfonos de 10 dígitos'],

            // Inventario
            ['inventario', 'inventory.expiry_alert_days', 30, 'Avisar caducidad con (días) de anticipación'],
        ];

        foreach ($settings as [$group, $key, $value, $label]) {
            Setting::firstOrCreate(
                ['key' => $key],
                ['group' => $group, 'value' => $value, 'label' => $label]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Departamentos y coordinaciones
        |--------------------------------------------------------------------------
        */

        // Estructura según el Plan de Desarrollo FAOD 2019-2025.
        $direccion = $this->department('DIR', 'Dirección', 'departamento');
        $this->department('SGEN', 'Secretaría General', 'departamento', $direccion);
        $academica = $this->department('SAC', 'Secretaría Académica', 'departamento', $direccion);
        $administrativa = $this->department('SAD', 'Secretaría Administrativa', 'departamento', $direccion);
        $this->department('DEPI', 'División de Estudios de Posgrado e Investigación', 'departamento', $direccion);

        $this->department('POSG', 'Coordinación de Posgrado', 'coordinacion', $academica);
        $this->department('CLIN', 'Coordinación de Clínicas', 'coordinacion', $academica);
        $this->department('EDUC', 'Coordinación de Educación Continua y Seguimiento de Egresados', 'coordinacion', $academica);
        $this->department('TUT', 'Coordinación de Tutorías', 'coordinacion', $academica);
        $this->department('BIB', 'Coordinación Académica de Biblioteca', 'coordinacion', $academica);
        $this->department('SSO', 'Coordinación de Servicio Social', 'coordinacion', $academica);
        $this->department('ESC', 'Coordinación de Servicios Escolares', 'coordinacion', $academica);
        $this->department('VINC', 'Coordinación de Vinculación', 'coordinacion', $academica);
        $this->department('PSI', 'Coordinación de Psicología', 'coordinacion', $academica);
        $this->department('ALM', 'Almacén', 'coordinacion', $administrativa);
        $this->department('CAJA', 'Caja', 'coordinacion', $administrativa);
    }

    private function department(string $code, string $name, string $type, ?Department $parent = null): Department
    {
        return Department::updateOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'type' => $type,
                'parent_id' => $parent?->id,
                'is_active' => true,
            ]
        );
    }
}
