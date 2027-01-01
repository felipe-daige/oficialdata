<?php

/*
 * APIs por tribunal cadastradas por LINHA (Felipe, 21/11/2026). Cada linha vira uma API
 * `/v1/consultas/{slug}` da família indicada (`CatalogoApisProprias::FAMILIAS`).
 *
 * Regras:
 * - Linha nova nasce `aberta => false`. Vira `true` só depois da prova R$ 0: uma busca COM
 *   processo (CNPJ público de empresa grande, conferido no portal) e uma SEM (CNPJ da casa).
 * - `sessao` preenchida (login humano: gov.br, PDPJ) não abre, salvo com `sessao_liberada => true`:
 *   decisão expressa do Felipe por linha, e só em fonte que recusa na porta sem cobrar (sessão caída).
 * - `chave_fonte` e `slug` só quando o acervo foge do padrão da família.
 * - Tribunal que já tem classe própria no catálogo NÃO entra aqui: o slug repetido estoura.
 * - Depois de mexer: `config:cache` em app, scheduler e workers, `route:cache` e `queue:restart`.
 */
$cnpjExatoTrf2 = [[
    'titulo' => 'A busca casa o CNPJ exato do cadastro',
    'nivel' => 'atencao',
    'paragrafos' => ['O eproc do TRF2 só devolve os processos em que o CNPJ consultado está cadastrado como parte. Ente público ou empresa que litiga cadastrada como entidade (na prova de 21/11/2026, a Petrobras) pode vir sem processo. Filial tem CNPJ próprio: consulte cada uma.'],
]];

// TJRN, TJPB e TRF3 passam pela ponte do navegador com trava de ritmo (`intervalo_minimo_s` em config/consultas.php).
$ritmo90 = [[
    'titulo' => 'Uma busca a cada 90 segundos',
    'nivel' => 'atencao',
    'paragrafos' => ['A origem derruba rajada, então este tribunal aceita uma busca a cada 90 s, somando todos os clientes. A chamada que chega na vez de outra espera até 2 min; se não couber, volta `retry`. Para muitos documentos, espace as chamadas.'],
]];

// O 1º grau do TJCE vive em dois sistemas: a nota espelha a da classe `EspecificacaoProcessosTjcePrimeiroGrau` (e-SAJ).
// TJRJ: o CJE pesquisa UMA comarca por pedido, resolvida de `municipio` + `uf` (`ComarcaCje`).
$comarcaTjrj = [[
    'titulo' => 'A certidão é por comarca',
    'nivel' => 'atencao',
    'paragrafos' => ['O TJRJ pesquisa uma comarca por pedido, a do município informado. Envie `municipio` e `uf` (`RJ`) da comarca que quer pesquisar; sem eles vale a sede da empresa na Receita Federal. Empresa ou pessoa de fora do Rio de Janeiro precisa informar uma comarca fluminense, senão o pedido é recusado sem cobrança. Para mais de uma comarca, faça um pedido por comarca.'],
]];

// TJMS eproc: a emissão usa a sessão gov.br da casa; caída, ou com o teto do dia atingido (50, decisão do
// Felipe em 24/11/2026), a chamada é recusada antes do débito. O PDF imprime o solicitante (aceito no mesmo dia).
$sessaoTjms = [[
    'titulo' => 'O portal pode recusar por um período',
    'nivel' => 'atencao',
    'paragrafos' => ['A emissão depende da nossa sessão autenticada no portal do TJMS e tem um limite diário de pedidos. Se a sessão estiver fora do ar, ou se o limite diário for atingido, a chamada volta `602` na hora, sem protocolo no tribunal e sem cobrança. Tente de novo mais tarde, ou no dia seguinte.'],
], [
    'titulo' => 'O PDF traz o solicitante',
    'nivel' => 'atencao',
    'paragrafos' => ['A certidão sai com a linha "Solicitado por", com o nome e o CPF mascarado do responsável pela OficialData, titular da conta gov.br que faz o pedido. O documento é entregue como o TJMS emite, sem edição.'],
]];

$doisSistemasTjce = [[
    'titulo' => 'O 1º grau do Ceará tem dois sistemas',
    'nivel' => 'atencao',
    'paragrafos' => ['Esta API lê o PJe, onde nasce o processo novo (número começando em 3) e onde estão os antigos já migrados. O processo antigo que não migrou fica só no e-SAJ: para cobrir o tribunal, chame também `processos-tjce-primeiro-grau`. O processo migrado aparece nas duas com o mesmo número: junte pelo número CNJ.'],
]];

