<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoRotaPropria;
use App\Services\Consultas\Cartorio\EProtocolo;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\RegistroImoveisApresentacao;

/**
 * e-Protocolo do RI Digital pela API pública (07/12/2026): apresenta um título (escritura, contrato, ordem judicial) ao
 * cartório para registro ou exame e cálculo, e acompanha a situação depois do protocolo.
 *
 * Rotas próprias ({@see \App\Http\Controllers\Api\V1\EProtocoloApiController}): o título sobe antes em `POST /v1/anexos`,
 * o orçamento abre a cotação no robô (R$ 0, a prenotação), o pedido leva a `versao` e debita uma vez pela regra da tela
 * ({@see EProtocolo::confirmar()}, canal API), e um GET acompanha a situação que o robô lê na listagem do ONR. Responder
 * exigência e pagar as custas do registro seguem fora da API. Abre com a tela. Medição: docs/provedores/onr/produtos-novos.md.
 */
class EspecificacaoProtocoloEletronico extends EspecificacaoRiDigital implements EspecificacaoRotaPropria
{
    public function slug(): string
    {
        return 'protocolo-eletronico';
    }

    public function chaveFonte(): ?string
    {
        return EProtocolo::TIPO;
    }

    public function nome(): string
    {
        return 'Protocolo Eletrônico de Títulos';
    }

    public function resumo(): string
    {
        return 'Apresenta a escritura ou o contrato ao cartório de imóveis e acompanha a situação depois do protocolo.';
    }

    protected function artigoNome(): string
    {
        return 'o protocolo';
    }

    /** A tela e a API abrem juntas: portão ligado e aberto a todos. */
    public function integravel(): bool
    {
        return (bool) config('consultas.registradores.eprotocolo.habilitado', false)
            && ! config('consultas.registradores.eprotocolo.somente_admin', true);
    }

    public function estado(): string
    {
        return $this->integravel() ? self::BETA : self::EM_CONSTRUCAO;
    }

    /** Os estados da versão do e-Protocolo que o robô usa, medidos em 04/12/2026. */
    protected function jurisdicao(): array
    {
        return EProtocolo::UFS;
    }

    /** A prenotação é cotada no cartório a cada pedido: o valor sai do orçamento. */
    public function precos(array $contexto = []): array
    {
        return array_fill_keys($this->jurisdicao(), null);
    }

    public function descricao(): array
    {
        return [
            'Apresenta ao registro de imóveis um título (escritura pública, instrumento particular, ordem judicial e outros) sem ir ao '
                .'balcão. O pedido paga a prenotação; o cartório analisa e pode pedir exigências ou o pagamento das custas do registro.',
            'Quatro passos: `POST /v1/anexos` sobe o título em PDF e devolve o código `anexo`; `POST /v1/orcamento/protocolo-eletronico` '
                .'abre a cotação da prenotação, sem cobrar; `POST /v1/consultas/protocolo-eletronico` com `pedido` e `versao` confirma e debita uma '
                .'vez; `GET /v1/consultas/protocolo-eletronico/{pedido}` mostra o preço, o protocolo e a situação no cartório.',
            RegistroImoveisApresentacao::PRAZO_PROTOCOLO.' Acompanhe a situação pelo GET do pedido após o envio eletrônico.',
            'Responder a uma exigência e pagar as custas do registro não passam pela API: a situação avisa quando isso acontece e a nossa '
                .'equipe fala com você. Atende os cartórios destes estados: '.implode(', ', EProtocolo::UFS).'.',
        ];
    }

