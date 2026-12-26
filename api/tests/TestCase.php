<?php

namespace Tests;

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    private static bool $seeded = false;

    protected function setUp(): void
    {
        parent::setUp();
        // Peticiones «desde la web»: activa la sesión por cookie de Sanctum, igual que en el navegador.
        $this->withHeader('Origin', 'http://localhost:3000');
        if (! self::$seeded) {
            (new DemoSeeder)->run();
            self::$seeded = true;
        }
    }

    protected function tearDown(): void
    {
        // Ninguna prueba debe dejar una transacción abierta con una agencia fijada.
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }
}
