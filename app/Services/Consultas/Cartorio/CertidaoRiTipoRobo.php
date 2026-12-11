<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CertidaoPedido;
use App\Models\User;
use App\Notifications\CertidaoRiTipoAdmin;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use App\Support\Onr\CertidoesRiTipo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Os passos da certidão por tipo no nó `rpa-onr` (rotas `/onr/certidao-tipo/*`). Contrato:
 * docs/provedores/onr/produtos-novos.md. Mesma forma do {@see PesquisaQualificadaRobo} (revisado), sem captcha.
 *
 * 🔴 O ato pago (`enviar`) acontece no máximo UMA vez por pedido: a passagem `preparacao → envio` é gravada sob
 * trava ANTES do HTTP, e quem chega depois (reentrega da fila, clique duplo) sai sem chamar o robô. Recusa
 * provada ANTES do ato devolve o valor; dúvida depois do envio só se resolve pela intenção durável (`reconciliar`).
 */
class CertidaoRiTipoRobo
{
    /** Desfechos do robô que provam que nada foi enviado ao ONR. */
    private const ANTES_DO_ATO = ['PEDIDO_INVALIDO', 'PROTOCOLO_DESLIGADO', 'NAO_AUTORIZADO', 'ABANDONADO', 'NAO_ENVIADO',
        'COTACAO_DIVERGENTE', 'TETO_EXCEDIDO', 'SEM_SALDO', 'CREDITO_INDISPONIVEL', 'MODO_DIVERGENTE', 'TIPO_INDISPONIVEL',
        'DADOS_RECUSADOS', 'PAR_NAO_MEDIDO'];

    /** A autorização vence em 30 min: depois disso um pedido ainda na fila do nó não consegue mais pagar. */
    private const AUSENTE_PROVA_SEM_ATO_MIN = 35;

    private const MAX_RECONCILIACOES = 24;

    public function __construct(private RpaClient $rpa, private CertidaoRiTipoPedido $pedidos) {}

    public function cotar(CertidaoPedido $p): void
    {
        if ($p->estado !== CertidaoRiTipoPedido::COTANDO) {
            return;
        }
        $nada = ' Nada foi cobrado.';
        try {
            $r = $this->rpa->riCertidaoTipoPreparar($this->alvo($p));
            $estado = (string) ($r['estado'] ?? '');
            if ($estado === 'SUCESSO' && ($r['modo'] ?? '') === 'tabelado' && ($r['pedido_permitido'] ?? false) !== true) {
                // Portão do robô fechado: cotar e debitar só para estornar depois seria ruído para o cliente.
                $this->pedidos->falharCotacao($p, 'As certidões do imóvel estão temporariamente indisponíveis.'.$nada);

                return;
            }
            if ($estado === 'SUCESSO' && ($r['modo'] ?? '') === 'tabelado'
                && ! in_array((string) (((array) $p->alvo_contexto)['finalidade'] ?? '2'), array_map('strval', (array) ($r['finalidades'] ?? [])), true)) {
                $this->pedidos->falharCotacao($p, 'Este cartório não aceita a finalidade escolhida para esta certidão. Escolha outra e peça de novo.'.$nada);

                return;
            }
            if ($estado === 'SUCESSO' && ($r['modo'] ?? '') === 'tabelado') {
                $teto = (float) config('rpa.onr.teto_emolumento', 150);
                $emolumento = (float) ($r['emolumento'] ?? 0);
                if ($emolumento > $teto) {
                    // O nó recusa acima do teto, mas só DEPOIS do débito: aqui o cliente ainda não pagou nada.
                    $this->pedidos->falharCotacao($p, 'O cartório cobra R$ '.number_format($emolumento, 2, ',', '.')
                        .' por esta certidão, acima do limite de R$ '.number_format($teto, 2, ',', '.').' por pedido.'.$nada);

                    return;
                }
                $this->pedidos->registrarCotacao($p, $r);

                return;
            }
            $texto = match (true) {
                $estado === 'SUCESSO' => 'Neste cartório o valor desta certidão é calculado pelo cartório depois do pedido. '
                    .'Esse tipo de pedido estará disponível em breve.'.$nada,
                $estado === 'TIPO_INDISPONIVEL' => 'Este cartório não oferece esta certidão por esta forma de pedir pela internet.'.$nada,
                $estado === 'DADOS_RECUSADOS' && str_contains((string) ($r['mensagem'] ?? ''), 'opção inexistente') => 'Um dos dados escolhidos não existe na lista do cartório. Confira e peça de novo.'.$nada,
                $estado === 'DADOS_RECUSADOS' => 'O cartório recusou os dados ('
                    .Str::limit(str_replace(['—', 'http'], [',', ''], (string) ($r['mensagem'] ?? 'sem detalhe')), 120)
                    .'). Confira e peça de novo.'.$nada,
                $estado === 'PEDIDO_INVALIDO' => 'Confira os dados do pedido e peça de novo.'.$nada,
                default => null,
            };
            if ($texto !== null) {
                $this->pedidos->falharCotacao($p, $texto);

                return;
            }
            $motivo = trim(($r['codigo'] ?? '').' '.($r['mensagem'] ?? $estado ?: 'sem resposta'));
        } catch (\Throwable $e) {
            report($e);
            $motivo = $e->getMessage();
        }
        Log::warning('Certidão por tipo não cotada', ['pedido_id' => $p->id, 'motivo' => $motivo]);
        $this->pedidos->falharCotacao($p, 'O cartório não respondeu agora.'.$nada.' Tente de novo em alguns minutos.');
    }

