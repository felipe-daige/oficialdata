# Smokes pagos — Skynet

Ledger append-only. Não guardar aqui a resposta bruta, CPF, nascimento, endereço, telefone ou
e-mail retornado; as fixtures de parser são sintéticas.

| Data | Comando | Alvo autorizado | Entrega observada | Custo |
|---|---|---|---|---|
| 2026-08-26 | `/nome` | pessoa do caso 10, autorizada pelo operador | resposta textual curta; formato capturado e sanitizado | 1 consulta do plano do bot |
| 2026-08-26 | `/cpf3` | CPF de teste indicado pelo operador | ficha textual com identidade, endereços, contatos e parentes; vizinhos descartados | 1 consulta do plano do bot |
| 2026-08-26 | `/nome` | José de Matos da Silva | 24 candidatos em 1 mensagem, 3.132 bytes; sem anexo | 1 consulta do plano do bot |
| 2026-08-26 | `/nome` | Caio Caires | 13 candidatos em 1 mensagem, 1.752 bytes; sem anexo | 1 consulta do plano do bot |
| 2026-08-27 | `/placa` | placa de veículo indicada pelo operador | ficha do veículo com proprietário e possuidor nomeados, restrições, emissão do último CRV e data de atualização da base (dia anterior) | 1 consulta do plano do bot |
| 2026-08-27 | `/telefone` | celular do próprio operador | **registro ÚNICO** (sem `RESULTADO`): titular + `CPF/CNPJ` + endereço completo (logradouro, número, complemento, bairro, cidade, estado, CEP). Único comando da ponte que devolve endereço | 1 consulta do plano do bot |
| 2026-08-27 | `/email` | e-mail do próprio operador | 1 resultado. ⚠️ **O titular devolvido NÃO é o dono do endereço** — ver a nota de confiabilidade abaixo | 1 consulta do plano do bot |
| 2026-08-27 | `/email` | segundo e-mail autorizado pelo operador | 2 resultados (`RESULTADO: 1`, `RESULTADO: 2`) — caminho múltiplo confirmado, mesma forma do `/nome` | 1 consulta do plano do bot |
| 2026-09-13 | `/nome` e `/cpf3` | alvo do lote **629** | **MENSALIDADE VENCIDA**: nas duas chamadas o bot respondeu *"Seu plano expirou. Por favor, renove o seu plano para continuar utilizando os nossos serviços."* em vez da ficha. Evidência do texto exato que o `RespostaSkynet::planoExpirado()` passou a reconhecer | 2 mensagens gastas, 0 consulta entregue |

## Nota de confiabilidade do `/email` (medida, não presumida)

Os dois smokes de `/email` de 2026-08-27 mostraram o limite da fonte: um endereço pessoal conhecido
devolveu **uma pessoa que não é a titular dele**, e o segundo devolveu duas pessoas diferentes. A
origem não declara COMO liga endereço a cadastro — formulário preenchido por terceiro, e-mail
reaproveitado, dado antigo e endereço de familiar produzem o mesmo registro.

Consequências que já estão no código, e que não devem ser desfeitas por parecerem excesso de zelo:

- `TitularEmailFonte` devolve **lista**, mesmo com um resultado só, e **nunca** nomeia um titular
  (não existe `titular_nome` no bloco, ao contrário do `/telefone` e do `/placa`).
- O chip da vitrine conta "cadastro associado", não "titular".
- A vitrine leva a especificidade `Indício fraco` com `peso 5` — o maior do catálogo.

## Formato por comando (o que o parser mede)

| Comando | Forma | Chave do documento | Tem endereço? |
|---|---|---|---|
| `/cpf3` | ficha única, com seções | `CPF` | sim (lista de endereços) |
| `/nome` | lista `RESULTADO: N` | `CPF` | não |
| `/email` | lista `RESULTADO: N` | **`CPF/CNPJ`** | não |
| `/telefone` | registro único | **`CPF/CNPJ`** | sim (um, estruturado) |
| `/placa` | registro único + blocos de pessoa | `CPF/CNPJ` | não (município/UF do registro) |

🔴 `/nome` e `/email` têm a MESMA forma e grafias DIFERENTES para o documento. Reusar o parser de um
no outro devolve candidatos sem documento — e a fonte, que descarta candidato sem documento, grava
"nada consta" sobre uma busca que achou gente. É o que o teste
`tests/Unit/Advocacia/BuscaPorContatoFontesTest.php` (`lê CPF/CNPJ no e-mail, onde o /nome lê CPF`)
existe para travar.

O fornecedor não expõe custo monetário por chamada; o custo observável é uma unidade do plano
contratado. Preço ao cliente não é custo do fornecedor: a venda é R$ 19,90 (`/cpf3`) e R$ 9,90 (`/nome`) desde 18/12/2026.


- 2026-10-08 — Validação local do atalho nominal em Consultas com dados sintéticos; nenhuma chamada ao bot, nenhum consumo do plano. Não constitui novo smoke da origem.

- 2026-10-08 — Modal nominal na primeira etapa validado com provider simulado: cobrança/reenvio/estorno, homônimos e cliente com nascimento; Chromium claro/escuro desktop/celular. Nenhuma chamada ao bot e nenhum novo smoke pago.

- 2026-10-08 — Persistência de sexo da pessoa escolhida validada com provider simulado, reutilização individual/em lote e proteção contra adulteração/registro dos homônimos descartados. Nenhuma chamada ao bot, consumo do plano ou novo smoke pago.

