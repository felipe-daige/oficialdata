<?php

namespace App\Services\Api;

use App\Models\IntegracaoStatus;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido;
use App\Services\Consultas\Cartorio\EProtocolo;
use App\Services\Consultas\Cartorio\MonitorRegistral;
use App\Services\Consultas\Cartorio\PesquisaQualificada;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte;
use App\Services\Consultas\Pdpj\ReservaTjpb;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\ComposicaoBens;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ComposicaoInquilino;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\LoteRelatorio;
use App\Support\Onr\CertidoesRiTipo;

class FontesRelatoriosParceiro
{
    private const TIPOS = ['PF', 'PJ'];

    public function __construct(
        private CatalogoFontesAvulsas $catalogo,
        private FonteRegistry $registry,
    ) {}

    /**
     * Fontes próprias fora que o PDPJ cobre na busca nacional, pela regra da composição
     * ({@see \App\Services\Monitoramento\ComposicaoVarreduraJudicial}): a reserva só assume o grau que nenhuma
     * outra fonte própria de pé cobre. No TJPB, a combinada pode cobrir o primeiro grau já na
     * degradação. Os relatórios não fazem essa troca, então vale só para `NACIONAL`.
     *
     * @param  list<string>  $chaves
     * @param  array<string, string>  $estados
     * @return array<string, true>
     */
    public function cobertasNaBuscaNacional(array $chaves, array $estados): array
    {
        $proprias = $reservas = [];
        foreach ($chaves as $chave) {
            $fonte = $this->registry->get($chave);
            if ($fonte instanceof PdpjProcessosFonte) {
                if ($fonte->reserva() && ($estados[$chave] ?? null) === IntegracaoStatus::STATUS_OPERACIONAL) {
                    $reservas[$fonte->segmento()][] = $fonte;
                }
            } elseif ($fonte instanceof FonteProcessual && count($fonte->tribunaisAtendidos()) === 1) {
                $fora = in_array($estados[$chave] ?? null, [IntegracaoStatus::STATUS_FORA, IntegracaoStatus::STATUS_MANUTENCAO], true);
                $proprias[$fonte->tribunaisAtendidos()[0]][$fora ? 'fora' : 'de_pe'][$chave] = $fonte->grausAtendidos();
            }
        }

        $cobertas = ReservaTjpb::cobre($chaves, $estados) ? [ReservaTjpb::DIRETA => true] : [];
        foreach ($proprias as $segmento => $grupo) {
            $dePe = array_values(array_unique(array_merge(...array_values($grupo['de_pe'] ?? []))));
            $graus = array_merge([], ...array_map(fn (PdpjProcessosFonte $r) => $r->grausAtendidos(),
                array_filter($reservas[$segmento] ?? [], fn (PdpjProcessosFonte $r) => $r->cabeComoReserva($dePe ?: null))));
            foreach ($grupo['fora'] ?? [] as $chave => $perdidos) {
                if (array_intersect($perdidos, $dePe) === [] && array_diff($perdidos, $graus) === []) {
                    $cobertas[$chave] = true;
                }
            }
        }

        return $cobertas;
    }

