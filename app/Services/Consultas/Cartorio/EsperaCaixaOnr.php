<?php

namespace App\Services\Consultas\Cartorio;

use App\Jobs\AvisarPortaAdminJob;
use App\Models\CertidaoPedido;
use App\Models\PesquisaPreviaPedido;
use App\Services\Provedores\SaldoProvedorService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pedido de cartório pago pelo cliente e parado por falta de crédito NOSSO no ONR.
 *
 * Decisão do Felipe (10/12/2026), que substitui a recusa antes do clique de 25/09/2026 nos produtos
 * que já sabem esperar: o cliente compra normalmente, o pedido fica de pé, o robô retoma a cada
 * 15 min ({@see \App\Console\Commands\RetomarEsperaCaixaOnrCommand}) e o admin é avisado no WhatsApp,
 * porque só ele compra crédito. Passado o prazo (24 h), o pedido falha e o valor volta ao cliente.
 *
 * O cliente nunca lê sobre o nosso crédito: o card diz que o pedido foi recebido e que o cartório
 * está processando. A espera mora na `correlacao` do pedido, na chave {@see self::CHAVE}.
 */
class EsperaCaixaOnr
{
    public const CHAVE = 'caixa_espera';

    public const RETENTAR_MINUTOS = 15;

    public const LEMBRETE_ANTES_HORAS = 2;

    /** Aviso de "começou a faltar": um a cada meia hora, com todos os que esperam. */
    private const AVISO_ENTRADA_MINUTOS = 30;

    /** Enquanto houver pedido esperando, o admin é lembrado a cada 3 h. */
    private const AVISO_PERIODICO_HORAS = 3;

    public static function horas(): int
    {
        return max(0, (int) config('rpa.onr.espera_caixa_horas', 24));
    }

    /**
     * Esta venda espera o crédito em vez de ser recusada? Só os produtos que sabem esperar, e só pelo
     * caminho próprio (o da revenda tem a fila de crédito dela, `FilaCreditoService`).
     */
    public static function cobre(string $chaveFonte): bool
    {
        if (self::horas() === 0) {
            return false;
        }

        return match ($chaveFonte) {
            'registradores_matricula', 'registradores_matricula_direta' => (bool) config('consultas.registradores.direta.protocolo.matricula', false),
            'registradores_certidao', 'registradores_certidao_direta' => (bool) config('consultas.registradores.direta.protocolo.certidao', false),
            // Pesquisa prévia (e a nacional, que abre um lote de prévia por estado): fila própria, ver
            // ProcessarPesquisaPreviaRpaJob. Relatório de bens NÃO: monta o PDF sem esperar a prévia.
            'pesquisa_previa_bens' => true,
            // Produtos com envio próprio (certidões por tipo, qualificada, monitor, e-Protocolo).
            default => self::enviavelDoTipo($chaveFonte) !== null,
        };
    }

    /**
     * Produtos que confirmam e depois ENVIAM pelo robô (`enviar()` em `preparacao`): estado de envio, quem
     * envia, quem devolve sem ato (`estornarSemAto`), onde está o valor e o nome que o admin lê.
     *
     * @return array{estado: string, fase: string, robo: class-string, pedidos: class-string, valor: string, nome: string}|null
     */
    public static function enviavelDoTipo(string $tipo): ?array
    {
        if (in_array($tipo, CertidaoRiTipoPedido::tipos(), true)) {
            return ['estado' => CertidaoRiTipoPedido::ENVIANDO, 'fase' => 'ctipo_fase', 'robo' => CertidaoRiTipoRobo::class,
                'pedidos' => CertidaoRiTipoPedido::class, 'valor' => 'cotacao.emolumento',
                'nome' => (string) (\App\Support\Onr\CertidoesRiTipo::produto($tipo)['nome'] ?? 'certidão do imóvel')];
        }

        return match ($tipo) {
            PesquisaQualificada::TIPO => ['estado' => PesquisaQualificada::ENVIANDO, 'fase' => 'qualif_fase', 'robo' => PesquisaQualificadaRobo::class,
                'pedidos' => PesquisaQualificada::class, 'valor' => 'cotacao.total', 'nome' => 'pesquisa qualificada'],
            MonitorRegistral::TIPO => ['estado' => MonitorRegistral::ENVIANDO, 'fase' => 'mr_fase', 'robo' => MonitorRegistralRobo::class,
                'pedidos' => MonitorRegistral::class, 'valor' => 'cotacao.valor', 'nome' => 'monitor registral'],
            EProtocolo::TIPO => ['estado' => EProtocolo::ENVIANDO, 'fase' => 'ep_fase', 'robo' => EProtocoloRobo::class,
                'pedidos' => EProtocolo::class, 'valor' => 'cotacao.valor', 'nome' => 'e-Protocolo'],
            default => null,
        };
    }

