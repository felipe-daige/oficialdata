<?php

namespace App\Support\Monitoramento;

use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\SaldoTransacao;
use App\Services\AlertaCentralService;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Entitlements\EntitlementService;
use App\Services\SaldoService;
use App\Support\Dinheiro;
use App\Support\NomeFonte;
use App\Support\TelaOrigemConsulta;
use Carbon\CarbonImmutable;

/**
 * Avisos da renovação de certidões ANTES e DEPOIS de cada execução — todos no resumo das 18h,
 * nunca mensagem avulsa por certidão.
 *
 *  - Depois: o lote de renovação que terminou sem certidão nova diz o que aconteceu (a origem
 *    ainda não emitiu, devolveu a mesma certidão ou a consulta falhou). Antes disto essas
 *    execuções cobravam e ficavam caladas (lote 979, 2026-10-16).
 *  - Antes: a renovação prevista para os próximos dias, e o saldo ou o teto que não a cobre —
 *    hoje a renovação só pausa por saldo no próprio dia, já perto do vencimento.
 *
 * Spec: docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-avisos.md
 */
class AvisosRenovacao
{
    /** Bloco que não é certidão em mãos — o mesmo corte do `CertidaoRegistro`. */
    private const NAO_EMITIDA = ['INDISPONIVEL', 'NAO_ENCONTRADA', 'INDETERMINADO', 'EM ANDAMENTO'];

    private const VERBO = [
        'renovar' => 'renovar',
        'regularizar' => 'consultar de novo',
        'emitir' => 'tentar emitir de novo',
    ];

    public function __construct(
        private RenovacaoCertidao $renovacao,
        private AgendaRenovacao $agenda,
        private SaldoService $saldo,
        private EntitlementService $entitlements,
    ) {}

    /**
     * DEPOIS. Chamado por quem encerra o lote ou a última peça dele: `FecharLoteService::fechar`,
     * o fim do pedido de duas etapas e o fim da pendência retida. Espera enquanto houver peça
     * aberta, e não repete o lote que já avisou — pela certidão nova (`avisarRenovada`) ou por
     * este mesmo aviso.
     */
    public function avisarDesfecho(int $loteId): void
    {
        $lote = ConsultaLote::find($loteId);
        if ($lote === null || $lote->origem !== TelaOrigemConsulta::RENOVACAO_CERTIDAO) {
            return;
        }

        $aberto = CertidaoPedido::where('consulta_lote_id', $loteId)->whereIn('estado', CertidaoPedido::ABERTOS)->exists()
            || ConsultaPendencia::where('referencia_id', $loteId)
                ->where('tipo', ConsultaPendencia::TIPO_CONSULTA_CNPJ)
                ->where('status', ConsultaPendencia::STATUS_AGUARDANDO)
                ->exists();
        $avisado = Alerta::where('user_id', $lote->user_id)
            ->where('tipo', RenovacaoCertidao::ALERTA_RENOVADA)
            ->whereRaw("(detalhes->>'consulta_lote_id') = ?", [(string) $loteId])
            ->exists();
        if ($aberto || $avisado) {
            return;
        }

        $a = MonitoramentoConsulta::where('consulta_lote_id', $loteId)->latest('id')->first()?->assinatura;
        $chave = (string) ($a?->fontesSelecionadas()[0] ?? '');
        if ($a === null || ! $a->ehRenovacao() || $chave === '') {
            return;
        }

        [$bloco, $meta] = $this->blocoDoProduto(
            (array) (ConsultaResultado::where('consulta_lote_id', $loteId)->value('resultado_dados') ?? []),
            $chave,
        );
        $evento = match (true) {
            self::emitida($bloco) => 'mesma_certidao',
            $bloco !== null && RenovacaoCertidao::blocoSemEmissao($bloco)
                && RenovacaoCertidao::origemRespondeu($meta['status'] ?? null) => 'nao_emitida_ainda',
            default => 'falhou',
        };

        $c = $this->renovacao->certidaoDa($a);
        $nome = NomeFonte::de($chave);
        $alvo = $c !== null ? $this->renovacao->nomeDoAlvo($c) : $a->nomeDoAlvo();
        $orgao = ResultadoDetalhePresenter::ORGAO[$chave]
            ?? ResultadoDetalhePresenter::ORGAO[RenovacaoCertidao::chaveVendida($chave)]
            ?? 'A origem';
        $depois = $this->depois($a, $c);
        $pausada = $a->fresh()?->status === 'pausado';
        $devolvido = $evento === 'falhou' && $this->devolvido($loteId);

        [$titulo, $descricao] = match ($evento) {
            'nao_emitida_ainda' => [
                "{$nome} de {$alvo} ainda não emitida",
                "{$orgao} ainda não emitiu a {$nome} de {$alvo}.{$depois}",
            ],
            'mesma_certidao' => [
                "{$nome} de {$alvo} veio igual à atual",
                "{$orgao} devolveu a mesma {$nome} de {$alvo}"
                    .($c?->valida_ate !== null ? ', que vale até '.$c->valida_ate->format('d/m') : '').".{$depois}",
            ],
            default => [
                "{$nome} de {$alvo} não consultada",
                "Não conseguimos consultar a {$nome} de {$alvo} hoje"
                    .($devolvido ? ' e o valor voltou ao saldo' : '').".{$depois}",
            ],
        };

        app(AlertaCentralService::class)->registrarAlertaMonitoramento([
            'user_id' => $a->user_id,
            'tipo' => RenovacaoCertidao::ALERTA_RENOVADA,
            'severidade' => $pausada ? 'alta' : 'baixa',
            'titulo' => $titulo,
            'descricao' => $descricao,
            'participante_id' => $a->participante_id,
            'cliente_id' => $a->cliente_id,
            'dedup_extra' => 'desfecho:'.$loteId,
            'detalhes_extra' => [
                'certidao_id' => $c?->id,
                'certidao_tipo' => $chave,
                'evento' => $evento,
                'valida_ate' => $evento === 'mesma_certidao' ? $c?->valida_ate?->format('d/m/Y') : null,
                'arquivo_url' => $evento === 'mesma_certidao' && $c !== null ? $this->renovacao->urlDoPdf($c) : null,
                'consulta_lote_id' => $loteId,
                'assinatura_id' => $a->id,
                'certidao_nome' => $nome,
                'alvo_nome' => $alvo,
                'pausada' => $pausada,
                'mensagem' => match ($evento) {
                    'nao_emitida_ainda' => 'A origem ainda não emitiu.',
                    'mesma_certidao' => 'A origem devolveu a certidão atual.'
                        .($c?->valida_ate ? ' Válida até '.$c->valida_ate->format('d/m/Y').'.' : ''),
                    default => 'Não conseguimos consultar hoje.'.($devolvido ? ' O valor voltou ao saldo.' : ''),
                }.$depois,
            ],
        ]);
    }