    /** @return array<string, array{fontes: list<string>, essenciais: list<string>}> */
    public function produtos(): array
    {
        $catalogo = $this->catalogo->paraComporDependencias();
        $essencial = new ComposicaoEssencial($catalogo);
        $imovel = new ComposicaoImovel($essencial, $catalogo);
        $bens = new ComposicaoBens($catalogo, app(PesquisaPreviaBensFonte::class));
        $inquilino = new ComposicaoInquilino($catalogo, $essencial);
        // Manter a dependência explícita mesmo se a consulta nacional estiver indisponível.
        $protestos = ComposicaoEssencial::fontesProtestos();

        $produtos = [];
        foreach (ComposicaoImovel::MODOS as $modo) {
            // São as travas comuns do produto. Um TJ cível só é indispensável na UF dele.
            $essenciais = match ($modo) {
                'escritura' => ['registradores_certidao', ...ComposicaoImovel::ESCRITURA_VENDEDOR],
                'vigia' => [ComposicaoImovel::MATRICULA, ComposicaoImovel::PROTESTOS_VIGIA],
                default => [ComposicaoImovel::MATRICULA],
            };
            // A CND federal do kit só é pedida de vendedor PJ: fora, ela trava só esse vendedor.
            $porPessoa = $modo === 'escritura'
                ? ['PF' => $essenciais, 'PJ' => [...$essenciais, ComposicaoImovel::ESCRITURA_VENDEDOR_PJ]]
                : null;
            $fontes = [];
            foreach (self::TIPOS as $tipo) {
                foreach (ComposicaoEssencial::UFS as $uf) {
                    array_push($fontes, ...array_merge(...array_values($imovel->pessoa($modo, $tipo, $uf, null, ComposicaoImovel::dadosCompletosKit()))));
                }
            }
            $fontes = match ($modo) {
                'terra' => [...$fontes, ...ComposicaoImovel::VENDEDOR_TERRA, ...$protestos, ComposicaoImovel::MAPA_TERRA, ComposicaoImovel::CAFIR, ComposicaoImovel::CCIR],
                'arrendar' => [...$fontes, ComposicaoImovel::MAPA_TERRA, ComposicaoImovel::CCIR,
                    ...($this->registry->get(ComposicaoImovel::VINCULOS_RURAIS) !== null ? [ComposicaoImovel::VINCULOS_RURAIS] : [])],
                'garantia' => [...$fontes, ...ComposicaoImovel::PROPRIETARIO_GARANTIA, ComposicaoImovel::MAPA_TERRA, ComposicaoImovel::CCIR],
                'compra' => [...$fontes, ComposicaoImovel::IPTU, ComposicaoImovel::CIB, ...$protestos, ...(array) config('relatorios.imovel.prefeitura_sp', [])],
                'anunciar' => [...$fontes, ComposicaoImovel::IPTU, ComposicaoImovel::CIB, ...(array) config('relatorios.imovel.prefeitura_sp', [])],
                'escritura' => [...$fontes, ComposicaoImovel::IPTU, ComposicaoImovel::CIB, ...$imovel->imovelEscritura()],
                // Meu imóvel está regular? (22/12/2026): matrícula, IPTU e CIB; o CIB fora do ar não trava o relatório.
                'regular' => [...$fontes, ComposicaoImovel::IPTU, ComposicaoImovel::CIB],
                default => $fontes,
            };
            $produtos['relatorio-imovel:'.$modo] = $this->produto($fontes, $essenciais, $porPessoa);
        }

        $identificacaoPf = array_filter([...$essencial->identificacao('PF'), ...$essencial->confirmacaoPf(), $essencial->buscaPorNome()]);
        $fontesBens = [...$identificacaoPf, ...$bens->empresas(), ...$bens->detalhesSigef()];
        $fontesInquilino = [...$identificacaoPf, ...$protestos, ComposicaoImovel::MATRICULA];
        foreach (self::TIPOS as $tipo) {
            array_push($fontesBens, ...$essencial->identificacao($tipo), ...array_merge(...array_values($bens->patrimonio($tipo, ComposicaoEssencial::UFS))));
            array_push($fontesInquilino, ...$inquilino->todasDoPedido($tipo, ComposicaoEssencial::UFS));
        }
        // CNPJ sem cadastro na Receita encerra a busca de bens. A identificação PF pode prosseguir.
        $produtos['relatorio-bens'] = $this->produto($fontesBens, [], ['PF' => [], 'PJ' => ['cadastro']]);
        $produtos['relatorio-inquilino'] = $this->produto($fontesInquilino, []);

        $diretos = DocumentosApi::DOCS + [
            DocumentosApi::NACIONAL => DocumentosApi::DOCS['pesquisa-previa'],
            'cadeia' => RegistradoresCadeiaDominialFonte::CHAVE,
            'pesquisa-qualificada' => PesquisaQualificada::TIPO,
            'monitor-registral' => MonitorRegistral::TIPO,
            'protocolo-eletronico' => EProtocolo::TIPO,
        ];
        foreach ($diretos as $doc => $fonte) {
            $produtos['documento:'.$doc] = $this->produto([], [$fonte]);
        }
        foreach (array_filter(CertidaoRiTipoPedido::tipos(), CertidoesRiTipo::aberta(...)) as $tipo) {
            $produtos['documento:certidao:'.$tipo] = $this->produto([], [$tipo]);
        }

        return $produtos + $this->documentosPessoa($catalogo, $essencial);
    }

