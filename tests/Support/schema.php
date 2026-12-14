<?php

declare(strict_types=1);

use App\Enums\EnrollmentStatus;
use App\Models\Course;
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
        $table->boolean('is_blocked')->default(false);
        $table->text('blocked_reason')->nullable();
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

/** As integrações de cada loja (`site_integrations` do sistemb-back): o Zendesk e outros. */
function createSiteIntegrationsTable(): void
{
    Schema::create('site_integrations', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('site_id');
        $table->string('integration', 20);
        $table->text('credentials')->nullable();
        $table->unsignedBigInteger('updated_by')->nullable();
        $table->timestamps();

        $table->unique(['site_id', 'integration']);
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

/** Os cursos do Academy (a tabela é do sistemb-back). */
function createCoursesTable(): void
{
    Schema::create('academy_courses', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('slug')->unique();
        $table->text('description')->nullable();
        $table->string('instructor_name')->nullable();
        $table->unsignedBigInteger('seller_id')->nullable();
        $table->string('thumbnail')->nullable();
        $table->string('card_image')->nullable();
        $table->string('enrollment_url')->nullable();
        $table->string('renewal_url')->nullable();
        $table->boolean('show_in_showcase')->default(true);
        $table->boolean('is_active')->default(true);
        $table->boolean('sequential_release')->default(false);
        $table->unsignedTinyInteger('min_module_progress')->nullable();
        $table->unsignedTinyInteger('certificate_min_progress')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
}

/** Os módulos e as aulas dos cursos (as tabelas são do sistemb-back). */
function createModulesAndLessonsTables(): void
{
    Schema::create('academy_modules', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('course_id');
        $table->string('name');
        $table->unsignedSmallInteger('position')->default(0);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('academy_lessons', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('module_id');
        $table->string('name');
        $table->unsignedSmallInteger('position')->default(0);
        $table->string('streaming_type')->default('VDO');
        $table->string('video_id')->default('');
        $table->unsignedInteger('duration_seconds')->default(0);
        $table->boolean('has_challenge')->default(false);
        $table->text('description')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
}

/** O progresso do aluno no curso (a tabela é do sistemb-back). */
function createCourseProgressTable(): void
{
    Schema::create('academy_course_progress', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->unsignedTinyInteger('progress_percent')->default(0);
        $table->timestamps();
        $table->unique(['user_id', 'course_id']);
    });
}

/** Os parceiros da página inicial (a tabela é do sistemb-back). */
function createPartnersTable(): void
{
    Schema::create('academy_partners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('image_path');
        $table->string('link_url')->nullable();
        $table->unsignedSmallInteger('position')->default(0);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
}

/**
 * Um curso; por padrão ativo e na vitrine.
 *
 * @param  array<string, mixed>  $attributes
 */
function makeCourse(array $attributes = []): Course
{
    $slug = $attributes['slug'] ?? 'curso-'.uniqid();

    return Course::query()->forceCreate([
        'name' => 'Curso '.$slug,
        'slug' => $slug,
        'card_image' => $slug.'.png',
        'enrollment_url' => 'https://loja.test/venda/'.$slug,
        'renewal_url' => 'https://loja.test/renovar/'.$slug,
        ...$attributes,
    ]);
}

/** Um módulo com aulas da duração dada (segundos); devolve o id do módulo. */
function addModuleWithLessons(Course $course, array $durations, bool $moduleDeleted = false): int
{
    $moduleId = DB::table('academy_modules')->insertGetId([
        'course_id' => $course->id,
        'name' => 'Módulo',
        'deleted_at' => $moduleDeleted ? now() : null,
    ]);

    foreach ($durations as $seconds) {
        DB::table('academy_lessons')->insert(['module_id' => $moduleId, 'name' => 'Aula', 'duration_seconds' => $seconds]);
    }

    return $moduleId;
}

/** O que o aluno grava na aula: progresso, avaliação e anotação (as tabelas são do sistemb-back). */
function createLessonStudentTables(): void
{
    Schema::create('academy_lesson_progress', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('lesson_id');
        $table->unsignedBigInteger('course_id');
        $table->json('watched_buckets')->nullable();
        $table->unsignedSmallInteger('watched_buckets_count')->default(0);
        $table->boolean('is_completed')->default(false);
        $table->unsignedInteger('last_position_seconds')->default(0);
        $table->timestamp('last_viewed_at')->nullable();
        $table->timestamps();
        $table->unique(['user_id', 'lesson_id']);
    });

    Schema::create('academy_lesson_ratings', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('lesson_id');
        $table->unsignedTinyInteger('rating');
        $table->timestamps();
        $table->unique(['user_id', 'lesson_id']);
    });

    Schema::create('academy_lesson_notes', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('lesson_id');
        $table->text('content');
        $table->timestamps();
        $table->unique(['user_id', 'lesson_id']);
    });
}

/** Os materiais e os tópicos das aulas (as tabelas são do sistemb-back). */
function createLessonContentTables(): void
{
    Schema::create('academy_lesson_materials', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('lesson_id');
        $table->string('name');
        $table->string('file_url');
        $table->unsignedSmallInteger('position')->default(0);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('academy_lesson_topics', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('lesson_id');
        $table->string('title');
        $table->unsignedInteger('time_seconds')->nullable();
        $table->unsignedSmallInteger('position')->default(0);
        $table->timestamps();
    });
}

/** Todas as tabelas da página do curso e da aula. */
function createCourseContentSchema(): void
{
    createUsersTable();
    createEnrollmentsTable();
    createCoursesTable();
    createModulesAndLessonsTables();
    createCourseProgressTable();
    createLessonStudentTables();
    createLessonContentTables();
    createChallengesTable();
}

/** `academy_challenges`, com as colunas da tabela do sistemb-back. */
function createChallengesTable(): void
{
    Schema::create('academy_challenges', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('lesson_id');
        $table->unsignedBigInteger('user_id');
        $table->string('original_name');
        $table->string('file_path');
        $table->string('preview_path')->nullable();
        $table->string('extension', 16);
        $table->text('submission_notes')->nullable();
        $table->string('status')->default('pending');
        $table->text('staff_notes')->nullable();
        $table->unsignedTinyInteger('grade')->nullable();
        $table->string('response_file')->nullable();
        $table->string('response_video')->nullable();
        $table->unsignedBigInteger('reviewed_by')->nullable();
        $table->timestamp('reviewed_at')->nullable();
        $table->timestamps();
    });
}

/** `academy_support_requests`, com as colunas da tabela do sistemb-back. */
function createSupportRequestsTable(): void
{
    Schema::create('academy_support_requests', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('user_id');
        $table->foreignId('course_id');
        $table->foreignId('lesson_id');
        $table->text('message');
        $table->string('attachment')->nullable();
        $table->timestamps();
    });
}

/**
 * Uma aula num módulo novo ou dado, com os atributos dados; devolve o id da aula.
 *
 * @param  array<string, mixed>  $attributes
 */
function addLesson(int $moduleId, array $attributes = []): int
{
    return DB::table('academy_lessons')->insertGetId([
        'module_id' => $moduleId,
        'name' => 'Aula',
        'streaming_type' => 'VIMEO',
        'video_id' => '123456',
        'duration_seconds' => 600,
        ...$attributes,
    ]);
}

/**
 * Um módulo do curso; devolve o id.
 *
 * @param  array<string, mixed>  $attributes
 */
function addModule(Course $course, array $attributes = []): int
{
    return DB::table('academy_modules')->insertGetId(['course_id' => $course->id, 'name' => 'Módulo', ...$attributes]);
}
