<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PresenceCheck;
use App\Services\PresenceCheckService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Chequeo de permanencia de los docentes: se avisa por WhatsApp (wa.me, sin
 * API) que acudan al checador escolar y se captura si checaron.
 */
class PresenceCheckController extends Controller
{
    public function index(Request $request, PresenceCheckService $service): Response
    {
        $date = $request->date('date')?->toDateString() ?? today()->toDateString();
        $status = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());

        $base = PresenceCheck::query()
            ->whereDate('date', $date)
            ->when($search !== '', fn ($q) => $q->whereHas('teacher.people', fn ($q) => $q->search($search)));

        $checks = (clone $base)
            ->when(in_array($status, PresenceCheck::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->with([
                'teacher.people:id,first_name,middle_name,paternal_surname,maternal_surname,phone',
                'classSection.subject:id,name',
                'classSection.group:id,code',
                'sender:id,name',
                'reviewer:id,name',
            ])
            ->orderBy('scheduled_at')
            ->paginate(50)
            ->withQueryString();

        $checks->through(fn (PresenceCheck $check) => [
            ...$check->toArray(),
            'whatsapp_url' => $service->whatsappUrl($check),
            'due' => $check->scheduled_at->lte(now()),
        ]);

        return Inertia::render('admin/presence-checks/Index', [
            'checks' => $checks,
            'counts' => (clone $base)
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
            'statuses' => PresenceCheck::STATUSES,
            'markable' => PresenceCheck::MARKABLE,
            'justifiable' => PresenceCheck::JUSTIFIABLE,
            'filters' => ['date' => $date, 'status' => $status, 'search' => $search],
            'config' => [
                'enabled' => $service->enabled(),
                'per_day' => $service->checksPerDay(),
            ],
        ]);
    }

    /** Se abrió WhatsApp con el aviso: queda como enviada. */
    public function sent(Request $request, PresenceCheck $presenceCheck): RedirectResponse
    {
        if ($presenceCheck->status === 'programada') {
            $presenceCheck->update([
                'status' => 'enviada',
                'sent_at' => now(),
                'sent_by' => $request->user()->id,
            ]);
        }

        return back();
    }

    /** Resultado según el checador escolar. */
    public function mark(Request $request, PresenceCheck $presenceCheck): RedirectResponse
    {
        if (! in_array($presenceCheck->status, PresenceCheck::MARKABLE, true)) {
            throw ValidationException::withMessages(['status' => 'Primero envía el aviso por WhatsApp.']);
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(['checo', 'no_checo'])],
        ]);

        $presenceCheck->update([
            'status' => $data['status'],
            'checked_at' => now(),
            'reviewed_by' => $request->user()->id,
        ]);

        return back()->with('success', $data['status'] === 'checo' ? 'Marcado: checó.' : 'Marcado: no checó.');
    }

    /** El docente tenía un motivo (comisión, clínica fuera, no vio el mensaje...). */
    public function justify(Request $request, PresenceCheck $presenceCheck): RedirectResponse
    {
        if (! in_array($presenceCheck->status, PresenceCheck::JUSTIFIABLE, true)) {
            throw ValidationException::withMessages(['notes' => 'Este chequeo no se puede justificar.']);
        }

        $data = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
        ], [
            'notes.required' => 'Indica el motivo de la justificación.',
        ]);

        $presenceCheck->update([
            'status' => 'justificada',
            'notes' => $data['notes'],
            'reviewed_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Chequeo justificado.');
    }
}
