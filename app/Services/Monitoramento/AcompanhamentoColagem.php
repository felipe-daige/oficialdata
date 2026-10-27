<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\ProcessoColagem;
use App\Support\LogoTribunal;
use App\Support\Monitoramento\RecenciaMovimentacao;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O retrato da tela de acompanhamento de uma colagem de CNJ (`/app/processos/listas/{id}`).
 *
 * Junta três fontes, nesta ordem de confiança: o registro da confirmação (`processo_colagens`,
 * o que a lista era e a situação de cada número), o desfecho persistido da primeira leitura
 * (`monitoramento_execucoes`, só o que aconteceu DEPOIS da confirmação) e, enquanto não há
 * desfecho, o andamento ao vivo do cache `ProgressoVarredura`. Leitura pura: não escreve nada.
 *
 * Honesto por construção: "concluída" só quando todo número acompanhado tem desfecho, e "restam"
 * só com ritmo medido nesta colagem (três leituras ou mais).
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md
 */
class AcompanhamentoColagem
{
    /** Só a fonte desligada (`indisponivel`). Sem resposta não prova que o tribunal caiu. */
    private const FORA_DO_AR = 'Tribunal fora do ar · tentamos de novo na próxima verificação';

    private const SEM_RESPOSTA = 'Tribunal sem resposta · tentamos de novo na próxima verificação';

    /** O tribunal respondeu e o número não abriu: em geral, processo em outro sistema (u583, 10/2026). */
    private const NAO_ABERTO = 'Tribunal não abriu o processo · pode estar em outro sistema do tribunal';

    private const EXCLUIDO = 'Processo excluído do acervo';

    private const RELIGADO = 'já tinha histórico · monitoramento religado';

    /** Teto da linha do tempo (a conclusão e a confirmação sempre cabem). */
    private const EVENTOS_MAX = 50;

    public function __construct(private PolosProcesso $polos) {}

