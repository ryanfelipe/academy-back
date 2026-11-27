<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Modo estrito do Eloquent em dev e nos testes: lazy loading, atributo
        // que não veio da consulta e atributo descartado em silêncio viram erro.
        Model::shouldBeStrict($this->app->environment('local', 'testing'));
    }
}