    /** O pedido de produto com envio que está em envio agora (e por isso pode esperar ou ser retomado). */
    public static function enviavel(CertidaoPedido $p): ?array
    {
        $e = self::enviavelDoTipo((string) $p->tipo);

        return $e !== null && $p->estado === $e['estado'] ? $e : null;
    }

    /**
     * Para o `enviar()` dos produtos com envio, quando o caixa não cobre: espera (`true`) ou não espera,
     * porque a espera está desligada ou venceu (`false`: quem chamou avisa a recusa e devolve).
     */
    public function esperarOuVencer(CertidaoPedido $p, float $valor): bool
    {
        $e = self::enviavelDoTipo((string) $p->tipo);
        if ($e === null || ! self::cobre((string) $p->tipo)) {
            return false;
        }
        if ($this->esperar($p, $e['nome'], $valor)) {
            return true;
        }
        $this->encerrar($p, 'vencida');

        return false;
    }

    /** Crédito voltou e o ato vai sair: fecha a espera (reabre com o prazo original se o portal recusar). */
    public function retomando(CertidaoPedido $p): void
    {
        if (self::aguardando($p)) {
            $this->encerrar($p, 'retomado');
        }
    }

    public static function aguardando(CertidaoPedido $p): bool
    {
        $e = (array) (((array) $p->correlacao)[self::CHAVE] ?? []);

        return isset($e['desde']) && ! isset($e['saiu_em']);
    }

    public static function venceEm(CertidaoPedido $p): ?Carbon
    {
        $v = ((array) $p->correlacao)[self::CHAVE]['vence_em'] ?? null;

        return $v ? Carbon::parse($v) : null;
    }

    /**
     * Marca o pedido esperando (ou mantém a espera que já existe) e avisa o admin. Devolve `false`
     * quando o prazo já venceu: aí quem chamou encerra o pedido com devolução.
     */
    public function esperar(CertidaoPedido $pedido, string $produto, float $emolumento): bool
    {
        $novo = false;
        $p = DB::transaction(function () use ($pedido, $produto, $emolumento, &$novo) {
            $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            // Retomada que o portal recusou por saldo de novo: reabre a MESMA espera, com o prazo original.
            if (($c[self::CHAVE]['desfecho'] ?? null) === 'retomado') {
                unset($c[self::CHAVE]['saiu_em'], $c[self::CHAVE]['desfecho']);
            }
            if (! isset($c[self::CHAVE]['desde']) || isset($c[self::CHAVE]['saiu_em'])) {
                $agora = now();
                $c[self::CHAVE] = ['desde' => $agora->toIso8601String(), 'vence_em' => $agora->copy()->addHours(self::horas())->toIso8601String(),
                    'produto' => $produto, 'emolumento' => round($emolumento, 2)];
                $novo = true;
            }
            $c[self::CHAVE]['proxima_em'] = now()->addMinutes(self::RETENTAR_MINUTOS)->toIso8601String();
            $c[self::CHAVE]['tentativas'] = (int) ($c[self::CHAVE]['tentativas'] ?? 0) + ($novo ? 0 : 1);
            $p->update(['correlacao' => $c]);

            return $p;
        });
        $pedido->setRawAttributes($p->getAttributes(), true);

        if ($novo) {
            Log::warning('Cartório: pedido pago esperando crédito no ONR', ['pedido' => $p->id, 'produto' => $produto, 'emolumento' => $emolumento]);
            $this->avisarEntrada();
        }

        return now()->lt(self::venceEm($p));
    }

