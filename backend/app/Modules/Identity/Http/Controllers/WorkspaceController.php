<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Shared\Settings\SettingsReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Escritorio del panel (P-IDN-15): qué herramientas ve primero cada persona. Es solo presentación:
 * no da ni quita permisos. Lo que alguien fija es suyo; si no fijó nada, vale el punto de partida
 * de su rol (`dashboard.workspace.defaults`).
 */
final class WorkspaceController
{
    private const DESK = '/^[a-z][a-z_]{1,39}$/';

    private const TOOL = '/^[a-z][a-z0-9-]{1,39}$/';

    public function show(Request $request, SettingsReader $settings): JsonResponse
    {
        $row = DB::table('users')->where('id', $request->user()->getAuthIdentifier())->value('workspace');
        $own = (array) json_decode((string) $row, true);

        return response()->json(['data' => [
            'desk' => is_string($own['desk'] ?? null) ? $own['desk'] : null,
            'pins' => (object) ($own['pins'] ?? []),
            'defaults' => (object) $settings->get('dashboard.workspace.defaults', []),
        ]]);
    }

    /** Guarda el escritorio elegido y, si llega, la lista fijada (`pins: null` vuelve al punto de partida). */
    public function update(Request $request, SettingsReader $settings): JsonResponse
    {
        $data = $request->validate([
            'desk' => ['required', 'string', 'regex:'.self::DESK],
            'pins' => ['sometimes', 'nullable', 'array', 'max:30'],
            'pins.*' => ['string', 'distinct', 'regex:'.self::TOOL],
        ]);
        DB::transaction(function () use ($request, $data): void {
            $id = $request->user()->getAuthIdentifier();
            $own = (array) json_decode((string) DB::table('users')->where('id', $id)->lockForUpdate()->value('workspace'), true);
            $own['desk'] = $data['desk'];
            if (array_key_exists('pins', $data)) {
                $pins = (array) ($own['pins'] ?? []);
                if ($data['pins'] === null) {
                    unset($pins[$data['desk']]);
                } else {
                    $pins[$data['desk']] = array_values($data['pins']);
                }
                $own['pins'] = array_slice($pins, -12, null, true);
            }
            DB::table('users')->where('id', $id)->update(['workspace' => json_encode($own, JSON_THROW_ON_ERROR)]);
        });

        return $this->show($request, $settings);
    }
}
