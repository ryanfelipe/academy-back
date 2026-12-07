<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Um parceiro da página inicial (`academy_partners`). A tabela é do
 * sistemb-back; aqui só se lê.
 *
 * @property int $id
 * @property string $name
 * @property string $image_path o nome do arquivo em `partners/`, no bucket `academy-public`
 * @property int $position
 * @property bool $is_active
 */
class Partner extends Model
{
    protected $table = 'academy_partners';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
