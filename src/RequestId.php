<?php

namespace Logivelle\Laravel;

final class RequestId
{
    public function handle($request, $next)
    {
        $id = $request->attributes->get('_logivelle_id') ?? $request->header('X-Request-ID');
        if (! is_string($id) || ! preg_match('/^[a-zA-Z0-9._:-]{1,128}$/D', $id)) {
            $id = bin2hex(random_bytes(16));
        }
        $request->attributes->set('_logivelle_id', $id);
        $response = $next($request);
        $response->headers->set('X-Request-ID', $id);

        return $response;
    }
}
