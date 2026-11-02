<?php

namespace App\Services\Api;

use Illuminate\Support\Str;

/** Reserva atômica privada, fora do cache apagável: queda de worker não autoriza outro ato. */
final class IntencaoCndEstadual
{
    public function __construct(private ?string $diretorio = null) {}

    public function reservar(string $id, string $documento, string $provider): bool
    {
        if (! Str::isUuid($id) || ! preg_match('/^[A-Za-z0-9]{11,14}$/', $documento)
            || ! preg_match('/^sefaz_[a-z]{2}_[a-z_]+$/', $provider)) {
            throw new \InvalidArgumentException('Intenção estadual inválida.');
        }
        $dir = $this->diretorio ?? storage_path('app/private/cnd-estadual-intencoes');
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Não foi possível reservar a intenção estadual.');
        }
        $path = $dir.'/'.strtolower($id).'.json';
        $f = @fopen($path, 'x');
        if ($f === false) {
            if (is_file($path)) {
                return false;
            }
            throw new \RuntimeException('A reserva estadual não pôde ser conferida.');
        }
        try {
            chmod($path, 0600);
            $bytes = json_encode(['pedido_id' => strtolower($id), 'documento' => $documento,
                'provider' => $provider, 'estado' => 'RESERVADO_CONFERIR_RESULTADO', 'criado_em' => now()->toIso8601String()], JSON_THROW_ON_ERROR);
            if (fwrite($f, $bytes) !== strlen($bytes) || ! fflush($f)) {
                throw new \RuntimeException('Reserva estadual incompleta; não repetir.');
            }
        } finally {
            fclose($f);
        }

        return true;
    }
}
