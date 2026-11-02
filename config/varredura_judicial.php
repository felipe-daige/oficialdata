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
        'tjal_eproc_primeiro_grau' => 'Fonte recém-criada e FECHADA: o balanceador do TJAL devolve 403 em todo caminho para o nosso egresso (medido em 02/11/2026, enquanto o TJAC responde 200 do mesmo egresso). Abrir exige prova pela saída residencial, gate `EPROC_TJAL_1G_HABILITADO` e liberação da chave. Enquanto isso, o acervo eproc de Alagoas não entra na varredura.',
        'tjal_eproc_segundo_grau' => 'Mesmo caso do 1º grau: fonte fechada por 403 do balanceador contra o nosso egresso, sem prova própria do grau. Grau não herda prova do outro.',
        'tjba_saj_primeiro_grau' => 'Legado: leitura por número e OAB comprovada; controles CNPJ examinados deram vazio ou timeout. Falta positivo documental no grau.',
        'tjba_saj_segundo_grau' => 'Legado: positivo por número não comprova descoberta por CNPJ; localizar controle documental positivo e declarar acervo congelado.',
        'tjms_esaj_primeiro_grau' => 'Primeiro grau e-SAJ tem contrato de captcha distinto; conferir implementação atual, prova CNPJ e gates próprios, sem herdar a prova do segundo grau.',
        'tjsp_eproc_distribuicao' => 'Complemento nominal: índice temporal de distribuições, sem confirmação por CNPJ; revisar homônimos.',
        'tjms_eproc_segundo_grau' => 'Controles CNPJ examinados retornaram vazio; falta positivo documental neste grau.',
        'tjto_eproc_primeiro_grau' => 'Positivo CNPJ registrado; gate indisponível no censo atual. Revalidar sessão e catálogo antes de incluir.',
        'tjto_eproc_segundo_grau' => 'Positivo CNPJ e página 2 registrados; gate indisponível no censo atual. Revalidar sessão e catálogo.',
        'tjrs_eproc_primeiro_grau' => 'Acesso bloqueado e gate desligado no censo; concluir transporte e prova positiva CNPJ.',
        'tjrs_eproc_segundo_grau' => 'Acesso bloqueado e gate desligado no censo; concluir transporte e prova positiva CNPJ.',
        'cnj_seeu_processos' => 'Fonte indisponível; acesso por número não valida descoberta por documento ou cobertura criminal nacional.',
        'tjsp_primeiro_grau' => 'Revenda do acervo com caminho próprio; não duplicar cobrança com a fonte e-SAJ correspondente.',
        'tjsp_segundo_grau' => 'Revenda do acervo com caminho próprio; não duplicar cobrança com a fonte e-SAJ correspondente.',
        'tjrj_eproc_processos' => 'Revenda em manutenção, substituída por fontes próprias por grau; não somar como novo acervo.',
        'tjba_carteira_cnpj' => 'Descoberta derivada de certidão: compor como complemento independente, sem usar negativa para interromper buscas.',
        'tjba_carteira_falencias_cnpj' => 'Recorte de falências derivado de certidão; complemento separado, sem promessa de carteira processual integral.',
        'tjba_projudi_primeiro_grau' => 'Positivo nominal não comprova vínculo pelo CNPJ; confirmar identidade e busca documental antes da seleção automática.',
        'tjto_sproc_historico' => 'Histórico cível com busca nominal e conferência de CNPJ; requer nome e tratamento de numeração antiga, como complemento.',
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
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjmg/smokes.md',
            'limite' => 'eproc 2º grau; teto de 1.000 registros. A prova deste acervo não comprova os demais sistemas ou processos restritos.',
        ],
        'trf6_eproc_processos' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/trf6/eproc-smokes.md',
            'limite' => 'eproc 1º grau; relação pública com limites próprios. Não abrange automaticamente legado físico ou outros sistemas da região.',
        ],
        'tjba_eproc_primeiro_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjba/smokes.md',
            'limite' => 'Piloto de competência delegada previdenciária nas varas de Santo Antônio de Jesus; não representa o acervo estadual completo. Recursos seguem ao TRF1.',
        ],
        'tjsp_esaj_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjsp/smokes.md',
            'limite' => 'Acervo e-SAJ 1º grau; limites e paginação próprios do portal. Descoberta no eproc e processos restritos não estão incluídos nesta fonte.',
        ],
        'tjsp_esaj_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjsp/smokes.md',
            'limite' => 'Acervo e-SAJ 2º grau; páginas adicionais sob demanda. Descoberta no eproc e processos restritos não estão incluídos nesta fonte.',
        ],
        'tjdft_pje_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjdft/smokes.md',
            'limite' => 'PJe público 1º grau; teto por busca e janelas de data podem deixar períodos pendentes. Participação da parte depende dos dados disponíveis na origem. Positivo por CPF medido em 02/11/2026, em laço fechado: a busca devolveu o mesmo auto publicado no DJEN. O 2º grau deu vazio com o mesmo CPF e segue fora de PF.',
        ],
        'tjdft_pje_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjdft/smokes.md',
            'limite' => 'PJe público 2º grau; teto por busca e períodos pendentes declarados. Recursos podem manter o mesmo CNJ do 1º grau; preservar origem e grau.',
        ],
        'tjpr_projudi_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjpr/scmpp-smokes.md',
            'limite' => 'Projudi público 1º grau; páginas adicionais sob demanda. Relação sem movimentações; disponibilidade depende do captcha. Positivo por CPF medido em 02/11/2026: origem declarou 46 autos e entregou 20 na página 1 — relação PF grande cai na paginação paga, como a de CNPJ.',
        ],
        'tjpr_projudi_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjpr/scmpp-smokes.md',
            'limite' => 'Projudi público 2º grau; páginas adicionais sob demanda. Relação sem movimentações; disponibilidade depende do captcha. Positivo por CPF medido em 02/11/2026: 40 declarados, 20 na página 1.',
        ],
        'trf4_processos_primeiro_grau' => [
            // CPF entrou em 02/11/2026 em laço fechado: o auto devolvido é o mesmo que o DJEN
            // publicou para a parte, em vara federal de SC. O 2º grau deu vazio e ficou fora.
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/trf4/consulta-smokes.md',
            'limite' => 'Consulta unificada: eproc do RS; PR/SC somente legado por CNPJ. Numeração antiga não entra no acervo; relação pode ser cortada pelo limite de armazenamento. Positivo por CPF medido em 02/11/2026 (1 auto de Juizado Especial Federal em SC, o mesmo publicado no DJEN).',
        ],
        'trf4_processos_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/trf4/consulta-smokes.md',
            'limite' => 'Consulta unificada do TRF4, 2º grau; relação pode ser cortada pelo limite de armazenamento, sem oferta automática de continuação.',
        ],
        'tjrj_eproc_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjrj/smokes.md',
            'limite' => 'eproc 1º grau; teto de 1.000 registros. O sistema antigo DCP não está incluído nesta busca por CNPJ. Positivo por CPF medido em 02/11/2026: duas execuções fiscais. O 2º grau deu vazio com o mesmo CPF e segue fora de PF.',
        ],
        'tjrj_eproc_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjrj/smokes.md',
            'limite' => 'eproc 2º grau; teto de 1.000 registros. O acervo antigo eJUD não está incluído nesta busca por CNPJ.',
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
            'evidencia' => 'docs/provedores/tjce/smokes.md',
            'limite' => 'Acervo e-SAJ do TJCE; paginação sob demanda. Medido em 02/11/2026: o 1º grau do tribunal tem um segundo acervo no PJe, que esta busca por documento NÃO alcança (lá a leitura é só por número) — processo novo de Fortaleza pode estar nele. Vazio aqui não significa ausência no tribunal.',
        ],
        'tjce_esaj_segundo_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjce/smokes.md',
            'limite' => 'Acervo e-SAJ; paginação sob demanda. Outros sistemas e processos restritos não estão incluídos nesta fonte. Positivo por CPF medido em 02/11/2026: 1 auto. O 1º grau deu vazio em dois alvos e segue fora de PF.',
        ],
        'tjac_esaj_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjac/smokes.md',
            'limite' => 'Acervo e-SAJ; paginação sob demanda. Outros sistemas e processos restritos não estão incluídos nesta fonte. Positivo por CPF medido em 02/11/2026, em laço fechado: o auto devolvido é o mesmo publicado no DJEN. O 2º grau deu vazio e segue fora de PF.',
        ],
        'tjac_esaj_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjac/smokes.md',
            'limite' => 'Acervo e-SAJ; paginação sob demanda. Outros sistemas e processos restritos não estão incluídos nesta fonte.',
        ],
        // 🔴 MEDIDO em 02/11/2026: o e-SAJ do TJAM responde pela origem 0001 (Fórum de Manaus) e
        // não pelas demais. Leitura por número: 0001 reconhecido 2/2 (uma em segredo de justiça, o
        // que também prova presença na base); origem 1000 em 0/4 e comarcas do interior em 0/2.
        // Numa amostra de 300 publicações recentes do tribunal no DJEN, só 9,3% são origem 0001.
        // O tribunal não tem fonte PJe nossa, então o resto do acervo não é alcançável por caminho
        // nenhum — nem por documento, nem por número. Vale para CNPJ, que é o que se vende hoje.
        'tjam_esaj_primeiro_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjam/smokes.md',
            'limite' => 'Acervo e-SAJ do TJAM, que responde pela origem 0001 (Fórum de Manaus). Medido em 02/11/2026: processos de origem 1000 e de comarcas do interior NÃO estão nesta base, e o tribunal não tem fonte PJe nossa — numa amostra de 300 publicações recentes, apenas 9,3% caem na origem coberta. Vazio aqui não significa ausência no tribunal. Paginação sob demanda.',
        ],
        'tjam_esaj_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjam/smokes.md',
            'limite' => 'Acervo e-SAJ do TJAM, 2º grau; paginação sob demanda. A restrição de base medida no 1º grau em 02/11/2026 recomenda cautela igual aqui: vazio não é prova de ausência no tribunal.',
        ],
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
        'tjmt_processos' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjmt/smokes.md',
            'limite' => 'Consulta unificada PJe/Apolo/Projudi; paginação e registros restritos podem deixar a relação parcial.',
        ],
        'trf1_pje_processos' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/trf1/smokes.md',
            'limite' => 'PJe; acervo físico excluído. Teto diário e tempo de resposta podem deixar períodos pendentes.',
        ],
        'tjac_eproc_primeiro_grau' => [
            'pessoas' => ['PF', 'PJ'],
            'evidencia' => 'docs/provedores/tjac/eproc-smokes.md',
            'limite' => 'eproc 1º grau; teto de 1.000 registros. Acervo e-SAJ não incluído nesta fonte. Positivo por CPF medido em 02/11/2026: 2 autos.',
        ],
        'tjac_eproc_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjac/eproc-smokes.md',
            'limite' => 'eproc 2º grau; positivo CNPJ registrado. Não equivale a todos os acervos do tribunal.',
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
            'evidencia' => 'docs/provedores/trf6/eproc-smokes.md',
            'limite' => 'eproc 2º grau; teto de 1.000 registros. A prova deste grau não valida automaticamente o primeiro.',
        ],
        'tjba_pje_primeiro_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjba/smokes.md',
            'limite' => 'PJe 1º grau; partição por datas pode deixar períodos pendentes. Outros sistemas não incluídos nesta fonte.',
        ],
        'tjba_pje_segundo_grau' => [
            'pessoas' => ['PJ'],
            'evidencia' => 'docs/provedores/tjba/smokes.md',
            'limite' => 'PJe 2º grau; partição por datas pode deixar períodos pendentes. Outros sistemas não incluídos nesta fonte.',
        ],
    ],
];
