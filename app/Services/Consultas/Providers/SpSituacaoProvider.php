<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;

/**
 * Situação fiscal do imóvel em São Paulo (08/12/2026), pelo formulário ANÔNIMO da certidão de IPTU:
 * reaproveita o `SpCertidaoImovelProvider` (robô, captchas, trava de uma emissão por vez) e traduz o
 * desfecho para situação.
 *
 * - Certidão negativa: "sem débito", totais zerados (é o que a certidão afirma).
 * - Tela de recusa por débito: "com débito" SEM valores. Os extratos da recusa pedem login do
 *   SenhaWeb (medido em 08/12/2026), e o DUC logado derruba a sessão ao consultar SQL que não é do
 *   logado (`docs/provedores/prefeitura-sp/duc-prefeitura-sp.md` §6). Nunca R$ 0,00 por falta de dado.
 * - Certidão emitida com situação que não lemos: `retry` sem retentativa, nunca palpite.
 *
 * O PDF da certidão não sai daqui: isto é a situação, a certidão é a `cnd_imovel_municipal`.
 */
class SpSituacaoProvider implements ConsultaProvider
{
    public function __construct(private ?SpCertidaoImovelProvider $certidao = null) {}

    public function nome(): string
    {
        return 'sp_situacao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $resposta = ($this->certidao ??= app(SpCertidaoImovelProvider::class))->consultar($slug, $params);
        $raw = $resposta->raw;
        $identificacao = array_intersect_key($raw, array_flip(['municipio', 'uf', 'inscricao']));

        if ($resposta->status !== 'sucesso') {
            return new RespostaProvider($resposta->status, $resposta->httpCode,
                $identificacao + array_intersect_key($raw, array_flip(['mensagem'])), $resposta->mensagem,
                billable: false, price: 0.0, origemRespondeu: $resposta->origemRespondeu, semRetentativa: $resposta->semRetentativa);
        }

        if (($raw['emitida'] ?? null) === false) {
            return new RespostaProvider('sucesso', 200, $identificacao + [
                'tem_debito' => true,
                'valores_informados' => false,
                'iptu_em_aberto' => [],
                'divida_ativa' => [],
                'mensagem_prefeitura' => trim((string) ($raw['mensagem'] ?? '')) ?: null,
            ], null, billable: false, price: 0.0, origemRespondeu: true);
        }

        if (($raw['emitida'] ?? null) === true && ($raw['status'] ?? null) === 'Negativa') {
            return new RespostaProvider('sucesso', 200, $identificacao + [
                'tem_debito' => false,
                'valores_informados' => true,
                'iptu_em_aberto' => [],
                'total_iptu' => 0.0,
                'divida_ativa' => [],
                'total_divida' => 0.0,
            ], null, billable: false, price: 0.0, origemRespondeu: true);
        }

        return new RespostaProvider('retry', 200, $identificacao,
            'A Prefeitura de São Paulo emitiu a certidão com uma situação que ainda não sabemos ler. A consulta não foi cobrada.',
            billable: false, price: 0.0, origemRespondeu: true, semRetentativa: true);
    }
}