    public function enviar(CertidaoPedido $pedido): void
    {
        $p = $pedido->fresh();
        if ($p === null || $p->estado !== CertidaoRiTipoPedido::ENVIANDO || ($p->correlacao['ctipo_fase'] ?? '') !== 'preparacao') {
            return;
        }
        $ctx = (array) $p->alvo_contexto;
        $emolumento = round((float) ($ctx['cotacao']['emolumento'] ?? 0), 2);
        $chave = (string) $p->correlacao['chave_idempotencia'];

        if (($motivo = app(CaixaOnr::class)->motivoSemCaixa($emolumento)) !== null) {
            // Sem crédito nosso: o pedido pago espera (EsperaCaixaOnr, 10/12/2026); com a espera desligada, recusa.
            if (! $this->esperarCaixa($p, $emolumento)) {
                CaixaOnr::avisarRecusa($emolumento, (string) (CertidoesRiTipo::produto((string) $p->tipo)['nome'] ?? 'certidão do imóvel'));
                $this->recusar($p, 'caixa do ONR: '.$motivo);
            }

            return;
        }
        $preparo = $this->rpa->riCertidaoTipoPreparar($this->alvo($p));
        // Quem já passou para o envio (reentrega, clique duplo) decide sozinho: a atrasada não estorna nem pede.
        if (($p->fresh()->correlacao['ctipo_fase'] ?? '') !== 'preparacao') {
            return;
        }
        $preparoOk = ($preparo['estado'] ?? '') === 'SUCESSO' && ($preparo['pedido_permitido'] ?? false) === true && ($preparo['modo'] ?? '') === 'tabelado'
            && (int) round((float) ($preparo['emolumento'] ?? 0) * 100) === (int) round($emolumento * 100);
        // O portal leu o nosso crédito abaixo do emolumento: espera em vez de recusar.
        if ($preparoOk && is_numeric($preparo['saldo'] ?? null) && (float) $preparo['saldo'] < $emolumento && $this->esperarCaixa($p, $emolumento)) {
            return;
        }
        if (! $preparoOk || (float) ($preparo['saldo'] ?? -1) < $emolumento) {
            $this->recusar($p, 'preparo do envio: '.($preparo['estado'] ?? 'sem resposta').' · modo '.($preparo['modo'] ?? '?')
                .' · emolumento '.($preparo['emolumento'] ?? '?').' x cotado '.$emolumento.' · saldo '.($preparo['saldo'] ?? '?')
                .(($preparo['pedido_permitido'] ?? false) !== true ? ' · portão do robô fechado' : ''));

            return;
        }
        // Crédito voltou: a espera acaba aqui; se o portal recusar por saldo, ela reabre com o prazo original.
        if (EsperaCaixaOnr::aguardando($p)) {
            app(EsperaCaixaOnr::class)->encerrar($p, 'retomado');
        }
        // Durável ANTES do único HTTP que pode debitar; quem chegar depois desta linha não pede.
        $seguir = DB::transaction(function () use ($p) {
            $t = CertidaoPedido::whereKey($p->id)->lockForUpdate()->first();
            if ($t === null || $t->estado !== CertidaoRiTipoPedido::ENVIANDO || ($t->correlacao['ctipo_fase'] ?? '') !== 'preparacao') {
                return false;
            }
            // `reconciliar_em` nasce junto: se este processo morrer daqui em diante, a varredura continua.
            $t->update(['correlacao' => array_replace($t->correlacao, ['ctipo_fase' => 'envio', 'envio_em' => now()->toIso8601String(),
                'reconciliar_em' => now()->addMinutes(6)->toIso8601String()])]);

            return true;
        });
        if (! $seguir) {
            return;
        }
        // Só quem venceu a fase autoriza: outra execução renovaria o prazo e encurtaria a prova do AUSENTE.
        if (! app(AutorizacaoAtoPago::class)->autorizar('certidao-tipo', $chave, $p->consulta_lote_id, $emolumento)) {
            $this->recusar($p, 'sem autorização de ato pago', comProva: true);

            return;
        }
        $this->avisar($p, 'tentativa');

        try {
            $r = $this->rpa->riCertidaoTipoPedido($this->alvo($p) + ['chave_idempotencia' => $chave, 'emolumento' => $emolumento]);
        } catch (\Throwable $e) {
            report($e);
            $r = ['estado' => 'AMBIGUO', 'mensagem' => $e->getMessage()];
        }
        $this->desfecho($p, $r, 'ambiguo');
    }

