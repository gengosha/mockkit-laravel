<?php

namespace MockKit\Laravel\Tests\Fixtures;

use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Writes a row and then fails, used to check that the export rolls back and reports the failure.
 */
class FailingSeeder extends Seeder
{
    public function run()
    {
        User::query()->create(['name' => 'Seeded', 'email' => 'seeded@example.com']);

        throw new RuntimeException('Duplicate entry');
    }
}
