<?php

namespace MockKit\Laravel\Tests\Fixtures;

use Illuminate\Http\Request;

/**
 * Callbacks used by the state variation tests.
 */
class StateCallbacks
{
    public function compactMode(Request $request)
    {
        $request->headers->set('X-Mode', 'compact');
    }

    public static function replaceRequest(Request $request)
    {
        return Request::create($request->getSchemeAndHttpHost() . '/search', 'GET', ['q' => 'replaced']);
    }

    public function invalidReturn()
    {
        return 42;
    }
}
