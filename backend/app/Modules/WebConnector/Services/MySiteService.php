<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * «Mi sitio» (fase 2): el propio inquilino ve y edita el contenido del sitio comercial
 * que se le instaló en el alta. El esquema de campos editables vive en el manifiesto de
 * la versión de la plantilla, que pertenece a la organización OPERADORA; por eso se lee
 * sin el scope de organización (el inquilino solo tiene su instalación, no la plantilla).
 * No toca la máquina de estados del operador (`status`): el contenido tiene su propio
 * ciclo borrador → publicado (`content` → `published_content`).
 */
final class MySiteService
{
    /** Longitudes máximas por tipo de campo. */
    private const MAX_TEXT = 200;

    private const MAX_TEXTAREA = 2000;

    private const MAX_LIST_ITEMS = 20;

    public function __construct(private readonly AuditLogger $audit) {}

    /** La instalación del sitio del inquilino de la sesión (la más reciente de su organización), o null. */
    public function currentInstall(): ?SiteTemplateInstall
    {
        return SiteTemplateInstall::query()
            ->with('brand:id,name,code,domain')
            ->latest('created_at')
            ->first();
    }

    /** Versión de la plantilla (catálogo del operador): se lee sin el scope de organización. */
    public function version(SiteTemplateInstall $install): ?SiteTemplateVersion
    {
        return SiteTemplateVersion::query()
            ->withoutGlobalScope('organization')
            ->with(['template' => fn ($q) => $q->withoutGlobalScope('organization')])
            ->find($install->site_template_version_id);
    }

    /**
     * Esquema de secciones del manifiesto, normalizado a una lista uniforme:
     * [ ['key','titulo','campos'=>[ ['key','label','type','default'] ]] ].
     * Tolera manifiestos antiguos donde `secciones` es una lista de strings (sin campos).
     *
     * @return list<array{key:string,titulo:string,campos:list<array{key:string,label:string,type:string,default:mixed}>}>
     */
    public function schema(?SiteTemplateVersion $version): array
    {
        $secciones = $version?->manifest['secciones'] ?? [];
        if (! is_array($secciones)) {
            return [];
        }

        $out = [];
        foreach ($secciones as $seccion) {
            if (is_string($seccion)) {
                $out[] = ['key' => $seccion, 'titulo' => Str::headline($seccion), 'campos' => []];

                continue;
            }
            if (! is_array($seccion) || ! isset($seccion['key'])) {
                continue;
            }
            $campos = [];
            foreach ((array) ($seccion['campos'] ?? []) as $campo) {
                if (! is_array($campo) || ! isset($campo['key'], $campo['type'])) {
                    continue;
                }
                $campos[] = [
                    'key' => (string) $campo['key'],
                    'label' => (string) ($campo['label'] ?? Str::headline((string) $campo['key'])),
                    'type' => (string) $campo['type'],
                    'default' => $campo['default'] ?? ($campo['type'] === 'lista' ? [] : ''),
                ];
            }
            $out[] = [
                'key' => (string) $seccion['key'],
                'titulo' => (string) ($seccion['titulo'] ?? Str::headline((string) $seccion['key'])),
                'campos' => $campos,
            ];
        }

        return $out;
    }

    /**
     * Valida el contenido recibido contra el esquema y guarda el borrador (`content`).
     * Rechaza (422) secciones o campos desconocidos y tipos/longitudes inválidos.
     *
     * Fusiona POR SECCIÓN: las secciones no enviadas se conservan (así el editor puede
     * guardar sección por sección sin perder el resto); una sección enviada reemplaza
     * por completo sus campos.
     *
     * @param  array<string,mixed>  $content
     */
    public function saveContent(SiteTemplateInstall $install, array $content): SiteTemplateInstall
    {
        $schema = $this->schema($this->version($install));
        $clean = $this->validateAgainstSchema($content, $schema);
        $merged = array_replace($install->content ?: [], $clean);

        $before = ['content' => $install->content];
        $install->forceFill(['content' => $merged])->save();
        $this->audit->record('my_site.content_saved', 'site_template_install', $install->id, $before, ['content' => $merged]);

        return $install->refresh();
    }

