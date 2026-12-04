<?php

namespace MockKit\Laravel\Tests\Fixtures;

/**
 * Ways to give the user to log in as, used by the auth tests.
 */
class DemoUsers
{
    public static function first()
    {
        return User::query()->orderBy('id')->first();
    }

    public function second()
    {
        return User::query()->orderBy('id')->skip(1)->first();
    }

    public function __invoke()
    {
        return User::query()->orderBy('id', 'desc')->first();
    }
}
