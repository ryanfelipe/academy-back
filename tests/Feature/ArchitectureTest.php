<?php

declare(strict_types=1);

use App\Http\Controllers\CertificateController;
use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\LessonController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Symfony\Component\Finder\Finder;

/*
 * O padrão do endpoint (skill laravel-standards: Rota → Controller → Service →
 * Resource) e das consultas, no que dá pra checar sem julgamento: quebra a
 * suíte quando alguém foge dele, inclusive em código novo. O resto (um método
 * de um service por endpoint, nomes, onde mora a regra) fica pra revisão.
 */

/**
 * A classe do contexto da requisição (loja, idioma, moeda), quando o projeto
 * tem um. Sem ela, os testes do contexto ficam de fora.
 */
const REQUEST_CONTEXT_CLASS = 'App\Support\StoreContext';

/**
 * Exceções aprovadas pelo Ryan, com o motivo: o que fica fora das regras de
 * arquitetura de propósito. Só entra classe com a palavra dele.
 *
 * @return array<class-string, string> classe => por que fica fora
 */
function approvedExceptions(): array
{
    return [
        // SomeController::class => 'motivo (Ryan, AAAA-MM-DD)',
    ];
}

/**
 * Rotas que não devolvem JSON (arquivo pra baixar), com o motivo.
 *
 * @return array<string, string> "Controller@método" => por que não devolve Resource
 */
function routesWithoutResource(): array
{
    return [
        LessonController::class.'@downloadMaterial' => 'entrega o arquivo do material da aula, lido do bucket privado, não JSON (Ryan, 2026-12-07)',
        CertificateController::class.'@downloadPdf' => 'entrega o PDF do certificado, gerado na hora, não JSON (Ryan, 2026-12-07)',
        ChallengeController::class.'@downloadFile' => 'entrega o arquivo do desafio (o enviado, a prévia ou o revisado), lido do bucket privado, não JSON (Ryan, 2026-12-07)',
    ];
}

/** @return list<Route> */
function apiRoutes(): array
{
    return array_values(array_filter(
        Router::getRoutes()->getRoutes(),
        fn (Route $route): bool => str_starts_with($route->uri(), 'api/'),
    ));
}

/**
 * As classes de `app/`, pelo caminho (PSR-4: `App\` → `app/`).
 *
 * @return array<class-string, string> classe => conteúdo do arquivo
 */
function appClasses(): array
{
    $classes = [];

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
        $classes[$class] = $file->getContents();
    }

    return $classes;
}

/** O código-fonte sem os comentários (o `{@see Model::metodo()}` não é chamada). */
function codeWithoutComments(string $source): string
{
    $code = '';

    foreach (token_get_all($source) as $token) {
        if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $code .= is_array($token) ? $token[1] : $token;
    }

    return $code;
}

// --- Camadas ---------------------------------------------------------------

arch('o controller não monta a resposta na mão')
    ->expect('App\Http\Controllers')
    ->not->toUse(['response', 'Illuminate\Http\JsonResponse', 'Illuminate\Http\Response'])
    ->ignoring(array_keys(approvedExceptions()));

arch('o controller não consulta — a busca é do service')
    ->expect('App\Http\Controllers')
    ->not->toUse(['App\Models', 'Illuminate\Support\Facades\DB'])
    ->ignoring(array_keys(approvedExceptions()));

arch('o Resource não consulta nem chama service')
    ->expect('App\Http\Resources')
    ->not->toUse(['App\Service', 'Illuminate\Support\Facades\DB'])
    ->ignoring(array_keys(approvedExceptions()));

arch('o service não conhece HTTP')
    ->expect('App\Service')
    ->not->toUse(['Illuminate\Http\Request', 'Illuminate\Http\JsonResponse', 'App\Http\Resources', 'request', 'response'])
    ->ignoring(array_keys(approvedExceptions()));

arch('o comando do artisan não consulta — a busca é do service')
    ->expect('App\Console')
    ->not->toUse(['App\Models', 'Illuminate\Support\Facades\DB']);

// Sem Actions: o caso de uso é um método de service. Projeto ainda migrando
// pode comentar esta regra até a última Action sair.
arch('sem App\Actions')
    ->expect('App')
    ->not->toUse('App\Actions');

