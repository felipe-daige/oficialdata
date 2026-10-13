<?php

namespace App\Services\Consultas\Cartorio;

use App\Jobs\AcompanharCertidaoOnrJob;
use App\Models\CartorioDocumentoPedido;
use App\Models\CertidaoPedido;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Notifications\PedidoProprioCertidaoAdmin;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Pedido próprio da certidão de inteiro teor (F4), no molde da matrícula (`MatriculaOnrPedidoService`):
 * intenção em `certidao_pedidos` antes do HTTP, cotação conferida no preparo gratuito, protocolo gravado
 * antes de qualquer efeito, ato ambíguo nunca repetido — só a listagem decide. Cada tentativa avisa a
 * equipe (modo vigiado). Plano: docs/provedores/onr/pedido-proprio-certidao-plano.md
 */
class CertidaoOnrPedidoService
{
    public const PREPARANDO = 'cert_protocolando'; // cabe em certidao_pedidos.estado (varchar 20)

    public const TIPO = 'registradores_certidao';

    private const PROTOCOLO = '/^P\d{11}D$/D';

    /** Recusas do robô ANTES do ato: nada foi enviado ao cartório, o estorno não arrisca ato duplicado. */
    private const ANTES_DO_ATO = ['NAO_ENVIADO', 'SEM_SALDO', 'COTACAO_DIVERGENTE', 'TETO_EXCEDIDO', 'CREDITO_INDISPONIVEL',
        'PROTOCOLO_DESLIGADO', 'PEDIDO_INVALIDO', 'CHAVE_DIVERGENTE', 'JA_EXISTE_NA_ORIGEM'];

    public function __construct(private RpaClient $rpa, private CaixaOnr $caixa) {}

    /** A mesma compra (usuário, lote, alvo, imóvel e finalidade) — `null` sem lote em curso. */
    public static function escopoDe(array $params, ?int $lote): ?string
    {
        if ($lote === null) {
            return null;
        }

        return hash('sha256', json_encode([(int) ($params['user_id'] ?? 0), $lote, (string) ($params['referencia_tipo'] ?? ''),
            (int) ($params['referencia_id'] ?? 0), Str::slug((string) ($params['uf'] ?? '')), Str::slug((string) ($params['municipio'] ?? '')),
            (int) ($params['cartorio'] ?? 0), ltrim((string) preg_replace('/\D/', '', (string) ($params['matricula'] ?? '')), '0'),
            (string) ($params['finalidade'] ?? '')]));
    }

    /** Pedidos de certidão que já entraram pelo caminho próprio, em qualquer desfecho — o que o limite vigiado conta. */
    public static function pedidosProprios(): int
    {
        return CertidaoPedido::where('tipo', self::TIPO)->whereNotNull('correlacao->certidao_escopo')->count();
    }

    public static function intencaoDe(?string $escopo): ?CertidaoPedido
    {
        return $escopo === null ? null : CertidaoPedido::where('tipo', self::TIPO)->where('correlacao->certidao_escopo', $escopo)->first();
    }

