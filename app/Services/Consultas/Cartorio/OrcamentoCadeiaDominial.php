<?php

namespace App\Services\Consultas\Cartorio;

use App\Actions\Clientes\GarantirEmpresaPropria;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Admin\ComercialParametroService;
use App\Services\Analista\ParcelaSemCortesia;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte as Fonte;
use App\Services\Consultas\Tjgo\OrcamentoCertidao;
use App\Services\SaldoService;
use App\Support\AccountContext;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\Documento;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Máquina da cadeia dominial (tipo 18 do RI Digital), BETA. Contrato:
 * docs/provedores/onr/cadeia-dominial.md.
 *
 *   orcamento ──(cartório informa o valor)──▶ aguarda_aprovacao ──(aprovar: débito único)──▶ quitando
 *       │                                         │                                            │
 *       └──── cancelar / cartório cancela ────────┴── prazo vence ──▶ cancelado (R$ 0)          ▼
 *                                                           solicitada → … → baixada (trilha do inteiro teor)
 *
 * 🔴 Depois do clique pago (`btnConcluir`) sem débito provado o pedido fica em CONFERÊNCIA HUMANA:
 * sem segundo clique e sem estorno automático. Estorno só quando o robô prova que não clicou.
 *
 * Os estados `orcamento`/`aguarda_aprovacao`/`cancelado` são os do TJGO ({@see OrcamentoCertidao}),
 * fora do sweep de emissão; `quitando` é desta classe e também fica fora dele.
 */
class OrcamentoCadeiaDominial
{
    public const COTANDO = OrcamentoCertidao::COTANDO;

    public const AGUARDA = OrcamentoCertidao::AGUARDA;

    public const QUITANDO = 'quitando';

    public const CANCELADO = OrcamentoCertidao::CANCELADO;

    /** Estados em que o pedido ainda não virou emissão no cartório. */
    public const PREVIOS = [self::COTANDO, self::AGUARDA, self::QUITANDO];

    /** A ONR cancela o pedido 3 dias corridos depois do orçamento; vencemos 1 dia antes. */
    public const VALIDADE_DIAS = 2;

    /**
     * Orçamento lido com atraso (robô sem achar o pedido, como o #181 de 08 a 10/12/2026) não pode nascer
     * vencido: o cliente tem ao menos este tempo, sem passar do cancelamento da ONR menos a folga abaixo.
     */
    public const PRAZO_MINIMO_HORAS = 24;

    public const FOLGA_CANCELAMENTO_ONR_HORAS = 2;

    public const STATUS_AGUARDANDO_ORCAMENTO = 'AGUARDANDO_ORCAMENTO';

    public const STATUS_AGUARDANDO_APROVACAO = 'AGUARDANDO_APROVACAO';

