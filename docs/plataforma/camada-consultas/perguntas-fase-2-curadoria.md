---
status: pendente
atualizado: 2026-11-26
owner: Felipe / Claude
tags: [consultas, catalogo, perguntas, pautas, assistente, relatorios, kits]
---

# Perguntas — fase 2: curadoria do catálogo inteiro, pautas por intenção e autoconsciência

> **Nada construído.** Este documento é a CURADORIA proposta, para o Felipe corrigir antes de
> virar plano. A fase 1 (tribunais + integridade) está especificada em
> [catálogo por pergunta](catalogo-por-pergunta.md); as Tasks 1 e 2 do
> [plano de 08/11](../../superpowers/plans/2026-11-08-catalogo-por-pergunta-fase-1.md) já estão na
> working tree (`CatalogoPerguntas`, `ResumoPergunta`, com testes), as 3 a 7 não.

## 1. Por que a fase 2 existe, e o que mudou de escopo

O spec da fase 1 deixou certidões, imóveis, passivo, ambiental, rural, societária, crédito e pessoa
física **fora** (§10.4). Em 10/11/2026 o Felipe pediu duas coisas que ampliam o alvo:

1. **Escopo largo.** *"as pessoas vem perguntar de tudo quanto é coisa"* — a camada tem de cobrir o
   catálogo inteiro, não só a diligência de pessoa.
2. **Autoconsciência.** *"deve ser bem autoconsciente do que o sistema pode entregar"* — a camada
   tem de saber dizer **o que não entrega**, com a mesma precisão com que diz o que entrega.

O gatilho foi uma conversa real com o assistente (conversas 8 e 9, 09–10/11/2026): pedido de
diligência de futuro sócio, e a resposta recomendou a Certidão Correcional da CGU. Todas as fontes
certas existiam e estavam disponíveis (`pesquisa_previa_bens`, `investigativa_cpf`,
`participacao_societaria`, `renda_presumida`, `cadastro_quod`, `credito_score_pf`). O assistente lê
`CatalogoFontesAvulsas::grupos()`, que organiza por **procedência do dado**, e escolheu os dois
grupos maiores (`judicial`, 68 disponíveis; `integridade`, 16) porque tamanho foi o único sinal que
ele tinha.

## 2. Quatro listas respondem hoje "o que consultar", e já divergem

| Onde | O que declara | Quem lê | Estado |
|---|---|---|---|
| `config/relatorios.php:139` (R1), `:65` (R4), `:41` (R3), `:95` (R2) | `identificacao`/`federais`/`dividas`/`sancoes` + mapa `tj` por UF | R1, R2, R3, R4 | **melhor curadoria do sistema**; o R1 de PF já traz `investigativa_cpf` + `participacao_societaria` |
| `consulta_kits.fontes` (banco, 15 linhas, admin em `/app/admin/kits`) | pacote precificado | cards de kit em `/consultas` | desatualizada: "Kit Due Diligence" (17 fontes) é só certidão e sanção |
| `config/advocacia.php:8685` `grupos` | 12 grupos por procedência | chips de `/consultas` ("Explore por assunto"), PDFs comerciais, panorama do assistente | vivo, e é o eixo errado para intenção |
| `advocacia.perguntas_compostas:8659` + prefixo da chave | 24 perguntas (21 tribunais + 3 compostas) | **ninguém ainda** | fase 1, Tasks 1–2 construídas |

Cobertura medida em 10/11/2026: as 24 perguntas cobrem **67 de 230** fontes de PF. O grupo
`judicial` — **89 fontes de PF, todas as certidões de tribunal** — não tem **nenhuma** pergunta.

## 3. Princípios desta curadoria

1. **Pergunta = o que o cliente quer saber**, na frase dele. Nunca o órgão, o sistema ou o provedor.
2. **Uma fonte pode responder N perguntas.** `cadastro_quod` serve `quem_e` e `como_paga`.
   🔴 Mudança necessária: `CatalogoPerguntas::daFonte()` hoje devolve a primeira e assume 1:1.
