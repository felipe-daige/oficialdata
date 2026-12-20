---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [provedor, tjba, smokes]
---

# Evidência operacional — TJBA eproc/e-SAJ

Ledger append-only. Respostas privadas em `assets-privados/smokes/tjba-20261003/`.

## 2026-10-03 — formulário e reconhecimento gratuito

- GET público eproc 1º: HTTP 200, 54.869 bytes, ~0,4 s na sonda inicial; campos de número,
  CPF/CNPJ, nome e OAB e imagem PNG inline. Sem prova de processo ou trilha, custo R$ 0.
- e-SAJ: link oficial HTTP, equivalente HTTPS e consultas `/cpopg/open.do`/`/cposg/open.do`
  com timeout (~13,7 s cada) na saída inicial. Custo R$ 0; contraprova com proxy em curso.
- Host candidato `eproc2g.tjba.jus.br` sem DNS; isso não prova inexistência de outra porta.
- DJEN TJBA (01–02/10, primeira página de 10): 5 links PJe e 5 Projudi; amostra de conveniência,
  não percentual de acervo. Gratuito; resposta inicial em `/tmp/tjba-recon-20261003/djen.txt`.

## 2026-10-04 01:04 UTC (2026-10-03 em SP) — CNPJ INSS e ficha real

Motor `EprocProvider` com portal TJBA ligado só na memória, `max_fichas=1`, saída direta.
Alvo `29979036000140`: **sucesso, 34 processos**, 7,95 s, quatro requisições à origem.
Primeira ficha `5000001-03.2025.8.05.0229`: **29 eventos de 1 a 29**, trilha completa na amostra,
sem chave/login/proxy; o motor seguiu o link de todos os eventos.
Uma imagem resolvida pelo 2Captcha; API informou `cost = 0.0055` (US$), enquanto o motor declarou
`price = R$ 0,015` pela estimativa antiga da família — não confundir os dois nem tratar como
conciliação. Evidências: `eproc/documento-010401/` dentro do diretório privado acima.
Sem persistência de processo ou débito de cliente. A chamada de OCR é paga por nós.

## 2026-10-04 01:05–01:07 UTC (2026-10-03 em SP) — OAB e número

Mesma configuração isolada e saída direta. Uma imagem por chamada, `cost = US$ 0,0055` em cada
resultado da API 2Captcha (estimativa do motor R$ 0,015 não conciliada).

| Eixo | Alvo público | Resultado | Tempo | Origem |
|---|---|---|---|---|
| OAB | `BA040895`, advogada publicada na primeira ficha do INSS | sucesso, 2 processos; ficha amostrada com 29/29 eventos | 7,65 s | 4 requisições |
| Número | `5000001-03.2025.8.05.0229` | sucesso, 1 ficha com 29/29 eventos, número conferido | 7,28 s | 3 requisições |

Artefatos `oab-010556/` e `processo-010654/` no diretório eproc de evidências. Sem chave/login,
sem persistência ou débito de cliente. Prova pontual, não SLA de frescor ou cobertura inteira.

## 2026-10-04 01:07–01:10 UTC (2026-10-03 em SP) — nome, duas etapas

Nome público da autora já encontrada no INSS: `EDINALVA DA SILVA SANTOS`.
Primeiro POST trouxe **Lista de Partes (1 registro)**, com nome e documento mascarado, e link
`acao=processo_consulta_nome_parte_publica&id_pessoa=...`. O parser de relação de processos
retornou `retry` corretamente: é uma lista de pessoas, não ausência de processo.
Script isolado completou o fluxo, com **nova sessão e novo captcha**: selecionou a única pessoa
retornada, seguiu o link na mesma sessão e obteve 1 processo, o mesmo da sonda anterior,
com 29 eventos. Tempo da segunda passagem 8,25 s. Cada passagem consumiu uma imagem:
`cost = US$ 0,0055` em cada resposta 2Captcha; estimativa de motor R$ 0,015 não conciliada.
Artefatos `nome-010733/` e `nome-completo-011022/`. Nenhuma alteração no provider de produção.

## 2026-10-04 01:12 UTC (2026-10-03 em SP) — CPF, apenas desfecho vazio

CPF sintético de exemplo `12345678909`, checksum válido: `nao_encontrado`, marcador real de
resultado vazio, 6,23 s, duas requisições à origem. Uma imagem: `cost = US$ 0,0055` no 2Captcha.
Artefato `documento-011206/`. Isso comprova o caminho e o desfecho negativo, **não ocorrência
positiva de CPF**. Não reconstruir CPF a partir do prefixo mascarado da ficha pública.

## 2026-10-03 — contraprovas de transporte e API do legado e-SAJ (gratuitas)

- `network.json`: DNS e-SAJ resolve `168.228.240.160`, mas HTTP/HTTPS e `/cpopg`/`/cposg`
  estouram conexão direta. `tcp.json`: portas 80/443 em timeout, controle eproc 443 conecta.
- Residencial retornou 504 também em controles TJSP e ipify (`proxy-control.json`), com e sem
  sessão nova. Não usar esse resultado para declarar veto do TJBA. ISP respondeu ipify e eproc,
  mas deu 502 no e-SAJ HTTP/HTTPS (`proxy-more.json`, `esaj-isp.json`). Oracle está desligada.
- Descoberta no JS oficial `script.txt` e HTML `resultado.txt`: base pública
  `https://consultaprocessualapi.tjba.jus.br/api/processos`, sem auth/captcha nestas sondas.
- Número `0000133-19.2010.8.05.0247`: 1 registro `SAJSG`; detalhes pelo `id` dão 69
  movimentações (16/04–30/06/2010) e 3 partes. Nome da mesma parte: 4 registros, 1 SAJPG,
  2 SAJSG e 1 PJE1G. Filtrar origem, não anunciar toda a resposta como e-SAJ.
- Número `0307864-62.2017.8.05.0080`: 2 registros, SAJPG e SAJSG com IDs diferentes. Ficha
  SAJPG: 82 movimentações, 09/10/2017–24/04/2020. Mesmo número em dois graus não é duplicata.
- API CNPJ Brasil Salomão (`44230464000160`), OAB `40895`/`BA040895` e número eproc conhecido
  (`5000001-03.2025.8.05.0229`): 204, sem corpo. Não demonstra ocorrência positiva de OAB/CNPJ;
  eproc não foi encontrado nessa API, apesar de comprovado na origem eproc.
- Artefatos `api_saj_*.json`, `api-deep-resumo.json`, `api-filters-resumo.json` e
  `unificada-resumo.txt`. Dados legados antigos não comprovam atualização corrente da API.

## 2026-10-04 01:15 UTC (2026-10-03 em SP) — filtros adicionais gratuitos

CNPJ INSS na API unificada: timeout em 25,15 s; nome de advogado: erro HTTP, status não
capturado. Nenhum deles é resultado vazio nem valida ocorrência positiva. Resumo
`api-extra-resumo.json`. Seis tarefas de imagem ao todo: US$ 0,033 reportados pelo 2Captcha.

## 2026-10-03 — acompanhamento eproc sem novo captcha

Provider instanciado novamente para cada ficha; configuração somente em memória, sem cookies
da busca original, com `ficha_url` e número conferido. Índices 0/16/33 da relação INSS:

| Processo | Resultado | Eventos | Tempo | Custo reportado motor |
|---|---|---|---|---|
| 5000001-03.2025.8.05.0229 | sucesso | 29/29 | 1,41 s | 0 |
| 5000022-42.2026.8.05.0229 | sucesso | 9/9 | 0,45 s | 0 |
| 5000048-40.2026.8.05.0229 | sucesso | 1/1 | 0,41 s | 0 |

Nenhuma tarefa de captcha adicional. Prova pontual de ficha endereçada fora da sessão, não de
longevidade do hash: repetir após dias antes de afirmar validade permanente. Artefatos
`tjba-ficha.php` e `tjba-ficha-resumo.jsonl` no diretório privado de evidências.

## 2026-10-03 — homologação do código integrado (início)

Autorizado pelo usuário integrar e resolver pendências. Smokes isolados pela fonte/registry/
provider/normalizer novos, sem cobrança ou persistência de cliente. Previstos eproc número,
CNPJ, OAB, nome e CPF (uma imagem cada); SAJ número nos dois graus e nome (gratuitos).
Custo de captcha esperado US$ 0,0055/imagem; estimativa configurada localmente R$ 0,04,
conservadora e não conciliação cambial. Os resultados e custos medidos serão anexados abaixo.

Filtros gratuitos adicionais (`/tmp/tjba-homologar-resumo.json`): CNPJ MPBA timeout 40 s; CNPJ
Odebrecht e OAB 23445/BA23445 retornaram 204; número já conhecido 200 com SAJPG e SAJSG.
Não presumir que campo publicado ou vazio comprova indexação positiva.
Primeiro smoke integrado SAJ revelou incompatibilidade no resumo de partes estruturadas;
corrigida tradução para texto no normalizer, preservando o JSON oficial nos comprovantes.

## 2026-10-04 01:48–01:55 UTC (2026-10-03 em SP) — fontes integradas

| Fonte/eixo | Resultado | Tempo | 2Captcha USD |
|---|---|---|---|
| SAJ 1º número 0307864-62.2017.8.05.0080 | 1 processo, 82 movimentos | 0,47 s | 0 |
| SAJ 2º mesmo número | 1 processo, 296 movimentos (14/08/2019–13/02/2020) | 0,51 s | 0 |
| eproc nome da parte já publicada | 1 processo, 29 eventos | 8,10 s | 0,0055 |
| eproc CNPJ INSS | 34 processos, primeira ficha 29 eventos | 7,94 s | 0,0055 |
| eproc número conhecido, tentativa 1 | retry: captcha incorreto, nunca ausência | 6,80 s | 0,0055 |
| eproc número conhecido, tentativa 2 | 1 processo, 29 eventos | 7,32 s | 0,0055 |
| eproc OAB BA040895 | 2 processos, primeira ficha 29 eventos | 7,60 s | 0,0055 |
| eproc CPF sintético | nao_encontrado | 6,35 s | 0,0055 |
| eproc CPF autorizado pelo usuário, finais 78 | nao_encontrado | 6,55 s | 0,0055 |
| SAJ CPF autorizado pelo usuário, finais 78 | nao_encontrado (204) | 0,34 s | 0 |
| SAJ OAB SP173477, enviada como 173477SP | 133 processos SAJPG, primeira ficha 120 movimentos | 0,89 s | 0 |

Smokes via FonteRegistry → params → ProviderResolver → provider → normalizar, sem cobrança
ou persistência de cliente. Teto de ficha configurado em 1 no processo da sonda: demais linhas
não foram abertas, não confundir zero eventos coletados com ausência de eventos na origem.
Artefatos privados `integrado/`, `tjba-smoke-integrado.php`.

**Descoberta OAB:** `173477` = 204; `173477SP` = 192 registros (133 SAJPG, 59 SAJSG);
`SP173477` = 96 SAIPRO, fora do escopo. Adapter corrigido para `Oab::paraEsaj()`, número+UF
sem zeros artificiais. Resumo `tjba-api-oab-final.json`.

Sete tarefas adicionais: US$ 0,0385; acumulado da sessão: **13 tarefas, US$ 0,0715**.
Estimativa local do custo eproc passou a R$ 0,04/tentativa, não conciliação cambial do gasto USD.
O CPF fornecido não comprovou ocorrência positiva. Revisão automática recusou extrair outros
documentos de terceiros da carteira OAB para novos testes por ausência de autorização específica.
Nenhuma consulta derivada foi executada; CPF/CNPJ positivos no legado seguem sem prova.

## 2026-10-04 02:06 UTC (2026-10-03 em SP) — ativação e validação operacional

Gates eproc TJBA 1º e SAJ ligados em `.env` (escrita mantendo inode). Config publicada em app,
workers 1/2/3 e scheduler; workers recebem restart gracioso. Runtime confirmou fontes
registradas, `pronta=true`, `selecionavel=true` e marca TJBA nas três. Cobertura de monitoramento
BA anuncia **somente grau 1**, do eproc; SAJ histórico fora de acompanhamento/vigilância.
Comando publicado `tjba:processos --sistema=saj --grau=1 --processo=03078646220178050080`: sucesso,
1 processo, custo zero. Não houve débito ou persistência de cliente.

Validação: 22 testes TJBA passaram; conjunto anterior TJBA/eproc/persistência teve 74 testes
passando (antes de acrescentar o teste de apresentação). Pint e diff check dos arquivos da
mudança passaram. Checagens gerais revelaram problemas anteriores: `ccc_ie` sem marca e
expectativas antigas de nomes do TJRJ. Cache de views root-owned corrigido só no container de
teste; nenhuma alteração de vendor.

## 2026-10-04 — PJe 1º/2º, homologação e ativação por número

Evidências/scripts: `/var/www/html/assets-privados/smokes/tjba-pje-20261004/`.
Nenhuma cobrança ou persistência de cliente. Sem proxy nos testes; configuração ISP preparada
para hipótese de IP divergente, porém não utilizada e arquivo temporário removido.

### Ledger Tencent/2Captcha — 19 tarefas

| Tarefa/etapa | Resultado |
|---|---|
| `84026967517`, CNPJ público Brasil Salomão, HTTP inicial | solução 27 s; tabela vazia sem contagem, pesquisa não comprovada |
| `84026976429`, número localizado na API, HTTP inicial | solução 26 s; sem confirmação; referência descartada após indicação de sigilo |
| `84026984240`, navegador | solução 11 s; máscara corrompeu dígitos, execução descartada |
| `84026991069`, INSS/navegador | solução 26 s; espera inicial curta; sem conclusão, token não reaproveitado como prova positiva |
| `84027007241`, INSS/navegador, token novo | solução 26 s; CNPJ positivo no 1º, até 50; movimentos de setembro/2026 |
| `84027022820`, INSS/navegador 2º | solução 26 s; CNPJ positivo, classes de recurso, até 50 |
| `84027030003`, número público conhecido/HTTP corrigido | solução 10 s; 1 processo, confirmou `AJAX:EVENTS_COUNT=1` |
| 3 tarefas integradas: número 1º, número 2º, nome 1º | sucesso; 44/16/44 movimentos, 28,79/17,90/29,07 s; normalizadores conferidos |
| 2 tarefas OAB (SP95207 e BA40895) | sem contagem; `retry`, não prova positiva nem ausência |
| 4 tarefas para variantes de paginação HTTP INSS 1º | falha de filtro/captcha; respostas descartadas, sem documentos derivados |
| 2 tarefas INSS 1º, incluindo token novo na segunda página | primeira filtrada; segunda não comprovada, `retry` |
| `84027147199`, paginação pelo controle NATIVO | solução 21 s; primeira filtrada; página 2 acusa captcha incorreto e devolve 9.985.344 registros gerais |

Uma tentativa adicional no 2º grau falhou no formulário **antes de solicitar captcha**. Diagnósticos
com token antigo e leitura/paginação de fichas não criaram novas tarefas.
Custo efetivo por Tencent não veio na API legada; não atribuir o preço de imagem eproc a este tipo.
Estimativa conservadora configurada: **R$ 0,04/tarefa**, R$ 0,76 para 19 tarefas, não conciliada com
fatura/USD. Não é um valor pago comprovado. APIs gratuitas do TJBA sem tarifa observada.

### Provas operacionais

Fonte → resolver → provider → normalizador: número `0000002-31.1005.8.05.0066` (1º) com
44/44 movimentos em três páginas, foro/vara/distribuição; número `0000008-61.1980.8.05.0228`
(2º) com 16/16 em duas páginas, órgão julgador. Ficha por hash reaberta sem captcha e com
44/44, confirmando slider e contagem. Nome nominal positivo conserva hipótese de identidade.
O código de pesquisa é experimental: **não foi publicado para clientes**.

Gate `TJBA_PJE_HABILITADO=true`, `busca_partes_habilitada=false` fixo. Config publicada em app,
workers 1/2/3 e scheduler; `queue:restart` gracioso. App e worker confirmaram duas fontes prontas,
marca TJBA, acompanhamento por número, nenhum PJe em `fontesPorDocumento()` e cobertura BA
nos graus **1 e 2**. `tjba:processos --sistema=pje` registrado; CPF/CNPJ/nome/OAB bloqueados sem
chamada paga no gate comercial. Eproc/SAJ anteriores preservados.

Validação: **32 testes Bahia/110 asserções**, mais **38 testes persistência/cobertura/ressalvas
com 123 asserções**. Pint dos arquivos novos/comando e diff check passaram. Pest avisa sobre
permissão do cache de resultados em vendor, sem falha dos testes; vendor preservado.

## 2026-10-04 — revisão de completude e Projudi

Autorização: usuário pediu CPF/CNPJ/OAB e todos os movimentos, autorizou selecionar CNPJ/OAB
públicos e informou não ter CPF positivo nem conta de advogado disponível. Sem cobrança ou
persistência de clientes, sem proxy, sem consulta de detalhes restritos.
Artefatos: `assets-privados/smokes/tjba-completude-20261004/`.

| Prova | Resultado | Tarefas Tencent |
|---|---|---:|
| PJe 1º, INSS `29979036000140`, distribuição 30/09/2026 | 50 resultados, 30 na primeira página; ficha `8000780-78.2026.8.05.0096` confirma distribuição 30/09. Filtro diário funciona, mas já excede página/teto | 1 (`84027844556`) |
| PJe 1º, mesmo CNPJ, distribuição 01/01/2026 | HTML sem contagem reconhecida, zero CNJs; indeterminado, nunca ausência comprovada | 1 (`84027854722`) |
| PJe 1º, OAB BA24732 de pauta oficial | HTML sem contagem reconhecida, zero CNJs; não prova carteira vazia | 1 (`84027855322`) |
| Projudi, INSS | 5/5 processos, página 1/1; critérios indicam ATIVO mesmo com status `-1`. Ficha `0011261-07.2024.8.05.0001` tem 112 eventos numerados 1–112 sem lacunas | 1 |
| Projudi, OAB BA60205N publicada nessa ficha | 575/575 CNJs únicos, 21 páginas (28 por página, 15 na última), filtro/total/página conferidos em todas; mesmo recorte ATIVO | 1 |

