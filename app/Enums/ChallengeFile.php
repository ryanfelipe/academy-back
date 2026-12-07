<?php

declare(strict_types=1);

namespace App\Enums;

/** Os arquivos de um desafio que o aluno baixa ou vê. */
enum ChallengeFile: string
{
    /** O `.emb` que o aluno mandou */
    case Submission = 'submission';

    /** A prévia do bordado, que o legado gerava (os desafios novos não têm) */
    case Preview = 'preview';

    /** O arquivo revisado que a equipe anexou na correção */
    case Response = 'response';
}
