<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoRotaPropria;
use App\Services\Consultas\Cartorio\PesquisaNacional;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\RegistroImoveisApresentacao;

/**
 * Pesquisa Prévia NACIONAL pela API pública (05/12/2026): o mesmo CPF ou CNPJ em vários estados num pedido só.
 *
 * Três rotas próprias ({@see \App\Http\Controllers\Api\V1\PesquisaNacionalApiController}): o orçamento responde na hora
 * (o valor de cada estado é tabela, não cotação), o pedido leva a `versao` do orçamento e debita uma vez pela mesma
 * regra da tela ({@see PesquisaNacional::confirmar()}, com o canal API), e o acompanhamento do pedido aponta o
 * protocolo de cada estado, um lote da Pesquisa Prévia de Bens lido pelo GET comum. Abre com a tela.
 * Contrato e decisões: docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md.
 */
class EspecificacaoPesquisaPreviaNacional extends EspecificacaoRiDigital implements EspecificacaoRotaPropria
{
    public function slug(): string
    {
        return 'pesquisa-previa-nacional';
    }

    public function chaveFonte(): ?string
    {
        return PesquisaNacional::TIPO;
    }

    public function nome(): string
    {
        return 'Pesquisa Prévia Nacional';
    }

    public function resumo(): string
    {
        return 'Em quais matrículas do Brasil o CPF ou CNPJ aparece, vários estados num pedido só.';
    }

    protected function artigoNome(): string
    {
        return 'a pesquisa';
    }

    /** A tela e a API abrem juntas: portão ligado e aberto a todos. */
    public function integravel(): bool
    {
        return (bool) config('consultas.registradores.previa_nacional.habilitado', false)
            && ! config('consultas.registradores.previa_nacional.somente_admin', true);
    }

    public function estado(): string
    {
        return $this->integravel() ? self::BETA : self::EM_CONSTRUCAO;
    }

    /** O total depende dos estados escolhidos: a tabela por estado está nas notas e no orçamento. */
    public function precos(array $contexto = []): array
    {
        return array_fill_keys($this->jurisdicao(), null);
    }

    public function descricao(): array
    {
        return [
            'A Pesquisa Prévia de Bens varre um estado por pedido. Esta faz a mesma busca nos estados que você escolher, ou em '
                .'todos os que têm valor de cartório conhecido, e devolve as matrículas encontradas estado por estado.',
            RegistroImoveisApresentacao::PRAZO_PREVIA.' Cada estado pode concluir em um momento diferente.',
            'Três passos: `POST /v1/orcamento/pesquisa-previa-nacional` mostra a taxa, o valor de cada estado e o total, sem cobrar; '
                .'`POST /v1/consultas/pesquisa-previa-nacional` com a `versao` do orçamento faz o pedido e debita uma vez; '
                .'`GET /v1/consultas/pesquisa-previa-nacional/{pedido}` mostra o andamento e o protocolo de cada estado.',
            'O resultado de cada estado sai no formato da Pesquisa Prévia de Bens, em `GET /v1/consultas/{protocolo}`. Como na '
                .'prévia, é indício: diz que o documento consta na matrícula, não a que título.',
        ];
    }