    /** Só LÊ a intenção durável do nó: nunca pede de novo. Quem chama é a varredura `onr:conferir-certidoes-tipo`. */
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
            $r = $this->rpa->riCertidaoTipoEstado((string) $c['chave_idempotencia']);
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
                Log::error('Certidão por tipo exige conferência humana; ato nunca repetido', ['pedido_id' => $p->id]);
                $this->avisar($p, 'conferencia_humana', $estado);
            }

            return;
        }
        $this->seEmDuvida($p, fn () => true, fn () => ['reconciliacoes' => $tentativa,
            'reconciliar_em' => now()->addMinutes($tentativa <= 5 ? 2 : 30)->toIso8601String()]);
    }

    public static function chaveVarredura(int $pedidoId): string
    {
        return 'certidoes-tipo:'.$pedidoId.':reconciliar';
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
            $p = CertidaoPedido::whereKey($pedido->id)->whereIn('tipo', CertidaoRiTipoPedido::tipos())->lockForUpdate()->first();
            $c = (array) ($p?->correlacao ?? []);
            if ($p === null || $p->estado !== CertidaoRiTipoPedido::ENVIANDO || ($c['ctipo_fase'] ?? '') !== 'envio'
                || isset($c['numero_pedido']) || ($c['ctipo_conferencia_humana'] ?? false) || ! $quando($c)) {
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
        if ($protocolo !== '' && preg_match(CertidaoRiTipoPedido::PROTOCOLO, $protocolo) === 1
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

    /** `false` quando não espera: espera desligada ou prazo vencido (quem chamou recusa e devolve). */
    private function esperarCaixa(CertidaoPedido $p, float $emolumento): bool
    {
        if (! EsperaCaixaOnr::cobre((string) $p->tipo)) {
            return false;
        }
        $nome = (string) (CertidoesRiTipo::produto((string) $p->tipo)['nome'] ?? 'certidão do imóvel');
        if (app(EsperaCaixaOnr::class)->esperar($p, $nome, $emolumento)) {
            return true;
        }
        app(EsperaCaixaOnr::class)->encerrar($p, 'vencida');

        return false;
    }

    private function recusar(CertidaoPedido $p, string $detalhe, bool $comProva = false): void
    {
        if ($this->pedidos->estornarSemAto($p, $detalhe, $comProva)) {
            $this->avisar($p, 'recusado', $detalhe);
        }
    }

    /** O corpo que o robô entende: o catálogo dele recusa campo fora do par. */
    private function alvo(CertidaoPedido $p): array
    {
        $ctx = (array) $p->alvo_contexto;

        return ['uf' => (string) $ctx['uf'], 'municipio' => (string) $ctx['municipio'], 'cartorio' => (int) $ctx['cartorio'],
            'tipo' => (string) CertidoesRiTipo::produto((string) $p->tipo)['tipo'], 'pedido_por' => (string) $ctx['pedido_por'],
            'campos' => (array) $ctx['campos'], 'finalidade' => (string) ($ctx['finalidade'] ?? '2')];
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
            Notification::send($admins, new CertidaoRiTipoAdmin(
                pedidoId: $p->id,
                evento: $evento,
                protocolo: (string) ($p->correlacao['numero_pedido'] ?? ''),
                origem: CertidaoRiTipoPedido::nome($p).' · '.($ctx['cartorio'] ?? '?').'º RI de '.trim(($ctx['municipio'] ?? '').'/'.($ctx['uf'] ?? ''), '/'),
                detalhe: $detalhe,
                loteId: $p->consulta_lote_id,
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
