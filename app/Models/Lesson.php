<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Uma aula do módulo (`academy_lessons`, em ordem por `position`). A tabela é
 * do sistemb-back; aqui só se lê.
 *
 * @property int $id
 * @property int $module_id
 * @property string $name
 * @property int $position
 * @property int $duration_seconds a duração do vídeo, que o admin busca na plataforma
 * @property string $streaming_type `VDO` (VdoCipher) ou `VIMEO`
 * @property string $video_id o id do vídeo na plataforma
 * @property bool $has_challenge
 * @property string|null $description
 * @property-read Module $module
 */
class Lesson extends Model
{
    use SoftDeletes;

    protected $table = 'academy_lessons';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'has_challenge' => 'boolean',
        ];
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** Os materiais, em ordem (material apagado fica de fora). @return HasMany<LessonMaterial, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(LessonMaterial::class)->orderBy('position')->orderBy('id');
    }

    /** Os tópicos (capítulos do vídeo), em ordem. @return HasMany<LessonTopic, $this> */
    public function topics(): HasMany
    {
        return $this->hasMany(LessonTopic::class)->orderBy('position')->orderBy('id');
    }
}
