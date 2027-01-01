<?php

namespace App\Services\Api;

use App\Models\Account;
use App\Models\CartorioDocumentoPedido;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Services\Admin\ComercialParametroService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido;
use App\Services\Consultas\Cartorio\EProtocolo;
use App\Services\Consultas\Cartorio\MonitorRegistral;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial;
use App\Services\Consultas\Cartorio\PesquisaQualificada;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\LoteRelatorio;
use App\Support\Api\ChavesDaFonte;
use App\Support\Consultas\PrecoOnr;
use App\Support\Documento;
use App\Support\EscopoConsulta;
use App\Support\Onr\CertidoesRiTipo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Documentos do ONR vendidos avulsos por parceiro isento (Ficha do Imóvel): pesquisa prévia, matrícula e
 * inteiro teor. Contrato em docs/plataforma/api/relatorios.md ("Documentos").
 *
 * 🔴 O preço é o do GRATUITO da OficialData (Felipe, 03/12/2026), calculado como se fosse ele
 * (`user_id` 0), nunca pelo plano da conta parceira: se ela ganhar plano ou acordo, o preço que o
 * parceiro cobra do cliente dele não muda sozinho. O cartório vem separado, porque o desconto do plano
 * do parceiro só vale sobre a taxa e o crédito do plano dele não paga cartório.
 */
class DocumentosApi
{
    /** Documento da rota => chave da fonte. */
    public const DOCS = ['pesquisa-previa' => 'pesquisa_previa_bens', 'matricula' => 'registradores_matricula', 'inteiro-teor' => 'registradores_certidao',
        'certidao-iptu' => self::IPTU, 'cib' => self::CIB, 'mapa-propriedade' => self::MAPA, 'ccir' => self::CCIR, 'quanto-vale' => self::VALOR];

    /** Certidão de débitos do imóvel na prefeitura: sem cartório, preço fechado e falha sempre devolvida. */
    public const IPTU = 'cnd_imovel_municipal';

    /** Cadastro Imobiliário Brasileiro (CIB) na Receita: sem cartório, preço fechado e falha sempre devolvida, como o IPTU. */
    public const CIB = 'cib_imovel';

    /** Mapa da propriedade rural pelo CAR (24/12/2026): bases públicas, sem cartório, como o CIB. */
    public const MAPA = 'mapa_propriedade';

    /** CCIR do Incra (25/12/2026): pelo código do imóvel no SNCR, sede e titular; robô próprio, sem cartório. */
    public const CCIR = 'sncr_ccir';

    /** Quanto vale (01/01/2027): vendas do ITBI no mesmo prédio, base própria. Só por esta API, fora do catálogo da tela. */
    public const VALOR = 'valor_imovel_vendas';

    /** Documentos sem cartório: preço fechado, emolumento zero e falha devolvida inteira, sem conferência. */
    private const SEM_CARTORIO = [self::IPTU, self::CIB, self::MAPA, self::CCIR, self::VALOR];

    /** Pesquisa prévia no Brasil inteiro (09/12/2026): um protocolo que junta um lote de prévia por estado. */
    public const NACIONAL = 'pesquisa-nacional';

    /** Cotação do monitor sem resposta além disto é dada como falha (o job morreu). */
    private const MONITOR_SEM_RESPOSTA_MIN = 10;

    /** Estado que não abriu lote até aqui é dado como não pesquisado (o cartório não foi chamado). */
    private const NACIONAL_SEM_LOTE_MINUTOS = 10;

    private const SEM_COTACAO = 'Não conseguimos cotar o cartório agora. Tente de novo em instantes.';

    /** Finalidade LGPD do cadastro de quem pede matrícula ou inteiro teor: é o titular pedindo para si. */
    private const FINALIDADE_SOLICITANTE = 'Solicitante do documento do imóvel';

    private const FINALIDADE_IPTU = 'Proprietário do imóvel da certidão de IPTU';

    private const FINALIDADE_CCIR = 'Titular declarante do imóvel rural do CCIR';

    public function __construct(
        private FonteRegistry $fontes,
        private CatalogoFontesAvulsas $catalogo,
        private ComercialParametroService $comercial,
        private RelatoriosApi $relatorios,
        private TetoCartorioParceiro $teto,
        private AlvoRelatorio $alvos,
        private LoteRelatorio $lotes,
        private CertidaoRiTipoPedido $tipos,
        private OrcamentoCadeiaDominial $cadeia,
        private PesquisaQualificada $qualificada,
        private MonitorRegistral $monitor,
        private EProtocolo $eprotocolo,
        private DocumentosPessoaApi $pessoa,
    ) {}

