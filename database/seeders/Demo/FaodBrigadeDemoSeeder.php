<?php

namespace Database\Seeders\Demo;

use App\Models\OutreachBrigade;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Servicios extramuros: brigadas de salud bucal con la Unidad Móvil Dental en
 * escuelas, colonias y fraccionamientos (realizadas, próximas y una cancelada).
 * Se puede correr sola: no hace nada si ya hay brigadas.
 */
class FaodBrigadeDemoSeeder extends Seeder
{
    use DemoHelpers;

    /** [nombre, tipo, días desde hoy, lugar, municipio, dirigida a, personas, pacientes, servicios, estado]. */
    private const BRIGADES = [
        ['Pláticas de técnica de cepillado', 'platicas', -150, 'Escuela Primaria Benito Juárez', 'Durango', 'Alumnos de 1.º a 3.º de primaria', 180, null, 'Técnica de cepillado con tipodonto y entrega de cepillos.', 'realizada'],
        ['Brigada de salud bucal en colonia', 'mixta', -120, 'Colonia Valle del Sur', 'Durango', 'Familias de la colonia', 95, 62, '62 revisiones, 40 profilaxis, 55 aplicaciones de flúor y pláticas de higiene.', 'realizada'],
        ['Jornada preventiva en jardín de niños', 'mixta', -95, 'Jardín de Niños Rosaura Zapata', 'Durango', 'Niñas y niños de preescolar y sus madres y padres', 120, 70, 'Revisión, aplicación de flúor y plática para madres y padres sobre caries de la primera infancia.', 'realizada'],
        ['Brigada en comunidad rural', 'atencion', -70, 'Ejido Cinco de Mayo', 'Durango', 'Habitantes de la comunidad', null, 85, '85 revisiones, 30 extracciones simples, 48 profilaxis y aplicación de flúor.', 'realizada'],
        ['Pláticas de salud bucal en secundaria', 'platicas', -50, 'Escuela Secundaria Técnica 1', 'Durango', 'Alumnos de 1.º de secundaria', 240, null, 'Prevención de caries, enfermedad periodontal y cuidado con ortodoncia.', 'realizada'],
        ['Brigada en fraccionamiento', 'mixta', -30, 'Fraccionamiento Huizache II', 'Durango', 'Vecinos del fraccionamiento', 70, 48, '48 revisiones, 25 profilaxis y canalización de 12 pacientes a la Clínica de Licenciatura.', 'realizada'],
        ['Brigada en Nombre de Dios', 'mixta', -12, 'Plaza principal', 'Nombre de Dios', 'Población general', 110, 66, '66 revisiones, 35 aplicaciones de flúor, 20 selladores y pláticas de higiene.', 'realizada'],
        ['Brigada en casa hogar', 'atencion', -5, 'Casa Hogar del Niño', 'Durango', 'Niñas y niños de la casa hogar', null, null, null, 'cancelada'],
        ['Pláticas en preparatoria', 'platicas', 9, 'Preparatoria Diurna UJED', 'Durango', 'Alumnos de primer semestre', null, null, null, 'programada'],
        ['Brigada en colonia José Ángel Leal', 'mixta', 23, 'Colonia José Ángel Leal', 'Durango', 'Familias de la colonia', null, null, null, 'programada'],
    ];

    public function run(): void
    {
        if (OutreachBrigade::exists()) {
            return;
        }

        $teachers = TeacherProfile::where('status', 'active')->pluck('id')->all();
        $students = StudentProfile::whereHas('enrollments', fn ($q) => $q->where('status', 'activo'))->pluck('id')->all();
        $creator = User::role('personal_administrativo')->value('id') ?? User::role('admin')->value('id');

        foreach (self::BRIGADES as [$title, $type, $days, $place, $municipality, $audience, $people, $patients, $services, $status]) {
            $brigade = OutreachBrigade::create([
                'title' => $title,
                'type' => $type,
                'status' => $status,
                'date' => now()->addDays($days)->toDateString(),
                'start_time' => '09:00',
                'end_time' => $type === 'platicas' ? '12:00' : '14:00',
                'place' => $place,
                'municipality' => $municipality,
                'audience' => $audience,
                'mobile_unit' => $type !== 'platicas',
                'coordinator_id' => $teachers ? $this->pick($teachers) : null,
                'people_reached' => $people,
                'patients_attended' => $patients,
                'services' => $services,
                'notes' => $status === 'cancelada' ? 'Se canceló por falla mecánica de la Unidad Móvil; se reprogramará.' : null,
                'created_by' => $creator,
            ]);

            if ($students) {
                $brigade->students()->sync($this->pickMany($students, min(count($students), $type === 'platicas' ? 4 : 8)));
            }
        }
    }
}
