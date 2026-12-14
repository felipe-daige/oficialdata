<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoRotaPropria;
use App\Services\Consultas\Cartorio\MonitorRegistral;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;

/**
 * Monitor Registral do RI Digital pela API pública (06/12/2026): o cartório vigia UMA matrícula por 30 dias ou até o
 * primeiro registro ou averbação nela.
 *
 * Três rotas próprias ({@see \App\Http\Controllers\Api\V1\MonitorRegistralApiController}): o orçamento abre a cotação no
 * robô (R$ 0), o pedido leva a `versao` da cotação e debita uma vez pela mesma regra da tela
 * ({@see MonitorRegistral::confirmar()}, com o canal API), e um GET só acompanha o pedido do começo ao fim. Abre com a
 * tela. Contrato da origem e medição: docs/provedores/onr/produtos-novos.md.
 */
class EspecificacaoMonitorRegistral extends EspecificacaoRiDigital implements EspecificacaoRotaPropria
{
    public function slug(): string
    {
        return 'monitor-registral';
    }

    public function chaveFonte(): ?string
    {
        return MonitorRegistral::TIPO;
    }

    public function nome(): string
    {
        return 'Monitor Registral';
    }

    public function resumo(): string
    {
        return 'O cartório vigia a matrícula por 30 dias e o monitoramento encerra no primeiro registro ou averbação.';
    }

    protected function artigoNome(): string
    {
        return 'o monitoramento';
    }

    /** A tela e a API abrem juntas: portão ligado e aberto a todos. */
    public function integravel(): bool
    {
        return (bool) config('consultas.registradores.monitor.habilitado', false)
            && ! config('consultas.registradores.monitor.somente_admin', true);
    }

    public function estado(): string
    {
        return $this->integravel() ? self::BETA : self::EM_CONSTRUCAO;
    }

    /** Os estados em que o formulário do ONR atende direto, medidos em 03/12/2026. */
    protected function jurisdicao(): array
    {
        return MonitorRegistral::UFS;
    }

    /** O emolumento é cotado no cartório a cada pedido: o valor sai do orçamento. */
    public function precos(array $contexto = []): array
    {
        return array_fill_keys($this->jurisdicao(), null);
    }

    public function descricao(): array
    {
        return [
            'O cartório acompanha a matrícula por 30 dias corridos, incluindo fins de semana e feriados. Se entrar um registro ou uma averbação (penhora, hipoteca, venda), '
                .'o monitoramento encerra e avisa que houve mudança. Serve para proteger uma negociação entre a proposta e a escritura.',
            'Três passos: `POST /v1/orcamento/monitor-registral` abre a cotação no cartório, sem cobrar; '
                .'`POST /v1/consultas/monitor-registral` com o `pedido` e a `versao` da cotação confirma e debita uma vez; '
                .'`GET /v1/consultas/monitor-registral/{pedido}` mostra o preço, o envio e o monitoramento até o fim.',
            'Atende os cartórios destes estados: '.implode(', ', MonitorRegistral::UFS).'. O pedido sai em nome da sua empresa.',
        ];
    }

