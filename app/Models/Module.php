<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Um módulo do curso (`academy_modules`, em ordem por `position`). A tabela é
 * do sistemb-back; aqui só se lê.
 *
 * @property int $id
 * @property int $course_id
 * @property string $name
 * @property int $position
 * @property-read Collection<int, Lesson> $lessons
 */
class Module extends Model
{
    use SoftDeletes;

    protected $table = 'academy_modules';

    /** As aulas, em ordem (aula apagada fica de fora). @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('position')->orderBy('id');
    }
}
