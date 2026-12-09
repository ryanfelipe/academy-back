<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Minha Conta do aluno (decisão 8 do `docs/academy-aluno-back.md`): a conta é a
 * da loja. Nome, CPF e celular gravam na `users`; o e-mail não muda daqui.
 *
 * A foto é uma só por conta, para loja, Academy, seller e administração (Ryan,
 * 2026-12-08): o mesmo mecanismo do store-back (`Customer/ProfileService`),
 * no mesmo lugar — `avatars/{conta}/{uuid}.jpg` no bucket das imagens (disco
 * `images`), nome novo a cada envio (o navegador não fica com a antiga em
 * cache), e a anterior só sai depois que a nova gravou. Gravada reduzida a
 * 350 px, em JPEG e sem EXIF, com a mesma conta da loja (`shrinkAvatar`,
 * cópia do store-back: quem mudar um muda o outro).
 */
final class AccountService
{
    private const AVATAR_DISK = 'images';

    /** Lado maior da foto de perfil gravada, em pixels (Ryan, 2026-12-09; igual à loja). */
    private const AVATAR_MAX_SIDE = 350;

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
        $path = "avatars/{$student->id}/".Str::uuid().'.jpg';

        if (! Storage::disk(self::AVATAR_DISK)->put($path, $this->shrinkAvatar($photo))) {
            throw new RuntimeException("Avatar upload failed for user {$student->id}.");
        }

        $student->update(['avatar_path' => $path]);

        if ($previousPath !== null) {
            Storage::disk(self::AVATAR_DISK)->delete($previousPath);
        }

        return $student;
    }

    /**
     * A foto como vai pro endereço público: no máximo 350 px no lado maior (a
     * pequena não aumenta), em JPEG e sem os dados da câmera (EXIF, que pode
     * trazer o lugar onde foi tirada) — a imagem é redesenhada, e só a
     * orientação do EXIF é aplicada antes, pra foto do celular não sair
     * deitada. O fundo transparente do PNG/WebP vira branco.
     */
    private function shrinkAvatar(UploadedFile $photo): string
    {
        // Arquivo que passa como imagem mas não abre gera aviso do GD e volta false.
        $source = @imagecreatefromstring((string) $photo->getContent());

        if ($source === false) {
            throw ValidationException::withMessages(['avatar' => 'The avatar could not be read as an image.']);
        }

        $image = $this->uprightAvatar($source, $photo);
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::AVATAR_MAX_SIDE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * Aplica a orientação que a câmera gravou no EXIF do JPEG (1 a 8): gira
     * e, nos valores espelhados (2, 4, 5, 7), espelha na horizontal.
     */
    private function uprightAvatar(GdImage $image, UploadedFile $photo): GdImage
    {
        if ($photo->getMimeType() !== 'image/jpeg') {
            return $image;
        }

        // EXIF quebrado gera aviso e a foto segue sem girar.
        $orientation = (int) ((@exif_read_data($photo->getRealPath()) ?: [])['Orientation'] ?? 1);

        $image = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        } ?: $image;

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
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
