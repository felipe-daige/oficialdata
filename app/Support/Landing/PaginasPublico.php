<?php

namespace App\Support\Landing;

use App\Support\LogoMiniatura;
use App\Support\TrialOferta;

/**
 * As quatro páginas por público (`/advocacia`, `/imobiliarias`, `/credito-e-cobranca`, `/empresas`).
 *
 * Um molde só (`paginas/publico.blade.php`, aprovado pelo Felipe em 09/12/2026) e o texto de cada
 * público aqui: rota, sitemap, menu, rodapé e a faixa da home leem SLUGS e `all()`. A ficha e as
 * fases são EXEMPLO com dados fictícios (documento zerado); os números do catálogo nunca moram
 * aqui, saem da contagem viva (`dados()`), e os logos vêm de `config/orgaos.php`, o mesmo arquivo
 * que o catálogo da plataforma usa.
 *
 * Contrato da página: docs/produtos/landing.md.
 */
final class PaginasPublico
{
    /** @var list<string> */
    public const SLUGS = ['advocacia', 'imobiliarias', 'credito-e-cobranca', 'empresas'];

    /**
     * Tribunais com consulta no catálogo, na ordem da parede de logos. Os 23 primeiros têm brasão
     * próprio e distinto; o resto entra no "+N".
     *
     * @var list<string>
     */
    public const TRIBUNAIS = [
        'tjsp', 'tjmg', 'tjrj', 'tjrs', 'tjpr', 'tjsc', 'tjba', 'tjgo', 'tjdft', 'tjpe', 'tjce', 'tjes',
        'tjmt', 'tjms', 'tjpa', 'tjam', 'stj', 'tst', 'tse', 'trf5', 'trf6', 'tjma', 'tjpb',
        'tjrn', 'tjal', 'tjse', 'tjpi', 'tjto', 'tjro', 'tjac', 'tjap', 'tjrr',
        'trf1', 'trf2', 'trf3', 'trf4', 'tjmsp', 'tjmmg', 'tjmrs',
    ];

    public const PAREDE = 23;

    /** Órgãos da faixa "E mais", logo e nome. */
    public const ROLO = [
        'receita_federal' => 'Receita Federal', 'cnj' => 'CNJ',
        'onr' => 'Registro de Imóveis', 'pgfn' => 'PGFN', 'cenprot' => 'Protesto', 'tcu' => 'TCU',
        'cvm' => 'CVM', 'cade' => 'CADE', 'ibama' => 'IBAMA', 'inpi' => 'INPI', 'caixa' => 'Caixa',
        'incra' => 'INCRA', 'registro_civil' => 'Registro Civil', 'jucesp' => 'Juntas Comerciais',
        'icij' => 'ICIJ', 'ofac' => 'OFAC', 'onu' => 'ONU',
    ];

    /** Ícones de traço (viewBox 24) usados nas fichas e nas fases. */
    public const ICONES = [
        'imovel' => 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7',
        'veiculo' => 'm4 10 2-6h12l2 6M3 11l1-1h16l1 1v7H3Zm2 7v2m14-2v2M6 14h2m8 0h2',
        'empresa' => 'M3 21h18M5 21V3h11v18m0-14h4v14M8 7h1m3 0h1m-5 4h1m3 0h1m-5 4h1m3 0h1',
        'dinheiro' => 'M3 7h18v10H3ZM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5ZM6 10v4M18 10v4',
        'juridico' => 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z',
        'divida' => 'M6 3h12v18l-3-2-3 2-3-2-3 2V3ZM9 8h6M9 12h6M9 16h3',
        'local' => 'M12 21s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12Zm0-9.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
        'telefone' => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z',
        'doc' => 'M6 3h9l4 4v14H6ZM14 3v5h5M9 12h7M9 16h5',
        'pessoa' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 9a7 7 0 0 1 14 0',
        'ok' => 'm5 12 5 5 9-10',
        'escudo' => 'M12 3 4 6v6c0 4.5 3.4 8 8 9 4.6-1 8-4.5 8-9V6Z',
        'cartao' => 'M3 6h18v12H3ZM3 10h18M7 15h3',
        'busca' => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14Zm9 16-4-4',
        'sino' => 'M6 9a6 6 0 0 1 12 0c0 6 2.5 8 2.5 8h-17S6 15 6 9Zm4 11a2 2 0 0 0 4 0',
        'enviar' => 'M12 15V3M7 8l5-5 5 5M5 21h14',
    ];

