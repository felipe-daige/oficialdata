<?php

namespace App\Support\Landing;

class BlogPostCatalog
{
    public static function all(): array
    {
        return [
            // Os dois primeiros conteúdos fora do eixo fiscal (28/10/2026). O catálogo tinha 22
            // artigos, todos para contador, enquanto a ordem de comunicação do produto é advogado,
            // depois imobiliária — quem busca "réu não localizado" ou "como analisar fiador" não
            // achava nada nosso. Ficam no tema `consultas` de propósito: cluster de dois artigos é
            // raso, e vale abrir um próprio quando houver uns quatro.
            [
                'slug' => 'reu-nao-localizado-o-que-fazer-antes-da-citacao-por-edital',
                'title' => 'Réu não localizado: o que fazer antes de pedir citação por edital',
                'excerpt' => 'O edital é o último recurso, não o atalho. Veja o que o juízo espera ver como tentativa de localização, e por que o pedido apressado volta indeferido ou é anulado depois.',
                'meta_description' => 'Réu não localizado: o que o art. 256 do CPC exige antes da citação por edital, o que conta como tentativa de localização e como instruir o pedido.',
                'categoria' => 'Advocacia',
                'tema' => 'consultas',
                'tags' => ['advocacia', 'citacao', 'localizacao', 'processo'],
                'data' => '2026-10-28',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.reu-nao-localizado-citacao-por-edital',
            ],
            [
                'slug' => 'inquilino-e-fiador-o-que-conferir-antes-de-assinar',
                'title' => 'Inquilino e fiador: o que conferir antes de assinar o contrato',
                'excerpt' => 'Capacidade de pagamento, patrimônio que a fiança realmente alcança e histórico processual — o que cada verificação prova, e o que ela não prova.',
                'meta_description' => 'O que conferir de inquilino e fiador antes da locação: capacidade de pagamento, penhorabilidade do imóvel do fiador, processos e validade das certidões.',
                'categoria' => 'Imobiliária',
                'tema' => 'consultas',
                'tags' => ['imobiliaria', 'locacao', 'fiador', 'analise-de-risco'],
                'data' => '2026-10-28',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.inquilino-e-fiador-o-que-conferir',
            ],
            [
                'slug' => 'efd-icms-ipi-x-efd-contribuicoes-diferencas-que-o-contador-precisa-dominar',
                'title' => 'EFD ICMS/IPI x EFD Contribuições: Diferenças que o Contador Precisa Dominar',
                'excerpt' => 'Entenda o que muda entre as duas obrigações, quais blocos concentram os dados mais sensíveis e onde os escritórios mais erram na revisão.',
                'meta_description' => 'Veja as diferenças entre EFD ICMS/IPI e EFD Contribuições, os blocos mais relevantes e os erros que mais afetam escritórios contábeis.',
                'categoria' => 'EFD',
                'tema' => 'efd',
                'tags' => ['efd', 'icms', 'pis-cofins', 'revisao'],
                'data' => '2026-04-13',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.efd-icms-ipi-vs-efd-contribuicoes',
                'serie' => 'Guia de EFD para Contadores',
                'featured' => true,
            ],
            [
                'slug' => 'o-que-e-efd-icms-ipi-para-contadores',
                'title' => 'O que é EFD ICMS/IPI para Contadores',
                'excerpt' => 'Veja o que compõe essa obrigação, por que ela pesa tanto na rotina do escritório e quais pontos exigem conferência mais cuidadosa.',
                'meta_description' => 'Entenda o que é a EFD ICMS/IPI, quais dados ela concentra e por que a revisão dessa obrigação exige critério técnico do contador.',
                'categoria' => 'EFD',
                'tema' => 'efd',
                'tags' => ['efd', 'icms', 'revisao'],
                'data' => '2026-04-13',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.o-que-e-efd-icms-ipi',
                'serie' => 'Guia de EFD para Contadores',
            ],
            [
                'slug' => 'o-que-e-efd-contribuicoes-e-como-revisar-sem-retrabalho',
                'title' => 'O que é EFD Contribuições e Como Revisar sem Retrabalho',
                'excerpt' => 'Entenda a função da obrigação, os pontos que mais afetam PIS e COFINS e como o escritório pode revisar com mais consistência.',
                'meta_description' => 'Saiba o que é a EFD Contribuições, o que revisar em PIS e COFINS e como reduzir retrabalho na conferência mensal.',
                'categoria' => 'EFD',
                'tema' => 'efd',
                'tags' => ['efd', 'pis-cofins', 'revisao'],
                'data' => '2026-04-13',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.o-que-e-efd-contribuicoes',
                'serie' => 'Guia de EFD para Contadores',
            ],
            [
                'slug' => 'checklist-de-revisao-da-efd-antes-da-entrega',
                'title' => 'Checklist de Revisão da EFD Antes da Entrega',
                'excerpt' => 'Um passo a passo direto para revisar cadastro, documentos, tributação e coerência dos valores antes de transmitir o arquivo.',
                'meta_description' => 'Use este checklist de revisão da EFD antes da entrega para reduzir erros cadastrais, divergências de documentos e inconsistências tributárias.',
                'categoria' => 'EFD',
                'tema' => 'efd',
                'tags' => ['efd', 'revisao', 'checklist'],
                'data' => '2026-04-13',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.checklist-revisao-efd',
                'serie' => 'Guia de EFD para Contadores',
            ],
            [
                'slug' => 'blocos-e-registros-da-efd-que-o-escritorio-deve-conferir',
                'title' => 'Blocos e Registros da EFD que o Escritório Deve Conferir',
                'excerpt' => 'Um guia prático para saber onde olhar primeiro na revisão e quais partes do arquivo merecem mais atenção da equipe contábil.',
                'meta_description' => 'Veja quais blocos e registros da EFD merecem mais atenção do escritório contábil para reduzir falhas e retrabalho na revisão.',
                'categoria' => 'EFD',
                'tema' => 'efd',
                'tags' => ['efd', 'blocos', 'revisao'],
                'data' => '2026-04-13',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.blocos-e-registros-efd',
                'serie' => 'Guia de EFD para Contadores',
            ],
            [
                'slug' => 'como-cruzar-efd-e-xml-para-encontrar-divergencias-fiscais',
                'title' => 'Como Cruzar EFD e XML para Encontrar Divergências Fiscais',
                'excerpt' => 'Aprenda a comparar documentos escriturados e XMLs para localizar notas faltantes, valores inconsistentes e operações classificadas de forma incorreta.',
                'meta_description' => 'Saiba como cruzar EFD e XML para localizar divergências fiscais, notas não escrituradas, CFOPs incoerentes e valores inconsistentes.',
                'categoria' => 'EFD',
                'tema' => 'efd',
                'tags' => ['efd', 'xml', 'nfe', 'clearance', 'revisao'],
                'data' => '2026-04-13',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.cruzar-efd-e-xml',
                'serie' => 'Guia de EFD para Contadores',
            ],
            [
                'slug' => 'erros-de-cfop-cst-e-ncm-que-viram-risco-para-o-cliente',
                'title' => 'Erros de CFOP, CST e NCM que Viram Risco para o Cliente',
                'excerpt' => 'Veja por que classificações erradas passam despercebidas no fechamento e acabam gerando glosa, retrabalho e questionamento fiscal.',
                'meta_description' => 'Entenda como erros de CFOP, CST e NCM geram risco fiscal, glosa de créditos e retrabalho para o escritório contábil.',
                'categoria' => 'EFD',
                'tema' => 'efd',
                'tags' => ['efd', 'cfop', 'cst', 'ncm', 'risco'],
                'data' => '2026-04-13',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.erros-cfop-cst-ncm',
                'serie' => 'Guia de EFD para Contadores',
            ],
            [
                'slug' => 'como-reduzir-erros-na-entrega-da-efd-no-escritorio-contabil',
                'title' => 'Como Reduzir Erros na Entrega da EFD no Escritório Contábil',
                'excerpt' => 'Veja quais falhas mais se repetem na operação e como transformar a revisão em um processo mais previsível e menos dependente da memória da equipe.',
                'meta_description' => 'Aprenda como reduzir erros na entrega da EFD com processo de revisão, padrão operacional e controle de exceções no escritório contábil.',
                'categoria' => 'EFD',
                'tema' => 'efd',
                'tags' => ['efd', 'revisao', 'processo'],
                'data' => '2026-04-13',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.reduzir-erros-entrega-efd',
                'serie' => 'Guia de EFD para Contadores',
            ],
            [
                'slug' => 'como-organizar-a-revisao-mensal-da-efd-por-cliente',
                'title' => 'Como Organizar a Revisão Mensal da EFD por Cliente',
                'excerpt' => 'Um roteiro prático para distribuir tarefas, registrar exceções e ganhar escala em carteiras com vários clientes.',
                'meta_description' => 'Veja como organizar a revisão mensal da EFD por cliente para ganhar escala, padronização e menos retrabalho no escritório.',
                'categoria' => 'EFD',
                'tema' => 'efd',
                'tags' => ['efd', 'revisao', 'processo', 'gestao'],
                'data' => '2026-04-13',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.revisao-mensal-efd-por-cliente',
                'serie' => 'Guia de EFD para Contadores',
            ],
            [
                'slug' => 'como-automatizar-a-analise-de-efd-no-escritorio-contabil',
                'title' => 'Como Automatizar a Análise de EFD no Escritório Contábil',
                'excerpt' => 'Descubra quais partes da rotina podem ser automatizadas sem perder critério técnico na revisão e no acompanhamento dos clientes.',
                'meta_description' => 'Veja como automatizar a análise de EFD no escritório contábil para reduzir horas operacionais e ganhar padrão na revisão fiscal.',
                'categoria' => 'Automação',
                'tema' => 'efd',
                'tags' => ['efd', 'automacao', 'processo'],
                'data' => '2026-04-13',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.automatizar-analise-efd',
                'serie' => 'Guia de EFD para Contadores',
            ],
            [
                'slug' => '5-riscos-fiscais-que-todo-contador-deveria-monitorar',
                'title' => '5 Riscos Fiscais que Todo Contador Deveria Monitorar',
                'excerpt' => 'Fornecedores irregulares, IE suspensa e certidões positivas: descubra os riscos que podem custar multas aos seus clientes e como monitorá-los automaticamente.',
                'meta_description' => 'Conheça os 5 principais riscos fiscais que contadores precisam monitorar: CNPJ irregular, IE suspensa, débitos fiscais/trabalhistas, Simples Nacional e divergências no SPED.',
                'categoria' => 'Compliance',
                'tema' => 'compliance',
                'tags' => ['compliance', 'risco', 'cnpj', 'monitoramento'],
                'data' => '2026-03-15',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.riscos-fiscais',
            ],
            [
                'slug' => 'importacao-sped-automatizada-economiza-horas',
                'title' => 'Como a Importação Automatizada de SPED Economiza Horas do Seu Escritório',
                'excerpt' => 'O processo manual de análise de SPED consome dias. Veja como a importação automática com extração de participantes e notas pode transformar sua rotina.',
                'meta_description' => 'Saiba como automatizar a importação de arquivos SPED EFD ICMS/IPI e PIS/COFINS para economizar horas de trabalho no seu escritório contábil.',
                'categoria' => 'Produtividade',
                'tema' => 'sped',
                'tags' => ['sped', 'automacao', 'importacao'],
                'data' => '2026-03-10',
                'tempo_leitura' => '5 min',
                'view' => 'landing_page.blog.posts.importacao-sped',
            ],
            [
                'slug' => 'fornecedor-irregular-como-identificar-antes-da-auditoria',
                'title' => 'Fornecedor Irregular: Como Identificar Antes da Auditoria',
                'excerpt' => 'Um fornecedor com CNPJ baixado ou com certidão positiva pode invalidar créditos tributários inteiros. Aprenda a identificar esses riscos antes que o fisco os encontre.',
                'meta_description' => 'Aprenda a identificar fornecedores irregulares antes da auditoria fiscal. Consulta CNPJ, SINTEGRA, CNDs e monitoramento contínuo para contadores.',
                'categoria' => 'Due Diligence',
                'tema' => 'compliance',
                'tags' => ['compliance', 'cnpj', 'due-diligence', 'risco'],
                'data' => '2026-03-05',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.fornecedor-irregular',
            ],

            // ===== Cluster Clearance NF-e =====
            [
                'slug' => 'clearance-nfe-o-que-e-e-por-que-importa',
                'title' => 'Clearance de NF-e: O que é e Por que Importa para o Escritório',
                'excerpt' => 'Entenda o que significa fazer clearance de notas fiscais e por que esse processo deixou de ser opcional para escritórios que revisam compras e vendas.',
                'meta_description' => 'Saiba o que é clearance de NF-e, como funciona a validação SEFAZ e por que escritórios contábeis precisam automatizar essa conferência.',
                'categoria' => 'Clearance',
                'tema' => 'clearance',
                'tags' => ['clearance', 'nfe', 'xml', 'sefaz', 'validacao'],
                'data' => '2026-04-14',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.clearance-nfe-o-que-e',
            ],
            [
                'slug' => 'como-identificar-notas-frias-e-canceladas',
                'title' => 'Como Identificar Notas Frias e Canceladas na Escrituração',
                'excerpt' => 'Notas canceladas ou sem autorização SEFAZ que entram na EFD geram glosa, multa e retrabalho. Veja como detectar esses casos em lote.',
                'meta_description' => 'Aprenda a identificar notas frias e canceladas na escrituração usando confronto com SEFAZ e bulk check de status de NF-e.',
                'categoria' => 'Clearance',
                'tema' => 'clearance',
                'tags' => ['clearance', 'nfe', 'sefaz', 'risco', 'validacao'],
                'data' => '2026-04-14',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.notas-frias-e-canceladas',
            ],
            [
                'slug' => 'confronto-xml-vs-efd-passo-a-passo',
                'title' => 'Confronto XML x EFD Passo a Passo para Encontrar Divergências',
                'excerpt' => 'Um roteiro operacional para comparar XMLs recebidos com o que foi escriturado — e transformar a diferença em trabalho útil de revisão.',
                'meta_description' => 'Passo a passo para confrontar XML e EFD, identificar notas faltantes e divergências de valores antes da transmissão.',
                'categoria' => 'Clearance',
                'tema' => 'clearance',
                'tags' => ['clearance', 'xml', 'efd', 'nfe', 'revisao'],
                'data' => '2026-04-14',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.confronto-xml-vs-efd',
            ],
            [
                'slug' => 'nfs-e-nacional-o-que-muda-para-o-escritorio',
                'title' => 'NFS-e Nacional: O que Muda para o Escritório Contábil',
                'excerpt' => 'Com o padrão nacional de NFS-e, o escritório passa a ter acesso padronizado ao documento fiscal de serviço. Veja o que isso abre em termos de revisão e cruzamento.',
                'meta_description' => 'Entenda as mudanças da NFS-e nacional, o impacto no processo do escritório contábil e os novos cruzamentos possíveis com a EFD Contribuições.',
                'categoria' => 'Clearance',
                'tema' => 'clearance',
                'tags' => ['clearance', 'nfse', 'servicos', 'municipal'],
                'data' => '2026-04-14',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.nfs-e-nacional',
            ],

            // ===== Cluster Consultas CNPJ =====
            [
                'slug' => 'como-validar-fornecedor-antes-de-escriturar',
                'title' => 'Como Validar um Fornecedor Antes de Escriturar',
                'excerpt' => 'Uma validação rápida no momento da escrituração evita crédito indevido e glosa lá na frente. Veja o que olhar e como automatizar.',
                'meta_description' => 'Como validar fornecedores antes de escriturar: situação cadastral, IE, certidões negativas (CND/CNDT/FGTS), Simples e monitoramento contínuo.',
                'categoria' => 'Consultas',
                'tema' => 'consultas',
                'tags' => ['consultas', 'cnpj', 'due-diligence', 'fornecedor', 'risco'],
                'data' => '2026-04-14',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.validar-fornecedor',
            ],
            [
                'slug' => 'score-de-risco-de-cnpj-como-interpretar',
                'title' => 'Score de Risco de CNPJ: Como Interpretar na Prática',
                'excerpt' => 'Um score agrega vários sinais — cadastral, fiscal, judicial. Veja como o escritório pode usá-lo como filtro na carteira sem virar refém do número.',
                'meta_description' => 'Entenda como funciona o score de risco de CNPJ, quais sinais ele agrega e como usar no dia a dia do escritório contábil.',
                'categoria' => 'Consultas',
                'tema' => 'consultas',
                'tags' => ['consultas', 'cnpj', 'score', 'risco', 'due-diligence'],
                'data' => '2026-04-14',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.score-de-risco-cnpj',
            ],
            [
                'slug' => 'cnd-federal-estadual-municipal-o-que-cada-uma-prova',
                'title' => 'CND Federal, Estadual e Municipal: O que Cada Uma Prova',
                'excerpt' => 'As três esferas têm CNDs independentes e cada uma prova uma coisa diferente. Veja o que pedir em cada situação e como organizar o monitoramento.',
                'meta_description' => 'Entenda a diferença entre CND Federal, Estadual e Municipal, o que cada uma prova e quando exigir de cliente ou fornecedor.',
                'categoria' => 'Consultas',
                'tema' => 'consultas',
                'tags' => ['consultas', 'cnd', 'certidao', 'federal', 'estadual', 'municipal'],
                'data' => '2026-04-14',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.cnd-federal-estadual-municipal',
            ],

            // ===== Cluster Compliance adicional =====
            [
                'slug' => 'auditoria-fiscal-digital-o-que-o-fisco-ja-cruza',
                'title' => 'Auditoria Fiscal Digital: O que o Fisco Já Cruza Sobre o Seu Cliente',
                'excerpt' => 'A auditoria eletrônica cruza EFD, NF-e, DCTFWeb e cadastro em segundos. Veja o que o escritório precisa antecipar para não ser surpreendido.',
                'meta_description' => 'Entenda como a auditoria fiscal digital cruza EFD, NF-e e outras obrigações — e o que o escritório contábil deve revisar antes do fisco.',
                'categoria' => 'Compliance',
                'tema' => 'compliance',
                'tags' => ['compliance', 'auditoria', 'fisco', 'sped', 'risco'],
                'data' => '2026-04-14',
                'tempo_leitura' => '7 min',
                'view' => 'landing_page.blog.posts.auditoria-fiscal-digital',
            ],
            [
                'slug' => 'lgpd-para-escritorios-contabeis-pontos-criticos',
                'title' => 'LGPD para Escritórios Contábeis: Pontos Críticos na Rotina',
                'excerpt' => 'O escritório trata dados sensíveis de pessoas físicas e jurídicas o tempo todo. Veja onde a LGPD aperta e o que ajustar no processo.',
                'meta_description' => 'LGPD aplicada a escritórios contábeis: bases legais, retenção de documentos, compartilhamento com clientes e fornecedores.',
                'categoria' => 'Compliance',
                'tema' => 'compliance',
                'tags' => ['compliance', 'lgpd', 'privacidade', 'processo'],
                'data' => '2026-04-14',
                'tempo_leitura' => '6 min',
                'view' => 'landing_page.blog.posts.lgpd-escritorios-contabeis',
            ],
        ];
    }

