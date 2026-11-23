<?php

namespace App\DTO;

/** Lo que respondió el /health de un microservicio (tarjeta «Estado de los servicios»). */
final readonly class EstadoDeServicio
{
    public function __construct(
        public string $nombre,
        public string $funcion,
        /** Si la aplicación lo usa (IA_HABILITADA, DOCUMENTOS_HABILITADO): apagado, se usa el respaldo. */
        public bool $habilitado,
        public bool $enLinea,
        public ?string $version,
        public ?int $milisegundos,
        /** Lo que hace la aplicación cuando no responde. */
        public string $respaldo,
        /** «degradado» de matching: responde, pero no llega al de análisis. */
        public bool $degradado = false,
    ) {}
}
