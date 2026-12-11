<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\People;
use App\Support\Uploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fotografía y currículum de una persona. Se guardan en el disco privado y
 * solo se sirven a la persona misma o a usuarios con permiso.
 */
class PeoplePhotoController extends Controller
{
    /** Quien puede ver o cambiar la foto según el perfil que consulta. */
    private const VIEW = ['people.view', 'students.view', 'teachers.view', 'patients.view'];

    /** El CV es más privado que la foto: solo quien gestiona personas o docentes (no "ver pacientes"). */
    private const CV_VIEW = ['people.view', 'teachers.view'];

    private const EDIT = ['people.edit', 'students.edit', 'teachers.edit', 'patients.edit'];

    public function show(Request $request, People $people): StreamedResponse
    {
        // Cada quien ve su propia foto (configuración de la cuenta).
        abort_unless($people->user_id === $request->user()->id || $request->user()->canAny(self::VIEW), 403);
        abort_unless($people->photo_path && Storage::disk('local')->exists($people->photo_path), 404);

        return Storage::disk('local')->response($people->photo_path, null, [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** Currículum (PDF) de la persona: ella misma o quien puede ver su expediente. */
    public function cv(Request $request, People $people): StreamedResponse
    {
        abort_unless($people->user_id === $request->user()->id || $request->user()->canAny(self::CV_VIEW), 403);
        abort_unless($people->cv_path && Storage::disk('local')->exists($people->cv_path), 404);

        return Storage::disk('local')->response($people->cv_path, $people->cv_name ?? 'cv.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    public function update(Request $request, People $people): RedirectResponse
    {
        abort_unless($request->user()->canAny(self::EDIT), 403);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', Uploads::minDimensions(100, 100)],
        ], [
            'photo.dimensions' => 'La fotografía debe medir al menos 100 × 100 píxeles.',
        ]);

        $previous = $people->photo_path;
        $path = Uploads::store($request->file('photo'), "photos/{$people->id}");

        $people->update(['photo_path' => $path]);

        if ($previous && $previous !== $path) {
            Storage::disk('local')->delete($previous);
        }

        return back()->with('success', 'Fotografía actualizada.');
    }

    public function destroy(Request $request, People $people): RedirectResponse
    {
        abort_unless($request->user()->canAny(self::EDIT), 403);

        if ($people->photo_path) {
            Storage::disk('local')->delete($people->photo_path);
            $people->update(['photo_path' => null]);
        }

        return back()->with('success', 'Fotografía eliminada.');
    }
}