3. **A seleção final é união**, deduplicada por `(fonte, alvo)` — marcar duas perguntas que
   compartilham uma fonte não cobra duas vezes.
4. **Pergunta sem fonte disponível continua existindo.** Ela declara "existe e não entrega agora" e
   passa a ser o sinal de demanda: mostra qual integração vale construir primeiro.
5. **Cobertura declarada por pergunta:** nacional · só certas UFs · não entrega hoje.
6. **O que não existe é dito, não improvisado** (§5).
7. **Fonte caro não vem marcada.** O campo `padrao` já existe para isso — `pesquisa_previa_bens`
   entra nas perguntas de patrimônio mas fora do padrão (emolumento por UF, varia 16×).

## 4. As perguntas

Legenda de cobertura: 🟢 nacional · 🟡 só certas UFs · 🔴 não entrega hoje.

### A. Quem é, onde está

| chave | texto | fontes | cob. |
|---|---|---|---|
`quem_e` | Quem é esta pessoa/empresa? | `cadastro_pf` · `cadastro` · `cadastro_quod` · `investigativa_cpf` · `participacao_societaria` · `renda_presumida` | 🟢
`achar_cpf` | Qual o CPF desta pessoa, a partir do nome? | `busca_cpf_por_nome` | 🟢
`onde_esta` | Onde mora, com quem se relaciona e como falar com ela? | `investigativa_cpf` · `titular_telefone` · `titular_email` · `pesquisa_previa_bens` (fora do padrão) | 🟢
`contato_da_empresa` (PJ, 26/11/2026) | Qual o e-mail e o telefone que a empresa declarou à Receita? | `cadastro` | 🟢
`esta_vivo` | Esta pessoa faleceu? | `cadastro_pf` (devolve `falecido` e `ano_obito`) · `obito_registro` · `certidao_obito` | 🟢
`ficha_criminal` | Tem antecedentes criminais ou mandado de prisão em aberto? | `antecedentes_pf` · `mandado_prisao` · `antecedentes_sp` (manutenção) | 🟢

### B. Dinheiro

| chave | texto | fontes | cob. |
|---|---|---|---|
`como_paga` | Paga em dia? Qual o score e há negativação? | `credito_score_pf` · `credito_score_pj` · `cadastro_quod` | 🟢
`capacidade_de_pagar` | Esta pessoa tem como pagar? | `renda_presumida` · `credito_score_pf` · `pesquisa_previa_bens` · `spu_dados_imoveis` · `participacao_societaria` | 🟢
`protestos` | Há títulos protestados no nome? | `protestos_resumo` → `protestos` · `cenprot_sp_protestos` (indisponível) | 🟢
`deve_ao_poder_publico` | Deve à União ou está em dívida ativa federal? | `pgfn_devedores` · `cadin_nacional` · `cnd_federal` · `cndt` · `crf_fgts` | 🟢
`cnd_estadual_municipal` | Está regular com o estado e o município? | `cnd_estadual` · `cnd_municipal` — as 17 `cnd-estadual-«uf»` são slugs de ENDPOINT da API, não chaves de fonte (conferido no catálogo em 10/11/2026) | 🟡
`deve_em_sp` | Há dívida ativa, CADIN ou multa em São Paulo? | `pge_sp_divida_ativa` · `pge_sp_cndt` · `sefaz_sp_cadin` · `pref_sp_cadin` · `pref_sp_multas_unai` | 🟡 SP
`deve_em_mg` | Há dívida ativa ou CADIN em Minas? | `sefaz_mg_cadin` · `sefaz_mg_protesto` | 🟡 MG
`passivo_trabalhista` | Há passivo trabalhista ou trabalho escravo? | `cndt` · `sit_trabalho_escravo` · `mte_certidao_debitos` (indisponível) | 🟢

### C. O que tem no nome

