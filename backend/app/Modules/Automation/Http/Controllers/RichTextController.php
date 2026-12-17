<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Controllers;

use App\Modules\Automation\Contracts\RichTextSanitizer;
use App\Modules\Automation\Domain\RichTextVariableCatalog;
use App\Modules\Files\Contracts\ImageStore;
use App\Shared\Settings\SettingsReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class RichTextController
{
    public function __construct(
        private readonly RichTextSanitizer $sanitizer,
        private readonly SettingsReader $settings,
    ) {}

    public function sanitize(Request $request): JsonResponse
    {
        $data = $request->validate([
            'html' => ['required', 'string'],
            'context' => ['required', Rule::in(RichTextVariableCatalog::CONTEXTS)],
        ]);
        $clean = $this->sanitizer->sanitize($data['html']);
        $known = array_column(RichTextVariableCatalog::for($data['context']), 'key');
        $removed = [...self::describeRemoved($clean->removed), ...self::unknownVariables($clean->html, $known)];

        return response()->json(['data' => [
            'html' => $clean->html,
            'html_sha256' => hash('sha256', $clean->html),
            'sanitizer_profile' => $this->sanitizer->profile(),
            'removed' => $removed,
        ]]);
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'html' => ['required', 'string'],
            'subject' => ['sometimes', 'nullable', 'string', 'max:300'],
            'context' => ['required', Rule::in(RichTextVariableCatalog::CONTEXTS)],
            'locale' => ['sometimes', 'nullable', Rule::in(['es', 'en'])],
            'brand_id' => ['sometimes', 'nullable', 'uuid'],
            'sample_entity_type' => ['sometimes', 'nullable', 'string', 'max:60'],
            'sample_entity_id' => ['sometimes', 'nullable', 'uuid'],
        ]);
        if (! empty($data['locale'])) {
            app()->setLocale($data['locale']);
        }
        $clean = $this->sanitizer->sanitize($data['html']);
        $examples = [];
        foreach (RichTextVariableCatalog::for($data['context']) as $variable) {
            $examples[$variable['key']] = $variable['example'];
        }
        $missing = [];
        $html = preg_replace_callback('/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/', static function (array $m) use ($examples, &$missing): string {
            if (! array_key_exists($m[1], $examples)) {
                $missing[$m[1]] = true;

                return $m[0];
            }

            return e($examples[$m[1]]);
        }, $clean->html) ?? $clean->html;

        return response()->json(['data' => [
            'html' => $html,
            'missing_variables' => array_keys($missing),
        ]]);
    }

    public function variables(Request $request): JsonResponse
    {
        $data = $request->validate(['context' => ['required', Rule::in(RichTextVariableCatalog::CONTEXTS)]]);

        return response()->json(['data' => RichTextVariableCatalog::for($data['context'])]);
    }

    public function image(Request $request, ImageStore $images): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file'],
            'alt' => ['required', 'string', 'max:300'],
        ]);
        /** @var \Illuminate\Http\UploadedFile $file */
        $file = $request->file('file');
        $maxBytes = max(1, (int) $this->settings->get('editor.images.max_mb', 2)) * 1024 * 1024;
        $stored = $images->storeImage($file, $maxBytes);

        return response()->json(['data' => $stored + ['alt' => (string) $request->input('alt')]], 201);
    }

    /**
     * @param  list<string>  $removed
     * @return list<array{kind: string, value: string}>
     */
    private static function describeRemoved(array $removed): array
    {
        return array_map(static function (string $item): array {
            if (str_starts_with($item, '<')) {
                return ['kind' => 'tag', 'value' => $item];
            }
            if (str_starts_with($item, 'img[src')) {
                return ['kind' => 'external_image', 'value' => $item];
            }
            if (str_ends_with($item, '[href]')) {
                return ['kind' => 'link_scheme', 'value' => $item];
            }

            return ['kind' => 'attribute', 'value' => $item];
        }, $removed);
    }

    /**
     * @param  list<string>  $known
     * @return list<array{kind: string, value: string}>
     */
    private static function unknownVariables(string $html, array $known): array
    {
        preg_match_all('/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/', $html, $m);
        $unknown = array_values(array_unique(array_diff($m[1], $known)));

        return array_map(static fn (string $v): array => ['kind' => 'unknown_variable', 'value' => $v], $unknown);
    }
}