    /**
     * ANTES. Renovações ativas previstas nos próximos `$dias` corridos: um aviso por assinatura e
     * data (reagendou, avisa de novo), e um por usuário quando o saldo ou o teto de consumo não
     * cobre a soma — esse se repete a cada dia em que continuar faltando.
     *
     * @return array{previstas:int, bloqueios:int}
     */
    public function avisarPrevistas(?int $userId = null, int $dias = 3): array
    {
        $agora = CarbonImmutable::now();
        $alertas = app(AlertaCentralService::class);
        $this->resolverPrevistasObsoletas($userId);

        $assinaturas = MonitoramentoAssinatura::query()
            ->where('modo', MonitoramentoAssinatura::MODO_VENCIMENTO)
            ->where('status', 'ativo')
            ->whereBetween('proxima_execucao_em', [$agora, $agora->addDays($dias)])
            ->when($userId, fn ($q, $id) => $q->where('user_id', $id))
            ->with(['user', 'participante', 'cliente'])
            ->orderBy('proxima_execucao_em')
            ->get();

        $porUsuario = [];
        foreach ($assinaturas as $a) {
            $chave = (string) ($a->fontesSelecionadas()[0] ?? '');
            if ($chave === '' || $a->user === null) {
                continue;
            }
            $custo = round($a->custoCiclo(), 2);
            $quando = CarbonImmutable::instance($a->proxima_execucao_em)->setTimezone('America/Sao_Paulo');
            $acao = $this->renovacao->acaoDe($a);

            $titulo = 'Vamos '.self::VERBO[$acao].' a '.NomeFonte::de($chave).' de '.$a->nomeDoAlvo()
                .' em '.$quando->format('d/m').', '
                .($custo > 0 ? 'por '.Dinheiro::brl($custo) : 'sem custo pela sua tabela de hoje').'.';
            $alertas->registrarAlertaMonitoramento([
                'user_id' => $a->user_id,
                'tipo' => RenovacaoCertidao::ALERTA_PREVISTA,
                'severidade' => 'baixa',
                'titulo' => $titulo,
                'descricao' => $titulo,
                'participante_id' => $a->participante_id,
                'cliente_id' => $a->cliente_id,
                'dedup_extra' => 'prevista:'.$a->id.':'.$quando->format('Y-m-d'),
                'detalhes_extra' => [
                    'evento' => 'prevista',
                    'acao' => $acao,
                    'assinatura_id' => $a->id,
                    'certidao_tipo' => $chave,
                    'prevista_em' => $quando->format('Y-m-d'),
                    'custo' => $custo,
                    'certidao_nome' => NomeFonte::de($chave),
                    'alvo_nome' => $a->nomeDoAlvo(),
                    'mensagem' => ucfirst(self::VERBO[$acao]).' em '.$quando->format('d/m').'. '
                        .($custo > 0 ? Dinheiro::brl($custo).' por consulta.' : 'Sem custo pela sua tabela de hoje.'),
                ],
            ]);

            $u = $porUsuario[$a->user_id] ?? ['user' => $a->user, 'soma' => 0.0, 'n' => 0, 'ate' => $quando];
            $u['soma'] += $custo;
            $u['n']++;
            $u['ate'] = $quando->max($u['ate']);
            $porUsuario[$a->user_id] = $u;
        }

        $bloqueios = 0;
        foreach ($porUsuario as $uid => $u) {
            $soma = round($u['soma'], 2);
            $falta = round($soma - $this->saldo->getBalance($u['user']), 2);
            // O freio adia (não pausa) o ciclo que passaria do teto: conta a mesma soma.
            $teto = $this->entitlements->monitoramentoCapEstourado($u['user'], $soma);
            if ($falta <= 0 && ! $teto) {
                continue;
            }

            $ate = $u['ate']->format('d/m');
            $quais = $u['n'] === 1 ? "a renovação prevista para {$ate}" : "as {$u['n']} renovações previstas até {$ate}";
            $frases = [];
            if ($falta > 0) {
                $frases[] = 'Faltam '.Dinheiro::brl($falta)." no saldo para {$quais}. Sem saldo, a renovação pausa.";
            }
            if ($teto) {
                $frases[] = "O teto de consumo do monitoramento não cobre {$quais}: o que passar dele fica adiado. "
                    .'Para renovar no prazo, aumente o teto no Monitoramento.';
            }

            $alertas->registrarAlertaMonitoramento([
                'user_id' => $uid,
                'tipo' => RenovacaoCertidao::ALERTA_PREVISTA,
                'severidade' => 'alta',
                'titulo' => $falta > 0
                    ? 'Falta saldo para as próximas renovações de certidão'
                    : 'O teto de consumo vai adiar renovações de certidão',
                'descricao' => implode(' ', $frases),
                'dedup_extra' => 'bloqueio:'.$uid.':'.$agora->setTimezone('America/Sao_Paulo')->format('Y-m-d'),
                'detalhes_extra' => [
                    'evento' => $falta > 0 ? 'falta_saldo' : 'teto',
                    'falta' => $falta > 0 ? $falta : null,
                    'soma' => $soma,
                    'prevista_em' => $u['ate']->format('Y-m-d'),
                ],
            ]);
            $bloqueios++;
        }

        return ['previstas' => $assinaturas->count(), 'bloqueios' => $bloqueios];
    }

