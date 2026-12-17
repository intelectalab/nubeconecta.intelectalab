<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\Events\TenantProvisioned;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Models\TenantDomain;
use App\Modules\Tenancy\Models\TenantLifecycleEvent;
use App\Modules\Tenancy\Models\TenantSignup;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Aprovisiona un inquilino a partir de un registro verificado (M-TEN, F1):
 * crea su organización (`tenant`), su administrador y sus roles de sistema (vía
 * TenantProvisioner), su subdominio de plataforma y su cuenta en prueba, y deja
 * el registro en `provisioned`. Es idempotente: un reintento no crea otra
 * organización (si el registro ya está aprovisionado, no hace nada).
 *
 * No crea aún la marca ni la entidad legal del inquilino (requieren datos
 * fiscales que el inquilino completa en su panel); tampoco el cliente/servicio
 * del operador para la facturación, que es la Fase 2 (operator_customer_id /
 * operator_service_id quedan nulos).
 */
final class ProvisionTenant implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly string $operatorOrganizationId,
        public readonly string $signupId,
    ) {}

    public function uniqueId(): string
    {
        return $this->signupId;
    }

    public function handle(TenantProvisioner $provisioner, CurrentOrganization $current, SettingsReader $settings): void
    {
        $current->set($this->operatorOrganizationId);

        $signup = TenantSignup::query()->withoutGlobalScope('organization')->findOrFail($this->signupId);
        if ($signup->tenant_account_id !== null || $signup->status === 'provisioned') {
            return;   // ya aprovisionado: idempotente
        }

        $trialDays = max(1, $settings->int('tenancy.trial_days', 14));
        $platformDomain = (string) $settings->get('tenancy.platform_domain', 'nubeconecta.com');

        // El plan es opcional en el alta (se puede elegir después), pero la cuenta
        // del inquilino exige uno. Si el registro no trae plan, se resuelve el plan
        // público por defecto (destacado primero, luego por orden).
        $planId = $signup->saas_plan_id ?? $this->defaultPublicPlanId();

        $result = $provisioner->create([
            'name' => $signup->company_name,
            'slug' => $this->uniqueSlug($signup->subdomain),
            'subdomain' => $signup->subdomain,
            'country' => $signup->country,
            'saas_plan_id' => $planId,
            'admin_name' => $signup->contact_name,
            'admin_email' => $signup->contact_email,
            // El autoregistro crea su propia cuenta abajo (prueba, dominio de plataforma,
            // evento de ciclo); evita que el provisioner la duplique (W0).
            'skip_account' => true,
        ]);
        /** @var \App\Modules\Identity\Models\Organization $tenantOrg */
        $tenantOrg = $result['organization'];
        /** @var \App\Models\User $admin */
        $admin = $result['admin'];

        // De vuelta en el contexto de la operadora (TenantProvisioner lo restaura):
        // todas las tablas de TEN viven en la organización operadora.
        $account = DB::transaction(function () use ($signup, $tenantOrg, $trialDays, $platformDomain, $planId): TenantAccount {
            $account = TenantAccount::query()->create([
                'tenant_organization_id' => $tenantOrg->id,
                'legal_name' => $signup->company_name,
                'tax_id' => $signup->tax_id,
                'country' => $signup->country,
                'contact_name' => $signup->contact_name,
                'contact_email' => $signup->contact_email,
                'contact_phone' => $signup->contact_phone,
                'subdomain' => $signup->subdomain,
                'saas_plan_id' => $planId,
                'billing_cycle' => $signup->billing_cycle,
                'status' => 'trial',
                'trial_ends_at' => now()->addDays($trialDays),
            ]);

            TenantDomain::query()->create([
                'tenant_account_id' => $account->id,
                'hostname' => $signup->subdomain.'.'.$platformDomain,
                'kind' => 'platform_subdomain',
                'status' => 'active',
                'verification_token' => Str::random(40),
                'dns_target' => $platformDomain,
                'verified_at' => now(),
                'last_checked_at' => now(),
                'ssl_status' => 'issued',
            ]);

            TenantLifecycleEvent::query()->create([
                'tenant_account_id' => $account->id,
                'from_status' => null,
                'to_status' => 'trial',
                'reason' => 'Aprovisionamiento del registro '.$signup->id,
                'actor_type' => 'system',
            ]);

            $signup->forceFill(['status' => 'provisioned', 'tenant_account_id' => $account->id])->save();

            return $account;
        });

        TenantProvisioned::dispatch($this->operatorOrganizationId, $account->id, $tenantOrg->id, $signup->id);

        // Invitación al panel: el admin del inquilino recibe un enlace de un solo uso para
        // crear su contraseña y entrar a SU panel (no al portal de clientes). Best-effort:
        // un fallo de correo no debe tumbar el aprovisionamiento ni reintentarlo.
        try {
            app(\App\Modules\Identity\Services\AdminInvitationService::class)->send($admin);
        } catch (\Throwable $e) {
            report($e);
        }

        // Fase 2: con cobro automático activo, se levanta la suscripción al aprovisionar;
        // si no, la suscripción se crea al convertir la prueba (desde el panel del inquilino
        // o el operador). No rompe el aprovisionamiento si la facturación está incompleta.
        if ($settings->bool('tenancy.billing.auto_subscribe', false)) {
            try {
                app(\App\Modules\Tenancy\Services\TenantBillingService::class)->subscribe($account);
                $current->set($this->operatorOrganizationId);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** Plan público por defecto cuando el alta no eligió uno. Falla si no hay ninguno (error de configuración). */
    private function defaultPublicPlanId(): string
    {
        $plan = \App\Modules\Tenancy\Models\SaasPlan::query()
            ->where('is_public', true)
            ->where('status', 'active')
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->first();

        if ($plan === null) {
            throw new \RuntimeException('No hay ningún plan SaaS público activo para aprovisionar el inquilino.');
        }

        return (string) $plan->id;
    }

    private function uniqueSlug(string $base): string
    {
        $slug = Str::slug($base) ?: 'inquilino';

        return \App\Modules\Identity\Models\Organization::query()->where('slug', $slug)->exists()
            ? $slug.'-'.Str::lower(Str::random(6))
            : $slug;
    }
}
