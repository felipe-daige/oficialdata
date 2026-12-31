<?php

namespace App\Services\Api\BuscaNacional;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Support\Documento;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\Uf;
use Illuminate\Support\Facades\Cache;

/**
 * Dados da tela da busca processual nacional na plataforma (`/app/consulta/lote/{id}`), desenho
 * "A · mapa por estado" aprovado pelo Felipe em 20/11/2026: um quadrado por UF em vez de um card por
 * pesquisa — com 97 pesquisas, o mosaico de cards não respondia "e o estado do meu cliente?".
 *
 * 🔴 O desfecho de cada pesquisa é o MESMO da API ({@see ProjecaoBuscaNacional}); aqui só entra o
 * que a API não precisa: a fila, a pesquisa que está rodando agora (o `fonte_chave` que o job grava
 * no cache de progresso) e a UF de cada pesquisa. Duas leituras do mesmo lote não podem discordar.
 *
 * Vocabulário de estado: `processo` · `nada` · `inconclusivo` · `pesquisando` · `fila` · `falhou`.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §12.
 */
class PainelBuscaNacional
{
    /** O ponto da esfera mostra o estado que mais importa quando a UF tem mais de uma pesquisa nela. */
    private const PRECEDENCIA = ['processo', 'pesquisando', 'fila', 'falhou', 'inconclusivo', 'nada'];

    /**
     * Posição de cada UF na grade 6×8 [coluna, linha], a mesma do mapa da cobertura
     * (`autenticado/partials/cobertura-busca-nacional-mapa`).
     */
    public const GRADE = [
        'RR' => [2, 1], 'AP' => [3, 1], 'AM' => [2, 2], 'PA' => [3, 2], 'MA' => [4, 2], 'CE' => [5, 2], 'RN' => [6, 2],
        'AC' => [1, 3], 'RO' => [2, 3], 'TO' => [3, 3], 'PI' => [4, 3], 'PE' => [5, 3], 'PB' => [6, 3],
        'MT' => [2, 4], 'GO' => [3, 4], 'BA' => [4, 4], 'AL' => [5, 4], 'MS' => [2, 5], 'DF' => [3, 5], 'MG' => [4, 5],
        'SE' => [5, 5], 'PR' => [2, 6], 'SP' => [3, 6], 'RJ' => [4, 6], 'ES' => [5, 6], 'SC' => [2, 7], 'RS' => [2, 8],
    ];

    public const ESFERAS = ['estadual', 'federal', 'trabalhista'];

    public function __construct(private readonly ProjecaoBuscaNacional $projecao, private readonly ResultadoBuscaNacional $resultado) {}

    public static function ehBuscaNacional(ConsultaLote $lote): bool
    {
        return ($lote->resultado_resumo['api_slug'] ?? null) === \App\Services\Api\EspecificacaoBuscaProcessualNacional::SLUG;
    }

    /**
     * Só as pesquisas, uma por tribunal e grau, sem o consolidado nem o alcance: o andamento da consulta avulsa na API.
     *
     * @return list<array<string, mixed>>
     */
    public function pesquisas(ConsultaLote $lote): array
    {
        $dados = ConsultaResultado::where('consulta_lote_id', $lote->id)->get(['id', 'resultado_dados'])
            ->reduce(fn (array $d, $r) => $d + (array) $r->resultado_dados, []);

        return $this->andamento($lote, $dados, $this->projecao->projetar($lote, $dados, null)['tribunais']);
    }

    /** Permite compartilhar o mesmo retrato entre progresso e resultado durante a consulta. */
    public function andamento(ConsultaLote $lote, array $dados, array $tribunais): array
    {
        $terminal = $lote->isFinalizado() || $lote->isErro();
        $semDesfecho = $terminal ? [] : $this->projecao->semDesfecho($lote, $dados);
        $agora = $terminal ? null : (Cache::get("progresso:{$lote->user_id}:{$lote->tab_id}")['fonte_chave'] ?? null);

        return array_values(array_map(fn (array $t) => $this->pesquisa($t, $semDesfecho, $agora),
            array_filter($tribunais, fn (array $t) => $t['estado'] !== 'nao_executado')));
    }