| chave | texto | fontes | cob. |
|---|---|---|---|
`empresas_do_socio` | De quais empresas esta pessoa é sócia? | `participacao_societaria` · `jucesp_nire_socio` | 🟢
`socios_da_empresa` | Quem são os sócios desta empresa? | `cadastro` (QSA) · `jucesp_completa` | 🟢
`vida_da_empresa` | Qual o histórico societário, e quem assinou o quê? | `jucesp_completa` · `jucesp_simplificada` · `jucesp_documentos` · `jucesp_documento` | 🟡 SP — **só a JUCESP está integrada** |
`cadastro_fiscal_empresa` | A empresa está ativa e com as inscrições em ordem? | `cadastro` · `sintegra` · `pref_sp_ccm` · `jucesp_simplificada` | 🟢
`imoveis_no_nome` | Quais imóveis estão registrados no nome? | `pesquisa_previa_bens` · `spu_dados_imoveis` · `investigativa_cpf` | 🟡 por UF
`veiculos_no_nome` | Há veículos no nome desta pessoa? | `historico_veicular` | 🔴 manutenção
`de_quem_e_a_placa` | De quem é este veículo? | `confirmacao_veicular` — **exige a placa** | 🟢
`marcas` | Há marcas registradas no nome? | `inpi_marcas_titular` | 🔴 indisponível
`dinheiro_esquecido` | Há valores a receber em bancos no nome? | `bcb_valores_receber` | 🟢

### D. Um imóvel específico

| chave | texto | fontes | cob. |
|---|---|---|---|
`ler_matricula` | O que diz a matrícula deste imóvel? | `registradores_matricula` · `registradores_certidao` (inteiro teor) · `spu_certidao_imoveis` | 🟢
`imovel_quanto_vale` | Quanto vale este imóvel para a prefeitura? | `pref_sp_valor_referencia` | 🟡 SP
`imovel_sp_restricoes` | Este imóvel em SP tem restrição urbanística? | `geosampa_tombamento` · `geosampa_desapropriacao` · `geosampa_melhoramento_viario` · `geosampa_metro_cptm` · `geosampa_geotecnico` · `geosampa_imovel_notificado` | 🟡 SP capital
`imovel_rural` | Este imóvel rural está regular no CAR e no cadastro de terras? | `car_imovel` · `car_demonstrativo` · `cafir_imovel` · `sncr_ccir` · `sigef_parcelas` | 🟢
`obra_regular` | A obra está regular no CNO? | `cnd_obra` | 🔴 manutenção

### E. Ambiental — o corte é alvo × imóvel

| chave | texto | fontes | cob. |
|---|---|---|---|
`passivo_ambiental_do_alvo` | Há autuação, embargo ou débito ambiental contra ele? | `ibama_embargos` · `ibama_debitos` · `ibama_regularidade` · `ibama_autuacoes` · `cetesb_cnd` · `svma_certidao_ambiental` · `certidao_florestal_mg` · `siam_processos` | 🟢 federal · 🟡 SP/MG
`restricao_ambiental_do_imovel` | O terreno tem passivo ou restrição ambiental? | `cetesb_areas_contaminadas` · `geosampa_areas_contaminadas` · `geosampa_tca` · `geosampa_vegetacao_significativa` | 🟡 SP

### F. Justiça e reputação

| chave | texto | fontes | cob. |
|---|---|---|---|
`processos_«tribunal»` | Há processos contra ele no «tribunal»? | automáticas pelo prefixo da chave | **já existem** (21) |
`certidoes_«tribunal»_«materia»` | Há ação cível/criminal/falimentar distribuída contra ele no «tribunal»? | automáticas, por tribunal × matéria, como o mapa `tj` do R1 já separa | 🔴 **o vazio: 89 fontes de PF, 101 de catálogo** |
`processos_administrativos` | Há inquérito ou processo administrativo? | composta, já escrita | **já existe** |
`sancoes_impedimentos` | Tem sanção, impedimento ou contas irregulares? | composta, já escrita (16 fontes) | **já existe** |
`risco_internacional` | Aparece em lista internacional ou offshore? | `ofac_sancoes` · `onu_sancoes` · `icij_offshore_leaks` | **já existe** |
`agente_publico` | É ou foi servidor público, e foi punido? | `ceaf` · `cgu_cnc_agente_publico` | 🟢
`falencia` | Está em recuperação judicial ou falência? | `falencias` · as `certidao_*_falencia` do tribunal | 🟡 por UF

