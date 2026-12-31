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
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Pedido próprio da certidão de inteiro teor (F4), no molde da matrícula (`MatriculaOnrPedidoService`):
 * intenção em `certidao_pedidos` antes do HTTP, cotação conferida no preparo gratuito, protocolo gravado
 * antes de qualquer efeito, ato ambíguo nunca repetido — confere a mesma intenção durável. Cada tentativa avisa a
 * equipe (modo vigiado). Plano: docs/provedores/onr/pedido-proprio-certidao-plano.md
 */
class CertidaoOnrPedidoService
{
    public const PREPARANDO = 'cert_protocolando'; // cabe em certidao_pedidos.estado (varchar 20)

    public const TIPO = 'registradores_certidao';

    private const PROTOCOLO = '/^P\d{11}D$/D';

    /** Recusas do robô ANTES do ato: nada foi enviado ao cartório, o estorno não arrisca ato duplicado. */
    private const ANTES_DO_ATO = ['NAO_ENVIADO', 'SEM_SALDO', 'COTACAO_DIVERGENTE', 'TETO_EXCEDIDO', 'CREDITO_INDISPONIVEL',
        'PROTOCOLO_DESLIGADO', 'PEDIDO_INVALIDO', 'CHAVE_DIVERGENTE', 'JA_EXISTE_NA_ORIGEM', 'NAO_AUTORIZADO'];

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

    /** Intenções próprias com ato confirmado ou ainda possível; recusa comprovada não gasta piloto. */
    public static function pedidosProprios(): int
    {
        return CertidaoPedido::where('tipo', self::TIPO)->whereNotNull('correlacao->certidao_escopo')
            ->where(fn ($q) => $q->whereNull('correlacao->certidao_fase')
                ->orWhere('correlacao->certidao_fase', '!=', 'recusado_sem_ato'))->count();
    }

    public static function intencaoDe(?string $escopo): ?CertidaoPedido
    {
        return $escopo === null ? null : CertidaoPedido::where('tipo', self::TIPO)->where('correlacao->certidao_escopo', $escopo)->first();
    }

