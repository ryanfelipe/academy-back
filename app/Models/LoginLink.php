<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Um link de login: o código de uso único com que a administração entra na conta
 * de um aluno, sem a senha dele. Quem cria é o sistemb-back (a tabela é dele);
 * aqui o código é só trocado pelo login. No banco fica o hash, nunca o código.
 *
 * @property int $user_id
 */
final class LoginLink extends Model {}
