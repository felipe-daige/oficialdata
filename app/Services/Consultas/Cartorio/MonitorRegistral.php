<?php

namespace App\Services\Consultas\Cartorio;

use App\Actions\Clientes\GarantirEmpresaPropria;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\SaldoService;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\Uf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Monitor Registral do RI Digital: vigia UMA matrícula por 30 dias ou até a primeira ocorrência (registro ou
 * averbação). Preço = emolumento cotado ao vivo + a taxa do inteiro teor (Felipe, 02/12/2026, "por família").
 * Medição e robô: docs/provedores/onr/produtos-novos.md e `docker/rpa-onr/src/onr/ridigital/mr-pedido.js`.
 *
 * Estados em `certidao_pedidos` (`tipo` = {@see TIPO}): `mr_cotando` → `mr_cotada` (versão, 60 min) →
 * `mr_enviando` (débito feito) → protocolo → `mr_ativo` (monitorando) → `mr_encerrado`. Saídas sem cobrança:
 * `mr_cancelada` e `falhou` (com estorno, só com prova de que nada foi ao ONR).
 *
 * Pela API pública (06/12/2026) a cotação nasce com `canal = api`: preço do canal API e lote de origem `api`. Rotas em
 * {@see \App\Http\Controllers\Api\V1\MonitorRegistralApiController}.
 */
class MonitorRegistral
{
    public const TIPO = 'registradores_monitor_registral';

    public const COTANDO = 'mr_cotando';

    public const COTADA = 'mr_cotada';

    public const ENVIANDO = 'mr_enviando';

    public const ATIVO = 'mr_ativo';

    public const ENCERRADO = 'mr_encerrado';

    public const CANCELADA = 'mr_cancelada';

    /** As 15 UFs que o mapa do ONR liga ao formulário direto (`convenio=0`), medido em 03/12/2026. */
    public const UFS = ['DF', 'ES', 'MG', 'MS', 'MT', 'PA', 'PB', 'PI', 'PR', 'RJ', 'RO', 'RS', 'SC', 'SE', 'SP'];

    /** Taxa da família do inteiro teor. */
    public const TAXA_DE = 'registradores_certidao';

    public const VALIDADE_COTACAO_MIN = 60;

    public static function habilitadaPara(?User $ator): bool
    {
        if ($ator === null || ! config('consultas.registradores.monitor.habilitado', false)) {
            return false;
        }

        return ! config('consultas.registradores.monitor.somente_admin', true) || (bool) $ator->is_admin;
    }

