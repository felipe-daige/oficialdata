<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Relatorios\Conhecer\PrecoMudou;
use App\Services\SaldoService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\CustoFonte;
use Illuminate\Support\Facades\DB;

/**
 * Quem pode pedir o relatório, quanto custa, e o débito ÚNICO dele.
 *
 * 🔴 O pedido é a compra. Os lotes de consulta que o job abre nascem a R$ 0, e o estorno por
 * fonte do `FecharLoteService` devolve zero — não houve débito no lote. A política de estorno do
 * relatório mora aqui (§5.3): total só quando a identificação falha; fonte que não respondeu sai
 * no PDF como "não respondeu", sem estorno parcial.
 *
 * Preço (§2): Essencial R$ 39 com 1 UF + R$ 9,90 por UF extra no Gratuito; planos pagos levam o
 * percentual de relatórios do plano, o Corporativo assinado paga o custo, e
 * ninguém paga abaixo do custo estimado das fontes.
 */
class RelatorioPedidoService
{
    public const TIPO_LANCAMENTO = 'relatorio';

    public const TIPO_ESTORNO = 'relatorio_refund';

    public const CREDITO_INDISPONIVEL = 'Crédito indisponível agora. Peça o relatório sem crédito ou tente mais tarde.';

    public function __construct(
        private SaldoService $saldo,
        private EntitlementService $entitlements,
        private ComposicaoEssencial $composicao,
        private AlvoRelatorio $alvos,
    ) {}

    /** Gate comercial do relatório, preservando acesso administrativo e por plano. */
    public static function liberadoPara(?User $ator): bool
    {
        if ($ator === null) {
            return false;
        }

        return config('relatorios.liberado_para', 'admin') === 'todos' || (bool) $ator->is_admin || \App\Support\Planos\EscadaPlanos::ativa($ator);
    }

    /** R4 tem gate próprio: abrir o R1 para todos não abre o inquilino (§2 de r4-inquilino.md). */
    public static function inquilinoLiberado(?User $ator): bool
    {
        if ($ator === null) {
            return false;
        }

        return config('relatorios.inquilino.liberado_para', 'admin') === 'todos' || (bool) $ator->is_admin;
    }

    public static function bensLiberado(?User $ator): bool
    {
        return $ator !== null && (config('relatorios.bens.liberado_para', 'admin') === 'todos' || (bool) $ator->is_admin);
    }

    public static function completoLiberado(?User $ator): bool
    {
        return $ator !== null && (config('relatorios.completo.liberado_para', 'admin') === 'todos' || (bool) $ator->is_admin || \App\Support\Planos\EscadaPlanos::ativa($ator));
    }

    /** Portão próprio do Conhecer, além do gate do R1: `ninguem`, `admin`, `estudio` (quem abre o Estúdio, padrão) ou `todos`. */
    public static function conhecerLiberado(?User $ator): bool
    {
        if ($ator === null) {
            return false;
        }

        return match (config('relatorios.conhecer.liberado_para', 'ninguem')) {
            'todos' => true,
            'estudio' => $ator->podeAcessarEstudio(),
            'admin' => (bool) $ator->is_admin,
            default => false,
        };
    }

    /** As fontes de crédito do Conhecer exigem o primeiro depósito: recusa no orçamento e no pedido. */
    public function validarDepositoConhecer(User $owner, string $tipoPessoa): void
    {
        if (\App\Support\Consultas\ExigeDeposito::algumaBloqueada((array) config('relatorios.conhecer.credito.'.$tipoPessoa, []), (int) $owner->id)) {
            throw new \RuntimeException(\App\Support\Consultas\ExigeDeposito::MOTIVO);
        }
    }

    public function validarCompleto(User $owner, string $tipoPessoa): void
    {
        if (! $this->composicao->scoreDisponivel($tipoPessoa)) {
            throw new \RuntimeException('Relatório Completo indisponível: a fonte de score de crédito não está disponível.');
        }
        $fontes = array_merge(
            (array) config('relatorios.completo.composicao.identificacao.'.$tipoPessoa, []),
            (array) config('relatorios.completo.composicao.credito.'.$tipoPessoa, []),
        );
        if (\App\Support\Consultas\ExigeDeposito::algumaBloqueada($fontes, (int) $owner->id)) {
            throw new \RuntimeException(\App\Support\Consultas\ExigeDeposito::MOTIVO);
        }
    }

