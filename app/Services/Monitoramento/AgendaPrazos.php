<?php

namespace App\Services\Monitoramento;

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Agenda do advogado: prazos que começam a correr e audiências marcadas.
 *
 * As duas fontes já existem e não custam nada a mais:
 *  - `processo_movimentacoes.prazo_inicio_em` — extraído do teor pelo `ClassificadorMovimentacao`,
 *    por duas vias de intimação: o `Data da Publicação:` do DJE, que é **futuro** em relação à
 *    movimentação (dá para avisar ANTES de o prazo começar), e o decurso da leitura no portal
 *    eletrônico (`Contagem de Prazo do Ato`), cuja data é a da própria movimentação e portanto
 *    nunca permite véspera. `origem()` é o que traduz as duas na tela.
 *  - `extras.audiencias` — data marcada pelo tribunal. Raro no corpus (1/201), e o compromisso
 *    mais caro de perder.
 *
 * ⚠️ **`prazo_inicio_em` é quando o prazo COMEÇA, não quando vence.** Chamar de "vencimento" seria
 * erro material com consequência real. Contar o prazo final exige regra por tipo de ato e por rito
 * — é outro produto, com risco jurídico próprio. Esta camada mostra o que a fonte sustenta.
 *
 * Spec: docs/verticais/advocacia/feats/agenda-de-prazos.md
 */
class AgendaPrazos
{
    /** Janela padrão para a frente, em dias. */
    public const DIAS_ADIANTE = 90;

    /**
     * Quantos dias para trás a agenda ainda mostra.
     *
     * Mantém datas anteriores acessíveis. Esta janela de leitura não determina se um prazo
     * continua em curso ou terminou: a agenda conhece o início, não calcula o vencimento.
     */
    public const DIAS_ATRAS = 14;

    public const TIPO_PRAZO = 'prazo';

    public const TIPO_AUDIENCIA = 'audiencia';

    /** Cores dos dois tipos — hex inline por regra dura do design system. */
    public const CORES = [
        self::TIPO_PRAZO => '#b45309',
        self::TIPO_AUDIENCIA => '#7c3aed',
    ];

    /**
     * Compromissos do usuário, do mais próximo ao mais distante.
     *
     * @return Collection<int, array<string,mixed>>
     */
    public function montar(int $userId, ?Carbon $de = null, ?Carbon $ate = null): Collection
    {
        $de ??= now()->subDays(self::DIAS_ATRAS)->startOfDay();
        $ate ??= now()->addDays(self::DIAS_ADIANTE)->endOfDay();

        $compromissos = $this->prazos($userId, $de, $ate)
            ->concat($this->audiencias($userId, $de, $ate))
            ->sortBy(fn (array $c) => $c['data']->format('Y-m-d').$c['titulo'])
            ->values();

        return $this->comParte($compromissos);
    }

    /**
     * Carimba DE QUEM é cada compromisso.
     *
     * Número de processo não identifica ninguém: o advogado lê a agenda pensando em cliente, e uma
     * lista de CNJ obriga a abrir processo por processo só para saber de quem é o prazo — que é
     * exatamente o trabalho que esta tela existe para eliminar.
     *
     * Resolvido aqui e não no `select` de cada fonte: são duas queries para a agenda inteira, e
     * `prazos()` (join SQL) e `audiencias()` (leitura de jsonb) precisariam de duas implementações
     * diferentes do mesmo `COALESCE`.
     *
     * @param  Collection<int, array<string,mixed>>  $compromissos
     * @return Collection<int, array<string,mixed>>
     */
    private function comParte(Collection $compromissos): Collection
    {
        $clientes = $this->nomes(Cliente::class, $compromissos->pluck('cliente_id'));
        $participantes = $this->nomes(Participante::class, $compromissos->pluck('participante_id'));

        return $compromissos->map(function (array $c) use ($clientes, $participantes) {
            // Cliente vence participante — é o vínculo que o usuário escolheu, e a mesma
            // precedência do digest (`MonitoramentoDigestNotification::nomeDaParte`). Divergir
            // faria a tela e o e-mail nomearem donos diferentes para o mesmo prazo.
            $c['parte'] = $clientes[$c['cliente_id'] ?? null]
                ?? $participantes[$c['participante_id'] ?? null]
                // Processo capturado por número avulso não tem parte no cadastro e continua
                // precisando aparecer. Balde nomeado é melhor que linha órfã.
                ?? 'Sem cliente vinculado';

            return $c;
        });
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return array<int, string>
     */
    private function nomes(string $modelo, Collection $ids): array
    {
        $ids = $ids->filter()->unique()->all();

        if ($ids === []) {
            return [];
        }

        return $modelo::whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn ($p) => [
                $p->id => trim((string) ($p->nome ?? '')) ?: (trim((string) ($p->razao_social ?? '')) ?: (string) $p->documento),
            ])
            ->all();
    }

