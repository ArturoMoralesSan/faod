@php
    $fmt = fn ($value, $decimals = 1) => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, $decimals), '0'), '.');
    $authorized = in_array($report->status, ['autorizada', 'correccion_solicitada'], true);
    $title = 'Acta de calificaciones';
    $hasClinical = $section->criteria->contains('modality', 'clinica');
    $hasTheory = $section->criteria->contains('modality', 'teorica');
    $sessions = $section->attendanceSessions->count();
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
        {{ $institution }} · {{ $title }} {{ $report->folio }} · Generado el {{ $generatedAt->format('d/m/Y H:i') }} por {{ $generatedBy }}
    </div>

    @include('grades._header', [
        'subtitle' => $section->subject->code.' · '.$section->subject->name,
        'meta' => ($authorized
            ? '<div>Folio <strong>'.e($report->folio).'</strong></div><div>Autorizada <strong>'.e($report->authorized_at?->format('d/m/Y H:i')).'</strong></div>'
            : '<div class="draft">BORRADOR</div><div>Estado <strong>'.e(\App\Support\Labels::get($report->status)).'</strong></div>'),
    ])

    <table class="info">
        <tr>
            <td><div class="label">Programa</div>{{ $section->group->cohort?->academicProgram?->name }}</td>
            <td><div class="label">Grupo</div>{{ $section->group->code }} · Semestre {{ $section->group->period_number }}</td>
            <td><div class="label">Periodo</div>{{ $section->group->academicPeriod?->name }}</td>
            <td><div class="label">Docente</div>{{ $section->teacher?->people?->full_name ?? 'Sin docente' }}</td>
        </tr>
        @if ($section->conditions->isNotEmpty())
            <tr>
                <td colspan="4">
                    <div class="label">Condiciones para tener derecho a calificación (SD = sin derecho)</div>
                    {{ $section->conditions->map->summary()->implode(' · ') }}
                </td>
            </tr>
        @endif
        <tr>
            <td colspan="4">
                <div class="label">Criterios de evaluación</div>
                {{ $section->criteria->map(fn ($c) => $c->name.' '.$fmt($c->weight, 2).' % ('.\App\Support\Labels::get($c->modality).')')->implode(' · ') ?: 'Sin criterios' }}
            </td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th style="width: 18px;">#</th>
                <th style="width: 70px;">Matrícula</th>
                <th>Nombre</th>
                @foreach (range(1, $section->partials) as $partial)
                    <th class="num">Parcial {{ $partial }}</th>
                @endforeach
                @if ($hasTheory && $hasClinical)
                    <th class="num">Teórica</th>
                    <th class="num">Clínica</th>
                @endif
                <th class="num">Asistencia</th>
                <th class="num">Final</th>
                <th>Resultado</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $index => $row)
                @php $failed = $row['without_right'] || ($row['final'] !== null && $row['final'] < $passing); @endphp
                <tr>
                    <td class="muted">{{ $index + 1 }}</td>
                    <td>{{ $row['registration_number'] }}</td>
                    <td>{{ $row['name'] }}@if ($row['type'] === 'recursamiento') <span class="muted">(recursa)</span>@endif</td>
                    @foreach ($row['partials'] as $value)
                        <td class="num">{{ $fmt($value) }}</td>
                    @endforeach
                    @if ($hasTheory && $hasClinical)
                        <td class="num">{{ $fmt($row['theory']) }}</td>
                        <td class="num">{{ $fmt($row['clinical']) }}</td>
                    @endif
                    <td class="num">{{ $row['attendance'] === null ? '—' : $fmt($row['attendance']).' %' }}</td>
                    <td class="num final {{ $failed ? 'fail' : '' }}">{{ $row['without_right'] ? 'SD' : $fmt($row['final']) }}</td>
                    <td class="{{ $failed ? 'fail' : '' }}">
                        @if ($row['without_right'])
                            Sin derecho<div class="muted" style="font-size: 6.5px;">{{ implode('; ', $row['unmet']) }}</div>
                        @else
                            {{ $row['final'] === null ? '—' : ($failed ? 'Reprobado' : 'Aprobado') }}
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            @php $finals = $rows->pluck('final')->filter(fn ($v) => $v !== null); @endphp
            <tr>
                <td colspan="{{ 3 + $section->partials + ($hasTheory && $hasClinical ? 2 : 0) }}">
                    {{ $rows->count() }} alumnos · Aprobados {{ $finals->filter(fn ($v) => $v >= $passing)->count() }} · Reprobados {{ $finals->filter(fn ($v) => $v < $passing)->count() + $rows->where('without_right', true)->count() }}@if ($rows->where('without_right', true)->count()) (SD: {{ $rows->where('without_right', true)->count() }})@endif
                    · Calificación mínima aprobatoria {{ $fmt($passing) }}@if ($sessions) · {{ $sessions }} clases registradas @endif
                </td>
                <td class="num">Promedio</td>
                <td class="num">{{ $finals->isEmpty() ? '—' : $fmt($finals->avg(), 2) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <table class="signatures">
        <tr>
            <td>
                <div class="line">{{ $section->teacher?->people?->full_name ?? 'Docente' }}</div>
                <div class="muted">Docente de la materia @if ($report->submitted_at) · Envió el {{ $report->submitted_at->format('d/m/Y') }}@endif</div>
            </td>
            <td>
                <div class="line">{{ $authorized ? $report->authorizer?->name : ' ' }}</div>
                <div class="muted">Control Escolar @if ($authorized && $report->authorized_at) · Autorizó el {{ $report->authorized_at->format('d/m/Y') }}@endif</div>
            </td>
        </tr>
    </table>
</body>
</html>
