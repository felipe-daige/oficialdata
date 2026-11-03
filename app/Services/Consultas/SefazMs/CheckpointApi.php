<?php

namespace App\Services\Consultas\SefazMs;

use Illuminate\Support\Str;

/** Contexto confiável do job API; nenhum caminho de disco vem do cliente. */
final class CheckpointApi
{
    public function __construct(private ?string $diretorio = null) {}

    public function paraPedido(array $params): CheckpointDownload
    {
        $id = (string) ($params['pedido_id'] ?? '');
        $responsavel = (string) ($params['responsavel_api_id'] ?? '');
        $documento = (string) ($params['documento'] ?? '');
        if (! Str::isUuid($id) || ! ctype_digit($responsavel) || (int) $responsavel < 1
            || ! preg_match('/^[0-9]{11,14}$/', $documento)) {
            throw new \RuntimeException('CONTEXTO_CHECKPOINT_MS_INVALIDO');
        }
        $dir = $this->diretorio ?? storage_path('app/private/cnd-estadual-ms-checkpoints');
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new \RuntimeException('CHECKPOINT_MS_DIRETORIO_INDISPONIVEL');
        }

        return new CheckpointDownload($dir, strtolower($id), $responsavel.':'.$documento);
    }
}
