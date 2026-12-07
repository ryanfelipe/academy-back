<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Um curso do Academy (`academy_courses`). A tabela é do sistemb-back, que cria
 * e edita o conteúdo; aqui só se lê. Curso apagado (soft delete) não aparece.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $card_image o nome do arquivo em `courses/`, no bucket `academy-public`
 * @property string|null $enrollment_url a página de venda
 * @property string|null $renewal_url a página de renovação
 * @property bool $is_active
 * @property bool $show_in_showcase
 * @property string|null $instructor_name
 * @property string|null $description
 * @property bool $sequential_release o próximo módulo só abre com `min_module_progress` no anterior
 * @property int|null $min_module_progress
 */
class Course extends Model
{
    use SoftDeletes;

    protected $table = 'academy_courses';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'show_in_showcase' => 'boolean',
            'sequential_release' => 'boolean',
            'min_module_progress' => 'integer',
        ];
    }

    /** Os módulos, em ordem (módulo apagado fica de fora). @return HasMany<Module, $this> */
    public function modules(): HasMany
    {
        return $this->hasMany(Module::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** As aulas do curso, pelos módulos (módulo e aula apagados ficam de fora). @return HasManyThrough<Lesson, Module, $this> */
    public function lessons(): HasManyThrough
    {
        return $this->hasManyThrough(Lesson::class, Module::class);
    }

    /**
     * O progresso no curso, um por aluno: carregue filtrado pelo aluno.
     *
     * @return HasMany<CourseProgress, $this>
     */
    public function studentProgress(): HasMany
    {
        return $this->hasMany(CourseProgress::class);
    }
}