- 2026-10-11 — Descoberta opcional de sócios no R3 validada com serviço simulado: filtro de nome/máscara, homônimos, escolha explícita, idempotência, conta/ator/pedido, nascimento sugerido e anexo sem dados de contatos/familiares. Chromium desktop/celular claro/escuro e PDF sintético revisados. Nenhuma chamada ao bot, consumo do plano ou novo smoke pago; isto não prova a saúde atual da origem.

## Validação local — 13/10/2026

R3: fixture sintética do próprio pedido com dois endereços iguais produz uma ficha de endereço, sem matrícula, telefone ou consulta adicional; anexo de sócio não inclui os endereços. `RelatorioBensTest`: caso “usa endereços privados”. Nenhuma chamada Skynet realizada; não constitui novo smoke externo.

## Validação local — 14/10/2026

Planos investigativos: descoberta `/cpf3` simulada com aviso de limite e ficha sem nome retorna 503, devolve a reserva de cota e preserva saldo. Suítes de identidade/busca nominal usam preço de fixture para medir débito, estorno e idempotência; a regra comercial vigente é coberta separadamente. Nenhuma chamada ao bot, consumo do plano do fornecedor ou novo smoke pago; não prova saúde atual da origem.

## Validação local — 16/10/2026

Atalhos de titularidade em telefone solto/pasta e resultado investigativo, com deduplicação e número preenchido; PDF sintético com 36 números validado por `pdftotext`, inclusive após quebra de página. 41 testes/194 asserções aprovados. Nenhuma chamada ao bot, consulta paga ou consumo de plano; não constitui smoke externo. Amostra visual/PDF em `/tmp/titularidade-20261016/`.

## Relatório investigativo com imagens — 16/10/2026

Relatório incorpora o comprovante privado de `/cpf3`; comprovante novo ilustra todos os endereços distintos e o relatório complementa arquivos antigos. Testados seis endereços, indisponibilidade, exclusão, caminho alheio, arquivo ausente e reutilização sem nova busca de imagens. Amostras de relatório/comprovante em `assets-privados/relatorio-investigativo-20261016/`, com imagens explicitamente sintéticas. Nenhuma chamada ao bot, Maps ou provedor externo; não constitui smoke pago nem prova saúde atual da origem.

## Sentinela `NULL` na ficha `/cpf3` — 06/11/2026

Leitura do histórico da ponte (`PonteClient::historico`, grátis — nenhuma chamada nova ao bot e nenhum consumo do plano do fornecedor) sobre duas respostas reais de `/cpf3` do mesmo CPF: as duas traziam `• E-MAILS:` seguido de `SEM INFORMAÇÃO`, confirmando que a origem não tinha e-mail do alvo — `emails: []` na plataforma estava correto. Uma delas trazia `NULL` literal no lugar do bairro (`R CERAMICA, 103 - E PROX PANUFICADORA SAO - NULL, SIMOES FILHO-BA 43700000`). Parser passou a tratar `NULL` como vazio junto do `SEM INFORMAÇÃO`, sem colapsar os separadores do endereço; `RespostaSkynetTest` cobre os dois casos, inclusive a leitura das sete partes por `EnderecoTexto::partes()`. Antes do ajuste o bairro saía `Null` e seguia para o geocodificador. Limpeza pontual dos dados já gravados: 3 endereços em `consulta_resultados` 1744/1846 e nos espelhos `participante_scores` 1118/1142; comprovantes PDF já arquivados conservam o texto original da origem. Não prova saúde atual da origem.

## Captcha anti-flood — 13/11/2026

Durante a varredura de prova de CPF, 10 perguntas `/nome` em 56 s (05:16:51–05:17:47 UTC, dentro do teto da ponte) levaram o bot a responder `⚠️ Muitas consultas em pouco tempo. Resolva o captcha para continuar.` com botões numéricos. As duas perguntas seguintes ouviram `⏳ Verificação pendente…` (desafio expirado, sem botões) e `🔐 Verificação pendente. Resolva o captcha…` (com botões); o Felipe resolveu o último no app. Leitura do histórico pela ponte (grátis): a mensagem do desafio resolvido **sumiu** do chat; a do desafio expirado ficou. Esse é o sinal que o vigia usa para liberar. Consumo: 13 mensagens do plano naquela rodada, sem custo avulso. Trava, aviso e liberação implementados no mesmo dia (`VerificacaoSkynet`, `skynet:verificacao`); 7 testes em `tests/Feature/Provedores/VerificacaoSkynetTest.php`.

## 2026-12-17 — excedente do Investigação 50

No app-test, o lote web alocou a 50ª localização na cota e debitou R$ 2,97 da 51ª
(`investigativa_cpf`), sem reservar outra unidade. Fila simulada, sem chamada à ponte.

## 2026-12-20 — Situação do CPF

Teste local com dados sintéticos em `CardInvestigativaCpfTest` e `FichaPessoaTest`. A consulta privada não classifica o CPF. Sem chamada externa ou cobrança.

## 2026-12-20 — Identidade no Estúdio

Verificação local com dados sintéticos em `tests/Browser/estudio.mjs` e `EstudioTest`. Nascimento repetido aparece uma vez, valores diferentes são preservados e a filiação permanece acessível. Sem chamada ao provedor ou cobrança.

## 2026-12-20 — Verificação local do consumo exibido

Testes de busca por nome e identificação por CPF com respostas simuladas cobriram reserva, reenvio idempotente, estorno e recusa de excedente sem consentimento. Sem chamada à origem ou custo externo.

## 2026-12-18 — Consulta por placa

Uma chamada autorizada a `/placa` pelo SkynetProvider. HTTP 200, `nao_encontrado`, sem dados estruturados, `billable=true`. Sem reenvio.