    /** Publica el contenido: copia el borrador a la instantánea pública. No cambia `status` (máquina del operador). */
    public function publish(SiteTemplateInstall $install): SiteTemplateInstall
    {
        if (($install->content ?? []) === []) {
            throw ProblemException::validation(['content' => ['No hay contenido que publicar; guarda primero tu sitio.']]);
        }

        return DB::transaction(function () use ($install): SiteTemplateInstall {
            $install->forceFill([
                'published_content' => $install->content,
                'content_published_at' => now(),
            ])->save();
            $this->audit->record('my_site.published', 'site_template_install', $install->id, null, ['at' => now()->toIso8601String()]);

            return $install->refresh();
        });
    }

    /**
     * Combina el contenido guardado con los valores por defecto del esquema, para
     * renderizar: cada campo toma su valor guardado o, si falta, el default. Devuelve
     * una estructura lista para la vista: sección → campo → valor.
     *
     * @param  array<string,mixed>  $content
     * @param  list<array{key:string,titulo:string,campos:list<array{key:string,label:string,type:string,default:mixed}>}>  $schema
     * @return array<string,array<string,mixed>>
     */
    public function withDefaults(array $content, array $schema): array
    {
        $out = [];
        foreach ($schema as $seccion) {
            $saved = is_array($content[$seccion['key']] ?? null) ? $content[$seccion['key']] : [];
            foreach ($seccion['campos'] as $campo) {
                $out[$seccion['key']][$campo['key']] = $saved[$campo['key']] ?? $campo['default'];
            }
        }

        return $out;
    }

    /**
     * @param  array<string,mixed>  $content
     * @param  list<array{key:string,titulo:string,campos:list<array{key:string,label:string,type:string,default:mixed}>}>  $schema
     * @return array<string,array<string,mixed>>
     */
    private function validateAgainstSchema(array $content, array $schema): array
    {
        /** @var array<string,array<string,string>> $allowed  section => field => type */
        $allowed = [];
        foreach ($schema as $seccion) {
            foreach ($seccion['campos'] as $campo) {
                $allowed[$seccion['key']][$campo['key']] = $campo['type'];
            }
        }

        $errors = [];
        $clean = [];
        foreach ($content as $sectionKey => $fields) {
            if (! isset($allowed[$sectionKey])) {
                $errors["content.{$sectionKey}"] = ['Sección desconocida para esta plantilla.'];

                continue;
            }
            if (! is_array($fields)) {
                $errors["content.{$sectionKey}"] = ['El contenido de la sección debe ser un objeto.'];

                continue;
            }
            foreach ($fields as $fieldKey => $value) {
                $type = $allowed[$sectionKey][$fieldKey] ?? null;
                $path = "content.{$sectionKey}.{$fieldKey}";
                if ($type === null) {
                    $errors[$path] = ['Campo desconocido para esta sección.'];

                    continue;
                }
                [$ok, $result] = $this->validateValue($type, $value);
                if (! $ok) {
                    $errors[$path] = [$result];

                    continue;
                }
                $clean[$sectionKey][$fieldKey] = $result;
            }
        }

        if ($errors !== []) {
            throw ProblemException::validation($errors);
        }

        return $clean;
    }

    /**
     * Valida y sanea un valor según su tipo.
     *
     * @return array{0:bool,1:mixed}  [ok, valor saneado] o [false, mensaje de error]
     */
    private function validateValue(string $type, mixed $value): array
    {
        return match ($type) {
            'text' => is_string($value) && mb_strlen($value) <= self::MAX_TEXT
                ? [true, trim($value)]
                : [false, 'Debe ser texto de hasta '.self::MAX_TEXT.' caracteres.'],
            'textarea' => is_string($value) && mb_strlen($value) <= self::MAX_TEXTAREA
                ? [true, trim($value)]
                : [false, 'Debe ser texto de hasta '.self::MAX_TEXTAREA.' caracteres.'],
            'lista' => $this->validateList($value),
            default => [false, 'Tipo de campo no soportado.'],
        };
    }

    /** @return array{0:bool,1:mixed} */
    private function validateList(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return [false, 'Debe ser una lista.'];
        }
        if (count($value) > self::MAX_LIST_ITEMS) {
            return [false, 'Hasta '.self::MAX_LIST_ITEMS.' elementos.'];
        }
        $out = [];
        foreach ($value as $item) {
            if (! is_string($item) || mb_strlen($item) > self::MAX_TEXT) {
                return [false, 'Cada elemento debe ser texto de hasta '.self::MAX_TEXT.' caracteres.'];
            }
            $item = trim($item);
            if ($item !== '') {
                $out[] = $item;
            }
        }

        return [true, $out];
    }
}
