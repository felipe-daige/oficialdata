<?php

namespace App\Support\Landing;

/**
 * Catálogo das páginas públicas por vertical (`/solucoes/{slug}`).
 *
 * **Fonte única** de slug, SEO, rótulo de navegação e resumo do hub. Rota, sitemap, header e o
 * card do hub leem daqui — foi assim que `VISOES`/`VISOES_LABEL` em `User` evitaram divergir ao
 * ganhar a imobiliária, e a landing tem o mesmo risco com quatro consumidores da mesma lista.
 *
 * `persona` casa com `User::PERSONAS`: o CTA da página manda `?persona=` para `/cadastro`, que
 * já valida contra aquela constante. Não é gate de compra — é empacotamento, igual à sidebar.
 */
final class VerticaisSolucoes
{
    /** @var list<string> */
    public const SLUGS = ['contadores', 'advogados', 'imobiliarias'];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'contadores' => [
                'slug' => 'contadores',
                'persona' => 'contador',
                'nav' => 'Para contadores',
                'card_titulo' => 'Escritórios contábeis',
                'card_resumo' => 'Escrituração que vira base navegável, apuração conferida por competência e a carteira de CNPJs vigiada sem ninguém abrir site de órgão.',
                'card_itens' => ['EFD ICMS/IPI e PIS/COFINS', 'BI e Resumo Fiscal', 'Score e monitoramento CNPJ', 'Crédito IBS/CBS', 'Clearance de NF-e'],
                'seo_title' => 'OficialData para Contadores | SPED, BI Fiscal, CNPJ e Reforma Tributária',
                'seo_description' => 'Importe EFD ICMS/IPI, EFD Contribuições e XML, feche a competência com Resumo Fiscal e BI, monitore a regularidade da carteira e estime o crédito IBS/CBS por fornecedor.',
                'og_title' => 'A escrituração que você já entrega, virando decisão — OficialData',
            ],
            'advogados' => [
                'slug' => 'advogados',
                'persona' => 'advogado',
                'nav' => 'Para advogados',
                'card_titulo' => 'Escritórios de advocacia',
                'card_resumo' => 'Consulte CPF/CNPJ, investigue vínculos e acompanhe processos. Prepare cálculos e relatórios, organize clientes e delegue tarefas com revisão e conversas da equipe.',
                'card_itens' => ['Busca processual por CPF/CNPJ', 'Monitoramento de movimentações', 'Vigilância da parte', 'Agenda de prazos e feed .ics', 'Cálculos judiciais e relatórios', 'Clientes, tarefas e chat da equipe'],
                'seo_title' => 'OficialData para Advogados | Monitoramento Processual, Prazos e Cálculos',
                'seo_description' => 'Sistema para advogados: consultas de CPF/CNPJ, investigação, monitoramento de processos, cálculos judiciais, relatórios, clientes, tarefas e conversas da equipe.',
                'og_title' => 'Processos, informação e rotina do advogado — OficialData',
            ],
            'imobiliarias' => [
                'slug' => 'imobiliarias',
                'persona' => 'imobiliaria',
                'nav' => 'Para imobiliárias',
                'card_titulo' => 'Imobiliárias',
                'card_resumo' => 'O risco que derruba uma escritura mora no CPF/CNPJ do vendedor. Levante o dossiê em minutos, com validade acompanhada até a assinatura.',
                'card_itens' => ['Due diligence do vendedor', 'Execução, protesto e insolvência', 'Imóvel rural e da União', 'Certidões com validade vigiada', 'Carteira e equipe'],
                'seo_title' => 'OficialData para Imobiliárias | Due Diligence do Vendedor e Certidões',
                'seo_description' => 'Levante em uma seleção as certidões que travam uma compra e venda: regularidade fiscal, execuções, protestos, falência e sanções do vendedor — com validade acompanhada e re-emissão em um clique.',
                'og_title' => 'A fraude à execução aparece antes da escritura — OficialData',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }
}
