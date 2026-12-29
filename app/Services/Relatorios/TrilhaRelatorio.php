<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\RelatorioPedido;
use App\Services\Consultas\RedeOficialPresenter;
use App\Support\NomeFonte;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * A trilha do passo 4 de `/app/relatorios`: cada origem consultada pelo pedido, por etapa e por UF.
 * Spec: docs/produtos/relatorios/trilha-processamento.md.
 *
 * Só lê. O estado de cada origem é o do `RedeOficialPresenter` — a mesma leitura da tela do lote —
 * e a situação (positiva, negativa…) é a do `LeitorResultados`, a régua do PDF: a prévia na tela e
 * o relatório não podem divergir.
 */
class TrilhaRelatorio
{
    /** Quantas respostas a aba "Agora" mostra. */
    public const MAX_AGORA = 8;

    /** Origem que ainda não terminou. */
    private const EM_CURSO = ['processando', 'espera', 'aguardando_retorno'];

    /** Na Busca de bens, patrimônio encontrado é achado — os grupos do `LeitorResultados`. */
    private const PATRIMONIO = ['imoveis', 'imoveis_uniao', 'rural', 'marcas', 'valores', 'participacoes'];

    /** @var array<string, true>|null */
    private ?array $estaduais = null;

    public function __construct(
        private RedeOficialPresenter $presenter,
        private LeitorResultados $leitor,
    ) {}

    /** Pedido aberto é lido a cada 4 s por aba; o cache impede que várias abas multipliquem as queries. */
    public function montar(RelatorioPedido $pedido): array
    {
        if (! $pedido->aberto()) {
            return $this->calcular($pedido);
        }

        return Cache::remember("relatorio-trilha:{$pedido->id}", 3, fn () => $this->calcular($pedido));
    }

    public function calcular(RelatorioPedido $pedido): array
    {
        $ordem = array_keys(RelatorioPedido::ETAPAS);
        $atual = array_search($pedido->etapa, $ordem, true);
        // Busca de bens: lote → UF, conhecido antes de a linha de resultado existir.
        $lotesUfs = array_flip(array_map('intval', (array) data_get($pedido->composicao, 'lotes_ufs', [])));
        $etapas = [];
        $todas = [];

        foreach ($pedido->rotulosEtapas() as $chave => $rotulo) {
            $i = array_search($chave, $ordem, true);
            $ids = $pedido->lotesDa($chave);
            if ($chave === RelatorioPedido::ETAPA_PROCESSOS) {
                $ids = array_merge($ids, $pedido->lotesDa('expansao'));
            }
            $vencida = $i < $atual || ! $pedido->aberto();
            $origens = [];
            $erro = false;
            foreach ($ids as $loteId) {
                try {
                    $origens = array_merge($origens, $this->origensDoLote($loteId, $chave, $vencida, $lotesUfs, (string) $pedido->tipo));
                } catch (\Throwable $e) {
                    // Um lote ilegível não derruba a trilha nem o polling da tela.
                    $erro = true;
                    Log::warning('relatorio: trilha do lote falhou', ['pedido' => $pedido->id, 'lote' => $loteId, 'erro' => $e->getMessage()]);
                }
            }
            if ($pedido->conhecer()) {
                // Em qual das seis perguntas a origem entra. Origem desconhecida não derruba a trilha.
                $origens = array_map(fn (array $o) => $o + ['parte' => rescue(fn () => app(Conhecer\ComposicaoConhecer::class)->parteDe($o['chave']), null, report: false)], $origens);
            }
            $etapas[] = [
                'chave' => $chave,
                'rotulo' => $rotulo,
                'estado' => $pedido->status === RelatorioPedido::STATUS_PRONTO || $i < $atual
                    ? 'feita' : ($i === $atual && $pedido->aberto() ? 'atual' : 'pendente'),
                'motivo' => $chave === RelatorioPedido::ETAPA_PROCESSOS ? data_get($pedido->composicao, 'processos_motivo') : null,
                'erro' => $erro,
                'origens' => $origens,
            ];
            $todas = array_merge($todas, $origens);
        }

        $ativas = array_values(array_filter($todas, fn (array $o) => $o['estado'] !== 'nao_aplicada'));
        $ufs = [];
        foreach (array_merge(array_map('strtoupper', (array) $pedido->ufs), array_filter(array_column($ativas, 'uf'))) as $uf) {
            $ufs[$uf] ??= $this->agregado(array_filter($ativas, fn (array $o) => $o['uf'] === $uf));
        }
        $comApontamento = array_values(array_filter($ativas, fn (array $o) => $o['apontamento']));
        $respondidas = array_values(array_filter($ativas, fn (array $o) => $o['em'] !== null));
        usort($respondidas, fn (array $a, array $b) => strcmp((string) $b['em'], (string) $a['em']));

        return [
            'gerada_em' => now()->toIso8601String(),
            'iniciado_em' => $pedido->created_at?->toIso8601String(),
            'concluido_em' => $pedido->concluido_em?->toIso8601String(),
            'totais' => [
                'origens' => count($ativas),
                'respondidas' => count(array_filter($ativas, fn (array $o) => $o['estado'] === 'recebida')),
                'atencao' => count($comApontamento),
                'problemas' => count(array_filter($ativas, fn (array $o) => $o['estado'] === 'falha')),
            ],
            'ufs' => $ufs,
            'nacional' => $this->agregado(array_filter($ativas, fn (array $o) => $o['nacional'])),
            'etapas' => $etapas,
            'achados' => array_map(fn (array $o) => [
                'chave' => $o['chave'], 'nome' => $o['nome'], 'uf' => $o['uf'], 'situacao' => $o['situacao'], 'etapa' => $o['etapa'],
                'detalhe' => $o['detalhe'] ?? [], 'lote' => $o['lote'],
            ], $comApontamento),
            'pendencias' => array_values(array_map(fn (array $o) => [
                'nome' => $o['nome'], 'situacao' => $o['situacao'], 'rotulo' => $o['rotulo'],
                'mensagem' => data_get($o, 'detalhe.mensagem'),
            ], array_filter($ativas, fn (array $o) => $o['situacao'] === LeitorResultados::INDETERMINADA
                || $o['estado'] === 'falha' || (! $pedido->aberto() && in_array($o['estado'], self::EM_CURSO, true))))),
            'agora' => array_map(fn (array $o) => [
                'chave' => $o['chave'], 'nome' => $o['nome'], 'uf' => $o['uf'], 'rotulo' => $o['rotulo'], 'em' => $o['em'],
            ], array_slice($respondidas, 0, self::MAX_AGORA)),
        ];
    }

