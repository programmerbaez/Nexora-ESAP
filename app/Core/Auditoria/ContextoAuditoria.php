<?php

namespace App\Core\Auditoria;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

final readonly class ContextoAuditoria
{
    public function __construct(
        public int $empresa,
        public ?int $usuario,
        public ?int $sede,
        public ?int $departamento,
        public string $correlacion,
        public string $origen,
        public ?string $ruta = null,
    ) {}

    public static function web(Request $request, int $empresa, ?int $sede = null, ?int $departamento = null): self
    {
        return new self(
            $empresa, $request->user()?->id, $sede, $departamento,
            self::correlacion($request), 'web', $request->route()?->getName(),
        );
    }

    public static function correlacion(Request $request): string
    {
        if (! $request->attributes->has('correlacionAuditoria')) {
            $request->attributes->set('correlacionAuditoria', (string) Str::uuid());
        }

        return $request->attributes->get('correlacionAuditoria');
    }
}
