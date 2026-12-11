<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CertidaoPedido;
use App\Models\User;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * O lado do robô do monitor registral: cotar (R$ 0), enviar o ato pago UMA vez (fase durável + autorização
 * da produção com valor máximo), reconciliar a dúvida e acompanhar o status pela listagem do ONR.
 * Modo vigiado: a equipe recebe e-mail a cada passo do envio.
 */
class MonitorRegistralRobo
{
    /** Respostas do robô que provam que o clique pago não aconteceu. */
    private const ANTES_DO_ATO = ['NAO_ENVIADO', 'COTACAO_DIVERGENTE', 'ACIMA_DO_TETO', 'SALDO_INSUFICIENTE', 'PROTOCOLO_DESLIGADO',
        'NAO_AUTORIZADO', 'CHAVE_DIVERGENTE', 'PEDIDO_INVALIDO', 'ABANDONADO'];

    private const PROTOCOLO = '/^[A-Z]{0,3}\d{5,15}$/';

    public function __construct(private RpaClient $rpa, private MonitorRegistral $pedidos) {}

    public function cotar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        if ($p === null || $p->estado !== MonitorRegistral::COTANDO) {
            return;
        }
        $r = $this->rpa->riMrPreparar($this->alvo($p));
        if (($r['estado'] ?? '') === 'FALHA' || ! isset($r['estado'])) {
            $this->pedidos->falharCotacao($p, 'Não foi possível consultar o cartório agora. Nada foi cobrado; tente de novo.');

            return;
        }
        $this->pedidos->registrarCotacao($p, $r);
    }

    public function enviar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        if ($p === null || $p->estado !== MonitorRegistral::ENVIANDO || ($p->correlacao['mr_fase'] ?? '') !== 'preparacao') {
            return;
        }
        $ctx = (array) $p->alvo_contexto;
        $valor = round((float) ($ctx['cotacao']['valor'] ?? 0), 2);
        $chave = (string) $p->correlacao['chave_idempotencia'];
        if (($motivo = app(CaixaOnr::class)->motivoSemCaixa($valor)) !== null) {
            // Sem crédito nosso: o pedido pago espera (EsperaCaixaOnr, 11/12/2026); com a espera desligada, recusa.
            if (! app(EsperaCaixaOnr::class)->esperarOuVencer($p, $valor)) {
                CaixaOnr::avisarRecusa($valor, 'monitor registral');
                $this->recusar($p, 'caixa do ONR: '.$motivo);
            }

            return;
        }
        app(EsperaCaixaOnr::class)->retomando($p);
        // Durável ANTES do único HTTP que pode debitar; quem chegar depois desta linha não pede.
        $seguir = DB::transaction(function () use ($p) {
            $t = CertidaoPedido::whereKey($p->id)->lockForUpdate()->first();
            if ($t === null || $t->estado !== MonitorRegistral::ENVIANDO || ($t->correlacao['mr_fase'] ?? '') !== 'preparacao') {
                return false;
            }
            $t->update(['correlacao' => array_replace($t->correlacao, ['mr_fase' => 'envio', 'envio_em' => now()->toIso8601String(),
                'reconciliar_em' => now()->addMinutes(6)->toIso8601String()])]);

            return true;
        });
        if (! $seguir) {
            return;
        }
        if (! app(AutorizacaoAtoPago::class)->autorizar('mr-pedido', $chave, $p->consulta_lote_id, $valor)) {
            $this->recusar($p, 'sem autorização de ato pago', comProva: true);

            return;
        }
        $this->avisar($p, 'tentativa');
        try {
            $r = $this->rpa->riMrPedido($this->alvo($p) + ['chave_idempotencia' => $chave, 'valor_autorizado' => $valor]);
        } catch (\Throwable $e) {
            report($e);
            $r = ['estado' => 'AMBIGUO', 'mensagem' => $e->getMessage()];
        }
        $this->desfecho($p, $r, 'ambiguo');
    }

    /** Envio que não terminou: a intenção do robô responde. Só "não começou" ou prova de nada feito estornam. */
    public function reconciliar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        if ($p === null || $p->estado !== MonitorRegistral::ENVIANDO || ($p->correlacao['mr_conferencia_humana'] ?? false)) {
            return;
        }
        if (($p->correlacao['mr_fase'] ?? '') === 'preparacao') {
            $this->recusar($p, 'o envio não começou');

            return;
        }
        $r = $this->rpa->riMrEstado((string) $p->correlacao['chave_idempotencia']);
        if ($this->desfecho($p, $r, null)) {
            return;
        }
        $estado = (string) ($r['estado'] ?? '');
        if ($estado === 'AUSENTE' && \Carbon\Carbon::parse($p->correlacao['envio_em'] ?? now())->lt(now()->subMinutes(30))) {
            // A intenção nunca foi gravada: o clique, que vem depois dela, também não aconteceu.
            $this->recusar($p, 'o robô não tem intenção deste pedido', comProva: true);

            return;
        }
        if ($estado === 'AMBIGUO' && $this->pedidos->marcarConferenciaHumana($p, 'clique pago sem protocolo: conferir na listagem do ONR')) {
            $this->avisar($p, 'conferencia_humana', 'clique pago sem protocolo');
        }
    }

    /** Monitor ativo: o status do protocolo na listagem do ONR (R$ 0). */
    public function acompanhar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        $protocolo = (string) ($p?->correlacao['numero_pedido'] ?? '');
        if ($p === null || $p->estado !== MonitorRegistral::ATIVO || $protocolo === '') {
            return;
        }
        $r = $this->rpa->riMrListagem($protocolo);
        if (($r['estado'] ?? '') !== 'SUCESSO') {
            $p->update(['proxima_verificacao_em' => now()->addHours(1)]);

            return;
        }
        $linha = collect((array) ($r['pedidos'] ?? []))->first(fn ($l) => strtoupper((string) ($l['protocolo'] ?? '')) === $protocolo);
        if ($linha === null) {
            $p->update(['proxima_verificacao_em' => now()->addHours(6)]);

            return;
        }
        if ($this->pedidos->atualizarStatus($p, (string) ($linha['status'] ?? ''))) {
            $this->avisar($p->fresh(), 'encerrado', (string) ($linha['status'] ?? ''));
        }
    }

    private function desfecho(CertidaoPedido $p, array $r, ?string $seDuvida): bool
    {
        $estado = (string) ($r['estado'] ?? '');
        $protocolo = strtoupper((string) ($r['protocolo'] ?? ''));
        if ($protocolo !== '' && preg_match(self::PROTOCOLO, $protocolo) === 1 && in_array($estado, ['PROTOCOLADO', 'JA_EXISTE', 'AMBIGUO'], true)) {
            try {
                $this->pedidos->registrarProtocolo($p, $protocolo);
                $this->avisar($p->fresh(), 'protocolado');
            } catch (\Throwable $e) {
                report($e);
                $this->pedidos->marcarConferenciaHumana($p, 'protocolo '.$protocolo.' não gravado: '.$e->getMessage());
                $this->avisar($p->fresh(), 'conferencia_humana', 'protocolo '.$protocolo.' não gravado');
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

    private function alvo(CertidaoPedido $p): array
    {
        $ctx = (array) $p->alvo_contexto;

        return ['uf' => (string) $ctx['uf'], 'municipio' => (string) $ctx['municipio'], 'cartorio' => (int) $ctx['cartorio'],
            'matricula' => (string) $ctx['matricula']];
    }

    /** Modo vigiado: a equipe sabe de cada passo. Falha de aviso nunca derruba o pedido. */
    private function avisar(CertidaoPedido $p, string $evento, ?string $detalhe = null): void
    {
        try {
            $emails = User::where('is_admin', true)->whereNotNull('email')->pluck('email')->all();
            if ($emails === []) {
                return;
            }
            $ctx = (array) $p->alvo_contexto;
            $texto = 'Monitor registral #'.$p->id.' ('.$evento.'): matrícula '.($ctx['matricula'] ?? '?').', '.($ctx['cartorio'] ?? '?').'º RI de '
                .($ctx['municipio'] ?? '?').'/'.($ctx['uf'] ?? '?').'. Estado: '.$p->estado.($detalhe ? '. Detalhe: '.$detalhe : '').'.';
            Mail::raw($texto, fn ($m) => $m->to($emails)->subject('Monitor registral #'.$p->id.': '.$evento));
        } catch (\Throwable $e) {
            Log::warning('monitor-registral: aviso falhou', ['pedido' => $p->id, 'erro' => $e->getMessage()]);
        }
    }
}