    public function parametros(): array
    {
        $tipos = implode(', ', array_map(fn ($k, $v) => "`{$k}` {$v}", array_keys(EProtocolo::TIPOS_DOC), EProtocolo::TIPOS_DOC));
        $parte = 'Lista de `{documento, nome}` (CPF ou CNPJ válido e nome, até 20).';

        return [
            ['nome' => 'imovel_uf', 'tipo' => 'string(2)', 'obrigatorio' => true, 'descricao' => 'UF do cartório. Só os estados listados acima.', 'exemplo' => 'SC'],
            ['nome' => 'imovel_municipio', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'Município DO CARTÓRIO, com ou sem acento. A grafia está em `GET /v1/cartorios`.', 'exemplo' => 'Florianópolis'],
            ['nome' => 'imovel_cartorio', 'tipo' => 'integer', 'obrigatorio' => true, 'descricao' => 'O NÚMERO do registro de imóveis: `1` para o 1º RI.', 'exemplo' => 1],
            ['nome' => 'servico', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => '`1` registro ou averbação; `2` exame e cálculo.', 'exemplo' => '1'],
            ['nome' => 'tipo_documento', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'Tipo do título: '.$tipos.'.', 'exemplo' => '1'],
            ['nome' => 'data_titulo', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'Data do título, `dd/mm/aaaa`, não futura.', 'exemplo' => '01/12/2026'],
            ['nome' => 'livro', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'Livro do título, até 20 caracteres.', 'exemplo' => '120'],
            ['nome' => 'folhas', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'Folhas do título, até 20 caracteres.', 'exemplo' => '45'],
            ['nome' => 'titulo', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'Código `anexo` do título em PDF, devolvido por `POST /v1/anexos`.',
                'exemplo' => '0b6f2c1e-6a4d-4c1b-9d7e-2f3a4b5c6d7e'],
            ['nome' => 'outorgantes', 'tipo' => 'array', 'obrigatorio' => false, 'descricao' => 'Quem transmite (vendedor). '.$parte.' Obrigatório na escritura pública.',
                'exemplo' => [['documento' => '52998224725', 'nome' => 'FULANO DE TAL']]],
            ['nome' => 'outorgados', 'tipo' => 'array', 'obrigatorio' => false, 'descricao' => 'Quem recebe (comprador). '.$parte.' Obrigatório na escritura pública.',
                'exemplo' => [['documento' => '19131243000197', 'nome' => 'EMPRESA COMPRADORA LTDA']]],
            ['nome' => 'tabeliao', 'tipo' => 'object', 'obrigatorio' => false,
                'descricao' => 'Só na escritura pública: `data_lavratura` (`dd/mm/aaaa`), `uf`, `nome`, e opcionais `cidade`, `comarca`, `cns`, `livro`, `folha`.',
                'exemplo' => ['data_lavratura' => '28/11/2026', 'uf' => 'SC', 'nome' => '1º Tabelionato', 'cidade' => 'Florianópolis']],
            ['nome' => 'pedido', 'tipo' => 'integer', 'obrigatorio' => false, 'descricao' => 'Só no pedido: o número devolvido pelo orçamento.', 'exemplo' => 4712],
            ['nome' => 'versao', 'tipo' => 'string', 'obrigatorio' => false,
                'descricao' => 'Só no pedido: a `versao` da cotação. Preço mudado ou vencido (60 minutos) responde `409` sem cobrança.',
                'exemplo' => '6f1c2b0e-8a7d-4c3b-9e2f-1a0b9c8d7e6f'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['imovel_uf' => 'SC', 'imovel_municipio' => 'Florianópolis', 'imovel_cartorio' => 1, 'servico' => '1', 'tipo_documento' => '2',
            'data_titulo' => '01/12/2026', 'titulo' => '0b6f2c1e-6a4d-4c1b-9d7e-2f3a4b5c6d7e'];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'pedido', 'tipo' => 'integer', 'descricao' => 'O número do pedido, lido em `GET /v1/consultas/protocolo-eletronico/{pedido}`.'],
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`cotando`, `cotada`, `vencida`, `falhou`, `enviando`, `protocolado`, `registrado` ou `cancelado`.'],
            ['caminho' => 'orcamento', 'tipo' => 'object', 'descricao' => 'Com `status` `cotada`: `prenotacao`, `taxa` e `total` (R$), `versao` e `vence_em`.', 'nulo' => true],
            ['caminho' => 'protocolo_onr', 'tipo' => 'string', 'descricao' => 'Protocolo do título no registro de imóveis.', 'nulo' => true],
            ['caminho' => 'situacao', 'tipo' => 'string', 'descricao' => 'Com `status` `protocolado`: `andamento`, `exigencia` (o cartório pediu correção), '
                .'`pagamento` (custas do registro a pagar) ou `devolvido`.', 'nulo' => true],
            ['caminho' => 'status_cartorio', 'tipo' => 'string', 'descricao' => 'A situação como o registro de imóveis a escreve.', 'nulo' => true],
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
            'data' => [['pedido' => 4712, 'consultar_em' => '/v1/consultas/protocolo-eletronico/4712', 'status' => 'protocolado',
                'total' => 104.30, 'protocolo_onr' => 'EP12345678', 'situacao' => 'exigencia', 'status_cartorio' => 'Nota de Exigência',
                'mensagem' => 'O cartório emitiu nota de exigência: é preciso corrigir ou completar o título. A nossa equipe fala com você.']],
            'site_receipts' => [], 'errors' => [],
        ];
    }

    public function notas(): array
    {
        $exemplo = PrecoOnr::detalhar(EProtocolo::TAXA_DE, 100.0, 0.0, ['user_id' => 0, 'canal' => MargemOnrResolver::CANAL_API]);
        $taxa = round((float) $exemplo['total'] - (float) $exemplo['emolumento'], 2);

        return [
            [
                'titulo' => 'O preço é o da prenotação, e você confirma com a versão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O pedido paga a prenotação que o cartório cobra para receber o título, cotada na hora, mais a nossa taxa de R$ '
                        .number_format($taxa, 2, ',', '.').' para quem não tem plano (a cotação mostra a sua). As custas do registro em si o '
                        .'cartório calcula depois e não são cobradas aqui. O orçamento não cobra; repetir o mesmo pedido não debita de novo; '
                        .'sem saldo, `402` e nada muda. Se o envio não acontecer, o valor volta ao saldo.',
                ],
            ],
            [
                'titulo' => 'Quando consultar novamente',
                'nivel' => 'info',
                'paragrafos' => [
                    'Consulte o GET do pedido a cada 10 segundos em `cotando` e a cada 30 em `enviando`. Depois do protocolo, conferimos o '
                        .'cartório a cada 3 horas: uma ou duas consultas por dia bastam. Ele responde `202` enquanto o título está no cartório '
                        .'e `200` em `registrado` ou `cancelado`. Nenhum GET cobra. Este produto não dispara o webhook de conclusão.',
                ],
            ],
        ];
    }
}
