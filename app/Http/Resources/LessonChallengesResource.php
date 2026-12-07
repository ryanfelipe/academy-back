<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Challenge;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Os desafios que o aluno mandou na aula, do mais antigo ao mais novo (como
 * no academy de hoje).
 *
 * @property array{course_slug: string, lesson_id: int, challenges: Collection<int, Challenge>} $resource
 */
final class LessonChallengesResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /** @var list<ChallengeResource> */
            'challenges' => $this->resource['challenges']
                ->map(fn (Challenge $challenge): ChallengeResource => new ChallengeResource([
                    'course_slug' => $this->resource['course_slug'],
                    'challenge' => $challenge,
                ]))
                ->values(),
        ];
    }
}
