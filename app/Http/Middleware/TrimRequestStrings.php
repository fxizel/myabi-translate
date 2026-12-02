<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Support\Str;

class TrimRequestStrings extends TrimStrings
{
    public function handle($request, Closure $next)
    {
        if ($request->is('terms')) {
            $params = $request->query->all();
            if (is_string($params['search_mode'] ?? null) && Str::trim($params['search_mode']) === 'text_prefix' && is_string($params['q'] ?? null)) {
                return parent::handle($request, function ($request) use ($params, $next) {
                    $request->query->set('q', $params['q']);

                    return $next($request);
                });
            }
        }

        return parent::handle($request, $next);
    }
}
