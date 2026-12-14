<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CertidaoPedido;
use App\Models\User;
use App\Notifications\PesquisaQualificadaAdmin;
use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Os passos da pesquisa qualificada no nó `rpa-onr` (rotas `/onr/ce/*`, F1). Contrato:
 * docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md.
 *
 * 🔴 O ato pago (`enviar`) acontece no máximo UMA vez por pedido: a passagem `preparacao → envio` é
 * gravada sob trava ANTES do HTTP, e quem chega depois (reentrega da fila, clique duplo) sai sem chamar
 * o robô. Recusa provada ANTES do ato devolve o valor; qualquer dúvida depois do envio só é resolvida
 * pela leitura da intenção durável (`reconciliar`), nunca por outro pedido.
 */
class PesquisaQualificadaRobo
{
    public const SITEKEY = '6Lf36p0lAAAAAPMFeQUMdI1OnjvxanEXI_jbD9bN';

    /** Desfechos do robô que provam que nada foi enviado ao ONR. */
    private const ANTES_DO_ATO = ['PEDIDO_INVALIDO', 'PROTOCOLO_DESLIGADO', 'NAO_AUTORIZADO', 'ABANDONADO', 'NAO_ENVIADO',
        'COTACAO_DIVERGENTE', 'ACIMA_DO_TETO', 'SALDO_INSUFICIENTE'];

    /** A autorização vence em 30 min: depois disso um pedido ainda na fila do nó não consegue mais pagar. */
    private const AUSENTE_PROVA_SEM_ATO_MIN = 35;

    private const MAX_RECONCILIACOES = 24;

    public function __construct(private RpaClient $rpa, private PesquisaQualificada $pedidos) {}

    public static function urlFormulario(string $uf): string
    {
        return 'https://ridigital.org.br/CE/NewPesquisaPreviaCE.aspx?UF='.strtoupper($uf);
    }

    public function cotar(CertidaoPedido $p): void
    {
        if ($p->estado !== PesquisaQualificada::COTANDO) {
            return;
        }
        try {
            $r = $this->rpa->riCePreparar($this->imovel($p));
            if (($r['estado'] ?? '') === 'SUCESSO') {
                $teto = (float) config('rpa.onr.teto_emolumento', 150);
                $total = (float) ($r['total'] ?? 0);
                if ($total > $teto) {
                    // O nó recusa acima do teto, mas só DEPOIS do débito: aqui o cliente ainda escolhe menos.
                    $this->pedidos->falharCotacao($p, 'Os cartórios escolhidos somam R$ '.number_format($total, 2, ',', '.')
                        .' no ONR, acima do limite de R$ '.number_format($teto, 2, ',', '.').' por pedido. Escolha menos cartórios. Nada foi cobrado.');

                    return;
                }
                $this->pedidos->registrarCotacao($p, $r);

                return;
            }
            $motivo = trim(($r['codigo'] ?? '').' '.($r['mensagem'] ?? $r['estado'] ?? 'sem resposta'));
        } catch (\Throwable $e) {
            report($e);
            $motivo = $e->getMessage();
        }
        Log::warning('Pesquisa qualificada não cotada', ['pedido_id' => $p->id, 'motivo' => $motivo]);
        $this->pedidos->falharCotacao($p, self::motivoAoCliente($motivo));
    }

    /** O texto do robô traz URL interna, código e comando: o cliente lê só o que sabe resolver. */
    private static function motivoAoCliente(string $motivo): string
    {
        if (preg_match('/cartório (\d{1,2}) (?:ausente|duplicado)/u', $motivo, $m) === 1) {
            return 'O '.$m[1].'º cartório não atende a pesquisa qualificada nesta cidade. Desmarque e peça de novo. Nada foi cobrado.';
        }
        if (preg_match('/cidade (?:ausente|ambígua)/u', $motivo) === 1) {
            return 'Esta cidade não atende a pesquisa qualificada no ONR. Nada foi cobrado.';
        }

        return 'O ONR não respondeu agora. Nada foi cobrado; tente de novo em alguns minutos.';
    }

