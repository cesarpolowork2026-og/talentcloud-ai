<?php

namespace App\Support\Archivos;

use Google\Auth\Credentials\InsecureCredentials;
use Google\Cloud\Storage\StorageClient;
use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\Filesystem;
use League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter;
use League\Flysystem\GoogleCloudStorage\UniformBucketLevelAccessVisibility;

/**
 * Driver «gcs» de Laravel (Cloud Storage). Laravel no lo trae; el adaptador de Flysystem sí.
 *
 * Credenciales: las predeterminadas de Google (ADC). En Cloud Run y en Compute Engine son las de la cuenta de servicio
 * del recurso, sin archivo de clave; en local, las de `gcloud auth application-default login`. El bucket usa acceso
 * uniforme (sin ACL por objeto): la privacidad la da el bucket entero, así que la visibilidad de cada archivo no se
 * toca. `api_endpoint` solo sirve para probar contra un emulador (fake-gcs-server).
 */
class DiscoGcs
{
    /**
     * @param  array<string, mixed>  $config
     */
    public static function crear(array $config): FilesystemAdapter
    {
        $opciones = array_filter([
            'projectId' => $config['project_id'] ?? null,
            'apiEndpoint' => $config['api_endpoint'] ?? null,
        ]);

        // Contra un emulador no hay credenciales reales.
        if (isset($opciones['apiEndpoint'])) {
            $opciones['credentialsFetcher'] = new InsecureCredentials;
        }

        $bucket = (new StorageClient($opciones))->bucket((string) $config['bucket']);

        $adaptador = new GoogleCloudStorageAdapter(
            $bucket,
            (string) ($config['prefix'] ?? ''),
            new UniformBucketLevelAccessVisibility,
        );

        return new FilesystemAdapter(new Filesystem($adaptador, $config), $adaptador, $config);
    }
}
