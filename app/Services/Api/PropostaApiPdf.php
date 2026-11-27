<?php

namespace App\Services\Api;

use App\Models\SubscriptionPlan;
use App\Services\Admin\ComercialParametroService;
use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Support\Api\CatalogoGuiaApis;
use App\Support\Api\CategoriaApi;
use App\Support\Consultas\PrecoOnr;
use App\Support\DataBr;
use App\Support\HoraBr;
use App\Support\Marca;
use App\Support\PdfReport;
use App\Support\Planos\MatrizPlanos;

/**
 * Proposta específica da API (2026-10-14): imóveis, certidões, planos e limites.
 * O portfólio comercial consolidado é gerado por Comercial\PortfolioComercialPdf (15/10/2026).
 *
 * 🔴 **Nenhum número é digitado na view.** Taxas, preços por UF, planos, limites e regra de acesso
 * saem do sistema na hora de gerar — o material do Marvin (10/10) envelheceu em quatro dias porque
 * era HTML feito à mão. Planos vêm da `MatrizPlanos` filtrados por `planos.escada`: a escada é a
 * vitrine pública, e plano ativo fora dela (ex.: os de investigação) não entra por acidente.
 *
 * Gerado por `php artisan api:proposta-pdf`. A tabela pública de preços da API
 * (`DocsController::precosPdf`) continua sendo outra peça.
 */
final class PropostaApiPdf
{
    public function __construct(private readonly CatalogoApisProprias $catalogo) {}

    /** @return array<string, mixed> */
    public function dados(?string $para = null, ?string $testeAte = null): array
    {
        $execucao = (float) app(ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48);

        $previa = array_filter(
            (array) ($this->catalogo->porSlug('pesquisa-previa-bens')?->precos() ?? []),
            fn ($valor) => is_numeric($valor) && $valor > 0,
        );
        ksort($previa);

        return [
            'para' => $para !== null && trim($para) !== '' ? trim($para) : null,
            'testeAte' => $testeAte !== null ? DataBr::formatar($testeAte) : null,
            'hoje' => HoraBr::agora('d/m/Y'),
            'base' => Marca::urlApi(),
            'site' => rtrim((string) config('app.url'), '/'),
            'email' => Marca::emailSuporte(),
            'execucao' => $execucao,
            'taxasApi' => \App\Support\Consultas\PrecoOnr::taxasAvulsasApi(),
            'taxasTela' => (array) config('planos.onr.taxas', []),
            'previa' => $previa,
            'documentos' => $this->documentosOnr($execucao),
            'comparativo' => $this->comparativo(),
            'planos' => $this->planos(),
            'familias' => $this->familias(),
            'depositoMinimo' => (float) config('api.deposito_minimo', 500),
            'limites' => [
                'por_token' => (int) config('api.rate_limit.por_minuto', 60),
                'por_conta' => (int) config('api.rate_limit.por_conta_minuto', 120),
                'em_voo_conta' => (int) config('api.em_voo.por_conta', 5),
                'em_voo_total' => (int) config('api.em_voo.global', 15),
                'tokens' => (int) config('api.tokens.maximo_por_conta', 20),
                'janela_matricula_dias' => (int) config('consultas.registradores.janela_bloqueio_dias', 7),
            ],
        ];
    }

    public function render(?string $para = null, ?string $testeAte = null): string
    {
        return PdfReport::render('api_docs.proposta-pdf', $this->dados($para, $testeAte))->output();
    }