    /**
     * Desconto do plano sobre a tabela, piso no custo, Corporativo e escada: a regra é a mesma no R1
     * e no Conhecer. `$custo` sai somado da reserva operacional quando a conta está na escada.
     *
     * @return array{total: float, desconto_pct: float|null, reserva_operacional: array<string, mixed>, custo_estimado: float, regra: string}
     */
    public function aplicarPlano(User $owner, float $bruto, float $custo, string $tipo): array
    {
        $regra = 'tabela';
        $descontoPct = null;
        $total = $bruto;

        if (AcordoComercial::corporativoAssinado((int) $owner->id)) {
            $regra = 'custo';
            $total = $custo;
        } elseif (($margem = $this->entitlements->margemRelatorios($owner)) !== null) {
            if ($margem['tipo'] === 'desconto') {
                $regra = 'desconto';
                $descontoPct = (float) $margem['valor'];
                $total = $bruto * (1 - $descontoPct / 100);
            } elseif ($margem['tipo'] === 'pct') {
                $regra = 'custo_mais';
                $total = min($bruto, $custo * (1 + (float) $margem['valor'] / 100));
            }
        }

        $total = round(max($total, $custo), 2);
        $reservaOperacional = ReservaOperacionalRelatorio::estimar($tipo);
        $escada = \App\Support\Planos\EscadaPlanos::ativa($owner);
        if ($escada) {
            $custo += $reservaOperacional['total'];
            $descontoPct = (float) (\App\Support\Planos\EscadaPlanos::caps($owner)['desconto_relatorios_pct'] ?? 0);
            $total = max(round($bruto * (1 - $descontoPct / 100), 2), \App\Support\Planos\EscadaPlanos::comImpostos($custo));
            $regra = 'desconto_com_piso';
        }

        return [
            'total' => $total,
            'desconto_pct' => $descontoPct,
            'reserva_operacional' => $reservaOperacional + ['aplicada' => $escada],
            'custo_estimado' => $custo,
            'regra' => $regra,
        ];
    }

    /**
     * @param  list<string>  $ufs
     * @return array{bruto: float, total: float, desconto_pct: float|null, custo_estimado: float, regra: string, ufs: int}
     */
    /**
     * `$fiador`/`$emolumentoFiador`: só no R4 ({@see FiadorLocacao::normalizar()} e o emolumento cotado).
     * `$conhecer`: modelo Conhecer, com preço próprio ({@see PrecoConhecer}).
     */
    public function precificar(User $owner, string $tipoPessoa, array $ufs, ?string $ufBase = null, string $tipo = 'essencial', int $extras = 0, int $empresas = 0, bool $conservador = false, ?array $fiador = null, float $emolumentoFiador = 0.0, ?array $conhecer = null, bool $creditoCompleto = false, bool $isento = false): array
    {
        if ($creditoCompleto || ($conhecer['credito_completo'] ?? false)) {
            if ($conhecer === null && ! in_array($tipo, ['completo', 'inquilino'], true)) {
                throw new \RuntimeException('Crédito Completo indisponível para este relatório.');
            }
            $baseConhecer = $conhecer === null ? null : array_diff_key($conhecer, ['credito_completo' => true]);
            $preco = $this->precificar($owner, $tipoPessoa, $ufs, $ufBase, $tipo, $extras, $empresas, $conservador, $fiador, $emolumentoFiador, $baseConhecer);
            $previstas = match (true) {
                $conhecer !== null => app(Conhecer\ComposicaoConhecer::class)->principal($tipoPessoa, (bool) ($conhecer['credito'] ?? false)),
                $tipo === 'inquilino' => array_merge(...array_values(app(ComposicaoInquilino::class)->principal($tipoPessoa, $ufs))),
                default => $this->composicao->todasDoPedido($tipoPessoa, $ufBase ?? ($ufs[0] ?? 'SP'), $ufs ?: [$ufBase ?? 'SP'], $tipo),
            };

            return CreditoRelatorio::acrescentarPreco($preco, [CreditoRelatorio::cotar($owner, $tipoPessoa, $previstas, $isento)]);
        }
        if ($conhecer !== null) {
            return app(PrecoConhecer::class)->precificar($owner, $tipoPessoa, (bool) ($conhecer['credito'] ?? false));
        }
        if ($empresas < 0 || $empresas > (int) config('relatorios.aprofundamento.max_empresas', 5)
            || ($empresas > 0 && ! in_array($tipo, ['essencial', 'completo'], true))) {
            throw new \RuntimeException('Aprofundamento permitido somente no Essencial e Completo, de 1 a 5 empresas.');
        }
        if ($empresas > 0 && $this->composicao->normalizarUfs($ufs) === []) {
            throw new \RuntimeException('Selecione ao menos uma UF para aprofundar nas empresas vinculadas.');
        }
        if ($tipo === 'bens') {
            return app(PrecoRelatorioBens::class)->precificar($owner, $tipoPessoa, $ufs, $extras);
        }
        if ($tipo === 'inquilino') {
            return app(PrecoRelatorioInquilino::class)->precificar($owner, $tipoPessoa, $this->composicao->normalizarUfs($ufs), $fiador, $emolumentoFiador);
        }
        if ($tipo === 'completo') {
            $this->validarCompleto($owner, $tipoPessoa);
        }
        $ufs = $this->composicao->normalizarUfs($ufs);
        $qtd = max(1, count($ufs));
        $bruto = round((float) config('relatorios.precos.'.$tipo, 39.00)
            + (float) config('relatorios.precos.uf_extra', 9.90) * ($qtd - 1), 2);

        $fontes = $this->composicao->todasDoPedido($tipoPessoa, $ufBase ?? ($ufs[0] ?? 'SP'), $ufs ?: [$ufBase ?? 'SP'], $tipo);
        $custo = CustoRelatorio::somar($fontes);

        // Completo: orçamento conservador inclui páginas e identificação.
        // É estimativa reservada no preço, não declaração de consumo efetivo do provedor.
        if ($tipo === 'completo' || $conservador || \App\Support\Planos\EscadaPlanos::ativa($owner)) {
            $chamadas = array_fill_keys($fontes, 1);
            $processuais = [];
            foreach ($ufs ?: [$ufBase ?? 'SP'] as $uf) {
                foreach ($this->composicao->processosDaUf($uf, $tipoPessoa) as $f) {
                    $processuais[$f] = ($processuais[$f] ?? 0) + 1;
                }
                foreach ($this->composicao->processosFederais($uf, $tipoPessoa) as $f) {
                    $processuais[$f] ??= 1;
                }
            }
            foreach ($processuais as $f => $vezes) {
                $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($f);
                $paginas = $fonte instanceof \App\Services\Consultas\Contracts\FontePaginada
                    ? min(max(1, (int) config('relatorios.paginas_max_por_tribunal', 20)), $fonte->paginaMaximaConsultavel() ?? PHP_INT_MAX) : 1;
                $chamadas[$f] = $vezes * $paginas;
            }
            if ($tipoPessoa === 'PF' && ($nome = $this->composicao->buscaPorNome()) !== null) {
                $chamadas[$nome] = 1;
            }
            $custo = 0.0;
            foreach ($chamadas as $f => $qtdChamadas) {
                $unitario = CustoFonte::de($f);
                if ($unitario === null) {
                    throw new \RuntimeException('Relatório Completo indisponível: custo da fonte não definido.');
                }
                $custo += $unitario * $qtdChamadas;
            }
            $custo = round($custo, 2);
        }

        $precoEmpresas = $empresas > 0 ? app(AprofundamentoEmpresas::class)->precificar($owner, $ufs ?: ['SP'], $empresas) : null;
        $bruto += $precoEmpresas['bruto'] ?? 0;
        $custo += $precoEmpresas['custo_estimado'] ?? 0;

        $custoFontes = $custo;
        ['total' => $baseTotal, 'desconto_pct' => $descontoPct, 'reserva_operacional' => $reservaOperacional,
            'custo_estimado' => $custo, 'regra' => $regra] = $this->aplicarPlano($owner, $bruto, $custo, $tipo);
        if ($precoEmpresas !== null && ! \App\Support\Planos\EscadaPlanos::ativa($owner)) {
            $base = $this->precificar($owner, $tipoPessoa, $ufs, $ufBase, $tipo, $extras);
            $baseTotal = round($base['total'] + $precoEmpresas['total'], 2);
        }

        $cortesia = false;
        if (\App\Support\Planos\EscadaPlanos::ativa($owner)) {
            $cortesia = app(FranquiaRelatorios::class)->cobre($owner, $tipo, $qtd, $extras, $empresas, $custoFontes);
            if ($cortesia) {
                $baseTotal = 0.0;
                $regra = 'cortesia_plano';
            }
        }

        return [
            'cortesia_plano' => $cortesia,
            'aprofundamento' => $precoEmpresas,
            'bruto' => $bruto,
            'total' => $baseTotal,
            'desconto_pct' => $descontoPct,
            'reserva_operacional' => $reservaOperacional,
            'custo_estimado' => $custo,
            'regra' => $regra,
            'ufs' => $qtd,
            'chamadas_estimadas' => $chamadas ?? null,
            'limites_estimativa' => $tipo === 'completo' ? 'Inclui o teto de páginas e fontes condicionais; consumo efetivo depende das respostas. Retentativas técnicas e nova data de nascimento podem exceder a estimativa.' : null,
        ];
    }

