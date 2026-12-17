<?php

declare(strict_types=1);

namespace App\Modules\Files\Services;

use App\Modules\Files\Contracts\ImageStore;
use App\Modules\Files\Http\Resources\FileResource;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\UploadedFile;

final class ImageStoreService implements ImageStore
{
    private const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private readonly FileService $files) {}

    public function storeImage(UploadedFile $file, int $maxBytes): array
    {
        if (! in_array((string) $file->getMimeType(), self::IMAGE_MIMES, true)) {
            throw ProblemException::validation(['file' => [__('automation.image_only')]]);
        }
        $size = $file->getSize();
        if ($size === false || $size > $maxBytes) {
            throw ProblemException::validation(['file' => [__('automation.image_too_large')]]);
        }
        $model = $this->files->upload($file, ['visibility' => 'internal']);
        $model->setAttribute('temporary_url', $this->files->temporaryUrl($model));

        return (new FileResource($model))->resolve(request());
    }
}
