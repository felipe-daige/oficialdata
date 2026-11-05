<?php

namespace App\Services\Analista;

use App\Models\EventoUso;
use App\Models\ParecerUso;
use App\Models\UsuarioEstado;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Escolhe e redige as recomendações que CHEGAM ao dono do produto (resumo das 08:00 e aviso imediato).
 *
 * 🔴 Os tetos são limite, não meta: 2 por resumo, 3 por dia somando os dois canais, 1 aviso imediato
 * por hora (`config/analista.php`). Aviso que vira rotina é aviso que ninguém lê. 🔴 `ativo` nunca
 * entra (a ação dele é "não mexer" e a prioridade dele é a maior da base). 🔴 A ordem é DENTRO do
 * estado: o melhor de cada estado, em rodízio, nunca uma fila global, que esconderia
 * `uma_vez_e_sumiu` (prioridade zerada, melhor alvo de crédito).
 *
 * Nada aqui envia: quem chama manda o texto e SÓ ENTÃO chama {@see self::marcarAvisados()}.
 */
class AvisoAnalista
{
    private const FUSO = 'America/Sao_Paulo';

    private const ORDEM_ESTADOS = [
        UsuarioEstado::PAROU_POS_FALHA,
        UsuarioEstado::PAGOU_SALDO_PARADO,
        UsuarioEstado::UMA_VEZ_E_SUMIU,
        UsuarioEstado::NUNCA_RODOU,
    ];

    private const ROTULO = [
        UsuarioEstado::PAROU_POS_FALHA => 'Parou após falha',
        UsuarioEstado::PAGOU_SALDO_PARADO => 'Pagou e o saldo parou',
        UsuarioEstado::UMA_VEZ_E_SUMIU => 'Usou uma vez e sumiu',
        UsuarioEstado::NUNCA_RODOU => 'Nunca rodou',
    ];

    private const ACAO = [
        ParecerUso::ACAO_CREDITO => 'crédito de campanha',
        ParecerUso::ACAO_CONVERSA => 'conversa',
        ParecerUso::ACAO_CONSERTO => 'conserto nosso',
        ParecerUso::ACAO_NENHUMA => 'nenhuma ação',
    ];

    /** Quantas recomendações ainda cabem hoje (dia de São Paulo). */
    public function saldoDoDia(?CarbonImmutable $agora = null): int
    {
        $agora = ($agora ?? CarbonImmutable::now(self::FUSO))->setTimezone(self::FUSO);
        $ja = ParecerUso::where('avisado_em', '>=', $agora->startOfDay()->utc())->count();

        return max(0, (int) config('analista.recomendacoes_dia') - $ja);
    }

    /** @return Collection<int, ParecerUso> até `analista.recomendacoes_resumo`, sem passar do teto do dia */
    public function paraOResumo(?CarbonImmutable $agora = null): Collection
    {
        $agora = $agora ?? CarbonImmutable::now(self::FUSO);
        $limite = min((int) config('analista.recomendacoes_resumo'), $this->saldoDoDia($agora));

        return $limite > 0 ? $this->escolher($this->pendentes(), $limite, $agora) : collect();
    }

    /**
     * O aviso imediato: no máximo um por hora e dentro do teto do dia, só da classe quente.
     *
     * @return Collection<int, ParecerUso> vazia ou com um parecer
     */
    public function paraAvisoImediato(?CarbonImmutable $agora = null): Collection
    {
        $agora = $agora ?? CarbonImmutable::now(self::FUSO);
        $horaOcupada = ParecerUso::where('avisado_em', '>', $agora->subHour()->utc())->exists();
        if ($horaOcupada || $this->saldoDoDia($agora) < 1) {
            return collect();
        }

        $quentes = $this->pendentes()->filter(fn (ParecerUso $p) => $this->quente($p, $agora));

        return $this->escolher($quentes, 1, $agora);
    }

    /** @param iterable<ParecerUso> $pareceres */
    public function marcarAvisados(iterable $pareceres, ?CarbonImmutable $agora = null): void
    {
        $ids = collect($pareceres)->pluck('id')->all();
        if ($ids !== []) {
            ParecerUso::whereIn('id', $ids)->whereNull('avisado_em')->update(['avisado_em' => $agora ?? now()]);
        }
    }

