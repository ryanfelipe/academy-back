<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/*
 * A página inicial (`GET /api/home`): o vídeo do topo e os parceiros ativos,
 * em ordem. Os cursos vêm de `/api/courses`.
 */

beforeEach(function (): void {
    createUsersTable();
    createPartnersTable();
});

it('pede login', function (): void {
    $this->getJson('/api/home')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('devolve o vídeo e os parceiros ativos na ordem do admin', function (): void {
    DB::table('academy_partners')->insert([
        ['name' => 'Segunda', 'image_path' => 'b.png', 'position' => 2, 'is_active' => true],
        ['name' => 'Inativa', 'image_path' => 'c.png', 'position' => 0, 'is_active' => false],
        ['name' => 'Primeira', 'image_path' => 'a.png', 'position' => 1, 'is_active' => true],
    ]);

    $this->actingAs(makeCustomer())->getJson('/api/home')
        ->assertOk()
        ->assertExactJson(['data' => [
            'hero_video_url' => 'https://academy-public.test/home/video_academy.mp4',
            'partners' => [
                ['name' => 'Primeira', 'image_url' => 'https://academy-public.test/partners/a.png'],
                ['name' => 'Segunda', 'image_url' => 'https://academy-public.test/partners/b.png'],
            ],
        ]]);
});
