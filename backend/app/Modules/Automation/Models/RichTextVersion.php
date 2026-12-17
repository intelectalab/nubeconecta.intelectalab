<?php

declare(strict_types=1);

namespace App\Modules\Automation\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Historial de solo inserción (trigger y REVOKE en la base; aquí también se rechaza). */
class RichTextVersion extends Model
{
    use BelongsToOrganization, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'rich_text_versions';

    protected $fillable = [
        'owner_type', 'owner_id', 'field', 'locale', 'version_number', 'html', 'html_sha256',
        'sanitizer_profile', 'change_summary', 'restored_from_id', 'author_id', 'created_by',
    ];

    protected function casts(): array
    {
        return ['version_number' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('rich_text_versions es de solo inserción.'));
        static::deleting(static fn () => throw new LogicException('rich_text_versions es de solo inserción.'));
    }
}
