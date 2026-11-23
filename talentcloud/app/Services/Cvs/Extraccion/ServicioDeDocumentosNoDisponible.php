<?php

namespace App\Services\Cvs\Extraccion;

use RuntimeException;
use Throwable;

/** El microservicio de documentos no respondió o respondió fuera de contrato: el CV se lee con el lector local. */
class ServicioDeDocumentosNoDisponible extends RuntimeException
{
    public static function porConexion(Throwable $causa): self
    {
        return new self('El servicio de documentos no responde.', previous: $causa);
    }

    public static function porEstado(int $estado): self
    {
        return new self("El servicio de documentos respondió {$estado}.");
    }

    public static function fueraDeContrato(): self
    {
        return new self('El servicio de documentos respondió fuera de contrato.');
    }
}