## 5. Autoconsciência — o que o sistema NÃO responde

Pedido do Felipe em 10/11/2026. Isto existe para o assistente **dizer que não temos**, em vez de
oferecer o parecido como se fosse igual. Cada linha: o que o cliente pede · o que temos de mais
perto · o que dizer.

| O cliente pede | O que temos | O que dizer |
|---|---|---|
Serasa, SPC, Boa Vista | bureau **Quod** (`credito_score_pf`, `cadastro_quod`) | score e negativação vêm da Quod; não consultamos Serasa nem SPC |
conta bancária, saldo, extrato | nada | conta bancária, saldo e extrato não existem por via oficial consultável, então não conseguimos obter essa informação |
dívida de condomínio, aluguel atrasado | nada | não há base pública; só aparece se virou processo |
imóveis em todos os estados de uma vez | `pesquisa_previa_bens` **por UF**, emolumento próprio por UF | é estado por estado, cada um com seu emolumento |
veículo pelo nome/CPF | — **não vira linha própria**: a pergunta `veiculos_no_nome` da §C já é esta, com `historico_veicular` em manutenção; a frase vive na `resposta` dela (medido em 10/11/2026, na execução da Task 4) | hoje só pela placa |
processo em segredo de justiça | nada | a origem não publica; ausência não prova inexistência |
INSS, benefício, CadÚnico | nada | benefício do INSS e CadÚnico ainda não estão integrados ao sistema, então não conseguimos consultar |
junta comercial fora de SP | só JUCESP | histórico societário hoje só em São Paulo |
certidão de casamento ou nascimento | só óbito (`obito_registro`, `certidao_obito`) | registro civil hoje só óbito |
antecedentes estaduais | só `antecedentes_sp`, em manutenção | federal (PF) entrega; estadual, não |
bens no exterior | `icij_offshore_leaks` (vazamento, não registro) | é vazamento jornalístico, não registro oficial |
CND municipal de qualquer cidade | os municípios integrados | a CND municipal depende da cidade: só emitimos nos municípios integrados, então confira se a cidade está atendida antes de contar com a certidão |
e-mail ou telefone de funcionário ou de um setor (`contato_por_setor`, PJ, 26/11/2026) | o contato declarado à Receita no CNPJ (`cadastro`) | contato de funcionário ou de setor não existe em fonte oficial; o cadastro do CNPJ traz o e-mail e o telefone que a empresa declarou à Receita |

🔴 Regra dura, igual à do catálogo de fontes: **base não consultada nunca vira "nada consta"**. Vale
para a pergunta inteira — pergunta 🔴 declara que não entrega, e não some da tela.

## 6. Pautas — intenção → perguntas

A pauta aponta para **perguntas**, nunca para chaves de fonte. É o que faz o catálogo crescer sem
trabalho manual: fonte nova declara a pergunta que responde, a pergunta já está na pauta.