    /**
     * e-Protocolo (09/12/2026): o título já subiu em `/v1/anexos`; abre a cotação da prenotação no robô, R$ 0. O parceiro
     * lê o preço por `cotacao()` e confirma por `pedirEProtocolo()`.
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function cotarEProtocolo(Account $conta, array $dados): CertidaoPedido
    {
        return $this->semValidacao(fn () => $this->eprotocolo->pedirCotacaoParceiro($conta, $dados, (array) ($dados['solicitante'] ?? [])));
    }

    /**
     * Confirma o e-Protocolo do cliente do parceiro, com as regras de `pedirCertidao()`.
     *
     * @return array{lote: ?ConsultaLote, status: string}
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function pedirEProtocolo(Account $conta, array $dados, string $referencia, float $emolumentoMax, ?int $cotacao = null): array
    {
        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, function () use ($conta, $dados, $referencia, $emolumentoMax, $cotacao) {
            if (($lote = $this->daReferencia($conta, $referencia)) !== null) {
                return ['lote' => $lote, 'status' => 'processando'];
            }
            $solicitante = (array) ($dados['solicitante'] ?? []);
            $tipos = [EProtocolo::TIPO];
            $p = $this->daConta($conta, $tipos)->where('correlacao->parceiro->referencia', $referencia)->latest('id')->first();
            if ($p === null && $cotacao !== null) {
                $mostrada = $this->daConta($conta, $tipos)->whereKey($cotacao)->where('estado', EProtocolo::COTADA)->first();
                if ($mostrada !== null && ! isset($mostrada->correlacao['confirmado_em']) && ($mostrada->correlacao['parceiro']['referencia'] ?? null) === null
                    && ! $this->eprotocolo->vencida($mostrada) && $this->eprotocolo->mesmosDados($mostrada, $conta->owner, $dados)) {
                    $c = (array) $mostrada->correlacao;
                    $c['parceiro']['referencia'] = $referencia;
                    $mostrada->update(['correlacao' => $c]);
                    $p = $mostrada;
                }
            }
            if ($p !== null) {
                $semResposta = $p->estado === EProtocolo::COTANDO && $p->created_at->lt(now()->subMinutes(self::MONITOR_SEM_RESPOSTA_MIN));
                if ($p->estado === EProtocolo::COTANDO && ! $semResposta) {
                    return ['lote' => null, 'status' => 'cotando'];
                }
                if ($p->estado === EProtocolo::COTADA && ! $this->eprotocolo->vencida($p)) {
                    $p = $this->semValidacao(fn () => $this->eprotocolo->confirmarParceiro($p, $conta, (string) $p->correlacao['versao'], $referencia, $emolumentoMax, $solicitante));

                    return ['lote' => ConsultaLote::find($p->consulta_lote_id), 'status' => 'processando'];
                }
                if ($p->estado === CertidaoPedido::FALHOU) {
                    throw new RuntimeException((string) ($p->erro ?: 'Não foi possível cotar a prenotação. Nada foi cobrado.'));
                }
                $p->update($semResposta
                    ? ['estado' => CertidaoPedido::FALHOU, 'erro' => 'A cotação não respondeu. Nada foi cobrado.', 'concluido_em' => now()]
                    : ['estado' => EProtocolo::CANCELADA, 'concluido_em' => now()]);
            }
            $this->semValidacao(fn () => $this->eprotocolo->pedirCotacaoParceiro($conta, $dados, $solicitante, $referencia));

            return ['lote' => null, 'status' => 'cotando'];
        });
    }

    /**
     * Monitor registral (09/12/2026): abre a cotação no robô, R$ 0, como as certidões. O parceiro lê o preço por
     * `cotacao()` e confirma por `pedirMonitor()`; quem pede (`solicitante`) pode vir só no pedido.
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function cotarMonitor(Account $conta, array $dados): CertidaoPedido
    {
        return $this->semValidacao(fn () => $this->monitor->pedirCotacaoParceiro($conta, $dados, (array) ($dados['solicitante'] ?? [])));
    }

    /**
     * Confirma o monitor do cliente do parceiro, com as regras de `pedirCertidao()`.
     *
     * @return array{lote: ?ConsultaLote, status: string}
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function pedirMonitor(Account $conta, array $dados, string $referencia, float $emolumentoMax, ?int $cotacao = null): array
    {
        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, function () use ($conta, $dados, $referencia, $emolumentoMax, $cotacao) {
            if (($lote = $this->daReferencia($conta, $referencia)) !== null) {
                return ['lote' => $lote, 'status' => 'processando'];
            }
            $solicitante = (array) ($dados['solicitante'] ?? []);
            $tipos = [MonitorRegistral::TIPO];
            $p = $this->daConta($conta, $tipos)->where('correlacao->parceiro->referencia', $referencia)->latest('id')->first();
            if ($p === null && $cotacao !== null) {
                $mostrada = $this->daConta($conta, $tipos)->whereKey($cotacao)->where('estado', MonitorRegistral::COTADA)->first();
                if ($mostrada !== null && ! isset($mostrada->correlacao['confirmado_em']) && ($mostrada->correlacao['parceiro']['referencia'] ?? null) === null
                    && ! $this->monitor->vencida($mostrada) && $this->monitor->mesmosDados($mostrada, $conta->owner, $dados)) {
                    $c = (array) $mostrada->correlacao;
                    $c['parceiro']['referencia'] = $referencia;
                    $mostrada->update(['correlacao' => $c]);
                    $p = $mostrada;
                }
            }
            if ($p !== null) {
                $semResposta = $p->estado === MonitorRegistral::COTANDO && $p->created_at->lt(now()->subMinutes(self::MONITOR_SEM_RESPOSTA_MIN));
                if ($p->estado === MonitorRegistral::COTANDO && ! $semResposta) {
                    return ['lote' => null, 'status' => 'cotando'];
                }
                if ($p->estado === MonitorRegistral::COTADA && ! $this->monitor->vencida($p)) {
                    $p = $this->semValidacao(fn () => $this->monitor->confirmarParceiro($p, $conta, (string) $p->correlacao['versao'], $referencia, $emolumentoMax, $solicitante));

                    return ['lote' => ConsultaLote::find($p->consulta_lote_id), 'status' => 'processando'];
                }
                if ($p->estado === CertidaoPedido::FALHOU) {
                    throw new RuntimeException((string) ($p->erro ?: 'Não foi possível cotar o monitor. Nada foi cobrado.'));
                }
                // Vencida ou sem resposta: encerra esta e cota de novo, com a mesma referência.
                $p->update($semResposta
                    ? ['estado' => CertidaoPedido::FALHOU, 'erro' => 'A cotação não respondeu. Nada foi cobrado.', 'concluido_em' => now()]
                    : ['estado' => MonitorRegistral::CANCELADA, 'concluido_em' => now()]);
            }
            $this->semValidacao(fn () => $this->monitor->pedirCotacaoParceiro($conta, $dados, $solicitante, $referencia));

            return ['lote' => null, 'status' => 'cotando'];
        });
    }

    /**
     * Pesquisa qualificada (F4): abre a cotação no robô, R$ 0. O preço dos cartórios sai em segundos e vale 60
     * minutos; o parceiro pergunta por `cotacao()` até ele chegar.
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function cotarQualificada(Account $conta, array $dados): CertidaoPedido
    {
        return $this->semValidacao(fn () => $this->qualificada->pedirCotacaoParceiro($conta, $dados));
    }

    /**
     * Confirma a pesquisa qualificada do cliente do parceiro, com as regras de `pedirCertidao()`: a referência acha
     * o pedido; sem ela, adota a `cotacao` mostrada se ainda vale e tem os mesmos dados; senão cota de novo.
     *
     * @return array{lote: ?ConsultaLote, status: string}
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function pedirQualificada(Account $conta, array $dados, string $referencia, float $emolumentoMax, ?int $cotacao = null): array
    {
        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, function () use ($conta, $dados, $referencia, $emolumentoMax, $cotacao) {
            if (($lote = $this->daReferencia($conta, $referencia)) !== null) {
                return ['lote' => $lote, 'status' => 'processando'];
            }
            $tipos = [PesquisaQualificada::TIPO];
            $p = $this->daConta($conta, $tipos)->where('correlacao->parceiro->referencia', $referencia)->latest('id')->first();
            if ($p === null && $cotacao !== null) {
                $mostrada = $this->daConta($conta, $tipos)->whereKey($cotacao)->where('estado', PesquisaQualificada::COTADA)->first();
                if ($mostrada !== null && ! isset($mostrada->correlacao['confirmado_em']) && ($mostrada->correlacao['parceiro']['referencia'] ?? null) === null
                    && ! $this->qualificada->vencida($mostrada) && $this->qualificada->mesmosDados($mostrada, $conta->owner, $dados)) {
                    $c = (array) $mostrada->correlacao;
                    $c['parceiro']['referencia'] = $referencia;
                    $mostrada->update(['correlacao' => $c]);
                    $p = $mostrada;
                }
            }
            if ($p !== null) {
                $semResposta = $p->estado === PesquisaQualificada::COTANDO
                    && $p->created_at->lt(now()->subMinutes(PesquisaQualificada::COTACAO_SEM_RESPOSTA_MIN));
                if ($p->estado === PesquisaQualificada::COTANDO && ! $semResposta) {
                    return ['lote' => null, 'status' => 'cotando'];
                }
                if ($p->estado === PesquisaQualificada::COTADA && ! $this->qualificada->vencida($p)) {
                    $p = $this->semValidacao(fn () => $this->qualificada->confirmarParceiro($p, $conta, (string) $p->correlacao['versao'], $referencia, $emolumentoMax));

                    return ['lote' => ConsultaLote::find($p->consulta_lote_id), 'status' => 'processando'];
                }
                if ($p->estado === CertidaoPedido::FALHOU) {
                    throw new RuntimeException((string) ($p->erro ?: 'Não foi possível cotar os cartórios. Nada foi cobrado.'));
                }
                // Vencida ou sem resposta: encerra esta e cota de novo, com a mesma referência.
                $p->update($semResposta
                    ? ['estado' => CertidaoPedido::FALHOU, 'erro' => 'A cotação não respondeu. Nada foi cobrado.', 'concluido_em' => now()]
                    : ['estado' => PesquisaQualificada::CANCELADA, 'concluido_em' => now()]);
            }
            $this->semValidacao(fn () => $this->qualificada->pedirCotacaoParceiro($conta, $dados, $referencia));

            return ['lote' => null, 'status' => 'cotando'];
        });
    }

    /**
     * Cadeia dominial (F3): pede o orçamento ao cartório, R$ 0. O cartório informa o valor em até 3 dias úteis; o
     * parceiro lê pelo acompanhamento (`orcado`) e aprova por `aprovar()` depois que o cliente dele pagou.
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function pedirCadeia(Account $conta, array $dados, string $referencia): ConsultaLote
    {
        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, function () use ($conta, $dados, $referencia) {
            if (($lote = $this->daReferencia($conta, $referencia)) !== null) {
                return $lote;
            }
            $imovel = (array) ($dados['imovel'] ?? []);
            $alvo = array_filter(['imovel_uf' => strtoupper((string) ($imovel['uf'] ?? '')), 'imovel_municipio' => (string) ($imovel['municipio'] ?? ''),
                'imovel_cartorio' => (string) ($imovel['cartorio'] ?? ''), 'imovel_matricula' => (string) ($imovel['matricula'] ?? ''),
                'imovel_finalidade' => $dados['finalidade'] ?? null], fn ($v) => $v !== null);
            $p = $this->semValidacao(fn () => $this->cadeia->solicitarParceiro($conta, $alvo, (array) ($dados['solicitante'] ?? []), $referencia));

            return ConsultaLote::findOrFail($p->consulta_lote_id);
        });
    }

    /**
     * Aprova o orçamento da cadeia: sem débito, com o teto do dia e o `emolumento_max` que o cliente pagou.
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function aprovar(Account $conta, ConsultaLote $lote, string $versao, float $emolumentoMax): ConsultaLote
    {
        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, function () use ($conta, $lote, $versao, $emolumentoMax) {
            $p = CertidaoPedido::where('consulta_lote_id', $lote->id)->where('tipo', \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::CHAVE)->first()
                ?? throw new RuntimeException('Este pedido não tem orçamento para aprovar.');
            $this->semValidacao(fn () => $this->cadeia->aprovarParceiro($p, $conta, $versao, $emolumentoMax));

            return $lote->fresh();
        });
    }

    /**
     * Certidão por tipo (F2): abre a cotação no robô, R$ 0. O preço sai em segundos e vale 60 minutos; o
     * parceiro pergunta por `cotacao()` até ele chegar.
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function cotarCertidao(Account $conta, string $chave, array $dados): CertidaoPedido
    {
        $this->exigirCertidao($chave);

        return $this->semValidacao(fn () => $this->tipos->pedirCotacaoParceiro($conta, ['produto' => $chave] + $dados, (array) ($dados['solicitante'] ?? [])));
    }

    /** @return array<string, mixed>|null `null` = cotação de outra conta ou inexistente */
    public function cotacao(Account $conta, int $id): ?array
    {
        $p = $this->daConta($conta)->whereKey($id)->first();

        return $p === null ? null : ['cotacao' => $p->id] + $this->estadoCotacao($conta, $p);
    }

