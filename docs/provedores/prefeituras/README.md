---
status: em-andamento
atualizado: 2026-12-19
owner: OficialData
tags: [provedor, origem, prefeituras]
---

- [x] 19/12/2026 — A pausa da InfoSimples retira da cobertura da CND municipal as cidades exclusivas da revenda. A cobertura direta permanece sujeita ao provedor `prefeitura_municipal` e à configuração de cada cidade. Ver [controle por provedor](../../plataforma/camada-consultas/README.md).

> **Seletor multi-origem:** este diretório descreve fontes que escolhem município, UF ou regional. Não representa um órgão único; contratos locais específicos ficam na instituição correspondente.

# Prefeituras — seletor municipal — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [Tributos Web](tributos-web.md): contrato da certidão de débitos do imóvel (IPTU) pela inscrição, sistema Smarapd/SIL.
- [São Paulo, certidão de IPTU](sp-certidao-imovel.md): formulário anônimo do DUC por SQL, robô com Chrome honesto e dois captchas de imagem (formulário e F5).
- [Belo Horizonte, CNDOnline](pbh-cnd-online.md): certidão de IPTU por índice cadastral, HTTP puro com reCAPTCHA v3 Enterprise.
- [Rio de Janeiro, certidão fiscal e enfitêutica](rio-certidao-fiscal.md): certidão de IPTU por inscrição, HTTP puro com captcha de imagem e espera mínima de envio.
- [Conam, portal do cidadão](conam-cidadao.md): certidão negativa de tributos imobiliários pela inscrição ou pelo código do cadastro (14 prefeituras de SP), HTTP puro, sem captcha na maioria.
- [Cetil, Portal do Cidadão](cetil-cidadao.md): certidão de débitos do imóvel pelo número do cadastro (Araruama, Montes Claros e outras), HTTP puro sem captcha.
- [Campinas, Certidões Web](campinas-certidoes-web.md): certidão de débitos do imóvel pelo código cartográfico, HTTP puro com Cloudflare Turnstile resolvido sem proxy.
- [GRP da Thema](thema-grp.md): certidão negativa do imóvel pela inscrição em Mauá, HTTP puro com captcha de imagem.
- [Vitória, sistema tributário](vitoria-tributario.md): certidão de débitos do imóvel pela inscrição fiscal, HTTP puro sem captcha.
- [São Luís, Sistema Tributário Municipal](sao-luis-stm.md): imóveis pelo CPF/CNPJ (`imoveis_iptu`) e certidão de débitos do imóvel pela inscrição, HTTP puro com ALTCHA resolvido no PHP.
- [Portal SIAT (DSF)](dsf-siat.md): certidão negativa imobiliária pela inscrição em Sorocaba, HTTP puro sem captcha.
- Situação fiscal do imóvel em São Paulo (08/12/2026): pelo robô da certidão anônima, diz SE há débito, sem valores; contrato em [sp-certidao-imovel](sp-certidao-imovel.md#situação-fiscal-do-imóvel-08122026).
- [Prescon, Cidadão Online](prescon.md): situação fiscal do imóvel (IPTU em aberto e dívida ativa, sem fé pública) pela inscrição em Itapecerica da Serra, HTTP puro sem captcha (`situacao_fiscal_imovel`, 07/12/2026).
- [Siap e-Gov (GeoSiap)](siap-egov.md): certidão de débitos do imóvel pela inscrição (Jacareí, Nilópolis, Japeri; São Gonçalo fechada), HTTP puro, captcha de imagem só em São Gonçalo.
- [e-Cidade, certidão do imóvel por matrícula](ecidade-imovel.md): certidão conjunta do imóvel em Niterói, HTTP puro sem captcha.
- [Betha Cidadão Web](betha-cidadao-web.md): certidão negativa de imóvel pela inscrição no servidor único da Betha (69 prefeituras do Sudeste), HTTP puro, relatório assíncrono, sem captcha na maioria.
- [Cobertura e fila do Sudeste](cobertura-iptu.md), **com a seção [Retomada](cobertura-iptu.md#retomada-onde-paramos-e-o-próximo-passo-07122026)**: estado, próximos passos e o método para abrir uma cidade: censo das 500 maiores cidades (sistema de cada prefeitura) e a ordem de abertura por habitantes ganhos por robô.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `webcidadao`, `tributos_web` e o roteador `prefeitura_imovel` (certidão do imóvel; delega a `tributos_web`, `pbh_cnd_online`, `sp_certidao_anonima`, `rio_certidao_fiscal`, `betha_cidadao_web`, `conam_cidadao`, `ecidade_matricula`, `cetil_cidadao`, `campinas_certidoes_web`, `siap_egov`, `dsf_siat`, `vitoria_tributario` e `thema_grp` pelo `sistema` do município).

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Certidão de IPTU do imóvel: estado em 29/11/2026

No ar em produção (`d4aa5707`). Frente de cobertura máxima, Sudeste primeiro (Felipe, 29/11/2026):
fila única por habitantes cobertos ÷ esforço. Chave comercial `cnd_imovel_municipal`, roteador `prefeitura_imovel`.

| Onde | Estado |
|---|---|
| Vitrine (tela) | Card em Registro de imóveis. R$ 4,90 no Gratuito; **ordinária** (gasta cota do plano). Cidade numa lista fechada (`imovel_prefeitura` = chave do mapa `consultas.cnd_imovel_municipal.municipios`) e inscrição do carnê (`inscricao_imobiliaria`). |
| R2 (compra de imóvel) | Campos opcionais de cidade e inscrição; certidão no bloco da prefeitura, PDF anexo, sem acréscimo no preço. Débito ou inscrição não encontrada: amarelo. O item de IPTU sai do checklist só com Negativa. |
| API | `certidao-iptu` (geral, cidade em `imovel_prefeitura`) e `certidao-iptu-{cidade}` (cidade na rota) para cada cidade aberta. Faixa própria + R$ 0,10 do PDF. **Abertas BH, Vila Velha e São Paulo** (29/11/2026), **20 do Betha**, **Rio de Janeiro**, **Niterói**, **2 do Cetil** (Araruama e Montes Claros) e **8 do Conam** (30/11/2026) (`api.cnd_imovel_cidades_provadas`); cidade nova abre com a chave lá, depois da emissão pelo caminho do endpoint. |

| Cidade | Sistema | Estado |
|---|---|---|
| Belo Horizonte/MG | `pbh_cnd_online` | aberta na tela e na API (regular, índice com letra, positiva e autenticação emitidas; prova da API nº 40.226.052) |
| Vila Velha/ES | `tributos_web` | aberta na tela e na API (certidões nº 273801/2026 e 274218/2026) |
| Cariacica/ES | `tributos_web` | fechada (`CND_IMOVEL_CARIACICA_ATIVO`): formulário com CPF/CNPJ do dono; 2 inscrições de leilão sem cadastro em 29/11 |
| Mogi das Cruzes/SP, Itaquaquecetuba/SP, Sertãozinho/SP, Cubatão/SP | `tributos_web` | fechadas (29/11/2026): formulário de Vila Velha com o campo do CPF/CNPJ do dono; "Cadastro de Imobiliário/Contribuinte não localizado" em 2 inscrições de leilão cada, com o campo vazio |
| São Paulo/SP | `sp_certidao_anonima` | aberta na tela, no R2 e na API desde 29/11/2026: robô no nó próprio `rpa-sp-iptu`, emissão pelo alvo do endpoint (nº 0002665489-2026); `CND_IMOVEL_SP_ATIVO` desliga |
| Serra/ES | `tributos_web` | fechada: TLS com cadeia incompleta |
| Rio de Janeiro/RJ | `rio_certidao_fiscal` | aberta na tela, no R2 e na API desde 30/11/2026 (emissão pelo alvo do endpoint nº 00-9.237.760/2026-5, ~R$ 0,03 de captcha); `CND_IMOVEL_RIO_ATIVO` desliga |
| Divinópolis/MG, Ibirité/MG, Atibaia/SP, Varginha/MG, Resende/RJ, Araras/SP, Barbacena/MG, Itaúna/MG, Alfenas/MG, Formiga/MG, Batatais/SP, Lagoa da Prata/MG, Socorro/SP, Santa Fé do Sul/SP, Jardinópolis/SP, Serrana/SP, Cachoeiras de Macacu/RJ (as três últimas pelo código do imóvel), Cláudio/MG, Pinheiral/RJ, Santa Rosa de Viterbo/SP | `betha_cidadao_web` | abertas na tela, no R2 e na API desde 30/11/2026 (emissão pelo alvo do endpoint, R$ 0) |
| Outras 49 do Betha (Ribeirão das Neves, Conselheiro Lafaiete, Pará de Minas…) | `betha_cidadao_web` | fechadas até a emissão pelo alvo do endpoint |
| Montes Claros/MG, Araruama/RJ | `cetil_cidadao` | abertas na tela, no R2 e na API desde 30/11/2026 (emissão pelo alvo do endpoint, R$ 0) |
| Campo Limpo Paulista/SP e mais 4 do Cetil | `cetil_cidadao` | fechadas; Paraíba do Sul devolve PDF em imagem |
| Campinas/SP | `campinas_certidoes_web` | aberta na tela, no R2 e na API desde 01/12/2026 (emissão pelo driver em produção, Turnstile ~US$ 0,001); `CND_IMOVEL_CAMPINAS_ATIVO` desliga |
| Mauá/SP | `thema_grp` | aberta na tela, no R2 e na API desde 01/12/2026 (emissão pelo driver em produção, captcha ~R$ 0,01); `CND_IMOVEL_MAUA_ATIVO` desliga |
| Vitória/ES | `vitoria_tributario` | aberta na tela, no R2 e na API desde 01/12/2026 (emissão pelo driver em produção, R$ 0); pede a inscrição FISCAL; `CND_IMOVEL_VITORIA_ATIVO` desliga |
| Sorocaba/SP | `dsf_siat` | aberta na tela, no R2 e na API desde 01/12/2026 (emissão pelo driver em produção, R$ 0); `CND_IMOVEL_SOROCABA_ATIVO` desliga |
| Jacareí/SP, Nilópolis/RJ, Japeri/RJ | `siap_egov` | abertas na tela, no R2 e na API desde 01/12/2026 (emissão pelo driver em produção, R$ 0) |
| São Gonçalo/RJ | `siap_egov` | fechada: 9 imóveis testados, todos com débito; falta ver uma certidão emitida |
| Niterói/RJ | `ecidade_matricula` | aberta na tela, no R2 e na API desde 30/11/2026 (emissão pelo alvo do endpoint, as três situações, R$ 0) |
| Ferraz de Vasconcelos/SP, Poá/SP, Caieiras/SP, Itapeva/SP, Porto Ferreira/SP, Santa Rita do Passa Quatro/SP, Igaraçu do Tietê/SP, Barra Bonita/SP | `conam_cidadao` | abertas na tela, no R2 e na API desde 30/11/2026 (emissão pelo alvo do endpoint, R$ 0) |
| Outras 6 do Conam (Caçapava, Bebedouro, Embu-Guaçu…) | `conam_cidadao` | fechadas até a emissão pelo alvo do endpoint (falta inscrição pública de prova) |

Custo próprio por emissão: até R$ 0,04 em BH (dois tokens de reCAPTCHA), menos de R$ 0,01 em Vila
Velha (captcha de imagem), ~R$ 0,02 em SP (dois captchas de imagem). A prefeitura não cobra.

### Próximos passos da certidão de IPTU (em ordem)

1. ~~Abrir a API por cidade~~: BH e Vila Velha provadas e abertas em 29/11/2026. Cidade nova segue
   o mesmo rito: emissão pelo alvo do endpoint (`App\Support\Api\CamposDeAlvo` + spec
   `certidao-iptu-{cidade}`), [smokes](smokes.md), chave em `api.cnd_imovel_cidades_provadas`.
1a. **As 5 do Tributos Web com o campo do dono** (Mogi das Cruzes, Itaquaquecetuba, Cariacica,
   Sertãozinho, Cubatão, 1,9 mi hab): hipótese provada em 30/11/2026 e o driver já manda o CPF/CNPJ
   do alvo em `{p}cnpj` (no R2, o vendedor). Falta uma emissão real por cidade com imóvel sem débito
   e dono conhecido; ao abrir, a tela e a doc da API dizem que o documento consultado tem de ser o do
   dono. O JS delas chama `finalizar` com `checkExecRel` direto: medir na primeira emissão.
2. ~~São Paulo~~: aberta em 29/11/2026 no nó próprio `rpa-sp-iptu` (imagem delta,
   [sp-certidao-imovel.md](sp-certidao-imovel.md)). O R2 usa o SQL como inscrição.
3. **Cariacica.** Uma emissão real com inscrição pública de lá (edital de leilão), depois
   `CND_IMOVEL_CARIACICA_ATIVO=true`.
4. ~~Rio de Janeiro~~: aberto em 30/11/2026 ([rio-certidao-fiscal.md](rio-certidao-fiscal.md)).
5. **Betha.** 20 abertas em 30/11/2026 ([betha-cidadao-web.md](betha-cidadao-web.md)). Próximas: as outras
   18 que pedem o código do imóvel (código público em anúncio) e as demais com inscrição pública de edital; Timóteo e Rincão pedem captcha; Ribeirão das Neves fica fechada
   pelo PDF.
5a. **Conam.** Ferraz, Poá, Caieiras, Itapeva, Porto Ferreira, Santa Rita, Igaraçu e Barra Bonita abertas em
   30/11/2026 ([conam-cidadao.md](conam-cidadao.md)); as outras 6 esperam inscrição pública de prova. Praia Grande espera o caminho do reCAPTCHA
   Enterprise.
5e. ~~Campinas~~: aberta em 01/12/2026 ([campinas-certidoes-web.md](campinas-certidoes-web.md)).
5c. ~~Niterói (e-Cidade)~~: aberta em 30/11/2026 ([ecidade-imovel.md](ecidade-imovel.md)).
5d. **Cetil.** Araruama e Montes Claros abertas em 30/11/2026 ([cetil-cidadao.md](cetil-cidadao.md)); as outras 5 esperam número público.
5b. **Próximos sistemas compartilhados:** ordem em [cobertura-iptu.md](cobertura-iptu.md) (censo de 29/11/2026): Fiorilli, E&L, Cetil, e-Cidade.
6. Pequenos, adiados: R2 repetido com outra inscrição devolve o pedido já aberto; `imovel_prefeitura`
   em maiúsculas cai na validação da tela.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.
- [ ] **CND Municipal própria (pedido do Felipe, 2026-10-14).** Hoje sai pela InfoSimples, um endpoint por cidade (`pref/{uf}/{cidade}/cnd`): o mapa versionado tem 72 municípios distintos e 77 grafias/aliases (conferido em 15/10); própria só Piumhi/MG (WebCidadão). Fora disso a fonte fica fora de cobertura. Volume em 30 dias: Betim 2, Rio de Janeiro 2, Belo Horizonte 1, São Bernardo 1, Ribeirão Preto 1. Priorizar sistemas compartilhados por muitas prefeituras (ex.: WebCidadão) antes de cidade a cidade.
- [ ] **Certidão de débitos do imóvel (IPTU) (26 e 27/11/2026).** `cnd_imovel_municipal` roteada por sistema municipal (`prefeitura_imovel`): Tributos Web (Vila Velha, Cariacica), São Paulo (DUC anônimo) e Belo Horizonte (CNDOnline). Fonte aberta em 28/11 para as cidades com emissão real, **Vila Velha e Belo Horizonte**; Cariacica (sem emissão real) e São Paulo (robô sem serviço próprio, prova de SQL inexistente e positiva) seguem `ativo=false`. Vendida avulsa na vitrine desde 28/11 (Registro de imóveis; cidade escolhida numa lista com só as abertas, campo `imovel_prefeitura` = chave do mapa, e inscrição do carnê). API: `certidao-iptu` (geral) e `certidao-iptu-{cidade}` (cidade na rota), fechados até a prova por cidade (`api.cnd_imovel_cidades_provadas`). No R2 (compra de imóvel) desde 28/11: campos opcionais de cidade e inscrição, certidão no bloco da prefeitura e PDF anexo. Contratos em [tributos-web.md](tributos-web.md), [sp-certidao-imovel.md](sp-certidao-imovel.md) e [pbh-cnd-online.md](pbh-cnd-online.md).
- [x] Marca local dos 73 municípios distintos dos dois caminhos, resolvida por cidade + UF no resultado compartilhado; [acervo, precedência e validação](../../produtos/consulta-cnpj/README.md#marcas-oficiais-nas-cnds--15102026). Inventário de imagens não prova disponibilidade ou emissão da CND.

- [x] CTM de São Paulo por CPF ou CNPJ implementada com ativação independente. [Contrato do DUC](sp-certidao-imovel.md).
- [x] Layout da CTM de CNPJ e recusa medidos em documentos arquivados.
- [x] Emissão da CTM pelo robô provada com o CNPJ da casa e São Paulo ligado em produção (17/12/2026). [Ledger](smokes.md).
- [ ] Medir CPF, ausência de cadastro e F5.

## Log

- 17/12/2026: CTM de São Paulo NO AR. Prova paga com o CNPJ da casa (Negativa com PDF, 46 s, ~R$ 0,02 de captcha), `CND_MUNICIPAL_SP_ATIVO=true` e revenda municipal desligada (`CND_MUNICIPAL_INFOSIMPLES_ATIVO=false`); card `cnd_municipal` devolvido ao automático.

- 17/12/2026 — Revisão da CTM pelos comprovantes arquivados, com leitura das ressalvas, recusa por pendências e classificação própria na API.

- 17/12/2026 — CTM compartilha a vaga do IPTU. Revenda municipal pode ser desligada sem retirar as cidades próprias.

- 2026-12-07: API do IPTU publica `documento_oficial` (sem ele não há PDF) e o bloco ganhou `status_consulta`; cliente da API (conta 165) recebia as certidões emitidas sem PDF e o app dele as marcava como não concluídas.
- 2026-12-07: seção de retomada no doc de cobertura (42 cidades, 31,9%; próximos: Tributos Web com o CNPJ da Caixa, São Bernardo, Santo André, Ribeirão Preto).
- 2026-12-01: Mauá aberta (`thema_grp`, GRP da Thema, captcha de imagem); 42 cidades, 28,3 mi, 31,9% do Sudeste.
- 2026-12-01: Vitória aberta (`vitoria_tributario`, inscrição fiscal, sem captcha); 41 cidades, 27,9 mi, 31,4% do Sudeste.
- 2026-12-01: Sorocaba aberta (`dsf_siat`, portal SIAT da DSF, sem captcha); 40 cidades, 27,6 mi, 31,0% do Sudeste.
- 2026-12-01: Siap e-Gov (`siap_egov`): Jacareí, Nilópolis e Japeri abertas; 39 cidades, 26,8 mi, 30,1% do Sudeste.
- 2026-12-01: Campinas aberta (`campinas_certidoes_web`, código cartográfico, Turnstile sem proxy); 36 cidades, 26,3 mi, 29,5% do Sudeste.
- 2026-11-30: Conam ganha driver (`conam_cidadao`, HTTP puro, sem captcha em 14 das 16 cidades); 14 cidades no mapa, fechadas até a emissão pelo alvo do endpoint.
- 2026-11-30: Conam abre Ferraz de Vasconcelos, Poá e Caieiras (emissão pelo alvo do endpoint, R$ 0).
- 2026-11-30: Tributos Web: provado que Mogi, Cariacica e as outras 3 da variante acham o imóvel pelo par inscrição + CPF/CNPJ do dono; o driver passa a mandar o documento do alvo. Seguem fechadas até emissão real.
- 2026-11-30: Conam abre Itapeva (pelo código do cadastro). Sondados sem abrir: Fiorilli, Guarulhos e E&L ([cobertura](cobertura-iptu.md)).
- 2026-11-30: Cetil ganha driver (`cetil_cidadao`, HTTP puro, sem captcha), 7 cidades no mapa, fechadas.
- 2026-11-30: Montes Claros (Cetil) aberta; 35 cidades, 25,1 mi.
- 2026-11-30: Araruama (Cetil) aberta; lista avisa "matrícula do IPTU" (Niterói) e "número do cadastro" (Cetil); 34 cidades, 24,7 mi.
- 2026-11-30: Niterói aberta na tela, no R2 e na API; 33 cidades, 24,5 mi.
- 2026-11-30: Niterói ganha driver (`ecidade_matricula`, HTTP puro, sem captcha), fechado até a emissão pelo alvo do endpoint.
- 2026-11-30: Barra Bonita (Conam), Cláudio, Pinheiral e Santa Rosa de Viterbo (Betha) abertas; 32 cidades, 24,0 mi.
- 2026-11-30: Porto Ferreira, Santa Rita do Passa Quatro e Igaraçu do Tietê abertas (Conam, positivas).
- 2026-11-30: Jardinópolis, Serrana e Cachoeiras de Macacu abertas pelo código do imóvel (4ª prova do Betha), 17 no ar; lista e API avisam "código do imóvel".
- 2026-11-30: Lagoa da Prata, Socorro e Santa Fé do Sul abertas (3ª prova do Betha), 14 no ar; driver aceita o código do imóvel.
- 2026-11-30: Divinópolis e Varginha abertas (2ª prova do Betha); 11 cidades do Betha no ar.
- 2026-11-30: 9 cidades do Betha abertas na tela, no R2 e na API (Ibirité, Atibaia, Resende, Araras, Barbacena, Itaúna, Alfenas, Formiga, Batatais), com emissão pelo alvo do endpoint, R$ 0.
- 2026-11-30: Betha Cidadão Web ganha driver (`betha_cidadao_web`, HTTP puro, relatório assíncrono, sem captcha em 66 das 69 entidades com a certidão); 69 cidades no mapa, fechadas até a emissão pelo alvo do endpoint.
- 2026-11-30: Rio de Janeiro ganha driver próprio (`rio_certidao_fiscal`, HTTP puro, 2Captcha, espera mínima de 10 s, PDF com a chancela); fechado até a emissão pelo alvo do endpoint.
- 2026-11-30: Rio aberto na tela, no R2 e na API (Negativa nº 00-9.237.760/2026-5 pelo alvo do endpoint); portal em manutenção vira `retry` com frase própria.
- 2026-11-29: São Paulo aberta na tela, no R2 e na API (`certidao-iptu-sao-paulo`), pelo nó `rpa-sp-iptu`; prova pelo alvo do endpoint, negativa nº 0002665489-2026.
- 2026-11-29: robô de SP ganha serviço próprio (`rpa-sp-iptu`, imagem delta) e rota no `RpaClient`; SP segue fechada até a prova pelo alvo do endpoint.
- 2026-11-29: censo das 500 maiores cidades do Sudeste e fila de cobertura em [cobertura-iptu.md](cobertura-iptu.md).
- 2026-11-29: API da certidão de IPTU aberta para BH e Vila Velha (prova pelo alvo do endpoint, negativas nº 40.226.052 e 274218/2026). Mogi das Cruzes, Itaquaquecetuba, Sertãozinho e Cubatão entram no mapa fechadas: o formulário pede o CPF/CNPJ do dono.

- 2026-11-29: `cnd_imovel_municipal` passa a ser ORDINÁRIA (`planos.ordinarias`): gasta cota do plano. Custo próprio até R$ 0,04 por emissão (BH, dois tokens; Vila Velha menos de R$ 0,01), dentro da `planos.reserva_ordinaria` (R$ 0,05). Decisão do Felipe.

- 2026-11-28: certidão de IPTU do imóvel na vitrine (Registro de imóveis), R$ 4,90, cidade por lista fechada (`imovel_prefeitura`) e inscrição do carnê; cidade fechada é recusada na validação, antes de cobrar.

- 2026-11-28: `cnd_imovel_municipal` aberta (gate em `advocacia.fontes_publicas_liberadas`) para Vila Velha e Belo Horizonte, as cidades com emissão real; Cariacica passa a `ativo=false` até a sua. PR #32 no ar (Laravel); o robô de SP não entrou no `rpa-1` de propósito.

- 2026-11-27: certidão do imóvel roteada por sistema municipal (`prefeitura_imovel`), com drivers novos de São Paulo (DUC anônimo, robô) e Belo Horizonte (CNDOnline), os dois desligados até as provas da fase 2. Emissões reais de medição em SP e BH; PR #32.
- 2026-11-26 — `cnd_imovel_municipal` a R$ 4,90 no Gratuito (decisão do Felipe), via `advocacia.precos`; a tela mostrava R$ 2,99 pela categoria `simples`. Fonte segue desligada.
- 2026-11-26 — Tributos Web (Smarapd/SIL): provider `tributos_web` e fonte `cnd_imovel_municipal` (certidão do imóvel pela inscrição), desligada; pedido sem login e captcha de imagem medidos em Vila Velha.
- 2026-10-15 — Marcas municipais nos resultados, com procedência/resolução/hash no acervo e revisão desktop/celular claro/escuro; corrigida a contagem de municípios versus aliases. Sem consulta fiscal externa ou alteração do contrato/conector; registro no ledger.
- 2026-10-14 — Pendência registrada: CND Municipal própria, começando por sistemas compartilhados.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
