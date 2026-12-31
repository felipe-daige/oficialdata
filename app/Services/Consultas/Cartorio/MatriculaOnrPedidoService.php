<?php

namespace App\Services\Consultas\Cartorio;

use App\Jobs\AcompanharMatriculaOnrJob;
use App\Models\CartorioDocumentoPedido;
use App\Models\CertidaoPedido;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Intenção antes do HTTP, protocolo antes de qualquer efeito, sem repetição do ato ambíguo. */
class MatriculaOnrPedidoService
{
    public const PREPARANDO = 'vm_protocolando';

    public function __construct(private RpaClient $rpa, private CaixaOnr $caixa) {}

    public function pedir(array $params): RespostaProvider
    {
        if (! config('consultas.registradores.direta.protocolo.matricula', false)) {
            return $this->resposta('fatal', 'Pedido próprio de matrícula ainda não liberado.');
        }
        $lote = app(RegistroCustoProvedor::class)->loteAtual();
        if (! User::find($params['user_id'] ?? null) || $lote === null
            || ! in_array($params['referencia_tipo'] ?? '', ['participante', 'cliente'], true)
            || (int) ($params['referencia_id'] ?? 0) <= 0
            || ! in_array((string) ($params['finalidade'] ?? ''), ['1', '2', '3'], true)) {
            return $this->resposta('fatal', 'O pedido não chegou com usuário, lote, alvo e finalidade válidos. Nenhum ato foi enviado.');
        }
        $emolumento = (float) ($params['preco']['emolumento'] ?? 0);
        if ($emolumento <= 0) {
            return $this->resposta('fatal', 'Cotação do emolumento ausente. Nenhum ato foi enviado.');
        }
        // Sem crédito nosso no ONR: o pedido espera (10/12/2026) ou, com a espera desligada, é recusado
        // antes de cobrar (25/09/2026). Ver EsperaCaixaOnr.
        $semCaixa = $this->caixa->motivoSemCaixa($emolumento);
        if ($semCaixa !== null && ! EsperaCaixaOnr::cobre('registradores_matricula')) {
            return $this->resposta('fatal', $semCaixa);
        }
        $escopo = hash('sha256', json_encode([$params['user_id'], $lote, $params['referencia_tipo'], $params['referencia_id'],
            Str::slug($params['uf'] ?? ''), Str::slug($params['municipio'] ?? ''), (int) ($params['cartorio'] ?? 0),
            ltrim(preg_replace('/\D/', '', (string) ($params['matricula'] ?? '')), '0'), $params['finalidade']]));
        [$pedido, $novo] = DB::transaction(function () use ($params, $escopo, $lote) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['vm:'.$escopo]);
            $p = CertidaoPedido::where('tipo', 'registradores_matricula')->where('correlacao->vm_escopo', $escopo)->first();
            if ($p) {
                return [$p, false];
            }
            $contexto = array_intersect_key($params, array_flip(['uf', 'municipio', 'cartorio', 'matricula', 'finalidade', 'preco']));
            $p = CertidaoPedido::create([
                'user_id' => $params['user_id'], 'alvo_tipo' => $params['referencia_tipo'],
                $params['referencia_tipo'].'_id' => $params['referencia_id'],
                'alvo_documento' => Documento::normalizar($params['documento'] ?? '') ?? '',
                'tipo' => 'registradores_matricula', 'slug_obter' => 'ri/vm/conferir', 'estado' => self::PREPARANDO,
                'correlacao' => ['vm_escopo' => $escopo, 'chave_idempotencia' => (string) Str::uuid(), 'vm_fase' => 'preparacao'],
                'alvo_contexto' => $contexto, 'consulta_lote_id' => $lote, 'solicitado_em' => now(),
            ]);

            return [$p, true];
        });
        if (! $novo) {
            return $this->doPedido($pedido);
        }
        if ($semCaixa !== null) {
            return $this->esperarCaixa($pedido, $emolumento);
        }

        return $this->executar($pedido);
    }

    /**
     * O ato: preparo, captcha, autorização e envio, com o que a intenção guardou. Chamado pelo
     * `pedir()` na hora e pelo `RetomarPedidoOnrJob` quando o pedido esperava crédito no ONR.
     */
    public function executar(CertidaoPedido $pedido): RespostaProvider
    {
        $params = (array) $pedido->alvo_contexto;
        $emolumento = (float) ($params['preco']['emolumento'] ?? 0);
        $imovel = array_intersect_key($params, array_flip(['uf', 'municipio', 'cartorio', 'matricula', 'finalidade']));
        // Formulário da visualização lê > 7 caracteres como CNM (medido 21/11/2026): `1.234.567` e
        // `0000000000021916` vão só com os dígitos. A intenção acima guarda o que o cliente mandou.
        $imovel['matricula'] = \App\Support\Consultas\MatriculaVm::paraOnr((string) ($imovel['matricula'] ?? ''));
        $preparo = $this->rpa->riVmPreparar($imovel);
        // Capital no formulário da visualização leva sufixo ("SÃO PAULO - CAPITAL"), que o catálogo
        // de municípios tira para o cliente. Lote #1176 (25/11/2026): "SÃO PAULO" voltou `matches=0`.
        // Uma repetição do preparo gratuito com o nome do formulário; o pedido segue com ele.
        if (str_contains((string) ($preparo['mensagem'] ?? ''), 'cidade/formulário (matches=0')
            && preg_match('/-\s*capital\s*$/iu', (string) ($imovel['municipio'] ?? '')) !== 1) {
            $comSufixo = ['municipio' => trim((string) $imovel['municipio']).' - CAPITAL'] + $imovel;
            $segundo = $this->rpa->riVmPreparar($comSufixo);
            if (($segundo['estado'] ?? '') === 'SUCESSO') {
                [$imovel, $preparo] = [$comSufixo, $segundo];
            }
        }
        $preparoOk = ($preparo['estado'] ?? '') === 'SUCESSO' && ($preparo['pedido_permitido'] ?? false) === true
            && round((float) ($preparo['emolumento'] ?? 0), 2) === round($emolumento, 2);
        // O portal leu o nosso crédito abaixo do emolumento: falta de caixa, não defeito do pedido.
        if ($preparoOk && is_numeric($preparo['saldo'] ?? null) && (float) $preparo['saldo'] < $emolumento
            && EsperaCaixaOnr::cobre('registradores_matricula')) {
            return $this->esperarCaixa($pedido, $emolumento);
        }
        if (! $preparoOk || (float) ($preparo['saldo'] ?? -1) < $emolumento) {
            return $this->recusarAntesDoAto($pedido, ImovelDivergenteOnr::motivo($preparo)
                ?? 'A preparação ou a cotação do ONR não foi confirmada. Nenhum pedido foi enviado.');
        }
        // Crédito voltou: a espera acaba aqui; se o portal recusar por saldo, ela reabre com o prazo original.
        if (EsperaCaixaOnr::aguardando($pedido)) {
            app(EsperaCaixaOnr::class)->encerrar($pedido, 'retomado');
        }
        // Sem autorização da produção o robô recusa o ato — ver AutorizacaoAtoPago (20/10/2026). Antes
        // do captcha, que também custa.
        $autorizacao = app(AutorizacaoAtoPago::class);
        if (! $autorizacao->autorizar('vm', (string) $pedido->correlacao['chave_idempotencia'], $pedido->consulta_lote_id, $emolumento)) {
            return $this->recusarAntesDoAto($pedido, 'O pedido não tem autorização de um usuário. Nenhum pedido foi enviado.');
        }
        // Recusa SEM ato provada pelo nó (formulário de volta + lista vazia + saldo intacto, 2026-10-15):
        // captcha recusado ganha UMA nova tentativa, com outro token e outra chave — a anterior ficou
        // gravada no nó como desfecho sem ato e nunca é reusada.
        for ($tentativa = 1; ; $tentativa++) {
            $token = null;
            if ($preparo['captcha'] ?? null) {
                // Solver só após os portões e o caixa. Testes de dinheiro usam fake, jamais token pago.
                // Os dois solvers CORREM JUNTOS e o primeiro token vence (2026-10-16). Em sequência, o
                // 2Captcha preso consumia 90 s antes de o capsolver começar (lote 975: 1m43s de captcha)
                // e, quando desistia, matava a consulta sem tentar o outro (lote 974). Um token a mais
                // custa centavos; cada tentativa é uma corrida nova, nunca o token recusado.
                $token = app(\App\Services\Captcha\RecaptchaV2Cascata::class)->resolver(
                    (string) $preparo['captcha'], (string) $preparo['url'], solvers: ['twocaptcha', 'capsolver'], tetoSegundos: 90);
                if ($token === null) {
                    return $this->recusarAntesDoAto($pedido, 'O desafio do ONR não foi resolvido. Nenhum pedido foi enviado.');
                }
            }
            $c = $pedido->correlacao;
            $c['vm_fase'] = 'envio';
            if ($tentativa > 1) {
                $c['chave_idempotencia'] = (string) Str::uuid();
                $c['vm_tentativas_sem_ato'] = $tentativa - 1;
                if (! $autorizacao->autorizar('vm', $c['chave_idempotencia'], $pedido->consulta_lote_id, $emolumento)) {
                    return $this->recusarAntesDoAto($pedido, 'O pedido não tem autorização de um usuário. Nenhum pedido foi enviado.');
                }
            }
            $pedido->update(['correlacao' => $c]); // durável ANTES do único HTTP que pode debitar
            if ($tentativa === 1) {
                AcompanharMatriculaOnrJob::dispatch($pedido->id)->onQueue($pedido->filaParceiro())->delay(now()->addMinutes(2));
            }
            $r = $this->rpa->riVmPedido($imovel + ['chave_idempotencia' => $c['chave_idempotencia'],
                'emolumento' => $emolumento, 'captcha_token' => $token]);
            if (in_array($r['estado'] ?? '', ['PROTOCOLADO', 'JA_EXISTE'], true)
                && preg_match('/^VM\d{6,}$/D', (string) ($r['protocolo'] ?? ''))) {
                $this->confirmar($pedido, $r['protocolo'], is_numeric($r['emolumento_debitado'] ?? null) ? (float) $r['emolumento_debitado'] : null);

                return $this->doPedido($pedido->refresh());
            }
            if (in_array($r['estado'] ?? '', ['CAPTCHA_RECUSADO', 'NAO_PROTOCOLADO', 'RECUSADO_ORIGEM'], true)) {
                Log::warning('Matrícula ONR: pedido recusado sem ato', ['pedido_id' => $pedido->id, 'tentativa' => $tentativa,
                    'estado' => $r['estado'], 'mensagem' => $r['mensagem'] ?? null]);
                if ($r['estado'] === 'RECUSADO_ORIGEM') {
                    $motivo = trim((string) ($r['mensagem'] ?? ''));

                    return $this->recusarAntesDoAto($pedido, 'O cartório recusou o pedido'.($motivo !== '' ? ': '.rtrim($motivo, '.') : '').'. Nada foi cobrado.');
                }
                if ($tentativa < 2) {
                    continue;
                }

                return $this->recusarAntesDoAto($pedido, 'O portal do registro de imóveis não aceitou o pedido e nada foi cobrado. Pode pedir de novo.');
            }
            if (($r['estado'] ?? '') === 'SEM_SALDO' && EsperaCaixaOnr::cobre('registradores_matricula')) {
                return $this->esperarCaixa($pedido, $emolumento);
            }
            if (in_array($r['estado'] ?? '', ['SEM_SALDO', 'COTACAO_DIVERGENTE', 'TETO_EXCEDIDO', 'CAPTCHA_NECESSARIO',
                'PROTOCOLO_DESLIGADO', 'PEDIDO_INVALIDO', 'CHAVE_DIVERGENTE', 'NAO_AUTORIZADO'], true)) {
                return $this->recusarAntesDoAto($pedido, 'O ONR recusou o pedido antes do ato: '.$r['estado']);
            }

            break;
        }

        // HTTP perdido / estado desconhecido / candidato na origem: somente a listagem decide.
        return $this->doPedido($pedido->refresh());
    }

    public function ativar(CertidaoPedido $pedido, int $userId, ?int $loteId, string $protocolo): CertidaoPedido
    {
        if ($pedido->user_id !== $userId || $pedido->consulta_lote_id !== $loteId
            || ($pedido->correlacao['numero_pedido'] ?? '') !== $protocolo || ! isset($pedido->correlacao['vm_escopo'])) {
            throw new \LogicException('Intenção de matrícula pertence a outro pedido.');
        }
        // Esperando crédito no ONR ainda não há ato: fica fora da etapa 2 até o protocolo sair.
        if ($pedido->estado === self::PREPARANDO && ! EsperaCaixaOnr::aguardando($pedido)) {
            $pedido->update(['estado' => CertidaoPedido::SOLICITADA, 'proxima_verificacao_em' => now()->addMinute()]);
        }

        return $pedido;
    }

    public function confirmar(CertidaoPedido $pedido, string $protocolo, ?float $emolumento): void
    {
        if (! preg_match('/^VM\d{6,}$/D', $protocolo)) {
            throw new \LogicException('Protocolo VM inválido.');
        }
        DB::transaction(function () use ($pedido, $protocolo) {
            $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $atual = $p->correlacao['numero_pedido'] ?? null;
            if ($atual && $atual !== $protocolo) {
                throw new \LogicException('Protocolo gravado não pode ser substituído.');
            }
            $p->update(['correlacao' => array_replace($p->correlacao, ['numero_pedido' => $protocolo, 'vm_fase' => 'confirmado'])]);
        });
        $pedido->refresh(); // protocolo salvo ANTES do ledger ou registro comercial
        try {
            if ($emolumento !== null && $emolumento > 0) {
                DB::transaction(function () use ($pedido, $emolumento) {
                    $p = CertidaoPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
                    if ($p->correlacao['vm_custo_registrado'] ?? false) {
                        return;
                    }
                    ProvedorCusto::create(['provedor' => 'ridigital',
                        'slug' => 'emolumento/registradores_matricula/'.$p->correlacao['chave_idempotencia'],
                        'fonte_chave' => 'registradores_matricula', 'custo_reais' => $emolumento,
                        'preco_cliente_reais' => $p->alvo_contexto['preco']['total'] ?? null,
                        'billable' => true, 'code' => 200, 'status' => 'sucesso',
                        'consulta_lote_id' => $p->consulta_lote_id, 'origem' => 'consulta', 'created_at' => now()]);
                    $p->update(['correlacao' => array_replace($p->correlacao, ['vm_custo_registrado' => true])]);
                });
            }
            app(RegistroPedidosCartorio::class)->registrar('registradores_matricula', (array) $pedido->alvo_contexto,
                $pedido->user_id, CartorioDocumentoPedido::ORIGEM_PROTOCOLO, $protocolo, $pedido->consulta_lote_id);
        } catch (\Throwable $e) {
            Log::error('Matrícula ONR: protocolo salvo, contabilidade/registro pendente', ['pedido_id' => $pedido->id, 'erro' => $e->getMessage()]);
        }
    }

    private function doPedido(CertidaoPedido $p): RespostaProvider
    {
        if ($p->estado !== CertidaoPedido::FALHOU && EsperaCaixaOnr::aguardando($p)) {
            return self::respostaAguardando($p);
        }
        if ($protocolo = $p->correlacao['numero_pedido'] ?? null) {
            return new RespostaProvider('sucesso', 200, ['data' => [['numero_pedido' => $protocolo, '_pedido_vm_id' => $p->id]]],
                billable: false, price: 0.0, origemRespondeu: true);
        }
        if ($p->estado === CertidaoPedido::FALHOU) {
            return $this->resposta('fatal', $p->erro ?? 'O pedido não foi enviado.');
        }

        return $this->resposta('retry', 'A resposta do pedido não foi confirmada. Reconciliação pela listagem; o ato não será repetido.');
    }

    /**
     * Sem crédito nosso para o emolumento: o pedido fica de pé, pago, e o robô retoma depois. Vencido
     * o prazo, falha sem ato (quem chamou devolve).
     */
    private function esperarCaixa(CertidaoPedido $p, float $emolumento): RespostaProvider
    {
        $c = (array) $p->correlacao;
        $c['vm_fase'] = 'aguardando_caixa';
        $p->update(['correlacao' => $c]);
        if (! app(EsperaCaixaOnr::class)->esperar($p, 'visualização de matrícula', $emolumento)) {
            app(EsperaCaixaOnr::class)->encerrar($p, 'vencida');

            return $this->recusarAntesDoAto($p, \App\Jobs\RetomarPedidoOnrJob::DEVOLUCAO);
        }

        return self::respostaAguardando($p);
    }

    /** Etapa 1 "aceita" sem protocolo: o lote fecha em emissão, com o valor retido. */
    public static function respostaAguardando(CertidaoPedido $p): RespostaProvider
    {
        return new RespostaProvider('sucesso', 202, ['data' => [['numero_pedido' => '', '_pedido_vm_id' => $p->id,
            '_aguardando_caixa' => true]]], billable: false, price: 0.0, origemRespondeu: true);
    }

    private function recusarAntesDoAto(CertidaoPedido $p, string $motivo): RespostaProvider
    {
        $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => $motivo, 'concluido_em' => now(),
            'correlacao' => array_replace((array) $p->correlacao, ['vm_fase' => 'recusado_sem_ato'])]);

        return $this->resposta('fatal', $motivo);
    }

    private function resposta(string $status, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem], 'data' => []], $mensagem, billable: false, price: 0.0);
    }
}