    /**
     * Pedido a R$ 0. O lote nasce aqui, com `creditos_cobrados = 0`: o id dele é o protocolo da API.
     *
     * @param  array{imovel_uf: string, imovel_municipio: string, imovel_cartorio: int|string, imovel_matricula: string, imovel_finalidade?: int|string}  $alvo
     */
    public function solicitar(User $dono, array $alvo, ?string $origem = null): CertidaoPedido
    {
        $this->exigir(Fonte::habilitada(), 'A certidão de cadeia dominial ainda não está disponível.');
        $this->exigir(! ExigeDeposito::bloqueada(Fonte::CHAVE, $dono->id), ExigeDeposito::MOTIVO);
        $imovel = $this->imovel($alvo);
        $cliente = app(GarantirEmpresaPropria::class)->execute($dono->accountOwner());
        $this->exigir($cliente !== null && Documento::normalizar((string) $cliente->documento) !== '',
            'Cadastre o CPF ou CNPJ da sua empresa antes de pedir a certidão.');

        return DB::transaction(function () use ($dono, $imovel, $origem, $cliente) {
            User::whereKey($dono->id)->lockForUpdate()->firstOrFail();
            $existente = CertidaoPedido::where('user_id', $dono->id)->where('tipo', Fonte::CHAVE)
                ->where('correlacao->imovel_chave', $imovel['chave'])
                ->whereIn('estado', [...self::PREVIOS, ...CertidaoPedido::ABERTOS])->first();
            if ($existente) {
                return $existente;
            }

            // O lote nasce CONCLUÍDO, como o do monitor registral: quem conta o andamento é o pedido. Aberto, a
            // expiração de 20 min o fechava como `erro` (lote #1269, o primeiro real) e o histórico mentia.
            $lote = ConsultaLote::create([
                'user_id' => $dono->id, 'cliente_id' => $cliente->id, 'plano_id' => null,
                'status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now(), 'total_participantes' => 1,
                'creditos_cobrados' => 0, 'tab_id' => (string) Str::uuid(),
                'fontes_selecionadas' => [Fonte::CHAVE], 'origem' => $origem,
            ]);
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente',
                'alvo_documento' => Documento::normalizar((string) $cliente->documento),
                'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
                'resultado_dados' => [Fonte::CHAVE => $this->bloco(self::STATUS_AGUARDANDO_ORCAMENTO,
                    'Pedido enviado ao cartório. Ele informa o valor do emolumento em até 3 dias úteis; nada é cobrado antes da sua aprovação.'),
                    '_fontes_meta' => [Fonte::CHAVE => self::meta()]],
            ]);

            $novo = CertidaoPedido::create([
                'user_id' => $dono->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente',
                'alvo_documento' => Documento::normalizar((string) $cliente->documento),
                'tipo' => Fonte::CHAVE, 'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO,
                'estado' => self::COTANDO, 'consulta_lote_id' => $lote->id, 'tentativas' => 0,
                'alvo_contexto' => ['imovel' => $imovel['dados'], 'canal' => $origem === 'api' ? MargemOnrResolver::CANAL_API : null, 'preco' => ['total' => 0]],
                'correlacao' => [
                    'imovel_chave' => $imovel['chave'], 'finalidade' => $imovel['finalidade'],
                    'chave_pedido' => (string) Str::uuid(), 'chave_quitar' => (string) Str::uuid(),
                    'solicitado_por' => $this->ator($dono),
                ],
                'solicitado_em' => now(),
            ]);
            DB::afterCommit(fn () => \App\Jobs\AndarCadeiaDominialJob::dispatch($novo->id, 'pedir'));

            return $novo;
        });
    }

    /**
     * Pedido de parceiro isento (Ficha do Imóvel, docs/plataforma/api/relatorios.md "Documentos"). Como o
     * `solicitar` da tela, com três diferenças: o requerente é o solicitante informado (a conta parceira não
     * tem empresa própria); a idempotência é a referência do parceiro, sem a deduplicação por imóvel (são
     * clientes diferentes); e o lote é `parceiro`, com o resumo do documento que a API de documentos lê.
     *
     * @param  array{documento?: mixed, nome?: mixed}  $solicitante
     */
    public function solicitarParceiro(Account $conta, array $alvo, array $solicitante, string $referencia): CertidaoPedido
    {
        $dono = $conta->owner;
        $this->exigir($dono !== null && Fonte::habilitada(), 'A certidão de cadeia dominial ainda não está disponível.');
        $this->exigir(! ExigeDeposito::bloqueada(Fonte::CHAVE, $dono->id), ExigeDeposito::MOTIVO);
        $imovel = $this->imovel($alvo);
        $documento = Documento::normalizar((string) ($solicitante['documento'] ?? ''));
        $this->exigir(Documento::valido($documento), 'Confira o CPF ou CNPJ de quem pede a certidão.');
        $nome = trim((string) ($solicitante['nome'] ?? ''));
        $ref = app(\App\Services\Relatorios\AlvoRelatorio::class)->resolver($dono, $documento, strlen($documento) === 11 ? 'PF' : 'PJ',
            $nome !== '' ? $nome : null, 'Solicitante do documento do imóvel');
        $cliente = $ref['tipo'] === 'cliente' ? $ref['id'] : null;
        $participante = $ref['tipo'] === 'participante' ? $ref['id'] : null;

        return DB::transaction(function () use ($conta, $dono, $imovel, $documento, $ref, $cliente, $participante, $referencia) {
            User::whereKey($dono->id)->lockForUpdate()->firstOrFail();
            $existente = CertidaoPedido::where('user_id', $dono->id)->where('tipo', Fonte::CHAVE)
                ->where('correlacao->parceiro->referencia', $referencia)->first();
            if ($existente) {
                return $existente;
            }

            $lote = ConsultaLote::create([
                'user_id' => $dono->id, 'cliente_id' => $cliente, 'plano_id' => null,
                'status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now(), 'total_participantes' => 1,
                'creditos_cobrados' => 0, 'tab_id' => 'doc-'.$referencia, 'fontes_selecionadas' => [Fonte::CHAVE], 'origem' => ConsultaLote::ORIGEM_PARCEIRO,
                'resultado_resumo' => ['documento_parceiro' => ['referencia' => $referencia, 'doc' => 'cadeia', 'chave' => Fonte::CHAVE, 'preco' => null]],
            ]);
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'cliente_id' => $cliente, 'participante_id' => $participante, 'alvo_tipo' => $ref['tipo'],
                'alvo_documento' => $documento, 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
                'resultado_dados' => [Fonte::CHAVE => $this->bloco(self::STATUS_AGUARDANDO_ORCAMENTO,
                    'Pedido enviado ao cartório. Ele informa o valor do emolumento em até 3 dias úteis; nada é cobrado antes da aprovação.'),
                    '_fontes_meta' => [Fonte::CHAVE => self::meta()]],
            ]);

            $novo = CertidaoPedido::create([
                'user_id' => $dono->id, 'cliente_id' => $cliente, 'participante_id' => $participante, 'alvo_tipo' => $ref['tipo'],
                'alvo_documento' => $documento, 'tipo' => Fonte::CHAVE, 'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO,
                'estado' => self::COTANDO, 'consulta_lote_id' => $lote->id, 'tentativas' => 0,
                'alvo_contexto' => ['imovel' => $imovel['dados'], 'canal' => null, 'preco' => ['total' => 0]],
                'correlacao' => [
                    'imovel_chave' => $imovel['chave'], 'finalidade' => $imovel['finalidade'],
                    'chave_pedido' => (string) Str::uuid(), 'chave_quitar' => (string) Str::uuid(),
                    'solicitado_por' => $dono->id, 'parceiro' => ['conta' => (int) $conta->id, 'referencia' => $referencia, 'isento' => true],
                ],
                'solicitado_em' => now(),
            ]);
            DB::afterCommit(fn () => \App\Jobs\AndarCadeiaDominialJob::dispatch($novo->id, 'pedir')->onQueue(config('api.relatorios.fila')));

            return $novo;
        });
    }

    /**
     * Aprovação do parceiro isento: sem débito (o cliente pagou ao parceiro). Confere a versão, o prazo e se o
     * cartório não subiu acima de `$emolumentoMax`, e segue para a quitação como a aprovação da tela.
     */
    public function aprovarParceiro(CertidaoPedido $pedido, Account $conta, string $versao, float $emolumentoMax): CertidaoPedido
    {
        return DB::transaction(function () use ($pedido, $conta, $versao, $emolumentoMax) {
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', (int) $conta->owner_user_id)->where('tipo', Fonte::CHAVE)
                ->where('correlacao->parceiro->conta', (int) $conta->id)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            $o = (array) ($c['orcamento'] ?? []);
            $this->exigir(hash_equals((string) ($o['versao'] ?? ''), $versao), 'O orçamento mudou. Confira o valor atualizado antes de aprovar.');
            if (isset($c['aprovado_em'])) {
                return $p;
            }
            $this->exigir($p->estado === self::AGUARDA, 'Não há orçamento para aprovar.');
            $this->exigir(now()->lt(Carbon::parse($o['vence_em'])), 'O orçamento venceu. Faça um novo pedido.');
            $emolumento = round((float) $o['emolumento'], 2);
            $this->exigir($emolumento <= round($emolumentoMax, 2), 'O valor do cartório subiu: era '.round($emolumentoMax, 2).', agora é '.$emolumento.'.');
            $ctx = (array) $p->alvo_contexto;
            $ctx['preco'] = ['total' => (float) $o['total'], 'emolumento' => $emolumento, 'servico' => (float) $o['taxa']];
            $c['aprovado_em'] = now()->toIso8601String();
            $c['aprovado_por'] = (int) $conta->owner_user_id;
            $p->update(['estado' => self::QUITANDO, 'correlacao' => $c, 'alvo_contexto' => $ctx]);
            $this->atualizarCard($p, 'EM_EMISSAO', 'Orçamento aprovado. Estamos pagando o emolumento ao cartório.');
            if (app(\App\Services\Api\TetoCartorioParceiro::class)->cartorio($conta, $p, $emolumento, \App\Jobs\QuitarCadeiaDominialJob::class)) {
                return $p;
            }
            DB::afterCommit(fn () => \App\Jobs\QuitarCadeiaDominialJob::dispatch($p->id)->onQueue(config('api.relatorios.fila')));

            return $p;
        });
    }

    /** Protocolo `P…D` que o robô devolveu ao pedido R$ 0. */
    public function registrarProtocolo(CertidaoPedido $pedido, string $protocolo): void
    {
        $this->exigir(preg_match('/^P\d{11}D$/D', $protocolo) === 1, 'Protocolo do portal fora do formato.');
        DB::transaction(function () use ($pedido, $protocolo) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if (($c['numero_pedido'] ?? $protocolo) !== $protocolo) {
                throw new \LogicException('Pedido de cadeia dominial com dois protocolos.');
            }
            $c['numero_pedido'] = $protocolo;
            $c['protocolado_em'] ??= now()->toIso8601String();
            $p->update(['correlacao' => $c]);
        });
    }

    /** O cartório informou o valor. Preço congelado aqui, com versão: é ele que o cliente aprova. */
    public function registrarOrcamento(CertidaoPedido $pedido, float $emolumento, CarbonInterface $orcadoEm): void
    {
        $this->exigir($emolumento > 0, 'Orçamento sem valor.');
        DB::transaction(function () use ($pedido, $emolumento, $orcadoEm) {
            $p = $this->travar($pedido);
            if ($p->estado !== self::COTANDO) {
                return; // orçamento já lido: o carrinho não é reaberto por isso
            }
            $ctx = (array) $p->alvo_contexto;
            $parceiro = isset($p->correlacao['parceiro']);
            // Parceiro isento: o preço do Gratuito (user 0), nunca o plano da conta parceira.
            $preco = PrecoOnr::detalhar(PrecoOnr::CADEIA, $emolumento,
                (float) app(ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48),
                $parceiro ? ['user_id' => 0] : array_filter(['user_id' => $p->user_id, 'canal' => $ctx['canal'] ?? null]));
            if ($parceiro) {
                $lote = ConsultaLote::find($p->consulta_lote_id);
                $resumo = (array) $lote?->resultado_resumo;
                $resumo['documento_parceiro']['aguarda_aprovacao'] = true;
                $resumo['documento_parceiro']['preco'] = ['taxa' => round((float) $preco['taxa_servico'], 2), 'execucao' => round((float) $preco['custo_api'], 2),
                    'emolumento' => round($emolumento, 2), 'total' => round((float) $preco['total'], 2)];
                $lote?->update(['resultado_resumo' => $resumo]);
            }
            $c = (array) $p->correlacao;
            $c['orcamento'] = [
                'versao' => (string) Str::uuid(),
                'emolumento' => round($emolumento, 2),
                'taxa' => round($preco['total'] - $emolumento, 2),
                'total' => $preco['total'],
                'orcado_em' => Carbon::instance($orcadoEm)->toIso8601String(),
                'vence_em' => self::vencimento($orcadoEm)->toIso8601String(),
                'lido_em' => now()->toIso8601String(),
            ];
            $p->update(['estado' => self::AGUARDA, 'correlacao' => $c]);
            $this->atualizarCard($p, self::STATUS_AGUARDANDO_APROVACAO, 'O cartório informou o valor. Aprove até '
                .Carbon::parse($c['orcamento']['vence_em'])->timezone('America/Sao_Paulo')->format('d/m/Y H:i')
                .' para seguir com a emissão.');
        });
    }

    public function aprovar(CertidaoPedido $pedido, User $dono, string $versao): CertidaoPedido
    {
        return DB::transaction(function () use ($pedido, $dono, $versao) {
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', $dono->id)->where('tipo', Fonte::CHAVE)
                ->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            $o = (array) ($c['orcamento'] ?? []);
            $this->exigir(hash_equals((string) ($o['versao'] ?? ''), $versao), 'O orçamento mudou. Confira o valor atualizado antes de aprovar.');
            if (isset($c['aprovado_em'])) {
                return $p; // reenvio não debita outra vez
            }
            $this->exigir($p->estado === self::AGUARDA, 'Não há orçamento para aprovar.');
            $this->exigir(now()->lt(Carbon::parse($o['vence_em'])), 'O orçamento venceu. Faça um novo pedido.');
            $total = (float) $o['total'];
            $saldo = app(SaldoService::class);
            $this->exigir($saldo->hasEnough($dono, $total), $saldo->motivoIndisponibilidade($dono, $total) ?? 'Saldo insuficiente.');
            // Emolumento é dinheiro de terceiro: crédito de campanha não paga.
            $parcela = ParcelaSemCortesia::de([Fonte::CHAVE], [Fonte::CHAVE => $total]);
            $this->exigir($parcela <= 0 || $saldo->saldoProprioSuficiente($dono, $total, $parcela), $saldo->motivoSaldoProprio());
            $lote = ConsultaLote::findOrFail($p->consulta_lote_id);
            $this->exigir((bool) $saldo->debitar($dono, $total, 'consulta_lote', 'Cadeia dominial: orçamento #'.$p->id.' aprovado', $lote,
                parcelaSemCortesia: $parcela), 'Não foi possível debitar o saldo.');
            // Volume do mês (07/12/2026): o ato pago ocupa uma posição no contador do cartório.
            $c['volume_registro_id'] = app(\App\Services\Consultas\VolumeMensal::class)
                ->registrar($dono, \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, Fonte::CHAVE, 'pedido:'.$p->id, (int) $lote->id);
            $lote->update(['creditos_cobrados' => $total]);
            $ctx = (array) $p->alvo_contexto;
            $ctx['preco'] = ['total' => $total, 'emolumento' => (float) $o['emolumento'], 'servico' => (float) $o['taxa']];
            $c['aprovado_em'] = now()->toIso8601String();
            $c['aprovado_por'] = $this->ator($dono);
            $p->update(['estado' => self::QUITANDO, 'correlacao' => $c, 'alvo_contexto' => $ctx]);
            $this->atualizarCard($p, 'EM_EMISSAO', 'Orçamento aprovado. Estamos pagando o emolumento ao cartório.', ['preco' => $total]);
            DB::afterCommit(fn () => \App\Jobs\QuitarCadeiaDominialJob::dispatch($p->id));

            return $p;
        });
    }

    public function cancelar(CertidaoPedido $pedido, User $dono): void
    {
        DB::transaction(function () use ($pedido, $dono) {
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', $dono->id)->where('tipo', Fonte::CHAVE)
                ->lockForUpdate()->firstOrFail();
            $this->exigir(in_array($p->estado, [self::COTANDO, self::AGUARDA], true),
                'Pedido já aprovado: fale com a equipe para conferir a emissão e o pagamento.');
            $this->encerrar($p, 'Pedido cancelado. Nada foi cobrado.');
        });
    }

    /** Prazo do orçamento vencido sem aprovação, ou o cartório cancelou: encerra a R$ 0. */
    public function expirar(CertidaoPedido $pedido, ?string $motivo = null): void
    {
        DB::transaction(function () use ($pedido, $motivo) {
            $p = $this->travar($pedido);
            if (! in_array($p->estado, [self::COTANDO, self::AGUARDA], true)) {
                return;
            }
            if ($motivo === null) {
                $vence = ((array) $p->correlacao)['orcamento']['vence_em'] ?? null;
                if ($p->estado !== self::AGUARDA || $vence === null || now()->lt(Carbon::parse($vence))) {
                    return;
                }
            }
            $this->encerrar($p, $motivo ?? 'O orçamento venceu sem aprovação. Nada foi cobrado; faça um novo pedido quando quiser.');
        });
    }

    /** Robô PROVOU que não clicou: devolve o valor aprovado uma vez e encerra. */
    public function estornarSemAto(CertidaoPedido $pedido, string $motivo): void
    {
        DB::transaction(function () use ($pedido, $motivo) {
            $p = $this->travar($pedido);
            // Conferência humana = pode ter havido clique pago: nada se devolve sozinho.
            if ($p->estado !== self::QUITANDO || (((array) $p->correlacao)['cadeia_conferencia_humana'] ?? false)) {
                return;
            }
            $total = (float) (((array) $p->alvo_contexto)['preco']['total'] ?? 0);
            $ja = SaldoTransacao::where('source_type', CertidaoPedido::class)->where('source_id', $p->id)
                ->where('type', 'consulta_refund')->exists();
            // Parceiro isento não pagou aqui: quem devolve é ele, ao cliente dele.
            if ($total > 0 && ! $ja && $p->user && ! isset($p->correlacao['parceiro'])) {
                app(SaldoService::class)->add($p->user, $total, 'consulta_refund', 'Cadeia dominial: pedido #'.$p->id.' não pago ao cartório', $p);
            }
            // Volume do mês (07/12/2026): o ato devolvido libera a posição.
            app(\App\Services\Consultas\FranquiaCota::class)->estornarRegistro(((array) $p->correlacao)['volume_registro_id'] ?? null);
            $c = (array) $p->correlacao;
            $c['quitacao'] = ['estado' => 'RECUSADO_SEM_ATO', 'motivo' => $motivo, 'em' => now()->toIso8601String()];
            $p->update(['correlacao' => $c]);
            $this->encerrar($p, 'Não foi possível pagar o cartório e nada foi cobrado dele. O valor voltou ao seu saldo.');
        });
    }

    /** Depois do clique pago sem prova de débito: nada se repete nem se devolve sozinho. */
    public function marcarConferenciaHumana(CertidaoPedido $pedido, array $resposta): void
    {
        DB::transaction(function () use ($pedido, $resposta) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($c['cadeia_conferencia_humana'] ?? false) {
                return;
            }
            $c['cadeia_conferencia_humana'] = true;
            $c['quitacao'] = ['estado' => (string) ($resposta['estado'] ?? 'AMBIGUO'), 'motivo' => (string) ($resposta['motivo'] ?? ''),
                'creditos_antes' => $resposta['creditos_antes'] ?? null, 'creditos_depois' => $resposta['creditos_depois'] ?? null,
                'em' => now()->toIso8601String()];
            $p->update(['correlacao' => $c, 'erro' => 'Quitação da cadeia dominial sem prova de débito: conferência humana.']);
            $this->atualizarCard($p, 'EM_EMISSAO', 'Orçamento aprovado. O pagamento ao cartório está em conferência pela nossa equipe.');
        });
    }

    /** Débito provado: entra na trilha do inteiro teor (sweep, PDF, validador, entrega). */
    /** @return bool false = o pedido já não estava em `quitando` (quem chama alerta). */
    public function registrarQuitacao(CertidaoPedido $pedido, array $resposta): bool
    {
        return DB::transaction(function () use ($pedido, $resposta) {
            $p = $this->travar($pedido);
            if ($p->estado !== self::QUITANDO) {
                return false;
            }
            $c = (array) $p->correlacao;
            $emolumento = (float) ($c['orcamento']['emolumento'] ?? 0);
            $c['quitacao'] = ['estado' => 'QUITADO', 'creditos_antes' => $resposta['creditos_antes'] ?? null,
                'creditos_depois' => $resposta['creditos_depois'] ?? null, 'em' => now()->toIso8601String()];
            app(\App\Services\Provedores\RegistroCustoProvedor::class)->registrarEmolumento(
                'ridigital', Fonte::CHAVE, $emolumento, $p->consulta_lote_id,
                \App\Models\Account::where('owner_user_id', $p->user_id)->value('id'),
            );
            ConsultaLote::whereKey($p->consulta_lote_id)->update(['status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now()]);
            $p->update(['estado' => CertidaoPedido::SOLICITADA, 'correlacao' => $c, 'erro' => null,
                'solicitado_em' => now(), 'proxima_verificacao_em' => now()]);
            $this->atualizarCard($p, 'EM_EMISSAO', 'Emolumento pago. O cartório emite a certidão em até '
                .Fonte::PRAZO_DIAS_UTEIS.' dias úteis; avisamos quando ela chegar.');

            return true;
        });
    }

    /** @return array{chave: string, finalidade: string, dados: array<string, mixed>} */
    private function imovel(array $alvo): array
    {
        $uf = strtoupper(trim((string) ($alvo['imovel_uf'] ?? '')));
        $municipio = trim((string) ($alvo['imovel_municipio'] ?? ''));
        $cartorio = (int) ($alvo['imovel_cartorio'] ?? 0);
        $matricula = preg_replace('/\D+/', '', (string) ($alvo['imovel_matricula'] ?? ''));
        $finalidade = \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoDiretaFonte::finalidadeCertidao($alvo);
        $this->exigir(preg_match('/^[A-Z]{2}$/D', $uf) === 1 && $municipio !== '' && $cartorio >= 1
            && preg_match('/^(?:\d{1,7}|\d{16})$/D', (string) $matricula) === 1,
            'Informe UF, município, número do cartório e matrícula (até 7 dígitos, ou o CNM de 16).');
        $dados = ['uf' => $uf, 'municipio' => $municipio, 'cartorio' => $cartorio, 'matricula' => ltrim((string) $matricula, '0') ?: '0'];

        return ['chave' => hash('sha256', json_encode([$uf, Str::upper(Str::ascii($municipio)), $cartorio, $dados['matricula']])),
            'finalidade' => $finalidade, 'dados' => $dados];
    }

    private function encerrar(CertidaoPedido $p, string $mensagem): void
    {
        $p->update(['estado' => self::CANCELADO, 'concluido_em' => now(), 'proxima_verificacao_em' => null]);
        ConsultaLote::whereKey($p->consulta_lote_id)->update(['status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now()]);
        $this->atualizarCard($p, 'CANCELADO', $mensagem);
    }

    /**
     * Prazo para o cliente aprovar: 2 dias depois do orçamento. Lido com atraso, ganha ao menos
     * {@see PRAZO_MINIMO_HORAS} a partir de agora, nunca além do cancelamento da ONR (3 dias) menos a folga.
     */
    public static function vencimento(CarbonInterface $orcadoEm): Carbon
    {
        $orcado = Carbon::instance($orcadoEm);
        $vence = $orcado->copy()->addDays(self::VALIDADE_DIAS);
        $teto = $orcado->copy()->addDays(self::VALIDADE_DIAS + 1)->subHours(self::FOLGA_CANCELAMENTO_ONR_HORAS);

        return $vence->max(now()->addHours(self::PRAZO_MINIMO_HORAS)->min($teto));
    }

    /** Marca da fonte em `_fontes_meta`: é por ela que a trilha do admin enxerga o pedido. */
    private static function meta(): array
    {
        return ['em' => now()->toIso8601String(), 'status' => 'sucesso', 'codigo' => 200, 'billable' => false, 'preco' => 0.0];
    }

    private function atualizarCard(CertidaoPedido $p, string $status, string $mensagem, array $meta = []): void
    {
        $r = ConsultaResultado::where('consulta_lote_id', $p->consulta_lote_id)->first();
        if ($r === null) {
            return;
        }
        $dados = (array) $r->resultado_dados;
        $dados[Fonte::CHAVE] = $this->bloco($status, $mensagem) + array_filter([
            'identificadores' => isset($p->correlacao['numero_pedido']) ? ['numero_pedido' => $p->correlacao['numero_pedido']] : null,
        ]);
        $dados['_fontes_meta'][Fonte::CHAVE] = array_replace(self::meta(), (array) ($dados['_fontes_meta'][Fonte::CHAVE] ?? []), $meta);
        $r->update(['resultado_dados' => $dados]);
    }

    private function bloco(string $status, string $mensagem): array
    {
        return ['status' => $status === 'CANCELADO' ? 'Cancelado' : 'Em andamento', 'status_consulta' => $status, 'mensagem' => $mensagem];
    }

    private function travar(CertidaoPedido $pedido): CertidaoPedido
    {
        return CertidaoPedido::whereKey($pedido->id)->where('tipo', Fonte::CHAVE)->lockForUpdate()->firstOrFail();
    }

    private function ator(User $dono): int
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->actor()->id : $dono->id;
    }

    private function exigir(bool $condicao, string $mensagem): void
    {
        if (! $condicao) {
            throw ValidationException::withMessages(['pedido' => $mensagem]);
        }
    }
}
