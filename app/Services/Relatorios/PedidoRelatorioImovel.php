<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CibImovelFonte;
use App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjscCivelEprocFonte;
use App\Services\Consultas\Providers\SicarWfsProvider;
use App\Services\Consultas\SajCertidoes\NacionalidadesTjal;
use App\Services\SaldoService;
use App\Support\Consultas\ExigeDeposito;
use App\Support\Documento;
use App\Support\EscopoConsulta;
use App\Support\Relatorios\AgendaVigia;
use App\Support\Uf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Abertura e dinheiro do R2 — compra de imóvel (docs/produtos/relatorios/r2-compra-imovel.md §2-§4).
 *
 * O pedido é a compra: cobra UMA vez (relatório + emolumento cotado). Tudo que pode recusar —
 * matrícula já pedida na nossa conta PJ, cartório sem cotação, 1º depósito — recusa ANTES do débito.
 * Alvo do pedido = o primeiro vendedor; imóvel, SQL e vendedores extras moram em
 * `composicao.opcoes` (sem coluna nova).
 */
class PedidoRelatorioImovel
{
    public const SEM_COTACAO_ESCRITURA = 'Não conseguimos cotar a certidão de inteiro teor deste cartório. Confira o número do cartório, o município e a UF.';

    public const ESTADO_FORA_ESCRITURA = 'Ainda não emitimos o kit da escritura neste estado.';

    public const PJ_FORA_ESCRITURA = 'Vendedor empresa ainda não entra no kit da escritura.';

    public const VIGIA_FORA = 'Ainda não vigiamos imóveis neste estado.';

    public const MODO_INDISPONIVEL = 'modo indisponível';

    public const SEM_CIB = 'Informe o CIB ou a inscrição do IPTU do imóvel.';

    public const SEM_COTACAO = 'Não conseguimos cotar a matrícula deste cartório. Confira o número do cartório, o município e a UF, ou use uma matrícula que você já comprou.';

    public function __construct(
        private SaldoService $saldo,
        private PrecoRelatorioImovel $preco,
        private ComposicaoImovel $composicao,
        private AlvoRelatorio $alvos,
        private FonteRegistry $registry,
    ) {}

    public static function liberadoPara(?User $ator): bool
    {
        return $ator !== null && (config('relatorios.imovel.liberado_para', 'admin') === 'todos' || (bool) $ator->is_admin);
    }

    public static function exigirModoDisponivel(?int $contaId, array $dados): void
    {
        $modo = $dados['modo'] ?? null;
        if (in_array($modo, ComposicaoImovel::MODOS_RURAIS, true) && ! in_array($contaId, (array) config("relatorios.{$modo}.contas", []), true)) {
            throw new \RuntimeException(self::MODO_INDISPONIVEL);
        }
    }

