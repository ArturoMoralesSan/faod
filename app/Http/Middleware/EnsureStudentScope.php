<?php

namespace App\Http\Middleware;

use App\Support\StudentScope;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Con el rol alumno, cualquier ruta que reciba un paciente, una cita o un
 * registro clínico de un paciente (diagnóstico, plan, etapa, procedimiento,
 * odontograma, adjunto) responde 404 si no es de un paciente o una cita del
 * alumno. Así quedan cubiertas también las rutas anidadas.
 */
class EnsureStudentScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (StudentScope::studentId($user) !== null) {
            foreach ($request->route()?->parameters() ?? [] as $value) {
                if ($value instanceof Model) {
                    StudentScope::ensureVisible($value, $user);
                }
            }
        }

        return $next($request);
    }
}
