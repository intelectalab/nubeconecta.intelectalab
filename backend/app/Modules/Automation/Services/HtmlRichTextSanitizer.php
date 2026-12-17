<?php

declare(strict_types=1);

namespace App\Modules\Automation\Services;

use App\Modules\Automation\Contracts\RichTextSanitizer;
use App\Modules\Automation\Domain\SanitizedHtml;
use App\Shared\Settings\SettingsReader;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Lista blanca de etiquetas, atributos y esquemas de enlace leída de
 * `editor.html.*` (docs/09). Nunca permite style, on*, data-* ni javascript:,
 * data: o vbscript:, aunque los ajustes los listen. Imágenes solo con ruta
 * propia (relativa al sitio); las externas se quitan.
 */
final class HtmlRichTextSanitizer implements RichTextSanitizer
{
    /** Se eliminan con todo su contenido. */
    private const DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta', 'base', 'frame', 'frameset'];

    private const URL_ATTRS = ['href', 'src'];

    private const NEVER_SCHEMES = ['javascript', 'data', 'vbscript'];

    /** @var list<string> */
    private array $removed = [];

    public function __construct(private readonly SettingsReader $settings) {}

    public function profile(): string
    {
        [$tags, $attrs, $schemes] = $this->config();
        ksort($attrs);

        return hash('sha256', json_encode([$tags, $attrs, $schemes], JSON_THROW_ON_ERROR));
    }

    public function sanitize(string $html): SanitizedHtml
    {
        $this->removed = [];
        $html = trim($html);
        if ($html === '') {
            return new SanitizedHtml('');
        }
        [$tags, $attrs, $schemes] = $this->config();

        $dom = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="__root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $dom->getElementById('__root');
        if (! $root instanceof DOMElement) {
            return new SanitizedHtml('', ['all']);
        }
        $this->walk($root, $tags, $attrs, $schemes);

        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                continue;
            }
            $out .= $dom->saveHTML($child);
        }

        return new SanitizedHtml($this->neutralize(trim($out)), array_values(array_unique($this->removed)));
    }

    /**
     * Texto plano que la CHECK de la tabla rechazaría (p. ej. «onclick=» o «javascript:» escritos como texto)
     * se conserva visible pero inerte con entidades HTML.
     */
    private function neutralize(string $html): string
    {
        $html = preg_replace('/(\son[a-z]+\s*)=/i', '$1&#61;', $html) ?? $html;

        return preg_replace('/javascript:/i', 'javascript&#58;', $html) ?? $html;
    }

    /** @return array{0: list<string>, 1: array<string, list<string>>, 2: list<string>} */
    private function config(): array
    {
        $tags = array_map('strtolower', (array) $this->settings->get('editor.html.allowed_tags', []));
        $tags = array_values(array_diff($tags, self::DROP_WITH_CONTENT));
        $attrs = [];
        foreach ((array) $this->settings->get('editor.html.allowed_attributes', []) as $tag => $list) {
            $attrs[strtolower((string) $tag)] = array_map('strtolower', (array) $list);
        }
        $schemes = array_values(array_diff(array_map('strtolower', (array) $this->settings->get('editor.html.allowed_link_schemes', [])), self::NEVER_SCHEMES));

        return [$tags, $attrs, $schemes];
    }

    /**
     * @param  list<string>  $tags
     * @param  array<string, list<string>>  $attrs
     * @param  list<string>  $schemes
     */
    private function walk(DOMNode $node, array $tags, array $attrs, array $schemes): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->nodeName);

            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $this->removed[] = "<{$tag}>";
                $node->removeChild($child);

                continue;
            }
            if (! in_array($tag, $tags, true)) {
                $this->removed[] = "<{$tag}>";
                $this->walk($child, $tags, $attrs, $schemes);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->nodeName);
                $value = $attr->nodeValue ?? '';
                $allowed = in_array($name, $attrs[$tag] ?? [], true)
                    && ! str_starts_with($name, 'on') && $name !== 'style' && ! str_starts_with($name, 'data-');
                if ($allowed && in_array($name, self::URL_ATTRS, true)) {
                    $allowed = $this->urlAllowed($tag, $value, $schemes);
                }
                if ($allowed && $name === 'class') {
                    $kept = array_filter(preg_split('/\s+/', trim($value)) ?: [], static fn ($c) => str_starts_with($c, 'hub-') && preg_match('/^[a-z0-9_-]+$/i', $c));
                    if ($kept === []) {
                        $allowed = false;
                    } else {
                        $child->setAttribute('class', implode(' ', $kept));
                    }
                }
                if (! $allowed) {
                    $this->removed[] = "{$tag}[{$name}]";
                    $child->removeAttribute($attr->nodeName);
                }
            }
            if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                $child->setAttribute('rel', 'noopener noreferrer');
            }
            if ($tag === 'img' && ! $child->hasAttribute('src')) {
                $node->removeChild($child);

                continue;
            }
            $this->walk($child, $tags, $attrs, $schemes);
        }
    }

    /** @param list<string> $schemes */
    private function urlAllowed(string $tag, string $value, array $schemes): bool
    {
        $clean = preg_replace('/[\x00-\x20\x7f]+/', '', html_entity_decode($value, ENT_QUOTES | ENT_HTML5)) ?? '';
        if ($clean === '') {
            return false;
        }
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $clean, $m)) {
            // Con esquema: imágenes nunca externas; enlaces solo con esquemas permitidos.
            return $tag !== 'img' && in_array(strtolower($m[1]), $schemes, true);
        }
        if (str_starts_with($clean, '//')) {
            return false;
        }

        // Ruta relativa, ancla o "/ruta" propia.
        return true;
    }
}
