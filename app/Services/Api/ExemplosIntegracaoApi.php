<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoApi;

/** Exemplos executáveis, com chave e protocolo persistidos antes de qualquer repetição. */
class ExemplosIntegracaoApi
{
    /** @return array<string, array{rotulo: string, codigo: string}> */
    public function para(EspecificacaoApi $spec, string $base): array
    {
        $json = fn ($valor) => json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $dados = $json($spec->exemploRequisicao());
        $janela = max(1, (int) config('api.idempotencia.janela_horas', 24)) * 3600;
        $valores = [
            '__ENDPOINT_JSON__' => $json(rtrim($base, '/').$spec->caminho()),
            '__BASE_JSON__' => $json(rtrim($base, '/')),
            '__DADOS_JSON__' => $dados,
            '__DADOS_PHP__' => str_replace(['\\', "'"], ['\\\\', "\\'"], $dados),
            '__JANELA_MS__' => (string) ($janela * 1000),
            '__JANELA_SEGUNDOS__' => (string) $janela,
        ];

        return [
            'node' => ['rotulo' => 'Node.js', 'codigo' => strtr(file_get_contents(resource_path('integracao/api/pedido.mjs')), $valores)],
            'php' => ['rotulo' => 'PHP/Laravel', 'codigo' => strtr(file_get_contents(resource_path('integracao/api/pedido.php')), $valores)],
        ];
    }
}
