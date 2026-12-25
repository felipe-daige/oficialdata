---
status: em-andamento
atualizado: 2026-12-25
owner: OficialData
tags: [provedor, evidencias, cnj]
---

# CNJ — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [improbidade-smokes](improbidade-smokes.md).

## 2026-12-25 — serventia por CNS no Justiça Aberta (R$ 0,00)

`curl -4` do host, sem login: `GET /v1/api/serventias/007567` → 200 ("SERVENTIA EXTRAJUDICIAL DE
OFICIO ÚNICO", atribuições com Registro de Imóveis); `/007567/localizacao` → 200, Coribe/BA (IBGE
2909109); `/00756-7` e `/00.756-7` → 404. `/api/serventias/extrajudiciais` → 401 `{"login":true}`.
Catálogo do ONR tem "01º RI - CORIBE - BA" (ordinal 1). Custo zero, sem solver.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.


<a id="2026-10-08--seeu-revisao-gratuita-no-recorte-go"></a>

## 2026-10-08 — SEEU: revisão gratuita no recorte GO

Entrada/login públicos 200; pesquisa pública 405 Human Verification/AWS WAF, sem solver ou
login. Nenhum InfoSimples chamado e nenhum positivo GO homologado. Gates/roteamento/preço
preservados. Correção da fonte existente: resposta malformada INDETERMINADA, sem falsa negativa
ou acervo parcial; corte do resumo explicitado sem reduzir o total recebido.

