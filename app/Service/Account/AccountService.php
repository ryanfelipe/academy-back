<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Minha Conta do aluno (decisão 8 do `docs/academy-aluno-back.md`): a conta é a
 * da loja. Nome, CPF e celular gravam na `users`; o e-mail não muda daqui.
 *
 * A foto é uma só por conta, para loja, Academy, seller e administração (Ryan,
 * 2026-12-08): o mesmo mecanismo do store-back (`Customer/ProfileService`),
 * no mesmo lugar — `avatars/{conta}/{uuid}.ext` no bucket das imagens (disco
 * `images`), nome novo a cada envio (o navegador não fica com a antiga em
 * cache), e a anterior só sai depois que a nova gravou.
 */
final class AccountService
{
    private const AVATAR_DISK = 'images';

    /**
     * @param  array{name: string, cpf?: string|null, phone?: string|null}  $data
     */
    public function update(User $student, array $data): User
    {
        $student->update([
            'name' => $data['name'],
            'cpf' => $this->filledOrNull($data['cpf'] ?? null),
            'phone' => $this->filledOrNull($data['phone'] ?? null),
        ]);

        return $student;
    }

    public function updateAvatar(User $student, UploadedFile $photo): User
    {
        $previousPath = $student->avatar_path;
        $path = $photo->storeAs("avatars/{$student->id}", Str::uuid().'.'.$photo->extension(), self::AVATAR_DISK);

        if ($path === false) {
            throw new RuntimeException("Avatar upload failed for user {$student->id}.");
        }

        $student->update(['avatar_path' => $path]);

        if ($previousPath !== null) {
            Storage::disk(self::AVATAR_DISK)->delete($previousPath);
        }

        return $student;
    }

    /** Tira a foto: apaga o arquivo e limpa o caminho. */
    public function removeAvatar(User $student): void
    {
        if ($student->avatar_path !== null) {
            Storage::disk(self::AVATAR_DISK)->delete($student->avatar_path);
            $student->update(['avatar_path' => null]);
        }
    }

    private function filledOrNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