    /**
     * Abre o pedido, cobra uma vez e despacha.
     *
     * @param  array{documento: string, tipo_pessoa: string, nome?: ?string, ufs: list<string>, finalidade: string, uf_base?: ?string, municipio_base?: ?string}  $dados
     *
     * @throws \RuntimeException('saldo_insuficiente'|'falha_debito')
     */
    /**
     * Ponto ÚNICO de devolução de relatório ao saldo. A conta isenta não debitou nada, então não
     * recebe nada; quem chama registra o valor na composição do mesmo jeito ({@see RelatorioPedido::devolvido()}).
     */
    public static function devolver(RelatorioPedido $linha, float $valor, string $descricao): void
    {
        if ($valor <= 0 || $linha->isento() || ($owner = User::find($linha->user_id)) === null) {
            return;
        }
        app(SaldoService::class)->add($owner, $valor, type: self::TIPO_ESTORNO, description: $descricao, source: $linha);
    }

    /** O relatório que este pedido do parceiro já abriu, em qualquer status: repetir nunca abre outro. */
    public static function daReferencia(User $owner, string $referencia): ?RelatorioPedido
    {
        return RelatorioPedido::where('user_id', $owner->id)->where('composicao->referencia_parceiro', $referencia)->first();
    }

    /** @return array<string, mixed> o que marca o pedido na composição */
    public static function marcasParceiro(bool $isento, ?string $referencia): array
    {
        return ($isento ? ['isento' => true] : []) + ($referencia !== null ? ['referencia_parceiro' => $referencia] : []);
    }

