<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Sin ruta /storage/{path}: nadie la usa y su carpeta contiene la de los CV
            // (que solo se descargan por DescargarCvController tras autorizar).
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        // CVs y fotos de perfil: privados, nunca servidos por URL pública (se descargan por DescargarCvController y
        // FotoDePerfilController tras autorizar). Cada CV guarda el NOMBRE del disco («cvs»), así que el nombre no
        // cambia: ARCHIVOS_DRIVER=gcs lo lleva a un bucket privado de Cloud Storage (con varias instancias de la
        // aplicación no puede ser el disco de una de ellas) y los archivos se copian con la misma ruta relativa.
        'cvs' => env('ARCHIVOS_DRIVER', 'local') === 'gcs' ? [
            'driver' => 'gcs',
            'bucket' => env('ARCHIVOS_BUCKET'),
            'prefix' => 'cvs',
            'project_id' => env('GOOGLE_CLOUD_PROJECT'),
            'api_endpoint' => env('ARCHIVOS_GCS_ENDPOINT'),
            'throw' => true,
            'report' => true,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private/cvs'),
            'serve' => false,
            'visibility' => 'private',
            'throw' => true,
            'report' => true,
        ],

        // Subidas temporales de Livewire (LIVEWIRE_DISCO_TEMPORAL=subidas). En la nube van al mismo bucket, con su
        // propio prefijo: la petición que sube el archivo y la que lo guarda pueden llegar a instancias distintas. Una
        // regla de ciclo de vida del bucket borra lo que quede en «subidas/» tras un día.
        'subidas' => env('ARCHIVOS_DRIVER', 'local') === 'gcs' ? [
            'driver' => 'gcs',
            'bucket' => env('ARCHIVOS_BUCKET'),
            'prefix' => 'subidas',
            'project_id' => env('GOOGLE_CLOUD_PROJECT'),
            'api_endpoint' => env('ARCHIVOS_GCS_ENDPOINT'),
            'throw' => true,
            'report' => true,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private/subidas'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
