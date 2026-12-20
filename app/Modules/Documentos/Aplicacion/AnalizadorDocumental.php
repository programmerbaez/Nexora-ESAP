<?php

namespace App\Modules\Documentos\Aplicacion;

interface AnalizadorDocumental
{
    /** Analiza un flujo privado verificado. Devuelve limpio, rechazado o error. */
    public function analizar($flujo): string;
}
