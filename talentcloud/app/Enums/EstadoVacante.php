<?php

namespace App\Enums;

/** Estado de una vacante. */
enum EstadoVacante: string
{
    use EsEnumDeEstado;

    case Borrador = 'borrador';
    case Abierta = 'abierta';
    case EnRevision = 'en_revision';
    case Cerrada = 'cerrada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Abierta => 'Abierta',
            self::EnRevision => 'Pausada',
            self::Cerrada => 'Cerrada',
        };
    }

    /**
     * Ciclo de vida: Borrador, Abierta, Pausada (valor «en_revision»: sigue el proceso, pero la vacante deja de
     * publicarse y no recibe postulaciones nuevas) y Cerrada.
     * Una cerrada se reabre solo si nadie recibió el aviso del cierre (CambiarEstadoVacante lo comprueba).
     *
     * @return list<self>
     */
    public function transiciones(): array
    {
        return match ($this) {
            self::Borrador => [self::Abierta],
            self::Abierta => [self::EnRevision, self::Cerrada],
            self::EnRevision => [self::Abierta, self::Cerrada],
            self::Cerrada => [self::Abierta],
        };
    }

    public function puedePasarA(self $destino): bool
    {
        return in_array($destino, $this->transiciones(), true);
    }

    /** Texto del botón que lleva a este estado desde $origen. */
    public function accionDesde(self $origen): string
    {
        return match ($this) {
            self::Abierta => match ($origen) {
                self::Borrador => 'Publicar',
                self::EnRevision => 'Reanudar postulaciones',
                default => 'Reabrir',
            },
            self::EnRevision => 'Pausar postulaciones',
            self::Cerrada => 'Cerrar vacante',
            self::Borrador => 'Volver a borrador',
        };
    }

    /**
     * "Vacantes activas" (Dashboard, Mi empresa, Empresas): procesos en curso,
     * publicados y no cerrados.
     *
     * @return list<self>
     */
    public static function activos(): array
    {
        return [self::Abierta, self::EnRevision];
    }

    /** Se pueden editar datos y requisitos mientras no esté cerrada. */
    public function esEditable(): bool
    {
        return $this !== self::Cerrada;
    }

    /** Tono de <x-ui.tag>, según tagFor() del prototipo. */
    public function tono(): string
    {
        return match ($this) {
            self::Borrador => 'neutral',
            self::Abierta => 'exito',
            self::EnRevision => 'aviso',
            self::Cerrada => 'neutral',
        };
    }
}
