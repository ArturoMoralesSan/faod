@php
    $title = 'Carta de aceptación de horario';
    $student = $request->student;
    $group = $request->group;
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    @include('grades._styles')
    <style>
        body { font-size: 9.5px; }
        p { line-height: 1.6; margin: 8px 0; }
        .signatures td { width: 100%; }
    </style>
</head>
<body>
    @include('grades._header', [
        'subtitle' => $request->period?->name,
        'meta' => '<div>Grupo <strong>'.e($group?->code).'</strong></div><div>Semestre <strong>'.e($group?->period_number).'</strong></div>',
    ])

    <p>Durango, Dgo., a ____ de ______________ de {{ $generatedAt->year }}.</p>

    <p>
        Yo, <strong>{{ $student?->people?->full_name }}</strong>, con matrícula <strong>{{ $student?->registration_number }}</strong>,
        alumno(a) de {{ $group?->cohort?->academicProgram?->name }}, manifiesto que conozco y acepto el horario del grupo
        <strong>{{ $group?->code }}</strong> para el periodo <strong>{{ $request->period?->name }}</strong>, que se detalla a continuación,
        y me comprometo a cumplirlo.
    </p>

    <table class="grid" style="margin-top: 10px;">
        <thead>
            <tr>
                <th style="width: 60px;">Clave</th>
                <th>Asignatura</th>
                <th>Docente</th>
                <th>Horario</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($group?->classSections ?? [] as $section)
                <tr>
                    <td>{{ $section->subject?->code }}</td>
                    <td>{{ $section->subject?->name }}</td>
                    <td>{{ $section->teacher?->people?->full_name ?? 'Por asignar' }}</td>
                    <td>
                        @forelse ($section->schedules as $schedule)
                            <div>{{ $days[$schedule->day_of_week] ?? '' }} {{ substr($schedule->start_time, 0, 5) }}–{{ substr($schedule->end_time, 0, 5) }}@if ($schedule->space) ({{ $schedule->space->code }})@endif</div>
                        @empty
                            <span class="muted">Por asignar</span>
                        @endforelse
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p style="margin-top: 14px;">Llénala y fírmala con tinta azul, y súbela al sistema como imagen o PDF.</p>

    <table class="signatures">
        <tr>
            <td>
                <div class="line" style="width: 260px; margin: 0 auto;">{{ $student?->people?->full_name }}</div>
                <div class="muted">Nombre y firma del alumno(a)</div>
            </td>
        </tr>
    </table>
</body>
</html>
