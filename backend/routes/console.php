<?php

use App\Modules\Billing\Jobs\CheckPendingEInvoices;
use App\Modules\Billing\Jobs\GenerateRenewalInvoices;
use App\Modules\Billing\Jobs\ReviewOnlineDrafts;
use App\Modules\Billing\Jobs\RunDunningSequence;
use App\Modules\Automation\Jobs\PurgeExpiredExports;
use App\Modules\Dashboard\Jobs\ComputeKpiSnapshots;
use App\Modules\Domains\Jobs\CheckDomainTransfers;
use App\Modules\Domains\Jobs\PurgeWhoisLookups;
use App\Modules\Domains\Jobs\RenewCoveredDomains;
use App\Modules\Domains\Jobs\ResumeDomainRegistrations;
use App\Modules\Domains\Jobs\SendDomainExpiryNotices;
use App\Modules\Domains\Jobs\SyncDomains;
use App\Modules\Inventory\Jobs\CheckCapacityThresholds;
use App\Modules\Inventory\Jobs\SyncStorageUsage;
use App\Modules\Monitoring\Jobs\RunMonitorChecks;
use App\Modules\Monitoring\Jobs\SyncBackupRuns;
use App\Modules\Providers\Jobs\SyncProviderResources;
use App\Modules\Support\Jobs\CheckComplaintDeadlines;
use App\Modules\Tenancy\Jobs\CheckTenantDomains;
use App\Modules\Vault\Jobs\RotateSecretsReminder;
use App\Modules\Support\Jobs\CheckPrivacyRequestDeadlines;
use App\Modules\Support\Jobs\CheckSlaBreaches;
use App\Modules\Services\Jobs\RunServiceRequests;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Poda diaria de tokens Sanctum vencidos (sanctum.expiration o expires_at) con 24 h de gracia.
Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer()->withoutOverlapping();

// Privacidad de Customers: elimina diariamente exportaciones cifradas vencidas.
Schedule::command('hub:privacy:purge-exports')->daily()->onOneServer()->withoutOverlapping();

// Billing (M-BIL §9): borradores de renovación de los servicios que vencen (RN-BIL-001), cola `billing`.
Schedule::job(new GenerateRenewalInvoices, 'billing')->dailyAt('06:00')->onOneServer()->withoutOverlapping();

// Cobranza (M-BIL §9): vencidos y avisos de la secuencia (RN-BIL-031), sin recargo por mora (D-04).
Schedule::job(new RunDunningSequence, 'billing')->dailyAt('07:00')->onOneServer()->withoutOverlapping();

// Multitenancy: consumo diario contra el plan (RN-TEN-011), antes del ciclo de vida.
Schedule::command('tenancy:compute-usage')->dailyAt('01:30')->onOneServer()->withoutOverlapping();
// Multitenancy: ciclo de vida diario (fin de prueba, mora, suspensión, cancelación y cierre; docs/03 §32).
Schedule::command('tenancy:run-lifecycle')->dailyAt('02:00')->onOneServer()->withoutOverlapping();

// Dominios: avisa al cliente de dominios próximos a vencer (30/15/7/0 días).
Schedule::job(new SendDomainExpiryNotices, 'default')->dailyAt('08:00')->onOneServer()->withoutOverlapping();

// Soporte (M-HLP §9): evalúa el SLA de los tickets abiertos y alerta al warn % y al incumplir.
Schedule::job(new CheckSlaBreaches, 'default')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();

// Inventario (M-INV, historia 41): abre/escala/resuelve alertas de saturación de nodos cada hora.
Schedule::job(new CheckCapacityThresholds, 'default')->hourly()->onOneServer()->withoutOverlapping();

// Inventario (M-INV, historia 526, RN-INV-017): lee el uso real de los buckets de almacenamiento y abre/resuelve la alerta de cuota (inocuo sin cuenta de almacenamiento).
Schedule::job(new SyncStorageUsage, 'default')->dailyAt('04:40')->onOneServer()->withoutOverlapping();

