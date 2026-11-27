<?php

declare(strict_types=1);

use App\Enums\ApiErrorCode;
use App\Enums\ValidationErrorCode;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Contrato de erro das rotas api/*: toda resposta não-2xx é {code, message},
 * mais `errors` na validação — nunca stack trace, SQL, model ou mensagem de
 * exceção interna. As rotas de exercício são registradas aqui mesmo, sem
 * grupo de middleware e sem banco.
 */
beforeEach(function (): void {
    config(['logging.default' => 'null']);

    Route::prefix('api/_test')->group(function (): void {
        Route::post('validation', fn (Request $request): array => $request->validate([
            'name' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'min:8'],
            'card_number' => ['required', 'digits_between:13,19'],
        ]));
        Route::get('business', fn () => throw new ApiException(ApiErrorCode::InvalidCredentials));
        Route::get('business-custom', fn () => throw new ApiException(ApiErrorCode::Forbidden, 'Only the owner can do this.'));
        Route::get('model', fn () => throw (new ModelNotFoundException)->setModel(User::class));
        Route::get('abort', fn () => abort(404));
        Route::get('boom', fn () => throw new RuntimeException('secret detail: SELECT * FROM users'));
        Route::get('protected', fn (): string => 'ok')->middleware('auth');
        Route::get('only-get', fn (): string => 'ok');
    });

    Route::get('_test/web', fn () => throw new ApiException(ApiErrorCode::InvalidCredentials));
});

it('422 de validação: code, message e um item {rule, message} por regra que falhou', function (): void {
    $response = $this->postJson('/api/_test/validation', [
        'name' => '',
        'email' => 'not-an-email',
        'password' => '123',
        'card_number' => '12',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('message', 'Invalid data.')
        ->assertJsonPath('errors.name.0.rule', 'required')
        ->assertJsonPath('errors.email.0.rule', 'email')
        ->assertJsonPath('errors.password.0.rule', 'min')
        ->assertJsonPath('errors.card_number.0.rule', 'digits_between');

    foreach ($response->json('errors') as $items) {
        foreach ($items as $item) {
            expect(array_keys($item))->toBe(['rule', 'message'])
                ->and($item['message'])->toBeString()->not->toBe('');
        }
    }

    expect(array_keys($response->json()))->toBe(['code', 'message', 'errors']);
});

it('ApiException: status e code do enum, com a mensagem padrão ou a especializada', function (): void {
    $this->getJson('/api/_test/business')
        ->assertStatus(401)
        ->assertExactJson(['code' => 'INVALID_CREDENTIALS', 'message' => 'Invalid email or password.']);

    $this->getJson('/api/_test/business-custom')
        ->assertStatus(403)
        ->assertExactJson(['code' => 'FORBIDDEN', 'message' => 'Only the owner can do this.']);
});

it('404: rota inexistente, findOrFail e abort(404) viram NOT_FOUND sem citar o model', function (): void {
    foreach (['/api/_test/nope', '/api/_test/model', '/api/_test/abort'] as $path) {
        $this->getJson($path)
            ->assertStatus(404)
            ->assertExactJson(['code' => 'NOT_FOUND', 'message' => 'Resource not found.']);
    }
});

it('401 sem login vira UNAUTHENTICATED; 405 vira METHOD_NOT_ALLOWED', function (): void {
    $this->getJson('/api/_test/protected')
        ->assertStatus(401)
        ->assertExactJson(['code' => 'UNAUTHENTICATED', 'message' => 'Unauthenticated.']);

    $this->postJson('/api/_test/only-get')
        ->assertStatus(405)
        ->assertExactJson(['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Method not allowed.']);
});

it('500 vira INTERNAL_ERROR sem vazar detalhe algum', function (): void {
    $response = $this->getJson('/api/_test/boom');

    $response->assertStatus(500)
        ->assertExactJson(['code' => 'INTERNAL_ERROR', 'message' => 'Internal error. Try again.']);

    expect($response->getContent())->not->toContain('secret')->not->toContain('SELECT');
});

it('rota fora de api/* mantém o padrão do framework (sem code)', function (): void {
    $this->getJson('/_test/web')
        ->assertStatus(500)
        ->assertJsonMissingPath('code');
});

it('todo ApiErrorCode tem status HTTP de erro e mensagem', function (): void {
    foreach (ApiErrorCode::cases() as $code) {
        expect($code->status())->toBeGreaterThanOrEqual(400)->toBeLessThan(600)
            ->and($code->message())->not->toBe('');
    }
});

it('ValidationErrorCode::fromRule aceita o StudlyCase do Validator, junta os obrigatórios condicionais em required e cai em invalid', function (): void {
    expect(ValidationErrorCode::fromRule('DigitsBetween'))->toBe(ValidationErrorCode::DigitsBetween)
        ->and(ValidationErrorCode::fromRule('Regex'))->toBe(ValidationErrorCode::InvalidFormat)
        ->and(ValidationErrorCode::fromRule('required'))->toBe(ValidationErrorCode::Required)
        ->and(ValidationErrorCode::fromRule('RequiredWithout'))->toBe(ValidationErrorCode::Required)
        ->and(ValidationErrorCode::fromRule('RequiredIf'))->toBe(ValidationErrorCode::Required)
        ->and(ValidationErrorCode::fromRule('Present'))->toBe(ValidationErrorCode::Required)
        ->and(ValidationErrorCode::fromRule('Illuminate\\Validation\\Rules\\Enum'))->toBe(ValidationErrorCode::Invalid)
        ->and(ValidationErrorCode::fromRule(''))->toBe(ValidationErrorCode::Invalid);
});