    /**
     * Normaliza a entrada da tela e diz o preço. Não cobra, não grava.
     *
     * @param  array<string,mixed>  $dados  vendedores[], imovel{}, acervo_resultado_id?, sql?
     * @return array{vendedores: list<array<string,mixed>>, imovel: array<string,string>, sql: ?string, acervo: ?array{resultado_id: int, path: string}, preco: array<string,mixed>, prefeitura: bool}
     *
     * @throws \RuntimeException mensagem pronta para a tela
     */
    public function orcar(User $owner, array $dados, ?User $ator = null, ?int $contaParceira = null, bool $isento = false): array
    {
        $modo = (string) ($dados['modo'] ?? 'compra');
        if (! in_array($modo, ComposicaoImovel::MODOS, true)) {
            throw new \RuntimeException('Tipo de relatório desconhecido.');
        }
        $creditoCompleto = (bool) ($dados['credito_completo'] ?? false);
        if ($creditoCompleto) {
            CreditoRelatorio::autorizar($ator, $contaParceira);
            if ($modo !== 'compra') {
                throw new \RuntimeException('Crédito Completo disponível somente para Compra de Imóvel.');
            }
        }
        $rural = in_array($modo, ComposicaoImovel::MODOS_RURAIS, true);
        if ($rural) {
            self::exigirModoDisponivel($owner->ownedAccount()->value('id'), $dados);
        }
        $novosRurais = in_array($modo, ComposicaoImovel::MODOS_COM_PROPRIETARIOS, true);
        $terra = $rural ? $this->dadosRurais($dados, $modo) : [];
        $pessoas = $novosRurais ? 'proprietarios' : 'vendedores';
        $vendedores = [];
        foreach ((array) ($dados[$pessoas] ?? []) as $v) {
            $doc = Documento::normalizar((string) ($v['documento'] ?? ''));
            if ($doc === '') {
                continue;
            }
            if (! Documento::valido($doc) || ! in_array(strlen($doc), [11, 14], true)) {
                throw new \RuntimeException(($novosRurais ? 'CPF/CNPJ de proprietário inválido: ' : 'CPF/CNPJ de vendedor inválido: ').($v['documento'] ?? ''));
            }
            $vendedores[$doc] = [
                'documento' => $doc,
                'tipo_pessoa' => strlen($doc) === 11 ? 'PF' : 'PJ',
                'nome' => trim((string) ($v['nome'] ?? '')),
                'nascimento' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($v['nascimento'] ?? '')) ? (string) $v['nascimento'] : null,
                'uf' => in_array(strtoupper((string) ($v['uf'] ?? '')), ComposicaoEssencial::UFS, true) ? strtoupper((string) $v['uf']) : null,
            ] + ($modo === 'escritura' && strlen($doc) === 11 ? self::dadosExtrasKit((array) $v) : []);

            if ($modo === 'escritura' && in_array('SC', [$vendedores[$doc]['uf'], strtoupper((string) ($dados['imovel']['uf'] ?? ''))], true)
                && TjscCivelEprocFonte::liberada()) {
                // Não descartar um dado fornecido e depois declarar ao TJSC que ele é desconhecido.
                $campos = ['municipio', 'outros_dados_endereco'];
                if (strlen($doc) === 11) {
                    array_push($campos, 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil');
                }
                foreach ($campos as $campo) {
                    if (filled($v[$campo] ?? null)) {
                        $vendedores[$doc][$campo] = trim((string) $v[$campo]);
                    }
                }
            }
        }
        $vendedores = array_values($vendedores);
        if ($vendedores === []) {
            throw new \RuntimeException($novosRurais ? 'Informe o CPF/CNPJ e o nome do proprietário.' : 'Informe o CPF/CNPJ e o nome do vendedor.');
        }
        if (count($vendedores) > 1 + (int) config('relatorios.imovel.vendedores_extra_max', 3)) {
            throw new \RuntimeException('No máximo '.(1 + (int) config('relatorios.imovel.vendedores_extra_max', 3)).' '.($novosRurais ? 'proprietários' : 'vendedores').' por relatório.');
        }

        $acervo = null;
        $imovel = array_map(fn ($v) => trim((string) $v), (array) ($dados['imovel'] ?? []));

        // O kit pede inteiro teor novo (a escritura exige certidão recente) e o vigia compara a matrícula
        // de hoje com a da véspera: nos dois, o acervo não entra.
        if (! empty($dados['acervo_resultado_id']) && ! in_array($modo, ['escritura', 'vigia'], true)) {
            $resultado = ConsultaResultado::with('lote')->find((int) $dados['acervo_resultado_id']);
            $doc = $resultado !== null && (int) $resultado->lote?->user_id === (int) $owner->id
                ? LeituraMatriculaService::documentoDoResultado($resultado) : null;
            if ($doc === null) {
                throw new \RuntimeException('Não encontramos esta matrícula no acervo da conta.');
            }
            $acervo = ['resultado_id' => (int) $resultado->id, 'path' => $doc['path']];
            $bloco = (array) data_get($resultado->resultado_dados, $doc['fonte'], []);
            $imovel = [
                'matricula' => (string) ($bloco['matricula'] ?? $imovel['matricula'] ?? ''),
                'cartorio' => (string) ($bloco['cartorio'] ?? $imovel['cartorio'] ?? ''),
                'municipio' => (string) ($bloco['municipio'] ?? $imovel['municipio'] ?? ''),
                'uf' => strtoupper((string) ($bloco['uf'] ?? $imovel['uf'] ?? '')),
            ];
        } else {
            $imovel['uf'] = strtoupper($imovel['uf'] ?? '');
            foreach (['matricula' => 'o número da matrícula', 'cartorio' => 'o número do cartório', 'municipio' => 'o município do cartório', 'uf' => 'a UF'] as $campo => $rotulo) {
                if (($imovel[$campo] ?? '') === '') {
                    throw new \RuntimeException("Informe {$rotulo}.");
                }
            }
        }

        if (! in_array($imovel['uf'] ?? '', ComposicaoEssencial::UFS, true)) {
            throw new \RuntimeException('Informe a UF do imóvel.');
        }
        $vigia = $modo === 'vigia' ? $this->dadosVigia($dados, $imovel['uf']) : null;
        if ($modo === 'escritura') {
            $exige = $this->composicao->dadosExigidosEscritura($imovel['uf']);
            if ($exige['obrigatorios'] === [] && $exige['alternativos'] === [] && ! $this->composicao->escrituraAcesa($imovel['uf'], 'PF')) {
                throw new \RuntimeException(self::ESTADO_FORA_ESCRITURA);
            }
            foreach ($vendedores as $v) {
                // Antes do débito: a cível deste TJ não sai sem estes dados, e a recusa dele é cobrada.
                $falta = $v['tipo_pessoa'] === 'PF' ? $this->composicao->dadosFaltandoEscritura($imovel['uf'], $v) : [];
                if ($falta !== []) {
                    throw new \RuntimeException("Para o kit em {$imovel['uf']}, informe também de cada vendedor pessoa física: ".implode(', ', $falta).'.');
                }
                if ($v['tipo_pessoa'] === 'PJ' && ! $this->composicao->escrituraAcesa($imovel['uf'], 'PJ')) {
                    throw new \RuntimeException(self::PJ_FORA_ESCRITURA);
                }
                if (in_array('SC', [$imovel['uf'], $v['uf']], true) && TjscCivelEprocFonte::liberada()) {
                    $mapa = $this->composicao->vendedorEscritura($v['tipo_pessoa'], $imovel['uf'], $v['uf'], $v);
                    if ($imovel['uf'] === 'SC' && empty($mapa['SC'])) {
                        throw new \RuntimeException(self::ESTADO_FORA_ESCRITURA);
                    }
                    $alvo = $v + self::alvoDadosKit($v, $imovel['uf']);
                    foreach ($mapa['SC'] ?? [] as $chave) {
                        $fonte = $this->registry->get($chave);
                        if (! $fonte instanceof TjscCivelEprocFonte) {
                            throw new \RuntimeException(self::ESTADO_FORA_ESCRITURA);
                        }
                        if (($motivo = $fonte->motivoVendaBloqueada($alvo)) !== null) {
                            throw new \RuntimeException($motivo);
                        }
                    }
                }
            }
        }

        $sql = preg_replace('/\D/', '', (string) ($dados['sql'] ?? '')) ?: null;
        // O SQL só é pedido na tela para imóvel em São Paulo capital: informado = imóvel na capital.
        // O bloco da prefeitura de SP (pelo SQL) é análise do R2; o kit leva só a certidão de IPTU.
        $prefeitura = ! in_array($modo, ['escritura', 'vigia', ...ComposicaoImovel::MODOS_COM_PROPRIETARIOS], true) && $sql !== null && $this->composicao->prefeitura($imovel['uf'], 'São Paulo', $sql) !== [];
        // Antes do débito: inscrição fora do formato da cidade escolhida recusa o pedido inteiro.
        // O vigia não leva IPTU: acompanha o vendedor e a matrícula.
        $iptu = $modo === 'vigia' || $novosRurais ? null : $this->iptu($dados, $imovel['uf'], $sql);
        $cib = $novosRurais ? null : $this->cib($dados, $imovel, $iptu, $modo);
        if ($modo === 'regular' && $cib === null) {
            throw new \RuntimeException(self::SEM_CIB);
        }

        $emolumento = 0.0;
        $onus = false;
        if ($modo === 'escritura') {
            $cartorio = $this->emolumentoEscritura($imovel);
            if ($cartorio === null) {
                throw new \RuntimeException(self::SEM_COTACAO_ESCRITURA);
            }
            $onus = $cartorio['onus'] !== null;
            $emolumento = round($cartorio['inteiro_teor'] + (float) $cartorio['onus'], 2);
        } elseif ($acervo === null) {
            $emolumento = $this->emolumento($imovel);
            if ($emolumento === null) {
                throw new \RuntimeException(self::SEM_COTACAO);
            }
        }
        // Vigia: a matrícula do início e, fora da janela do cartório, a da véspera, cobradas já (só o cartório).
        if ($vigia !== null) {
            $vigia['emolumento_vespera'] = $vigia['matricula_vespera'] ? (float) $emolumento : 0.0;
            $emolumento = round($emolumento + $vigia['emolumento_vespera'], 2);
        }

        $preco = $this->preco->precificar($owner, $vendedores, $imovel['uf'], $prefeitura, $emolumento, $modo, $vigia['rodadas'] ?? 1);
        if ($creditoCompleto) {
            $rateios = array_map(function (array $v) use ($owner, $imovel, $isento) {
                $mapa = $this->composicao->pessoa('compra', $v['tipo_pessoa'], $imovel['uf'], $v['uf'] ?? null);

                return CreditoRelatorio::cotar($owner, $v['tipo_pessoa'], array_merge(...array_values($mapa)), $isento);
            }, $vendedores);
            $preco = CreditoRelatorio::acrescentarPreco($preco, $rateios);
        }

        return [
            'modo' => $modo,
            'onus' => $onus,
            'vendedores' => $vendedores,
            'imovel' => $imovel,
            'sql' => $sql,
            'iptu' => $iptu,
            'cib' => $cib,
            'acervo' => $acervo,
            'prefeitura' => $prefeitura,
            'cobertura_prometida' => app(CoberturaRelatorio::class)->planejar('imovel', $vendedores[0]['tipo_pessoa'], [$imovel['uf']], $imovel['uf'], $vendedores[0]['documento'], ['vendedores' => $vendedores, 'imovel' => $imovel, 'modo' => $modo]),
            'preco' => $preco,
        ] + $terra + ($vigia === null ? [] : array_diff_key($vigia, ['rodadas' => true]));
    }

