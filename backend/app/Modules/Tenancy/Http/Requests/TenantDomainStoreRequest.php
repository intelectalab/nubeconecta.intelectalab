<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de un dominio propio del inquilino (RN-TEN-014). El hostname sigue el mismo
 * patrón que el CHECK de `tenant_domains.hostname`; el tipo es `custom_portal` o
 * `custom_panel` (el subdominio de plataforma lo crea el alta del inquilino).
 */
final class TenantDomainStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'hostname' => ['required', 'string', 'max:253', 'regex:/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/'],
            'kind' => ['required', 'string', 'in:custom_portal,custom_panel,custom_site'],
        ];
    }

    /**
     * Defensa en profundidad: ni el dominio de la plataforma ni sus subdominios (el wildcard ya
     * los cubre) pueden registrarse como dominio propio; tampoco www/panel.
     */
    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($v): void {
            $host = strtolower(trim((string) $this->input('hostname')));
            if ($host === '' || $v->errors()->has('hostname')) {
                return;
            }
            $bases = array_filter(array_unique([
                strtolower(trim((string) config('hub.tenancy.base_domain', ''))),
                strtolower(trim((string) app(\App\Shared\Settings\SettingsReader::class)->get('tenancy.platform_domain', 'nubeconecta.com'))),
                'nubeconecta.com',
            ]));
            foreach ($bases as $base) {
                if ($host === $base || str_ends_with($host, '.'.$base)) {
                    $v->errors()->add('hostname', 'Ese dominio pertenece a la plataforma y no se puede usar como dominio propio.');

                    return;
                }
            }
            if (in_array(explode('.', $host)[0], ['www', 'panel'], true) && count(explode('.', $host)) === 2) {
                $v->errors()->add('hostname', 'Ese nombre está reservado.');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('hostname')) {
            $this->merge(['hostname' => strtolower(trim((string) $this->input('hostname')))]);
        }
    }
}
