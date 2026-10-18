<?php

namespace App\Services\Api;

use App\Models\SubscriptionPlan;
use App\Services\Admin\ComercialParametroService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\EmolumentosOnr;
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
    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly CatalogoFontesAvulsas $fontes,
    ) {}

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
            'taxasApi' => (array) config('api.onr_taxas', []),
            'taxasPiloto' => (array) config('api.onr_taxas_piloto', []),
            'taxasTela' => (array) config('planos.onr.taxas', []),
            'previa' => $previa,
            'documentos' => $this->documentosOnr($execucao),
            'planos' => $this->planos(),
            'certidoes' => $this->certidoes(),
            'depositoMinimo' => (float) config('api.deposito_minimo', 500),
            'limites' => [
                'por_token' => (int) config('api.rate_limit.por_minuto', 60),
                'por_conta' => (int) config('api.rate_limit.por_conta_minuto', 120),
                'em_voo_conta' => (int) config('api.em_voo.por_conta', 5),
                'em_voo_total' => (int) config('api.em_voo.global', 15),
                'idempotencia_h' => (int) config('api.idempotencia.janela_horas', 24),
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
     * Visualização e inteiro teor: mínimo e máximo de emolumento medidos por UF e o preço "desde"
     * com a taxa da API — a mesma conta de `DocsController::precosPdf`.
     *
     * @return list<array{nome: string, slug: string, chave: string, medidoAte: ?string, referencias: array<string, array{minimo: ?float, maximo: ?float, desde: ?float}>}>
     */
    private function documentosOnr(float $execucao): array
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
            'nome' => (string) ($coluna['nome'] ?? ''),
            'preco_mes' => (float) ($coluna['preco_mes'] ?? 0),
            'publico' => (string) ($coluna['publico'] ?? ''),
            'resumo' => array_values(array_map(
                fn ($item) => implode('', MatrizPlanos::fraseItem($item[0], (string) $item[1])),
                array_filter(MatrizPlanos::itensCard($coluna), fn ($item) => in_array($item[0], [
                    'Alertas por OAB', 'Processos por OAB ilimitados', 'Consultas ordinárias',
                    'Partes · semanal', 'Extras e relatórios', 'Extraordinárias e excedentes',
                    'Relatório Essencial', 'Relatório Completo',
                ], true)),
            )),
            // A oferta Empresarial é negociada: o card sintético não é o plano efetivo da conta.
            'api' => ($coluna['codigo'] ?? '') === 'empresarial' ? null : (bool) ($capabilities['api_tokens'] ?? false),
        ];
    }

    /**
     * Certidões cível e criminal selecionáveis no catálogo, agrupadas por órgão, com o menor
     * preço de tela sem plano. Na API não há endpoint de certidão: a peça as apresenta como
     * disponíveis na plataforma.
     *
     * @return list<array{tribunal: string, itens: list<string>, desde: ?float}>
     */
    private function certidoes(): array
    {
        $grupos = [];
        $selecionadas = [];

        foreach (['PF', 'PJ'] as $tipo) {
            foreach ($this->fontes->grupos($tipo) as $grupo) {
                foreach ((array) ($grupo['fontes'] ?? $grupo['itens'] ?? []) as $fonte) {
                    $chave = (string) ($fonte['chave'] ?? '');
                    $nome = (string) ($fonte['nome'] ?? $chave);

                    if ($chave === '' || ! str_starts_with($chave, 'certidao_')
                        || ! preg_match('/c[ií]vel|criminal/iu', $nome)
                        || ($fonte['selecionavel'] ?? false) !== true) {
                        continue;
                    }
                    $selecionadas[$chave]['nome'] = $nome;
                    $selecionadas[$chave]['tipos'][] = $tipo;
                }
            }
        }

        foreach ($selecionadas as $chave => $fonte) {
            $nome = $fonte['nome'];
            $tribunal = preg_match('/\b(TJ[A-Z]{2,3}|TRF\d|TRFs|MP[A-Z]{2}|STJ)\b/', $nome, $m) ? $m[1] : 'Outros';
            $rotulo = trim((string) preg_replace(
                ['/^Certid[ãa]o( de)?\s*/iu', '/\b'.preg_quote($tribunal, '/').'\b,?\s*/u', '/\(\s*\)/u', '/,\s*(PF|PJ)\b/u'],
                ['', '', '', ''], $nome,
            ), ' —-·');
            $grupos[$tribunal]['itens'][] = $rotulo.' · '.implode('/', array_unique($fonte['tipos']));
            $grupos[$tribunal]['precos'][] = $this->fontes->precoDe($chave, [], null);
        }

        ksort($grupos);
        $out = [];
        foreach ($grupos as $tribunal => $dados) {
            $precos = array_filter($dados['precos'], fn ($v) => is_numeric($v) && $v > 0);
            $out[] = [
                'tribunal' => $tribunal === 'TRFs' ? 'Justiça Federal (todos os TRFs)' : $tribunal,
                'itens' => array_values(array_unique($dados['itens'])),
                'desde' => $precos === [] ? null : (float) min($precos),
            ];
        }

        return $out;
    }
}
