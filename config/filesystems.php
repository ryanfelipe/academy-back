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
            'serve' => true,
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

        // O bucket privado do Academy (`docs/storage.md` da raiz, "Academy"): os
        // materiais das aulas (`materials/`), que o aluno baixa pela API. Em
        // produção o storage só atende na rede privada: o download passa por aqui.
        'academy' => [
            'driver' => 's3',
            'key' => env('STORAGE_ACCESS_KEY'),
            'secret' => env('STORAGE_SECRET_KEY'),
            'region' => 'us-east-1',
            'bucket' => env('STORAGE_ACADEMY_BUCKET'),
            'endpoint' => env('STORAGE_ENDPOINT'),
            'use_path_style_endpoint' => true,
            'throw' => false,
            'report' => false,
        ],

        // O bucket das imagens da loja (`STORAGE_IMAGES_BUCKET`, o mesmo do
        // store-back): a foto da conta, que é uma só para loja e Academy, em
        // `avatars/{conta}/` (o mesmo lugar e o mesmo formato da loja).
        'images' => [
            'driver' => 's3',
            'key' => env('STORAGE_ACCESS_KEY'),
            'secret' => env('STORAGE_SECRET_KEY'),
            'region' => 'us-east-1',
            'bucket' => env('STORAGE_IMAGES_BUCKET'),
            'endpoint' => env('STORAGE_ENDPOINT'),
            'use_path_style_endpoint' => true,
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