    /**
     * Abre o pedido, cobra uma vez e despacha.
     *
     * @throws \RuntimeException('saldo_insuficiente'|mensagem pronta)
     */
    /**
     * `$isento`: conta parceira isenta (`api.relatorios.isentas`), abre sem saldo e sem débito.
     * `$referencia`: o pedido do parceiro. Todos os clientes dele usam a MESMA conta, então a guarda
     * de pedido aberto passa a ser a referência, não o imóvel: senão um cliente receberia o relatório
     * que outro abriu.
     */
    public function abrir(User $owner, User $ator, array $dados, bool $isento = false, ?string $referencia = null, bool $segurar = false): RelatorioPedido
    {
        abort_unless(self::liberadoPara($ator), 403);
        $orc = $this->orcar($owner, $dados, $ator, $referencia !== null ? (int) $owner->ownedAccount()->value('id') : null, $isento);
        if (isset($orc['preco']['credito_completo'], $dados['preco_confirmado'])
            && abs($orc['preco']['total'] - (float) $dados['preco_confirmado']) >= 0.005) {
            throw new Conhecer\PrecoMudou((float) $orc['preco']['total'], $orc['preco']['credito_completo']);
        }
        $primeiro = $orc['vendedores'][0];

        // 🔴 Guarda de ESTADO: pedido aberto do mesmo vendedor e da mesma matrícula = o mesmo pedido.
        $aberto = $referencia !== null ? RelatorioPedidoService::daReferencia($owner, $referencia) : RelatorioPedido::where('user_id', $owner->id)->where('tipo', 'imovel')
            ->where('documento', $primeiro['documento'])->whereIn('status', RelatorioPedido::ABERTOS)
            ->get()->first(fn (RelatorioPedido $p) => data_get($p->composicao, 'opcoes.imovel') == $orc['imovel']
                && data_get($p->composicao, 'opcoes.modo', 'compra') === $orc['modo']
                && (! in_array($orc['modo'], ComposicaoImovel::MODOS_RURAIS, true) || array_intersect_key((array) data_get($p->composicao, 'opcoes'), array_flip(['car', 'nirf', 'ccir']))
                    == array_intersect_key($orc, array_flip(['car', 'nirf', 'ccir']))));
        if ($aberto !== null) {
            return $aberto;
        }

        if ($orc['acervo'] === null) {
            $chaveDocumento = $orc['modo'] === 'escritura' ? 'registradores_certidao' : 'registradores_matricula';
            if (! $isento && ExigeDeposito::bloqueada($chaveDocumento, (int) $owner->id)) {
                throw new \RuntimeException(ExigeDeposito::MOTIVO);
            }
            // Duplicata na nossa conta PJ (pode ser de OUTRO cliente) e caixa do ONR: antes do débito.
            $fonteDocumento = $orc['modo'] === 'escritura' ? $this->registry->get('registradores_certidao') : $this->fonteMatricula();
            $motivo = $fonteDocumento !== null && method_exists($fonteDocumento, 'motivoVendaBloqueada')
                ? $fonteDocumento->motivoVendaBloqueada($this->alvoImovel($orc['imovel']) + ['user_id' => $owner->id]) : null;
            if ($motivo !== null) {
                throw new \RuntimeException($motivo);
            }
        }

        $preco = $orc['preco'];
        if (! $isento && ! $this->saldo->hasEnough($owner, $preco['total'])) {
            throw new \RuntimeException('saldo_insuficiente');
        }

        $finalidade = (string) config(match ($orc['modo']) {
            'anunciar' => 'relatorios.imovel.finalidade_anunciar',
            'escritura' => 'relatorios.imovel.finalidade_escritura',
            'vigia' => 'relatorios.imovel.finalidade_vigia',
            'regular' => 'relatorios.imovel.finalidade_regular',
            default => 'relatorios.imovel.finalidade_padrao',
        });
        $pedido = DB::transaction(function () use ($owner, $ator, $orc, $primeiro, $preco, $finalidade, $isento, $referencia) {
            $pedido = RelatorioPedido::create([
                'user_id' => $owner->id,
                'account_id' => $owner->ownedAccount()->value('id'),
                'ator_user_id' => $ator->id,
                'tipo' => 'imovel',
                'documento' => $primeiro['documento'],
                'tipo_pessoa' => $primeiro['tipo_pessoa'],
                'nome_informado' => $primeiro['nome'] ?: null,
                'ufs' => [$orc['imovel']['uf']],
                'finalidade' => $finalidade,
                'status' => RelatorioPedido::STATUS_FILA,
                'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO,
                'preco_cobrado' => $preco['total'],
                'dados_identificacao' => array_filter(['nome' => $primeiro['nome'] ?: null, 'uf' => $primeiro['uf'] ?? $orc['imovel']['uf'],
                    'nascimento_iso' => $primeiro['nascimento']]),
                'composicao' => RelatorioPedidoService::marcasParceiro($isento, $referencia) + ['cobertura_prometida' => $orc['cobertura_prometida'], 'preco' => $preco, 'opcoes' => [
                    'modo' => $orc['modo'],
                    'onus' => $orc['onus'],
                    'imovel' => $orc['imovel'],
                    'sql' => $orc['sql'],
                    'prefeitura' => $orc['prefeitura'],
                    'iptu' => $orc['iptu'],
                    'cib' => $orc['cib'],
                    'vendedores' => $orc['vendedores'],
                    'acervo' => $orc['acervo'],
                ] + array_intersect_key($orc, array_flip(['escritura_em', 'aviso', 'matricula_vespera', 'emolumento_vespera', 'car', 'nirf', 'ccir'])) + [
                    // LGPD: finalidade declarada pelo aceite da tela.
                    'aceite_legitimo_interesse' => true,
                    'aceite_em' => now()->toIso8601String(),
                    'aceite_ator_id' => $ator->id,
                ]],
            ]);

            $debito = $isento ? null : $this->saldo->debitar($owner, $preco['total'], RelatorioPedidoService::TIPO_LANCAMENTO,
                self::rotulo($orc['modo']).' · matrícula '.$orc['imovel']['matricula'].' · '.$pedido->documentoFormatado()
                .($preco['emolumento'] > 0 ? ' · inclui emolumento R$ '.number_format($preco['emolumento'], 2, ',', '.') : ''),
                // 🔴 Crédito de campanha (o do plano da Ficha) nunca paga o cartório.
                parcelaSemCortesia: (float) $preco['emolumento']);
            if ($debito === false) {
                throw new \RuntimeException('saldo_insuficiente');
            }
            if ($debito !== null) {
                $this->saldo->vincularOrigem($debito, $pedido);
            }

            $alvo = $this->alvos->resolver($owner, $primeiro['documento'], $primeiro['tipo_pessoa'], $primeiro['nome'] ?: null, $finalidade);
            $pedido->update([
                'saldo_transacao_id' => $debito instanceof \App\Models\SaldoTransacao ? $debito->id : null,
                'alvo_tipo' => $alvo['tipo'],
                'alvo_id' => $alvo['id'],
            ]);

            return $pedido;
        });

        if ($segurar) {
            return $pedido;
        }

        GerarRelatorioJob::despachar($pedido);

        return $pedido;
    }