Pint aprovado; 75 testes/458 asserções nas suítes SEEU/Projudi/OAB, com HTTP/solver simulados.
Custo efetivo R$ 0. Provas e pendências detalhadas no [ledger TJGO](../tjgo/projudi-smokes.md#2026-10-08--ampliacao-processual-sem-gastos);
contrato do recorte em [Projudi/SEEU](../tjgo/projudi.md#ampliacao-gratuita--contratos-e-limites-verificados-em-08102026).

## 2026-10-12 — ressalva e pesquisa SEEU

Ressalva criminal baseada no PDF 664117 incorporada ao catálogo. Documentação oficial de
certidões e autenticação SEEU consultada gratuitamente; serviço exige acesso autorizado ainda
não comprovado. Nenhuma consulta de pessoa/ato SEEU, custo R$0; nenhum gate SEEU aberto.

Validação: 24 testes/177 asserções TJMS+SEEU aprovados no container e banco isolados; Pint aprovado. Ressalva usa componente compartilhado existente; revisão visual específica deste novo texto não executada. Configuração de produção em cache não foi recarregada nesta etapa.

## 2026-10-13 — SEEU público com controles GO

Cinco tarefas AWS WAF novas: desafio405 → token → redirecionamento/HTTP200 em `seeu-consulta-pub.pje.jus.br`; formulário/POST real, sessão persistente. Controle antigo do usuário não encontrado; três CNJs pesquisados publicamente, dois positivos e um não encontrado. Detalhes apontam PDPJ. Sem login interno, certidão, chamada InfoSimples ou ativação dos gates. Tarefas/tráfego não liquidados, sem custo total presumido. [Contrato observado](README.md#consulta-publica-seeu--13102026). Provas privadas `assets-privados/tjgo-integracao-20261013/seeu-controles/` e irmãos; dados pessoais/cookies/proxy não publicados. Supera o bloqueio histórico do formulário, sem homologar integração comercial.


## 2026-10-13 — Auditoria offline da ficha e entrada PDPJ

Releitura dos controles0/2 em `tjgo-integracao-20261013/seeu-controles` confirmou ficha pública completa de metadados e partes; retifica interpretação anterior de mera relação. Movimentos requerem POST AJAX derivado da sessão, ainda não coletado. GET público sem identificadores da PDPJ/Jus.br chegou ao formulário SSO HTTP200, sem login. Web fetch retornou403, enquanto GET do host chegou200: registrar por caminho, sem indisponibilidade universal. Revisão automática recusou GET com CNJ; não executado, autorização específica solicitada. CustoR$0, sem solver, token ou gates novos. Provas/hashes em `assets-privados/tjgo-continuacao-20261013/`; contrato corrigido no README.

## 2026-10-13 — Movimentos SEEU, tentativa AJAX

POST derivado da ficha e sessão pública existentes retornou HTTP200 com mensagem de acesso negado, não movimentos nem lista vazia. Nenhum solver novo; tráfego não liquidado. Evidências privadas `assets-privados/tjgo-continuacao-20261013/seeu-movimentos/`. Integração de movimentos/SSO continua pendente.


## 2026-10-14 — SEEU público: ficha, AJAX e acervo reais

Continuação e custos autorizados. CNJs de controle GO já encontrados em publicações públicas em 13/10; nenhum CPF/nome/credencial enviados e nenhum contato. Ensaio inicial executou ficha + AJAX imediatamente na mesma sessão e confirmou 107 eventos. A prova anterior de AJAX, com sessão usada depois para outras consultas, retornou Acesso negado/HTTP 200 e não foi aceita como sucesso.

Provider final `seeu_publico` na chave nacional existente entregou:

| Controle público | Comarca e competência | Eventos recebidos | Inválidos conservados no cru | Válidos gravados / replay |
|---|---|---|---|---|
| 0041994-04.2018.8.09.0017 | Bela Vista de Goiás / execução penal | 107 | 1 | 106 / 106 |
| 7000164-10.2024.8.09.0087 | Itumbiara / execução penal | 270 | 4 | 266 / 266 |

CNJs, classe 386, assunto 7791 e sigilo Público conferidos; partes/metadados preservados. Sequência integral 1..última e conteúdo validados, além do HTTP. Normalizado Positiva significa processos encontrados, sem concluir condenação atual ou certidão positiva. `PersistenciaProcessos` em banco exclusivo e rollback preservou grau 1, fonte nacional, capa/partes e todos os 106/266 atos válidos; replay sem duplicação/notificação. Hash só por data/texto teria reduzido os atos a 95/246; sequência própria evita perda de 11/20 eventos.

Provas: `assets-privados/tjgo-fechamento-20261014/seeu-{imediato,provider,final}/` e `seeu-acervo.json`. Primeiro smoke do provider respondeu retry por WAF sem solução; segundo controle passou. Reexecução após correção de Referer confirmou ambos. Uma tarefa AWS WAF explicitamente registrada no ensaio imediato, mais chamadas ao solver nos smokes do provider; os manifests destes últimos não individualizam tarefas/custos. Sem custo individual, saldo, liquidação ou tráfego medidos; não inferir custo zero nem faturamento de cada tentativa. Nenhuma chamada InfoSimples, débito de cliente ou gate comercial alterado.

PDPJ no Chrome humano existente: aba própria em Jus.br chegou ao formulário SSO completo em `sso.cloud.pje.jus.br`, com identificação/senha; nenhum login realizado, outras abas preservadas. Prova `pdpj-sso-completo/`. Falta sessão autorizada/ação humana. Isso não homologa descoberta por CPF, PDPJ ou liberação comercial.

Validação conjunta: 152 testes aprovados / 795 asserções, uma fixture histórica privada ausente (teste pulado); Pint aprovado. Novos testes usam identidade inteiramente sintética. Interface e seis certidões automáticas preservadas. [Ficha TJGO](../tjgo/README.md#homologação-real-de-carteira-e-seeu--14102026).


## 2026-10-15 — PDPJ autenticado e consulta TJGO

Usuário concluiu login gov.br/certificado por VNC no navegador existente. Jus.br autenticado e duas abas próprias, preservando os outros serviços. Portal geral abriu pela raiz em `/home`; primeira entrada `/consulta` presa em Carregando foi superada. Consulta do controle público `5582515-22.2022.8.09.0011` respondeu HTTP200 `/api/v2/processos`, total1, TJGO, sigilo0,157 movimentos/9 partes, CNJ conferido. Formulário SEEU autenticado em `/tela-consulta`; nenhuma consulta criminal por CPF realizada, pois conferência da identidade de teste não coincidiu integralmente com o perfil logado. Entradas temporárias documentais descartadas.

Encadeamento reconhece os dois serviços pelo grupo `pdpj`;30 testes de lógica (16 encadeamento/14 manutenção) aprovados e classificação medida nas abas reais. Execução real do CLI `--alvos pdpj --nova-aba` concluiu os dois alvos `AUTENTICADO`, com sessão `SEM_MANUTENCAO`; prova adicional `encadeamento-cli.json`. Nova opção `--nova-aba` preserva abas existentes. Sem promessa de keep-alive, conector comercial, certidão, acesso sigiloso ou cobertura geral. Provas sanitizadas `assets-privados/pdpj-20261015/{manifest,encadeamento}.json`; resposta bruta permanece privada no RPA. Sem credenciais digitadas pelo agente, solver novo, emissão, InfoSimples, débito de cliente ou desembolso.

## 2026-10-15 — Vigilância PDPJ e contrato DataJud

Monitor parado desde 09/10 foi religado no Chrome humano ativo, sem reiniciar recursos ou copiar
cookies; PDPJ Processos/Criminal passaram a relatar individualmente. Formulários VIVO em ciclos
repetidos; uma leitura indefinida do Processos na raiz recuperou posteriormente. A consulta TJGO
com157 atos já registrada não foi repetida. Renovação após expiração e conector comercial pendentes.

DataJud: POST gratuito `size=0/query.match_none` em índice público retornou HTTP200 com lista vazia
e contagem explícita zero; chave configurada aceita. Não consultou CNJ, pessoa ou certidão. Novos
testes simulam bloqueio/HTML, erro JSON, hits nulos, contagem incompatível e peça inválida: retry.

[matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026); evidências sanitizadas em `assets-privados/auditoria-fontes-proprias-20261015/`.
Custo novo R$0, nenhuma emissão, solver pago ou mensagem externa de teste.


### Localização dos artefatos — organização de 15/10/2026

Os registros anteriores e seus resultados permanecem intactos. Os artefatos foram movidos sem alteração de conteúdo; localização atual:

- `assets-privados/tjgo-continuacao-20261013` → `assets-privados/tecnico/tribunais/tjgo/tjgo-continuacao-20261013`.
- `assets-privados/tjgo-fechamento-20261014` → `assets-privados/tecnico/tribunais/tjgo/tjgo-fechamento-20261014`.
- `assets-privados/tjgo-integracao-20261013` → `assets-privados/tecnico/tribunais/tjgo/tjgo-integracao-20261013`.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.
- `assets-privados/pdpj-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/pdpj-20261015`.
- `assets-privados/tecnico` → `storage/app/arquivo-assets-20261015/historico-referencia/tecnico`.


## 2026-10-16 — DataJud, contrato defensivo e sonda sem processo

DataJud exige array JSON real em `hits.hits`; um objeto vazio não vira lista de peças. Rejeita `error`, timeout declarado e shards falhos, inclusive com peças positivas. Total não pode ser menor que as peças recebidas; negativo exige contagem zero e `relation=eq` (limite inferior `gte` não comprova ausência). Falhas retornam `retry`, preservando o fluxo de saúde existente. Campos opcionais ausentes não são inventados; não há nova garantia sobre atraso ou todos os índices.

Prova gratuita direta às13:44:46 UTC de16/10: POST em `api_publica_tjsp/_search` com `size=0/query.match_none`, sem CNJ ou pessoa; HTTP200, array real vazio, total0/eq, `timed_out=false`, `_shards.failed=0`. Comprova acesso nesse índice, sem consulta processual ou prova dos demais índices.

Validação16/10/2026: oito casos falharam antes da correção (resultado ausente ou relação parcial indevidos); após corrigir,90 testes/333 asserções em seis arquivos passaram, incluindo recuperação e regressão do observador; Pint em quatro arquivos aprovado. Tudo simulado nos testes, sem envio externo. Não há login humano ou OAuth: APIKey estática, rotação manual. O retorno retentável alimenta o observador existente quando a chamada passa pelo resolver; não foi criado outro sistema nem alterado gate, oferta, preço ou fonte comercial. Canário periódico de credencial ainda pendente; validação direta isolada não comprova agendamento nem entrega de alerta. Custo novo R$0, sem mensagem externa de teste ou sessão humana tocada. Evidência sanitizada: `assets-privados/saude-contratos-cgu-datajud-20261016/`. Não comprova renovação PDPJ nem consulta integral.


## 2026-10-16 — Canários DataJud por índice e falha atual

58 alvos independentes derivados de `TribunalCnj::siglas()`, o mesmo mapa utilizado pelo provider para transformar segmento CNJ em índice. Não é nova promessa de cobertura: o canário detecta falha de cada índice esperado, inclusive endpoint não acessível. POST `_search` com `size=0/query.match_none={}`, sem CNJ, pessoa ou resultado processual. Exige lista real vazia, total0/eq, `timed_out=false`, shards falhos0 e nenhum `error`. Timeout segue a configuração do provider, limitado a5–45s, com leitura de stream limitada; não busca chave nova automaticamente. Sucesso de TJAP/TJMT não encerra incidente TJSP ou outro índice.

Recon sem processo: índices TJAP/TJMT devolveram HTTP200 com contrato vazio íntegro, enquanto vários outros sofreram timeout. Pelo canário real, TJSP às14:17:22 UTC retornou ERRO_REDE/HTTP0 após30,37s. Sonda de diagnóstico confirmou cURL28, DNS/TCP/TLS concluídos e sem primeiro byte em30s. Não chama falha de sessão expirada ou chave revogada; sucesso anterior TJSP às13:44 não prova estado atual.

Mesmo `rpa:canario-publico`/`JuntasSessaoVigia`, sem monitor paralelo. Intervalo saudável6h, falha elegível ao reteste10min; comando */10 com trava8min. Ciclo tem orçamento5min e prioriza leituras mais antigas: uma rodada pode adiar alvos quando a origem está lenta, com contagem `adiados` no log; a próxima rodada dá vez aos não medidos. Sinais são gravados imediatamente por alvo, e avisos do ciclo agrupados por motivo ao final. O vigia periódico continua detectando silêncio/falha se o comando for interrompido. Silêncio6h20min, falha técnica sem aprovação20min, lembrete6h e recuperação próprios, mesmos destinatários/e-mail/Telegram; não há teste externo de mensagem.

APIKey usada apenas no header sobre HTTPS, sem seguir redirects; ausente ou URL sem TLS é configuração inválida. Nenhuma chave, cookie, conteúdo da resposta ou documento entra nos logs, espelho ou catálogo. Não há sessão humana/OAuth nem manutenção de login; rotação continua manual, aviso pede conferir credencial e não VNC. HTTP401 (também403 no DataJud, conforme seu provider) é recusa de autenticação;403/429 CGU continuam bloqueio/limite sem presumir chave expirada. Timeout/rede não são ausência de dados. Não altera preço, gate, oferta, fonte comercial ou breaker.

81 testes/449 asserções aprovados (canário, vigia e regressão GeoSampa); Pint em cinco arquivos aprovado. Ensaios cobrem APIKey/header/TLS, POST sem processo, métodos do catálogo, schema por endpoint, timeout/falha parcial, isolamento, limite de ciclo, retomada dos adiados, agrupamento/deduplicação e recuperação, com HTTP/notificações simulados. Evidências sanitizadas: `assets-privados/saude-canarios-apis-20261016/`. Custo novo R$0; nenhuma consulta processual, emissão, solver ou mensagem de teste externa. Execução agendada e varredura completa são provas separadas.

Complemento de prova pelo comando real16/10: TJAP retornou ERRO_REDE/HTTP0 às14:18:33 UTC (30,37s), apesar de200 no recon anterior; TJMT VIVO/HTTP200 às14:19:03 UTC (29,69s). Não é recuperação global do DataJud. Os sinais por índice preservam a oscilação sem classificar como chave revogada ou processo ausente.

Recon concluído14:22 UTC:58 índices esperados,6 HTTP200 (TJAP/TJMT/TRT15/TRT22/TRT23/TRT24) e52 timeouts sob limite de12s. Não equivale a52 quedas comprovadas: essa janela é menor que o timeout normal30s do canário/provider. O canário real já comprovou TJSP/TJAP ERRO_REDE em30s e TJMT aprovado em29,69s. Nenhum outro índice foi promovido a saudável por associação.

Execução automática comprovada16/10: ciclo iniciado14:20:29 UTC e concluído14:25:49 UTC,16 medições/39 adiadas entre os55 índices elegíveis; os três medidos manualmente ainda estavam dentro do próprio intervalo. Log `catalogo=87/houve_falha=true`; não se declarou sucesso global. Orçamento5min impede iniciar outra medição após o prazo, mas a requisição em curso termina no próprio timeout: duração real5min20s, inferior à trava8min. No mesmo ciclo, TJPE/TJPI aprovaram em18,93s/27,99s, enquanto outros índices falharam em30s. Adiados conservam leitura antiga e prioridade na próxima rodada; não são aprovações.

Resposta DataJud que declara `timed_out=true` ou shards falhos é ERRO_REDE (falha da busca), não mudança de schema ou processo ausente. Schema/contagem desconhecidos continuam CONTRATO_ALTERADO.


## Primeira leitura adiada não é falha comprovada — 16/10/2026

- [x] Canário público INICIANDO significa inscrito, ainda sem medição; antes da primeira leitura não pode gerar falha técnica em20min. Só avisa silêncio se ultrapassar6h20min sem concluir a primeira verificação. Quando a primeira medição falha, a janela20min começa nessa medição, sem incluir tempo de fila. Reinscrição após cache limpo preserva estado/data/falha comprovados do espelho, sem rejuvenescer sinal ou apagar incidente. Alvos com falha real continuam avisando e somente VIVO do próprio alvo permite recuperação; não foi apagada marca de incidente para simular normalização.

Falha reproduzida por2 testes antes da correção.73 testes/423 asserções aprovados depois (canário/vigia), com fila/HTTP/notificações simulados, mais cenário de cache limpo; Pint em2 arquivos aprovado. Produção: antes34 INICIANDO classificados falha_publica,18 VIVO e6 ERRO_REDE. Após correção e avanço normal da rodada:28 INICIANDO sem falha,24 VIVO,6 ERRO_REDE com falha preservada. Contagens são fotografias de16/10, sem promover alvos aguardando a saudáveis ou afirmar consulta integral. Nenhuma mensagem externa de teste, consulta paga ou reinício de browser/container. Evidências sanitizadas: `assets-privados/saude-canarios-inicializacao-20261016/`.

Log16/10/2026: corrigida classificação de espera como falha após expansão DataJud; silêncio e falhas reais permanecem independentes.

## 2026-10-20 — supervisão dos dois PDPJ

Às15:09UTC, pdpjprocessos e pdpjseeu enviaram SEM_CHROME, relatos aceitos. Nenhuma consulta/solver/custo, perfil preservado e fechado. Não é recuperação da sessão nem prova de cobertura comercial.


## Infraestrutura central — 20/10/2026, retomada noturna

Em23:57UTC, GET nas entradas PDPJ processos e PDPJ SEEU em abas próprias do serviço comLease chegou ao broker sso.cloud.pje.jus.br. Sem autenticação confirmada, pesquisa ou extração. Keep-alive reativado na cópia persistente.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.

## 2026-11-01 — classificação documental PF do kit

SEEU tem contratos diferentes: caminho público próprio consulta CNJ conhecido; revenda pode declarar documento, mas a prova 200 histórica com CNPJ não valida CPF. Consulta própria por CNJ não é descoberta nacional documental. Manter fora da admissão automática PF e não prometer certidão ou antecedentes completos.

Referências: [contrato SEEU nesta ficha](README.md#seeu-público-próprio-por-cnj--14102026) e `CnjSeeuProcessosFonte`. Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-18 — PDPJ por tribunal pelo Laravel de produção

R$ 0,00 (origem gratuita, sem captcha). Caminho inteiro: `PdpjProvider` → `PdpjTransporte` → atendente no
`rpa-1` → aba própria no Chrome `:90`. Controle positivo = CNPJ do INSS (autorizado como controle); negativo
= nosso CNPJ. Sem nomes nem documentos de partes no registro.

| Tribunal (JTR) | INSS | Nosso CNPJ |
|---|---|---|
| TJES (808) | Positiva, 31.510, 100 na página, alvo achado na parte, 0,8 s | Negativa (`404` "Não foram encontrados registros"), 0,2 s |
| TJPI (818) | Positiva, 41.450, 0,6 s | Negativa, 0,4 s |
| TJRS (821) | Positiva, 247.380, 0,6 s | Negativa, 0,4 s |

Página 2 do TJES pelo cursor `searchAfter`: 100 processos, 1,2 s. Amostra de 100 do TJES: todas as linhas
`TJES`, 96 com uma tramitação e 4 com 1º e 2º grau. Liberadas na mesma data.

## 2026-11-18 — PDPJ: TJAM e TJPR pelo Laravel de produção

R$ 0,00. Mesmo caminho e mesmos alvos da entrada anterior. Sondagem do transporte antes do cadastro: as duas
relações vieram só com a sigla do tribunal pedido (a guarda não recusou nada).

| Tribunal (JTR) | INSS | Nosso CNPJ |
|---|---|---|
| TJAM (804) | Positiva, 96.654, 100 na página, 0,6 s | Negativa, 0,4 s |
| TJPR (816) | Positiva, 144.857, 100 na página, 0,6 s | Negativa, 0,6 s |

TJAM: a amostra de 100 traz a origem `1000` (Juizados de Manaus, a fatia que o DJEN mostra no Projudi) ao lado
da `0001` — a base do PDPJ não sofre o recorte de "acervo migrado" que tirou o e-SAJ da varredura em 06/11.
Medido também, R$ 0: STJ (300) e STF (100) misturam tribunais e TRF1 (401) mistura TRF6 → guarda recusa; TRT
(502/503/515) e TST (500) dão `404` → JT segue na CEAT. Liberadas na mesma data.

## 2026-11-18 — PDPJ: CPF em laço fechado nos cinco tribunais

R$ 0,00. Método: da relação do controle (INSS) no tribunal, ler o CPF de uma parte PF no índice do PDPJ, buscar
pelo CPF no MESMO tribunal e exigir o mesmo processo de volta. Nenhum CPF, nome ou número de processo registrado.

| Tribunal | Transporte (3 CPFs) | Laravel (`PdpjProvider`, 1 CPF) |
|---|---|---|
| TJES | 3/3, só `TJES`, 0,4–0,6 s | mesmo processo, alvo achado na parte |
| TJPI | 3/3, só `TJPI` | idem |
| TJRS | 3/3, só `TJRS` | idem (43 processos, 42 com o alvo; 1 sigiloso sem partes) |
| TJAM | 3/3, só `TJAM` | idem |
| TJPR | 3/3, só `TJPR` | idem |

15/15. `consultas.providers.pdpj.pessoas` passou a `['PJ', 'PF']` na mesma data. Negativo PF não medido em
separado: o `404` é o mesmo contrato do negativo de CNPJ.

## 2026-11-18 — PDPJ: STJ pela tramitação, e o mapa dos 33 tribunais

R$ 0,00. O filtro `tribunal=<JTR>` casa a **tramitação**, não o `siglaTribunal` (que é a origem do processo).
STJ (300): 200/200 linhas em duas páginas com tramitação `STJ` (grau `SUP`), vindas de TJs e TRFs; total 160.442
no controle; nosso CNPJ `404`; CPF em laço fechado 3/3 pelo transporte e 1/1 pelo Laravel. STF (100): só 24/100
com tramitação `STF` — filtro frouxo, fica fora.

Página 1 do controle em todos os JTR (critério: linha com tramitação do tribunal pedido):

| Grupo | Resultado |
|---|---|
| 27 TJs (801–827) | 100/100 em todos; TJRR traz 2 linhas **sem** tramitação (aceitas pela sigla do processo) |
| TRF1–TRF6 (401–406) | 100/100 em todos; TRF1 e TRF6 se misturam no `siglaTribunal` (80/20, 87/13), não na tramitação |
| Tramitação alheia na linha | STJ em TJAM, TJBA, TJRR, TJSP, TRF1, TRF3; TRF5 no TJAL; CJF no TRF3/TRF6 |

🔴 Bug corrigido no mesmo dia: o card escolhia a tramitação ativa de grau mais alto de **qualquer** tribunal — 1 em
100 linhas do TJAM e do TJPR mostrava a Presidência do STJ. `PdpjProvider::linha()` agora usa só as tramitações do
tribunal pedido, e a guarda recusa linha que não tem nem a sigla nem uma tramitação dele.

## 2026-11-18 — PDPJ de reserva: 22 TJs e TRF1–TRF6 provados antes de ligar

R$ 0,00. Mesmos alvos e método (positivo = controle; negativo = nosso CNPJ; CPF de parte PF do índice → busca
pelo CPF devolve o mesmo processo, só com linhas do tribunal pedido). Medido pelo transporte antes do
`config:cache`; as 7 reservas que a composição incluiu foram refeitas pelo `PdpjProvider` depois.

| Grupo | Positivo | Proteção | Nosso CNPJ | CPF laço fechado |
|---|---|---|---|---|
| 22 TJs (AC AL AP BA CE DFT GO MA MT MS MG PA PB PE RJ RN RO RR SC SE SP TO) | 22/22 (`200`, de 441 no TJRR a 1,3 mi no TJSP) | 100/100 em todos | `404` em todos | 69/69 |
| TRF1–TRF6 | 6/6 | 100/100 | `404` | 18/18 |

Total CPF: 87/87. Pelo Laravel, depois de ligar: TJPA, TJPB, TJRN, TJRR, TJTO, TRF2, TRF3, mesmo processo e
alvo achado na parte nos 7.

## 2026-11-18 — PDPJ de reserva por grau

R$ 0,00. O portal não filtra grau (parâmetros do bundle: `tribunal`, `cpfCnpjParte`, `oabRepresentante`,
`numeroProcesso`, `searchAfter`), então a variante `_gN` varre a relação do tribunal até 20 páginas e guarda os
processos com tramitação no grau pedido. Pelo `PdpjProvider`, antes de ligar:

| Variante | Controle | Nosso CNPJ | CPF laço fechado |
|---|---|---|---|
| TJRO g1 | 1.962 só do 1º grau, parcial (acima de 2.000), 12 s | negativo | mesmo processo |
| TRF5 g1 | 1.984, parcial, 14 s | negativo | mesmo processo |
| TJPB g2 | 281, parcial | negativo | mesmo processo |
| TJRR g2 | 32, completa, 3 s | negativo | mesmo processo |
| TJPA g2 | 386, parcial | negativo | mesmo processo |
| TJSE g2 | 141, parcial | negativo | mesmo processo |
| TRF6 g2 | 102, parcial | negativo | mesmo processo |

O resultado detalha 100 e conta todos; "parcial" vira frase no card. Ligado: CNPJ usa TJPA/TJPB/TJRR/TJSE g2,
TJRO/TRF5 g1; CPF usa TJRO g1, TJSE g2, TRF5 g1, TRF6 g2.

## 19/11/2026 — segunda sessão PDPJ (Chrome :97), login pelo certificado

| Quando (UTC) | Gasto | Resultado |
|---|---|---|
| 03:39–03:42 | R$ 0,12 (solver, 6 rodadas, livro `relogin-livro.jsonl`, grupo `pdpj-reserva`) | hCaptcha aceito; gov.br parou na verificação em duas etapas (perfil novo). Sem sessão. |
| 19:52 | R$ 0 | Login humano no :97 (VNC); atendente reserva VIVO. Failover: principal parado, `pdpj/processos/tjes` no controle positivo → `sucesso`, 200, 306 ms na origem, 0,8 s ponta a ponta. |

Cadeia medida: portal → `sso.cloud.pje.jus.br` (Keycloak, botão gov.br) → `sso.acesso.gov.br/login` em ~7 s.

## 2026-11-21 — PDPJ: TSE, TREs, TJMs, STM e TST (os segmentos fora da busca nacional)

R$ 0,00. Pelo `PdpjTransporte` de produção (fila do atendente, Chrome `:90`/`:97`), 02:05–02:55 de SP. Pedido do
Felipe: medir se o PDPJ alcança os 34 tribunais fora da busca nacional. Controles = entes públicos e diretórios
partidários colhidos das próprias relações do PDPJ (INSS → MPF, MPMG, Estado de MG e RS; TSE → partidos, MPSP;
STJ → União/Fazenda Nacional). Nenhum documento ou nome de pessoa física usado ou registrado.

| JTR | Controle | Resultado |
|---|---|---|
| 999 (inválido) | MPF | `500` — código desconhecido não dá `404` |
| TSE (600) | MPF; diretório MDB-SE; MPSP | `200` nos três (32, 14, 114); 100% das linhas com tramitação TSE |
| TRE-SE (625) | diretório MDB-SE | `404` duas vezes — o MESMO documento traz no TSE 14 processos, todos com tramitação TRE-SE |
| TRE-SE (625), TRE-SP (626), TRE-AL (602) | Republicanos-SE, PT municipal SP, MPU (todos de tramitação TRE) | `404` |
| demais TREs (601–627) | MPF matriz | `404` (inconclusivo pelo controle; ver linha acima) |
| TJMSP (926) | MPSP | `200`, 2.875, 100/100 TJMSP (controle TJSP: 147.077) |
| TJMMG (913) | Estado de MG | `200`, 1.515, 100/100 TJMMG (controle TJMG pelo MPMG: 54.716) |
| TJMRS (921) | Estado do RS | `200`, 1.097, 100/100 TJMRS (controle TJRS: 1.078.423) |
| STM (700), JMU (701–712) | MPF; União; Fazenda Nacional | `404` — inconclusivo: sem CNPJ do MPM como controle |
| TST (500) | União | `404` — confirma a JT fora do índice (18/11: INSS) |

Leitura: o PDPJ **filtra** TSE e os três TJMs pelo critério da tramitação, com guarda limpa — cabem no padrão
`PdpjProcessosFonte` (+4 tribunais na busca nacional: 58 → 62), faltando o rito antes de ligar (nosso CNPJ negativo
e CPF em laço fechado). Os TREs **não**: o dado eleitoral do PDPJ só aparece nos processos que subiram ao TSE.
Instabilidade: as duas sessões com `sonda respondeu 503` das 02:23 às ~02:26 e `503` intermitente até 02:55 —
segunda noite seguida no mesmo horário (20/11 02:34).

## 2026-11-21 — PDPJ: rito e ligação de TSE, TJMSP, TJMMG e TJMRS

R$ 0,00. Pedido do Felipe ("pode fazer o rito e ligar"). Pelo transporte de produção, antes de ligar; nenhum CPF,
nome ou número de processo registrado.

| Tribunal | Controle | Linhas do tribunal | J.TR dos números | Graus | CPF laço fechado | Nosso CNPJ |
|---|---|---|---|---|---|---|
| TJMSP (926) | MPSP, 2.875 | 100/100 | `9.26` em 100 | G1 e G2 | 3/3 | `404` |
| TJMMG (913) | Estado de MG, 1.515 | 100/100 | `9.13` em 100 | G1 e G2 | 3/3 | `404` |
| TJMRS (921) | Estado do RS, 1.097 | 100/100 | `9.21` em 100 | G1 e G2 | 3/3 | `404` |
| TSE (600) | MPSP, 114 | 100/100 | origem em 20 TREs (`6.xx`) | `SUP`/3 em 100 | 3/3 | `404` |

Ligadas na mesma data (`config:cache` em app, scheduler e 7 workers; workers com PID novo). Pelo `PdpjProvider`
depois de ligar: controle `sucesso` (114 / 2.875 / 1.515 / 1.097) e nosso CNPJ `nao_encontrado` nos quatro.
Busca nacional: **62 tribunais** (CNPJ 101 pesquisas, CPF 91), 27 UFs.

## 2026-12-02 — PDPJ por grau no TJES

R$ 0. Produção (código de antes do PR, que já varria por grau para a reserva), sessão gov.br viva,
`pagina_maxima` 2 só no smoke para não pesar na sessão.

| Slug | Alvo | Status | Mostrados | Total do grau | Parcial | Tempo |
|---|---|---|---|---|---|---|
| `pdpj/processos/tjes/g1` | CNPJ do INSS (controle) | sucesso | 100 | 200 (todos com tramitação no 1º) | sim (teto do smoke) | 2,0 s |
| `pdpj/processos/tjes/g2` | CNPJ do INSS (controle) | sucesso | 16 | 16 | sim (teto do smoke) | 1,6 s |
| `pdpj/processos/tjes/g1` | CNPJ da casa | nao_encontrado | 0 | 0 | não | 0,2 s |
| `pdpj/processos/tjes/g2` | CNPJ da casa | nao_encontrado | 0 | 0 | não | 0,2 s |

Com o PR, o card vendido do 1º grau traz os 200 em vez de 100 (a reserva continua em 100).

## 2026-12-20 — Reserva do TRF1 por documento

A [prova do segundo grau](../trf1/smokes.md#2026-12-20--segundo-grau-na-busca-nacional)
confirmou 35 CNJs distintos em duas páginas do PDPJ. Amostra parcial no CNPJ institucional de controle, R$ 0,00.

## 2026-12-20 — Reserva na execução por grau

Prova simulada em `tests/Feature/Consultas/ReservaPdpjNaExecucaoTest.php`. O job recebeu
um plano de PJ com PJe de primeiro grau e PDPJ de segundo grau. Ao pausar a fonte própria
antes da execução no mesmo job, a versão anterior devolvia `INDISPONIVEL` para o primeiro
grau no TJPB e no TRF1. A busca nacional da Ficha divide esse plano por sistema. Nos testes
dos dois formatos, cada grau recebeu somente o processo com a tramitação correspondente.
A substituta manteve a chave vendida, os dois preços originais e a identificação do PDPJ. Nenhuma linha extra de cobrança ou estorno.

Nas fatias do TJCE, a reserva combinada ao lado do PJe gerava duas chamadas ao PDPJ
quando a fonte própria caía antes da execução. A correção fez uma chamada na fatia contratada
do PDPJ e devolveu somente a parcela da fonte indisponível.

Também foram cobertos o veto por sobreposição de grau, a falta de sessão, tipos de pessoa
incompatíveis e uma relação parcial sem positivo. R$ 0,00, sem chamada à origem ou emissão.