    public function enviar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        if ($p === null || $p->estado !== PesquisaQualificada::ENVIANDO || ($p->correlacao['qualif_fase'] ?? '') !== 'preparacao') {
            return;
        }
        $ctx = (array) $p->alvo_contexto;
        $total = round((float) ($ctx['cotacao']['total'] ?? 0), 2);
        $chave = (string) $p->correlacao['chave_idempotencia'];

        if (($motivo = app(CaixaOnr::class)->motivoSemCaixa($total)) !== null) {
            // Sem crédito nosso: o pedido pago espera (EsperaCaixaOnr, 11/12/2026); com a espera desligada, recusa.
            if (! app(EsperaCaixaOnr::class)->esperarOuVencer($p, $total)) {
                CaixaOnr::avisarRecusa($total, 'pesquisa qualificada');
                $this->recusar($p, 'caixa do ONR: '.$motivo);
            }

            return;
        }
        $preparo = $this->rpa->riCePreparar($this->imovel($p));
        $preparoOk = ($preparo['estado'] ?? '') === 'SUCESSO' && ($preparo['pedido_permitido'] ?? false) === true
            && (int) round((float) ($preparo['total'] ?? 0) * 100) === (int) round($total * 100);
        // O portal leu o nosso crédito abaixo do total: espera em vez de recusar.
        if ($preparoOk && is_numeric($preparo['saldo'] ?? null) && (float) $preparo['saldo'] < $total
            && app(EsperaCaixaOnr::class)->esperarOuVencer($p, $total)) {
            return;
        }
        if (! $preparoOk || (float) ($preparo['saldo'] ?? -1) < $total) {
            $this->recusar($p, 'preparo do envio: '.($preparo['estado'] ?? 'sem resposta').' · total '.($preparo['total'] ?? '?')
                .' x cotado '.$total.' · saldo '.($preparo['saldo'] ?? '?').(($preparo['pedido_permitido'] ?? false) !== true ? ' · portão do robô fechado' : ''));

            return;
        }
        // Solver só depois dos portões e do caixa. Os dois correm juntos; o primeiro token vence.
        $token = app(RecaptchaV2Cascata::class)->resolver(self::SITEKEY, self::urlFormulario($ctx['uf']),
            solvers: ['twocaptcha', 'capsolver'], tetoSegundos: 90);
        if ($token === null) {
            $this->recusar($p, 'captcha não resolvido');

            return;
        }
        app(EsperaCaixaOnr::class)->retomando($p);
        // Durável ANTES do único HTTP que pode debitar; quem chegar depois desta linha não pede.
        $seguir = DB::transaction(function () use ($p) {
            $t = CertidaoPedido::whereKey($p->id)->lockForUpdate()->first();
            if ($t === null || $t->estado !== PesquisaQualificada::ENVIANDO || ($t->correlacao['qualif_fase'] ?? '') !== 'preparacao') {
                return false;
            }
            // `reconciliar_em` nasce junto: se este processo morrer daqui em diante, a varredura continua.
            $t->update(['correlacao' => array_replace($t->correlacao, ['qualif_fase' => 'envio', 'envio_em' => now()->toIso8601String(),
                'reconciliar_em' => now()->addMinutes(6)->toIso8601String()])]);

            return true;
        });
        if (! $seguir) {
            return;
        }
        // Só quem venceu a fase autoriza: outra execução renovaria o prazo e encurtaria a prova do AUSENTE.
        // Sem autorização da produção o robô recusa o ato (AutorizacaoAtoPago, 20/10/2026).
        if (! app(AutorizacaoAtoPago::class)->autorizar('ce-pedido', $chave, $p->consulta_lote_id, $total)) {
            $this->recusar($p, 'sem autorização de ato pago', comProva: true);

            return;
        }
        $this->avisar($p, 'tentativa');

