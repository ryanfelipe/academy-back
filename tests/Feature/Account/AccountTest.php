<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * Minha Conta (`/api/account`): a conta é a da loja. Nome, CPF e celular gravam
 * na `users`, com as regras da loja; o e-mail não muda. A foto é uma só por
 * conta, no mesmo lugar da loja (`avatars/{conta}/` no bucket das imagens).
 */

beforeEach(function (): void {
    createUsersTable();
    createEnrollmentsTable();
    Storage::fake('images');
    config(['services.store_images.url' => 'https://img.test']);
    $this->student = makeCustomer(['name' => 'Aluna', 'cpf' => '529.982.247-25', 'phone' => '11 99999-0000']);
    enroll($this->student);
});

it('mostra os dados da conta', function (): void {
    $this->student->update(['avatar_path' => 'avatars/1/foto.jpg']);

    $this->actingAs($this->student)->getJson('/api/account')
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $this->student->id,
            'name' => 'Aluna',
            'email' => $this->student->email,
            'cpf' => '529.982.247-25',
            'phone' => '11 99999-0000',
            'avatar_url' => 'https://img.test/avatars/1/foto.jpg',
        ]]);
});

it('grava nome, CPF e celular; o e-mail não muda', function (): void {
    $email = $this->student->email;

    $this->actingAs($this->student)->putJson('/api/account', [
        'name' => ' Aluna Nova ',
        'cpf' => '11144477735',
        'phone' => '21 98888-1111',
        'email' => 'outro@example.com',
    ])->assertOk()->assertJsonPath('data.name', 'Aluna Nova');

    $user = $this->student->refresh();
    expect($user->name)->toBe('Aluna Nova')
        ->and($user->cpf)->toBe('11144477735')
        ->and($user->phone)->toBe('21 98888-1111')
        ->and($user->email)->toBe($email);
});

it('CPF e celular são opcionais: vazios limpam a coluna', function (): void {
    $this->actingAs($this->student)->putJson('/api/account', ['name' => 'Aluna', 'cpf' => '', 'phone' => null])
        ->assertOk()
        ->assertJsonPath('data.cpf', null)
        ->assertJsonPath('data.phone', null);
});

it('recusa CPF com dígito errado e nome vazio', function (array $body, string $field): void {
    $this->actingAs($this->student)->putJson('/api/account', $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect($this->student->refresh()->cpf)->toBe('529.982.247-25');
})->with([
    'CPF inválido' => [['name' => 'Aluna', 'cpf' => '529.982.247-24'], 'cpf'],
    'sequência repetida' => [['name' => 'Aluna', 'cpf' => '111.111.111-11'], 'cpf'],
    'sem nome' => [['name' => '', 'cpf' => '52998224725'], 'name'],
]);

it('troca a foto: a nova vai para avatars/{conta}/ e a anterior sai', function (): void {
    Storage::disk('images')->put('avatars/antiga.jpg', 'x');
    $this->student->update(['avatar_path' => 'avatars/antiga.jpg']);

    $response = $this->actingAs($this->student)->post('/api/account/avatar', [
        'avatar' => UploadedFile::fake()->image('foto.png', 512, 512),
    ], ['Accept' => 'application/json']);

    $path = $this->student->refresh()->avatar_path;
    $response->assertOk()->assertJsonPath('data.avatar_url', "https://img.test/{$path}");
    expect($path)->toMatch("#^avatars/{$this->student->id}/[0-9a-f-]{36}\\.jpg$#");
    Storage::disk('images')->assertExists($path);
    Storage::disk('images')->assertMissing('avatars/antiga.jpg');
});

it('reduz a 350 px no lado maior, em JPEG, sem aumentar a pequena', function (): void {
    $this->actingAs($this->student)->post('/api/account/avatar', ['avatar' => UploadedFile::fake()->image('recorte.png', 512, 512)], ['Accept' => 'application/json'])->assertOk();
    $cropped = getimagesizefromstring(Storage::disk('images')->get($this->student->refresh()->avatar_path));
    $this->actingAs($this->student)->post('/api/account/avatar', ['avatar' => UploadedFile::fake()->image('pequena.jpg', 120, 80)], ['Accept' => 'application/json'])->assertOk();
    $small = getimagesizefromstring(Storage::disk('images')->get($this->student->refresh()->avatar_path));

    expect([$cropped[0], $cropped[1], $cropped['mime']])->toBe([350, 350, 'image/jpeg'])
        ->and([$small[0], $small[1]])->toBe([120, 80]);
});

it('aplica a orientação do EXIF e grava sem EXIF', function (): void {
    // Foto deitada (400×200) com Orientation = 6: a câmera manda girar 90° no sentido horário.
    $jpeg = UploadedFile::fake()->image('celular.jpg', 400, 200)->getContent();
    $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
    $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    $file = UploadedFile::fake()->createWithContent('celular.jpg', $withExif);
    expect(exif_read_data($file->getRealPath())['Orientation'])->toBe(6);

    $this->actingAs($this->student)->post('/api/account/avatar', ['avatar' => $file], ['Accept' => 'application/json'])->assertOk();
    $saved = Storage::disk('images')->get($this->student->refresh()->avatar_path);

    expect(array_slice(getimagesizefromstring($saved), 0, 2))->toBe([175, 350])
        ->and($saved)->not->toContain('Exif');
});

it('arquivo que passa como imagem mas não abre dá 422 no avatar', function (): void {
    $broken = substr(UploadedFile::fake()->image('quebrada.jpg', 300, 300)->getContent(), 0, 200);

    $this->actingAs($this->student)->post('/api/account/avatar', ['avatar' => UploadedFile::fake()->createWithContent('quebrada.jpg', $broken)], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.avatar.0.rule', 'invalid');
    expect($this->student->refresh()->avatar_path)->toBeNull();
});

it('só aceita imagem JPEG, PNG ou WebP de até 5 MB', function (UploadedFile $file): void {
    $this->actingAs($this->student)->post('/api/account/avatar', ['avatar' => $file], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('avatar');

    expect($this->student->refresh()->avatar_path)->toBeNull();
})->with([
    'gif' => fn (): UploadedFile => UploadedFile::fake()->image('a.gif'),
    'pdf' => fn (): UploadedFile => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
    'grande' => fn (): UploadedFile => UploadedFile::fake()->image('a.jpg')->size(5121),
]);

it('tira a foto: apaga o arquivo e limpa o caminho', function (): void {
    Storage::disk('images')->put('avatars/1/foto.jpg', 'x');
    $this->student->update(['avatar_path' => 'avatars/1/foto.jpg']);

    $this->actingAs($this->student)->deleteJson('/api/account/avatar')
        ->assertOk()
        ->assertExactJson(['data' => ['deleted' => true]]);

    expect($this->student->refresh()->avatar_path)->toBeNull();
    Storage::disk('images')->assertMissing('avatars/1/foto.jpg');
});

it('sem login é 401', function (): void {
    $this->getJson('/api/account')->assertUnauthorized();
    $this->putJson('/api/account', ['name' => 'X'])->assertUnauthorized();
});
