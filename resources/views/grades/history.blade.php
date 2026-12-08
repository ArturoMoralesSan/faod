@php
    $fmt = fn ($value, $decimals = 1) => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, $decimals), '0'), '.');
    $title = 'Historial académico';
    $summary = $history['summary'];
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    @include('grades._styles')
</head>
<body>
    <div class="footer">
        {{ $institution }} · {{ $title }} · {{ $student->registration_number }} · Generado el {{ $generatedAt->format('d/m/Y H:i') }} por {{ $generatedBy }}
    </div>

    @include('grades._header', [
        'subtitle' => $student->people?->full_name.' · Matrícula '.$student->registration_number,
        'meta' => '<div>Situación <strong>'.e(\App\Support\Labels::get($summary['standing'])).'</strong></div>'
            .'<div>Promedio <strong>'.e($fmt($summary['average'], 2)).'</strong></div>'
            .'<div>Créditos <strong>'.e($fmt($summary['credits'], 2)).'</strong></div>',
    ])

    <table class="info">
        <tr>
            <td><div class="label">Programa</div>{{ $enrollment?->academicProgram?->name ?? '—' }}</td>
            <td><div class="label">Generación</div>{{ $enrollment?->cohort?->name ?? '—' }}</td>
            <td><div class="label">Aprobadas</div>{{ $summary['approved'] }}</td>
            <td><div class="label">Reprobadas</div>{{ $summary['failed'] }}</td>
            <td><div class="label">Cursando</div>{{ $summary['in_progress'] }}</td>
        </tr>
        @if ($summary['pending_subjects'])
            <tr><td colspan="5"><div class="label">Materias por acreditar</div><span class="fail">{{ implode(', ', $summary['pending_subjects']) }}</span></td></tr>
        @endif
    </table>

    @forelse ($history['periods'] as $period)
        <h2>{{ $period['name'] }}</h2>
        <table class="grid">
            <thead>
                <tr>
                    <th style="width: 60px;">Clave</th>
                    <th>Asignatura</th>
                    <th style="width: 40px;">Grupo</th>
                    <th class="num" style="width: 40px;">Créditos</th>
                    <th style="width: 70px;">Tipo</th>
                    <th class="num" style="width: 40px;">Final</th>
                    <th style="width: 60px;">Resultado</th>
                    <th style="width: 70px;">Acta</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($period['courses'] as $course)
                    <tr>
                        <td>{{ $course['subject_code'] }}</td>
                        <td>{{ $course['subject'] }}</td>
                        <td>{{ $course['group'] }}</td>
                        <td class="num">{{ $fmt($course['credits'], 2) }}</td>
                        <td>{{ \App\Support\Labels::get($course['type']) }}</td>
                        <td class="num final {{ $course['status'] === 'reprobado' ? 'fail' : '' }}">{{ $course['without_right'] ? 'SD' : $fmt($course['final_grade']) }}</td>
                        <td class="{{ $course['status'] === 'reprobado' ? 'fail' : '' }}">{{ \App\Support\Labels::get($course['status']) }}</td>
                        <td class="muted">{{ $course['folio'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p class="muted">El alumno todavía no tiene materias registradas.</p>
    @endforelse

    <p class="muted" style="margin-top: 14px;">
        Solo cuentan las calificaciones de actas autorizadas por Control Escolar. SD: sin derecho a calificación (cuenta como reprobada). Calificación mínima aprobatoria: {{ $fmt($passing) }}.
        El promedio considera las materias aprobadas.
    </p>
</body>
</html>