    /**
     * As consultas do fiador do "Posso alugar?". Correm em lotes fora das etapas do relatório, então a trilha não as tem;
     * o andamento da API as mostra à parte (16/12/2026).
     *
     * @return list<array<string, mixed>>
     */
    public function doFiador(RelatorioPedido $pedido): array
    {
        return Cache::remember("relatorio-trilha-fiador:{$pedido->id}", 3, function () use ($pedido) {
            $origens = [];
            foreach ([ExecutarFiadorLocacao::LOTES_MATRICULA, ExecutarFiadorLocacao::LOTES_PESSOA, ExecutarFiadorLocacao::LOTES_PESSOAS_MATRICULA] as $etapa) {
                foreach ($pedido->lotesDa($etapa) as $lote) {
                    $origens = array_merge($origens, rescue(fn () => $this->origensDoLote($lote, $etapa, false, [], (string) $pedido->tipo), [], report: true));
                }
            }

            return $origens;
        });
    }

    /**
     * @param  array<int, string>  $lotesUfs  lote → UF (Busca de bens)
     * @return list<array<string, mixed>>
     */
    private function origensDoLote(int $loteId, string $etapa, bool $vencida, array $lotesUfs, string $tipo): array
    {
        $lote = ConsultaLote::find($loteId);
        if ($lote === null) {
            return [];
        }
        if (data_get($lote->resultado_resumo, 'modo') === 'expansao_paginas') {
            return [$this->origemDaExpansao($lote, $etapa, $vencida)];
        }
        $dados = GerarRelatorioJob::dadosDosLotes([$loteId]);
        $porUf = isset($lotesUfs[$loteId]);
        $ufLote = strtoupper((string) ($lotesUfs[$loteId] ?? data_get($dados, '_alvo_contexto.uf', ''))) ?: null;
        $saida = [];

        foreach ((array) ($this->presenter->snapshot($lote)['alvos'] ?? []) as $alvo) {
            foreach ((array) ($alvo['fontes'] ?? []) as $f) {
                $chave = (string) $f['chave'];
                $estado = (string) $f['estado'];
                $estadual = $porUf || isset($this->estaduais()[$chave]) || isset($this->estaduais()[(string) ($f['executada'] ?? '')]);
                $situacao = $estado === 'recebida' ? $this->leitor->situacao($dados, $chave) : null;
                $saida[] = [
                    'lote' => $loteId,
                    'chave' => $chave,
                    'nome' => (string) ($f['nome'] ?? $chave),
                    'sigla' => (string) ($f['sigla'] ?? ''),
                    'uf' => $estadual ? $ufLote : null,
                    'nacional' => ! $estadual,
                    'estado' => $estado,
                    'rotulo' => (string) ($f['label'] ?? ''),
                    'desfecho' => $f['desfecho'] ?? null,
                    'situacao' => $situacao,
                    'detalhe' => $situacao !== null ? DestaqueRelatorio::de($chave, $this->leitor->bloco($dados, $chave) ?? []) : [],
                    'apontamento' => $situacao !== null && $this->apontamento($chave, $situacao, $tipo),
                    'em' => $f['em'] ?? null,
                    'passou_do_prazo' => $vencida && in_array($estado, self::EM_CURSO, true),
                    'etapa' => $etapa,
                ];
            }
        }

        return $saida;
    }