    /**
     * Confirma a certidão do cliente do parceiro. A referência acha o pedido; sem ele, adota a `cotacao`
     * mostrada ao cliente se ainda vale e tem os mesmos dados; senão cota de novo. Cotação vencida ou sem
     * resposta é refeita (o cliente pagou até `emolumento_max`); a que falhou é recusa definitiva.
     *
     * @return array{lote: ?ConsultaLote, status: string}
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function pedirCertidao(Account $conta, string $chave, array $dados, string $referencia, float $emolumentoMax, ?int $cotacao = null): array
    {
        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, function () use ($conta, $chave, $dados, $referencia, $emolumentoMax, $cotacao) {
            if (($lote = $this->daReferencia($conta, $referencia)) !== null) {
                return ['lote' => $lote, 'status' => 'processando'];
            }
            $this->exigirCertidao($chave);
            $solicitante = (array) ($dados['solicitante'] ?? []);
            $p = $this->daConta($conta, CertidaoRiTipoPedido::tipos())->where('correlacao->parceiro->referencia', $referencia)->latest('id')->first();
            if ($p === null && $cotacao !== null) {
                $mostrada = $this->daConta($conta, CertidaoRiTipoPedido::tipos())->whereKey($cotacao)->where('estado', CertidaoRiTipoPedido::COTADA)->first();
                if ($mostrada !== null && ! isset($mostrada->correlacao['confirmado_em']) && ($mostrada->correlacao['parceiro']['referencia'] ?? null) === null
                    && ! $this->tipos->vencida($mostrada) && $this->tipos->mesmosDados($mostrada, $conta->owner, ['produto' => $chave] + $dados)) {
                    $c = (array) $mostrada->correlacao;
                    $c['parceiro']['referencia'] = $referencia;
                    $mostrada->update(['correlacao' => $c]);
                    $p = $mostrada;
                }
            }
            if ($p !== null) {
                $semResposta = $p->estado === CertidaoRiTipoPedido::COTANDO
                    && $p->created_at->lt(now()->subMinutes(CertidaoRiTipoPedido::COTACAO_SEM_RESPOSTA_MIN));
                if ($p->estado === CertidaoRiTipoPedido::COTANDO && ! $semResposta) {
                    return ['lote' => null, 'status' => 'cotando'];
                }
                if ($p->estado === CertidaoRiTipoPedido::COTADA && ! $this->tipos->vencida($p)) {
                    $p = $this->semValidacao(fn () => $this->tipos->confirmarParceiro($p, $conta, (string) $p->correlacao['versao'], $referencia, $emolumentoMax, $solicitante));

                    return ['lote' => ConsultaLote::find($p->consulta_lote_id), 'status' => 'processando'];
                }
                if ($p->estado === CertidaoPedido::FALHOU) {
                    throw new RuntimeException((string) ($p->erro ?: 'Não foi possível cotar esta certidão. Nada foi cobrado.'));
                }
                // Vencida ou sem resposta: encerra esta e cota de novo, com a mesma referência.
                $p->update($semResposta
                    ? ['estado' => CertidaoPedido::FALHOU, 'erro' => 'A cotação não respondeu. Nada foi cobrado.', 'concluido_em' => now()]
                    : ['estado' => CertidaoRiTipoPedido::CANCELADA, 'concluido_em' => now()]);
            }
            $this->semValidacao(fn () => $this->tipos->pedirCotacaoParceiro($conta, ['produto' => $chave] + $dados, $solicitante, $referencia));

            return ['lote' => null, 'status' => 'cotando'];
        });
    }

    /**
     * @param  array<string, mixed>  $saida
     * @return array<string, mixed>
     */
    private function situacaoCadeia(array $saida, CertidaoPedido $p, float $preco, array $gravado): array
    {
        $c = (array) $p->correlacao;
        $o = (array) ($c['orcamento'] ?? []);
        $aprovado = isset($c['aprovado_em']);
        $cancelado = $p->estado === OrcamentoCadeiaDominial::CANCELADO
            || ($p->estado === OrcamentoCadeiaDominial::AGUARDA && isset($o['vence_em']) && now()->gte(Carbon::parse($o['vence_em'])));

        return match (true) {
            $p->estado === OrcamentoCadeiaDominial::COTANDO => array_merge($saida, ['status' => 'aguardando_orcamento',
                'prazo' => 'O cartório informa o valor em até 3 dias úteis.']),
            $cancelado && ! $aprovado => array_merge($saida, ['status' => 'cancelado',
                'motivo' => $p->estado === OrcamentoCadeiaDominial::AGUARDA ? 'O orçamento venceu sem aprovação.' : 'O pedido foi encerrado no cartório sem cobrança.']),
            // Aprovado e encerrado sem pagar o cartório (o robô provou que não clicou): tudo volta.
            $cancelado => array_merge($saida, ['status' => 'falhou', 'devolvido' => $preco, 'motivo' => 'Não foi possível pagar o cartório. Nada foi cobrado dele.']),
            $p->estado === OrcamentoCadeiaDominial::AGUARDA => array_merge($saida, ['status' => 'orcado', 'prazo' => null, 'orcamento' => $this->orcamentoCadeia($o, $gravado)]),
            $p->estado === CertidaoPedido::FALHOU => array_merge($saida, ['status' => 'falhou', 'em_conferencia' => true,
                'motivo' => (string) ($p->erro ?: 'O cartório não entregou a certidão.')]),
            default => array_merge($saida, ['prazo' => 'Em até 5 dias úteis depois do pagamento ao cartório.']),
        };
    }

    /**
     * O orçamento no formato do preço da F1, com versão e prazo. Taxa e execução vêm do que o lote gravou no dia
     * do orçamento (`registrarOrcamento`), não do parâmetro de hoje.
     *
     * @return array<string, mixed>
     */
    private function orcamentoCadeia(array $o, array $gravado): array
    {
        $emolumento = round((float) $o['emolumento'], 2);
        $total = round((float) $o['total'], 2);
        $execucao = round((float) ($gravado['execucao'] ?? app(ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48)), 2);
        $taxa = round((float) ($gravado['taxa'] ?? $total - $emolumento - $execucao), 2);

        return ['taxa' => $taxa, 'execucao' => $execucao, 'nosso' => round($taxa + $execucao, 2), 'emolumento' => $emolumento, 'total' => $total,
            'desconto_sobre' => $taxa, 'piso' => round(min($taxa, (float) config('api.onr_taxas.registradores_cadeia_dominial', $taxa)), 2),
            'versao' => (string) $o['versao'], 'vence_em' => (string) $o['vence_em']];
    }