    /**
     * Avulso × Integrador × Escritório, e em quantos pedidos por mês a assinatura se paga.
     *
     * 🔴 Pedido do Felipe em 31/10/2026: a proposta mostrava "Desde R$ 24,93" — emolumento somado à
     * taxa — e o número ASSUSTAVA, porque o leitor não sabia que a maior parte dele é repasse ao
     * cartório fixado por lei. A ênfase passa para o que NÓS cobramos, e o emolumento fica dito à
     * parte. Esta seção existe para responder "por que assinar": a mesma taxa do Escritório (R$ 297)
     * por R$ 97, e o ponto em que a mensalidade se paga sozinha.
     *
     * O equilíbrio é `mensalidade / (taxa avulsa − taxa do plano)`, arredondado para cima: abaixo
     * dele o avulso é mais barato, e dizer o contrário seria vender mal. Derivado da config.
     *
     * @return array{mensal: float, escritorio_mensal: float, economia_mensal_escritorio: float, desconto_mensal_escritorio: int, desconto_minimo: int, desconto_maximo: int, linhas: list<array{chave: string, nome: string, avulso: float, plano: float, escritorio: float, desconto_percentual: int, equilibrio: ?int}>}
     */
    public function comparativo(): array
    {
        $mensal = (float) config('planos.integradores.integrador.mensal', 0) / 100;
        $nomes = [
            'pesquisa_previa_bens' => 'Pesquisa Prévia',
            'registradores_matricula' => 'Visualização de Matrícula',
            'registradores_certidao' => 'Certidão de Inteiro Teor',
        ];

        $linhas = [];
        foreach ($nomes as $chave => $nome) {
            $avulso = \App\Support\Consultas\PrecoOnr::taxaAvulsaApi($chave);
            $plano = (float) config("planos.integradores.integrador.taxas.{$chave}", 0);
            $economia = $avulso - $plano;
            $linhas[] = [
                'chave' => $chave,
                'nome' => $nome,
                'avulso' => $avulso,
                'plano' => $plano,
                'escritorio' => (float) config("planos.onr.taxas_por_degrau.escritorio.{$chave}", 0),
                'desconto_percentual' => $avulso > 0 ? (int) floor(max(0, $economia) / $avulso * 100) : 0,
                'equilibrio' => $economia > 0 && $mensal > 0 ? (int) ceil($mensal / $economia) : null,
            ];
        }

        // O preço do Escritório vem do BANCO, não da config: é lá que o admin ajusta plano
        // (`/app/admin/planos`), e a proposta não pode anunciar um valor que a vitrine desmente.
        $escritorio = (float) (SubscriptionPlan::where('codigo', 'escritorio')
            ->value('preco_mensal_centavos') ?? 0) / 100;

        $descontos = array_column($linhas, 'desconto_percentual');

        return [
            'mensal' => $mensal,
            'escritorio_mensal' => $escritorio,
            'economia_mensal_escritorio' => max(0, round($escritorio - $mensal, 2)),
            'desconto_mensal_escritorio' => $escritorio > 0 ? (int) floor(max(0, $escritorio - $mensal) / $escritorio * 100) : 0,
            'desconto_minimo' => min($descontos),
            'desconto_maximo' => max($descontos),
            'linhas' => $linhas,
        ];
    }

    /**
     * Visualização e inteiro teor: mínimo e máximo de emolumento medidos por UF e o preço "desde"
     * com a taxa da API — a mesma conta de `DocsController::precosPdf`.
     *
     * @return list<array{nome: string, slug: string, chave: string, medidoAte: ?string, referencias: array<string, array{minimo: ?float, maximo: ?float, desde: ?float}>}>
     */
    public function documentosOnr(float $execucao): array
    {
        $ufs = EmolumentosOnr::ufs();
        $datas = array_filter(array_column($ufs, 'medido_em'));
        $out = [];

        foreach ([
            'visualizacao' => ['Visualização de Matrícula', 'visualizacao-matricula', 'registradores_matricula'],
            'certidao' => ['Certidão de Inteiro Teor', 'certidao-inteiro-teor', 'registradores_certidao'],
        ] as $servico => [$nome, $slug, $chave]) {
            $referencias = [];
            foreach ($ufs as $uf => $dados) {
                $valores = array_filter(array_column($dados['municipios'] ?? [], $servico), fn ($v) => is_numeric($v) && $v > 0);
                $minimo = $valores === [] ? null : (float) min($valores);
                $referencias[$uf] = [
                    'minimo' => $minimo,
                    'maximo' => $valores === [] ? null : (float) max($valores),
                    'desde' => $minimo === null ? null : PrecoOnr::detalhar($chave, $minimo, $execucao, ['canal' => 'api'])['total'],
                ];
            }
            ksort($referencias);

            $out[] = [
                'nome' => $nome,
                'slug' => $slug,
                'chave' => $chave,
                'medidoAte' => $datas === [] ? null : DataBr::formatar(max($datas)),
                'referencias' => $referencias,
            ];
        }

        return $out;
    }

