<?php

namespace App\Services\Cvs\Extraccion;

/**
 * Puerto hacia el microservicio de documentos (talentcloud-documentos): PDF o DOCX → texto sin normalizar.
 * La implementación real es HttpServicioDeDocumentos; en los tests se simula con Http::fake().
 */
interface ServicioDeDocumentos
{
    /** Apagado (DOCUMENTOS_HABILITADO=false): no se llama y el CV se lee con el lector local. */
    public function habilitado(): bool;

    /**
     * @param  string  $nombre  solo indica el formato («cv.pdf», «cv.docx»): el servicio lo decide por el contenido
     *
     * @throws ArchivoIlegible si el servicio rechaza el archivo (el mensaje es para la persona que lo subió)
     * @throws ServicioDeDocumentosNoDisponible si no responde o responde mal: se usa el lector local
     */
    public function extraer(string $contenido, string $nombre): string;
}