    /** `$isento` e `$referencia`: ver {@see PedidoRelatorioImovel::abrir()}. */
    public function abrir(User $owner, User $ator, array $dados, bool $isento = false, ?string $referencia = null, bool $segurar = false): RelatorioPedido
    {
        $tipo = (string) ($dados['tipo'] ?? 'essencial');
        if (! array_key_exists($tipo, RelatorioPedido::TIPOS) || ($tipo === 'bens' && ! self::bensLiberado($ator))
            || ($tipo === 'inquilino' && ! self::inquilinoLiberado($ator))
            || ($tipo === 'completo' && ! self::completoLiberado($ator))
            || ! self::liberadoPara($ator)) {
            abort(403);
        }
        $conhecer = $dados['conhecer'] ?? null;
        $creditoCompleto = (bool) ($dados['credito_completo'] ?? $conhecer['credito_completo'] ?? false);
        if ($creditoCompleto) {
            CreditoRelatorio::autorizar($ator, $referencia !== null ? (int) $owner->ownedAccount()->value('id') : null);
        }
        if ($conhecer !== null) {
            if ($tipo !== 'essencial' || ! self::conhecerLiberado($ator)) {
                abort(403);
            }
            if (! array_key_exists((string) ($conhecer['relacao'] ?? ''), RelatorioPedido::RELACOES)) {
                throw new \RuntimeException('Informe a relação com quem você quer conhecer.');
            }
            $conhecer = ['relacao' => (string) $conhecer['relacao'], 'credito' => (bool) ($conhecer['credito'] ?? false)];
            // Procura no Brasil todo, então não há estado a escolher, e não tem os extras do R1.
            $dados['ufs'] = [];
            unset($dados['empresas_extras'], $dados['aprofundar_empresas'], $dados['socio_anexo']);
        }
        if ($tipo === 'completo' && mb_strlen(trim((string) ($dados['finalidade'] ?? ''))) < (int) config('advocacia.sensivel.finalidade_min', 10)) {
            throw new \RuntimeException('Informe a finalidade declarada para o Relatório Completo.');
        }
        $documento = (string) $dados['documento'];
        $ufs = $this->composicao->normalizarUfs((array) ($dados['ufs'] ?? []));

        // 🔴 Guarda de ESTADO, não lock: o segundo clique pode chegar depois do primeiro terminar.
        // Pedido aberto do mesmo documento na conta = o mesmo pedido, sem segunda cobrança.
        $aberto = $referencia !== null ? self::daReferencia($owner, $referencia) : self::emAberto($owner, $documento, $tipo, $conhecer !== null);
        if ($aberto !== null) {
            return $aberto;
        }

        $dadosTjms = app(DadosCertidoesTjms::class);
        $dados['dados_tjms'] = $dadosTjms->validar((array) ($dados['dados_tjms'] ?? []), $conhecer !== null ? [] : $dadosTjms->campos($tipo, (string) $dados['tipo_pessoa'], $ufs));

        // R4 com fiador: entrada, portão e cotação do cartório recusam ANTES de cobrar.
        $fiador = $tipo === 'inquilino' ? app(FiadorLocacao::class)->normalizar((array) ($dados['fiador'] ?? []), $documento, $ator) : null;
        $emolumentoFiador = $fiador !== null ? app(FiadorLocacao::class)->emolumento($fiador) : 0.0;

        $preco = $this->precificar($owner, (string) $dados['tipo_pessoa'], $ufs, $dados['uf_base'] ?? null, $tipo, (int) ($dados['empresas_extras'] ?? 0), (int) ($dados['aprofundar_empresas'] ?? 0), fiador: $fiador, emolumentoFiador: $emolumentoFiador, conhecer: $conhecer, creditoCompleto: $creditoCompleto, isento: $isento);

        // Antes do saldo e de novo dentro da transação, onde a escada recalcula: vale o total que será cobrado.
        $conferirPreco = function (array $preco) use ($dados, $conhecer, $creditoCompleto): void {
            if (($conhecer !== null || $creditoCompleto) && isset($dados['preco_confirmado']) && abs((float) $preco['total'] - (float) $dados['preco_confirmado']) >= 0.005) {
                throw new PrecoMudou((float) $preco['total'], $preco['credito_completo'] ?? null);
            }
        };
        $conferirPreco($preco);

        if ($conhecer !== null && $conhecer['credito'] && ! $isento) {
            $this->validarDepositoConhecer($owner, (string) $dados['tipo_pessoa']);
        }

        if ($tipo === 'bens' && $ufs !== []) {
            if (! $isento && \App\Support\Consultas\ExigeDeposito::bloqueada('pesquisa_previa_bens', (int) $owner->id)) {
                throw new \RuntimeException(\App\Support\Consultas\ExigeDeposito::MOTIVO);
            }
            if (! in_array('pesquisa_previa_bens', app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis(), true)) {
                throw new \RuntimeException(\App\Services\Consultas\Cartorio\CaixaOnr::MENSAGEM);
            }
            // Relatório de bens segue recusando sem crédito nosso no ONR (monta o PDF sem esperar a prévia),
            // mas o admin fica sabendo na hora (Felipe, 10/12/2026).
            if (! app(\App\Services\Rpa\SaldoOnr::class)->comporta($preco['emolumentos'])) {
                \App\Services\Consultas\Cartorio\CaixaOnr::avisarRecusa((float) $preco['emolumentos'], 'relatório de bens');
                throw new \RuntimeException(\App\Services\Consultas\Cartorio\CaixaOnr::MENSAGEM);
            }
        }

        // R4: as fontes de crédito e protesto exigem o 1º depósito (§2). Recusa ANTES de cobrar.
        if ($tipo === 'inquilino') {
            $credito = (array) config('relatorios.inquilino.composicao.credito.'.$dados['tipo_pessoa'], []);
            if (! $isento && \App\Support\Consultas\ExigeDeposito::algumaBloqueada($credito, (int) $owner->id)) {
                throw new \RuntimeException(\App\Support\Consultas\ExigeDeposito::MOTIVO);
            }
            if ($fiador !== null && ($motivo = app(FiadorLocacao::class)->bloqueio($owner, $fiador, $isento)) !== null) {
                throw new \RuntimeException($motivo);
            }
        }

        if (! $isento && ! $this->saldo->hasEnough($owner, $preco['total'])) {
            throw new \RuntimeException('saldo_insuficiente');
        }

        $pedido = DB::transaction(function () use ($owner, $ator, $dados, $documento, $ufs, $preco, $tipo, $isento, $referencia, $fiador, $emolumentoFiador, $conhecer, $conferirPreco, $creditoCompleto) {
            // R4 com fiador paga cartório, como o `bens`: o clique concorrente não pode pedir a matrícula duas vezes.
            if ($creditoCompleto || $conhecer !== null || in_array($tipo, ['completo', 'bens'], true) || $fiador !== null || (int) ($dados['aprofundar_empresas'] ?? 0) > 0 || \App\Support\Planos\EscadaPlanos::ativa($owner)) {
                // Serializa cliques concorrentes da conta antes de criar pedido ou debitar.
                User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
                $existente = $referencia !== null ? self::daReferencia($owner, $referencia) : self::emAberto($owner, $documento, $tipo, $conhecer !== null);
                if ($existente !== null) {
                    return $existente;
                }
            }
            if (\App\Support\Planos\EscadaPlanos::ativa($owner)) {
                $preco = $this->precificar($owner, (string) $dados['tipo_pessoa'], $ufs, $dados['uf_base'] ?? null, $tipo, (int) ($dados['empresas_extras'] ?? 0), (int) ($dados['aprofundar_empresas'] ?? 0), fiador: $fiador, emolumentoFiador: $emolumentoFiador, conhecer: $conhecer, creditoCompleto: $creditoCompleto, isento: $isento);
                $conferirPreco($preco);
            }
            $pedido = RelatorioPedido::create([
                'user_id' => $owner->id,
                'account_id' => $owner->ownedAccount()->value('id'),
                'ator_user_id' => $ator->id,
                'tipo' => $tipo,
                'documento' => $documento,
                'tipo_pessoa' => (string) $dados['tipo_pessoa'],
                'nome_informado' => filled($dados['nome'] ?? null) ? trim((string) $dados['nome']) : null,
                'ufs' => $ufs,
                'finalidade' => trim((string) $dados['finalidade']),
                'status' => RelatorioPedido::STATUS_FILA,
                'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO,
                'preco_cobrado' => $preco['total'],
                'dados_identificacao' => array_merge(array_filter([
                    'uf' => $dados['uf_base'] ?? null,
                    'municipio' => $dados['municipio_base'] ?? null,
                    'nome' => filled($dados['nome'] ?? null) ? trim((string) $dados['nome']) : null,
                ]), $dados['dados_tjms']),
                'composicao' => array_filter(['grupo' => $dados['grupo'] ?? null, 'socio_anexo' => $dados['socio_anexo'] ?? null, 'cobertura_prometida' => app(CoberturaRelatorio::class)->planejar($tipo, (string) $dados['tipo_pessoa'], $ufs, $dados['uf_base'] ?? null, $documento, $conhecer !== null ? ['modelo' => 'conhecer', 'user_id' => (int) $owner->id] + $conhecer : []), 'preco' => $preco, 'opcoes' => $tipo === 'inquilino'
                    ? ['aluguel' => round((float) ($dados['aluguel'] ?? 0), 2), 'aceite_autorizacao' => true, 'aceite_em' => now()->toIso8601String(), 'aceite_ator_id' => $ator->id]
                        + ($fiador !== null ? ['fiador' => $fiador + ['emolumento' => $emolumentoFiador]] : [])
                    : ($conhecer !== null ? ['modelo' => 'conhecer'] + $conhecer
                        : ['ufs_imoveis' => $ufs, 'empresas_extras' => (int) ($dados['empresas_extras'] ?? 0), 'aprofundar_empresas' => (int) ($dados['aprofundar_empresas'] ?? 0)])], fn ($v) => $v !== null),
            ]);

            if (($marcas = self::marcasParceiro($isento, $referencia)) !== []) {
                $pedido->update(['composicao' => $marcas + (array) $pedido->composicao]);
            }
            $debito = $isento ? null : $this->saldo->debitar(
                $owner,
                $preco['total'],
                self::TIPO_LANCAMENTO,
                $pedido->conhecer() ? $pedido->rotuloTipo().', '.$pedido->documentoFormatado()
                    : 'Relatório '.(RelatorioPedido::TIPOS[$tipo] ?? 'Essencial').' · '.$pedido->documentoFormatado().' · '.count($ufs).' UF(s)'
                    .($fiador !== null ? ' · fiador, matrícula '.$fiador['imovel']['matricula'].', inclui emolumento R$ '.number_format($emolumentoFiador, 2, ',', '.') : ''),
                // 🔴 Crédito de campanha (o do plano da Ficha) nunca paga o cartório da busca de bens.
                parcelaSemCortesia: (float) ($preco['emolumentos'] ?? 0),
            );

            if ($debito === false) {
                throw new \RuntimeException('falha_debito');
            }

            if ($debito !== null) {
                $this->saldo->vincularOrigem($debito, $pedido);
            }

            $alvo = $this->alvos->resolver($owner, $documento, (string) $dados['tipo_pessoa'], $dados['nome'] ?? null, (string) $dados['finalidade']);

            $pedido->update([
                'saldo_transacao_id' => $debito instanceof \App\Models\SaldoTransacao ? $debito->id : null,
                'alvo_tipo' => $alvo['tipo'],
                'alvo_id' => $alvo['id'],
            ]);

            return $pedido;
        });

        if (! $segurar && $pedido->wasRecentlyCreated) {
            GerarRelatorioJob::despachar($pedido)->afterCommit();
        }

        return $pedido;
    }

