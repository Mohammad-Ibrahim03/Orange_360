<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie;

class SelectAcademyBranch
{
    public function handle(Request $request, Closure $next)
    {
        $irbid = config('orange360.irbid_database');
        if (! $irbid) {
            return $next($request);
        }

        $explicit = $request->isMethod('GET') ? $request->query('academy') : null;
        $validExplicit = in_array($explicit, ['amman', 'irbid'], true);
        $branch = $validExplicit ? $explicit : ($request->cookies->get('athar_academy') === 'irbid' ? 'irbid' : 'amman');

        $connection = config('database.default');
        $databaseKey = "database.connections.$connection.database";
        $originalDatabase = config($databaseKey);
        $originalCookie = config('session.cookie');

        config([
            'orange360.branch' => $branch,
            'session.cookie' => $originalCookie.'_'.$branch,
        ]);
        if ($branch === 'irbid') {
            config([$databaseKey => $irbid]);
            DB::purge($connection);
        }

        try {
            $response = $next($request);
            if ($validExplicit) {
                $response->headers->setCookie(Cookie::create('athar_academy', $branch, time() + 2592000, $request->getBaseUrl().'/', null, $request->isSecure()));
            }

            return $response;
        } finally {
            if ($branch === 'irbid') {
                DB::purge($connection);
            }
            config([$databaseKey => $originalDatabase, 'session.cookie' => $originalCookie, 'orange360.branch' => 'amman']);
        }
    }
}
