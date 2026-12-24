<?php

namespace Tests\Feature;

use App\Services\TrafficCap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Spazio residuo, link intero e pagina "Il progetto". */
class TransparencyTest extends TestCase
{
    use RefreshDatabase;

    private const GB = 1024 ** 3;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filedrop.traffic_limit_bytes' => 1024 * self::GB, 'filedrop.traffic_low_bytes' => 100 * self::GB]);
    }

    public function test_lo_spazio_residuo_si_dice_solo_quando_e_poco(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-23 15:00', 'Europe/Rome'));
        app()->setLocale('it');
        $cap = app(TrafficCap::class);
        $this->assertNull($cap->lowSpace());

        $cap->take(TrafficCap::UPLOAD, 924 * self::GB);
        $this->assertNull($cap->lowSpace(), 'con 100 GB liberi non si dice nulla');

        $cap->take(TrafficCap::UPLOAD, 80 * self::GB);
        $space = $cap->lowSpace();
        $this->assertSame(20 * self::GB, $space['left']);
        $this->assertSame('24 dicembre alle 00:00, ora italiana', $space['resets']);
        $this->assertTrue(Carbon::parse($space['until'])->equalTo(Carbon::parse('2026-12-24 00:00', 'Europe/Rome')));

        // Il giorno dopo il conteggio riparte.
        Carbon::setTestNow(Carbon::parse('2026-12-24 00:01', 'Europe/Rome'));
        $this->assertNull($cap->lowSpace());
    }

    public function test_senza_tetto_non_c_e_avviso_e_il_residuo_non_e_mai_negativo(): void
    {
        app()->setLocale('it');
        $cap = app(TrafficCap::class);
        $cap->take(TrafficCap::UPLOAD, 1000 * self::GB);
        $cap->overrideLimit(500 * self::GB);
        $this->assertSame(0, $cap->lowSpace()['left']);

        config(['filedrop.traffic_limit_bytes' => 0]);
        $this->assertNull($cap->lowSpace());
    }

    public function test_la_home_riceve_il_residuo_solo_quando_e_poco(): void
    {
        app(TrafficCap::class)->take(TrafficCap::UPLOAD, 1000 * self::GB);
        $this->get('/')->assertSee((string) (24 * self::GB), false);
    }

    public function test_pagina_progetto_in_italiano_e_inglese(): void
    {
        // La pagina non dice chi paga le spese né cosa non è garantito.
        $this->get('/progetto')->assertOk()->assertSee('Perché ci sono dei limiti')->assertSee('1 TB di caricamenti al giorno')->assertDontSee('Chi paga')->assertDontSee('garantire');
        $this->get('/progetto?lang=en')->assertOk()->assertSee('Why there are limits')->assertSee('1 TB of uploads per day')->assertDontSee('Who pays')->assertDontSee('guarantee');
        $this->get('/')->assertSee(route('project'));
    }

    public function test_accanto_al_link_si_dice_di_mandarlo_intero(): void
    {
        $this->get('/')->assertSee('Copia e manda il link intero, così com\'è', false)->assertSee('La chiave è nel link apposta');
        $this->get('/richiedi')->assertSee('Manda il link intero, compresa la parte dopo');
        $this->get('/?lang=en')->assertSee('Copy and send the whole link, just as it is')->assertSee('The key is in the link on purpose');
    }

    public function test_a_fine_invio_si_dice_dove_ritrovare_ed_eliminare_il_file(): void
    {
        $this->get('/')->assertSee('Come ritrovare o eliminare questo file')->assertSee('L\'elenco esiste solo in questo browser');
        $this->get('/?lang=en')->assertSee('How to find or delete this file later')->assertSee('The list exists only in this browser');
    }
}