    /** @return array<string, mixed> */
    private function estadoCotacao(Account $conta, CertidaoPedido $p): array
    {
        $c = (array) $p->correlacao;
        $ctx = (array) $p->alvo_contexto;
        // A pesquisa qualificada (F4) e o monitor registral seguem a mesma leitura, com os estados e o preço deles.
        $qualificada = $p->tipo === PesquisaQualificada::TIPO;
        $monitor = $p->tipo === MonitorRegistral::TIPO;
        $eprot = $p->tipo === EProtocolo::TIPO;
        [$cotando, $cotada, $semResposta] = match (true) {
            $qualificada => [PesquisaQualificada::COTANDO, PesquisaQualificada::COTADA, PesquisaQualificada::COTACAO_SEM_RESPOSTA_MIN],
            $monitor => [MonitorRegistral::COTANDO, MonitorRegistral::COTADA, self::MONITOR_SEM_RESPOSTA_MIN],
            $eprot => [EProtocolo::COTANDO, EProtocolo::COTADA, self::MONITOR_SEM_RESPOSTA_MIN],
            default => [CertidaoRiTipoPedido::COTANDO, CertidaoRiTipoPedido::COTADA, CertidaoRiTipoPedido::COTACAO_SEM_RESPOSTA_MIN],
        };
        $vencida = fn () => match (true) {
            $qualificada => $this->qualificada->vencida($p),
            $monitor => $this->monitor->vencida($p),
            $eprot => $this->eprotocolo->vencida($p),
            default => $this->tipos->vencida($p),
        };
        $status = match (true) {
            isset($c['confirmado_em']) => 'confirmada',
            $p->estado === $cotando && $p->created_at->lt(now()->subMinutes($semResposta)) => 'falhou',
            $p->estado === $cotando => 'cotando',
            $p->estado === $cotada && $vencida() => 'vencida',
            $p->estado === $cotada => 'cotada',
            default => 'falhou',
        };
        $saida = ['status' => $status, 'motivo' => $status === 'falhou' ? ((string) $p->erro ?: 'A cotação não respondeu. Nada foi cobrado.') : null, 'liberado' => false];
        if (! isset($ctx['preco']) || $status === 'falhou') {
            return $saida;
        }
        $taxa = round((float) $ctx['preco']['taxa_servico'], 2);
        $emolumento = round((float) $ctx['preco']['emolumento'], 2);

        return array_merge($saida, [
            'taxa' => $taxa, 'execucao' => 0.0, 'nosso' => $taxa, 'emolumento' => $emolumento, 'total' => round((float) $ctx['preco']['total'], 2),
            'desconto_sobre' => $taxa, 'piso' => round(min($taxa, (float) config('api.onr_taxas.'.match (true) {
                $qualificada => 'pesquisa_previa_bens', $eprot => PrecoOnr::CADEIA, default => 'registradores_certidao',
            }, $taxa)), 2),
            'versao' => (string) ($c['versao'] ?? ''),
            'prazo' => match (true) {
                $qualificada => 'em até '.PesquisaQualificada::PRAZO_DIAS_UTEIS.' dias úteis',
                // O monitor vale um período (30 dias) que o cartório informa na cotação.
                // A prenotação recebe o título; o registro e as custas o cartório calcula depois, à parte.
                $eprot => 'a prenotação; o cartório analisa o título em dias úteis',
                $monitor => filled($ctx['cotacao']['inicio'] ?? null) && filled($ctx['cotacao']['termino'] ?? null)
                    ? 'de '.$ctx['cotacao']['inicio'].' a '.$ctx['cotacao']['termino'] : 'por 30 dias',
                default => CertidaoRiTipoPedido::prazoTexto((string) ($ctx['cotacao']['prazo'] ?? '')),
            },
            'liberado' => $status === 'cotada', 'motivo' => null,
        ], $qualificada ? ['cartorios' => (array) ($ctx['cotacao']['cartorios'] ?? [])] : []);
    }

    /** @param  list<string>|null  $tipos  `null` = as certidões por tipo, a pesquisa qualificada e o monitor (a leitura da cotação) */
    private function daConta(Account $conta, ?array $tipos = null): \Illuminate\Database\Eloquent\Builder
    {
        return CertidaoPedido::where('user_id', (int) $conta->owner_user_id)
            ->whereIn('tipo', $tipos ?? [...CertidaoRiTipoPedido::tipos(), PesquisaQualificada::TIPO, MonitorRegistral::TIPO, EProtocolo::TIPO])
            ->where('correlacao->parceiro->conta', (int) $conta->id);
    }

    private function exigirCertidao(string $chave): void
    {
        if (! CertidoesRiTipo::aberta($chave)) {
            throw new RuntimeException('Esta certidão não está à venda agora.');
        }
    }

    /** O serviço da certidão fala por `ValidationException`, a API por `RuntimeException`. */
    private function semValidacao(callable $fazer): mixed
    {
        try {
            return $fazer();
        } catch (ValidationException $e) {
            throw new RuntimeException((string) (collect($e->errors())->flatten()->first() ?? 'Pedido recusado.'));
        }
    }

    /** A porta: conta listada, isenta e com token de todas as APIs. Conta que paga não tem caminho de dinheiro aqui. */
    public function podeUsar(Account $conta): bool
    {
        $token = $conta->currentAccessToken();

        return $conta->owner !== null && in_array((int) $conta->id, (array) config('api.relatorios.contas', []), true)
            && $this->relatorios->isenta($conta) && $token !== null && $token->can(app(\App\Support\Api\EscoposApi::class)->todas());
    }

    /**
     * @return array{taxa: float, execucao: float, nosso: float, emolumento: float, total: float, desconto_sobre: float, piso: float, liberado: bool, motivo: ?string}
     */
    public function orcar(Account $conta, string $doc, array $dados): array
    {
        $chave = $this->chave($doc);
        $alvo = $this->alvo($conta, $doc, $dados);
        $emolumento = $this->emolumento($chave, $alvo);
        if ($emolumento === null) {
            return ['taxa' => 0.0, 'execucao' => 0.0, 'nosso' => 0.0, 'emolumento' => 0.0, 'total' => 0.0, 'desconto_sobre' => 0.0, 'piso' => 0.0,
                'liberado' => false, 'motivo' => self::SEM_COTACAO];
        }
        $preco = $this->preco($chave, $emolumento);
        $motivo = $this->bloqueio($conta, $chave, $alvo, $emolumento);

        // Quanto vale: o prédio achado e os tamanhos vendidos nele, para o cliente conferir antes de pagar.
        $predio = $chave === self::VALOR ? ['predio' => app(\App\Services\VendasItbi\ValorPorVendas::class)
            ->calcular($alvo['imovel_cep'], $alvo['imovel_numero'], $alvo['imovel_area'])['predio'] ?? null] : [];

        return $preco + ['liberado' => $motivo === null, 'motivo' => $motivo] + $predio;
    }

