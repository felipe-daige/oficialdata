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
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoTipoFonte as Fonte;
use App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider;
use App\Services\SaldoService;
use App\Support\AccountContext;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\Documento;
use App\Support\Onr\CertidoesRiTipo;
use App\Support\Uf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Certidões por TIPO do RI Digital (F2a, modo tabelado): o cliente escolhe a certidão, o cartório e os dados,
 * vê o preço exato cotado no robô (R$ 0) e confirma. Contrato: docs/provedores/onr/produtos-novos.md.
 * Mesma forma da {@see PesquisaQualificada} (já revisada), com a entrega pela trilha do inteiro teor próprio.
 *
 *   ctipo_cotando ──(robô cota)──▶ ctipo_cotada ──(confirmar: débito único)──▶ ctipo_enviando ──(protocolo)──▶ solicitada
 *        │                             │                                           │            (sweep certidoes:verificar-pedidos)
 *        └─ falhou (R$ 0)              └─ ctipo_cancelada (R$ 0)                   └─ falhou (recusa ANTES do ato: valor devolvido)
 *
 * 🔴 Só o modo TABELADO nesta fase: cotação em que o cartório orça depois encerra sem cobrança. Depois do envio
 * sem prova nada se repete nem se devolve sozinho: a reconciliação lê a intenção durável do robô.
 */
class CertidaoRiTipoPedido
{
    /** Decisão do Felipe (01/12/2026): certidão com preço tabelado na UF leva a taxa do inteiro teor. */
    private const TAXA_DE = 'registradores_certidao';

    public const COTANDO = 'ctipo_cotando';

    public const COTADA = 'ctipo_cotada';

    public const ENVIANDO = 'ctipo_enviando';

    public const CANCELADA = 'ctipo_cancelada';

    public const PROTOCOLO = '/^P\d{11}D$/D';

    public const COTACAO_SEM_RESPOSTA_MIN = 10;

    private const REPETIDA_DIAS = 10;

    /** @return list<string> */
    public static function tipos(): array
    {
        return array_keys(CertidoesRiTipo::PRODUTOS);
    }

    public static function habilitadaPara(?User $ator): bool
    {
        if (! Fonte::habilitada() || $ator === null) {
            return false;
        }

        return ! config('consultas.registradores.certidoes_tipo.somente_admin', true) || (bool) $ator->is_admin;
    }

