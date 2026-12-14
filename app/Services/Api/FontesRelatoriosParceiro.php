<?php

namespace App\Services\Api;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido;
use App\Services\Consultas\Cartorio\EProtocolo;
use App\Services\Consultas\Cartorio\MonitorRegistral;
use App\Services\Consultas\Cartorio\PesquisaQualificada;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte;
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

    /** @return array<string, array{fontes: list<string>, essenciais: list<string>}> */
    public function produtos(): array
    {
        $catalogo = $this->catalogo->paraComporDependencias();
        $essencial = new ComposicaoEssencial($catalogo);
        $imovel = new ComposicaoImovel($essencial, $catalogo);
        $bens = new ComposicaoBens($catalogo, app(PesquisaPreviaBensFonte::class));
        $inquilino = new ComposicaoInquilino($catalogo, $essencial);
        $reservasProtestos = (array) config('relatorios.composicao.protestos', []);

        $produtos = [];
        foreach (ComposicaoImovel::MODOS as $modo) {
            // São as travas comuns do produto. Um TJ cível só é indispensável na UF dele.
            $essenciais = match ($modo) {
                'escritura' => ['registradores_certidao', ...ComposicaoImovel::ESCRITURA_VENDEDOR, ComposicaoImovel::ESCRITURA_VENDEDOR_PJ],
                'vigia' => [ComposicaoImovel::MATRICULA, ComposicaoImovel::PROTESTOS_VIGIA],
                default => [ComposicaoImovel::MATRICULA],
            };
            $fontes = [];
            foreach (self::TIPOS as $tipo) {
                foreach (ComposicaoEssencial::UFS as $uf) {
                    array_push($fontes, ...array_merge(...array_values($imovel->pessoa($modo, $tipo, $uf))));
                }
            }
            $fontes = match ($modo) {
                'compra' => [...$fontes, ComposicaoImovel::IPTU, ...$reservasProtestos, ...(array) config('relatorios.imovel.prefeitura_sp', [])],
                'anunciar' => [...$fontes, ComposicaoImovel::IPTU, ...(array) config('relatorios.imovel.prefeitura_sp', [])],
                'escritura' => [...$fontes, ComposicaoImovel::IPTU, ...$imovel->imovelEscritura()],
                default => $fontes,
            };
            $produtos['relatorio-imovel:'.$modo] = $this->produto($fontes, $essenciais);
        }

        $identificacaoPf = array_filter([...$essencial->identificacao('PF'), ...$essencial->confirmacaoPf(), $essencial->buscaPorNome()]);
        $fontesBens = [...$identificacaoPf, ...$bens->empresas(), ...$bens->detalhesSigef()];
        $fontesInquilino = [...$identificacaoPf, ...$reservasProtestos, ComposicaoImovel::MATRICULA];
        foreach (self::TIPOS as $tipo) {
            array_push($fontesBens, ...$essencial->identificacao($tipo), ...array_merge(...array_values($bens->patrimonio($tipo, ComposicaoEssencial::UFS))));
            array_push($fontesInquilino, ...$inquilino->todasDoPedido($tipo, ComposicaoEssencial::UFS));
        }
        // CNPJ sem cadastro na Receita encerra a busca de bens. A identificação PF pode prosseguir.
        $produtos['relatorio-bens'] = $this->produto($fontesBens, ['cadastro']);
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

    private function produto(array $fontes, array $essenciais): array
    {
        $fontes = array_values(array_unique([...$fontes, ...$essenciais]));
        sort($fontes);

        return compact('fontes', 'essenciais');
    }
}
