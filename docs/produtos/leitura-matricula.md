---
status: em-andamento
atualizado: 2026-12-26
owner: Felipe
tags: [produtos, cartorio, matricula, ia, relatorios]
---

> Auditoria de custo em 11/10/2026: única linha real Gemini 3.6 Flash, 4.461/2.088 tokens, 17,1 s, R$0,0459 histórico preservado. Tarifa Standard específica corrigida para US$0,75/3,75 por milhão ([Google](https://ai.google.dev/gemini-api/docs/pricing)); equivalência atual R$0,060349 com câmbio estimado 5,40. Configuração atual GPT-6 Luna com duas leituras ainda sem amostra real. Apuração e pendências em [Relatórios](relatorios/README.md#medição-dos-cinco-tipos-com-anexos--11102026). Nenhuma chamada paga nova.

Log: 29/12/2026: Matrícula Explicada e página do imóvel no Estúdio, com fichas e bens projetados após a leitura e identificadores declarados preservados no bem.

Log: 26/12/2026: a conclusão grava o instante UTC em `leitura.lida_em` e a atualização do esquema preserva essa data. O Rastro exige a data e o vínculo do resultado com o caso. Leituras antigas sem essa data ficam fora do Rastro.

Log: 14/12/2026: esquema 2, com cônjuge, estado civil e regime de bens de cada dono atual (`LeituraMatricula::VERSAO_ESQUEMA`), para o Posso comprar? consultar o cônjuge e o co-dono que a matrícula mostra.
Log: 14/12/2026: smoke do esquema 2 no gabarito (1696, 1716, 1750), com o código do PR #408 rodado avulso em produção (OK do Felipe): 3/3 concluídas, 28 a 42 s, R$ 0,12 no total (`gpt-6-luna`, leitura dupla). Conferem: 1696 com R.08 de R$ 102.400, credor da R.09 BARI e VERT dona pela Av.13; 1716 com o CPF da dona vazio (carimbo) e estado civil "separada judicialmente", sem cônjuge; 1750 com o compromisso da R.01. A R.09 da 1696 saiu vigente (não há cancelamento averbado; a consolidação tem alerta próprio). Nenhuma das 3 tem dono casado: o cônjuge achado fica para a prova do Posso comprar? real.

Log: 11/10/2026 — Tarifa específica corrigida e amostra histórica separada de estimativa corrente; sem alterar custo financeiro já registrado.

# Leitura da matrícula por IA

- [x] A [gaveta do Estúdio](investigacao/README.md#gaveta-de-consultas) usa o documento definitivo, inclusive quando a visualização está na chave direta. A leitura só é pedida após confirmar o preço no [rodapé do Estúdio](../plataforma/design-system/README.md#rodapé-de-preço-do-estúdio). Cancelar restaura as ações do resultado. Uma leitura já disponível para o mesmo arquivo na conta abre sem nova compra.

- [x] Na interface web, o [convite da Ficha](landing.md#indicação-da-ficha-do-imóvel) sugere o Kit da escritura depois de concluída a leitura. Fica oculto durante o processamento ou em caso de falha.

## Leitura dos PDFs — 14/10/2026

- [x] PDF da leitura: ônus na abertura, procedência da leitura explícita e tabelas em 10 pt; não transforma leitura em certidão. [Inventário, evidências e limites](relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


> Decisão de 2026-10-08 (Felipe): a leitura nasce como **produto próprio**, vendido na tela do
> documento, e o R2 (compra de imóvel) reaproveita o mesmo serviço. Preço **R$ 14,90**, único.
> Concorrente direto: Análise Matrícula, R$ 49,90.

## 0. Antes de começar

- Ler `CLAUDE.md` (protocolo de fases) e este doc inteiro. Não criar migration nova: editar a
  existente (§4) e aplicar o delta à mão em prod.
- **Nada de chamada paga a cartório.** A leitura trabalha só sobre PDF **já arquivado**. O único
  gasto é o Gemini; os testes usam `Http::fake()`.
- Padrões a copiar: `app/Services/Investigacao/LeituraAssistida.php` (chamada Gemini com esquema
  fechado e trava de números) e `app/Services/Relatorios/LeituraRelatorio.php` (falha silenciosa).
  Não editar nenhum dos dois: o serviço novo é irmão deles.

## 1. O que existe hoje (conferido em 2026-10-08)

- `registradores_matricula` (visualização, sem fé pública) e `registradores_certidao` (inteiro
  teor, ~4 h úteis) entregam **só o PDF**. Fontes:
  `app/Services/Consultas/Fontes/Advocacia/RegistradoresMatriculaFonte.php` e
  `RegistradoresCertidaoFonte.php`.
- O PDF é **imagem escaneada sem camada de texto** (medido em 2026-08-11, 1759×2374 em cinza:
  `pdftotext` só pega a tarja "SOLICITADO POR"). `dados.conteudo` vem vazio na prática.
  **Consequência: a leitura precisa mandar o PDF para o modelo como arquivo** (Gemini lê PDF
  escaneado com `inline_data` `application/pdf`), não texto extraído.
- O arquivo fica no disco `local`, em `comprovante_arquivo` do bloco do resultado
  (`CertidaoPedidoService.php:704`; arquivado por `ComprovanteArquivador`). A URL da origem expira
  em 7 dias e **nunca** é usada aqui.
- Botão "Ver matrícula (PDF)" e nota de fé pública:
  `ResultadoDetalhePresenter.php:3238-3253`.

## 2. O que o cliente recebe

Um card "Leitura da matrícula" logo abaixo do PDF, e o mesmo conteúdo em PDF próprio
(`PdfReport`, corpo 11 pt, regras do design system de PDF):

1. **Imóvel:** matrícula, cartório, descrição resumida, área, endereço e mudanças de numeração
   ou desmembramento.
2. **Dono atual:** nome, CPF/CNPJ como estiver no documento, fração, forma e data de aquisição.
   Desde 14/12/2026 (`versao_esquema` 2) também estado civil, regime de bens e cônjuge (nome e CPF),
   só quando escritos na qualificação; o cônjuge passa pelas mesmas travas de nome, número e DV.
3. **Cadeia de donos:** tabela cronológica com cada transmissão: de quem, para quem, data, forma
   (compra e venda, herança/partilha, doação, arrematação, adjudicação, integralização, outra),
   valor declarado e o **ato** ("R.3", "Av.5").
4. **Ônus em vigor:** penhora, hipoteca, alienação fiduciária, usufruto, indisponibilidade,
   arresto/sequestro, cláusulas de inalienabilidade, impenhorabilidade ou incomunicabilidade,
   servidão, ação averbada. Cada um com credor/beneficiário, processo se houver, data e ato.
5. **Ônus cancelados:** separados, com o ato do registro e o do cancelamento.
6. **Alertas** (regra no PHP, nunca do modelo; §5): venda depois de penhora ou indisponibilidade,
   titular falecido sem partilha registrada, imóvel em nome de PJ, alienação fiduciária ativa,
   mais de uma transmissão em 12 meses, ônus sem cancelamento.
7. **Próximo passo:** botão "Consultar os donos" que abre `/app/consulta/nova` já preenchida com
   os CPF/CNPJ completos encontrados (dono atual + anteriores), sem cobrar nada até o cliente
   escolher as fontes.
8. **Ressalva fixa**, no card e no PDF, em destaque (bloco azul, não rodapé cinza):
   "Leitura automática do documento do cartório. Confira cada item no ato indicado. Só a
   certidão do cartório tem fé pública." Na visualização acrescenta: "Este documento é uma
   visualização, sem fé pública."

🔴 Nunca escrever "imóvel livre de ônus". Sem ônus em vigor, a frase é: "Não identificamos ônus em
vigor neste documento. Confira os atos no PDF."

## 3. Onde é vendida

| Lugar | Como |
|---|---|
| Resultado de `registradores_matricula` e `registradores_certidao` (detalhe do lote) | botão "Ler a matrícula com IA · R$ 14,90", só quando o resultado tem `comprovante_arquivo` |
| Pedido da matrícula/certidão em `/app/consulta/nova` | checkbox "+ leitura por IA (R$ 14,90)". Cobra **quando o documento chega**, não no pedido: no inteiro teor o PDF chega horas depois e o documento pode nem vir. Executa em `CertidaoPedidoService::finalizar()` e no fim do `registradores_matricula`, via job |
| `/app/bens` e canvas de investigação | mesmo botão nos imóveis com matrícula arquivada no acervo da conta |
| R2 (compra de imóvel) | incluída no relatório, chamada direto no serviço (§6), sem cobrança separada |

Fora do menu: não é fonte do catálogo à la carte e não entra em `CatalogoFontesAvulsas`. O
documento precisa existir antes.

## 4. Modelo de dados

Tabela `matricula_leituras`, criada **dentro da migration existente**
`2026_01_29_000001_create_consulta_lotes_table.php` (onde já mora `relatorio_pedidos`), mais o
`CREATE TABLE` manual em prod e a linha em `docs/plataforma/schema.md` no mesmo commit:

| Coluna | Tipo | Nota |
|---|---|---|
| `id` | bigint | |
| `account_id` | fk accounts | dono da compra (`accountOwner`), membros herdam |
| `user_id` | fk users | ator que pediu |
| `consulta_resultado_id` | fk nullable | resultado de onde veio o PDF |
| `arquivo_path` | string | `comprovante_arquivo` lido |
| `arquivo_sha256` | char(64) | chave de reuso |
| `status` | string | `pendente` · `processando` · `concluida` · `ilegivel` · `falhou` |
| `leitura` | jsonb nullable | saída validada (§5) |
| `alertas` | jsonb nullable | calculados no PHP |
| `recusados` | int default 0 | campos derrubados pela trava |
| `modelo`, `tokens_entrada`, `tokens_saida`, `custo_reais` | | medição do Gemini |
| `valor_cobrado` | decimal(10,2) | 14.90 ou 0 (reuso, R2, estorno) |
| `saldo_transacao_id` | fk nullable | débito |
| `origem` | string | `resultado` · `pedido` · `bens` · `relatorio` |
| timestamps | | |

`UNIQUE (account_id, arquivo_sha256)`: **mesma matrícula na mesma conta nunca é lida nem cobrada
duas vezes**. O segundo pedido devolve a leitura existente, R$ 0. Não reusar entre contas: o
documento é da conta que pagou o emolumento.

## 5. Serviço `App\Services\Cartorio\LeituraMatricula`

```
public function configurado(): bool
public function ler(string $arquivoPath): array   // ['status' => ..., 'leitura' => ?array, 'recusados' => int, 'medicao' => array]
public function alertas(array $leitura): array    // regras do §2.6, PHP puro
```

- Lê os bytes do disco `local`. Acima de **15 MB** ou mais de **40 páginas**, `ilegivel` com motivo
  (matrícula longa demais para uma leitura confiável), sem chamar o modelo.
- Gemini `generateContent` com `inline_data` `application/pdf` (base64), `responseMimeType`
  JSON, `responseSchema` fechado, `temperature` 0.1, modelo de `config('services.gemini.model')`.
  Timeout e tentativas de `config('services.gemini.*')`.
- Esquema: `legivel` (bool) + `motivo_ilegivel`; `imovel{}`; `proprietarios_atuais[]`;
  `cadeia[]`; `onus_vigentes[]`; `onus_cancelados[]`. **Todo item de cadeia e ônus tem `ato`
  obrigatório** (string tipo `R.3`/`Av.5`) e `trecho` (até 200 caracteres copiados do documento).
  Item sem `ato` não entra.
- 🔴 **Trava de números, versão documento:** como não há payload de texto para conferir, a trava
  confere cada número longo (≥ 4 dígitos: CPF/CNPJ, processo, valor, matrícula) contra o `trecho`
  do próprio item. Número que não aparece no trecho derruba o campo e soma em `recusados`.
  CPF/CNPJ ainda passa por validação de DV; DV inválido vira "ilegível no documento", nunca
  corrigido.
- Instrução ao modelo: não inferir, não completar, transcrever; ato sem cancelamento expresso fica
  em vigor; em dúvida entre vigente e cancelado, vigente com observação "conferir".
- `legivel = false` ou zero atos extraídos → `status = ilegivel`.
- Erro de rede, sem chave ou fora do esquema → `falhou`.

## 6. Cobrança e fluxo

`LeituraMatriculaService::pedir(User $ator, string $arquivoPath, ?int $resultadoId, string $origem): MatriculaLeitura`

1. Autorização: o resultado pertence à conta do ator (mesma regra de `ResultadoDetalhePresenter`
   para abrir o PDF). Falhou, 403.
2. Reuso por `(account_id, sha256)`: se existe `concluida`, devolve; se existe `processando`,
   devolve a mesma sem cobrar.
3. Débito de R$ 14,90 via `SaldoService` (descrição "Leitura da matrícula {número}"), dentro de
   transação com o insert. Sem saldo, 402 com o link de recarga. `origem = relatorio` não debita.
4. Despacha `LerMatriculaJob` (fila `database`). Botão vira "Lendo a matrícula…"; o card atualiza
   por polling simples (a cada 5 s, até 3 min), sem SSE novo.
5. `ilegivel` ou `falhou` → **estorno integral** automático e mensagem: "Não conseguimos ler este
   documento com segurança. O valor voltou para o seu saldo." Nunca entregar leitura parcial
   cobrada.
6. Preço: `config('cartorio.leitura_matricula.preco')` = 14.90. Sem desconto por plano nesta
   versão. Corporativo assinado paga o mesmo (custo de IA é nosso, não repasse).

Rotas (route:cache depois):

- `POST /app/matricula/leituras` → pede (body: `consulta_resultado_id`).
- `GET /app/matricula/leituras/{leitura}` → card parcial (AJAX) ou página.
- `GET /app/matricula/leituras/{leitura}/pdf` → PDF da leitura.

Pedido junto com a matrícula (§3, checkbox): grava a intenção em
`consulta_lotes.parametros.leitura_matricula = true`; ao arquivar o PDF,
`CertidaoPedidoService::finalizar()` e o fim do `registradores_matricula` chamam
`LeituraMatriculaService::pedir(..., 'pedido')`. Documento que não chega, nada cobrado.

## 7. Custo e medição

- Antes de abrir para cliente: smoke com **3 matrículas reais já arquivadas** (uma curta, uma
  longa com muitos atos, uma de baixa qualidade de scan), comando
  `php artisan matricula:ler-smoke {consulta_resultado_id}` que roda o serviço **sem cobrar** e
  imprime tempo, tokens, custo em R$ e quantos campos a trava derrubou.
- Registrar o resultado em `docs/provedores/` não se aplica (Gemini não é provedor de consulta):
  anotar no Log deste doc. Meta: custo < R$ 0,50 por leitura, tempo < 90 s. Passou disso, rever
  modelo antes de publicar.
- Gasto gravado em `matricula_leituras.custo_reais` para o admin ver margem.

## 8. Gate de lançamento

- Primeiro só admin (`is_admin`), igual R1/R3/R4. Liberar para todos é decisão do Felipe depois do
  smoke e da conferência manual das 3 leituras contra o PDF.

## 9. Testes (Pest, `Http::fake`)

- Unit `LeituraMatriculaTest`: esquema válido → `concluida`; item sem `ato` descartado; número
  fora do `trecho` derrubado e contado; CPF com DV inválido não passa; `legivel=false` →
  `ilegivel`; resposta fora do esquema → `falhou`; PDF > 15 MB não chama o modelo.
- Unit `alertas()`: venda após penhora; alienação fiduciária ativa; duas transmissões em 12 meses;
  nenhum alerta → lista vazia; nenhuma frase "livre de ônus" em lugar nenhum da saída.
- Feature `LeituraMatriculaServiceTest`: cobra 14,90 uma vez; segundo pedido do mesmo sha256 na
  mesma conta → R$ 0 e mesma linha; outra conta com o mesmo arquivo → cobra; `ilegivel` estorna;
  sem saldo → 402; resultado de outra conta → 403; membro da conta usa a leitura do dono;
  `origem=relatorio` não debita; não-admin → 403 enquanto o gate existir.
- Feature: card aparece no detalhe só quando há `comprovante_arquivo`; checkbox do pedido não
  cobra se o documento não chegar.
- Pint nos arquivos tocados.

## 10. Ao terminar

- Validação visual do card e do PDF: claro e escuro, desktop e celular.
- `docs/plataforma/schema.md` (tabela nova), `docs/backlog.md` (1 linha), Log abaixo.
- Em prod: `CREATE TABLE`, `route:cache`, `config:cache` em app/worker/scheduler e
  `docker restart` dos workers conferindo PID (job novo).

## 11. Depois desta spec

- R2 (compra de imóvel) consome `LeituraMatricula::ler()` com `origem = relatorio`.
- Versão 2: comparar duas leituras da mesma matrícula no tempo (o que mudou desde a última).

## Log

- 22/12/2026 | A confirmação do Estúdio reúne o saldo depois da leitura e a ação com o preço no rodapé.

- 22/12/2026 | A gaveta acompanha o pedido pela leitura autenticada e atualiza os campos pelo lote. A cobrança e o estorno seguem no serviço de leitura.

- 20/12/2026 — O convite acompanha o resultado retornado na tela e no polling. Sem alteração do PDF, dos pedidos ou da cobrança.

- 15/12/2026 (2): na releitura da 28.651, a fiduciária da Caixa (R.-6) saiu em vigor ao lado do alerta de retomada, e a devedora do R.-7 sem CPF (o modelo abreviou o "anteriormente qualificada" com "[...]"). `extinguirPelaConsolidacao` tira de em vigor a fiduciária do mesmo credor que virou dono pela consolidação (Lei 9.514/97, art. 26), com o ato e a data da consolidação; a de outro credor fica. Vendedor sem documento herda o que a matrícula deu a ele no ato em que comprou (mesmo nome, um documento só).
- 15/12/2026: matrícula 28.651 (Lages) saiu sem cadeia, sem CNPJ e sem alerta. O cartório escreve "R.-5", com ponto e hífen, e `temAto` aceitava um separador só: três vendas e a fiduciária caíam como item sem ato, sem contar em `recusados`. Corrigido em `temAto` e em `ChavesVigia::normalizarAto`. `completarQualificados` leva à parte "anteriormente qualificada" o documento que a matrícula deu a ela em outro ato (mesmo nome, um documento só). O alerta `consolidacao_fiduciaria` passa a ler também o trecho do dono.
- 2026-10-08 — spec criada; preço R$ 14,90 decidido pelo Felipe.
- 2026-10-08 — v1 no ar, só admin. Entregue: tabela `matricula_leituras` (migration + `CREATE TABLE`
  em prod), `config/cartorio.php`, `App\Services\Cartorio\LeituraMatricula` (Gemini com PDF
  `inlineData`, esquema fechado, trava por trecho, DV), `LeituraMatriculaService` (reuso por sha256,
  débito 14,90, estorno integral, `origem=relatorio` sem débito e síncrono), `LerMatriculaJob`,
  rotas `app.matricula.leituras.{store,show,pdf}`, card no bloco de `registradores_matricula`/
  `registradores_certidao` (`ResultadoDetalhePresenter::comLeituraMatricula` +
  `_leitura-matricula.blade.php` + `public/js/leitura-matricula.js`), PDF
  (`reports/matricula/leitura` + `_leitura-corpo`, reutilizável no R2), `matricula:ler-smoke`, tipos
  de saldo `leitura_matricula(_refund)`. 26 testes em `tests/Feature/Cartorio/`.
- 2026-10-08 — Smoke (Gemini `gemini-3.6-flash`, thinking low, sem cobrar):

  | Resultado | Páginas | Status | Tempo | Tokens in/out | Custo | Trava |
  |---|---|---|---|---|---|---|
  | 1696 (MS, 98.244) | 7 | concluída · 5 transmissões, 2 ônus cancelados | 13,5–82,5 s | 4.461 / 2.489 | R$ 0,052–0,057 | 10 |
  | 1716 (Fartura, 8.990) | 2 | concluída · alienação fiduciária ativa | 40,8 s | 1.801 / 1.745 | R$ 0,033 | 6 |
  | 1750 (Piraju, 8.990) | 2 | concluída · ação civil pública cancelada | 32,1 s | 1.801 / 584 | R$ 0,014 | 4 |
  | 1244 | 43 / 47 MB | ilegível sem chamar o modelo | 0 | — | R$ 0 | — |

  Dentro da meta (< R$ 0,50 e < 90 s), mas o tempo oscila com a carga do Google (o mesmo PDF levou
  13 s e 82 s; uma tentativa pegou `503`). Lições: listas sem `required` no esquema faziam o Flash
  parar no imóvel; trecho de 200 chars cortava o CPF do 2º adquirente (agora cada pessoa traz trecho
  próprio). Não há matrícula de scan ruim no acervo: o 3º caso foi a guarda de tamanho.
- Pendente: checkbox "+ leitura" no pedido (exige `consulta_lotes.parametros`, que não existe — hoje
  a intenção não tem onde morar), botão em `/app/bens` e no canvas, "Consultar os donos" é um botão
  por documento (a consulta/nova só pré-preenche um `documento`), conferência manual das 3 leituras
  pelo Felipe antes de liberar.

- 2026-10-08 — Comunicação pública alinhada à v1: leitura de matrícula incluída em `/solucoes/relatorios` e no catálogo de `llms.txt`, explicitando PDF já arquivado, cobrança própria, revisão profissional e gate admin. Sem alteração do serviço ou execução de IA.
- 2026-10-08 — O R2 consome o serviço com `origem = relatorio` (síncrono, sem débito); leitura que falha no R2 devolve R$ 14,90 do relatório.
- 2026-10-08 — 1ª compra real (leitura #1, lote 774, matrícula 98.244): 17 s, R$ 0,046, 10 campos
  derrubados. Dois defeitos corrigidos: hipoteca cedular (R.01, sem transmitente) entrava na cadeia
  de donos — agora sai; "imóvel em nome de PJ" não reconhecia "COMPANHIA"/"SECURITIZADORA". A
  linha #1 foi corrigida no banco sem nova chamada ao modelo. Em aberto: credor da R.09 saiu como
  VERT, mas o trecho diz BARI (a trava confere números, não nomes).
- 2026-10-08 — **Revisão contra gabarito e troca para OpenAI (`gpt-6-luna`).** As 3 matrículas
  (1696, 1716, 1750) foram transcritas à mão a partir das imagens: 20 itens conferíveis (dono,
  cadeia, ônus, documentos, valores). Resultado por modelo (melhor rodada; custo pelo preço oficial):

  | Modelo | Acertos | Tempo | Custo/leitura |
  |---|---|---|---|
  | `gpt-6-luna` | 20/20 | 45–58 s | R$ 0,02–0,03 |
  | `gpt-6.1-sol` | 19/20 | 54–128 s | ~R$ 0,20–0,46 |
  | `gpt-5.5` | 19/20 | 53–99 s | ~R$ 2 (US$ 5/30 por milhão) |
  | `gpt-5.4-mini` | 15–18/20, instável | 28–103 s | ~R$ 0,10–0,30 |
  | `gemini-3.5-flash` | 16/20 | 5–19 s | ~R$ 0,02–0,10 |

  Correções de código na mesma rodada: trava de NOMES (dono/credor/pessoa precisa estar no trecho
  do ato; credor errado da R.09 virou "não conferido"); números conferidos contra todos os trechos do
  MESMO ato (o modelo abreviava o trecho do dono com "..." no CPF); grafia antiga de ato ("R/Nº01")
  aceita; ônus novo `compromisso_compra_venda` (Piraju R.01; vermelho no R2); alerta
  `consolidacao_fiduciaria`; trecho do imóvel até 600 caracteres (área e endereço). Na 1716 o CPF da
  dona está sob o carimbo "para simples consulta": devolver vazio é o certo.
- 2026-10-08 — ⚠️ Operação: a chave Gemini é **free tier** (20 leituras/dia por modelo; modelos Pro
  com cota 0) e, no free tier, o Google pode usar o conteúdo para treino — inadequado para matrícula
  com CPF de terceiros. A conta OpenAI ficou **sem créditos** durante a medição
  (`credit_balance_exhausted`): até recarregar, toda leitura sai `falhou` e é estornada. O teste de
  estabilidade do `gpt-6-luna` (2ª e 3ª rodadas) não rodou por isso.
- 2026-10-08 — Espera com o cartão padrão `<x-progresso-card>`: etapas reais (fila → "Lendo N páginas
  com IA"), barra indeterminada (a IA não informa percentual) e estimativa medida por página
  (`cartorio.leitura_matricula.tempo_estimado`). Pendente fora deste escopo: o trilho de
  `.motion-barra` é `#eef1f5` fixo e fica claro demais no tema escuro em TODOS os cartões de espera;
  corrigir exige `npm run build`, adiado porque `dark-theme.css` tem alterações não commitadas de
  outra sessão.

- 2026-10-08 — Falha do nosso lado (`falhou`: IA fora, sem crédito, erro interno) mostra frase própria (`LeituraMatriculaService::MENSAGEM_FALHA`, "instabilidade na integração"), botão "Tentar de novo" e WhatsApp do suporte com a referência da leitura; o motivo técnico fica só no banco. `ilegivel` mantém motivo e ganha só o WhatsApp. Mesma distinção no PDF e no semáforo do R2. Visual conferido claro/escuro, desktop/celular.
- 2026-10-09 — **Leitura dupla + evidência do valor: 5/5 rodadas perfeitas no gabarito.** Com crédito
  recarregado (US$ 5,96), o `gpt-6-luna` sozinho fez 20/20 nas curtas e 8–9/10 na longa (98.244):
  OMISSÕES diferentes a cada rodada, nunca invenção. Duas mudanças fecharam: (1) duas leituras
  independentes em paralelo, fundidas por ato (`cartorio.leitura_matricula.leituras = 2`; a fusão só
  preenche campo vazio com o que a outra leitura conferiu no trecho, e ônus que diverge entre
  vigente/cancelado fica vigente com "conferir"); (2) campo `trecho_valor`, porque o valor da R.08
  está duas páginas depois do início do ato e a trava derrubava um número certo. Instrução nova para
  ato que atravessa página e número partido entre linhas. Resultado: 1696 3×10/10, 1716 6/6, 1750
  4/4; 28–45 s; R$ 0,03–0,06 por leitura (as duas). `esforco = high` foi testado e descartado (+60%
  de tempo para ganho dentro do ruído).
- 2026-10-09 — **Consumo da OpenAI no admin.** Cada leitura grava o gasto real no ledger
  `provedor_custos` (escritor único `RegistroCustoProvedor`, origem `leitura_matricula`,
  `relatorio_imovel` ou `smoke`), e a OpenAI virou provedor com caixa em `/app/admin/provedores`
  (`SaldoProvedorService::OPENAI`): saldo derivado = última recarga registrada − gasto do ledger,
  alerta abaixo de R$ 10. Marco inicial: R$ 31,91 (US$ 5,96 a 5,40, menos ~R$ 0,27 de testes
  anteriores ao ledger). O saldo real em dólar fica em platform.openai.com → Billing; ao recarregar,
  registrar a recarga na tela.

- 2026-11-20 — **Prova antes da API (R$ 0,22 OpenAI, autorizada pelo Felipe; zero cartório).** 6/6
  `concluida` com `gpt-6-luna` em leitura dupla sobre PDFs já arquivados da conta admin: 5
  visualizações (1858, 1888, 1919, 1920, 1696) e o **primeiro inteiro teor** (1933, Lages/SC, 5 pág.).
  R$ 0,012–0,056 por leitura (as duas chamadas), 14–75 s, 1–5 campos derrubados pela trava. 1696
  conferiu com o gabarito (R.08 R$ 102.400; R.09 BARI → VERT pela AV.11; consolidação AV.13). A
  1244 (46 MB) passa do teto de 15 MB e sairia `ilegivel` sem chamar o modelo. Uso que motiva a API:
  `registradores_matricula` foi a fonte mais pedida na API em 60 dias (22 lotes, 17 de cliente).
  Proposta: leitura opcional e cobrada à parte na API, R$ 2,90 (pendente de implementação).
- 2026-11-20 — **Na API: no ar.** `POST`/`GET /v1/consultas/{protocolo}/leitura`, R$ 2,90 avulso /
  R$ 1,90 Integrador, origem `api` em `matricula_leituras`, gate da tela não se aplica. `documentoDoResultado`
  passou a ignorar bloco `EM_EMISSAO` (arquivo provisório). Contrato: [`docs/plataforma/api/leitura-matricula.md`](../plataforma/api/leitura-matricula.md).
