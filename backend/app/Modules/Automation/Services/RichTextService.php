<?php

declare(strict_types=1);

namespace App\Modules\Automation\Services;

use App\Models\User;
use App\Modules\Automation\Contracts\RichTextSanitizer;
use App\Modules\Automation\Contracts\RichTextVersions;
use App\Modules\Automation\Domain\Events\RichTextVersionCreated;
use App\Modules\Automation\Domain\RichTextOwner;
use App\Modules\Automation\Models\RichTextVersion;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class RichTextService implements RichTextVersions
{
    public function __construct(
        private readonly RichTextSanitizer $sanitizer,
        private readonly AuditLogger $audit,
        private readonly CurrentOrganization $organization,
    ) {}

    public function saveVersion(
        RichTextOwner $owner,
        string $field,
        string $rawHtml,
        User $actor,
        string $locale = 'es',
        ?string $changeSummary = null,
        ?string $restoredFromId = null,
    ): array {
        if (! preg_match('/^[a-z_]+$/', $field)) {
            throw new InvalidArgumentException('field inválido.');
        }
        $clean = $this->sanitizer->sanitize($rawHtml);
        $profile = $this->sanitizer->profile();

        $version = DB::transaction(function () use ($owner, $field, $locale, $clean, $profile, $actor, $changeSummary, $restoredFromId) {
            // Serializa versiones concurrentes del mismo (dueño, campo, idioma).
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [implode('|', [$this->organization->id(), $owner->type, $owner->id, $field, $locale])]);
            $next = 1 + (int) RichTextVersion::query()
                ->where(['owner_type' => $owner->type, 'owner_id' => $owner->id, 'field' => $field, 'locale' => $locale])
                ->max('version_number');

            $row = RichTextVersion::create([
                'owner_type' => $owner->type,
                'owner_id' => $owner->id,
                'field' => $field,
                'locale' => $locale,
                'version_number' => $next,
                'html' => $clean->html,
                'html_sha256' => hash('sha256', $clean->html),
                'sanitizer_profile' => $profile,
                'change_summary' => $changeSummary,
                'restored_from_id' => $restoredFromId,
                'author_id' => $actor->id,
                'created_by' => $actor->id,
            ]);

            $this->audit->record(
                'automation.rich_text_version.created',
                'rich_text_version',
                $row->id,
                after: ['owner_type' => $owner->type, 'owner_id' => $owner->id, 'field' => $field, 'locale' => $locale, 'version_number' => $next, 'html_sha256' => $row->html_sha256],
                metadata: ['removed' => $clean->removed],
            );

            return $row;
        });

        RichTextVersionCreated::dispatch($version->id, $owner->type, $owner->id, $field, $version->version_number);

        return [
            'id' => $version->id,
            'version_number' => $version->version_number,
            'html' => $version->html,
            'html_sha256' => $version->html_sha256,
            'sanitizer_profile' => $version->sanitizer_profile,
            'removed' => $clean->removed,
        ];
    }
}
