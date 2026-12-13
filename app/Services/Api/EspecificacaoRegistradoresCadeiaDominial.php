<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoRotaPropria;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte;

/**
 * Certidão de CADEIA DOMINIAL do registro de imóveis, via RI Digital do ONR. BETA, aberta a todos.
 *
 * Diferente das irmãs, o preço não existe antes do pedido: o cartório orça depois, e o cliente
 * aprova o valor por `POST /v1/consultas/{protocolo}/aprovar`. Nada é cobrado antes da aprovação.
 * Contrato: docs/provedores/onr/cadeia-dominial.md. Controllers: `Api\V1\CadeiaDominialController`.
 */
class EspecificacaoRegistradoresCadeiaDominial extends EspecificacaoRiDigital implements EspecificacaoRotaPropria
{
    public const SLUG = 'certidao-cadeia-dominial';

    public function slug(): string
    {
        return self::SLUG;
    }

    public function chaveFonte(): ?string
    {
        return RegistradoresCadeiaDominialFonte::CHAVE;
    }

    public function nome(): string
    {
        return 'Certidão de Cadeia Dominial';
    }

    public function resumo(): string
    {
        return 'A sequência de proprietários do imóvel, certificada pelo cartório. O valor é orçado pelo cartório e só é cobrado com a sua aprovação.';
    }

    /** BETA com o portão ligado; fechado, aparece como em construção (sem endpoint). */
    public function estado(): string
    {
        return RegistradoresCadeiaDominialFonte::habilitada() ? self::BETA : self::EM_CONSTRUCAO;
    }

    public function integravel(): bool
    {
        return RegistradoresCadeiaDominialFonte::habilitada();
    }

    protected function artigoNome(): string
    {
        return 'a certidão';
    }

    public function descricao(): array
    {
        return [
            'Pede ao registro de imóveis a certidão de cadeia dominial da matrícula: a sequência de titulares e '
                .'transmissões, com fé pública e assinatura digital do cartório.',
            'O valor do emolumento não é tabelado: o cartório analisa a matrícula e informa o valor, em geral em até '
                .'3 dias úteis. O pedido é gratuito; você vê emolumento, taxa e total e só então aprova. Sem aprovação, '
                .'nada é cobrado e o pedido vence.',
            'Depois da aprovação pagamos o cartório, e a certidão sai em até '.RegistradoresCadeiaDominialFonte::PRAZO_DIAS_UTEIS
                .' dias úteis a partir do pagamento ao cartório. Fins de semana e feriados sem expediente ficam fora da contagem.',
        ];
    }

    public function parametros(): array
    {
        return array_merge($this->parametrosDoImovel(), [[
            'nome' => 'imovel_finalidade', 'tipo' => 'integer', 'obrigatorio' => false,
            'descricao' => 'Declaração ao cartório: 1 = avaliação de crédito ou solvência; 2 = investigação jurídica sobre o imóvel (padrão); '
                .'3 = o solicitante é titular de direito real sobre o imóvel.',
            'exemplo' => 2,
        ]]);
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`AGUARDANDO_ORCAMENTO` até o cartório informar o valor; `AGUARDANDO_APROVACAO` com o orçamento; `EM_EMISSAO` depois da aprovação; `SUCESSO` com o PDF; `CANCELADO` sem cobrança.'],
            ['caminho' => 'preco_sob_orcamento', 'tipo' => 'boolean', 'descricao' => 'Sempre `true`: o preço só existe depois do orçamento do cartório.'],
            ['caminho' => 'orcamento', 'tipo' => 'object', 'descricao' => '`emolumento`, `taxa`, `total` (R$), `versao` (mande na aprovação) e `vence_em` (ISO 8601). Nulo antes do orçamento.', 'nulo' => true],
            ['caminho' => 'aprovar_em', 'tipo' => 'string', 'descricao' => 'Caminho do POST de aprovação, com `{"versao": "..."}`.', 'nulo' => true],
            ['caminho' => 'identificadores.numero_pedido', 'tipo' => 'string', 'descricao' => 'Protocolo no portal do registro de imóveis.', 'nulo' => true],
            ['caminho' => 'documento_url', 'tipo' => 'string (URL)', 'descricao' => 'O PDF entregue, no nosso arquivo. Mesmo Bearer, não expira.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela, em cada etapa.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['imovel_matricula' => '1000', 'imovel_cartorio' => 1, 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP'];
    }

    public function exemploResposta(): array
    {
        return [
            'code' => 202, 'code_message' => 'Pedido aceito. Aguardando o orçamento do cartório.',
            'header' => ['billable' => false, 'price' => 0.0, 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [['protocolo' => '4712', 'estado' => 'aguardando_orcamento', 'status_consulta' => 'AGUARDANDO_ORCAMENTO',
                'preco_sob_orcamento' => true, 'orcamento' => null, 'consultar_em' => '/v1/consultas/4712']],
            'site_receipts' => [], 'errors' => [],
        ];
    }

    /** Sem preço de tabela: o cartório orça. */
    public function precos(array $contexto = []): array
    {
        return array_fill_keys($this->jurisdicao(), null);
    }

    public function notas(): array
    {
        return array_merge([
            [
                'titulo' => 'O preço vem do cartório, e você aprova antes',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O pedido não cobra nada. Quando o cartório informa o valor, `GET /v1/consultas/{protocolo}` passa a trazer '
                        .'`orcamento` com emolumento, taxa, total, `versao` e `vence_em`.',
                    'Para seguir, `POST /v1/consultas/{protocolo}/aprovar` com `{"versao": "..."}`. O débito é único: repetir a '
                        .'aprovação não cobra de novo. Sem saldo, a resposta é `402` e nada muda. Para desistir, '
                        .'`POST /v1/consultas/{protocolo}/cancelar`, só antes da aprovação.',
                    'O orçamento vence em `vence_em`. Depois disso o cartório cancela o pedido e é preciso pedir de novo.',
                ],
            ],
            [
                'titulo' => 'Cartório que não oferece a cadeia dominial',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Nem todo cartório oferece este tipo pelo RI Digital. Nesse caso o protocolo termina em `CANCELADO`, sem cobrança.',
                ],
            ],
        ], $this->notasDoRiDigital());
    }
}
