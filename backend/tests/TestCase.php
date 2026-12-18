<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;

abstract class TestCase extends BaseTestCase
{
    /** Firma del seeder con el que se sembró el baseline actual de RefreshDatabase. */
    private static ?string $seededSignature = null;

    protected function setUp(): void
    {
        // RefreshDatabase migra+siembra el baseline UNA sola vez (con el seeder del PRIMER test
        // de la corrida) y los demás tests hacen rollback a ese baseline. Como distintas clases
        // declaran distinto $seeder (p.ej. IdentitySeeder vs DatabaseSeeder), el orden de
        // ejecución decidía qué datos ve cada test: un subconjunto que arranca con un test de
        // seeder mínimo dejaba sin plantillas de aviso ni métodos de pago a los que esperan el
        // seeder completo (flake real, no determinista). Aquí forzamos re-migrar+resembrar cuando
        // la firma (seeder + $seed) cambia respecto al baseline vigente, de modo que cada clase
        // recibe SIEMPRE su baseline declarado, sin depender del orden.
        $signature = sprintf(
            '%s|%s',
            property_exists($this, 'seeder') ? (string) $this->seeder : '',
            property_exists($this, 'seed') && $this->seed ? '1' : '0',
        );
        if (self::$seededSignature !== null && self::$seededSignature !== $signature) {
            RefreshDatabaseState::$migrated = false;
        }
        self::$seededSignature = $signature;

        parent::setUp();
    }

    protected function tearDown(): void
    {
        // Ningún test debe filtrar un reloj congelado al siguiente: el orden de ejecución
        // de PHPUnit en CI exponía flakes (un setTestNow() sin resetear hacía que now() de
        // la app quedara en el pasado respecto al now() real de PostgreSQL). Reseteamos
        // siempre tras cada test.
        Carbon::setTestNow();

        parent::tearDown();
    }
}
