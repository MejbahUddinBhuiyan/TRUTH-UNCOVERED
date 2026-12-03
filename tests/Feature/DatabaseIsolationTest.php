<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseIsolationTest extends TestCase
{
    public function test_database_is_isolated_from_development(): void
    {
        $driver = config('database.default');
        $database = DB::connection()->getDatabaseName();

        $this->assertSame('sqlite', $driver);

        $this->assertSame(':memory:', $database);
    }
}