    /**
     * Prazos que começam a correr AMANHÃ e ainda não foram avisados.
     *
     * O aviso de véspera existe porque `prazo_inicio_em` é a única data FUTURA que esta fonte
     * entrega: dá para avisar antes, e avisar depois de o prazo já estar correndo é entregar
     * menos um dia útil. Um dia de antecedência e não três — a publicação costuma ser conhecida
     * com pouca folga, e antecipar mais só produziria aviso sobre prazo que ainda pode mudar.
     *
     * Sai pelo DIGEST, nunca como e-mail solto: o digest é o canal do que é importante e não é
     * emergência, e um segundo e-mail diário por prazo desfaria o agrupamento que a feature 9
     * existe para garantir.
     *
     * `vespera_avisada_em` é a guarda, não a data: se o digest rodar duas vezes no mesmo dia, o
     * usuário recebe o aviso uma vez só.
     *
     * @return Collection<int, array<string,mixed>> uma entrada por movimentação, com `user_id`
     */
    public function vesperas(?int $userId = null, ?Carbon $dia = null): Collection
    {
        $alvo = ($dia ?? now()->addDay())->toDateString();

        return ProcessoMovimentacao::query()
            ->join('processos', 'processos.id', '=', 'processo_movimentacoes.processo_id')
            ->whereDate('processo_movimentacoes.prazo_inicio_em', $alvo)
            ->whereNull('processo_movimentacoes.vespera_avisada_em')
            // Processo que saiu do monitoramento não gera aviso: o usuário deixou de pagar por
            // aquele feito, e continuar avisando seria entregar de graça o que se cobra.
            ->where('processos.monitorado', true)
            ->when($userId, fn ($q, $id) => $q->where('processos.user_id', $id))
            ->orderBy('processos.user_id')
            ->select([
                'processo_movimentacoes.id',
                'processo_movimentacoes.prazo_inicio_em',
                'processo_movimentacoes.texto',
                'processos.user_id',
                'processos.id as processo_id',
                'processos.numero_formatado',
                'processos.numero_cnj',
                'processos.classe',
                'processos.cliente_id',
                'processos.participante_id',
            ])
            ->get()
            ->map(fn ($linha) => [
                'id' => $linha->id,
                'user_id' => $linha->user_id,
                'data' => Carbon::parse($linha->prazo_inicio_em),
                'processo' => $linha->numero_formatado ?: $linha->numero_cnj,
                'processo_id' => $linha->processo_id,
                'classe' => $linha->classe,
                'cliente_id' => $linha->cliente_id,
                'participante_id' => $linha->participante_id,
                'detalhe' => $this->origem((string) $linha->texto),
            ]);
    }

    /**
     * O que a tela precisa dizer ANTES de qualquer rolagem.
     *
     * A agenda abre com 14 dias de passado (prazo em curso não pode sumir), e sem estes números o
     * próximo compromisso ficava atrás de tudo que já começou — o usuário rolava a página inteira
     * para descobrir o que vem primeiro, que é a única pergunta que ele traz para cá.
     *
     * @param  Collection<int, array<string,mixed>>  $compromissos  já ordenados por data
     * @return array{proximo: ?array<string,mixed>, em_curso: int, esta_semana: int, em_30_dias: int, audiencias: int}
     */
    public function resumo(Collection $compromissos): array
    {
        $hoje = now()->startOfDay();
        $fimDaSemana = $hoje->copy()->endOfWeek();
        $em30 = $hoje->copy()->addDays(30)->endOfDay();

        $futuros = $compromissos->filter(fn (array $c) => $c['data']->gte($hoje));

        return [
            // A coleção chega ordenada por data, então o primeiro futuro É o próximo.
            'proximo' => $futuros->first(),
            'em_curso' => $compromissos->count() - $futuros->count(),
            'esta_semana' => $futuros->filter(fn (array $c) => $c['data']->lte($fimDaSemana))->count(),
            'em_30_dias' => $futuros->filter(fn (array $c) => $c['data']->lte($em30))->count(),
            'audiencias' => $futuros->where('tipo', self::TIPO_AUDIENCIA)->count(),
        ];
    }