    /** @param  array{uf?: mixed, municipio?: mixed, cartorio?: mixed, matricula?: mixed}  $dados */
    public function pedirCotacao(User $ator, array $dados, ?string $canal = null): CertidaoPedido
    {
        $canal = $canal === MargemOnrResolver::CANAL_API ? $canal : null;
        $this->exigir(self::habilitadaPara($ator), 'O monitor registral ainda não está disponível.');
        $dono = $ator->accountOwner();
        [$uf, $municipio, $cartorio, $matricula] = $this->validados($dono, $dados);
        $empresa = app(GarantirEmpresaPropria::class)->execute($dono);
        $documentoEmpresa = \App\Support\Documento::normalizar((string) ($empresa?->documento ?? ''));
        $this->exigir($empresa !== null && $documentoEmpresa !== '', 'Cadastre o CPF ou CNPJ da sua empresa antes de pedir.');

        return DB::transaction(function () use ($dono, $ator, $uf, $municipio, $cartorio, $matricula, $empresa, $documentoEmpresa, $canal) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['monitor-registral:'.$dono->id]);
            $ativo = CertidaoPedido::where('user_id', $dono->id)->where('tipo', self::TIPO)
                ->whereIn('estado', [self::ENVIANDO, self::ATIVO])->get()
                ->first(fn ($p) => ($p->alvo_contexto['uf'] ?? null) === $uf && (int) ($p->alvo_contexto['cartorio'] ?? 0) === $cartorio
                    && ($p->alvo_contexto['matricula'] ?? null) === $matricula && ($p->alvo_contexto['municipio'] ?? null) === $municipio);
            $this->exigir($ativo === null, 'Esta matrícula já está sendo monitorada (pedido #'.($ativo?->id).').');
            $p = CertidaoPedido::create([
                'user_id' => $dono->id, 'cliente_id' => $empresa->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $documentoEmpresa,
                'tipo' => self::TIPO, 'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO, 'estado' => self::COTANDO, 'tentativas' => 0,
                'alvo_contexto' => ['uf' => $uf, 'municipio' => $municipio, 'cartorio' => $cartorio, 'matricula' => $matricula],
                'correlacao' => array_filter(['chave_idempotencia' => (string) Str::uuid(), 'solicitado_por' => $ator->id, 'canal' => $canal],
                    fn ($v) => $v !== null),
                'solicitado_em' => now(),
            ]);
            DB::afterCommit(fn () => \App\Jobs\AndarMonitorRegistralJob::dispatch($p->id, 'cotar'));

            return $p;
        });
    }

    /**
     * Cotação pedida por parceiro isento (Ficha do Imóvel, 09/12/2026), como as certidões por tipo: o requerente é o
     * solicitante que o parceiro informa (sem ele, a cotação nasce sem requerente); sem a recusa de "já monitorada",
     * porque os pedidos são de clientes diferentes do parceiro; e a marca `correlacao.parceiro`, que muda o preço (o do
     * Gratuito), a confirmação (sem débito) e o estorno (sem saldo: quem devolve ao cliente é o parceiro).
     *
     * @param  array{documento?: mixed, nome?: mixed}  $solicitante
     */
    public function pedirCotacaoParceiro(Account $conta, array $dados, array $solicitante = [], ?string $referencia = null): CertidaoPedido
    {
        $dono = $conta->owner;
        $this->exigir($dono !== null && self::habilitadaPara($dono), 'O monitor registral ainda não está disponível.');
        [$uf, $municipio, $cartorio, $matricula] = $this->validados($dono, $dados);
        [$documento, $ref] = $solicitante === [] ? ['', ['tipo' => 'cliente', 'id' => null]] : $this->requerente($dono, $solicitante);

        return DB::transaction(function () use ($conta, $dono, $uf, $municipio, $cartorio, $matricula, $documento, $ref, $referencia) {
            $p = CertidaoPedido::create([
                'user_id' => $dono->id, 'cliente_id' => $ref['tipo'] === 'cliente' ? $ref['id'] : null,
                'participante_id' => $ref['tipo'] === 'participante' ? $ref['id'] : null, 'alvo_tipo' => $ref['tipo'], 'alvo_documento' => $documento,
                'tipo' => self::TIPO, 'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO, 'estado' => self::COTANDO, 'tentativas' => 0,
                'alvo_contexto' => ['uf' => $uf, 'municipio' => $municipio, 'cartorio' => $cartorio, 'matricula' => $matricula],
                'correlacao' => ['chave_idempotencia' => (string) Str::uuid(), 'solicitado_por' => $dono->id,
                    'parceiro' => ['conta' => (int) $conta->id, 'referencia' => $referencia, 'isento' => true]],
                'solicitado_em' => now(),
            ]);
            DB::afterCommit(fn () => \App\Jobs\AndarMonitorRegistralJob::dispatch($p->id, 'cotar')->onQueue(config('api.relatorios.fila')));

            return $p;
        });
    }

    /**
     * Confirmação do parceiro isento: abre o envio sem débito, num lote a R$ 0 de origem `parceiro` com o resumo do
     * documento (o formato da `DocumentosApi`). O cartório que subiu acima de `$emolumentoMax` recusa antes de qualquer ato.
     *
     * @param  array{documento?: mixed, nome?: mixed}  $solicitante
     */
    public function confirmarParceiro(CertidaoPedido $pedido, Account $conta, string $versao, string $referencia, float $emolumentoMax, array $solicitante = []): CertidaoPedido
    {
        return DB::transaction(function () use ($pedido, $conta, $versao, $referencia, $emolumentoMax, $solicitante) {
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', (int) $conta->owner_user_id)->where('tipo', self::TIPO)
                ->where('correlacao->parceiro->conta', (int) $conta->id)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            if (isset($c['confirmado_em'])) {
                return $p;
            }
            $this->exigir(self::habilitadaPara($conta->owner), 'O monitor registral ainda não está disponível.');
            $this->exigir($p->estado === self::COTADA, 'Não há preço para confirmar.');
            $this->exigir(hash_equals((string) ($c['versao'] ?? ''), $versao), 'O preço mudou. Confira o valor atualizado antes de confirmar.');
            $this->exigir(! $this->vencida($p), 'O preço venceu. Peça de novo para ver o valor atualizado.');
            $ctx = (array) $p->alvo_contexto;
            $emolumento = round((float) $ctx['preco']['emolumento'], 2);
            $this->exigir($emolumento <= round($emolumentoMax, 2), 'O valor do cartório subiu: era '.round($emolumentoMax, 2).', agora é '.$emolumento.'.');
            if ($p->alvo_documento === '' || $solicitante !== []) {
                [$documento, $ref] = $this->requerente($conta->owner, $solicitante);
                $p->fill(['alvo_documento' => $documento, 'alvo_tipo' => $ref['tipo'], 'cliente_id' => $ref['tipo'] === 'cliente' ? $ref['id'] : null,
                    'participante_id' => $ref['tipo'] === 'participante' ? $ref['id'] : null]);
            }
            $lote = ConsultaLote::create([
                'user_id' => $p->user_id, 'cliente_id' => $p->cliente_id, 'plano_id' => null,
                'status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now(), 'total_participantes' => 1,
                'creditos_cobrados' => 0, 'tab_id' => 'doc-'.$referencia, 'fontes_selecionadas' => [self::TIPO], 'origem' => ConsultaLote::ORIGEM_PARCEIRO,
                'resultado_resumo' => ['documento_parceiro' => ['referencia' => $referencia, 'doc' => 'monitor', 'chave' => self::TIPO, 'preco' => [
                    'taxa' => round((float) $ctx['preco']['taxa_servico'], 2), 'execucao' => 0.0, 'emolumento' => $emolumento,
                    'total' => round((float) $ctx['preco']['total'], 2),
                ]]],
            ]);
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'cliente_id' => $p->cliente_id, 'participante_id' => $p->participante_id, 'alvo_tipo' => $p->alvo_tipo,
                'alvo_documento' => $p->alvo_documento, 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
                'resultado_dados' => [self::TIPO => self::bloco('ENVIANDO', 'Enviando o pedido de monitoramento ao cartório.', $ctx)],
            ]);
            $c['confirmado_em'] = now()->toIso8601String();
            $c['confirmado_por'] = (int) $conta->owner_user_id;
            $c['mr_fase'] = 'preparacao';
            $c['parceiro']['referencia'] = $referencia;
            $p->update(['estado' => self::ENVIANDO, 'consulta_lote_id' => $lote->id, 'correlacao' => $c]);
            if (app(\App\Services\Api\TetoCartorioParceiro::class)->cartorio($conta, $p, $emolumento, \App\Jobs\AndarMonitorRegistralJob::class)) {
                return $p;
            }
            DB::afterCommit(fn () => \App\Jobs\AndarMonitorRegistralJob::dispatch($p->id, 'enviar')->onQueue(config('api.relatorios.fila')));

            return $p;
        });
    }

    /** A cotação foi feita com estes dados? (o parceiro adota a cotação que mostrou ao cliente dele) */
    public function mesmosDados(CertidaoPedido $p, User $dono, array $dados): bool
    {
        try {
            [$uf, $municipio, $cartorio, $matricula] = $this->validados($dono, $dados);
        } catch (ValidationException) {
            return false;
        }
        $ctx = (array) $p->alvo_contexto;

        return $p->tipo === self::TIPO && ($ctx['uf'] ?? null) === $uf && ($ctx['municipio'] ?? null) === $municipio
            && (int) ($ctx['cartorio'] ?? 0) === $cartorio && ($ctx['matricula'] ?? null) === $matricula;
    }

    /**
     * Validação comum da tela e do parceiro: estado do mapa do monitor, cidade e cartório do rol, matrícula só números.
     *
     * @return array{0: string, 1: string, 2: int, 3: string}
     */
    private function validados(User $dono, array $dados): array
    {
        $this->exigir(! ExigeDeposito::bloqueada(self::TAXA_DE, $dono->id), ExigeDeposito::MOTIVO);
        $uf = Uf::normalizar((string) ($dados['uf'] ?? ''));
        $this->exigir(in_array($uf, self::UFS, true), 'O monitor registral atende só estes estados: '.implode(', ', self::UFS).'.');
        $municipio = PesquisaQualificada::municipioDoRol($uf, (string) ($dados['municipio'] ?? ''));
        $this->exigir($municipio !== null, 'Escolha uma cidade da lista.');
        $cartorio = (int) ($dados['cartorio'] ?? 0);
        $this->exigir(array_key_exists($cartorio, PesquisaQualificada::cartoriosDaCidade($uf, $municipio)), 'Escolha um cartório da lista desta cidade.');
        $bruta = trim((string) ($dados['matricula'] ?? ''));
        $matricula = preg_match('/^\d[\d.\s]*$/', $bruta) === 1 ? ltrim((string) preg_replace('/\D/', '', $bruta), '0') : '';
        $this->exigir(preg_match('/^\d{1,9}$/', $matricula) === 1, 'Informe o número da matrícula (só números).');

        return [$uf, $municipio, $cartorio, $matricula];
    }

    /**
     * Quem pede o monitor pelo parceiro, cadastrado na conta parceira como na API de documentos.
     *
     * @param  array{documento?: mixed, nome?: mixed}  $solicitante
     * @return array{0: string, 1: array{tipo: string, id: int}}
     */
    private function requerente(User $dono, array $solicitante): array
    {
        $documento = \App\Support\Documento::normalizar((string) ($solicitante['documento'] ?? ''));
        $this->exigir(\App\Support\Documento::valido($documento), 'Confira o CPF ou CNPJ de quem pede o monitor.');
        $nome = trim((string) ($solicitante['nome'] ?? ''));

        return [$documento, app(\App\Services\Relatorios\AlvoRelatorio::class)->resolver($dono, $documento, strlen($documento) === 11 ? 'PF' : 'PJ',
            $nome !== '' ? $nome : null, 'Solicitante do documento do imóvel')];
    }

    /** O preparo do robô (R$ 0). Fora de SUCESSO ou sem valor, a cotação falha sem cobrar. */
    public function registrarCotacao(CertidaoPedido $pedido, array $preparo): void
    {
        DB::transaction(function () use ($pedido, $preparo) {
            $p = $this->travar($pedido);
            if ($p->estado !== self::COTANDO) {
                return;
            }
            $valor = round((float) ($preparo['valor'] ?? 0), 2);
            if (($preparo['estado'] ?? '') !== 'SUCESSO' || $valor <= 0) {
                $motivo = match ($preparo['estado'] ?? '') {
                    'CIDADE_INDISPONIVEL' => 'O monitor registral não atende esta cidade. Nada foi cobrado.',
                    'CARTORIO_INDISPONIVEL' => 'Este cartório não oferece o monitor registral. Nada foi cobrado.',
                    default => 'Não foi possível obter o valor do cartório agora. Nada foi cobrado; tente de novo.',
                };
                $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => $motivo, 'concluido_em' => now()]);

                return;
            }
            $ctx = (array) $p->alvo_contexto;
            $ctx['cotacao'] = ['valor' => $valor, 'inicio' => $preparo['inicio'] ?? null, 'termino' => $preparo['termino'] ?? null];
            // Parceiro isento: o preço do Gratuito (user 0), nunca o plano da conta parceira.
            $ctx['preco'] = PrecoOnr::detalhar(self::TAXA_DE, $valor, 0.0,
                ['user_id' => isset($p->correlacao['parceiro']) ? 0 : $p->user_id] + (self::doCanalApi($p) ? ['canal' => MargemOnrResolver::CANAL_API] : []));
            $ctx['cotada_em'] = now()->toIso8601String();
            $c = (array) $p->correlacao;
            $c['versao'] = (string) Str::uuid();
            $p->update(['estado' => self::COTADA, 'alvo_contexto' => $ctx, 'correlacao' => $c]);
        });
    }

    public function falharCotacao(CertidaoPedido $pedido, string $motivo): void
    {
        DB::transaction(function () use ($pedido, $motivo) {
            $p = $this->travar($pedido);
            if ($p->estado === self::COTANDO) {
                $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => Str::limit($motivo, 400), 'concluido_em' => now()]);
            }
        });
    }

    public function vencida(CertidaoPedido $p): bool
    {
        $em = $p->alvo_contexto['cotada_em'] ?? null;

        return $em === null || \Carbon\Carbon::parse($em)->addMinutes(self::VALIDADE_COTACAO_MIN)->isPast();
    }

    /** Debita uma vez e despacha o envio. Reenvio (duplo clique, outra aba) devolve o mesmo pedido. */
    public function confirmar(CertidaoPedido $pedido, User $ator, string $versao): CertidaoPedido
    {
        $dono = $ator->accountOwner();

        return DB::transaction(function () use ($pedido, $ator, $dono, $versao) {
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', $dono->id)->where('tipo', self::TIPO)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            if (isset($c['confirmado_em'])) {
                return $p;
            }
            $this->exigir(self::habilitadaPara($ator), 'O monitor registral ainda não está disponível.');
            $this->exigir($p->estado === self::COTADA, 'Não há preço para confirmar.');
            $this->exigir(hash_equals((string) ($c['versao'] ?? ''), $versao), 'O preço mudou. Confira o valor atualizado antes de confirmar.');
            $this->exigir(! $this->vencida($p), 'O preço venceu. Peça de novo para ver o valor atualizado.');
            $ctx = (array) $p->alvo_contexto;
            $total = (float) $ctx['preco']['total'];
            $valor = (float) $ctx['preco']['emolumento'];
            $saldo = app(SaldoService::class);
            $this->exigir($saldo->hasEnough($dono, $total), $saldo->motivoIndisponibilidade($dono, $total) ?? 'Saldo insuficiente.');
            // Emolumento é dinheiro de terceiro: crédito de campanha não paga.
            $this->exigir($saldo->saldoProprioSuficiente($dono, $total, $valor), $saldo->motivoSaldoProprio());
            $lote = ConsultaLote::create([
                'user_id' => $dono->id, 'cliente_id' => $p->cliente_id, 'plano_id' => null,
                'status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now(), 'total_participantes' => 1,
                'creditos_cobrados' => $total, 'tab_id' => (string) Str::uuid(), 'fontes_selecionadas' => [self::TIPO],
                'origem' => self::doCanalApi($p) ? 'api' : 'web',
            ]);
            $this->exigir((bool) $saldo->debitar($dono, $total, 'consulta_lote', 'Monitor registral #'.$p->id, $lote, parcelaSemCortesia: $valor),
                'Não foi possível debitar o saldo.');
            // Volume do mês (07/12/2026): o ato pago ocupa uma posição no contador do cartório.
            $c['volume_registro_id'] = app(\App\Services\Consultas\VolumeMensal::class)
                ->registrar($dono, \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, self::TIPO, 'pedido:'.$p->id, (int) $lote->id);
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'cliente_id' => $p->cliente_id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $p->alvo_documento,
                'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
                'resultado_dados' => [self::TIPO => self::bloco('ENVIANDO', 'Enviando o pedido de monitoramento ao cartório.', $ctx)],
            ]);
            $c['confirmado_em'] = now()->toIso8601String();
            $c['confirmado_por'] = $ator->id;
            $c['mr_fase'] = 'preparacao';
            $p->update(['estado' => self::ENVIANDO, 'consulta_lote_id' => $lote->id, 'correlacao' => $c]);
            DB::afterCommit(fn () => \App\Jobs\AndarMonitorRegistralJob::dispatch($p->id, 'enviar'));

            return $p;
        });
    }

    public static function doCanalApi(CertidaoPedido $p): bool
    {
        return ($p->correlacao['canal'] ?? null) === MargemOnrResolver::CANAL_API;
    }

    public function cancelar(CertidaoPedido $pedido): void
    {
        DB::transaction(function () use ($pedido) {
            $p = $this->travar($pedido);
            $this->exigir(in_array($p->estado, [self::COTANDO, self::COTADA], true), 'Pedido já confirmado: fale com a equipe se precisar de ajuda.');
            $p->update(['estado' => self::CANCELADA, 'concluido_em' => now()]);
        });
    }

    /**
     * Devolve o valor uma vez e encerra. Antes da fase `envio` nada foi ao ONR; depois dela, só com prova.
     *
     * @return bool `false` = nada mudou (protocolo gravado, conferência humana, já devolvido ou outra execução)
     */
    public function estornarSemAto(CertidaoPedido $pedido, string $motivo, bool $comProva = false): bool
    {
        return DB::transaction(function () use ($pedido, $motivo, $comProva) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::ENVIANDO || isset($c['numero_pedido']) || ($c['mr_conferencia_humana'] ?? false)
                || ($c['mr_estornado'] ?? false) || (! $comProva && ($c['mr_fase'] ?? '') !== 'preparacao')) {
                return false;
            }
            $total = (float) (((array) $p->alvo_contexto)['preco']['total'] ?? 0);
            $ja = SaldoTransacao::where('source_type', CertidaoPedido::class)->where('source_id', $p->id)->where('type', 'consulta_refund')->exists();
            // Parceiro isento não pagou nada aqui: quem devolve ao cliente dele é o parceiro, pelo acompanhamento.
            if ($total > 0 && ! $ja && $p->user && ! isset($c['parceiro'])) {
                app(SaldoService::class)->add($p->user, $total, 'consulta_refund', 'Monitor registral #'.$p->id.' não enviado ao cartório', $p);
            }
            // Volume do mês (07/12/2026): o ato devolvido libera a posição.
            app(\App\Services\Consultas\FranquiaCota::class)->estornarRegistro($c['volume_registro_id'] ?? null);
            $c['mr_estornado'] = true;
            $c['mr_motivo'] = Str::limit($motivo, 300);
            $mensagem = 'Não foi possível enviar o pedido ao cartório e nada foi cobrado por ele. O valor voltou ao seu saldo.';
            $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => $mensagem, 'concluido_em' => now(), 'correlacao' => $c]);
            $this->atualizarCard($p, 'CANCELADO', $mensagem);

            return true;
        });
    }

    /** O protocolo que o ONR deu: o monitoramento começou. Protocolo nunca é trocado nem reaproveitado. */
    public function registrarProtocolo(CertidaoPedido $pedido, string $protocolo): void
    {
        $protocolo = strtoupper(trim($protocolo));
        if (preg_match('/^[A-Z]{0,3}\d{5,15}$/', $protocolo) !== 1) {
            throw new \LogicException('Protocolo do monitor fora do formato.');
        }
        DB::transaction(function () use ($pedido, $protocolo) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['monitor-registral:protocolo:'.$protocolo]);
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            $atual = $c['numero_pedido'] ?? null;
            if ($atual !== null && $atual !== $protocolo) {
                throw new \LogicException('Protocolo gravado não pode ser substituído.');
            }
            if ($atual === null && CertidaoPedido::whereKeyNot($p->id)->where('tipo', self::TIPO)->where('correlacao->numero_pedido', $protocolo)->exists()) {
                throw new \LogicException('Protocolo do monitor já pertence a outro pedido.');
            }
            if ($atual !== null) {
                return;
            }
            $this->exigir($p->estado === self::ENVIANDO, 'Pedido fora do envio não recebe protocolo.');
            $ctx = (array) $p->alvo_contexto;
            $c['numero_pedido'] = $protocolo;
            $c['mr_fase'] = 'confirmado';
            $c['protocolado_em'] = now()->toIso8601String();
            if (! ($c['mr_custo_registrado'] ?? false)) {
                ProvedorCusto::create(['provedor' => 'ridigital', 'slug' => 'emolumento/'.self::TIPO.'/'.$c['chave_idempotencia'],
                    'fonte_chave' => self::TIPO, 'custo_reais' => (float) ($ctx['preco']['emolumento'] ?? 0),
                    'account_id' => Account::where('owner_user_id', $p->user_id)->value('id'),
                    'preco_cliente_reais' => $ctx['preco']['total'] ?? null, 'billable' => true, 'code' => 200,
                    'status' => 'estimado', 'consulta_lote_id' => $p->consulta_lote_id, 'origem' => 'consulta', 'created_at' => now()]);
                $c['mr_custo_registrado'] = true;
            }
            $p->update(['estado' => self::ATIVO, 'correlacao' => $c, 'erro' => null, 'solicitado_em' => now(),
                'proxima_verificacao_em' => now()->addHours(6)]);
            $this->atualizarCard($p, 'MONITORANDO', 'Matrícula em monitoramento, protocolo '.$protocolo.'. Avisamos se o cartório registrar alguma mudança.');
        });
    }

    /** Dúvida depois do clique pago: ninguém estorna nem pede de novo até a equipe decidir. */
    public function marcarConferenciaHumana(CertidaoPedido $pedido, string $detalhe): bool
    {
        return DB::transaction(function () use ($pedido, $detalhe) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::ENVIANDO || ($c['mr_conferencia_humana'] ?? false) || isset($c['numero_pedido'])) {
                return false;
            }
            $c['mr_conferencia_humana'] = true;
            $c['mr_motivo'] = Str::limit($detalhe, 300);
            $p->update(['correlacao' => $c]);

            return true;
        });
    }

    /**
     * Status que a listagem do ONR mostra para o protocolo. "Finalizado" ou "Cancelado" encerra; antes do fim
     * do período, o encerramento indica ocorrência na matrícula (o ONR para na primeira).
     *
     * @return bool `true` quando o pedido acabou de encerrar
     */
    public function atualizarStatus(CertidaoPedido $pedido, string $status): bool
    {
        return DB::transaction(function () use ($pedido, $status) {
            $p = $this->travar($pedido);
            if ($p->estado !== self::ATIVO) {
                return false;
            }
            $c = (array) $p->correlacao;
            $c['status_onr'] = Str::limit(trim($status), 40, '');
            $c['status_em'] = now()->toIso8601String();
            $encerrou = preg_match('/finaliz|cancel/i', $status) === 1;
            if (! $encerrou) {
                $p->update(['correlacao' => $c, 'proxima_verificacao_em' => now()->addHours(6)]);

                return false;
            }
            $termino = $p->alvo_contexto['cotacao']['termino'] ?? null;
            $antes = $termino !== null && preg_match('#^\d{2}/\d{2}/\d{4}$#', $termino) === 1
                && now('America/Sao_Paulo')->lt(\Carbon\Carbon::createFromFormat('d/m/Y', $termino, 'America/Sao_Paulo')->startOfDay());
            $mensagem = preg_match('/cancel/i', $status) === 1
                ? 'O cartório cancelou o monitoramento. Fale com a equipe.'
                : ($antes ? 'Monitoramento encerrado antes dos 30 dias: o cartório registrou uma mudança nesta matrícula. Peça a visualização para ver o que mudou.'
                    : 'Monitoramento de 30 dias encerrado.');
            $c['mr_encerramento'] = $antes ? 'ocorrencia' : 'prazo';
            $p->update(['estado' => self::ENCERRADO, 'correlacao' => $c, 'concluido_em' => now(), 'proxima_verificacao_em' => null, 'erro' => null]);
            $this->atualizarCard($p, 'ENCERRADO', $mensagem);

            return true;
        });
    }

    public static function rotulo(CertidaoPedido $p): string
    {
        return match ($p->estado) {
            self::COTANDO => 'Consultando o valor no cartório',
            self::COTADA => 'Valor pronto para confirmar',
            self::ENVIANDO => ($p->correlacao['mr_conferencia_humana'] ?? false) ? 'Em conferência pela equipe' : 'Enviando ao cartório',
            self::ATIVO => 'Monitorando',
            self::ENCERRADO => ($p->correlacao['mr_encerramento'] ?? '') === 'ocorrencia' ? 'Encerrado: houve mudança na matrícula' : 'Encerrado',
            self::CANCELADA => 'Cancelado',
            default => 'Não enviado',
        };
    }

    private static function bloco(string $status, string $mensagem, array $ctx): array
    {
        return ['status_consulta' => $status, 'mensagem' => $mensagem, 'matricula' => $ctx['matricula'] ?? null,
            'cartorio' => isset($ctx['cartorio']) ? $ctx['cartorio'].'º RI de '.($ctx['municipio'] ?? '').'/'.($ctx['uf'] ?? '') : null];
    }

    private function atualizarCard(CertidaoPedido $p, string $status, string $mensagem): void
    {
        if ($p->consulta_lote_id === null) {
            return;
        }
        $r = ConsultaResultado::where('consulta_lote_id', $p->consulta_lote_id)->first();
        if ($r !== null) {
            $dados = (array) $r->resultado_dados;
            $dados[self::TIPO] = self::bloco($status, $mensagem, (array) $p->alvo_contexto);
            $r->update(['resultado_dados' => $dados]);
        }
    }

    private function travar(CertidaoPedido $pedido): CertidaoPedido
    {
        return CertidaoPedido::whereKey($pedido->id)->where('tipo', self::TIPO)->lockForUpdate()->firstOrFail();
    }

    private function exigir(bool $ok, string $mensagem): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['pedido' => $mensagem]);
        }
    }
}