    /**
     * Um Conhecer por alvo, cobrados juntos: ou abre todos, ou nenhum. Repetir o mesmo `$grupo` devolve os pedidos
     * que ele já abriu. Quem já tem pedido aberto fica fora da conta.
     *
     * @param  list<array{documento: string, tipo_pessoa: string, nome?: ?string, uf_base?: ?string, municipio_base?: ?string}>  $alvos
     * @param  array{finalidade: string, conhecer: array{relacao: string, credito: bool}}  $comum
     * @return array{pedidos: list<RelatorioPedido>, ja_abertos: list<RelatorioPedido>}
     *
     * @throws PrecoMudou|\RuntimeException
     */
    public function abrirVarios(User $owner, User $ator, array $alvos, array $comum, string $grupo, float $totalConfirmado): array
    {
        if ($comum['conhecer']['credito_completo'] ?? false) {
            CreditoRelatorio::autorizar($ator);
        }

        return DB::transaction(function () use ($owner, $ator, $alvos, $comum, $grupo, $totalConfirmado) {
            User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $feitos = RelatorioPedido::where('user_id', $owner->id)->where('composicao->grupo', $grupo)->orderBy('id')->get();
            if ($feitos->isNotEmpty()) {
                return ['pedidos' => $feitos->all(), 'ja_abertos' => []];
            }

            $abertos = self::conhecerAbertos($owner, array_column($alvos, 'documento'));
            $novos = array_values(array_filter($alvos, fn (array $a) => ! $abertos->has($a['documento'])));
            $precos = [];
            foreach (array_unique(array_column($novos, 'tipo_pessoa')) as $tipo) {
                $precos[$tipo] = (float) $this->precificar($owner, $tipo, [], conhecer: $comum['conhecer'])['total'];
            }
            $total = round(array_sum(array_map(fn (array $a) => $precos[$a['tipo_pessoa']], $novos)), 2);
            if (abs($total - $totalConfirmado) >= 0.005) {
                throw new PrecoMudou($total);
            }
            if (! $this->saldo->hasEnough($owner, $total)) {
                throw new \RuntimeException('saldo_insuficiente');
            }

            return [
                'pedidos' => array_map(fn (array $a) => $this->abrir($owner, $ator, $a + $comum
                    + ['ufs' => [], 'grupo' => $grupo, 'preco_confirmado' => $precos[$a['tipo_pessoa']]]), $novos),
                'ja_abertos' => $abertos->values()->all(),
            ];
        });
    }