    /** Agrupa por semana (segunda a domingo) — é como o escritório organiza a pauta. */
    public function porSemana(Collection $compromissos): array
    {
        return $compromissos
            ->groupBy(fn (array $c) => $c['data']->copy()->startOfWeek()->format('Y-m-d'))
            ->map(fn (Collection $itens, string $inicio) => [
                'inicio' => Carbon::parse($inicio),
                'fim' => Carbon::parse($inicio)->endOfWeek(),
                'itens' => $itens->values(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array<string,mixed>>
     */
    private function prazos(int $userId, Carbon $de, Carbon $ate): Collection
    {
        return ProcessoMovimentacao::query()
            ->join('processos', 'processos.id', '=', 'processo_movimentacoes.processo_id')
            ->where('processos.user_id', $userId)
            // Join cru não passa pelo scope global de `Processo`: sem isto o prazo do processo
            // arquivado (cadastro excluído ou o próprio processo excluído) seguia na agenda.
            ->whereNull('processos.arquivado_em')
            ->whereNotNull('processo_movimentacoes.prazo_inicio_em')
            ->whereBetween('processo_movimentacoes.prazo_inicio_em', [$de->toDateString(), $ate->toDateString()])
            ->orderBy('processo_movimentacoes.prazo_inicio_em')
            ->select([
                'processo_movimentacoes.id',
                'processo_movimentacoes.prazo_inicio_em',
                'processo_movimentacoes.texto',
                'processos.id as processo_id',
                'processos.numero_formatado',
                'processos.numero_cnj',
                'processos.classe',
                'processos.monitorado',
                'processos.ultima_verificacao_em',
                'processos.cliente_id',
                'processos.participante_id',
            ])
            ->get()
            ->map(fn ($linha) => [
                'tipo' => self::TIPO_PRAZO,
                // `uid` estável entre requisições: sem ele o cliente de calendário cria um evento
                // novo a cada sync e o advogado acaba com a mesma data cinco vezes na agenda.
                'uid' => 'prazo-'.$linha->id,
                'data' => Carbon::parse($linha->prazo_inicio_em),
                // "começa a correr", nunca "vence" — ver o aviso na doc da classe.
                'titulo' => 'Prazo começa a correr: '.($linha->numero_formatado ?: $linha->numero_cnj),
                // `acao` é o `titulo` SEM o número: na tela o número tem lugar próprio, e repetir
                // dentro do título gastaria a linha que o nome da parte precisa ocupar. O `titulo`
                // continua completo porque no `.ics` ele viaja sozinho, sem colunas ao redor.
                'acao' => 'Prazo começa a correr',
                'detalhe' => $this->origem((string) $linha->texto),
                'processo_id' => $linha->processo_id,
                'processo' => $linha->numero_formatado ?: $linha->numero_cnj,
                'classe' => $linha->classe,
                'cor' => self::CORES[self::TIPO_PRAZO],
                'cliente_id' => $linha->cliente_id,
                'participante_id' => $linha->participante_id,
                ...$this->cobertura((bool) $linha->monitorado, $linha->ultima_verificacao_em),
            ]);
    }

    /**
     * Por qual via a parte foi intimada — é o que explica a data ao advogado.
     *
     * O `rotulo` não serve aqui: ele é a chave de classificação (minúsculo, sem acento, até 150
     * caracteres) e na certidão de não leitura é um blob que ocupa a linha inteira da agenda.
     *
     * Espelha `ClassificadorMovimentacao::dataInicioPrazo()` na MESMA ordem de precedência —
     * publicação primeiro. Divergir daqui faria o rótulo mentir sobre a origem da data.
     */
    public function origem(string $texto): string
    {
        if (preg_match('/data\s+da\s+publica[cç][aã]o/ui', $texto)) {
            return 'Publicação no DJE';
        }

        if (preg_match('/contagem\s+de\s+prazo\s+do\s+ato/ui', $texto)) {
            return 'Decurso da leitura no portal eletrônico';
        }

        return 'Intimação';
    }

    /**
     * Até quando o que este item mostra vale — a diferença entre agenda e retrato antigo.
     *
     * Processo FORA do monitoramento tem a agenda congelada **por construção**: os compromissos
     * são os do snapshot da busca que o descobriu, e prazo novo nunca chega, porque ninguém está
     * relendo o tribunal. Mostrar isso liso, do lado de um item monitorado, seria vender cobertura
     * que não existe — o advogado deixa de conferir o tribunal achando que está coberto, e o
     * silêncio vira indistinguível de "nada aconteceu". É o mesmo defeito que
     * `MonitorarProcessoService::ativar()` recusa na cobertura de tribunal.
     *
     * Por isso o item continua aparecendo (o dado já foi pago na busca) mas viaja declarado.
     *
     * @return array{monitorado: bool, lido_em: ?Carbon, ressalva: ?string}
     */
    private function cobertura(bool $monitorado, mixed $ultimaVerificacao): array
    {
        $lidoEm = $ultimaVerificacao ? Carbon::parse($ultimaVerificacao) : null;

        return [
            'monitorado' => $monitorado,
            'lido_em' => $lidoEm,
            // Uma frase só, e ela precisa dizer a CONSEQUÊNCIA ("não recebe atualização"), não o
            // estado ("não monitorado"): o estado o selo já diz, e é a consequência que faz o
            // advogado agir.
            'ressalva' => $monitorado
                ? null
                : 'Processo fora do monitoramento: dados da leitura de '
                    .($lidoEm?->format('d/m/Y') ?? 'quando foi buscado')
                    .'. Movimentações novas não são verificadas, ative o monitoramento para '
                    .'receber atualizações e o aviso de véspera.',
        ];
    }

    /**
     * Audiências vêm de `extras`, não de tabela: são poucas e chegam prontas na mesma resposta paga.
     *
     * @return Collection<int, array<string,mixed>>
     */
    public function audiencias(int $userId, Carbon $de, Carbon $ate, bool $estudio = false, ?int $processo = null): Collection
    {
        $processos = Processo::where('user_id', $userId)
            ->when($estudio, fn ($q) => $q->whereNull('excluido_em'))
            ->when($processo, fn ($q) => $q->whereKey($processo))
            ->whereRaw("jsonb_typeof(extras->'audiencias') = 'array' and extras->'audiencias' <> '[]'::jsonb")
            ->select(['id', 'numero_formatado', 'numero_cnj', 'classe',
                'monitorado', 'ultima_verificacao_em', 'cliente_id', 'participante_id'])
            ->selectRaw("jsonb_build_object('audiencias', extras->'audiencias') as extras")->get();

        $itens = collect();

        foreach ($processos as $processo) {
            foreach ((array) ($processo->extras['audiencias'] ?? []) as $i => $audiencia) {
                if (! is_array($audiencia)) {
                    continue;
                }

                $data = $this->data($audiencia['data'] ?? null);

                if ($data === null || $data->lt($de) || $data->gt($ate)) {
                    continue;
                }

                $situacao = trim((string) ($audiencia['situacao'] ?? ''));

                // Audiência já realizada ou cancelada não é compromisso — é histórico, e a linha
                // do tempo já a mostra. Agenda que lista o que passou vira lista de ruído.
                if (in_array(mb_strtolower($situacao), ['realizada', 'cancelada', 'redesignada'], true)) {
                    continue;
                }

                $tipo = trim((string) ($audiencia['audiencia'] ?? '')) ?: 'Audiência';

                $itens->push([
                    'tipo' => self::TIPO_AUDIENCIA,
                    // Índice no array entra no UID: o mesmo processo pode ter duas audiências, e
                    // sem ele o segundo evento sobrescreveria o primeiro no calendário.
                    'uid' => 'audiencia-'.$processo->id.'-'.$i,
                    'data' => $data,
                    'titulo' => 'Audiência de '.$tipo.' - '.($processo->numero_formatado ?: $processo->numero_cnj),
                    'acao' => 'Audiência de '.$tipo,
                    'detalhe' => $situacao !== '' ? $situacao : 'Marcada',
                    'processo_id' => $processo->id,
                    'processo' => $processo->numero_formatado ?: $processo->numero_cnj,
                    'classe' => $processo->classe,
                    'cor' => self::CORES[self::TIPO_AUDIENCIA],
                    'cliente_id' => $processo->cliente_id,
                    'participante_id' => $processo->participante_id,
                    ...$this->cobertura((bool) $processo->monitorado, $processo->ultima_verificacao_em),
                ]);
            }
        }

        return $itens;
    }

    /** Data no formato do e-SAJ (`dd/mm/aaaa`), tolerante a lixo. */
    private function data(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('d/m/Y', trim($valor))->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
