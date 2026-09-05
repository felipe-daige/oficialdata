<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rfb\ParticipacaoSocietaria;

/**
 * Provedor que não sai da máquina: responde do dump da RFB carregado aqui dentro.
 *
 * Implementa `ConsultaProvider` para entrar no MESMO caminho das outras fontes — job, progresso,
 * estorno, retry, saúde e comprovante já existem e são gratuitos para quem respeita o contrato.
 * Escrever um atalho fora dele custaria reescrever tudo isso para uma fonte só.
 *
 * `billable: false` e `price: 0.0` são literais e verdadeiros: a chamada não gasta nada com
 * terceiro. O que o cliente paga (R$ 1,00) é o nosso preço de fonte, cobrado pela camada de
 * consultas como em qualquer outra — custo de provedor e preço de venda são coisas diferentes, e
 * `billable` fala do primeiro.
 *
 * ⚠️ Falha aqui é falha NOSSA (banco fora do ar, carga mensal não rodada), não da origem. Por isso
 * `base_indisponivel` vira `retry` e não `fatal`: a fila tenta de novo e ninguém é cobrado por uma
 * janela em que a nossa própria base estava indisponível.
 */
class RfbDumpProvider implements ConsultaProvider
{
    public function __construct(private readonly ParticipacaoSocietaria $participacao) {}

    public function nome(): string
    {
        return 'rfb_dump';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = (string) ($params['documento'] ?? '');
        $nome = $params['nome'] ?? null;

        $resultado = $this->participacao->buscar($documento, is_string($nome) ? $nome : null);

        [$status, $http, $mensagem] = match ($resultado['status']) {
            'base_indisponivel' => ['retry', 503, 'A base local do dump da RFB ainda não foi carregada.'],
            'documento_invalido' => ['erro_participante', 422, 'Documento inválido: informe CPF (11) ou CNPJ (14).'],
            'nome_obrigatorio' => ['erro_participante', 422, 'A busca por CPF exige o nome completo do alvo — o CPF do sócio vem mascarado na origem.'],
            default => ['sucesso', 200, null],
        };

        return new RespostaProvider(
            $status,
            $http,
            $resultado,
            $mensagem,
            billable: false,
            price: 0.0,
        );
    }
}