| pauta | perguntas, na ordem |
|---|---|
**Futuro sócio** | `quem_e` · `onde_esta` · `empresas_do_socio` · `imoveis_no_nome` · `como_paga` · `capacidade_de_pagar` · `protestos` · `deve_ao_poder_publico` · `ficha_criminal` · `certidoes_trf_geral` · `certidoes_trf_criminal` · `certidoes_stj_geral` · `certidoes_trt_trabalhista` · `certidoes_«uf»_civel` · `certidoes_«uf»_criminal` · `processos_«uf»` · `processos_administrativos` · `sancoes_impedimentos`
**Execução / parte contrária** | `imoveis_no_nome` · `veiculos_no_nome` · `dinheiro_esquecido` · `empresas_do_socio` · `protestos` · `deve_ao_poder_publico` · `falencia` · `processos_«uf»`
**Locatário** | `quem_e` · `como_paga` · `capacidade_de_pagar` · `protestos` · `deve_ao_poder_publico` · `certidoes_«uf»_civel` · `processos_«uf»`
**Vendedor de imóvel** | `quem_e` · `ler_matricula` · `imoveis_no_nome` · `deve_ao_poder_publico` · `protestos` · `falencia` · `imovel_sp_restricoes` · `certidoes_«uf»_civel` · `processos_«uf»`
**Fornecedor / licitação** | `cadastro_fiscal_empresa` · `deve_ao_poder_publico` · `cnd_estadual_municipal` · `passivo_trabalhista` · `sancoes_impedimentos` · `risco_internacional` · `falencia` · `processos_«uf»`
**Imóvel rural** | `imovel_rural` · `ler_matricula` · `passivo_ambiental_do_alvo` · `imoveis_no_nome`
**Localizar pessoa** | `achar_cpf` · `onde_esta` · `esta_vivo` · `imoveis_no_nome`
**Processos e ações contra alguém** | `processos_«uf»` · `certidoes_«uf»_civel` · `certidoes_«uf»_criminal` · `certidoes_trf_geral` · `certidoes_trf_criminal` · `certidoes_stj_geral` · `certidoes_trt_trabalhista` · `ficha_criminal` · `processos_administrativos` · `falencia`
**Contato da empresa** (PJ) | `contato_da_empresa` · `socios_da_empresa` · `contato_por_setor`

`dinheiro_esquecido` aparece **só** em execução — valor a receber é penhorável ali e irrelevante na
avaliação de um sócio. Correção do Felipe em 10/11/2026, e é o caso que justifica pergunta separada.

## 7. Onde isto mora, e por que editável

Decisão pedida pelo Felipe em 10/11/2026: *"precisa ser algo reutilizável e editável porque no
futuro vou editar kits e consultas"*.

| Camada | Onde | Quem edita |
|---|---|---|
`perguntas` de tribunal e certidão | derivadas do prefixo da chave, como na fase 1 | ninguém — tribunal novo gera pergunta sozinho |
`perguntas` nomeadas (as de §4) | tabela no banco, tela admin no molde de `AdminKitsController` + `/app/admin/kits` | Felipe, na tela, sem deploy |
`pautas` | tabela no banco, mesma tela | Felipe |
`consulta_kits` | ganha `pauta_id` + snapshot congelado no publish | Felipe, como hoje |
composição dos relatórios | passa a ler a pauta no lugar das 4 listas de `config/relatorios.php` | Felipe |

**Preço é o que obriga o snapshot.** Kit e relatório têm preço fechado: se a pauta absorvesse fonte
nova sozinha, o custo do pacote mudaria sem ninguém saber. Então o assistente resolve a pauta **ao
vivo** (recomenda, não compromete preço) e kit/relatório congelam no publish, com um **relatório de
drift** avisando o que ficou atrás. É esse aviso que substitui o Felipe alimentar insight a cada
conversa.

🔴 Tabela nova não entra por migration nova (regra do projeto): editar migration existente e aplicar
o delta em produção na mesma task.

## 8. Decisões pendentes do Felipe

1. A curadoria de §4 — pergunta sobrando, fonte no lugar errado, texto que o cliente não falaria.
2. As 7 pautas de §6 — o que entra e o que sai de cada uma.
3. A lista de §5 — o que falta de "não temos", que é o que o assistente mais vai precisar dizer.
4. `certidoes_«tribunal»_«materia»`: uma pergunta por matéria (cível/criminal/falência) ou uma por
   tribunal com a matéria por dentro? O mapa `tj` do R1 já separa por matéria.

## 9. Log