    public function pedir(array $params): RespostaProvider
    {
        $lote = app(RegistroCustoProvedor::class)->loteAtual();
        if (! User::find($params['user_id'] ?? null) || $lote === null
            || ! in_array($params['referencia_tipo'] ?? '', ['participante', 'cliente'], true)
            || (int) ($params['referencia_id'] ?? 0) <= 0
            || ! in_array((string) ($params['finalidade'] ?? ''), ['1', '2', '3', '4', '5'], true)
            || ! preg_match('/^(?:\d{1,7}|\d{16})$/D', (string) preg_replace('/\D/', '', (string) ($params['matricula'] ?? '')))
            || (int) preg_replace('/\D/', '', (string) ($params['matricula'] ?? '')) === 0
            || (int) ($params['cartorio'] ?? 0) <= 0 || trim((string) ($params['municipio'] ?? '')) === ''
            || ! preg_match('/^[A-Za-z]{2}$/D', (string) ($params['uf'] ?? ''))) {
            return $this->resposta('fatal', 'O pedido não chegou com usuário, lote, alvo, imóvel e finalidade válidos. Nenhum ato foi enviado.');
        }
        $escopo = self::escopoDe($params, $lote);
        if ($existente = self::intencaoDe($escopo)) {
            // A compra existente continua legível mesmo com gate fechado ou caixa já consumido.
            return $this->doPedido($existente);
        }
        if (! config('consultas.registradores.direta.protocolo.certidao', false)) {
            return $this->resposta('fatal', 'Pedido próprio de certidão ainda não liberado.');
        }
        if (config('consultas.registradores.direta.certidao.somente_admin', false)
            && ! User::find($params['user_id'])?->is_admin) {
            return $this->resposta('fatal', 'A emissão de inteiro teor está em validação interna. Nenhum pedido foi enviado.');
        }
        $emolumento = (float) ($params['preco']['emolumento'] ?? 0);
        if ($emolumento <= 0) {
            return $this->resposta('fatal', 'Cotação do emolumento ausente. Nenhum ato foi enviado.');
        }
        // Sem crédito nosso no ONR: o pedido espera (10/12/2026) ou, com a espera desligada, é recusado
        // antes de cobrar (25/09/2026). Ver EsperaCaixaOnr.
        $semCaixa = $this->caixa->motivoSemCaixa($emolumento);
        if ($semCaixa !== null && ! EsperaCaixaOnr::cobre(self::TIPO)) {
            return $this->resposta('fatal', $semCaixa);
        }
        [$pedido, $novo] = DB::transaction(function () use ($params, $escopo, $lote) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['certidao:onr:limite']);
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['certidao:'.$escopo]);
            $p = self::intencaoDe($escopo);
            if ($p) {
                return [$p, false];
            }
            $limite = (int) config('consultas.registradores.direta.certidao.limite_pedidos', -1);
            if ($limite >= 0 && self::pedidosProprios() >= $limite) {
                return [null, false];
            }
            $contexto = array_intersect_key($params, array_flip(['uf', 'municipio', 'cartorio', 'matricula', 'tipo_certidao',
                'finalidade', 'preco', 'prazo_minutos']));
            $p = CertidaoPedido::create([
                'user_id' => $params['user_id'], 'alvo_tipo' => $params['referencia_tipo'],
                $params['referencia_tipo'].'_id' => $params['referencia_id'],
                'alvo_documento' => Documento::normalizar($params['documento'] ?? '') ?? '',
                'tipo' => self::TIPO, 'slug_obter' => RpaRiDigitalCertidaoProvider::SLUG_CONFERIR, 'estado' => self::PREPARANDO,
                'correlacao' => ['certidao_escopo' => $escopo, 'chave_idempotencia' => (string) Str::uuid(), 'certidao_fase' => 'preparacao',
                    'certidao_reconciliar_em' => now()->addMinutes(10)->toIso8601String()],
                'alvo_contexto' => $contexto, 'consulta_lote_id' => $lote, 'solicitado_em' => now(),
                'proxima_verificacao_em' => now()->addMinutes(10),
            ]);

