<?php

namespace Tests\Feature\Admin;

use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\AcademicProgram;
use App\Models\ClassSection;
use App\Models\Cohort;
use App\Models\People;
use App\Models\PresenceCheck;
use App\Models\Setting;
use App\Models\Space;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\PresenceCheckService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Chequeo de permanencia de docentes: aviso por WhatsApp (wa.me) y resultado del checador.
 */
class PresenceCheckTest extends TestCase
{
    use RefreshDatabase;

    private AcademicGroup $group;

    private Space $room;

    protected function setUp(): void
    {
        parent::setUp();

        // Lunes 7 de diciembre de 2026, 07:00.
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(7, 0));

        $this->seed(RolesAndPermissionsSeeder::class);

        $period = AcademicPeriod::create([
            'code' => '2026-2', 'name' => '2026-2',
            'starts_at' => now()->subMonth(), 'ends_at' => now()->addMonths(3), 'is_current' => true,
        ]);
        $program = AcademicProgram::create(['type' => 'licenciatura', 'code' => 'LCD', 'name' => 'Cirujano Dentista']);
        $cohort = Cohort::create(['academic_program_id' => $program->id, 'name' => 'Gen 2026', 'starts_at' => now()->subYear(), 'status' => 'en_curso']);
        $this->group = AcademicGroup::create(['cohort_id' => $cohort->id, 'academic_period_id' => $period->id, 'period_number' => 1, 'code' => '1A']);
        $this->room = Space::create(['type' => 'aula', 'code' => 'A-101', 'name' => 'Aula 101']);