    /**
     * "Usar matrícula que já comprei": resultados de matrícula/certidão da conta com PDF arquivado.
     *
     * @return list<array{resultado_id: int, rotulo: string, uf: string}>
     */
    public static function acervo(User $owner, int $limite = 30): array
    {
        $saida = [];
        $resultados = ConsultaResultado::query()
            ->whereHas('lote', fn ($q) => $q->where('user_id', $owner->id))
            ->where(fn ($q) => $q->whereRaw("(resultado_dados->'registradores_matricula'->>'comprovante_arquivo') is not null")
                ->orWhereRaw("(resultado_dados->'registradores_certidao'->>'comprovante_arquivo') is not null"))
            ->latest('id')->limit($limite)->get(['id', 'resultado_dados', 'consulta_lote_id']);

        foreach ($resultados as $r) {
            $doc = LeituraMatriculaService::documentoDoResultado($r);
            if ($doc === null) {
                continue;
            }
            $b = (array) data_get($r->resultado_dados, $doc['fonte'], []);
            $saida[] = [
                'resultado_id' => (int) $r->id,
                'rotulo' => 'Matrícula '.($b['matricula'] ?? '?').' · '.($b['cartorio'] ?? '?').'º RI · '.($b['municipio'] ?? '').'/'.($b['uf'] ?? '')
                    .($doc['fonte'] === 'registradores_certidao' ? ' · certidão' : ''),
                'uf' => strtoupper((string) ($b['uf'] ?? '')),
            ];
        }

        return $saida;
    }