    /**
     * Abre (ou devolve o que a mesma referência já abriu) o lote a R$ 0. Quem cobra é o parceiro, do cliente
     * dele, antes: por isso `emolumento_max` recusa o cartório que subiu depois do Pix.
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function pedir(Account $conta, string $doc, array $dados, string $referencia, float $emolumentoMax): ConsultaLote
    {
        // O mesmo lock dos relatórios: o teto do dia é um só para os dois.
        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, fn () => \Illuminate\Support\Facades\DB::transaction(
            fn () => $this->abrirDocumento($conta, $doc, $dados, $referencia, $emolumentoMax)
        ));
    }

    private function abrirDocumento(Account $conta, string $doc, array $dados, string $referencia, float $emolumentoMax, bool $nacional = false): ConsultaLote
    {
        if (($existente = $this->daReferencia($conta, $referencia)) !== null) {
            return $existente;
        }
        $chave = $this->chave($doc);
        $alvo = $this->alvo($conta, $doc, $dados);
        $emolumento = $this->emolumento($chave, $alvo) ?? throw new RuntimeException(self::SEM_COTACAO);
        $motivo = $emolumento > round($emolumentoMax, 2)
            ? 'O valor do cartório subiu: era '.round($emolumentoMax, 2).', agora é '.$emolumento.'.'
            : $this->bloqueio($conta, $chave, $alvo, $emolumento);
        if ($motivo !== null) {
            throw new RuntimeException($motivo);
        }
        $preco = $this->preco($chave, $emolumento);

        $previa = $chave === 'pesquisa_previa_bens';
        // IPTU: a pessoa do lote é o proprietário, que algumas prefeituras pedem junto da inscrição.
        $iptu = $chave === self::IPTU;
        // CCIR: a pessoa do lote é o titular declarante, que o Incra confere contra o cadastro do imóvel.
        $ccir = $chave === self::CCIR;
        $pessoa = $previa ? ['documento' => $alvo['documento'], 'nome' => $alvo['nome']] : (array) ($dados[$iptu ? 'proprietario' : ($ccir ? 'titular' : 'solicitante')] ?? []);
        $documento = Documento::normalizar((string) ($pessoa['documento'] ?? ''));
        // A Receita recebe apenas o imóvel. Sem solicitante, vincula o lote à conta sem
        // atribuir a ela o nome (eventualmente avulso) que veio no pedido.
        if (in_array($chave, [self::CIB, self::MAPA, self::VALOR], true) && ! Documento::valido($documento)) {
            $pessoa = [];
            foreach ([$conta->owner->cpf, $conta->owner->cnpj, config('api.relatorios.cib_documento_padrao')] as $candidato) {
                $documento = Documento::normalizar((string) $candidato);
                if (Documento::valido($documento)) {
                    break;
                }
            }
        }
        if (! Documento::valido($documento)) {
            throw new RuntimeException(match (true) {
                $iptu => 'Confira o CPF ou CNPJ do proprietário do imóvel.',
                $ccir => 'Confira o CPF ou CNPJ do titular do imóvel no Incra.',
                default => 'Confira o CPF ou CNPJ de quem pede o documento.',
            });
        }
        $tipoPessoa = strlen($documento) === 11 ? 'PF' : 'PJ';
        $finalidade = $previa ? (string) $dados['finalidade'] : ($iptu ? self::FINALIDADE_IPTU : ($ccir ? self::FINALIDADE_CCIR : self::FINALIDADE_SOLICITANTE));
        $nome = trim((string) ($pessoa['nome'] ?? ''));
        $ref = $this->alvos->resolver($conta->owner, $documento, $tipoPessoa, $nome !== '' ? $nome : null, $finalidade);
        $uf = $previa ? $alvo['uf'] : ($iptu ? $alvo['uf_imovel'] : $alvo['imovel_uf']);

        $reserva = $nacional ? [] : $this->teto->reservar($conta, $emolumento);
        $lote = $this->lotes->abrirLote((int) $conta->owner_user_id, $tipoPessoa, $finalidade,
            array_merge($this->alvoPessoa($ref, $documento, $tipoPessoa, $nome, $uf), $alvo), [$chave], 'doc-'.$referencia,
            ConsultaLote::ORIGEM_PARCEIRO,
            $reserva + ['documento_parceiro' => ['referencia' => $referencia, 'doc' => $doc, 'chave' => $chave,
                'preco' => array_intersect_key($preco, array_flip(['taxa', 'execucao', 'emolumento', 'total']))]
                + (($dados['leitura'] ?? false) && in_array($doc, LeituraDocumentoApi::DOCS, true) ? ['leitura' => true] : [])],
            referenciaNoAlvo: $previa, log: ['documento' => $doc, 'referencia' => $referencia],
            fila: config('api.relatorios.fila'));
        if (! $nacional && $emolumento > 0) {
            $this->teto->avisar($conta);
        }

        return $lote;
    }

    /**
     * Pesquisa prévia no Brasil inteiro: o preço do Gratuito da prévia, com a taxa uma vez e o cartório de cada estado.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function orcarNacional(Account $conta, array $dados): array
    {
        $ufs = $this->ufsNacional($dados);
        $soma = round(array_sum($ufs), 2);
        $motivo = $this->bloqueioNacional($conta, $dados, $ufs, $soma);

        return $this->preco('pesquisa_previa_bens', $soma)
            + ['estados' => array_map(fn ($uf, $v) => ['uf' => $uf, 'valor' => $v], array_keys($ufs), array_values($ufs))]
            + ['liberado' => $motivo === null, 'motivo' => $motivo];
    }

    /**
     * Abre o protocolo (R$ 0) e um lote de prévia por estado, cada um pela mesma porta da prévia de um estado
     * ({@see pedir()}), com a referência `{referencia}-{UF}`. A mesma referência devolve o mesmo protocolo.
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function pedirNacional(Account $conta, array $dados, string $referencia, float $emolumentoMax): ConsultaLote
    {
        return Cache::lock('relatorios-api:'.$conta->id, 60)->block(20, fn () => \Illuminate\Support\Facades\DB::transaction(function () use ($conta, $dados, $referencia, $emolumentoMax) {
            if (($existente = $this->daReferencia($conta, $referencia)) !== null) {
                return $existente;
            }
            $ufs = $this->ufsNacional($dados);
            $soma = round(array_sum($ufs), 2);
            $motivo = $soma > round($emolumentoMax, 2)
                ? 'O valor do cartório subiu: era '.round($emolumentoMax, 2).', agora é '.$soma.'.'
                : $this->bloqueioNacional($conta, $dados, $ufs, $soma);
            if ($motivo !== null) {
                throw new RuntimeException($motivo);
            }
            $preco = $this->preco('pesquisa_previa_bens', $soma);

            $reserva = $this->teto->reservar($conta, $soma);
            if ($reserva) {
                $reserva['espera_teto']['dados'] = encrypt($dados);
            }
            $mae = ConsultaLote::create([
                'user_id' => $conta->owner_user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now(), 'total_participantes' => 1,
                'creditos_cobrados' => 0, 'tab_id' => 'doc-'.$referencia, 'fontes_selecionadas' => ['pesquisa_previa_bens'], 'origem' => ConsultaLote::ORIGEM_PARCEIRO,
                'resultado_resumo' => $reserva + ['documento_parceiro' => ['referencia' => $referencia, 'doc' => self::NACIONAL, 'chave' => 'pesquisa_previa_bens',
                    'preco' => array_intersect_key($preco, array_flip(['taxa', 'execucao', 'emolumento', 'total'])),
                    'nacional' => ['ufs' => $ufs, 'lotes' => [], 'falhas' => []]]],
            ]);
            if (! $reserva) {
                $this->abrirEstados($conta, $mae, $dados);
            }
            $this->teto->avisar($conta);

            return $mae->fresh();
        }));
    }

    /** A trava da conta cobre a soma de todas as UFs. */
    public function abrirEstados(Account $conta, ConsultaLote $mae, array $dados): ConsultaLote
    {
        $referencia = $mae->resultado_resumo['documento_parceiro']['referencia'];
        $nacional = (array) data_get($mae->resultado_resumo, 'documento_parceiro.nacional');
        foreach ((array) $nacional['ufs'] as $uf => $emolumento) {
            if (isset($nacional['lotes'][$uf]) || isset($nacional['falhas'][$uf])) {
                continue;
            }
            try {
                $nacional['lotes'][$uf] = $this->abrirDocumento($conta, 'pesquisa-previa', ['uf' => $uf] + $dados, $referencia.'-'.$uf, (float) $emolumento, nacional: true)->id;
            } catch (RuntimeException $e) {
                $nacional['falhas'][$uf] = $e->getMessage();
            }
            $resumo = (array) $mae->resultado_resumo;
            data_set($resumo, 'documento_parceiro.nacional', $nacional);
            $mae->update(['resultado_resumo' => $resumo]);
        }

        return $mae->fresh();
    }

    /**
     * Os estados pedidos com o cartório de cada um, em ordem. Só vende estado com valor conhecido (o mesmo rol da
     * pesquisa nacional da tela).
     *
     * @return array<string, float>
     */
    private function ufsNacional(array $dados): array
    {
        $ufs = array_values(array_unique(array_map(fn ($u) => strtoupper(trim((string) $u)), (array) ($dados['ufs'] ?? []))));
        if ($ufs === []) {
            throw new RuntimeException('Escolha pelo menos um estado.');
        }
        $valores = [];
        foreach ($ufs as $uf) {
            $valor = config('rpa.onr.cobertura_por_uf.'.$uf.'.valor');
            if (! is_numeric($valor) || (float) $valor <= 0) {
                throw new RuntimeException('O estado '.$uf.' não tem valor de cartório conhecido e não pode ser pedido.');
            }
            $valores[$uf] = round((float) $valor, 2);
        }
        ksort($valores);

        return $valores;
    }

    /** Por que não vende agora: a pesquisa nacional fechada ou a trava de cada estado. */
    private function bloqueioNacional(Account $conta, array $dados, array $ufs, float $soma): ?string
    {
        if (! \App\Services\Consultas\Cartorio\PesquisaNacional::habilitadaPara($conta->owner)) {
            return 'Este documento não está à venda agora.';
        }
        foreach (array_keys($ufs) as $uf) {
            if (($motivo = $this->bloqueio($conta, 'pesquisa_previa_bens', $this->alvo($conta, 'pesquisa-previa', ['uf' => $uf] + $dados), 0.0)) !== null) {
                return $motivo;
            }
        }

        return null;
    }

