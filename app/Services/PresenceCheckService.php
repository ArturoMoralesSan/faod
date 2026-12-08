<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\ClassSchedule;
use App\Models\PresenceCheck;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Chequeo de permanencia de los docentes.
 *
 * 1. plan(): cada mañana elige, al azar, horas en punto dentro de los bloques
 *    de clase del docente en el periodo vigente (nunca la hora de entrada).
 * 2. A esa hora, en Permanencia docente, quien lo envía pulsa "Enviar WhatsApp":
 *    se abre WhatsApp con el número y el aviso escritos (sin enlace ni API).
 * 3. El docente acude al checador escolar más cercano; Secretaría Académica
 *    revisa el checador y marca "checó" o "no checó".
 */
class PresenceCheckService
{
    public const DEFAULT_MESSAGE = 'Hola {nombre}, por favor acude a checar tu permanencia en el checador escolar más cercano. Gracias. Facultad de Odontología.';

    public function enabled(): bool
    {
        return (bool) Setting::get('presence.enabled', false);
    }

    /** Minutos que se le dan al docente para llegar al checador. */
    public function responseMinutes(): int
    {
        return max(5, (int) Setting::get('presence.response_minutes', 15));
    }

    public function checksPerDay(): int
    {
        return max(1, (int) Setting::get('presence.checks_per_day', 1));
    }

    /** Texto del WhatsApp; {nombre} se cambia por el nombre del docente. */
    public function message(PresenceCheck $check): string
    {
        $template = trim((string) Setting::get('presence.message', '')) ?: self::DEFAULT_MESSAGE;

        return str_replace('{nombre}', $check->teacher?->people?->first_name ?? 'docente', $template);
    }

    /** Enlace de WhatsApp (wa.me) con el número y el mensaje ya escritos. */
    public function whatsappUrl(PresenceCheck $check): ?string
    {
        if (! $check->phone) {
            return null;
        }

        return 'https://wa.me/'.$check->phone.'?text='.rawurlencode($this->message($check));
    }

    /**
     * Programa los chequeos del día. No toca a los docentes que ya tienen
     * chequeos ese día, así que se puede volver a correr sin duplicar.
     *
     * @return array{created: int, teachers: int, without_phone: list<string>}
     */
    public function plan(CarbonInterface $date): array
    {
        $result = ['created' => 0, 'teachers' => 0, 'without_phone' => []];
        $period = AcademicPeriod::forDate($date->toDateString());

        if (! $period) {
            return $result;
        }

        $schedules = ClassSchedule::query()
            ->where('day_of_week', $date->dayOfWeekIso)
            ->whereHas('classSection', fn ($q) => $q
                ->whereHas('group', fn ($q) => $q->where('academic_period_id', $period->id))
                ->whereHas('teacher', fn ($q) => $q->where('status', 'active')))
            ->with('classSection.teacher.people')
            ->get();

        $planned = PresenceCheck::whereDate('date', $date->toDateString())
            ->distinct()
            ->pluck('teacher_profile_id')
            ->all();

        $window = $this->responseMinutes();
        $perDay = $this->checksPerDay();

        foreach ($schedules->groupBy(fn ($s) => $s->classSection->teacher_profile_id) as $teacherId => $teacherSchedules) {
            if (in_array($teacherId, $planned)) {
                continue;
            }

            $people = $teacherSchedules->first()->classSection->teacher->people;
            $phone = $this->normalizePhone($people?->phone);

            if (! $phone) {
                $result['without_phone'][] = $people?->full_name ?? "Docente {$teacherId}";

                continue;
            }

            $times = collect($this->candidateTimes($date, $teacherSchedules, $window))
                ->shuffle()
                ->take($perDay);

            foreach ($times as $time) {
                PresenceCheck::create([
                    'teacher_profile_id' => $teacherId,
                    'class_section_id' => $time['class_section_id'],
                    'date' => $date->toDateString(),
                    'scheduled_at' => $time['at'],
                    'status' => 'programada',
                    'phone' => $phone,
                ]);
                $result['created']++;
            }

            $result['teachers'] += $times->isNotEmpty() ? 1 : 0;
        }

        return $result;
    }

    /**
     * Horas en punto dentro de los bloques de clase del día (las clases
     * seguidas o traslapadas forman un solo bloque). Se excluye la hora de
     * entrada y se deja tiempo para ir al checador antes de que termine el bloque.
     *
     * @param  Collection<int, ClassSchedule>  $schedules
     * @return list<array{at: CarbonInterface, class_section_id: int}>
     */
    public function candidateTimes(CarbonInterface $date, Collection $schedules, int $window): array
    {
        $blocks = [];

        foreach ($schedules->sortBy('start_time') as $schedule) {
            $start = $this->minutes($schedule->start_time);
            $end = $this->minutes($schedule->end_time);
            $last = array_key_last($blocks);

            if ($last !== null && $start <= $blocks[$last]['end']) {
                $blocks[$last]['end'] = max($blocks[$last]['end'], $end);
            } else {
                $blocks[] = ['start' => $start, 'end' => $end, 'classes' => []];
                $last = array_key_last($blocks);
            }

            $blocks[$last]['classes'][] = [$start, $end, $schedule->class_section_id];
        }

        $candidates = [];
        $now = now();

        foreach ($blocks as $block) {
            for ($minute = intdiv($block['start'], 60) * 60 + 60; $minute + $window <= $block['end']; $minute += 60) {
                $at = $date->startOfDay()->addMinutes($minute);

                if ($at->lte($now)) {
                    continue;
                }

                $class = collect($block['classes'])->first(fn ($c) => $c[0] <= $minute && $minute < $c[1])
                    ?? end($block['classes']);

                $candidates[] = ['at' => $at, 'class_section_id' => $class[2]];
            }
        }

        return $candidates;
    }

    /** Número en formato internacional sin "+", como lo pide wa.me. */
    public function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $country = preg_replace('/\D+/', '', (string) Setting::get('presence.country_code', '52')) ?: '52';

        if (strlen($digits) === 10) {
            return $country.$digits;
        }

        // Formato anterior de celulares en México: 521 + 10 dígitos.
        if (strlen($digits) === 13 && str_starts_with($digits, '521')) {
            return '52'.substr($digits, 3);
        }

        return strlen($digits) >= 11 ? $digits : null;
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }
}