    /** @return array<string, mixed> */
    public function montar(ConsultaLote $lote): array
    {
        $dados = [];
        $consultadoEm = null;
        $alvoNome = null;
        $linhas = ConsultaResultado::with(['participante:id,razao_social', 'cliente:id,razao_social,nome'])
            ->where('consulta_lote_id', $lote->id)
            ->get(['id', 'participante_id', 'cliente_id', 'resultado_dados', 'consultado_em']);
        foreach ($linhas as $linha) {
            $dados += is_array($linha->resultado_dados) ? $linha->resultado_dados : [];
            $consultadoEm ??= $linha->consultado_em;
            $alvoNome ??= $linha->participante?->razao_social ?: ($linha->cliente?->razao_social ?: $linha->cliente?->nome);
        }

        $terminal = $lote->isFinalizado() || $lote->isErro();
        $semDesfecho = $terminal ? [] : $this->projecao->semDesfecho($lote, $dados);
        $agora = $terminal ? null : (Cache::get("progresso:{$lote->user_id}:{$lote->tab_id}")['fonte_chave'] ?? null);

        $pesquisas = [];
        foreach ($this->projecao->projetar($lote, $dados, $consultadoEm)['tribunais'] ?? [] as $t) {
            if ($t['estado'] === 'nao_executado') {
                continue;
            }
            $pesquisas[] = $this->pesquisa($t, $semDesfecho, $agora);
        }

        // "Completar" da lista incompleta por período (PJe do TJBA, 24/11/2026): a mesma oferta do
        // card da visão completa, de quem cobra (`ComplementoPeriodosService`).
        $complementaveis = \App\Services\Consultas\ComplementoPeriodosService::fontes();
        if ($terminal && $complementaveis !== [] && ($primeira = $linhas->first()) !== null) {
            $resultado = ConsultaResultado::find($primeira->id);
            foreach ($pesquisas as &$p) {
                if ($resultado !== null && $p['estado'] === 'processo' && in_array($p['fonte'], $complementaveis, true)) {
                    $p['complemento'] = app(\App\Services\Consultas\ComplementoPeriodosService::class)->oferta($resultado, $p['fonte']);
                }
            }
            unset($p);
        }

        $estados = array_count_values(array_column($pesquisas, 'estado'));
        $achados = array_values(array_filter($pesquisas, fn (array $p) => $p['estado'] === 'processo'));
        usort($achados, fn (array $a, array $b) => $b['n'] <=> $a['n']);

        $documento = (string) ($lote->resultado_resumo['busca_nacional']['documento'] ?? '');
        $fim = $terminal ? ($lote->processado_em ?? $lote->updated_at) : now();

        return [
            'terminal' => $terminal,
            'alvo' => [
                'nome' => $alvoNome,
                'documento' => $documento !== '' ? Documento::formatar($documento) : null,
                'tipo' => strlen($documento) === 11 ? 'CPF' : 'CNPJ',
            ],
            'minutos' => max(0, (int) round($lote->created_at->diffInSeconds($fim) / 60)),
            // Outra busca na frente (`DispararBuscaNacionalWeb::naFrente`): ainda não começou.
            'esperando' => ! $terminal && ($frente = $lote->resultado_resumo['busca_nacional']['aguarda_lote'] ?? null) !== null
                && ConsultaLote::whereKey($frente)->whereIn('status', [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO])->exists(),
            'previstas' => count($pesquisas),
            'feitas' => count($pesquisas) - ($estados['fila'] ?? 0) - ($estados['pesquisando'] ?? 0),
            'distintos' => $this->projecao->tribunaisDistintos(array_column($pesquisas, 'fonte')),
            'agora' => array_values(array_unique(array_column(
                array_filter($pesquisas, fn (array $p) => $p['estado'] === 'pesquisando'), 'sigla'))),
            'resumo' => [
                'com_processo' => $estados['processo'] ?? 0,
                'processos' => (int) array_sum(array_column($achados, 'n')),
                'falhas' => $estados['falhou'] ?? 0,
            ],
            'grupos' => [
                'sem_processo' => $estados['nada'] ?? 0,
                'inconclusivos' => $estados['inconclusivo'] ?? 0,
                'falhas' => $estados['falhou'] ?? 0,
                'na_fila' => ($estados['fila'] ?? 0) + ($estados['pesquisando'] ?? 0),
            ],
            'pesquisas' => $pesquisas,
            'achados' => $achados,
            'ufs' => $this->ufs($pesquisas),
            // Terminada, a tela troca o mapa ao vivo pelo resultado consolidado.
            'resultado' => $lote->isFinalizado() ? $this->resultado->montar($lote) : null,
            // Sistemas que a busca não pesquisou: "nada encontrado" só vale para o que rodou (25/11/2026).
            // A composição custa ~1 s por processo; a tela é reaberta muitas vezes e o lote não muda mais.
            'alcance' => $lote->isFinalizado()
                ? \Illuminate\Support\Facades\Cache::remember('busca-nacional:alcance:v2:'.$lote->getKey(), 600, fn () => app(AlcanceBuscaNacional::class)->lacunas($lote))
                : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $t  linha de `tribunais[]` da projeção da API
     * @param  list<string>  $semDesfecho
     * @return array<string, mixed>
     */
    private function pesquisa(array $t, array $semDesfecho, ?string $agora): array
    {
        $fonte = (string) $t['fonte'];
        $estado = match ($t['estado']) {
            'positiva' => 'processo',
            'negativa' => 'nada',
            'indeterminado' => 'inconclusivo',
            default => in_array($fonte, $semDesfecho, true) ? ($fonte === $agora ? 'pesquisando' : 'fila') : 'falhou',
        };
        $segmentos = $this->projecao->segmentos($fonte);
        $escopo = (array) config('advocacia.catalogo_fontes.'.$fonte.'.uf_escopo', []);
        $ufs = [];
        foreach ($segmentos as $segmento) {
            $daRegiao = str_starts_with($segmento, '5.')
                ? CoberturaBuscaNacional::ufsDoTrt((int) substr($segmento, 2))
                : TribunalCnj::ufs($segmento);
            $ufs = [...$ufs, ...($escopo === [] ? $daRegiao : array_intersect($daRegiao, $escopo))];
        }

        return [
            'fonte' => $fonte,
            'sigla' => $t['tribunal'] ?? null,
            'grau' => $t['grau'] ?? null,
            'esfera' => match (substr($segmentos[0] ?? '', 0, 1)) {
                '8', '9' => 'estadual',
                '4' => 'federal',
                '5' => 'trabalhista',
                default => 'superior',
            },
            'ufs' => array_values(array_unique($ufs)),
            'estado' => $estado,
            'n' => $estado === 'processo' ? (int) ($t['total_registros'] ?? count((array) ($t['registros'] ?? []))) : 0,
            'registros' => $estado === 'processo' ? array_values((array) ($t['registros'] ?? [])) : [],
            'tem_mais_paginas' => (bool) ($t['tem_mais_paginas'] ?? false),
            'mensagem' => $t['mensagem'] ?? null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $pesquisas
     * @return array<string, array<string, mixed>>
     */
    private function ufs(array $pesquisas): array
    {
        $ufs = [];
        foreach (self::GRADE as $uf => [$col, $lin]) {
            $daUf = array_values(array_filter($pesquisas, fn (array $p) => in_array($uf, $p['ufs'], true)));
            $esferas = [];
            foreach (self::ESFERAS as $esfera) {
                $esferas[$esfera] = $this->pior(array_column(
                    array_filter($daUf, fn (array $p) => $p['esfera'] === $esfera), 'estado'));
            }
            $presentes = array_values(array_filter($esferas));

            $ufs[$uf] = [
                'nome' => Uf::nome($uf),
                'col' => $col,
                'lin' => $lin,
                'esferas' => $esferas,
                // Só o processo do PRÓPRIO estado: o TRF e o TRT cobrem a região inteira, e somar o
                // achado deles em cada UF da região contaria o mesmo processo várias vezes.
                'n' => (int) array_sum(array_column(array_filter($daUf, fn (array $p) => $p['esfera'] === 'estadual'), 'n')),
                'classe' => match (true) {
                    $presentes === [] => 'ausente',
                    in_array('processo', $presentes, true) => 'processo',
                    in_array('pesquisando', $presentes, true) => 'pesquisando',
                    array_unique($presentes) === ['fila'] => 'fila',
                    in_array('fila', $presentes, true) => 'parcial',
                    default => 'feito',
                },
                'falha' => in_array('falhou', array_column($daUf, 'estado'), true),
                'pesquisas' => $daUf,
            ];
        }

        return $ufs;
    }

    /** @param  list<string>  $estados */
    private function pior(array $estados): ?string
    {
        foreach (self::PRECEDENCIA as $estado) {
            if (in_array($estado, $estados, true)) {
                return $estado;
            }
        }

        return null;
    }
}