    /**
     * @param  array{produto?: mixed, uf?: mixed, municipio?: mixed, cartorio?: mixed, pedido_por?: mixed, campos?: mixed, finalidade?: mixed}  $dados
     */
    public function pedirCotacao(User $ator, array $dados, ?string $canal = null, ?string $consulente = null): CertidaoPedido
    {
        // `canal = api` (API pública, 05/12/2026): preço do canal API na cotação e protocolo de origem `api`.
        $canal = $canal === MargemOnrResolver::CANAL_API ? $canal : null;
        $this->exigir(self::habilitadaPara($ator), 'As certidões do imóvel ainda não estão disponíveis.');
        $dono = $ator->accountOwner();
        [$produto, $uf, $municipio, $cartorio, $pedidoPor, $campos, $finalidade] = $this->validados($dono, $dados);
        // Consulente (só a API, 05/12/2026): o cliente do integrador a quem o pedido fica associado. Sem ele, a empresa própria.
        if ($canal !== null && $consulente !== null) {
            [$documentoEmpresa, $ref] = $this->requerente($dono, ['documento' => $consulente]);
        } else {
            $empresa = app(GarantirEmpresaPropria::class)->execute($dono);
            $documentoEmpresa = Documento::normalizar((string) ($empresa?->documento ?? ''));
            $this->exigir($empresa !== null && $documentoEmpresa !== '', 'Cadastre o CPF ou CNPJ da sua empresa antes de pedir a certidão.');
            $ref = ['tipo' => 'cliente', 'id' => $empresa->id];
        }

        ksort($campos);
        // O canal entra no escopo: a cotação da tela e a da API têm preços diferentes e não se adotam.
        $escopo = hash('sha256', json_encode([$dono->id, $produto, $uf, Str::slug($municipio), $cartorio, $pedidoPor, $campos, $finalidade,
            ...($canal !== null ? [$canal, $documentoEmpresa] : [])]));

        return DB::transaction(function () use ($ator, $dono, $produto, $uf, $municipio, $cartorio, $pedidoPor, $campos, $finalidade, $escopo, $ref, $documentoEmpresa, $canal) {
            User::whereKey($dono->id)->lockForUpdate()->firstOrFail();
            $mesmos = CertidaoPedido::where('user_id', $dono->id)->whereIn('tipo', self::tipos())
                ->where('correlacao->ctipo_escopo', $escopo)->lockForUpdate()->get();
            foreach ($mesmos as $p) {
                if ($p->estado === self::ENVIANDO) {
                    return $p;
                }
                if ($p->estado === self::COTANDO) {
                    if ($p->created_at->gt(now()->subMinutes(self::COTACAO_SEM_RESPOSTA_MIN))) {
                        return $p;
                    }
                    $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => 'A cotação não respondeu. Nada foi cobrado.', 'concluido_em' => now()]);
                }
                if ($p->estado === self::COTADA) {
                    if (! $this->vencida($p)) {
                        return $p;
                    }
                    $p->update(['estado' => self::CANCELADA, 'concluido_em' => now()]);
                }
                $protocoladoEm = $p->correlacao['protocolado_em'] ?? null;
                // Ainda em emissão (qualquer idade), ou entregue há pouco: pedir de novo seria outro ato pago.
                // A que encerrou sem entrega (valor devolvido) pode ser pedida de novo.
                if (isset($p->correlacao['numero_pedido']) && $protocoladoEm && $p->estado !== CertidaoPedido::FALHOU
                    && (in_array($p->estado, CertidaoPedido::ABERTOS, true) || Carbon::parse($protocoladoEm)->gt(now()->subDays(self::REPETIDA_DIAS)))) {
                    $this->exigir(false, 'Você já pediu esta certidão em '.Carbon::parse($protocoladoEm)->timezone('America/Sao_Paulo')->format('d/m/Y')
                        .'. Ela chega em até '.Fonte::PRAZO_DIAS_UTEIS.' dias úteis.');
                }
            }

            $novo = CertidaoPedido::create([
                'user_id' => $dono->id, 'cliente_id' => $ref['tipo'] === 'cliente' ? $ref['id'] : null,
                'participante_id' => $ref['tipo'] === 'participante' ? $ref['id'] : null, 'alvo_tipo' => $ref['tipo'], 'alvo_documento' => $documentoEmpresa,
                'tipo' => $produto, 'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO, 'estado' => self::COTANDO, 'tentativas' => 0,
                'alvo_contexto' => array_filter(['uf' => $uf, 'municipio' => $municipio, 'cartorio' => $cartorio, 'pedido_por' => $pedidoPor,
                    'campos' => $campos, 'finalidade' => $finalidade, 'matricula' => $campos['matricula'] ?? null], fn ($v) => $v !== null),
                'correlacao' => array_filter(['ctipo_escopo' => $escopo, 'chave_idempotencia' => (string) Str::uuid(), 'solicitado_por' => $ator->id,
                    'canal' => $canal]),
                'solicitado_em' => now(),
            ]);
            DB::afterCommit(fn () => \App\Jobs\AndarCertidaoRiTipoJob::dispatch($novo->id, 'cotar'));

            return $novo;
        });
    }

    /**
     * Cotação pedida por parceiro isento (Ficha do Imóvel, docs/plataforma/api/relatorios.md "Documentos").
     * Mesmas validações da tela, com três diferenças: o requerente é o solicitante que o parceiro informa (a
     * conta parceira não tem empresa própria); sem deduplicação por escopo nem a recusa de "já pediu", porque
     * os pedidos são de clientes diferentes do parceiro e a idempotência é a referência dele; e a marca
     * `correlacao.parceiro`, que muda o preço (o do Gratuito) e a confirmação (sem débito).
     *
     * @param  array{documento?: mixed, nome?: mixed}  $solicitante
     */
    public function pedirCotacaoParceiro(Account $conta, array $dados, array $solicitante, ?string $referencia = null): CertidaoPedido
    {
        $dono = $conta->owner;
        $this->exigir($dono !== null && self::habilitadaPara($dono), 'As certidões do imóvel ainda não estão disponíveis.');
        [$produto, $uf, $municipio, $cartorio, $pedidoPor, $campos, $finalidade] = $this->validados($dono, $dados);
        // Sem solicitante a cotação nasce sem requerente: o visitante do parceiro só diz quem paga depois do preço.
        [$documento, $ref] = $solicitante === [] ? ['', ['tipo' => 'cliente', 'id' => null]] : $this->requerente($dono, $solicitante);
        ksort($campos);

        return DB::transaction(function () use ($conta, $dono, $produto, $uf, $municipio, $cartorio, $pedidoPor, $campos, $finalidade, $documento, $ref, $referencia) {
            $novo = CertidaoPedido::create([
                'user_id' => $dono->id, 'cliente_id' => $ref['tipo'] === 'cliente' ? $ref['id'] : null,
                'participante_id' => $ref['tipo'] === 'participante' ? $ref['id'] : null, 'alvo_tipo' => $ref['tipo'], 'alvo_documento' => $documento,
                'tipo' => $produto, 'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO, 'estado' => self::COTANDO, 'tentativas' => 0,
                'alvo_contexto' => array_filter(['uf' => $uf, 'municipio' => $municipio, 'cartorio' => $cartorio, 'pedido_por' => $pedidoPor,
                    'campos' => $campos, 'finalidade' => $finalidade, 'matricula' => $campos['matricula'] ?? null], fn ($v) => $v !== null),
                'correlacao' => ['chave_idempotencia' => (string) Str::uuid(), 'solicitado_por' => $dono->id,
                    'parceiro' => ['conta' => (int) $conta->id, 'referencia' => $referencia, 'isento' => true]],
                'solicitado_em' => now(),
            ]);
            DB::afterCommit(fn () => \App\Jobs\AndarCertidaoRiTipoJob::dispatch($novo->id, 'cotar')->onQueue(config('api.relatorios.fila')));

            return $novo;
        });
    }

    /**
     * Confirmação do parceiro isento: abre o envio sem débito, num lote a R$ 0 de origem `parceiro` com o
     * resumo do documento (o formato da `DocumentosApi`). O cliente do parceiro já pagou a ele; por isso o
     * cartório que subiu acima de `$emolumentoMax` recusa antes de qualquer ato.
     */
    public function confirmarParceiro(CertidaoPedido $pedido, Account $conta, string $versao, string $referencia, float $emolumentoMax, array $solicitante = []): CertidaoPedido
    {
        return DB::transaction(function () use ($pedido, $conta, $versao, $referencia, $emolumentoMax, $solicitante) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['certidoes-tipo:limite']);
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', (int) $conta->owner_user_id)->whereIn('tipo', self::tipos())
                ->where('correlacao->parceiro->conta', (int) $conta->id)->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            if (isset($c['confirmado_em'])) {
                return $p;
            }
            $this->exigir(self::habilitadaPara($conta->owner), 'As certidões do imóvel ainda não estão disponíveis.');
            $this->exigir($p->estado === self::COTADA, 'Não há preço para confirmar.');
            $this->exigir(hash_equals((string) ($c['versao'] ?? ''), $versao), 'O preço mudou. Confira o valor atualizado antes de confirmar.');
            $this->exigir(! $this->vencida($p), 'O preço venceu. Peça de novo para ver o valor atualizado.');
            $limite = (int) config('consultas.registradores.certidoes_tipo.limite_pedidos', 10);
            // Só os TRAVADOS contam (07/12/2026): fila normal do robô não é pane.
            $emVoo = \App\Support\Consultas\FreioEnvioOnr::travados(self::tipos(), self::ENVIANDO, 'ctipo_conferencia_humana',
                (int) config('consultas.registradores.certidoes_tipo.travado_minutos', 30));
            $this->exigir($limite < 0 || $emVoo < $limite, 'As certidões do imóvel estão temporariamente indisponíveis. Nada foi cobrado.');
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
                'creditos_cobrados' => 0, 'tab_id' => 'doc-'.$referencia, 'fontes_selecionadas' => [$p->tipo], 'origem' => ConsultaLote::ORIGEM_PARCEIRO,
                'resultado_resumo' => ['documento_parceiro' => ['referencia' => $referencia, 'doc' => 'certidao', 'chave' => $p->tipo, 'preco' => [
                    'taxa' => round((float) $ctx['preco']['taxa_servico'], 2), 'execucao' => 0.0, 'emolumento' => $emolumento,
                    'total' => round((float) $ctx['preco']['total'], 2),
                ]]],
            ]);
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'cliente_id' => $p->cliente_id, 'participante_id' => $p->participante_id, 'alvo_tipo' => $p->alvo_tipo,
                'alvo_documento' => $p->alvo_documento, 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
                'resultado_dados' => [$p->tipo => $this->bloco('ENVIANDO', 'Enviando o pedido ao cartório.')],
            ]);
            $c['confirmado_em'] = now()->toIso8601String();
            $c['confirmado_por'] = (int) $conta->owner_user_id;
            $c['ctipo_fase'] = 'preparacao';
            $c['parceiro']['referencia'] = $referencia;
            $p->update(['estado' => self::ENVIANDO, 'consulta_lote_id' => $lote->id, 'correlacao' => $c]);
            if (app(\App\Services\Api\TetoCartorioParceiro::class)->cartorio($conta, $p, $emolumento, \App\Jobs\AndarCertidaoRiTipoJob::class)) {
                return $p;
            }
            DB::afterCommit(fn () => \App\Jobs\AndarCertidaoRiTipoJob::dispatch($p->id, 'enviar')->onQueue(config('api.relatorios.fila')));

            return $p;
        });
    }

    /** A cotação foi feita com estes dados? (o parceiro adota a cotação que mostrou ao cliente dele) */
    public function mesmosDados(CertidaoPedido $p, User $dono, array $dados): bool
    {
        try {
            [$produto, $uf, $municipio, $cartorio, $pedidoPor, $campos, $finalidade] = $this->validados($dono, $dados);
        } catch (ValidationException) {
            return false;
        }
        ksort($campos);
        $ctx = (array) $p->alvo_contexto;

        return $p->tipo === $produto && ($ctx['uf'] ?? null) === $uf && ($ctx['municipio'] ?? null) === $municipio
            && (int) ($ctx['cartorio'] ?? 0) === $cartorio && (string) ($ctx['pedido_por'] ?? '') === $pedidoPor
            && (array) ($ctx['campos'] ?? []) == $campos && (string) ($ctx['finalidade'] ?? '') === $finalidade;
    }

    /**
     * Quem pede a certidão pelo parceiro, cadastrado na conta parceira como na API de documentos.
     *
     * @param  array{documento?: mixed, nome?: mixed}  $solicitante
     * @return array{0: string, 1: array{tipo: string, id: int}}
     */
    private function requerente(User $dono, array $solicitante): array
    {
        $documento = Documento::normalizar((string) ($solicitante['documento'] ?? ''));
        $this->exigir(Documento::valido($documento), 'Confira o CPF ou CNPJ de quem pede a certidão.');
        $nome = trim((string) ($solicitante['nome'] ?? ''));

        return [$documento, app(\App\Services\Relatorios\AlvoRelatorio::class)->resolver($dono, $documento, strlen($documento) === 11 ? 'PF' : 'PJ',
            $nome !== '' ? $nome : null, 'Solicitante do documento do imóvel')];
    }

    /**
     * Validação comum da tela e do parceiro.
     *
     * @return array{0: string, 1: string, 2: string, 3: int, 4: string, 5: array<string, string>, 6: string}
     */
    private function validados(User $dono, array $dados): array
    {
        $produto = (string) ($dados['produto'] ?? '');
        $this->exigir(CertidoesRiTipo::aberta($produto), 'Escolha a certidão.');
        $this->exigir(! ExigeDeposito::bloqueada($produto, $dono->id), ExigeDeposito::MOTIVO);
        $uf = Uf::normalizar((string) ($dados['uf'] ?? ''));
        $this->exigir(Uf::valida($uf), 'Escolha a UF.');
        $municipio = PesquisaQualificada::municipioDoRol($uf, (string) ($dados['municipio'] ?? ''));
        $this->exigir($municipio !== null, 'Escolha uma cidade da lista.');
        $cartorio = (int) ($dados['cartorio'] ?? 0);
        $this->exigir(array_key_exists($cartorio, PesquisaQualificada::cartoriosDaCidade($uf, $municipio)), 'Escolha um cartório da lista desta cidade.');
        $pedidoPor = (string) ($dados['pedido_por'] ?? '');
        $this->exigir(array_key_exists($pedidoPor, CertidoesRiTipo::pedidosDe($produto)), 'Escolha como pedir a certidão.');
        $campos = CertidoesRiTipo::validar($produto, $pedidoPor, (array) ($dados['campos'] ?? []));
        $this->exigir($campos !== null, 'Confira os dados: algum campo obrigatório falta ou não é válido.');
        if (isset($campos['anexos'])) {
            $campos['anexos'] = \App\Support\Onr\AnexosOnr::resolver($dono, $campos['anexos']);
            $this->exigir($campos['anexos'] !== null, 'Envie os documentos de novo: algum não foi encontrado nesta conta.');
        }
        $finalidade = (string) ($dados['finalidade'] ?? '2');
        $this->exigir(in_array($finalidade, ['1', '2', '3', '4', '5'], true), 'Escolha a finalidade.');

        return [$produto, $uf, $municipio, $cartorio, $pedidoPor, $campos, $finalidade];
    }

    /** O robô cotou (modo tabelado): preço congelado com versão, é ele que o cliente confirma. */
    public function registrarCotacao(CertidaoPedido $pedido, array $preparo): void
    {
        DB::transaction(function () use ($pedido, $preparo) {
            $p = $this->travar($pedido);
            if ($p->estado !== self::COTANDO) {
                return;
            }
            $emolumento = round((float) ($preparo['emolumento'] ?? 0), 2);
            if (($preparo['estado'] ?? '') !== 'SUCESSO' || ($preparo['modo'] ?? '') !== 'tabelado' || $emolumento <= 0) {
                throw new \RuntimeException('Cotação da certidão fora do modo tabelado ou sem valor.');
            }
            $ctx = (array) $p->alvo_contexto;
            $prazo = (string) ($preparo['prazo'] ?? '');
            $ctx['cotacao'] = ['emolumento' => $emolumento, 'prazo' => $prazo, 'cns' => $preparo['cns'] ?? null];
            // Parceiro isento: o preço do Gratuito (user 0), nunca o plano da conta parceira. API pública: o canal
            // API, com o custo de execução de API, como a cadeia e o inteiro teor por API.
            $ctx['preco'] = self::doCanalApi($p)
                ? PrecoOnr::detalhar(self::TAXA_DE, $emolumento, (float) app(\App\Services\Admin\ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48),
                    ['user_id' => $p->user_id, 'canal' => MargemOnrResolver::CANAL_API])
                : PrecoOnr::detalhar(self::TAXA_DE, $emolumento, 0.0, ['user_id' => isset($p->correlacao['parceiro']) ? 0 : $p->user_id]);
            $ctx['prazo_minutos'] = self::prazoEmMinutos($prazo, $p->tipo);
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

    public function confirmar(CertidaoPedido $pedido, User $ator, string $versao): CertidaoPedido
    {
        $dono = $ator->accountOwner();

        return DB::transaction(function () use ($pedido, $ator, $dono, $versao) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['certidoes-tipo:limite']);
            $p = CertidaoPedido::whereKey($pedido->id)->where('user_id', $dono->id)->whereIn('tipo', self::tipos())
                ->lockForUpdate()->firstOrFail();
            $c = (array) $p->correlacao;
            if (isset($c['confirmado_em'])) {
                return $p; // reenvio (duplo clique, outra aba): não debita outra vez
            }
            $this->exigir(self::habilitadaPara($ator), 'As certidões do imóvel ainda não estão disponíveis.');
            $this->exigir($p->estado === self::COTADA, 'Não há preço para confirmar.');
            $this->exigir(hash_equals((string) ($c['versao'] ?? ''), $versao), 'O preço mudou. Confira o valor atualizado antes de confirmar.');
            $this->exigir(! $this->vencida($p), 'O preço venceu. Peça de novo para ver o valor atualizado.');
            // Freio, não fila: conta só o envio pago ainda SEM protocolo (inclui o que está em conferência
            // humana). Com muitos em dúvida ao mesmo tempo o defeito é nosso ou do portal, e a venda para.
            // A emissão no cartório leva dias e não segura vaga (Felipe, 03/12/2026).
            $limite = (int) config('consultas.registradores.certidoes_tipo.limite_pedidos', 10);
            // Só os TRAVADOS contam (07/12/2026): fila normal do robô não é pane.
            $emVoo = \App\Support\Consultas\FreioEnvioOnr::travados(self::tipos(), self::ENVIANDO, 'ctipo_conferencia_humana',
                (int) config('consultas.registradores.certidoes_tipo.travado_minutos', 30));
            $this->exigir($limite < 0 || $emVoo < $limite, 'As certidões do imóvel estão temporariamente indisponíveis. Nada foi cobrado.');

            $ctx = (array) $p->alvo_contexto;
            $total = (float) $ctx['preco']['total'];
            $emolumento = (float) $ctx['preco']['emolumento'];
            $saldo = app(SaldoService::class);
            $this->exigir($saldo->hasEnough($dono, $total), $saldo->motivoIndisponibilidade($dono, $total) ?? 'Saldo insuficiente.');
            // Emolumento é dinheiro de terceiro: crédito de campanha não paga.
            $this->exigir($saldo->saldoProprioSuficiente($dono, $total, $emolumento), $saldo->motivoSaldoProprio());

            $lote = ConsultaLote::create([
                'user_id' => $dono->id, 'cliente_id' => $p->cliente_id, 'plano_id' => null,
                // Já concluído: o `consultas:expirar-travados` fecharia (e estornaria) lote em processamento.
                'status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now(), 'total_participantes' => 1,
                'creditos_cobrados' => $total, 'tab_id' => (string) Str::uuid(), 'fontes_selecionadas' => [$p->tipo],
                'origem' => self::doCanalApi($p) ? 'api' : 'web',
            ]);
            $this->exigir((bool) $saldo->debitar($dono, $total, 'consulta_lote', self::nome($p).' #'.$p->id, $lote,
                parcelaSemCortesia: $emolumento), 'Não foi possível debitar o saldo.');
            // Volume do mês (07/12/2026): o ato pago ocupa uma posição no contador do cartório.
            $c['volume_registro_id'] = app(\App\Services\Consultas\VolumeMensal::class)
                ->registrar($dono, \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, (string) $p->tipo, 'pedido:'.$p->id, (int) $lote->id);
            ConsultaResultado::create([
                'consulta_lote_id' => $lote->id, 'cliente_id' => $p->cliente_id, 'participante_id' => $p->participante_id,
                'alvo_tipo' => $p->alvo_tipo ?: 'cliente', 'alvo_documento' => $p->alvo_documento,
                'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
                'resultado_dados' => [$p->tipo => $this->bloco('ENVIANDO', 'Enviando o pedido ao cartório.')],
            ]);
            $c['confirmado_em'] = now()->toIso8601String();
            $c['confirmado_por'] = $this->ator($ator);
            $c['ctipo_fase'] = 'preparacao';
            $p->update(['estado' => self::ENVIANDO, 'consulta_lote_id' => $lote->id, 'correlacao' => $c]);
            DB::afterCommit(fn () => \App\Jobs\AndarCertidaoRiTipoJob::dispatch($p->id, 'enviar'));

            return $p;
        });
    }

    /** Pedido aberto pela API pública (não o parceiro isento). */
    public static function doCanalApi(CertidaoPedido $p): bool
    {
        return ($p->correlacao['canal'] ?? null) === MargemOnrResolver::CANAL_API;
    }

    public function cancelar(CertidaoPedido $pedido): void
    {
        DB::transaction(function () use ($pedido) {
            $p = $this->travar($pedido);
            $this->exigir(in_array($p->estado, [self::COTANDO, self::COTADA], true),
                'Pedido já confirmado: fale com a equipe se precisar de ajuda.');
            $p->update(['estado' => self::CANCELADA, 'concluido_em' => now()]);
        });
    }

    /**
     * Devolve o valor uma vez e encerra. Antes da fase `envio` nada foi ao ONR; depois dela, só com prova
     * (`comProva`): o robô disse que não houve ato, ou nós não chegamos a chamá-lo.
     *
     * @return bool `false` = nada mudou (outra execução já decidiu, protocolo gravado ou conferência humana)
     */
    public function estornarSemAto(CertidaoPedido $pedido, string $motivo, bool $comProva = false): bool
    {
        return DB::transaction(function () use ($pedido, $motivo, $comProva) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::ENVIANDO || isset($c['numero_pedido']) || ($c['ctipo_conferencia_humana'] ?? false)
                || ($c['ctipo_estornado'] ?? false) || (! $comProva && ($c['ctipo_fase'] ?? '') !== 'preparacao')) {
                return false;
            }
            $total = (float) (((array) $p->alvo_contexto)['preco']['total'] ?? 0);
            $ja = SaldoTransacao::where('source_type', CertidaoPedido::class)->where('source_id', $p->id)
                ->where('type', 'consulta_refund')->exists();
            // Parceiro isento não pagou aqui: quem devolve é ele, ao cliente dele.
            if ($total > 0 && ! $ja && $p->user && ! isset($c['parceiro'])) {
                app(SaldoService::class)->add($p->user, $total, 'consulta_refund', self::nome($p).' #'.$p->id.' não enviada ao cartório', $p);
            }
            // Volume do mês (07/12/2026): o ato devolvido libera a posição.
            app(\App\Services\Consultas\FranquiaCota::class)->estornarRegistro($c['volume_registro_id'] ?? null);
            $c['ctipo_estornado'] = true;
            $c['ctipo_motivo'] = Str::limit($motivo, 300);
            $c['reconciliar_em'] = null;
            $mensagem = 'Não foi possível enviar o pedido ao cartório e nada foi cobrado por ele. O valor voltou ao seu saldo.';
            $p->update(['estado' => CertidaoPedido::FALHOU, 'erro' => $mensagem, 'concluido_em' => now(), 'correlacao' => $c]);
            $this->atualizarCard($p, 'CANCELADO', $mensagem);

            return true;
        });
    }

    /**
     * O protocolo prova o ato: grava uma vez, nunca troca, registra o emolumento cotado e entrega o pedido à
     * trilha do inteiro teor (`solicitada`), que confere o protocolo até o PDF chegar.
     */
    public function registrarProtocolo(CertidaoPedido $pedido, string $protocolo, ?float $saldoDepois = null): void
    {
        if (preg_match(self::PROTOCOLO, $protocolo) !== 1) {
            throw new \LogicException('Protocolo da certidão fora do formato.');
        }
        DB::transaction(function () use ($pedido, $protocolo, $saldoDepois) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['certidoes-tipo:protocolo:'.$protocolo]);
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            $atual = $c['numero_pedido'] ?? null;
            if ($atual !== null && $atual !== $protocolo) {
                throw new \LogicException('Protocolo gravado não pode ser substituído.');
            }
            if ($atual === null && CertidaoPedido::whereKeyNot($p->id)->whereIn('tipo', self::tipos())
                ->where('correlacao->numero_pedido', $protocolo)->exists()) {
                throw new \LogicException('Protocolo da certidão já pertence a outro pedido.');
            }
            if ($atual !== null) {
                return; // o mesmo protocolo de novo: nada a fazer
            }
            if ($p->estado !== self::ENVIANDO) {
                throw new \LogicException('Pedido fora do envio não recebe protocolo.');
            }
            $c['numero_pedido'] = $protocolo;
            $c['ctipo_fase'] = 'confirmado';
            $c['protocolado_em'] = now()->toIso8601String();
            $c['reconciliar_em'] = null;
            if ($saldoDepois !== null) {
                $c['ctipo_saldo_depois'] = $saldoDepois;
            }
            if (! ($c['ctipo_custo_registrado'] ?? false)) {
                $ctx = (array) $p->alvo_contexto;
                ProvedorCusto::create(['provedor' => 'ridigital', 'slug' => 'emolumento/'.$p->tipo.'/'.$c['chave_idempotencia'],
                    'fonte_chave' => $p->tipo, 'custo_reais' => (float) ($ctx['preco']['emolumento'] ?? 0),
                    'account_id' => Account::where('owner_user_id', $p->user_id)->value('id'),
                    'preco_cliente_reais' => $ctx['preco']['total'] ?? null, 'billable' => true, 'code' => 200,
                    // Protocolo prova o ato, não o valor debitado: a cotação fica como estimativa.
                    'status' => 'estimado', 'consulta_lote_id' => $p->consulta_lote_id, 'origem' => 'consulta', 'created_at' => now()]);
                $c['ctipo_custo_registrado'] = true;
            }
            $p->update(['estado' => CertidaoPedido::SOLICITADA, 'slug_obter' => RpaRiDigitalCertidaoProvider::SLUG_CONFERIR,
                'correlacao' => $c, 'erro' => null, 'solicitado_em' => now(), 'proxima_verificacao_em' => now()->addSeconds(30)]);
            $this->atualizarCard($p, 'EM_EMISSAO', 'Pedido feito no cartório, protocolo '.$protocolo.'. A certidão chega '
                .self::prazoTexto((string) (((array) $p->alvo_contexto)['cotacao']['prazo'] ?? '')).'.');
        });
    }

    /**
     * Protocolo que o portal mostrou e que não pôde ser gravado (já é de outro pedido, ou este já foi
     * estornado): fica registrado em qualquer estado e a equipe decide. Nunca se perde em silêncio.
     */
    public function registrarProtocoloObservado(CertidaoPedido $pedido, string $protocolo, string $motivo): void
    {
        DB::transaction(function () use ($pedido, $protocolo, $motivo) {
            $p = $this->travar($pedido);
            $p->update(['correlacao' => array_replace((array) $p->correlacao, [
                'ctipo_protocolo_observado' => $protocolo, 'ctipo_conferencia_humana' => true,
                'ctipo_motivo' => Str::limit($motivo, 300), 'reconciliar_em' => null,
            ])]);
            if ($p->estado === self::ENVIANDO) {
                $this->atualizarCard($p, 'ENVIANDO', 'O envio ao cartório está em conferência pela nossa equipe. Não peça de novo.');
            }
        });
    }

    /** @return bool `false` = o pedido já tinha desfecho */
    public function marcarConferenciaHumana(CertidaoPedido $pedido, string $detalhe): bool
    {
        return DB::transaction(function () use ($pedido, $detalhe) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::ENVIANDO || isset($c['numero_pedido']) || ($c['ctipo_conferencia_humana'] ?? false)) {
                return false;
            }
            $c['ctipo_conferencia_humana'] = true;
            $c['ctipo_motivo'] = Str::limit($detalhe, 300);
            $c['reconciliar_em'] = null;
            $p->update(['correlacao' => $c]);
            $this->atualizarCard($p, 'ENVIANDO', 'O envio ao cartório está em conferência pela nossa equipe. Não peça de novo.');

            return true;
        });
    }

    /** A equipe conferiu no RI Digital: protocolo achado, ou nada foi enviado (`null`, devolve o valor). */
    public function resolverConferencia(CertidaoPedido $pedido, ?string $protocolo): bool
    {
        return DB::transaction(function () use ($pedido, $protocolo) {
            $p = $this->travar($pedido);
            $c = (array) $p->correlacao;
            if ($p->estado !== self::ENVIANDO || ! ($c['ctipo_conferencia_humana'] ?? false)) {
                return false;
            }
            unset($c['ctipo_conferencia_humana']);
            $c['ctipo_conferido_em'] = now()->toIso8601String();
            $p->update(['correlacao' => $c]);
            if ($protocolo === null) {
                return $this->estornarSemAto($p, 'conferência da equipe: nada enviado ao cartório', comProva: true);
            }
            $this->registrarProtocolo($p, $protocolo);

            return true;
        });
    }

    /** Em que pé está o pedido, como o cliente lê. */
    public static function rotulo(CertidaoPedido $p): string
    {
        $c = (array) $p->correlacao;

        return match (true) {
            $p->estado === self::COTANDO => 'Consultando o preço no cartório',
            $p->estado === self::COTADA => 'Aguardando sua confirmação',
            $p->estado === self::ENVIANDO && ($c['ctipo_conferencia_humana'] ?? false) => 'Envio em conferência pela equipe',
            $p->estado === self::ENVIANDO => 'Enviando ao cartório',
            $p->estado === self::CANCELADA => 'Cancelado sem cobrança',
            in_array($p->estado, CertidaoPedido::ABERTOS, true) => 'Em emissão no cartório',
            $p->estado === CertidaoPedido::BAIXADA => 'Certidão entregue',
            ($c['ctipo_estornado'] ?? false) => 'Não enviado, valor devolvido',
            $p->estado === CertidaoPedido::FALHOU && isset($c['numero_pedido']) => 'Encerrado sem entrega, valor devolvido',
            isset($c['numero_pedido']) => 'Em conferência pela equipe',
            default => 'Não foi possível consultar o preço, nada cobrado',
        };
    }

    public static function nome(CertidaoPedido $p): string
    {
        return CertidoesRiTipo::produto((string) $p->tipo)['nome'] ?? 'Certidão do imóvel';
    }

    public function vencida(CertidaoPedido $p): bool
    {
        $em = ((array) $p->alvo_contexto)['cotada_em'] ?? null;

        return $em === null || Carbon::parse($em)
            ->addMinutes((int) config('consultas.registradores.certidoes_tipo.validade_cotacao_minutos', 60))->isPast();
    }

    /** "4 Hora(s) útel(eis)" → "em até 4 horas úteis"; sem leitura, o prazo padrão. */
    public static function prazoTexto(string $prazo): string
    {
        if (preg_match('/(\d+)\s*(Hora|Dia)/i', $prazo, $m) === 1) {
            return 'em até '.$m[1].(strtolower($m[2]) === 'hora' ? ' horas úteis' : ' dias úteis');
        }

        return 'em até '.Fonte::PRAZO_DIAS_UTEIS.' dias úteis';
    }

    /** "4 Hora(s) útel(eis)" → 240; "5 Dia(s) útel(eis)" → dias úteis do expediente; sem leitura, 5 dias úteis. */
    private static function prazoEmMinutos(string $prazo, string $tipo): int
    {
        // O dia útil vem do expediente, nunca do prazo guardado na instância compartilhada (é de outro pedido).
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($tipo);
        $porDia = $fonte instanceof Fonte ? ExpedienteCartorio::de($fonte->expediente())->minutosPorDiaUtil() : 540;
        if (preg_match('/(\d+)\s*Hora/i', $prazo, $m) === 1) {
            return (int) $m[1] * 60;
        }
        if (preg_match('/(\d+)\s*Dia/i', $prazo, $m) === 1) {
            return (int) $m[1] * $porDia;
        }

        return Fonte::PRAZO_DIAS_UTEIS * $porDia;
    }

    private function atualizarCard(CertidaoPedido $p, string $status, string $mensagem): void
    {
        if ($p->consulta_lote_id === null) {
            return;
        }
        $r = ConsultaResultado::where('consulta_lote_id', $p->consulta_lote_id)->first();
        if ($r === null) {
            return;
        }
        $dados = (array) $r->resultado_dados;
        $dados[$p->tipo] = $this->bloco($status, $mensagem) + array_filter([
            'identificadores' => isset($p->correlacao['numero_pedido']) ? ['numero_pedido' => $p->correlacao['numero_pedido']] : null,
        ]);
        $r->update(['resultado_dados' => $dados]);
    }

    private function bloco(string $status, string $mensagem): array
    {
        return ['status' => $status === 'CANCELADO' ? 'Cancelado' : 'Em andamento', 'status_consulta' => $status, 'mensagem' => $mensagem];
    }

    private function travar(CertidaoPedido $pedido): CertidaoPedido
    {
        return CertidaoPedido::whereKey($pedido->id)->whereIn('tipo', self::tipos())->lockForUpdate()->firstOrFail();
    }

    private function ator(User $ator): int
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->actor()->id : $ator->id;
    }

    private function exigir(bool $condicao, string $mensagem): void
    {
        if (! $condicao) {
            throw ValidationException::withMessages(['pedido' => $mensagem]);
        }
    }
}