    /**
     * Gratuito + a escada pública (`planos.escada`) + Empresarial. Leitura apenas: a matriz é
     * autoridade dos planos e muda sem esta classe saber.
     *
     * @return list<array{nome: string, preco_mes: float, publico: string, resumo: list<string>, api: ?bool}>
     */
    private function planos(): array
    {
        $colunas = MatrizPlanos::colunas(SubscriptionPlan::allActive());
        $out = [];

        foreach (array_merge(['free'], array_keys((array) config('planos.escada', []))) as $codigo) {
            if (isset($colunas[$codigo])) {
                $out[] = $this->linhaPlano($colunas[$codigo]);
            }
        }

        $empresarial = MatrizPlanos::colunaEmpresarial();
        if (($empresarial['preco_mes'] ?? 0) > 0) {
            $out[] = $this->linhaPlano($empresarial);
        }

        return $out;
    }

    /** @param  array<string, mixed>  $coluna */
    private function linhaPlano(array $coluna): array
    {
        $capabilities = (array) (data_get($coluna, 'plano.capabilities') ?? []);

        return [
            'codigo' => (string) ($coluna['codigo'] ?? ''),
            'nome' => (string) ($coluna['nome'] ?? ''),
            'preco_mes' => (float) ($coluna['preco_mes'] ?? 0),
            'publico' => (string) ($coluna['publico'] ?? ''),
            'destaque' => (bool) ($coluna['is_recomendado'] ?? false),
            // O Empresarial tem `valores` herdados do Comercial na matriz sintética. As cotas
            // desta oferta vêm de suas próprias capabilities, nunca daquele array de apoio.
            'beneficios' => [
                'consultas' => isset($capabilities['consultas_inclusas_mes']) ? (int) $capabilities['consultas_inclusas_mes'] : null,
                'processos' => (int) ($capabilities['processos_monitorados_inclusos'] ?? 0),
                'oabs' => (int) ($capabilities['oabs_monitoradas'] ?? 0),
                'buscas' => (int) ($capabilities['partes_inclusas'] ?? 0),
                'extras' => MatrizPlanos::cobrancaConsultas($capabilities),
                'relatorios' => implode(' + ', array_filter([
                    ($capabilities['relatorios_essencial_inclusos_mes'] ?? 0) > 0 ? $capabilities['relatorios_essencial_inclusos_mes'].' Essencial' : null,
                    ($capabilities['relatorios_completo_inclusos_mes'] ?? 0) > 0 ? $capabilities['relatorios_completo_inclusos_mes'].' Completo' : null,
                ])) ?: '-',
            ],
            'resumo' => array_values(array_map(
                fn ($item) => implode('', MatrizPlanos::fraseItem($item[0], (string) $item[1])),
                array_filter(MatrizPlanos::itensCard($coluna), fn ($item) => in_array($item[0], [
                    'Alertas por OAB', 'Processos por OAB ilimitados', 'Consultas ordinárias', 'Processos acompanhados',
                    'Partes · semanal', 'Extras e relatórios', 'Extraordinárias e excedentes',
                    'Relatório Essencial', 'Relatório Completo',
                ], true)),
            )),
            // A oferta Empresarial é negociada: o card sintético não é o plano efetivo da conta.
            'api' => ($coluna['codigo'] ?? '') === 'empresarial' ? null : (bool) ($capabilities['api_tokens'] ?? false),
        ];
    }

    /**
     * As outras famílias de API abertas (fora o registro de imóveis, que a proposta já detalha),
     * com o preço "desde" nos dois degraus. Lida de {@see CatalogoGuiaApis}: API aberta amanhã
     * entra sozinha. Substituiu a lista "em desenvolvimento" de 31/10, que envelheceu quando as
     * certidões e os processos abriram (21 a 24/11).
     *
     * @return list<array{label: string, total: int, avulso: ?float, assinante: ?float}>
     */
    private function familias(): array
    {
        $out = [];
        foreach (CatalogoGuiaApis::secoes() as $chave => $secao) {
            if ($chave === CategoriaApi::DESTAQUE) {
                continue;
            }
            $avulsos = array_filter(array_column($secao['apis'], 'avulso'), 'is_numeric');
            $assinantes = array_filter(array_column($secao['apis'], 'assinante'), 'is_numeric');
            $out[] = [
                'label' => $secao['label'],
                'total' => count($secao['apis']),
                'avulso' => $avulsos === [] ? null : (float) min($avulsos),
                'assinante' => $assinantes === [] ? null : (float) min($assinantes),
            ];
        }

        return $out;
    }
}
