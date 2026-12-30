<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Existing visibility tests exercise the open News experience.
        config(['network.news_coming_soon_default' => false]);
    }
}
