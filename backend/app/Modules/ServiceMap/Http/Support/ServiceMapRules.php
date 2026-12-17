<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Support;

use App\Shared\Organization\CurrentOrganization;
use Illuminate\Validation\Rule;

/** Reglas de validación de las escrituras del mapa. Toda referencia debe ser de la organización en curso. */
final class ServiceMapRules
{
    public const PROJECT_STATUSES = ['active', 'inactive', 'archived'];

    public const KINDS = ['server', 'hosting', 'domain', 'dns', 'cdn', 'email', 'bulk_email', 'ssl_certificate', 'database', 'storage', 'wordpress_site', 'custom_system', 'moodle_platform', 'license', 'other'];

    public const ENVIRONMENTS = ['production', 'staging', 'testing', 'development'];

    public const SYNC_MODES = ['api', 'manual'];

    public const DEPENDENCY_KINDS = ['hosted_on', 'depends_on', 'resolves_via', 'delivers_via', 'sends_via', 'secured_by', 'other'];

    /** @return array<string, list<mixed>> */
    public static function project(bool $updating): array
    {
        $rule = $updating ? 'sometimes' : 'required';

        return ($updating ? ['version' => ['required', 'integer']] : ['customer_id' => ['required', 'uuid', self::exists('customers')]]) + [
            'name' => [$rule, 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(self::PROJECT_STATUSES)],
            'technical_owner_id' => ['sometimes', 'nullable', 'uuid', self::exists('users')],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function component(bool $updating): array
    {
        $rule = $updating ? 'sometimes' : 'required';

        return ($updating ? ['version' => ['required', 'integer']] : ['client_project_id' => ['required', 'uuid', self::exists('client_projects')]]) + [
            'kind' => [$rule, Rule::in(self::KINDS)],
            'public_label' => [$rule, 'string', 'max:200'],
            'internal_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'resource_id' => ['sometimes', 'nullable', 'uuid', self::exists('resources')],
            'provider_account_id' => ['sometimes', 'nullable', 'uuid', self::exists('provider_accounts')],
            'service_id' => ['sometimes', 'nullable', 'uuid', self::exists('services')],
            'environment' => ['sometimes', Rule::in(self::ENVIRONMENTS)],
            'visible_to_customer' => ['sometimes', 'boolean'],
            'sync_mode' => ['sometimes', Rule::in(self::SYNC_MODES)],
            'last_reviewed_at' => ['sometimes', 'nullable', 'date'],
            'usage_info' => ['sometimes', 'array'],
            'notes_internal' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function dependency(): array
    {
        return [
            'from_component_id' => ['required', 'uuid'],
            'to_component_id' => ['required', 'uuid'],
            'kind' => ['required', Rule::in(self::DEPENDENCY_KINDS)],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function metric(): array
    {
        return [
            'metric' => ['required', 'string', 'max:100', 'regex:/\A[a-z0-9_.]+\z/'],
            'value' => ['required', 'numeric', 'between:-9999999999999999,9999999999999999'],
            'unit' => ['required', 'string', 'max:30'],
            'is_public' => ['sometimes', 'boolean'],
            'measured_at' => ['required', 'date'],
        ];
    }

    private static function exists(string $table): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists($table, 'id')->where('organization_id', app(CurrentOrganization::class)->id())->whereNull('deleted_at');
    }
}
