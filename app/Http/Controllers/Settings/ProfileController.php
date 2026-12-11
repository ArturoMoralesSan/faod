<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\People;
use App\Models\User;
use App\Support\Uploads;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Mostrar el formulario de perfil.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'person' => $this->person($user),
        ]);
    }

    /**
     * Quién es el usuario en la facultad: datos personales y perfiles de
     * alumno, docente o administrativo. Solo consulta: los corrige Control
     * Escolar o administración.
     */
    private function person(User $user): ?array
    {
        $people = $user->people()->with([
            'studentProfile.activeEnrollment.academicProgram:id,name',
            'studentProfile.activeEnrollment.cohort:id,name',
            'teacherProfile:id,people_id,employee_number,professional_title,status',
            'staffProfile.departmentRecord:id,name',
        ])->first();

        if (! $people) {
            return null;
        }

        $student = $people->studentProfile;
        $enrollment = $student?->activeEnrollment;
        $teacher = $people->teacherProfile;
        $staff = $people->staffProfile;

        return [
            'full_name' => $people->full_name,
            'curp' => $people->curp,
            'phone' => $people->phone,
            'personal_email' => $people->personal_email,
            'birth_date' => $people->birth_date?->toDateString(),
            'photo_url' => $people->photo_path ? route('admin.people.photo.show', [$people, 'v' => $people->updated_at?->timestamp]) : null,
            'cv' => $people->cv_path ? [
                'name' => $people->cv_name,
                'uploaded_at' => $people->cv_uploaded_at?->toIso8601String(),
                'url' => route('admin.people.cv.show', [$people, 'v' => $people->cv_uploaded_at?->timestamp]),
            ] : null,
            'student' => $student ? [
                'registration_number' => $student->registration_number,
                'program' => $enrollment?->academicProgram?->name,
                'cohort' => $enrollment?->cohort?->name,
                'status' => $enrollment?->status,
            ] : null,
            'teacher' => $teacher ? [
                'employee_number' => $teacher->employee_number,
                'title' => $teacher->professional_title,
            ] : null,
            'staff' => $staff ? [
                'employee_number' => $staff->employee_number,
                'position' => $staff->position,
                'department' => $staff->departmentRecord?->name,
            ] : null,
        ];
    }

    /**
     * Actualizar los datos del usuario.
     */
    public function update(
        ProfileUpdateRequest $request
    ): RedirectResponse {
        $user = $request->user();

        $data = $request->validated();

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Profile updated.'),
        ]);

        return to_route('profile.edit');
    }

    /**
     * Cambia la foto de perfil: se guarda en la ficha de la persona ligada a la
     * cuenta, así es la misma foto en su expediente y en el menú.
     */
    public function updatePhoto(Request $request): RedirectResponse
    {
        $people = $this->ownPerson($request->user());

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', Uploads::minDimensions(100, 100)],
        ], [
            'photo.required' => 'Elige una fotografía.',
            'photo.image' => 'El archivo debe ser una imagen.',
            'photo.mimes' => 'La fotografía debe ser JPG, PNG o WebP.',
            'photo.max' => 'La fotografía no debe pesar más de 4 MB.',
            'photo.dimensions' => 'La fotografía debe medir al menos 100 × 100 píxeles.',
        ]);

        $previous = $people->photo_path;
        $people->update(['photo_path' => Uploads::store($request->file('photo'), "photos/{$people->id}")]);

        if ($previous && $previous !== $people->photo_path) {
            Storage::disk('local')->delete($previous);
        }

        return back()->with('success', 'Foto de perfil actualizada.');
    }

    public function destroyPhoto(Request $request): RedirectResponse
    {
        $people = $this->ownPerson($request->user());

        if ($people->photo_path) {
            Storage::disk('local')->delete($people->photo_path);
            $people->update(['photo_path' => null]);
        }

        return back()->with('success', 'Foto de perfil eliminada.');
    }

    /** Carga o reemplaza el currículum (PDF). */
    public function updateCv(Request $request): RedirectResponse
    {
        $people = $this->ownPerson($request->user(), 'cv');

        $request->validate([
            'cv' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ], [
            'cv.required' => 'Elige tu currículum en PDF.',
            'cv.mimes' => 'El currículum debe ser un PDF.',
            'cv.max' => 'El currículum no debe pesar más de 10 MB.',
        ]);

        $file = $request->file('cv');
        $previous = $people->cv_path;

        $people->update([
            'cv_path' => Uploads::store($file, "cv/{$people->id}"),
            'cv_name' => $file->getClientOriginalName(),
            'cv_uploaded_at' => now(),
        ]);

        if ($previous && $previous !== $people->cv_path) {
            Storage::disk('local')->delete($previous);
        }

        return back()->with('success', 'Currículum cargado.');
    }

    public function destroyCv(Request $request): RedirectResponse
    {
        $people = $this->ownPerson($request->user(), 'cv');

        if ($people->cv_path) {
            Storage::disk('local')->delete($people->cv_path);
            $people->update(['cv_path' => null, 'cv_name' => null, 'cv_uploaded_at' => null]);
        }

        return back()->with('success', 'Currículum eliminado.');
    }

    /** Persona ligada a la cuenta; sin ella no hay dónde guardar la foto ni el CV. */
    private function ownPerson(User $user, string $field = 'photo'): People
    {
        return $user->people ?? throw ValidationException::withMessages([
            $field => 'Tu cuenta no está ligada a una persona registrada; pide a administración que la registre.',
        ]);
    }

    /**
     * Eliminar la cuenta del usuario.
     */
    public function destroy(
        ProfileDeleteRequest $request
    ): RedirectResponse {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