    /** Revalida na geração E imediatamente antes do resumo: cancelamento não pode virar promessa. */
    public function resolverPrevistasObsoletas(?int $userId = null): void
    {
        $previstas = Alerta::where('tipo', RenovacaoCertidao::ALERTA_PREVISTA)
            ->where('status', 'ativo')
            ->when($userId, fn ($q, $id) => $q->where('user_id', $id))
            ->get();
        $assinaturas = MonitoramentoAssinatura::whereIn('id', $previstas->pluck('detalhes.assinatura_id')->filter()->unique())
            ->get()->keyBy('id');
        $bloqueios = $previstas->filter(fn ($a) => in_array($a->detalhes['evento'] ?? '', ['falta_saldo', 'teto'], true));
        $proximas = MonitoramentoAssinatura::whereIn('user_id', $bloqueios->pluck('user_id')->unique())
            ->where('modo', MonitoramentoAssinatura::MODO_VENCIMENTO)->where('status', 'ativo')
            ->whereBetween('proxima_execucao_em', [now(), now()->addDays(3)])
            ->with('user')->get()->groupBy('user_id');
        $resolver = [];
        foreach ($previstas as $alerta) {
            $d = (array) $alerta->detalhes;
            $obsoleta = ($d['prevista_em'] ?? '') < now('America/Sao_Paulo')->format('Y-m-d');
            if (($d['evento'] ?? null) === 'prevista' && isset($d['assinatura_id'])) {
                $a = $assinaturas->get($d['assinatura_id']);
                $obsoleta = $obsoleta || $a === null || $a->user_id !== $alerta->user_id
                    || $a->status !== 'ativo' || ! $a->ehRenovacao()
                    || $a->proxima_execucao_em === null || $a->proxima_execucao_em->isPast()
                    || $a->proxima_execucao_em->copy()->setTimezone('America/Sao_Paulo')->format('Y-m-d') !== ($d['prevista_em'] ?? null);
            } elseif (in_array($d['evento'] ?? '', ['falta_saldo', 'teto'], true)) {
                $futuras = $proximas->get($alerta->user_id, collect());
                $user = $futuras->first()?->user;
                $soma = round($futuras->sum(fn ($a) => $a->custoCiclo()), 2);
                $aindaBloqueia = $user !== null && (($d['evento'] === 'falta_saldo'
                    && $this->saldo->getBalance($user) < $soma)
                    || $this->entitlements->monitoramentoCapEstourado($user, $soma));
                $obsoleta = $obsoleta || ! $aindaBloqueia
                    || ! $alerta->created_at->copy()->setTimezone('America/Sao_Paulo')->isToday();
            }
            if ($obsoleta) {
                $resolver[] = $alerta->id;
            }
        }
        if ($resolver !== []) {
            Alerta::whereIn('id', $resolver)->update(['status' => 'resolvido', 'resolvido_em' => now()]);
        }
    }

