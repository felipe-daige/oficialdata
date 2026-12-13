<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoRotaPropria;
use App\Services\Consultas\Cartorio\PesquisaQualificada;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\Onr\TabelaPublicaOnr;

/**
 * Pesquisa Qualificada do RI Digital pela API pública (08/12/2026): CONFIRMA, nos cartórios escolhidos de uma cidade, se o
 * CPF/CNPJ tem direito ativo sobre imóvel e quais ônus pesam sobre ele. É o passo seguinte da Pesquisa Prévia, que só DESCOBRE.
 *
 * Rotas próprias ({@see \App\Http\Controllers\Api\V1\PesquisaQualificadaApiController}): o orçamento abre a cotação no robô
 * (R$ 0, soma dos cartórios), o pedido leva a `versao` e debita uma vez pela regra da tela ({@see PesquisaQualificada::confirmar()},
 * canal API), e um GET acompanha a situação que o robô lê na listagem do ONR. Ler a resposta de cada cartório segue com a equipe
 * até o primeiro pedido real mostrar a tela de "Visualizar Resposta". Desenho: docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md.
 */
class EspecificacaoPesquisaQualificada extends EspecificacaoRiDigital implements EspecificacaoRotaPropria
{
    public function slug(): string
    {
        return 'pesquisa-qualificada';
    }

    public function chaveFonte(): ?string
    {
        return PesquisaQualificada::TIPO;
    }

    public function nome(): string
    {
        return 'Pesquisa Qualificada';
    }

    public function resumo(): string
    {
        return 'Confirma, nos cartórios escolhidos, os imóveis em que o CPF/CNPJ tem direito ativo e os ônus de cada um.';
    }

    protected function artigoNome(): string
    {
        return 'a pesquisa';
    }

    /** A tela e a API abrem juntas: portão ligado e aberto a todos. */
    public function integravel(): bool
    {
        return (bool) config('consultas.registradores.qualificada.habilitado', false)
            && ! config('consultas.registradores.qualificada.somente_admin', true);
    }

    public function estado(): string
    {
        return $this->integravel() ? self::BETA : self::EM_CONSTRUCAO;
    }

    /** O emolumento é a soma dos cartórios escolhidos, cotada a cada pedido: o valor sai do orçamento. */
    public function precos(array $contexto = []): array
    {
        return array_fill_keys($this->jurisdicao(), null);
    }

    public function descricao(): array
    {
        return [
            'Pergunta aos cartórios de registro de imóveis escolhidos de uma cidade se a pessoa tem direito ativo sobre algum imóvel '
                .'(propriedade, usufruto, garantia) e quais ônus existem sobre ele. Complementa a Pesquisa Prévia de Bens: a prévia diz em '
                .'que matrículas o documento aparece, sem dizer a que título; a qualificada confirma. É serviço de conferência, não certidão.',
            'Três passos: `POST /v1/orcamento/pesquisa-qualificada` abre a cotação dos cartórios, sem cobrar; `POST /v1/consultas/pesquisa-qualificada` '
                .'com `pedido` e `versao` confirma e debita uma vez; `GET /v1/consultas/pesquisa-qualificada/{pedido}` mostra o preço, o protocolo '
                .'e a situação das respostas.',
            'Sem ocorrência, o resultado é automático na origem. Quando há ocorrência, cada cartório tem até '.PesquisaQualificada::PRAZO_DIAS_UTEIS
                .' dias úteis para responder. Fins de semana e feriados sem expediente ficam fora da contagem. '
                .'Nossa equipe envia o resultado quando todos os cartórios responderem.',
        ];
    }