    /** Ícone de cada frente da vitrine do cartório (`ImoveisPublicos::secoes()`, pela âncora). */
    private const ICONES_CARTORIO = [
        'descobrir' => 'busca', 'matricula' => 'doc', 'certidoes' => 'escudo',
        'vigiar' => 'sino', 'registrar' => 'enviar', 'prefeitura-rural' => 'local',
    ];

    /** Uma frase curta por frente do cartório: o card mostra só ícone, nome, esta linha e a quantidade. */
    private const LINHAS_CARTORIO = [
        'descobrir' => 'Pelo CPF ou CNPJ do dono.',
        'matricula' => 'Em minutos ou com fé pública.',
        'certidoes' => 'Ônus, vintenária, propriedade e mais.',
        'vigiar' => 'Aviso de penhora, hipoteca ou venda.',
        'registrar' => 'Protocolo do título sem ir ao balcão.',
        'prefeitura-rural' => 'IPTU, União e cadastro rural.',
    ];

    /** Blocos menores reaproveitados entre as páginas. */
    private const BLOCOS = [
        'processos' => ['nome' => 'Processos', 'sub' => 'Busca nacional e por tribunal', 'contagem' => 'grupo:Pesquisa processual', 'assunto' => 'juridico', 'logos' => ['tjsp', 'tjmg', 'stj'], 'orgaos' => 'Tribunais estaduais, federais e superiores'],
        'certidoes' => ['nome' => 'Certidões judiciais', 'sub' => 'Cível, criminal e trabalhista', 'contagem' => 'grupo:Certidões judiciais', 'assunto' => 'juridico', 'logos' => ['cnj', 'cjf', 'justica_trabalho'], 'orgaos' => 'CNJ · Justiça Federal · Justiça do Trabalho'],
        'imoveis' => ['nome' => 'Imóveis', 'sub' => 'Por CPF, matrícula e inteiro teor', 'contagem' => 'assunto:imoveis', 'assunto' => 'imoveis', 'logos' => ['onr', 'incra', 'prefeitura_sp'], 'orgaos' => 'Registro de Imóveis · INCRA · Prefeituras'],
        'dividas' => ['nome' => 'Dívidas e restrições', 'sub' => 'Protestos, dívida ativa e sanções', 'contagem' => 'assunto:dividas', 'assunto' => 'dividas', 'logos' => ['pgfn', 'cenprot', 'tcu'], 'orgaos' => 'PGFN · Cartórios de protesto · TCU'],
        'pessoas' => ['nome' => 'Pessoas e empresas', 'sub' => 'Cadastro, sócios, endereço e veículos', 'contagem' => null, 'assunto' => 'pessoas', 'logos' => ['receita_federal', 'registro_civil', 'jucesp'], 'orgaos' => 'Receita Federal · Registro Civil · Juntas'],
        // Localização vem de base privada, não de órgão: ícone no lugar de logo oficial.
        'localizacao' => ['nome' => 'Localização', 'sub' => 'Endereço, telefone e pessoas ligadas', 'contagem' => null, 'assunto' => 'pessoas', 'logos' => [], 'icone' => 'local', 'orgaos' => 'Com finalidade declarada a cada consulta'],
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'advocacia' => [
                'slug' => 'advocacia',
                'nav' => 'Advocacia',
                'nav_icone' => 'juridico',
                'nav_descricao' => 'Localize bens e vínculos',
                'persona' => 'advogado',
                'icone' => 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z',
                'seo_title' => 'Localizar bens e processos da parte contrária | OficialData para advocacia',
                'seo_description' => 'Ache imóveis, veículos, empresas, processos e protestos da parte contrária antes de ajuizar, na execução e no acordo, com a origem oficial e o comprovante.',
                'og_title' => 'Ache os bens e os processos da parte contrária. OficialData',
                'olho' => 'Para advocacia',
                'titulo' => 'Ache os bens e os processos',
                'destaque' => 'da parte contrária.',
                'apoio' => 'Antes de ajuizar, na execução e no acordo. Cada achado com a origem oficial e o comprovante.',
                'fontes' => ['Receita Federal', 'Tribunais de todo o país', 'Registro de Imóveis', 'Juntas Comerciais', 'PGFN', 'Cartórios de protesto'],
                'ficha' => [
                    'iniciais' => 'JL', 'nome' => 'José R. Lima', 'papel' => 'Devedor · CPF 000.000.000-00',
                    'linhas' => [
                        ['imovel', 'Imóveis', 'Registro de Imóveis · SP e MG', '3 matrículas', 'info'],
                        ['veiculo', 'Veículos', 'Histórico nacional por CPF', '2 veículos', 'info'],
                        ['empresa', 'Empresas', 'Receita Federal', 'Sócio de 2', 'info'],
                        ['doc', 'Matrícula', 'Registro de Imóveis', 'Sem penhora', 'ok'],
                        ['juridico', 'Processos', 'Busca nacional', '7, 2 execuções', 'alerta'],
                        ['divida', 'Protestos', 'Cartórios de protesto', 'R$ 12.400,00', 'alerta'],
                        ['local', 'Endereço e telefone', 'Localização', 'Campinas, SP', 'info'],
                    ],
                ],
                'fases_olho' => 'Em cada fase do caso',
                'fases_titulo' => 'Do primeiro passo ao acordo.',
                'fases' => [
                    ['Antes de ajuizar', '“Vale a pena processar?”', [['imovel', 'Imóveis', '3 matrículas', 'info'], ['empresa', 'Empresas', 'Sócio de 2', 'info'], ['local', 'Endereço', 'Campinas, SP', 'info']]],
                    ['Na execução', '“Onde estão os bens?”', [['doc', 'Matrícula e ônus', 'Sem penhora', 'ok'], ['veiculo', 'Veículos', '2 em nome dele', 'info'], ['empresa', 'Empresas', 'Sócio de 2', 'info']]],
                    ['No acordo', '“Quanto ele pode pagar?”', [['dinheiro', 'Renda presumida', 'R$ 8 a 10 mil', 'info'], ['divida', 'Protestos', 'R$ 12.400,00', 'alerta'], ['juridico', 'Execuções', '2 em curso', 'alerta']]],
                ],
                'catalogo' => [
                    'olho' => 'O que o advogado mais consulta',
                    'titulo' => 'Tribunais, cartórios e Receita.',
                    'grande' => ['nome' => 'Processos', 'sub' => 'Busca nacional e por tribunal, 1º e 2º grau.', 'contagem' => 'grupo:Pesquisa processual', 'assunto' => 'juridico', 'parede' => 'tribunais'],
                    'blocos' => ['certidoes', 'imoveis', 'dividas', 'pessoas'],
                ],
                'dossie' => 'pronto para o cliente ou para o processo.',
                'faq' => [
                    ['Serve para localizar bens do devedor?', 'Sim. Pesquise imóveis por CPF ou CNPJ em cada estado, consulte veículos e identifique participações em empresas.'],
                    ['O resultado serve para juntar no processo?', 'Certidões e o inteiro teor da matrícula têm fé pública e saem em PDF. A visualização da matrícula e as pesquisas servem para localizar e decidir o próximo pedido.'],
                    ['Preciso declarar a finalidade?', 'Para telefone, endereço e renda, sim: a cada consulta, com registro de quem consultou. Os demais dados são públicos.'],
                ],
            ],
            'imobiliarias' => [
                'slug' => 'imobiliarias',
                'nav' => 'Imobiliárias',
                'nav_icone' => 'imoveis',
                'nav_descricao' => 'Confira imóveis e vendedores',
                'persona' => 'imobiliaria',
                'icone' => 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7',
                'seo_title' => 'Matrícula, ônus e situação do vendedor antes da escritura | OficialData para imobiliárias',
                'seo_description' => 'Matrícula, ônus, IPTU, processos, protestos e dívida ativa do vendedor e do inquilino, com o documento do cartório e a origem de cada resultado.',
                'og_title' => 'Saiba quem está vendendo antes da escritura. OficialData',
                'olho' => 'Para imobiliárias',
                'titulo' => 'Saiba quem está vendendo',
                'destaque' => 'antes da escritura.',
                'apoio' => 'Imóvel, vendedor e inquilino: matrícula, ônus, processos e dívidas, com o documento do cartório.',
                'fontes' => ['Registro de Imóveis', 'Prefeituras', 'Tribunais de todo o país', 'Receita Federal', 'PGFN', 'Cartórios de protesto'],
                'ficha' => [
                    'iniciais' => 'MR', 'nome' => 'Marta S. Rocha', 'papel' => 'Vendedora · CPF 000.000.000-00',
                    'linhas' => [
                        ['doc', 'Matrícula 45.210', 'Registro de Imóveis', 'Sem ônus', 'ok'],
                        ['imovel', 'Imóveis', 'Pesquisa por CPF', '2 matrículas', 'info'],
                        ['dinheiro', 'IPTU', 'Prefeitura', 'Sem débito', 'ok'],
                        ['juridico', 'Processos', 'Busca nacional', '1 execução fiscal', 'alerta'],
                        ['divida', 'Protestos', 'Cartórios de protesto', 'Nada consta', 'ok'],
                        ['divida', 'Dívida ativa', 'PGFN', 'Nada consta', 'ok'],
                        ['empresa', 'Empresas', 'Receita Federal', 'Sócia de 1', 'info'],
                    ],
                ],
                'fases_olho' => 'Em cada etapa da venda',
                'fases_titulo' => 'Do anúncio à locação.',
                'fases' => [
                    ['Antes de anunciar', '“O imóvel está livre?”', [['doc', 'Matrícula e ônus', 'Sem ônus', 'ok'], ['dinheiro', 'IPTU', 'Sem débito', 'ok'], ['pessoa', 'Proprietária', 'Marta S. Rocha', 'info']]],
                    ['Antes de assinar', '“A vendedora tem dívidas?”', [['juridico', 'Processos', '1 execução fiscal', 'alerta'], ['divida', 'Protestos', 'Nada consta', 'ok'], ['divida', 'Dívida ativa', 'Nada consta', 'ok']]],
                    ['Na locação', '“O inquilino pode pagar?”', [['dinheiro', 'Renda presumida', 'R$ 6 a 8 mil', 'info'], ['divida', 'Protestos', 'Nada consta', 'ok'], ['juridico', 'Processos', 'Nenhum', 'ok']]],
                ],
                'catalogo' => [
                    'olho' => 'O que a imobiliária mais consulta',
                    'titulo' => 'Cartório, prefeitura e tribunais.',
                    'grande' => ['nome' => 'Imóveis', 'sub' => 'Do registro de imóveis à prefeitura, sem ir ao balcão.', 'contagem' => 'assunto:imoveis', 'assunto' => 'imoveis', 'parede' => ['onr', 'prefeitura_sp', 'spu', 'incra', 'bombeiros_sp', 'receita_federal']],
                    'blocos' => ['processos', 'dividas', 'certidoes', 'pessoas'],
                ],
                // Vitrine do cartório resumida (10/12/2026): as frentes de `ImoveisPublicos`, cada uma levando
                // ao detalhe com preço por estado em /solucoes/imoveis.
                'cartorio' => [
                    'olho' => 'Pedidos ao cartório',
                    'titulo' => 'O registro de imóveis inteiro, sem balcão.',
                    'apoio' => 'Qualquer estado. O total aparece antes de pagar.',
                    'acao' => 'Ver pedidos e preços',
                ],
                'dossie' => 'pronto para o comprador ou para o banco.',
                'faq' => [
                    ['Consigo a matrícula sem ir ao cartório?', 'Sim. Veja a matrícula em minutos ou peça a certidão de inteiro teor, com fé pública, entregue em PDF pelo cartório.'],
                    ['Quanto custa a certidão do cartório?', 'O valor do cartório é fixado por lei em cada estado. Você vê o total antes de pagar.'],
                    ['Serve para analisar inquilino e fiador?', 'Sim. Renda presumida, protestos e processos do CPF, com finalidade declarada a cada consulta.'],
                ],
            ],
            'credito-e-cobranca' => [
                'slug' => 'credito-e-cobranca',
                'nav' => 'Crédito e cobrança',
                'nav_icone' => 'dividas',
                'nav_descricao' => 'Identifique dívidas e protestos',
                'persona' => null,
                'icone' => 'M3 7h18v10H3ZM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5ZM6 10v4M18 10v4',
                'seo_title' => 'Localizar devedor, bens e dívidas por CPF e CNPJ | OficialData para crédito e cobrança',
                'seo_description' => 'Endereço, telefone, bens, protestos e dívida ativa do devedor para cobrar, negociar ou conceder crédito, com a origem oficial de cada resultado.',
                'og_title' => 'Encontre o devedor e o que ele tem. OficialData',
                'olho' => 'Para crédito e cobrança',
                'titulo' => 'Encontre o devedor',
                'destaque' => 'e o que ele tem.',
                'apoio' => 'Endereço, telefone, bens e dívidas para cobrar, negociar ou conceder crédito com segurança.',
                'fontes' => ['Receita Federal', 'Juntas Comerciais', 'Cartórios de protesto', 'PGFN', 'Registro de Imóveis', 'Tribunais de todo o país'],
                'ficha' => [
                    'iniciais' => 'CS', 'nome' => 'Carlos M. Souza', 'papel' => 'Devedor · CPF 000.000.000-00',
                    'linhas' => [
                        ['local', 'Endereço', 'Localização', 'Belo Horizonte, MG', 'info'],
                        ['telefone', 'Telefone', 'Localização', '(31) 9••••-4471', 'info'],
                        ['imovel', 'Imóveis', 'Registro de Imóveis', '1 matrícula', 'info'],
                        ['veiculo', 'Veículos', 'Histórico nacional por CPF', '1 veículo', 'info'],
                        ['divida', 'Protestos', 'Cartórios de protesto', 'R$ 8.900,00', 'alerta'],
                        ['divida', 'Dívida ativa', 'PGFN', 'R$ 2.140,00', 'alerta'],
                        ['dinheiro', 'Renda presumida', 'Estimativa', 'R$ 4 a 6 mil', 'info'],
                    ],
                ],
                'fases_olho' => 'Em cada etapa do crédito',
                'fases_titulo' => 'Da concessão à negociação.',
                'fases' => [
                    ['Antes de conceder', '“Posso dar crédito?”', [['divida', 'Protestos', 'R$ 8.900,00', 'alerta'], ['divida', 'Dívida ativa', 'R$ 2.140,00', 'alerta'], ['dinheiro', 'Renda presumida', 'R$ 4 a 6 mil', 'info']]],
                    ['Na cobrança', '“Onde ele está?”', [['local', 'Endereço', 'Belo Horizonte, MG', 'info'], ['telefone', 'Telefone', '(31) 9••••-4471', 'info'], ['empresa', 'Empresas', 'Sócio de 1', 'info']]],
                    ['Na negociação', '“O que dá para recuperar?”', [['imovel', 'Imóveis', '1 matrícula', 'info'], ['veiculo', 'Veículos', '1 veículo', 'info'], ['empresa', 'Empresas', 'Sócio de 1', 'info']]],
                ],
                'catalogo' => [
                    'olho' => 'O que crédito e cobrança mais consultam',
                    'titulo' => 'Protestos, dívidas e patrimônio.',
                    'grande' => ['nome' => 'Dívidas e restrições', 'sub' => 'Protestos, dívida ativa, sanções e listas restritivas.', 'contagem' => 'assunto:dividas', 'assunto' => 'dividas', 'parede' => ['pgfn', 'cenprot', 'tcu', 'cvm', 'cade', 'ibama', 'ofac', 'onu', 'icij', 'caixa', 'receita_federal', 'mpf', 'tst', 'jucesp']],
                    'blocos' => ['localizacao', 'imoveis', 'processos', 'pessoas'],
                ],
                'dossie' => 'pronto para a mesa de crédito ou para a cobrança.',
                'faq' => [
                    ['Consigo o endereço e o telefone do devedor?', 'Sim, em conta aprovada para esse uso, com finalidade declarada a cada consulta e registro de quem consultou.'],
                    ['Dá para ver se ele tem bens?', 'Sim. Consulte imóveis, veículos e participações em empresas pelo CPF ou CNPJ. Cada resultado indica a fonte.'],
                    ['Posso consultar muitos CPFs de uma vez?', 'Sim, em lote pela plataforma ou pela API, direto do seu sistema.'],
                ],
            ],
            'empresas' => [
                'slug' => 'empresas',
                'nav' => 'Empresas e consultorias',
                'nav_icone' => 'empresas',
                'nav_descricao' => 'Verifique sócios e parceiros',
                'persona' => null,
                'icone' => 'M3 21h18M5 21V3h11v18m0-14h4v14M8 7h1m3 0h1m-5 4h1m3 0h1m-5 4h1m3 0h1',
                'seo_title' => 'Due diligence de fornecedores, clientes e parceiros por CNPJ | OficialData para empresas',
                'seo_description' => 'Cadastro, sócios, certidões, processos, protestos e sanções de fornecedores, clientes e parceiros, com a origem oficial e o acompanhamento da carteira.',
                'og_title' => 'Conheça quem entra no seu negócio. OficialData',
                'olho' => 'Para empresas e consultorias',
                'titulo' => 'Conheça quem entra',
                'destaque' => 'no seu negócio.',
                'apoio' => 'Fornecedor, cliente, sócio ou parceiro: cadastro, certidões, processos e sanções, com a origem oficial.',
                'fontes' => ['Receita Federal', 'Juntas Comerciais', 'PGFN', 'Caixa', 'Justiça do Trabalho', 'Tribunais de todo o país'],
                'ficha' => [
                    'iniciais' => 'AL', 'nome' => 'Alfa Logística Ltda.', 'papel' => 'Fornecedor · CNPJ 00.000.000/0001-00',
                    'linhas' => [
                        ['empresa', 'Situação na Receita', 'Receita Federal', 'Ativa', 'ok'],
                        ['pessoa', 'Sócios', 'Receita Federal', '3 sócios', 'info'],
                        ['doc', 'Certidões federais', 'Receita Federal e PGFN', 'Regular', 'ok'],
                        ['doc', 'FGTS', 'Caixa', 'Regular', 'ok'],
                        ['juridico', 'Processos', 'Busca nacional', '4 em curso', 'alerta'],
                        ['divida', 'Protestos', 'Cartórios de protesto', 'R$ 3.200,00', 'alerta'],
                        ['ok', 'Sanções', 'Listas nacionais e internacionais', 'Nada consta', 'ok'],
                    ],
                ],
                'fases_olho' => 'Em cada etapa do contrato',
                'fases_titulo' => 'Da contratação ao contrato em dia.',
                'fases' => [
                    ['Antes de contratar', '“A empresa existe e está ativa?”', [['empresa', 'Receita Federal', 'Ativa', 'ok'], ['pessoa', 'Sócios', '3 sócios', 'info'], ['local', 'Endereço', 'São Paulo, SP', 'info']]],
                    ['Antes de pagar', '“Está regular?”', [['doc', 'Certidões federais', 'Regular', 'ok'], ['doc', 'FGTS', 'Regular', 'ok'], ['doc', 'Trabalhista', 'Regular', 'ok']]],
                    ['Durante o contrato', '“Mudou alguma coisa?”', [['juridico', 'Processos', '1 nova ação', 'alerta'], ['divida', 'Protestos', 'R$ 3.200,00', 'alerta'], ['ok', 'Sanções', 'Nada consta', 'ok']]],
                ],
                'catalogo' => [
                    'olho' => 'O que empresas mais consultam',
                    'titulo' => 'Receita, certidões e sanções.',
                    'grande' => ['nome' => 'Empresas', 'sub' => 'Cadastro, certidões, sanções e processos de qualquer CNPJ.', 'contagem' => 'assunto:empresas', 'assunto' => 'empresas', 'parede' => ['receita_federal', 'jucesp', 'pgfn', 'caixa', 'tst', 'cnj', 'cjf', 'cenprot', 'tcu', 'mpf', 'cvm', 'cade', 'ibama', 'inpi', 'sintegra', 'ofac']],
                    'blocos' => ['processos', 'dividas', 'certidoes', 'pessoas'],
                ],
                'dossie' => 'pronto para o compliance ou para a diretoria.',
                'faq' => [
                    ['Dá para acompanhar a carteira de fornecedores?', 'Sim. O monitoramento acompanha os CNPJs e avisa quando muda a situação, vence uma certidão ou aparece processo novo.'],
                    ['Serve para due diligence e compliance?', 'Sim: cadastro, sócios, certidões, processos, protestos e listas de sanções nacionais e internacionais, cada item com a origem.'],
                    ['Consigo integrar ao meu sistema?', 'Sim, pela API: as mesmas consultas, chamadas pelo seu sistema.'],
                ],
            ],
        ];
    }

    public static function find(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    /**
     * A página pronta para a view: blocos resolvidos e números contados no catálogo público.
     *
     * @param  iterable<array<string, mixed>>  $catalogo
     * @return array<string, mixed>
     */
    public static function dados(string $slug, iterable $catalogo): array
    {
        $pagina = self::find($slug) ?? throw new \InvalidArgumentException("Público desconhecido: {$slug}");
        $catalogo = collect($catalogo);
        $porGrupo = $catalogo->countBy(fn ($f) => $f['grupo'] ?? '')->all();
        $porAssunto = AssuntosCatalogo::contagens($catalogo);
        $contar = function (?string $contagem) use ($porGrupo, $porAssunto): ?int {
            if ($contagem === null) {
                return null;
            }
            [$tipo, $chave] = explode(':', $contagem, 2);

            return (int) ($tipo === 'grupo' ? ($porGrupo[$chave] ?? 0) : ($porAssunto[$chave] ?? 0)) ?: null;
        };
        $grande = $pagina['catalogo']['grande'];
        $grande['numero'] = $contar($grande['contagem']);
        if (($grande['parede'] ?? null) === 'tribunais') {
            $grande['parede'] = self::logos(array_slice(self::TRIBUNAIS, 0, self::PAREDE));
            $grande['mais'] = count(self::TRIBUNAIS) - count($grande['parede']);
            $grande['rodape'] = count(self::TRIBUNAIS).' tribunais estaduais, federais e superiores';
        } elseif (isset($grande['parede'])) {
            $grande['parede'] = self::logos($grande['parede']);
            $grande['mais'] = 0;
        }
        // Parede de órgãos em três linhas: as colunas acompanham a quantidade (a de tribunais usa oito).
        // Parede curta (a de imóveis tem 6 órgãos) fica numa fileira só, sem sobrar placa sozinha.
        $placas = count($grande['parede']) + ($grande['mais'] > 0 ? 1 : 0);
        $grande['colunas'] = $placas <= 8 ? $placas : max(5, min(8, (int) ceil($placas / 3)));

        $pagina['catalogo']['grande'] = $grande;
        $pagina['catalogo']['blocos'] = array_map(function (string $chave) use ($contar) {
            $bloco = self::BLOCOS[$chave];
            $bloco['numero'] = $contar($bloco['contagem']);
            $bloco['logos'] = self::logos($bloco['logos']);

            return $bloco;
        }, $pagina['catalogo']['blocos']);
        $pagina['catalogo']['total'] = $catalogo->count();
        // O teste do plano vale para todo público e sai da mesma oferta da home (TrialOferta).
        $plano = TrialOferta::plano();
        $pagina['faq'][] = [
            'Posso testar o plano '.$plano.'?',
            'Sim. Crie a conta e peça '.(int) config('trial.validade_dias').' dias do plano '.$plano.'. A liberação é manual, depois que o pedido é aprovado, e não inclui bônus de saldo.',
        ];
        $pagina['catalogo']['rolo'] = self::logos(array_keys(self::ROLO));
        if (isset($pagina['cartorio'])) {
            $pagina['cartorio']['frentes'] = self::frentesCartorio();
        }

        return $pagina;
    }

    /**
     * As frentes da vitrine do cartório em formato curto: ícone, nome, uma frase e quantos pedidos.
     * Sem preço: a página por público não mostra preço avulso, e o do cartório muda por estado.
     *
     * @return list<array{ancora: string, rotulo: string, linha: string, icone: string, total: int}>
     */
    private static function frentesCartorio(): array
    {
        return array_map(fn (array $secao) => [
            'ancora' => $secao['ancora'],
            'rotulo' => $secao['rotulo'],
            'linha' => self::LINHAS_CARTORIO[$secao['ancora']] ?? $secao['titulo'],
            'icone' => self::ICONES_CARTORIO[$secao['ancora']] ?? 'imovel',
            'total' => count($secao['itens']),
        ], ImoveisPublicos::secoes());
    }

    /** @return array<string, mixed> */
    private static function marca(string $chave): array
    {
        $marca = config('orgaos.tribunais.'.$chave) ?: config('orgaos.marcas.'.$chave);

        return is_array($marca) ? $marca : [];
    }

    /**
     * Fundo e janela do símbolo seguem config/orgaos.php, como no x-logo-tribunal.
     *
     * @return list<array{chave: string, url: string, nome: string, fundo: ?string, simbolo: ?int}>
     */
    public static function logos(array $chaves): array
    {
        $logos = [];
        foreach ($chaves as $chave) {
            $url = self::logo($chave);
            if ($url === null) {
                continue;
            }

            $marca = self::marca($chave);
            $logos[] = [
                'chave' => $chave,
                'url' => $url,
                'nome' => self::nomeOrgao($chave),
                'fundo' => $marca['fundo'] ?? null,
                'simbolo' => isset($marca['simbolo_largura']) ? (int) $marca['simbolo_largura'] : null,
            ];
        }

        return $logos;
    }

    /** Caminho público do logo do órgão (miniatura quando existe), ou null sem arquivo. */
    public static function logo(string $chave): ?string
    {
        $logo = self::marca($chave)['logo'] ?? null;
        if (! is_string($logo) || $logo === '' || ! is_file(public_path($logo))) {
            return null;
        }

        return asset(LogoMiniatura::caminho($logo));
    }

    private static function nomeOrgao(string $chave): string
    {
        return self::ROLO[$chave] ?? match ($chave) {
            'cjf' => 'Justiça Federal',
            'justica_trabalho' => 'Justiça do Trabalho',
            'prefeitura_sp' => 'Prefeitura',
            'tjdft' => 'TJDFT',
            'mpf' => 'MPF',
            'sintegra' => 'Sintegra',
            default => strtoupper($chave),
        };
    }
}
