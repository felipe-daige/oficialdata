<?php

namespace App\Services\Api;

use App\Services\Admin\ComercialParametroService;
use App\Support\Api\CatalogoGuiaApis;
use App\Support\Consultas\PrecoOnr;
use App\Support\HoraBr;
use App\Support\LogoPdf;
use App\Support\Marca;
use App\Support\PdfReport;

/**
 * Guia das APIs OficialData: o PDF CANÔNICO da API (Felipe, 28/11/2026). Substituiu o guia de
 * cartório (25/11) e a proposta em PDF: todas as APIs abertas, por área e por órgão, com a logo de
 * cada órgão, o preço, o capítulo de registro de imóveis e a integração. Material que o integrador
 * lê e repassa; por isso sem destinatário nem data de teste.
 *
 * Duas saídas do mesmo documento: com preço, e sem preço para o parceiro que revende (`semPrecos`
 * tira todo valor em R$ e as seções de contratação).
 *
 * 🔴 **Nenhum número na view**: a lista e os preços saem de {@see CatalogoGuiaApis} (catálogo de
 * specs + vitrine de preços), as taxas de cartório de `PrecoOnr`/`planos.integradores`, a cobertura
 * das specs do registro de imóveis.
 *
 * 🔴 **Custo = o que o CLIENTE paga** (emolumento + taxa). A execução do cartório não é citada
 * (Felipe, 25/11/2026); ela segue somada ao total estimado por UF e ao orçamento. Taxa é FIXA,
 * emolumento é ESTIMATIVA, e a view separa os dois.
 *
 * Gerado por `php artisan api:guia-pdf [--sem-precos]` e pela tela de materiais comerciais.
 */