    public function parametros(): array
    {
        return [
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'CPF ou CNPJ da pessoa ou empresa pesquisada. Aceita com ou sem pontuação.', 'exemplo' => '19131243000197'],
            ['nome' => 'nome', 'tipo' => 'string', 'obrigatorio' => false, 'obrigatorio_pf' => true,
                'descricao' => 'Nome do pesquisado. **Obrigatório quando `cpf_cnpj` é um CPF** (o cartório não aceita o pedido sem ele): '
                    .'sem nome, `422` sem cobrança. Para CNPJ é opcional.', 'exemplo' => 'EMPRESA EXEMPLO LTDA'],
            ['nome' => 'ufs', 'tipo' => 'array<string>', 'obrigatorio' => false,
                'descricao' => 'Estados a pesquisar, em sigla. Sem ele, todos os que têm valor de cartório conhecido (os do orçamento). '
                    .'Estado sem valor conhecido não é vendido.', 'exemplo' => ['SP', 'RJ']],
            ['nome' => 'versao', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'Só no pedido: a `versao` devolvida pelo orçamento. Se os valores mudaram, o pedido é recusado com `409` sem '
                    .'cobrança; peça outro orçamento.', 'exemplo' => '3f1c0d9e8b7a6c5d4e3f2a1b0c9d8e7f6a5b4c3d'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197', 'ufs' => ['SP', 'RJ'], 'versao' => '3f1c0d9e8b7a6c5d4e3f2a1b0c9d8e7f6a5b4c3d'];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'taxa', 'tipo' => 'number', 'descricao' => 'No orçamento: a nossa taxa, uma vez por pedido (R$).'],
            ['caminho' => 'estados', 'tipo' => 'array', 'descricao' => 'Um item por estado: `uf`, `nome` e `valor` (R$) no orçamento; no pedido e no '
                .'acompanhamento, também `situacao` (`em_andamento`, `pronta`, `devolvida`), `protocolo` e `consultar_em`.'],
            ['caminho' => 'total', 'tipo' => 'number', 'descricao' => 'Taxa mais a soma dos estados (R$). É o que o pedido debita.'],
            ['caminho' => 'versao', 'tipo' => 'string', 'descricao' => 'No orçamento: mande no pedido.'],
            ['caminho' => 'pedido', 'tipo' => 'integer', 'descricao' => 'No pedido: o número, lido em `GET /v1/consultas/pesquisa-previa-nacional/{pedido}`.'],
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`processando` até todos os estados terminarem; depois `concluida`.'],
            ['caminho' => 'devolvido', 'tipo' => 'number', 'descricao' => 'Valor já devolvido ao saldo (estado não pesquisado; a taxa só se nenhum foi).'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela.'],
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'code' => 202, 'code_message' => 'Pedido aceito.',
            'header' => ['billable' => true, 'price' => 89.70, 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [['pedido' => 4712, 'status' => 'processando', 'total' => 89.70,
                'estados' => [['uf' => 'SP', 'nome' => 'São Paulo', 'valor' => 7.62, 'situacao' => 'em_andamento', 'protocolo' => '9001',
                    'consultar_em' => '/v1/consultas/9001']],
                'consultar_em' => '/v1/consultas/pesquisa-previa-nacional/4712',
                'mensagem' => 'Pedido aceito. Cada estado é pesquisado à parte; o valor de quem não puder ser pesquisado volta ao saldo.']],
            'site_receipts' => [], 'errors' => [],
        ];
    }

    public function notas(): array
    {
        $precos = PesquisaNacional::precosDe(0, MargemOnrResolver::CANAL_API);
        $tabela = implode(' · ', array_map(fn ($uf, $v) => $uf.' R$ '.number_format($v, 2, ',', '.'), array_keys($precos['ufs']), $precos['ufs']));

        return [
            [
                'titulo' => 'O preço sai do orçamento, e você confirma com a versão',
                'nivel' => 'critico',
                'paragrafos' => array_values(array_filter([
                    'A taxa entra uma vez por pedido, e cada estado leva o valor do próprio cartório. O orçamento não cobra; o pedido '
                        .'com a `versao` debita o total de uma vez. Sem saldo, a resposta é `402` e nada muda.',
                    $precos['ufs'] === [] ? null : 'Valor por estado, sem a taxa, para quem não tem plano: '.$tabela.'. Taxa do pedido: R$ '
                        .number_format($precos['taxa'], 2, ',', '.').'. O plano da conta pode reduzir a taxa; o orçamento mostra a sua.',
                    'Estado que não puder ser pesquisado tem o valor devolvido ao saldo; a taxa volta só se nenhum estado foi pesquisado.',
                ])),
            ],
            [
                'titulo' => 'Quando consultar novamente',
                'nivel' => 'info',
                'paragrafos' => [
                    'Consulte `GET /v1/consultas/pesquisa-previa-nacional/{pedido}` a cada 30 segundos. Ele responde `202` enquanto algum '
                        .'estado está em andamento e `200` quando todos terminaram. Cada estado pronto já pode ser lido no `consultar_em` dele. '
                        .'Nenhum GET cobra. Os estados desta pesquisa não disparam o webhook de conclusão: acompanhe pelo GET.',
                ],
            ],
        ];
    }
}
