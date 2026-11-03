<?php

namespace App\Services\Consultas;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Trilha de uma operação, sem alvo, URL, cookies, chaves ou conteúdo da resposta. */
final class DiagnosticoEstadual
{
    private readonly string $id;

    private readonly int $inicio;

    public function __construct(private readonly string $uf)
    {
        $this->id = (string) Str::uuid();
        $this->inicio = hrtime(true);
    }

    public function registrar(string $etapa, string $resultado, ?int $http = null): void
    {
        if (! in_array($etapa, ['FORMULARIO', 'IMAGEM_CAPTCHA', 'OCR', 'VALIDACAO', 'EMISSAO', 'PDF', 'CONFERENCIA_PDF'], true)
            || ! in_array($resultado, ['INICIO', 'RECEBIDO', 'FORMATO_NAO_IMAGEM', 'SEM_SOLUCAO', 'RESOLVIDO',
                'JSON_RECEBIDO', 'RESPOSTA_NAO_JSON', 'ERRO_TRANSPORTE', 'CAPTCHA_RECUSADO',
                'CHAVE_AUSENTE', 'SEM_DOCUMENTO', 'CONFERIDO', 'RECUSADO'], true)) {
            throw new \InvalidArgumentException('Etapa ou resultado não permitido no diagnóstico estadual.');
        }

        Log::info('cnd_estadual_etapa', ['uf' => $this->uf, 'diagnostico_id' => $this->id,
            'etapa' => $etapa, 'resultado' => $resultado, 'http' => $http,
            'decorrido_ms' => (int) ((hrtime(true) - $this->inicio) / 1000000)]);
    }
}
