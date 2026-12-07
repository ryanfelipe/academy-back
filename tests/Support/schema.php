<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/*
 * As tabelas do banco compartilhado, para os testes (SQLite na memória). São
 * do sistemb-back: aqui ficam as colunas reais (conferidas no banco de dev em
 * 2026-11-26), para o modo estrito pegar o que a consulta não trouxe. Coluna
 * nova lá entra aqui também.
 */

function createUsersTable(): void
{
    Schema::create('users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('phone')->nullable();
        $table->string('nickname')->nullable();
        $table->string('cpf')->nullable();
        $table->string('cnpj')->nullable();
        $table->string('tax_id')->nullable();
        $table->string('general_id')->nullable();
        $table->string('state_registration')->nullable();
        $table->string('municipal_registration')->nullable();
        $table->boolean('is_corporate')->default(false);
        $table->string('corporate_name')->nullable();
        $table->date('date_of_birth')->nullable();
        $table->string('gender', 16)->nullable();
        $table->string('avatar_path')->nullable();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password')->nullable();
        $table->string('legacy_password')->nullable();
        $table->rememberToken();
        $table->unsignedBigInteger('origin_site_id')->default(1);
        $table->boolean('has_substore')->default(false);
        $table->boolean('is_seller_active')->default(false);
        $table->decimal('service_commission_rate', 5, 2)->nullable();
        $table->timestamps();
        $table->boolean('machine_fit_enabled')->default(false);
        $table->boolean('machine_fit_show_badge')->default(false);
        $table->boolean('machine_fit_dim_incompatible')->default(false);
        $table->boolean('machine_fit_hide_incompatible')->default(false);
    });
}

function createEnrollmentsTable(): void
{
    Schema::create('academy_enrollments', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->unsignedBigInteger('cohort_id')->nullable();
        $table->unsignedBigInteger('course_group_id')->nullable();
        $table->unsignedBigInteger('order_id')->nullable();
        $table->string('status');
        $table->timestamp('enrolled_at');
        $table->timestamp('last_enrolled_at')->nullable();
        $table->dateTime('expires_at');
        $table->boolean('is_certificate_analyzed')->default(false);
        $table->string('certificate_code', 64)->nullable();
        $table->dateTime('certificate_issued_at')->nullable();
        $table->unsignedBigInteger('certificate_issued_by')->nullable();
        $table->dateTime('certificate_printed_at')->nullable();
        $table->timestamps();
        $table->unique(['user_id', 'course_id']);
    });
}

/** Os links de login: a tabela é do sistemb-back, que cria os códigos; aqui só se troca. */
function createLoginLinksTable(): void
{
    Schema::create('login_links', function (Blueprint $table): void {
        $table->id();
        $table->char('code_hash', 64)->unique();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('created_by_user_id')->nullable();
        $table->string('destination', 20);
        $table->unsignedBigInteger('site_id')->nullable();
        $table->timestamp('expires_at');
        $table->timestamp('used_at')->nullable();
        $table->timestamps();
    });
}

function createPasswordResetTokensTable(): void
{
    Schema::create('password_reset_tokens', function (Blueprint $table): void {
        $table->string('email')->primary();
        $table->string('token');
        $table->timestamp('created_at')->nullable();
    });
}

/** A fila do banco compartilhado (a mesma `jobs` do sistemb-back). */
function createJobsTable(): void
{
    Schema::create('jobs', function (Blueprint $table): void {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
}

/** Os tokens do Sanctum da loja (o store-back guarda os logins dos clientes aqui). */
function createPersonalAccessTokensTable(): void
{
    Schema::create('personal_access_tokens', function (Blueprint $table): void {
        $table->id();
        $table->string('tokenable_type');
        $table->unsignedBigInteger('tokenable_id');
        $table->text('name');
        $table->string('token', 64)->unique();
        $table->text('abilities')->nullable();
        $table->timestamp('last_used_at')->nullable();
        $table->timestamp('expires_at')->nullable();
        $table->timestamps();
    });
}

/**
 * Uma conta da loja com a senha gravada como a loja grava (bcrypt da senha em
 * minúsculas).
 *
 * @param  array<string, mixed>  $attributes
 */
function makeCustomer(array $attributes = [], string $password = 'segredo123'): User
{
    $user = User::query()->forceCreate([
        'name' => 'Aluna Teste',
        'email' => 'aluna'.uniqid().'@example.com',
        ...$attributes,
    ]);

    $user->forceFill(['password' => Hash::make(mb_strtolower($password))])->save();

    return $user->refresh();
}

/** Uma matrícula do cliente num curso. Por padrão, ativa e no prazo. */
function enroll(User $user, EnrollmentStatus $status = EnrollmentStatus::Active, ?string $expiresAt = null, int $courseId = 1): Enrollment
{
    return Enrollment::query()->forceCreate([
        'user_id' => $user->id,
        'course_id' => $courseId,
        'status' => $status,
        'enrolled_at' => now()->subYear(),
        'expires_at' => $expiresAt ?? now()->addYear(),
    ]);
}

/**
 * Um link de login do Academy que vale por um minuto, como o sistemb-back cria;
 * devolve o código em texto.
 *
 * @param  array<string, mixed>  $attributes
 */
function insertLoginLink(User $account, array $attributes = []): string
{
    $code = 'codigo-'.bin2hex(random_bytes(16));

    DB::table('login_links')->insert([
        'code_hash' => hash('sha256', $code),
        'user_id' => $account->id,
        'destination' => 'academy',
        'expires_at' => now()->addMinute(),
        'created_at' => now(),
        'updated_at' => now(),
        ...$attributes,
    ]);

    return $code;
}