        Setting::set('presence.enabled', true, 'permanencia');
        Setting::set('presence.response_minutes', 15, 'permanencia');
    }

    private function teacher(string $phone = '618 123 4567'): TeacherProfile
    {
        $people = People::create(['first_name' => 'Laura', 'paternal_surname' => 'Docente', 'phone' => $phone]);

        return TeacherProfile::create(['people_id' => $people->id, 'status' => 'active']);
    }

    private function classAt(TeacherProfile $teacher, string $start, string $end, int $day = 1): ClassSection
    {
        $subject = Subject::create(['code' => 'S-'.Subject::count(), 'name' => 'Anatomía '.Subject::count()]);
        $section = $this->group->classSections()->create(['subject_id' => $subject->id, 'teacher_profile_id' => $teacher->id]);
        $section->schedules()->create(['space_id' => $this->room->id, 'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end]);

        return $section;
    }

    private function service(): PresenceCheckService
    {
        return app(PresenceCheckService::class);
    }

    public function test_plans_whole_hours_inside_the_class_block_never_at_entry(): void
    {
        $teacher = $this->teacher();
        // 08:00–10:00 y 10:00–12:00 forman un bloque; 13:00–14:00 no deja 15 min antes de terminar a una hora en punto.
        $this->classAt($teacher, '08:00', '10:00');
        $this->classAt($teacher, '10:00', '12:00');
        $this->classAt($teacher, '13:00', '14:00');
        $this->classAt($teacher, '08:00', '12:00', day: 2); // martes: no cuenta

        $times = collect($this->service()->candidateTimes(today(), $teacher->classSections()->with('schedules')->get()
            ->flatMap->schedules->where('day_of_week', 1), 15))
            ->map(fn ($c) => $c['at']->format('H:i'))
            ->all();

        $this->assertSame(['09:00', '10:00', '11:00'], $times);

        Setting::set('presence.checks_per_day', 2, 'permanencia');
        $result = $this->service()->plan(today());

        $this->assertSame(2, $result['created']);
        $checks = PresenceCheck::all();
        $this->assertCount(2, $checks->pluck('scheduled_at')->unique());
        $checks->each(fn ($c) => $this->assertContains($c->scheduled_at->format('H:i'), ['09:00', '10:00', '11:00']));
        $this->assertSame('526181234567', $checks->first()->phone);

        // Volver a correrlo no duplica.
        $this->assertSame(0, $this->service()->plan(today())['created']);
    }

    public function test_teachers_without_phone_or_inactive_are_skipped(): void
    {
        $this->classAt($this->teacher(''), '08:00', '12:00');
        $inactive = $this->teacher();
        $inactive->update(['status' => 'inactive']);
        $this->classAt($inactive, '08:00', '12:00');

        $result = $this->service()->plan(today());

        $this->assertSame(0, $result['created']);
        $this->assertSame(['Laura Docente'], $result['without_phone']);
    }

    public function test_whatsapp_link_has_only_the_message_without_links(): void
    {
        $this->classAt($this->teacher(), '08:00', '10:00');
        $this->artisan('presence:plan')->assertSuccessful();
        $check = PresenceCheck::sole();
        $this->assertSame('09:00', $check->scheduled_at->format('H:i'));

        $url = $this->service()->whatsappUrl($check);
        $this->assertStringStartsWith('https://wa.me/526181234567?text=', $url);
        $text = rawurldecode(substr($url, strpos($url, '=') + 1));
        $this->assertSame('Hola Laura, por favor acude a checar tu permanencia en el checador escolar más cercano. Gracias. Facultad de Odontología.', $text);
        $this->assertStringNotContainsString('http', $text);

        Setting::set('presence.message', 'Maestra {nombre}: pase al checador.', 'permanencia');
        $this->assertStringEndsWith(rawurlencode('Maestra Laura: pase al checador.'), $this->service()->whatsappUrl($check));
    }

    public function test_secretaria_sends_the_whatsapp_and_marks_the_result(): void
    {
        $this->classAt($this->teacher(), '08:00', '10:00');
        $this->service()->plan(today());
        $check = PresenceCheck::sole();
        $reviewer = User::factory()->create()->assignRole('secretaria_academica');
        $this->actingAs($reviewer);

        // Antes de la hora: aún no hay botón ni se puede capturar resultado.
        $this->get(route('admin.presence-checks.index'))
            ->assertInertia(fn ($page) => $page->where('checks.data.0.due', false));
        $this->put(route('admin.presence-checks.mark', $check), ['status' => 'checo'])->assertSessionHasErrors('status');

        $this->travelTo(today()->setTime(9, 0));
        $this->get(route('admin.presence-checks.index'))
            ->assertInertia(fn ($page) => $page->where('checks.data.0.due', true)
                ->where('checks.data.0.whatsapp_url', fn ($url) => str_starts_with($url, 'https://wa.me/526181234567?text=')));

        $this->put(route('admin.presence-checks.sent', $check))->assertSessionHasNoErrors();
        $check->refresh();
        $this->assertSame('enviada', $check->status);
        $this->assertSame($reviewer->id, $check->sent_by);
        $this->assertSame('09:00', $check->sent_at->format('H:i'));

        // Reenviar no cambia la hora del primer envío.
        $this->travelTo(today()->setTime(9, 5));
        $this->put(route('admin.presence-checks.sent', $check));
        $this->assertSame('09:00', $check->fresh()->sent_at->format('H:i'));

        $this->put(route('admin.presence-checks.mark', $check), ['status' => 'otro'])->assertSessionHasErrors('status');
        $this->put(route('admin.presence-checks.mark', $check), ['status' => 'no_checo'])->assertSessionHasNoErrors();
        $this->assertSame('no_checo', $check->fresh()->status);

        // Se puede corregir después de revisar el checador.
        $this->put(route('admin.presence-checks.mark', $check), ['status' => 'checo'])->assertSessionHasNoErrors();
        $check->refresh();
        $this->assertSame('checo', $check->status);
        $this->assertSame($reviewer->id, $check->reviewed_by);
        $this->assertNotNull($check->checked_at);
    }

    public function test_secretaria_academica_reviews_and_justifies(): void
    {
        $this->classAt($this->teacher(), '08:00', '10:00');
        $this->service()->plan(today());
        $check = PresenceCheck::sole();

        $teacherUser = User::factory()->create()->assignRole('docente');
        $this->actingAs($teacherUser)->get(route('admin.presence-checks.index'))->assertForbidden();
        $this->put(route('admin.presence-checks.sent', $check))->assertForbidden();

        $reviewer = User::factory()->create()->assignRole('secretaria_academica');
        $this->actingAs($reviewer)->get(route('admin.presence-checks.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/presence-checks/Index')->has('checks.data', 1));

        // Aún programada: no se justifica.
        $this->put(route('admin.presence-checks.justify', $check), ['notes' => 'Comisión'])->assertSessionHasErrors('notes');

        $check->update(['status' => 'no_checo']);
        $this->put(route('admin.presence-checks.justify', $check), ['notes' => ''])->assertSessionHasErrors('notes');
        $this->put(route('admin.presence-checks.justify', $check), ['notes' => 'Práctica en clínica externa'])->assertSessionHasNoErrors();

        $check->refresh();
        $this->assertSame('justificada', $check->status);
        $this->assertSame($reviewer->id, $check->reviewed_by);
    }
}
