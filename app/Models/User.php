<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A conta do cliente da loja (`users`). A tabela é do sistemb-back (migrations
 * de lá); aqui só se lê e se grava o que a área do aluno usa. O aluno entra com
 * a mesma conta da loja, e a senha é a mesma (`CustomerPassword`).
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $cpf
 * @property string|null $phone
 * @property string|null $avatar_path
 * @property string|null $password
 */
#[Fillable(['name', 'cpf', 'phone', 'avatar_path'])]
#[Hidden(['password', 'legacy_password', 'remember_token'])]
class User extends Authenticatable
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_blocked' => 'boolean',
        ];
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }
}
