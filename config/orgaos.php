<?php

// As fontes de cada TRT (processos por grau e CEAT nacional) levam a marca da Justiça do Trabalho,
// a mesma do `LogoTribunal` para TRT sem marca própria. Geradas aqui para que um TRT novo não
// nasça sem logo por falta de linha (auditoria de 28/11/2026: 83 chaves sem marca).
$justicaTrabalho = ['trt_processos' => 'justica_trabalho'];
foreach (range(1, 24) as $n) {
    $justicaTrabalho["trt{$n}_pje_consulta_api_primeiro_grau"] = 'justica_trabalho';
    $justicaTrabalho["trt{$n}_pje_consulta_api_segundo_grau"] = 'justica_trabalho';
    $justicaTrabalho["ceat_trt_nacional_trt{$n}"] = 'justica_trabalho';
    $justicaTrabalho["ceat_trt_digital_nacional_trt{$n}"] = 'justica_trabalho';
}

return [
    /*
    |--------------------------------------------------------------------------
    | Marcas institucionais da vitrine de consultas
    |--------------------------------------------------------------------------
    |
    | Os arquivos são locais e versionados: a página de venda nunca faz hotlink
    | para o site do órgão. `referencia_url` registra apenas a procedência para
    | revisão editorial; não é exposta ao navegador.
    |
    | 🔴 `site` e `referencia_url` são coisas DIFERENTES e não se substituem:
    |
    | - `site` é a página oficial do órgão, EXPOSTA ao usuário no catálogo de
    |   APIs (`/apis`) — é como ele confere de onde o dado sai. Em 24 das 36
    |   marcas o `referencia_url` já apontava para lá e parecia servir; nas
    |   outras 12 ele aponta para o Wikimedia Commons, e publicar aquilo como
    |   "site da fonte" mandaria o cliente para uma página de licença de logo.
    | - `referencia_url` é a procedência do ARQUIVO de logo, para licenciamento.
    |   Interno. Nunca renderizado.
    |
    */
    // Logos para os modais de tribunais. Assets locais; a referência documenta a origem.
    // simbolo_largura: janela em px a 32px de altura, mostrando só o símbolo do lockup.
    // O arquivo original e suas proporções são preservados.
    // TRT usa o símbolo nacional da Justiça do Trabalho, com a região escrita ao lado.
    'tribunais' => [
        'justica_trabalho' => [
            'logo' => 'images/orgaos/justica-trabalho.svg',
            'referencia_url' => 'https://portal.trt3.jus.br/++theme++trt3.subthemes5.diazo/internet2019/assets/img/logo.svg?v=2',
        ],
        'tjpr' => [
            'logo' => 'images/orgaos/tjpr.png',
            'simbolo_largura' => 20,
            'fundo' => '#193a60',
            'referencia_url' => 'https://projudi.tjpr.jus.br/projudi/imagens/marcaTJPR-apenas-sigla-horizontal-branco.png',
        ],
        'tjsc' => [
            'logo' => 'images/orgaos/tjsc.png',
            'simbolo_largura' => 26,
            'referencia_url' => 'https://www.tjsc.jus.br/',
        ],
        'tjal' => [
            'logo' => 'images/orgaos/tjal-oficial.png',
            'simbolo_largura' => 31,
            'fundo' => '#193a60',
            'referencia_url' => 'https://www.tjal.jus.br/img/tjal/tjal-logo.png',
        ],
        'tjms' => [
            'logo' => 'images/orgaos/tjms-oficial.svg',
            'referencia_url' => 'https://www.tjms.jus.br/img/logotjms.svg',
        ],
        'tjrr' => [
            'logo' => 'images/orgaos/tjrr-oficial.png',
            'fundo' => '#193a60',
            'referencia_url' => 'https://www.tjrr.jus.br/images/01_Site/logo_site_1.png',
        ],
    ],

    // Sistemas processuais dos tribunais: a "fonte" que o cliente vê na ficha do processo e no
    // modal de cobertura (`App\Support\Monitoramento\SistemaProcessual`). Nunca o fornecedor por
    // trás. Logos recortados dos portais oficiais em 2026-10-25, todos na mesma moldura branca:
    // PJe e e-SAJ só existem em branco nos portais, e o branco foi trocado pela cor da própria
    // marca (versão positiva). Sem `logo`, o selo usa o ícone neutro de tribunal.
    'sistemas' => [
        'pje' => [
            'rotulo' => 'PJe',
            'nome' => 'Processo Judicial Eletrônico',
            'logo' => 'images/orgaos/sistemas/pje.png',
            'referencia_url' => 'https://sso.cloud.pje.jus.br/auth/resources/s5f0o/login/pje-v2/img/pje2-branco.png',
        ],
        'eproc' => [
            'rotulo' => 'eproc',
            'nome' => 'eproc',
            'logo' => 'images/orgaos/sistemas/eproc.png',
            'referencia_url' => 'https://eproc.trf4.jus.br/eproc2trf4/css/images/logo_eproc.png',
        ],
        'esaj' => [
            'rotulo' => 'e-SAJ',
            'nome' => 'e-SAJ',
            'logo' => 'images/orgaos/sistemas/esaj.png',
            'referencia_url' => 'https://esaj.tjsp.jus.br/esaj-layout/img/brand/icon-saj.png',
        ],
        'projudi' => [
            'rotulo' => 'Projudi',
            'nome' => 'Projudi',
            'logo' => 'images/orgaos/sistemas/projudi.png',
            'referencia_url' => 'https://projudi.tjgo.jus.br/imagens/img_logo.jpg',
        ],
        'dcp' => ['rotulo' => 'DCP', 'nome' => 'Consulta processual do sistema antigo'],
        'apolo' => ['rotulo' => 'Apolo', 'nome' => 'Apolo (sistema antigo)'],
        'sproc' => ['rotulo' => 'SPROC', 'nome' => 'SPROC (sistema antigo)'],
        'seeu' => ['rotulo' => 'SEEU', 'nome' => 'Sistema Eletrônico de Execução Unificado'],
    ],

    'marcas' => [
        'anvisa' => [
            'nome' => 'Agência Nacional de Vigilância Sanitária (Anvisa)',
            'site' => 'https://www.gov.br/anvisa/pt-br',
            'logo' => 'images/orgaos/anvisa.jpg',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Logotipo_da_Anvisa.jpg',
        ],
        'banco_central' => [
            'nome' => 'Banco Central do Brasil',
            'site' => 'https://www.bcb.gov.br/',
            'logo' => 'images/orgaos/banco-central.svg',
            'referencia_url' => 'https://www.bcb.gov.br/',
        ],
        'bombeiros_sp' => [
            'nome' => 'Corpo de Bombeiros da Polícia Militar do Estado de São Paulo',
            'site' => 'https://www.corpodebombeiros.sp.gov.br/',
            'logo' => 'images/orgaos/bombeiros-sp.png',
            'referencia_url' => 'https://viafacil2.policiamilitar.sp.gov.br/',
        ],
        'cade' => [
            'nome' => 'Conselho Administrativo de Defesa Econômica (Cade)',
            'site' => 'https://www.gov.br/cade/pt-br',
            // Recortado acima da linha do subtítulo: o lockup inteiro é 512x163 (3:1) e a
            // tagline sairia com 5px de altura no slot do card.
            'logo' => 'images/orgaos/cade.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Cade-logo-e1630448505761.png',
        ],
        'caixa' => [
            'nome' => 'CAIXA Econômica Federal',
            'site' => 'https://www.caixa.gov.br/',
            // 🔴 Marca larga NÃO cabe no slot: o card do catálogo dá 44px quadrados, o que sobra
            // para uma marca de proporção R é 36/R px de altura. Acima de ~2,5:1 o desenho chega
            // à tela com menos de 14px e vira borrão (medido em print, 2026-08-25). Por isso o
            // ativo local é o SÍMBOLO recortado do lockup, não o lockup: o nome do órgão já vem
            // escrito ao lado, em texto.
            // A CAIXA não publica símbolo autônomo — o X é o elemento gráfico da marca, e é o
            // que eles próprios usam como ícone de aplicativo.
            'logo' => 'images/orgaos/caixa.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Caixa_Econ%C3%B4mica_Federal_logo_1997.svg',
        ],
        'carf' => [
            'nome' => 'Conselho Administrativo de Recursos Fiscais (CARF)',
            'site' => 'https://www.gov.br/carf/pt-br',
            // Assinatura `gov.br`. Órgão federal que não publica marca própria usa a marca do
            // governo — é a que o portal dele de fato exibe no cabeçalho. Compartilhada com
            // `carf`, `ministerio_fazenda` e `spu`.
            'logo' => 'images/orgaos/govbr.png',
            'referencia_url' => 'https://www.gov.br/carf/logo.png',
        ],
        'cenprot' => [
            'nome' => 'Central Nacional de Protesto (CENPROT)',
            'site' => 'https://www.pesquisaprotesto.com.br/',
            // Símbolo do Protesto (o "V" de visto). Trocado em 2026-08-27 pelo arquivo de 240×240
            // fornecido pelo Felipe: o anterior tinha 522 bytes e chegava borrado no slot de 44px,
            // que é o tamanho em que a marca aparece no cartão da consulta nacional.
            'logo' => 'images/orgaos/cenprot.png',
            'referencia_url' => 'https://www.pesquisaprotesto.com.br/',
        ],
        'cetesb' => [
            'nome' => 'Companhia Ambiental do Estado de São Paulo (CETESB)',
            'site' => 'https://cetesb.sp.gov.br/',
            // 🔴 O portal da CETESB continua atrás de WAF (`202` com corpo vazio a `curl`,
            // reconferido 2026-08-25) — nem o logotipo se baixa da origem. Este é o símbolo
            // oficial publicado no Commons, recortado do lockup (a palavra CETESB fica de fora:
            // sairia com 6px de altura no card).
            'logo' => 'images/orgaos/cetesb.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:CETESB.png',
        ],
        'cgu' => [
            'nome' => 'Controladoria-Geral da União (CGU)',
            'site' => 'https://www.gov.br/cgu/pt-br',
            // A marca da CGU é TEXTO ("Controladoria-Geral da União" + assinatura do governo):
            // não há símbolo para recortar, e o lockup 3,9:1 chegava com 9px de altura no card —
            // o pior do catálogo, e o que mais aparece (7 fontes). Fica com a assinatura
            // `gov.br`, como os outros federais sem marca autônoma.
            'logo' => 'images/orgaos/govbr.png',
            'referencia_url' => 'https://www.gov.br/cgu/logo.png',
        ],
        'cjf' => [
            'nome' => 'Conselho da Justiça Federal (CJF)',
            'site' => 'https://www.cjf.jus.br/',
            // Símbolo compartilhado da Justiça Federal — ver o comentário de `trf2`.
            'logo' => 'images/orgaos/justica-federal.svg',
            'referencia_url' => 'https://www.trf2.jus.br/themes/custom/pun_barrio5/logo.svg',
        ],
        // 🔴 O ativo aqui já foi de OUTRO PAÍS: até 2026-09-03 `cnj.svg` era o selo do *Consejo
        // Nacional de la Judicatura*, colhido por homonímia de sigla, servindo `improbidade`,
        // `mandado_prisao` e `cnj_seeu_processos`. Hoje é o monograma do pacote oficial do CNJ
        // brasileiro (`logo-cnj-2023.zip`), sem o texto do lockup porque a marca cheia é 3,58:1 e o
        // slot da vitrine é quadrado. Marca nova sai do pacote do órgão, nunca de busca por sigla.
        'cnj' => [
            'nome' => 'Conselho Nacional de Justiça (CNJ)',
            'site' => 'https://www.cnj.jus.br/',
            'logo' => 'images/orgaos/cnj.svg',
            'referencia_url' => 'https://www.cnj.jus.br/sobre-o-cnj/logotipos-e-marcas/',
        ],
        'cvm' => [
            'nome' => 'Comissão de Valores Mobiliários (CVM)',
            'site' => 'https://www.gov.br/cvm/pt-br',
            // 🔴 Marca larga NÃO cabe no slot: o card do catálogo dá 44px quadrados, o que sobra
            // para uma marca de proporção R é 36/R px de altura. Acima de ~2,5:1 o desenho chega
            // à tela com menos de 14px e vira borrão (medido em print, 2026-08-25). Por isso o
            // ativo local é o SÍMBOLO recortado do lockup, não o lockup: o nome do órgão já vem
            // escrito ao lado, em texto.
            'logo' => 'images/orgaos/cvm.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Cvm-logo.png',
        ],
        'ibama' => [
            'nome' => 'Instituto Brasileiro do Meio Ambiente e dos Recursos Naturais Renováveis (Ibama)',
            'site' => 'https://www.gov.br/ibama/pt-br',
            'logo' => 'images/orgaos/ibama.svg',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Logo_IBAMA.svg',
        ],
        'icij' => [
            'nome' => 'International Consortium of Investigative Journalists (ICIJ)',
            'site' => 'https://www.icij.org/',
            'logo' => 'images/orgaos/icij.svg',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:ICIJ_logo.svg',
        ],
        'incra' => [
            'nome' => 'Instituto Nacional de Colonização e Reforma Agrária (Incra)',
            'site' => 'https://www.gov.br/incra/pt-br',
            // 🔴 Marca larga NÃO cabe no slot: o card do catálogo dá 44px quadrados, o que sobra
            // para uma marca de proporção R é 36/R px de altura. Acima de ~2,5:1 o desenho chega
            // à tela com menos de 14px e vira borrão (medido em print, 2026-08-25). Por isso o
            // ativo local é o SÍMBOLO recortado do lockup, não o lockup: o nome do órgão já vem
            // escrito ao lado, em texto.
            'logo' => 'images/orgaos/incra.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Logo_INCRA.svg',
        ],
        'inpi' => [
            'nome' => 'Instituto Nacional da Propriedade Industrial (INPI)',
            'site' => 'https://www.gov.br/inpi/pt-br',
            'logo' => 'images/orgaos/inpi.svg',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:INPI_Brasil.svg',
        ],
        'jucesp' => [
            'nome' => 'Junta Comercial do Estado de São Paulo (JUCESP)',
            'site' => 'https://www.jucesponline.sp.gov.br/',
            // Marca própria da Junta, do cabeçalho do portal (28/11/2026). Até ali era a bandeira
            // do estado, porque o WAF do portal devolvia HTML no lugar do PNG (2026-08-25).
            'logo' => 'images/orgaos/jucesp-oficial.png',
            'referencia_url' => 'https://www.jucesponline.sp.gov.br/images/logoJucespNovo.png',
        ],
        'ministerio_fazenda' => [
            'nome' => 'Ministério da Fazenda',
            'site' => 'https://www.gov.br/fazenda/pt-br',
            // Assinatura `gov.br`. Órgão federal que não publica marca própria usa a marca do
            // governo — é a que o portal dele de fato exibe no cabeçalho. Compartilhada com
            // `carf`, `ministerio_fazenda` e `spu`.
            'logo' => 'images/orgaos/govbr.png',
            'referencia_url' => 'https://www.gov.br/fazenda/logo.png',
        ],
        'mpf' => [
            'nome' => 'Ministério Público Federal (MPF)',
            'site' => 'https://www.mpf.mp.br/',
            'logo' => 'images/orgaos/mpf.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Logo_MPF.png',
        ],
        'mpsp' => [
            'nome' => 'Ministério Público do Estado de São Paulo (MPSP)',
            'site' => 'https://www.mpsp.mp.br/',
            // Logotipo do cabeçalho do próprio portal, capturado em 3x. O anterior era favicon
            // de 16x16; o site responde 403 a download direto de imagem.
            'logo' => 'images/orgaos/mpsp.png',
            'referencia_url' => 'https://www.mpsp.mp.br/',
        ],
        'mpt' => [
            'nome' => 'Ministério Público do Trabalho (MPT)',
            'site' => 'https://mpt.mp.br/',
            'logo' => 'images/orgaos/mpt.png',
            'referencia_url' => 'https://mpt.mp.br/',
        ],
        'mte' => [
            'nome' => 'Ministério do Trabalho e Emprego (MTE)',
            'site' => 'https://www.gov.br/trabalho-e-emprego/pt-br',
            // A assinatura própria do MTE é um lockup 2,7:1 de TEXTO ("Ministério do / Trabalho e
            // Emprego" + bandeira). Renderizada no slot de 44px do card ela vira um borrão de
            // 3px de altura — conferido em print da vitrine, 2026-08-25. Como todo órgão federal
            // sem marca autônoma legível, fica com a assinatura `gov.br`, que é a que o portal
            // dele exibe. O nome do órgão continua no título do card e no `title` da imagem.
            'logo' => 'images/orgaos/govbr.png',
            'referencia_url' => 'https://www.gov.br/trabalho-e-emprego/logo.png',
        ],
        'ofac' => [
            'nome' => 'Office of Foreign Assets Control (OFAC)',
            'site' => 'https://ofac.treasury.gov/',
            // Selo do Tesouro americano, vetorial, recolorido do negativo publicado pelo site
            // do OFAC (o arquivo original é branco, para cabeçalho escuro). O PNG anterior era o
            // favicon de 16x16.
            'logo' => 'images/orgaos/ofac.svg',
            'referencia_url' => 'https://ofac.treasury.gov/themes/custom/gallatin/logo.svg',
        ],
        'oficialdata' => [
            // Fonte multi-origem: a CND Estadual sai de 27 SEFAZ, a Municipal de qualquer
            // prefeitura, e a Análise Fiscal é DERIVADA (não tem órgão emissor). Não existe
            // brasão honesto para esses cards — quem assina a entrega somos nós.
            'nome' => 'OficialData',
            'site' => 'https://oficialdata.com.br/',
            'logo' => 'images/orgaos/oficialdata.png',
            'referencia_url' => 'public/binary_files/logo/oficialdata-icon-512.png',
        ],
        'onr' => [
            'nome' => 'Operador Nacional do Sistema de Registro Eletrônico de Imóveis (ONR)',
            'site' => 'https://www.onr.org.br/',
            // Vetorial desde 2026-08-21. O PNG anterior era o favicon de 32x32 do site do ONR, e
            // no slot de 48px do hero da doc ele subia 1,5x — chegava borrado na tela. O símbolo
            // saiu do lockup oficial (`2021/07/Logo_branco.svg`) e foi recolorido para o navy da
            // marca; vetor não tem tamanho de origem para estourar.
            'logo' => 'images/orgaos/onr.svg',
            'referencia_url' => 'https://www.onr.org.br/wp-content/uploads/2021/07/Logo_branco.svg',
        ],
        'onu' => [
            'nome' => 'Organização das Nações Unidas (ONU)',
            'site' => 'https://www.un.org/',
            'logo' => 'images/orgaos/onu.svg',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Emblem_of_the_United_Nations.svg',
        ],
        'pge_sp' => [
            'nome' => 'Procuradoria Geral do Estado de São Paulo (PGE-SP)',
            'site' => 'https://www.pge.sp.gov.br/',
            // Brasão do estado, extraído da assinatura oficial em alta do Governo de SP. Vale
            // para os órgãos estaduais que não publicam marca própria em resolução usável — o
            // arquivo é compartilhado com `ses_sp`. O anterior era favicon de 16x16.
            'logo' => 'images/orgaos/governo-sp.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:SA%C3%9ADE_Governo_de_S%C3%A3o_Paulo.png',
        ],
        'pgfn' => [
            'nome' => 'Procuradoria-Geral da Fazenda Nacional (PGFN)',
            'site' => 'https://www.gov.br/pgfn/pt-br',
            'logo' => 'images/orgaos/pgfn.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Logomarca_Procuradoria-Geral_da_Fazenda_Nacional.png',
        ],
        'policia_civil_sp' => [
            'nome' => 'Polícia Civil do Estado de São Paulo',
            'site' => 'https://www.policiacivil.sp.gov.br/',
            'logo' => 'images/orgaos/policia-civil-sp.svg',
            'referencia_url' => 'https://www.policiacivil.sp.gov.br/',
        ],
        'policia_federal' => [
            'nome' => 'Polícia Federal',
            'site' => 'https://www.gov.br/pf/pt-br',
            'logo' => 'images/orgaos/policia-federal.svg',
            'referencia_url' => 'https://www.gov.br/pf/pt-br',
        ],
        'prefeitura_sp' => [
            'nome' => 'Prefeitura de São Paulo',
            'site' => 'https://capital.sp.gov.br/',
            // Brasão recortado da assinatura oficial em 1000x1000. O anterior era favicon de
            // 16x16 — e a marca aparece em 4 cards do catálogo.
            'logo' => 'images/orgaos/prefeitura-sp.png',
            'referencia_url' => 'https://prefeitura.sp.gov.br/documents/34276/25188012/logo_PrefSP_sem+fundo_horizontal_fundo+claro.png',
        ],
        'prefeitura_sao_luis' => [
            'nome' => 'Prefeitura de São Luís',
            'site' => 'https://www.saoluis.ma.gov.br/',
            // Brasão que a própria prefeitura imprime na certidão de débitos do imóvel.
            'logo' => 'images/orgaos/prefeitura-sao-luis.png',
            'referencia_url' => 'https://stm.semfaz.saoluis.ma.gov.br/credenciamento/template/saoluis/img/logo.png',
        ],
        'registro_civil' => [
            'nome' => 'Central de Informações do Registro Civil (CRC Nacional)',
            'site' => 'https://registrocivil.org.br/',
            // O símbolo das mãos é a marca do portal nacional do registro civil, que é a porta da
            // CRC — a base dos próprios cartórios, de onde saem a busca do assento e a certidão de
            // óbito. Fonte da arte: o ícone publicado pelo próprio portal, único formato em que
            // ele aparece isolado do nome.
            'logo' => 'images/orgaos/registro-civil.png',
            'referencia_url' => 'https://registrocivil.org.br/favicon/apple-touch-icon.png',
        ],
        'receita_federal' => [
            'nome' => 'Receita Federal do Brasil',
            'site' => 'https://www.gov.br/receitafederal/pt-br',
            'logo' => 'images/orgaos/receita-federal.svg',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Logo_Receita_Federal_do_Brasil.svg',
        ],
        'spu' => [
            'nome' => 'Secretaria do Patrimônio da União (SPU)',
            'site' => 'https://www.gov.br/gestao/pt-br/assuntos/patrimonio-da-uniao',
            // 🔴 O asset anterior era a assinatura BRANCA, e o `logo_fundo` navy que a
            // sustentava não chegava a todos os consumidores: no card do catálogo a marca saía
            // invisível (conferido em render, 2026-08-25). A SPU não publica marca própria em
            // fundo claro — como todo órgão do gov.br sem marca autônoma, cai na assinatura
            // `gov.br`, que é a que o portal deles de fato exibe.
            'logo' => 'images/orgaos/govbr.png',
            'referencia_url' => 'https://www.gov.br/gestao/logo.png',
        ],
        'sefaz_sp' => [
            'nome' => 'Secretaria da Fazenda e Planejamento do Estado de São Paulo (SEFAZ-SP)',
            'site' => 'https://portal.fazenda.sp.gov.br/',
            // Brasão do estado, o mesmo arquivo de `pge_sp` e `ses_sp`: órgão estadual paulista
            // sem marca própria em resolução usável leva a assinatura do Governo de SP, não uma
            // arte inventada. Entrou pelo CADIN estadual, que é gerido pela SEFAZ.
            'logo' => 'images/orgaos/governo-sp.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:SA%C3%9ADE_Governo_de_S%C3%A3o_Paulo.png',
        ],
        'sefaz_mg' => [
            'nome' => 'Secretaria de Estado de Fazenda de Minas Gerais (SEFAZ-MG)',
            'site' => 'https://www.fazenda.mg.gov.br/',
            // Símbolo do Governo de Minas, extraído da assinatura oficial do cabeçalho da SEFAZ
            // (a versão negativa: o texto branco fica de fora, sobra o triângulo).
            'logo' => 'images/orgaos/sefaz-mg.png',
            'referencia_url' => 'https://www.fazenda.mg.gov.br/export/system/modules/org.fazenda.mg.gov.br/resources/img/Logo_GOVERNO-DE-MINAS_Horizontal_RGB-NEGATIVA_2025.png',
        ],
        'semad' => [
            'nome' => 'Secretaria de Estado de Meio Ambiente e Desenvolvimento Sustentável de Minas Gerais (SEMAD)',
            'site' => 'https://semad.mg.gov.br/',
            // SVG oficial do portal da SEMAD, reduzido ao logotipo: o lockup completo tem 458x37
            // (12:1) e, no slot de 44px do card, sairia com 3px de altura. Os traçados são os
            // originais; só a viewBox mudou. Detalhe no cabeçalho do arquivo.
            'logo' => 'images/orgaos/semad.svg',
            'referencia_url' => 'https://semad.mg.gov.br/documents/38374/1827762/semad.svg',
        ],
        'ses_sp' => [
            'nome' => 'Secretaria de Estado da Saúde de São Paulo (SIVISA/CVS)',
            'site' => 'https://www.saude.sp.gov.br/',
            // Mesmo brasão estadual de `pge_sp`: o CVS não publica marca própria e o domínio
            // `cvs.saude.sp.gov.br` nem resolve mais (conferido 2026-08-25).
            'logo' => 'images/orgaos/governo-sp.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:SA%C3%9ADE_Governo_de_S%C3%A3o_Paulo.png',
        ],
        'sicar' => [
            'nome' => 'Sistema Nacional de Cadastro Ambiental Rural (SICAR)',
            'site' => 'https://www.car.gov.br/',
            // Assinatura `gov.br`. Órgão federal que não publica marca própria usa a marca do
            // governo — é a que o portal dele de fato exibe no cabeçalho. Compartilhada com
            // `carf`, `ministerio_fazenda` e `spu`.
            // O único ativo do portal do SICAR é um lockup antigo de 300x50 com o símbolo do
            // Serviço Florestal em ~60px — pequeno demais para o slot.
            'logo' => 'images/orgaos/govbr.png',
            'referencia_url' => 'https://www.gov.br/carf/logo.png',
        ],
        'sintegra' => [
            'nome' => 'Sistema Integrado de Informações sobre Operações Interestaduais com Mercadorias e Serviços (SINTEGRA)',
            'site' => 'https://www.sintegra.gov.br/',
            // Arte publicada pelo próprio portal. O SVG local apenas preserva o GIF oficial em
            // um contêiner com dimensões intrínsecas, sem hotlink nem ampliação nos slots da UI.
            'logo' => 'images/orgaos/sintegra.svg',
            'referencia_url' => 'https://www.sintegra.gov.br/figuras/logo.gif',
        ],
        'stj' => [
            'nome' => 'Superior Tribunal de Justiça (STJ)',
            'site' => 'https://www.stj.jus.br/',
            // 🔴 Marca larga NÃO cabe no slot: o card do catálogo dá 44px quadrados, o que sobra
            // para uma marca de proporção R é 36/R px de altura. Acima de ~2,5:1 o desenho chega
            // à tela com menos de 14px e vira borrão (medido em print, 2026-08-25). Por isso o
            // ativo local é o SÍMBOLO recortado do lockup, não o lockup: o nome do órgão já vem
            // escrito ao lado, em texto.
            'logo' => 'images/orgaos/stj.png',
            'referencia_url' => 'https://www.stj.jus.br/',
        ],
        'tce_sp' => [
            'nome' => 'Tribunal de Contas do Estado de São Paulo (TCE-SP)',
            'site' => 'https://www.tce.sp.gov.br/',
            'logo' => 'images/orgaos/tce-sp.jpg',
            'referencia_url' => 'https://www.tce.sp.gov.br/',
        ],
        'tcu' => [
            'nome' => 'Tribunal de Contas da União (TCU)',
            'site' => 'https://portal.tcu.gov.br/',
            'logo' => 'images/orgaos/tcu.png',
            'referencia_url' => 'https://logodownload.org/tcu-logo-tribunal-de-contas-da-uniao-logo/',
        ],
        'tjac' => [
            'nome' => 'Tribunal de Justiça do Estado do Acre (TJAC)',
            'site' => 'https://www.tjac.jus.br/',
            // Símbolo oficial em placa vermelha, o ícone que o próprio portal publica em 192x192.
            // O logo do cabeçalho é lockup horizontal (3:1, SVG) e sairia com o desenho abaixo de
            // 14px no slot do card — mesma razão da CAIXA. A placa é a do TRF6, em outra cor.
            'logo' => 'images/orgaos/tjac.png',
            'referencia_url' => 'https://www.tjac.jus.br/wp-content/uploads/2025/01/cropped-favicon-192x192.png',
        ],
        'tjal' => [
            'nome' => 'Tribunal de Justiça do Estado de Alagoas (TJAL)',
            'site' => 'https://www.tjal.jus.br/',
            // Marca oficial do tribunal (a mesma do bucket `tribunais`), que o portal só publica em
            // BRANCO: vai sobre o azul do próprio cabeçalho dele. Até 28/11/2026 era o brasão do
            // estado; o PDF passou a usar a versão achatada em `orgaos/pdf/`, então o fundo vale lá.
            'logo' => 'images/orgaos/tjal-oficial.png',
            'logo_fundo' => '#193a60',
            'referencia_url' => 'https://www.tjal.jus.br/img/tjal/tjal-logo.png',
        ],
        'tjam' => [
            'nome' => 'Tribunal de Justiça do Estado do Amazonas (TJAM)',
            'site' => 'https://www.tjam.jus.br/',
            // Brasão do tribunal, o `tjam-brasao-grande` que o próprio portal usa no cabeçalho.
            'logo' => 'images/orgaos/tjam.png',
            'referencia_url' => 'https://www.tjam.jus.br/images/2022/theme/tjam-brasao-grande-1.png',
        ],
        'tjce' => [
            'nome' => 'Tribunal de Justiça do Estado do Ceará (TJCE)',
            'site' => 'https://www.tjce.jus.br/',
            // Símbolo das colunas, isolado, no ícone 192x192 que o portal publica. A marca do
            // cabeçalho é o lockup "TJCE Tribunal de Justiça" em 301x98 — larga e em baixa demais
            // para o slot.
            'logo' => 'images/orgaos/tjce.png',
            'referencia_url' => 'https://portal.tjce.jus.br/uploads/2024/03/cropped-ICOTJCE-192x192.png',
        ],
        'tjba' => [
            'nome' => 'Tribunal de Justiça do Estado da Bahia (TJBA)',
            'site' => 'https://www.tjba.jus.br/portal/',
            // O brasão ORIGINAL que o portal publica como ícone, 512x512 sem corte, reduzido para
            // 256 com alfa preservado. ⚠️ Não usar `logotipo-tjba-300x111` (2,70:1) nem
            // `logo-tjba-dourada` (1,34:1): o slot da vitrine é QUADRADO de 44px, e acima de 2,5:1
            // a marca vira borrão ([[project-marca-orgao-slot-44px]]).
            // 🔴 A quantização para paleta (`imagetruecolortopalette`) derruba o alfa e devolve
            // fundo PRETO — cairia de 45 KB para 14 KB e estragaria o card. Fica truecolor.
            'logo' => 'images/orgaos/tjba.png',
            'referencia_url' => 'https://www.tjba.jus.br/portal/wp-content/uploads/2026/05/ico-brasao.png',
        ],
        'tjdft' => [
            'nome' => 'Tribunal de Justiça do Distrito Federal e dos Territórios (TJDFT)',
            'site' => 'https://www.tjdft.jus.br/',
            // A marca QUADRADA (250x250) que o próprio portal publica como `og:image`, rotulada
            // "Logo TJDFT". A do cabeçalho é o lockup de 344x100 — 3,4:1, acima do teto de 2,5:1
            // do slot de 44px, e sairia borrada.
            'logo' => 'images/orgaos/tjdft.jpg',
            'referencia_url' => 'https://www.tjdft.jus.br/logo2.jpg',
        ],
        // Brasão de armas do ESTADO de Goiás, não do tribunal — mesma escolha do TJAL/TJMS: o
        // tribunal não tem marca própria no Commons, e o brasão estadual é o mais próximo honesto.
        // Domínio público, SVG vetorial (62 KB), verificado visualmente antes de entrar.
        'tjgo' => [
            'nome' => 'Tribunal de Justiça do Estado de Goiás (TJGO)',
            'site' => 'https://www.tjgo.jus.br/',
            'logo' => 'images/orgaos/tjgo.svg',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Bras%C3%A3o_de_Goi%C3%A1s.svg',
        ],
        'tjmg' => [
            'nome' => 'Tribunal de Justiça do Estado de Minas Gerais (TJMG)',
            'site' => 'https://www.tjmg.jus.br/',
            // Só o símbolo: o lockup é 4582x2553 (1,8:1) e a sigla ao lado sairia ilegível no
            // slot quadrado. O portal responde 403 a coleta direta.
            'logo' => 'images/orgaos/tjmg.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Tribunaldejusti%C3%A7aMG.png',
        ],
        // Brasão de armas do ESTADO de Mato Grosso, não do tribunal — mesmo critério do TJGO
        // acima. Domínio público, PNG 330px (thumbnail servido pela própria Commons a partir do
        // arquivo de 1 MB — a versão em SVG do acervo está com traçado ruim, categoria "poorly
        // traced elements", por isso o raster pequeno em vez do vetor). Verificado visualmente.
        'tjmt' => [
            'nome' => 'Tribunal de Justiça do Estado de Mato Grosso (TJMT)',
            'site' => 'https://www.tjmt.jus.br/',
            'logo' => 'images/orgaos/tjmt.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Bras%C3%A3o_de_Mato_Grosso_-_2.png',
        ],
        'tjms' => [
            'nome' => 'Tribunal de Justiça de Mato Grosso do Sul (TJMS)',
            'site' => 'https://www.tjms.jus.br/',
            // Marca oficial do tribunal, a mesma do bucket `tribunais`. Até 28/11/2026 era a
            // bandeira do estado, de quando o portal não respondia daqui (2026-08-25).
            'logo' => 'images/orgaos/tjms-oficial.svg',
            'referencia_url' => 'https://www.tjms.jus.br/img/logotjms.svg',
        ],
        // Reusa o ativo já validado no bucket `tribunais` (modal de cobertura) — mesmo arquivo,
        // mesma procedência. Faltava só a entrada AQUI (vitrine/`por_fonte`): o Projudi do TJPR
        // era a primeira fonte do tribunal a entrar no catálogo à la carte, então ninguém tinha
        // precisado disto antes.
        'tjpr' => [
            'nome' => 'Tribunal de Justiça do Paraná (TJPR)',
            'site' => 'https://www.tjpr.jus.br/',
            'logo' => 'images/orgaos/tjpr.png',
            // Marca BRANCA: sem este fundo o card e o PDF mostravam um quadrado vazio (28/11/2026).
            'logo_fundo' => '#193a60',
            'referencia_url' => 'https://projudi.tjpr.jus.br/projudi/imagens/marcaTJPR-apenas-sigla-horizontal-branco.png',
        ],
        'tjrj' => [
            'nome' => 'Tribunal de Justiça do Estado do Rio de Janeiro (TJRJ)',
            'site' => 'https://www.tjrj.jus.br/',
            'logo' => 'images/orgaos/tjrj.png',
            'referencia_url' => 'https://www.tjrj.jus.br/logos-do-tjrj-para-baixar',
        ],
        'tjrs' => [
            'nome' => 'Tribunal de Justiça do Estado do Rio Grande do Sul (TJRS)',
            'site' => 'https://www.tjrs.jus.br/',
            // O ícone QUADRADO que o próprio portal publica (180x180), com o brasão de armas do
            // estado. As marcas do cabeçalho e do rodapé são lockups horizontais e sairiam
            // ilegíveis no slot de 44px.
            'logo' => 'images/orgaos/tjrs.png',
            'referencia_url' => 'https://www.tjrs.jus.br/novo/wp-content/themes/tjrs/images/icons/icon-180x180.png',
        ],
        // A marca já existia em `orgaos.tribunais.tjsc` (modais de /app/processos) — faltava
        // aqui, é outro array. Mesmo arquivo de logo, mesma procedência.
        'tjsc' => [
            'nome' => 'Tribunal de Justiça do Estado de Santa Catarina (TJSC)',
            'site' => 'https://www.tjsc.jus.br/',
            'logo' => 'images/orgaos/tjsc.png',
            'referencia_url' => 'https://www.tjsc.jus.br/',
        ],
        // ── 12 TJs sem marca local até 2026-09-30 (modal "Estados e tribunais" do monitoramento por OAB) ──
        // Mesmo critério do TJGO/TJMT acima: marca própria do tribunal quando existe em fonte
        // confiável (TJRN: brasão do TJRN; TJSE: "Poder Judiciário do Estado de Sergipe"; TJPE: brasão
        // do estado na versão do Poder Judiciário); senão o brasão do ESTADO. Todos do Wikimedia
        // Commons, miniatura de 256px servida pelo próprio Commons, conferidos visualmente numa
        // prancha antes de entrar. 🔴 TJPI e TJRO são CC BY-SA 4.0 — a atribuição é a página em
        // `referencia_url`; os demais são domínio público/CC0.
        'tjap' => [
            'nome' => 'Tribunal de Justiça do Estado do Amapá (TJAP)',
            'site' => 'https://www.tjap.jus.br/',
            // Símbolo do tribunal (balança e TJ), do portal, desde 28/11/2026; antes, brasão do estado.
            'logo' => 'images/orgaos/tjap-oficial.png',
            'referencia_url' => 'https://www.tjap.jus.br/portal/images/imagens/portal/logo-tjap.png',
        ],
        'tjes' => [
            'nome' => 'Tribunal de Justiça do Estado do Espírito Santo (TJES)',
            'site' => 'https://www.tjes.jus.br/',
            'logo' => 'images/orgaos/tjes.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Bras%C3%A3o_do_Esp%C3%ADrito_Santo.svg', // Public domain
        ],
        'tjma' => [
            'nome' => 'Tribunal de Justiça do Estado do Maranhão (TJMA)',
            'site' => 'https://www.tjma.jus.br/',
            'logo' => 'images/orgaos/tjma.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Bras%C3%A3o_do_Maranh%C3%A3o.svg', // Public domain
        ],
        'tjpa' => [
            'nome' => 'Tribunal de Justiça do Estado do Pará (TJPA)',
            'site' => 'https://www.tjpa.jus.br/',
            'logo' => 'images/orgaos/tjpa.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Bras%C3%A3o_do_Par%C3%A1.svg', // Public domain
        ],
        'tjpb' => [
            'nome' => 'Tribunal de Justiça da Paraíba (TJPB)',
            'site' => 'https://www.tjpb.jus.br/',
            'logo' => 'images/orgaos/tjpb.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Bras%C3%A3o_da_Para%C3%ADba.svg', // Public domain
        ],
        'tjpe' => [
            'nome' => 'Tribunal de Justiça de Pernambuco (TJPE)',
            'site' => 'https://www.tjpe.jus.br/',
            'logo' => 'images/orgaos/tjpe.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Bras%C3%A3o_do_Estado_de_Pernambuco_(Poder_Judici%C3%A1rio).png', // Public domain
        ],
        'tjpi' => [
            'nome' => 'Tribunal de Justiça do Estado do Piauí (TJPI)',
            'site' => 'https://www.tjpi.jus.br/',
            'logo' => 'images/orgaos/tjpi.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Bras%C3%A3o_do_Piau%C3%AD.png', // CC BY-SA 4.0
        ],
        'tjrn' => [
            'nome' => 'Tribunal de Justiça do Rio Grande do Norte (TJRN)',
            'site' => 'https://www.tjrn.jus.br/',
            'logo' => 'images/orgaos/tjrn.jpg',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Brasao_TJRN.jpg', // Public domain
        ],
        'tjro' => [
            'nome' => 'Tribunal de Justiça do Estado de Rondônia (TJRO)',
            'site' => 'https://www.tjro.jus.br/',
            // Símbolo do tribunal (o prédio), recortado da marca do cabeçalho do portal (28/11/2026).
            'logo' => 'images/orgaos/tjro-oficial.png',
            'referencia_url' => 'https://www.tjro.jus.br/templates/portal_tjro_helix_j6/images/presets/default/logo.png',
        ],
        'tjrr' => [
            'nome' => 'Tribunal de Justiça do Estado de Roraima (TJRR)',
            'site' => 'https://www.tjrr.jus.br/',
            // Símbolo do Poder Judiciário de Roraima, do portal, em BRANCO (28/11/2026).
            'logo' => 'images/orgaos/tjrr-oficial.png',
            'logo_fundo' => '#193a60',
            'referencia_url' => 'https://www.tjrr.jus.br/images/01_Site/logo_site_1.png',
        ],
        'tjse' => [
            'nome' => 'Tribunal de Justiça do Estado de Sergipe (TJSE)',
            'site' => 'https://www.tjse.jus.br/',
            'logo' => 'images/orgaos/tjse.jpg',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:LogoTjseGrande.jpg', // CC0
        ],
        'tjto' => [
            'nome' => 'Tribunal de Justiça do Estado do Tocantins (TJTO)',
            'site' => 'https://www.tjto.jus.br/',
            'logo' => 'images/orgaos/tjto.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Bras%C3%A3o_do_Tocantins.svg', // Public domain
        ],
        'tjsp' => [
            'nome' => 'Tribunal de Justiça do Estado de São Paulo (TJSP)',
            'site' => 'https://www.tjsp.jus.br/',
            'logo' => 'images/orgaos/tjsp.png',
            'referencia_url' => 'https://www.tjsp.jus.br/',
        ],
        'trf1' => [
            'nome' => 'Tribunal Regional Federal da 1ª Região (TRF1)',
            'site' => 'https://www.trf1.jus.br/',
            // Símbolo compartilhado da Justiça Federal — ver o comentário de `trf2`.
            'logo' => 'images/orgaos/justica-federal.svg',
            'referencia_url' => 'https://www.trf2.jus.br/themes/custom/pun_barrio5/logo.svg',
        ],
        'trf2' => [
            'nome' => 'Tribunal Regional Federal da 2ª Região (TRF2)',
            'site' => 'https://www.trf2.jus.br/',
            // 🔴 O PNG anterior não era o TRF2: era o ícone do Drupal (a gota azul do CMS que
            // serve o portal), capturado por engano em 32x32.
            //
            // O símbolo da Justiça Federal é UM só, compartilhado por CJF e pelos TRFs — a
            // geometria vetorial saiu do logo oficial do TRF2 (versão negativa, para cabeçalho
            // escuro) e foi recolorida na paleta institucional. Por isso `cjf`, `trf2` e `trf3`
            // apontam para o mesmo arquivo: a marca é a mesma, e o nome do órgão no card é quem
            // distingue. O TRF5 tem SVG próprio (com os gradientes dele) e o TRF6 tem símbolo
            // próprio em versão positiva.
            'logo' => 'images/orgaos/justica-federal.svg',
            'referencia_url' => 'https://www.trf2.jus.br/themes/custom/pun_barrio5/logo.svg',
        ],
        'trf3' => [
            'nome' => 'Tribunal Regional Federal da 3ª Região (TRF3)',
            'site' => 'https://www.trf3.jus.br/',
            // Símbolo compartilhado da Justiça Federal — ver o comentário de `trf2`. O portal do
            // TRF3 não respondeu à coleta (2026-08-25) e o PNG anterior era favicon de 16x16.
            'logo' => 'images/orgaos/justica-federal.svg',
            'referencia_url' => 'https://www.trf2.jus.br/themes/custom/pun_barrio5/logo.svg',
        ],
        'trf4' => [
            'nome' => 'Tribunal Regional Federal da 4ª Região (TRF4)',
            'site' => 'https://www.trf4.jus.br/',
            // Símbolo compartilhado da Justiça Federal — ver o comentário de `trf2`.
            'logo' => 'images/orgaos/justica-federal.svg',
            'referencia_url' => 'https://www.trf2.jus.br/themes/custom/pun_barrio5/logo.svg',
        ],
        'trf5' => [
            'nome' => 'Tribunal Regional Federal da 5ª Região (TRF5)',
            'site' => 'https://www.trf5.jus.br/',
            // SVG oficial do portal do TRF5, com a viewBox reduzida ao símbolo: o lockup
            // completo é 109x46 (2,4:1) e no slot quadrado do card sairia com 18px de altura.
            'logo' => 'images/orgaos/trf5.svg',
            'referencia_url' => 'https://www.trf5.jus.br/templates/portalTRF5/images/logo.svg',
        ],
        'trf6' => [
            'nome' => 'Tribunal Regional Federal da 6ª Região (TRF6)',
            'site' => 'https://www.trf6.jus.br/',
            // Símbolo próprio publicado pelo portal do TRF6, já em versão positiva (fundo azul
            // embutido) — por isso não usa o `justica-federal.svg` compartilhado.
            'logo' => 'images/orgaos/trf6.png',
            'referencia_url' => 'https://portal.trf6.jus.br/wp-content/uploads/2022/03/cropped-Institucional-192x192.png',
        ],
        'tse' => [
            'nome' => 'Tribunal Superior Eleitoral (TSE)',
            'site' => 'https://www.tse.jus.br/',
            'logo' => 'images/orgaos/tse.png',
            'referencia_url' => 'https://commons.wikimedia.org/wiki/File:Tribunal_Superior_Eleitoral.png',
        ],
        'justica_trabalho' => [
            'nome' => 'Justiça do Trabalho',
            'site' => 'https://www.tst.jus.br/',
            'logo' => 'images/orgaos/justica-trabalho.svg',
            'referencia_url' => 'https://portal.trt3.jus.br/++theme++trt3.subthemes5.diazo/internet2019/assets/img/logo.svg?v=2',
        ],
        'tst' => [
            'nome' => 'Tribunal Superior do Trabalho (TST)',
            'site' => 'https://www.tst.jus.br/',
            'logo' => 'images/orgaos/tst.png',
            'referencia_url' => 'https://www.tst.jus.br/',
        ],
    ],

    /*
    | A mesma marca pode identificar várias consultas. Fontes multi-origem (por
    | exemplo CND estadual/municipal) ficam deliberadamente sem mapeamento e usam
    | o monograma da categoria, para não atribuir o produto ao órgão errado.
    */
    'estudio' => [
        'credito_score_pf' => ['nome' => 'Boa Vista', 'logo' => 'images/orgaos/boavista.svg', 'logo_fundo' => '#ffffff'],
        'credito_score_pj' => ['nome' => 'Boa Vista', 'logo' => 'images/orgaos/boavista.svg', 'logo_fundo' => '#ffffff'],
        'serasa' => ['nome' => 'Serasa', 'logo' => 'images/orgaos/serasa.svg', 'logo_fundo' => '#ffffff'],
        'serasa-nome' => ['nome' => 'Serasa', 'logo' => 'images/orgaos/serasa-nome.svg', 'logo_fundo' => '#ffffff'],
        'protestos' => ['nome' => 'Cenprot', 'logo' => 'images/orgaos/cenprot.png', 'logo_fundo' => '#ffffff'],
        'quod_restritivo_acoes' => ['nome' => 'Quod', 'logo' => 'images/orgaos/quod-estudio.png', 'logo_fundo' => '#ffffff'],
        'cadastro_quod' => ['nome' => 'Quod', 'logo' => 'images/orgaos/quod-estudio.png', 'logo_fundo' => '#ffffff'],
    ],

    'por_fonte' => [
        'cadastro_pf' => 'receita_federal',
        'sintegra' => 'sintegra',
        'quitacao_eleitoral' => 'tse',
        'antecedentes_pf' => 'policia_federal',
        'antecedentes_sp' => 'policia_civil_sp',
        'mandado_prisao' => 'cnj',

        'certidao_stj' => 'stj',
        'certidao_stj_direta' => 'stj',
        'certidao_mpf_direta' => 'mpf',
        'certidao_trf3_direta' => 'trf3',
        'certidao_trf6_civel_direta' => 'trf6',
        'certidao_trf6_criminal_direta' => 'trf6',
        'certidao_mpt_direta' => 'mpt',
        'ceat_trt_digital_direta' => 'tst',
        'ceat_trt_direta' => 'tst',
        'certidao_trf' => 'cjf',
        'certidao_trf_criminal' => 'cjf',
        'certidao_trf_direta' => 'cjf',
        'certidao_trf_criminal_direta' => 'cjf',
        'certidao_trf_eleitoral' => 'cjf',
        'ceat_trt' => 'tst',
        'certidao_mpt' => 'mpt',
        'certidao_mpf' => 'mpf',
        'certidao_tjes' => 'tjes',
        'certidao_tjes_civel_2g' => 'tjes',
        'certidao_tjes_criminal_2g' => 'tjes',
        'certidao_tjpa_civel' => 'tjpa',
        'certidao_trf3' => 'trf3',
        // Mesmo defeito de novo (ver nota abaixo): a marca `tjsc` já existia (usada pelas fontes
        // de PROCESSO), só faltava esta linha pra certidão herdar o mesmo logo.
        'certidao_tjsc_civel_1g' => 'tjsc',
        'certidao_tjsc_civel_2g' => 'tjsc',
        'certidao_tjsc' => 'tjsc',
        // Mesmo tribunal de `tjsp_primeiro_grau`, que já estava mapeado: a certidão ficava sem
        // marca no catálogo só porque a chave nunca entrou aqui.
        'certidao_tjsp' => 'tjsp',
        'certidao_tjsp_civel_2grau' => 'tjsp',
        // 🔴 As duas criminais nasceram em 2026-09-10 SEM esta linha e o card saía sem a marca do
        // tribunal — o mesmo defeito que a nota de cima descreve para a `certidao_tjsp`, repetido
        // porque este arquivo não aparece na busca por quem pluga uma fonte nova.
        'certidao_tjsp_criminal_2grau' => 'tjsp',
        'certidao_tjsp_criminal_eproc' => 'tjsp',
        // As 5 certidões de distribuição saem do MESMO tribunal — uma marca só, como no TJMG.
        'certidao_tjsp_falencias' => 'tjsp',
        'certidao_tjsp_inventarios' => 'tjsp',
        'certidao_tjsp_civel' => 'tjsp',
        'certidao_tjsp_criminal' => 'tjsp',
        'certidao_tjsp_execucao_penal' => 'tjsp',
        'certidao_tjsp_falencias_direta' => 'tjsp',
        'certidao_tjsp_inventarios_direta' => 'tjsp',
        'certidao_tjsp_civel_direta' => 'tjsp',
        'certidao_tjsp_criminal_direta' => 'tjsp',
        'certidao_tjsp_execucao_penal_direta' => 'tjsp',
        // As 3 do eproc: o card do resultado leva a chave da DIRETA quando ela protocola — sem estas
        // linhas a certidão saía sem logo (lote 801, 2026-09-29).
        'certidao_tjsp_direta' => 'tjsp',
        'certidao_tjsp_civel_2grau_direta' => 'tjsp',
        'certidao_tjsp_criminal_eproc_direta' => 'tjsp',
        // O SIAM lista processos de SEMAD, FEAM, IEF e IGAM, mas quem OPERA o sistema é a SEMAD —
        // as outras três são entidades vinculadas a ela. A marca do card é a do órgão que
        // responde, não a do sistema: o wordmark "SIAM" do portal só existe como GIF de 98x52,
        // que não escala.
        'siam_processos' => 'semad',
        // O portal da CETESB segue atrás de WAF (`202` com corpo vazio a `curl`, reconferido
        // 2026-08-25), mas a marca não precisa vir dele: o símbolo oficial está publicado no
        // Commons e agora é ativo local, como qualquer outro.
        'cetesb_licenciamento' => 'cetesb',
        'cetesb_areas_contaminadas' => 'cetesb',

        // Minas: TRF6 é a porta federal do estado e o TJMG a estadual.
        'certidao_trf6_civel' => 'trf6',
        'certidao_trf6_criminal' => 'trf6',
        'certidao_trf3_criminal' => 'trf3',
        'certidao_trf3_eleitoral' => 'trf3',
        'certidao_trf6_eleitoral' => 'trf6',
        'trf6_eproc_processos' => 'trf6',
        'trf6_eproc_segundo_grau' => 'trf6',
        'trf2_eproc_rj_primeiro_grau' => 'trf2',
        'trf2_eproc_es_primeiro_grau' => 'trf2',
        'trf2_eproc_segundo_grau' => 'trf2',
        'trf5_pje_segundo_grau' => 'trf5',
        'trf5_pje_primeiro_grau' => 'trf5',
        'trf3_pje_primeiro_grau' => 'trf3',
        'trf3_pje_segundo_grau' => 'trf3',
        'tjrn_pje_primeiro_grau' => 'tjrn',
        'tjrn_pje_segundo_grau' => 'tjrn',
        'tjpb_pje_primeiro_grau' => 'tjpb',
        'trf4_processos_primeiro_grau' => 'trf4',
        'tjsp_eproc_distribuicao' => 'tjsp',
        'tjsp_eproc_distribuicao_primeiro_grau' => 'tjsp',
        'tjsp_eproc_distribuicao_segundo_grau' => 'tjsp',
        'tjsp_eproc_primeiro_grau' => 'tjsp',
        'tjsp_eproc_segundo_grau' => 'tjsp',
        'trf4_processos_segundo_grau' => 'trf4',
        'tjmg_processos' => 'tjmg',
        // As duas certidões judiciais estaduais de MG (portal RUPE) usam a mesma marca do tribunal.
        'certidao_tjmg_civel' => 'tjmg',
        'certidao_tjmg_criminal' => 'tjmg',
        'tjgo_projudi_processos' => 'tjgo',
        'tjgo_projudi_processos_primeiro_grau' => 'tjgo',
        'tjgo_projudi_processos_segundo_grau' => 'tjgo',
        'certidao_tjmt_civel' => 'tjmt',
        'certidao_tjmt_criminal' => 'tjmt',
        'certidao_tjmt_civel_2g' => 'tjmt',
        'certidao_tjmt_criminal_2g' => 'tjmt',
        'certidao_tjmt_eleitoral_1g' => 'tjmt',
        'certidao_tjmt_eleitoral_2g' => 'tjmt',
        'tjmt_processos' => 'tjmt',
        'tjmt_processos_primeiro_grau' => 'tjmt',
        'tjmt_processos_segundo_grau' => 'tjmt',
        'trf1_pje_primeiro_grau' => 'trf1',
        'trf1_pje_segundo_grau' => 'trf1',
        'sefaz_mg_protesto' => 'sefaz_mg',
        // IEF é autarquia do SISEMA, o mesmo sistema do SIAM — a marca é a da SEMAD, como lá.
        'certidao_florestal_mg' => 'semad',
        'svma_certidao_ambiental' => 'prefeitura_sp',
        'certidao_mpsp_civel' => 'mpsp',
        'certidao_mpsp_criminal' => 'mpsp',
        'sefaz_mg_cadin' => 'sefaz_mg',
        // CDT emitida direto no portal da SEFAZ-MG (caminho de execução da `cnd_estadual` em MG).
        // A `cnd_estadual` genérica não tem marca porque muda de SEFAZ a cada UF; esta tem, porque
        // é de um estado só.
        'cnd_estadual_direta_mg' => 'sefaz_mg',

        'certidao_tjms' => 'tjms',
        'certidao_tjms_direta' => 'tjms',
        'certidao_tjms_criminal' => 'tjms',
        'certidao_tjms_falencia' => 'tjms',
        'certidao_tjms_crime_militar' => 'tjms',
        'certidao_tjms_inventarios' => 'tjms',

        // As duas saem do MTE: o cadastro de empregadores do trabalho escravo é da Secretaria de
        // Inspeção do Trabalho, órgão do ministério.
        'sit_trabalho_escravo' => 'mte',
        'mte_certidao_debitos' => 'mte',
        'mte_certidao_debitos_direta' => 'mte',

        'cade_processos' => 'cade',
        'carf_processo' => 'carf',
        'comprot_processo' => 'ministerio_fazenda',
        'mapa_propriedade' => 'sicar',
        'valor_imovel_vendas' => 'prefeitura_sp',
        'car_imovel' => 'sicar',
        'car_demonstrativo' => 'sicar',
        'sivisa_sp' => 'ses_sp',

        // 🔴 CND Estadual (27 SEFAZ), CND Municipal (qualquer prefeitura) e Análise Fiscal
        // (derivada, sem órgão emissor) NÃO entram aqui: não existe brasão que sirva para as 27
        // origens ao mesmo tempo. Já carregaram a marca da casa e o efeito foi pior — três cards
        // vizinhos com a MESMA arte, e o slot deixou de identificar a fonte. Hoje elas caem na
        // placa de sigla (`orgaos.siglas` + `<x-marca-fonte>`), que é diferente em cada card.

        'certidao_tcu' => 'tcu',
        'tcu_cnp' => 'tcu',
        'tcu_cni_inidoneo' => 'tcu',
        'tcu_cni_inabilitado' => 'tcu',
        'tcu_contas_irregulares' => 'tcu',
        'tcu_contas_irregulares_eleitoral' => 'tcu',
        'improbidade' => 'cnj',
        'cgu_cnc' => 'cgu',
        'cgu_cnc_agente_publico' => 'cgu',
        'ceis' => 'cgu',
        'cnep' => 'cgu',
        'cepim' => 'cgu',
        'leniencia' => 'cgu',
        'ceaf' => 'cgu',
        'pep_cgu' => 'cgu',
        'garantia_safra' => 'cgu',
        'tce_sp_apenados' => 'tce_sp',
        'ofac_sancoes' => 'ofac',
        'onu_sancoes' => 'onu',
        'icij_offshore_leaks' => 'icij',

        'ambiental_documento' => 'ibama',
        'ibama_embargos' => 'ibama',
        'ibama_debitos' => 'ibama',
        'ibama_regularidade' => 'ibama',
        'ibama_autuacoes' => 'ibama',

        'bcb_valores_receber' => 'banco_central',
        'inpi_marcas_titular' => 'inpi',

        'sigef_parcelas' => 'incra',
        'imoveis_iptu' => 'prefeitura_sao_luis',
        'spu_dados_imoveis' => 'spu',
        'spu_certidao_imoveis' => 'spu',
        'cafir_imovel' => 'receita_federal',
        'cib_imovel' => 'receita_federal',
        'rfb_representacao_penal' => 'receita_federal',
        'nirf_imovel' => 'receita_federal',
        'nirf_imovel_direta' => 'receita_federal',
        'sncr_ccir' => 'incra',
        'sncr_ccir_direta' => 'incra',
        'onr_mapa_registro' => 'onr',
        'registradores_matricula' => 'onr',
        'registradores_certidao' => 'onr',
        // Caminhos próprios do RI Digital: o card leva a chave que RODOU, então a marca é a mesma da vendida.
        'registradores_matricula_direta' => 'onr',
        'registradores_certidao_direta' => 'onr',
        'registradores_cadeia_dominial' => 'onr',
        'registradores_pesquisa_qualificada' => 'onr',
        'registradores_certidao_onus' => 'onr',
        'registradores_certidao_vintenaria' => 'onr',
        'registradores_certidao_transcricao' => 'onr',
        'registradores_documento_arquivado' => 'onr',
        'registradores_monitor_registral' => 'onr',
        'registradores_eprotocolo' => 'onr',
        'pesquisa_previa_nacional' => 'onr',
        'cnib_indisponibilidade' => 'onr',
        'registradores_certidao_propriedade' => 'onr',
        'registradores_certidao_pacto' => 'onr',
        'registradores_certidao_condominio' => 'onr',
        'registradores_certidao_livro3_garantias' => 'onr',
        'registradores_certidao_livro3_auxiliar' => 'onr',
        'registradores_certidao_agronegocio' => 'onr',
        'registradores_certidao_quesitos' => 'onr',
        'registradores_certidao_negativa_penhor' => 'onr',
        'registradores_certidao_usucapiao' => 'onr',
        'registradores_certidao_situacao_juridica' => 'onr',
        // A Pesquisa Prévia sai do MESMO ONR que as três acima (é o serviço 6 do PNB, contra o
        // mesmo balcão), e ficava sem marca no card só porque a chave nunca foi mapeada aqui.
        'pesquisa_previa_bens' => 'onr',
        'pref_sp_valor_referencia' => 'prefeitura_sp',
        'pref_sp_divida_ativa' => 'prefeitura_sp',
        'pref_sp_cadin' => 'prefeitura_sp',

        'tjsp_primeiro_grau' => 'tjsp',
        'tjsp_segundo_grau' => 'tjsp',
        // As gêmeas gratuitas lidas direto do e-SAJ: mesmo tribunal, mesma marca. Sem estas duas
        // linhas o card da API cairia no nome de fallback ("OficialData") — a nossa marca no lugar
        // da do tribunal, que é justamente o que o mapa existe para impedir.
        'tjsp_esaj_primeiro_grau' => 'tjsp',
        'tjsp_esaj_segundo_grau' => 'tjsp',
        'tjrj_processos' => 'tjrj',
        'tjrj_eproc_processos' => 'tjrj',
        'tse_processos' => 'tse',
        'trf2_processos' => 'trf2',
        'trf5_processos' => 'trf5',
        'mp_sp_inquerito_civil' => 'mpsp',
        'cvm_processo_administrativo' => 'cvm',
        'cnj_seeu_processos' => 'cnj',

        'pgfn_devedores' => 'pgfn',
        'protestos' => 'cenprot',
        // Base agregada pela Sollos; a maior parte do que ela traz é dívida ativa da União (SIDA).
        'cadin_nacional' => 'pgfn',
        // Banco Nacional de Falências e Recuperações: a origem é o TST (`tribunal/tst/
        // banco-falencias`), a mesma da CNDT e do CEAT.
        'falencias' => 'tst',
        'pge_sp_divida_ativa' => 'pge_sp',
        'pge_sp_cndt' => 'pge_sp',

        'cadastro' => 'receita_federal',
        // A participação societária sai do dump mensal da própria RFB. Sem este mapa, o catálogo
        // e o canvas caíam no monograma genérico apesar de a origem institucional ser inequívoca.
        'participacao_societaria' => 'receita_federal',
        'cnd_federal' => 'receita_federal',
        'cnd_federal_direta' => 'receita_federal',
        'crf_fgts' => 'caixa',
        'cndt' => 'tst',
        'receita_situacao_fiscal' => 'receita_federal',
        'pref_sp_ccm' => 'prefeitura_sp',

        /*
         * 🔴 Varredura de 2026-09-14: fontes cujo órgão JÁ tinha marca aqui, e que saíam no card
         * com a placa de sigla só porque a chave nunca entrou neste mapa. Mesmo defeito que as
         * criminais do TJSP tiveram em 2026-09-10 — fonte nova nasce sem a linha. Achado
         * imprimindo o catálogo comercial, onde 33 das 143 fontes apareciam sem brasão.
         */
        // GeoSampa é o mapa oficial da Prefeitura. As camadas "SVMA" e "PIDE" são de secretarias
        // municipais: a assinatura é a mesma, a da Prefeitura.
        'geosampa_melhoramento_viario' => 'prefeitura_sp',
        'geosampa_tombamento' => 'prefeitura_sp',
        'geosampa_areas_contaminadas' => 'prefeitura_sp',
        'geosampa_geotecnico' => 'prefeitura_sp',
        'geosampa_desapropriacao' => 'prefeitura_sp',
        'geosampa_metro_cptm' => 'prefeitura_sp',
        'geosampa_imovel_notificado' => 'prefeitura_sp',
        'geosampa_tca' => 'prefeitura_sp',
        'geosampa_vegetacao_significativa' => 'prefeitura_sp',
        'pref_sp_multas_unai' => 'prefeitura_sp',
        'cetesb_cnd' => 'cetesb',
        'sefaz_sp_cadin' => 'sefaz_sp',
        // CNO é cadastro da Receita; a certidão de obra sai do mesmo portal da CND federal.
        'cnd_obra' => 'receita_federal',
        // Mesmo órgão da `sigef_parcelas`, que já estava mapeada: é o aprofundamento dela.
        'sigef_detalhes_parcela' => 'incra',
        // Acervo eletrônico da mesma CEAT — quem emite continua sendo a Justiça do Trabalho.
        'ceat_trt_digital' => 'tst',
        'tjms_esaj_primeiro_grau' => 'tjms',
        'tjms_esaj_segundo_grau' => 'tjms',
        'tjmg_eproc_primeiro_grau' => 'tjmg',
        'tjpr_scmpp_primeiro_grau' => 'tjpr',
        'tjpr_scmpp_segundo_grau' => 'tjpr',
        'tjpr_projudi_primeiro_grau' => 'tjpr',
        'tjpr_projudi_segundo_grau' => 'tjpr',
        'tjrs_eproc_primeiro_grau' => 'tjrs',
        'tjsc_eproc_primeiro_grau' => 'tjsc',
        'tjmg_eproc_segundo_grau' => 'tjmg',
        'tjrs_eproc_segundo_grau' => 'tjrs',
        'tjsc_eproc_segundo_grau' => 'tjsc',
        'tjac_eproc_primeiro_grau' => 'tjac',
        'tjpr_eproc_primeiro_grau' => 'tjpr',
        'tjpr_eproc_segundo_grau' => 'tjpr',
        'tjac_eproc_segundo_grau' => 'tjac',
        'tjto_sproc_historico' => 'tjto',
        'certidao_tjgo_civel_1g_pf' => 'tjgo',
        ...array_fill_keys(array_keys(\App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES), 'tjgo'),
        'certidao_tjgo_criminal_1g_pf' => 'tjgo',
        'certidao_tjgo_civel_2g_pf' => 'tjgo',
        'certidao_tjgo_criminal_2g_pf' => 'tjgo',
        'certidao_tjgo_civel_2g_pj' => 'tjgo',
        'certidao_tjgo_criminal_2g_pj' => 'tjgo',
        'certidao_tjto_civel_1g' => 'tjto',
        'certidao_tjto_criminal_1g' => 'tjto',
        'certidao_tjto_falencia_1g' => 'tjto',
        'certidao_tjto_execucao_fiscal_1g' => 'tjto',
        'certidao_tjto_geral_1g' => 'tjto',
        'certidao_tjto_tutela_curatela_1g' => 'tjto',
        'certidao_tjto_civel_2g' => 'tjto',
        'certidao_tjto_criminal_2g' => 'tjto',
        'certidao_tjto_geral_2g' => 'tjto',
        'tjto_eproc_primeiro_grau' => 'tjto',
        'tjto_eproc_segundo_grau' => 'tjto',
        'pdpj_processos_tjes' => 'tjes',
        'pdpj_processos_tjpi' => 'tjpi',
        'pdpj_processos_tjrs' => 'tjrs',
        'pdpj_processos_tjam' => 'tjam',
        'pdpj_processos_tjpr' => 'tjpr',
        'pdpj_processos_stj' => 'stj',
        'pdpj_processos_tse' => 'tse',
        // TJMs sem marca local: a base que responde é a do CNJ (PDPJ).
        'pdpj_processos_tjmsp' => 'cnj',
        'pdpj_processos_tjmmg' => 'cnj',
        'pdpj_processos_tjmrs' => 'cnj',
        'pdpj_processos_tjac' => 'tjac',
        'pdpj_processos_tjal' => 'tjal',
        'pdpj_processos_tjap' => 'tjap',
        'pdpj_processos_tjba' => 'tjba',
        'pdpj_processos_tjce' => 'tjce',
        'pdpj_processos_tjdft' => 'tjdft',
        'pdpj_processos_tjgo' => 'tjgo',
        'pdpj_processos_tjma' => 'tjma',
        'pdpj_processos_tjmt' => 'tjmt',
        'pdpj_processos_tjms' => 'tjms',
        'pdpj_processos_tjmg' => 'tjmg',
        'pdpj_processos_tjpa' => 'tjpa',
        'pdpj_processos_tjpb' => 'tjpb',
        'pdpj_processos_tjpe' => 'tjpe',
        'pdpj_processos_tjrj' => 'tjrj',
        'pdpj_processos_tjrn' => 'tjrn',
        'pdpj_processos_tjro' => 'tjro',
        'pdpj_processos_tjrr' => 'tjrr',
        'pdpj_processos_tjsc' => 'tjsc',
        'pdpj_processos_tjse' => 'tjse',
        'pdpj_processos_tjsp' => 'tjsp',
        'pdpj_processos_tjto' => 'tjto',
        'pdpj_processos_trf1' => 'trf1',
        'pdpj_processos_trf2' => 'trf2',
        'pdpj_processos_trf3' => 'trf3',
        'pdpj_processos_trf4' => 'trf4',
        'pdpj_processos_trf5' => 'trf5',
        'pdpj_processos_trf6' => 'trf6',
        // Justiça Militar estadual (`9.`) usa a marca do CNJ, como as combinadas dos TJMs acima.
        ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::porGrau(fn (string $s) => str_starts_with(\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::TRIBUNAIS[$s][0], '9.') ? 'cnj' : $s),
        'tjms_eproc_primeiro_grau' => 'tjms',
        'tjms_eproc_segundo_grau' => 'tjms',
        'tjse_eproc_primeiro_grau' => 'tjse',
        'tjba_eproc_primeiro_grau' => 'tjba',
        'tjba_saj_primeiro_grau' => 'tjba',
        'tjba_saj_segundo_grau' => 'tjba',
        'tjba_pje_primeiro_grau' => 'tjba',
        'tjba_projudi_primeiro_grau' => 'tjba',
        'tjba_pje_segundo_grau' => 'tjba',
        'tjrj_eproc_primeiro_grau' => 'tjrj',
        'tjrj_eproc_segundo_grau' => 'tjrj',

        // Tribunais sem marca até 2026-09-14 — as marcas foram criadas junto destas linhas.
        'certidao_tjal_civel' => 'tjal',
        'certidao_tjrs_civel' => 'tjrs',
        'certidao_tjrs_falencia' => 'tjrs',
        'certidao_tjrs_familia' => 'tjrs',
        'certidao_tjrs_orfanologica' => 'tjrs',
        'certidao_tjrs_insolvencia' => 'tjrs',
        'certidao_tjrs_execucao_patrimonial' => 'tjrs',
        'certidao_tjrs_execucao_fiscal' => 'tjrs',
        'certidao_tjrs_folha_corrida' => 'tjrs',
        'certidao_tjrs_criminal' => 'tjrs',
        'certidao_tjrs_inelegibilidade_criminal' => 'tjrs',
        'certidao_tjrs_inelegibilidade_civel' => 'tjrs',
        'certidao_tjba_civel' => 'tjba',
        'certidao_tjba_falencia' => 'tjba',
        'certidao_tjba_criminal' => 'tjba',
        'certidao_tjba_criminal_2g' => 'tjba',
        'certidao_tjba_juizado_civel' => 'tjba',
        'certidao_tjba_inventario' => 'tjba',
        'certidao_tjba_interdicao' => 'tjba',
        'certidao_tjba_eleitoral_2g' => 'tjba',
        'certidao_tjba_juizado_criminal' => 'tjba',
        // A pesquisa processual do DF usa a MESMA marca das quatro certidões abaixo: é o mesmo
        // tribunal, e dois brasões para um órgão é o tipo de divergência que a memória
        // [[project-marca-orgao-slot-44px]] existe para evitar.
        'tjdft_pje_primeiro_grau' => 'tjdft',
        'tjdft_pje_segundo_grau' => 'tjdft',
        'certidao_tjdft_civel' => 'tjdft',
        'certidao_tjdft_falencia' => 'tjdft',
        'certidao_tjdft_criminal' => 'tjdft',
        'certidao_tjdft_especial' => 'tjdft',
        'certidao_tjrj_civel' => 'tjrj',
        'certidao_tjrj_falencia' => 'tjrj',
        'certidao_tjrj_criminal' => 'tjrj',
        'certidao_tjrj_fazendaria' => 'tjrj',
        'certidao_tjal_criminal' => 'tjal',
        'certidao_tjal_falencia' => 'tjal',
        'tjal_esaj_primeiro_grau' => 'tjal',
        'tjal_esaj_segundo_grau' => 'tjal',
        'tjce_esaj_primeiro_grau' => 'tjce',
        'tjce_esaj_segundo_grau' => 'tjce',
        'tjac_esaj_primeiro_grau' => 'tjac',
        'tjac_esaj_segundo_grau' => 'tjac',
        'tjam_esaj_primeiro_grau' => 'tjam',
        'tjam_esaj_segundo_grau' => 'tjam',
        // As duas vêm da base nacional da CRC — a busca ACHA o assento, a certidão o EMITE.
        'obito_registro' => 'registro_civil',
        'certidao_obito' => 'registro_civil',

        /*
         * ⚠️ Ficam SEM marca, de propósito, e não por esquecimento:
         *  - `cnd_estadual` (27 SEFAZ) e `cnd_municipal` (5.570 prefeituras): multi-origem não tem
         *    brasão possível, e a marca da casa daria a mesma arte a CND Estadual, CND Municipal e
         *    Análise Fiscal. Travado em `ConsultaAvulsaFontesTest`.
         *  - `historico_veicular`: sai por agregador privado (Direct Data), não por órgão. Pôr ali
         *    a marca de um DETRAN atribuiria ao órgão uma consulta que não passa por ele.
         */

        'jucesp_completa' => 'jucesp',
        'jucesp_simplificada' => 'jucesp',
        'jucesp_documentos' => 'jucesp',
        'jucesp_documento' => 'jucesp',
        'jucesp_nire_socio' => 'jucesp',
        'jucesp_nire_socio_direta' => 'jucesp',
        'anvisa_empresa' => 'anvisa',
        'pm_sp_licenca_bombeiros' => 'bombeiros_sp',
        'avcb_imovel' => 'bombeiros_sp',

        // Auditoria de 28/11/2026 (Guia das APIs): fontes de tribunal que o catálogo e a API
        // mostravam SEM logo, embora a marca do tribunal já morasse aqui. `LogosFontesTest` trava.
        'tjap_pje_primeiro_grau' => 'tjap',
        'tjap_pje_segundo_grau' => 'tjap',
        'tjba_carteira_cnpj' => 'tjba',
        'tjba_carteira_falencias_cnpj' => 'tjba',
        'tjce_pje_primeiro_grau' => 'tjce',
        'tjce_pje_segundo_grau' => 'tjce',
        'tjma_pje_primeiro_grau' => 'tjma',
        'tjma_pje_segundo_grau' => 'tjma',
        'tjpa_processos_primeiro_grau' => 'tjpa',
        'tjpe_pje_primeiro_grau' => 'tjpe',
        'tjpe_pje_segundo_grau' => 'tjpe',
        'tjro_pje_primeiro_grau' => 'tjro',
        'tjro_pje_segundo_grau' => 'tjro',
        'tjrr_projudi_primeiro_grau' => 'tjrr',
        'tjal_eproc_primeiro_grau' => 'tjal',
        'tjal_eproc_segundo_grau' => 'tjal',
        'tjmg_pje_processos' => 'tjmg',
        'tjrj_dcp_processos' => 'tjrj',
        'jucesp_ficha' => 'jucesp',
        // DataJud é a base nacional do CNJ.
        'datajud_historico' => 'cnj',
    ] + $justicaTrabalho,
    /*
    |--------------------------------------------------------------------------
    | Siglas das fontes sem brasão
    |--------------------------------------------------------------------------
    |
    | Quem não aparece em `por_fonte` não tem órgão emissor único (CND multi-origem, fontes
    | derivadas, agregadores de cadastro) e recebe uma PLACA COM SIGLA no lugar do brasão —
    | `<x-marca-fonte>`. A sigla sai daqui quando o nome não abrevia sozinho; o resto cai na
    | derivação automática de `App\Support\SiglaFonte::derivar()`.
    |
    | 🔴 Curadoria existe por causa de colisão: "CND Estadual (SEFAZ)" e "CND Municipal" davam
    | ambos "CND" na regra automática — dois cards lado a lado com a mesma placa. Teto de 5
    | caracteres: é o que ainda cabe no slot de 44px do catálogo.
    |
    */

    'siglas' => [
        // Fiscal — a via direta tem o mesmo nome da intermediada, e a mesma sigla: para quem
        // olha o card é a mesma certidão, muda o canal.
        'cnd_estadual' => 'CNDE',
        'cnd_municipal' => 'CNDM',
        'cnd_municipal_direta' => 'CNDM',
        'cnd_estadual_direta_mg' => 'CNDE',
        'analise_fiscal' => 'AF',

        // Pessoa física — a sigla nomeia o que ENTRA ou o que SAI, o que for mais distintivo.
        // `busca_cpf_por_nome` recebe nome e devolve CPF; `investigativa_cpf` faz o caminho
        // inverso. Chamar as duas de "CPF" apagaria a diferença no slot.
        'busca_cpf_por_nome' => 'NOME',
        'investigativa_cpf' => 'CPF',
        'titular_telefone' => 'TEL',
        'titular_email' => 'MAIL',
        'obito' => 'ÓBITO',
        'obito_parentescos' => 'HERD',

        // Patrimônio — o par descoberta + confirmação do veículo.
        'historico_veicular' => 'VEÍC',
        'confirmacao_veicular' => 'PLACA',

        // Bureau de crédito (Sollos, 2026-10-07): base privada, sem órgão e sem brasão — mesma razão
        // do `historico_veicular`. A sigla separa PF de PJ: as duas convivem no catálogo inteiro.
        'credito_score_pf' => 'SCPF',
        'credito_score_pj' => 'SCPJ',
        'serasa' => 'SERASA',
        'cadastro_quod' => 'QUOD',
        'renda_presumida' => 'RENDA',

        // Ainda sem marca local: a placa separa as duas listas internacionais.
        'ue_sancoes' => 'UE',
        'uk_sancoes' => 'UK',

        'vinculos_societarios' => 'SOC',
        'sigef_detalhes_parcela' => 'SIGEF',
    ],
];