    /**
     * O protocolo do Brasil inteiro: processando até o último estado; pronto quando algum saiu, com os comprovantes
     * num PDF só e o cartório dos que não saíram devolvido; falhou quando nenhum saiu. Estado em conferência não volta.
     *
     * @param  array<string, mixed>  $saida
     * @return array<string, mixed>
     */
    private function situacaoNacional(ConsultaLote $mae, array $saida, ?AndamentosParceiro $grupo): array
    {
        $n = (array) data_get($mae->resultado_resumo, 'documento_parceiro.nacional');
        $prontos = [];
        $devolver = 0.0;
        $conferencia = false;
        $pendente = false;
        foreach ((array) $n['ufs'] as $uf => $emolumento) {
            $id = $n['lotes'][$uf] ?? null;
            $filho = $id === null ? null : ($grupo ? $grupo->filho((int) $id) : ConsultaLote::find((int) $id));
            if ($filho === null) {
                if (isset($n['falhas'][$uf]) || $mae->created_at->lte(now()->subMinutes(self::NACIONAL_SEM_LOTE_MINUTOS))) {
                    $devolver += (float) $emolumento;
                } else {
                    $pendente = true;
                }

                continue;
            }
            $s = $this->situacao($filho, $grupo);
            match ($s['status']) {
                'pronto' => $prontos[$uf] = (string) $s['arquivo'],
                'falhou' => $s['em_conferencia'] ? $conferencia = true : $devolver += (float) $emolumento,
                default => $pendente = true,
            };
        }
        $devolver = round($devolver, 2);
        if ($pendente) {
            return array_merge($saida, ['prazo' => 'Cada estado costuma sair em minutos; alguns levam mais.', 'fonte' => null]);
        }
        $base = ['prazo' => null, 'fonte' => null, 'em_conferencia' => $conferencia, 'devolvido_cartorio' => $devolver];
        if ($prontos === []) {
            // Nada saiu: sem conferência, volta tudo, a taxa junto.
            return array_merge($saida, $base, ['status' => 'falhou', 'devolvido' => $conferencia ? $devolver : $saida['preco'],
                'motivo' => 'Nenhum estado pôde ser pesquisado.']);
        }
        $arquivo = $this->juntarComprovantes($mae, $prontos);
        if ($arquivo === null) {
            return array_merge($saida, ['prazo' => 'Montando o documento com os estados.', 'fonte' => null]);
        }

        return array_merge($saida, $base, ['status' => 'pronto', 'arquivo' => $arquivo, 'devolvido' => $devolver]);
    }

    /**
     * Um PDF com o comprovante de cada estado pronto, na ordem dos estados. Feito uma vez e guardado ao lado dos
     * comprovantes; `null` se não deu para juntar agora (a próxima leitura tenta de novo).
     *
     * @param  array<string, string>  $prontos  UF => caminho no disco
     */
    private function juntarComprovantes(ConsultaLote $mae, array $prontos): ?string
    {
        $destino = "comprovantes/{$mae->user_id}/nacional-{$mae->id}.pdf";
        $disco = Storage::disk('local');
        if ($disco->exists($destino)) {
            return $destino;
        }
        if (count($prontos) === 1) {
            $disco->copy(reset($prontos), $destino);

            return $destino;
        }
        $processo = new \Symfony\Component\Process\Process(['pdfunite', ...array_map(fn ($c) => $disco->path($c), array_values($prontos)), $disco->path($destino)]);
        $processo->setTimeout(60)->run();
        if (! $processo->isSuccessful() || ! $disco->exists($destino)) {
            report(new RuntimeException('documentos: não juntou os comprovantes do protocolo '.$mae->id.': '.trim($processo->getErrorOutput())));

            return null;
        }

        return $destino;
    }

    /** Só lote aberto por esta API e da própria conta. */
    public function doProtocolo(Account $conta, string $protocolo): ?ConsultaLote
    {
        $lote = ConsultaLote::whereKey((int) $protocolo)->where('user_id', (int) $conta->owner_user_id)
            ->where('origem', ConsultaLote::ORIGEM_PARCEIRO)->first();
        if (data_get($lote?->resultado_resumo, 'documento_parceiro.doc') === DocumentosPessoaApi::CREDITO_COMPLETO
            && ! \App\Services\Relatorios\CreditoRelatorio::contaParceiraLiberada((int) $conta->id)) {
            return null;
        }

        return $lote;
    }