    public function parametros(): array
    {
        return [
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'CPF ou CNPJ da pessoa pesquisada. Aceita com ou sem máscara.',
                'exemplo' => '19131243000197'],
            ['nome' => 'imovel_uf', 'tipo' => 'string(2)', 'obrigatorio' => true, 'descricao' => 'UF dos cartórios.', 'exemplo' => 'SP'],
            ['nome' => 'imovel_municipio', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'Município DOS CARTÓRIOS, com ou sem acento. A grafia está em `GET /v1/cartorios`.', 'exemplo' => 'São Paulo'],
            ['nome' => 'cartorios', 'tipo' => 'array<integer>', 'obrigatorio' => true,
                'descricao' => 'Os NÚMEROS dos registros de imóveis da cidade a consultar (`1` para o 1º RI), até 30. Cada cartório é um emolumento.',
                'exemplo' => [1, 2]],
            ['nome' => 'pedido', 'tipo' => 'integer', 'obrigatorio' => false, 'descricao' => 'Só no pedido: o número devolvido pelo orçamento.', 'exemplo' => 4712],
            ['nome' => 'versao', 'tipo' => 'string', 'obrigatorio' => false,
                'descricao' => 'Só no pedido: a `versao` da cotação. Preço mudado ou vencido ('.PesquisaQualificada::validadeMinutos()
                    .' minutos) responde `409` sem cobrança.',
                'exemplo' => '6f1c2b0e-8a7d-4c3b-9e2f-1a0b9c8d7e6f'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197', 'imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'cartorios' => [1, 2]];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'pedido', 'tipo' => 'integer', 'descricao' => 'O número do pedido, lido em `GET /v1/consultas/pesquisa-qualificada/{pedido}`.'],
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`cotando`, `cotada`, `vencida`, `falhou`, `enviando`, `aguardando` ou `respondida`.'],
            ['caminho' => 'orcamento', 'tipo' => 'object', 'descricao' => 'Com `status` `cotada`: `emolumento`, `taxa` e `total` (R$), `cartorios` '
                .'(`numero`, `nome`, `valor`), `versao` e `vence_em`.', 'nulo' => true],
            ['caminho' => 'protocolo_onr', 'tipo' => 'string', 'descricao' => 'Protocolo da pesquisa no ONR.', 'nulo' => true],
            ['caminho' => 'situacao', 'tipo' => 'string', 'descricao' => 'Depois do pedido: `processando`, `com_respostas` (parte dos cartórios '
                .'respondeu), `disponivel` (todos responderam), `sem_ocorrencias` (nenhum cartório encontrou nada) ou `andamento`.', 'nulo' => true],
            ['caminho' => 'status_onr', 'tipo' => 'string', 'descricao' => 'A situação como o ONR a escreve.', 'nulo' => true],
            ['caminho' => 'total', 'tipo' => 'number', 'descricao' => 'O que o pedido debitou (R$).', 'nulo' => true],
            ['caminho' => 'devolvido', 'tipo' => 'boolean', 'descricao' => 'Com `status` `falhou` depois do pedido: o valor voltou ao saldo.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela.'],
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'code' => 202, 'code_message' => 'Em andamento.',
            'header' => ['billable' => false, 'price' => 0.0, 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [['pedido' => 4712, 'consultar_em' => '/v1/consultas/pesquisa-qualificada/4712', 'status' => 'aguardando',
                'total' => 45.14, 'protocolo_onr' => '123456', 'situacao' => 'com_respostas', 'status_onr' => 'Com respostas',
                'mensagem' => 'Parte dos cartórios já respondeu; os outros têm até 5 dias úteis.']],
            'site_receipts' => [], 'errors' => [],
        ];
    }

    public function notas(): array
    {
        $exemplo = PrecoOnr::detalhar(PesquisaQualificada::TAXA_DE, 100.0, 0.0, ['user_id' => 0, 'canal' => MargemOnrResolver::CANAL_API]);
        $taxa = round((float) $exemplo['total'] - (float) $exemplo['emolumento'], 2);
        $tabela = TabelaPublicaOnr::frases('pesquisa_qualificada');

        return array_values(array_filter([
            [
                'titulo' => 'O preço é a soma dos cartórios, e você confirma com a versão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O pedido paga o emolumento de cada cartório escolhido, cotado na hora, mais a nossa taxa de R$ '
                        .number_format($taxa, 2, ',', '.').' por pedido para quem não tem plano (a cotação mostra a sua). O orçamento não cobra; '
                        .'repetir o mesmo pedido não debita de novo; sem saldo, `402` e nada muda. Se o envio não acontecer, o valor volta ao saldo.',
                ],
            ],
            [
                'titulo' => 'Quando consultar novamente',
                'nivel' => 'info',
                'paragrafos' => [
                    'Consulte o GET do pedido a cada 10 segundos em `cotando` e a cada 30 em `enviando`. Depois do protocolo, conferimos o ONR '
                        .'a cada '.PesquisaQualificada::ACOMPANHAR_A_CADA_HORAS.' horas: uma ou duas consultas por dia bastam. Ele responde `202` '
                        .'enquanto os cartórios trabalham e `200` em `respondida`. Nenhum GET cobra. Este produto não dispara o webhook de conclusão.',
                    'Em `respondida` com `sem_ocorrencias`, nenhum cartório encontrou imóvel ou ônus: essa é a resposta. Com `disponivel`, a nossa '
                        .'equipe confere as respostas de cada cartório e envia o resultado.',
                ],
            ],
            $tabela === null ? null : [
                'titulo' => 'Emolumento publicado pelo cartório',
                'nivel' => 'info',
                'paragrafos' => [
                    'Valores da tabela pública do registro de imóveis, por cartório, um cartório por estado, medidos em '
                        .TabelaPublicaOnr::MEDIDO_EM.'. Sem a nossa taxa; podem variar entre cartórios do mesmo estado.',
                    ...$tabela,
                ],
            ],
        ]));
    }
}
