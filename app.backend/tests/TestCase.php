<?php

namespace Tests;

use App\Models\Tenant;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Every test starts inside the founding office, as the app did before
     * offices existed. Tests about offices switch with Tenancy::runAs().
     */
    protected function setUp(): void
    {
        parent::setUp();

        Tenancy::forget();
        Tenancy::set(Tenant::FOUNDING_ID);
    }

    protected function tearDown(): void
    {
        Tenancy::forget();

        parent::tearDown();
    }
}
