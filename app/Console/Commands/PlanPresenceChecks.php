<?php

namespace App\Console\Commands;

use App\Services\PresenceCheckService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

/**
 * Elige al azar las horas del chequeo de permanencia de cada docente con clase hoy.
 */
class PlanPresenceChecks extends Command
{
    protected $signature = 'presence:plan {--date= : Fecha (AAAA-MM-DD); hoy si se omite} {--force : Programar aunque el chequeo esté desactivado}';

    protected $description = 'Programa los chequeos de permanencia por WhatsApp de los docentes';

    public function handle(PresenceCheckService $service): int
    {
        if (! $service->enabled() && ! $this->option('force')) {
            $this->warn('El chequeo de permanencia está desactivado (Configuración → presence.enabled).');

            return self::SUCCESS;
        }

        $date = $this->option('date') ? Date::parse($this->option('date'))->startOfDay() : today();
        $result = $service->plan($date);

        $this->info("Chequeos programados: {$result['created']} para {$result['teachers']} docentes ({$date->toDateString()}).");

        if ($result['without_phone']) {
            $this->warn('Docentes con clase sin teléfono válido: '.implode(', ', $result['without_phone']));
        }

        return self::SUCCESS;
    }
}