return [
    'processos' => [
        // Prova 21/11/2026: Banco do Brasil 119 e Caixa 5 (8.01); CNPJ da casa vazio. Petrobras e Vale: zero.
        ['familia' => 'esaj', 'tribunal' => 'tjac', 'grau' => 2, 'uf' => 'AC', 'estado' => 'do Acre', 'site' => 'https://www.tjac.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 11, Vale 1 (8.02); CNPJ da casa vazio.
        ['familia' => 'esaj', 'tribunal' => 'tjal', 'grau' => 2, 'uf' => 'AL', 'estado' => 'de Alagoas', 'site' => 'https://www.tjal.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 207, Vale 5 (8.06); CNPJ da casa vazio.
        ['familia' => 'esaj', 'tribunal' => 'tjce', 'grau' => 2, 'uf' => 'CE', 'estado' => 'do Ceará', 'site' => 'https://www.tjce.jus.br/', 'aberta' => true],
        // Reprova 22/11/2026 (21/11 deu retry em tudo): Petrobras 1 (0613825-02.2018.8.04.0015, 8.04); CNPJ da casa vazio.
        ['familia' => 'esaj', 'tribunal' => 'tjam', 'grau' => 2, 'uf' => 'AM', 'estado' => 'do Amazonas', 'site' => 'https://www.tjam.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 31, Vale 125 (8.12); CNPJ da casa vazio.
        ['familia' => 'esaj', 'tribunal' => 'tjms', 'grau' => 1, 'uf' => 'MS', 'estado' => 'de Mato Grosso do Sul', 'site' => 'https://www.tjms.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 5, Vale 1 (8.12); CNPJ da casa vazio.
        ['familia' => 'esaj', 'tribunal' => 'tjms', 'grau' => 2, 'uf' => 'MS', 'estado' => 'de Mato Grosso do Sul', 'site' => 'https://www.tjms.jus.br/', 'aberta' => true],
        // eproc: nascem fechadas; abrem com a prova (21/11/2026). Slug com `-eproc-` onde o tribunal tem outro sistema no catálogo.
        // Prova 21/11/2026: Petrobras 1 (5008147-49.2025.8.01.0001, 8.01); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjac', 'grau' => 1, 'uf' => 'AC', 'estado' => 'do Acre', 'site' => 'https://www.tjac.jus.br/', 'slug' => 'processos-tjac-eproc-primeiro-grau', 'aberta' => true],
        // Prova 21/11/2026: Banco do Brasil 160 (5000005-56.2025.8.01.0001, 8.01); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjac', 'grau' => 2, 'uf' => 'AC', 'estado' => 'do Acre', 'site' => 'https://www.tjac.jus.br/', 'slug' => 'processos-tjac-eproc-segundo-grau', 'aberta' => true],
        // Prova 21/11/2026: Banco do Brasil 1 (5000025-94.2026.8.05.0229, 8.05); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjba', 'grau' => 1, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'slug' => 'processos-tjba-eproc-primeiro-grau', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 9 (5169453-90.2023.8.13.0024, 8.13); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjmg', 'grau' => 2, 'uf' => 'MG', 'estado' => 'de Minas Gerais', 'site' => 'https://www.tjmg.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 1 (5056422-86.2026.8.12.0001, 8.12); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjms', 'grau' => 1, 'uf' => 'MS', 'estado' => 'de Mato Grosso do Sul', 'site' => 'https://www.tjms.jus.br/', 'slug' => 'processos-tjms-eproc-primeiro-grau', 'aberta' => true],
        // Fechada: a busca por CNPJ não acha parte conhecida. Petrobras, Vale, BB, Caixa (21/11) e Estado de MS (22/11) vieram
        // sem processo, e o Banco C6 (31872495000172) também, embora seja agravado no 5000257-22.2026.8.12.0000 deste grau e
        // tenha 160 processos no 1º grau eproc. Venderia falso "nada consta": investigar a busca por documento do eproc2g.
        ['familia' => 'eproc', 'tribunal' => 'tjms', 'grau' => 2, 'uf' => 'MS', 'estado' => 'de Mato Grosso do Sul', 'site' => 'https://www.tjms.jus.br/', 'slug' => 'processos-tjms-eproc-segundo-grau', 'aberta' => false],
        // Prova 21/11/2026: Petrobras 3 (6004540-57.2026.8.16.0001, 8.16); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjpr', 'grau' => 1, 'uf' => 'PR', 'estado' => 'do Paraná', 'site' => 'https://www.tjpr.jus.br/', 'aberta' => true],
        // Reprova 22/11/2026: Estado do PR 85 (6000011-95.2026.8.16.0000, 8.16); CNPJ da casa vazio (21/11). As 4 empresas não litigam no 2º grau eproc.
        ['familia' => 'eproc', 'tribunal' => 'tjpr', 'grau' => 2, 'uf' => 'PR', 'estado' => 'do Paraná', 'site' => 'https://www.tjpr.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 1000 (3000159-75.2024.8.19.0023, 8.19); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjrj', 'grau' => 1, 'uf' => 'RJ', 'estado' => 'do Rio de Janeiro', 'site' => 'https://www.tjrj.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 115 (3000069-05.2025.8.19.0000, 8.19); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjrj', 'grau' => 2, 'uf' => 'RJ', 'estado' => 'do Rio de Janeiro', 'site' => 'https://www.tjrj.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 190 (5003930-36.2019.8.24.0064, 8.24); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjsc', 'grau' => 1, 'uf' => 'SC', 'estado' => 'de Santa Catarina', 'site' => 'https://www.tjsc.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 53 (0001046-37.2007.8.24.0001, 8.24); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjsc', 'grau' => 2, 'uf' => 'SC', 'estado' => 'de Santa Catarina', 'site' => 'https://www.tjsc.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Vale 1 (5013043-77.2026.8.25.0084, 8.25); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'tjse', 'grau' => 1, 'uf' => 'SE', 'estado' => 'de Sergipe', 'site' => 'https://www.tjse.jus.br/', 'aberta' => true],
        // Sessão gov.br: `TjtoTransporte` só roda com o atendente logado no gov.br (Chrome :96); a sessão cai e a API venderia
        // retry (21/11: Vale 35, 8.27, mas o CNPJ da casa deu retry duas vezes). Fechada pela regra da sessão, não pela prova.
        ['familia' => 'eproc', 'tribunal' => 'tjto', 'grau' => 1, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'aberta' => false, 'sessao' => 'govbr'],
        // Sessão gov.br, como o 1º grau (21/11: retry nas 4 empresas e no CNPJ da casa).
        ['familia' => 'eproc', 'tribunal' => 'tjto', 'grau' => 2, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'aberta' => false, 'sessao' => 'govbr'],
        // Prova 21/11/2026: Vale 406 (0001776-31.2007.4.02.5001, 4.02); CNPJ da casa vazio na 2ª busca (a 1ª deu retry). Petrobras: zero (ver nota).
        ['familia' => 'eproc', 'tribunal' => 'trf2', 'grau' => 1, 'uf' => 'ES', 'estado' => 'do Espírito Santo', 'site' => 'https://www.trf2.jus.br/', 'chave_fonte' => 'trf2_eproc_es_primeiro_grau', 'slug' => 'processos-trf2-es-primeiro-grau', 'aberta' => true, 'notas' => $cnpjExatoTrf2],
        // Prova 21/11/2026: Vale 25 (5007268-21.2018.4.02.5101, 4.02); CNPJ da casa vazio na 2ª busca (a 1ª deu retry). Petrobras: zero (ver nota).
        ['familia' => 'eproc', 'tribunal' => 'trf2', 'grau' => 1, 'uf' => 'RJ', 'estado' => 'do Rio de Janeiro', 'site' => 'https://www.trf2.jus.br/', 'chave_fonte' => 'trf2_eproc_rj_primeiro_grau', 'slug' => 'processos-trf2-rj-primeiro-grau', 'aberta' => true, 'notas' => $cnpjExatoTrf2],
        // Prova 21/11/2026: Vale 579 (5000096-05.2018.4.02.0000, 4.02); CNPJ da casa vazio na 2ª busca (a 1ª deu retry). Petrobras: zero (ver nota).
        ['familia' => 'eproc', 'tribunal' => 'trf2', 'grau' => 2, 'uf' => 'RJ', 'estado' => 'do Rio de Janeiro e do Espírito Santo', 'site' => 'https://www.trf2.jus.br/', 'aberta' => true, 'notas' => $cnpjExatoTrf2],
        // Prova 21/11/2026: Petrobras 12 (1007502-19.2021.4.01.3800, 4.01); CNPJ da casa vazio.
        ['familia' => 'eproc', 'tribunal' => 'trf6', 'grau' => 2, 'uf' => 'MG', 'estado' => 'de Minas Gerais', 'site' => 'https://portal.trf6.jus.br/', 'aberta' => true],
        // PJe: nascem fechadas; abrem com a prova. Slug com `-pje-` onde o tribunal tem API por outro sistema.
        // Prova 21/11/2026: Petrobras 28 (0059523-56.2009.8.07.0001, 8.07); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjdft', 'grau' => 1, 'uf' => 'DF', 'estado' => 'do Distrito Federal', 'site' => 'https://www.tjdft.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 15 (0748203-11.2022.8.07.0001, 8.07); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjdft', 'grau' => 2, 'uf' => 'DF', 'estado' => 'do Distrito Federal', 'site' => 'https://www.tjdft.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 184 (0000004-76.1969.8.17.0001, 8.17); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjpe', 'grau' => 1, 'uf' => 'PE', 'estado' => 'de Pernambuco', 'site' => 'https://www.tjpe.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 132 (0000005-88.1994.8.17.0420, 8.17); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjpe', 'grau' => 2, 'uf' => 'PE', 'estado' => 'de Pernambuco', 'site' => 'https://www.tjpe.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 62 (0021643-03.1996.8.10.0001, 8.10); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjma', 'grau' => 1, 'uf' => 'MA', 'estado' => 'do Maranhão', 'site' => 'https://www.tjma.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 40 (0014298-05.2004.8.10.0001, 8.10); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjma', 'grau' => 2, 'uf' => 'MA', 'estado' => 'do Maranhão', 'site' => 'https://www.tjma.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 723 (0000685-71.1983.8.20.0001, 8.20); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjrn', 'grau' => 1, 'uf' => 'RN', 'estado' => 'do Rio Grande do Norte', 'site' => 'https://www.tjrn.jus.br/', 'aberta' => true, 'notas' => $ritmo90],
        // Prova 21/11/2026: Petrobras 315 (0000685-71.1983.8.20.0001, 8.20); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjrn', 'grau' => 2, 'uf' => 'RN', 'estado' => 'do Rio Grande do Norte', 'site' => 'https://www.tjrn.jus.br/', 'aberta' => true, 'notas' => $ritmo90],
        // Prova 21/11/2026: Petrobras 30 (0000214-39.1984.8.15.0331, 8.15); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjpb', 'grau' => 1, 'uf' => 'PB', 'estado' => 'da Paraíba', 'site' => 'https://www.tjpb.jus.br/', 'aberta' => true, 'notas' => $ritmo90],
        // Prova 21/11/2026: Petrobras 7 (7007387-96.2016.8.22.0001, 8.22); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjro', 'grau' => 2, 'uf' => 'RO', 'estado' => 'de Rondônia', 'site' => 'https://www.tjro.jus.br/', 'aberta' => true],
        // Reprova 22/11/2026: Petrobras 1 (6001667-84.2025.8.03.0000, 8.03, repetido); CNPJ da casa vazio (em 21/11 deu retry 2×).
        ['familia' => 'pje', 'tribunal' => 'tjap', 'grau' => 2, 'uf' => 'AP', 'estado' => 'do Amapá', 'site' => 'https://www.tjap.jus.br/', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 131 (0002560-65.2000.8.06.0035, 8.06); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'tjce', 'grau' => 1, 'uf' => 'CE', 'estado' => 'do Ceará', 'site' => 'https://www.tjce.jus.br/', 'slug' => 'processos-tjce-pje-primeiro-grau', 'aberta' => true, 'notas' => $doisSistemasTjce],
        // Fechada: 4 de 5 buscas da prova de 21/11/2026 sem resposta em 5 min (Petrobras 30 só na repetição); na reprova de
        // 22/11, Petrobras sem resposta em 10 min. Instável.
        ['familia' => 'pje', 'tribunal' => 'tjba', 'grau' => 1, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'slug' => 'processos-tjba-pje-primeiro-grau', 'aberta' => false],
        // Fechada: as 4 buscas da prova de 21/11/2026 sem resposta em 5 min. Instável.
        ['familia' => 'pje', 'tribunal' => 'tjba', 'grau' => 2, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'slug' => 'processos-tjba-pje-segundo-grau', 'aberta' => false],
        // Prova 21-22/11/2026: Petrobras 30 (0112589-14.1961.4.03.6100, 4.03); CNPJ da casa vazio na 2ª busca (a 1ª deu retry).
        ['familia' => 'pje', 'tribunal' => 'trf3', 'grau' => 1, 'uf' => 'SP', 'estado' => 'de São Paulo e Mato Grosso do Sul', 'site' => 'https://www.trf3.jus.br/', 'aberta' => true, 'notas' => $ritmo90],
        // Prova 21/11/2026: Petrobras 300 (0201943-41.1998.4.03.6104, 4.03); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'trf3', 'grau' => 2, 'uf' => 'SP', 'estado' => 'de São Paulo e Mato Grosso do Sul', 'site' => 'https://www.trf3.jus.br/', 'aberta' => true, 'notas' => $ritmo90],
        // Prova 21/11/2026: Petrobras 2 (0001743-29.2022.4.05.8300, 4.05); CNPJ da casa vazio.
        ['familia' => 'pje', 'tribunal' => 'trf5', 'grau' => 2, 'uf' => 'PE', 'estado' => 'do Nordeste', 'site' => 'https://www.trf5.jus.br/', 'aberta' => true],
        // Avulsos: acervo de um tribunal só, com chave e slug escritos. O TJMT ainda atende os dois graus numa fonte.
        // Prova 21/11/2026: Petrobras 952 (0000108-93.1979.4.01.3300, 4.01); CNPJ da casa vazio.
        // TRF1 por grau desde 01/12/2026 (Felipe): uma API por grau, cada uma cobrada.
        ['familia' => 'avulsa', 'tribunal' => 'trf1', 'grau' => 1, 'uf' => 'DF', 'estado' => 'da 1ª Região', 'site' => 'https://www.trf1.jus.br/', 'chave_fonte' => 'trf1_pje_primeiro_grau', 'slug' => 'processos-trf1-primeiro-grau', 'aberta' => true,
            'notas' => [['titulo' => 'A relação pode vir partida', 'nivel' => 'critico', 'paragrafos' => ['O PJe do TRF1 devolve até 300 processos por período de autuação. A consulta divide os períodos e reúne os resultados. Confira `relacao_parcial` para saber se algum período ficou pendente.']]],
            'campos' => [
                ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Positiva`, `Negativa` ou `INDETERMINADO`.'],
                ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` quando a relação veio vazia.'],
                ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Total que a origem declara para o documento.'],
                ['caminho' => 'total_detalhados', 'tipo' => 'integer', 'descricao' => 'Quantos processos vieram nesta resposta.'],
                ['caminho' => 'relacao_parcial', 'tipo' => 'boolean', 'descricao' => 'A relação veio cortada pelo teto da origem.'],
                ['caminho' => 'tem_mais_paginas', 'tipo' => 'boolean', 'descricao' => 'Há mais páginas na origem.'],
                ['caminho' => 'registros[].processo', 'tipo' => 'string', 'descricao' => 'Número CNJ do processo.'],
                ['caminho' => 'registros[].classe', 'tipo' => 'string', 'descricao' => 'Classe processual.'],
                ['caminho' => 'registros[].assunto', 'tipo' => 'string', 'descricao' => 'Assunto do feito.'],
                ['caminho' => 'registros[].partes', 'tipo' => 'string', 'descricao' => 'As partes, com o rótulo da origem.'],
                ['caminho' => 'registros[].instancia', 'tipo' => 'string', 'descricao' => 'A instância desta API (`1º grau`).'],
                ['caminho' => 'registros[].total_movimentacoes', 'tipo' => 'string', 'descricao' => 'Quantos andamentos a ficha lista.'],
            ]],
        ['familia' => 'avulsa', 'tribunal' => 'trf1', 'grau' => 2, 'uf' => 'DF', 'estado' => 'da 1ª Região', 'site' => 'https://www.trf1.jus.br/', 'chave_fonte' => 'trf1_pje_segundo_grau', 'slug' => 'processos-trf1-segundo-grau', 'aberta' => true,
            'notas' => [['titulo' => 'A relação pode vir partida', 'nivel' => 'critico', 'paragrafos' => ['O PJe do TRF1 devolve até 300 processos por período de autuação. A consulta divide os períodos e reúne os resultados. Confira `relacao_parcial` para saber se algum período ficou pendente.']]],
            'campos' => [
                ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Positiva`, `Negativa` ou `INDETERMINADO`.'],
                ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` quando a relação veio vazia.'],
                ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Total que a origem declara para o documento.'],
                ['caminho' => 'total_detalhados', 'tipo' => 'integer', 'descricao' => 'Quantos processos vieram nesta resposta.'],
                ['caminho' => 'relacao_parcial', 'tipo' => 'boolean', 'descricao' => 'A relação veio cortada pelo teto da origem.'],
                ['caminho' => 'tem_mais_paginas', 'tipo' => 'boolean', 'descricao' => 'Há mais páginas na origem.'],
                ['caminho' => 'registros[].processo', 'tipo' => 'string', 'descricao' => 'Número CNJ do processo.'],
                ['caminho' => 'registros[].classe', 'tipo' => 'string', 'descricao' => 'Classe processual.'],
                ['caminho' => 'registros[].assunto', 'tipo' => 'string', 'descricao' => 'Assunto do feito.'],
                ['caminho' => 'registros[].partes', 'tipo' => 'string', 'descricao' => 'As partes, com o rótulo da origem.'],
                ['caminho' => 'registros[].instancia', 'tipo' => 'string', 'descricao' => 'A instância desta API (`2º grau`).'],
                ['caminho' => 'registros[].total_movimentacoes', 'tipo' => 'string', 'descricao' => 'Quantos andamentos a ficha lista.'],
            ]],
        // Prova 21/11/2026: Petrobras 566 (5000093-26.2010.4.04.7000, 4.04); CNPJ da casa vazio.
        ['familia' => 'avulsa', 'tribunal' => 'trf4', 'grau' => 1, 'uf' => 'RS', 'estado' => 'da 4ª Região', 'site' => 'https://www.trf4.jus.br/', 'chave_fonte' => 'trf4_processos_primeiro_grau', 'slug' => 'processos-trf4-primeiro-grau', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 532 (5007186-22.2010.4.04.7200, 4.04); CNPJ da casa vazio.
        ['familia' => 'avulsa', 'tribunal' => 'trf4', 'grau' => 2, 'uf' => 'RS', 'estado' => 'da 4ª Região', 'site' => 'https://www.trf4.jus.br/', 'chave_fonte' => 'trf4_processos_segundo_grau', 'slug' => 'processos-trf4-segundo-grau', 'aberta' => true],
        // Prova 21/11/2026: Petrobras 170 (1006167-12.2020.8.11.0041, 8.11); CNPJ da casa vazio.
        // TJMT por grau (01/12/2026): a combinada `processos-tjmt` saiu; a origem não filtra grau e cada
        // página lê uma janela de 600 itens da relação (`TjmtConsultaProcessualProvider`).
        ['familia' => 'avulsa', 'tribunal' => 'tjmt', 'grau' => 1, 'uf' => 'MT', 'estado' => 'de Mato Grosso', 'site' => 'https://www.tjmt.jus.br/', 'chave_fonte' => 'tjmt_processos_primeiro_grau', 'slug' => 'processos-tjmt-primeiro-grau', 'aberta' => true,
            'notas' => [['titulo' => 'Um grau por chamada', 'nivel' => 'atencao', 'paragrafos' => ['O TJMT lista os dois graus juntos. Cada página lê os 600 processos mais recentes da relação do tribunal e devolve os do grau desta API: `total_encontrado` conta os do grau nessa página e `total_origem` é o que o tribunal declara somando os dois graus. Com `paginas` maior que `pagina_atual`, há mais a ler.']]]],
        ['familia' => 'avulsa', 'tribunal' => 'tjmt', 'grau' => 2, 'uf' => 'MT', 'estado' => 'de Mato Grosso', 'site' => 'https://www.tjmt.jus.br/', 'chave_fonte' => 'tjmt_processos_segundo_grau', 'slug' => 'processos-tjmt-segundo-grau', 'aberta' => true,
            'notas' => [['titulo' => 'Um grau por chamada', 'nivel' => 'atencao', 'paragrafos' => ['O TJMT lista os dois graus juntos. Cada página lê os 600 processos mais recentes da relação do tribunal e devolve os do grau desta API: `total_encontrado` conta os do grau nessa página e `total_origem` é o que o tribunal declara somando os dois graus. Com `paginas` maior que `pagina_atual`, há mais a ler.']]]],
        // Prova 21/11/2026: Petrobras 3 (0902569-88.2009.8.23.0010, 8.23); CNPJ da casa vazio.
        ['familia' => 'avulsa', 'tribunal' => 'tjrr', 'grau' => 1, 'uf' => 'RR', 'estado' => 'de Roraima', 'site' => 'https://www.tjrr.jus.br/', 'chave_fonte' => 'tjrr_projudi_primeiro_grau', 'slug' => 'processos-tjrr-primeiro-grau', 'aberta' => true],
    ],
    // Certidões de tribunal, uma API por certidão (22/11/2026, família `certidao`): chave do caminho NOSSO
    // (a `_direta` quando a comercial é revenda), slug explícito. Nascem fechadas; abrem com PDF emitido no
    // CNPJ da casa (ou no CPF do dono, nas só PF) e conferido. Fora: InfoSimples (revenda), TJMG (classes
    // próprias) e eproc TJSP/TJSC (`eproc_certidoes`, depende de login gov.br).
    'certidoes' => [
        // Prova 22/11/2026 (pedido #145, entrega por e-mail em minutos): negativa ("NÃO CONSTAM"), PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'cjf', 'grau' => 1, 'uf' => 'BR', 'estado' => 'do Brasil', 'site' => 'https://www.cjf.jus.br/', 'chave_fonte' => 'certidao_trf_direta', 'slug' => 'certidao-justica-federal-civel', 'aberta' => true],
        // Prova 22/11/2026 (pedido #146, entrega por e-mail em minutos): negativa, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'cjf', 'grau' => 1, 'uf' => 'BR', 'estado' => 'do Brasil', 'site' => 'https://www.cjf.jus.br/', 'chave_fonte' => 'certidao_trf_criminal_direta', 'slug' => 'certidao-justica-federal-criminal', 'aberta' => true],
        // Prova 22-23/11/2026 no CPF do dono (pedido #148, entrega por e-mail): negativa ("NÃO CONSTAM"), PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'cjf', 'grau' => 1, 'uf' => 'BR', 'estado' => 'do Brasil', 'site' => 'https://www.cjf.jus.br/', 'chave_fonte' => 'certidao_trf_eleitoral', 'slug' => 'certidao-justica-federal-eleitoral', 'aberta' => true],
        // Prova 21/11/2026 (pedido #139, 2 etapas): negativa, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjal', 'grau' => 1, 'uf' => 'AL', 'estado' => 'de Alagoas', 'site' => 'https://www.tjal.jus.br/', 'chave_fonte' => 'certidao_tjal_civel', 'slug' => 'certidao-tjal-civel', 'aberta' => true],
        // Prova 21/11/2026 (pedido #140, 2 etapas): negativa, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjal', 'grau' => 1, 'uf' => 'AL', 'estado' => 'de Alagoas', 'site' => 'https://www.tjal.jus.br/', 'chave_fonte' => 'certidao_tjal_criminal', 'slug' => 'certidao-tjal-criminal', 'aberta' => true],
        // Prova 21/11/2026 (pedido #141, 2 etapas): negativa, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjal', 'grau' => 1, 'uf' => 'AL', 'estado' => 'de Alagoas', 'site' => 'https://www.tjal.jus.br/', 'chave_fonte' => 'certidao_tjal_falencia', 'slug' => 'certidao-tjal-falencia', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 01460971E, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjba', 'grau' => 1, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'chave_fonte' => 'certidao_tjba_civel', 'slug' => 'certidao-tjba-civel', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 01460972E, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjba', 'grau' => 1, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'chave_fonte' => 'certidao_tjba_criminal', 'slug' => 'certidao-tjba-criminal', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 01460973E, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjba', 'grau' => 1, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'chave_fonte' => 'certidao_tjba_falencia', 'slug' => 'certidao-tjba-falencia', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono: negativa, código 04303355E, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjba', 'grau' => 1, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'chave_fonte' => 'certidao_tjba_interdicao', 'slug' => 'certidao-tjba-interdicao', 'aberta' => true, 'parametros' => ['municipio']],
        // Prova 23/11/2026 no CPF do dono: negativa, código 04303354E, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjba', 'grau' => 1, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'chave_fonte' => 'certidao_tjba_inventario', 'slug' => 'certidao-tjba-inventario', 'aberta' => true, 'parametros' => ['municipio']],
        // Prova 22/11/2026: negativa, código 00052534, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjba', 'grau' => 1, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'chave_fonte' => 'certidao_tjba_juizado_civel', 'slug' => 'certidao-tjba-juizado-civel', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono: negativa, código 00227199, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjba', 'grau' => 1, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'chave_fonte' => 'certidao_tjba_juizado_criminal', 'slug' => 'certidao-tjba-juizado-criminal', 'aberta' => true, 'parametros' => ['municipio']],
        // Prova 22/11/2026: negativa, código 00151763E, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjba', 'grau' => 2, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'chave_fonte' => 'certidao_tjba_criminal_2g', 'slug' => 'certidao-tjba-criminal-segundo-grau', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono: negativa, código 01055011E, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjba', 'grau' => 2, 'uf' => 'BA', 'estado' => 'da Bahia', 'site' => 'https://www.tjba.jus.br/', 'chave_fonte' => 'certidao_tjba_eleitoral_2g', 'slug' => 'certidao-tjba-eleitoral-segundo-grau', 'aberta' => true, 'parametros' => ['municipio']],
        // Prova 22/11/2026: negativa, código 2026.CTD.AEAV.EVIT.2IB6.B73E.WYKT, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjdft', 'grau' => 1, 'uf' => 'DF', 'estado' => 'do Distrito Federal', 'site' => 'https://www.tjdft.jus.br/', 'chave_fonte' => 'certidao_tjdft_civel', 'slug' => 'certidao-tjdft-civel', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 2026.CTD.1B85.J8ME.RT29.HQAU.N3QV, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjdft', 'grau' => 1, 'uf' => 'DF', 'estado' => 'do Distrito Federal', 'site' => 'https://www.tjdft.jus.br/', 'chave_fonte' => 'certidao_tjdft_criminal', 'slug' => 'certidao-tjdft-criminal', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 2026.CTD.PJCL.6QEJ.YDTY.3TTW.M0MH, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjdft', 'grau' => 1, 'uf' => 'DF', 'estado' => 'do Distrito Federal', 'site' => 'https://www.tjdft.jus.br/', 'chave_fonte' => 'certidao_tjdft_especial', 'slug' => 'certidao-tjdft-especial', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 2026.CTD.RO09.9N2Q.ZTWI.EECL.EBV6, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjdft', 'grau' => 1, 'uf' => 'DF', 'estado' => 'do Distrito Federal', 'site' => 'https://www.tjdft.jus.br/', 'chave_fonte' => 'certidao_tjdft_falencia', 'slug' => 'certidao-tjdft-falencia', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 2026671385, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjes', 'grau' => 1, 'uf' => 'ES', 'estado' => 'do Espírito Santo', 'site' => 'https://www.tjes.jus.br/', 'chave_fonte' => 'certidao_tjes', 'slug' => 'certidao-tjes-primeiro-grau', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 2026671386, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjes', 'grau' => 2, 'uf' => 'ES', 'estado' => 'do Espírito Santo', 'site' => 'https://www.tjes.jus.br/', 'chave_fonte' => 'certidao_tjes_civel_2g', 'slug' => 'certidao-tjes-civel-segundo-grau', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 2026671387, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjes', 'grau' => 2, 'uf' => 'ES', 'estado' => 'do Espírito Santo', 'site' => 'https://www.tjes.jus.br/', 'chave_fonte' => 'certidao_tjes_criminal_2g', 'slug' => 'certidao-tjes-criminal-segundo-grau', 'aberta' => true],
        // Estadual, sem seleção de grau. O grau da linha é exigido pela tabela; o slug é próprio.
        [
            'familia' => 'certidao', 'tribunal' => 'tjpa', 'grau' => 1, 'uf' => 'PA', 'estado' => 'do Pará',
            'site' => 'https://portal-certidao.tjpa.jus.br/', 'chave_fonte' => 'certidao_tjpa_civel',
            'slug' => 'certidao-tjpa-civel', 'aberta' => false,
            'campos' => [
                ['caminho' => 'processo_encontrado', 'tipo' => 'boolean', 'descricao' => 'O TJPA informou processo encontrado e indicou análise pela Central de Certidão.', 'nulo' => true],
                ['caminho' => 'prazo_dias_uteis', 'tipo' => 'integer', 'descricao' => 'Prazo informado pelo TJPA para análise após protocolar na Central.', 'nulo' => true],
            ],
        ],
        // Prova 22/11/2026 no CPF do dono: negativa, código 102288268700, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjgo', 'grau' => 1, 'uf' => 'GO', 'estado' => 'de Goiás', 'site' => 'https://www.tjgo.jus.br/', 'chave_fonte' => 'certidao_tjgo_civel_1g_pf', 'slug' => 'certidao-tjgo-civel-primeiro-grau-pf', 'aberta' => true],
        // Prova 22/11/2026 no CPF do dono: negativa, código 102688248709, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjgo', 'grau' => 1, 'uf' => 'GO', 'estado' => 'de Goiás', 'site' => 'https://www.tjgo.jus.br/', 'chave_fonte' => 'certidao_tjgo_criminal_1g_pf', 'slug' => 'certidao-tjgo-criminal-primeiro-grau-pf', 'aberta' => true],
        // Prova 22/11/2026 no CPF do dono: negativa, código 102088294947, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjgo', 'grau' => 2, 'uf' => 'GO', 'estado' => 'de Goiás', 'site' => 'https://www.tjgo.jus.br/', 'chave_fonte' => 'certidao_tjgo_civel_2g_pf', 'slug' => 'certidao-tjgo-civel-segundo-grau-pf', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 102688258726, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjgo', 'grau' => 2, 'uf' => 'GO', 'estado' => 'de Goiás', 'site' => 'https://www.tjgo.jus.br/', 'chave_fonte' => 'certidao_tjgo_civel_2g_pj', 'slug' => 'certidao-tjgo-civel-segundo-grau-pj', 'aberta' => true],
        // Prova 22/11/2026 no CPF do dono: negativa, código 102788298703, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjgo', 'grau' => 2, 'uf' => 'GO', 'estado' => 'de Goiás', 'site' => 'https://www.tjgo.jus.br/', 'chave_fonte' => 'certidao_tjgo_criminal_2g_pf', 'slug' => 'certidao-tjgo-criminal-segundo-grau-pf', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 102788248717, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjgo', 'grau' => 2, 'uf' => 'GO', 'estado' => 'de Goiás', 'site' => 'https://www.tjgo.jus.br/', 'chave_fonte' => 'certidao_tjgo_criminal_2g_pj', 'slug' => 'certidao-tjgo-criminal-segundo-grau-pj', 'aberta' => true],
        // Prova 23/11/2026 pelo motor (pedidos 156 e 157, 2 etapas, ~1 min): negativa em PJ e PF, PDFs abertos. O SAJ retirou este modelo; sai do portal eproc com a sessão gov.br da casa. Abertura decidida pelo Felipe em 24/11/2026.
        ['familia' => 'certidao', 'tribunal' => 'tjms', 'grau' => 1, 'uf' => 'MS', 'estado' => 'de Mato Grosso do Sul', 'site' => 'https://www.tjms.jus.br/', 'chave_fonte' => 'certidao_tjms_direta', 'slug' => 'certidao-tjms-civel', 'aberta' => true, 'sessao' => 'govbr', 'sessao_liberada' => true, 'notas' => $sessaoTjms],
        // Prova 21/11/2026 (pedido #138, 2 etapas): negativa, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjms', 'grau' => 1, 'uf' => 'MS', 'estado' => 'de Mato Grosso do Sul', 'site' => 'https://www.tjms.jus.br/', 'chave_fonte' => 'certidao_tjms_crime_militar', 'slug' => 'certidao-tjms-crime-militar', 'aberta' => true],
        // Prova 21/11/2026 (pedido #137, 2 etapas): negativa, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjms', 'grau' => 1, 'uf' => 'MS', 'estado' => 'de Mato Grosso do Sul', 'site' => 'https://www.tjms.jus.br/', 'chave_fonte' => 'certidao_tjms_criminal', 'slug' => 'certidao-tjms-criminal', 'aberta' => true],
        // Prova 24/11/2026 pelo motor (pedidos 158 e 159, 2 etapas, ~1 min): negativa em PJ e PF, PDFs abertos. Sessão gov.br da casa; abertura decidida pelo Felipe em 24/11/2026.
        ['familia' => 'certidao', 'tribunal' => 'tjms', 'grau' => 1, 'uf' => 'MS', 'estado' => 'de Mato Grosso do Sul', 'site' => 'https://www.tjms.jus.br/', 'chave_fonte' => 'certidao_tjms_falencia', 'slug' => 'certidao-tjms-falencia', 'aberta' => true, 'sessao' => 'govbr', 'sessao_liberada' => true, 'notas' => $sessaoTjms],
        // Prova 24/11/2026 pelo motor (pedidos 160 e 161, 2 etapas, ~1 min): negativa em PJ e PF, PDFs abertos. Sessão gov.br da casa; abertura decidida pelo Felipe em 24/11/2026.
        ['familia' => 'certidao', 'tribunal' => 'tjms', 'grau' => 1, 'uf' => 'MS', 'estado' => 'de Mato Grosso do Sul', 'site' => 'https://www.tjms.jus.br/', 'chave_fonte' => 'certidao_tjms_inventarios', 'slug' => 'certidao-tjms-inventarios', 'aberta' => true, 'sessao' => 'govbr', 'sessao_liberada' => true, 'notas' => $sessaoTjms],
        // Prova 22/11/2026 no CPF do dono: negativa, código 28883383, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjmt', 'grau' => 1, 'uf' => 'MT', 'estado' => 'de Mato Grosso', 'site' => 'https://www.tjmt.jus.br/', 'chave_fonte' => 'certidao_tjmt_civel', 'slug' => 'certidao-tjmt-civel', 'aberta' => true],
        // Prova 22/11/2026 no CPF do dono: negativa, código 28883384, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjmt', 'grau' => 1, 'uf' => 'MT', 'estado' => 'de Mato Grosso', 'site' => 'https://www.tjmt.jus.br/', 'chave_fonte' => 'certidao_tjmt_criminal', 'slug' => 'certidao-tjmt-criminal', 'aberta' => true],
        // Fechada: retry em 22/11/2026 no CPF do dono, "O TJMT não concluiu a verificação de homônimos."
        ['familia' => 'certidao', 'tribunal' => 'tjmt', 'grau' => 1, 'uf' => 'MT', 'estado' => 'de Mato Grosso', 'site' => 'https://www.tjmt.jus.br/', 'chave_fonte' => 'certidao_tjmt_eleitoral_1g', 'slug' => 'certidao-tjmt-eleitoral-primeiro-grau', 'aberta' => false],
        // Prova 22/11/2026 no CPF do dono: negativa, código 344440/2026, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjmt', 'grau' => 2, 'uf' => 'MT', 'estado' => 'de Mato Grosso', 'site' => 'https://www.tjmt.jus.br/', 'chave_fonte' => 'certidao_tjmt_civel_2g', 'slug' => 'certidao-tjmt-civel-segundo-grau', 'aberta' => true],
        // Prova 22/11/2026 no CPF do dono: negativa, código 344441/2026, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjmt', 'grau' => 2, 'uf' => 'MT', 'estado' => 'de Mato Grosso', 'site' => 'https://www.tjmt.jus.br/', 'chave_fonte' => 'certidao_tjmt_criminal_2g', 'slug' => 'certidao-tjmt-criminal-segundo-grau', 'aberta' => true],
        // Prova 22/11/2026 no CPF do dono: negativa, código 344442/2026, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjmt', 'grau' => 2, 'uf' => 'MT', 'estado' => 'de Mato Grosso', 'site' => 'https://www.tjmt.jus.br/', 'chave_fonte' => 'certidao_tjmt_eleitoral_2g', 'slug' => 'certidao-tjmt-eleitoral-segundo-grau', 'aberta' => true],
        // Etapa 1 em 23/11/2026 (pedido #151, comarca da Capital escolhida por municipio+uf); abre quando o PDF chegar.
        ['familia' => 'certidao', 'tribunal' => 'tjrj', 'grau' => 1, 'uf' => 'RJ', 'estado' => 'do Rio de Janeiro', 'site' => 'https://www.tjrj.jus.br/', 'chave_fonte' => 'certidao_tjrj_civel', 'slug' => 'certidao-tjrj-civel', 'aberta' => false, 'parametros' => ['uf'], 'notas' => $comarcaTjrj],
        // Prova 23/11/2026 (pedido #149, 2 etapas, comarca da Capital escolhida por municipio+uf): negativa ("NADA CONSTA"), PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjrj', 'grau' => 1, 'uf' => 'RJ', 'estado' => 'do Rio de Janeiro', 'site' => 'https://www.tjrj.jus.br/', 'chave_fonte' => 'certidao_tjrj_criminal', 'slug' => 'certidao-tjrj-criminal', 'aberta' => true, 'parametros' => ['uf'], 'notas' => $comarcaTjrj],
        // Prova 23/11/2026 (pedido #152, 2 etapas, comarca da Capital escolhida por municipio+uf): negativa ("NADA CONSTA"), PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjrj', 'grau' => 1, 'uf' => 'RJ', 'estado' => 'do Rio de Janeiro', 'site' => 'https://www.tjrj.jus.br/', 'chave_fonte' => 'certidao_tjrj_falencia', 'slug' => 'certidao-tjrj-falencia', 'aberta' => true, 'parametros' => ['uf'], 'notas' => $comarcaTjrj],
        // Etapa 1 em 23/11/2026 (pedido #150, comarca da Capital escolhida por municipio+uf); abre quando o PDF chegar.
        ['familia' => 'certidao', 'tribunal' => 'tjrj', 'grau' => 1, 'uf' => 'RJ', 'estado' => 'do Rio de Janeiro', 'site' => 'https://www.tjrj.jus.br/', 'chave_fonte' => 'certidao_tjrj_fazendaria', 'slug' => 'certidao-tjrj-fazendaria', 'aberta' => false, 'parametros' => ['uf'], 'notas' => $comarcaTjrj],
        // Prova 23/11/2026 no CPF do dono (com endereço): negativa, código 696f8f1dd94c29e9ac61ba15199ae57f. O CNPJ da casa é recusado pelo nome genérico.
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_civel', 'slug' => 'certidao-tjrs-civel', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono: negativa, código 7a84422916957b4786e186e2bd8fd826, PDF identifica nome, mãe, nascimento e RG.
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_criminal', 'slug' => 'certidao-tjrs-criminal', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono (com endereço): negativa, código 44e681765386edf2ff45980a9c6d1879. O CNPJ da casa é recusado pelo nome genérico.
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_execucao_fiscal', 'slug' => 'certidao-tjrs-execucao-fiscal', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono (com endereço): negativa, código 25835def8eef8763407c6c1ec0d20669. O CNPJ da casa é recusado pelo nome genérico.
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_execucao_patrimonial', 'slug' => 'certidao-tjrs-execucao-patrimonial', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono (com endereço): negativa, código 0a736db7916faf0b30e5b6e4e758da9a. O CNPJ da casa é recusado pelo nome genérico.
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_falencia', 'slug' => 'certidao-tjrs-falencia', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono (com endereço): negativa, código e07d77d1b90ee9664d34c1ed027a1bd3. O CNPJ da casa é recusado pelo nome genérico.
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_familia', 'slug' => 'certidao-tjrs-familia', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono: negativa, código de8c36748fcde81369312fe6a1b533ff, PDF identifica nome, mãe, nascimento e RG.
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_folha_corrida', 'slug' => 'certidao-tjrs-folha-corrida', 'aberta' => true],
        // Fechada: em 23/11/2026 o TJRS recusou a emissão eletrônica para o CPF do dono ("não pode ser fornecido por meio eletrônico").
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_inelegibilidade_civel', 'slug' => 'certidao-tjrs-inelegibilidade-civel', 'aberta' => false],
        // Prova 23/11/2026 no CPF do dono: negativa, código bd4222d580fd06029eea51624b1e7b19, PDF identifica nome, mãe, nascimento e RG.
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_inelegibilidade_criminal', 'slug' => 'certidao-tjrs-inelegibilidade-criminal', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono (com endereço): negativa, código b2cbf4f8e3cd95eeecdc703c9c82b310. O CNPJ da casa é recusado pelo nome genérico.
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_insolvencia', 'slug' => 'certidao-tjrs-insolvencia', 'aberta' => true],
        // Prova 23/11/2026 no CPF do dono (com endereço): negativa, código 3d45a9420c964244e946c374cb41bb15. O CNPJ da casa é recusado pelo nome genérico.
        ['familia' => 'certidao', 'tribunal' => 'tjrs', 'grau' => 1, 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'site' => 'https://www.tjrs.jus.br/', 'chave_fonte' => 'certidao_tjrs_orfanologica', 'slug' => 'certidao-tjrs-orfanologica', 'aberta' => true],
        // Prova 22-23/11/2026 (pedido #142, 2 etapas): negativa ("NADA CONSTAR"), certidão 6426139, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjsp', 'grau' => 1, 'uf' => 'SP', 'estado' => 'de São Paulo', 'site' => 'https://www.tjsp.jus.br/', 'chave_fonte' => 'certidao_tjsp_civel_direta', 'slug' => 'certidao-tjsp-civel', 'aberta' => true],
        // Prova 22/11/2026 (pedido #143, 2 etapas): negativa ("NADA CONSTAR"), PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjsp', 'grau' => 1, 'uf' => 'SP', 'estado' => 'de São Paulo', 'site' => 'https://www.tjsp.jus.br/', 'chave_fonte' => 'certidao_tjsp_criminal_direta', 'slug' => 'certidao-tjsp-criminal', 'aberta' => true],
        // Fechada: o SAJ fundiu a execução penal na criminal (modelo 6, "Ações Criminais e Execuções Criminais", aberta em certidao-tjsp-criminal); o modelo 94 saiu do formulário (23/11/2026).
        ['familia' => 'certidao', 'tribunal' => 'tjsp', 'grau' => 1, 'uf' => 'SP', 'estado' => 'de São Paulo', 'site' => 'https://www.tjsp.jus.br/', 'chave_fonte' => 'certidao_tjsp_execucao_penal_direta', 'slug' => 'certidao-tjsp-execucao-penal', 'aberta' => false],
        // Prova 22/11/2026 (pedido #144, 2 etapas): negativa ("NADA CONSTAR"), PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'tjsp', 'grau' => 1, 'uf' => 'SP', 'estado' => 'de São Paulo', 'site' => 'https://www.tjsp.jus.br/', 'chave_fonte' => 'certidao_tjsp_falencias_direta', 'slug' => 'certidao-tjsp-falencias', 'aberta' => true],
        // Prova 22-23/11/2026 no CPF do dono (pedido #147, 2 etapas): negativa ("NADA CONSTAR"), PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'tjsp', 'grau' => 1, 'uf' => 'SP', 'estado' => 'de São Paulo', 'site' => 'https://www.tjsp.jus.br/', 'chave_fonte' => 'certidao_tjsp_inventarios_direta', 'slug' => 'certidao-tjsp-inventarios', 'aberta' => true],
        // Sessão gov.br: desde 23/11/2026 o emissor (`acao=cj_online`) redireciona para o login gov.br do TJTO; nunca abre por esta via.
        ['familia' => 'certidao', 'tribunal' => 'tjto', 'grau' => 1, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'chave_fonte' => 'certidao_tjto_civel_1g', 'slug' => 'certidao-tjto-civel-primeiro-grau', 'aberta' => false, 'sessao' => 'govbr'],
        // Sessão gov.br: desde 23/11/2026 o emissor (`acao=cj_online`) redireciona para o login gov.br do TJTO; nunca abre por esta via.
        ['familia' => 'certidao', 'tribunal' => 'tjto', 'grau' => 1, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'chave_fonte' => 'certidao_tjto_criminal_1g', 'slug' => 'certidao-tjto-criminal-primeiro-grau', 'aberta' => false, 'sessao' => 'govbr'],
        // Sessão gov.br: desde 23/11/2026 o emissor (`acao=cj_online`) redireciona para o login gov.br do TJTO; nunca abre por esta via.
        ['familia' => 'certidao', 'tribunal' => 'tjto', 'grau' => 1, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'chave_fonte' => 'certidao_tjto_execucao_fiscal_1g', 'slug' => 'certidao-tjto-execucao-fiscal-primeiro-grau', 'aberta' => false, 'sessao' => 'govbr'],
        // Sessão gov.br: desde 23/11/2026 o emissor (`acao=cj_online`) redireciona para o login gov.br do TJTO; nunca abre por esta via.
        ['familia' => 'certidao', 'tribunal' => 'tjto', 'grau' => 1, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'chave_fonte' => 'certidao_tjto_falencia_1g', 'slug' => 'certidao-tjto-falencia-primeiro-grau', 'aberta' => false, 'sessao' => 'govbr'],
        // Sessão gov.br: desde 23/11/2026 o emissor (`acao=cj_online`) redireciona para o login gov.br do TJTO; nunca abre por esta via.
        ['familia' => 'certidao', 'tribunal' => 'tjto', 'grau' => 1, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'chave_fonte' => 'certidao_tjto_geral_1g', 'slug' => 'certidao-tjto-geral-primeiro-grau', 'aberta' => false, 'sessao' => 'govbr'],
        // Sessão gov.br: desde 23/11/2026 o emissor (`acao=cj_online`) redireciona para o login gov.br do TJTO; nunca abre por esta via.
        ['familia' => 'certidao', 'tribunal' => 'tjto', 'grau' => 1, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'chave_fonte' => 'certidao_tjto_tutela_curatela_1g', 'slug' => 'certidao-tjto-tutela-curatela-primeiro-grau', 'aberta' => false, 'sessao' => 'govbr'],
        // Sessão gov.br: desde 23/11/2026 o emissor (`acao=cj_online`) redireciona para o login gov.br do TJTO; nunca abre por esta via.
        ['familia' => 'certidao', 'tribunal' => 'tjto', 'grau' => 2, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'chave_fonte' => 'certidao_tjto_civel_2g', 'slug' => 'certidao-tjto-civel-segundo-grau', 'aberta' => false, 'sessao' => 'govbr'],
        // Sessão gov.br: desde 23/11/2026 o emissor (`acao=cj_online`) redireciona para o login gov.br do TJTO; nunca abre por esta via.
        ['familia' => 'certidao', 'tribunal' => 'tjto', 'grau' => 2, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'chave_fonte' => 'certidao_tjto_criminal_2g', 'slug' => 'certidao-tjto-criminal-segundo-grau', 'aberta' => false, 'sessao' => 'govbr'],
        // Sessão gov.br: desde 23/11/2026 o emissor (`acao=cj_online`) redireciona para o login gov.br do TJTO; nunca abre por esta via.
        ['familia' => 'certidao', 'tribunal' => 'tjto', 'grau' => 2, 'uf' => 'TO', 'estado' => 'do Tocantins', 'site' => 'https://www.tjto.jus.br/', 'chave_fonte' => 'certidao_tjto_geral_2g', 'slug' => 'certidao-tjto-geral-segundo-grau', 'aberta' => false, 'sessao' => 'govbr'],
        // Prova 22/11/2026: negativa, código 2026/000008090154, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'trf3', 'grau' => 1, 'uf' => 'SP', 'estado' => 'de São Paulo e Mato Grosso do Sul', 'site' => 'https://www.trf3.jus.br/', 'chave_fonte' => 'certidao_trf3_direta', 'slug' => 'certidao-trf3-civel', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 2026/000008090156, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'trf3', 'grau' => 1, 'uf' => 'SP', 'estado' => 'de São Paulo e Mato Grosso do Sul', 'site' => 'https://www.trf3.jus.br/', 'chave_fonte' => 'certidao_trf3_criminal', 'slug' => 'certidao-trf3-criminal', 'aberta' => true],
        // Prova 22/11/2026 no CPF do dono: negativa, código 2026/000008090340, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'trf3', 'grau' => 1, 'uf' => 'SP', 'estado' => 'de São Paulo e Mato Grosso do Sul', 'site' => 'https://www.trf3.jus.br/', 'chave_fonte' => 'certidao_trf3_eleitoral', 'slug' => 'certidao-trf3-eleitoral', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 17897014/2026, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'trf6', 'grau' => 1, 'uf' => 'MG', 'estado' => 'de Minas Gerais', 'site' => 'https://portal.trf6.jus.br/', 'chave_fonte' => 'certidao_trf6_civel_direta', 'slug' => 'certidao-trf6-civel', 'aberta' => true],
        // Prova 22/11/2026: negativa, código 17897015/2026, PDF com o CNPJ da casa.
        ['familia' => 'certidao', 'tribunal' => 'trf6', 'grau' => 1, 'uf' => 'MG', 'estado' => 'de Minas Gerais', 'site' => 'https://portal.trf6.jus.br/', 'chave_fonte' => 'certidao_trf6_criminal_direta', 'slug' => 'certidao-trf6-criminal', 'aberta' => true],
        // Prova 22/11/2026 no CPF do dono: negativa, código 17897052/2026, PDF com o CPF.
        ['familia' => 'certidao', 'tribunal' => 'trf6', 'grau' => 1, 'uf' => 'MG', 'estado' => 'de Minas Gerais', 'site' => 'https://portal.trf6.jus.br/', 'chave_fonte' => 'certidao_trf6_eleitoral', 'slug' => 'certidao-trf6-eleitoral', 'aberta' => true],
    ],
];
