<?php

namespace Tests\Feature\Admin;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\People;
use App\Models\Space;
use App\Models\StudentProfile;
use App\Models\TreatmentPlan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Con el rol alumno solo se ven los pacientes que atiende y sus propias citas.
 * El supervisor clínico revisa los registros de todos.
 */
class StudentScopeTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private Space $space;

    private User $user;

    private StudentProfile $me;

    private StudentProfile $classmate;

    private Patient $mine;

    private Patient $theirs;

    private Appointment $myAppointment;

    private Appointment $theirAppointment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->clinic = Clinic::create(['code' => 'CL', 'name' => 'Clínica']);
        $this->space = Space::create(['clinic_id' => $this->clinic->id, 'type' => 'consultorio', 'code' => 'C1', 'name' => 'Consultorio 1']);

        $this->user = User::factory()->create()->assignRole('alumno');
        $this->me = $this->studentProfile('Luis', '202600001', $this->user);
        $this->classmate = $this->studentProfile('Marta', '202600002');

        $this->mine = $this->patient('Elena');
        $this->theirs = $this->patient('Jorge');

        $this->myAppointment = $this->appointment($this->mine, $this->me, '09:00');
        $this->theirAppointment = $this->appointment($this->theirs, $this->classmate, '11:00');
    }

    private function studentProfile(string $name, string $registration, ?User $user = null): StudentProfile
    {
        $people = People::create(['user_id' => $user?->id, 'first_name' => $name, 'paternal_surname' => 'Alumno']);

        return StudentProfile::create(['people_id' => $people->id, 'registration_number' => $registration]);
    }

    private function patient(string $name): Patient
    {
        $people = People::create(['first_name' => $name, 'paternal_surname' => 'Paciente']);

        return Patient::create(['people_id' => $people->id, 'registered_at' => now()]);
    }

    private function appointment(Patient $patient, StudentProfile $student, string $start): Appointment
    {
        return Appointment::create([
            'patient_id' => $patient->id,
            'student_profile_id' => $student->id,
            'clinic_id' => $this->clinic->id,
            'space_id' => $this->space->id,
            'date' => today()->toDateString(),
            'start_time' => $start,
            'end_time' => date('H:i', strtotime($start) + 3600),
            'status' => 'programada',
        ]);
    }

    public function test_student_lists_only_the_patients_he_attends(): void
    {
        $this->actingAs($this->user)
            ->get(route('admin.patients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('patients.data', 1)
                ->where('patients.data.0.id', $this->mine->id));

        $this->getJson(route('admin.patients.search', ['q' => 'Paciente']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->mine->id);
    }

    public function test_student_cannot_open_or_edit_other_patients(): void
    {
        $this->actingAs($this->user);

        $this->get(route('admin.patients.show', $this->mine))->assertOk();
        $this->get(route('admin.patients.show', $this->theirs))->assertNotFound();
        $this->get(route('admin.patients.edit', $this->theirs))->assertNotFound();

        // Las rutas anidadas del expediente también quedan cerradas.
        $this->post(route('admin.patients.treatment-plans.store', $this->theirs), ['title' => 'Plan'])->assertNotFound();

        $plan = TreatmentPlan::create(['patient_id' => $this->theirs->id, 'title' => 'Plan ajeno', 'started_at' => now()]);
        $this->get(route('admin.treatment-plans.show', $plan))->assertNotFound();
    }

    public function test_patient_becomes_visible_once_the_student_attends_it(): void
    {
        $this->actingAs($this->user);

        $other = $this->patient('Rosa');
        $this->get(route('admin.patients.show', $other))->assertNotFound();

        TreatmentPlan::create(['patient_id' => $other->id, 'student_profile_id' => $this->me->id, 'title' => 'Plan', 'started_at' => now()]);
        $this->get(route('admin.patients.show', $other))->assertOk();
    }

    public function test_student_sees_only_his_appointments(): void
    {
        $this->actingAs($this->user);

        $this->get(route('admin.appointments.index', ['view' => 'list']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('appointments.data', 1)
                ->where('appointments.data.0.id', $this->myAppointment->id));

        $this->get(route('admin.appointments.index', ['view' => 'day']))
            ->assertInertia(fn (Assert $page) => $page->has('appointments', 1));

        $this->get(route('admin.appointments.edit', $this->myAppointment))->assertOk();
        $this->get(route('admin.appointments.edit', $this->theirAppointment))->assertNotFound();
        $this->patch(route('admin.appointments.confirm', $this->theirAppointment))->assertNotFound();
        $this->assertSame('programada', $this->theirAppointment->fresh()->status);

        // En el Panel solo cuenta y lista sus citas y sus pacientes.
        $this->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('todayAppointments', 1)
                ->where('stats', fn ($stats) => collect($stats)->firstWhere('label', 'Citas de hoy')['value'] === 1
                    && collect($stats)->firstWhere('label', 'Pacientes activos')['value'] === 1));
    }

    public function test_student_cannot_hand_his_appointment_to_a_classmate(): void
    {
        $this->actingAs($this->user)
            ->put(route('admin.appointments.update', $this->myAppointment), [
                'patient_id' => $this->mine->id,
                'student_profile_id' => $this->classmate->id,
                'clinic_id' => $this->clinic->id,
                'space_id' => $this->space->id,
                'date' => today()->addDay()->toDateString(),
                'start_time' => '09:00',
                'end_time' => '10:00',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->me->id, $this->myAppointment->fresh()->student_profile_id);
    }

    public function test_other_roles_are_not_filtered(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('personal_administrativo'));

        $this->get(route('admin.patients.index'))
            ->assertInertia(fn (Assert $page) => $page->has('patients.data', 2));
        $this->get(route('admin.patients.show', $this->theirs))->assertOk();
        $this->get(route('admin.appointments.index', ['view' => 'list']))
            ->assertInertia(fn (Assert $page) => $page->has('appointments.data', 2));
    }

    public function test_student_with_another_active_role_is_not_filtered(): void
    {
        $this->user->assignRole('personal_administrativo');
        $this->user->forceFill(['active_role_id' => Role::findByName('personal_administrativo')->id])->save();

        $this->actingAs($this->user)
            ->get(route('admin.patients.show', $this->theirs))
            ->assertOk();
    }

    public function test_clinical_supervisor_reviews_everyones_records(): void
    {
        $supervisor = User::factory()->create()->assignRole('supervisor_clinico');

        $this->assertTrue($supervisor->can('reviews.view'));
        $this->assertTrue($supervisor->can('reviews.create'));
        $this->assertFalse($supervisor->can('patients.edit'));
        $this->assertFalse($supervisor->can('diagnoses.create'));

        $plan = TreatmentPlan::create(['patient_id' => $this->theirs->id, 'student_profile_id' => $this->classmate->id, 'title' => 'Plan', 'started_at' => now(), 'review_status' => 'pendiente']);

        $this->actingAs($supervisor);

        $this->get(route('admin.reviews.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('items', 1));
        $this->get(route('admin.patients.show', $this->theirs))->assertOk();
        $this->get(route('admin.treatment-plans.show', $plan))->assertOk();

        $this->post(route('admin.reviews.store'), [
            'reviewable_type' => 'treatment_plan',
            'reviewable_id' => $plan->id,
            'decision' => 'autorizado',
        ])->assertSessionHas('success');

        $this->assertSame('autorizado', $plan->fresh()->review_status);
    }
}
