<?php

namespace App\Services\Api;

use App\Services\Admin\ComercialParametroService;
use App\Support\Consultas\PrecoOnr;
use App\Support\HoraBr;
use App\Support\Marca;
use App\Support\PdfReport;

/**
 * Guia das APIs de Registro de Imóveis (25/11/2026, pedido da Prognum): o material que o
 * integrador lê E repassa ao cliente dele. Por isso não leva destinatário, data de teste nem
 * comparação com planos da plataforma (isso é a {@see PropostaApiPdf}, peça de venda).
 *
 * 🔴 **Nenhum número digitado na view**, mesma regra da proposta: taxas, preço por UF, cobertura,
 * prazos medidos, leitura por IA e limites saem da configuração e das specs na hora de gerar. O
 * texto descreve o serviço; quem diz quanto custa e onde atende é o sistema.
 *
 * 🔴 **Custo = o que o CLIENTE paga** (emolumento + taxa + execução), nunca o nosso custo nem a
 * nossa margem. A versão `semPrecos` tira todo valor em R$ para o integrador que revende.
 *
 * Gerado por `php artisan api:guia-cartorio-pdf` (com `--sem-precos` para a cópia sem valores).
 */
final class GuiaCartorioApiPdf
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
            'execucao' => $execucao,
            'taxas' => PrecoOnr::taxasAvulsasApi(),
            'integrador' => [
                'mensal' => $comparativo['mensal'],
                'taxas' => (array) config('planos.integradores.integrador.taxas', []),
                'desconto_minimo' => $comparativo['desconto_minimo'],
                'linhas' => $comparativo['linhas'],
            ],
            'leitura' => [
                'ativa' => (bool) config('api.leitura_matricula.ativa', false),
                'avulso' => (float) config('api.leitura_matricula.preco_avulso', 0),
                'assinante' => (float) config('api.leitura_matricula.preco_assinante', 0),
            ],
            'exemplo' => $this->exemplo($documentos, $execucao),
            'cobertura' => $this->cobertura($previa, $documentos),
            'coberturaPrevia' => $previaSpec !== null && method_exists($previaSpec, 'cobertura') ? (array) $previaSpec->cobertura() : [],
            'medidoAte' => $documentos[0]['medidoAte'] ?? null,
            'limites' => [
                'por_token' => (int) config('api.rate_limit.por_minuto', 60),
                'por_conta' => (int) config('api.rate_limit.por_conta_minuto', 120),
                'em_voo_conta' => (int) config('api.em_voo.por_conta', 5),
                'janela_matricula_dias' => (int) config('consultas.registradores.janela_bloqueio_dias', 7),
            ],
        ];
    }

    public function render(bool $comPrecos = true): string
    {
        return PdfReport::render('api_docs.guia-cartorio-pdf', $this->dados($comPrecos))->output();
    }

    /**
     * Uma conta resolvida, com números reais: a visualização no estado de São Paulo, pelo menor
     * emolumento medido. Mesma conta do orçamento (`PrecoOnr::detalhar`, canal API, sem plano).
     *
     * @param  list<array<string, mixed>>  $documentos
     * @return ?array{uf: string, emolumento: float, taxa: float, execucao: float, total: float, integrador_taxa: float, integrador_total: float}
     */
    private function exemplo(array $documentos, float $execucao): ?array
    {
        $uf = 'SP';
        $emolumento = $documentos[0]['referencias'][$uf]['minimo'] ?? null;
        if ($emolumento === null) {
            return null;
        }
        $avulso = PrecoOnr::detalhar('registradores_matricula', (float) $emolumento, $execucao, ['canal' => 'api']);
        $taxaIntegrador = (float) config('planos.integradores.integrador.taxas.registradores_matricula', 0);

        return [
            'uf' => $uf,
            'emolumento' => (float) $avulso['emolumento'],
            'taxa' => (float) $avulso['taxa_servico'],
            'execucao' => (float) $avulso['custo_api'],
            'total' => (float) $avulso['total'],
            'integrador_taxa' => $taxaIntegrador,
            // Integrador: execução por nossa conta (`PrecoOnr::condicao`, `execucao_absorvida`).
            'integrador_total' => round((float) $avulso['emolumento'] + $taxaIntegrador, 2),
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
