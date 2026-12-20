<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    /**
     * Además de validar el token: una cuenta eliminada (anonimizada) no puede
     * seguir usando un JWT emitido antes de la eliminación (otros dispositivos,
     * o el período de gracia de la lista negra).
     */
    protected function authenticate($request, array $guards)
    {
        parent::authenticate($request, $guards);

        if ($request->user()?->usu_estado === Usuario::ESTADO_ELIMINADO) {
            $this->unauthenticated($request, $guards);
        }
    }

    /**
     * Get the path the user should be redirected to when they are not authenticated.
     */
    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('login');
    }
}