    /** "Começou a faltar": resumo de tudo que espera, no máximo um a cada meia hora. */
    public function avisarEntrada(): void
    {
        if (Cache::add('onr:espera-caixa:aviso-entrada', 1, now()->addMinutes(self::AVISO_ENTRADA_MINUTOS))) {
            $this->avisarResumo('URGENTE: crédito do ONR não cobre pedido de cartório já pago pelo cliente.');
            Cache::put('onr:espera-caixa:aviso-periodico', 1, now()->addHours(self::AVISO_PERIODICO_HORAS));
        }
    }

    /**
     * Pesquisas prévias esperando crédito: na fila da conta, sem tocar o portal, recusadas por saldo
     * (`ProcessarPesquisaPreviaRpaJob`). Vivem em `pesquisa_previa_pedidos`, não em `certidao_pedidos`.
     */
    public function previasEsperando(bool $comSaldoIlegivel = false)
    {
        return PesquisaPreviaPedido::query()
            ->where('estado', PesquisaPreviaPedido::ENFILEIRADO)->whereNull('protocolo')
            ->whereIn('erro->codigo', $comSaldoIlegivel ? ['SEM_SALDO', 'SALDO_ILEGIVEL'] : ['SEM_SALDO'])->orderBy('id')->get();
    }

    public static function venceEmPrevia(PesquisaPreviaPedido $p): Carbon
    {
        return Carbon::parse($p->created_at)->addHours(max(1, self::horas()));
    }

    /** Fim da espera: o ato saiu, ou o pedido foi encerrado. A história fica no pedido. */
    public function encerrar(CertidaoPedido $pedido, string $desfecho): void
    {
        DB::transaction(function () use ($pedido, $desfecho) {
            $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            if (! isset($c[self::CHAVE]['desde']) || isset($c[self::CHAVE]['saiu_em'])) {
                return;
            }
            $c[self::CHAVE]['saiu_em'] = now()->toIso8601String();
            $c[self::CHAVE]['desfecho'] = $desfecho;
            $p->update(['correlacao' => $c]);
            $pedido->setRawAttributes($p->getAttributes(), true);
        });
    }

    /** Pedidos esperando agora, do mais antigo ao mais novo. */
    public function pendentes()
    {
        return CertidaoPedido::query()
            ->whereNotNull('correlacao->'.self::CHAVE.'->desde')
            ->whereNull('correlacao->'.self::CHAVE.'->saiu_em')
            ->where('estado', '!=', CertidaoPedido::FALHOU)
            ->orderBy('id')
            ->get();
    }

    /** Lembrete de 2 h antes de devolver, uma vez por pedido. */
    public function lembrarSePerto(CertidaoPedido $p): void
    {
        $vence = self::venceEm($p);
        if ($vence !== null) {
            $this->lembrar('cp:'.$p->id, "#{$p->id} ({$this->produto($p)})", (float) ($p->correlacao[self::CHAVE]['emolumento'] ?? 0), $vence);
        }
    }

    public function lembrarPreviaSePerto(PesquisaPreviaPedido $p): void
    {
        $this->lembrar('pp:'.$p->id, "P{$p->id} (pesquisa prévia {$p->uf})", (float) ($p->valor_orcado ?? 0), self::venceEmPrevia($p));
    }

