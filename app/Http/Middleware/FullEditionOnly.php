<?php

namespace App\Http\Middleware;

use App\Guard\Edition;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Addresses built on the server's logs or firewall (the live map, the attacker card): not found in MailBosun Lite. */
class FullEditionOnly
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Edition::lite(), 404);

        return $next($request);
    }
}