    /**
     * Onde o lote está, na língua do parceiro. Sem débito do lado de cá, `devolvido` é quanto o parceiro
     * devolve ao cliente dele: tudo quando o documento não sai e o cartório não cobrou; nada quando o
     * cartório pode ter cobrado (`em_conferencia`), que aí é caso para uma pessoa olhar.
     *
     * @return array{status: string, motivo: ?string, em_conferencia: bool, devolvido: float, preco: float, prazo: ?string, arquivo: ?string, fonte: ?string}
     */
    public function situacao(ConsultaLote $lote, ?AndamentosParceiro $grupo = null): array
    {
        // Consulta avulsa de pessoa: várias fontes num lote, com devolução por fonte.
        if (data_get($lote->resultado_resumo, 'documento_parceiro.pessoa') === true) {
            return $this->pessoa->situacao($lote, $grupo);
        }
        $chave = (string) (data_get($lote->resultado_resumo, 'documento_parceiro.chave') ?? ((array) $lote->fontes_selecionadas)[0] ?? '');
        $preco = round((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.total', 0), 2);
        $chaves = $chave === '' ? [] : ChavesDaFonte::de($chave);
        $dados = $grupo?->dados($lote->id) ?? (array) (ConsultaResultado::where('consulta_lote_id', $lote->id)->value('resultado_dados') ?? []);
        [$fonte, $bloco] = [null, []];
        foreach ($chaves as $c) {
            if (is_array($dados[$c] ?? null) && $dados[$c] !== []) {
                [$fonte, $bloco] = [$c, $dados[$c]];
                break;
            }
        }
        $meta = (array) data_get($dados, '_fontes_meta.'.($fonte ?? $chave), []);
        $saida = ['status' => 'processando', 'motivo' => null, 'em_conferencia' => false, 'devolvido' => 0.0, 'preco' => $preco,
            'prazo' => $chave === 'registradores_certidao' ? 'Até 4 horas úteis, conforme o cartório.' : null, 'arquivo' => null, 'fonte' => $fonte,
            'orcamento' => null];

        if (isset($lote->resultado_resumo['espera_teto'])) {
            return $saida;
        }

        // Brasil inteiro: o protocolo junta os estados (cada um é um lote de prévia).
        if (data_get($lote->resultado_resumo, 'documento_parceiro.nacional') !== null) {
            return $this->situacaoNacional($lote, $saida, $grupo);
        }

        $arquivo = $bloco['comprovante_arquivo'] ?? null;
        if (is_string($arquivo) && str_starts_with($arquivo, "comprovantes/{$lote->user_id}/") && ! str_contains($arquivo, '..')
            && Storage::disk('local')->exists($arquivo)) {
            // Leitura inclusa: o documento não espera por ela, e problema nela não tira o PDF do cliente.
            $leitura = ! $grupo && data_get($lote->resultado_resumo, 'documento_parceiro.leitura') === true
                ? rescue(fn () => app(LeituraDocumentoApi::class)->de($lote->user, $arquivo), ['estado' => 'indisponivel'], report: true) : null;

            return array_merge($saida, ['status' => 'pronto', 'prazo' => null, 'arquivo' => $arquivo, 'leitura' => $leitura]);
        }

        $pedidos = $grupo?->certidoes($lote->id) ?? CertidaoPedido::where('consulta_lote_id', $lote->id)->get();

        // Cadeia dominial: orçamento do cartório antes de qualquer pagamento.
        $cadeia = $pedidos->where('tipo', \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::CHAVE)->first();
        if ($cadeia !== null) {
            return $this->situacaoCadeia($saida, $cadeia, $preco, (array) data_get($lote->resultado_resumo, 'documento_parceiro.preco', []));
        }

        // Monitor registral: o lote nasce concluído e quem diz o andamento é o pedido. Não há arquivo: `monitorando`
        // durante o período e `concluido` no fim, com o motivo (mudança na matrícula ou fim do prazo).
        $mon = $pedidos->where('tipo', MonitorRegistral::TIPO)->first();
        if ($mon !== null) {
            $c = (array) $mon->correlacao;
            $cot = (array) (((array) $mon->alvo_contexto)['cotacao'] ?? []);
            $info = ['protocolo_onr' => $c['numero_pedido'] ?? null, 'inicio' => $cot['inicio'] ?? null, 'termino' => $cot['termino'] ?? null,
                'encerramento' => $c['mr_encerramento'] ?? null, 'status_onr' => $c['status_onr'] ?? null];

            return match (true) {
                $mon->estado === MonitorRegistral::ATIVO => array_merge($saida, ['status' => 'monitorando', 'monitor' => $info,
                    'prazo' => 'Acompanhamos a matrícula até '.($cot['termino'] ?? 'o fim do período').'.']),
                $mon->estado === MonitorRegistral::ENCERRADO => array_merge($saida, ['status' => 'concluido', 'monitor' => $info, 'prazo' => null]),
                in_array($mon->estado, [CertidaoPedido::FALHOU, MonitorRegistral::CANCELADA], true) => array_merge($saida, ['status' => 'falhou',
                    'em_conferencia' => isset($c['numero_pedido']), 'devolvido' => isset($c['numero_pedido']) ? 0.0 : $preco,
                    'motivo' => (string) ($mon->erro ?: 'Não foi possível ativar o monitor no cartório.')]),
                default => array_merge($saida, ['prazo' => ($c['mr_conferencia_humana'] ?? false)
                    ? 'Em conferência pela equipe.' : 'Ativando o monitor no cartório.']),
            };
        }

        // e-Protocolo: o lote nasce concluído e quem diz o andamento é o pedido. Sem arquivo: `protocolado` com a situação no
        // cartório e `concluido` no registro ou no cancelamento da prenotação.
        $ep = $pedidos->where('tipo', EProtocolo::TIPO)->first();
        if ($ep !== null) {
            $c = (array) $ep->correlacao;
            $situacao = EProtocolo::situacao($c['status_onr'] ?? null);
            $info = ['protocolo_onr' => $c['numero_pedido'] ?? null, 'situacao' => $situacao, 'status_cartorio' => $c['status_onr'] ?? null];

            return match (true) {
                $ep->estado === EProtocolo::PROTOCOLADO && in_array($situacao, ['registrado', 'cancelado'], true) => array_merge($saida, ['status' => 'concluido', 'protocolo' => $info, 'prazo' => null]),
                $ep->estado === EProtocolo::PROTOCOLADO => array_merge($saida, ['status' => 'protocolado', 'protocolo' => $info,
                    'prazo' => 'O cartório analisa o título; a situação muda aqui.']),
                in_array($ep->estado, [CertidaoPedido::FALHOU, EProtocolo::CANCELADA], true) => array_merge($saida, ['status' => 'falhou',
                    'em_conferencia' => isset($c['numero_pedido']), 'devolvido' => isset($c['numero_pedido']) ? 0.0 : $preco,
                    'motivo' => (string) ($ep->erro ?: 'Não foi possível apresentar o título ao cartório.')]),
                default => array_merge($saida, ['prazo' => ($c['ep_conferencia_humana'] ?? false)
                    ? 'Em conferência pela equipe.' : 'Apresentando o título ao cartório.']),
            };
        }

        // Pesquisa qualificada: o lote nasce concluído e quem diz o andamento é o pedido. A resposta dos cartórios
        // ainda não é lida pelo sistema (Felipe, 04/12/2026: decide-se no 1º pedido real); até lá, processando.
        $qual = $pedidos->where('tipo', PesquisaQualificada::TIPO)->first();
        if ($qual !== null) {
            if (! in_array($qual->estado, [CertidaoPedido::FALHOU, PesquisaQualificada::CANCELADA], true)) {
                return array_merge($saida, ['prazo' => 'Os cartórios respondem em até '.PesquisaQualificada::PRAZO_DIAS_UTEIS.' dias úteis.']);
            }
            $cobrou = isset($qual->correlacao['numero_pedido']);

            return array_merge($saida, ['status' => 'falhou', 'em_conferencia' => $cobrou, 'devolvido' => $cobrou ? 0.0 : $preco,
                'motivo' => (string) ($qual->erro ?: 'Os cartórios não responderam.')]);
        }

        // Certidão por tipo: o lote nasce concluído e quem diz o andamento é o pedido da certidão.
        $cert = $pedidos->whereIn('tipo', CertidaoRiTipoPedido::tipos())->first();
        if ($cert !== null) {
            $prazo = ucfirst(CertidaoRiTipoPedido::prazoTexto((string) (((array) $cert->alvo_contexto)['cotacao']['prazo'] ?? ''))).', conforme o cartório.';
            if (! in_array($cert->estado, [CertidaoPedido::FALHOU, CertidaoRiTipoPedido::CANCELADA], true)) {
                return array_merge($saida, ['prazo' => $prazo]);
            }
            $cobrou = isset($cert->correlacao['numero_pedido']);

            return array_merge($saida, ['status' => 'falhou', 'em_conferencia' => $cobrou, 'devolvido' => $cobrou ? 0.0 : $preco,
                'motivo' => (string) ($cert->erro ?: 'O cartório não entregou a certidão.')]);
        }

        $fechado = in_array($lote->status, [ConsultaLote::STATUS_CONCLUIDO, ConsultaLote::STATUS_ERRO, ConsultaLote::STATUS_FINALIZADO], true)
            && ($grupo?->fechado($lote->id) ?? $this->lotes->fechados([$lote->id]));
        // O comprovante da prévia é impresso depois do fechamento: entregue sem arquivo ainda é caminho. O PDF da
        // prefeitura (e o comprovante nosso do CIB) é arquivado no próprio job: fechado sem arquivo não saiu.
        $semCartorio = in_array($chave, self::SEM_CARTORIO, true);
        $aCaminho = ! $fechado || ($bloco['status_consulta'] ?? null) === 'EM_EMISSAO' || ! empty($bloco['comprovante_pendente'])
            || (! $semCartorio && $bloco !== [] && ($meta['status'] ?? null) === 'sucesso');
        if ($aCaminho) {
            return $saida;
        }

        // Prefeitura e Receita não cobram: documento sem cartório que não saiu volta inteiro, sem conferência.
        $conferir = ! $grupo && ! $semCartorio && $this->cartorioPodeTerCobrado($lote, $chaves, $bloco, $meta);
        $motivo = trim((string) ($bloco['mensagem'] ?? ''));

        return array_merge($saida, ['status' => 'falhou', 'prazo' => null, 'em_conferencia' => $conferir, 'devolvido' => $conferir ? 0.0 : $preco,
            'motivo' => $motivo !== '' ? $motivo : match ($chave) {
                self::IPTU => 'A prefeitura não emitiu a certidão.',
                self::CIB => 'A Receita não respondeu à consulta do CIB.',
                self::MAPA => 'Os órgãos públicos não responderam ao mapa da propriedade.',
                self::CCIR => 'O Incra não emitiu o CCIR.',
                self::VALOR => 'Não há vendas suficientes neste prédio.',
                default => 'O cartório não entregou o documento.',
            }]);
    }

    /**
     * Na dúvida, sim: devolver ao cliente o emolumento que o cartório cobrou é prejuízo nosso, mas
     * decidir isso é de uma pessoa, não do fechamento. Só diz "não cobrou" com prova de recusa sem ato.
     *
     * @param  list<string>  $chaves
     */
    private function cartorioPodeTerCobrado(ConsultaLote $lote, array $chaves, array $bloco, array $meta): bool
    {
        if (ProvedorCusto::where('consulta_lote_id', $lote->id)->whereIn('fonte_chave', $chaves)->where('billable', true)->where('custo_reais', '>', 0)->exists()
            || CertidaoPedido::where('consulta_lote_id', $lote->id)->get()->contains(fn (CertidaoPedido $c) => filled(data_get($c->correlacao, 'numero_pedido')))
            || CartorioDocumentoPedido::where('consulta_lote_id', $lote->id)->where('origem', CartorioDocumentoPedido::ORIGEM_PROTOCOLO)->exists()
            || filled(data_get($bloco, 'identificadores.numero_pedido')) || filled($bloco['numero_pedido'] ?? null)) {
            return true;
        }

        return ! (($meta['billable'] ?? null) === false && ($meta['status'] ?? null) === 'fatal');
    }

    public static function daReferencia(Account $conta, string $referencia): ?ConsultaLote
    {
        return ConsultaLote::where('user_id', (int) $conta->owner_user_id)->where('origem', ConsultaLote::ORIGEM_PARCEIRO)
            ->where('tab_id', 'doc-'.$referencia)->first();
    }

    /**
     * A pessoa do lote, no formato do `ProcessarConsultaJob` (o mesmo de `PedidoRelatorioImovel::alvoPessoa`).
     *
     * @param  array{tipo: string, id: int}  $ref
     * @return array<string, mixed>
     */
    public static function alvoPessoa(array $ref, string $documento, string $tipoPessoa, string $nome, string $uf): array
    {
        $pf = $tipoPessoa === 'PF';

        return [
            'tipo' => $ref['tipo'], 'id' => $ref['id'], 'tipo_pessoa' => $tipoPessoa, 'documento' => $documento,
            'cpf' => $pf ? $documento : null, 'cnpj' => $pf ? null : $documento, 'uf' => strtoupper($uf), 'municipio' => null,
            EscopoConsulta::CHAVE_ESCOLHIDOS => EscopoConsulta::escolhidos(['uf' => strtoupper($uf)]),
            'razao_social' => $pf ? null : ($nome !== '' ? $nome : null), 'nome' => $nome,
            'birthdate' => '', 'nome_mae' => '', 'data_inicio_atividade' => '',
        ];
    }

    /**
     * O alvo que a fonte lê. Sem cadastro: o orçamento não cria participante nem cliente (o pedido cria).
     *
     * @return array<string, mixed>
     */
    public function alvo(Account $conta, string $doc, array $dados): array
    {
        $base = ['user_id' => (int) $conta->owner_user_id];
        if ($this->chave($doc) === 'pesquisa_previa_bens') {
            $documento = Documento::normalizar((string) ($dados['documento'] ?? ''));
            if (! Documento::valido($documento)) {
                throw new RuntimeException('Confira o CPF ou CNPJ da pessoa pesquisada.');
            }

            return $base + ['documento' => $documento, 'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
                'nome' => (string) ($dados['nome'] ?? ''), 'uf' => strtoupper((string) ($dados['uf'] ?? ''))];
        }
        $imovel = (array) ($dados['imovel'] ?? []);
        if ($this->chave($doc) === self::CIB) {
            // O CIB, quando vem, manda: a fonte ignora cidade e inscrição. Sem ele, a inscrição é exata (nunca prefixo).
            return $base + ['cib' => strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) ($imovel['cib'] ?? ''))),
                'imovel_municipio' => trim((string) preg_replace('/\s+/', ' ', (string) ($imovel['municipio'] ?? ''))),
                'imovel_uf' => strtoupper(trim((string) ($imovel['uf'] ?? ''))),
                'inscricao_imobiliaria' => trim((string) ($imovel['inscricao'] ?? ''))];
        }
        if ($this->chave($doc) === self::MAPA) {
            // O CAR já chega normalizado (validação do controller); a UF do lote é a do próprio CAR.
            $car = (string) (\App\Services\Consultas\Providers\SicarWfsProvider::normalizarCar((string) ($imovel['car'] ?? '')) ?? '');

            return $base + ['car' => $car, 'imovel_uf' => substr($car, 0, 2)];
        }
        if ($this->chave($doc) === self::VALOR) {
            $cep = (string) preg_replace('/\D/', '', (string) ($imovel['cep'] ?? ''));
            $numero = (string) ($imovel['numero'] ?? '');
            $area = (float) ($imovel['area'] ?? 0);

            return $base + ['imovel_cep' => $cep, 'imovel_numero' => $numero, 'imovel_area' => $area,
                'imovel_uf' => (string) (app(\App\Services\VendasItbi\ValorPorVendas::class)->calcular($cep, $numero, $area)['predio']['uf'] ?? '')];
        }
        if ($this->chave($doc) === self::CCIR) {
            // O titular vai no alvo: o Incra só emite com o documento e, se PJ, a natureza jurídica da Receita, que
            // sai do cadastro público quando o parceiro não manda (o rótulo da RFB é o mesmo do select do SNCR).
            $titular = Documento::normalizar((string) data_get($dados, 'titular.documento', ''));
            $pj = strlen($titular) === 14;
            $natureza = trim((string) data_get($dados, 'titular.natureza', ''));
            if ($pj && $natureza === '' && Documento::valido($titular)) {
                $natureza = (string) (rescue(fn () => app(\App\Services\Publico\ConsultaCnpjPublicaService::class)->consultar($titular), [], report: false)['dados']['natureza_juridica'] ?? '');
            }

            return $base + ['codigo_imovel' => (string) preg_replace('/\D/', '', (string) ($imovel['codigo'] ?? '')),
                'uf_sede' => strtoupper(trim((string) ($imovel['uf'] ?? ''))), 'imovel_uf' => strtoupper(trim((string) ($imovel['uf'] ?? ''))),
                'municipio_sede' => trim((string) preg_replace('/\s+/', ' ', (string) ($imovel['municipio'] ?? ''))),
                'documento' => $titular, 'tipo_pessoa' => $pj ? 'PJ' : 'PF', 'cpf' => $pj ? null : $titular, 'cnpj' => $pj ? $titular : null]
                + ($pj && $natureza !== '' ? ['natureza_juridica' => $natureza] : []);
        }
        if ($this->chave($doc) === self::IPTU) {
            // A cidade é a chave do mapa das prefeituras (`es:vila-velha`), escolhida na lista publicada.
            $prefeitura = strtolower(trim((string) ($imovel['prefeitura'] ?? '')));
            $municipio = (array) (config('consultas.cnd_imovel_municipal.municipios')[$prefeitura] ?? []);

            return $base + ['imovel_prefeitura' => $prefeitura, 'inscricao_imobiliaria' => trim((string) ($imovel['inscricao'] ?? '')),
                'municipio_imovel' => (string) ($municipio['nome'] ?? ''), 'uf_imovel' => strtoupper((string) ($municipio['uf'] ?? ''))];
        }

