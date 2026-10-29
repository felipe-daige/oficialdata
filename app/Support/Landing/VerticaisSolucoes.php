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
                // 🔴 Reposicionado em 28/10/2026: a rotina do escritório vem primeiro e o motor de
                // dados é o que a sustenta — a ordem inversa fazia a página ler como ferramenta de
                // consulta que também organiza o escritório. A HOME segue vendendo o motor, que é o
                // que as pessoas buscam; esta vertical é a peça de software de escritório.
                'card_titulo' => 'Escritórios de advocacia',
                'card_resumo' => 'A rotina do escritório — clientes, tarefas, prazos e conversas da equipe — com consulta às fontes oficiais, certidão, investigação, busca processual e cálculo por dentro, em vez de contratados à parte.',
                'card_itens' => ['Clientes, tarefas e chat da equipe', 'Agenda de prazos e feed .ics', 'Busca processual por CPF/CNPJ', 'Monitoramento e vigilância da parte', 'Certidões e investigação', 'Cálculos judiciais e relatórios'],
                'seo_title' => 'Sistema para Escritório de Advocacia | Rotina, Processos e Consultas — OficialData',
                'seo_description' => 'Sistema para escritório de advocacia: clientes, tarefas, prazos e chat da equipe, com busca processual, monitoramento, certidões, investigação, cálculos e relatórios na mesma conta.',
                'og_title' => 'O escritório inteiro, com o motor de dados por dentro — OficialData',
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
