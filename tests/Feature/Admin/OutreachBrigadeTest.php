<?php

namespace Tests\Feature\Admin;

use App\Models\OutreachBrigade;
use App\Models\People;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Servicios extramuros: brigadas con la Unidad Móvil Dental.
 */
class OutreachBrigadeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function staff(): User
    {
        return User::factory()->create()->assignRole('personal_administrativo');
    }

    private function payload(array $overrides = []): array
    {
        return [
            'title' => 'Brigada en Primaria Benito Juárez',
            'type' => 'mixta',
            'status' => 'programada',
            'date' => now()->addWeek()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '13:00',
            'place' => 'Primaria Benito Juárez',
            'municipality' => 'Durango',
            'audience' => 'Alumnos de primaria',
            'mobile_unit' => true,
            'coordinator_id' => null,
            'people_reached' => null,
            'patients_attended' => null,
            'services' => '',
            'notes' => '',
            'student_ids' => [],
            ...$overrides,
        ];
    }

    public function test_staff_registers_a_brigade_and_its_results(): void
    {
        $teacher = TeacherProfile::create(['people_id' => People::create(['first_name' => 'Ana', 'paternal_surname' => 'Docente'])->id, 'status' => 'active']);
        $student = StudentProfile::create(['people_id' => People::create(['first_name' => 'Beto', 'paternal_surname' => 'Alumno'])->id, 'registration_number' => '2026001']);

        $this->actingAs($this->staff())
            ->post(route('admin.brigades.store'), $this->payload(['coordinator_id' => $teacher->id, 'student_ids' => [$student->id]]))
            ->assertSessionHasNoErrors();

        $brigade = OutreachBrigade::sole();
        $this->assertSame('programada', $brigade->status);
        $this->assertSame([$student->id], $brigade->students->pluck('id')->all());
        $this->get(route('admin.brigades.show', $brigade))->assertInertia(fn (Assert $page) => $page
            ->component('admin/brigades/Show')
            ->where('brigade.coordinator.id', $teacher->id));

        // Realizada: no puede quedar con fecha futura.
        $this->put(route('admin.brigades.update', $brigade), $this->payload(['status' => 'realizada']))
            ->assertSessionHasErrors('date');

        $this->put(route('admin.brigades.update', $brigade), $this->payload([
            'status' => 'realizada', 'date' => now()->subDay()->toDateString(), 'people_reached' => 120, 'patients_attended' => 45,
        ]))->assertSessionHasNoErrors();

        $brigade->refresh();
        $this->assertSame(45, $brigade->patients_attended);
        $this->assertSame([], $brigade->students->pluck('id')->all());

        $this->get(route('admin.brigades.index'))->assertInertia(fn (Assert $page) => $page
            ->component('admin/brigades/Index')
            ->where('totals.brigades', 1)
            ->where('totals.people', 120)
            ->where('totals.patients', 45));
    }

    public function test_hours_must_be_in_order(): void
    {
        $this->actingAs($this->staff())
            ->post(route('admin.brigades.store'), $this->payload(['start_time' => '13:00', 'end_time' => '09:00']))
            ->assertSessionHasErrors('end_time');
    }

    public function test_permissions_by_role(): void
    {
        $brigade = OutreachBrigade::create($this->payload(['student_ids' => null]));

        // El docente solo consulta.
        $teacher = User::factory()->create()->assignRole('docente');
        $this->actingAs($teacher)->get(route('admin.brigades.index'))->assertOk();
        $this->actingAs($teacher)->get(route('admin.brigades.create'))->assertForbidden();

        // El alumno no entra.
        $this->actingAs(User::factory()->create()->assignRole('alumno'))->get(route('admin.brigades.index'))->assertForbidden();

        // Personal administrativo no elimina.
        $this->actingAs($this->staff())->delete(route('admin.brigades.destroy', $brigade))->assertForbidden();
        $this->assertNotSoftDeleted($brigade);
    }

    public function test_missing_procedures_are_in_the_catalog(): void
    {
        $this->assertTrue(DB::table('procedures')->whereIn('code', ['PRO-04', 'PRO-05', 'PRO-06'])->count() === 3);
    }
}