    /** Emolumento cotado da visualização (repasse), ou null quando o cartório não cota. */
    /**
     * Certidão de IPTU do imóvel no R2 (28/11/2026): `['prefeitura' => chave do mapa, 'inscricao' =>
     * como no carnê]`, ou `null` sem cidade. Em São Paulo capital o SQL que o formulário já pede é a
     * inscrição, e entra sozinho quando SP estiver aberta no mapa. Sem acréscimo no preço.
     *
     * @return array{prefeitura: string, inscricao: string}|null
     *
     * @throws \RuntimeException inscrição fora do formato da cidade escolhida (antes de cobrar)
     */
    public function iptu(array $dados, string $ufImovel, ?string $sql): ?array
    {
        $chave = strtolower(trim((string) ($dados['iptu_prefeitura'] ?? '')));
        $abertas = array_column(CndImovelMunicipalFonte::opcoesPrefeitura(), 'valor');

        if ($chave === '') {
            return strtoupper($ufImovel) === 'SP' && strlen((string) $sql) === 11 && in_array('sp:sao-paulo', $abertas, true)
                ? ['prefeitura' => 'sp:sao-paulo', 'inscricao' => (string) $sql]
                : null;
        }

        $inscricao = trim(preg_replace('/\s+/', ' ', (string) ($dados['iptu_inscricao'] ?? '')) ?? '');
        $fonte = new CndImovelMunicipalFonte;
        $alvo = ['imovel_prefeitura' => $chave, 'inscricao_imobiliaria' => $inscricao];

        if (! $fonte->aplicavelPara($alvo)) {
            throw new \RuntimeException($fonte->motivoIndisponivel($alvo));
        }

        return ['prefeitura' => $chave, 'inscricao' => $inscricao];
    }

