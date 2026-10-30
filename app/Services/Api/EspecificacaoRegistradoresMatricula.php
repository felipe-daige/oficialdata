<?php

namespace App\Services\Api;

/**
 * Visualização de matrícula no RI Digital do ONR — o conteúdo da matrícula: dono, ônus, penhoras,
 * área, cadeia de atos. **Sem fé pública**, e a doc diz isso em nota crítica: quem entrega
 * documento oponível a terceiro é a irmã, {@see EspecificacaoRegistradoresCertidao}.
 *
 * É a rápida das duas: o portal responde na hora (medido: 155,3 s de média no painel da
 * InfoSimples, teto de 540 s), contra ~4 h úteis da certidão.
 *
 * Contrato: `docs/provedores/infosimples/registradores-matric.md`.
 * Fonte: {@see \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte}.
 */
class EspecificacaoRegistradoresMatricula extends EspecificacaoRiDigital
{
    public function slug(): string
    {
        return 'visualizacao-matricula';
    }

    public function chaveFonte(): ?string
    {
        return 'registradores_matricula';
    }

    public function nome(): string
    {
        return 'Visualização de Matrícula';
    }

    public function resumo(): string
    {
        return 'O inteiro conteúdo de uma matrícula de imóvel, direto do registro de imóveis, em minutos.';
    }

    public function estado(): string
    {
        return self::BETA;
    }

    public function integravel(): bool
    {
        return true;
    }

    protected function artigoNome(): string
    {
        return 'a visualização';
    }

    public function descricao(): array
    {
        return [
            'Devolve o conteúdo da matrícula do imóvel no registro de imóveis: quem é o titular, os ônus '
                .'e gravames averbados, penhoras, hipotecas, área, confrontações e a cadeia de atos. É o '
                .'documento que responde "o que está registrado sobre este imóvel".',
            '🔴 É fonte de DADO, não certidão. O PDF sai do sistema do cartório, mas NÃO tem fé pública '
                .'nem validade declarada — não é oponível a terceiros e não serve para instruir processo '
                .'ou fechar negócio. Serve para due diligence, análise e decisão. Quem tem fé pública é a '
                .'Certidão de Inteiro Teor, que é outro produto, mais caro e mais lento.',
            'O endereçamento é pelo IMÓVEL, não pela pessoa: matrícula + cartório + município + UF. Se você '
                .'só tem o CPF/CNPJ do titular e não sabe onde ele tem imóvel, comece pela Pesquisa Prévia '
                .'de Bens — ela faz a busca reversa e devolve exatamente estes quatro campos.',
        ];
    }

