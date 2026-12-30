<?php

declare(strict_types=1);

namespace Tests\Unit\WebConnector;

use App\Modules\WebConnector\Support\LegalHtmlSanitizer;
use PHPUnit\Framework\TestCase;

/**
 * El cuerpo saneado se sirve crudo en superficies públicas (sitio del inquilino,
 * /public/wp/legal-documents y el widget embebible en webs de terceros), así que
 * es un límite de confianza. Regresión de la auditoría 2026-12-29: envolver un
 * payload en <script>/<style> (texto crudo) burlaba el saneador al desenvolver la
 * etiqueta y reinyectar su contenido como HTML.
 */
final class LegalHtmlSanitizerTest extends TestCase
{
    /** @return list<array{0:string}> */
    public static function xssPayloads(): array
    {
        return [
            ['<style><img src=x onerror=alert(document.domain)></style>'],
            ['<script><img src=x onerror=alert(1)></script>'],
            ['<style>/* */</style><b>ok</b><script>alert(1)</script>'],
            ['<p>hola</p><iframe src=javascript:alert(1)></iframe>'],
            ['<svg><script>alert(1)</script></svg>'],
            ['<xmp><img src=x onerror=alert(1)></xmp>'],
            ['<noscript><img src=x onerror=alert(1)></noscript>'],
            ['<template><img src=x onerror=alert(1)></template>'],
        ];
    }

    /** @dataProvider xssPayloads */
    public function test_strips_executable_markup(string $payload): void
    {
        $out = LegalHtmlSanitizer::clean($payload);

        $this->assertStringNotContainsString('onerror', $out, "El saneador dejó pasar un manejador de evento: {$out}");
        $this->assertStringNotContainsString('<img', $out, "El saneador dejó pasar un <img>: {$out}");
        $this->assertStringNotContainsString('<script', $out);
        $this->assertStringNotContainsString('<iframe', $out);
        $this->assertStringNotContainsString('javascript:', $out);
        $this->assertStringNotContainsString('alert(', $out);
    }

    public function test_keeps_allowed_markup_and_text(): void
    {
        $out = LegalHtmlSanitizer::clean('<h2>Términos</h2><p>Hola <strong>mundo</strong> <a href="https://ejemplo.pe">enlace</a></p>');

        $this->assertStringContainsString('<h2>Términos</h2>', $out);
        $this->assertStringContainsString('<strong>mundo</strong>', $out);
        $this->assertStringContainsString('href="https://ejemplo.pe"', $out);
    }

    public function test_unwraps_benign_unknown_tags_keeping_their_text(): void
    {
        // <div>/<section> no están permitidas pero no son peligrosas: se conserva el texto.
        $out = LegalHtmlSanitizer::clean('<div><section>Texto visible</section></div>');

        $this->assertStringContainsString('Texto visible', $out);
        $this->assertStringNotContainsString('<div', $out);
        $this->assertStringNotContainsString('<section', $out);
    }

    public function test_strips_event_handlers_on_allowed_tags(): void
    {
        $out = LegalHtmlSanitizer::clean('<p onclick="alert(1)" onmouseover="x()">hola</p>');

        $this->assertSame('<p>hola</p>', $out);
    }
}
