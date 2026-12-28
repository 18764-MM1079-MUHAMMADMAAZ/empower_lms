<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests erase their database. A cached configuration makes Laravel ignore phpunit.xml, which
     * would point them at the development database, so anything but a test database is refused.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $database = (string) $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');

        if (! str_ends_with($database, '_testing')) {
            throw new RuntimeException("Refusing to run tests on the database [{$database}]. Run `php artisan config:clear` and check phpunit.xml.");
        }

        return $app;
    }
}
