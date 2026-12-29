<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Settings\Services\SettingsWriter;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;

/**
 * Publicar la tienda en un paso (historia 558): cuando ya está todo listo para vender
 * (según OnlineSalesReadiness), este servicio publica «Mi sitio» —lo que genera su clave
 * publicable del widget y lo deja en línea (SiteConnection::connect)— y enciende los
 * interruptores de venta en línea. Da la dirección de la tienda para verla y compartirla.
 * No publica si falta algún paso previo: la tienda nunca queda a medias.
 */
final class StorePublishService
{
    /** Interruptores que dejan la tienda cobrando desde la web. */
    private const KEYS = ['orders.online.enabled', 'web_connector.embed.checkout_enabled'];

    public function __construct(
        private readonly OnlineSalesReadiness $readiness,
        private readonly SettingsWriter $settings,
        private readonly MySiteService $mySite,
        private readonly SiteConnection $connection,
        private readonly CurrentOrganization $organization,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> */
    public function status(): array
    {
        // Publicar la tienda enciende el checkout web: se evalúa siempre contra el set «online»
        // completo, aunque la empresa haya declarado que vende desde el panel.
        $check = $this->readiness->check('online');
        $missing = array_values(array_filter($check['items'], static fn (array $i): bool => ! $i['done'] && $i['key'] !== 'switch'));
        $install = $this->mySite->currentInstall();
        $live = $install !== null && $install->content_published_at !== null;

        return [
            'published' => $this->isPublished(),
            'can_publish' => $missing === [],
            'ready' => $check['ready'],
            'store_url' => $live ? rtrim($this->connection->url($install), '/') : null,
            'site_published' => $live,
            'has_publishable_key' => $install?->embed_key !== null,
            'missing' => array_map(static fn (array $i): array => ['key' => $i['key'], 'title' => $i['title'], 'screen' => $i['screen']], $missing),
            'items' => $check['items'],
        ];
    }

    /** @return array<string, mixed> */
    public function publish(): array
    {
        $before = $this->status();
        if (! $before['can_publish']) {
            $titles = implode(', ', array_column($before['missing'], 'title'));
            throw ProblemException::validation(['readiness' => ['Antes de publicar, resuelve: '.$titles.'.']]);
        }

        // Si tiene «Mi sitio» con contenido, publícalo: eso genera la clave publicable y lo deja en línea.
        $install = $this->mySite->currentInstall();
        if ($install !== null && ($install->content ?? []) !== []) {
            if ($install->content_published_at === null) {
                $this->mySite->publish($install);
            } elseif ($install->embed_key === null) {
                $this->connection->connect($install);
            }
        }

        foreach (self::KEYS as $key) {
            $this->set($key, true);
        }
        $this->audit->record('store.published', 'organization', (string) $this->organization->id(), null, null, ['keys' => self::KEYS]);

        return $this->status();
    }

    /** @return array<string, mixed> */
    public function unpublish(): array
    {
        $this->set('web_connector.embed.checkout_enabled', false);
        $this->audit->record('store.unpublished', 'organization', (string) $this->organization->id(), null, null, []);

        return $this->status();
    }

    private function isPublished(): bool
    {
        // Lectura directa (sin memo del reader) para reflejar el valor recién escrito.
        return $this->flag('orders.online.enabled', true) && $this->flag('web_connector.embed.checkout_enabled', false);
    }

    private function flag(string $key, bool $default): bool
    {
        $raw = DB::table('settings')->where('organization_id', $this->organization->id())->where('key', $key)->where('scope_type', 'global')->value('value');

        return $raw === null ? $default : json_decode((string) $raw) === true;
    }

    private function set(string $key, bool $value): void
    {
        $version = DB::table('settings')->where('key', $key)->where('scope_type', 'global')->whereNull('scope_id')->value('version');
        $this->settings->put($key, 'global', null, $value, $version === null ? null : (int) $version);
    }
}