    /** @return array<string, mixed> o contrato está no docblock do plano/spec e nos testes */
    public function snapshot(ProcessoColagem $colagem): array
    {
        $userId = (int) $colagem->user_id;
        $desde = Carbon::parse($colagem->confirmada_em);
        $itens = array_values((array) $colagem->itens);

        $ids = array_values(array_unique(array_filter(array_map(fn (array $i) => $i['processo_id'] ?? null, $itens))));
        $processos = $ids === [] ? collect() : Processo::comArquivados()
            ->where('user_id', $userId)->whereIn('id', $ids)
            // A data do último andamento é a mesma da linha do acervo (fora do ruído quando há).
            ->select('processos.*')->selectRaw(RecenciaMovimentacao::sqlUltimaData().' as ultima_data')
            ->withCount('movimentacoes')->get()->keyBy('id');
        $execucoes = $ids === [] ? collect() : DB::table('monitoramento_execucoes')
            ->where('tipo', RegistroExecucaoMonitoramento::TIPO_PROCESSO)
            ->where('user_id', $userId)
            ->whereIn('alvo_id', $ids)
            ->where('created_at', '>=', $desde)
            ->orderBy('created_at')->orderBy('id')
            ->get(['alvo_id', 'desfecho', 'valor_estornado', 'created_at', 'detalhes'])
            ->groupBy('alvo_id')->map(fn (Collection $g) => $g->first());

        // Andamento ao vivo só de quem ainda não tem desfecho, numa leitura só do cache.
        $semDesfecho = array_values(array_filter($ids, fn ($id) => ! $execucoes->has($id)));
        $aoVivo = ProgressoVarredura::lerVarios($userId, array_map('intval', $semDesfecho));

        $linhas = array_map(fn (array $item) => $this->classificar($item, $processos, $execucoes, $aoVivo), $itens);
        $publicos = array_column($linhas, 'item');

        $contagem = ['acompanhados' => 0, 'concluidos' => 0, 'prontos' => 0, 'em_busca' => 0,
            'na_fila' => 0, 'atencao' => 0, 'fora' => 0, 'ja_no_acervo' => 0];
        foreach ($publicos as $p) {
            $contagem[$p['grupo']]++;
        }
        $contagem['acompanhados'] = count($publicos) - $contagem['fora'] - $contagem['ja_no_acervo'];
        $contagem['concluidos'] = $contagem['prontos'] + $contagem['atencao'];
        $concluida = $contagem['concluidos'] === $contagem['acompanhados'];

        $usadas = array_values(array_filter(array_column($linhas, 'execucao')));
        $ultima = collect($usadas)->map(fn ($e) => Carbon::parse($e->created_at))->max();
        $encerrada = $concluida ? ($ultima ?? $desde) : null;

        return [
            'id' => $colagem->id,
            'estado' => $concluida ? 'concluida' : 'andamento',
            'confirmada_em' => $desde->toIso8601String(),
            'encerrada_em' => $encerrada?->toIso8601String(),
            'restam_segundos' => $concluida ? null : $this->restam($contagem, count($usadas), $desde),
            'pasta' => $this->pasta($colagem),
            'contagem' => $contagem,
            'movimentacoes' => (int) array_sum(array_map(fn (array $p) => $p['grupo'] === 'prontos' ? (int) $p['movimentacoes'] : 0, $publicos)),
            'cobrado' => round((float) $colagem->cobrado, 2),
            'devolvido' => round((float) array_sum(array_map(fn (array $p) => (float) $p['valor_devolvido'], $publicos)), 2),
            'tribunais' => $this->tribunais($publicos, $this->nomesDosTribunais($itens)),
            // Logo de todo tribunal da lista (cartões do mapa e linhas), inclusive dos que ficaram fora.
            'logos' => LogoTribunal::mapaDe(array_column($itens, 'tribunal')),
            'itens' => $this->maisRecentesPrimeiro($publicos),
            'eventos' => $this->eventos($linhas, $contagem, $desde, (float) $colagem->cobrado, $encerrada),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<int, array<string, mixed>|null>  $aoVivo  `ProgressoVarredura::lerVarios()`
     * @return array{item: array<string, mixed>, execucao: ?object}
     */
    private function classificar(array $item, Collection $processos, Collection $execucoes, array $aoVivo): array
    {
        $pid = isset($item['processo_id']) ? (int) $item['processo_id'] : null;
        $processo = $pid !== null ? $processos->get($pid) : null;
        $existe = $processo instanceof Processo && $processo->excluido_em === null;
        $ultima = $existe && $processo->ultima_data !== null ? Carbon::parse($processo->ultima_data) : null;
        $saida = fn (string $grupo, ?string $etapa = null, ?string $motivo = null, ?float $devolvido = null) => [
            'numero_formatado' => (string) ($item['numero_formatado'] ?? $item['numero']),
            'tribunal' => $item['tribunal'] ?? null,
            'grupo' => $grupo,
            'etapa' => $etapa,
            'motivo' => $motivo,
            'valor_devolvido' => $devolvido,
            'classe' => $grupo === 'prontos' && $existe ? $processo->classe : null,
            'polos' => $grupo === 'prontos' && $existe ? $this->polosEmTexto($processo) : null,
            'movimentacoes' => $grupo === 'prontos' && $existe ? (int) $processo->movimentacoes_count : null,
            'ultimo_andamento_em' => $grupo === 'prontos' ? $ultima?->toDateString() : null,
            'ultimo_andamento' => $grupo === 'prontos' && $ultima !== null ? RecenciaMovimentacao::relativo($ultima) : null,
            'url' => $existe ? route('app.processos.show', $processo->id) : null,
        ];

        $situacao = $item['situacao'] ?? ProcessoColagem::FORA;

        if ($situacao === ProcessoColagem::FORA) {
            return ['item' => $saida('fora', null, $item['motivo'] ?? null), 'execucao' => null];
        }
        if ($situacao === ProcessoColagem::JA_MONITORADO) {
            return ['item' => $saida('ja_no_acervo'), 'execucao' => null];
        }
        if ($situacao === ProcessoColagem::FALHA) {
            return ['item' => $saida('atencao', null, (string) ($item['erro'] ?? 'Não foi possível monitorar.')), 'execucao' => null];
        }
        if ($situacao === ProcessoColagem::PAUSADO_SALDO) {
            return ['item' => $saida('atencao', null, 'Pausado: saldo insuficiente'), 'execucao' => null];
        }
        if (! $existe) {
            return ['item' => $saida('atencao', null, self::EXCLUIDO), 'execucao' => null];
        }
        if ($situacao === ProcessoColagem::RELIGADO) {
            return ['item' => $saida('prontos', self::RELIGADO), 'execucao' => null];
        }

        if ($execucao = $execucoes->get($pid)) {
            $devolvido = (float) $execucao->valor_estornado > 0 ? round((float) $execucao->valor_estornado, 2) : null;

            return ['execucao' => $execucao, 'item' => match ($execucao->desfecho) {
                RegistroExecucaoMonitoramento::NOVIDADE, RegistroExecucaoMonitoramento::SEM_NOVIDADE => $saida('prontos'),
                RegistroExecucaoMonitoramento::NAO_LOCALIZADO => $saida('atencao', null, 'Não localizado', $devolvido),
                RegistroExecucaoMonitoramento::SEM_RESPOSTA => $saida('atencao', null,
                    self::tribunalRespondeu($execucao) ? self::NAO_ABERTO : self::SEM_RESPOSTA, $devolvido),
                RegistroExecucaoMonitoramento::INDISPONIVEL => $saida('atencao', null, self::FORA_DO_AR, $devolvido),
                default => $saida('atencao', null, 'Não verificado', $devolvido),
            }];
        }

        $ao = $aoVivo[$pid] ?? null;
        $item = match (true) {
            $ao === null => $saida('na_fila'),
            ($ao['estado'] ?? 'andamento') === 'concluido' => $saida('prontos'),
            ($ao['estado'] ?? 'andamento') === 'nao_localizado' => $saida('atencao', null, 'Não localizado'),
            ($ao['estado'] ?? 'andamento') === 'indisponivel' => $saida('atencao', null, self::FORA_DO_AR),
            ($ao['estado'] ?? 'andamento') === 'sem_leitura' => $saida('atencao', null, self::NAO_ABERTO),
            ($ao['estado'] ?? 'andamento') !== 'andamento' => $saida('atencao', null, self::SEM_RESPOSTA),
            (int) ($ao['etapa'] ?? 1) >= ProgressoVarredura::ETAPA_CONSULTA => $saida('em_busca', (string) ($ao['etapa_label'] ?? 'Consultando o tribunal')),
            default => $saida('na_fila'),
        };

        return ['item' => $item, 'execucao' => null];
    }

    /**
     * Andamento mais recente primeiro. Sem andamento (e quem não está pronto) vai para o fim; o empate
     * mantém a ordem colada, porque `usort` é estável desde o PHP 8.0.
     *
     * @param  list<array<string, mixed>>  $itens
     * @return list<array<string, mixed>>
     */
    private function maisRecentesPrimeiro(array $itens): array
    {
        usort($itens, fn (array $a, array $b) => strcmp((string) $b['ultimo_andamento_em'], (string) $a['ultimo_andamento_em']));

        return $itens;
    }

    private function polosEmTexto(Processo $processo): ?string
    {
        $lados = array_values(array_filter([$this->polos->autora($processo), $this->polos->re($processo)]));

        return $lados === [] ? null : implode(' × ', $lados);
    }

    /** @param  array<string, int>  $contagem */
    private function restam(array $contagem, int $comExecucao, Carbon $desde): ?int
    {
        if ($comExecucao < 3) {
            return null;
        }
        // Segundos inteiros: a fração de segundo não pode inflar a estimativa.
        $decorrido = (int) floor(abs(now()->diffInSeconds($desde, true)));

        return (int) ceil(($contagem['em_busca'] + $contagem['na_fila']) * $decorrido / $comExecucao);
    }

    /** @return array{id: ?int, nome: string, url: ?string, processos: int} */
    private function pasta(ProcessoColagem $colagem): array
    {
        $pasta = $colagem->pasta;

        return [
            'id' => $pasta?->id,
            'nome' => $pasta?->nome ?? (string) $colagem->pasta_nome,
            'url' => $pasta ? route('app.processos.acervo', ['pasta' => $pasta->id, 'modo' => 'pastas']) : null,
            'processos' => $pasta ? $pasta->processos()->count() : 0,
        ];
    }

    /**
     * Sigla → jurisdição ("TJSP" → "São Paulo"), lida do próprio número: o retrato guarda só a
     * sigla, e o cartão do mapa precisa dizer de onde é.
     *
     * @param  list<array<string, mixed>>  $itens
     * @return array<string, string>
     */
    private function nomesDosTribunais(array $itens): array
    {
        $nomes = [];
        foreach ($itens as $item) {
            $sigla = $item['tribunal'] ?? null;
            if ($sigla && ! isset($nomes[$sigla]) && ($segmento = Processo::tribunalDoNumero((string) $item['numero'])) !== null) {
                $nomes[$sigla] = TribunalCnj::descricao($segmento);
            }
        }

        return $nomes;
    }

    /**
     * @param  list<array<string, mixed>>  $itens
     * @param  array<string, string>  $nomes
     * @return list<array<string, mixed>>
     */
    private function tribunais(array $itens, array $nomes): array
    {
        $grupos = [];
        foreach ($itens as $item) {
            if (in_array($item['grupo'], ['fora', 'ja_no_acervo'], true)) {
                continue;
            }
            $sigla = $item['tribunal'] ?: 'Outros';
            $grupos[$sigla] ??= ['sigla' => $sigla, 'total' => 0, 'prontos' => 0, 'atencao' => 0, 'em_busca' => 0, 'na_fila' => 0, 'motivos' => []];
            $grupos[$sigla]['total']++;
            $grupos[$sigla][$item['grupo']]++;
            if ($item['grupo'] === 'atencao') {
                $grupos[$sigla]['motivos'][] = (string) $item['motivo'];
            }
        }

        return array_values(array_map(function (array $t) use ($nomes) {
            $estado = match (true) {
                $t['em_busca'] > 0 => 'consultando',
                $t['na_fila'] > 0 => 'fila',
                $t['atencao'] > 0 => 'atencao',
                default => 'pronto',
            };

            return [
                'sigla' => $t['sigla'],
                'nome' => $nomes[$t['sigla']] ?? null,
                'total' => $t['total'],
                'prontos' => $t['prontos'],
                'atencao' => $t['atencao'],
                'estado' => $estado,
                'resumo' => match ($estado) {
                    'consultando' => "{$t['prontos']} de {$t['total']} · consultando",
                    // Depois do primeiro desfecho o cartão não pode perder o "N de M" só porque a
                    // origem serializa os jobs e o tribunal voltou à fila entre um e outro.
                    'fila' => $t['prontos'] + $t['atencao'] > 0
                        ? "{$t['prontos']} de {$t['total']} · aguardando a vez"
                        : "Aguardando a vez · {$t['total']}",
                    'atencao' => "{$t['prontos']} de {$t['total']} · ".$this->motivosEmTexto($t['motivos']),
                    default => "{$t['total']} de {$t['total']} ".($t['total'] === 1 ? 'pronto' : 'prontos'),
                },
            ];
        }, $grupos));
    }

    /**
     * "2 não localizados, 1 fora do ar": o cartão do tribunal diz POR QUE algo não entrou.
     *
     * @param  list<string>  $motivos
     */
    private function motivosEmTexto(array $motivos): string
    {
        $contagem = ['nao_localizado' => 0, 'nao_aberto' => 0, 'sem_resposta' => 0, 'fora_do_ar' => 0, 'outros' => 0];
        foreach ($motivos as $motivo) {
            $contagem[match ($motivo) {
                'Não localizado' => 'nao_localizado',
                self::NAO_ABERTO => 'nao_aberto',
                self::SEM_RESPOSTA => 'sem_resposta',
                self::FORA_DO_AR => 'fora_do_ar',
                default => 'outros',
            }]++;
        }
        $partes = [];
        if ($contagem['nao_localizado'] > 0) {
            $partes[] = $contagem['nao_localizado'].($contagem['nao_localizado'] === 1 ? ' não localizado' : ' não localizados');
        }
        if ($contagem['nao_aberto'] > 0) {
            $partes[] = $contagem['nao_aberto'].($contagem['nao_aberto'] === 1 ? ' não aberto' : ' não abertos');
        }
        if ($contagem['sem_resposta'] > 0) {
            $partes[] = $contagem['sem_resposta'].' sem resposta';
        }
        if ($contagem['fora_do_ar'] > 0) {
            $partes[] = $contagem['fora_do_ar'].' fora do ar';
        }
        if ($contagem['outros'] > 0) {
            $partes[] = $contagem['outros'].' com atenção';
        }

        return implode(', ', $partes);
    }

    /**
     * Só fatos registrados: a confirmação, o desfecho de cada leitura e a conclusão. Do mais
     * recente ao mais antigo. Lista longa corta o MEIO: a conclusão e a confirmação (a única linha
     * com o valor cobrado) ficam sempre.
     *
     * @param  list<array{item: array<string, mixed>, execucao: ?object}>  $linhas
     * @param  array<string, int>  $contagem
     * @return list<array{em: string, texto: string}>
     */
    private function eventos(array $linhas, array $contagem, Carbon $desde, float $cobrado, ?Carbon $encerrada): array
    {
        $eventos = [];
        $conclusao = null;

        if ($encerrada !== null && $contagem['acompanhados'] > 0) {
            $texto = 'Busca concluída: '.$contagem['prontos'].($contagem['prontos'] === 1 ? ' pronto' : ' prontos');
            // "Não entraram" é o mesmo conjunto do painel: atenção + fora da busca.
            $naoEntraram = $contagem['atencao'] + $contagem['fora'];
            if ($naoEntraram > 0) {
                $texto .= ', '.$naoEntraram.($naoEntraram === 1 ? ' não entrou' : ' não entraram');
            }
            $conclusao = ['em' => $encerrada->toIso8601String(), 'texto' => $texto];
        }

        $comExecucao = array_values(array_filter($linhas, fn (array $l) => $l['execucao'] !== null));
        usort($comExecucao, fn (array $a, array $b) => strcmp((string) $b['execucao']->created_at, (string) $a['execucao']->created_at));

        foreach ($comExecucao as $linha) {
            $item = $linha['item'];
            $numero = $item['numero_formatado'];
            $tribunal = $item['tribunal'] ?: 'tribunal';
            $devolvido = $item['valor_devolvido'] ? '; '.$this->reais((float) $item['valor_devolvido']).' devolvido' : '';
            $texto = match ($linha['execucao']->desfecho) {
                RegistroExecucaoMonitoramento::NOVIDADE, RegistroExecucaoMonitoramento::SEM_NOVIDADE => "{$numero} ({$tribunal}) pronto, ".match ((int) $item['movimentacoes']) {
                    0 => 'sem movimentações',
                    1 => 'com 1 movimentação',
                    default => 'com '.(int) $item['movimentacoes'].' movimentações',
                },
                RegistroExecucaoMonitoramento::NAO_LOCALIZADO => "{$numero} não localizado no {$tribunal}{$devolvido}",
                RegistroExecucaoMonitoramento::SEM_RESPOSTA => self::tribunalRespondeu($linha['execucao'])
                    ? "{$tribunal} não abriu {$numero} no sistema consultado; fica para a próxima verificação"
                    : "{$tribunal} não respondeu para {$numero}; fica para a próxima verificação",
                RegistroExecucaoMonitoramento::INDISPONIVEL => "{$tribunal} fora do ar; {$numero} fica para a próxima verificação",
                default => "{$numero} não verificado{$devolvido}",
            };
            $eventos[] = ['em' => Carbon::parse($linha['execucao']->created_at)->toIso8601String(), 'texto' => $texto];
        }

        $naPasta = $contagem['acompanhados'] + $contagem['ja_no_acervo'];
        $confirmacao = ['em' => $desde->toIso8601String(), 'texto' => 'Lista confirmada: '.$naPasta
            .($naPasta === 1 ? ' processo, ' : ' processos, ').$this->reais($cobrado)];

        $meio = array_slice($eventos, 0, self::EVENTOS_MAX - 1 - ($conclusao ? 1 : 0));

        return [...($conclusao ? [$conclusao] : []), ...$meio, $confirmacao];
    }

    private function reais(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    /** "Sem resposta" em que o tribunal falou (`VarreduraProcessos`, marca `tribunal_respondeu`). */
    private static function tribunalRespondeu(object $execucao): bool
    {
        return (bool) ((json_decode((string) ($execucao->detalhes ?? ''), true) ?: [])['tribunal_respondeu'] ?? false);
    }
}
