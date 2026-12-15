<?php

declare(strict_types=1);

namespace App\Modules\Providers\Console;

use App\Modules\Providers\Integrations\ProviderConnectorCatalog;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Providers\Services\ProviderAccountService;
use App\Modules\Providers\Services\ProviderService;
use App\Modules\Providers\Services\ProviderIntegrationManager;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Conecta una cuenta de proveedor con su servicio externo por API desde la
 * consola: elige (o crea) proveedor y cuenta, pide las credenciales con entrada
 * OCULTA (nunca quedan en pantalla, en el historial ni en logs), las guarda
 * cifradas en la Bóveda y prueba la conexión (solo lectura). Pensado para operar
 * las integraciones antes de que exista la pantalla; la credencial la teclea la
 * persona, nadie más la ve.
 */
final class ConnectIntegrationCommand extends Command
{
    protected $signature = 'hub:integraciones:conectar
        {--account= : UUID de una cuenta de proveedor existente (si se omite, se elige o crea)}
        {--connector= : Conector a usar (namecheap|namesilo|whm|contabo)}
        {--no-test : No probar la conexión al terminar}';

    protected $description = 'Conecta una cuenta de proveedor con su servicio externo por API (credenciales a la Bóveda).';

    public function handle(
        CurrentOrganization $org,
        ProviderService $providers,
        ProviderAccountService $accounts,
        ProviderIntegrationManager $integrations,
    ): int {
        $org->set($this->operatorOrgId());

        $account = $this->resolveAccount($providers, $accounts);
        if ($account === null) {
            return self::FAILURE;
        }

        $type = (string) $account->provider?->type;
        $supported = ProviderConnectorCatalog::supportedForType($type);
        if ($supported === []) {
            $this->error("No hay conector por API para proveedores de tipo «{$type}».");

            return self::FAILURE;
        }

        $connector = (string) ($this->option('connector') ?: $this->choice('Conector', array_keys($supported)));
        if (! ProviderConnectorCatalog::allows($connector, $type)) {
            $this->error("El conector «{$connector}» no aplica a un proveedor de tipo «{$type}».");

            return self::FAILURE;
        }

        $this->line("Credenciales de «{$connector}» (la entrada queda oculta y se guarda cifrada en la Bóveda):");
        $creds = [];
        foreach (ProviderConnectorCatalog::fieldsFor($connector) as $field) {
            $value = trim((string) $this->secret("  {$field}"));
            if ($value === '') {
                $this->error("«{$field}» no puede quedar vacío.");

                return self::FAILURE;
            }
            $creds[$field] = $value;
        }

        $accounts->update($account, ['version' => $account->version, 'connector' => $connector, 'connector_enabled' => true]);
        $account->refresh()->load('provider:id,code,name,type');
        $integrations->storeCredentials($account, $connector, $creds);
        $this->info("✔ Credenciales guardadas en la Bóveda para «{$account->label}» ({$connector}).");

        if ($this->option('no-test')) {
            return self::SUCCESS;
        }

        $result = $integrations->test($account);
        DB::table('provider_accounts')->where('id', $account->id)->update([
            'last_tested_at' => now(),
            'last_test_result' => json_encode($result, JSON_THROW_ON_ERROR),
            'capabilities' => json_encode($result['capabilities'] ?? [], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        if ($result['ok'] ?? false) {
            $extra = [];
            if (array_key_exists('count', $result) && $result['count'] !== null) {
                $extra[] = "elementos: {$result['count']}";
            }
            if (! empty($result['version'])) {
                $extra[] = "versión: {$result['version']}";
            }
            $this->info('✔ Conexión probada correctamente'.($extra !== [] ? ' ('.implode(', ', $extra).')' : '').'.');
            if (! empty($result['capabilities'])) {
                $this->line('  Capacidades: '.implode(', ', $result['capabilities']));
            }

            return self::SUCCESS;
        }

        $this->error('✖ La prueba de conexión falló: '.($result['error'] ?? 'desconocido'));

        return self::FAILURE;
    }

    /** Carga la cuenta de --account o la elige/crea interactivamente. */
    private function resolveAccount(ProviderService $providers, ProviderAccountService $accounts): ?ProviderAccount
    {
        if ($id = $this->option('account')) {
            $account = ProviderAccount::query()->with('provider:id,code,name,type')->find($id);
            if ($account === null) {
                $this->error("No existe la cuenta de proveedor {$id} en la organización operadora.");

                return null;
            }

            return $account;
        }

        $type = $this->choice('Tipo de proveedor', array_values(array_unique(array_merge(...array_map(
            fn ($m) => $m['types'],
            array_values(ProviderConnectorCatalog::connectors()),
        )))));

        $provider = $this->pickOrCreateProvider($providers, (string) $type);
        $account = $this->pickOrCreateAccount($accounts, $provider);

        return $account->load('provider:id,code,name,type');
    }

    private function pickOrCreateProvider(ProviderService $providers, string $type): Provider
    {
        $existing = Provider::query()->where('type', $type)->orderBy('name')->get();
        $create = '➕ Crear nuevo proveedor';
        $choices = $existing->map(fn (Provider $p) => "{$p->code} — {$p->name}")->push($create)->all();
        $picked = $existing->isNotEmpty() ? $this->choice('Proveedor', $choices) : $create;

        if ($picked !== $create) {
            return $existing[array_search($picked, $choices, true)];
        }

        $code = trim((string) $this->ask('Código del proveedor (p. ej. WHM, CTB)'));
        $name = trim((string) $this->ask('Nombre del proveedor (p. ej. cPanel/WHM, Contabo)'));

        return $providers->create(['code' => $code, 'name' => $name, 'type' => $type]);
    }

    private function pickOrCreateAccount(ProviderAccountService $accounts, Provider $provider): ProviderAccount
    {
        $existing = ProviderAccount::query()->where('provider_id', $provider->id)->orderBy('label')->get();
        $create = '➕ Crear nueva cuenta';
        $choices = $existing->map(fn (ProviderAccount $a) => (string) $a->label)->push($create)->all();
        $picked = $existing->isNotEmpty() ? $this->choice('Cuenta', $choices) : $create;

        if ($picked !== $create) {
            return $existing[array_search($picked, $choices, true)];
        }

        $label = trim((string) $this->ask('Nombre de la cuenta (p. ej. Servidor principal)'));

        return $accounts->create(['provider_id' => (string) $provider->id, 'label' => $label]);
    }

    /** Organización operadora (dueña de los proveedores propios); cae a la primera si no hay marca. */
    private function operatorOrgId(): string
    {
        return (string) (DB::table('organizations')->where('kind', 'operator')->whereNull('deleted_at')->value('id')
            ?? DB::table('organizations')->whereNull('deleted_at')->orderBy('created_at')->value('id'));
    }
}