    private function lembrar(string $chave, string $rotulo, float $valor, Carbon $vence): void
    {
        if (now()->lt($vence->copy()->subHours(self::LEMBRETE_ANTES_HORAS))
            || ! Cache::add('onr:espera-caixa:lembrete:'.$chave, 1, now()->addHours(self::horas() + 1))) {
            return;
        }
        $this->admin("URGENTE: pedido de cartório {$rotulo} devolve ao cliente às {$this->hora($vence)} "
            .'se o crédito do ONR não cobrir o emolumento de '.$this->reais($valor).'.');
    }

    /** Enquanto alguém espera, o admin ouve de novo a cada 3 h (o varredor chama a cada 15 min). */
    public function lembrarPeriodico(): void
    {
        if (($this->pendentes()->isEmpty() && $this->previasEsperando()->isEmpty())
            || ! Cache::add('onr:espera-caixa:aviso-periodico', 1, now()->addHours(self::AVISO_PERIODICO_HORAS))) {
            return;
        }
        $this->avisarResumo('Lembrete: pedidos de cartório pagos seguem esperando crédito no ONR.');
    }

    public function avisarDevolvido(CertidaoPedido $p, ?string $motivo = null): void
    {
        $this->admin("Pedido de cartório #{$p->id} ({$this->produto($p)}) devolvido ao cliente: "
            .($motivo ?? 'o crédito do ONR não cobriu o emolumento em '.self::horas().' h').'.');
    }

    public function avisarPreviaDevolvida(PesquisaPreviaPedido $p, ?string $motivo = null): void
    {
        $this->admin("Pesquisa prévia P{$p->id} ({$p->uf}) devolvida ao cliente: "
            .($motivo ?? 'o crédito do ONR não cobriu o emolumento').' em '.self::horas().' h.');
    }

    private function avisarResumo(string $titulo): void
    {
        $itens = $this->pendentes()->map(fn (CertidaoPedido $p) => ['rotulo' => "#{$p->id} {$this->produto($p)}",
            'valor' => (float) ($p->correlacao[self::CHAVE]['emolumento'] ?? 0), 'vence' => self::venceEm($p)])
            ->concat($this->previasEsperando()->map(fn (PesquisaPreviaPedido $p) => ['rotulo' => "P{$p->id} pesquisa prévia {$p->uf}",
                'valor' => (float) ($p->valor_orcado ?? 0), 'vence' => self::venceEmPrevia($p)]));
        if ($itens->isEmpty()) {
            return;
        }
        $soma = $itens->sum('valor');
        $primeiro = $itens->pluck('vence')->filter()->min();
        $situacao = app(SaldoProvedorService::class)->situacao(SaldoProvedorService::RIDIGITAL);
        $credito = isset($situacao['saldo']) ? $this->reais((float) $situacao['saldo']) : 'não lido';
        $linhas = $itens->take(10)->map(fn (array $i) => $i['rotulo'].': '.$this->reais($i['valor']))->implode("\n");

        $this->admin($titulo."\n\n".$itens->count().' pedido(s), emolumento somado '.$this->reais($soma).'. Crédito no ONR: '.$credito.".\n"
            .$linhas."\n\nComprar créditos até ".($primeiro ? $this->hora($primeiro) : '?').'. O robô tenta de novo a cada '
            .self::RETENTAR_MINUTOS.' min; no prazo, devolve ao cliente.');
    }

    private function produto(CertidaoPedido $p): string
    {
        return (string) ($p->correlacao[self::CHAVE]['produto'] ?? $p->tipo);
    }

    private function hora(CarbonInterface $t): string
    {
        return $t->copy()->timezone('America/Sao_Paulo')->format('d/m H:i');
    }

    private function reais(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    private function admin(string $texto): void
    {
        Log::critical($texto);
        try {
            AvisarPortaAdminJob::dispatch($texto);
        } catch (\Throwable) {
            // o log crítico já registrou
        }
    }
}
