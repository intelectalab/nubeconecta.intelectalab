<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\ProposalClause;
use Illuminate\Support\Facades\DB;

/** Siembra perezosa e idempotente de la biblioteca inicial (database/seeds/proposal_clauses.json). */
final class ProposalClauseLibrary
{
    /** Carga la biblioteca inicial si la organización no tiene ninguna condición. Seguro ante concurrencia. */
    public function seedIfEmpty(string $organizationId): void
    {
        if (ProposalClause::query()->exists()) {
            return;
        }
        DB::transaction(function () use ($organizationId): void {
            // Bloqueo por organización: dos listados simultáneos no siembran dos veces.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['proposal_clauses:'.$organizationId]);
            if (ProposalClause::query()->exists()) {
                return;
            }
            foreach ($this->seedData() as $i => $row) {
                $clause = new ProposalClause;
                $clause->forceFill([
                    'kind' => $row['kind'], 'title' => null, 'body' => $row['body'], 'tags' => $row['tags'] ?? [],
                    'is_active' => true, 'sort_order' => $i,
                ])->save();
            }
        });
    }

    /** @return list<array{kind:string,tags?:list<string>,body:string}> */
    private function seedData(): array
    {
        $path = rtrim((string) config('hub.seeds_path'), '/\\').'/proposal_clauses.json';
        $json = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($json['clauses'] ?? null) ? array_values($json['clauses']) : [];
    }
}
