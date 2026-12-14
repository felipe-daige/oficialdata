<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CertidaoPedido;
use App\Models\User;
use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * O lado do robô do e-Protocolo: cotar (R$ 0, cria o rascunho no ONR), enviar o ato pago UMA vez (fase durável +
 * autorização com valor máximo), reconciliar a dúvida e, depois do protocolo, acompanhar a situação na listagem do ONR. O captcha (reCAPTCHA v2 comum da página 1) é resolvido aqui,
 * um token novo por ida ao ONR, como na visualização de matrícula. Modo vigiado: a equipe recebe e-mail a cada passo,
 * e também quando a cotação falha (as telas 2 a 4 ainda não foram vistas).
 */
class EProtocoloRobo
{
    private const ANTES_DO_ATO = ['NAO_ENVIADO', 'COTACAO_DIVERGENTE', 'ACIMA_DO_TETO', 'PROTOCOLO_DESLIGADO', 'NAO_AUTORIZADO',
        'CHAVE_DIVERGENTE', 'PEDIDO_INVALIDO', 'ABANDONADO'];

    private const PROTOCOLO = '/^[A-Z]{0,3}\d{5,15}[A-Z]?$/';

    public function __construct(private RpaClient $rpa, private EProtocolo $pedidos) {}

    public function cotar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        if ($p === null || $p->estado !== EProtocolo::COTANDO) {
            return;
        }
        $token = $this->captcha($p);
        if ($token === null) {
            $this->pedidos->falharCotacao($p, 'O desafio do ONR não foi resolvido agora. Nada foi cobrado; tente de novo.');

            return;
        }
        $r = $this->rpa->riEpPreparar($this->alvo($p) + ['captcha_token' => $token, 'chave_idempotencia' => (string) $p->correlacao['chave_idempotencia']]);
        if (($r['estado'] ?? '') !== 'SUCESSO') {
            $this->avisar($p, 'cotacao_falhou', (string) ($r['estado'] ?? 'sem resposta').' '.Str::limit((string) ($r['erro'] ?? $r['mensagem'] ?? ''), 200));
        }
        if (($r['estado'] ?? '') === 'FALHA' || ! isset($r['estado'])) {
            $this->pedidos->falharCotacao($p, 'Não foi possível preparar o título no ONR agora. Nada foi cobrado; a equipe foi avisada.');

            return;
        }
        $this->pedidos->registrarCotacao($p, $r);
    }

    public function enviar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        if ($p === null || $p->estado !== EProtocolo::ENVIANDO || ($p->correlacao['ep_fase'] ?? '') !== 'preparacao') {
            return;
        }
        $valor = round((float) ($p->alvo_contexto['cotacao']['valor'] ?? 0), 2);
        $chave = (string) $p->correlacao['chave_idempotencia'];
        if (($motivo = app(CaixaOnr::class)->motivoSemCaixa($valor)) !== null) {
            // Sem crédito nosso: o pedido pago espera (EsperaCaixaOnr, 11/12/2026); com a espera desligada, recusa.
            if (! app(EsperaCaixaOnr::class)->esperarOuVencer($p, $valor)) {
                CaixaOnr::avisarRecusa($valor, 'e-Protocolo');
                $this->recusar($p, 'caixa do ONR: '.$motivo);
            }

            return;
        }
        $token = $this->captcha($p);
        if ($token === null) {
            $this->recusar($p, 'captcha do ONR não resolvido antes do envio');

            return;
        }
        app(EsperaCaixaOnr::class)->retomando($p);
        $seguir = DB::transaction(function () use ($p) {
            $t = CertidaoPedido::whereKey($p->id)->lockForUpdate()->first();
            if ($t === null || $t->estado !== EProtocolo::ENVIANDO || ($t->correlacao['ep_fase'] ?? '') !== 'preparacao') {
                return false;
            }
            $t->update(['correlacao' => array_replace($t->correlacao, ['ep_fase' => 'envio', 'envio_em' => now()->toIso8601String(),
                'reconciliar_em' => now()->addMinutes(8)->toIso8601String()])]);

            return true;
        });
        if (! $seguir) {
            return;
        }
        if (! app(AutorizacaoAtoPago::class)->autorizar('ep-pedido', $chave, $p->consulta_lote_id, $valor)) {
            $this->recusar($p, 'sem autorização de ato pago', comProva: true);

            return;
        }
        $this->avisar($p, 'tentativa');
        try {
            $r = $this->rpa->riEpPedido($this->alvo($p) + ['captcha_token' => $token, 'chave_idempotencia' => $chave, 'valor_autorizado' => $valor]);
        } catch (\Throwable $e) {
            report($e);
            $r = ['estado' => 'AMBIGUO', 'mensagem' => $e->getMessage()];
        }
        $this->desfecho($p, $r, 'ambiguo');
    }

    public function reconciliar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        if ($p === null || $p->estado !== EProtocolo::ENVIANDO || ($p->correlacao['ep_conferencia_humana'] ?? false)) {
            return;
        }
        if (($p->correlacao['ep_fase'] ?? '') === 'preparacao') {
            $this->recusar($p, 'o envio não começou');

            return;
        }
        $r = $this->rpa->riEpEstado((string) $p->correlacao['chave_idempotencia']);
        if ($this->desfecho($p, $r, null)) {
            return;
        }
        $estado = (string) ($r['estado'] ?? '');
        if ($estado === 'AUSENTE' && \Carbon\Carbon::parse($p->correlacao['envio_em'] ?? now())->lt(now()->subMinutes(30))) {
            $this->recusar($p, 'o robô não tem intenção deste pedido', comProva: true);

            return;
        }
        if ($estado === 'AMBIGUO' && $this->pedidos->marcarConferenciaHumana($p, 'clique pago sem protocolo: conferir no e-Protocolo do ONR')) {
            $this->avisar($p, 'conferencia_humana', 'clique pago sem protocolo');
        }
    }

    /** R$ 0: a situação do protocolo na listagem do ONR. Falha ou linha ausente só reagendam; nada muda. */
    public function acompanhar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        $protocolo = strtoupper((string) ($p?->correlacao['numero_pedido'] ?? ''));
        if ($p === null || $p->estado !== EProtocolo::PROTOCOLADO || $protocolo === '' || ($p->correlacao['ep_final'] ?? false)) {
            return;
        }
        $r = $this->rpa->riEpListagem($protocolo);
        if (($r['estado'] ?? '') !== 'SUCESSO') {
            $p->update(['proxima_verificacao_em' => now()->addHour()]);

            return;
        }
        $linha = collect((array) ($r['pedidos'] ?? []))->first(fn ($l) => strtoupper((string) ($l['protocolo'] ?? '')) === $protocolo);
        if ($linha === null) {
            $p->update(['proxima_verificacao_em' => now()->addHours(EProtocolo::ACOMPANHAR_A_CADA_HORAS)]);

            return;
        }
        if ($this->pedidos->atualizarStatus($p, (array) $linha)) {
            $this->avisar($p->fresh(), 'situacao', (string) ($linha['status'] ?? ''));
        }
    }

    private function captcha(CertidaoPedido $p): ?string
    {
        return app(RecaptchaV2Cascata::class)->resolver(EProtocolo::SITEKEY, EProtocolo::urlPagina((string) $p->alvo_contexto['uf']),
            solvers: ['twocaptcha', 'capsolver'], tetoSegundos: 90);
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

    /** O corpo que o robô entende; ele revalida tudo. */
    private function alvo(CertidaoPedido $p): array
    {
        $c = (array) $p->alvo_contexto;

        return ['uf' => $c['uf'], 'municipio' => $c['municipio'], 'cartorio' => (int) $c['cartorio'], 'servico' => $c['servico'],
            'tipo_documento' => $c['tipo_documento'], 'data_titulo' => $c['data_titulo'], 'livro' => $c['livro'], 'folhas' => $c['folhas'],
            'outorgantes' => $c['outorgantes'], 'outorgados' => $c['outorgados'], 'tabeliao' => $c['tabeliao'],
            'anexo' => ['arquivo' => $c['anexo']['arquivo'], 'sha256' => $c['anexo']['sha256']]];
    }

    private function avisar(CertidaoPedido $p, string $evento, ?string $detalhe = null): void
    {
        try {
            $emails = User::where('is_admin', true)->whereNotNull('email')->pluck('email')->all();
            if ($emails === []) {
                return;
            }
            $c = (array) $p->alvo_contexto;
            $texto = 'Protocolo eletrônico #'.$p->id.' ('.$evento.'): '.(EProtocolo::TIPOS_DOC[$c['tipo_documento'] ?? ''] ?? 'título').', '
                .($c['cartorio'] ?? '?').'º RI de '.($c['municipio'] ?? '?').'/'.($c['uf'] ?? '?').'. Estado: '.$p->estado.($detalhe ? '. Detalhe: '.$detalhe : '')
                .'. Telas guardadas em rpa/ridigital/ep/.';
            Mail::raw($texto, fn ($m) => $m->to($emails)->subject('Protocolo eletrônico #'.$p->id.': '.$evento));
        } catch (\Throwable $e) {
            Log::warning('eprotocolo: aviso falhou', ['pedido' => $p->id, 'erro' => $e->getMessage()]);
        }
    }
}