    /** A régua do PDF (`Semaforo::apontamento`); na Busca de bens, também o patrimônio encontrado. */
    private function apontamento(string $chave, string $situacao, string $tipo): bool
    {
        $grupo = $this->leitor->grupoDe($chave);

        return Semaforo::apontamento($grupo, $situacao)
            || ($tipo === 'bens' && $situacao === LeitorResultados::POSITIVA && in_array($grupo, self::PATRIMONIO, true));
    }

    /**
     * Lote de páginas extras (`LoteRelatorio::expandir`): não tem linha de resultado própria — o
     * `ExpandirPaginasJob` mescla no resultado de origem —, então o presenter não o enxerga. A
     * origem sai do roteiro gravado no resumo do lote. A situação fica com a origem principal.
     *
     * @return array<string, mixed>
     */
    private function origemDaExpansao(ConsultaLote $lote, string $etapa, bool $vencida): array
    {
        $resumo = (array) $lote->resultado_resumo;
        $chave = (string) ($resumo['fonte'] ?? '');
        $total = count((array) ($resumo['paginas'] ?? []));
        $feitas = (int) ($resumo['paginas_concluidas'] ?? 0);
        $falhas = (int) ($resumo['paginas_falhas'] ?? 0);
        $fechado = in_array(ConsultaLote::normalizeStatus($lote->status), ['concluido', 'erro', 'finalizado'], true);
        $estado = ! $fechado ? 'processando' : ($feitas === 0 && $falhas > 0 ? 'falha' : 'recebida');
        $origem = isset($resumo['resultado_origem_id']) ? \App\Models\ConsultaResultado::find($resumo['resultado_origem_id']) : null;
        $uf = strtoupper((string) data_get($origem?->resultado_dados, '_alvo_contexto.uf', '')) ?: null;
        $estadual = isset($this->estaduais()[$chave]);

        return [
            'lote' => (int) $lote->id,
            'chave' => $chave,
            'nome' => NomeFonte::de($chave).' · páginas extras',
            'sigla' => '',
            'uf' => $estadual ? $uf : null,
            'nacional' => ! $estadual,
            'estado' => $estado,
            'rotulo' => $fechado
                ? "Páginas extras recebidas · {$feitas} de {$total}".($falhas > 0 ? " · {$falhas} sem resposta" : '')
                : "Buscando páginas extras · {$feitas} de {$total}",
            'desfecho' => null,
            'situacao' => null,
            'apontamento' => false,
            'em' => $fechado ? $lote->processado_em?->toIso8601String() : null,
            'passou_do_prazo' => $vencida && ! $fechado,
            'etapa' => $etapa,
        ];
    }

    /**
     * §4.3 da spec, primeira regra que casar. `respondidas` = origens `recebida`.
     *
     * @param  array<int, array<string, mixed>>  $origens
     * @return array{estado: string, respondidas: int, total: int}
     */
    private function agregado(array $origens): array
    {
        $estados = array_column($origens, 'estado');
        $total = count($origens);
        $respondidas = count(array_filter($estados, fn ($e) => $e === 'recebida'));

        return [
            'estado' => match (true) {
                array_intersect($estados, ['processando', 'aguardando_retorno', 'em_emissao']) !== [] => 'consultando',
                in_array('falha', $estados, true) => 'problema',
                in_array(true, array_column($origens, 'apontamento'), true) => 'atencao',
                $total > 0 && $respondidas === $total => 'ok',
                default => 'aguardando',
            },
            'respondidas' => $respondidas,
            'total' => $total,
        ];
    }

    /**
     * Chaves que tomam a UF do lote: certidões e processos de TJ, processos de TRF, estaduais e a
     * pesquisa prévia de bens. O resto (federais, dívidas, sanções, crédito, CJF…) é Nacional.
     *
     * @return array<string, true>
     */
    private function estaduais(): array
    {
        if ($this->estaduais !== null) {
            return $this->estaduais;
        }
        $chaves = array_merge(
            (array) config('relatorios.composicao.estaduais.PJ', []),
            (array) config('relatorios.composicao.estaduais.PF', []),
            ['pesquisa_previa_bens'],
        );
        foreach ((array) config('relatorios.tj', []) as $tj) {
            foreach ((array) ($tj['certidoes'] ?? []) as $lista) {
                $chaves = array_merge($chaves, (array) $lista);
            }
            $chaves = array_merge($chaves, (array) ($tj['processos'] ?? []));
        }
        foreach ((array) config('relatorios.imovel.escritura.civel', []) as $lista) {
            $chaves = array_merge($chaves, (array) $lista);
        }
        foreach ((array) config('relatorios.trf_processos', []) as $lista) {
            $chaves = array_merge($chaves, (array) $lista);
        }
        // Processos do mapa próprio do Vigia: também tomam a UF do lote.
        $chaves = array_merge($chaves, ComposicaoImovel::chavesProcessosVigia());

        return $this->estaduais = array_fill_keys($chaves, true);
    }
}
