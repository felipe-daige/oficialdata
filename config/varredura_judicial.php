<?php

// Elegibilidade do kit, não disponibilidade das fontes avulsas. Provas por tipo de alvo;
// gates, requisitos e preço continuam no catálogo. Não implica cobertura criminal integral.
return [
    'habilitado' => true,
    // CNPJ lançado primeiro; ampliação CPF autorizada em 02/11/2026, por prova e catálogo.
    'pessoas_lancamento' => ['PF', 'PJ'],
    // Motivos específicos conhecidos. Não desativam as fontes avulsas nem apagam sua história.
    'pendencias' => [
        'tse_processos' => 'Relação documental fora de FonteProcessual; revenda restrita com 603 histórico. Decisão permanente: não solicitar liberação à InfoSimples; eventual caminho nativo exige contrato e prova próprios.',
        'trf2_processos' => 'Relação documental por revenda fora de FonteProcessual; conferir prova CNPJ, contrato e gates antes de integrar descoberta. Eproc e Apolo são acervos distintos.',
        'trf5_processos' => 'Relação documental por revenda fora de FonteProcessual; conferir positivo CNPJ, limites da lista e disponibilidade antes de integrar descoberta.',
        'tjmg_processos' => 'Revenda histórica de relação por documento, sem contrato de monitoramento por número; não duplicar eproc. Conferir prova PJ e acervo PJe antes de integrar como complemento.',
        'tjam_esaj_primeiro_grau' => 'Homologada por documento (PF e PJ, nos dois graus), mas RETIRADA da varredura em 06/11/2026 por decisão do Felipe, até o Projudi do AM abrir. Motivo REMEDIDO em 07/11/2026, R$ 0,00: o limite NÃO é a origem/base, é o acervo MIGRADO. A relação por documento do `cpopg` devolve três origens no mesmo CNPJ (4600 Iranduba, 0001 Manaus, 0022), e `cdForo=-1` não muda nada, o texto anterior ("responde pela origem 0001, só 9,3% da base") estava errado nas duas pontas, e a 0001 é 14,4% das publicações recentes, não 9,3%. Não existe terceira base: dos 15 cadernos varridos em `consultasaj.tjam.jus.br`, só `cpopg` e `cposgcr` respondem (`cposg` 503, os outros 302/400). O que mede a fineza da cobertura é o permalink do DJEN: em 250 publicações do TJAM, 103 trazem link e 103/103 apontam para `projudi.tjam.jus.br`, ZERO para o e-SAJ, o acervo vivo está no Projudi (`projudi-consulta.tjam.jus.br`), travado no F5 Shape (ISP 0/3, mobile 0/6, direto 0/2, residencial 1/19). Oferecer varredura do AM com essa fatia faria o vazio parecer ausência. A fonte segue VENDÁVEL na consulta avulsa e o monitoramento por número segue cobrindo os dois graus: o que saiu foi só a descoberta automática. Reabrir = devolver as duas entradas a `fontes` quando o Projudi entrar.',
        'tjam_esaj_segundo_grau' => 'Mesmo caso do 1º grau: homologada e retirada da varredura em 06/11/2026 até o Projudi do AM abrir. Grau não herda cobertura do outro, e a restrição de ACERVO MIGRADO medida no 1º grau (ver a entrada dele, remedida em 07/11/2026) recomenda cautela igual aqui.',
        'tjal_eproc_primeiro_grau' => 'Fonte recém-criada e FECHADA: o balanceador do TJAL devolve 403 em todo caminho para o nosso egresso (medido em 02/11/2026, enquanto o TJAC responde 200 do mesmo egresso). Abrir exige prova pela saída residencial, gate `EPROC_TJAL_1G_HABILITADO` e liberação da chave. Enquanto isso, o acervo eproc de Alagoas não entra na varredura.',
        'tjal_eproc_segundo_grau' => 'Mesmo caso do 1º grau: fonte fechada por 403 do balanceador contra o nosso egresso, sem prova própria do grau. Grau não herda prova do outro.',
        // 🟢 `tjba_saj_primeiro_grau` SAIU daqui em 07/11/2026, por decisão do Felipe, e está em
        // `fontes` abaixo com PF+PJ. Não recolocar sem prova nova: a descoberta por documento foi
        // medida e é repetível.
        //
        // 🔴 `tjba_saj_segundo_grau` fica nas DUAS listas de propósito: em `fontes` como PJ, e aqui
        // porque para PF ele continua caindo em pendência — e sem este texto o motivo exibido seria
        // o genérico "conferir prova positiva antes de incluir", que manda buscar prova de uma coisa
        // já provada impossível. Este `detalhe` só aparece quando a fonte É pendente para o tipo de
        // pessoa consultado (`ComposicaoVarreduraJudicial`), então ele é lido apenas no caso PF.
        'tjba_saj_segundo_grau' => 'Pessoa física NÃO é alcançável neste grau, e isto é limitação da ORIGEM, medida em 07/11/2026, não é prova que falta buscar. O SAJ 2º do TJBA não publica documento de PF em superfície nenhuma: 11 fichas SAJSG conferidas trazem 12 CNPJs inteiros e ZERO CPF, nem mascarado, então o índice `cpfCnpj` não tem o que casar. Não é ausência de recurso: há contraexemplo, parte PF que a própria origem nomeia como RÉ no auto SAJSG `0571769-71.2015.8.05.0001` (lido por número, 50 movimentos, e presente na relação por OAB) não é devolvida por eixo de pessoa nenhum. O grau está ATIVO na varredura para PJ. Reabrir PF exige que o tribunal passe a publicar o documento, não medição nova nossa.',
        'tjms_esaj_primeiro_grau' => 'Primeiro grau e-SAJ tem contrato de captcha distinto; conferir implementação atual, prova CNPJ e gates próprios, sem herdar a prova do segundo grau.',
        // Lido só quando a fonte é pendente para o tipo consultado — aqui, PF (PJ está em `fontes`).
        'tjce_esaj_primeiro_grau' => 'Pessoa física não volta pela busca por CPF no e-SAJ de 1º grau: cinco partes PF locais sem retorno até 13/11/2026; em duas, o próprio portal acha o processo pelo nome e mostra a pessoa como requerente, e a busca pelo CPF (com e sem pontuação) sai vazia. CNPJ funciona. CPF no 1º grau do CE sai pelo PJe (`tjce_pje_primeiro_grau`, provado em 13/11/2026).',
        'trf6_eproc_segundo_grau' => 'Pessoa física não volta pela busca por CPF neste grau, com parte CONFIRMADA no processo: medido em 13/11/2026 em dois autos lidos por número (agravo `6017937-04.2026.4.06.0000`, parte agravada; apelação `1003896-76.2018.4.01.3803`, parte apelada), ambos com o documento que a própria origem mascara começando pelo prefixo do CPF, e a busca por esse CPF respondeu "Nenhum registro encontrado". O formulário é o padrão do eproc e o mesmo POST acha PF no TJAC, TJMG e TJRJ. Não é prova que falta buscar; reabrir exige entender por que a origem não indexa a PF neste grau.',
        'tjsp_eproc_distribuicao' => 'Complemento nominal: índice temporal de distribuições, sem confirmação por CNPJ; revisar homônimos.',
        'tjsp_eproc_distribuicao_primeiro_grau' => 'Complemento nominal: índice temporal de distribuições do 1º grau, sem confirmação por CNPJ; revisar homônimos.',
        'tjsp_eproc_distribuicao_segundo_grau' => 'Complemento nominal: índice temporal de distribuições do 2º grau, sem confirmação por CNPJ; revisar homônimos.',
        'tjms_eproc_segundo_grau' => 'Controles CNPJ examinados retornaram vazio; falta positivo documental neste grau.',
        'tjro_pje_primeiro_grau' => 'PJe de 1º grau de RO lido só por número: a busca por documento funciona (30 linhas com o aviso de corte para o CNPJ do Banco do Brasil), mas levou 144 s numa única busca em 14/11/2026, GET ~20 s e POST ~2 min, , acima do teto de 150 s por consulta.',
        // Lidos só quando a fonte é pendente para o tipo consultado — aqui, PF (PJ está em `fontes`).
        'tjto_eproc_primeiro_grau' => 'CPF sem prova positiva própria neste grau; só o CNPJ foi revalidado em 16/11/2026. Incluir PF exige positivo em laço fechado.',
        'tjto_eproc_segundo_grau' => 'CPF sem prova positiva própria neste grau; só o CNPJ foi revalidado em 16/11/2026. Grau não herda prova do outro.',
        'tjrs_eproc_primeiro_grau' => 'Acesso bloqueado e gate desligado no censo; concluir transporte e prova positiva CNPJ.',
        'tjrs_eproc_segundo_grau' => 'Acesso bloqueado e gate desligado no censo; concluir transporte e prova positiva CNPJ.',
        'cnj_seeu_processos' => 'Fonte indisponível; acesso por número não valida descoberta por documento ou cobertura criminal nacional.',
        'tjsp_primeiro_grau' => 'Revenda do acervo com caminho próprio; não duplicar cobrança com a fonte e-SAJ correspondente.',
        'tjsp_segundo_grau' => 'Revenda do acervo com caminho próprio; não duplicar cobrança com a fonte e-SAJ correspondente.',
        'tjrj_eproc_processos' => 'Revenda em manutenção, substituída por fontes próprias por grau; não somar como novo acervo.',
        'tjba_carteira_cnpj' => 'Descoberta derivada de certidão: compor como complemento independente, sem usar negativa para interromper buscas.',
        'tjba_carteira_falencias_cnpj' => 'Recorte de falências derivado de certidão; complemento separado, sem promessa de carteira processual integral.',
        'tjto_sproc_historico' => 'Histórico cível com busca nominal e conferência de CNPJ; requer nome e tratamento de numeração antiga, como complemento.',
        // Consultas por grau da tela e da API (02/12/2026): a busca nacional lê a combinada, que responde
        // os dois graus numa chamada; o preço da busca é fixo e separar dobraria a carga na origem.
        'tjgo_projudi_processos_primeiro_grau' => 'Na busca nacional o TJGO entra pela consulta dos dois graus, em uma chamada só (`tjgo_projudi_processos`). Esta consulta por grau é da tela e da API.',
        'tjgo_projudi_processos_segundo_grau' => 'Na busca nacional o TJGO entra pela consulta dos dois graus, em uma chamada só (`tjgo_projudi_processos`). Esta consulta por grau é da tela e da API.',
        'tjmt_processos_primeiro_grau' => 'Na busca nacional o TJMT entra pela consulta dos dois graus, em uma chamada só (`tjmt_processos`). Esta consulta por grau é da tela e da API.',
        'tjmt_processos_segundo_grau' => 'Na busca nacional o TJMT entra pela consulta dos dois graus, em uma chamada só (`tjmt_processos`). Esta consulta por grau é da tela e da API.',
        ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::porGrau(vitrine: true, valor: fn (string $s) => 'Na busca nacional o '.strtoupper($s)
            .' entra pela consulta dos dois graus no PDPJ, em uma chamada só (`'.\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::PREFIXO.$s.'`). Esta consulta por grau é da tela.'),
    ],
    'fontes' => [
        'tjmg_eproc_primeiro_grau' => [
            // CPF entrou em 02/11/2026 por positivo em laço fechado: a busca pelo documento devolveu
            // os MESMOS 8 autos que o acervo já tinha para a parte. O 2º grau não herda esta prova.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjmg/smokes.md',
            'limite' => 'eproc 1º grau; teto de 1.000 registros. PJe não migrado e sistema clássico não integram esta descoberta. Positivo por CPF medido em 02/11/2026 (8 autos de Juizado Especial da comarca 0024, conferidos contra o acervo).',
        ],
        'tjmg_eproc_segundo_grau' => [
            // CPF em 13/11/2026 com prova PRÓPRIA deste grau: a busca devolveu uma apelação em que o
            // alvo é apelado, com o documento mascarado pela origem conferindo o prefixo do CPF. O
            // agravo do DJEN não estava no eproc (é de outro sistema do tribunal) — não é o que prova.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjmg/smokes.md',
            'limite' => 'eproc 2º grau; teto de 1.000 registros. A prova deste acervo não comprova os demais sistemas ou processos restritos, recurso que tramita fora do eproc não aparece aqui. Positivo por CPF medido em 13/11/2026.',
        ],
        'trf6_eproc_processos' => [
            // CPF em 13/11/2026, laço fechado: parte PF de embargos à execução publicada no DJEN; a
            // busca pelo CPF devolveu 3 autos, entre eles o mesmo CNJ (os retry de 02/11 não voltaram).
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/trf6/eproc-smokes.md',
            'limite' => 'eproc 1º grau; relação pública com limites próprios. Não abrange automaticamente legado físico ou outros sistemas da região. Positivo por CPF medido em 13/11/2026 (3 autos, um deles o publicado no DJEN).',
        ],
        'tjba_eproc_primeiro_grau' => [
            // PF homologada em 06/11/2026 (11ª rodada): `Positiva`, 1 registro,
            // `5000003-36.2026.8.05.0229`. O alvo saiu do PRÓPRIO acervo — a relação por CNPJ do
            // INSS tem 35 processos de competência delegada previdenciária, todos com autor pessoa
            // física, então PF é a regra deste piloto, não a exceção.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjba/smokes.md',
            'limite' => 'Piloto de competência delegada previdenciária nas varas de Santo Antônio de Jesus; não representa o acervo estadual completo. Recursos seguem ao TRF1. ⚠️ A RELAÇÃO publica NOME da parte, não documento, para conferir homônimo é preciso abrir a FICHA, e aí a origem publica o documento MASCARADO por ela mesma, com os três primeiros dígitos (medido em 07/11/2026: autor `100.**********` para o CPF alvo e réu `29.9**************` para o CNPJ do INSS, em `partes_documentos`). Três dígitos reduzem homônimo, não o eliminam: confirmação plena continua dependendo do nome. Vazio aqui não é ausência no tribunal, o acervo estadual está em PJe, Projudi e no legado SAJ.',
        ],
        'tjsp_esaj_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjsp/smokes.md',
            'limite' => 'Acervo e-SAJ 1º grau; limites e paginação próprios do portal. O eproc está em tjsp_eproc_primeiro_grau; processos restritos não estão incluídos.',
        ],
        'tjsp_esaj_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjsp/smokes.md',
            'limite' => 'Acervo e-SAJ 2º grau; páginas adicionais sob demanda. O eproc está em tjsp_eproc_segundo_grau; processos restritos não estão incluídos.',
        ],
        'tjdft_pje_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjdft/smokes.md',
            'limite' => 'PJe público 1º grau; teto por busca e janelas de data podem deixar períodos pendentes. Participação da parte depende dos dados disponíveis na origem. Positivo por CPF medido em 02/11/2026, em laço fechado: a busca devolveu o mesmo auto publicado no DJEN.',
        ],
        'tjdft_pje_segundo_grau' => [
            // CPF em 13/11/2026, laço fechado com parte de apelação publicada pela 1ª Turma Cível no
            // DJEN. O vazio de 02/11 era de amostragem: aquele CPF não tinha recurso.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjdft/smokes.md',
            'limite' => 'PJe público 2º grau; teto por busca e períodos pendentes declarados. Recursos podem manter o mesmo CNJ do 1º grau; preservar origem e grau. Positivo por CPF medido em 13/11/2026: 1 auto, o mesmo publicado no DJEN.',
        ],
        'tjpr_projudi_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjpr/scmpp-smokes.md',
            'limite' => 'Projudi público 1º grau; páginas adicionais sob demanda. Relação sem movimentações; disponibilidade depende do captcha. Positivo por CPF medido em 02/11/2026: origem declarou 46 autos e entregou 20 na página 1, relação PF grande cai na paginação paga, como a de CNPJ.',
        ],
        'tjpr_projudi_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjpr/scmpp-smokes.md',
            'limite' => 'Projudi público 2º grau; páginas adicionais sob demanda. Relação sem movimentações; disponibilidade depende do captcha. Positivo por CPF medido em 02/11/2026: 40 declarados, 20 na página 1.',
        ],
        'trf4_processos_primeiro_grau' => [
            // CPF entrou em 02/11/2026 em laço fechado: o auto devolvido é o mesmo que o DJEN
            // publicou para a parte, em vara federal de SC.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/trf4/consulta-smokes.md',
            'limite' => 'Consulta unificada: eproc do RS; PR/SC somente legado por CNPJ. Numeração antiga não entra no acervo; relação pode ser cortada pelo limite de armazenamento. Positivo por CPF medido em 02/11/2026 (1 auto de Juizado Especial Federal em SC, o mesmo publicado no DJEN).',
        ],
        'trf4_processos_segundo_grau' => [
            // CPF em 13/11/2026, laço fechado com parte de apelação publicada por gabinete de
            // desembargador no DJEN. O vazio de 02/11 era de amostragem (alvo sem recurso).
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/trf4/consulta-smokes.md',
            'limite' => 'Consulta unificada do TRF4, 2º grau; relação pode ser cortada pelo limite de armazenamento, sem oferta automática de continuação. Positivo por CPF medido em 13/11/2026: 1 auto, o mesmo publicado no DJEN.',
        ],
        'tjrj_eproc_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjrj/smokes.md',
            'limite' => 'eproc 1º grau; teto de 1.000 registros. O sistema antigo DCP não está incluído nesta busca por CNPJ. Positivo por CPF medido em 02/11/2026: duas execuções fiscais.',
        ],
        'tjrj_eproc_segundo_grau' => [
            // CPF em 13/11/2026, laço fechado com parte de agravo de instrumento (`3…0000`) publicado
            // por câmara no DJEN. O vazio de 02/11 era de amostragem (alvo sem recurso).
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjrj/smokes.md',
            'limite' => 'eproc 2º grau; teto de 1.000 registros. O acervo antigo eJUD não está incluído nesta busca. Positivo por CPF medido em 13/11/2026: 1 auto, o mesmo publicado no DJEN.',
        ],
        'tjal_esaj_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjal/smokes.md',
            'limite' => 'Acervo e-SAJ; paginação sob demanda. Outros sistemas e processos restritos não estão incluídos nesta fonte. Positivo por CPF medido em 02/11/2026: 10 autos.',
        ],
        'tjal_esaj_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjal/smokes.md',
            'limite' => 'Acervo e-SAJ; paginação sob demanda. Outros sistemas e processos restritos não estão incluídos nesta fonte. Positivo por CPF medido em 02/11/2026: 1 auto, prova própria deste grau.',
        ],
        // 🔴 MEDIDO em 02/11/2026: o 1º grau do TJCE está partido em dois acervos. Processo de 2026
        // na 1ª Vara Cível de Fortaleza foi lido pelo PJe (`tjce_pje_primeiro_grau`) e um de 2012, na
        // MESMA vara, pelo e-SAJ. A leitura por número cobre os dois (o roteador troca de sistema),
        // mas a DESCOBERTA por documento existe só no e-SAJ: o PJe do CE não declara busca por
        // documento. Logo, acervo novo de Fortaleza não aparece na varredura por CPF/CNPJ.
        'tjce_esaj_primeiro_grau' => [
            'pessoas' => ['PJ'],
            // Falha MEDIDA, não prova pendente: vira "1ª só CNPJ" no selo do e-SAJ na janela de
            // cobertura (`PessoasPorDocumento`). `pessoas` sozinho só diz o que está provado.
            'pessoas_sem_retorno' => ['PF'],
            'evidencia' => 'docs/provedores/tjce/smokes.md',
            'limite' => 'Acervo e-SAJ do TJCE; paginação sob demanda. Medido em 02/11/2026: o 1º grau do tribunal tem um segundo acervo no PJe, que esta busca por documento NÃO alcança, ele sai pela fonte `tjce_pje_primeiro_grau` (CPF/CNPJ desde 13/11/2026). Vazio aqui não significa ausência no tribunal. CPF fora: em 13/11/2026 cinco partes PF locais (duas confirmadas como requerentes, achadas pelo nome no próprio portal) não voltaram pela busca por CPF.',
        ],
        // PJe do 1º grau do CE (13/11/2026): busca por documento no acervo novo. CPF provado em laço
        // fechado (parte do DJEN de 02/11 que o e-SAJ não achou); CNPJ positivo no Banco do Brasil.
        'tjce_pje_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjce/smokes.md',
            'limite' => 'Acervo PJe de 1º grau do TJCE (o `3…` e o migrado do e-SAJ). A consulta pública mostra 30 por busca; o período de autuação é dividido e o que não couber é declarado pendente. Positivo por CPF medido em 13/11/2026: o CPF da parte devolveu o mesmo processo publicado no DJEN.',
        ],
        // AP, MA e RO pelo PJe 1.x (14/11/2026), R$ 0,00: CNPJ positivo em cada grau (Banco do Brasil, 30 linhas
        // com o aviso de corte) e CPF em laço fechado por grau (parte PF lida na ficha de um processo da relação
        // → busca pelo CPF devolve o mesmo processo). RO 1º grau fica só por número (ver `pendencias`).
        'tjap_pje_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjap/smokes.md',
            'limite' => 'Acervo PJe de 1º grau do TJAP, único sistema público do tribunal. A consulta pública mostra 30 por busca; o período de autuação é dividido e o que não couber é declarado pendente. CNPJ e CPF positivos medidos em 14/11/2026, cada um com prova própria deste grau.',
        ],
        'tjap_pje_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjap/smokes.md',
            'limite' => 'Acervo PJe de 2º grau do TJAP, único sistema público do tribunal. A consulta pública mostra 30 por busca; o período de autuação é dividido e o que não couber é declarado pendente. CNPJ e CPF positivos medidos em 14/11/2026, cada um com prova própria deste grau.',
        ],
        'tjma_pje_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjma/smokes.md',
            'limite' => 'Acervo PJe de 1º grau do TJMA, único sistema público do tribunal. A consulta pública mostra 30 por busca; o período de autuação é dividido e o que não couber é declarado pendente. CNPJ e CPF positivos medidos em 14/11/2026, cada um com prova própria deste grau.',
        ],
        'tjma_pje_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjma/smokes.md',
            'limite' => 'Acervo PJe de 2º grau do TJMA, único sistema público do tribunal. A consulta pública mostra 30 por busca; o período de autuação é dividido e o que não couber é declarado pendente. CNPJ e CPF positivos medidos em 14/11/2026, cada um com prova própria deste grau.',
        ],
        'tjro_pje_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjro/smokes.md',
            'limite' => 'Acervo PJe de 2º grau do TJRO, único sistema público do tribunal. A consulta pública mostra 30 por busca; o período de autuação é dividido e o que não couber é declarado pendente. CNPJ e CPF positivos medidos em 14/11/2026, cada um com prova própria deste grau.',
        ],
        'tjpe_pje_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjpe/smokes.md',
            'limite' => 'Acervo PJe de 1º grau do TJPE, pela saída residencial (o AWS WAF da origem desafia o IP de datacenter). A consulta pública mostra 30 por busca; o período de autuação é dividido e o que não couber é declarado pendente. CNPJ e CPF positivos medidos em 14/11/2026, cada um com prova própria deste grau.',
        ],
        'tjrr_projudi_primeiro_grau' => [
            // PJ: CNPJ positivo medido em 14/11/2026 (Banco do Brasil por vara). PF fica fora até
            // um CPF voltar o mesmo auto — a ficha pública não imprime documento de parte.
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjrr/smokes.md',
            'limite' => 'Projudi de 1º grau do TJRR, sistema do tribunal (o PJe de Roraima não tem o acervo). Captcha Tencent pago. A origem recusa recorte com processos demais e só refina por comarca e unidade: unidade que ainda estoura fica declarada, nunca como ausência. Sigilosos não aparecem.',
        ],
        'tjpa_processos_primeiro_grau' => [
            // PJ: CNPJ positivo medido em 15/11/2026 (Banco Bradesco, 198 processos). PF fica fora
            // até um CPF fechar o laço — a consulta pública não imprime documento de parte.
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjpa/smokes.md',
            'limite' => 'Consulta Unificada do TJPA pelo nó rpa-tjpa (Chrome honesto + residencial; o F5 Shape do portal clampa IP de datacenter). Por CPF/CNPJ entrega 10 processos por passagem e declara o total; o que não couber não é ausência. Sigilosos não aparecem.',
        ],
        // PDPJ/CNJ por tribunal (18/11/2026): base nacional filtrada por `tribunal=<JTR>`; positivo CNPJ
        // medido no TJES, TJPI e TJRS (controle INSS) e negativo real no nosso CNPJ. Sessão gov.br do :90.
        'pdpj_processos_tjes' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJES na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjpi' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJPI na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjrs' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJRS na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjam' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJAM na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjpr' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJPR na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_stj' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos com tramitação no STJ na base nacional do CNJ (PDPJ), identificados pelo número de origem, 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        // TSE e TJMs pelo PDPJ (21/11/2026): docs/provedores/cnj/smokes.md.
        'pdpj_processos_tse' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos com tramitação no TSE na base nacional do CNJ (PDPJ), identificados pelo número de origem, 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 21/11/2026).',
        ],
        'pdpj_processos_tjmsp' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJMSP (1º e 2º grau da Justiça Militar estadual) na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 21/11/2026).',
        ],
        'pdpj_processos_tjmmg' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJMMG (1º e 2º grau da Justiça Militar estadual) na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 21/11/2026).',
        ],
        'pdpj_processos_tjmrs' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJMRS (1º e 2º grau da Justiça Militar estadual) na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 21/11/2026).',
        ],
        // PDPJ de reserva (18/11/2026): mapa dos 33 tribunais em docs/provedores/cnj/smokes.md.
        'pdpj_processos_tjac' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJAC na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjal' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJAL na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjap' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJAP na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjba' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJBA na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjce' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJCE na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjdft' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJDFT na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjgo' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJGO na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjma' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJMA na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjmt' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJMT na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjms' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJMS na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjmg' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJMG na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjpa' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJPA na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjpb' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJPB na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjpe' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJPE na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjrj' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJRJ na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjrn' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJRN na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjro' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJRO na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjrr' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJRR na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjsc' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJSC na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjse' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJSE na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjsp' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJSP na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_tjto' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TJTO na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_trf1' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TRF1 na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_trf2' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TRF2 na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_trf3' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TRF3 na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_trf4' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TRF4 na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_trf5' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TRF5 na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        'pdpj_processos_trf6' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do TRF6 na base nacional do CNJ (PDPJ), 100 por página com continuação; capa e último ato de cada processo, sem a trilha. Depende da sessão gov.br mantida pelo keep-alive. Sigilosos não aparecem. CNPJ e CPF com prova (CPF em laço fechado em 18/11/2026).',
        ],
        ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::porGrau(vitrine: false, valor: fn (string $s, int $g) => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/cnj/smokes.md',
            'limite' => 'Processos do '.strtoupper($s)." com tramitação no {$g}º grau, na base nacional do CNJ (PDPJ): a origem não filtra grau, então a relação do tribunal é varrida até 2.000 processos e o que passar disso é declarado. Capa e último ato, sem a trilha. Reserva: só entra quando a fonte própria cobre o outro grau.",
        ]),
        'tjpe_pje_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjpe/smokes.md',
            'limite' => 'Acervo PJe de 2º grau do TJPE, pela saída residencial (o AWS WAF da origem desafia o IP de datacenter). A consulta pública mostra 30 por busca; o período de autuação é dividido e o que não couber é declarado pendente. CNPJ e CPF positivos medidos em 14/11/2026, cada um com prova própria deste grau.',
        ],
        // TRF5 pelo PJe 1.x, só 2º grau (15/11/2026), R$ 0,00: CNPJ do BB e da CEF com 30 linhas e o aviso de
        // corte; CPF em laço fechado 3/3 (parte PF lida na ficha → busca pelo CPF devolve o mesmo processo).
        'trf5_pje_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/trf5/smokes.md',
            'limite' => 'Acervo PJe de 2º grau do TRF5 (AL, CE, PB, PE, RN e SE). A consulta pública mostra 30 por busca; o período de autuação é dividido e o que não couber é declarado pendente. O 1º grau não é pesquisado: a consulta pública da origem lista uma linha só. CNPJ e CPF positivos medidos em 15/11/2026.',
        ],
        // TRF3 pelo PJe 1.x, 1º grau (15/11/2026), pela ponte do navegador honesto: CNPJ do BB com 30 linhas
        // e o aviso de corte. PF só depois do CPF em laço fechado neste grau.
        // TRF2 eproc (16/11/2026): CNPJ positivo nas três — Caixa na JFRJ (14), Vale na JFES (401) e no 2º grau
        // (579). PF sem prova: a ficha mascara o documento das partes.
        'trf2_eproc_rj_primeiro_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/trf2/smokes.md',
            'limite' => 'eproc de 1º grau da Seção Judiciária do Rio de Janeiro. Busca pelo CNPJ exato cadastrado no processo: grandes entes figuram como entidade ou por filial e aparecem só em parte. Acervo físico anterior e JFES não entram. CNPJ positivo medido em 16/11/2026.',
        ],
        'trf2_eproc_es_primeiro_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/trf2/smokes.md',
            'limite' => 'eproc de 1º grau da Seção Judiciária do Espírito Santo. Busca pelo CNPJ exato cadastrado no processo: grandes entes figuram como entidade ou por filial e aparecem só em parte (Caixa, INSS e Petrobras deram zero). CNPJ positivo medido em 16/11/2026 (Vale, 401).',
        ],
        'trf2_eproc_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/trf2/smokes.md',
            'limite' => 'eproc de 2º grau do TRF2 (recursos de RJ e ES). Busca pelo CNPJ exato cadastrado no processo: grandes entes figuram como entidade ou por filial e aparecem só em parte. CNPJ positivo medido em 16/11/2026 (Vale, 579).',
        ],
        // TJPB 1º grau pelo PJe 1.x (16/11/2026), pela ponte com o desafio do Cloudflare resolvido no Laravel:
        // BB com 30 e o aviso de corte. PF sem prova (a ficha imprime CPF de advogado, não de parte).
        'tjpb_pje_primeiro_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjpb/smokes.md',
            'limite' => 'PJe de 1º grau do TJPB, lido por navegador atrás do desafio do Cloudflare. Uma pesquisa por consulta, até 30 processos; acima disso a lista sai incompleta. CNPJ positivo medido em 16/11/2026 (BB, 30).',
        ],
        // TJRN pela API PJe 2.x (16/11/2026): CNPJ do BB com 2.000 (teto) em cada grau, pela ponte do navegador.
        // PF sem prova: a API mascara o documento das partes.
        'tjrn_pje_primeiro_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjrn/smokes.md',
            'limite' => 'PJe de 1º grau do TJRN, lido por navegador (o Akamai recusa outros clientes). Uma pesquisa por consulta, até 2.000 processos; acima disso a lista sai incompleta. CNPJ positivo medido em 16/11/2026 (BB, 2.000).',
        ],
        'tjrn_pje_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjrn/smokes.md',
            'limite' => 'PJe de 2º grau do TJRN, lido por navegador (o Akamai recusa outros clientes). Uma pesquisa por consulta, até 2.000 processos; acima disso a lista sai incompleta. CNPJ positivo medido em 16/11/2026 (BB, 2.000).',
        ],
        // TRF3 2º grau pela API PJe 2.x (16/11/2026): CNPJ do BB com 300 (teto) pela ponte do navegador.
        'trf3_pje_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/trf3/smokes.md',
            'limite' => 'PJe de 2º grau do TRF3 (recursos de SP e MS), lido por navegador (o Akamai recusa outros clientes e rajadas). Uma pesquisa por consulta, até 300 processos; acima disso a lista sai incompleta. CNPJ positivo medido em 15/11/2026 (BB, 300).',
        ],
        'trf3_pje_primeiro_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/trf3/smokes.md',
            'limite' => 'Acervo PJe de 1º grau do TRF3 (varas federais e juizados de SP e MS), lido por navegador (o Akamai da origem recusa outros clientes e rajadas). UMA pesquisa por consulta: até 30 processos; acima disso a lista sai incompleta, com o período declarado pendente. Processo físico antigo e 2º grau não entram. CNPJ positivo medido em 15/11/2026; CPF sem prova (a ficha mascara o documento das partes).',
        ],
        'tjce_esaj_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjce/smokes.md',
            'limite' => 'Acervo e-SAJ; paginação sob demanda. Outros sistemas e processos restritos não estão incluídos nesta fonte. Positivo por CPF medido em 02/11/2026: 1 auto. O 1º grau segue fora de PF: cinco alvos vazios até 13/11/2026, limitação da origem.',
        ],
        'tjac_esaj_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjac/smokes.md',
            'limite' => 'Acervo e-SAJ; paginação sob demanda. Outros sistemas e processos restritos não estão incluídos nesta fonte. Positivo por CPF medido em 02/11/2026, em laço fechado: o auto devolvido é o mesmo publicado no DJEN.',
        ],
        'tjac_esaj_segundo_grau' => [
            // CPF em 13/11/2026, laço fechado com parte de apelação cível do acervo e-SAJ publicada
            // pela Primeira Câmara Cível no DJEN. O vazio de 02/11 era de amostragem.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjac/smokes.md',
            'limite' => 'Acervo e-SAJ; paginação sob demanda. Outros sistemas e processos restritos não estão incluídos nesta fonte. Positivo por CPF medido em 13/11/2026: 1 auto, o mesmo publicado no DJEN.',
        ],
        // ⚠️ Aqui havia um bloco sobre o e-SAJ do TJAM ("responde pela origem 0001, 9,3% da base"),
        // órfão sobre a chave do MS e desmentido em 06-07/11/2026: o limite do AM é o acervo
        // MIGRADO, não a origem. Explicação viva na entrada `tjam_esaj_primeiro_grau` de
        // `pendencias`, acima, e em docs/provedores/tjam/README.md. Não reescrever aqui.
        'tjms_esaj_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjms/smokes.md',
            'limite' => 'Acervo e-SAJ; paginação sob demanda. Outros sistemas e processos restritos não estão incluídos nesta fonte. Positivo por CPF medido em 02/11/2026: 3 autos, um deles o mesmo publicado no DJEN.',
        ],
        // 🔴 Entrada só de PF, de propósito: o positivo por CPF deste grau foi medido em 02/11/2026
        // (origem declarou 26 autos, 25 na página 1), e a prova por CNPJ continua faltando — é o que
        // o texto em `pendencias` descreve, e ele segue valendo para PJ. Enquanto a saúde automática
        // mantiver o grau fora (desde 01/11), a liberação não chega ao catálogo; a corrida de prova
        // passa por fora do breaker e mostrou a origem respondendo.
        'tjms_esaj_primeiro_grau' => [
            'pessoas' => ['PF'],
            'evidencia' => 'docs/provedores/tjms/smokes.md',
            'limite' => 'Acervo e-SAJ de 1º grau, com captcha próprio (~R$ 0,01 por busca). Paginação sob demanda: 26 declarados e 25 entregues na página 1 na medição de 02/11/2026. Prova por CNPJ ainda não existe neste grau.',
        ],
        'tjgo_projudi_processos' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjgo/projudi-smokes.md',
            'limite' => 'Acervo público Projudi; CPF arquivado positivo ainda pendente. PDPJ e acervos físicos não incluídos.',
        ],
        // TJMT: a busca nacional lê a combinada, os dois graus numa chamada (02/12/2026); as por grau são
        // da tela e da API e ficam em `pendencias` com o motivo.
        'tjmt_processos' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjmt/smokes.md',
            'limite' => 'Consulta unificada PJe/Apolo/Projudi; paginação e registros restritos podem deixar a relação parcial.',
        ],
        'trf1_pje_primeiro_grau' => [
            // API JSON do PJe 2.x desde 13/11/2026; CPF provado nela no mesmo dia, laço fechado: o
            // CNJ de uma apelação publicada no DJEN voltou nos DOIS graus (ação e recurso).
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/trf1/smokes.md',
            'limite' => 'PJe (consulta pública 2.x); acervo físico excluído. Teto de 300 por busca, contornado por partição de data; litigante com mais de 300 autuações num só dia e tempo de resposta deixam períodos pendentes, sempre declarados. Positivo por CPF medido em 13/11/2026 nos dois graus.',
        ],
        'trf1_pje_segundo_grau' => [
            // API JSON do PJe 2.x desde 13/11/2026; CPF provado nela no mesmo dia, laço fechado: o
            // CNJ de uma apelação publicada no DJEN voltou nos DOIS graus (ação e recurso).
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/trf1/smokes.md',
            'limite' => 'PJe (consulta pública 2.x); acervo físico excluído. Teto de 300 por busca, contornado por partição de data; litigante com mais de 300 autuações num só dia e tempo de resposta deixam períodos pendentes, sempre declarados. Positivo por CPF medido em 13/11/2026 nos dois graus.',
        ],
        'tjsp_eproc_primeiro_grau' => [
            // CPF em laço fechado em 01/12/2026: 3 CPFs com nome no índice de distribuição devolveram
            // os mesmos autos pela busca por CPF (4 de 4); empresas de CNPJ único 9 de 9.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjsp/smokes.md',
            'limite' => 'eproc 1º grau pela consulta avançada pública (órgãos SP, com as turmas recursais, EF e CR); teto de 1.000 por órgão, sem paginação, e corte dado a partir de 800. Casa o documento exato do cadastro: ente com muitos estabelecimentos pode vir incompleto. Só o último evento por processo. O acervo do e-SAJ está em tjsp_esaj_primeiro_grau.',
        ],
        'tjsp_eproc_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjsp/smokes.md',
            'limite' => 'eproc 2º grau pela consulta avançada pública; teto de 1.000, sem paginação. Casa o documento exato do cadastro. Só o último evento por processo. O acervo do e-SAJ está em tjsp_esaj_segundo_grau.',
        ],
        'tjpr_eproc_primeiro_grau' => [
            // CPF em laço fechado em 21/11/2026: parte PF de processo do eproc (relação do controle),
            // CPF pela busca por nome, e a busca pelo CPF devolveu os 2 autos dela, os mesmos.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjpr/eproc-smokes.md',
            'limite' => 'eproc 1º grau (migração do Projudi em curso); teto de 1.000 registros. O acervo do Projudi NÃO está nesta fonte. CNPJ e CPF provados em 21/11/2026 (CPF em laço fechado: 2 autos, os mesmos).',
        ],
        'tjpr_eproc_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjpr/eproc-smokes.md',
            'limite' => 'eproc 2º grau (migração do Projudi em curso). O acervo do Projudi NÃO está nesta fonte. CNPJ provado em 21/11/2026 (85 processos no controle, fichas com trilha completa); CPF em laço fechado no mesmo dia (1 auto, o mesmo).',
        ],
        'tjac_eproc_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjac/eproc-smokes.md',
            'limite' => 'eproc 1º grau; teto de 1.000 registros. Acervo e-SAJ não incluído nesta fonte. Positivo por CPF medido em 02/11/2026: 2 autos.',
        ],
        'tjac_eproc_segundo_grau' => [
            // CPF em 13/11/2026, laço fechado: parte de apelação do acervo eproc publicada por gabinete
            // de desembargador no DJEN; a busca pelo CPF devolveu o mesmo CNJ.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjac/eproc-smokes.md',
            'limite' => 'eproc 2º grau; positivo CNPJ registrado. Não equivale a todos os acervos do tribunal (o e-SAJ tem fonte própria). Positivo por CPF medido em 13/11/2026: 1 auto, o mesmo publicado no DJEN.',
        ],
        'tjms_eproc_primeiro_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjms/eproc-smokes.md',
            'limite' => 'eproc 1º grau; teto de 1.000 registros. Acervo e-SAJ não incluído nesta fonte.',
        ],
        'tjse_eproc_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjse/eproc-smokes.md',
            'limite' => 'eproc 1º grau; teto de 1.000 registros. Sistema próprio de 2º grau não incluído. Positivo por CPF medido em 02/11/2026, em laço fechado: o auto devolvido é o mesmo publicado no DJEN.',
        ],
        'tjsc_eproc_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjsc/eproc-smokes.md',
            'limite' => 'eproc 1º grau; teto de 1.000 registros. Positivo por CPF medido em 02/11/2026: 7 autos, um deles já no acervo.',
        ],
        'tjsc_eproc_segundo_grau' => [
            // Grau provado por conta própria, na mesma medição — não por herança do 1º grau.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjsc/eproc-smokes.md',
            'limite' => 'eproc 2º grau; teto de 1.000 registros. Positivo por CPF medido em 02/11/2026: 1 auto.',
        ],
        'trf6_eproc_segundo_grau' => [
            'pessoas' => ['PJ'],
            'pessoas_sem_retorno' => ['PF'], // medido em 13/11/2026 com parte confirmada (ver `pendencias`)
            'evidencia' => 'docs/provedores/trf6/eproc-smokes.md',
            'limite' => 'eproc 2º grau; teto de 1.000 registros. A prova deste grau não valida automaticamente o primeiro.',
        ],
        'tjba_projudi_primeiro_grau' => [
            // 🟢 PF homologada em 06/11/2026, depois que a guarda da ficha deixou de exigir
            // "eventos desde 1" e passou a exigir só contiguidade: a consulta por CPF devolveu
            // `Positiva`, 1 auto (`0241834-44.2024.8.05.0001`), com as partes na linha.
            // 🟢 PJ ENTROU em 07/11/2026, por decisão do Felipe, com positivo por CNPJ medido duas
            // vezes: EMBASA `13504675000110` (12.478 processos ativos, 446 páginas) e Bradesco
            // `60746948000112` (17.239, 616). Identidade é da ORIGEM — o provider só aceita a
            // relação se `criterios['CPF/CNPJ']` da tela devolver o documento pesquisado —, logo
            // isto supera o positivo NOMINAL que o contrato tinha antes.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjba/smokes.md',
            'limite' => 'Pesquisa pública do Projudi restrita aos processos ATIVOS: não cobre sigilosos, arquivados nem os outros sistemas do tribunal. A origem pode não publicar os primeiros eventos de um auto, quando isso ocorre o recorte vem declarado no resultado. ⚠️ Litigante massivo pagina de 28 em 28: EMBASA deu 446 páginas em ~625 s e Bradesco 616 em ~708 s (07/11/2026). Acima do teto de tempo a relação volta cortada, COM o total declarado pela origem e quantas páginas foram lidas, relação cortada não é ausência. Vazio aqui não é ausência no TJBA.',
        ],
        'tjba_pje_primeiro_grau' => [
            // PF homologada em 06/11/2026: 3 autos para um CPF de controle. 🟢 O PJe do TJBA
            // IMPRIME o CPF das partes na relação, então a identidade é confirmada pela própria
            // origem — é a fonte PF mais forte do estado, e por isso entra sem ressalva de homônimo.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjba/smokes.md',
            'limite' => 'PJe 1º grau; a partição por datas deixa períodos pendentes em alvo grande, e o resultado declara QUAIS. Medido em 07/11/2026 (Bradesco, 39 de 40 buscas, R$ 1,56): 514 processos entregues e 32 janelas de autuação nunca pesquisadas, de 20/03/1987 a 06/11/2026. 🔴 O tamanho em processos é indeclarável pela origem, o PJe BA corta toda contagem em "somente os 50 primeiros", então a raiz devolveu 50 num alvo de 514; subir o orçamento compra fatias sem provar completude. Outros sistemas não incluídos nesta fonte.',
        ],
        'tjba_pje_segundo_grau' => [
            // PF homologada em 06/11/2026: 1 auto, com o CPF da parte impresso na relação e
            // coincidente com o alvo — confirmação de identidade pela origem, como no 1º grau.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjba/smokes.md',
            'limite' => 'PJe 2º grau; a partição por datas deixa períodos pendentes em alvo grande, e o resultado declara QUAIS. Medido NESTE GRAU em 07/11/2026 (Bradesco, 39 buscas, R$ 1,60): 437 processos entregues e 31 janelas de autuação nunca pesquisadas, de 13/01/2007 a 06/11/2026, o buraco começa em 2007, não em 1987 como no 1º grau, porque o acervo recursal é mais novo. 🔴 O corte em 50 ("somente os 50 primeiros") é do PORTAL e vale nos dois graus, então o tamanho em processos é indeclarável pela origem. Recursos podem manter o mesmo CNJ do 1º grau; preservar origem e grau. Outros sistemas não incluídos nesta fonte.',
        ],
        // 🟢 ENTRARAM em 07/11/2026, por decisão do Felipe. Legado SAJ do TJBA: acervo CONGELADO,
        // e é de propósito que ele esteja na DESCOBERTA e fora do acompanhamento. A classe é
        // `FonteAcervoHistorico`, então o `TribunalRouter` já a mantém fora de monitoramento e de
        // `fontesPorDocumento()` (vigilância) — eixos diferentes, e esta config não lê a interface.
        'tjba_saj_primeiro_grau' => [
            // PF provada em 06/11/2026 (3 CPFs, 1 processo cada, documento lido da ficha da própria
            // origem); PJ provado e REPETÍVEL em 07/11 — 5 CNPJs × 2 corridas, 10/10 idênticas,
            // positivos de 24, 3 e 1 processo.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjba/smokes.md',
            'limite' => 'Acervo LEGADO e congelado do SAJ, servido pela API oficial do tribunal. Medido em 07/11/2026: 10 fichas abertas não têm NENHUM movimento em 2025 ou depois, o mais recente é 22/07/2021 e as distribuições vão de 1988 a 2020, serve para ENCONTRAR processo antigo, não para acompanhar. Por isso a fonte está fora do monitoramento e da vigilância, de propósito. ⚠️ Litigante massivo devolve timeout de 45 s, reprodutível por alvo: é teto de volume, não ausência. Uma só resposta da origem carrega 1º e 2º grau, e o positivo declara quantos processos do documento correm em outro sistema do mesmo tribunal. Vazio aqui não é ausência no TJBA: o acervo vivo está em PJe, Projudi e eproc.',
        ],
        'tjba_saj_segundo_grau' => [
            // 🔴 Só PJ, e não é falta de prova: PF é IMPOSSÍVEL neste grau. Medido em 07/11/2026 —
            // 11 fichas SAJSG trazem 12 CNPJs inteiros e ZERO CPF, nem mascarado. Sem o dado no
            // registro o índice `cpfCnpj` não tem o que casar. Contraexemplo que fecha a dúvida de
            // "será que é ausência de recurso?": há parte PF que a própria origem nomeia como RÉ no
            // auto SAJSG `0571769-71.2015.8.05.0001` (lido por número, 50 movimentos, e presente na
            // relação por OAB) e nenhum eixo por pessoa devolve aquele auto para ela.
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjba/smokes.md',
            'limite' => 'Acervo LEGADO e congelado do SAJ recursal, servido pela API oficial. PJ por documento provado em 07/11/2026 (3 processos, repetido). 🔴 Pessoa física NÃO é alcançável neste grau por limitação da origem, não nossa: o SAJ 2º não publica documento de PF em superfície nenhuma (11 fichas conferidas, zero CPF), então não há o que indexar. Serve para encontrar recurso antigo, não para acompanhar, fonte fora do monitoramento e da vigilância, de propósito. ⚠️ Litigante massivo dá timeout; é teto de volume. Vazio aqui não é ausência no TJBA.',
        ],
        // Revalidadas em 16/11/2026 depois do login gov.br humano no Chrome próprio (`:96`): CNPJ de
        // controle (INSS) devolveu relação nos dois graus, com o captcha lido do formulário. A fonte
        // depende de sessão gov.br viva; quando ela cai, `pronta()` vira falso e o tribunal sai do
        // plano sozinho, sem cobrança.
        'tjto_eproc_primeiro_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjto/eproc-smokes.md',
            'limite' => 'eproc 1º grau do TJTO pela consulta pública com gov.br; relação paginada, total em `total_encontrado`. SPROC (histórico) e SEEU não integram esta descoberta. Só CNPJ tem prova.',
        ],
        'tjto_eproc_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjto/eproc-smokes.md',
            'limite' => 'eproc 2º grau do TJTO pela consulta pública com gov.br; relação paginada, total em `total_encontrado`. Só CNPJ tem prova; grau não herda prova do outro.',
        ],
    ],
];