    /** Uma linha, sem emoji: estado, e-mail, diagnóstico, ação e a ficha. */
    public function linha(ParecerUso $p): string
    {
        $diagnostico = $this->primeiraFrase((string) $p->texto);
        $acao = self::ACAO[$p->acao_proposta] ?? (string) $p->acao_proposta;
        if ($p->acao_proposta === ParecerUso::ACAO_CREDITO && $p->valor_proposto > 0) {
            $acao .= ' de R$ '.number_format($p->valor_proposto, 2, ',', '.');
        }

        return (self::ROTULO[$p->estado] ?? $p->estado).' - '.($p->user->email ?? "usuário {$p->user_id}")
            .': '.$diagnostico.' Proposta: '.$acao.'. '.url("/app/admin/analista/{$p->user_id}");
    }

    /** O texto do aviso imediato (uma recomendação só). */
    public function textoImediato(ParecerUso $p): string
    {
        return "*OficialData - recomendação do analista*\n".$this->linha($p);
    }

    /**
     * Pareceres que podem ser citados: pendentes, ainda não avisados, de quem continua no estado do
     * parecer e esse estado não é `ativo`. Parecer de estado que a pessoa já deixou é velho.
     *
     * @return Collection<int, ParecerUso>
     */
    private function pendentes(): Collection
    {
        return ParecerUso::query()
            ->where('decisao', ParecerUso::PENDENTE)->whereNull('avisado_em')
            ->where('estado', '!=', UsuarioEstado::ATIVO)
            ->whereIn('estado', self::ORDEM_ESTADOS)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('usuario_estados as e')
                ->whereColumn('e.user_id', 'pareceres_uso.user_id')->whereColumn('e.estado', 'pareceres_uso.estado')
                ->whereNull('e.saiu_em'))
            ->with('user')
            ->get()
            ->each(fn (ParecerUso $p) => $p->setAttribute('prioridade_estado', (int) UsuarioEstado::where('user_id', $p->user_id)
                ->where('estado', $p->estado)->whereNull('saiu_em')->value('prioridade')));
    }

    /** Melhor de cada estado, em rodízio (o ponto de partida gira por dia), até `$limite`. */
    private function escolher(Collection $pareceres, int $limite, CarbonImmutable $agora): Collection
    {
        $filas = collect(self::ORDEM_ESTADOS)->mapWithKeys(fn ($estado) => [
            $estado => $pareceres->where('estado', $estado)
                ->sortByDesc(fn ($p) => [$p->prioridade_estado, $p->id])->values(),
        ])->filter(fn ($fila) => $fila->isNotEmpty());

        $estados = $filas->keys()->values();
        if ($estados->isEmpty()) {
            return collect();
        }

        $inicio = $agora->dayOfYear % $estados->count();
        $ordem = $estados->slice($inicio)->merge($estados->slice(0, $inicio))->values();

        $escolhidos = collect();
        for ($rodada = 0; $escolhidos->count() < $limite; $rodada++) {
            $achou = false;
            foreach ($ordem as $estado) {
                $p = $filas[$estado][$rodada] ?? null;
                if ($p !== null && $escolhidos->count() < $limite) {
                    $escolhidos->push($p);
                    $achou = true;
                }
            }
            if (! $achou) {
                break;
            }
        }

        return $escolhidos->values();
    }

    /**
     * Classe quente, e só ela: desistência no preço nas últimas 6 horas, ou pagante que acabou de
     * parar (entrou no estado há menos de 6 horas).
     */
    private function quente(ParecerUso $p, CarbonImmutable $agora): bool
    {
        $corte = $agora->subHours(6)->utc();

        if (EventoUso::where('user_id', $p->user_id)->where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->where('criado_em', '>=', $corte)->exists()) {
            return true;
        }

        $estado = UsuarioEstado::where('user_id', $p->user_id)->where('estado', $p->estado)->whereNull('saiu_em')->first();

        return $estado !== null && $estado->entrou_em >= $corte
            && (float) ($estado->motivo['total_pago'] ?? 0) > 0;
    }

    private function primeiraFrase(string $texto): string
    {
        $texto = trim((string) preg_replace('/\s+/', ' ', $texto));
        if (preg_match('/^(.+?[.!?])(\s|$)/u', $texto, $m)) {
            $texto = $m[1];
        }

        return mb_strlen($texto) > 160 ? rtrim(mb_substr($texto, 0, 157)).'...' : $texto;
    }
}