    /**
     * Os Conhecer abertos da conta para estes documentos.
     *
     * @param  list<string>  $documentos
     * @return \Illuminate\Support\Collection<string, RelatorioPedido>
     */
    public static function conhecerAbertos(User $owner, array $documentos): \Illuminate\Support\Collection
    {
        return RelatorioPedido::where('user_id', $owner->id)->whereIn('documento', $documentos)
            ->where('composicao->opcoes->modelo', 'conhecer')->whereIn('status', RelatorioPedido::ABERTOS)
            ->orderBy('id')->get()->keyBy('documento');
    }

    /** Pedido aberto do mesmo documento, tipo e modelo: o Conhecer e o R1 não se confundem. */
    private static function emAberto(User $owner, string $documento, string $tipo, bool $conhecer): ?RelatorioPedido
    {
        return RelatorioPedido::where('user_id', $owner->id)
            ->where('documento', $documento)
            ->where('tipo', $tipo)
            ->when($conhecer, fn ($q) => $q->where('composicao->opcoes->modelo', 'conhecer'),
                fn ($q) => $q->whereNull('composicao->opcoes->modelo'))
            ->whereIn('status', RelatorioPedido::ABERTOS)
            ->latest('id')
            ->first();
    }

    /** Devolve o valor inteiro, uma vez só (`estornado_em` é a trava). */
    public function estornarTotal(RelatorioPedido $pedido, string $motivo): bool
    {
        return DB::transaction(function () use ($pedido, $motivo) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->first();
            if ($linha === null || $linha->estornado_em !== null) {
                return true;
            }

            // R2 e R4 com fiador: matrícula possivelmente paga não volta sem conferência do cartório.
            if (in_array($linha->tipo, ['imovel', 'inquilino'], true) && ! app(PagamentoCartorioRelatorio::class)->naoFoiPago($linha)) {
                $comp = (array) $linha->composicao;
                $emolumento = data_get($comp, 'preco.emolumento', data_get($comp, 'preco.emolumentos'));
                $jaDevolvido = array_sum((array) ($comp['estornos_ufs'] ?? [])) + array_sum((array) ($comp['estornos_parciais'] ?? []));
                $nosso = $emolumento !== null ? round(max(0, (float) $linha->preco_cobrado - (float) $emolumento - $jaDevolvido), 2) : 0;
                if ($nosso > 0) {
                    self::devolver($linha, $nosso, 'Estorno do serviço não entregue: relatório #'.$linha->id.'; emolumento em conferência');
                    $comp['estornos_parciais']['servico_imovel'] = (float) data_get($comp, 'estornos_parciais.servico_imovel', 0) + $nosso;
                }
                $comp['estorno_reconciliacao'] = ['motivo' => $motivo, 'solicitado_em' => now()->toIso8601String()];
                $linha->update(['composicao' => $comp,
                    'erro' => 'A entrega do relatório falhou. '.(data_get($comp, 'estornos_parciais.servico_imovel', 0) > 0 ? 'O valor do serviço foi devolvido ao saldo. ' : '')
                        .'O pedido do cartório e eventual estorno do emolumento estão em conferência; nenhum novo pedido pago será feito automaticamente.']);
                $pedido->refresh();
                \Illuminate\Support\Facades\Log::warning('relatorio: estorno exige reconciliação do cartório', ['pedido' => $linha->id, 'motivo' => $motivo]);

                return false;
            }

            $valor = max(0, (float) $linha->preco_cobrado - array_sum((array) data_get($linha->composicao, 'estornos_ufs', [])) - array_sum((array) data_get($linha->composicao, 'estornos_parciais', [])));
            self::devolver($linha, $valor, 'Estorno de R$ '.number_format($valor, 2, ',', '.').', relatório #'.$linha->id.': '.$motivo);

            $linha->update(['estornado_em' => now()]);
            $pedido->estornado_em = $linha->estornado_em;

            return true;
        });
    }

    /** Só devolve UF terminal comprovadamente não debitada; ambiguidade exige reconciliação. */
    public function estornarUf(RelatorioPedido $pedido, string $uf): void
    {
        DB::transaction(function () use ($pedido, $uf) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $comp = (array) $linha->composicao;
            if ($linha->tipo !== 'bens' || $linha->estornado_em !== null || isset($comp['estornos_ufs'][$uf])) {
                return;
            }
            $lote = $comp['lotes_ufs'][$uf] ?? null;
            if (! $lote) {
                return;
            }
            // Exclusão/fatal não faturável antes de enfileirar também prova que nada foi pago.
            if (! \App\Services\Consultas\Cartorio\PreviaDoLote::semPagamento((int) $lote, $uf)) {
                return;
            }
            $valor = (float) ($comp['preco']['imoveis_por_uf'][$uf] ?? 0);
            self::devolver($linha, $valor, 'Estorno UF '.$uf.' não paga na origem: relatório #'.$linha->id);
            $comp['estornos_ufs'][$uf] = $valor;
            $linha->update(['composicao' => $comp]);
            $pedido->refresh();
        });
    }

    /** A listagem não reconcilia matrícula nem procura certidões posteriores por pedido. */
    public function resumoParaTela(RelatorioPedido $pedido): array
    {
        return [
            'id' => $pedido->id,
            'documento' => $pedido->documentoFormatado(),
            'nome' => (string) (($pedido->dados_identificacao ?? [])['nome'] ?? $pedido->nome_informado ?? ''),
            'tipo_rotulo' => $pedido->rotuloTipo(),
            'rotulo' => $pedido->tipo === 'imovel' && $pedido->aberto() && $pedido->etapa === RelatorioPedido::ETAPA_IDENTIFICACAO
                ? 'Aguardando matrícula do cartório' : $pedido->rotuloStatus(),
            'aberto' => $pedido->aberto(),
            'preco_label' => 'R$ '.number_format((float) $pedido->preco_cobrado, 2, ',', '.'),
            'estornado' => $pedido->estornado_em !== null,
            'cobertura_parcial' => (bool) data_get($pedido->composicao, 'cobertura_entregue.parcial', false),
            'pedido_em' => $pedido->created_at?->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'arquivo_expirado' => data_get($pedido->composicao, 'retencao.excluido_em') !== null,
            'download_url' => $pedido->pronto() && $pedido->arquivo_path ? route('app.relatorios.baixar', ['id' => $pedido->id]) : null,
        ];
    }

    /** O que a tela mostra sobre um pedido — sem caminho de arquivo. */
    public function paraTela(RelatorioPedido $pedido): array
    {
        $matricula = ($pedido->tipo === 'imovel' && isset($pedido->composicao['documento_tardio']))
            || ($pedido->tipo === 'inquilino' && (isset($pedido->composicao['documento_tardio']) || data_get($pedido->composicao, 'fiador.documento_tardio') !== null))
            ? app(ReconciliacaoRelatorioImovel::class)->documento($pedido) : null;
        $etapas = [];
        $ordem = array_keys(RelatorioPedido::ETAPAS);
        $atual = array_search($pedido->etapa, $ordem, true);
        $rotulos = $pedido->rotulosEtapas();
        foreach ($rotulos as $chave => $rotulo) {
            $i = array_search($chave, $ordem, true);
            $etapas[] = [
                'chave' => $chave,
                'rotulo' => $rotulo,
                'estado' => $pedido->status === RelatorioPedido::STATUS_PRONTO || $i < $atual
                    ? 'feita' : ($i === $atual && $pedido->aberto() ? 'atual' : 'pendente'),
            ];
        }

        return $this->resumoParaTela($pedido) + [
            'socio_anexo_origem_id' => data_get($pedido->composicao, 'socio_anexo.pedido_origem_id'),
            'socios_url' => $pedido->tipo === 'bens' && $pedido->tipo_pessoa === 'PJ' && $pedido->status === RelatorioPedido::STATUS_PRONTO
                ? route('app.relatorios.socios.index', ['id' => $pedido->id]) : null,
            'tipo' => $pedido->tipo,
            'tipo_pessoa' => $pedido->tipo_pessoa,
            'ufs' => $pedido->ufs ?? [],
            'status' => $pedido->status,
            'mensagem_andamento' => $pedido->tipo === 'imovel' && $pedido->aberto() && $pedido->etapa === RelatorioPedido::ETAPA_IDENTIFICACAO
                ? (data_get($pedido->composicao, 'documento_reconciliacao')
                    ? 'A matrícula ainda não foi entregue. Estamos acompanhando o pedido e conferindo a situação no cartório, sem repetir a compra. O prazo de emissão depende da origem.'
                    : 'Aguardando a matrícula. O prazo de emissão depende do cartório e pode ultrapassar o tempo de processamento do relatório.') : null,
            'etapa' => $pedido->etapa,
            'etapas' => $etapas,
            'pronto' => $pedido->pronto(),
            'aguardando_dados' => $pedido->status === RelatorioPedido::STATUS_AGUARDANDO_DADOS,
            'semaforo' => $pedido->semaforo,
            'semaforo_rotulo' => match ($pedido->tipo) {
                'bens' => TermometroBens::rotulo(data_get($pedido->achados, 'termometro.faixa')),
                'inquilino' => ParecerLocacao::rotulo($pedido->semaforo),
                'imovel' => SemaforoImovel::rotulo($pedido->semaforo),
                default => Semaforo::rotulo($pedido->semaforo),
            },
            'semaforo_hex' => Semaforo::hex($pedido->semaforo),
            'preco' => (float) $pedido->preco_cobrado,
            'compensacao_cobertura' => (float) data_get($pedido->composicao, 'compensacao_cobertura.valor', 0),
            'erro' => $pedido->erro,
            'paginas' => $pedido->paginas,
            'retencao_expira_em' => data_get($pedido->composicao, 'retencao.expira_em'),
            'preview_url' => $pedido->pronto() && $pedido->arquivo_path ? route('app.relatorios.visualizar', ['id' => $pedido->id]) : null,
            'certidoes_posteriores' => \App\Models\CertidaoPedido::query()
                ->where('user_id', $pedido->user_id)
                ->whereIn('consulta_lote_id', $pedido->todosLotes())
                ->whereIn('tipo', ['certidao_tjms', 'certidao_tjms_direta', 'certidao_tjms_criminal'])
                ->get()->map(fn ($certidao) => [
                    'modelo' => $certidao->tipo === 'certidao_tjms_criminal' ? 'Criminal' : 'Cível',
                    'estado' => $certidao->estado,
                    'url' => '/app/consulta/lote/'.$certidao->consulta_lote_id,
                ])->values()->all(),
            'matricula_url' => $matricula !== null ? route('app.relatorios.matricula', ['id' => $pedido->id]) : null,
        ];
    }
}
