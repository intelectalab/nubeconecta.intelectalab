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
        // GD decodifica el bitmap completo en memoria (ancho × alto × 4 bytes): una foto grande
        // válida (hasta MAX_PIXELS) ocupa ~100 MB solo el origen, más el giro y el lienzo de salida.
        // Con un memory_limit bajo (p. ej. 128 MB por defecto) agotaría el proceso, así que aseguramos
        // holgura antes de abrir y la restauramos al salir. El tope de store() acota cuánto puede subir.
        $prevLimit = ini_get('memory_limit');
        $this->ensureMemory($path);
        try {
            $img = @imagecreatefromstring((string) file_get_contents($path));
            if (! $img instanceof GdImage) {
                throw ProblemException::validation(['file' => ['No se pudo leer la imagen. Pruebe con otra.']]);
            }
            $turn = $mime === 'image/jpeg' && function_exists('exif_read_data') ? [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 0)] ?? 0 : 0;
            if ($turn !== 0) {
                $rotated = imagerotate($img, $turn, 0);
                if ($rotated instanceof GdImage) {
                    imagedestroy($img);  // libera el bitmap original cuanto antes
                    $img = $rotated;
                }
            }
            [$w, $h] = [imagesx($img), imagesy($img)];
            $scale = min(1, $maxSide / max($w, $h));
            [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
            $out = imagecreatetruecolor($nw, $nh);
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagefill($out, 0, 0, (int) imagecolorallocatealpha($out, 0, 0, 0, 127));
            imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            $tmp = (string) tempnam(sys_get_temp_dir(), 'img');
            // Un servidor cuya GD no trae WebP guarda en JPG o PNG (transparencia).
            $type = function_exists('imagewebp') ? 'webp' : ($mime === 'image/jpeg' ? 'jpeg' : 'png');
            match ($type) {
                'webp' => imagewebp($out, $tmp, 84), 'jpeg' => imagejpeg($out, $tmp, 84), 'png' => imagepng($out, $tmp)
            };
            imagedestroy($out);

            return [$tmp, $type];
        } finally {
            ini_set('memory_limit', $prevLimit);
        }
    }

    /**
     * Sube el memory_limit lo justo para decodificar y redibujar la imagen en GD, si el actual no
     * alcanza. Pico estimado: origen + giro/lienzo ≈ 2 bitmaps, más una base del proceso. Acotado
     * por MAX_PIXELS (store() rechaza imágenes mayores). No baja un límite mayor ni toca uno sin tope.
     */
    private function ensureMemory(string $path): void
    {
        $dim = @getimagesize($path) ?: [0, 0];
        $pixels = (int) ($dim[0] ?? 0) * (int) ($dim[1] ?? 0);
        if ($pixels <= 0) {
            return;
        }
        $need = $pixels * 4 * 2 + 96 * 1024 * 1024;
        $current = $this->bytes((string) ini_get('memory_limit'));
        if ($current === -1 || $current >= $need) {
            return;
        }
        ini_set('memory_limit', (int) ceil($need / (1024 * 1024)).'M');
    }

    /** Convierte un valor de memory_limit ("128M", "1G", "512K", "-1") a bytes; -1 = sin tope. */
    private function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $num = (int) $value;

        return match (strtolower($value[strlen($value) - 1])) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => $num,
        };
    }
}
