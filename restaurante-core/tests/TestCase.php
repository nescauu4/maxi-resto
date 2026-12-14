<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');
        $db = $app['config']->get("database.connections.$connection.database");
        if ($connection !== 'mysql' || ! is_string($db) || ! str_ends_with($db, '_test')
            || $app['config']->get("database.connections.$connection.url")) {
            throw new \RuntimeException('Testes exigem MySQL e base isolada com sufixo _test, sem DB_URL.');
        }

        return $app;
    }
}
