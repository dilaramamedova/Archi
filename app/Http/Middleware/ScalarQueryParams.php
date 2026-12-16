<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A query parameter the site reads as one value arrives as an array (`?q[]=x`, `?page[]=1`)
 * only from a crafted URL — and used to 500 a dozen public pages through `(string)` casts
 * and `?string` parameters (pre-launch QA 16.12.2026). Such a value is dropped, as if it
 * were absent. The few parameters that ARE structured keep their arrays: the catalog's
 * attribute filters (attr[slug]=…, attr_min / attr_max) and the laminate filters (lam_*).
 * Request bodies are left to validation.
 */
final class ScalarQueryParams
{
    // attr[slug]= … catalog attributes; category[]= the tender and B2B category checkboxes.
    private const STRUCTURED = ['attr', 'attr_min', 'attr_max', 'category'];

    public function handle(Request $request, Closure $next): Response
    {
        $query = $request->query->all();
        $clean = [];
        $changed = false;

        foreach ($query as $key => $value) {
            if (is_array($value) && ! in_array($key, self::STRUCTURED, true) && ! str_starts_with((string) $key, 'lam_')) {
                $changed = true;

                continue;
            }
            // A structured filter holds scalars only: attr[slug]=… — never attr[slug][]=….
            if (is_array($value)) {
                $value = array_filter($value, fn ($v) => ! is_array($v));
                $changed = $changed || $value !== $query[$key];
            }
            $clean[$key] = $value;
        }

        if ($changed) {
            $request->query->replace($clean);
        }

        return $next($request);
    }
}
