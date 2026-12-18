---
status: em-andamento
atualizado: 2026-10-07
owner: Felipe
tags: [provedor, sollos, credito, score, avulsa, spec]
---

# Sollos — consultas de CRÉDITO como fontes avulsas (spec para execução no servidor)

## Execução de 2026-10-07 — estado e decisões

**No ar (4 de 6):** `credito_score_pf` (#49), `credito_score_pj` (#88), `cadastro_quod` (#118/#119), `renda_presumida` (#83),
no grupo novo "Crédito e restrições", com preço, custo e travas abaixo. Ledger em [`smokes.md`](smokes.md)
(Fase A R$ 3,68 + smoke pelo sistema R$ 0,89 = **R$ 4,57**, conferido no `/faturamento`).

**Paradas na Fase A (sem fonte):** `cheque_sem_fundo` (#55 e #62 deram 500, não cobrado),
`restricoes_socios_pj` (#57 deu 500). Perguntar à Sollos antes de novo smoke.

**Renda (#83), revista no mesmo dia:** vazia no CPF do dono e num 2º CPF, com dado no 3º (classe A,
rendas, profissão). Construída por decisão do Felipe: o vazio é "sem informação" (Negativa), nunca
renda zero, e o card avisa que nem todo CPF tem renda na base e que a consulta é cobrada assim mesmo.
Smoke pelo sistema R$ 0,12. Total de crédito no dia: R$ 4,93.

**Decisões:**
- `fontes_sensiveis` põe a fonte na categoria de preço `investigacao` (R$ 9,90), que passaria por cima
  do §1. `CatalogoFontesAvulsas::categoriaDePreco()` devolve `simples` para `fonte_etapa = credito`.
- Etapa `credito` adicionada em `etapasDe()` ("Crédito e Restrições") e no tema do relatório; cor e
  ícone próprios na vitrine. Não foi preciso cair para `passivo`.
- Score não decide o veredito; `INDETERMINADO` quando falta o bloco de crédito, mesmo com score.
- O #88 não trouxe protesto num CNPJ com 7 — o card do PJ diz para usar Protestos Nacionais.
- Quod: `custo_provedor_tabela` = R$ 0,79 (o maior dos dois ids); o custo real vai por id no ledger.
  Grava nome, nascimento/abertura, situação, endereços e telefones; sem e-mail, gênero e sócios.
  Fica em `FonteSemVeredito` (achar cadastro não é irregularidade).
- Siglas: `SCPF` / `SCPJ` / `QUOD` (a vitrine não aceita sigla repetida).

**Validação visual (2026-10-08):** vitrine claro/escuro, desktop/celular, feita pela sessão principal. A cor
do grupo trocou de `#9a3412` para `#b91c1c` (`CorCategoria`): no escuro o rótulo ficava vermelho-escuro
sobre fundo escuro; `#b91c1c` o tema escuro já clareia para `#fca5a5`. Pendente: card do RESULTADO.

**Drawer da Investigação (2026-10-08):** as 4 entram como fixas em `InvestigacaoController::EXPANSOES`,
depois do registro PJ e antes do patrimônio; Quod fica junto da ficha investigativa (mesma pergunta:
onde a pessoa/empresa está). Fora da prévia de próximos passos (`na_previa`). Visual do drawer pendente.

> Decisão do Felipe (2026-10-07): **não temos nada de crédito hoje e precisamos muito**. Primeiro
> como **fontes avulsas** na vitrine de `/app/consultas`; o relatório do Inquilino e o Completo do R1
> ficam para spec separada (não construir aqui).
>
> Contexto obrigatório: [`README.md`](README.md) (contrato, §7 fontes no ar, §8 pós-pago) ·
> [`catalogo.md`](catalogo.md) (ids, parâmetros, produto de origem) · [`smokes.md`](smokes.md)
> (ledger append-only). Implementações de referência — copiar o padrão, não reinventar:
> `ProtestosResumoFonte` (commit `a5414959`) e `CadinNacionalFonte` (feita por outro agente em
> 2026-10-07, ainda não commitada — ler no working tree).

## 1. Escopo

| # | Chave nova | Consulta Sollos (id · parâmetro) | Custo | Preço Gratuito | Alvo | Card da vitrine (nome que diz o que é) |
|---|---|---|---:|---:|---|---|
| 1 | `credito_score_pf` | #49 · `cpf` (SCPC Net + Protesto + Score PF) | R$ 0,89 | **R$ 4,90** | PF | "Score de crédito e negativações — CPF" |
| 2 | `credito_score_pj` | #88 · `cnpj` (BVS Define Risco Positivo + Score PJ) | R$ 1,29 | **R$ 4,90** | PJ | "Score de crédito e risco — CNPJ" |
| 3 | `cheque_sem_fundo` | #55 `cpf` / #62 `cnpj` (CCF) | R$ 0,20 | **R$ 2,99** | PF/PJ | "Cheques sem fundo (CCF)" |
| 4 | `renda_presumida` | #83 · `cpf` (Classe Econômica e Renda PF) | R$ 0,12 | **R$ 2,99** | PF | "Renda presumida e classe econômica" |
| 5 | `cadastro_quod` | #118 `cpf` / #119 `cnpj` (Quod Cadastral) | R$ 0,59 / 0,79 | **R$ 9,90** (18/12/2026; nasceu a R$ 2,99) | PF/PJ | "Cadastro em bureau de crédito (Quod)" |
| 6 | `restricoes_socios_pj` | #57 · `cnpj` (SCPC Net Portal Restrições PJ — "Define Limite Premium + Restrições dos Sócios") | R$ 2,49 | **R$ 7,90** | PJ | "Restrições financeiras da empresa e dos sócios" |

Fora deste trabalho: SCR Bacen (#75/#26 — exige autorização do titular, decisão pendente), veículos
(#139) e processos nacional (#103/#104) — reprovados nos smokes, aguardando a Sollos.

## 2. Fase A — smokes pagos (≈ R$ 6,60) — PRIMEIRO

Mesmo procedimento do smoke de protestos/CADIN: **uma vez cada, sem retry**, JSON cru gravado em
`storage/app/arquivo-assets-20261015/historico-referencia/smokes/sollos-credito-20261007/` **antes** de analisar; uma linha por chamada no
ledger (fato observado, sem PII); total conferido no `GET /consultas/faturamento` do dia (UTC).
Token: `SOLLOS_TOKEN` do `.env` (header `x-access-token`), base `SOLLOS_BASE_URL`. Nunca imprimir
o token.

Alvos (dado próprio, sem discussão de LGPD):
- **PF:** CPF do `users.id = 1` (`regexp_replace(cpf,'\D','','g')`).
- **PJ:** CNPJ `06007841000107` (tem protesto e dívida ativa conhecidos — deve dar restrição) e,
  se algum vier vazio, o CNPJ da empresa própria da conta 1 para comparar.

| Chamada | Corpo | Custo |
|---|---|---:|
| #49 | `{"cpf": ...}` | 0,89 |
| #88 | `{"cnpj": "06007841000107"}` | 1,29 |
| #55 / #62 | `{"cpf": ...}` / `{"cnpj": "06007841000107"}` | 0,40 |
| #83 | `{"cpf": ...}` | 0,12 |
| #118 / #119 | `{"cpf": ...}` / `{"cnpj": "06007841000107"}` | 1,38 |
| #57 | `{"cnpj": "06007841000107"}` | 2,49 |

Para cada resposta, anotar: campos de score (valor, faixa, escala, probabilidade de inadimplência),
negativações (quantidade, valor, credor, data, origem SPC/SCPC/Serasa), protestos embutidos,
consultas anteriores ao documento, dados cadastrais que vêm junto (para **não** gravá-los — §4),
tempo de resposta, síncrono × assíncrono.

**Parar e reportar ao Felipe (sem construir a fonte)** quando a resposta vier vazia num alvo que
deveria ter dado (como aconteceu com veículos), ou só com cadastro e nenhum dado de crédito. As
demais seguem para a Fase B.

## 3. Fase B — fontes avulsas

Uma classe por chave em `app/Services/Consultas/Fontes/Advocacia/`, `extends FonteSollosBase
implements FonteSemComprovanteDaOrigem`, com `idConsulta()`, `custoCreditos()`, `mapearSucesso()`,
`colunasComprovante()` e `origemBase()` (texto de procedência próprio — ex.: "Bureau de crédito
(base privada). Não é certidão nem registro oficial."). Registrar no `AppServiceProvider` junto das
outras Sollos. Fixture real **sanitizada** (sem nome, CPF, endereço, telefone de pessoa) em
`tests/Fixtures/Sollos/` e teste unitário por fonte.

Regras de normalização que valem para todas:
- `Positiva` = há restrição/negativação/CCF; `Negativa` = consultou e não há; ausência dos campos
  que decidem → `INDETERMINADO` (nunca nada consta sobre silêncio).
- Score **não** é Positiva/Negativa: o bloco traz `score`, `faixa`/`risco` e o texto da origem; o
  status segue as negativações que vierem junto (sem negativação = `Negativa`).
- Valor numérico vem como número em algumas consultas: usar `reais()` da base (já trata número).
- Lista em `registros[]` (uma linha por negativação/cheque/restrição), com rótulos de coluna no
  `ResultadoDetalhePresenter` — **chave sem rótulo é descartada em silêncio**. Evitar nomes de campo
  que já têm rótulo diferente lá (o CADIN teve de usar `estado_inscricao` porque `estado` = "UF").

Configuração por chave (copiar como `cadin_nacional` foi feito):

| Arquivo | O quê |
|---|---|
| `config/consultas.php` | `providers.sollos.consultas` (ids), `providers.sollos.precos` (custo por id), `fontes.<chave>` (custo), `fonte_nome.<chave>` (nome do card, §1), `fonte_etapa.<chave>` = `credito` |
| `config/advocacia.php` | `$fontesPublicasValidadas`, `precos.<chave>` (preço Gratuito, §1), `custo_provedor_tabela.<chave>`, esfera (`privada` — ver como `investigativa_cpf` está), descrição + `tipos_pessoa`, palavras-chave, e o **grupo novo da vitrine** (abaixo) |
| `config/orgaos.php` | órgão/origem (ver como as fontes privadas estão mapeadas) |
| `ResultadoDetalhePresenter` | listas onde `cadin_nacional` aparece (sigla curta, origem, relação em lista) + rótulos das colunas novas |

**Grupo novo na vitrine:** em `config/advocacia.php` → `grupos`, criar `credito` com label
**"Crédito e restrições"**, logo depois de `passivo`, contendo as 6 chaves. Conferir que
`fonte_etapa = credito` não quebra o strip de progresso nem `MetadadosFonte::grupo()`; se quebrar,
usar `passivo` e registrar a decisão.

## 4. LGPD e finalidade — obrigatório

- Bureau de crédito exige **finalidade declarada**. Colocar as 6 chaves em
  `advocacia.fontes_sensiveis` (com `true` direto — não é gate de liberação, é a declaração por
  consulta que o `executarFontes` já cobra, `advocacia.sensivel.finalidade_min`). **Não** colocar em
  `fontes_liberacao_por_conta` (essas são as de origem sem contrato; a Sollos tem contrato).
- **Minimização:** as consultas devolvem cadastro completo junto (nome, nascimento, mãe, RG,
  endereço, telefones, e-mails). A fonte grava **só** o que o card promete. `cadastro_quod` é a
  exceção: o produto É o cadastro — gravar nome, nascimento, situação, endereços e telefones, e
  nada além do que a origem trouxer sobre o próprio titular.
- Card e comprovante dizem: "Informação de bureau de crédito (base privada). Não é certidão e não
  substitui a consulta formal ao SPC/Serasa/Boa Vista." Score sempre com "estimativa da origem".
- Exige 1º depósito? **Sim** — colocar em `advocacia.fontes_exigem_deposito` (mesmo critério de
  protesto/CADIN: dinheiro de terceiro sai da nossa conta e o dado é sensível).

## 5. Produção (é o servidor — o working tree É produção)

- Config nova só vale após `config:cache` (como `www-data`) em app, worker-1..3 e scheduler.
- Fonte nova exige `docker restart oficialdata-worker-1 oficialdata-worker-2 oficialdata-worker-3`
  e conferir PID novo com `docker top`.
- Conferir no app **e** num worker: `CatalogoFontesAvulsas::chavesDisponiveis()` contém as chaves,
  `precoDe()` dá o preço do §1, `CustoFonte::de()` dá o custo (se der 0, `sollos` saiu de
  `advocacia.provedores_pagos` — não pode).
- Smoke ponta a ponta de **uma** das fontes pelo sistema:
  `php artisan consulta:smoke-fonte credito_score_pf --cpf=<cpf do user 1> --force` (R$ 0,89),
  registrar no ledger.
- Validação visual dos cards no grupo "Crédito e restrições" (Nova consulta → clicar num alvo →
  "Escolher fontes" → buscar "crédito"), claro/escuro, desktop/celular. Playwright em
  `/var/www/html/video-demo/node_modules/playwright-core`, chromium em
  `~/.cache/ms-playwright/chromium-1243/`; sessão admin temporária via tinker (gravar `login_web_*`
  numa sessão `database` e cifrar o cookie `oficialdata-session`) e **apagar a linha de `sessions`
  no fim**. Validar também o card do RESULTADO de uma fonte (pode montar com os dados do smoke dentro
  de transação desfeita, como fez o agente do CADIN).

## 6. Regras de convivência

- `config/advocacia.php`, `config/consultas.php`, `AppServiceProvider`, `ResultadoDetalhePresenter`
  e `FonteSollosBase` têm alterações não commitadas de outras sessões/agentes. Reler fresco antes de
  editar; editar por substituição pontual.
- **Não fazer commit.**
- Testes: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest <arquivos>'`; Pint nos
  arquivos tocados. O banco de teste é disputado por outras sessões: falha intermitente que passa
  sozinha não é regressão. `FontesSpPublicacaoTest` compara com lista escrita à mão já desatualizada
  — atualizar a lista com as chaves Sollos (`protestos_resumo`, `cadin_nacional` e as 6 novas).
- Helpers Pest são globais: prefixar nomes (`credSollos…`).

## 7. Ao terminar

Atualizar [`README.md`](README.md) §7 (tabela de fontes no ar), [`catalogo.md`](catalogo.md)
(prioridades), [`smokes.md`](smokes.md), esta spec (status + decisões), `docs/backlog.md` (1 linha).
Reportar ao Felipe: o que cada smoke mostrou, quais fontes entraram e quais não (e por quê),
decisões, custo total conferido no `/faturamento`, pendências.
