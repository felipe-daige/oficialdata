<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoApi;

/** Exemplos de nova consulta com token e dados e acompanhamento do protocolo por GET. */
class ExemplosConsultaApi
{
    /** @return array<string, array{rotulo: string, codigo: string}> */
    public function para(EspecificacaoApi $spec, string $base): array
    {
        $json = fn ($valor) => json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $dados = $json($spec->exemploRequisicao());
        $valores = [
            '__ENDPOINT_JSON__' => $json(rtrim($base, '/').$spec->caminho()),
            '__BASE_JSON__' => $json(rtrim($base, '/')),
            '__DADOS_JSON__' => $dados,
            '__DADOS_PHP__' => str_replace(['\\', "'"], ['\\\\', "\\'"], $dados),
        ];

        return [
            'node' => ['rotulo' => 'Node.js', 'codigo' => strtr(file_get_contents(resource_path('integracao/api/consulta.mjs')), $valores)],
            'php' => ['rotulo' => 'PHP/Laravel', 'codigo' => strtr(file_get_contents(resource_path('integracao/api/consulta.php')), $valores)],
        ];
    }
}
