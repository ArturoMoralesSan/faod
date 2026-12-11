<?php

namespace Tests\Feature\Settings;

use App\Models\People;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Mi cuenta: cada quien cambia su foto de perfil y ve sus datos principales. */
class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_changes_and_removes_own_photo(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $people = People::create(['user_id' => $user->id, 'first_name' => 'Renata', 'paternal_surname' => 'Ochoa']);
        $people->studentProfile()->create(['registration_number' => '202610007']);

        $this->actingAs($user)->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('yo.jpg', 300, 300)])
            ->assertSessionHasNoErrors();
        $path = $people->fresh()->photo_path;
        Storage::disk('local')->assertExists($path);

        // Su foto y sus datos principales en Mi cuenta; la foto también en el menú.
        $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('person.student.registration_number', '202610007')
            ->whereNot('profile.avatar_url', null));

        // Sin permisos de personas, ve su propia foto pero no la de otros.
        $this->get(route('admin.people.photo.show', $people))->assertOk();
        $other = People::create(['first_name' => 'Otro', 'paternal_surname' => 'Alumno', 'photo_path' => $path]);
        $this->get(route('admin.people.photo.show', $other))->assertForbidden();

        $this->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('photo');

        $this->delete(route('profile.photo.destroy'))->assertSessionHasNoErrors();
        $this->assertNull($people->fresh()->photo_path);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_account_without_person_cannot_upload_photo(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('yo.jpg', 300, 300)])
            ->assertSessionHasErrors('photo');
    }

    public function test_user_uploads_cv_and_control_escolar_sees_it(): void
    {
        Storage::fake('local');
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('docente');
        $people = People::create(['user_id' => $user->id, 'first_name' => 'Laura', 'paternal_surname' => 'Docente']);

        $this->actingAs($user)->post(route('profile.cv.update'), ['cv' => UploadedFile::fake()->create('mi-cv.pdf', 200, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $people->refresh();
        Storage::disk('local')->assertExists($people->cv_path);
        $this->assertSame('mi-cv.pdf', $people->cv_name);
        $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('person.cv.name', 'mi-cv.pdf'));
        $this->get(route('admin.people.cv.show', $people))->assertOk();

        // Solo PDF.
        $this->post(route('profile.cv.update'), ['cv' => UploadedFile::fake()->image('cv.jpg')])->assertSessionHasErrors('cv');

        // Control Escolar lo consulta; otro docente no.
        $this->actingAs(User::factory()->create()->assignRole('control_escolar'))->get(route('admin.people.cv.show', $people))->assertOk();
        $this->actingAs(User::factory()->create()->assignRole('alumno'))->get(route('admin.people.cv.show', $people))->assertForbidden();

        $path = $people->cv_path;
        $this->actingAs($user)->delete(route('profile.cv.destroy'))->assertSessionHasNoErrors();
        $this->assertNull($people->fresh()->cv_path);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_small_photo_is_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        People::create(['user_id' => $user->id, 'first_name' => 'Ana', 'paternal_surname' => 'Chica']);

        $this->actingAs($user)->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('yo.jpg', 50, 50)])
            ->assertSessionHasErrors('photo');
    }
}
