<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // O endereço público do bucket de imagens da loja (o
    // `STORAGE_IMAGES_URL`, o mesmo do store-back): a foto do aluno é a mesma da conta da loja
    // (`users.avatar_path`). Sem ele, a API devolve a foto como `null`.
    'store_images' => [
        'url' => env('STORAGE_IMAGES_URL'),
    ],

    // O endereço público do bucket do Academy (`academy-public`): as imagens dos
    // cursos, as fotos dos parceiros e o vídeo da página inicial. Sem ele, a API
    // devolve esses endereços como `null`.
    'academy_public' => [
        'url' => env('STORAGE_ACADEMY_PUBLIC_URL'),
    ],

    // O VdoCipher das aulas (o mesmo segredo do sistemb-back): o código de acesso
    // de cada vídeo, pedido na hora em que o aluno abre a aula.
    'vdocipher' => [
        'api_secret' => env('VDOCIPHER_API_SECRET'),
    ],

    // A chave das credenciais que o admin cadastra (Integrações: o Zendesk do Fale
    // Conosco e do Pedir Suporte). A mesma do store-back e do sistemb-back: o
    // sistemb-back grava cifrado com ela, e aqui só se lê. Era
    // PAYMENT_CREDENTIALS_KEY até 2026-12-09.
    'credentials_encryption' => [
        'key' => env('CREDENTIALS_ENCRYPTION_KEY'),
    ],

    // O endereço do academy-front do mesmo ambiente (`docs/dominios.md` da raiz): vai
    // no QR do certificado, que leva à página pública de verificação. O padrão é o do
    // local (o mesmo nome do sistemb-back, que o usa no link de login).
    'academy_url' => env('ACADEMY_URL', 'http://academy.e-bordados.test:5179'),

];
