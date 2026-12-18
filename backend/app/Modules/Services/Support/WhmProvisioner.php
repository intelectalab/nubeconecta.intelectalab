<?php

declare(strict_types=1);

namespace App\Modules\Services\Support;

use App\Modules\Catalog\Models\HostingPackageSpec;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Models\HostingAccount;
use App\Modules\Inventory\Models\HostingNode;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Contracts\ServiceProvisioner;
use App\Modules\Services\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Crea la cuenta de hosting en WHM/cPanel (FASE 1: solo creación).
 * Nunca lanza: cualquier fallo se devuelve como status=failed con un mensaje
 * apto para el personal (la activación lo muestra como provisioning_failed).
 */
final class WhmProvisioner implements ServiceProvisioner
{
    private const CONNECTOR = 'whm';

    public function __construct(private readonly OrgConnectorGateways $gateways) {}

    public function provision(Service $service): array
    {
        try {
            return $this->run($service);
        } catch (Throwable $e) {
            Log::error('whm.provision_failed', ['service_id' => $service->id, 'exception' => $e::class]);

            return $this->failed('Error inesperado al crear la cuenta de hosting; revise el registro del sistema.');
        }
    }

    /** @return array{status: 'succeeded'|'failed', connector: ?string, external_id: ?string, message: string} */
    private function run(Service $service): array
    {
        // Idempotencia: si ya hay cuenta enlazada a este servicio, no se crea otra.
        $existing = HostingAccount::query()->where('service_id', $service->id)->first();
        if ($existing !== null) {
            return $this->ok($existing->username, "La cuenta {$existing->username} ya existía para este servicio.");
        }

        // Aprovisionamiento POR ORGANIZACIÓN (W1): el gateway se construye con la cuenta WHM
        // de la organización del servicio. Si no tiene cuenta propia, se cae a MANUAL (nunca
        // se crea en la cuenta de otra organización ni con una credencial global del operador).
        $whm = $this->gateways->whmForOrg((string) $service->organization_id);
        if ($whm === null) {
            return ['status' => 'succeeded', 'connector' => null, 'external_id' => null, 'message' => 'La organización no tiene una cuenta de hosting (WHM) propia configurada: aprovisionamiento manual, el personal crea la cuenta.'];
        }

        $spec = HostingPackageSpec::query()->where('product_id', $service->product_id)->first();
        if ($spec === null || trim((string) $spec->whm_package) === '') {
            return $this->failed('El producto no tiene un paquete WHM configurado (ficha de hosting).');
        }
        $domain = $this->domainOf($service);
        if ($domain === null) {
            return $this->failed('El servicio no tiene un dominio para crear la cuenta de hosting.');
        }
        $node = $this->pickNode($spec);
        if ($node === null) {
            return $this->failed('No hay un servidor de hosting activo con cupo disponible.');
        }

        $username = $this->uniqueUsername($domain, $node);
        $password = $this->generatePassword();
        $email = (string) Customer::query()->whereKey($service->customer_id)->value('email');

        $result = $whm->createAccount(array_filter([
            'plan' => (string) $spec->whm_package, 'domain' => $domain, 'username' => $username,
            'password' => $password, 'contactemail' => $email,
        ], fn ($v) => $v !== ''));
        if (! $result['ok']) {
            return $this->failed('WHM rechazó la creación de la cuenta: '.($result['error'] ?? 'error desconocido'));
        }

        DB::transaction(function () use ($node, $username, $domain, $service, $spec): void {
            $account = new HostingAccount;
            $account->forceFill([
                'hosting_node_id' => $node->id, 'username' => $username, 'primary_domain' => $domain,
                'service_id' => $service->id, 'customer_id' => $service->customer_id,
                'disk_quota_mb' => $spec->disk_mb, 'status' => 'active',
            ])->save();
            HostingNode::query()->whereKey($node->id)->increment('accounts_used');
        });

        // FASE 2: guardar usuario/contraseña en la Bóveda (Vault) y entregar al cliente vía SSO/enlace de un solo uso.
        // FASE 2: SSO a cPanel (create_user_session) desde el portal.
        unset($password);

        return $this->ok($result['external_id'] ?? $username, "Cuenta {$username} creada en {$node->hostname}.");
    }

    /** Nodo preferido si está disponible; si no, el activo con cupo y menor carga (usadas/límite; sin límite = 0). */
    private function pickNode(HostingPackageSpec $spec): ?HostingNode
    {
        $candidates = HostingNode::query()->where('status', 'active')->where('accepts_new_accounts', true)->get()
            ->filter(fn (HostingNode $n) => $n->accounts_limit === null || $n->accounts_used < $n->accounts_limit);
        if ($spec->preferred_node_id !== null) {
            $preferred = $candidates->firstWhere('id', $spec->preferred_node_id);
            if ($preferred !== null) {
                return $preferred;
            }
        }

        return $candidates->sortBy(fn (HostingNode $n) => $n->accounts_limit ? $n->accounts_used / $n->accounts_limit : 0)->first();
    }

    /**
     * Usuario cPanel: primera etiqueta del dominio en minúsculas alfanuméricas,
     * comienza con letra, máx. 16; con colisión en el nodo añade sufijo numérico.
     */
    private function uniqueUsername(string $domain, HostingNode $node): string
    {
        $base = strtolower((string) preg_replace('/[^a-z0-9]/i', '', explode('.', $domain)[0]));
        $base = ltrim($base, '0123456789');
        $base = substr($base === '' ? 'cliente' : $base, 0, 16);
        $name = $base;
        for ($i = 2; HostingAccount::query()->where('hosting_node_id', $node->id)->where('username', $name)->exists(); $i++) {
            $name = substr($base, 0, 16 - strlen((string) $i)).$i;
        }

        return $name;
    }

    /** 24 caracteres con mayúscula, minúscula, dígito y símbolo seguro (sin comillas ni espacios). */
    private function generatePassword(): string
    {
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!#%*+-_='];
        $all = implode('', $sets);
        $chars = array_map(fn (string $s) => $s[random_int(0, strlen($s) - 1)], $sets);
        while (count($chars) < 24) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    private function domainOf(Service $service): ?string
    {
        // Fuente canónica: `custom.order.domain` (lo rellena ServiceLifecycle::createFromOrder desde el config de la
        // línea del pedido). Fallbacks a `custom.domain`/`custom.primary_domain` para dominios fijados a mano por el operador.
        $custom = (array) $service->custom;
        $raw = $custom['domain'] ?? $custom['primary_domain'] ?? ($custom['order']['domain'] ?? ($custom['order']['config']['domain'] ?? null));
        $domain = strtolower(trim((string) $raw));

        return preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domain) === 1 ? $domain : null;
    }

    /** @return array{status: 'succeeded', connector: string, external_id: ?string, message: string} */
    private function ok(?string $externalId, string $message): array
    {
        return ['status' => 'succeeded', 'connector' => self::CONNECTOR, 'external_id' => $externalId, 'message' => $message];
    }

    /** @return array{status: 'failed', connector: string, external_id: null, message: string} */
    private function failed(string $message): array
    {
        return ['status' => 'failed', 'connector' => self::CONNECTOR, 'external_id' => null, 'message' => $message];
    }
}