        return $base + [
            'imovel_matricula' => (string) ($imovel['matricula'] ?? ''),
            'imovel_cartorio' => (string) ($imovel['cartorio'] ?? ''),
            'imovel_municipio' => (string) ($imovel['municipio'] ?? ''),
            'imovel_uf' => strtoupper((string) ($imovel['uf'] ?? '')),
        ];
    }

    /** @return array{taxa: float, execucao: float, nosso: float, emolumento: float, total: float, desconto_sobre: float, piso: float} */
    public function preco(string $chave, float $emolumento): array
    {
        if (in_array($chave, self::SEM_CARTORIO, true)) {
            $taxa = round((float) match ($chave) {
                self::CIB => config('api.relatorios.preco_cib', 4.90),
                self::MAPA => config('api.relatorios.preco_mapa_propriedade', 4.90),
                self::CCIR => config('api.relatorios.preco_ccir', 4.90),
                self::VALOR => config('api.relatorios.preco_quanto_vale', 4.90),
                default => config('api.relatorios.preco_certidao_iptu', 7.90),
            }, 2);

            return ['taxa' => $taxa, 'execucao' => 0.0, 'nosso' => $taxa, 'emolumento' => 0.0, 'total' => $taxa, 'desconto_sobre' => 0.0, 'piso' => $taxa];
        }
        $execucao = $chave === 'pesquisa_previa_bens' ? 0.0 : (float) $this->comercial->valor('custo_api_repasse_cartorio', 0.48);
        $d = PrecoOnr::detalhar($chave, $emolumento, $execucao, ['user_id' => 0]);
        $taxa = round((float) $d['taxa_servico'], 2);
        $execucao = round((float) $d['custo_api'], 2);

        return [
            'taxa' => $taxa,
            'execucao' => $execucao,
            'nosso' => round($taxa + $execucao, 2),
            'emolumento' => round((float) $d['emolumento'], 2),
            'total' => round((float) $d['total'], 2),
            'desconto_sobre' => $taxa,
            'piso' => round(min($taxa, (float) config('api.onr_taxas.'.$chave, $taxa)), 2),
        ];
    }

    public function chave(string $doc): string
    {
        return self::DOCS[$doc] ?? throw new RuntimeException('Documento desconhecido.');
    }

    /** Cartório deste alvo; `null` quando não deu para cotar (desconhecido nunca é grátis). */
    private function emolumento(string $chave, array $alvo): ?float
    {
        if (in_array($chave, self::SEM_CARTORIO, true)) {
            return 0.0;
        }
        $valor = $chave === 'pesquisa_previa_bens'
            ? config('rpa.onr.cobertura_por_uf.'.$alvo['uf'].'.valor')
            : (($fonte = $this->fontes->get($chave)) instanceof \App\Services\Consultas\Contracts\FonteContextoPedido
                ? data_get($fonte->contextoPedido($alvo), 'preco.emolumento') : null);

        return is_numeric($valor) && (float) $valor > 0 ? round((float) $valor, 2) : null;
    }

    /** Por que não vende agora. Antes do Pix do cliente do parceiro: depois, o cartório não devolve. */
    private function bloqueio(Account $conta, string $chave, array $alvo, float $emolumento): ?string
    {
        $fonte = $this->fontes->get($chave);
        $vendida = $chave === self::VALOR ? (bool) config('api.relatorios.quanto_vale_aberto') : in_array($chave, $this->catalogo->chavesDisponiveis(), true);
        if (! $vendida) {
            return 'Este documento não está à venda agora.';
        }
        if ($fonte instanceof \App\Services\Consultas\Contracts\FonteVendaBloqueada) {
            return $fonte->motivoVendaBloqueada($alvo);
        }
        // IPTU, CIB, mapa e CCIR: sem caixa de cartório; vende quando a origem atende e o imóvel informado serve para ela.
        // Quem atende é o caminho que o job vai rodar (o CCIR sai pelo robô próprio, não pela revenda vendida).
        if (in_array($chave, self::SEM_CARTORIO, true) && $fonte instanceof \App\Services\Consultas\Contracts\Fonte) {
            $fonte = app(\App\Services\Consultas\CaminhoDiretoResolver::class)->efetiva($fonte, $alvo);

            return $fonte->pronta() && $fonte->aplicavelPara($alvo) ? null : $fonte->motivoIndisponivel($alvo);
        }

        return 'Este documento não está à venda agora.';
    }
}
