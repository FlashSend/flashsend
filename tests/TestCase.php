<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // I test controllano i testi italiani: senza questo header la lingua predefinita è l'inglese.
        $this->withHeader('Accept-Language', 'it-IT,it;q=0.9');
    }
}