    public static function findBySlug(string $slug): ?array
    {
        foreach (self::all() as $post) {
            if ($post['slug'] === $slug) {
                return $post;
            }
        }

        return null;
    }

    public static function featuredSeriesPosts(): array
    {
        return array_values(array_filter(self::all(), fn (array $post) => isset($post['serie'])));
    }

    public static function postsByTopic(string $topic): array
    {
        return array_values(array_filter(self::all(), fn (array $post) => ($post['tema'] ?? null) === $topic));
    }

    public static function relatedPosts(array $post, int $limit = 4): array
    {
        return self::relatedByTags($post, $limit);
    }

    public static function relatedByTags(array $post, int $limit = 6): array
    {
        $postTags = $post['tags'] ?? [];
        $postTheme = $post['tema'] ?? null;
        $postSerie = $post['serie'] ?? null;

        $scored = [];
        foreach (self::all() as $candidate) {
            if ($candidate['slug'] === $post['slug']) {
                continue;
            }

            $candidateTags = $candidate['tags'] ?? [];
            $tagMatches = count(array_intersect($postTags, $candidateTags));
            $sameSerie = $postSerie && ($candidate['serie'] ?? null) === $postSerie;
            $sameTheme = $postTheme && ($candidate['tema'] ?? null) === $postTheme;

            $score = $tagMatches * 10 + ($sameSerie ? 5 : 0) + ($sameTheme ? 2 : 0);

            if ($score === 0) {
                continue;
            }

            $scored[] = ['post' => $candidate, 'score' => $score];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_map(fn ($item) => $item['post'], array_slice($scored, 0, $limit));
    }

    public static function topics(): array
    {
        $metadata = self::topicsMetadata();
        $out = [];
        foreach ($metadata as $slug => $meta) {
            $out[] = array_merge($meta, [
                'slug' => $slug,
                'count' => count(self::postsByTopic($slug)),
            ]);
        }

        return $out;
    }

    public static function findTopic(string $slug): ?array
    {
        $metadata = self::topicsMetadata();
        if (! isset($metadata[$slug])) {
            return null;
        }

        return array_merge($metadata[$slug], [
            'slug' => $slug,
            'count' => count(self::postsByTopic($slug)),
        ]);
    }

    private static function topicsMetadata(): array
    {
        return [
            'efd' => [
                'title' => 'EFD para Contadores',
                'short_title' => 'EFD',
                'description' => 'Guias, checklists e artigos práticos para revisar EFD com menos retrabalho e mais segurança.',
                'hero_eyebrow' => 'Área temática',
                'hero_description' => 'Cluster completo para escritórios contábeis: EFD ICMS/IPI, Contribuições, revisão mensal e cruzamento com XML.',
                'hero_checklist' => [
                    'Diferenças entre EFD ICMS/IPI e Contribuições',
                    'Checklists de revisão mensal',
                    'Cruzamento EFD × XML × classificação',
                    'Rotinas anti-retrabalho',
                ],
                'url' => '/conteudos/efd',
                'legacy_url' => '/blog/efd',
                'faqs' => [
                    ['q' => 'Qual é a diferença entre EFD ICMS/IPI e EFD Contribuições?', 'a' => 'A EFD ICMS/IPI concentra operações com mercadorias e apuração de ICMS e IPI. A EFD Contribuições foca em PIS, COFINS, receitas e créditos.'],
                    ['q' => 'Por que a EFD gera tanto retrabalho no escritório?', 'a' => 'Porque muitas equipes revisam perto do prazo, com pouco cruzamento documental e sem filtros claros de exceção.'],
                    ['q' => 'Vale cruzar EFD e XML na revisão fiscal?', 'a' => 'Sim. O cruzamento ajuda a localizar notas faltantes, valores divergentes e classificações fiscais incoerentes antes da entrega.'],
                ],
            ],
            'clearance' => [
                'title' => 'Clearance de NF-e e XML',
                'short_title' => 'Clearance',
                'description' => 'Validação de documentos fiscais, detecção de notas frias, canceladas e confronto com o escriturado.',
                'hero_eyebrow' => 'Área temática',
                'hero_description' => 'Como o escritório pode deixar de revisar NF-e de forma manual e passar a confiar em verificação automatizada contra a SEFAZ.',
                'hero_checklist' => [
                    'O que é clearance de NF-e',
                    'Identificação de notas frias e canceladas',
                    'Confronto XML × EFD em lote',
                    'NFS-e nacional e impacto na revisão',
                ],
                'url' => '/conteudos/clearance',
                'faqs' => [
                    ['q' => 'O que é clearance de NF-e?', 'a' => 'É a validação do documento fiscal diretamente na SEFAZ, conferindo autorização, cancelamento e consistência com o que foi escriturado.'],
                    ['q' => 'Por que escriturar uma nota cancelada é problema?', 'a' => 'Porque gera crédito indevido, autuação e retrabalho de retificação. O cruzamento em lote detecta antes da transmissão.'],
                    ['q' => 'A NFS-e nacional substitui a municipal?', 'a' => 'Convive com a municipal durante a transição, mas oferece formato padronizado que facilita a revisão entre escritórios e clientes.'],
                ],
            ],
            'consultas' => [
                'title' => 'Consultas de CNPJ e Due Diligence',
                'short_title' => 'Consultas',
                'description' => 'Validação cadastral, score de risco, certidões negativas e monitoramento contínuo de participantes.',
                'hero_eyebrow' => 'Área temática',
                'hero_description' => 'Como estruturar due diligence de CNPJs na carteira sem depender de verificação manual em cada portal.',
                'hero_checklist' => [
                    'Validação de fornecedor antes de escriturar',
                    'Score de risco e como interpretar',
                    'CND Federal, Estadual e Municipal',
                    'Monitoramento contínuo da base',
                ],
                'url' => '/conteudos/consultas',
                'faqs' => [
                    ['q' => 'Vale consultar fornecedor antes de escriturar?', 'a' => 'Sim. Validar situação cadastral, IE e as certidões negativas (CND/CNDT/FGTS) antes reduz glosa de crédito e retrabalho de retificação.'],
                    ['q' => 'O que o score de risco de CNPJ agrega?', 'a' => 'Situação cadastral, regime tributário, certidões de regularidade (CND/CNDT/FGTS) e histórico. Serve como filtro, não como decisão final.'],
                    ['q' => 'Preciso das três CNDs para comprovar regularidade?', 'a' => 'Depende do contrato. Cada CND prova um escopo diferente: Federal cobre RFB/PGFN; Estadual, ICMS; Municipal, ISS e IPTU.'],
                ],
            ],
            'compliance' => [
                'title' => 'Compliance Fiscal',
                'short_title' => 'Compliance',
                'description' => 'Riscos cadastrais, auditoria fiscal digital, LGPD e monitoramento contínuo para escritórios.',
                'hero_eyebrow' => 'Área temática',
                'hero_description' => 'O que o fisco cruza, quais riscos precisam ser monitorados e como o escritório se antecipa à autuação.',
                'hero_checklist' => [
                    'Principais riscos fiscais para monitorar',
                    'Fornecedor irregular e glosa de crédito',
                    'Auditoria fiscal digital',
                    'LGPD aplicada ao escritório contábil',
                ],
                'url' => '/conteudos/compliance',
                'faqs' => [
                    ['q' => 'O que a auditoria fiscal digital já cruza?', 'a' => 'EFD, NF-e, DCTFWeb, cadastro e certidões. O cruzamento é automático e em segundos.'],
                    ['q' => 'O escritório precisa se preocupar com LGPD?', 'a' => 'Sim. Trata dados sensíveis de pessoas físicas e jurídicas e é controlador ou operador, dependendo da operação.'],
                    ['q' => 'Monitoramento contínuo vale para carteira pequena?', 'a' => 'Sim. O custo de uma glosa de crédito ou um fornecedor baixado não contabilizado costuma superar o custo do monitoramento.'],
                ],
            ],
            'sped' => [
                'title' => 'SPED e Importação',
                'short_title' => 'SPED',
                'description' => 'Conteúdos sobre importação, leitura e organização operacional de arquivos fiscais.',
                'hero_eyebrow' => 'Área temática',
                'hero_description' => 'Como o escritório pode sair da leitura manual de TXT para uma base organizada, com extração automática de participantes e notas.',
                'hero_checklist' => [
                    'Importação automatizada de SPED',
                    'Extração de participantes e notas',
                    'Organização por cliente e período',
                ],
                'url' => '/conteudos/sped',
                'faqs' => [
                    ['q' => 'Vale automatizar a importação de SPED?', 'a' => 'Sim. Reduz horas operacionais e padroniza a base para revisão e cruzamento.'],
                ],
            ],
        ];
    }
}