// Privacidad (Ley 29733): alerta a los responsables cuando una solicitud ARCO está por vencer o venció.
Schedule::job(new CheckPrivacyRequestDeadlines, 'default')->dailyAt('07:30')->onOneServer()->withoutOverlapping();

// Libro de Reclamaciones (INDECOPI): alerta a los responsables en cada umbral previo y al vencer el plazo de respuesta.
Schedule::job(new CheckComplaintDeadlines, 'default')->dailyAt('07:40')->onOneServer()->withoutOverlapping();

// Monitoreo: sondea cada minuto los monitores vencidos y actualiza su estado (heartbeat es push, no se sondea).
Schedule::job(new RunMonitorChecks, 'default')->everyMinute()->onOneServer()->withoutOverlapping();

// Respaldos: lee por API los respaldos reales del nodo y los vuelca en backup_runs (inocuo con driver 'manual').
Schedule::job(new SyncBackupRuns, 'default')->hourly()->onOneServer()->withoutOverlapping();

// Sincronización de dominios con el registrador (solo lectura): vencimiento, bloqueo y nameservers.
Schedule::job(new SyncDomains, 'default')->dailyAt('05:30')->onOneServer()->withoutOverlapping();

// Inventario de infraestructura (solo lectura): concilia `resources` (hosting/servidores/buckets)
// de las cuentas de proveedor con conector de recursos activo. Dominios van en SyncDomains.
Schedule::job(new SyncProviderResources, 'default')->everySixHours()->onOneServer()->withoutOverlapping();

// Renovación interna (RN-DOM-018): renueva los dominios cuya fecha comercial ya cubre la real, sin factura al cliente.
Schedule::job(new RenewCoveredDomains, 'default')->dailyAt('05:45')->onOneServer()->withoutOverlapping();

// Indicadores (DSH, docs/14): el job decide qué frecuencias vencieron según dashboard.calculation.* y recalcula sin duplicar.
Schedule::job(new ComputeKpiSnapshots, 'default')->everyTenMinutes()->onOneServer()->withoutOverlapping();

// Verifica el DNS de los dominios propios de los inquilinos (el job respeta tenancy.domains.dns_check_minutes).
Schedule::job(new CheckTenantDomains, 'default')->everyFiveMinutes()->onOneServer()->withoutOverlapping();

// Facturación electrónica: consulta respuestas de SUNAT pendientes, reintenta los envíos que no llegaron y avisa de los plazos.
Schedule::job(new CheckPendingEInvoices, 'billing')->everyTenMinutes()->onOneServer()->withoutOverlapping();

// Compras en línea: emite las pagadas que no pudieron emitirse y descarta los borradores que nadie pagó (RN-BIL-074, RN-BIL-075).
Schedule::job(new ReviewOnlineDrafts, 'billing')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();

// Solicitudes de los clientes que llegaron a su fecha: bajadas de plan y cancelaciones (RN-SRV-031, RN-SRV-036).
Schedule::job(new RunServiceRequests, 'default')->hourlyAt(7)->onOneServer()->withoutOverlapping();

// Dominios pagados que se quedaron sin registrar por una cola caída.
Schedule::job(new ResumeDomainRegistrations, 'default')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();

// Traslados de dominio en trámite: pregunta al registrador si ya llegaron (RN-DOM-024).
Schedule::job(new CheckDomainTransfers, 'default')->hourlyAt(37)->onOneServer()->withoutOverlapping();

// Consultas WHOIS de las webs: se borran según la retención configurada (sin configurar, no se borra nada).
Schedule::job(new PurgeWhoisLookups, 'default')->dailyAt('03:20')->onOneServer()->withoutOverlapping();

// Exportaciones (AUT): vence las terminadas cuyo enlace caducó y borra su archivo del almacenamiento.
Schedule::job(new PurgeExpiredExports, 'default')->hourly()->onOneServer()->withoutOverlapping();

// Bóveda (M-VLT): recuerda rotar los secretos cuya fecha de rotación ya venció (alerta de seguridad idempotente por org).
Schedule::job(new RotateSecretsReminder, 'default')->dailyAt('05:00')->onOneServer()->withoutOverlapping();
