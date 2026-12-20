<?php

namespace App\Http\Middleware;

use App\Support\Licence;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `licence:<module>`: a module that is switched off answers 404, as if it did not exist. */
class EnsureModuleLicensed
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless(Licence::enabled($module), 404);

        return $next($request);
    }
}
