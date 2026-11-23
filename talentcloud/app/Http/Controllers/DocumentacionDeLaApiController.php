<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * GET /api/docs: página pública con las cuatro especificaciones OpenAPI, pintadas con Swagger UI (empaquetado con
 * Vite, sin CDN). Los archivos están en public/api/ y son copia de docs/api/ (los de los microservicios los genera
 * cada uno con scripts/exportar_openapi.py; DocumentacionDeLaApiTest exige que coincidan).
 */
class DocumentacionDeLaApiController extends Controller
{
    /** Clave en la URL (?api=) => archivo, nombre y nota. Solo la API pública se puede probar desde la página. */
    public const ESPECIFICACIONES = [
        'aplicacion' => [
            'archivo' => 'aplicacion.openapi.yaml',
            'nombre' => 'API pública de la aplicación (/api/v1)',
            'nota' => 'Pública y de solo lectura: se puede probar desde esta página con «Try it out».',
            'probar' => true,
        ],
        'documentos' => [
            'archivo' => 'documentos.openapi.json',
            'nombre' => 'MS1 · Microservicio de documentos',
            'nota' => 'Interno: solo lo llama la aplicación, con su clave. Se prueba en local (puerto 8003) o con la colección de Postman.',
            'probar' => false,
        ],
        'analisis' => [
            'archivo' => 'analisis.openapi.json',
            'nombre' => 'MS2 · Microservicio de análisis',
            'nota' => 'Interno: lo llaman la aplicación y el microservicio de matching, con su clave. Se prueba en local (puerto 8001) o con la colección de Postman.',
            'probar' => false,
        ],
        'matching' => [
            'archivo' => 'matching.openapi.json',
            'nombre' => 'MS3 · Microservicio de matching',
            'nota' => 'Interno: solo lo llama la aplicación, con su clave. Se prueba en local (puerto 8002) o con la colección de Postman.',
            'probar' => false,
        ],
    ];

    public function __invoke(Request $request): View
    {
        $elegida = $request->query('api');

        return view('api.docs', [
            'especificaciones' => self::ESPECIFICACIONES,
            'elegida' => is_string($elegida) && array_key_exists($elegida, self::ESPECIFICACIONES) ? $elegida : 'aplicacion',
        ]);
    }
}