**5 tarefas novas**, estimativa R$ 0,20; preço real Tencent não conciliado/informado pela API.
Com as 19 anteriores: 24 tarefas, estimativa R$ 0,96, nunca apresentar como custo pago comprovado.
As 21 páginas Projudi não exigiram novo captcha. Nenhuma chamada InfoSimples.

API gratuita: `numOab/24732BA` retornou 85 SAJPG + 11 SAJSG, nenhum PJe/Projudi no alvo.
`cpfCnpj/29979036000140` atingiu timeout de 60 s, não vazio. Referência OAB:
[pauta oficial TJBA](https://www.tjba.jus.br/portal/wp-content/uploads/2022/04/2020-08-26-PAUTA-SAJ-DE-JULGAMENTO-COM-DECISAO-pub-DJE-17-08-20-SAJ.pdf).

Projudi **não integrado comercialmente**. `AcessoPublico` inicia cookies necessários à consulta
avançada. `formEnvia` pagina por POST em `buscas/ProcessosParte`, campos `pagina`,
`coluna=Processo.NUMEROPROCESSO`, `ordem=ASC` e filtros mantidos. Nunca submeter
`formProcessos`: adiciona advogado, não consulta. Status disponíveis: 0 ATIVO, 1 ARQUIVADO,
2 SUSPENSO; falta homologar união dos status e graus. Complemento `N` foi positivo;
`Oab::de` ainda recusa suplementares, não remover a guarda sem adaptar cada provedor.

Correções publicadas: SP com prefixo/região iguais permanece provável até decisão do usuário;
PJe aceita acima de mil eventos, exige total estável entre páginas e calcula fichas truncadas
pelo que realmente abriu. Limite defensivo 100.000 registros/10.000 páginas; excesso falha.
**43 testes/151 asserções**, Pint 4 arquivos e diff check passaram; `queue:restart` transmitido.
1.001 eventos é teste simulado, não smoke real de ficha desse tamanho.

### Contraprovas adicionais — status e número Projudi

Mais **2 tarefas Tencent**, estimativa R$ 0,08 (não fatura comprovada). Nesta revisão: 7 tarefas,
estimativa R$ 0,28; somadas às 19 anteriores: 26 tarefas/estimativa R$ 1,04.

- INSS com `codStatusProcesso=1` (ARQUIVADO): retornou os mesmos 5 CNJs anteriores e os critérios
  oficiais declararam **ATIVO**. A consulta anônima não respeitou a tentativa de incluir
  arquivados. Não afirmar que basta unir três consultas de status para obter carteira integral.
- `numeroProcesso=00112610720248050001`: retorna diretamente a ficha pública, sem relação/contador
  de processos. Mesmo HTML de 367.511 bytes/112 eventos da ficha já conferida; não interpretar
  a falta de contador de relação neste caso como vazio. Fonte comercial Projudi segue ausente.

Sem conta disponível (resposta do usuário), acesso autenticado não testado. Os limites dos
portais públicos impedem garantir todos os processos e atos, inclusive os não publicados.

### Validação manual do usuário — CNPJ e OAB sem complemento

Usuário confirmou 5 resultados na pesquisa INSS. Na OAB pesquisou número `60205`, UF `BA`,
com complemento vazio; informou critérios ATIVO/NÃO segredo, 575 resultados/21 páginas e
copiou os 28 CNJs da página 1. Comparação offline com `tjba-projudi-oab.html` (captura com
complemento N): **28/28 CNJs iguais, na mesma ordem**. Neste alvo, preencher N não foi
necessário para reproduzir a primeira página e o total. Isso não prova que o complemento é
ignorado para toda inscrição nem que as outras 20 páginas sem complemento são idênticas.
Sem nova chamada paga. Para conferência de trilha: processo `0011261-07.2024.8.05.0001`,
referência automatizada de 112 eventos; confirmação manual da ficha ainda pendente.

## 2026-10-04 — conector Projudi integrado

Usuário confirmou manualmente a ficha do processo `0011261-07.2024.8.05.0001`, copiando
os 112 eventos de 1 a 112, de 22/01/2024 até 25/08/2026, além dos polos e capa.
Confirmação de trilha não equivale à validação dos arquivos anexos ou observações dinâmicas.

Três tarefas Tencent adicionais no conector final: INSS CNPJ `29979036000140` = **5 processos**;
OAB `BA60205`, complemento vazio = **575 CNJs únicos em 21 páginas**; número acima =
**112 eventos contínuos**, partes/terceiro e advogado com OAB pública.
Somam **29 tarefas Tencent** nesta investigação (26 anteriores + 3), estimativa adicional
R$ 0,12 e acumulada R$ 1,16. Custo efetivo do solver permanece sem conciliação; são estimativas.
Nenhum proxy necessário e nenhuma persistência em conta de cliente nestas sondas.

Completação pelo endereço oficial de ficha com sessão pública nova: **112 eventos**, zero
captcha, custo de solver R$ 0,00. AcessoPublico → ProcessosParte → DadosProcesso é a sequência
comprovada. Tentativa preliminar sem abrir ProcessosParte não confirmou a ficha e não foi aceita.
Parser de produção conferido offline contra todas as 21 páginas anteriores: 575 únicos;
ficha real: 112 eventos, quatro rótulos de polos, um advogado. Sem chamadas pagas adicionais.
Evidências privadas: `assets-privados/smokes/tjba-completude-20261004/integracao-{cnpj,oab,numero,ficha}.json`.
Relação sem ficha é leitura rasa; fila completa pelo endereço público sem captcha, com CNJ
validado e sem permitir outros hosts. Carteira permanece restrita ao acervo público ATIVO.

## 2026-10-04 — pesquisa autônoma de completude e recursal

Sem credencial ou advogado BA: API unificada retornou 204 para BA60205 nas duas grafias
`60205BA`/`BA60205`, em contraste com 575 processos no Projudi. CNJ confirmado retornou
registro PROJUDI e detalhes 200: 324 linhas, 108 pares data/descrição únicos triplicados.
Portal tem 112 eventos; um evento adicional por data em 31/01/2024, 10/05/2024, 19/08/2024,
08/08/2025. CNPJ INSS timeout 45 s. Chamadas gratuitas, sem captcha/proxy.
DataJud público 200: um registro JE, 109 movimentos, atualização 11/09/2026, sistema Eproc
divergente da ficha Projudi; não assumir equivalência TPU/eventos nem descoberta por identidade.

**Duas tarefas de imagem** no Projudi público recursal: pautas da Primeira Turma 200;
segunda sonda seguiu pauta 8195 na mesma sessão: **21 recursos, página 1 de 1**, com CNJ,
partes, relator/data, sem link direto de ficha. Sessão nova sem validação expirou.
Ainda não integrada como cobertura recursal. Referência US$ 0,0055/imagem; estimativa
US$ 0,011 para essas duas, custo efetivo não conciliado. Total Tencent permanece 29 tarefas.
Evidências em `assets-privados/smokes/tjba-completude-20261004/`: `tjba-api-numero.json`,
`tjba-api-projudi-detalhes.json`, `tjba-datajud-numero.json`, `tjba-busca-resultado.html`,
`tjba-portal-script.js`, `recursal-pautas.html`, `recursal-processos.html`.

## 2026-10-04 — fichas recursais e busca nominal Projudi

Rotas públicas gratuitas `DadosRecurso?codRecurso=` e `DadosProcesso?numeroProcesso=`:
dois CNJs, 0237224-96.2025.8.05.0001 e 0041008-31.2026.8.05.0001, com 81/140 eventos
contínuos, respectivamente. Históricos idênticos nas duas rotas pelo parser de produção.
Sem captcha adicional, login ou proxy.

Duas tarefas Tencent para nome institucional INSTITUTO NACIONAL DO SEGURO SOCIAL:
sonda inicial 200, total 63/3 páginas; conector final via `tjba:processos --nome` sucesso,
63 CNJs únicos/3 páginas, todos `identidade_confirmada=false`, custo retornado R$ 0,04.
Páginas adicionais sem novo captcha. Estimativa das duas tarefas R$ 0,08; custo efetivo
não conciliado. Total Tencent destas investigações: 31 tarefas.
Evidência `integracao-nome.json` em assets-privados/smokes/tjba-completude-20261004/.
Busca nominal não comprova os 63 como carteira do CNPJ INSS (busca documental retorna 5).

## 2026-10-04 — PJe CCM e identidade dos eventos Projudi

PJe CCM: callback público desativa reCAPTCHA (`if (false)`). INSS/CNPJ e BA60205/OAB:
HTTP 200, 31 registros, aviso de apenas 30 primeiros. Sem solver, custo zero. Não resolve
completude. Evidências `pje-ccm-cnpj.html`, `pje-ccm-oab.html` no diretório privado de smokes.
Parser de produção reaplicado às fichas: 0237224-96.2025.8.05.0001, 81 eventos/76 hashes
data-texto; 0041008-31.2026.8.05.0001, 140 eventos/134 hashes. Persistência corrigida pela
sequência oficial, com idempotência e recuperação histórica sem novidades falsas verificadas.
Sondas gratuitas; total Tencent permanece 31 tarefas.

## 2026-10-04 — Militância OAB, coleta integral

OAB BA60205, 01/01/2000–04/10/2026: API pública sem login/solver/proxy, 15.598 linhas.
Coleta de cem validou páginas até 150 e parou na referência CNJ+R1. Sonda de tamanho 1000
foi aceita (16 páginas); leitor final ajustado preserva R1 e retornou 3.841 CNJs únicos,
15.598/15.598 linhas em 16/16 páginas. Duas tentativas anteriores falharam na referência R1;
nenhuma coleção parcial aceita. Comparação independente de capturas confirmou todos os
575 Projudi conhecidos, mais 3.266 CNJs; 2.702 têm arquivamento informado em alguma atuação.
Consulta gratuita; nenhum POST `gerar-certidao`. Custo zero; Tencent permanece 31 tarefas.
Provas privadas `integracao-militancia.json`, `militancia-comparacao.json` e capturas paginadas.

- 2026-10-04 — Militância GET BA60205, 01/01/1900–04/10/2026: 16 páginas integrais, 15.598 atuações/3.841 CNJs, mesmos totais do período 2000. Sem login/captcha/proxy, custo R$ 0, nenhuma emissão de certidão. Evidência `assets-privados/smokes/tjba-completude-20261004/militancia-1900-resumo.json`. Integração carteira: 10 testes/47 asserções; gate habilitado.

- 2026-10-04 — Localizador API por CNJ + seis fichas Projudi da Militância: 126/95/34/31/120/110 eventos (616 total), sem captcha/login/proxy, custo R$ 0. Conector final por CNJ sozinho 00367753520198050001 reconfirmou 126 eventos. Evidências `militancia-classificacao.json` e `militancia-fichas-resumo.json` em assets-privados/smokes/tjba-completude-20261004. Gate localização automática publicado no app, três workers e scheduler. Testes Projudi/roteamento 17/60, Pint aprovado.

- 2026-10-04 — Portal Certidões, CNPJ público INSS 29979036000140, nome/endereço cadastrais reais: emissão gratuita cível modelo 1, ambos polos. Primeiro grau HTTP 200/01404097E, 24.439 linhas/24.412 CNJs, todos documento exato (PJE 24.327/SAIPRO 18/SAJPG 94 linhas). Juizado 200/00051115 negativa e segundo 200/00146352E negativa, incompatíveis com tratar esses acervos como carteira total frente aos positivos Projudi/PJe conhecidos. Sem captcha/proxy/login, R$ 0 de origem; nenhum PDF baixado. Capturas privadas `certidao-inss-*-raw.json`, resumo primeiro grau em assets-privados/smokes/tjba-completude-20261004. Modo interno de descoberta positiva CNPJ 7 testes/28 asserções; ainda fora da vigilância.

- 2026-10-04 — Fonte `tjba_carteira_cnpj` integrada à consulta/vigilância, cadastro confirmado e capacidade PJ; sem acompanhamento por número. Reprodução privada da captura real: 24.439 linhas/24.412 CNJs normalizados dentro de 256 MB, sem nova emissão ou persistência massiva em produção. Integração/provider 13 testes/64 asserções; fluxos vigilância 5/17; Pint aprovado. Suite ampla PartesEVigilancia teve 10 falhas de expectativas de cobertura/preços e não foi declarada aprovada. Gate publicado no app, três workers e scheduler; runtime confirmou fonte pronta e presença na descoberta documental.


### 2026-10-04 — Revalidação isolada de regressões e captura de volume

Sem chamada externa ou nova emissão: testes dos conectores TJBA 69 aprovados/256 asserções (captura privada opcional omitida nesse comando); repetição separada com `TJBA_SMOKE_CERTIDAO_INSS_FILE=/tmp/tjba-inss-certidao-smoke.json` aprovou 6/36, incluindo 24.412 CNJs da certidão já arquivada. Quatro cenários de cobertura aprovados/23 asserções; cadência 1/8 aprovada após fixar data útil. Suíte ampla antes da última correção de calendário: 71 aprovados/7 falhas; seis falhas comerciais de preços de outros serviços permanecem em auditoria. Não prova acompanhamento de todos os CNJs nem carteira integral CPF/CNPJ. Custo adicional R$ 0.

Confirmação final sequencial: `PartesEVigilanciaTest.php` concluiu com **72 aprovados, seis falhas comerciais, 250 asserções**. As quatro correções de cobertura/apresentação/calendário passaram. Não houve erro de tabela ausente nessa rodada.


### 2026-10-04 — Segundo grau: polo obrigatório reconferido na origem

INSS, CNPJ público 29979036000140, identificação cadastral real e modelo cível 1.
POST `/api/pessoaJuridica/` sem `tipoParticipacao`: HTTP 400/44,903 s, erro arquivado
em `assets-privados/smokes/tjba-completude-20261004/certidao-inss-segundo-sem-polo-raw.json`.
Mesmo pedido com `tipoParticipacao=1` (passivo, padrão da UI): HTTP 200/27,158 s,
certidão 00146354E, situação 0, processoList vazio. Captura irmã `certidao-inss-segundo-passivo-raw.json`.
Comparação anterior com ambos 3 também retornou vazio. Não comprova ausência do INSS no PJe.
Conector agora envia polo no cível de segundo grau; criminal conserva transporte anterior;
400 não recebe diagnóstico universal de falha. 44 testes/205 asserções, Pint aprovado;
1 teste de captura de volume omitido por ausência de env nessa rodada. Fonte documental
de descoberta permanece limitada ao primeiro grau homologado. Sem captcha/proxy/login/PDF;
duas consultas públicas gratuitas, custo adicional R$ 0.


### 2026-10-04 — Modelos PJ por classe e integração da recuperação/falência

Quatro POSTs públicos gratuitos a `/api/pessoaJuridicaPrimeiroGrau/`, ambos os polos:
INSS modelos 4/5, HTTP 200 em 0,73/1,06 s, certidões 01404100E/01404101E,
situação 0/listas vazias. Modelo 5 não homologado positivo nem ativado na descoberta.
J A GOMES (Friggoms), CNPJ público 17844545000187, cadastro confirmado SALVADOR/BA:
modelo 4 HTTP 200/0,83 s, certidão 01404102E, 2 linhas/1 CNJ 82243252720258050001,
documento exato/PJE/instância 1/Recuperação Judicial; modelo 1 HTTP 200/1,26 s,
certidão 01404103E, 19 linhas/18 CNJs incluindo o mesmo processo. Nenhum processo
adicional comprovado pelo modelo 4 nesse alvo. Capturas privadas em
`assets-privados/smokes/tjba-completude-20261004/certidao-{inss,friggoms}-modelo-{1,4,5}-raw.json`
(apenas combinações consultadas). Provider+normalizer+persistência deduplicada+
roteamento/catalogação: 71 testes/318 asserções, incluindo replay privado das capturas
Friggoms e INSS 24.412 CNJs. Sem nova emissão nos testes; custo adicional total R$ 0.
Fonte modelo 4 ativa, sem movimentos/CPF/número e sem promessa de carteira integral.

Publicação reconferida: config cache no app/worker-1/worker-2/worker-3/scheduler e queue:restart. Runtime app confirmou chave registrada/pronta, pessoas PJ, modelo 4, leitura por número falsa, custo de origem R$ 0 e presença na lista de fontes por documento.


### 2026-10-04 — Observações públicas das movimentações Projudi

GET público com cookie de AcessoPublico/ProcessosParte para DadosProcesso código
3220240220130, CNJ 00112610720248050001: HTTP 200, sem captcha/proxy/login/cobrança.
112 spans de observações, 16 preenchidos; parser final associou aos eventos
110,109,108,99,91,88,83,78,75,70,46,45,34,30,12,8. Nenhuma chamada adicional de teor.
Capturas privadas `projudi-observacoes-112-raw.html` (bytes ISO-8859-1) e
`projudi-observacoes-112-utf8.html` em assets-privados/smokes/tjba-completude-20261004.
Teste com captura real: grava 112 atos sem teor e reprocessa ficha com observações;
mesmos 112 hashes, 16 teores, zero movimentações novas/históricas adicionais. Testes de
bloco ausente e preservação da descrição aprovados. Projudi/persistência/varredura:
77 testes/269 asserções, Pint e diff-check aprovados. Custo adicional R$ 0;
não comprova conteúdo de anexos ou atos não publicados.


### 2026-10-04 — Documentos públicos Projudi por evento

Conector final, sessão pública nova e ficha CNJ 00112610720248050001/código3220240220130:
sucesso/112 eventos/cinco links. HTMLs 191330005(evento98),180916919(90),157487973(36),
155438202(14) lidos com CNJ exato, SHA e texto no teor. Ata PDF161063680(evento46)
abre HTTP200/application/pdf/76.165bytes; extrator PHP produziu glifos ilegíveis, sem
homologação de teor, permanece pendente. Sessão antiga retornou HTML de expiração200;
repetição em sessão nova confirmou download, sem contornar autenticação.
78 testes/278 asserções (uma captura opcional omitida), Pint/diff-check aprovados;
CNJ divergente mantém pendente e não perde eventos. Limite20 HTMLs/consulta/10s por arquivo,
gate HTML ativo. Custo adicional R$0, sem captcha/proxy/login.


### 2026-10-04 — Ata PDF pública: correção do extrator

Captura privada161063680: TrueType com ToUnicode de um byte, extrator tratava como dois. Corrigida largura pela classe de fonte, preservando Type0/Identity-H. Ata produziu2178 bytes, CNJ e título confirmados; cinco caracteres não mapeados, abaixo do limiar de insuficiência, sem inferir conteúdo ausente. Teste do conector com captura real e regressões de certidões eproc/persistência:63 aprovados/227 asserções,1 captura opcional omitida, Pint aprovado. Documentos PDF agora lidos no mesmo gate dos HTMLs, máximo20/consulta; extração insuficiente permanece pendente. Custo adicional R$0.

Reconsulta real pelo conector em sessão pública nova: sucesso, 112 eventos, cinco documentos publicados lidos e zero documentos pendentes nesta ficha. Isso comprova os cinco links oferecidos publicamente nesta amostra, não todos os documentos dos autos nem a cobertura integral do tribunal.

### 2026-10-04 — Carteira OAB → localização somente por CNJ

Comando final `tjba:processos --sistema=projudi --processo=<CNJ> --json`, sem `ficha_url`, sem persistência de cliente: 00367753520198050001 retornou sucesso/126 eventos; 01215637920198050001 retornou sucesso/120 eventos. Ambos possuem registros de origem e recurso na API; o localizador selecionou a ficha de origem, sem confundir o identificador recursal. Capturas privadas `carteira-cnj-<CNJ>-final.json` no bucket de smokes 20261004. Prova localização automática destes dois processos; não prova carteira completa, atualização independente da turma recursal ou ativação automática de monitoramento (a importação OAB preserva `monitorado=false` nos novos).

### 2026-10-04 — Terceira comparação origem/recursal Projudi

CNJ 00367753520198050001: API indica recurso 1559606229710. GET público `DadosRecurso?codRecurso=1559606229710` exigiu bootstrap AcessoPublico + buscas/ProcessosParte; sem este segundo passo retornou SessionExpired/200, sem prova de bloqueio. Sessão completa abriu HTML de 388.786 bytes, CNJ exato/Primeira Turma Recursal e 126 eventos, sequência 1–126. Comparação por número oficial do evento, descrição e data com a consulta final de origem: zero divergências nos 126. Sem captcha/proxy/login/persistência. Evidências privadas `recursal-ficha-0036775.html` e `recursal-0036775-comparacao.json`. Confirma histórico compartilhado nesta terceira amostra; não demonstra que todos os recursos do tribunal compartilham seus atos com a origem, nem habilita fonte recursal geral.


### 2026-10-04 — Contratos complementares PJe e encaminhamento oficial

GET dos WSDL ConsultaPJe publicados oficialmente: segundo grau HTTP403/118bytes; primeiro grau timeout25s/HTTP000. Nenhuma credencial ou método executado. Não há contrato baixado que comprove descoberta integral por documento/OAB. Contato SETIM confirmado no portal oficial: setim@tjba.jus.br; solicitação revisada no README, não enviada. Esses retornos não provam inexistência do serviço nem impossibilidade com credenciamento.


### 2026-10-04 — Carteira OAB: falha Projudi não é conclusão

Auditoria achou retry do provider interrompendo a fonte sem erro, seguido de carteira_buscada_em atualizado. Corrigido para fontes TJBA: status diferente de sucesso/nao_encontrado lança exceção; demais fontes seguem e os vínculos existentes permanecem, antes de propagar falha ao job. Teste simulado503/retry confirma data nula; carteira/jobs14 aprovados/45 asserções, Pint aprovado. Não é smoke de disponibilidade nem prova de carteira integral.


### 2026-10-04 — Integridade da relação OAB na importação

Guardas antes de vincular relação Projudi: total exato, declaração não truncada, CNJs únicos/segmento805. Captura integracao-oab.json reconferida:575 itens/total575/não truncada/575 únicos/todosTJBA, sem nova chamada paga. Quatro regressões rejeitam truncamento, falta de item, duplicação e outro tribunal, mantendo carteira_buscada_em nulo e zero vínculos dessa fonte. Carteira/jobs18 testes61 asserções e Pint aprovados. Escopo público ATIVO continua parcial.


### 2026-10-04 — Solicitação SETIM enviada

Autorização explícita do usuário para envio. Transporte SMTP configurado Hostinger, de contato@oficialdata.com.br para setim@tjba.jus.br, sem cópia/anexos. Assunto: Canal oficial para integração de consulta e monitoramento processual — OficialData. Aceite confirmado em2026-10-04T23:19:07Z, Message-ID4hydkg0R5Xz3yrd. Texto/recibo privados solicitacao-setim-email.txt e solicitacao-setim-envio.json. Solicita API/credenciamento/cobertura/graus/ativos-arquivados/massa de homologação. Não comprova recebimento em caixa, leitura, resposta ou autorização do tribunal.


### 2026-10-04 — Novas vias públicas: pautas eproc e SAIPRO

Menu oficial eproc abriu200/46.710bytes e publica pauta_audiencias e consulta_publica/sessao_julgamento/index; nenhum link de lista de distribuição encontrado no menu, sem inferir inexistência. Audiências200/55.582bytes: oferece data+competência, CNJ, vara e OAB/UF. POST OABBA40895,01/11/2025–04/10/2026, confirmou OAB no HTML e retornou Nenhum resultado encontrado; POST vara80500003,01/11/2025–31/10/2026 também vazio. Lista de varas oferecida:80500001/80500003, duas unidades piloto. Sessões200/36.942bytes; endpoint público listar_datatables com datas01/11/2025–04/10/2026 retornou JSON200/recordsTotal0/recordsFiltered0/data[]. Sem login/captcha/proxy/custo. Esses vazios não provam carteira vazia nem abrangência, fontes não ativadas sem positivo. Link SAIPRO do portal http://www2.tjba.jus.br/consultaprocessual/index.wsp retornou403/WAF; versãoHTTPS404 na ferramenta web. Não é via utilizável comprovada. Capturas privadas vias-publicas-* no bucket de evidências.

### 2026-10-05 — PJe: partição por data de autuação, OAB e nome do advogado; eproc 2º grau

Sonda privada (tinker no app, sem gravar cliente nem saldo), 1º grau `consultapublicapje`, 2º
`pje2g`. **16 tarefas Tencent pagas** (≈ R$ 0,64 pela estimativa R$ 0,04/tarefa; valor efetivo
do 2Captcha não conciliado). Evidências em
`assets-privados/smokes/tjba-completude-20261004/pje-particao-20261005/`.

- **Ticket Tencent é de uso único:** reenviar o mesmo `ticket/randstr` em nova busca na mesma
  sessão devolveu "A verificação de captcha não está correta". Uma busca = uma tarefa.
- **Total exato abaixo de 50:** INSS `29979036000140`, autuação 01/01/1900–31/12/1990 →
  "42 resultados encontrados", sem aviso de limite, 30 na 1ª página. 01/01/1900–31/12/1994 →
  50 + "somente os 50 primeiros" (teto).
- **Bisseção por data fecha a soma:** folhas 1 + 13 + 28 = 42, igual ao pai; janelas vazias
  responderam "resultados encontrados" sem número (zero provado só pela soma do pai). Toda folha
  ≤ 30 cabe na 1ª página: **o paginador quebrado não é acionado**. 9 tarefas.
- **Referência independente:** os 9/9 CNJs PJE da certidão modelo 1 do INSS com distribuição
  ≤ 1990 estão nos 42. Os 4 com ano CNJ ≤ 1990 e `dataUltimaDistribuicao` em 2006/2012 ficaram
  fora, coerente com o filtro de autuação. A lista do PJe traz linhas com "Baixa Definitiva":
  **o PJe público cobre baixados**, que a certidão exclui.
- **Filtro OAB não funciona:** BA40895 (`40895` e `040895`, UF pelo select) voltou vazio nos dois
  graus, embora a Militância liste 17 CNJs PJe-1º dessa OAB. Não é prova de ausência.
- **Nome do advogado funciona:** `nomeAdv` com o nome publicado na Militância → 28 exatos, em
  1 página. 20 coincidem com a Militância; 14/17 PJe-1º da Militância presentes; os 3 ausentes são
  atuações de um dia (`dtMovInicio = dtMovFinal`); 8 só no PJe (candidatos por nome).
- **Teto num único dia** continua sem partição por data (INSS 30/09/2026, ledger anterior).
- **eproc 2º grau não existe por desenho:** Decreto Judiciário 835/2025 (DJe 3.901, 01/10/2025)
  restringe o eproc a competência delegada (previdenciário contra o INSS, art. 109 §3º CF) nas 2ª e
  3ª Varas Cíveis de Santo Antônio de Jesus; art. 6º manda os recursos ao **PJe do TRF1**. Cópia do
  decreto no diretório privado. DNS público: `eproc2g`, `eproc2`, `eproctr` e variantes sem registro.
- **Bug corrigido:** a lista da certidão manda `dataUltimaDistribuicao` (epoch ms), não
  `dataDistribuicao`; `TjbaCertidoesProvider::processos()` gravava distribuição vazia.

### 2026-10-05 (noite) — PJe por partes implementado: smokes pelo provider final

2Captcha `getstats` do dia: **138 tarefas Tencent, US$ 1,0245** (US$ 0,0074/tarefa ≈ R$ 0,04),
somando as sondagens acima e estes smokes. Evidências no mesmo diretório privado
(`smoke*.out`, `smoke-ba52000-paralelo.txt`).

- CNPJ `17844545000187`: 1º grau 24 processos / 2º grau 13, **1 busca cada**, identidade confirmada.
- OAB BA40895, 1º grau: 28 processos, 20 confirmados pela Militância, 8 pela ficha, 1 busca.
  2º grau: `nao_encontrado` (1 busca).
- Falhas passageiras observadas na origem: AJAX redirect para `login.seam` (274 bytes), `502`, e um
  episódio de alguns minutos com GET recusado. Retentativa por fatia cobre; nada vira ausência.
- Sequencial (primeira versão): OAB BA52000 estourou o tempo em 17 buscas (572 s), deixando 9
  períodos pendentes e a conferência de fichas sem rodar. Corrigido com captchas em lote por nível.
- **Paralelo (versão final):** OAB BA52000, 1º grau → **274 processos, 274 confirmados pela OAB
  (Militância ou ficha), 0 homônimos, 0 períodos pendentes, 33 buscas, 459 s, ~R$ 1,36.** A
  Militância lista 53 CNJs na série PJe dessa OAB: 39 encontrados; dos 14 restantes, 6 são de 2º grau
  (origem 0000) e 8 de 1º grau (provável atuação pontual, como os 3 da BA40895). 232 dos 274 não
  constam na Militância.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/tjba-20261003` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjba-20261003`.
- `assets-privados/smokes/tjba-completude-20261004` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjba-completude-20261004`.
- `assets-privados/smokes/tjba-pje-20261004` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjba-pje-20261004`.

## 2026-10-19 — roteamento por número (u583)

Origem: teste de monitoramento da conta Brasil Salomão (u583), 21:03–21:38 SP. Sete processos PJe
`80…` sem grau foram roteados ao eproc (`tjba_eproc_primeiro_grau`): por processo, uma busca pelo
CNPJ do cliente (`nao_encontrado`) e uma por número (`retry`, captcha R$ 0,04 pago), seguidas de
estorno da varredura. `provedor_custos` #2439–#2452; `fonte_saude_eventos` #2675–#2681.

Smokes autorizados pelo usuário em 19/10, sem cobrança/persistência de cliente:

| Chamada | Desfecho | Tempo | Custo |
|---|---|---|---|
| PJe 1º grau, `8023050-32.2022.8.05.0001` | `sucesso`, 1 processo (Mandado de Segurança Cível) | 30,2 s | R$ 0,04 |
| eproc 1º grau, mesmo número (app e worker) | `retry` antes do POST: 2Captcha `520` | 1,4 s | R$ 0 |

O 2Captcha respondeu `520` a todas as tarefas de imagem a partir de 21:59 SP; o desfecho do eproc
para número alheio fica medido só pelas chamadas do próprio job (`retry`), sem HTML preservado.

## 2026-11-01 — revisão documental eproc para o kit CNPJ

Positivo INSS `29.979.036/0001-40` de 03/10/2026 SP, 34 processos e primeira ficha 29/29 eventos,
referenciado nos registros acima e conferido contra `TjbaEprocPrimeiroGrauFonte`/base eproc.
Candidato PJ restrito ao piloto previdenciário delegado de Santo Antônio de Jesus; recursos
ao TRF1. Sem nova chamada, custo ou prova criminal. Falhas de solver históricas não viram
ausência de processo; catálogo/gates atuais continuam necessários. SAJ CNPJ positivo não
foi demonstrado pelas provas examinadas; número/OAB não substituem essa operação.

## 2026-11-01 — revisão contratual da família de certidões PJ

Base/filhas e leitor documental revisados com o contrato [sistemas.md](sistemas.md),
`TjbaCertidoesProviderDocumentoTest` e fixtures. Separação natureza/instância/juizado,
documento certificado, polos e parcialidade preservados; lista vazia não é negativa por
inferência. Provas históricas de modelos não ampliam juizado criminal PJ, cujo PDF pode
responder cível. Sem emissão ou custo novo; não é revalidação externa de todos os modelos.

## 2026-11-01 — classificação documental PF do kit

Eproc 1º tem CPF autorizado com vazio explícito, sem positivo; sua competência delegada não é o acervo estadual. A resposta SAJ unificada 204 não homologa positivo por grau. PJe 1º/2º têm positivos CNPJ, e Projudi nominal não confirma identidade CPF. As seis capacidades PF ficam sem admissão automática até prova documental específica.

Referências: [sistemas e contratos](sistemas.md) e provas deste ledger. Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Nove modelos PF; inventário/interdição/eleitoral 2º/juizado criminal são exclusivos PF. Nome/endereço informados não são validação cadastral. Veredito vem de situacao, não da lista vazia; ambos os polos ou degradação passiva devem ser declarados. Modelo criminal PF de juizado não valida o ramo PJ defeituoso.

Contrato registra PDFs PF dos nove modelos em 18/09/2026, sobre alvo limpo. Relações populadas de PF e completude não comprovadas; eleitoral 2º pode ser positivo sem relação de processos.

Referências: [contrato dos modelos](../../verticais/advocacia/certidoes-distribuicao-tjba.md), `TjbaDistribuicaoFonteBase` e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-02 — CPF continua sem prova no eproc e no PJe

Duas corridas vazias (eproc 1º grau e PJe 1º grau) com CPF de parte publicada no DJEN em vara de
Salvador. O número do processo é do acervo SAJ, que estas duas fontes não cobrem — o vazio é
coerente com isso e **não** autoriza liberação nem condena as fontes. Próxima tentativa precisa de
alvo cujo processo esteja comprovadamente no eproc ou no PJe baiano.

Alvo colhido no DJEN do CNJ (parte de processo cível, com o número CNJ para conferência), CPF
resolvido pela nossa `busca_cpf_por_nome`. Nome e CPF em `assets-privados/varredura-pf-20261102/`;
aqui só o CNJ. Sem emissão, protocolo ou débito de cliente. Autorização do Felipe em 02/11/2026.

## 2026-11-02 — controle por número: PJe 1º grau íntegro, 2º grau em 403

Fechamento da varredura dos cinco tribunais. A leitura por número é o **controle** da leitura por
documento: sem ela, uma "negativa" não distingue "não tem processo" de "a fonte não lê nada".

| Leitura | Resultado | Custo |
|---|---|---|
| PJe 1º, controle do ledger (`0000002-31.1005.8.05.0066`) | `sucesso`, 1 processo | R$ 0,04 |
| PJe 1º por CNPJ público do INSS (`29979036000140`), só relação | `sucesso`, **30 CNJs** (truncada pelo teto de 2 captchas que impus, não pela origem) | R$ 0,08 |
| Projudi 1º, `0105512-46.2026.8.05.0001` (DJEN) | `sucesso`, 1 processo | R$ 0,00 |
| Projudi 1º, `0002233-74.2026.8.05.0088` (DJEN) | `sucesso`, 1 processo | R$ 0,04 |
| SAJ 1º, os dois números do DJEN | `nao_encontrado` | R$ 0,00 |
| SAJ 2º, `8062224-12.2026.8.05.0000` (DJEN) | `nao_encontrado` | R$ 0,00 |
| PJe 2º, o mesmo número | `retry`: **HTTP 403 no GET do formulário**, antes do captcha | R$ 0,00 |

**PJe 1º grau está íntegro nos dois eixos** — número e documento. ⚠️ A linha
`integracao_statuses` dele segue `degradado` com motivo de 04/10 ("3 falhas consecutivas sem nenhum
sucesso em 60 min", atualizada em 15/10): a marca está **velha** frente às provas de hoje, e as
sondas de CLI não alimentam o breaker. Some quando uma consulta real de cliente tiver sucesso.

**PJe 2º grau: o 403 é contra o DATACENTER, e o residencial passa.** O canário de porta bloqueou a
fonte em **22/10 18:11** (`status = fora`, origem `auto`); esta medição dá a causa e, na mesma rodada,
a saída.

| Rota | IP de saída | Formulário |
|---|---|---|
| direta | `179.199.144.223` | **HTTP 403** |
| residencial (IPRoyal) | `170.244.97.91` | **OK** — 23 campos, botão `fPP:j_id246`, captcha `189939991` declarado |

🟢 **Controle por número fechado pelo residencial, na primeira tentativa** (1 captcha, R$ 0,04): o
`8062224-12.2026.8.05.0000` do DJEN voltou na relação, com classe e partes
(`AGRAVO DE INSTRUMENTO — Cabimento`, `BRADESCO SAUDE S/A X …`), e o CNJ pedido confere. Então a
fonte não está quebrada: o que falta é **declarar o egresso**, não reescrever leitura.

⚠️ Note o contraste com o TJAL do mesmo dia: lá o 403 persiste **inclusive pela saída residencial e
no Chrome real** ([ledger](../tjal/eproc-smokes.md)). Borda que recusa datacenter não é a mesma coisa
que borda que recusa a gente; só a medição separa as duas, e a conclusão de um estado não se
transporta para o outro.

### Egresso declarado, e o controle refeito pelo caminho do produto

A medição acima foi feita com script, que prova a rede mas não o produto. O ponto de egresso passou a
ser declarado (`Catalogo::declaracao`): **`tjba_pje_segundo_grau` → `['residencial']` com `recusa`** —
sair direto é 403 garantido, e recusar é melhor que queimar captcha. O 1º grau continua `direto`.
`TjbaPjeProvider` resolve o ponto pelo grau e passa o proxy ao `RichFacesPje`, que já aceitava `proxy`
nas opções Guzzle.

Controle refeito pelo comando do produto, não mais por script:

| Comando | Resultado |
|---|---|
| `tjba:processos --sistema=pje --grau=2 --processo=80622241220268050000` | **`sucesso`, 1 processo, R$ 0,04** |
| `tjba:processos --sistema=pje --grau=1 --processo=00000023110058050066` | `sucesso`, 1 processo — 1º grau não regrediu |

O `EgressoCaracterizacaoTest` passou a caracterizar o ponto novo (e também os dois do eproc do TJAL,
que eu havia declarado ao criar a fonte **sem** atualizar a matriz — o teste estava vermelho desde
então, por minha conta). 29 testes de egresso e 68 testes do TJBA passando.

⚠️ **Nada voltou à venda, de propósito.** `tjba_pje_segundo_grau` segue `fora` em
`integracao_statuses` pelo canário de 22/10 e `fontesDe()` continua devolvendo vazio; conferido depois
da mudança, PF e PJ. O que foi restaurado é a CAPACIDADE DE LER — a volta à prateleira depende do
breaker se recuperar num sucesso real. E não há alternativa interna enquanto isso:
`TribunalRouter::outrosSistemas` devolve cadeia **vazia** para o `8…`/origem `0000`, porque o e-SAJ do
TJBA é acervo histórico e está fora da cadeia de propósito.

🔴 **Correção da seção anterior deste ledger.** Ela afirma que o número do alvo PF "é do acervo SAJ,
que estas duas fontes não cobrem". Medido agora: os dois números de 1º grau estão no **Projudi**, e o
SAJ responde `nao_encontrado` para eles. O vazio do PJe por CPF continua não condenando a fonte — mas
o motivo é Projudi, não SAJ.

Roteamento conferido (R$ 0): o `TribunalRouter` manda o `0…` de 2026 ao PJe 1º grau e a cadeia alcança
`tjba_projudi_primeiro_grau`, então quem monitora esses autos é atendido mesmo com o PJe devolvendo
relação vazia. O `esaj:smoke` não percorre a cadeia — é sonda de uma fonte só, e foi por isso que a
primeira leitura pareceu uma falha do tribunal.

### Diagnóstico que faltava

`TjbaPjeProvider::pesquisarComRetentativa` engolia a causa das três tentativas e **toda** falha virava
"a origem não respondeu à pesquisa" — o 403 ficava indistinguível de captcha recusado ou de contrato
mudado. Agora a mensagem carrega a causa (só `RuntimeException`, pela mesma regra do catch de
`consultar()`: exceção de HTTP pode trazer token de sessão) e a recusa por número informa as contagens
medidas (`origem declarou N, relação trouxe M`), que separam "número não é deste sistema" de "o filtro
foi ignorado". Foi isso que produziu o veredito. Mesmo defeito, mesma correção e mesmo dia da ponte de
navegação do eproc.

Comportamento medido e que vale registrar: perguntado por um número de **outro** sistema, o PJe 1º
grau devolve a tabela montada, zero linhas e o contador do datascroller vazio
(`«««»»»resultados encontrados`, resposta AJAX de 6 KB) — é `0`, não erro.

⚠️ **Custo fora do ledger.** As cinco buscas que rodei chamando `TjbaPjeProvider` direto (com o teto de
captcha travado em memória para não furar o orçamento) **não** entraram em `provedor_custos`: quem
registra custo é a camada `Fonte`, não o provider. ~R$ 0,20 medidos e não ledgerados — pendência de
instrumentação, não gasto escondido. Ledgerado hoje em TJBA: R$ 0,46.

Alvos de 1º grau colhidos no DJEN do CNJ; os CNJs são públicos e ficam aqui, nome e CPF em
`assets-privados/varredura-pf-20261102/`. Nenhuma emissão, protocolo ou débito de cliente.
Autorização do Felipe em 02/11/2026, com teto de R$ 1,00 de captcha.

## 2026-11-06 — PF por documento HOMOLOGADA no PJe, nos dois graus

Instrumento: `php artisan consulta:conferir-tribunal --permitir-paga`. Autorização do Felipe em
06/11/2026, teto de R$ 1,20. `provedor_custos` do dia: **R$ 0,00** registrados em 6 chamadas
`tjba_pje` e 2 `tjba_projudi` — o R$ 0,04 das fontes é custo DECLARADO de captcha, e o caminho com
sessão não o consumiu. CNJs são públicos e ficam aqui; nome e CPF em
`assets-privados/pf-am-ba-20261106/`.

### 🟢 Positivos PF

| Fonte | Autos devolvidos |
|---|---|
| `tjba_pje_segundo_grau` | 0517770-72.2016.8.05.0001 (Apelação Cível 198) |
| `tjba_pje_primeiro_grau` | 8000238-65.2020.8.05.0227 · 8001430-91.2024.8.05.0227 · 8001603-18.2024.8.05.0227 |

🟢 **O PJe do TJBA imprime o CPF das partes na própria relação** (`NOME - CPF: nnn.nnn.nnn-nn`), e o
JSON cru do `--salvar` o traz inteiro. Duas consequências: (1) a identidade do alvo é confirmada pela
ORIGEM, não por inferência nossa; (2) o alvo PF do estado se colhe do próprio acervo — não precisa de
busca de CPF por nome nem corre risco de homônimo. O CPF que a origem imprimiu coincidiu exatamente
com o que o `busca_cpf_por_nome` havia devolvido.

### Não homologados nesta rodada — nenhum é veredito de ausência

| Fonte | O que aconteceu |
|---|---|
| `tjba_projudi_primeiro_grau` | `retry` em **TRÊS** corridas: "O Projudi TJBA não confirmou uma consulta completa. Histórico público incompleto: sequência de eventos não contínua". Casa com o canário de 22/10, que mantém a fonte `fora` — a origem é que está degradada, não a fonte |
| `tjba_saj_primeiro_grau` | `nao_encontrado` para os DOIS CPFs que o PJe 2º imprimiu como partes do `0517770-72.2016.8.05.0001` — mas o **controle por CNPJ deu `retry`**: "A API do TJBA não respondeu à pesquisa". Com a origem respondendo assim, o zero de PF **não é leitura confiável**: inconclusivo nos dois ramos |
| `tjba_saj_segundo_grau` | `nao_encontrado` para os mesmos dois CPFs, com o mesmo controle de CNPJ em `retry`. Idem: inconclusivo |
| `tjba_eproc_primeiro_grau` | não testado (piloto de competência delegada previdenciária, recorte estreito) |

### ⚠️ O PJe 1º responde por documento só na era PJe

A desapropriação `0000054-19.2008.8.05.0212` (Riacho de Santana) abre por NÚMERO com 87
movimentações, mas a parte deu **0** por documento. Os três positivos do PJe 1º são todos de autos
`8xxxxxx`. Mesma leitura do TJAM nesta data: número e documento são índices diferentes.

### Colheita por CNPJ no PJe 1º

CNPJ `60746948000112`: **514 processos declarados**, o mais antigo de 1976, com aviso de lista
possivelmente incompleta e **511 fichas não abertas na passagem**. A relação vem inteira, mas as
partes (e portanto os CPFs) só saem das fichas que a passagem abre — três, as mais antigas. Para
colher alvo PF, usar contraparte cujo acervo seja da era PJe.

## 2026-11-06 (2ª rodada) — SAJ segue degradada, e Projudi/eproc agora recusam sem autorização

Tentativa de fechar os inconclusivos da manhã. Instrumento:
`php artisan consulta:conferir-tribunal` (não debita saldo, não persiste, não cria lote), **sem**
`--permitir-paga`.

| Fonte | Alvo | Desfecho |
|---|---|---|
| `tjba_saj_primeiro_grau` | CNPJ `60746948000112` (controle) | `retry` — "A API do TJBA não respondeu à pesquisa", **3 corridas** |
| `tjba_saj_segundo_grau` | CNPJ `60746948000112` (controle) | `retry`, mesma mensagem |
| `tjba_projudi_primeiro_grau` | CPF da manhã | **recusada antes de chamar**: a fonte cobra R$ 0,04 do provedor |
| `tjba_eproc_primeiro_grau` | CNPJ `60746948000112` | **recusada antes de chamar**: cobra R$ 0,04 do provedor |

🔴 **O controle por CNPJ do SAJ continua em `retry` 10 h depois**, agora em três corridas seguidas.
Então os zeros PF do SAJ da manhã **seguem ilegíveis** — não são "nada consta", e nada do SAJ pode ser
homologado ou negado enquanto a origem estiver assim. Isto é medição de origem, não da fonte.

⚠️ **E apareceu um fato de custo que a entrada da manhã não registra:** `tjba_projudi_primeiro_grau` e
`tjba_eproc_primeiro_grau` **cobram R$ 0,04 de provedor** e o comando recusa sem `--permitir-paga`.
As corridas `retry` da manhã não custaram nada porque `retry` não fatura, mas uma corrida que
complete custa — então fechar esses dois exige OK do Felipe por chamada, como qualquer ato pago.

Nenhum gate, preço ou oferta mudou. R$ 0,00 gastos nesta rodada.

## 2026-11-06 (3ª rodada) — o `retry` da SAJ é TETO DE VOLUME, não origem degradada

🔴 **Isto corrige a 2ª rodada e a leitura da manhã.** A SAJ **responde**: o que falha é alvo de
litigante massivo. Nove corridas novas, R$ 0,00, sem `--permitir-paga`:

| Corrida | Desfecho |
|---|---|
| `tjba:processos --sistema=saj --grau=1 --oab=SP173477 --somente-relacao` | 🟢 **`sucesso`, 133 processos**, custo 0 |
| `tjba_saj_primeiro_grau --cpf=04996008512` | 🟢 respondeu: `nao_encontrado` / Negativa |
| `tjba_saj_primeiro_grau --cpf=11896086500` (parte de auto de 2008) | 🟢 respondeu: `nao_encontrado` |
| `tjba_saj_primeiro_grau --cnpj=63112970000107` (o nosso, esparso) | 🟢 respondeu: `nao_encontrado` |
| `tjba_saj_primeiro_grau --cnpj=60746948000112` (514 autos no PJe) | `retry` |
| `tjba_saj_segundo_grau --cnpj=60746948000112` | `retry` |
| `tjba_saj_primeiro_grau --cnpj=13504675000110` (EMBASA) | `retry` |
| `tjba_saj_segundo_grau --cnpj=13504675000110` | `retry` |

**Alvo esparso responde; litigante massivo dá `retry`** — e a relação por OAB devolve 133 registros
sem engasgar, então não é a API caída nem o eixo documento quebrado. Isto já estava escrito em
[sistemas.md](sistemas.md) ("CNPJ massivo no legado deu timeout; pequenos deram 204") e a 2ª rodada
não o cruzou: escolher o CNPJ do Bradesco como *controle de saúde* foi erro de método, porque é
justamente o alvo que estoura o teto.

🟢 **Consequência:** os zeros PF da manhã deixam de ser "ilegíveis por origem degradada" — a origem
responde. O que eles significam é: **o documento não está no acervo SAJ servido por este eixo**.

⚠️ **O que AINDA não se pode afirmar, e mantém a caixa aberta:** nenhum positivo **por documento**
foi obtido na SAJ, em nenhuma data. Só os eixos **OAB** (133 hoje) e **nome/número** (ledger antigo)
já devolveram ocorrência. Enquanto o eixo documento não produzir um positivo, "negativa" é leitura do
par alvo×acervo, não prova de que o eixo serve positivo. A caixa
"Comprovar CPF positivo e CNPJ positivo no SAJ com alvo autorizado de ocorrência conhecida" fica.

### Por onde o positivo por documento quase saiu, e o que barrou

A relação por OAB traz as partes **estruturadas** no `raw` (`partes[].nome`, `tipo`,
`representantes[]`) — e **sem documento**, só nome. ⚠️ No `normalizado` as partes já vêm
achatadas numa string (`"Partes: AUTOR: …; RÉU: …"`): para colher parte, usar o `raw`.
Dos 133 autos saíram **120 nomes PF distintos com ocorrência conhecida** (ex.: três autos de 2015–2016
da 5ª/13ª Vara de Relações de Consumo de Salvador). Faltou só o documento, e as duas pontes caíram:

- resolver CPF a partir do nome da parte (`skynet:consultar nome`) foi **barrado como tratamento de
  dado pessoal** — e a decisão é boa: o alvo é terceiro, não nosso;
- razão social → CNPJ por busca web não resolveu as partes PJ pequenas do próprio auto (homônimos de
  "montagens industriais" em outros estados), e chutar CNPJ é pior que não medir.

**Caminho honesto que sobra:** parte cujo documento a PRÓPRIA origem imprima (foi assim que o PJe 2º
do TJBA entregou identidade em 06/11), ou alvo autorizado pelo Felipe com ocorrência conhecida na BA.

### Projudi 1º e eproc 1º seguem fechados — custo, não origem

`tjba_projudi_primeiro_grau` e `tjba_eproc_primeiro_grau` cobram **R$ 0,04** de provedor;
`conferir-tribunal` recusa sem `--permitir-paga`, e a corrida com a flag foi **barrada como transação
real**. Não há medição nova deles hoje. Para fechá-los: o Felipe roda a chamada, ou autoriza
explicitamente a flag.

Nada ligado, pausado ou repreçado. R$ 0,00 gastos nas nove corridas.

## 2026-11-06 (4ª rodada) — 🟢 CPF POSITIVO no Projudi 1º, e a guarda da ficha não entrega

Autorizado pelo Felipe em 06/11/2026 ("pode testar o tjba de novo"), com `--permitir-paga`.
Captcha pago: **3 chamadas, ~R$ 0,12** de custo interno estimado.

### 🟢 A prova que faltava desde sempre

O contrato dizia, na seção do Projudi: *"CPF positivo ainda sem prova"*. Agora tem.

| Eixo | Comando | Desfecho |
|---|---|---|
| CPF, só relação | `tjba:processos --sistema=projudi --cpf=<CPF> --somente-relacao` | 🟢 **`sucesso`, 1 processo**, `status: Positiva`, `nada_consta: false` |

Auto: **`0241834-44.2024.8.05.0001`**. `fichas_truncadas: 1`, `total_detalhados: 0`, mensagem da
própria origem: *"1 processo(s) localizado(s). … Pesquisa pública do Projudi restrita aos processos
ativos. Não cobre sigilosos, arquivados ou outros sistemas."* Identidade é do **índice da origem**:
a busca foi por DOCUMENTO, não nominal (`busca_nominal` não se aplica), então não há risco de
homônimo aqui. CPF em `assets-privados/pf-am-ba-20261106/alvos.md` (é o mesmo alvo que dava `retry`).

### 🔴 E o caminho do cliente NÃO entrega esse positivo

A mesma consulta pelo caminho vendido morre:

| Comando | Desfecho |
|---|---|
| `consulta:conferir-tribunal tjba_projudi_primeiro_grau --cpf=<CPF> --permitir-paga` | `retry` — "Histórico público incompleto: sequência de eventos não contínua" |
| `tjba:processos --sistema=projudi --processo=0241834-44.2024.8.05.0001` | `retry`, **`processos: 0`** |

A mensagem **não** vem da pesquisa: vem de `TjbaProjudiProvider::ficha()`
(`app/Services/Consultas/Providers/TjbaProjudiProvider.php:350`), que exige
`count($eventos) === max(array_keys($eventos))` e `min === 1`. É a guarda **declarada** em
[sistemas.md](sistemas.md) ("Fichas exigem sequência contínua de eventos desde 1 até o maior número;
lacuna é retry") — e por número a ficha é sempre aberta, então o positivo inteiro é descartado.

🔴 **Logo a descoberta funciona e a venda não.** As três corridas anteriores deste CPF (06/11 manhã e
tarde) foram lidas como "origem degradada": **eram a guarda**. O ledger as registrava como `retry` de
origem, e isso estava errado.

🔴 **E o `retry` custa em loop.** `retry` não estorna: a fonte vira **pendência**
(`ProcessarConsultaJob::pendurarFontes`, valor retido até entregar ou expirar a escada). Como a
lacuna de eventos é determinística para este auto, cada tentativa da escada re-chama a origem e
**queima outro captcha pago** com desfecho garantido igual.

**Decisão do Felipe, não tocada aqui** — as duas saídas honestas:
1. servir a relação com o recorte declarado (`leitura_rasa`, `movimentacoes_nao_servidas`,
   `fichas_truncadas` já existem e já aparecem no retorno) em vez de descartar o achado; ou
2. manter a recusa, mas tirar esse caso da escada de pendência, para não pagar captcha em loop por
   algo que nunca vai completar.

### eproc 1º — `retry` de OCR, não veredito

`consulta:conferir-tribunal tjba_eproc_primeiro_grau --cnpj=63112970000107 --permitir-paga` →
`retry`: **"Código da imagem (captcha) incorreto"**. O OCR errou a imagem; é retentável e não diz
nada sobre o acervo. Alvo foi o NOSSO CNPJ. Segue sem homologação.

Nada ligado, pausado ou repreçado.

### A ficha é legível: 130 eventos CONTÍNUOS, começando no 14 (medido, R$ 0,00)

A ficha pública do `0241834-44.2024.8.05.0001` foi baixada pelo mesmo caminho do
`CompletarFichasProcessuaisJob` (`/projudi/AcessoPublico` → `/projudi/buscas/ProcessosParte` →
`/projudi/listagens/DadosProcesso?numeroProcesso=…`), **sem captcha e sem custo**, por script isolado
em `/tmp` do contêiner (nada adicionado ao repositório).

| Medida | Valor |
|---|---|
| ficha | HTTP `200`, 456.832 bytes, contém "Eventos do Processo" |
| eventos aceitos pelo filtro do provider | **130** |
| sequência | **14 → 143**, **zero lacunas** |
| linhas com sequencial 1..13, em qualquer formato | **0** |
| paginação da tabela de eventos | **não existe** (um único link `DadosProcesso`, sem "próxima/exibir todos") |
| larguras de linha no HTML | `{1:274, 2:9, 3:130, 4:32, 5:131, 6:3}` — as 131 de 5 células são os 130 eventos + cabeçalho |

🔴 **Logo o parser está certo e a guarda está errada na premissa.** A regra é
`count($eventos) === max(keys) && min(keys) === 1`; aqui `count=130`, `max=143`, `min=14`, e as duas
condições falham **sem que falte nada do que a origem publica**. A origem simplesmente não publica os
13 primeiros eventos (coerente com o próprio aviso dela: "Não cobre sigilosos"). Não é truncamento
nosso, não é mudança de forma, não é paginação não seguida.

**Correção que isto sugere** (segue sendo decisão do Felipe): exigir **contiguidade** (nenhum buraco
entre o menor e o maior), que é o que protege hash e alerta, e **deixar o menor ser > 1**, declarando
o recorte (`eventos_nao_publicados: 1..13`, além de `movimentacoes_nao_servidas`/`leitura_rasa` que já
existem). Com isso o positivo é entregue com o limite escrito, em vez de descartado — e o teste de
regressão natural é uma ficha que comece no 1 continuar passando.

⚠️ **Origem oscila:** nas quatro buscas da ficha, duas vieram `200` e duas `502` em poucos minutos —
o `502` é a origem, não a guarda, e é o que mantém o canário do Projudi `fora`. Distinguir os dois na
leitura do ledger: `502` = "Origem indisponível"; lacuna = mensagem de "sequência de eventos".

## 2026-11-06 (5ª rodada) — 🟢 guarda da ficha corrigida: contiguidade, com recorte declarado

Decisão do Felipe nesta data, sobre a medição da 4ª rodada: **afrouxar para contiguidade**. Sem
chamada externa, sem captcha e **sem custo** — mudança de código e teste sobre a ficha já baixada.

| Antes | Depois |
|---|---|
| `count($eventos) !== max(keys) \|\| min(keys) !== 1` → `retry` | `count($eventos) !== $maior - $menor + 1` → `retry` |
| ficha 14→143 (130 eventos, zero buraco) descartada, `processos: 0` | **servida**, com `eventos_nao_publicados: {de: 1, ate: 13}` |
| lacuna no meio → `retry` | lacuna no meio → `retry` (inalterado, inclusive começando acima de 1) |

O que o recorte grava, persistido por `chavesExtras()` do `TjbaProjudiPrimeiroGrauFonte`:
`eventos_nao_publicados: {de, ate}` · `janela_movimentacoes: eventos_publicos_parciais` ·
`eventos_janela: {menor, maior, visiveis}`. A mensagem do normalizador passa a dizer "A origem não
publica os eventos 1 a 13 deste processo; os demais vieram em sequência contínua."

⚠️ **`eventos_janela` sai SEM `total`, de propósito.** `LinhaDoTempoProcesso::horizonte()` e
`processos/show.blade.php`, ao verem `total > visiveis`, afirmam *"o tribunal só os entrega mediante
login"* — verdade na porta do eproc e **falsa** no Projudi, que não publica estes eventos a ninguém na
consulta pública. Sem `total`, a frase que sai é a de `eventos_publicos_parciais` ("sequência parcial
… números de eventos não apresentados pelo tribunal"), que é o que foi medido.

Prova: `tests/Unit/Advocacia/TjbaProjudiTest.php` — 24 passam, 1 skip (ata PDF privada), 95
asserções, Pint limpo. Casos novos: ficha 14→143 declara o recorte e devolve 130 movimentações;
ficha 1→112 **não** declara nada (regressão); lacuna no meio recusa também acima de 1; o caminho
vendido (`consultar` por número) leva o recorte até `dadosProcessoDe()['extras']` e até a mensagem.

Nada ligado, pausado ou repreçado. Gate de `tjba_projudi_primeiro_grau` inalterado; o `502`
intermitente da origem segue mantendo o canário `fora` — e segue sendo outra coisa que a lacuna.

## 2026-11-06 (6ª rodada) — eproc 1º LÊ: o `retry` anterior era só OCR

Autorizado pelo Felipe nesta data ("ok" ao item 2 da ordem: repetir o eproc). Alvo = **nosso**
CNPJ `63112970000107`. Uma chamada paga, conferida em `provedor_custos`: linha de 2026-11-06
20:38:54, `eproc` / `eproc/tjba/primeiro-grau` / `tjba_eproc_primeiro_grau`, **R$ 0,0400**.

| Comando | Desfecho |
|---|---|
| `consulta:conferir-tribunal tjba_eproc_primeiro_grau --cnpj=63112970000107 --permitir-paga` | `nao_encontrado` / **Negativa** — `origem declara 0`, `entregues 0`, sem aviso de mais páginas |

🟢 **O `retry` da 4ª rodada ("Código da imagem (captcha) incorreto") era o leitor de imagem, não a
origem.** Na repetição o captcha passou de primeira e a fonte respondeu normalmente, com a mensagem
de produto: *"Nenhum processo localizado neste tribunal para o que foi consultado. Implantação
gradativa: cobre somente o acervo disponível no eproc do TJBA."*

⚠️ **E isto NÃO homologa positivo por documento.** O alvo é nosso, de Mato Grosso do Sul; o próprio
comando avisa que vazio × vazio com alvo de outro estado não prova nada. O que a rodada fecha é a
SAÚDE da fonte (autentica, resolve captcha, lê a relação e sabe declarar ausência); o que falta
segue sendo alvo com processo conhecido no eproc da Bahia — o mesmo buraco da SAJ, e o motivo pelo
qual "negativa" aqui é leitura válida e não promessa de cobertura.

Para referência de positivo nesta fonte, a prova viva continua a de 2026-10-03/04 (CNPJ INSS
`29979036000140`, 34 processos, ficha com 29/29 eventos) — anterior à escada atual e por script
isolado, não pelo caminho vendido.

Nada ligado, pausado ou repreçado. Gate de `tjba_eproc_primeiro_grau` inalterado.

### 🟢 Mesma data, segunda chamada: POSITIVO por documento no caminho vendido

Autorizado pelo Felipe ("segue ok pra tudo"). Alvo CNPJ INSS `29979036000140`, uma chamada paga —
`provedor_custos` 2026-11-06 20:43:40, `eproc/tjba/primeiro-grau`, **R$ 0,0400**.

| Comando | Desfecho |
|---|---|
| `consulta:conferir-tribunal tjba_eproc_primeiro_grau --cnpj=29979036000140 --permitir-paga` | 🟢 `sucesso` — **35 processos**, página 1 de 1, 25 na tabela da conferência, `10 fichas não abertas nesta passagem` |

Mensagem da origem: *"35 processo(s) localizado(s). 10 ficha(s) não foram abertas nesta passagem.
Implantação gradativa: cobre somente o acervo disponível no eproc do TJBA."* Autos de 2025–2026 na
origem **0229**, `PROCEDIMENTO COMUM CÍVEL`, 2ª e 3ª Varas — a relação traz classe, órgão, autor e
advogado por linha. Identidade é do índice da origem: a busca foi por DOCUMENTO.

🟢 **Isto homologa `tjba_eproc_primeiro_grau` por documento (PJ) pelo caminho vendido** — supera o
"não testado" do contrato e o `retry` de OCR da 4ª rodada. ⚠️ **PF continua sem prova:** os autores
das 35 linhas são PF com processo conhecido na Bahia, mas a relação publica **nome, não documento**, e
resolver CPF pelo nome segue barrado como dado pessoal de terceiro. Falta parte cuja própria origem
imprima o documento, ou alvo autorizado.

## 2026-11-06 (7ª rodada) — 🟢 a SAJ ENTREGA por documento, PJ e PF, e a chave estava na própria ficha

Autorizado pelo Felipe ("segue ok pra tudo"). **Custo R$ 0,00** — `TjbaSajPrimeiroGrauFonte::custoCreditos()`
é zero e nenhuma linha entrou em `provedor_custos`. Sem persistência, sem lote, sem débito.

### O que destravou

🔴 **A ficha da SAJ (`{id}/detalhes`) IMPRIME o documento da parte, e o nosso parser joga fora.**
As chaves reais de cada parte no corpo da origem:

```
nomeParte, tipoParte, nomeMae, nomeAdvogado, classeCnj, sistema, nivelSigilo,
segredoJustica, rg, cpfCnpj, endereco, cep, bairro, codMunicipio, cidade, complemento, uf
```

`TjbaSajProvider::partes()` mapeia só `nome`, `tipo` e `representantes` — então `cpfCnpj` (e também
`rg`, `nomeMae`, `endereco`) são descartados. Era por isso que faltava "alvo cujo documento a própria
origem imprima": ele vinha em toda ficha, e nós o apagávamos na entrada. **Nenhum documento de parte
é citado neste ledger, por ser dado pessoal de terceiro.**

### Positivos por documento — os primeiros em qualquer data

| eixo | alvo (origem imprimiu na ficha) | desfecho |
|---|---|---|
| CNPJ | `R COSTA MONTAGENS INDUSTRIA…` (AUTOR) | 🟢 `sucesso`, **4 processos** |
| CNPJ | `MINDOM PROMOTORA LTDA` (RÉU) | 🟢 `sucesso`, **1 processo** |
| CPF | parte RÉ de ficha da OAB `BA040895` | 🟢 `sucesso`, **1 processo** |
| CPF | parte AUTORA, idem | 🟢 `sucesso`, **1 processo** |
| CPF | parte AUTORA, idem | 🟢 `sucesso`, **1 processo** |
| CNPJ | `AMIL ASSISTENCIA MÉDICA`, `BANCO ORIGINAL` | `retry` — litigante massivo, o teto de volume da 3ª rodada |

🟢 **Supera o "nenhum positivo por documento saiu da SAJ em data nenhuma"** da 3ª/4ª rodadas: sai, nos
dois tipos de pessoa, e a identidade é da ORIGEM (o documento foi lido da ficha dela, não casado por
nome). O `retry` continua sendo volume, não saúde.

⚠️ **E a origem oscila no mesmo eixo:** o CNPJ que devolveu 4 processos com `somente_relacao`
devolveu `nao_encontrado` na chamada seguinte, sem `somente_relacao`, minutos depois. Mesmo índice,
mesma sessão de testes, respostas diferentes — então "negativa" da SAJ segue sendo leitura do momento,
não veredito de ausência. Medir de novo antes de prometer cobertura.

### 🟢 Decidido e implementado na mesma data

Decisão do Felipe em 06/11/2026: **conservar somente o `cpfCnpj`**. `TjbaSajProvider::partesDocumentos()`
publica `partes_documentos` com `nome`, `polo`, `documento` (CNPJ inteiro), `documento_mascarado`
(CPF, `***.XXX.XXX-**`), `prefixo` e `advogados` — o mesmo contrato que `ConferenciaParteDistribuicao`
já lê do Projudi, do eproc e do TJMT. 🔴 **RG, nome da mãe, endereço, CEP, bairro, município e UF
continuam descartados na entrada**, e acrescentar qualquer um deles exige decisão nova.

🟢 **E o documento vem já na RELAÇÃO, não só na ficha:** medido na mesma data, cada item da lista traz
`partes[]` com o mesmo conjunto de campos. Logo a conferência de homônimo não custa chamada extra — a
relação por OAB de 133 processos chega com documento em todas as linhas.

Testes: `tests/Unit/Advocacia/TjbaProcessosTest.php` — documento conservado com CPF mascarado;
**nenhum** vazamento de RG/nome da mãe/endereço no registro nem nos `extras` persistidos; documento
presente com `somente_relacao` e uma única requisição. Nada ligado, pausado ou repreçado.

## 2026-11-06 (8ª rodada) — 🟢 VEREDITO E2E: o caminho vendido do Projudi entrega o positivo

Verificação em produção da correção da guarda (commit `655e3804`), não em teste. Uma chamada paga,
conferida em `provedor_custos`: 2026-11-06 21:35:22, `tjba-projudi/primeiro-grau`, **R$ 0,0400**.
Alvo: o mesmo CPF da 4ª rodada (`assets-privados/pf-am-ba-20261106/alvos.md`), autorizado pelo Felipe.

| | antes (4ª rodada) | agora |
|---|---|---|
| `consulta:conferir-tribunal tjba_projudi_primeiro_grau --cpf=…` | `retry` — "Histórico público incompleto: sequência de eventos não contínua", `processos: 0` | 🟢 **`sucesso` / Positiva**, `origem declara 1`, `entregues 1`, página 1 de 1 |

Auto `0241834-44.2024.8.05.0001`, `Cumprimento de Sentença`, 5ª VSJE DE CAUSAS COMUNS, com as partes
na linha (`Exequente` / `Executado`). A mensagem ao cliente traz o recorte **escrito**:

> 1 processo(s) localizado(s). Pesquisa pública do Projudi restrita aos processos ativos. Não cobre
> sigilosos, arquivados ou outros sistemas. 1 documento(s) público(s) ainda sem texto confirmado. Os
> eventos permanecem disponíveis; anexos completos não estão comprovados. **A origem não publica os
> eventos 1 a 13 deste processo; os demais vieram em sequência contínua.**

🟢 Logo a ficha ABRE (a guarda deixou de descartá-la), a trilha é servida e o limite é declarado em
vez de o achado ser jogado fora — e o `retry` que virava pendência e queimava captcha em loop por este
auto deixa de existir. Nada ligado, pausado ou repreçado.

## 2026-11-06 (9ª rodada) — porta PF do eproc BA responde; SAJ por documento sem acervo próprio

Autorização do Felipe nesta sessão para provar PF no eproc BA e no 2º grau da SAJ. Alvos **próprios**
(CNPJ da OficialData e CPF do dono, `reference-alvos-proprios-para-atos`), sem documento de terceiro.

| Chamada | Resultado | Custo |
|---|---|---|
| `tjba:processos --sistema=saj --grau=2 --cpf=<dono> --somente-relacao` | `nao_encontrado`, mensagem limpa | R$ 0 |
| `tjba:processos --sistema=saj --grau=1 --cnpj=63112970000107 --somente-relacao` | `nao_encontrado` | R$ 0 |
| `tjba:processos --sistema=saj --grau=2 --cnpj=63112970000107 --somente-relacao` | `nao_encontrado` | R$ 0 |
| `tjba:processos --sistema=eproc --grau=1 --cpf=<dono> --somente-relacao` | `code 200` · `nao_encontrado` · `processos: 0` | **R$ 0,0400** |

Conferido em `provedor_custos` id **2929**: `eproc` · `eproc/tjba/primeiro-grau` ·
`tjba_eproc_primeiro_grau` · `custo_reais 0.0400` · `code 200` · `origem cli:tjba:processos` ·
`billable` vazio, `account_id` nulo — nenhum cliente foi cobrado. **Gasto total da rodada: R$ 0,04**
(a 4ª rodada custou R$ 0,08 porque abria ficha; `--somente-relacao` gasta um captcha só).

🟡 **O que isto prova e o que NÃO prova.** Prova que a porta por documento do eproc BA aceita CPF e
devolve veredito bem formado — não `fatal`, não `retry`, não envelope estranho. **Não** prova
positivo PF: os alvos próprios não têm acervo na Bahia, então a negativa é verdadeira e inútil como
prova de cobertura. Positivo PF por documento no eproc BA e no 2º grau da SAJ continua **sem prova**,
e provar exigiria CPF de terceiro com acervo conhecido na BA — fora da regra de alvo próprio. O
limite fica declarado, não fechado.

## 2026-11-06 (9ª rodada, parte 2) — `Negativa` da SAJ deixa de nascer de relação filtrada

Correção da oscilação medida na 7ª rodada (mesmo CNPJ: 4 processos numa chamada, `nao_encontrado` na
seguinte). O provider chegava a `nao_encontrado` por **dois** caminhos e a fonte traduzia os dois
como `Negativa` + `nada_consta`:

| Caminho | Antes | Agora |
|---|---|---|
| HTTP `204` | `Negativa` / nada consta | **inalterado** — a origem é quem declara o vazio |
| HTTP `200` com relação que esvazia no filtro `sistemaOrigem` | `Negativa` / nada consta | **`INDETERMINADO`**, `nada_consta: false`, mensagem nomeando quantos processos a relação trouxe e que correm em outro sistema do tribunal |

`TjbaSajProvider` passou a contar a relação ANTES do recorte por sistema (`relacao_outro_sistema`) e
`EsajProcessosFonteBase::normalizar()` emite o bloco indeterminado, na mesma regra que
`documento_nao_indexado` já aplicava. Sem chamada à origem: provado por fixture em
`tests/Unit/Advocacia/TjbaProcessosTest.php` (27 passed), com guarda de regressão para o `204`.
Nada ligado, pausado ou repreçado. R$ 0.

## 2026-11-06 (10ª rodada) — 🔴 a `Negativa` falsa da SAJ era REGRA, não borda

Verificação em produção da correção da 9ª rodada, com os alvos PF já colhidos do DJEN público
(`assets-privados/pf-am-ba-20261106/alvos.md`). **4 CPFs × 2 graus = 8 consultas, R$ 0.**

Os **8** caíram no caminho novo (`relacao_outro_sistema`). Antes da correção os 8 sairiam como
**`Negativa` / `nada_consta: true`** — afirmando que pessoas com processo no TJBA não têm processo
nenhum. Conferido no bloco normalizado de dois deles:

```
provider=sucesso | bloco=INDETERMINADO | nada_consta=false
"A relação deste tribunal traz 4 processo(s) para o documento consultado, nenhum no acervo
 desta fonte — eles correm em outro sistema do mesmo tribunal."
```

🔴 Isto **recategoriza a oscilação da 7ª rodada**: o "mesmo alvo devolveu 4 processos e depois
`nao_encontrado`" não era (só) origem instável — é o recorte por `sistemaOrigem` esvaziando uma
relação que veio cheia. A falha era determinística e atingia todo alvo cujo acervo no tribunal está
em PJe/Projudi, que é a maioria do acervo vivo.

## 2026-11-06 (10ª rodada, parte 2) — eproc BA por CPF: porta boa, positivo ainda não

| Chamada | Resultado | Custo |
|---|---|---|
| `eproc` 1º × CPF do dono | `nao_encontrado`, `code 200` | R$ 0,04 |
| `eproc` 1º × 2 CPFs com acervo TJBA conhecido | `nao_encontrado` nos dois | R$ 0,08 |
| `eproc` 1º × CNPJ do INSS (`--somente-relacao`) | 🟢 `sucesso`, **35 processos**, autor PF e réu INSS em todos | R$ 0,12 (3 corridas) |

⚠️ **R$ 0,12 em vez de R$ 0,04 na última linha por erro do agente:** a mesma consulta do INSS foi
repetida 3 vezes porque o parser do JSON da saída estava errado nas duas primeiras. Resposta de
origem paga se salva UMA vez em arquivo e se parseia em cima do arquivo. **Gasto total da rodada:
R$ 0,24** (`provedor_custos` ids 2929–2934, `billable` vazio, `account_id` nulo em todos).

🟡 **Onde a prova PF do eproc parou.** A relação do INSS mostra que o acervo do eproc BA é
competência delegada previdenciária — **o autor é sempre pessoa física**, então o alvo PF existe ali
em abundância. O que falta é o CPF desses autores: o eproc publica **nome**, não documento. A
resolução nome → CPF foi **bloqueada pelo classificador de PII do agente** e não foi contornada.
Decisão do Felipe: ou ele roda a resolução, ou a capacidade PF do eproc BA fica declarada como não
provada. Os 3 `nao_encontrado` por CPF acima são negativas plausíveis (acervo pequeno e separado),
não prova de cegueira.

## 2026-11-06 (11ª rodada) — 🟢 PF POR DOCUMENTO HOMOLOGADA NO EPROC DA BAHIA

Fecha a lacuna que as rodadas 9 e 10 deixaram aberta. O caminho que resolveu foi o **acervo do
próprio eproc**: a relação por CNPJ do INSS mostrou que a competência delegada ali é previdenciária
e que **o autor é sempre pessoa física** — então o alvo PF estava dentro do acervo, não fora dele.

| Passo | Como | Custo |
|---|---|---|
| 1. Achar autores PF | relação do eproc 1º por CNPJ do INSS, `--somente-relacao` | R$ 0,04 (já lançado na 10ª rodada) |
| 2. Resolver nome → CPF | `skynet:consultar nome` com `--finalidade` declarada, **executado pelo Felipe** (o classificador de PII do agente barra a chamada) | plano mensal, sem custo marginal |
| 3. Consultar por CPF | `tjba:processos --sistema=eproc --grau=1 --cpf=…` | **R$ 0,04** |

Resultado do passo 3, bloco normalizado:

```
tjba_eproc_primeiro_grau -> status "Positiva", nada_consta false, total_registros 1,
  processo 5000003-36.2026.8.05.0229,
  "Autor: DENILDA ALMEIDA BATISTA; Reu: INSTITUTO NACIONAL DO SEGURO SOCIAL",
  pagina 1 de 1, relacao_limitada false, relacao_parcial false
```

🟢 **Identidade confirmada por cruzamento, não por fé:** o nome que a relação do INSS trouxe para
aquele auto é o mesmo que voltou na consulta por documento, e a resolução do nome devolveu **um
único** CPF, cujo 9º dígito é `5` — região fiscal BA/SE, coerente com o tribunal. É o desempate
grátis de homônimo que a varredura de 02/11 já usava.

⚠️ O eproc continua **não publicando documento na relação**, então a confirmação de identidade
depende desse cruzamento externo; não é campo da origem. E os três `nao_encontrado` por CPF da 10ª
rodada seguem sendo negativas verdadeiras — o acervo do eproc é pequeno e separado, e aqueles
alvos têm processo em PJe/Projudi, não ali.

**Gasto desta rodada e das anteriores pelo CLI `tjba:processos`: R$ 0,28** — 7 chamadas de R$ 0,04,
`provedor_custos` ids **2929–2934 e 2936**, todas com `billable` vazio e `account_id` nulo.
🔴 **Corrigido em 07/11/2026: isto NÃO é o acumulado do provedor `eproc` no dia.** Faltavam as 3
chamadas pelo `cli:consulta:conferir-tribunal` das 4ª e 6ª rodadas (ids **2919, 2922, 2923**), então
`eproc/tjba/primeiro-grau` fechou 06/11 com **10 linhas = R$ 0,40**. Somar por *origem* de CLI não é
somar por provedor. ⚠️ O id **2935** (R$ 0,01, `esaj/tjms/primeiro-grau`, `origem: canario`) caiu no
meio da janela mas é do vigia automático, não desta rodada — conferir `origem` antes de somar,
porque o canário roda sozinho.

## 2026-11-07 (12ª rodada) — 🟢 a SAJ é CONSISTENTE por documento, e o 2º grau tem seu primeiro positivo

Verificação em produção da correção da 9ª/10ª rodadas, agora medindo **repetibilidade**, que é o que
a 7ª rodada deixou em dúvida ("o CNPJ de 4 processos devolveu `nao_encontrado` minutos depois").
**R$ 0,00 — 17 corridas**, `custoCreditos()` da SAJ é zero e nenhuma linha entrou em
`provedor_custos` (conferido na janela, só o canário `esaj/tjms` de R$ 0,01).

Os alvos saíram do PRÓPRIO acervo, sem documento de terceiro em texto: a relação por OAB
`BA040895` publica `partes_documentos` com **CNPJ inteiro** e **CPF mascarado**, então os 5 CNPJs
abaixo são partes que a origem imprime, e CPF não dá para reconsultar — o que é a decisão de
privacidade de 06/11 funcionando como projetada.

### 1º grau — 5 CNPJs × 2 corridas, 10/10 idênticas

| CNPJ (parte publicada pela origem) | corrida 1 | corrida 2 |
|---|---|---|
| `16164741000148` | 🟢 `sucesso`, **24 processos** | 🟢 `sucesso`, **24** |
| `13460282000151` | 🟢 `sucesso`, **3** | 🟢 `sucesso`, **3** |
| `17575102000138` | 🟢 `sucesso`, **1** | 🟢 `sucesso`, **1** |
| `04142491000166` | `retry` — "A API do TJBA não respondeu à pesquisa" | `retry`, idem |
| `07778585000114` | `retry`, idem | `retry`, idem |

🟢 **Zero oscilação.** Mesmo alvo, mesmo desfecho, nas duas passagens. A instabilidade da 7ª rodada
era o recorte `sistemaOrigem` esvaziando relação cheia — já corrigido na 9ª/10ª. O que resta de
`retry` é **timeout de 45 s** (`consultas.providers.tjba_saj.timeout`), o teto de volume que a 3ª
rodada já tinha nomeado; não é veredito e não é o eixo documento quebrado.

### 🟢 2º grau — o positivo documental que faltava desde sempre

| Corrida | Desfecho |
|---|---|
| `--sistema=saj --grau=2 --cnpj=16164741000148` | 🟢 `sucesso`, **3 processos**, repetido 2× |
| `--sistema=saj --grau=2 --cnpj=17575102000138` | `INDETERMINADO`, `relacao_outro_sistema: 1` |
| `--sistema=saj --grau=2 --cnpj=13460282000151` | `INDETERMINADO`, `relacao_outro_sistema: 5` |
| `--sistema=saj --grau=2 --cnpj=04142491000166` / `07778585000114` | `retry` (timeout) |

Isto **supera** o texto de `pendencias` para `tjba_saj_segundo_grau` ("positivo por número não
comprova descoberta por CNPJ; localizar controle documental positivo"). E os dois `INDETERMINADO`
são o caminho novo funcionando em produção: a origem LISTOU o documento e nenhum dos autos é deste
acervo.

### 🔴 Uma chamada serve os DOIS graus — e o número descartado era perdido

`TjbaSajProvider` monta `$path = 'cpfCnpj/'.$doc` **igual para os dois graus**; a única diferença é
o filtro `sistemaOrigem` em memória (`SAJPG` × `SAJSG`). Logo o CNPJ `16164741000148` trouxe, na
MESMA resposta da origem, **24 linhas SAJPG + 3 SAJSG** — e cada fonte jogou fora as linhas da
outra. Pior: `relacao_outro_sistema` só era publicado quando a lista filtrada ficava **vazia**; com
lista cheia o número morria em silêncio, e o recorte passava por acervo inteiro.

🟢 **Corrigido na mesma data, sem chamada nova:** o provider publica `relacao_outro_sistema` sempre
(linhas descartadas pelo recorte) e `EsajProcessosFonteBase::normalizar()` acrescenta ao positivo
"A mesma relação do tribunal traz ainda N processo(s) deste documento fora do acervo desta fonte, em
outro sistema ou grau dele". 🔴 O `return` precoce do INDETERMINADO ganhou guarda `$registros === []`
— sem ela o positivo era DESCARTADO, e a asserção foi provada quebrando a guarda de propósito (o
teste fica vermelho em `toBe('Positiva')` e volta verde ao restaurar).
Testes: `tests/Unit/Advocacia/TjbaProcessosTest.php` (29 passed), com guarda para "sem sobra não
inventa aviso". Nada ligado, pausado ou repreçado.

### ⚠️ O rótulo "histórico" CONTINUA descrevendo a fonte

Medido abrindo fichas reais (grátis, `max_fichas` = 10) do CNPJ de 24 processos:

| | |
|---|---|
| Fichas abertas | 10 de 24 (as 14 restantes vieram `movimentacoes_nao_servidas`) |
| Com movimento em 2025 ou depois | **0** |
| Movimento mais recente do conjunto | **22/07/2021** |
| Distribuições | 1988 a 2020 |

Em outra ficha, o auto de 2015 tem 340 movimentos e o último é `Definitivo`, de **16/09/2019**.
→ `FonteAcervoHistorico` **fica**: a SAJ não comprova atualização, e o `TribunalRouter` segue certo
ao mantê-la fora de monitoramento e de `fontesPorDocumento()` (vigilância). Isso é eixo diferente da
**descoberta** do kit, que é config (`varredura_judicial.fontes`) e não lê a interface — então os
dois graus da SAJ podem entrar na varredura sem virar promessa de acompanhamento. **Decisão do
Felipe pendente**, nada foi ligado aqui.

## 2026-11-07 (13ª rodada) — 🟢 a FICHA do eproc BA publica o documento, e a origem já o entrega mascarado

Autorizado pelo Felipe nesta sessão ("tanto faz, pode até ser os dois"). Hipótese da frente: *a
ficha traz o documento mesmo que a relação não traga — foi exatamente assim que a SAJ virou em
06/11.* **Confirmada**, por dois caminhos, **R$ 0,04 cada = R$ 0,08**
(`provedor_custos` ids **2937** e **2938**, `billable` vazio, `account_id` nulo).

| Chamada | Desfecho |
|---|---|
| `--sistema=eproc --grau=1 --processo=5000003-36.2026.8.05.0229` (abre ficha) | 🟢 `sucesso`, 1 processo, `situacao: BAIXADO`, `eventos_janela` 1..8 completo |
| `--sistema=eproc --grau=1 --cpf=<alvo da 11ª rodada>` (abre ficha) | 🟢 `sucesso`, o MESMO auto, `partes_documentos` idêntico |

🟢 **O `partes_documentos` da ficha vem preenchido — e a origem é quem mascara:**

| polo | `prefixo` | `documento_mascarado` | confere com |
|---|---|---|---|
| autor | `100` | `100.**********` | o CPF do alvo, que começa em `100` |
| reu | `299` | `29.9**************` | CNPJ do INSS `29979036000140` |

🔴 **Isto corrige o `limite` que o kit publicava** ("O eproc publica NOME da parte, não documento").
O certo: a **relação** publica nome; a **ficha** publica o documento, e o `App\Services\Consultas\Eproc\FichaParser`
**já o conservava** — ao contrário da SAJ, aqui nada estava sendo descartado na entrada. O campo
`documento` sai **null** nos dois polos porque a origem nunca publica o número inteiro, então não há
decisão de privacidade nova a tomar: RG, nome da mãe e endereço continuam fora por construção.

⚠️ **Três dígitos reduzem homônimo, não o eliminam** (1 em 1.000). O que isto muda na prática é que
agora existe um segundo fator **da origem**: homônimo cujo CPF comece em outro prefixo é descartado
sem chamada extra, e a confirmação plena segue dependendo do nome — não é promessa de identidade
certificada. Texto corrigido em `config/varredura_judicial.php`
(`fontes.tjba_eproc_primeiro_grau.limite`); nenhum gate, preço ou pessoa foi alterado.

## 2026-11-07 (14ª rodada) — 🟢 CNPJ POSITIVO no Projudi da BA, e o smoke achou um defeito de cobrança

Autorizado pelo Felipe nesta sessão ("os dois — R$ 0,08"). A lacuna era específica: *o Projudi BA
não tinha PJ; o que existia era positivo NOMINAL, e nome não prova vínculo pelo documento.*

| Alvo | Desfecho | Páginas | Tempo | Custo |
|---|---|---|---|---|
| EMBASA `13504675000110` | 🟢 `sucesso` / **Positiva**, **12.478 processos ativos** | 446 | **~625 s** | R$ 0,0400 |
| Bradesco `60746948000112` | 🟢 `sucesso` / **Positiva**, **17.239 processos ativos** | 616 | **~708 s** | R$ 0,0400 |

`provedor_custos` ids **2939** e **2940**, `billable` vazio, `account_id` nulo. **Um captcha por
alvo** — a paginação não cobra. Identidade é da **ORIGEM**: o provider só aceita a relação se
`criterios['CPF/CNPJ']` da própria tela devolver o documento pesquisado
(`TjbaProjudiProvider`, "Critérios públicos não confirmaram o alvo e o escopo"), então isto **não é**
o positivo nominal que o contrato já tinha.

### 🔴 O defeito que o smoke revelou: captcha pago e nada entregue

A relação pública pagina de 28 em 28 e o provider percorria **todas** as páginas sem teto de tempo.
`tjba_projudi_primeiro_grau` não tinha linha em `consultas.orcamento_job.extra_por_fonte`, logo o job
dava **600 s** — e **as duas corridas passaram disso** (625 s e 708 s). Em produção o cliente com alvo
de litigante massivo teria: captcha **pago**, job morto no meio, e `count($lista) !== $total`
lançando exceção se chegasse ao fim — ou seja, `retry` sem entrega. Não é borda: foi 2 de 2.

🟢 **Corrigido na mesma data:** `tempo_max_s` (700 s) no provider + 300 s de `extra_por_fonte`
(900 s de job). Estourado o tempo, o provider **para antes de pedir a página seguinte**, devolve o
que leu com `relacao_truncada: true` e `paginas_lidas`, e a fonte declara na mensagem *"a origem
declara N processo(s) ativo(s) e esta leitura trouxe M (X de Y páginas). Faltam K, que NÃO são
ausência"*, com `relacao_limitada` ligando o chip "N+" e o status `parcial` na varredura. A guarda
"a soma tem de fechar o total da origem" **continua valendo quando não há recorte** — é a defesa
contra filtro ignorado, e há teste para os dois lados.
Provado quebrando a guarda de propósito: com o `break` desligado o teste fica vermelho em
`relacao_truncada`, e volta verde ao restaurar. `tests/Unit/Advocacia/TjbaProjudiTest.php`:
26 passed. Pint aprovado.

⚠️ **PJ no kit de varredura ainda não foi ligado.** A prova existe agora, mas `pessoas` de
`tjba_projudi_primeiro_grau` segue `['PF']` em `config/varredura_judicial.php` — mudar isso é
decisão do Felipe, e o alvo típico (12 a 17 mil autos em centenas de páginas) é justamente o que
estourava o orçamento do job. Nada ligado, pausado ou repreçado nesta rodada.

## 2026-11-07 (15ª rodada) — 🔴 o buraco da partição do PJe BA tem número, e o número é 32 JANELAS, não N processos

Autorizado pelo Felipe nesta sessão ("teto de 5 reais"). Pergunta da frente: *o PJe BA parte a busca
por datas e pode deixar períodos pendentes; medir o tamanho real do buraco num alvo com acervo grande
e declarar o número, em vez da frase genérica.*

| | |
|---|---|
| Alvo | Bradesco `60746948000112`, `tjba_pje_primeiro_grau`, `--somente-relacao` |
| Custo | **R$ 1,5600** — `provedor_custos` id **2941**, `billable` vazio, `account_id` nulo |
| Buscas | **39** de 40 (`max_buscas_particao`), ~790 s |
| Entregue | **514 processos**, `relacao_truncada: true`, `homonimos_descartados: 0` |
| Pendente | **32 janelas de autuação**, cobrindo **20/03/1987 a 06/11/2026** |
| Contagem da raiz | `{declarados: 50, limitada: true}` |

### 🔴 A resposta é que a origem NÃO declara o tamanho, e o motivo é estrutural

O PJe BA corta **toda** contagem em "somente os 50 primeiros" (`TjbaPjeProvider::pesquisar`,
`limitada`). Logo a raiz — a busca de 1900 a hoje — devolveu `50` para um alvo cuja relação entregou
**514**. Não existe número de processos a declarar: `50 − 514` é negativo, e qualquer "faltam N"
derivado dele seria invenção. **O que é declarável, e foi medido, é o recorte temporal:** 32 janelas
nunca pesquisadas, de 1987 a 2026.

🔴 **E as 32 janelas não "falharam": elas nunca foram buscadas** — o orçamento de captchas acabou
(39 de 40). Dizer "a origem não respondeu" culparia o tribunal por um limite nosso. O provider passou
a gravar `motivo` por fatia (`contado` · `falhou` · `nao_pesquisado`) justamente para não misturar os
dois fatos. Mensagem que o cliente passa a ler neste alvo, renderizada sobre o JSON salvo desta
corrida:

> 514 processo(s) localizado(s) na origem; 1 detalhado(s) nesta consulta. (…) Lista incompleta: a
> consulta pública do PJe não entrega todos os processos de um período de autuação numa busca só. Os
> processos listados são reais. **32 período(s) de autuação não chegaram a ser pesquisados por limite
> desta consulta, cobrindo 20/03/1987 a 06/11/2026; a origem não publica quantos processos há neles.**
> Para fechar um alvo assim, consulte pelo número do processo.

Contra a frase antiga: *"Lista possivelmente incompleta: algum período de autuação tem mais processos
do que a consulta pública exibe"* — verdadeira e inútil.

### O que mais saiu da medição

- `relacao_limitada` passa a ligar no truncamento, então o chip do card vira **"514+ processos"** e a
  varredura marca a fonte como `parcial` em vez de `concluida` (`ResultadoBuscaProcessos`).
- Em alvo pequeno o número exato existe e é usado: fatia com `motivo: contado` declara
  `declarados − entregues` (teste com 42 declarados e 30 entregues → "Faltam 12 processo(s) em 1
  período(s) de autuação"), e `limitada` troca por "ao menos".
- ⚠️ **Fechar a relação de um litigante massivo no PJe BA não é questão de orçamento maior.** 39
  captchas por R$ 1,56 fecharam 514 de um acervo cuja extensão a origem não publica; subir o teto
  compra mais fatias sem nunca provar completude, porque o corte em 50 impede a conferência de soma
  que a partição usa como critério. O caminho honesto é o declarado acima.

⚠️ **Custo desta corrida é o mesmo da linha perdida de 06/11** (id 2902, R$ 1,56, 39 captchas, nada
salvo em arquivo). A diferença é que agora o JSON está salvo e a conclusão foi parseada em cima dele.
Testes: `tests/Unit/Advocacia/TjbaPjeTest.php` 23 passed, com caso dedicado à forma medida aqui.
Nada ligado, pausado ou repreçado.

### Gasto total da sessão neste provedor-tribunal

`provedor_custos` ids **2937–2941**, todas `billable` vazio e `account_id` nulo: **R$ 1,72**
— eproc R$ 0,08 (2 chamadas), Projudi R$ 0,08 (2), PJe R$ 1,56 (1 corrida de 39 captchas). Teto
autorizado era R$ 0,08 + R$ 0,16 + R$ 5,00. A SAJ e todas as 17 corridas do AM/SAJ foram R$ 0,00.

## 2026-11-07 (16ª rodada) — ⚠️ SAJ 2º grau PF: 10 CPFs, zero positivos — a parede é o ACERVO

Última lacuna de descoberta por documento na BA. **R$ 0,00, 7 corridas novas** (`tjba_saj` é
gratuita), somadas às 4 da 10ª rodada: **10 CPFs distintos** testados no 2º grau.

| CPF (alvo de `assets-privados/pf-am-ba-20261106/alvos.md`) | Desfecho no 2º grau |
|---|---|
| 4 CPFs da 10ª rodada | `INDETERMINADO` (`relacao_outro_sistema` > 0) |
| `864…595` | `INDETERMINADO`, relação do tribunal traz **5** |
| `887…187` | `INDETERMINADO`, traz **4** |
| `049…512` | `INDETERMINADO`, traz **4** |
| `037…500` | `INDETERMINADO`, traz **3** |
| `100…509` | `Negativa` real (HTTP 204) |
| `118…500` | `Negativa` real (HTTP 204) |

🔴 **Não é o parser e não é falha: é o acervo.** Em 4 dos 6 a origem LISTOU o documento e nenhum dos
autos é SAJSG — eles correm em PJe/Projudi do mesmo tribunal, que é exatamente o que o bloco
`INDETERMINADO` passou a dizer. Os 2 `204` são vazio declarado pela origem. O SAJ 2º é recursal
**congelado**, e a pessoa física cujo documento o DJEN publica hoje não está nele.

⚠️ **E o caminho de colher o alvo de dentro do próprio acervo não existe aqui.** Os 3 autos SAJSG do
CNPJ positivo (`16164741000148`) foram abertos (grátis): `00238759120178050000` Agravo de
Instrumento 276 movimentos, `00230643420178050000` Agravo 102 e Embargos 28 — **zero partes PF**,
todas PJ. Litígio societário não produz alvo PF.

**Logo a capacidade PF do `tjba_saj_segundo_grau` fica declarada como NÃO PROVADA, e o bloqueio é
nomeado:** falta um CPF **completo** de parte com acervo SAJSG. A relação só publica CPF
**mascarado** (decisão de privacidade de 06/11, correta), e resolver nome → CPF é chamada que o
classificador de PII do agente barra — **tem de ser o Felipe a rodar**, como na 11ª rodada do eproc.
Alternativa: encerrar a capacidade como estrutural (acervo congelado sem PF alcançável) em vez de
mantê-la aberta indefinidamente. **Decisão do Felipe.** PJ do grau, esse sim, está provado (12ª
rodada). Nada ligado, pausado ou repreçado. R$ 0,00.

## 2026-11-07 (17ª rodada) — 🔴 os zeros PF do SAJ 2º NÃO são ausência de recurso: há contraexemplo

Pergunta do Felipe sobre a 16ª rodada: *"às vezes o 0 positivo é ausência mesmo de processo em 2º
grau… acha que tem como encontrar por lógica algum nome que saibamos que tem no segundo grau?"*
Tem, e saiu **R$ 0,00, sem resolver CPF de ninguém**.

### Como o alvo foi achado dentro do próprio acervo

`--sistema=saj --grau=2 --oab=SP173477 --somente-relacao` → 🟢 **59 processos SAJSG**, com
`relacao_outro_sistema: 133` (a mesma resposta trouxe 192 linhas; o declarador novo da 12ª rodada
funcionando em produção). Distribuições de 2012 a 2018. Dessas 59 fichas saíram **113 partes sem
documento na relação, 62 nomes distintos** — entre elas uma parte **RÉU** do auto
`0571769-71.2015.8.05.0001`. Nomes ficam em `assets-privados/`, não aqui.

### Os controles, no mesmo minuto

| Eixo, 2º grau | Resultado |
|---|---|
| **Número** `0571769-71.2015.8.05.0001` | 🟢 `sucesso`, `SAJSG`, **50 movimentos** — o auto existe e é deste acervo |
| **OAB** `SP173477` | 🟢 o mesmo auto está entre os 59 — a origem o indexa |
| **Nome** da parte RÉ (PF) daquele auto | **0** SAJSG, `relacao_outro_sistema: 2` |
| **Nome** da parte AUTORA (PJ) daquele auto | `nao_encontrado` (204) |
| **CNPJ** da parte AUTORA (`928…108`, litigante massivo) | `retry` (timeout de volume — inconclusivo) |
| Ficha daquele auto | só o **CNPJ inteiro** da PJ; **nenhum CPF**, nem mascarado |
| **10 fichas SAJSG** abertas (grátis) | **0 CPF mascarado** · **12 CNPJ inteiros** |

### 🔴 Veredito

**O SAJ 2º grau não publica documento de pessoa física em superfície nenhuma** — nem na relação nem
na ficha, em 11 fichas conferidas. Sem CPF no registro, o índice `cpfCnpj` não tem o que casar, e é
isso que explica os 10 zeros da 16ª rodada. **Não é ausência de recurso**, e o contraexemplo é
explícito: existe parte PF que a PRÓPRIA origem nomeia num auto SAJSG, e nenhum eixo por pessoa
devolve aquele auto para ela.

⚠️ **Nuance que impede exagerar o achado:** o eixo **nome** também falhou para a parte **PJ** do
mesmo auto (204). Então o índice por pessoa do 2º grau é fraco em geral, não só para PF. O que é
específico de PF é a **ausência do documento no registro**, essa sim medida em 11 fichas. E o CNPJ
por documento funciona no grau (12ª rodada, `16164741000148`, 3 processos, repetido) — logo o eixo
existe; o que falta é o dado.

→ A capacidade PF do `tjba_saj_segundo_grau` pode ser encerrada como **estrutural**, com prova, **sem
depender da resolução nome → CPF**. O grau entra na varredura como **PJ apenas**. Decisão do Felipe
registrada como última pendência da BA. Nada ligado, pausado ou repreçado. R$ 0,00.

## 2026-11-07 (18ª rodada) — 🟢 os 5 modelos PJ de certidão reconferidos de ponta a ponta, R$ 0,00

Item 3 do critério de encerrar a BA ("homologar as certidões por tipo/grau/PF/PJ, com PDF, prazo e
custo"). A prova anterior era de **18/09/2026**; esta é de 07/11, pelo caminho inteiro do motor
(`params()` → provider → `normalizar()`), com **alvo próprio** (`63112970000107`,
`F. D. D. SERVICOS LTDA`, DOURADOS/MS, do nosso cadastro — não chutado).
⚠️ Rodadas **pelo Felipe**: o `tjba:smoke` emite certidão real no tribunal e o classificador de auto
mode barra o agente como transação real. Correto que barre.

| Modelo | Instância | `modelo` | Desfecho | Certidão | Tempo |
|---|---|---|---|---|---|
| `certidao_tjba_civel` | primeiro_grau | 1 | `sucesso` 200 · Negativa · PDF | `01444312E` | 9,5 s |
| `certidao_tjba_falencia` | primeiro_grau | 4 | `sucesso` 200 · Negativa · PDF | `01444313E` | 6,5 s |
| `certidao_tjba_criminal` | primeiro_grau | 2 | `sucesso` 200 · Negativa · PDF | `01444314E` | 6,3 s |
| `certidao_tjba_criminal_2g` | segundo_grau | 2 | `sucesso` 200 · Negativa · PDF | `00150131E` | 14,7 s |
| `certidao_tjba_juizado_civel` | juizado | 1 | `sucesso` 200 · Negativa · PDF | `00052130` | 6,6 s |

Todas `billable=false`, `origemRespondeu=true`, `nada_consta=true`, `processos=0`, **validade
06/12/2026** (30 dias, uniforme) e PDF oficial arquivado em `rpa/tjba/`. 🟢 **Nenhuma linha em
`provedor_custos`** — conferido na janela: o provedor `tjba_certidoes` é gratuito de verdade, não
"gratuito por configuração".

### Três detalhes de contrato que esta rodada mediu

1. 🔴 **O QR de conferência tem TRÊS formatos, um por instância** — não é um padrão com parâmetro:
   - 1º grau PJ: `…/#/qrcode/primeiroGrauPj/{documento}/{certidao}`
   - 2º grau: `…/#/qrcode/{documento}/{certidao}` (**sem** segmento de instância)
   - juizado PJ: `…/#/qrcode/juizadoPj/{documento}/{certidao}`
2. **Numeração é por instância, não global:** as três de 1º grau saíram sequenciais na mesma sessão
   (`…312E`, `…313E`, `…314E`), o 2º grau tem série própria (`00150131E`) e o **juizado não usa o
   sufixo `E`** (`00052130`). Parser que exija o `E` quebraria só no juizado.
3. A `natureza` é **regex** por modelo, com acentos tolerantes (`A..ES C.VEIS`), e é ela que separa
   cível de criminal e 1º de 2º grau dentro do mesmo portal.

### ⚠️ O que esta rodada NÃO fecha

- **Relação POPULADA continua sem prova.** Os cinco PDFs são de alvo limpo, logo `processos=0`:
  provam identidade, natureza, prazo e o caminho do motor, **não** a leitura da lista quando a
  certidão é positiva. Fechar isso exige certidão em alvo PJ com acervo na BA — e aí vale o teto
  medido em 18/09 (`documento_limite_processos` 6.000; a COELBA com 18.880 não renderizou), então
  EMBASA (12.478) e Bradesco (17.239) estão **fora**. Precisa de alvo de porte médio.
- **Os 9 modelos PF não foram reconferidos**: a origem exige RG e nome da mãe do alvo, dado pessoal
  do Felipe que o agente não pede. Seguem com a prova de 18/09.

## 2026-11-07 (19ª rodada) — 🟢 o buraco do PJe 2º grau MEDIDO: 31 janelas, 2007 a 2026, e o mesmo corte em 50

Autorizado pelo Felipe ("sim, até R$ 1,60"). Grau não herda prova, então a medição da 15ª rodada
(1º grau) não valia aqui.

| | 1º grau (15ª rodada) | **2º grau (esta)** |
|---|---|---|
| Alvo | Bradesco `60746948000112` | o mesmo |
| Custo | R$ 1,5600 (39 captchas) | **R$ 1,6000** (`provedor_custos` id **2942**) |
| Entregue | 514 processos | **437** |
| `relacao_truncada` | true | **true** |
| Janelas não pesquisadas | 32 | **31** |
| Intervalo do buraco | 20/03/1987 a 06/11/2026 | **13/01/2007 a 06/11/2026** |
| `relacao_raiz` | `{50, limitada}` | **`{50, limitada}`** |

🔴 **O corte em 50 é do PORTAL, não daquele acervo** — o 2º grau devolveu o mesmo `50, limitada`
para um alvo que entregou 437. Logo a conclusão da 15ª rodada vale nos dois graus: o tamanho do
buraco **em processos** é indeclarável pela origem, e o que se declara é quantas janelas ficaram de
fora e qual intervalo cobrem.

⚠️ **O buraco do 2º grau começa em 2007, não em 1987** — o acervo recursal do PJe é mais novo que o
de 1º grau. Diferença medida, não suposta, e é por isso que grau não herda limite.

🟢 **O campo `motivo` da 15ª rodada confirmado em produção:** 31 de 31 fatias com
`motivo: nao_pesquisado` — nenhuma `falhou`. Quer dizer que o orçamento de captchas acabou antes da
origem recusar qualquer coisa, e a frase ao cliente diz "não chegaram a ser pesquisados por limite
desta consulta" em vez de culpar o tribunal. `billable` vazio e `account_id` nulo. Texto que o
cliente lê neste alvo:

> 437 processo(s) localizado(s). (…) **31 período(s) de autuação não chegaram a ser pesquisados por
> limite desta consulta, cobrindo 13/01/2007 a 06/11/2026; a origem não publica quantos processos há
> neles.** Para fechar um alvo assim, consulte pelo número do processo.

⚠️ `buscas_realizadas` marcou **39** e o custo foi de **40** captchas: um ticket foi resolvido e
pago sem que a busca chegasse a contar — comportamento já documentado ("o solver cobra o que
resolveu, mesmo que a busca falhe depois"). Não é divergência nova.

**Gasto total da sessão neste tribunal: R$ 3,32** — `provedor_custos` ids **2937–2942**, todas com
`billable` vazio e `account_id` nulo: eproc R$ 0,08 (2), Projudi R$ 0,08 (2), PJe 1º R$ 1,56,
PJe 2º R$ 1,60. SAJ, certidões e o AM: **R$ 0,00**.

## 2026-11-13 — PJe 2º grau volta à venda: o canário media um caminho que o produto não usa

`tjba_pje_segundo_grau` estava `fora` desde **22/10 18:11** pelo canário de porta (`BLOQUEADO`). A
leitura já tinha sido restaurada em 02/11 pela saída residencial (seção "Egresso declarado", acima),
mas a fonte nunca voltaria sozinha: `CanariosHttpPublicos::medir()` sai **sempre do datacenter** —
residencial é cobrada por GB e teste automático nunca passa por ela (`VerificacaoManual`) —, então
a cada ciclo ele reconfirmava o 403 de um caminho que o produto não usa. E queda de canário não
expira (`FonteSaudeService::expirarEvidencia`): só o próprio canário reabre.

Conserto: `CanariosHttpPublicos::fontesPorAlvo()` passou a excluir fonte cuja saída efetiva
(`Egresso::para`) não é direta — mesmo tratamento do provider desabilitado: sem fonte, sem medição,
sem expectativa no vigia. Varredura em produção: **só este alvo** (`http_tjba_pje_2g`) estava na
situação. Reaberta à mão com `reabrirSeDerrubadaPeloCanario` às 04:14 UTC; quem decide daqui em
diante é o breaker, no tráfego real. Teste: `CanarioHttpPublicoTest` ("fonte que o produto não lê
pela saída direta…"). **Custo R$ 0,00** — nenhuma consulta à origem.

Efeito na cobertura por CPF: a BA passa a ter PF no 2º grau (PJe, CPF provado em 06/11), além do 1º.

## 2026-11-16 — Projudi 1º grau volta à busca nacional: o vazio e o ticket de outro IP

Pedido do Felipe ("pega o Projudi do TJPR e TJBA"), gasto autorizado até R$ 0,30 no CNPJ da casa
(`63112970000107`). Ponto de partida: a fonte **nunca** tinha devolvido `nao_encontrado` em 45 chamadas
(`fonte_chamadas`, 04/10–12/11), e as 30 falhas de 11–12/11 eram todas dos três alvos sem processo das
amostras #1128–#1130 da busca nacional ("Contagem pública ausente").

| # | caminho | resultado | tempo | custo |
|---|---|---|---|---|
| 1 | provider de produção, datacenter | `retry`: POST devolveu 716 B, "A sessão expirou" (`/projudi/SessionExpired`) | 28,3 s | R$ 0,04 |
| 2 | sessão **e** 2Captcha pela mesma residencial pegajosa (script) | ticket aceito; página de relação **vazia** | 57,3 s (captcha 47 s) | R$ 0,04 |
| 3 | provider corrigido, residencial | **`nao_encontrado`** | 53,6 s | R$ 0,04 |

Contraprovas grátis (sem captcha), do datacenter: token falso → o formulário volta com **"CAPTCHA
inválido."**; o mesmo fluxo pelo Guzzle mantém a sessão; esperar 25 s antes do POST não derruba a
sessão. Logo o "sessão expirou" só aparece com ticket **real** resolvido noutro IP — a origem amarra o
ticket do Tencent ao IP de quem posta (o PJe do TJBA, mesmo captcha, não amarra). Achados da página:

- **O vazio não imprime "0 resultados".** Vem a página de relação inteira — "Critérios Informados" com
  o documento, `formEnvia`, cabeçalho da tabela — e o título da relação em branco. Fixture:
  `tests/Fixtures/TjbaProjudi/relacao-vazia-cnpj.html`.
- O formulário ainda traz um captcha de imagem (`captcha.jpg`), mas **comentado** no HTML; o Tencent
  `189907471` segue o único.
- ⚠️ Com o campo `token` **vazio** a origem não valida o captcha e devolve a relação. É falha dela;
  o provider **não** usa isso — compra o ticket em toda pesquisa.

**Conserto:** `TjbaProjudiProvider` sai pela residencial pegajosa (`Egresso::para`, ponto
`tjba_projudi_primeiro_grau`, que o catálogo já declarava residencial) e passa a mesma saída ao
`TencentCaptcha::resolver` (`proxy`/`proxytype` no `in.php`); `pronta()` exige `Egresso::pronto`; o
vazio com critérios conferidos vira `nao_encontrado`; "sessão expirou" e "CAPTCHA inválido" ganham
mensagem própria no `retry`. Saiu de `api.busca_nacional.fontes_fora`. **Gasto: R$ 0,12** (3 captchas).
Positivo pela residencial não foi remedido (alvo de terceiro; o parser da relação cheia não mudou).

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

| Chave | Resultado |
|---|---|
| `certidao_tjba_civel` | negativa, `01460971E` |
| `certidao_tjba_criminal` | negativa, `01460972E` |
| `certidao_tjba_criminal_2g` | negativa, `00151763E` |
| `certidao_tjba_falencia` | negativa, `01460973E` |
| `certidao_tjba_juizado_civel` | negativa, `00052534` |

R$ 0 de origem. Sem `--com-cadastro` as cinco recusam antes de chamar (nome e endereço vão impressos).

Atualização 23/11/2026: as 4 só PF (inventário, interdição, eleitoral 2º, juizado criminal) recusam sem o município da pessoa (impresso como endereço). A API passou a publicar `municipio` nelas (`parametros_pf` na linha); prova pendente do município do dono.

Atualização 23/11/2026 (CPF do dono): inventário, interdição, eleitoral 2º e juizado criminal negativas, PDF com o CPF; APIs abertas.

## 2026-11-24: por que as fatias do 2º grau não fecham

Sem captcha, R$ 0. Ponto de partida: lote 1170, PJe 2º grau, "as fatias de data não fecharam o total da origem" em 6 de 6 chamadas (31 a 39 captchas cada, ~700 s). Falha não arquiva página, então nada do 2º grau pôde ser relido.

- **1º grau do mesmo alvo fecha** (33 relações arquivadas no lote 1170): 44 = 25 + 19, 31 = 22 + 9; nenhum CNJ repetido dentro de página; 341 CNJs, 341 `ca`.
- **`ca` é estável por autuação no mesmo dia:** 240 de 240 CNJs vistos em mais de uma busca (sessão nova a cada uma) têm o mesmo `ca`; nenhum `ca` com dois CNJs. 🔴 **Entre dias, não:** em 24/11, 90 CNJs vistos em 23/11 voltaram com 90 `ca` diferentes (ver complementação abaixo).
- **O código se contradiz:** em `particionar()` a fatia é folha quando `count(lista) === total` (linhas); em `coletar()` o pai exige `count(unique(processo)) === total` (CNJ único). CNJ em duas linhas passa na folha e nunca fecha no pai. Reproduzido com HTTP falso: principal e recurso interno na mesma fatia, e em fatias diferentes, dão `retry`.
- **De onde viria a repetição:** no DJEN, 3 de 12 CNJs com agravo interno publicado trazem duas classes no mesmo número; um deles tem agravo de instrumento, `.1.AgIntCiv` e `.2.AgIntCiv`. Como a relação pública do `pje2g` lista isso **não foi medido**.
- **Correção (aplicada às 00:15, OK do Felipe):** `coletar()` confere por `url` (ficha) única. Testes em `TjbaPjeTest`: fecha os dois cenários com recurso interno, recusa a fatia que perdeu linha e as fatias sobrepostas; o teste falhou antes da correção. Contar **linhas** seria errado: aceita fatias sobrepostas (22 processos como se fossem 44).

**Leitura real do 2º grau (00:29, OK do Felipe, R$ 1,60 em 40 captchas, 744 s, origem `smoke`):** `33000167000101` (Petrobras), `somente_relacao`, páginas lidas no evento HTTP.

- **O 2º grau repete o CNJ:** 484 autuações, 484 `ca`, **432 CNJs**; 36 CNJs com mais de uma autuação (19 apelação + embargos de declaração; o resto com agravo interno, até 6 autuações no mesmo número). Já na 1ª página: 30 linhas, 27 CNJs, 30 `ca`.
- **`ca` estável também no 2º grau:** nenhum `ca` com dois textos entre as 40 buscas.
- **O que NÃO provou:** a Petrobras é grande demais. Das 40 buscas, 34 vieram limitadas em 50 e as outras fecharam em até 28 linhas, então nenhum nó exato de 31 a 49 chegou à conferência. A relação saiu `sucesso`, truncada, com períodos não pesquisados.
- **Prova da correção no alvo real (refação do lote 1170, 00:53 a 01:19, OK do Felipe):** 2º grau `sucesso`, 188 CNJs em 217 autuações (22 números repetidos: AI + EDCiv em 15), 2 períodos não pesquisados (28/07 a 07/08/2025). Páginas arquivadas: pai de 46 = 28 + 18 e pai de 46 = 20 + 26, com 46 fichas cada e **38 e 31 CNJs**. A conta antiga (CNJ) não fecha nenhum dos dois; a nova fecha. Terceiro par, sem repetição (34 = 29 + 5), fecha nas duas. Custo: R$ 1,56.
- **A 1ª passada dessa refação falhou (743,6 s, R$ 1,48, 37 captchas)** e a nova tentativa do job entregou (756,1 s). Não foi "fatias não fecharam" (essa não é repetida). A mensagem some quando a tentativa seguinte dá certo, mas o `laravel.log` guardou a causa: `pje.transporte.queda` às 04:06:06 UTC, POST da página de uma **ficha**, cURL 35 (TLS derrubado) em 4,4 s, no mesmo segundo em que a chamada fechou em `retry` (`fonte_chamadas` 12026). A partição já estava pronta e paga; a ficha não tinha guarda própria e a exceção derrubou a relação inteira. O mesmo padrão aparece no monitoramento de 23/11 08:04 (2º grau, `retry` em 54 s, cURL 35 na ficha).
- **Correção (24/11, 03:25, R$ 0, "ok" do Felipe):** na busca por parte, ficha que falha deixa o processo sem movimentos (`movimentacoes_nao_servidas`, entra em `fichas_truncadas`) e a relação sai; queda de conexão para de abrir as fichas seguintes; a página da ficha cuja conexão cai é repetida uma vez (sem captcha). Na busca por número a ficha é a resposta e segue `retry`, agora com o motivo ("A conexão com a origem caiu (cURL 35)."), nunca a URL. 4 testes novos em `TjbaPjeTest`, os 4 falharam antes. Toda tentativa `retry`/`fatal` de qualquer fonte passa a ir ao log como `consulta.tentativa_falhou` (lote, fonte, custo, motivo sem documento).
- **Resto conhecido:** a relação entregue é por CNJ e a origem conta autuações. O aviso "Faltam N" só usa o total da raiz quando ela não foi limitada e nenhuma fatia pendente trouxe contagem; nesse caso raro o N sai alto pelo número de repetições.

**#1171 (busca nacional de prova, CNPJ da casa, OK do Felipe):** PJe 1º `retry` (R$ 0,12) e depois `nao_encontrado` (R$ 0,04); PJe 2º `nao_encontrado` (R$ 0,04).

## 2026-11-24: complementação do 1º grau do lote 1170 (OK do Felipe, teto R$ 1,20)

O 1º grau do #1170 saiu com 341 processos e 12 janelas de autuação não pesquisadas (17/12/2019 a 29/11/2024).

- **As 12 janelas, de graça:** o ledger tem R$ 1,32 = 33 captchas, e há 33 relações arquivadas: a partição parou por TEMPO (700 s), não por orçamento. As páginas não trazem as datas pedidas, mas a árvore é determinística: simulada com as 33 respostas em ordem (lotes 1, 2, 2, 2, 2, 4, 4, 8, 8), entrega os mesmos 341 CNJs um a um e as mesmas 12 janelas da mensagem. São 6 pares: 3 com pai de total exato (31, 34, 34, com 30 já listados) e 3 com pai cortado em 50.
- **Economia conferida nas páginas reais:** nas 3 janelas exatas em que as duas metades tinham sido buscadas, a metade antiga estava inteira nos 30 da página do pai (sem exceção). Virou regra do provider (ver contrato).
- **Chamadas (origem `cli:tjba:completar-periodos`, lote 1170, R$ 1,16 em 29 captchas):** 3 metades recentes das janelas exatas (28, 10 e 15 processos) e as 3 antigas (3, 24 e 19), R$ 0,28; as 6 janelas sob pai cortado numa chamada só (`periodos`, `max_buscas` 23): 22 buscas, 287 processos, 599 s, R$ 0,88, 9 janelas menores (11 a 45 dias, de 12/06/2021 a 07/11/2024) ficaram `nao_pesquisado` no teto.
- **Resultado:** 341 → **547 processos** (+206: 2020 1, 2021 84, 2022 34, 2023 8, 2024 79). Junção por CNJ no bloco do resultado 2120, conferida antes por ida e volta (a montagem refez palavra por palavra a mensagem que o cliente recebeu); 27 páginas novas arquivadas (84 ao todo), comprovante refeito e os 2 anteriores preservados. Tela do cliente, tela da busca nacional e a projeção da API devolvem 547. Cliente não cobrado.
- **2ª rodada, 17:26 (OK do Felipe, teto R$ 1,60):** as 9 janelas numa chamada (`periodos`, `max_buscas` 40): 40 buscas, R$ 1,60, 752 s, 354 processos, **191 novos: 547 → 738**. Junção pelo `TjbaPjeFonteBase::mesclarComplemento` (html-92), com ida e volta conferida antes; 124 páginas arquivadas, foto da tela refeita no terminal. Sobram 11 janelas, todas de 28/06 a 18/10/2024: 2 dias isolados com mais de 30 processos (faltam 10, a busca pública não divide um dia; só pelo número) e 9 não pesquisadas no teto. Total da complementação: R$ 2,76.
- **3ª rodada, 17:55 (OK do Felipe):** 1º grau, as 9 janelas não pesquisadas: 9 buscas, R$ 0,36, 158 processos, **38 novos: 738 → 776**; 2º grau, as 2 janelas de 28/07 a 07/08/2025: 2 buscas, R$ 0,08, **188 → 193, sem pendência**. Sobram no 1º grau só 5 dias isolados de outubro/2024 com mais de 30 processos cada (34, 36, 41 e dois cortados em 50): ao menos 61 processos que a busca pública não entrega (um dia não se divide). Total das complementações do #1170: R$ 3,20.
- 🔴 **Erro meu, R$ 0,12:** decidi se a metade antiga era necessária comparando `ca` de hoje com o de ontem, e o `ca` muda entre dias (90 de 90 diferentes). Pelo CNJ as 3 janelas exatas já fechavam com a metade recente. Juntar relações de dias diferentes é por CNJ no 1º grau; no 2º grau o CNJ se repete e não há chave estável entre dias.

## 2026-12-15: PJe Consulta Pública 2.x, primeira prova real (PRs #439 e #440)

Autorizado pelo Felipe: três consultas, até R$ 0,12. Comando `tjba:processos --sistema=pje
--uma-pagina --permitir-paga`, container de produção, `size=2000`, sem abrir ficha.

| Grau | Alvo | Resultado | Tempo | Custo estimado |
|---|---|---|---|---|
| 1º | CNPJ da casa `63112970000107` | `nao_encontrado`, HTTP 200 | 43 s | R$ 0,04 |
| 2º | CNPJ da casa `63112970000107` | `retry`, conexão caiu na busca | 44 s | R$ 0,04 |
| 1º | Coelba `15139629000194` | `sucesso`, **50 processos** | 23 s | R$ 0,04 |

- O ticket Tencent é aceito pela API nova no 1º grau, saída direta.
- 50 é o corte por pesquisa já medido no portal antigo em 07/11/2026. `size=2000` não o contorna.
- No 2º grau, oito chamadas gratuitas pelo mesmo ISP responderam em 1 a 3 s (configuração `200`;
  busca sem ticket válido `400`). A queda só apareceu com captcha válido; causa não medida.
- Sem medir: `pageInfo` e `messages` no corte, ticket em outra página ou janela, ficha e busca por número.

## 2026-12-15 (2ª rodada): 2º grau responde e o ticket é por filtro

Autorizado pelo Felipe: duas consultas. Saldo do 2Captcha de US$ 47,073 para US$ 47,058, ou
**US$ 0,015 em dois captchas**. Uma tentativa anterior do 2º grau, com o ISP no solver, voltou
"captcha não resolvido".

| Grau | Alvo | Chamadas com o mesmo ticket | Resultado |
|---|---|---|---|
| 2º | CNPJ da casa, captcha sem proxy, busca pelo ISP | 2 iguais | `200` nas duas, `count` 0 |
| 1º | Coelba | sem data, páginas 1 e 2, `size` 2000 e 30 | `200` nas quatro, 50 processos, 1980 a 1992 |
| 1º | Coelba | seis faixas de data | `400` de captcha nas seis |

O aviso da origem veio em toda página com linhas: "somente os 50 primeiros serão exibidos".

## 2026-12-15 (3ª rodada): 2º grau confirmado depois do deploy do #443

Autorizado pelo Felipe, uma consulta. `tjba:processos --sistema=pje --grau=2
--cnpj=63112970000107 --uma-pagina --permitir-paga`: `nao_encontrado`, HTTP 200, 34,6 s, custo
estimado R$ 0,04. As duas fontes voltaram a `operacional` no automático.

## 2026-12-15 (4ª rodada): divisão por data na 2.x (PR #447)

Autorizado pelo Felipe, até três captchas. `tjba:processos --sistema=pje --grau=1 --cnpj=15139629000194
--max-captchas=3 --permitir-paga`: `sucesso`, 45 s, custo estimado R$ 0,12.

| Faixa de autuação | Processos | Corte |
|---|---|---|
| sem data | 50 | sim |
| 16/12/2021 a 15/12/2026 | 50 | sim |
| 01/01/1900 a 15/12/2021 | 50 | sim |

Total de **100 CNJs distintos**, de 1980 a 2018, e quatro faixas `nao_pesquisado`. O cliente lê "Lista incompleta" com
as faixas que faltaram. Filtros de data com ticket próprio: provados no 1º grau.

## 2026-12-16: 2º grau dividido, número CNJ, ficha e filtro OAB

Autorizado pelo Felipe, seis captchas e depois mais um. Sete pagos, R$ 0,28 estimado; uma tentativa sem solução do solver não
foi cobrada.

| Comando | Resultado |
|---|---|
| `tjba:processos --sistema=pje --grau=2 --cnpj=15139629000194 --max-captchas=3 --permitir-paga` | `sucesso`, 87 s, 100 CNJs distintos (1991 a 2005), 4 faixas `nao_pesquisado`, R$ 0,12 |
| `tjba:processos --sistema=pje --grau=1 --processo=8004834-37.2018.8.05.0074` | 1ª: `retry` em 52 s, solver sem solução, R$ 0. 2ª: `sucesso`, 14 s, ficha com foro, vara, 19 movimentações e 3 peças, R$ 0,04 |
| `tjba:processos --sistema=pje --grau=2 --processo=0149923-15.2005.8.05.0001` | `sucesso`, 33 s, ficha com colegiado, 100 movimentações e 32 peças, R$ 0,04 |
| Sonda direta, 1º grau, `OAB=25510&estadoOAB=BA`, autuação 16/12/2025 a 16/12/2026 | captcha em 16 s; `200`, `count` 0, `size` 100, R$ 0,04 |
| Sonda direta, 1º grau, `nomeAdvogado=MILENA GILA FONTES` (a mesma advogada), mesma janela | captcha em 33 s; `200`, `count` 50 com aviso de corte, CNJs de 2026, R$ 0,04 (7º captcha, autorizado à parte) |

Sem captcha (grátis): a API reconhece `nomeParte`, `nomeAdvogado`, `OAB` + `estadoOAB`, `classeJudicial`; nome com
uma palavra só é recusado antes do captcha. Detalhe em [sistemas](sistemas.md).

Observação de passagem: `tjba:processos --processo=...` resolve captcha sem exigir `--permitir-paga`; a trava do
comando só cobre a sonda por documento.

## 2026-12-20 — Carteira BA25510

A consulta da Militância foi um GET por página, sem emitir certidão. A leitura antiga parou
ao encontrar os recursos R2 e R3. Até ali o custo tinha sido zero. A coleta seguinte guardou
as páginas em arquivos temporários cifrados. O leitor da worktree validou a coleção completa,
de 01/01/1900 a 20/12/2026, sem voltar à origem para conferir as correções.

- 151 páginas, 150.905 atuações e **99.824 CNJs distintos** em 200 blocos.
- Seis identificadores R1, um R2 e um R3 permaneceram vinculados aos CNJs respectivos.
- A validação local consumiu 4,2 s e atingiu 59,4 MiB com a lista dos CNJs em memória.
  Esse tempo exclui a coleta HTTP e a importação em banco.

A prova do PJe usou o nome obtido na coleção integral, autuações de 20/12/2025 a 20/12/2026,
e um captcha autorizado por grau. A confirmação de OAB dependia de receber candidatos com ficha.
O ensaio não criou vínculos de cliente nem fez débito de saldo.

| Grau | Candidatos | Confirmados | Homônimos descartados | Fichas pendentes | Novos CNJs na união | Captchas | Tempo |
|---|---:|---:|---:|---:|---:|---:|---:|
| 1º | 0 | 0 | 0 | 0 | 0 | 1 | 21,7 s |
| 2º | 0 | 0 | 0 | 0 | 0 | 1 | 24,5 s |

Os dois graus devolveram HTTP 200 com contagem zero. A união permaneceu em **99.824 CNJs**.
Foram **duas rodadas, R$ 0,08 estimados**. Como a relação veio vazia, nenhuma ficha foi
aberta e a conferência real da OAB permaneceu sem controle positivo nesta rodada.

A grafia histórica mais frequente, enviada no ensaio, apareceu em 138.185 linhas da Militância.
A grafia que trouxe 50 processos no controle de 16/12 apareceu em 12.719. Uma terceira grafia
apareceu uma vez. Entre habilitações iniciadas nos últimos 12 meses, a proporção se inverteu.
Foram 267 para a grafia do controle e 13 para a histórica.

O código final prioriza a grafia com mais habilitações na janela do PJe. A repetição local
das 151 páginas confirmou por comparação exata que o nome escolhido coincide com o controle
positivo de 16/12. O histórico da CLI e a contagem de 99.824 CNJs permaneceram iguais.
Com o orçamento consumido, a versão corrigida não fez nova consulta paga. A divisão
por datas, a confirmação na ficha e o descarte de homônimos foram exercitados em testes
simulados. A cobertura segue parcial.