final class GuiaApisPdf
{
    /** Fonte do RI Digital => slug da API, na ordem da cadeia. */
    public const SERVICOS = [
        'pesquisa_previa_bens' => 'pesquisa-previa-bens',
        'registradores_matricula' => 'visualizacao-matricula',
        'registradores_certidao' => 'certidao-inteiro-teor',
        'registradores_cadeia_dominial' => 'certidao-cadeia-dominial',
    ];

    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly PropostaApiPdf $proposta,
    ) {}

    /** @return array<string, mixed> */
    public function dados(bool $comPrecos = true): array
    {
        $secoes = CatalogoGuiaApis::secoes();
        $faixas = CatalogoGuiaApis::faixas($secoes);

        return $this->cartorio($comPrecos) + [
            'secoes' => $this->comGrupos($secoes),
            'faixas' => $faixas,
            'orgaos' => $this->orgaos($secoes),
            'totalApis' => array_sum(array_map(fn ($s) => count($s['apis']), $secoes)),
        ];
    }

    /** Nome do arquivo do dia, o mesmo no comando e na tela de materiais. */
    public static function arquivo(bool $comPrecos = true): string
    {
        return 'Guia-APIs-'.($comPrecos ? '' : 'sem-precos-').HoraBr::agora('Y-m-d').'.pdf';
    }

    public function render(bool $comPrecos = true): string
    {
        return PdfReport::render('api_docs.guia-apis-pdf', $this->dados($comPrecos))->output();
    }

    /**
     * Cada área com as APIs juntas por órgão (logo já embutida) e o preço PADRÃO da área: o par mais
     * comum, que o cabeçalho diz uma vez. A linha só mostra preço quando foge dele.
     *
     * @param  array<string, array{label: string, apis: list<array<string, mixed>>}>  $secoes
     * @return array<string, array<string, mixed>>
     */
    private function comGrupos(array $secoes): array
    {
        $out = [];
        foreach ($secoes as $chave => $secao) {
            $pares = [];
            foreach ($secao['apis'] as $api) {
                if (! $api['emolumento'] && ! $api['a_partir'] && $api['avulso'] !== null && $api['assinante'] !== null) {
                    $par = number_format((float) $api['avulso'], 2, '.', '').'|'.number_format((float) $api['assinante'], 2, '.', '');
                    $pares[$par] = ($pares[$par] ?? 0) + 1;
                }
            }
            arsort($pares);
            $padrao = null;
            if ($pares !== []) {
                [$avulso, $assinante] = array_map('floatval', explode('|', (string) array_key_first($pares)));
                $padrao = ['avulso' => $avulso, 'assinante' => $assinante];
            }

            $grupos = CatalogoGuiaApis::grupos($secao['apis']);
            $prefixo = $this->prefixoComum($grupos);
            foreach ($grupos as &$grupo) {
                $grupo['logo_pdf'] = LogoPdf::doArquivo($grupo['logo']);
                $grupo['local'] = self::local($grupo['nome']);
                foreach ($grupo['apis'] as &$api) {
                    if ($prefixo !== null) {
                        $resto = trim(mb_substr($api['nome_curto'], mb_strlen($prefixo)), ' ()');
                        $api['nome_curto'] = mb_strtoupper(mb_substr($resto, 0, 1)).mb_substr($resto, 1);
                    }
                    $api['no_padrao'] = $padrao !== null && ! $api['emolumento'] && ! $api['a_partir']
                        && abs((float) $api['avulso'] - $padrao['avulso']) < 0.005
                        && abs((float) $api['assinante'] - $padrao['assinante']) < 0.005;
                }
                unset($api);
            }
            unset($grupo);

            $out[$chave] = $secao + ['grupos' => $grupos, 'padrao' => $padrao];
        }

        return $out;
    }

    /**
     * Ao lado da sigla e da logo, o tribunal se identifica pelo lugar: "TJRN, Rio Grande do Norte",
     * "TRF3, 3ª Região". Os outros órgãos seguem com o nome inteiro.
     */
    private static function local(string $nome): string
    {
        return (string) preg_replace(
            ['/^Tribunal de Justiça (?:do Estado )?(?:de |do |da |dos )?/u', '/^Tribunal Regional Federal da /u'],
            ['', ''],
            $nome,
        );
    }

    /**
     * "Processos judiciais: " quando TODAS as consultas da área começam assim: o cabeçalho da área
     * já diz, e a linha fica "1º grau". Área com nomes diferentes não perde nada.
     *
     * @param  list<array{apis: list<array<string, mixed>>}>  $grupos
     */
    private function prefixoComum(array $grupos): ?string
    {
        $nomes = array_merge(...array_map(fn ($g) => array_column($g['apis'], 'nome_curto'), $grupos));
        if (count($nomes) < 2 || ! preg_match('/^[^:]{3,40}: /u', $nomes[0], $m)) {
            return null;
        }
        foreach ($nomes as $nome) {
            if (! str_starts_with($nome, $m[0]) || mb_strlen($nome) <= mb_strlen($m[0])) {
                return null;
            }
        }

        return $m[0];
    }

    /**
     * Os órgãos de onde os dados saem, um por sigla, para a página de abertura. TRFs que dividem a
     * marca da Justiça Federal entram um a um; cada Fazenda estadual leva a logo do estado.
     *
     * @param  array<string, array{label: string, apis: list<array<string, mixed>>}>  $secoes
     * @return list<array{sigla: string, logo: string}>
     */
    private function orgaos(array $secoes): array
    {
        $vistos = [];
        foreach ($secoes as $secao) {
            foreach ($secao['apis'] as $api) {
                $logo = LogoPdf::doArquivo($api['logo']);
                if ($logo === null) {
                    continue;
                }
                $rotulo = (string) ($api['sigla'] ?? preg_replace('/ do Brasil$/u', '', (string) $api['orgao']));
                $vistos[$rotulo] ??= ['sigla' => $rotulo, 'logo' => $logo];
            }
        }
        $orgaos = array_values($vistos);
        usort($orgaos, fn ($a, $b) => strcoll($a['sigla'], $b['sigla']));

        return $orgaos;
    }

    /**
     * Capítulo do registro de imóveis: serviços, taxas, Integrador, cobertura por UF e limites.
     *
     * @return array<string, mixed>
     */
    private function cartorio(bool $comPrecos): array
    {
        $execucao = (float) app(ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48);
        $previaSpec = $this->catalogo->porSlug('pesquisa-previa-bens');
        $documentos = $this->proposta->documentosOnr($execucao);
        $comparativo = $this->proposta->comparativo();

        $servicos = [];
        foreach (self::SERVICOS as $chave => $slug) {
            $spec = $this->catalogo->porSlug($slug);
            if ($spec === null || ! $spec->integravel()) {
                continue;
            }
            $servicos[$chave] = [
                'slug' => $slug,
                'nome' => $spec->nome(),
                'beta' => $spec->estado() === 'beta',
                'limites' => $spec->limites(),
            ];
        }

        $previa = (array) ($previaSpec?->precos() ?? []);
        ksort($previa);

        return [
            'comPrecos' => $comPrecos,
            'hoje' => HoraBr::agora('d/m/Y'),
            'base' => preg_replace('#^https?://#', '', Marca::urlApi()),
            'email' => Marca::emailSuporte(),
            'servicos' => $servicos,
            'taxas' => PrecoOnr::taxasAvulsasApi() + [PrecoOnr::CADEIA => PrecoOnr::taxaAvulsaApi(PrecoOnr::CADEIA)],
            'integrador' => [
                'mensal' => $comparativo['mensal'],
                'taxas' => (array) config('planos.integradores.integrador.taxas', []),
                'desconto_minimo' => $comparativo['desconto_minimo'],
                'linhas' => $comparativo['linhas'],
            ],
            'cobertura' => $this->cobertura($previa, $documentos),
            'coberturaPrevia' => $previaSpec !== null && method_exists($previaSpec, 'cobertura') ? (array) $previaSpec->cobertura() : [],
            'limites' => [
                'por_token' => (int) config('api.rate_limit.por_minuto', 60),
                'por_conta' => (int) config('api.rate_limit.por_conta_minuto', 120),
                'em_voo_conta' => (int) config('api.em_voo.por_conta', 5),
                'janela_matricula_dias' => (int) config('consultas.registradores.janela_bloqueio_dias', 7),
            ],
        ];
    }

    /**
     * Por UF: o que atende e o preço "desde" (avulso). `null` = não vendido naquele estado. No
     * inteiro teor, AC, CE, MA e RR não têm preço publicado pelo cartório (só depois do pedido) e o
     * motor recusa vender sem preço; por isso "Indisponível", nunca "sob orçamento".
     *
     * @param  array<string, ?float>  $previa
     * @param  list<array<string, mixed>>  $documentos
     * @return array<string, array{previa: ?float, matricula: ?float, certidao: ?float}>
     */
    private function cobertura(array $previa, array $documentos): array
    {
        $porServico = array_column($documentos, 'referencias', 'chave');
        $ufs = array_unique([...array_keys($previa), ...array_keys($porServico['registradores_matricula'] ?? [])]);
        sort($ufs);

        $out = [];
        foreach ($ufs as $uf) {
            $out[$uf] = [
                'previa' => isset($previa[$uf]) && is_numeric($previa[$uf]) ? (float) $previa[$uf] : null,
                'matricula' => $porServico['registradores_matricula'][$uf]['desde'] ?? null,
                'certidao' => $porServico['registradores_certidao'][$uf]['desde'] ?? null,
            ];
        }

        return $out;
    }
}