    /**
     * " Tentamos de novo em dd/mm." — ou o fim, quando esta foi a última tentativa: a próxima
     * execução não deve esperar para pausar, nem prometer outra tentativa.
     */
    private function depois(MonitoramentoAssinatura $a, ?Certidao $c): string
    {
        $a = $a->fresh() ?? $a;
        if ($a->status !== 'ativo') {
            return '';
        }

        $max = (int) config('certidoes.renovacao.max_tentativas', 3);
        $feitas = $a->consultas()->where('created_at', '>=', $a->tentativas_desde ?? $a->created_at)->count();
        if ($feitas >= $max) {
            $a->pausar('falhas');

            return " {$max}ª tentativa sem certidão nova. A renovação fica pausada; religue para tentar novamente.";
        }

        // O executor grava a rede de segurança logo DEPOIS do disparo; o lote que fecha antes
        // disso ainda vê a data de agora.
        $proxima = $a->proxima_execucao_em !== null && $a->proxima_execucao_em->isFuture()
            ? CarbonImmutable::instance($a->proxima_execucao_em)
            : ($c === null ? $this->agenda->proximaTentativaEmissao() : $this->agenda->proximoDiaUtil());

        return ' Tentamos de novo em '.$proxima->setTimezone('America/Sao_Paulo')->format('d/m').'.';
    }

    /** O valor desta execução voltou: estorno do fechamento, do pedido de duas etapas ou da pendência. */
    private function devolvido(int $loteId): bool
    {
        $pedidos = CertidaoPedido::where('consulta_lote_id', $loteId)->pluck('id');

        return SaldoTransacao::where('type', 'consulta_refund')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('source_type', ConsultaLote::class)->where('source_id', $loteId))
                ->orWhere(fn ($q) => $q->where('source_type', CertidaoPedido::class)->whereIn('source_id', $pedidos)))
            ->exists();
    }

    /**
     * O bloco do produto no resultado — pela chave vendida ou pela que rodou (caminho direto).
     *
     * @return array{0: ?array, 1: array}
     */
    private function blocoDoProduto(array $dados, string $chave): array
    {
        foreach (RenovacaoCertidao::chavesDoProduto($chave) as $k) {
            if (is_array($dados[$k] ?? null)) {
                return [$dados[$k], (array) ($dados['_fontes_meta'][$k] ?? [])];
            }
        }

        return [null, []];
    }

    private static function emitida(?array $bloco): bool
    {
        $status = strtoupper(trim((string) ($bloco['status'] ?? '')));

        return $status !== ''
            && ! in_array($status, self::NAO_EMITIDA, true)
            && ($bloco['status_consulta'] ?? null) !== 'INDISPONIVEL';
    }
}