- 26/11/2026: **Contato de empresa ganhou pauta própria** (conversa 46 da Clara, 25/11: "e-mails da BD de
  Juiz de Fora, TI ou produção", conta nova). O pedido caía em `localizar_pessoa`, que é só de PF, e o
  roteiro devolvia erro seco. Entraram a pergunta `contato_da_empresa` (`cadastro`, R$ 0), a linha de
  autoconsciência `contato_por_setor` (contato de funcionário ou setor não existe em fonte oficial) e a
  pauta `contato_empresa`, a 9ª. O seeder aceita `ordem` explícita para a pergunta nova ficar entre
  `onde_esta` e `esta_vivo` sem empatar com linha já gravada. Produção recebe as linhas rodando o seeder
  (`firstOrCreate`, não sobrescreve edição do admin).
- 10/11/2026 — **Busca de processos virou intenção de primeira classe** (Felipe: *"é importante enfatizar
  que temos consultas… processos, tribunais de uma determinada UF ou grau, podem ajudar"*). Pauta nova
  `processos_do_alvo` ("Processos e ações contra alguém"), a 8ª: tribunal do estado primeiro (processos,
  certidão cível e criminal), depois Justiça Federal, STJ, trabalhista, ficha criminal, processos
  administrativos e falência. "Fulano tem processo?" era a demanda mais comum sem pauta e caía no catálogo
  por grupo. O prompt lista essa frase entre os pedidos de intenção (5372 caracteres, abaixo dos 5411), e a
  `orientacao` do roteiro manda destacar processos e certidões de tribunal — o cartão lista por tribunal,
  sistema e grau. O relatório de pessoa/empresa também é o segundo caminho desta pauta. 368 testes verdes.

- 10/11/2026 — **Três ajustes pedidos pelo Felipe depois de gostar do cartão novo.** (1) A pauta
  `socio_futuro` ganhou o bloco judicial NACIONAL — `ficha_criminal`, Justiça Federal (geral e criminal),
  STJ, trabalhista (CEAT), processos administrativos — e a certidão CRIMINAL do estado ao lado da cível:
  antes, sem a UF o roteiro não trazia nenhuma busca judicial, e criminal não entrava nem depois. De 11
  para 18 perguntas, no seeder e em produção. (2) Segundo caminho no fim do cartão: o relatório de pedido
  único (`relatorio` no resultado da ferramenta, `RELATORIO_DA_PAUTA`: `socio_futuro` e
  `fornecedor_licitacao` → pessoa/empresa com preço de TABELA; `locatario` → inquilino), só para conta
  que passa no gate do relatório, com texto que diz o que ele cobre de fato — a composição dele NÃO é a da
  pauta. `relatorios` entrou nos destinos do `abrir_tela`. (3) O selo "Exige finalidade (LGPD)" foi para o
  lado do nome da fonte. Tetos: 20 perguntas que entregam, 40 fontes por cartão. Payload de `socio_futuro`
  PF: 9,3 KB sem UF, 11,1 KB com SP (era 6,4 KB) — o custo do bloco judicial. 366 testes verdes nas
  suítes da frente. `execucao` e `vendedor_imovel` ainda não apontam para os relatórios de bens e de
  imóvel. 🔴 Validação visual segue pendente.

- 10/11/2026 — **Primeiro teste real do Felipe: "bem fraco e ruim", e ele tinha razão.** O cartão do
  roteiro saía só com rótulo de pergunta e contagem ("5 fontes entregam") — sem nome de fonte, sem preço,
  sem caixa e sem botão —, e antes disso nem aparecia: a view carregava `assistente.js?v=18` com o número
  escrito à mão, e o navegador servia o JS antigo (virou `filemtime()`). Causa de fundo: decisão minha, na
  Task 6, de não pôr preço na ferramenta. Revertida. `roteiro_consulta` agora devolve, por pergunta, a
  linha da VITRINE de cada fonte que entrega (nome, preço desta conta, cota, requisitos), sem repetir fonte
  entre perguntas, com as do `padrao` marcadas; o cartão usa as MESMAS linhas e a mesma cesta de
  `catalogo_fontes` (`linhaFonte()` e `cesta()` em `public/js/assistente.js`), com "Consultar selecionadas"
  levando a `/app/consultas?fonte=…`. Fonte cara (`pesquisa_previa_bens`) aparece pelo nome e NÃO vem
  marcada; fonte de um estado não vem marcada enquanto a UF é desconhecida. O prompt manda citar PELO NOME
  as 3 a 5 fontes mais fortes (5348 caracteres, abaixo dos 5411). O campo `pauta` ganhou `enum` no schema,
  porque o modelo chutou um nome na 1ª chamada e o cartão de erro foi para a tela; tropeço que o mesmo
  turno corrige não é mais desenhado. Payload de `socio_futuro` PF: 6,4 KB, 23 fontes nomeadas. 243 testes
  verdes em `tests/Feature/Assistente`. Worker `oficialdata-worker-assistente-1` reiniciado (estava de pé
  havia 15 h). 🔴 Validação visual segue pendente.

- 10/11/2026 — **Fase 2 construída, 8 tasks, nada commitado (regra de 06/11).** No ar em produção:
  `consulta_perguntas` (42 linhas: 31 nomeadas + 11 `fora_do_catalogo`), `consulta_pautas` (7),
  `consulta_pauta_perguntas`, mais `pauta_id` e `fontes_em` em `consulta_kits` — todas aplicadas por SQL
  explícito, porque a migration `2026_01_29_000001` já rodara e editá-la não a re-executa.
  `CatalogoPerguntas` une banco e derivadas (o banco VENCE, para corrigir sem deploy), uma fonte responde
  N perguntas, e `semEntrega()` detecta sozinho a pergunta que parou de entregar — `entrega(fonte)` é
  `disponivel` ou `orcamento` com orçamento disponível, enquanto `todas()` lista por visibilidade; a
  sobreposição é intencional e significa "existe, está na tela, não entrega agora". As 101 fontes do grupo
  `judicial` ganharam 58 perguntas por tribunal × matéria (cível 21, criminal 28, geral 10, falência 9,
  família/sucessões 8, eleitoral 6, execução fiscal 3, trabalhista 3, execução 2, juizado 1, execução
  penal 1, outras 9 — as 9 são FORMATO e FINALIDADE do TJGO, que não são matéria). `CatalogoPautas::
  resolver()` devolve QUATRO listas (`perguntas`, `sem_entrega`, `nao_se_aplica`, `pendente_de_uf`), com
  conservação verificada em produção nas 42 combinações. Cobertura medida: `socio_futuro` entrega **11 de
  11** para CPF em SP. O assistente ganhou `roteiro_consulta` e o prompt ENCOLHEU (5411 → 5360
  caracteres); o pedido real de 09/11 virou teste de corpus, provado por mutação. Tela admin em
  `/app/admin/perguntas` lista também as 91 derivadas com "corrigir esta"; `eixo` é vocabulário fechado de
  7 valores. Kit nasce de pauta herdando `padrao` (não `fontes`, para não levar `pesquisa_previa_bens` de
  emolumento 16× a um pacote de preço fechado), congela snapshot e `pauta:drift` apenas avisa.
  🔴 **Pendência: validação visual (light/dark, desktop/celular) NÃO feita** — sem navegador na sessão.
  Olhar primeiro: a linha fonte+padrão em tela estreita, a tabela de derivadas em modo cartão com o
  filtro, e o contraste dos avisos no dark.

- 10/11/2026 — **Curadoria aprovada pelo Felipe** (*"sim faz sentido qualquer coisa melhoramos depois"*).
  Plano de implementação em
  [fase 2](../../superpowers/plans/2026-11-10-catalogo-por-pergunta-fase-2.md): 8 tasks, nenhuma
  mudança comercial, relatórios e a tela de `/consultas` declarados fora de escopo.

- 10/11/2026 — Curadoria da fase 2 proposta a partir da conversa 8/9 do assistente (diligência de
  futuro sócio respondida com a CGU). Medido: 24 perguntas cobrem 67 de 230 fontes de PF; o grupo
  `judicial` tem 89 fontes de PF e zero perguntas. Correções do Felipe aplicadas: `quem_e` amplo
  (bate com a composição do R1), `bcb_valores_receber` em pergunta própria,
  `capacidade_de_pagar` no lugar de `quanto_ganha`, `deve_ao_poder_publico` fundindo lista e
  certidão, veículo partido em duas perguntas, ambiental cortado por alvo × imóvel. Nada construído.
