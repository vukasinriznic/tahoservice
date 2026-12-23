<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pages built on the Breeze guest layout call @vite(); tests must not
        // depend on `npm run build` having been run.
        $this->withoutVite();
    }
}