it('toda rota da API aponta pra um método de controller', function (): void {
    foreach (apiRoutes() as $route) {
        expect($route->getActionName())
            ->toStartWith('App\Http\Controllers\\', "{$route->uri()} não é de controller")
            ->toContain('@');
    }

    foreach (glob(base_path('routes/*.php')) as $file) {
        expect(file_get_contents($file))->not->toMatch('/Route::(api)?[rR]esource\(/', basename($file).' usa Route::resource');
    }
});

it('todo endpoint devolve um Resource com nome', function (): void {
    foreach (apiRoutes() as $route) {
        [$controller, $method] = explode('@', $route->getActionName());

        if (array_key_exists($controller, approvedExceptions()) || array_key_exists($route->getActionName(), routesWithoutResource())) {
            continue;
        }

        $type = (new ReflectionMethod($controller, $method))->getReturnType();
        $name = $type instanceof ReflectionNamedType ? $type->getName() : (string) $type;

        expect(str_starts_with($name, 'App\Http\Resources\\') && is_subclass_of($name, JsonResource::class) && $name !== AnonymousResourceCollection::class)
            ->toBeTrue("{$route->methods()[0]} /{$route->uri()} devolve {$name}");
    }
});

// --- Consultas -------------------------------------------------------------

it('toda chamada a model começa por Model::query()', function (): void {
    foreach (appClasses() as $class => $source) {
        if (str_starts_with($class, 'App\\Models\\')) {
            continue;
        }

        preg_match_all('/^use (App\\\\Models\\\\[\w\\\\]+);/m', $source, $imports);
        $models = array_map(fn (string $import): string => class_basename($import), $imports[1]);

        if ($models === []) {
            continue;
        }

        $names = implode('|', $models);
        $code = codeWithoutComments($source);

        expect($code)->not->toMatch("/\b({$names})::(?!query\()[a-z]\w*\(/", "{$class} chama o model sem ::query()")
            ->and($code)->not->toMatch("/\bnew ({$names})\b/", "{$class} instancia o model com new");
    }
});

it('o modo estrito do Eloquent está ligado nos testes (e em dev)', function (): void {
    expect(Model::preventsLazyLoading())->toBeTrue()
        ->and(Model::preventsAccessingMissingAttributes())->toBeTrue()
        ->and(Model::preventsSilentlyDiscardingAttributes())->toBeTrue();
});

// Nada filtra nem preenche sozinho: toda consulta diz a loja e todo registro
// novo grava o `site_id`.
arch('nenhum model tem escopo global')
    ->expect('App')
    ->not->toUse(['Illuminate\Database\Eloquent\Scope', 'Illuminate\Database\Eloquent\Attributes\ScopedBy']);

it('nenhum model registra escopo global nem preenche campo no creating', function (): void {
    foreach (appClasses() as $class => $source) {
        expect($source)->not->toMatch('/addGlobalScope\(|static::creating\(/', "{$class} filtra ou preenche sozinho");
    }
});

// --- Contexto da requisição ------------------------------------------------

// O contexto é da requisição: o controller recebe no método e passa pro
// service. No construtor, a classe ficaria com o da primeira requisição.
it('nenhuma classe recebe o contexto da requisição no construtor', function (): void {
    foreach (array_keys(appClasses()) as $class) {
        $constructor = class_exists($class) ? (new ReflectionClass($class))->getConstructor() : null;

        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            expect((string) $parameter->getType())->not->toBe(REQUEST_CONTEXT_CLASS, "{$class} recebe o contexto no construtor");
        }
    }
})->skip(! class_exists(REQUEST_CONTEXT_CLASS), 'o projeto não tem contexto da requisição');

it('ninguém busca o contexto da requisição no container', function (): void {
    $context = preg_quote(class_basename(REQUEST_CONTEXT_CLASS), '/');

    foreach (appClasses() as $class => $source) {
        expect($source)->not->toMatch("/(app|resolve)\(\s*{$context}::class|->(instance|bound|singleton|make)\(\s*{$context}::class/", "{$class} busca o contexto no container");
    }
})->skip(! class_exists(REQUEST_CONTEXT_CLASS), 'o projeto não tem contexto da requisição');

// --- Deste projeto ---------------------------------------------------------

// As tabelas são do sistemb-back: o academy-back lê e grava, mas não cria nem
// muda tabela. Coluna nova se pede lá (docs/academy-aluno-back.md, "Pedidos ao
// admin"), para os dois lados não se desencontrarem.
it('o academy-back não tem migration', function (): void {
    expect(glob(database_path('migrations/*.php')))->toBe([]);
});