    /**
     * O CIB do pedido (22/12/2026): o código digitado, ou a inscrição (a do CIB ou, sem ela, a do IPTU) na
     * cidade da matrícula. O vigia não leva CIB, como não leva IPTU.
     *
     * @return array{cib: string}|array{municipio: string, uf: string, inscricao: string}|null
     */
    public function cib(array $dados, array $imovel, ?array $iptu, string $modo): ?array
    {
        if ($modo === 'vigia') {
            return null;
        }
        $digitado = trim((string) ($dados['cib'] ?? ''));
        if ($digitado !== '') {
            $codigo = CibImovelFonte::cibDe(['cib' => $digitado]);
            if ($codigo === null) {
                throw new \RuntimeException('CIB inválido: o código tem 8 caracteres, como 7Q2KM8F-3.');
            }

            return ['cib' => $codigo];
        }
        $inscricao = trim(preg_replace('/\s+/', ' ', (string) ($dados['cib_inscricao'] ?? '')) ?? '') ?: trim((string) ($iptu['inscricao'] ?? ''));
        if ($inscricao === '' || trim((string) ($imovel['municipio'] ?? '')) === '') {
            return null;
        }

        return ['municipio' => trim((string) $imovel['municipio']), 'uf' => strtoupper((string) ($imovel['uf'] ?? '')), 'inscricao' => $inscricao];
    }

    public function emolumento(array $imovel): ?float
    {
        $fonte = $this->fonteMatricula();
        if ($fonte === null) {
            return null;
        }
        $valor = $fonte->contextoPedido($this->alvoImovel($imovel))['preco']['emolumento'] ?? null;

        return $valor === null ? null : round((float) $valor, 2);
    }

    private function dadosRurais(array $dados, string $modo): array
    {
        $car = SicarWfsProvider::normalizarCar((string) ($dados['car'] ?? ''));
        if ($car === null || strlen($car) !== 43) {
            throw new \RuntimeException('Informe um CAR válido no formato UF-IBGE7-HASH32.');
        }
        $nirf = $modo === 'terra' ? ($dados['nirf'] ?? null) : null;
        if ($nirf !== null && (! is_string($nirf) || preg_match('/^[0-9]{8}$/D', $nirf) !== 1)) {
            throw new \RuntimeException('Informe o NIRF com 8 dígitos.');
        }

        $ccir = $dados['ccir'] ?? null;
        if ($ccir !== null) {
            $terra = $modo === 'terra';
            $codigo = trim((string) ($ccir[$terra ? 'codigo_imovel' : 'codigo'] ?? ''));
            if (! $terra && (! preg_match('/^[0-9.\\s-]+$/D', $codigo) || strlen($codigo = preg_replace('/\\D/', '', $codigo)) !== 13)) {
                throw new \RuntimeException('Informe o código do imóvel no Incra com 13 dígitos.');
            }
            $ccir = [
                'codigo_imovel' => $codigo,
                'uf_sede' => strtoupper(trim((string) ($ccir[$terra ? 'uf_sede' : 'uf'] ?? ''))),
                'municipio_sede' => trim((string) ($ccir[$terra ? 'municipio_sede' : 'municipio'] ?? '')),
            ];
            if ($ccir['codigo_imovel'] === '' || $ccir['municipio_sede'] === '' || ! in_array($ccir['uf_sede'], ComposicaoEssencial::UFS, true)) {
                throw new \RuntimeException('Para consultar o CCIR, informe o código do imóvel, a UF e o município da sede.');
            }
        }

        return compact('car', 'nirf', 'ccir');
    }

    /** O nome do pedido no extrato. */
    public static function rotulo(string $modo): string
    {
        return match ($modo) {
            'anunciar' => 'Relatório Pronto para anunciar',
            'escritura' => 'Kit da escritura',
            'vigia' => 'Vigia até a escritura',
            'regular' => 'Relatório Meu imóvel está regular?',
            'terra' => 'Relatório Posso comprar esta terra?',
            'arrendar' => 'Posso arrendar?',
            'garantia' => 'A garantia rural está limpa?',
            default => 'Relatório Compra de imóvel',
        };
    }