            return [$p, true];
        });
        if ($pedido === null) {
            return $this->resposta('fatal', 'A emissão de inteiro teor está temporariamente indisponível. Nenhum pedido foi enviado.');
        }
        if (! $novo) {
            return $this->doPedido($pedido);
        }
        if ($semCaixa !== null) {
            return $this->esperarCaixa($pedido, $emolumento);
        }

        return $this->executar($pedido);
    }

    /**
     * O ato: preparo, autorização e envio, com o que a intenção guardou. Chamado pelo `pedir()` na
     * hora e pelo `RetomarPedidoOnrJob` quando o pedido esperava crédito no ONR.
     */
    public function executar(CertidaoPedido $pedido): RespostaProvider
    {
        $params = (array) $pedido->alvo_contexto;
        $emolumento = (float) ($params['preco']['emolumento'] ?? 0);
        $imovel = array_intersect_key($params, array_flip(['uf', 'municipio', 'cartorio', 'matricula']));
        try {
            $preparo = $this->rpa->riCertidaoPreparar($imovel);
        } catch (\Throwable $e) {
            report($e);

            return $this->recusarAntesDoAto($pedido, 'Não foi possível preparar a emissão. Nenhum pedido foi enviado.');
        }
        $preparoOk = ($preparo['estado'] ?? '') === 'SUCESSO' && ($preparo['pedido_permitido'] ?? false) === true
            && round((float) ($preparo['emolumento'] ?? 0), 2) === round($emolumento, 2)
            && preg_match('/^\d{6}$/D', (string) ($preparo['cns'] ?? '')) === 1;
        // O portal leu o nosso crédito abaixo do emolumento: falta de caixa, não defeito do pedido.
        $semCredito = (is_numeric($preparo['saldo'] ?? null) && (float) $preparo['saldo'] < $emolumento)
            || (array_key_exists('credito_disponivel', $preparo) && $preparo['credito_disponivel'] !== true);
        if ($preparoOk && $semCredito && EsperaCaixaOnr::cobre(self::TIPO)) {
            return $this->esperarCaixa($pedido, $emolumento);
        }
        if (! $preparoOk
            || (float) ($preparo['saldo'] ?? -1) < $emolumento
            || ($preparo['credito_disponivel'] ?? false) !== true) {
            return $this->recusarAntesDoAto($pedido, ImovelDivergenteOnr::motivo($preparo)
                ?? 'A preparação ou a cotação do ONR não foi confirmada. Nenhum pedido foi enviado.',
                $this->resumoPreparo($preparo, $emolumento));
        }
        // Crédito voltou: a espera acaba aqui; se o portal recusar por saldo, ela reabre com o prazo original.
        if (EsperaCaixaOnr::aguardando($pedido)) {
            app(EsperaCaixaOnr::class)->encerrar($pedido, 'retomado');
        }
        // Sem autorização da produção o robô recusa o ato — ver AutorizacaoAtoPago (20/10/2026).
        if (! app(AutorizacaoAtoPago::class)->autorizar('certidao', (string) $pedido->correlacao['chave_idempotencia'], $pedido->consulta_lote_id, $emolumento)) {
            return $this->recusarAntesDoAto($pedido, 'O pedido não tem autorização de um usuário. Nenhum pedido foi enviado.', 'NAO_AUTORIZADO');
        }
        $c = $pedido->correlacao;
        $c['certidao_fase'] = 'envio';
        $c['certidao_cns'] = (string) $preparo['cns'];
        $c['certidao_dia'] = now('America/Sao_Paulo')->format('Ymd');
        $c['certidao_reconciliar_em'] = now()->addMinutes(2)->toIso8601String();
        $pedido->update(['correlacao' => $c, 'proxima_verificacao_em' => now()->addMinutes(2)]); // durável ANTES do ato
        $this->avisar($pedido, 'tentativa');
        AcompanharCertidaoOnrJob::dispatch($pedido->id)->onQueue($pedido->filaParceiro())->delay(now()->addMinutes(2));
        try {
            $r = $this->rpa->riCertidaoPedido($imovel + ['finalidade' => (string) $params['finalidade'],
                'chave_idempotencia' => $c['chave_idempotencia'], 'emolumento' => $emolumento]);
        } catch (\Throwable $e) {
            report($e);
            $r = ['estado' => 'AMBIGUO'];
        }
        if (in_array($r['estado'] ?? '', ['PROTOCOLADO', 'JA_EXISTE'], true)
            && preg_match(self::PROTOCOLO, (string) ($r['protocolo'] ?? ''))) {
            $this->registrarEvidencia($pedido, $r);
            $this->confirmar($pedido, $r['protocolo'], is_numeric($r['emolumento_debitado'] ?? null) ? (float) $r['emolumento_debitado'] : null);
            $this->avisar($pedido->refresh(), 'protocolado');

            return $this->doPedido($pedido);
        }
        if (in_array($r['estado'] ?? '', ['SEM_SALDO', 'CREDITO_INDISPONIVEL'], true) && EsperaCaixaOnr::cobre(self::TIPO)) {
            return $this->esperarCaixa($pedido, $emolumento);
        }
        if (in_array($r['estado'] ?? '', self::ANTES_DO_ATO, true)) {
            return $this->recusarAntesDoAto($pedido, 'O ONR recusou o pedido antes do ato: '.$r['estado'], (string) $r['estado']);
        }
        $this->avisar($pedido, 'ambiguo', (string) ($r['estado'] ?? 'sem resposta'));

        // HTTP perdido, estado desconhecido ou ato sem prova: confere a intenção, nunca outro pedido.
        return $this->doPedido($pedido->refresh());
    }

    public function ativar(CertidaoPedido $pedido, int $userId, ?int $loteId, string $protocolo): CertidaoPedido
    {
        if ($pedido->user_id !== $userId || $pedido->consulta_lote_id !== $loteId
            || ($pedido->correlacao['numero_pedido'] ?? '') !== $protocolo || ! isset($pedido->correlacao['certidao_escopo'])) {
            throw new \LogicException('Intenção de certidão pertence a outro pedido.');
        }
        // Esperando crédito no ONR ainda não há ato: fica fora da etapa 2 até o protocolo sair.
        if ($pedido->estado === self::PREPARANDO && ! EsperaCaixaOnr::aguardando($pedido)) {
            $pedido->update(['estado' => CertidaoPedido::SOLICITADA, 'proxima_verificacao_em' => now()->addSeconds(30)]);
            \App\Jobs\VerificarCertidaoPedidoJob::dispatch($pedido->id)->onQueue($pedido->filaParceiro())->delay($pedido->proxima_verificacao_em);
        }

        return $pedido;
    }

    public function confirmar(CertidaoPedido $pedido, string $protocolo, ?float $emolumentoDebitado): void
    {
        if (! preg_match(self::PROTOCOLO, $protocolo)) {
            throw new \LogicException('Protocolo de certidão inválido.');
        }
        DB::transaction(function () use ($pedido, $protocolo) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['certidao:protocolo:'.$protocolo]);
            $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if (CertidaoPedido::whereKeyNot($p->id)->where('tipo', self::TIPO)
                ->where('correlacao->numero_pedido', $protocolo)->exists()) {
                throw new \LogicException('Protocolo de certidão já pertence a outro pedido.');
            }
            $atual = $p->correlacao['numero_pedido'] ?? null;
            if ($atual && $atual !== $protocolo) {
                throw new \LogicException('Protocolo gravado não pode ser substituído.');
            }
            $p->update(['correlacao' => array_replace($p->correlacao, ['numero_pedido' => $protocolo, 'certidao_fase' => 'confirmado',
                'certidao_protocolo_confirmado_em' => $p->correlacao['certidao_protocolo_confirmado_em'] ?? now()->toIso8601String()])]);
        });
        $pedido->refresh(); // protocolo salvo ANTES do ledger ou do registro comercial
        try {
            // Protocolo prova o ato, não o valor debitado. Sem medição, registrar previsão explícita
            // preserva a estimativa do caixa sem transformar a cotação em débito comprovado.
            $emolumento = $emolumentoDebitado ?? (float) ($pedido->alvo_contexto['preco']['emolumento'] ?? 0);
            if ($emolumento > 0) {
                DB::transaction(function () use ($pedido, $emolumento, $emolumentoDebitado) {
                    $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
                    if ($p->correlacao['certidao_custo_registrado'] ?? false) {
                        return;
                    }
                    ProvedorCusto::create(['provedor' => 'ridigital',
                        'slug' => 'emolumento/'.self::TIPO.'/'.$p->correlacao['chave_idempotencia'],
                        'fonte_chave' => self::TIPO, 'custo_reais' => $emolumento,
                        'account_id' => $p->user?->accountOwner()->ownedAccount?->id,
                        'preco_cliente_reais' => $p->alvo_contexto['preco']['total'] ?? null,
                        'billable' => true, 'code' => 200, 'status' => $emolumentoDebitado === null ? 'estimado' : 'sucesso',
                        'consulta_lote_id' => $p->consulta_lote_id, 'origem' => 'consulta', 'created_at' => now()]);
                    $p->update(['correlacao' => array_replace($p->correlacao, ['certidao_custo_registrado' => true,
                        'certidao_custo_evidencia' => $emolumentoDebitado === null ? 'cotacao' : 'debito_medido',
                        'certidao_financeiro_revisar' => $emolumentoDebitado === null])]);
                });
            }
            DB::transaction(function () use ($pedido, $protocolo) {
                $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
                if ($p->correlacao['certidao_registro_confirmado'] ?? false) {
                    return;
                }
                $registro = CartorioDocumentoPedido::where('documento', self::TIPO)
                    ->where('numero_pedido', $protocolo)->where('consulta_lote_id', $p->consulta_lote_id)->first()
                    ?? app(RegistroPedidosCartorio::class)->registrar(self::TIPO, (array) $p->alvo_contexto,
                        $p->user_id, CartorioDocumentoPedido::ORIGEM_PROTOCOLO, $protocolo, $p->consulta_lote_id);
                if ($registro === null) {
                    throw new \RuntimeException('Bloqueio do pedido de cartório ainda não foi registrado.');
                }
                $p->update(['correlacao' => array_replace($p->correlacao, ['certidao_registro_confirmado' => true])]);
            });
        } catch (\Throwable $e) {
            Log::error('Certidão ONR: protocolo salvo, contabilidade/registro pendente', ['pedido_id' => $pedido->id, 'erro' => $e->getMessage()]);
        }
    }

    /** Evidência da mesma intenção; preserva dia real do nó e sinal de débito divergente. */
    public function registrarEvidencia(CertidaoPedido $pedido, array $estado): void
    {
        DB::transaction(function () use ($pedido, $estado) {
            $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $evidencia = array_intersect_key($estado, array_flip(['dia', 'cns', 'saldo_antes', 'saldo_depois',
                'emolumento_cotado', 'emolumento_debitado', 'debito_divergente']));
            $c = array_replace($p->correlacao, ['certidao_evidencia_no' => $evidencia]);
            if (preg_match('/^\d{8}$/D', (string) ($estado['dia'] ?? ''))) {
                $c['certidao_dia'] = $estado['dia'];
            }
            $p->update(['correlacao' => $c]);
        });
        $pedido->refresh();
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
        if ($p->estado !== CertidaoPedido::FALHOU && EsperaCaixaOnr::aguardando($p)) {
            return self::respostaAguardando($p);
        }
        if ($protocolo = $p->correlacao['numero_pedido'] ?? null) {
            return new RespostaProvider('sucesso', 200, ['data' => [['numero_pedido' => $protocolo, '_pedido_certidao_id' => $p->id]]],
                billable: false, price: 0.0, origemRespondeu: true);
        }
        if ($p->estado === CertidaoPedido::FALHOU) {
            return $this->resposta('fatal', $p->erro ?? 'O pedido não foi enviado.');
        }

        return $this->resposta('retry', 'A resposta do pedido não foi confirmada. A intenção gravada será conferida; o ato não será repetido.');
    }

    /**
     * Sem crédito nosso para o emolumento: o pedido fica de pé, pago, e o robô retoma depois. Fora das
     * conciliações enquanto espera (não houve ato). Vencido o prazo, falha sem ato (quem chamou devolve).
     */
    private function esperarCaixa(CertidaoPedido $p, float $emolumento): RespostaProvider
    {
        $c = (array) $p->correlacao;
        $c['certidao_fase'] = 'aguardando_caixa';
        $c['certidao_reconciliar_em'] = null;
        $p->update(['correlacao' => $c, 'proxima_verificacao_em' => null]);
        if (! app(EsperaCaixaOnr::class)->esperar($p, 'certidão de inteiro teor', $emolumento)) {
            app(EsperaCaixaOnr::class)->encerrar($p, 'vencida');

            return $this->recusarAntesDoAto($p, \App\Jobs\RetomarPedidoOnrJob::DEVOLUCAO, 'ESPERA_CAIXA_VENCIDA');
        }

        return self::respostaAguardando($p);
    }

    /** Etapa 1 "aceita" sem protocolo: o lote fecha em emissão, com o valor retido. */
    public static function respostaAguardando(CertidaoPedido $p): RespostaProvider
    {
        return new RespostaProvider('sucesso', 202, ['data' => [['numero_pedido' => '', '_pedido_certidao_id' => $p->id,
            '_aguardando_caixa' => true]]], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function recusarAntesDoAto(CertidaoPedido $p, string $motivo, ?string $detalhe = null): RespostaProvider
    {
        $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => $motivo, 'concluido_em' => now(),
            'proxima_verificacao_em' => null,
            'correlacao' => array_replace((array) $p->correlacao, ['certidao_fase' => 'recusado_sem_ato',
                'certidao_reconciliar_em' => null])]);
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