    private function documentosPessoa(CatalogoFontesAvulsas $catalogo, ComposicaoEssencial $essencial): array
    {
        $pessoa = new DocumentosPessoaApi($essencial, $catalogo, app(AlvoRelatorio::class), app(LoteRelatorio::class), app(LeitorResultados::class));
        $varredura = new ComposicaoVarreduraJudicial($this->registry, $catalogo, app(ElegibilidadeVarreduraJudicial::class));
        $nacional = app(EspecificacaoBuscaProcessualNacional::class);
        $produtos = [];
        foreach (DocumentosPessoaApi::DOCS as $doc) {
            if ($doc === DocumentosPessoaApi::EMPRESAS) {
                $produtos['documento:'.$doc] = $this->produto(['participacao_societaria'], ['participacao_societaria']);

                continue;
            }
            if (in_array($doc, DocumentosPessoaApi::CREDITO, true)) {
                // Uma fonte por tipo de pessoa, e ela é a trava daquele tipo.
                $porPessoa = $doc === DocumentosPessoaApi::RENDA ? ['PF' => ['renda_presumida'], 'PJ' => []]
                    : ['PF' => ['credito_score_pf'], 'PJ' => ['credito_score_pj']];
                $produtos['documento:'.$doc] = $this->produto([], [], $porPessoa);

                continue;
            }
            if (DocumentosPessoaApi::localiza($doc)) {
                // `chaves()` devolve vazio com a fonte fora do ar, e aqui isso viraria "operacional". Todas são trava.
                $fontes = DocumentosPessoaApi::FONTES_LOCALIZAR[$doc];
                $produtos['documento:'.$doc] = $this->produto($fontes, $fontes);

                continue;
            }
            $fontes = [];
            foreach (self::TIPOS as $tipo) {
                if ($doc === DocumentosPessoaApi::NACIONAL) {
                    array_push($fontes, ...$pessoa->chaves($doc, $tipo, '', $nacional->fontesPrevistas($varredura, $tipo)));

                    continue;
                }
                foreach (ComposicaoEssencial::UFS as $uf) {
                    array_push($fontes, ...$pessoa->chaves($doc, $tipo, $uf));
                }
            }
            $fontes = array_values(array_unique($fontes));
            $produtos['documento:'.$doc] = $this->produto($fontes, count($fontes) === 1 ? $fontes : []);
        }

        return $produtos;
    }

    /**
     * `essenciais` é a união; `essenciais_por_pessoa` diz para quem cada trava vale (a mesma lista nos
     * dois tipos quando não depende da pessoa).
     *
     * @param  array{PF: list<string>, PJ: list<string>}|null  $porPessoa
     */
    private function produto(array $fontes, array $essenciais, ?array $porPessoa = null): array
    {
        $porPessoa ??= ['PF' => $essenciais, 'PJ' => $essenciais];
        $essenciais = array_values(array_unique([...$essenciais, ...$porPessoa['PF'], ...$porPessoa['PJ']]));
        $fontes = array_values(array_unique([...$fontes, ...$essenciais]));
        sort($fontes);

        return ['fontes' => $fontes, 'essenciais' => $essenciais, 'essenciais_por_pessoa' => $porPessoa];
    }
}