    /**
     * Vigia: estado aceso, data da escritura na janela e o celular do aviso (opcional; inválido vira nulo).
     *
     * @return array{escritura_em: string, aviso: array{telefone: ?string}, matricula_vespera: bool, rodadas: int}
     */
    private function dadosVigia(array $dados, string $uf): array
    {
        $limites = AgendaVigia::limites();
        $data = (string) ($dados['escritura_em'] ?? '');
        $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) ? CarbonImmutable::createFromFormat('!Y-m-d', $data, 'America/Sao_Paulo') : null;
        if ($dia === null || $dia->format('Y-m-d') !== $data || $dia->lt($limites['min']) || $dia->gt($limites['max'])) {
            throw new \RuntimeException('A data da escritura precisa estar entre '.$limites['min']->format('d/m/Y').' e '.$limites['max']->format('d/m/Y').'.');
        }
        if (! $this->composicao->vigiaAcesa($uf)) {
            throw new \RuntimeException(self::VIGIA_FORA);
        }
        $telefone = preg_replace('/\D/', '', (string) data_get($dados, 'aviso.telefone', ''));
        $inicio = CarbonImmutable::now();

        return [
            'escritura_em' => $data,
            'aviso' => ['telefone' => in_array(strlen($telefone), [10, 11], true) ? $telefone : null],
            'matricula_vespera' => AgendaVigia::matriculaNaVespera($inicio, $dia),
            'rodadas' => AgendaVigia::rodadasPrevistas($inicio, $dia),
        ];
    }

    /**
     * Kit da escritura: emolumento cotado do inteiro teor e, se o catálogo libera o ônus, do ônus.
     * Ônus sem cotação fica fora do pedido (`onus = null`): rodar sem cotar pagaria cartório sem cobrar.
     *
     * @return array{inteiro_teor: float, onus: ?float}|null null sem cotação do inteiro teor
     */
    public function emolumentoEscritura(array $imovel): ?array
    {
        $alvo = $this->alvoImovel($imovel);
        $inteiro = $this->emolumentoDe('registradores_certidao', $alvo);
        if ($inteiro === null) {
            return null;
        }
        $onus = in_array('registradores_certidao_onus', $this->composicao->imovelEscritura(), true)
            ? $this->emolumentoDe('registradores_certidao_onus', $alvo) : null;

        return ['inteiro_teor' => $inteiro, 'onus' => $onus];
    }

    private function emolumentoDe(string $chave, array $alvo): ?float
    {
        $fonte = $this->registry->get($chave);
        if ($fonte === null || ! method_exists($fonte, 'contextoPedido')) {
            return null;
        }
        try {
            $valor = $fonte->contextoPedido($alvo)['preco']['emolumento'] ?? null;
        } catch (\Throwable $e) {
            report($e);
            $valor = null;
        }

        return $valor === null || (float) $valor <= 0 ? null : round((float) $valor, 2);
    }

    /** @return array<string,string> os 4 campos que a `registradores_matricula` lê do alvo */
    public function alvoImovel(array $imovel): array
    {
        return [
            'imovel_matricula' => (string) ($imovel['matricula'] ?? ''),
            'imovel_cartorio' => (string) ($imovel['cartorio'] ?? ''),
            'imovel_municipio' => (string) ($imovel['municipio'] ?? ''),
            'imovel_uf' => strtoupper((string) ($imovel['uf'] ?? '')),
        ];
    }

    /**
     * Array de alvo de UMA pessoa do pedido (vendedor extra ou dono anterior), no formato do
     * `AlvoRelatorio::montar()` — que só conhece o alvo principal.
     *
     * @param  array{documento: string, tipo_pessoa: string, nome?: ?string, nascimento?: ?string}  $pessoa
     */
    public function alvoPessoa(RelatorioPedido $pedido, array $pessoa, string $uf, array $extra = []): array
    {
        $owner = User::findOrFail($pedido->user_id);
        $ref = $this->alvos->resolver($owner, $pessoa['documento'], $pessoa['tipo_pessoa'], ($pessoa['nome'] ?? '') ?: null, (string) $pedido->finalidade);
        $pf = $pessoa['tipo_pessoa'] === 'PF';
        $nome = (string) ($pessoa['nome'] ?? '');

        return array_merge([
            'tipo' => $ref['tipo'],
            'id' => $ref['id'],
            'tipo_pessoa' => $pessoa['tipo_pessoa'],
            'documento' => $pessoa['documento'],
            'cpf' => $pf ? $pessoa['documento'] : null,
            'cnpj' => $pf ? null : $pessoa['documento'],
            'uf' => strtoupper($uf),
            'municipio' => null,
            EscopoConsulta::CHAVE_ESCOLHIDOS => EscopoConsulta::escolhidos(['uf' => strtoupper($uf)]),
            'razao_social' => $pf ? null : ($nome !== '' ? $nome : null),
            'nome' => $nome,
            'birthdate' => (string) ($pessoa['nascimento'] ?? ''),
            'nome_mae' => '',
            'data_inicio_atividade' => '',
        ], $extra);
    }

    /**
     * Os dados a mais do vendedor do kit, para o alvo das certidões DELE. Fica fora do `alvoPessoa` porque o
     * lote do inteiro teor, do IPTU e do CIB também usa o vendedor e guardaria RG e filiação sem precisar.
     *
     * @param  array<string, mixed>  $vendedor
     * @return array<string, string>
     */
    public static function alvoDadosKit(array $vendedor, string $ufImovel): array
    {
        $dados = array_filter(array_intersect_key($vendedor, ComposicaoImovel::DADOS_EXTRAS_KIT), 'filled');
        if (in_array('SC', [$ufImovel, $vendedor['uf'] ?? null], true)
            && TjscCivelEprocFonte::liberada()) {
            $dados['finalidade'] = (string) config('relatorios.imovel.finalidade_escritura');
            $dados['uf_endereco'] = (string) ($vendedor['uf'] ?? '');
            $dados['municipio_sede'] = (string) ($vendedor['municipio'] ?? '');
            $dados['outros_dados_endereco'] = (string) ($vendedor['outros_dados_endereco'] ?? '');
        }
        // A cidade é a de onde a pessoa mora, não um recorte da consulta: vai como endereço, com a UF de lá.
        if (isset($dados['municipio'])) {
            $dados['endereco_domicilio'] = $dados['municipio'].'/'.strtoupper((string) (($vendedor['uf'] ?? null) ?: $ufImovel));
            unset($dados['municipio']);
        }

        return $dados;
    }

    /**
     * Dados a mais do vendedor CPF do kit, na grafia que os tribunais aceitam. Valor que não serve fica de
     * fora: a conferência por UF diz o que falta antes de cobrar. O RG vai só com números, como no resto do site.
     *
     * @param  array<string, mixed>  $v
     * @return array<string, string>
     */
    private static function dadosExtrasKit(array $v): array
    {
        $texto = fn (string $campo) => trim(preg_replace('/\s+/u', ' ', (string) ($v[$campo] ?? '')) ?? '');
        $genero = strtoupper($texto('genero'));
        $ufRg = strtoupper($texto('uf_rg'));
        $ufNascimento = Uf::normalizar($texto('uf_nascimento'));
        $rg = preg_replace('/\D/', '', $texto('rg'));

        return array_filter([
            'nome_mae' => mb_substr($texto('nome_mae'), 0, 200),
            'nome_pai' => mb_substr($texto('nome_pai'), 0, 200),
            'genero' => in_array($genero, ['M', 'F'], true) ? $genero : '',
            // Zeros ou o próprio CPF não são RG: o TJSP descarta o pedido que traz o CPF nesse campo.
            'rg' => ltrim($rg, '0') !== '' && $rg !== Documento::normalizar((string) ($v['documento'] ?? '')) ? mb_substr($rg, 0, 20) : '',
            'cin_expedicao' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto('cin_expedicao')) ? $texto('cin_expedicao') : '',
            'orgao_expedidor' => mb_strtoupper(mb_substr($texto('orgao_expedidor'), 0, 20)),
            'uf_rg' => in_array($ufRg, ComposicaoEssencial::UFS, true) ? $ufRg : '',
            'uf_nascimento' => Uf::valida($ufNascimento) ? $ufNascimento : '',
            // Só a que a tabela do TJAL conhece: fora dela a certidão não sai, e o cliente saberia depois de pagar.
            'nacionalidade' => isset((NacionalidadesTjal::CODIGOS + ['brasileiro' => '1'])[mb_strtolower(Str::ascii($texto('nacionalidade')))])
                ? $texto('nacionalidade') : '',
            'estado_civil' => in_array($texto('estado_civil'), ComposicaoImovel::ESTADOS_CIVIS_KIT, true) ? $texto('estado_civil') : '',
            'municipio' => mb_substr($texto('municipio'), 0, 100),
        ], fn (string $x) => $x !== '');
    }

    /** Devolve parte do valor, uma vez por motivo, sem atrapalhar o estorno total posterior. */
    public function estornarParcial(RelatorioPedido $pedido, string $motivo, float $valor, string $descricao): void
    {
        DB::transaction(function () use ($pedido, $motivo, $valor, $descricao) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->first();
            $comp = (array) ($linha?->composicao ?? []);
            if ($linha === null || $linha->estornado_em !== null || isset($comp['estornos_ufs'][$motivo]) || $valor <= 0) {
                return;
            }
            RelatorioPedidoService::devolver($linha, $valor, 'Estorno de R$ '.number_format($valor, 2, ',', '.').', relatório #'.$linha->id.': '.$descricao);
            // `estornos_ufs` é o que o `estornarTotal()` desconta: o total nunca devolve duas vezes.
            $comp['estornos_ufs'][$motivo] = $valor;
            $linha->update(['composicao' => $comp]);
            $pedido->composicao = $comp;
        });
    }

    private function fonteMatricula(): ?\App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte
    {
        $fonte = $this->registry->get('registradores_matricula');

        return $fonte instanceof \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte ? $fonte : null;
    }
}
