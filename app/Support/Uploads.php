<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Guardar archivos subidos sin depender de realpath().
 *
 * Laravel abre el archivo temporal con getRealPath(); en algunos servidores
 * Windows (p. ej. Laragon, con la carpeta temporal en C:\Windows\Temp) PHP
 * puede leer el archivo pero realpath() devuelve false, y la subida falla con
 * "Path must not be empty". Aquí se usa la ruta tal cual (getPathname()).
 */
class Uploads
{
    /** Guarda el archivo en la carpeta del disco y devuelve su ruta. */
    public static function store(UploadedFile $file, string $directory, string $disk = 'local'): string
    {
        $path = trim($directory, '/').'/'.$file->hashName();
        $stream = fopen($file->getPathname(), 'r');

        try {
            Storage::disk($disk)->put($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $path;
    }

    /** Regla: la imagen mide al menos $width × $height (sustituye a "dimensions", que usa realpath). */
    public static function minDimensions(int $width, int $height): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($width, $height) {
            $size = $value instanceof UploadedFile ? @getimagesize($value->getPathname()) : false;

            if (! $size || $size[0] < $width || $size[1] < $height) {
                $fail("La fotografía debe medir al menos {$width} × {$height} píxeles.");
            }
        };
    }
}