    public function pedir(array $params): RespostaProvider
    {
        if (! config('consultas.registradores.direta.protocolo.certidao', false)) {
            return $this->resposta('fatal', 'Pedido próprio de certidão ainda não liberado.');
        }
        $lote = app(RegistroCustoProvedor::class)->loteAtual();
        if (! User::find($params['user_id'] ?? null) || $lote === null
            || ! in_array($params['referencia_tipo'] ?? '', ['participante', 'cliente'], true)
            || (int) ($params['referencia_id'] ?? 0) <= 0
            || ! in_array((string) ($params['finalidade'] ?? ''), ['1', '2', '3', '4', '5'], true)
            || ltrim((string) preg_replace('/\D/', '', (string) ($params['matricula'] ?? '')), '0') === ''
            || (int) ($params['cartorio'] ?? 0) <= 0 || trim((string) ($params['municipio'] ?? '')) === ''
            || ! preg_match('/^[A-Za-z]{2}$/D', (string) ($params['uf'] ?? ''))) {
            return $this->resposta('fatal', 'O pedido não chegou com usuário, lote, alvo, imóvel e finalidade válidos. Nenhum ato foi enviado.');
        }
        $emolumento = (float) ($params['preco']['emolumento'] ?? 0);
        if ($emolumento <= 0 || ($motivo = $this->caixa->motivoSemCaixa($emolumento)) !== null) {
            return $this->resposta('fatal', $motivo ?? 'Cotação do emolumento ausente. Nenhum ato foi enviado.');
        }
        $escopo = self::escopoDe($params, $lote);
        [$pedido, $novo] = DB::transaction(function () use ($params, $escopo, $lote) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['certidao:'.$escopo]);
            $p = self::intencaoDe($escopo);
            if ($p) {
                return [$p, false];
            }
            $contexto = array_intersect_key($params, array_flip(['uf', 'municipio', 'cartorio', 'matricula', 'tipo_certidao',
                'finalidade', 'preco', 'prazo_minutos']));
            $p = CertidaoPedido::create([
                'user_id' => $params['user_id'], 'alvo_tipo' => $params['referencia_tipo'],
                $params['referencia_tipo'].'_id' => $params['referencia_id'],
                'alvo_documento' => Documento::normalizar($params['documento'] ?? '') ?? '',
                'tipo' => self::TIPO, 'slug_obter' => RpaRiDigitalCertidaoProvider::SLUG_CONFERIR, 'estado' => self::PREPARANDO,
                'correlacao' => ['certidao_escopo' => $escopo, 'chave_idempotencia' => (string) Str::uuid(), 'certidao_fase' => 'preparacao'],
                'alvo_contexto' => $contexto, 'consulta_lote_id' => $lote, 'solicitado_em' => now(),
            ]);

            return [$p, true];
        });
        if (! $novo) {
            return $this->doPedido($pedido);
        }
        $imovel = array_intersect_key($params, array_flip(['uf', 'municipio', 'cartorio', 'matricula']));
        $preparo = $this->rpa->riCertidaoPreparar($imovel);
        if (($preparo['estado'] ?? '') !== 'SUCESSO'
            || ($preparo['pedido_permitido'] ?? false) !== true
            || round((float) ($preparo['emolumento'] ?? 0), 2) !== round($emolumento, 2)
            || (float) ($preparo['saldo'] ?? -1) < $emolumento
            || ($preparo['credito_disponivel'] ?? false) !== true
            || ! preg_match('/^\d{6}$/D', (string) ($preparo['cns'] ?? ''))) {
            return $this->recusarAntesDoAto($pedido, 'A preparação ou a cotação do ONR não foi confirmada. Nenhum pedido foi enviado.',
                $this->resumoPreparo($preparo, $emolumento));
        }
        $c = $pedido->correlacao;
        $c['certidao_fase'] = 'envio';
        $c['certidao_cns'] = (string) $preparo['cns'];
        $c['certidao_dia'] = now('America/Sao_Paulo')->format('Ymd');
        $pedido->update(['correlacao' => $c]); // durável ANTES do único HTTP que pode debitar
        $this->avisar($pedido, 'tentativa');
        AcompanharCertidaoOnrJob::dispatch($pedido->id)->delay(now()->addMinutes(2));
        $r = $this->rpa->riCertidaoPedido($imovel + ['finalidade' => (string) $params['finalidade'],
            'chave_idempotencia' => $c['chave_idempotencia'], 'emolumento' => $emolumento]);
        if (in_array($r['estado'] ?? '', ['PROTOCOLADO', 'JA_EXISTE'], true)
            && preg_match(self::PROTOCOLO, (string) ($r['protocolo'] ?? ''))) {
            $this->confirmar($pedido, $r['protocolo'], is_numeric($r['emolumento_debitado'] ?? null) ? (float) $r['emolumento_debitado'] : null);
            $this->avisar($pedido->refresh(), 'protocolado');

            return $this->doPedido($pedido);
        }
        if (in_array($r['estado'] ?? '', self::ANTES_DO_ATO, true)) {
            return $this->recusarAntesDoAto($pedido, 'O ONR recusou o pedido antes do ato: '.$r['estado'], (string) $r['estado']);
        }
        $this->avisar($pedido, 'ambiguo', (string) ($r['estado'] ?? 'sem resposta'));

        // HTTP perdido, estado desconhecido ou ato sem prova: só a listagem decide, nunca outro pedido.
        return $this->doPedido($pedido->refresh());
    }

    public function ativar(CertidaoPedido $pedido, int $userId, ?int $loteId, string $protocolo): CertidaoPedido
    {
        if ($pedido->user_id !== $userId || $pedido->consulta_lote_id !== $loteId
            || ($pedido->correlacao['numero_pedido'] ?? '') !== $protocolo || ! isset($pedido->correlacao['certidao_escopo'])) {
            throw new \LogicException('Intenção de certidão pertence a outro pedido.');
        }
        if ($pedido->estado === self::PREPARANDO) {
            $pedido->update(['estado' => CertidaoPedido::SOLICITADA, 'proxima_verificacao_em' => now()->addMinute()]);
        }

        return $pedido;
    }

    public function confirmar(CertidaoPedido $pedido, string $protocolo, ?float $emolumentoDebitado): void
    {
        if (! preg_match(self::PROTOCOLO, $protocolo)) {
            throw new \LogicException('Protocolo de certidão inválido.');
        }
        DB::transaction(function () use ($pedido, $protocolo) {
            $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $atual = $p->correlacao['numero_pedido'] ?? null;
            if ($atual && $atual !== $protocolo) {
                throw new \LogicException('Protocolo gravado não pode ser substituído.');
            }
            $p->update(['correlacao' => array_replace($p->correlacao, ['numero_pedido' => $protocolo, 'certidao_fase' => 'confirmado'])]);
        });
        $pedido->refresh(); // protocolo salvo ANTES do ledger ou do registro comercial
        try {
            // A cotação foi conferida centavo a centavo antes do ato; sem leitura do débito, ela vale.
            $emolumento = $emolumentoDebitado ?? (float) ($pedido->alvo_contexto['preco']['emolumento'] ?? 0);
            if ($emolumento > 0) {
                DB::transaction(function () use ($pedido, $emolumento) {
                    $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
                    if ($p->correlacao['certidao_custo_registrado'] ?? false) {
                        return;
                    }
                    ProvedorCusto::create(['provedor' => 'ridigital',
                        'slug' => 'emolumento/'.self::TIPO.'/'.$p->correlacao['chave_idempotencia'],
                        'fonte_chave' => self::TIPO, 'custo_reais' => $emolumento,
                        'preco_cliente_reais' => $p->alvo_contexto['preco']['total'] ?? null,
                        'billable' => true, 'code' => 200, 'status' => 'sucesso',
                        'consulta_lote_id' => $p->consulta_lote_id, 'origem' => 'consulta', 'created_at' => now()]);
                    $p->update(['correlacao' => array_replace($p->correlacao, ['certidao_custo_registrado' => true])]);
                });
            }
            app(RegistroPedidosCartorio::class)->registrar(self::TIPO, (array) $pedido->alvo_contexto,
                $pedido->user_id, CartorioDocumentoPedido::ORIGEM_PROTOCOLO, $protocolo, $pedido->consulta_lote_id);
        } catch (\Throwable $e) {
            Log::error('Certidão ONR: protocolo salvo, contabilidade/registro pendente', ['pedido_id' => $pedido->id, 'erro' => $e->getMessage()]);
        }
    }

    /** Aviso à equipe a cada passo do modo vigiado. Falha de aviso nunca derruba o pedido. */
    public function avisar(CertidaoPedido $pedido, string $evento, ?string $detalhe = null): void
    {
        try {
            $admins = User::where('is_admin', true)->whereNotNull('email')->get();
            if ($admins->isEmpty()) {
                return;
            }
            $contexto = (array) ($pedido->alvo_contexto ?? []);
            $local = trim(($contexto['municipio'] ?? '').'/'.($contexto['uf'] ?? ''), '/');
            Notification::send($admins, new PedidoProprioCertidaoAdmin(
                pedidoId: $pedido->id,
                evento: $evento,
                protocolo: (string) ($pedido->correlacao['numero_pedido'] ?? ''),
                origem: isset($contexto['cartorio']) ? $contexto['cartorio'].'º RI de '.$local : $local,
                detalhe: $detalhe,
                loteId: $pedido->consulta_lote_id,
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function doPedido(CertidaoPedido $p): RespostaProvider
    {
        if ($protocolo = $p->correlacao['numero_pedido'] ?? null) {
            return new RespostaProvider('sucesso', 200, ['data' => [['numero_pedido' => $protocolo, '_pedido_certidao_id' => $p->id]]],
                billable: false, price: 0.0, origemRespondeu: true);
        }
        if ($p->estado === CertidaoPedido::FALHOU) {
            return $this->resposta('fatal', $p->erro ?? 'O pedido não foi enviado.');
        }

        return $this->resposta('retry', 'A resposta do pedido não foi confirmada. Reconciliação pela listagem; o ato não será repetido.');
    }

    private function recusarAntesDoAto(CertidaoPedido $p, string $motivo, ?string $detalhe = null): RespostaProvider
    {
        $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => $motivo, 'concluido_em' => now(),
            'correlacao' => array_replace((array) $p->correlacao, ['certidao_fase' => 'recusado_sem_ato'])]);
        $this->avisar($p, 'recusado', $detalhe);

        return $this->resposta('fatal', $motivo);
    }

    private function resumoPreparo(array $preparo, float $cotado): string
    {
        return implode(' · ', array_filter([
            'preparo '.($preparo['estado'] ?? 'sem resposta'),
            isset($preparo['mensagem']) ? Str::limit((string) $preparo['mensagem'], 120) : null,
            isset($preparo['emolumento']) ? 'portal R$ '.number_format((float) $preparo['emolumento'], 2, ',', '.').' x cotado R$ '.number_format($cotado, 2, ',', '.') : null,
            isset($preparo['saldo']) ? 'saldo R$ '.number_format((float) $preparo['saldo'], 2, ',', '.') : null,
            array_key_exists('credito_disponivel', $preparo) ? 'créditos '.(($preparo['credito_disponivel'] ?? false) ? 'cobrem' : 'não cobrem') : null,
            array_key_exists('pedido_permitido', $preparo) && ($preparo['pedido_permitido'] ?? false) !== true ? 'portão do robô desligado' : null,
        ]));
    }

    private function resposta(string $status, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem], 'data' => []], $mensagem, billable: false, price: 0.0);
    }
}
