---
status: em-andamento
atualizado: 2026-10-14
owner: OficialData
tags: [provedor, tjgo, smokes]
---

# Evidência operacional — Projudi TJGO

Ledger append-only. Nenhuma cobrança de saldo em nenhum smoke (comando não persiste, não fatura
o cliente — o custo abaixo é o que a OficialData pagou ao CapSolver).

## 2026-09-22 — Achado do caminho público (sondagem, sem captcha)

`GET projudi.tjgo.jus.br/` (200, 110.414 bytes, bate com o censo de 2026-09-02) tem 3 forms de
login E um link solto `./BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=24` ("Pública
processual", título "Consultar Processos de 1º e 2º grau"). `GET` desse link: 200, 35.689 bytes,
formulário com `CpfCnpjParte`/`NomeParte`/`ProcessoNumero` e Turnstile
(`sitekey: "0x4AAAAAABeYdOewv6AT0dzB"`). R$ 0 — só GET.

## 2026-09-22 — 1ª consulta real: Banco do Brasil (script de sondagem, fora da classe final)

Alvo `00000000000191`. Turnstile resolvido via `CapSolver::resolverTurnstile()` pela saída
residencial — **de primeira**, sem "Captcha inválida". POST devolveu `Consulta Todos Processos`,
15 processos na tabela, paginação até "Última" = página 1945 (15/página). Primeiro registro:
`5119738-92.2012.8.09.0051`, Polo Passivo `BANCO DO BRASIL S/A - AGENCIA Nº 1610-1`, Polo Ativo
`MUNICIPIO DE GOIANIA`, distribuição `10/09/2012 00:00:00`. HTML salvo como fixture
(`tests/Fixtures/Consultas/tjgo_projudi_bb.html`). Custo: 1 Turnstile (~R$ 0,03).

## 2026-09-22 — 2ª consulta real: CNPJ-teste sem processo (empty state)

Alvo `11222333000181` (CNPJ de teste, checksum válido, nenhuma entidade real). POST devolveu
`var mensagemErro = 'Nenhum Processo foi localizado.';` — sem tabela, sem erro de captcha. Fixture:
`tests/Fixtures/Consultas/tjgo_projudi_vazio.html`. Custo: 1 Turnstile (~R$ 0,03).

## 2026-09-22 — 3ª consulta real: pela classe final, busca por NÚMERO — resposta inesperada

`php artisan projudi:smoke-tjgo --processo=5271584-25.2013.8.09.0051` (um dos processos achados na
2ª consulta). `ProcessoNumero` enviado como dígitos puros (mesmo padrão do CPF/CNPJ). Resultado:
`status=retry`, "Resposta inesperada do TJGO (nem relação, nem 'nada consta')" — nem tabela nem a
mensagem de vazio. **Não remedido com outro formato** (com máscara) por custo — gap aberto em
[README §Gaps](projudi.md#gaps). Custo: 1 Turnstile (~R$ 0,03), sem entrega.

## 2026-09-22 — 4ª consulta real: pela classe final, busca por CPF/CNPJ — sucesso, pipeline completo

`php artisan projudi:smoke-tjgo 00000000000191`, agora pela classe de produção
(`ProjudiTjgoProvider` → `ProjudiTjgoResultadoParser` → `TjgoProjudiProcessosFonte`), não mais o
script de sondagem. `status=sucesso`, 15 processos, `tem_mais_paginas=true`, mesmos 5 primeiros
registros da 1ª consulta (mesma sessão de dados da origem). Confirma a classe real, não só o
script descartável. Custo: 1 Turnstile (~R$ 0,03).

**Total gasto nesta rodada: 4 tokens Turnstile, ~R$ 0,12.**

## 2026-09-22 — tentativa de medir ficha + página 2 ao vivo: TJGO fora do ar, R$ 0 gasto

Antes de implementar ficha (`Id_Processo`) e paginação, tentei medir as duas ao vivo reusando o
mesmo token de uma busca real (script de sondagem descartável, fora da classe final). Landing
(`GET /`) falhou em **3 sessões residenciais diferentes** (IPs distintos via `session-<random>`):
`504 Gateway Timeout` (11s), `cURL 35 TLS reset` (4s), `cURL 28 timeout` (15s) — nenhuma chegou a
comprar Turnstile. Proxy confirmado saudável à parte (`GET ifconfig.me/ip` pelo mesmo proxy: `200`,
IP BR). É a origem mesma fora do ar, não o proxy nem o código — bate com o `retry` real de produção
do mesmo dia ("O portal do TJGO não respondeu a página inicial", lote 720).

**Decisão:** implementar paginação sem a medição ao vivo (contrato do `buscaPublica(N)` já
totalmente lido da fixture estática da BB — reuso de token é comportamento do PRÓPRIO JS da
origem, não invenção nossa) e cobrir com fixture SINTÉTICA
(`tests/Fixtures/Consultas/tjgo_projudi_pagina2_sintetica.html`). Ficha (`Id_Processo`) fica
adiada — o formato de resposta é genuinamente desconhecido e não dá pra inferir de HTML nenhum já
capturado. Custo: **R$ 0** (nenhuma tentativa passou do landing).

**Pendência:** primeira expansão de página real em produção é a medição que faltou aqui — se vier
"resposta inesperada da origem", o reuso de token falhou (ver §Paginação no README).

## 2026-09-22 — ficha do processo (`Id_Processo`): sucesso, 15/15

Sonda descartável via `tinker` (fora da classe final), pergunta do Felipe: "o TJGO não tem 2º
grau?". Busca `CpfCnpjParte=00000000000191` pela residencial + Turnstile, e na MESMA sessão
`POST /BuscaProcesso` com `PaginaAtual=-1` + `Id_Processo` para cada linha da página 1. Resultado:
15/15 fichas `200` (`Dados Processo`, 127–287 KB), **reusando o token da busca** — nenhum captcha
extra por ficha. 14 com `Julgado 2º Grau: Não`, todas em vara/juizado; 1
(`5389361-43.2013.8.09.0144`, Silvânia) com `Sim` e o recurso só como movimentação (`Recurso
Autuado` → `Recurso Distribuído: 10ª Câmara Cível`), mesmo número. Nenhum processo parado na
Câmara na amostra. Contrato em [README §Ficha do processo](projudi.md#ficha-do-processo-medida-2026-09-22-1515-abertas).
Custo: **3 Turnstile (~R$ 0,09)** — 2 rodadas de 6 + 9 fichas, e uma 3ª rodada repetida por erro
de filtro de saída na sonda (o resultado já tinha sido gravado).

## 2026-09-22 — busca + fichas pela classe final: sucesso, 15/15

`ProjudiTjgoProvider` com `abrir_fichas=true` ligado só em runtime (tinker; config cache de prod
intocado), alvo `00000000000191`. 15/15 fichas abertas com o token da busca, `fichas_truncadas=0`,
nenhuma linha rasa. Todas `grau=1` (serventia de vara/juizado), 41–152 movimentações cada;
`5389361-43.2013.8.09.0144` com `julgado_segundo_grau=true` e recurso lido (Apelação Cível, 10ª
Câmara Cível, relator, 21/03/2025). Card: 14 × `1º grau`, 1 × `1º grau · já julgado no 2º grau`.
Ainda sem processo parado na Câmara para provar `grau=2` ao vivo. Custo: **1 Turnstile (~R$ 0,03)**.

## 2026-09-22 — Estado de Goiás (`01409580000138`): 2º grau medido, parser corrigido

Busca pela classe final com fichas (runtime), 15/15 fichas, **229 s**. 11 processos em 1º grau com
recurso lido (Câmaras, Assessoria de Recursos Constitucionais), 2 parados na Câmara
(`7026923-13.2010.8.09.0051`, `7085858-12.2011.8.09.0051`) — que saíram **sem grau e sem vara**:
a ficha do 2º grau não troca a `Serventia`, ganha o bloco "Dados Recurso" (`Serventia Recurso`) e
renomeia a de origem para `Serventia Origem`. Capturadas as duas fichas (sonda, mesmo token) e o
parser corrigido; fixture real `tjgo_projudi_ficha_camara.html`. Achados de brinde: classe
`Recurso Apelação (CPC)` perdia o `)` e órgão `3ª Câmara Cível (Conexão Relator) 7061504.13.2010`
saía com o sufixo. Custo: **2 Turnstile (~R$ 0,06)**.

## 2026-09-22 — juiz/relator via "Responsáveis pelo Processo"

Pergunta do Felipe: o card não mostrava o juiz. A ficha não traz magistrado; a página
"Responsáveis" (botão da ficha, `PaginaAtual=-4`) traz. Sonda (1 Turnstile) em 1º e 2º grau,
implementação, e busca real pela classe final no Estado de Goiás (1 Turnstile, 149 s): 2/2 relatores
no 2º grau, 7/13 juízes no 1º. Os 6 faltantes, sondados (2 Turnstile — o 1º gravou nada por
permissão de diretório): 2 eram `Magistrado UPJ` (cargo não aceito) e 1 tinha `Juiz` normal na
página — request instável; corrigidos com o cargo UPJ e 1 retry quando a tabela não vem. Custo da
rodada: **4 Turnstile (~R$ 0,12)**.

## 2026-09-23 — tempo da página: de ~150–230 s para 39 s (fichas em faixas paralelas)

Pergunta do Felipe: "impossível 20 páginas levarem uma hora". Medição por etapa (1 Turnstile):
landing 3,5 s · form 2,6 s · captcha 3,3 s · busca 9,4 s · ficha 3,4–5,1 s (453–763 KB, TTFB ~2,6 s
— o gargalo é o servidor começar a responder, não a banda) · "Responsáveis" ~2,5 s. Em fila: 30
pedidos × ~3 s. Paralelo na MESMA sessão (1 Turnstile): fichas 15/15 certas em 25 s, mas
"Responsáveis" 15/15 TROCADOS — a página mostra o último processo aberto na sessão. Faixas com
sessão PRÓPRIA (1 Turnstile): 15/15 fichas, 15/15 magistrados, 25 s, sem captcha extra (sessão nova
abre a ficha só com `Id_Processo` + token). Classe final no ar: 49 s com 2 fichas falhando → retry
de ficha → **39 s, 15/15 completos**. Custo da rodada: **5 Turnstile (~R$ 0,15)** (um timeout na
landing antes do captcha, sem custo).

## 2026-09-23 — sessão reaproveitada entre páginas; token vence em ~5 min

Pedido do Felipe (reaproveitar a busca entre páginas). (1) Mesma sessão + mesmo token, páginas
2–6 do Estado de Goiás: 15 processos novos cada, ~8 s por página, funcionando também após 60 s
parado (1 Turnstile). (2) Implementado com cache da sessão: páginas 2–3 sem captcha, mas numa
2ª passada (~6 min depois) TODAS as fichas falharam. (3) Sonda de expiração (1 Turnstile, 330 s de
espera): principal ✅, faixa já validada ✅, **faixa nova ❌** (volta o formulário), página 2 na
principal ✅ — o token vence em ~5 min e só vale para validar sessão nova. (4) Corrigido guardando
as faixas junto + fallback na sessão principal: página 1 → espera 6 min → páginas 2–4: **60/60
fichas, 60/60 magistrados, ~30 s por página, R$ 0 de captcha** (1 Turnstile). Achado de brinde:
`Goiânia - Central de Controle, Automação e Expedição de RPVs` (8 de 45) saía sem grau — regra
"comarca na frente → 1º grau". Custo da rodada: **3 Turnstile (~R$ 0,09)**.

## 2026-10-08 — investigação autorizada de critérios e resposta direta

Usuário autorizou até R$ 0,30 em captchas, sem cobrança a clientes. Sondas HTTP isoladas,
sem alterações de saldo, lotes, gates ou cadastro de fontes; sem execução pela classe final.

| Operação | Resultado real | Limite da evidência |
|---|---|---|
| CNPJ Banco do Brasil | HTTP 200, 15 CNJs; 1.953 páginas | Uma página; demais não baixadas |
| CNJ `51197389220128090051` | HTTP 200, título Problema no pedido; sem ficha/relação | Não é nada consta |
| CNJ `5119738-92.2012.8.09.0051` | HTTP 200, Dados Processo; ficha do CNJ esperado | Origem, não conector final |
| Curto `5119738-92` | Mesma ficha/CNJ completo | Formato curto pode ser ambíguo em outros casos |
| Nome BANCO DO BRASIL não exato | HTTP 200, 15 linhas; 2.107 páginas | Nominal, sem confirmação por documento |
| OAB primeira tentativa | Retorno vazio com UF=GO e situação vazia | Contrato inválido: não comprova negativo |
| OAB GO=1, complemento A, situação 3 | HTTP 200, relação com números curtos; parser atual zero | Filtragem por advogado não comprovada |
| Repetição OAB + 2 fichas + página 2 | Fichas HTTP 200, CNJs completos; página 2 com 15 linhas sem captcha extra | Sem `advogadosProcesso`/OAB alvo nas fichas; total 44.241 não homologado como carteira |

**8 tarefas Turnstile** iniciadas, estimativa pelo custo de referência R$ 0,03/tarefa =
**~R$ 0,24**, dentro do teto autorizado. Não há preço faturado retornado pelo solver nesta
medição; estimativa não é comprovante de faturamento. Fichas/página adicional usaram a sessão
e não iniciaram novas tarefas. Tentativas anteriores de navegador direto/residencial não
resolveram o widget e não usaram solver pago. Nenhum smoke CPF positivo foi feito.

HTMLs e resumos privados: `assets-privados/tjgo-investigacao-20261008/`, incluindo
`numero_com_mascara.html`, `numero_curto.html`, `oab_com_fichas.html`, `oab_ficha_0.html`,
`oab_ficha_1.html`, `oab_pagina2.html`. Não transportar cookies, tokens ou CPF dos HTMLs para docs.

Verificação local: 35 testes existentes passaram, 280 assertions, nas suítes
`ProjudiTjgoParserTest`, `ProjudiTjgoFichaParserTest`, `ProjudiTjgoProviderTest` e
`TjgoProjudiFonteTest`. Os mocks atuais não homologam retorno direto da ficha por número.

## 2026-10-08 — completar investigação e corrigir os quatro critérios

Autorização original: últimas **2 tarefas** usadas para OAB com campos exatos do form e
controle sem inscrição (sem complemento). Total original 10 tarefas, **~R$ 0,30 estimados**.
Nova autorização explícita do usuário: mais até R$ 0,30, sem cobrar clientes.

Nova rodada: **9 tarefas**, **~R$ 0,27 estimados** (R$ 0,03/tarefa de referência, faturamento
não retornado pelo solver). Total das duas autorizações: **19 tarefas / ~R$ 0,57**. Não houve
captcha pago de emissão de certidão, custas, lote ou saldo de cliente. Uma página OAB adicional
reutilizou a sessão, custo de captcha R$ 0. Restam ~R$ 0,03 no segundo teto estimado.

| Caminho final via fonte/provider | Prova |
|---|---|
| Número em 20 dígitos | Sucesso HTTP 200, CNJ `5119738-92.2012.8.09.0051`, 1 ficha, 19,2 s |
| CNPJ Banco do Brasil | 15 CNJs completos, 1.953 páginas, 47 s |
| Nome Banco do Brasil | 15 CNJs completos, 2.108 páginas nesta nova consulta, 37,2 s; nominal |
| OAB GO47081A | Após correções: 13 públicos/2 restritos, 2.951 páginas, 35 s |
| Página 2 OAB | Sucesso, 15 linhas/14 CNJs únicos, R$ 0 de captcha; repetição de CNJ motivou deduplicação posterior testada |
| OAB GO27024S | Primeira execução positiva: 13 CNJs lidos pelo parser anterior, 130 páginas, 98,7 s; critério distinto, não prova download integral |
| OAB sem complemento | Erro da origem, não negativo. Entrada agora recusada localmente sem captcha |

Tentativas intermediárias retornaram `retry` ao exigir CNJ completo de linhas sigilosas e,
depois, ao comparar IDs opacos entre telas. Os IDs mudam: guarda corrigida para número e DV,
sem inventar ID estável. Parser também corrigido para DV curto com uma posição. Restrições
são contadas explicitamente e não viram negativa; nenhuma tentativa falha foi cobrada a clientes.
CPF positivo não exercitado: banco local não trouxe PF vinculada a processo GO; usuário buscará
CPF autorizado do alvo público apontado. Testes verificam grafia/zeros/campo documental.

Evidências privadas no diretório já indicado: `final_numero.json`, `final_cnpj.json`,
`final_nome.json`, `final_oab.json`, `final_oab_pagina2.json` e HTMLs de respostas. Capturas
intermediárias não substituem a prova final; ausência de `advogadosProcesso` não prova identidade.
Fixtures novas são recortes reais sanitizados da relação OAB, inclusive aviso de sigilo.

Verificação final: 69 testes/406 asserções passaram nas suítes TJGO, busca OAB compartilhada
e carteira OAB; Pint aprovado. Uma rodada intermediária sofreu conflito de TRUNCATE no banco
compartilhado de testes, repetida com sucesso. Acrescentada depois leitura de polos da ficha
direta e sua regressão específica. Workers 1/2/3 renovados com `queue:restart`, PIDs novos
conferidos no host. Não houve alteração de UI; resultado normalizado usa os componentes existentes.

Após a leitura de polos na ficha direta: 43 testes/197 asserções das suítes afetadas passaram.
A rodada mais ampla anterior teve 69 testes/406 asserções; o teste adicional de polos também passou.

## 2026-10-08 — CPF autorizado: positivo confirmado pela fonte final

Usuário forneceu o CPF do alvo público informado anteriormente e autorizou a consulta no
contexto do smoke. Documento completo mantido apenas na evidência privada, não transcrito aqui.
Executados `TjgoProjudiProcessosFonte::params()` e `ProjudiTjgoProvider::consultar()`, sem lote,
débito a cliente ou gravação no acervo. HTTP 200, sucesso em 19,8 s, **3 processos / 1 página**,
`fichas_truncadas=0`:

- `0205631-34.2015.8.09.0051` — processo de controle previamente identificado, confirmado.
- `5867627-44.2025.8.09.0051`.
- `5597743-72.2026.8.09.0051`.

Evidências privadas: `assets-privados/tjgo-investigacao-20261008/final_cpf_autorizado.json` e
`final_cpf_autorizado_pagina0.html` (token redigido). **1 tarefa Turnstile / ~R$ 0,03 estimados**,
última tarefa do segundo teto autorizado. Total atualizado: **20 tarefas / ~R$ 0,60 estimados**,
somando as duas autorizações de R$ 0,30; faturamento real do solver não retornado. Nenhum
captcha/custa de certidão incluído nesse orçamento. Homologação positiva de CPF encerrada;
isso não prova todos os acervos ou acesso a processos sob sigilo. Nenhuma mudança de código
nesta rodada, portanto não foi repetida a suíte já aprovada na implementação.


<a id="2026-10-08--ampliacao-processual-sem-gastos"></a>

## 2026-10-08 — ampliação processual sem gastos

Autorização desta tarefa: **R$ 0**, sem renovar os R$ 0,30 antigos. Nenhum solver, proxy pago,
InfoSimples, saldo/lote de cliente, login ou sessão autenticada foi usado. Consultas proibidas
não foram submetidas. Nenhuma fonte/gate/preço foi liberado ou alterado.

| Operação direta gratuita | Resultado | O que NÃO comprova |
|---|---|---|
| Cinco formulários NATWEB listados na ficha | Todos HTTP 200, sem redirecionamento; 1º/2º/turmas/arquivo físico exibem proibição expressa de automação | Nenhum positivo, identidade/grau de registro, paginação, ficha/atos/sigilo nesses quatro módulos |
| Descarte: sonda com `opc` numérica incompatível | 200, **zero bytes** | Indeterminada, não negativa; corrigido o parâmetro segundo JS do formulário |
| Descarte: `opc=oab`, inscrição pública de controle já usada nas provas anteriores | 200, 1.488 bytes; inscrição/UF refletidas e `CONSULTA NEGATIVA`, nenhuma linha | Não homologa fonte de lista nem todas as inscrições/agravos; não é nada consta global |
| Projudi parte tipo 24 / OAB tipo 1 | 200, 35.402 / 36.101 bytes; parte sem filtro de status, OAB tem default Ativo no formulário | Nenhum arquivado positivo; código existente já limpa os três campos de status OAB |
| SEEU `/seeu/` e login `usuario/logon.do?actionType=inicio` | 200, 5.318 / 49.373 bytes; login aponta consulta pública distinta | Entrada/login não comprovam pesquisa nem execução GO |
| SEEU consulta pública indicada no login | **405**, 2.087 bytes, Human Verification/AWS WAF | Não negativa e não prova acesso exclusivamente autenticado; nenhum desafio resolvido |
| EXECPENWEB `index2.jsp` | 200, 49.936 bytes; login e link público `BuscaProcesso?PaginaAtual=4` | Link público abre Projudi comum; não prova acervo residual exclusivo |
| Subpáginas de portal EXECPENWEB/SEEU tentadas diretamente | 403, 4.914 bytes cada | Não anulam os links efetivos encontrados no mapa oficial |
| Notícia oficial de migração EXECPENWEB | Web: notícia de 16/12/2021 fixa migração/baixa até 31/01/2022; GET direto de arquivamento 403 | Determinação não prova execução integral da migração ou inexistência de resíduo |
| Runtime SEEU/Projudi | SEEU gate sensível false, pronta false, provider infosimples, roteamento vazio; Projudi habilitado true | Gates locais não homologam cobertura/saúde |

A coleta gratuita retificou a inferência preliminar das subpáginas 403: endpoints NATWEB reais
estão acessíveis, mas quatro têm restrição explícita. Não iniciar automação neles sem permissão
institucional/canal autorizado. Descarte ficou sem positivo conhecido, logo sem conector/venda.
SEEU GO, arquivados digitais e monitoramento OAB permanecem pendentes conforme a ficha.

Mudança implementada: `CnjSeeuProcessosFonte` rejeita lista/detalhe malformados com
INDETERMINADO, evita acervo parcial e informa corte local do resumo (`registros_truncados`).
Nenhum positivo GO/arquivado foi homologado nesta rodada. Provas digitais positivas anteriores
preservadas, sem repetição faturável. Nenhuma fixture real nova/dado pessoal versionado.

**Verificação final:** Pint em 2 arquivos; **75 testes, 458 asserções**, todos aprovados nas suítes
`CarteiraTribunalOabTest`, `CnjSeeuProcessosFonteTest`, `ProjudiTjgoProviderTest`,
`ProjudiTjgoParserTest`, `ProjudiTjgoFichaParserTest`, `TjgoProjudiFonteTest`.
O primeiro teste de catálogo SEEU isolado encontrou `fonte_precos` ausente no banco de testes;
a suíte de carteira OAB preparou o banco isolado com RefreshDatabase, e a execução final conjunta
passou. Nenhuma migration de produção foi executada ou alterada. Mocks não homologam origem.
Sem alteração de views/UI; revisão visual claro/escuro não se aplica à fonte bloqueada.

Evidência privada: `assets-privados/tjgo-cobertura-gratuita-20261008/`, manifest SHA-256 e
HTMLs/metadados dos GETs. Não transportar tokens, cookies ou dados de partes para documentos.
**Custo efetivo: origem R$ 0; solver R$ 0; proxy pago R$ 0; saldo de cliente R$ 0.**

Referências oficiais: [menu processual](https://www.tjgo.jus.br/index.php/processos/consulta-processual),
[FAQ/status arquivados](https://www.tjgo.jus.br/index.php/sic/faq-perguntas-frequentes-informacoes-sobre-servicos-judiciarios-sic),
[mapa e links EXECPENWEB/SEEU](https://www.tjgo.jus.br/index.php/informacoes/mapa-do-site),
[migração EXECPENWEB](https://www.tjgo.jus.br/index.php/agencia-de-noticias/noticias-ccs/17-tribunal/23191-tjgo-fixa-prazo-para-bloqueio-definitivo-do-modulo-execpenweb-do-sistema-projudi).

## 2026-10-08 — positivo arquivado digital e alternativas SEEU, sem gastos

Objetivo retomado: cobertura dos acervos públicos TJGO com limites documentados; certidões
com custas adiadas pelo usuário. Nenhum solver, proxy pago, InfoSimples, login, saldo/lote ou
dado de cliente alterado. Consulta pontual a número público conhecido, sem enumeração.

GET direto da [ficha pública](https://projudi.tjgo.jus.br/BuscaProcesso?PaginaAtual=2&ProcessoNumero=5255279-33.2021.8.09.0035)
respondeu HTTP 200, 298.852 bytes, em sessão sem credenciais/captcha. A ficha declara
`Status=Arquivado`, `Segredo de Justiça=Não`, Corumbaíba/Vara de Família e Sucessões, primeiro
grau. `ProjudiTjgoResultadoParser::ficha()` real confirmou CNJ, status, grau e **160 eventos**;
evento 160 = Processo Arquivado em 31/07/2026. `TjgoProjudiProcessosFonte::dadosProcessoDe()`
preserva grau 1; situação pertence a `extras.situacao`, não a coluna própria do processo.
Não houve persistência no banco. Prova positiva de ficha arquivada, não de descoberta por parte/OAB,
paginação do arquivado nem execução pelo provider comercial com Turnstile.

Alternativas execução penal: GET direto `consulta-criminal.pdpj.jus.br/tela-consulta` retornou
200/1.664 bytes, shell Angular. `assets/config/env.js` e bundle público retornaram 200;
o bundle inicializa Keycloak com **onLoad=login-required**, realm pje/client consulta-criminal-frontend.
Portanto o 200 não é pesquisa pública comprovada; não houve login nem chamada ao gateway autenticado.
`seeuintegra.pje.jus.br/seeu/processo/consultaPublica.do?actionType=iniciar` retornou
405/2.087 bytes, Human Verification/AWS WAF. Alternativas não homologam SEEU GO.

Capturas privadas/hashes: `assets-privados/tjgo-arquivados-20261008/manifest.json`.
Ficha SHA-256 `fc87598ea403f5e3f6f651f10a5ceac181603b7014d5cad4c6d409963088834d`.
Scripts e HTML são evidência privada, sem fixtures com identidade pessoal no git.

Complemento da mesma rodada: fonte real confirmou `extras.situacao=Arquivado` e
160 movimentações normalizadas, sem perda na conversão de datas. Testes existentes de
ficha/parser/fonte: **26 aprovados, 239 asserções** (não substituem a prova externa).
Duas consultas GET pontuais sem token, CNPJ público de controle e OAB completa de controle,
retornaram somente formulário com captcha (200/35.547 e 200/36.282 bytes), sem relação
ou ficha; não são negativas. Portanto o GET gratuito da ficha por número não homologa
uma via gratuita de descoberta por parte/OAB. Resultados e hashes anexados ao manifest.


## 2026-10-08 — cadastro OAB complementar e carteira GO com retomada

Cadastro, modelo, rotulagem e máscara preservam complemento N/A/B/S; chave única inclui
letra explícita. Duas inscrições existentes preservadas sem inferir N. Migration existente
editada e schema incremental aplicado em produção; coluna JSONB `carteira_tjgo` guarda cursor,
páginas, restritos e conclusão/limite. Runtime confirmou duas OABs, checkpoint e cobertura
GO parcial com letra, GO apenas DJEN sem letra; inscrição com letra não vai a outros portais
sem contrato homologado. Fonte avulsa Projudi conserva os smokes anteriores.

Carteira pública GO: quatro páginas por job, até 40 páginas/600 linhas; vínculos/cursor na
mesma transação. Continuação da fila sem conclusão antecipada; proteção contra concorrência.
Erro, CNJ incompleto/de outro tribunal, leitura rasa, duplicação e página inconsistente não
marcam `carteira_buscada_em`. Limite guarda achados e retorna estado Parcial, sem repetir
páginas automaticamente. Grau vem da ficha e registros/monitoramentos existentes são preservados.

GET gratuito DJEN com inscrição completa `GO47081A` retornou HTTP 200, 23 publicações totais;
os cinco itens examinados pertenciam ao STJ e confirmaram destinatário `47081A/GO`.
Isso comprova a grafia no DJEN nacional, não carteira processual TJGO. A importação com letra
exige destinatário exato; cancelamento de comunicação já conhecida permanece aplicável.

Validação: 136 testes PHP/502 asserções, 21 testes frontend e Pint em 15 arquivos aprovados.
Testes simulam paginação, falha/retomada, seis páginas em duas etapas, limite de 40, identidade,
preservação de ficha/grau e estado parcial. Não substituem origem real. Chrome isolado,
1440×1000/390×844, claro/escuro, máscara, selos por inscrição, alternância e ausência de overflow;
revisão visual com dados sintéticos, APIs bloqueadas. O atalho de seleção acrescenta GO parcial
sem apagar estados já marcados. Texto DJEN limitado às publicações disponíveis na base.

Evidências privadas: `assets-privados/tjgo-oab-20261008/` (runtime, resposta DJEN, logs,
manifest visual e capturas). Nenhuma OAB de cliente cadastrada para teste, nenhuma chamada
Projudi com solver/proxy nem nova consulta paga; nenhum débito de cliente. **Custo R$ 0.**
Homologação ao vivo da nova carteira pela fila/origem e descoberta de arquivado por parte/OAB
permanecem pendentes; ficha arquivada por número já comprovada no registro anterior.


## 2026-10-08 — inventário de atos e PROAD público, sem gastos

GETs diretos sem login/proxy/solver: jurisprudência Projudi 200/38.730 bytes e publicações
200/43.868 bytes, ambos formulários com Turnstile; sem POST ou resultados de pesquisa.
SDM2 e jurisprudência antiga retornaram 403 da VPS. Ferramenta web leu SDM2 e seu corte
explícito de atos físicos de primeiro grau após março/2014; diferença de egresso documentada,
sem presumir fonte morta ou contornar bloqueios.

PROAD: formulário público 200/2.598 bytes; distingue andamentos por número e inteiro teor
por código. Número `202402000485357`, citado em
[portaria oficial](https://www.tjgo.jus.br/images/docs/CCS/portaria.pdf), consultado uma vez
por `GET /proad/publico/detalhesProcessoCodigoNumero?numeroProcesso=202402000485357&codigoAcesso=`.
200/31.233 bytes; número/PORTARIA (CGJ)/Arquivado, 22 blocos de andamento e 25 referências a documentos sem abertura do inteiro teor confirmados no HTML. Nenhum
código privado usado, documento aberto ou identidade pessoal pesquisada. Esta prova não
homologa conector nem descobre carteira por parte/OAB. Dados são administrativos, sem CNJ judicial.

Prova privada em `assets-privados/tjgo-cobertura-gratuita-20261008/`: complementares-get.json,
HTMLs 200, proad-publico-amostra.json e proad-publico-fatos.json. SHA-256 da ficha PROAD
`7b5fa5ae66b6a80683e758f4a87b2594c6821ad2859c0ac5364e36fde84c4eee`.
Ficha/contrato atualizados, nenhuma liberação comercial. **Custo R$ 0.**

Validação operacional final da carteira: os três workers PHP reiniciaram após o sinal gracioso,
com inícios 08/10/2026 10:40:55, 10:41:06 e 10:41:17 no host. A mudança final de texto DJEN
foi reconferida na suíte de tela: 21 testes/116 asserções; Chrome repetido nos quatro recortes,
sem overflow/erros e com alternância correta. Não houve teste pago da fila/origem TJGO.


## 2026-10-08 — provider final por CNJ sem captcha ou proxy

Mesmo provider/fonte/chave comercial; tentativa pública por CNJ completo implementada sob
`PROJUDI_TJGO_NUMERO_DIRETO`. Ponto de egresso auxiliar direto, sem redirecionamento ou solver;
valida CNJ correspondente, sigilo Não, situação, grau reconhecido e eventos. HTML em evidência
estruturada. Resposta inconclusiva não é negativa; fluxo normal mantém fallback contratado,
smoke `somente_gratuito` interrompe antes de qualquer custo. Responsáveis/inteiro teor não
foram consultados. Consulta direta não descobre carteira por parte/OAB.

| Fonte/provider reais, sem mocks HTTP | Resultado | Eventos normalizados |
|---|---|---|
| `5255279-33.2021.8.09.0035` | HTTP 200, Arquivado, Não sigiloso, grau 1, price 0 | 160/160 |
| `7085858-12.2011.8.09.0051` | HTTP 200, Ativo, Não sigiloso, grau 2, price 0 | 301/301 |

Solver substituído por implementação que proíbe chamada, e opção interna impede fallback
pago. Nenhuma persistência de processo/cliente/OAB/lote/saldo. Depois da publicação da chave
no cache de app, três workers e scheduler, arquivado reconfirmado sem override de config:
200/Arquivado/Não/grau 1, 160 eventos e custo zero. Demais chaves de cache preservadas; sinal
de restart gracioso emitido. Fonte pronta/gate geral existentes não foram usados como prova.

Evidências: `assets-privados/tjgo-numero-direto-20261008/manifest.json`, HTMLs privados e
`publicado/manifest.json`; testes e configuração publicados na mesma alteração documental.
Somente HTMLs/capturas privadas, nenhuma fixture com identidade pessoal nova no git.
**Custo desta rodada: origem R$ 0, solver R$ 0, proxy pago R$ 0, cliente R$ 0.**

Validação final: 147 testes/1.126 asserções aprovados, dois checks inicialmente pulados por
arquivos não montados no container. Após copiar doc/compose para o ambiente isolado, os três
checks de arquitetura/documentação foram executados separadamente; resultado em ledger
operacional privado. Pint aplicado aos arquivos alterados. Suítes cobrem resposta divergente,
sigilo Sim/ausente, formulário/403, bloqueio de egresso, modo gratuito sem fallback e fallback
contratado quando habilitado. Carteira OAB e motor de certidões também exercitados com mocks,
sem novas consultas pagas. Nenhuma UI modificada nesta rodada; revisão visual anterior mantida.

A primeira execução encontrou infração antiga de montagem de proxy no provider TJGO de
certidões. Foi corrigida pelo resolver central com teste de URL/campos/sessão equivalentes e
bloqueio operacional; nenhuma emissão/custo/modificação de modalidade. [Ledger certidões](smokes.md).

Conferência final: os três checks de arquitetura passaram (3 testes/3 asserções), incluindo
comparação da tabela com a documentação e ISP/compose. Workers PHP reiniciados em 08/10/2026
11:03:20, 11:03:19 e 11:03:21 no host; cache publicado antes desses inícios. Smoke arquivado
sem override aprovado no manifest `publicado/`. Objetivo amplo segue aberto pelas pendências
específicas de descoberta/carteira, SEEU e demais acervos documentados na ficha.


## 2026-10-08 — DJEN TJGO: diferença entre inscrições com e sem letra

GETs gratuitos, `siglaTribunal=TJGO`, página 1/10 itens: `GO47081A` e `GO27024S`
retornaram 200/count 0. Critérios sem letra retornaram `GO47081`: count 86 e 10 itens;
`GO27024`: count 10.000 e 10 itens. Esse 10.000 é saturação do DJEN, não total integral.
Os destinatários dos itens correspondentes examinados trazem número sem complemento e UF GO.
Não inferir igualdade de inscrição nem associar as publicações sem letra à carteira complementar:
a grafia distinta impede confirmação exata. O positivo anterior com letra era nacional/STJ,
não demonstrava publicações TJGO. Zero com letra não prova ausência de intimações do titular.

GETs dos CNJs já homologados, com filtro TJGO, retornaram 200: arquivado
`52552793320218090035`, count 11/10 itens; ativo de 2º `70858581220118090051`, count 12/10.
Todos os itens examinados tinham `siglaTribunal=TJGO`. Essas amostras comprovam publicações
TJGO reais, não todo o histórico nem carteira processual completa.

Evidências privadas: `assets-privados/tjgo-djen-go-20261008/`, respostas por inscrição/CNJ e
hashes. Manifest inicial de inscrições foi sobrescrito pela comparação sem letra; respostas
originais com letra preservadas e seu count 0 reconferível nos JSONs. Nenhuma comunicação
importada, cliente/OAB cadastrado ou solver/proxy pago usado. Custo R$ 0.
A nova validação paga da carteira foi posteriormente autorizada pelo usuário: até R$ 0,30
em captchas mais tráfego residencial contratado, sem cobrar clientes; execução em banco
isolado, resultados serão registrados em entrada própria.


## 2026-10-08 — nova autorização e primeira tentativa de carteira real

Usuário autorizou explicitamente até R$ 0,30 em captchas, mais tráfego residencial contratado,
sem cobrar clientes. Primeira tentativa: job/serviço/provider reais para `GO27024S`, banco
`oficialdata_test` e transação revertida. Uma tarefa de captcha, price retornado R$ 0,03
(estimativa contratual, não fatura individual). Primeira página retornou retry: “O TJGO não
confirmou o CNJ completo de todos os resultados.” Nenhuma página aceita/checkpoint de coleta.
Manifest confirma rollback; não homologa carteira, página completa ou ausência de processos.

Durante a execução, outra suíte tentou DROP de tabelas no mesmo banco e aguardou a transação;
outro SELECT aguardou esse bloqueio. Foi preparado encerramento após limite, mas o smoke
terminou antes do sinal; nenhum processo externo interrompido. Banco compartilhado não serve
para uma transação de homologação externa longa. Evidências em
`assets-privados/tjgo-carteira-live-20261008/tjgo-carteira-live-evidencia/` e controle-orcamento.json.
A segunda tentativa diagnóstica, sem transação longa e só provider, terminou retry da página
inicial, sem comprar captcha (price 0/tarefas 0). Não houve página aceita.


## 2026-10-08 — diagnóstico da sessão e recuperação gratuita de números curtos

Controle `GO47081A`, só provider e teto de uma tarefa: relação real de 15 linhas,
2 restritas e 2.956 páginas anunciadas. Algumas chamadas de ficha por sessão devolveram
formulário de busca; outras confirmaram CNJ/eventos. Processo próprio encerrado por SIGTERM
após 600 segundos, sem resposta final nem checkpoint. Uma tarefa inferida pela relação
positiva e fluxo do solver; custo estimado R$ 0,03, sem fatura individual. Total desta nova
autorização estimado R$ 0,06 de R$ 0,30; sem cobrança a clientes e sem homologação da carteira.

GET gratuito `ProcessoNumero=0205631-34` confirmou `0205631-34.2015.8.09.0051`,
HTTP 200, sigilo Não e 191 eventos. Lote gratuito com provider real/`somente_gratuito` confirmou
12 fichas públicas dessa relação; uma pública ficou retry e dois resultados restritos também
retornaram retry. O script diagnóstico tentou GET dos dois restritos por filtrar campo de
sigilo da ficha em vez de `ficha_restrita` da relação; nenhum conteúdo restrito foi aceito ou
exposto. O provider de relações exclui corretamente `ficha_restrita` antes de abrir fichas.
Essa sondagem não confirma página completa, ausência, paginação da carteira nem identidade
civil do titular. Lote sem solver/proxy pago/persistência; custo adicional R$ 0.

Provider agora aceita abreviado no caminho gratuito com comparação estrita sequência/DV,
CNJ completo TJGO, sigilo Não, situação/grau/eventos. Nas relações usa GET primeiro quando
Responsáveis não foi solicitado; com Responsáveis preserva sessão e GET só recupera ficha
que ela não confirmou. Nenhuma alteração de preço/card/UI. Evidências privadas:
`assets-privados/tjgo-carteira-live-20261008/`, diagnóstico-controle e curtas-lote-gratuito.

Conferência da pública inconclusiva `5032420-51`: GET gratuito respondeu 200 com duas
linhas para o mesmo abreviado, sem CNJ completo. GET por `Id_Processo` e seleção POST
na sessão gratuita da busca retornaram formulário sem ficha (200). Não escolher por ordem
nem completar ano/unidade por inferência. Duas sondas sem solver/proxy pago/custo adicional.
Validação final da correção: Pint passou; 45 testes/207 asserções do provider/parser passaram.
A fila/carteira completa continua pendente e os workers não foram reiniciados nesta rodada.


## 2026-10-08 — carteira real limitada e escopo comercial auditado

Continuação da autorização de até R$ 0,30 em captchas + tráfego contratado, sem cobrança
à conta de clientes. **Seis tarefas novas** nesta rodada, price contratual R$ 0,03 cada:
**R$ 0,18 estimados**, somados aos R$ 0,06 anteriores → **R$ 0,24 de R$ 0,30**.
Estimativa de tarefas/provider, sem fatura individual do solver ou quantificação do tráfego.

1. Provider `GO27024S`, responsáveis opcionais desligados somente no processo de smoke:
   sucesso, 15 fichas públicas completas, 130 páginas anunciadas, um captcha.
2. Dois jobs reais, executados por `queue:work --once` na fila privada em banco exclusivo
   `oficialdata_tjgo_homologacao_20261008`, schema sem dados clonado da produção. Páginas 1–8:
   114 vínculos e checkpoint 9. Segundo job retomou na página 5. Um captcha, seguintes sem novo solver.
3. Novo processo de worker retomou o job guardado no banco a partir da página 9; oito jobs
   percorreram até a página 40. Nova sessão comprou um captcha; páginas 10–40 tiveram price zero.
   Resultado total: **562 CNJs públicos únicos**, **16 linhas restritas excluídas**,
   497 fichas de 1º, 64 de 2º e uma sem grau reconhecido (nenhum grau inventado).
   Todas as 562 fichas dessa amostra declararam Ativo; nenhuma prova de descoberta de arquivados.
   Estado final: página 40/130, `proxima_pagina=41`, `limitada=true`, `concluida=false`,
   sem `carteira_buscada_em`. A carteira integral de 130 páginas não foi coletada.
4. Código final, sem desligar responsáveis/alterar timeout em config: novo job e nova OAB
   apenas no banco exclusivo. `carteira_oab=true` veio da fonte real; config responsáveis true,
   timeout 60. Páginas 1–4 confirmadas, 59 vínculos, checkpoint 5 e continuação na fila,
   sem falhas nessa fila. Um captcha; páginas 2–4 price zero. Isso prova o novo contexto
   em quatro páginas reais; a rodada de 40 páginas acima usou config local equivalente para
   omitir responsáveis, não deve ser apresentada como 40 páginas após a alteração final.
5. Retry real do job limitado, com rede impedida no smoke: **zero novas chamadas**,
   562 vínculos preservados, nenhuma conclusão falsa, fila esgotada após retry e um failed job
   esperado pelo teto. `ProgressoOab` devolveu **Parcial**, `concluido=false` e texto 40/130.
   Nenhuma alteração de UI nesta rodada.
6. Descoberta nominal de arquivado: duas sessões (uma página exploratória; depois todas as
   três páginas anunciadas), um captcha cada. A segunda entregou 15+15+10 fichas públicas,
   todas Ativo; não retornou o controle arquivado `5255279-33.2021.8.09.0035`, cujo nome do polo
   passivo foi usado. Não prova ausência de arquivados ou identidade dos homônimos. Busca
   arquivada por nome/CPF/OAB não homologada; não ampliar promessa da consulta por parte.

GETs gratuitos do provider final reconfirmaram arquivado/1º (160 eventos) e ativo/2º (301).
Número curto ambíguo `5032420-51` permaneceu retry, price zero; seleção sem solver não confirmou
ficha. Nenhum ano/unidade foi completado por inferência. Custo gratuito dessas sondas R$ 0.

**Catálogo runtime:** `grupos(PF/PJ)` sem usuário devolveu oito entradas TJGO selecionáveis:
processos em PF/PJ a R$ 3,90; seis negativas a R$ 4,90. É medição, sujeita a plano/acordo/estado,
não nova tabela de preços. Escopo vendável e exclusões no [catálogo](catalogo-operacional.md#oferta-auditada-em-08102026--catálogo-em-execução).
Nenhuma certidão foi emitida novamente, guia paga, gate/preço/card alterado ou cliente/OAB
cadastrado na produção. `credit_transactions` permaneceu vazia no banco exclusivo.

Validação: 55 testes/264 asserções provider/ficha/fonte; 15/81 de carteira em outro banco
exclusivo (`oficialdata_tjgo_regressao_20261008`); Pint em cinco arquivos. Workers de produção
reiniciaram graciosamente e seus três PIDs foram conferidos novos. Nenhuma config ampla foi
recacheada. Fila de homologação/bancos não se confundem com fila ou cadastros de clientes.

Provas privadas: `assets-privados/tjgo-cobertura-auditoria-20261008/` —
`provider-oab-pagina-inteira/resultado.json`, `fila-inicial/manifest.json`,
`fila-retomada/manifest.json`, `fila-codigo-final/manifest.json`, `limite-auditoria.json`,
`arquivado-descoberta-nominal/manifest.json`, `fichas-cnj-gratuitas/` e
`catalogo-runtime.json`, com respostas/roteiros de execução. Fichas/HTMLs ficam privados,
fora do git; não transformar provas da amostra em cobertura integral do TJGO.

Após preservar as provas, ambos os bancos temporários exclusivos foram removidos; a
continuação pendente do smoke final também foi descartada junto ao banco, sem atingir
a fila de produção. `resumo.json` e `sha256.json` consolidam contagens, orçamento e hashes
na pasta privada da auditoria. O objetivo integral permanece em andamento.

<a id="2026-10-08--publicacoes-por-cnj-sem-captcha-ou-custo"></a>

## 2026-10-08 — Publicações por CNJ sem captcha ou custo

Objetivo: provar o acervo `ConsultaPublicacao` separadamente de ficha processual/DJEN,
sem usar o saldo residual autorizado para captcha de carteira. Todos os requests desta
rodada foram diretos, sem solver, login, proxy pago, débito ou persistência de clientes.

GET `ConsultaPublicacao` com `PaginaAtual=2`, `PosicaoPaginaAtual=0/1`, `tipoConsulta=campo`,
`ProcessoNumero=<CNJ pontuado>`, `Localizar=Consultar`:

| Controle | Página | HTTP | Atos confirmados | Páginas anunciadas |
|---|---|---|---|---|
| Ativo `7085858-12.2011.8.09.0051` | 1 | 200 | 15 | 2 |
| Mesmo ativo | 2 | 200 | 1 | 2 |
| Arquivado `5255279-33.2021.8.09.0035` | 1 | 200 | 8 | 1 |

Coletor final revalidou os 24 registros, IDs únicos por relação, CNJ, unidade, magistrado,
tipo, horário literal e texto. Tipos presentes: Decisão Monocrática, Decisão, Sentença,
Despacho. Não afirmar inteiro teor/original ou totalidade histórica. Correção real de encoding:
o meta ISO-8859-1 reaplicava conversão sobre UTF-8 no DOM; entidades numéricas preservam
acentos. Evidência final arquivada já contém `Decisão`, não o resultado anterior com mojibake.

Downloads GET `PaginaAtual=1&Id_Arquivo=558916425` e `543288327`: HTTP 200,
44.499/44.497 bytes, `text/html;charset=iso-8859-1`, sem PDF/Content-Disposition.
O script da origem monta POST com token captcha; nenhum download autenticado/solver feito.
Não contabilizar esses HTMLs como documentos originais obtidos.

Pesquisa nominal de publicações pelo nome publicado no polo passivo do arquivado:
HTTP 200/94.502 bytes, 13 resultados de 13 outros CNJs, controle ausente. Não homologar
identidade ou descoberta de arquivados nem interpretar como negativa. Critério não foi
incorporado ao coletor. Jurisprudência por CNJ devolveu formulário sem registros; controles
por texto ICMS em GET/POST sem token também só formulário (39.359/39.356 bytes), sem marcador
negativo. SDM2 direto 403/5.195 bytes; formulário público legível por ferramenta web não é
prova de resultado nem indisponibilidade universal. Não houve contorno de restrições NATWEB.

Artefatos técnicos novos: `PublicacoesTjgoParser`, `PublicacoesTjgoTransporte`, comando
`tjgo:publicacoes-smoke`, duas fixtures sanitizadas e teste. Ponto auxiliar de egresso
`tjgo_publicacoes_cnj` usa declaração `projudi`, mas transporte recusa saída com proxy e não
tem fallback pago. Não há nova Fonte/card/gate/preço/endpoint de cliente. CLI final na aplicação
confirmou 15 atos na página 1; serviço final confirmou as três páginas da tabela.

Validação: 32 testes/467 asserções (15 de publicações + 17 de egresso), Pint cinco arquivos.
Regressão ampliada com provider e parsers processuais existentes: 84 testes/824 asserções
aprovados. CLI real também confirmou a página 2 (um ato, duas páginas, custo zero).
Formulário vazio/erro, CNJ divergente, página divergente, duplicatas, metadados/IDs/datas
inválidos, HTTP 403 e saída bloqueada/paga não viram positiva/negativa. Fixtures não contêm
textos das decisões ou identidades de partes.

Provas privadas: `assets-privados/tjgo-publicacoes-auditoria-20261008/`, com
`provider-final/` (HTML/JSON de cada página e manifest), `inventario-get/`, `paginas-get/`,
`download-gratuito/`, `jurisprudencia-sem-solver/`, `nominal-nao-homologado/`, `resumo.json`
e hashes de 25 arquivos em `sha256.json`. Sem binários/respostas brutas em docs.
Gasto novo R$ 0; acumulado anterior de captcha permanece estimado R$ 0,24/R$ 0,30.
Escopo comercial mantém oferta anterior; publicações por CNJ têm prova técnica, com
entrega integrada e originais ainda pendentes. Objetivo integral em andamento.

## 2026-10-08 — Entrega de publicações na ficha do processo

Continuação do positivo anterior: endpoint autenticado
`GET /app/processos/{id}/publicacoes-tjgo?pagina=N`, controller single-action e seção
independente na ficha TJGO. CNJ sempre do processo pertencente à conta, inclusive arquivado;
throttle 20/minuto e resposta HTML privada `no-store`. Abre tela sem consultar origem;
cada clique consulta uma página direta, sem fallback pago, débito ou persistência. Texto
escapado por Blade, sem devolver evidência HTML bruta. Paginação e mensagem inconclusiva
não sugerem ausência de atos. Nenhuma fonte/card/preço/gate comercial novo.

Smoke real do controller em banco exclusivo `oficialdata_tjgo_publicacoes_20261008`:
CNJ ativo de controle, página 2, HTTP 200, um ato/Página 2 de 2. Saldo e atributos da ficha
idênticos antes/depois; `credit_transactions` zero antes/depois. Saída direta sem solver
ou proxy pago. Controller autenticado invocado com registro e usuário de teste, sem cadastros
de clientes de produção. Rota presente no `artisan route:list`; cache de rotas publicado.

Seis testes/24 asserções verificaram autenticação, processo de outro dono, outro tribunal,
página inválida, CNJ fixo/página solicitada, saldo/ficha, arquivado, indisponibilidade e escape
de texto. Entrega/parser/egresso finais: 39 testes/493 asserções, Pint quatro arquivos.
Banco exclusivo usado por RefreshDatabase, separado das suítes concorrentes/produção.

Chromium com ficha completa renderizada pelo controller em banco exclusivo: desktop1440 e
celular390, claro/escuro, botão real de alternância, foco, carregamento/desabilitado, expansão
do ato, próxima/anterior, inconclusivo e falha HTTP. Quatro cenários sem overflow horizontal
ou erro JS. Capturas inspecionadas nos dois temas. Fetch das publicações no navegador foi
interceptado com resultados reais preservados; demais chamadas funcionais bloqueadas.
Esse teste visual não substitui o smoke separado do controller/origem acima.

Ao inspecionar a tela, texto parecia perder separadores; HTML bruto confirmou que trechos
já vêm concatenados na relação da origem. Parser passou a conservar br/blocos quando
presentes, com regressão, mas não inventa formatação de original ausente. A relação medida
mantém suas limitações. Não homologar original/PDF por texto longo ou presença de ID de arquivo.

Provas: `assets-privados/tjgo-publicacoes-entrega-20261008/`: resposta real HTML/JSON,
renderização completa, scripts e `visual/` (oito capturas + manifest), resumo/hashes.
Gasto novo zero, saldo de autorização de captcha inalterado. Complemento da ficha disponível
sem cobrança adicional; nominal/originais, carteira integral e demais acervos continuam pendentes.
Banco exclusivo removido após preservar evidências; sem alteração da fila/cadastros de produção.

<a id="2026-10-08--webservices-oficiais-e-responsaveis-gratuitos"></a>

## 2026-10-08 — Webservices oficiais e responsáveis gratuitos

Contrato institucional de acesso automatizado localizado em
`https://transparencia.tjgo.jus.br/ti-comunicacoes/acesso-automatizado` (conteúdo público
indexado; página atual em SPA devolve shell via GET direto). Documenta operações 74/75/76/77
de `/ServicosPublicos`, por GET. Não há contrato de busca por parte/OAB nessas operações.

| Controle | Dados/74 | Movimentos/75 | Responsáveis/77 |
|---|---|---|---|
| Arquivado `5255279-33.2021.8.09.0035` | HTTP 200/2.466 bytes, um CNJ, segredo Não, Arquivado | 200/77.548 bytes, OK, 160 movimentos | 200/3.286 bytes, Juiz + MP, sete advogados |
| Ativo `7085858-12.2011.8.09.0051` | 200/2.622 bytes, um CNJ, segredo Não, Ativo | 200/143.396 bytes, OK, 301 movimentos | 200/2.646 bytes, Relator, seis advogados |

Parâmetros: 74 `PaginaAtual=2&PosicaoPaginaAtual=0&a=<sequência-DV.ano>`; 75/77 usam
`PaginaAtual=3/6&a=<idProcesso>&b=<hashProcesso>` devolvidos pela 74, sem sessão/captcha.
XML real declara ISO-8859-1, respeitado pelo parser nativo. Contagens de movimentos iguais às
fichas anteriores; isso não prova todo acervo do tribunal, descoberta ou originais.
**Correção de contagem:** manifest bruto contou `//advogado` incluindo o campo interno
homônimo, 14/12 elementos. Registros reais `/resposta/advogados/advogado` são sete/seis,
conferidos no resumo privado. Não reinterpretar os elementos filhos como outros advogados.
Operação 76 de pendências não chamada nesta rodada.

Provider final foi à origem com config existente `abrir_responsaveis=true`, sem alteração
global: ficha por número + 74/77, três provas por controle. Arquivado: juiz/grau1/160 eventos;
ativo: relator/grau2/301 eventos; sucesso, `price=0.0`. Sem solver, residencial ou cadastro/
débito de clientes. Complemento por `ResponsaveisPublicosTjgo`, egresso auxiliar direto
`tjgo_servicos_publicos`. Falha opcional não derruba ficha; timeout máximo 15 s por request,
sem fallback pago. Carteira continua omitindo responsáveis opcionais. Mesmo provider/fonte,
normalizer e preços/gates; nenhuma alteração de UI.

66 testes/611 asserções: serviço XML + provider existente + egresso; Pint quatro arquivos.
Testes recusam CNJ divergente, sigilo, hash ausente, operação/versão erradas, DTD/entidades,
HTML/formulário, saída bloqueada/paga; distinguem Juiz/Relator de MP/juiz leigo; preservam
sucesso da ficha quando o serviço opcional não confirma magistrado. Fixtures sanitizadas,
sem nomes de partes/advogados reais. XML de prova escapado, não inserido como markup executável.

Downloads pelo POST exato do JavaScript, sessão pública da relação e token vazio:
IDs públicos 558916425 (ativo) e 524455532 (arquivado), ambos 200/44.558 bytes,
`text/html;charset=iso-8859-1`, formulário, sem PDF/Content-Disposition. Nenhum solver usado;
não repetir afirmação de que o método POST por si só já entrega o original.

Provas em `assets-privados/tjgo-webservices-auditoria-20261008/`: `servicos-origem/` XMLs e
manifest bruto; `provider-final/` dados, provas escapadas, manifest; `downloads-sem-token/`,
três scripts, `resumo.json` e hashes de 31 arquivos. Gasto novo zero; orçamento autorizado
de captcha permanece R$ 0,24 estimados/R$ 0,30. Originais, descoberta de arquivados,
carteira integral e demais acervos seguem pendentes.

### Continuação da operação 76 e normalização — 08/10/2026

Após a medição anterior, GET público `ServicosPublicos?PaginaAtual=4&a=<id>&b=<hash>`:
arquivado de controle 200/189 bytes, XML operação76/versão1, zero pendências/conclusões/
audiências; ativo 200/1.875 bytes, cinco pendências e zero conclusões/audiências.
Sem solver/proxy/sessão contratada/débito. Metadados técnicos positivos, sem entrega nova.

Campos reais: pendenciaTipo, responsavel, dataInicio, dataFim, dataLimite, liberadoAte,
status. Tipos/status incluem liberação de acesso, intimação aguardando leitura e decurso
de prazo. Datas preservadas literalmente nas provas privadas; não concluir prazo jurídico,
identidade de destinatário do produto, permissão de inteiro teor ou aviso processual ao
usuário a partir dessas listas. Vazio no arquivado não prova negativa geral.

Prova adicional offline: `TjgoProjudiProcessosFonte::normalizar` recebeu os dados reais
enriquecidos do provider e preservou juiz no registro1g/relator no2g. Não consultou origem
ou cobrou. Nomes do resultado real em UTF-8 válido e sem mojibake, conferidos sem exposição
nas saídas. Respostas normalizadas adicionadas às evidências privadas.

Pasta privada anterior ampliada com `pendencias-origem/`, script e dois JSONs normalizados;
resumo/hashes atualizados. As provas iniciais permanecem preservadas. Gasto novo zero.

<a id="2026-10-08--proad-publico-metadados-validados"></a>

## 2026-10-08 — PROAD público: metadados validados

Retomada do arquivado administrativo institucional `202402000485357`, divulgado na Portaria
185/2024. O TJGO anunciou consulta pública sem login/código em 04/04/2025 para procedimentos
sem sigilo; formulário atual distingue andamentos/datas por número e inteiro teor por código.
[Contrato administrativo](proad.md) registra essa distinção e a referência institucional.

Transporte final GET direto
`https://proad-v2.tjgo.jus.br/proad/publico/detalhesProcessoCodigoNumero`, parâmetros
`numeroProcesso=202402000485357`, `codigoAcesso=` vazio. HTTP 200, assunto PORTARIA (CGJ),
status publicado Arquivado. Parser confirmou 21 andamentos datados, 25 metadados tipo/data
de documento e um marco “Arquivado por ...” sem data. A captura anterior de 22 blocos era
correta como blocos HTML, não como 22 movimentos datados. Não atribuir data ao marcador.

CLI final `tjgo:proad-publico-smoke 202402000485357` e serviço final ao vivo confirmados.
Sem solver, login, código privado, proxy, documento original ou persistência/débito de cliente.
Número administrativo de 15 dígitos não entra em campo/acervo CNJ de 20 dígitos. Sem pesquisa
por pessoa/OAB, consulta de inteiro teor, download de links/códigos ou fonte/card/price novo.
Positivo técnico não comprova integralidade, negativos, processos ativos ou demais assuntos.

Artefatos: `ProadPublicoTjgoParser`, `ProadPublicoTjgoTransporte`, comando e fixture somente
de metadados institucionais; egresso auxiliar direto `tjgo_proad_publico`. 28 testes/443
asserções incluindo egresso; Pint cinco arquivos. Identidade, assunto/autuação, datas válidas,
marco com ícone de arquivo e docs sem links desconhecidos obrigatórios; divergências são
inconclusivas, não lista parcial confirmada nem negativa. Bloqueio/proxy recusam sem rede.
Não inferir situação Ativo quando badge estiver ausente; datas literais, sem inferência de fuso.

Provas: `assets-privados/tjgo-proad-auditoria-20261008/`, `coletor-final/` HTML/resultado/
manifest, roteiro, resumo e hashes de cinco arquivos. Gasto novo zero; pendências comerciais
e de inteiro teor permanecem. Nenhuma alteração de UI; revisão visual não se aplica a esta etapa.


## 2026-10-08 — PROAD entrega autenticada gratuita

Continuação da prova técnica anterior; metadados administrativos públicos por número,
sem ampliação da fonte Projudi judicial. Ferramenta `/app/processos/proad-tjgo` autenticada,
ligada ao acervo; GET direto para o endpoint institucional, código vazio, sem solver/proxy pago.
Abertura da tela não consulta a origem. Sem API comercial, fonte/card ou preço avulso novo.

Controller final contra a origem real com usuário e banco exclusivos de validação:
HTTP 200, número `202402000485357`, 21 andamentos datados e 25 metadados. Saldo preservado;
processos judiciais 0 antes/depois, transações 0 antes/depois. Resposta private/no-store;
prova bruta não exposta. Não gravado no acervo judicial. Banco exclusivo removido depois da
preservação das evidências; nenhuma tabela/dado de cliente alterado.

34 testes/474 asserções (entrega, parser/transporte, egresso), Pint controller/teste. Recusa
sem autenticação, CNJ/número inválido, código fornecido ignorado e sempre vazio na origem,
formulário/403 inconclusivos; HTML de metadados escapado. Rotas duplicadas idênticas de PROAD
/publicações retiradas; uma rota por entrega e cache/runtime conferidos.

Chromium: desktop 1440 e celular 390, claro/escuro com alternância real; Inter 16 px nos
campos/conteúdo, foco, botão desabilitado, resultados, recusa de número inválido, falha e
inconclusivo, sem overflow/erro JavaScript. Link do acervo conferido nos quatro cenários.
Contraste do link de retorno corrigido após inspeção. Fetch visual interceptado com a
resposta real preservada; origem já conferida separadamente pelo controller, sem nova cobrança.

Evidências privadas: `assets-privados/tjgo-proad-entrega-20261008/`, smoke JSON/HTML,
renderizações reais, roteiros, 12 screenshots e manifest, `sha256.json`.
Inteiro teor, ativos, outros assuntos, sigilo, negativas, descoberta e integralidade seguem
sem homologação; documento listado continua apenas metadado, nunca original obtido.

<a id="2026-10-08--retomada-gratuita-matriz-e-editoriais"></a>

## 2026-10-08 — Retomada gratuita, matriz e editoriais

Rodada iniciada 22:17 UTC, runtime 22:20 UTC (19:20 Brasília). **Despesa nova R$ 0**,
zero solver/InfoSimples/proxy pago, sem cliente/OAB/fila/schema/UI alterados. Não foram
reemitidas certidões. Gasto anterior permanece estimado R$ 0,24 de R$ 0,30; saldo residual
R$ 0,06 não utilizado nem transferido para outra frente.

**Revalidação atual dos artefatos e runtime:**

- Hashes de seis pastas anteriores: 199+25+16+37+5+22 = **304 arquivos**, todos presentes
  e iguais aos manifests. Integridade não amplia a abrangência dos smokes originais.
- Rotas PROAD/publicações presentes. `habilitado`, `numero_direto`, `abrir_fichas` e
  `abrir_responsaveis` true, max_fichas 15/TTL 15 min; gate sensível SEEU e `pronta()` false.
- Quatro entradas de sessão TJGO no cache, todas expiradas. Bancos exclusivos anteriores
  foram removidos conforme auditoria anterior; nenhum processo de homologação reiniciado.
  Teto40 permanece no código, checkpoint `limitada=true` não pode avançar. Prova anterior
  40/130/562 não vira prova integral; modo final tinha quatro páginas/59 vínculos.
- `CatalogoFontesAvulsas::grupos(PF/PJ)` sem usuário: oito entradas disponíveis/selecionáveis,
  processos R$ 3,90 e seis negativas R$ 4,90. Valores da medição, sujeitos a plano/acordo.
- Provider final `somente_gratuito=true`: arquivado `5255279-33.2021.8.09.0035`, sucesso,
  grau 1/160 eventos/juiz; ativo `7085858-12.2011.8.09.0051`, sucesso, grau 2/301/relator.
  Identidade exata conferida, price 0. Nenhuma busca nova por CPF/CNPJ/OAB executada.
- Transporte de publicações final: ativo, página 2/2, um ato confirmado, custo 0.
  PROAD final: número institucional `202402000485357`, 21 andamentos/25 metadados,
  originais_obtidos=false, custo 0. Não repetir alegação de original/integralidade.

**Investigações gratuitas novas:**

| Requisição | Resultado | Interpretação |
|---|---|---|
| SEEU consulta pública, host atual e `seeu-consulta-pub` do edital oficial | Ambos GET405, 2.087 bytes, Human Verification/AWS WAF | Bloqueio nesta saída; sem consulta/positivo GO. Não é negativa nem prova de acesso só autenticado |
| ConsultaJurisprudencia atual | GET200, 39.359 bytes, formulário com Turnstile | Sem positivo novo, solver ou tentativa de contornar captcha |
| TJDocs `/pastas/1474` e `/pastas/8102` do menu oficial | Direto 404/Cannot GET; raiz 200 com aplicação JS. Ferramenta web anterior leu shell JS | Não inferir inexistência de súmulas/jurisprudência administrativa; pastas sem conteúdo positivo nesta saída |
| API institucional `acesso_automatizado` | GET200/7.661 bytes, quatro serviços 74/75/76/77 | Contrato atual recuperado diretamente da origem; sem CPF/CNPJ/OAB ou originais documentados |
| API `revista_goiana_jurisprudencia`, page 1/perPage 12 | GET200/33.242 bytes, dez itens/uma página, anos 2016–2025 | Catálogo editorial, não dez anos de acervo judicial integral |
| API `jurisprudencia/informativos_jurisprudencia`, page 1/perPage 12/ano 2026 | GET200/3.155 bytes, nove itens/uma página, meses 1–9 | Catálogo anual medido; PDFs de todos os itens não baixados |
| PDF revista 2025 / edição 64, URL devolvida pelo catálogo | 200/application/pdf/%PDF, 5.802.689 bytes/404 páginas | PDF editorial oficial obtido; 18 seções catalogadas, não original individual de processo |
| PDF informativo setembro/2026, URL devolvida pelo catálogo | 200/application/pdf/%PDF, 5.821.800 bytes/140 páginas | PDF editorial oficial obtido; capa/texto confirmados, não download `Id_Arquivo` Projudi |
| PDF revista 2022 via docs.tjgo | 200/application/pdf/%PDF, 4.418.887 bytes/396 páginas | Edição editorial adicional obtida, sem integrar ou vender fonte nova |

URLs de API localizadas no bundle público da própria SPA, não por suposição. Contrato
exato/limites em [Projudi](projudi.md#editoriais-oficiais--api-publica-verificada-em-08102026).
Referência institucional do endereço SEEU alternativo:
[edital TJGO 01/2024, Anexo III](https://www.tjgo.jus.br/images/img/CCS/docs2/Edital_-_012024_compressed.pdf).
Os PDFs editoriais não encerram pendência de pesquisa/originais do Projudi; nenhuma URL
privada, código PROAD ou login SEEU usados. NATWEB não foi consultado novamente.

103 testes/418 asserções unitárias existentes aprovados (provider/ficha/serviços públicos,
publicações/PROAD/SEEU); são regressões com respostas simuladas, não prova de descoberta.
Sem alteração de interface, revisão visual nova não se aplica a esta rodada.

Provas privadas: `assets-privados/tjgo-retomada-publica-20261008/`, manifests GET/JSON,
respostas/PDFs/metadata `pdfinfo`, scripts, `runtime/`, rotas, `regressao.txt`, auditoria
dos hashes anteriores, resumo e hashes desta rodada. **Pendente:** descoberta arquivada
por CPF/CNPJ/OAB, carteira final ampliada/integral, originais Projudi/SEEU e acervos restantes.
Matriz de entrega/oferta/bloqueios atualizada na ficha e catálogo; objetivo integral ativo.

**Tentativa adicional no navegador:** Chrome existente, perfil novo, headless padrão,
`--no-proxy-server`, sem login/solver/interação com desafios; duas navegações públicas.
Publicações do ativo: 200, formulário/relação, token `g-recaptcha-response` continuou vazio
após 15 segundos. SEEU: 405, tela Human Verification com botão Iniciar, sem formulário
processual. Nenhuma busca/download foi submetido. Capturas/HTMLs em `navegador/`; não
interpretar falha de emissão automática de token nesta tentativa como impossibilidade universal.

<a id="2026-10-08--documentos-publicos-pela-ficha-sem-custo"></a>

## 2026-10-08 — Documentos públicos pela ficha, sem custo

Continuação gratuita da investigação de originais: JS `/js/buscarArquivos.js` e links
efetivos das fichas públicas revelaram fluxo de lista/permissão → HTML → selo PDF/recibo.
Sessões novas anônimas, saída direta, **zero solver/proxy pago/InfoSimples/login/custo**.
Somente GETs dos links publicados; nenhum NATWEB, dado de cliente, fila ou permissão alterado.

JSON de um movimento de decisão por controle retornou uma entrada em ISO-8859-1; primeiro
parse supondo UTF-8 foi inconclusivo por encoding, não por bloqueio. Decodificação correta
confirmou ambas: `AcessoArquivo=1` (Público), `AcessoUsuario=2`, válido e recibo habilitado.
Sete e 15 links de decisão/sentença foram identificados nas fichas, **não coletados integralmente**.
IDs/hashes exclusivamente da ficha/JSON, nenhum inventado/enumerado; arquivos restritos
não foram pedidos. `id_proc=undefined` no link comum reproduz JS com elemento ausente.

| Controle | Tipo/movimento e vínculo com publicações | Downloads gratuitos |
|---|---|---|
| Arquivado `5255279-33.2021.8.09.0035` | Decisão/mov 126; publicação 495415097, 19/01/2026 10:16:25 | HTML 14.350 bytes; PDF selado 13.626/2 páginas; recibo CMS 22.648 bytes; todos HTTP 200 |
| Ativo `7085858-12.2011.8.09.0051` | Monocrática/mov 290; publicação 558916425, 07/09/2026 15:33:31 | HTML 87.604 bytes; PDF selado 68.112/11 páginas; recibo CMS 96.167 bytes; todos HTTP 200 |

PDFs têm `%PDF`, Content-Type application/pdf, CNJ/movimento/data/localizador. Recibos
têm Content-Type Recibo/Projudi e assinatura CMS/PKCS#7. Auditoria offline com OpenSSL
confirmou assinatura externa do recibo e interna do documento (`-noverify`); HTML original
assinado **igual byte a byte** ao HTML público. Assinatura válida aqui significa integridade
CMS, **sem verificação de confiança da cadeia/revogação ou conclusão de valor jurídico**.

Relações de publicações preservadas anteriormente têm o mesmo texto desses dois atos
após normalização explícita (tags/entidades, caixa/espaços/pontuação), correspondência única
por controle; CNJ/data também no PDF. Não atribuir esse documento a outro ato só por CNJ.
Formato original assinado é HTML; PDF com selo é reprodução gerada pela origem. Download
direto `ConsultaPublicacao` e pesquisa `ConsultaJurisprudencia` não foram homologados por isso.

Provas: `assets-privados/tjgo-documentos-ficha-20261008/`, JS público, fichas, JSONs,
HTMLs/PDFs/recibos, CMS interno/original, textos/pdfinfo, manifestações/verificação OpenSSL,
`auditoria-documentos.json`, correspondências, scripts e hashes. Coleta preservou respostas
inteiras privadamente; nenhum texto/identidade PF incluído nos docs/fixtures.
Nenhuma mudança de aplicação/UI, registro/card/gate/preço ou oferta documental nova;
revisão visual nova não se aplica. Saldo autorizado anterior continua R$ 0,24 estimados/R$ 0,30.
Descoberta arquivada por CPF/CNPJ/OAB, carteira além do recorte, pesquisa de jurisprudência
e SEEU GO continuam pendentes; esta prova encerra ausência técnica de documentos obtidos
somente para os dois atos medidos pelo caminho público da ficha.

<a id="2026-10-08--buscas-consentidas-e-paginas-41-a-44"></a>

## 2026-10-08 — Buscas consentidas e páginas 41 a 44

Usuário autorizou a rodada proposta de **R$ 0,12 estimados**, CPF próprio e documentos
associados ao usuário 1. Seleção somente por leitura do sistema: 340 documentos numéricos
(74 PF/266 PJ), 80 processos GO. Identidades e critérios completos somente em evidências
privadas. CNPJ priorizado por ter 19 controles GO; OAB de controle obtida no serviço público
77 do arquivado já conhecido. Nenhuma pesquisa de identidade na internet foi necessária.

Provider final, cache `array` exclusivo da execução; teto de **uma tarefa por critério**,
sem retry pago adicional. Quatro tarefas no total; estimativa configurada R$ 0,03/tarefa,
**R$ 0,12** novos, sem extrato financeiro de liquidação. Orçamento anterior R$ 0,24/R$ 0,30
permanece separado; seus R$ 0,06 remanescentes não foram consumidos. Valores não incluem
medição financeira do tráfego residencial. Sem débito ao cliente/cadastro/consulta persistida
ou alteração da fila, checkpoint, gates, teto de produção ou preço comercial.

| Critério privado | Recorte e resposta real | Custo estimado |
|---|---|---|
| CPF próprio autorizado | Sucesso, página 1/1, zero processos públicos e zero restritos | R$ 0,03 |
| CNPJ do acervo do usuário 1 | Páginas 1–3/1.955, 45 CNJs públicos únicos, zero restritos/truncados; todos Ativo após correção descrita abaixo | R$ 0,03 na primeira; demais R$ 0 |
| OAB vinculada ao arquivado de controle | Páginas 1–4/9, 49 CNJs públicos únicos e 11 linhas restritas excluídas, zero truncadas; todos Ativo após correção; controle arquivado não encontrado nesse recorte | R$ 0,03 na primeira; demais R$ 0 |
| OAB da carteira anterior, modo `carteira_oab=true` | Páginas 41–44/129, 58 CNJs públicos únicos/Ativo, uma linha restrita excluída, zero truncadas | R$ 0,03 na página 41; demais R$ 0 |

Comparação gratuita dos 19 controles do CNPJ por CNJ: **14 Ativo, um Arquivado e quatro
retry/inconclusivos**, custo R$ 0, sem fallback pago. O arquivado não está nas 45 fichas
das primeiras três páginas. Isso comprova alvo PJ com arquivado acessível por número,
**não descoberta desse arquivado por CNPJ**. CPF vazio é somente resultado da consulta;
não representa certidão/ausência histórica, nem valida busca arquivada PF.

Carteira além de 40: 58 CNJs não presentes nos 562 anteriores, união histórica de **620**.
Origem passou de 130 para 129 páginas entre rodadas: não tratar união histórica como
snapshot integral ou checkpoint contínuo atual. Páginas 41–44 foram smoke isolado do
provider, **não execução da fila além do teto**; produção continua até 40/Parcial.

Dois resultados inicialmente traziam `situacao=Falha/Sucesso`. GETs gratuitos das fichas
confirmaram que esses valores eram do fieldset `stjstf` (envio STJ/STF); o campo processual
era **Ativo** em ambos. Parser corrigido para excluir esse bloco na leitura dos campos,
preservando a ficha original. Reparse offline das respostas reais confirmou Ativo/Ativo;
quatro novos casos de regressão incluem Arquivado e ausência do status dos autos.
**125 testes/782 asserções** TJGO aprovados; Pint `--test` aprovado nos dois arquivos.
Sem alteração de interface; nenhuma revisão visual nova requerida para esta correção de parser.

Provas/scripts/critério/seleção e respostas integrais privadas em
`assets-privados/tjgo-consentimento-20261008/`; manifest por critério/tarefa, controles
gratuitos, reparse corrigido e hashes. Descoberta arquivada por documento/OAB permanece
pendente; carteira integral/fila além de 40 não homologadas. Jurisprudência/SEEU e
custas/NATWEB mantêm os limites anteriores. Teto novo de quatro tarefas atingido;
nenhuma quinta tarefa disparada.

<a id="2026-10-09--decisao-da-etapa-sem-despesa"></a>

## 2026-10-09 — Decisão da etapa sem despesa

Revisão iniciada 08/10 23:56 Brasília, concluída após meia-noite. Nenhum solver, proxy de
investigação, nova chamada paga, débito/persistência de cliente, alteração de fila/checkpoint,
teto/gate/preço ou interface. Custo novo R$ 0; orçamento consentido anterior R$ 0,12 consumido
em quatro tarefas, separado dos R$ 0,24 anteriores; R$ 0,06 remanescentes não reutilizados.
Sem medição financeira de liquidação/tráfego residencial.

- Dois controles arquivados distintos: provider final por CNJ `sucesso/Arquivado/price=0`,
  XMLs públicos 74 e 77 HTTP 200/número exato. Solver explicitamente bloqueado por exceção.
- PJ: FK processo→cadastro na conta 1 e documento do cadastro conferidos por leitura;
  nome da parte corresponde após remover acentos/pontuação/espaços e normalizar caixa.
  Não há CNPJ exato na ficha/XML, portanto não atribuir confirmação documental independente.
- OAB: `oabMatricula` da operação 77 corresponde a número+complemento do critério anterior;
  UF não explícita no XML, identidade civil não comprovada. CPF ainda sem controle arquivado.
- Formulários 24/1 HTTP 200/35.402 e 36.731 bytes; três campos de status OAB já limpos pelo
  conector; situação do advogado 3 = Ativo ou Inativo. FAQ oficial reconsultada confirma
  orientação de remover status dos autos. Ausência no recorte não é negativa histórica.
- Função JS de 500 registros somente definida no tipo 24, sem chamada/controle visível;
  não exercitada/homologada. Sem parâmetro explícito de ordenação nos forms medidos.
- Cache runtime: zero entradas de sessão preservadas; buscas consentidas anteriores usaram
  cache array exclusivo. Nenhuma tentativa de paginação/solver paga foi feita nesta revisão.
- Oito entradas do catálogo PF/PJ revalidadas disponíveis (processos R$ 3,90 base, negativas
  R$ 4,90 base); SEEU `pronta=false`. Rotas processuais/PROAD revalidadas no artisan.
- Suíte existente TJGO: **168 testes/1.006 asserções**, sem chamadas externas reais; prova
  de regressão/entrega, não de descoberta arquivada. Sem UI alterada, revisão visual nova não aplicável.

Evidências privadas: `assets-privados/tjgo-fechamento-etapa-20261009/`, scripts,
controles, responses completas provider/XML/forms, vínculo, runtime, rotas, testes,
auditoria e hashes SHA-256. Nenhuma identidade/documento pessoal inserido em docs ou fixtures.
[Recomendação e matriz](README.md#decisao-da-etapa--09102026): **continuar a frente técnica**,
manter oferta limitada existente. Descoberta arquivada, carteira integral, downloads,
jurisprudência e SEEU não encerrados por registrar limites. Proposta de uma tarefa/R$ 0,03
estimados para OAB até nove páginas ainda depende de autorização específica, não executada.

## 2026-10-09 — Competência dos controles corrigida, sem chamada externa

Leitura atual da conta 1: 342 cadastros numéricos (não contagem de documentos únicos),
30 processos com segmento CNJ `8.09`, 15 vínculos PJ/zero PF. A seleção antiga por
`LIKE %809%` incluía 50 autos de outra competência na contagem de 80 supostos GO.
Dos 19 controles PJ testados anteriormente, **15 são GO (14 Ativo/um Arquivado)**;
**quatro são de outro tribunal**, cujos retry/inconclusivos não representam limitação TJGO.
Este registro corrige a classificação anterior sem reescrever o ledger histórico.

Cinco resultados históricos da fonte TJGO associados a dois CNPJs consentidos, nenhum CPF;
nenhum controle PF arquivado selecionável nesse conjunto. Resultados antigos com ficha rasa
ou metadados de uma página não homologam integralidade. Nenhuma sessão válida no cache.
Sem consultas externas, solver, proxy, débito, alteração de cliente/fila/UI. Custo novo R$ 0.

Próximo teste OAB preparado privadamente, não executado: até nove páginas/uma tarefa,
modo padrão sem rede, execução condicionada à autorização específica, cache isolado,
bloqueio da reabertura da busca pelo proxy nas páginas seguintes e de segunda tarefa.
Sintaxe PHP e preparação sem rede aprovadas; nenhuma prova nova de descoberta arquivada.
Evidências: `assets-privados/tjgo-controles-atual-20261009/`, seleção/respostas privadas,
auditoria, critérios derivados, script proposto/preparação e hashes. Recomendação permanece
continuar a frente técnica, com oferta limitada preservada.

## 2026-10-10 — Custos aprovados: OAB nove páginas e jurisprudência positiva

Usuário: “vamos dechar todo aprovo custos”, seguido de “continue”. Autorização abrange
prosseguir nos testes pagos para fechar pendências; não remove proibição de NATWEB,
limites de consentimento ou a obrigação de medir entrega. Quatro tarefas novas de solver,
R$ 0,03 estimados cada/R$ 0,12 total, sem extrato de liquidação/tráfego residencial.
Sem débito a cliente, criação de lote, mudança de fila/checkpoint/teto/gate/preço ou UI.

| Execução | Resultado real | Tarefas / estimativa |
|---|---|---|
| OAB controle páginas 1–5 | Sucesso, 63 CNJs públicos/12 linhas restritas, zero truncadas, controle ausente; tentativa seguinte interrompida, fallback bloqueado | 1 / R$ 0,03 |
| OAB controle páginas 6–9 | Sucesso, 38 públicos/13 restritas, zero truncadas, controle ausente | 1 / R$ 0,03 |
| Jurisprudência por CNJ e ICMS | CNJ sem ementas; ICMS positivo com dez ementas/links e 313 páginas anunciadas | 1 / R$ 0,03 |
| Jurisprudência ICMS/página 2/download | Dez ementas na página 2; um link real retornou PDF de 16 páginas/70.962 bytes, CNJ confirmado no texto | 1 / R$ 0,03 |

União OAB: 101 CNJs públicos únicos, todos Ativo/25 restritas excluídas. Duas sessões,
sem snapshot único nem descoberta arquivada homologada. Ausência no recorte não é negativa.
Tentativa preliminar de jurisprudência usou ponto de egresso incorreto e encerrou antes de
qualquer tarefa; corrigido para chave real do provider, sem custo de solver nessa falha.
Autocomplete público de status via JS retornou sessão expirada em saída direta; inconclusivo,
sem enumeração de códigos ou inferência de exclusividade autenticada.

Provas completas privadas: `assets-privados/tjgo-fechamento-20261010/`, manifestos,
respostas OAB/ementas, JS/formulários, PDF/texto, scripts, auditoria e hashes.
Pesquisa e um download de jurisprudência comprovados tecnicamente; integração/abrangência
no produto ainda pendentes. Originais na ficha, carteira integral, descoberta CPF/CNPJ/OAB,
SEEU e custas seguem trabalhos a executar; não encerrados por documentar limites.

<a id="2026-10-10--entrega-documental-publica-sem-custo"></a>

## 2026-10-10 — Entrega documental pública sem custo

Serviço final medido em dois controles públicos ativo/arquivado: PDF com selo e recibo CMS confirmados; HTML institucional confirmado em ambos (14.350/87.604 bytes). Controller no acervo da conta 1: 51 movimentos, um arquivo público na decisão selecionada, PDF HTTP200/10.537 bytes, saldo e atributos do processo preservados. Zero solver/proxy pago/débito. Custos desta rodada documental R$ 0.

31 testes/94 asserções, Pint e rotas/cache aprovados. Revisão visual das parciais reais/CSS em 1440×1000 e390×844, claro/escuro, alternância/foco/hover/carregamento/erro/inconclusivo, sem overflow nem erro JS; fetch sintético, sem revisão da página autenticada inteira. Falha inicial do ensaio era ausência de charset no HTML do harness, corrigida; produto não apresentava esse diagnóstico.

Evidências privadas `assets-privados/tjgo-documentos-entrega-20261010/`: serviço, HTMLs finais, controller/headers/PDF, testes, scripts, oito capturas e manifestos/hashes. Original HTML/CMS em anexo, nunca executados na view. Não homologa cadeia/revogação, todo o histórico/documentos, sigilo, PROAD ou entrega de jurisprudência.

## 2026-10-10 — Arquivados descobertos por OAB e CNPJ

Cinco tarefas adicionais/R$ 0,15 estimados de solver; total de 10/10 até este registro: nove tarefas/R$ 0,27, sem liquidação/tráfego medidos. Sem débito de cliente ou escrita em processo/carteira.

| Execução | Resultado | Solver estimado |
|---|---|---|
| Autocomplete de status na sessão real | JSON com Arquivado id2/desc2=1; provisório distinto. Preparação seguinte timeout antes do solver | R$ 0 |
| OAB com código1, relação | 15 linhas abreviadas/14 páginas, três restritas; script inicial não abriu abreviados, não prova status | R$ 0,03 |
| OAB com fichas | 12 públicos Arquivado/três restritos, primeira página | R$ 0,03 |
| Provider final OAB arquivado | 14/14 páginas numa sessão, 151 públicos únicos/133 Arquivado/18 outros status, 53 restritos, zero truncadas; controle conhecido recuperado na página2 | R$ 0,03 |
| CNPJ com código1 | 15 linhas anotadas ARQUIVADO/5.418 páginas; parser anterior descartou todas; reparse corrigido e leitura gratuita por CNJ confirmaram 15/15 Arquivado | R$ 0,03 |
| Provider final CNPJ arquivado | 15 públicos Arquivado/página1, zero truncadas/restritos; controle selecionado antes dessa busca recuperado novamente | R$ 0,03 |

A resposta CNPJ do provider foi salva com sucesso antes de variável ausente no script de comparação; auditoria privada reconstruiu a comparação offline, sem repetir rede/solver. Manifesto inicial de erro preservado, auditoria final explicitamente corrige o diagnóstico. 121 testes/626 asserções e Pint; não alterados teto40/checkpoints, UI/API pública ou coleção automática dos dois recortes.

Evidências privadas `assets-privados/tjgo-fechamento-20261010/`: status oficial, duas relações/fichas OAB, 14 respostas do provider, resposta CNPJ, reparse/fichas gratuitas, resposta final/auditoria, scripts e hashes. OAB positiva por critério UF+número+complemento; XML histórico não expõe UF independentemente. CNPJ vinculado à busca/cadastro autorizado; ficha não revela documento exato. Sem garantia de acervo integral, nenhuma negativa histórica inferida. CPF arquivado segue sem controle positivo nesse registro.

## 2026-10-10 — CPF explícito e verificação final

Um CPF de cliente cadastrado na conta1, dentro do consentimento existente, consultado com `status_processo=arquivado`: HTTP/sucesso, zero públicos/restritos, uma página anunciada, zero truncadas; uma tarefa/R$ 0,03 estimados. Isso não prova ausência histórica nem homologa controle PF arquivado. Total de 10/10: dez tarefas/R$ 0,30 estimados de solver, sem liquidação/tráfego residencial medidos. CPF/documento somente em prova privada, nunca em doc/fixture/resposta.

Verificação final após limitar links aos formatos reconhecidos: 122 testes/628 asserções e Pint aprovados; carteira/teto40/checkpoints preservados. Arquivo público sem recibo cujo nome não declara HTML permanece listado com aviso de formato indisponível, sem link HTML presumido. Revisão visual adicional desse estado nos dois temas/desktop/celular: quatro capturas, sem overflow/erros JS, total12 capturas finais. Revisão das parciais/CSS com respostas sintéticas, sem página autenticada inteira. Provas CPF em `assets-privados/tjgo-fechamento-20261010/cpf-arquivado-provider/`; testes/render/capturas finais em `assets-privados/tjgo-documentos-entrega-20261010/`.

## 2026-10-11 — Teste admin e revalidação de origens

GETSEEU público405/2.087 bytes HumanVerification comchallenge.js/captcha.js AWSWAF; sem solver/login, não prova impossibilidade de acesso permitido. GETPJ1 hostpjd200/12.352 bytes com formulário/reCAPTCHA, hostProjudi404/1.269 bytes; sem emissão PDF ou guia. Revalidações sem custo de solver.

Teste admin de arquivados/padrão por OAB/documento implementado, página1–40/POSTJSON EnsureAdmin/CSRF/throttle, sem importação/débito de cliente.49 testes/225 asserções ePint; formulário real/CSS/JS com respostas sintéticas revisados nos dois temas/desktop/celular, oito capturas, sem overflow/erroJS, controles/foco/hover/carregamento/falhas/vazio. Layout/subnav completos não revisados no ensaio visual.

Provas privadas `assets-privados/tjgo-admin-20261011/`, origens/scripts/rotas/testes/capturas/manifestações e hashes. Jurisprudência excluída desta etapa por instrução do usuário.

Smoke do controller final com CNPJ consentido da conta1: HTTP200/sucesso,15 públicos/15 Arquivado, solver estimadoR$0,03. Acervo preservado. Comparação global de saldo durante essa execução retornou diferente; não atribuir essa diferença ao teste nem alegar preservação real de saldo nesse smoke. Controller/provider não chamam serviço de saldo; teste isolado confirma ausência de débito/importação. Manifesto divergente preservado para auditoria, sem repetir chamada paga.

## 2026-10-12 — Resultados da tela admin enviados pelo usuário

Evidência declarada pelo operador, sem nova chamada independente à origem. Arquivados página1:12 públicos listados,11 com situação Arquivado/um com situação de arquivamento qualificada, um grau2 e11 grau1; header de total/restritos/custo dessa página não enviado. Página2:14 públicos/um restrito/zero truncadas,11 páginas anunciadas,14 situações Arquivado. Padrão página1:8 públicos Ativo/um restrito/zero truncadas,uma página anunciada. Não guardar nomes/documentos pessoais nem presumir titularidade da OAB usada como exemplo no formulário.

Página2 arquivada e página1 padrão exibiramR$0,03 estimados cada; custo da página1 arquivada e liquidação/tráfego não informados. Não inferir total pago nem reuso gratuito. Conferência/documentação pelo agente custouR$0, sem rede externa/solver. Confirma fluxo manual e preservação de grau/status no recorte relatado, sem cobertura integral, vínculo documental PF, importação à carteira ou API comercial liberada.

## 2026-10-13 — Consulta sequencial admin em um botão

Sem chamadas à origem/solver: custo novoR$0.7 testes/29 asserções admin aprovados. Ensaio navegador de HTML/JS/CSS reais com resposta sintética e relógio avançado somente no ensaio: todas começa1 mesmo com campo7, deduplica CNJ; Parar/Continuar sem repetir página; falha preserva e retoma página falha; limite40/41 fica parcial; página única anterior não muda início da consulta toda; mudança de total preserva e exige reinício. Oito verificações funcionais aprovadas, sem erroJS. Quatro combinações desktop/celular claro/escuro, alternância/foco/hover/loading/alvos44px, revisão visual. Layout/subnav inteiros excluídos do ensaio. CSS inicial do harness estava desatualizado e foi atualizado aos assets atuais antes de concluir. Provas/scripts/testes/manifesto/capturas/hashes privados `assets-privados/tjgo-admin-todas-20261013/`. Sem homologação nova de cobertura ou importação na carteira.

## 2026-10-13 — Carteira, API e pesquisa das pendências

**Operador:** relatou término do botão admin com11/11 páginas,135 públicos únicos/17 linhas restritas eR$0,03 de solver estimado acumulado. Relato da tela, sem chamada independente adicional, liquidação ou prova de titularidade da inscrição. Sem importação por esse botão.

**Carteira:** replay offline de23 respostas reais históricas (14 arquivados+9 padrão),252 CNJs únicos/252 vínculos temporários,53/25 linhas restritas. Ambos checkpoints concluídos; transação revertida, acervo e inscrições preservados. Custo novoR$0; não declarar importação permanente nem carteira atual ao vivo.19 testes/107 asserções; regressão OAB/provider/fonte183 testes/750 asserções. Catálogo+carteira27 testes/517 asserções após alterações finais. API TJGO:2 testes/13 asserções, preço/orçamento/débito/idempotência/validação/campos na fila. Regressão API ampla detectou expectativa antiga de preço CND Federal (R$1 versusR$4,90 vigente), fora desta mudança; expectativa do catálogo atualizada, suíte do catálogo passou8/410. Não alegar suíte API inteira verde.

Runtime main: acesso API da conta de teste permitido, gate dos dois recortes true e rotas cacheadas. HTTP real POST sem token nem dados pessoais respondeu401; smoke de autenticação/deploy, não execução faturável homologada. Views reais OAB/API com CSS atual revisadas desktop/celular claro/escuro, sem overflow, Inter e protocolo202; ensaio renderizado sem navegação autenticada completa.

**SEEU:** cinco tarefas AWS WAF durante descoberta de host, sessão/formulário, busca de controle anterior e três controles públicos pesquisados. Consulta migrou para `seeu-consulta-pub.pje.jus.br`; formulário/POST chegaram200. Dois dos três CNJs completos com segmento GO retornaram dados, um não encontrado. Links de detalhe remetem à PDPJ. Não emitir negativa histórica nem confundir relação pública com ficha/atos/certidão; gates comerciais preservados, nenhuma chamada InfoSimples. Preço/liquidação destas tarefas e tráfego residencial não medidos; não aplicar estimativa Turnstile deR$0,03. [Memória nacional](../cnj/README.md#consulta-publica-seeu--13102026).

**PJ1:** uma tarefa reCAPTCHA v3 e POST real PJD com CNPJ consentido; HTTP200 HTML exigiu Número do Requerimento (Guia), sem PDF. Nenhuma guia emitida/paga ou atendimento contatado. Solver/tráfego não liquidados, não afirmar gratuidade nem emissão homologada.

Provas privadas: `assets-privados/tjgo-integracao-20261013/` (respostas, scripts, manifestos, replay revertido, testes/capturas). Sessão/cookies/proxy e dados pessoais apenas nesse diretório restrito, nenhum segredo em docs/fixtures. Jurisprudência não executada.


## 2026-10-13 — Continuação da carteira além de40, sem chamada externa

21 testes/136 asserções em banco de testes: percurso1–41 sem repetição, retomada de checkpoint limitado no recorte padrão até45 páginas acumuladas, preservação de checkpoint quando total muda e regressões de deduplicação/falhas. Pint aprovado. Nenhum solver, chamada à origem, custo novo, importação permanente ou alteração de inscrição.

View real renderizada/CSS do produto revisados em desktop1440×1000 e celular390×844, claro/escuro com alternância, Inter e sem overflow. Primeira captura usou cópia antiga do HTML; corrigida, Blade limpo e quatro capturas finais conferidas com texto novo. Layout SPA/scripts externos não exercitados; não alegar navegação autenticada completa. Provas privadas `assets-privados/tjgo-continuacao-20261013/` (testes e capturas/manifesto). Inscrição própria não informada pelo usuário. Homologação real além de40, API autenticada, CPF arquivado, SEEU/PDPJ e certidões restantes não concluídas.


Complemento da rodada: regressão OAB completa133 testes/532 asserções, Pint aprovado. Auditoria offline corrigiu interpretação SEEU: controles já continham ficha pública/metadados/partes, movimentos via AJAX ainda não coletados; entrada PDPJ pública encaminha ao SSO. Contrato/ledger CNJ atualizados. Revisão automática recusou smoke API com token temporário/CNPJ e abertura PDPJ com CNJ, ambos antes da execução; autorizações específicas solicitadas. Nenhum custo novo dessas operações.

Publicação desta alteração: `view:clear` executado e `queue:restart` emitido com sucesso para recarga graciosa após jobs atuais. Não equivale a smoke real da carteira; nenhuma inscrição disparada nesta rodada.


## 2026-10-13 — API autenticada real, protocolo928

Orçamento HTTP200/R$0,40; execução HTTP202/protocolo928; fila de produção concluiu e GET retornou HTTP200/code200,15 registros públicos, página1/5.419 anunciadas, zero fichas truncadas. Recorte arquivado por CNPJ consentido da conta1. Um débito identificado pela FK do lote: transação838, R$0,40. Replay com mesma chave/payload devolveu HTTP202, `Idempotent-Replayed=true`, mesmo protocolo e corpo idêntico; GET/replay preservaram transações. Tokens temporários restritos revogados. Sem webhook configurado na conta.

Tentativa anterior falhou antes do orçamento porque o domínio raiz resolve para127.0.0.1 dentro do container; token12 revogado, zero POST de execução. Host público `api.oficialdata.com.br` funcionou sem mudar DNS/configuração. Provas privadas `assets-privados/tjgo-continuacao-20261013/api-autenticada/`. R$0,40 é débito do produto; custo operacional de solver/tráfego ainda não reconciliado individualmente.

Smoke revelou divergência na especificação: campos do resultado estão diretamente em `data[0]`, sem objeto `tjgo_projudi_processos`. Spec/exemplo corrigidos e paginação documentada. Dois testes TJGO existentes passaram (13 asserções), Pint passou. Novo teste de contrato preparado em `/tmp/tjgo-api-contract-test.txt`, ainda NÃO aplicado/executado: revisão automática indisponível por limite de uso. Revisão visual da documentação alterada ainda pendente.

SEEU: POST AJAX derivado da ficha/sessão respondeu HTTP200, mas corpo informa “Acesso negado! Você não possui permissão para executar esta ação!”. Não é entrega de movimentos nem lista vazia. Zero solver novo nessa tentativa; tráfego não liquidado. Prova privada `assets-privados/tjgo-continuacao-20261013/seeu-movimentos/`. Não repetir por caminho alternativo sem novo contrato autorizado.

## 2026-10-13 — Retomada das verificações

Revisão automática voltou a funcionar. Teste de contrato aplicado/executado: três testes TJGO/29 asserções aprovados, Pint aprovado. View da API renderizada conferida visualmente em1440×1000/390×844, claro/escuro, campos na raiz e paginação; Inter/sem overflow. Ensaio inicial sem CSS por assets antigos foi descartado; repetição com build vigente aprovada. Escopo de renderização parcial, sem SPA autenticada completa. Evidências privadas `assets-privados/tjgo-continuacao-20261013/api-contrato-visual/`.

Conferência read-only do ledger do lote928: um registro `projudi_tjgo`, status sucesso/code200, `custo_reais=0.0300`, `billable=false`, `preco_cliente_reais=null`. Trata-se do custo registrado pelo provider, não de liquidação individual do solver/proxy; débito do cliente segue transação838/R$0,40. Sem nova chamada externa.


## 2026-10-14 — carteira completa e fila acima de 40 reais

Custos previamente autorizados; inscrições públicas de controle, sem atribuição ao usuário. Banco exclusivo `oficialdata_tjgo_homologacao_20261014`, schema das migrations existentes; nenhum vínculo produtivo criado. `BuscarCarteiraOabJob` executado por `queue:work database --once`, com continuação real e provider sem mocks.

| Ensaio | Páginas, restritos e vínculos | Resultado | Solver |
|---|---|---|---|
| Controle histórico GO72924A | 14/14 arquivadas + 9/9 padrão; 78 restritas; 252 CNJs únicos | Concluída apenas após os dois recortes; zero falhas/truncadas | 2 Turnstile; R$ 0,06 estimados |
| Travessia GO47081A | Arquivadas 1–52/1.516; 57 restritas; 723 vínculos | Checkpoint 53, limitada=false, concluida=false; parada de operador no ensaio | 1 Turnstile; R$ 0,03 estimados |
| Retomada em novo processo GO47081A | Arquivadas 53–56; 60 públicos adicionais; 783 vínculos totais | Checkpoint 57; zero repetição/falhas; recorte grande incompleto | 1 Turnstile; R$ 0,03 estimados |

Provas privadas: `assets-privados/tjgo-fechamento-20261014/carteira-{completa,acima40,retomada}/`, com respostas por página/recorte e manifests/checkpoints. Cache array do ensaio não sobrevive ao processo: captcha novo na retomada, checkpoint durável preservado. Despesa estimada total de solver R$ 0,12; liquidação/tráfego não individualizados. Sem saldo/transação de cliente. Não homologar importação produtiva da OAB do usuário: inscrição própria não fornecida, controles apenas no banco exclusivo.

SEEU: ficha/atos/acervo reais no [ledger CNJ](../cnj/smokes.md#2026-10-14--seeu-público-ficha-ajax-e-acervo-reais). CPF arquivado positivo ainda sem cadastro autorizado + CNJ; recontagem atual encontrou zero autos GO vinculados a PF na conta 1. Identidade PF não inventada; ausência histórica não inferida.

Validação final conjunta: 152 testes aprovados, 795 asserções; um teste histórico pulado por fixture privada indisponível. Suítes incluem carteira, SEEU/provider/acervo, seis certidões, pagamento assistido e egresso. Pint aprovado. Evidências `regressao-final.txt` e `pint*.txt` na pasta privada; nenhuma interface alterada nesta rodada.

## 2026-10-14 — CPF informado e ficha documental única

Usuário informou CPF completo de candidata localizada em publicação cível pública; documento preservado mascarado nas provas, ausente de docs/fixtures. Primeira execução: arquivados sucesso/uma página/zero registros públicos ou restritos/zero truncadas; padrão retry por resposta inesperada. Uma repetição diagnóstica do padrão capturou ficha pública única, confirmando falha do provider ao aceitar ficha direta somente em busca por número. Esses dois retries não são negativos da origem.

Provider corrigido e testado: confirmação real final por CPF retornou sucesso, uma ficha pública com polo ativo correspondente à candidata, CNJ completo TJGO, grau1, situação Ativo, movimentos, uma página/zero restritos/truncadas. Não homologa arquivado positivo nem identidade civil em base cadastral independente. Sem cadastro de cliente, importação, fila ou débito de cliente.

Custos previamente autorizados: duas tarefas na execução inicial, uma diagnóstica e uma confirmação final; quatro Turnstile/R$0,12 estimados nesta rodada CPF. Liquidação individual do solver/tráfego não medida. Provas restritas mascaradas em `assets-privados/tjgo-fechamento-20261014/cpf-publico-controle{,-retry,-final}/`; scripts e auditoria `cpf-publico-controle-auditoria.json` com hashes dos13 arquivos. HTML bruto legado mantém encoding original; respostas finais contêm também HTML convertido do provider; hash declarado pela origem antes da máscara não representa o arquivo redigido.

83 testes/407 asserções aprovados (provider, parser de ficha, fonte e admin), incluindo ficha única CPF/CNPJ, situação Ativo/Arquivado, sigilo/campos ausentes e página inexistente. Pint aprovado nos dois arquivos alterados. Nenhuma interface ou gate comercial alterado. CPF arquivado positivo, PDPJ autenticado e certidões assistidas continuam pendentes.

## 2026-10-14 — oferta para clientes e acompanhamento real

Usuário priorizou liberar processos/certidões para clientes acompanharem processos. Auditoria produtiva read-only autenticada em memória como conta não admin: Projudi selecionável/disponível PF/PJ e seis negativas disponíveis para o tipo correspondente; nenhuma liberação especial/admin, alteração de plano/gate ou cobrança. Roteador resolve `tjgo_projudi_processos` e confirma cobertura1º/2º; captcha/residencial habilitados. Preço observado na conta de amostra: processosR$3,90/certidõesR$4,90, sem substituir regras de plano/acordo. Carteira GO continua apresentada como parcial em cobertura geral, sem prometer todo o tribunal.

`VarreduraProcessos` real por CNJ público no banco exclusivo de homologação, transação revertida: primeira leitura registrou155 atos; releitura manteve155, sem atos novos/alertas duplicados. Uma chamada própria por leitura, custo de solverR$0 (modo somente gratuito), última verificação registrada e próxima em21/10; frequência do ensaio7 dias. Sem monitoramento produtivo criado, débito, mensagem a terceiros ou movimento inventado.155 é contagem persistida pelo acervo, não alegação de igualdade com todas as linhas156 da ficha anterior.

Scheduler produtivo confirmou `monitoramento:varrer-processos` horário e carteira OAB semanal. App/quatro workers/scheduler em execução; hashes do provider/fonte iguais nos quatro workers e scheduler. `queue:restart` emitido com sucesso para recarga graciosa da correção documental após jobs atuais; não equivale a recriar containers ou interromper jobs.

Regressão:79 testes/422 asserções aprovados (fonte, motor das seis certidões/estorno, carteira, varredura, expansão e monitorar pelo card). Primeira execução teve78 aprovados/uma falha no teste TCU porque URLs de suporte e comercial são iguais no ambiente. Reexecução com canal de suporte sintético distinto somente no processo de testes passou; nenhuma configuração produtiva ou código TCU alterados. Sem interface alterada.

Evidências privadas: `assets-privados/tjgo-fechamento-20261014/liberacao-{runtime.json,runtime-containers.json,testes.txt,agendamentos.txt,auditoria.json}`, `monitoramento-liberacao-real/manifest.json` e scripts. Oferta comprovada disponível sem esperar CPF arquivado/PDPJ/modalidades assistidas; essas ampliações permanecem pendentes nos contratos, sem anúncio de cobertura integral.

Revalidação posterior do objetivo amplo:127 hashes do manifesto original conferidos, sem ausentes/divergentes. Controle CPF informado continua documentado como Ativo, sem positivo arquivado; entrada das12 espécies assistidas permanece sem cadastros de alvo/requerente. Perguntas consolidadas enviadas para os dados e ações externos. Sonda da sessão Chrome conectou ao CDP, porém `Page.navigate` expirou em12s; processo terminou com erro e aba própria foi fechada no `finally`. Timeout não comprova login ausente, acesso negado ou sucesso PDPJ. Sem credenciais/CNJ enviados, solver, custas ou contato. Auditoria privada `auditoria-objetivo-dependencias-20261014.json`; oferta produtiva preservada, objetivo amplo não concluído.


## 2026-10-15 — Controle TJGO no PDPJ autenticado

Controle público Projudi `5582515-22.2022.8.09.0011` encontrado no portal PDPJ após login humano autorizado: HTTP200, total1, TJGO, sigilo0 e157 movimentos. Prova do acesso e resposta desta origem, sem homologar conector comercial/renovação, documentos, busca por CPF/CNPJ ou cobertura integral. Sem nova despesa. Evidências e limites no [ledger CNJ](../cnj/smokes.md#2026-10-15--pdpj-autenticado-e-consulta-tjgo); gate/roteamento Projudi preservados.


### Localização dos artefatos — organização de 15/10/2026

Os registros anteriores e seus resultados permanecem intactos. Os artefatos foram movidos sem alteração de conteúdo; localização atual:

- `assets-privados/tjgo-admin-20261011` → `assets-privados/tecnico/tribunais/tjgo/tjgo-admin-20261011`.
- `assets-privados/tjgo-admin-todas-20261013` → `assets-privados/tecnico/tribunais/tjgo/tjgo-admin-todas-20261013`.
- `assets-privados/tjgo-arquivados-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-arquivados-20261008`.
- `assets-privados/tjgo-carteira-live-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-carteira-live-20261008`.
- `assets-privados/tjgo-cobertura-auditoria-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-cobertura-auditoria-20261008`.
- `assets-privados/tjgo-cobertura-gratuita-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-cobertura-gratuita-20261008`.
- `assets-privados/tjgo-consentimento-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-consentimento-20261008`.
- `assets-privados/tjgo-continuacao-20261013` → `assets-privados/tecnico/tribunais/tjgo/tjgo-continuacao-20261013`.
- `assets-privados/tjgo-controles-atual-20261009` → `assets-privados/tecnico/tribunais/tjgo/tjgo-controles-atual-20261009`.
- `assets-privados/tjgo-djen-go-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-djen-go-20261008`.
- `assets-privados/tjgo-documentos-entrega-20261010` → `assets-privados/tecnico/tribunais/tjgo/tjgo-documentos-entrega-20261010`.
- `assets-privados/tjgo-documentos-ficha-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-documentos-ficha-20261008`.
- `assets-privados/tjgo-fechamento-20261010` → `assets-privados/tecnico/tribunais/tjgo/tjgo-fechamento-20261010`.
- `assets-privados/tjgo-fechamento-20261014` → `assets-privados/tecnico/tribunais/tjgo/tjgo-fechamento-20261014`.
- `assets-privados/tjgo-fechamento-etapa-20261009` → `assets-privados/tecnico/tribunais/tjgo/tjgo-fechamento-etapa-20261009`.
- `assets-privados/tjgo-integracao-20261013` → `assets-privados/tecnico/tribunais/tjgo/tjgo-integracao-20261013`.
- `assets-privados/tjgo-investigacao-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-investigacao-20261008`.
- `assets-privados/tjgo-numero-direto-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-numero-direto-20261008`.
- `assets-privados/tjgo-oab-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-oab-20261008`.
- `assets-privados/tjgo-proad-auditoria-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-proad-auditoria-20261008`.
- `assets-privados/tjgo-proad-entrega-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-proad-entrega-20261008`.
- `assets-privados/tjgo-publicacoes-auditoria-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-publicacoes-auditoria-20261008`.
- `assets-privados/tjgo-publicacoes-entrega-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-publicacoes-entrega-20261008`.
- `assets-privados/tjgo-retomada-publica-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-retomada-publica-20261008`.
- `assets-privados/tjgo-webservices-auditoria-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-webservices-auditoria-20261008`.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/tecnico` → `storage/app/arquivo-assets-20261015/historico-referencia/tecnico`.


## 2026-11-01 — revisão local de prova PF para o kit

Prova autorizada de 14/10 relida: uma ficha pública por CPF, grau 1/Ativo; não prova arquivado positivo nem identidade civil independente. Referência histórica preservada, sem nova consulta, solver, débito ou habilitação PF.

## 2026-11-02 — publicação autorizada do preset CPF

O preset CPF passou a admitir a prova histórica do Projudi, após autorização do usuário em02/11/2026. Catálogo/saúde e requisitos do alvo continuam obrigatórios. CPF arquivado positivo, PDPJ e acervos físicos permanecem pendentes; não há nova prova externa.

Referências: [contrato Projudi](projudi.md) e [provas](projudi-smokes.md). Bootstrap/catálogo/Blade verificados sem HTTP; nenhuma nova consulta, emissão, solver ou gasto. Este registro comprova a publicação, não novo smoke positivo da origem.

## 2026-12-03: ficha pública por número em paralelo, R$ 0

`GET BuscaProcesso?PaginaAtual=2&ProcessoNumero=<CNJ>` com 17 números do nosso acervo, saída direta, sem
captcha, sem proxy, rodadas de 5: 15 de 17 fichas em 3,1 s, 4,9 MB; graus 1 (13) e 2 (2). As duas que não
conferiram (processos de 2009 e 2015) voltaram `200`, "Dados Processo", 63 KB, sem o número pedido: causa
não apurada. `ResponsaveisPublicosTjgo`: 6 de 6 em 2,2 s. Nenhuma busca por documento nova foi feita.

## 2026-12-03: consulta por grau em produção, com OK do Felipe (2 Turnstiles, R$ 0,06)

Provider de produção (`fe46f4f2`), sem lote e sem cobrar cliente.

| Consulta | Alvo | Status | Entregues | Lidos | Sem ficha | Captcha | Tempo |
|---|---|---|---|---|---|---|---|
| 1º grau | CNPJ do BB | sucesso | 146 (137 no 1º, 9 hoje na Câmara) | 150 | 4 | R$ 0,03 | 140 s |
| 2º grau | CNPJ do BB | sucesso | 37 (9 na Câmara, 28 com recurso ou já julgados) | 150 | 4 | R$ 0 | 12 s |
| 1º grau | CNPJ da casa | nao_encontrado | 0 | 0 | 0 | R$ 0,03 | 15 s |
| 2º grau | CNPJ da casa | nao_encontrado | 0 | 0 | 0 | R$ 0 | não medido |

BB: página 1 de 209 (2.085 páginas na relação); números únicos; juiz ou relator em 145 de 146 e em 37 de 37.
Banda do proxy com fichas residenciais não medida: a lista somou 361 KB. Achado: o grau que reaproveita a
leitura saía sem a evidência da origem; corrigido no PR seguinte.