    public function parametros(): array
    {
        return [
            ['nome' => 'imovel_uf', 'tipo' => 'string(2)', 'obrigatorio' => true,
                'descricao' => 'UF do cartório. Só os estados listados acima; fora deles, `422` sem cobrança.', 'exemplo' => 'SC'],
            ['nome' => 'imovel_municipio', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'Município DO CARTÓRIO, não do imóvel. Com ou sem acento. A grafia de cada serventia está em `GET /v1/cartorios`.',
                'exemplo' => 'Florianópolis'],
            ['nome' => 'imovel_cartorio', 'tipo' => 'integer', 'obrigatorio' => true,
                'descricao' => 'O NÚMERO do registro de imóveis: `1` para o 1º RI.', 'exemplo' => 1],
            ['nome' => 'imovel_matricula', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'Número da matrícula, só dígitos (pontos são ignorados).', 'exemplo' => '1000'],
            ['nome' => 'pedido', 'tipo' => 'integer', 'obrigatorio' => false,
                'descricao' => 'Só no pedido: o número devolvido pelo orçamento.', 'exemplo' => 4712],
            ['nome' => 'versao', 'tipo' => 'string', 'obrigatorio' => false,
                'descricao' => 'Só no pedido: a `versao` da cotação. Preço mudado ou vencido (60 minutos) responde `409` sem cobrança; '
                    .'peça outro orçamento.', 'exemplo' => '6f1c2b0e-8a7d-4c3b-9e2f-1a0b9c8d7e6f'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['imovel_uf' => 'SC', 'imovel_municipio' => 'Florianópolis', 'imovel_cartorio' => 1, 'imovel_matricula' => '1000'];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'pedido', 'tipo' => 'integer', 'descricao' => 'O número do pedido, lido em `GET /v1/consultas/monitor-registral/{pedido}`.'],
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`cotando`, `cotada`, `vencida`, `falhou`, `enviando`, `monitorando` ou `encerrado`.'],
            ['caminho' => 'orcamento', 'tipo' => 'object', 'descricao' => 'Com `status` `cotada`: `emolumento`, `taxa` e `total` (R$), `inicio` e '
                .'`termino` do período, `versao` e `vence_em`.', 'nulo' => true],
            ['caminho' => 'protocolo_onr', 'tipo' => 'string', 'descricao' => 'Protocolo do monitoramento no registro de imóveis.', 'nulo' => true],
            ['caminho' => 'inicio', 'tipo' => 'string (data)', 'descricao' => 'Início do monitoramento, `AAAA-MM-DD`.', 'nulo' => true],
            ['caminho' => 'termino', 'tipo' => 'string (data)', 'descricao' => 'Fim previsto, `AAAA-MM-DD`.', 'nulo' => true],
            ['caminho' => 'motivo', 'tipo' => 'string', 'descricao' => 'Com `status` `encerrado`: `ocorrencia` (houve registro ou averbação antes do '
                .'fim), `prazo` (o período acabou) ou `cancelado` (o cartório cancelou).', 'nulo' => true],
            ['caminho' => 'total', 'tipo' => 'number', 'descricao' => 'O que o pedido debitou (R$).', 'nulo' => true],
            ['caminho' => 'devolvido', 'tipo' => 'boolean', 'descricao' => 'Com `status` `falhou` depois do pedido: o valor voltou ao saldo.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela.'],
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'code' => 200, 'code_message' => 'OK',
            'header' => ['billable' => false, 'price' => 0.0, 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [['pedido' => 4712, 'imovel' => ['uf' => 'SC', 'municipio' => 'Florianópolis', 'cartorio' => 1, 'matricula' => '1000'],
                'consultar_em' => '/v1/consultas/monitor-registral/4712', 'status' => 'cotada',
                'orcamento' => ['emolumento' => 70.40, 'taxa' => 39.90, 'total' => 110.30, 'inicio' => '2026-12-06', 'termino' => '2027-01-05',
                    'versao' => '6f1c2b0e-8a7d-4c3b-9e2f-1a0b9c8d7e6f', 'vence_em' => '2026-12-06T15:40:00+00:00'],
                'pedir_em' => '/v1/consultas/monitor-registral',
                'mensagem' => 'Preço do cartório pronto. Confirme com `pedido` e `versao` antes do vencimento.']],
            'site_receipts' => [], 'errors' => [],
        ];
    }

    public function notas(): array
    {
        $exemplo = PrecoOnr::detalhar(MonitorRegistral::TAXA_DE, 100.0, 0.0, ['user_id' => 0, 'canal' => MargemOnrResolver::CANAL_API]);
        $taxa = round((float) $exemplo['total'] - (float) $exemplo['emolumento'], 2);

        return [
            [
                'titulo' => 'O preço sai da cotação, e você confirma com a versão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O valor é o emolumento que o cartório cobra pelo monitoramento, cotado na hora, mais a nossa taxa de R$ '
                        .number_format($taxa, 2, ',', '.').' para quem não tem plano (o plano da conta pode reduzir; a cotação mostra a sua). '
                        .'O orçamento não cobra. O pedido com `pedido` e `versao` debita o total uma vez; repetir o mesmo pedido não '
                        .'debita de novo. Sem saldo, `402` e nada muda.',
                    'Se o envio ao cartório não acontecer, o valor volta ao saldo e o GET mostra `falhou` com `devolvido` verdadeiro.',
                ],
            ],
            [
                'titulo' => 'Quando consultar novamente',
                'nivel' => 'info',
                'paragrafos' => [
                    'Consulte `GET /v1/consultas/monitor-registral/{pedido}` a cada 10 segundos enquanto o `status` for `cotando`, e a cada '
                        .'30 segundos em `enviando`. Ele responde `202` enquanto algo está em andamento (inclusive `monitorando`) e `200` '
                        .'quando há algo a fazer ou acabou. Durante o monitoramento, conferimos o cartório a cada 6 horas: consultar uma '
                        .'ou duas vezes por dia basta. Nenhum GET cobra. Este produto não dispara o webhook de conclusão.',
                ],
            ],
        ];
    }
}
