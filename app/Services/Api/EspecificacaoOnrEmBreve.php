<?php

namespace App\Services\Api;

use App\Support\Onr\TabelaPublicaOnr;

/**
 * Base dos produtos do RI Digital do ONR que ainda NÃO têm integração: o card e a documentação
 * existem, o endpoint não.
 *
 * 🔴 `estado()` e `integravel()` ficam nos padrões da {@see EspecificacaoApiBase} (em construção,
 * fechado): a rota genérica responde 404 e o preço sai "a definir". Quem abrir um destes produtos
 * troca a base pela {@see EspecificacaoRiDigital} e sobrescreve os dois, como fez a cadeia dominial.
 *
 * O que a doc publica de número vem da tabela PÚBLICA do ONR ({@see TabelaPublicaOnr}), medida sem
 * login e sem custo. É emolumento do cartório, não preço nosso: a nossa taxa é decisão comercial e
 * só existe quando o produto abrir.
 *
 * Levantamento: `docs/provedores/onr/produtos-novos.md`.
 */
abstract class EspecificacaoOnrEmBreve extends EspecificacaoRiDigital
{
    /** Chave do serviço em {@see TabelaPublicaOnr}. Fora dela, a doc não publica número. */
    abstract protected function servicoTabela(): string;

    /**
     * Campos previstos da resposta. Iguais em todos enquanto o contrato não for medido: a forma
     * definitiva sai do primeiro documento real, como em todas as irmãs.
     */
    public function camposResposta(): array
    {
        return [
            ['caminho' => 'protocolo', 'tipo' => 'string', 'descricao' => 'Identificador do pedido na sua conta.'],
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`PROCESSANDO` enquanto o cartório trabalha; `SUCESSO` com o resultado; `CANCELADO` sem cobrança.'],
            ['caminho' => 'identificadores.numero_pedido', 'tipo' => 'string', 'descricao' => 'Protocolo no portal do registro de imóveis.', 'nulo' => true],
            ['caminho' => 'documento_url', 'tipo' => 'string (URL)', 'descricao' => 'O documento entregue, no nosso arquivo. Mesmo Bearer, não expira.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela, em cada etapa.'],
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'code' => 202,
            'code_message' => 'Consulta aceita.',
            'header' => ['billable' => true, 'price' => null, 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [[
                'protocolo' => '4712',
                'estado' => 'processando',
                'consultar_em' => '/v1/consultas/4712',
                'intervalo_consulta_segundos' => 10,
            ]],
            'site_receipts' => [],
            'errors' => [],
        ];
    }

    public function notas(): array
    {
        return array_values(array_filter([
            [
                'titulo' => 'Em breve: o endpoint ainda não está no ar',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Esta página descreve o contrato previsto. Chamadas a este caminho respondem `404` até a '
                        .'abertura, e nada é cobrado. Parâmetros e campos podem mudar até lá.',
                ],
            ],
            $this->notaTabelaPublica(),
            ...$this->notasProprias(),
        ]));
    }

    /**
     * Notas específicas do produto, depois das duas comuns.
     *
     * @return list<array{titulo: string, nivel: string, paragrafos: list<string>}>
     */
    protected function notasProprias(): array
    {
        return [];
    }

    /**
     * Emolumento e prazo publicados pelo ONR, por estado. Null quando o levantamento não trouxe o
     * serviço: melhor não publicar nada do que publicar zero.
     *
     * @return array{titulo: string, nivel: string, paragrafos: list<string>}|null
     */
    private function notaTabelaPublica(): ?array
    {
        $frases = TabelaPublicaOnr::frases($this->servicoTabela());
        if ($frases === null) {
            return null;
        }

        return [
            'titulo' => 'Emolumento e prazo publicados pelo cartório',
            'nivel' => 'info',
            'paragrafos' => [
                'Valores da tabela pública do registro de imóveis, um cartório por estado, medidos em '
                    .TabelaPublicaOnr::MEDIDO_EM.'. São emolumento do cartório, sem a nossa taxa, e podem variar '
                    .'por cartório dentro do mesmo estado.',
                ...$frases,
            ],
        ];
    }
}
