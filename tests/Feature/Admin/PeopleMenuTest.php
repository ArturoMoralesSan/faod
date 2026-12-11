<?php

namespace Tests\Feature\Admin;

use App\Models\Link;
use App\Models\People;
use App\Models\StudentProfile;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Personas ya no va en el menú: se registra desde "Nuevo alumno", "Nuevo
 * docente" y Personal administrativo, y al registrar se vuelve a donde se usa.
 */
class PeopleMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $control;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->control = User::factory()->create()->assignRole('control_escolar');
    }

    public function test_menu_has_staff_instead_of_people(): void
    {
        // Un menú anterior con Personas: el seeder la quita.
        $this->seed(MenuSeeder::class);
        Link::create(['menu_id' => Link::where('name', 'Alumnos')->value('menu_id'), 'name' => 'Personas', 'route' => 'admin.people.index', 'icon' => 'Users', 'order' => 1]);
        $this->seed(MenuSeeder::class);

        $this->assertFalse(Link::where('name', 'Personas')->exists());
        $this->assertSame('admin.staff.index', Link::where('name', 'Personal administrativo')->value('route'));
    }

    public function test_staff_list_shows_only_administrative_staff(): void
    {
        $staff = People::create(['first_name' => 'Rosa', 'paternal_surname' => 'Administrativa']);
        $staff->staffProfile()->create(['position' => 'Secretaria', 'status' => 'active']);
        $student = People::create(['first_name' => 'Luis', 'paternal_surname' => 'Alumno']);
        $student->studentProfile()->create(['registration_number' => '123456']);

        $this->actingAs($this->control)->get(route('admin.staff.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/people/Index')
            ->where('staffOnly', true)
            ->has('people.data', 1)
            ->where('people.data.0.id', $staff->id));

        // Personas sigue existiendo (se llega desde los botones), con todos.
        $this->get(route('admin.people.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('people.data', 2));

        // Quien no ve personas tampoco ve al personal administrativo.
        $this->actingAs(User::factory()->create()->assignRole('docente'))->get(route('admin.staff.index'))->assertForbidden();
    }

    public function test_after_registering_it_goes_where_the_person_is_used(): void
    {
        $this->actingAs($this->control);

        // Alumno nuevo: sigue a su inscripción interna, con el alumno elegido.
        $response = $this->post(route('admin.people.store'), [
            'first_name' => 'Ana', 'paternal_surname' => 'Nueva',
            'student_profile' => ['registration_number' => '654321'],
        ])->assertSessionHasNoErrors();
        $response->assertRedirect(route('admin.students.create', ['student_profile_id' => StudentProfile::where('registration_number', '654321')->value('id')]));

        // Administrativo: vuelve a Personal administrativo.
        $this->post(route('admin.people.store'), [
            'first_name' => 'Rosa', 'paternal_surname' => 'Nueva',
            'staff_profile' => ['position' => 'Auxiliar'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.staff.index'));

        // Docente: a su expediente.
        $response = $this->post(route('admin.people.store'), [
            'first_name' => 'Laura', 'paternal_surname' => 'Nueva',
            'teacher_profile' => ['status' => 'active'],
        ])->assertSessionHasNoErrors();
        $response->assertRedirect(route('admin.teachers.show', People::where('first_name', 'Laura')->first()->teacherProfile->id));
    }

    /** Cada rol recibe solo los enlaces que puede abrir, todos con URL: sin renglones vacíos en el sidebar. */
    public function test_menu_sends_only_permitted_links_with_url(): void
    {
        $this->seed(MenuSeeder::class);

        foreach (['alumno', 'docente', 'control_escolar', 'secretaria_academica', 'personal_administrativo'] as $role) {
            $user = User::factory()->create()->assignRole($role);
            $menus = $this->actingAs($user)->get(route('admin.dashboard'))->assertOk()->viewData('page')['props']['menus'];

            foreach ($menus as $menu) {
                foreach ($menu['links'] ?? [] as $link) {
                    $this->assertNotEmpty($link['url'] ?? null, "{$role}: «{$link['name']}» llega sin URL.");
                    $this->assertTrue(
                        $link['permission_id'] === null || $user->can(Link::find($link['id'])->permission->name),
                        "{$role}: «{$link['name']}» no debería estar en su menú.",
                    );
                }
            }
        }
    }
}