    public function parametros(): array
    {
        return array_merge($this->parametrosDoImovel(), [
            [
                'nome' => 'imovel_finalidade',
                'tipo' => 'integer',
                'obrigatorio' => false,
                'descricao' => '🔴 Declaração AO CARTÓRIO, não parâmetro técnico. `1` = investigação para '
                    .'avaliação de crédito ou solvência · `2` = investigação jurídica sobre o imóvel e sua '
                    .'titularidade (padrão) · `3` = o solicitante É titular de direito real sobre o imóvel. '
                    .'Ver a nota "Finalidade é declaração legal".',
                'exemplo' => 2,
            ],
            [
                // 🔴 Campo DIFERENTE do `imovel_finalidade` acima — e é o que faltou no relatório de
                // 29/10/2026 (lote recusado em `pesquisa-previa-bens`): o cliente mandou
                // `imovel_finalidade` certo e levou `422` porque a spec nunca publicou `finalidade`,
                // que o cadastro de PF nova exige
                // ({@see \App\Http\Controllers\Api\V1\ExecutarConsultaController}). É campo de
                // LGPD, texto livre, e não vira campo de alvo
                // ({@see \App\Support\Api\CamposDeAlvo::PROPRIOS}).
                'nome' => 'finalidade',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Motivo da consulta, em texto livre. **Obrigatória (mínimo 10 caracteres) quando '
                    .'`cpf_cnpj` é um CPF que ainda não está no seu cadastro**: cadastrar uma pessoa física exige '
                    .'finalidade declarada, e a chamada sem ela é recusada com `422`, sem cobrança. Para CNPJ, e '
                    .'para CPF já cadastrado, é opcional. Não confundir com `imovel_finalidade`, que é a '
                    .'declaração ao cartório.',
                'exemplo' => 'Instrução de ação de usucapião do imóvel matriculado',
            ],
        ]);
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO` quando o documento foi entregue. É o estado da CONSULTA, não um veredito sobre o imóvel — a visualização não tem veredito.'],
            ['caminho' => 'identificadores.numero_pedido', 'tipo' => 'string', 'descricao' => '🔴 Protocolo do pedido no cartório (ex.: `VM030158741`). GUARDE: é por ele que se reconcilia um emolumento pago, e é o que o cartório pede no balcão.', 'nulo' => true],
            ['caminho' => 'identificadores.matricula', 'tipo' => 'string', 'descricao' => 'Matrícula efetivamente atendida. Quando o cartório devolve o número, ele tem precedência sobre o que você mandou.', 'nulo' => true],
            ['caminho' => 'documento_url', 'tipo' => 'string (URL)', 'descricao' => '🔴 A ENTREGA. Aponta para o nosso arquivo, autentica com o mesmo Bearer e NÃO expira. Use esta, nunca a de `site_receipts[]` — aquela é da origem e morre em 7 dias.', 'nulo' => true],
            ['caminho' => 'dados.conteudo', 'tipo' => 'string', 'descricao' => 'Texto da matrícula, quando o cartório devolve a camada de texto. Muitas serventias entregam só o PDF — `null` aqui não significa documento faltando.', 'nulo' => true],
            ['caminho' => 'dados.cartorio', 'tipo' => 'string', 'descricao' => 'Serventia por extenso ("1º RI de Taquaritinga/SP").', 'nulo' => true],
            ['caminho' => 'dados.municipio', 'tipo' => 'string', 'descricao' => 'Município do cartório.', 'nulo' => true],
            ['caminho' => 'dados.uf', 'tipo' => 'string(2)', 'descricao' => 'UF do cartório.', 'nulo' => true],
            ['caminho' => 'dados.total_pago', 'tipo' => 'string', 'descricao' => 'Total cobrado, formatado em reais. O mesmo valor de `header.price`.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela, já com o aviso de que a visualização não tem fé pública.'],
            ['caminho' => 'site_receipts[]', 'tipo' => 'array<string>', 'descricao' => '⚠️ URL do PDF NA ORIGEM. Expira em 7 dias — está aqui para conferência e auditoria, não para ser o seu link.'],
        ];
    }

    /**
     * O exemplo publicado endereça pelo TRIO (cartório + município + UF), que é o caminho que não
     * depende da nossa base de serventias estar carregada — então é o que sempre funciona para
     * quem está integrando. Os outros três caminhos (`imovel_cns`, CNM, cidade de serventia única)
     * estão na descrição dos parâmetros e na nota "Quatro maneiras de endereçar".
     *
     * 🔴 `cpf_cnpj` precisa ser um CNPJ com DV válido: o exemplo anterior (`12345678000190`) era
     * recusado pelo nosso próprio `Cnpj::valido()`, e quem copiava a doc levava `422`.
     */
    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '19131243000197',
            'imovel_matricula' => '21916',
            'imovel_cartorio' => 1,
            'imovel_municipio' => 'Taquaritinga',
            'imovel_uf' => 'SP',
            'imovel_finalidade' => 2,
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'code' => 202,
            'code_message' => 'Consulta aceita.',
            'header' => ['billable' => true, 'price' => 19.45, 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [[
                'protocolo' => '4711',
                'estado' => 'processando',
                'consultar_em' => '/v1/consultas/4711',
                'intervalo_consulta_segundos' => 10,
            ]],
            'site_receipts' => [],
            'errors' => [],
        ];
    }

    /** Formato real entregue no lote 976 (2026-10-16), com protocolo e identificadores fictícios. */
    public function exemploConcluido(): ?array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'mensagem' => 'Visualização de matrícula obtida junto ao registro de imóveis.',
            'identificadores' => ['matricula' => '2791', 'numero_pedido' => 'VM031300000'],
            'dados' => [
                'uf' => 'MG',
                'cartorio' => '1º RI de Aiuruoca/MG',
                'municipio' => 'Aiuruoca',
                'total_pago' => 'R$ 19,45',
            ],
            'documento_url' => 'https://api.oficialdata.com.br/v1/consultas/4711/documento',
        ];
    }

    public function notas(): array
    {
        return array_merge([
            [
                'titulo' => 'Cópia opcional sem a tarja diagonal',
                'nivel' => 'info',
                'paragrafos' => [
                    'O download padrão entrega o PDF original. Para uma cópia de leitura sem a tarja '
                        .'diagonal de consulta, use GET /v1/consultas/{protocolo}/documento?remover_tarja_consulta=1. '
                        .'É uma opção de download: não envie no POST e não faça outro pedido pago.',
                    'A marca ONR, o conteúdo e o rodapé com solicitante e data são preservados. '
                        .'A cópia continua sendo visualização, sem valor de certidão. O original permanece arquivado.',
                    'O tratamento aceita apenas as camadas conhecidas. Se o formato não puder ser tratado '
                        .'com segurança, responde HTTP 422 em JSON; o original continua disponível sem o parâmetro. '
                        .'A resposta PDF tratada tem X-Documento-Versao: copia-leitura.',
                ],
            ],
            [
                'titulo' => 'Não tem fé pública — e a diferença é jurídica, não de formato',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A visualização entrega o MESMO conteúdo da certidão de inteiro teor, e é aí que mora o '
                        .'risco: o PDF parece um documento oficial, mas não é assinado digitalmente pelo '
                        .'oficial do registro e não declara validade.',
                    'Não use para instruir processo, registrar ato, fechar financiamento ou provar '
                        .'titularidade perante terceiro. Para isso existe a Certidão de Inteiro Teor '
                        .'(`/v1/consultas/certidao-inteiro-teor`), que é o mesmo conteúdo com assinatura do '
                        .'cartório — e custa cerca de 3,3× mais, porque o emolumento é outro.',
                    'Use a visualização para o que ela é boa: due diligence, triagem, decisão interna, '
                        .'conferência antes de pedir a certidão paga.',
                ],
            ],
        ], $this->notasDoRiDigital(), [
            [
                'titulo' => 'Finalidade é declaração legal',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O campo `imovel_finalidade` é declarado AO CARTÓRIO em nome de quem pede. Não é filtro '
                        .'de busca nem preferência técnica.',
                    '🔴 O valor `3` afirma que o solicitante É titular de direito real registrado sobre o '
                        .'imóvel. Due diligence de imóvel de terceiro não é titularidade — mandar `3` ali é '
                        .'declaração falsa feita em nome do seu cliente. Por isso o padrão é `2`, e o `3` só '
                        .'vai à origem se você o enviar explicitamente.',
                ],
            ],
            [
                'titulo' => 'A resposta é 202: o pedido roda na fila',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O portal do cartório leva de dezenas de segundos a poucos minutos, e segurar a conexão '
                        .'até lá deixa pedido órfão pago quando o seu HTTP desiste. Por isso o `POST` '
                        .'responde `202` com `data[0].protocolo` na hora, e o documento chega depois.',
                    'Consulte `GET /v1/consultas/{protocolo}` para acompanhar. Ele NÃO cobra e não fala '
                        .'com a origem — lê a linha que o motor já escreveu, então pode ser consultado à '
                        .'vontade. Enquanto estiver rodando ele responde `202`; quando terminar, `200` com o '
                        .'documento (ou um `6xx` dizendo o que houve).',
                    'O `header.billable` já vem `true` no `202`: o valor foi debitado na aceitação. Não '
                        .'some o preço de novo quando o `200` chegar.',
                    'Tempos medidos em produção (16/10/2026, 2 pedidos em MG — amostra pequena, não é SLA): '
                        .'o protocolo no cartório sai em cerca de 80 s (formulário ~8 s, desafio anti-robô '
                        .'13–39 s, envio ~30 s) e o documento chega em cerca de 3 min. A liberação depende do '
                        .'cartório e pode levar mais. Reconsulte o mesmo protocolo após '
                        .'`intervalo_consulta_segundos` (10 s), inclusive em emissão; isso não faz outro pedido.',
                ],
            ],
            [
                'titulo' => 'Timeout da origem não quer dizer que nada foi protocolado',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Quando o portal não responde a tempo (`605`), a pergunta que fica é de dinheiro: o ato '
                        .'saiu ou não? Nós não chutamos — perguntamos à lista de pedidos da origem antes de '
                        .'decidir.',
                    'Achou o protocolo: o valor fica, o documento é entregue e você recebe normalmente. Não '
                        .'achou: o valor é estornado integralmente e a resposta NÃO afirma que nada foi '
                        .'protocolado — a lista da origem pode demorar a mostrar um pedido novo. A '
                        .'reconciliação segue sozinha (a cada 2 min no início, depois a cada 30 min) e, se o '
                        .'pedido aparecer, o documento é entregue no mesmo protocolo sem nova cobrança: '
                        .'o `200` sai com `header.billable: false` e `price: 0`.',
                    '🔴 Não reenvie com chave de idempotência nova depois de um timeout. É exatamente o '
                        .'caso em que um segundo ato registral seria protocolado e pago.',
                ],
            ],
        ]);
    }
}