        try {
            $r = $this->rpa->riCePedido($this->imovel($p) + [
                'chave_idempotencia' => $chave, 'documento' => $p->alvo_documento,
                'finalidade' => (string) ($ctx['finalidade'] ?? '2'), 'captcha_token' => $token, 'total_autorizado' => $total,
            ]);
        } catch (\Throwable $e) {
            report($e);
            $r = ['estado' => 'AMBIGUO', 'mensagem' => $e->getMessage()];
        }
        $this->desfecho($p, $r, 'ambiguo');
    }

    /** Só LÊ a intenção durável do nó: nunca pede de novo. Quem chama é a varredura `onr:conferir-qualificadas`. */
    /** R$ 0: a situação da pesquisa na listagem do ONR. Falha ou linha ausente só reagendam; nada muda. */
    public function acompanhar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        $protocolo = (string) ($p?->correlacao['numero_pedido'] ?? '');
        if ($p === null || $p->estado !== PesquisaQualificada::AGUARDA || $protocolo === '' || ($p->correlacao['qualif_final'] ?? false)) {
            return;
        }
        $r = $this->rpa->riCeListagem($protocolo);
        if (($r['estado'] ?? '') !== 'SUCESSO') {
            $p->update(['proxima_verificacao_em' => now()->addHour()]);

            return;
        }
        $linha = collect((array) ($r['pedidos'] ?? []))->first(fn ($l) => (string) ($l['protocolo'] ?? '') === $protocolo);
        if ($linha === null) {
            $p->update(['proxima_verificacao_em' => now()->addHours(PesquisaQualificada::ACOMPANHAR_A_CADA_HORAS)]);

            return;
        }
        if ($this->pedidos->atualizarStatus($p, (array) $linha)) {
            $this->avisar($p->fresh(), 'situacao', (string) ($linha['status'] ?? ''));
        }
    }

    public function reconciliar(CertidaoPedido $pedido): void
    {
        Cache::forget(self::chaveVarredura($pedido->id));
        $p = $this->seEmDuvida($pedido, fn (array $c) => isset($c['reconciliar_em']) && now()->gte(Carbon::parse($c['reconciliar_em'])),
            fn (array $c) => ['reconciliar_em' => now()->addMinutes(5)->toIso8601String()]);
        if ($p === null) {
            return;
        }
        $c = (array) $p->correlacao;
        try {
            $r = $this->rpa->riCeEstado((string) $c['chave_idempotencia']);
        } catch (\Throwable $e) {
            report($e);
            $r = ['estado' => 'FALHA'];
        }
        $estado = (string) ($r['estado'] ?? '');
        if ($estado === 'AUSENTE' && Carbon::parse($c['envio_em'])->lte(now()->subMinutes(self::AUSENTE_PROVA_SEM_ATO_MIN))) {
            $r = ['estado' => 'NAO_ENVIADO', 'motivo' => 'o nó não guardou intenção e a autorização venceu'];
        }
        if ($this->desfecho($p, $r, null)) {
            return;
        }
        $tentativa = (int) ($c['reconciliacoes'] ?? 0) + 1;
        if ($tentativa >= self::MAX_RECONCILIACOES) {
            if ($this->pedidos->marcarConferenciaHumana($p, 'sem prova depois de '.$tentativa.' leituras: '.$estado)) {
                Log::error('Pesquisa qualificada exige conferência humana; ato nunca repetido', ['pedido_id' => $p->id]);
                $this->avisar($p, 'conferencia_humana', $estado);
            }

            return;
        }
        $this->seEmDuvida($p, fn () => true, fn () => ['reconciliacoes' => $tentativa,
            'reconciliar_em' => now()->addMinutes($tentativa <= 5 ? 2 : 30)->toIso8601String()]);
    }

    public static function chaveVarredura(int $pedidoId): string
    {
        return 'qualificada:'.$pedidoId.':reconciliar';
    }

    /** Pedido pago que não chegou a começar (job perdido): nada foi ao ONR, o valor volta. */
    public function envioPerdido(CertidaoPedido $p): void
    {
        $this->recusar($p, 'o envio não começou a tempo');
    }

    /**
     * Relê sob trava e grava só se o pedido continua em envio sem protocolo e sem conferência humana:
     * a leitura do nó leva segundos, e um protocolo gravado nesse meio tempo não pode ser apagado.
     *
     * @param  \Closure(array<string, mixed>): bool  $quando
     * @param  \Closure(array<string, mixed>): array<string, mixed>  $mudar
     */
    private function seEmDuvida(CertidaoPedido $pedido, \Closure $quando, \Closure $mudar): ?CertidaoPedido
    {
        return DB::transaction(function () use ($pedido, $quando, $mudar) {
            $p = CertidaoPedido::whereKey($pedido->id)->where('tipo', PesquisaQualificada::TIPO)->lockForUpdate()->first();
            $c = (array) ($p?->correlacao ?? []);
            if ($p === null || $p->estado !== PesquisaQualificada::ENVIANDO || ($c['qualif_fase'] ?? '') !== 'envio'
                || isset($c['numero_pedido']) || ($c['qualif_conferencia_humana'] ?? false) || ! $quando($c)) {
                return null;
            }
            $p->update(['correlacao' => array_replace($c, $mudar($c))]);

            return $p;
        });
    }

    /** O job morreu: antes do envio nada foi ao ONR (estorna); depois, só a reconciliação decide. */
    public function falhou(CertidaoPedido $p, string $passo, string $erro): void
    {
        if ($passo === 'cotar') {
            $this->pedidos->falharCotacao($p, 'A cotação não terminou. Nada foi cobrado; tente de novo.');

            return;
        }
        if ($passo === 'enviar') {
            // Só devolve se ainda está em `preparacao` (conferido sob trava); em `envio` a varredura decide.
            $this->recusar($p, 'job do envio falhou antes do ato: '.Str::limit($erro, 160));
        }
    }

    /**
     * Aplica um desfecho do robô. `true` quando ficou resolvido (protocolo ou estorno).
     *
     * @param  ?string  $seDuvida  evento de aviso quando o desfecho não prova nada (`null` = sem aviso)
     */
    private function desfecho(CertidaoPedido $p, array $r, ?string $seDuvida): bool
    {
        $estado = (string) ($r['estado'] ?? '');
        $protocolo = (string) ($r['protocolo'] ?? '');
        if ($protocolo !== '' && preg_match(PesquisaQualificada::PROTOCOLO, $protocolo) === 1
            && in_array($estado, ['PROTOCOLADO', 'JA_EXISTE', 'AMBIGUO'], true)) {
            try {
                $this->pedidos->registrarProtocolo($p, $protocolo, is_numeric($r['saldo_depois'] ?? null) ? (float) $r['saldo_depois'] : null);
                $this->avisar($p->fresh(), 'protocolado');
            } catch (\LogicException $e) {
                report($e);
                $this->pedidos->registrarProtocoloObservado($p, $protocolo, $e->getMessage());
                $this->avisar($p->fresh(), 'conferencia_humana', 'protocolo '.$protocolo.' não gravado: '.$e->getMessage());
            }

            return true;
        }
        if (in_array($estado, self::ANTES_DO_ATO, true)) {
            $this->recusar($p, 'robô: '.$estado.(isset($r['motivo']) ? ' · '.Str::limit((string) $r['motivo'], 160) : ''), comProva: true);

            return true;
        }
        if ($seDuvida !== null) {
            $this->avisar($p, $seDuvida, $estado !== '' ? $estado : 'sem resposta');
        }

        return false;
    }

    private function recusar(CertidaoPedido $p, string $detalhe, bool $comProva = false): void
    {
        if ($this->pedidos->estornarSemAto($p, $detalhe, $comProva)) {
            $this->avisar($p, 'recusado', $detalhe);
        }
    }

    /** @return array{uf: string, municipio: string, cartorios: list<string>} */
    private function imovel(CertidaoPedido $p): array
    {
        $ctx = (array) $p->alvo_contexto;

        return ['uf' => (string) $ctx['uf'], 'municipio' => (string) $ctx['municipio'],
            'cartorios' => array_map('strval', (array) $ctx['cartorios'])];
    }

    /** Modo vigiado: a equipe sabe de cada passo. Falha de aviso nunca derruba o pedido. */
    private function avisar(CertidaoPedido $p, string $evento, ?string $detalhe = null): void
    {
        try {
            $admins = User::where('is_admin', true)->whereNotNull('email')->get();
            if ($admins->isEmpty()) {
                return;
            }
            $ctx = (array) $p->alvo_contexto;
            Notification::send($admins, new PesquisaQualificadaAdmin(
                pedidoId: $p->id,
                evento: $evento,
                protocolo: (string) ($p->correlacao['numero_pedido'] ?? ''),
                origem: trim(($ctx['municipio'] ?? '').'/'.($ctx['uf'] ?? ''), '/').' · cartórios '.implode(', ', (array) ($ctx['cartorios'] ?? [])),
                detalhe: $detalhe,
                loteId: $p->consulta_lote_id,
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
