<?php

declare(strict_types=1);

namespace App\Modules\Files\Services;

use App\Modules\Files\Contracts\PublicImageStore;
use App\Modules\Files\Models\File;
use App\Shared\Http\Problem\ProblemException;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class PublicImageStoreService implements PublicImageStore
{
    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Tope técnico de píxeles: abrir una imagen mayor agotaría la memoria del proceso. */
    private const MAX_PIXELS = 25_000_000;

    public function __construct(private readonly FileService $files) {}

    public function store(UploadedFile $file, string $ownerType, string $ownerId, int $maxSide): string
    {
        $mime = (string) $file->getMimeType();
        $path = (string) $file->getRealPath();
        $size = in_array($mime, self::MIMES, true) ? @getimagesize($path) : false;
        if ($size === false) {
            throw ProblemException::validation(['file' => ['Use una imagen JPG, PNG o WebP.']]);
        }
        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw ProblemException::validation(['file' => ['La imagen es demasiado grande. Use una de hasta 25 megapíxeles.']]);
        }

        [$small, $type] = $this->shrink($path, $mime, $maxSide);
        try {
            $upload = new UploadedFile($small, pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME).'.'.$type, 'image/'.$type, null, true);

            return (string) $this->files->upload($upload, ['visibility' => 'internal', 'attachable_type' => $ownerType, 'attachable_id' => $ownerId])->id;
        } finally {
            @unlink($small);
        }
    }

    public function belongs(string $id, string $ownerType): bool
    {
        return File::query()->whereKey($id)->where('attachable_type', $ownerType)->where('scan_status', '<>', 'infected')->exists();
    }

    public function open(string $id, string $ownerType): ?array
    {
        $file = File::query()->withoutGlobalScope('organization')->whereKey($id)->where('attachable_type', $ownerType)->where('scan_status', '<>', 'infected')->first();
        $stream = $file === null ? null : Storage::disk((string) $file->disk)->readStream($file->path);

        return is_resource($stream) ? ['mime' => (string) $file->mime_type, 'stream' => $stream] : null;
    }

    /** Vuelve a dibujar la imagen: así pesa menos y no conserva datos ocultos (ubicación, cámara). @return array{0: string, 1: string} archivo y tipo */
    private function shrink(string $path, string $mime, int $maxSide): array
    {
        $img = @imagecreatefromstring((string) file_get_contents($path));
        if (! $img instanceof GdImage) {
            throw ProblemException::validation(['file' => ['No se pudo leer la imagen. Pruebe con otra.']]);
        }
        $turn = $mime === 'image/jpeg' && function_exists('exif_read_data') ? [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 0)] ?? 0 : 0;
        if ($turn !== 0) {
            $img = imagerotate($img, $turn, 0) ?: $img;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(1, $maxSide / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, (int) imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $tmp = (string) tempnam(sys_get_temp_dir(), 'img');
        // Un servidor cuya GD no trae WebP guarda en JPG o PNG (transparencia).
        $type = function_exists('imagewebp') ? 'webp' : ($mime === 'image/jpeg' ? 'jpeg' : 'png');
        match ($type) {
            'webp' => imagewebp($out, $tmp, 84), 'jpeg' => imagejpeg($out, $tmp, 84), 'png' => imagepng($out, $tmp)
        };

        return [$tmp, $type];
    }
}
