<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;
use App\Service\Certificate\CertificatePdfService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/*
 * Os certificados do aluno (`/api/certificates`), como no academy de hoje:
 * a lista das matrículas com o código dado pela equipe, o PDF gerado na hora
 * (a primeira impressão grava a data) e a verificação pública pelo código.
 */

beforeEach(function (): void {
    createCourseContentSchema();
    $this->travelTo('2026-12-07 10:00:00');
    $this->student = makeCustomer(['name' => 'Maria Aparecida']);
    $this->course = makeCourse(['slug' => 'wilcom', 'name' => 'Curso Wilcom Experience', 'card_image' => 'wilcom.png']);
});

function certify(object $enrollment, string $code, array $attributes = []): void
{
    $enrollment->forceFill(['certificate_code' => $code, ...$attributes])->save();
}

it('lista os certificados do aluno, mesmo de matrícula cancelada ou de curso apagado', function (): void {
    certify(enroll($this->student, courseId: $this->course->id), 'AAA-111-AAA');
    $canceled = makeCourse(['slug' => 'antigo', 'name' => 'Curso Antigo', 'card_image' => null]);
    certify(enroll($this->student, EnrollmentStatus::Canceled, courseId: $canceled->id), 'BBB-222-BBB');
    $canceled->delete();
    enroll($this->student, courseId: makeCourse(['slug' => 'sem'])->id);
    certify(enroll($this->student, courseId: makeCourse(['slug' => 'vazio'])->id), '');
    certify(enroll(makeCustomer(), courseId: $this->course->id), 'CCC-333-CCC');

    $this->actingAs($this->student)->getJson('/api/certificates')
        ->assertOk()
        ->assertExactJson(['data' => ['certificates' => [
            [
                'code' => 'AAA-111-AAA',
                'course_name' => 'Curso Wilcom Experience',
                'card_image_url' => 'https://academy-public.test/courses/wilcom.png',
                'pdf_url' => '/api/certificates/AAA-111-AAA/pdf',
            ],
            [
                'code' => 'BBB-222-BBB',
                'course_name' => 'Curso Antigo',
                'card_image_url' => null,
                'pdf_url' => '/api/certificates/BBB-222-BBB/pdf',
            ],
        ]]]);
});

it('a lista e o PDF pedem login', function (): void {
    $this->getJson('/api/certificates')->assertUnauthorized();
    $this->getJson('/api/certificates/AAA-111-AAA/pdf')->assertUnauthorized();
});

it('gera o PDF na hora e abre no navegador', function (): void {
    certify(enroll($this->student, courseId: $this->course->id), 'AAA-111-AAA');

    $response = $this->actingAs($this->student)->get('/api/certificates/AAA-111-AAA/pdf');

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('content-disposition', 'inline; filename="certificado-AAA-111-AAA.pdf"');
    expect(substr((string) $response->getContent(), 0, 5))->toBe('%PDF-');
});

it('a primeira impressão grava a data, que sai no certificado e não muda mais', function (): void {
    config(['services.academy_url' => 'https://academy.e-bordados.net/']);
    $enrollment = enroll($this->student, courseId: $this->course->id);
    certify($enrollment, 'AAA-111-AAA');
    $dates = [];
    $this->mock(CertificatePdfService::class)
        ->shouldReceive('render')
        ->twice()
        ->withArgs(function (string $name, CarbonInterface $printedAt, string $code, string $url) use (&$dates): bool {
            $dates[] = $printedAt->toDateTimeString();

            return $name === 'Maria Aparecida'
                && $code === 'AAA-111-AAA'
                && $url === 'https://academy.e-bordados.net/certificado/AAA-111-AAA';
        })
        ->andReturn('%PDF-teste');

    $this->actingAs($this->student)->get('/api/certificates/AAA-111-AAA/pdf')->assertOk();
    $this->travelTo('2027-01-15 08:00:00');
    $this->actingAs($this->student)->get('/api/certificates/AAA-111-AAA/pdf')->assertOk();

    expect($dates)->toBe(['2026-12-07 10:00:00', '2026-12-07 10:00:00'])
        ->and($enrollment->refresh()->certificate_printed_at->toDateTimeString())->toBe('2026-12-07 10:00:00');
});

it('certificado de outro aluno ou que não existe é 404', function (): void {
    certify(enroll(makeCustomer(), courseId: $this->course->id), 'CCC-333-CCC');
    enroll($this->student, courseId: $this->course->id);

    $this->actingAs($this->student)->getJson('/api/certificates/CCC-333-CCC/pdf')->assertNotFound();
    $this->actingAs($this->student)->getJson('/api/certificates/NAO-EXI-STE/pdf')->assertNotFound();

    expect(DB::table('academy_enrollments')->whereNotNull('certificate_printed_at')->count())->toBe(0);
});

it('a verificação é pública: o aluno, o curso e a data do certificado', function (): void {
    certify(enroll($this->student, EnrollmentStatus::Canceled, courseId: $this->course->id), 'AAA-111-AAA', [
        'certificate_issued_at' => '2026-11-01 09:00:00',
        'certificate_printed_at' => '2026-11-20 15:30:00',
    ]);

    $this->getJson('/api/certificates/AAA-111-AAA')
        ->assertOk()
        ->assertExactJson(['data' => [
            'code' => 'AAA-111-AAA',
            'student_name' => 'Maria Aparecida',
            'course_name' => 'Curso Wilcom Experience',
            'issued_on' => '2026-11-20',
        ]]);
});

it('a verificação antes da primeira impressão mostra a data da emissão', function (): void {
    certify(enroll($this->student, courseId: $this->course->id), 'AAA-111-AAA', ['certificate_issued_at' => '2026-11-01 09:00:00']);

    $this->getJson('/api/certificates/AAA-111-AAA')->assertOk()->assertJsonPath('data.issued_on', '2026-11-01');
});

it('a verificação de código que não existe é 404 e não grava nada', function (): void {
    enroll($this->student, courseId: $this->course->id);

    $this->getJson('/api/certificates/NAO-EXI-STE')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
    $this->getJson('/api/certificates/')->assertUnauthorized();
});
