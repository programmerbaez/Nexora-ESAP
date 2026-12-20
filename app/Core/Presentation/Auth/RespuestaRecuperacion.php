<?php

namespace App\Core\Presentation\Auth;

use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

final class RespuestaRecuperacion implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public function toResponse($request)
    {
        $mensaje = 'Si la dirección tiene una cuenta, recibirás un enlace para continuar.';

        return $request->wantsJson()
            ? response()->json(['message' => $mensaje])
            : back()->with('status', $mensaje);
    }
}
