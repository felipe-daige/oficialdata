---
status: em-andamento
atualizado: 2026-12-30
owner: Felipe
tags: [produtos, relatorios, dossie, due-diligence, design]
---

# R1 — Relatório de pessoa ou empresa (design aprovado em 2026-10-07)

> Índice e inventário: [`README.md`](README.md). Este arquivo é o **design** do R1, aprovado pelo
> Felipe em conversa em 2026-10-07. **Essencial construído em 2026-10-07, liberado só ao admin** (§14).

## Prioridade dos achados — 14/10/2026

- [x] Apontamentos positivos aparecem como destaque na abertura, antes dos indicadores: fonte, resultado, valor e inscrição/situação disponíveis. CADIN mantém procedência de base agregada privada; o miolo lista todas as inscrições. Fonte inconclusiva/sem resposta fica separada dos achados positivos.

Log: 14/10/2026 — Correção a partir do pedido HIDRATOP #7; tela também mostra o achado antes do mapa, sem precisar expandir. Ver validação e evidências no [README](README.md). Sem novas consultas ou alteração da régua de classificação.

## Liberação comercial — 13/10/2026

- [x] Acesso liberado para clientes autenticados por configuração de produção; preços, saldo, fontes disponíveis e isolamento por conta preservados.

Log: 13/10/2026 — Lançamento autorizado e ativado; validação e evidências no [README](README.md). Referências a “só admin” nas etapas anteriores descrevem o lançamento restrito, superado por esta atualização.

## Revisão de legibilidade — 13/10/2026

- [x] Metodologia e limites gerais passam à tela do resultado (`_metodologia.blade.php`), com conteúdo por produto. PDF conserva as lacunas da consulta e evidências.
- [x] Blocos curtos permanecem juntos quando cabem numa página; tabelas extensas continuam paginadas. Badges alinhados e crédito com destaque verde somente para negativa confirmada. Ônus usam rótulos capitalizados e coluna ampliada.

Log: 13/10/2026 — Correções solicitadas pelo usuário aplicadas transversalmente; testes, revisão visual e evidências no README do produto.

## PDF editorial — 13/10/2026

- [x] Abertura compacta navy/dourado com resultado e indicadores próprios, sem capa separada; numeração desde 1. Detalhes, fontes e fluxo de anexos preservados.
- [x] Moeda e número permanecem juntos. Milhares exatos podem abreviar nos indicadores; valores com reais/centavos e detalhes permanecem completos. Faixas da origem não viram valores exatos.

Log: 13/10/2026 — Design aprovado implementado; revisão raster das amostras completas, regressões finais 139 testes/589 asserções e Pint aprovados. Evidências e gerador no README. PDFs claros, sem alteração web. Esta atualização substitui a descrição anterior de capa separada.

## 1. Objetivo

Responder **"posso fazer negócio com este CPF/CNPJ?"** num PDF único, pedido numa tela própria, com
preço fechado e entregue em minutos, sem o cliente escolher fonte por fonte.

**Sucesso:** o cliente digita o documento, marca as UFs, paga um valor e baixa o PDF com semáforo,
achados, leitura escrita e a origem de cada dado.

## 2. Versões

| Versão | Conteúdo | Preço (Gratuito) | Estado |
|---|---|---|---|
| **Essencial** | fontes que já temos (§4) + base privada Skynet | **R$ 39** com 1 UF inclusa · **R$ 9,90** por UF extra | construída; **"Em breve" para todos, liberada só ao admin** |
| **Completo** | Essencial + score/negativações Sollos PF/PJ, renda PF e Quod (§4.4) | R$ 69 aprovado com 1 UF + R$ 9,90/UF extra | implementado em 08/10; **só admin**; crédito separado do semáforo oficial |

- Planos pagos: o **mesmo desconto percentual** das consultas avulsas (Essencial −20%, Pro −35%,
  Escritório −50%; Comercial segue a regra vigente), nunca abaixo do custo.
- **O relatório não consome cota mensal.** É sempre cobrado à parte.
- A UF extra leva o mesmo desconto do plano.

## 3. Decisões tomadas (Felipe, 2026-10-07)

1. **Relatório não é kit.** Tela própria (`/app/relatorios`), item próprio na sidebar. Os kits
   continuam como estão em Consultas.
2. **UFs:** múltipla escolha. CNPJ já vem com a UF da Receita marcada; CPF vem com a UF do endereço
   achado na base privada. O cliente pode trocar ou somar.
3. **Data de nascimento não é perguntada.** Sai da base privada (pelo CPF ou pelo nome) e é
   conferida pela Receita (`cadastro_pf`). Só se a Receita recusar, a tela pede a data.
4. **Skynet entra no Essencial e no Completo para todas as contas**, rotulada "base privada", sem
   nomear o fornecedor. ⚠️ Isto amplia o uso hoje restrito por `advocacia.fontes_liberacao_por_conta`
   (decisão de 2026-09-12) — o risco de origem foi apresentado e a decisão é do Felipe. O gate por
   conta continua valendo em Consultas; o relatório chama a fonte por caminho próprio.
5. **Processos só onde a certidão deu positiva**, buscando **todas as páginas até 20 por
   tribunal**. Passou de 20: o relatório declara "há mais N páginas" e mostra os mais recentes e os
   de maior valor, com botão para buscar o resto cobrado à parte (`ExpansaoPaginasService`).
6. **Semáforo por regra, não por IA** (§6). A IA só escreve o texto.
7. **Base privada nunca deixa o semáforo vermelho.** É contexto, marcado como indício.
8. **Decisão inicial (07/10): Consultei**, posteriormente substituída na integração de crédito pela **Sollos Consultas**; o Completo planejado em 08/10 usa apenas as quatro fontes já comprovadas (§4.4). Direct Data não volta para este bloco; veículos continuam fora.

## 4. Conteúdo do Essencial

### 4.1 Identificação (etapa 1)

| | CNPJ | CPF |
|---|---|---|
| Fontes | `cadastro` (RFB, grátis) | `investigativa_cpf` (Skynet: nascimento, endereço, UF) → `cadastro_pf` (Receita, confirma a data) |
| Entrega | razão social, situação, CNAE, capital, abertura, endereço, regime, **QSA** | nome oficial, situação do CPF, nascimento, endereço (indício) |
| Vínculos | QSA (sócios e administradores) | `participacao_societaria` (empresas em que é sócio, base RFB própria) |

Se a Skynet não achar o CPF, tenta pelo nome (`busca_cpf_por_nome`) quando o cliente o informou.
Sem data confirmável: pedido vai para `aguardando_dados` e a tela pede a data.

### 4.2 Bloco principal (etapa 2, em paralelo)

| Grupo | CNPJ | CPF |
|---|---|---|
| Certidões federais | `cnd_federal`, `crf_fgts`, `cndt`, `certidao_trf_direta`, `certidao_stj_direta`, `certidao_mpf_direta`, `ceat_trt_direta` | `cnd_federal`, `cndt`, `certidao_trf_direta`, `certidao_stj_direta`, `certidao_mpf_direta` |
| Certidões estaduais/municipais | `cnd_estadual`, `cnd_municipal` (UF/município da sede) | — |
| Certidões do TJ | cível + criminal (PF) + falência (PJ) de **cada UF marcada**, pelo mapa `config/relatorios.php` (§7) | idem |
| Dívidas | `pgfn_devedores` (base própria), `cadin_nacional`, `protestos` (COM data, direto desde 11/11/2026) | mesmas fontes |
| Sanções | `ceis`, `cnep`, `improbidade`, `sit_trabalho_escravo`, `ofac_sancoes`, `onu_sancoes` | `ceis`, `cnep`, `improbidade`, `ofac_sancoes`, `onu_sancoes` |

**Contrato de 21/12/2026.** A etapa principal usa somente `protestos` com a data de cada título
(custo de R$ 1,80) para CPF e CNPJ. Na indisponibilidade, registra a lacuna de cobertura.
Relatórios antigos preservam os resultados sem repetir a consulta.

`cadin_nacional` acompanha a PGFN. `falencias` está pausada e sai da composição; a evidência vem
da certidão do TJ. A trava de depósito vigente é `ExigeDeposito`; não presumir que o débito do
relatório é o mesmo que uma compra confirmada de saldo. Detalhes de implementação em §14.

### Aprofundamento opcional nas empresas vinculadas (2026-10-08)

Na **fase 3 da tela**, após identificar o alvo e antes de confirmar o pagamento, Essencial e
Completo oferecem de 1 a 5 empresas ativas vinculadas diretamente ao CPF/CNPJ. Padrão:
**Somente o alvo**. Preço aprovado: **R$ 9,90 por empresa**, com desconto do plano, regra de
Corporativo assinado e piso no custo estimado. Exige ao menos uma UF selecionada.

As empresas são descobertas após a identificação pela participação societária da base RFB,
selecionadas por maior capital social, sem recursão. Para CPF o casamento de nome e documento
mascarado é indício; vínculos podem ser de sócio, administrador ou diretor. Para CNPJ, pesquisa
empresas em que o próprio CNPJ participa; não consulta pessoas do seu QSA.

O adicional cobre cadastro, certidões, dívidas, sanções e pesquisas processuais nas UFs
escolhidas (até 20 páginas por fonte, conforme disponibilidade); fiscais usam a sede da empresa.
Não inclui crédito de empresas nem busca de patrimônio. A estimativa reserva paginação e o
maior custo de sede possível antes de conhecer as empresas; falhas/limites são declarados no PDF.
Retentativas técnicas continuam sujeitas aos limites do motor, sem nova cobrança ao cliente.

O pedido continua único; lotes internos a R$ 0, resultados/classificação/anexos por empresa
separados do alvo. O semáforo do alvo não herda apontamentos das empresas. Slots sem empresa
localizada são devolvidos uma vez pelo valor unitário efetivamente cobrado. Estorno total
posterior desconta esse valor para evitar devolução duplicada. Relatórios anteriores não são
alterados. Implementação: `AprofundamentoEmpresas`, `GerarRelatorioJob` na montagem e
`MontarRelatorio`; estado dentro da composição existente, sem migration.

### 4.3 Processos (etapa 3, condicional)

Para cada UF marcada cuja certidão cível ou criminal do TJ der **positiva**, e para TRF/TRT positivos,
roda a fonte processual do tribunal (§7) com paginação até **20 páginas**. Tribunal sem fonte
processual: a certidão positiva fica sem lista e o relatório diz isso.

### 4.4 Completo — implementado, só admin (2026-10-08)

**Estado: implementado e validado com fixtures, sem novo smoke pago.** Disponível em
`/app/relatorios`, com gate independente `relatorios.completo.liberado_para=admin`.
Preço runtime conferido: R$ 69 com 1 UF e R$ 9,90 por UF extra. O contrato e o escopo
abaixo orientam a implementação; a disponibilidade local não amplia a homologação das origens.

#### Produto e escopo

**Completo = todo o Essencial + crédito comprovado + cadastro corroborativo no bureau.**
Reaproveitar a cobertura por UF, as regras de processos/paginação, o PDF com documentos oficiais,
o histórico e Meus Arquivos. Não ampliar a escada fiscal do contador, os kits ou a API.

| Alvo | Identificação adicional | Crédito adicional | Custo adicional observado na origem |
|---|---|---|---:|
| CPF | `cadastro_quod` (#118) | `credito_score_pf` (#49) + `renda_presumida` (#83) | R$ 0,59 + R$ 0,89 + R$ 0,12 = **R$ 1,60** |
| CNPJ | `cadastro_quod` (#119) | `credito_score_pj` (#88) | R$ 0,79 + R$ 1,29 = **R$ 2,08** |

**Provas:** contrato [`Sollos §7`](../../provedores/sollos/README.md),
[`crédito avulso`](../../provedores/sollos/credito-avulsas.md) e
[`smokes`](../../provedores/sollos/smokes.md). Em 08/10 as quatro chaves tinham classes registradas
e estavam disponíveis no catálogo runtime. Isso confirma a integração/publicação local; a prova
externa é o ledger de 07/10 e o R4 de 08/10. Nenhuma chamada externa nova nesta sessão.
`CaminhoDiretoResolver` não substitui essas quatro chaves por outro provider.

**Fora desta versão:** CCF/cheques sem fundo (#55/#62 falharam), restrições dos sócios (#57 falhou),
veículos (#139 voltou vazio em alvos com veículos conhecidos), SCR, PEP e faturamento presumido de
CNPJ. Não prometer nem criar classes/normalizers para essas fontes. A PEP/SCR não tem prova para
este produto no material conferido. Renda presumida é só CPF e a base não cobre todos os CPFs.

#### Preço e acesso

- **Preço base aprovado pelo usuário em 2026-10-08: R$ 69 com 1 UF inclusa**,
  mantendo o adicional previsto de R$ 9,90 por UF extra. Não é necessário reconfirmar o preço
  no prompt da implementação. Usar config/env, sem número espalhado por view/controller.
- Mesma regra comercial do Essencial: desconto/margem do plano contratado conforme
  `RelatorioPedidoService::precificar`; Corporativo assinado paga custo estimado; trial não ganha
  custo só por seu plano efetivo. Nunca vender abaixo do custo estimado de TODAS as fontes.
- O custo real de Quod PF é R$ 0,59, mas `CustoFonte::de('cadastro_quod')` retorna o custo de tabela
  conservador de R$ 0,79. Com o contrato atual, estimativa adicional = **R$ 1,80 PF / R$ 2,08 PJ**.
  Não alterar os preços/custos das fontes avulsas para ajustar o relatório.
- Lançamento **só para admin**, com gate próprio `relatorios.completo.liberado_para` (env sugerida
  `RELATORIOS_COMPLETO_LIBERADO_PARA`, default `admin`). Abrir o Essencial não abre o Completo.
- Reaproveitar a trava `ExigeDeposito` da conta responsável para as fontes de crédito e Quod,
  antes de debitar. Saldo manual, bônus e trial isolados não liberam; preservar as exceções
  existentes de assinatura/acordo, sem inventar uma segunda regra de depósito.
- Finalidade declarada obrigatória, herdada pelos lotes sensíveis (`LoteRelatorio`). Não herdar o
  aceite/aluguel do Inquilino: Completo é diligência, não parecer de locação.

#### Custo variável estimado — leitura local em 08/10/2026

Exemplo com sede/UF base SP, uma UF, fontes disponíveis no catálogo atual, confirmação PF uma
vez e sem protesto positivo: Essencial **R$ 1,43 PF / R$ 1,39 PJ**; somando crédito pelos
custos reais dos smokes, Completo **R$ 3,03 PF / R$ 3,47 PJ**. Protesto positivo acrescenta
**R$ 1,80** pela consulta com datas: **R$ 4,83 PF / R$ 5,27 PJ**. Usando a tabela conservadora
Quod PF, acrescentar R$ 0,20 ao custo estimado do CPF. Valores calculados sem executar consultas;
não são faturamento observado de um Completo, que ainda não existe.

O custo muda com UF, gates, tentativas, páginas e fontes condicionais. Exemplo BA no catálogo
atual: PJe 1º/2º a R$ 0,40 por chamada, Projudi/eproc a R$ 0,04 cada; **R$ 0,88** com uma página
por fonte, ou **R$ 17,60** se as quatro fontes pagas chegarem a 20 páginas cada. É cenário máximo
estimado nesse recorte, não custo típico nem prova nova de resposta. SP usa os caminhos próprios
processuais a R$ 0 de tabela. Não confundir custo variável do provedor com custo total: IA,
servidor, mensalidades fixas e impostos não estão nesses números.

**Orçamento implementado:** a composição do Completo inclui adicionais uma vez por alvo.
`preco.chamadas_estimadas` reserva o teto de páginas por fonte/UF (fontes federais deduplicadas),
protesto com datas condicional e busca nominal de identificação quando disponível. Custo desconhecido
recusa o orçamento, em vez de presumir gratuidade. O desconto e o Corporativo usam essa estimativa
conservadora; não é o consumo efetivo. Retentativas técnicas e novas confirmações de nascimento
podem excedê-la; não há reconciliação automática nem nova cobrança nessas retomadas. O consumo real
continua no ledger do motor/provedor. Nenhum Completo real foi comprado nesta validação.

#### Implementação guiada pelos artefatos existentes

1. **Config/model:** adicionar `completo` em `RelatorioPedido::TIPOS`, preço configurável,
   gate e composição adicional por PF/PJ em `config/relatorios.php`. A tabela já tem `tipo`
   `varchar(20)` (migration `2026_01_29_000001_create_consulta_lotes_table.php`, confirmado no
   banco); não precisa de alteração de schema nem de migration nova.
2. **Composição:** estender `ComposicaoEssencial` com parâmetro de tipo opcional, mantendo
   o default `essencial`. Somar Quod à identificação e score/renda ao lote principal da UF base.
   Crédito e Quod rodam uma vez por alvo, não uma vez por UF. Filtrar pelo catálogo e pelo tipo;
   fontes cortadas ficam registradas como não consultadas. Orçamento e job usam a mesma composição.
3. **Pedido/controller:** aceitar `tipo=completo` no orçamento e POST; validar gate próprio antes
   de consultar ficha/cobrar. Precificar o conteúdo completo, preservar desconto/piso e a guarda
   de pedido aberto por conta + documento + tipo. Essencial e Completo não são o mesmo pedido.
   Lotes internos continuam a R$ 0; não cobrar as avulsas novamente.
4. **Disponibilidade:** score PF/PJ é o diferencial mínimo do Completo. Sem a fonte disponível no
   momento do orçamento/pedido, informar indisponibilidade e recusar antes do débito. Se uma fonte
   cair após o pedido, mostrar a falha no PDF, sem convertê-la em “nada consta”. Preservar a política
   existente de estorno total para falha fatal sem entrega; não criar estorno arbitrário por score
   baixo ou renda ausente. Quod/renda sem dados não impedem entregar o conteúdo restante.
5. **Job:** reutilizar `GerarRelatorioJob` e suas quatro etapas, passando o tipo à composição;
   não criar um segundo motor. Aproveitar o fallback Quod já existente em `identificarPf`
   quando Skynet não trouxer identificação, preservando a confirmação na Receita e a retomada
   de nascimento sem cobrança adicional. Não consultar Quod de novo na montagem.
6. **Montagem:** estender `MontarRelatorio` ou extrair um leitor pequeno de crédito que leia
   resultados já arquivados. Crédito com recorte explícito de campos; nenhuma chamada a origem.
   Listar as fontes da identificação e da composição efetivamente usadas para não perder Quod,
   fontes indisponíveis ou metadados entre etapas. Essencial e R4 mantêm o comportamento atual.
7. **Leitura escrita:** fornecer à `LeituraRelatorio` só os fatos necessários do crédito
   (score/faixa, veredito disponível, quantidade/total, renda estimada ou ausência). Não enviar
   blocos crus, contatos, cadastro de terceiros ou lista de credores à IA. Manter fallback por
   regra e trava de números; não chamar IA adicional apenas para prévia/orçamento.
8. **Tela:** trocar a faixa “Completo — Em breve” por card selecionável só para admin,
   com conteúdo real desta versão. Acrescentar opção/evento de seleção; preservar o fluxo de
   cinco fases, rascunhos e histórico. Com quatro produtos, organizar em 2 × 2 em desktop/tablet
   e uma coluna em celular; manter o acabamento e tokens de tema do redesign de 08/10.

#### PDF, semáforo e limites

- Mesma identidade do Essencial: meia-capa navy, Inter, seções numeradas, QR, paginação e anexos
  oficiais. Identificar **Relatório Completo** na capa/cabeçalho e no histórico.
- Seção própria **Crédito e renda estimada**, com: score/faixa da origem; status das negativações;
  quantidade e total quando informados; lista de informante, débito/inclusão, praça/UF e valor;
  renda presumida/familiar e classe para CPF; cadastro corroborativo mínimo (nome,
  nascimento/abertura, situação). Mostrar data da consulta e origem em cada subseção.
- **Minimização:** não imprimir telefones, e-mails, parentes, endereço de terceiros, profissão
  ou cadastro completo que venha anexado ao crédito. Dados investigativos do Essencial mantêm
  o recorte já aprovado. Bureau é **base privada**, nunca certidão ou documento oficial.
- Score baixo não significa negativação. Não interpretar `Positiva` da renda como restrição;
  significa que a base trouxe estimativa. Score zero informado é diferente de score ausente.
  Renda vazia/classe X significa **“não informada”**, nunca R$ 0 de renda ou falta de capacidade.
  Score sem bloco de negativações continua **indeterminado**, não “sem negativações”.
- **Preservar o semáforo vigente do R1 nesta versão.** Crédito aparece separado e seu apontamento
  deve ser explícito no sumário, sem transformar score/renda em gatilho automático de vermelho.
  Não mudar `Semaforo` compartilhado para governar R4 ou o Essencial. Uma regra consolidada de
  risco que passe a usar bureau depende de decisão posterior explícita.
- Não dizer que todas as fontes do Completo são oficiais nem que ausência de sanção implica
  ausência de risco de crédito. Explicar a diferença entre diligência oficial e informação do bureau.
- Sem PDF de origem do bureau: não anexar comprovante sintético OficialData nem inventar certidão.
  Anexos seguem a regra de 08/10: apenas documentos efetivamente emitidos pela origem.

#### Testes e aceitação

- [x] Composição PF/PJ: todo Essencial preservado, fonte correta por tipo, Quod uma vez e
      crédito só na UF base; nenhuma fonte reprovada aparece no pedido.
- [x] Orçamento/preço: tabela escolhida, UF extra, descontos, Corporativo assinado, trial e piso
      com custo adicional de Quod/score/renda. Sem score disponível, recusa antes de cobrar.
- [x] Gate admin em tela/orçamento/POST e gate independente quando Essencial estiver aberto;
      finalidade e primeiro depósito conferidos na conta responsável.
- [x] Pedido repetido cobra uma vez, Essencial e Completo distintos, lotes internos a R$ 0,
      retomada/identificação/fallback Quod e estorno fatal sem regressão.
- [x] Job ponta a ponta com providers/fila simulados: identificação → principal → processos →
      montagem; resultado, histórico e arquivo identificados como Completo.
- [x] PDF PF/PJ com crédito presente, negativado, incompleto, ausente e renda vazia;
      renda/score não alteram o semáforo vigente; nenhum contato privado no PDF ou na IA.
- [x] PDF renderizado e extraído: capa, seções em ordem, valores, datas, documentos formatados,
      QR/paginação e apenas anexos da origem. Inspecionar visualmente o PDF também.
- [x] Navegador em **1440/768/390/320 px**, claro/escuro, alternância de tema, contraste,
      teclado, hover/foco/desabilitado, detalhes, seleção, preço, volta e histórico; sem overflow.
- [x] Pest da suíte de Relatórios e Pint dos arquivos tocados. Config nova: aplicado cache
      em app/worker/scheduler e recarregados workers graciosamente; catálogo/config runtime conferidos.
- [x] Atualizar esta seção, índice da feature e uma linha no backlog, sem marcar entrega antes
      dos artefatos/checks. Nenhuma homologação nova é presumida de `pronta()`.

**Smoke pago:** não fazer por padrão. As fontes já têm ledger e fixtures. Implementar/testar com
fixtures sanitizadas; smoke novo só se solicitado no prompt, com teto de custo e registro no
ledger Sollos. Não retestar veículos/CCF/restrições dos sócios por tentativa e erro.

## 5. Arquitetura

### 5.1 Peças novas

| Peça | Responsabilidade |
|---|---|
| `relatorio_pedidos` (tabela) | `id, user_id, account_id, tipo ('essencial'), documento, tipo_pessoa, nome_informado, ufs (jsonb), finalidade, status, etapa, dados_identificacao (jsonb), lotes (jsonb: ids por etapa), semaforo, achados (jsonb), leitura_ia (text), preco_cobrado, saldo_transacao_id, arquivo_path, hash_doc, paginas, erro, timestamps` |
| `App\Models\RelatorioPedido` | model + casts + escopo por conta |
| `App\Services\Relatorios\RelatorioPedidoService` | precificar (base + UFs extras − desconto do plano), cobrar, estornar, criar pedido |
| `App\Services\Relatorios\ComposicaoEssencial` | dado o alvo e as UFs, devolve a lista de fontes de cada etapa (lê `config/relatorios.php`) |
| `App\Jobs\Relatorios\GerarRelatorioJob` | máquina de etapas; despacha lotes e se re-agenda até cada etapa fechar |
| `App\Services\Relatorios\Semaforo` | regra do §6, pura e testável |
| `App\Services\Relatorios\MontarRelatorio` | achados + `LeituraAssistida` + `PdfReport::render('reports.relatorio.essencial')` + arquivo em Meus Arquivos |
| `App\Http\Controllers\Dashboard\RelatoriosController` | tela, pedido, status (polling), download, envio da data quando pedida |
| `config/relatorios.php` | preços, teto de páginas, mapa UF → fontes, gate `relatorios.liberado_para` |
| `resources/views/autenticado/relatorios/index.blade.php` (JS inline) + `public/css/relatorios.css` | tela, formulário, progresso, histórico |
| `resources/views/reports/relatorio/*` | PDF |

### 5.2 Fluxo

```
POST /app/relatorios            → valida, precifica, cobra (SaldoService), cria pedido, despacha job
GerarRelatorioJob(etapa=identificacao)
  → lote origem='relatorio' com as fontes da etapa (ExecutarLoteAvulsoService, preço 0 no lote)
  → espera o lote fechar (job se re-agenda a cada 15 s; teto 30 min)
  → CPF sem data confirmada → status 'aguardando_dados' (tela pede a data → POST retoma)
  → documento inexistente/inválido → 'falhou' + estorno total
etapa=principal   → lote paralelo; ao fechar, calcula positivas
etapa=processos   → lote só com as fontes processuais das positivas, paginação até 20
etapa=montagem    → Semaforo + achados + LeituraAssistida + PDF + hash → 'pronto'
GET /app/relatorios/{id}         → status/etapa para a tela
GET /app/relatorios/{id}/baixar  → PDF (escopo por conta)
```

**Reuso, não reescrita:** o lote existente já dá breaker, estorno por fonte, retry, comprovantes
arquivados e progresso SSE. O relatório só lê `consulta_resultados` dos lotes que abriu.

**Cobrança única:** o lote do relatório nasce com `creditos_cobrados = 0` e marca `origem =
'relatorio'`. O estorno por fonte do `FecharLoteService` não credita o usuário nesse caso (não houve
débito no lote); a política do relatório é §5.3.

### 5.3 Falhas e estorno

| Situação | Resultado |
|---|---|
| Documento inexistente, CPF/CNPJ inválido, identificação fatal | `falhou`, **estorno total** |
| Fonte prometida não respondeu | Fonte identificada no PDF; se faltar bloco inteiro prometido, entrega parcial com compensação proporcional do serviço em saldo após conciliação, preservando custos externos comprovados. Negativa é resposta útil. Fontes indisponíveis antes da compra não criam promessa. |
| Receita recusa a data da base privada | `aguardando_dados`; a tela pede a data; sem cobrança extra |
| Consulta ou documento ainda em andamento | aguarda entrega ou falha terminal, sem avançar pelo tempo decorrido |
| Skynet no limite por hora | a etapa de identificação espera na fila (não falha) |

### 5.4 Skynet no relatório

- Limite por hora configurável (`relatorios.skynet_por_hora`), contado por todo o sistema.
- `FonteNaoIdempotente`: sem retry automático (invariante do provedor).
- Rótulo no PDF: "Base privada · indício", nunca o nome do fornecedor.

## 6. Semáforo

| Cor | Gatilho (qualquer um) |
|---|---|
| 🔴 Alto risco | sanção (CEIS, CNEP, OFAC, ONU, trabalho escravo, improbidade); falência ou recuperação judicial; CPF/CNPJ inapto, suspenso, baixado, nulo ou com óbito; certidão criminal positiva |
| 🟡 Atenção | processo como réu; protesto; dívida ativa da União; CND positiva ou indeterminada; certidão cível ou trabalhista positiva; fonte que não respondeu |
| 🟢 Sem apontamentos | tudo negativo e todas as fontes responderam |

Base privada nunca entra como gatilho. O PDF lista **quais gatilhos** acenderam a cor.

## 7. `config/relatorios.php`

```php
return [
    'liberado_para' => env('RELATORIOS_LIBERADO_PARA', 'admin'), // 'admin' | 'todos'
    'precos' => ['essencial' => 39.00, 'uf_extra' => 9.90],
    'paginas_max_por_tribunal' => 20,
    'skynet_por_hora' => 20,
    'tj' => [ // UF → certidões e processos do TJ; UF ausente = "não coberta" no relatório
        'SP' => ['certidoes' => [...], 'processos' => ['tjsp_esaj_primeiro_grau', ...]],
        // MS, AL, RS, DF, RJ, BA, MG ... (preencher no plano a partir das fontes liberadas)
    ],
];
```

UFs sem certidão ou processo online aparecem marcadas na tela antes do pagamento ("sem cobertura
online") e no PDF.

## 8. Tela `/app/relatorios`

- Abertura navy com prévia ilustrativa do PDF, cards **Essencial** e **Completo**. Para não-admin os dois mostram "Em breve" e nenhum formulário.
- Campo único **CPF, CNPJ, nome ou razão social**: sugestões imediatamente abaixo a partir de
  2 letras ou 4 dígitos. `GET /app/relatorios/alvos?busca=…` lê clientes ativos e participantes
  somente da conta responsável, usando `BuscaAlvos` de Consultas (acentos, termos fora de ordem,
  trechos de documento e nomes aproximados quando não há correspondência exata). Máximo 8
  sugestões, sem duplicar CPF/CNPJ, sem chamadas externas ou débito.
- A lista mostra nome, documento, localidade e origem; permite toque, ↑/↓, Enter e Esc. O alvo
  escolhido preenche o documento e o nome e abre a cotação; homônimos exigem seleção explícita.
  A máscara usa `CamposConsulta`. O campo **Buscar ou adicionar ao acervo** reúne a lista existente
  e a ação de inclusão no mesmo dropdown, sem botão de identificação separado.
- CPF/CNPJ completo sem correspondente exato oferece **Adicionar ao acervo**. CNPJ reutiliza
  `POST /app/consultas/alvos/carteira` (ficha pública, quota e cadastro idempotente de Consultas).
  CPF pede nome/finalidade no próprio dropdown e usa `POST /app/consulta/nova/alvo/resolver`
  primeiro para conferir existência, depois com `novo_cliente` para guardar explicitamente.
  Cadastro é gratuito e abre orçamento após concluir; não compra relatório nem executa fonte paga.
- Busca **fora do acervo** em ação explícita dentro do mesmo dropdown, sem chamadas externas ao digitar: POST
  `/app/relatorios/descobrir-alvo` (5/min), mesmo gate de produto. `DescobrirAlvoRelatorio`
  reutiliza `BuscaCpfPorNomeFonte` e `ProviderResolver` observado para CPF por nome completo;
  exige finalidade, fonte pronta/saudável e mensalidade ativa. Preço por conta vem de
  `CatalogoFontesAvulsas::precoDe`, confirmado antes do débito, separado do relatório. Negativa
  concluída é cobrada; falha estorna. Reenvios compartilham resposta/erro por 24h, com chave
  vinculada a conta, ator e payload; lock por nome impede buscas simultâneas e não há retry automático.
- CNPJ por razão social exata reutiliza `ParticipacaoSocietaria::buscarEmpresasPorRazaoSocial`,
  gratuitamente. A cobertura RFB inclui apenas empresas sócias de outras empresas, máximo 25
  linhas antes de deduplicar; ausência não prova inexistência e a tela explica essa limitação.
- Todos os candidatos exigem seleção explícita; CPF mostra nascimento/sexo e avisa quando a
  origem informou mais correspondências que as devolvidas. A escolha preenche documento/nome,
  reaproveita a finalidade declarada e alimenta a inclusão no acervo descrita acima. A busca nominal
  não grava candidatos automaticamente nem cria pedido; o candidato é guardado pela ação de inclusão. CPF/CNPJ direto continua disponível.
- Busca/cotação atrasadas não sobrescrevem uma nova digitação; pagamento depende de cotação
  válida para o documento atual e é bloqueado enquanto o preço das UFs está sendo recalculado.
- Fluxo em cinco fases por pedido: Relatório → Alvo → Cobertura → Processamento → PDF pronto.
  A confirmação continua exigindo finalidade, cobertura e conferência do valor antes de cobrar.
- Após o pedido: acompanhamento das etapas reais (Identificação → Certidões → Processos → Montagem).
  “Gerar outro relatório” abre o formulário enquanto os anteriores continuam na fila. O histórico
  recebe o novo pedido imediatamente e atualiza os pedidos abertos a cada 4 s, incluindo os que
  aguardam dados. Cada pedido pode ser retomado; pronto, oferece download. Conclusões em segundo
  plano preservam o rascunho e só atualizam o painel quando pertencem ao pedido selecionado.
- Histórico de pedidos da conta com status, semáforo e download; no mobile vira fichas,
  com nome inteiro e botão de ação em largura cheia. Campos em 16 px e ações com pelo menos 48 px.
- Grade de UFs adaptativa; preço e confirmação empilhados no celular, sem rolagem horizontal.
- Sidebar: item **Relatórios** no topo comum, com selo "Em breve" para quem não é admin.
- Rota pública/landing: fora deste escopo.

## 9. PDF

**Formato de parecer de diligência com meia-capa (decisão do Felipe, 2026-10-07)**, escolhido
entre três direções (painel de risco à D&B/Creditsafe, parecer à Kroll/Kronoos, matriz à
Serasa). Não usa o `reports.layout` compartilhado: view própria
`reports/relatorio/essencial.blade.php`, renderizada por `App\Support\Reports\ParecerPdf`
(dompdf, mesma pilha do resto).

- **Capa (página 1, sem margem):** faixa navy `#061122` com a grade de planta da marca e o símbolo
  OD nos 60% de cima; eyebrow, nome (corpo cai de 30 para 24/19 pt com nome longo) e documento.
  Selo da classificação na divisa: âmbar `#f8d85a` para Atenção, verde/vermelho do `Semaforo` nos
  outros. Embaixo, em papel branco: emissão, abrangência, fontes, finalidade, protocolo e **QR de
  conferência** (`Conferencia::url('rel', hash)`).
- **Miolo:** cabeçalho fino (ícone, "Relatório de diligência", protocolo) e rodapé de uma linha
  (alvo + documento; "N / total" desenhado pelo `page_script`) só a partir da página 2. Seções
  numeradas (01 Sumário · 02 Identificação · 03 Certidões · 04 Processos · 05 Dívidas · 06 Sanções
  · 07 Base privada só em CPF · último Metodologia e limites). O sumário traz régua, 4 números,
  leitura e os gatilhos uma vez só, cada um com remissão à seção ("ver 03").
- **Paginação:** linha de tabela não quebra entre páginas, `thead` repete, título de seção não fica
  órfão, número CNJ e valor em `nowrap`. Fecho navy com QR e endereço de conferência no fim.
- **Fonte:** Inter estática (Regular, SemiBold, Bold, ExtraBold) em `public/binary_files/fonts/`
  (bind-mount de app/worker/scheduler), registrada no cache `storage/fonts`. Peso intermediário é
  família própria (`InterSemi`, `InterXB`). Mono continua DejaVu Sans Mono.
- **Marca d'água:** regra global (`TIERS_COM_MARCA_DAGUA`, trial isento) lida do DONO do pedido,
  porque o PDF nasce no worker sem sessão. Antes desta versão o R1 saía sem marca para todos.
- Armadilhas do dompdf medidas (shorthand `background` com data URI, `setOptions` que substitui o
  config, `position:fixed` só repete como filho do `body`): docblock do `ParecerPdf`.
- **Anexos · documentos oficiais (2026-10-07, pedido do Felipe):** última seção, com índice das
  certidões e comprovantes arquivados (emissão, código, páginas). Os PDFs ORIGINAIS são juntados
  ao fim por `App\Support\Reports\AnexosPdf` (`pdfunite`), sem rasterizar; o índice sai de duas
  passadas do dompdf e o "N / total" conta os anexos. Depende do `poppler-utils`: desde 2026-10-07 a
  imagem de produção traz o poppler (hoje `app-20261023-php8336-amd64`, receita em
  `docker/app/Dockerfile.php8336`, `vendor/` idêntico ao de 2026-09-06). Sem a ferramenta o índice diz "em Meus Arquivos" e nada quebra. O mesmo
  poppler destravou os comprovantes do resultado da consulta (`ComprovantesPdf`), que saíam
  "não foi possível incorporar". Ordem e recorte em `relatorios.anexos` (decisão do Felipe, 2026-10-07):
  certidões primeiro; desde 2026-10-08, comprovantes sintetizados pelo OficialData (inclusive
  pesquisas processuais e nada consta) são excluídos do índice, dos links e dos anexos.
  A integração própria não exclui uma certidão emitida pelo órgão. Lista pública inteira
  (SIT, 40 págs de outros empregadores) entra só com a 1ª página, íntegra em Meus Arquivos.
  Medido: BB 398 páginas (STJ sozinha 159), Brasil Salomão 109, F D D 37.
- **Paginação honesta:** o aviso de processos diz quantas páginas CHEGARAM, não quantas foram
  pedidas. O `ExpandirPaginasJob` ganhou orçamento de tempo (`advocacia.paginacao.segundos_por_execucao`,
  360 s): no pedido #3 o e-SAJ segurou ~90 s/página, a execução de 8 páginas passou dos 600 s do
  worker e a cadeia morreu na página 2 (50 de 632 processos, com o PDF dizendo "buscou 20").
- A capa virou peça compartilhada (`reports/partials/_capa-parecer`) e o resto dos PDFs adotou
  a mesma identidade: ver `docs/produtos/relatorios-pdf/pdf-executivo-redesign.md`.

Medido no smoke real do Banco do Brasil/SP: 24 → 16 páginas, ~1,5 s de render.

## 10. Testes

- Unit `Semaforo`: cada gatilho, base privada ignorada, fonte sem resposta → amarelo.
- Unit `ComposicaoEssencial`: CPF × CNPJ, UFs, UF sem cobertura.
- Feature: precificação (base + UF extra − desconto, piso no custo), cobrança única, estorno total na
  identificação fatal, compensação por bloco ausente conforme política vigente, `aguardando_dados` e retomada, etapa de processos só para
  positivas, teto de 20 páginas declarado, gate admin (não-admin recebe 403 no POST e vê "Em breve").
- PDF: bytes > 1 KB, seções presentes, documento formatado.
- Smoke real ao final: **Banco do Brasil, CNPJ 00.000.000/0001-91, UF SP** — prova o teto de 20
  páginas e o aviso.
- Validação visual da tela em claro/escuro, desktop e celular.

## 11. Banco e deploy

- Tabela `relatorio_pedidos` entra **editando uma migration existente** (regra do projeto); em
  produção, `CREATE TABLE` manual conferido. Registrar em `docs/plataforma/schema.md`.
- Rota nova → `route:cache`; config nova → `config:cache` em app/worker/scheduler + `queue:restart`
  e conferência de PID; job novo → reciclar workers.

## 12. Fora de escopo

- **Dossiê investigativo do canvas** (`DossiePedidoService`, `/app/investigacao/{id}/dossie`): não
  tocar. Tem alterações locais de outra frente que ficam como estão.
- Landing pública e API `/v1` ficam fora do R1. Completo foi implementado em 2026-10-08 (§4.4); R2 e R3 têm contratos próprios.

## 13. Em aberto (não bloqueia o plano)

- A consulta de protestos com datas integra o lote principal (§4.2/§14).
- Bens leves (SPU, SIGEF, INPI, BCB) no R1 ou só no R3.
- Monitoramento mensal como adicional.

## 14. Estado da implementação (atualizado em 2026-10-08)

- [x] Essencial completo, **só admin** (`RELATORIOS_LIBERADO_PARA=admin`): tela `/app/relatorios`, item na
      sidebar (selo "Em breve" para os demais), Ctrl+K, job por etapas, semáforo, PDF, cobrança única e estorno.
- [x] Redesign da tela e compatibilidade mobile em 320/390/768/1440 px, nos dois temas.
- [x] Cinco fases por pedido, novo relatório durante o processamento e histórico atualizado sem interromper rascunhos.
- [x] Busca e sugestões de alvos do acervo por nome/razão social/CPF/CNPJ, com seleção e cotação.
- [x] Descoberta externa por nome/razão social, preço explícito e seleção de candidato.
- [x] Campo unificado Buscar ou adicionar: cadastro e existentes no mesmo dropdown, como Consultas.
- [x] Liberar para todos (`RELATORIOS_LIBERADO_PARA=todos` + `config:cache` + reciclar workers).
- [x] Spec do Completo atualizada em 2026-10-08 com fontes Sollos verificadas, escopo e testes (§4.4).
- [x] Completo (§4.4) implementado em 2026-10-08, só admin: R$ 69 + R$ 9,90/UF extra; card selecionável, crédito apartado do semáforo e PDF PF/PJ.

**Peças (código):** `config/relatorios.php` · `App\Models\RelatorioPedido` · `App\Services\Relatorios\{RelatorioPedidoService,
ComposicaoEssencial, CreditoRelatorio, AlvoRelatorio, LoteRelatorio, LeitorResultados, Semaforo, MontarRelatorio, LeituraRelatorio}` ·
`App\Jobs\Relatorios\GerarRelatorioJob` · `RelatoriosController` · `resources/views/autenticado/relatorios/index.blade.php` ·
`resources/views/reports/relatorio/essencial.blade.php` · `public/css/relatorios.css` · testes em `tests/Feature/Relatorios/`.

**Decisões tomadas na construção (divergem ou detalham o §4–§7):**

- **Chaves vendidas**, não as `_direta`: `certidao_trf`, `certidao_stj`, `certidao_mpf`, `ceat_trt`. O
  `CaminhoDiretoResolver` troca pelo robô e a leitura acha o bloco pelas duas chaves.
- **Protestos** seguem a [composição da Sollos](../../provedores/sollos/README.md) e aparecem uma vez no PDF.
- **CADIN Nacional (2026-10-07):** `cadin_nacional` (Sollos #52/#59, +R$ 0,19) ao lado de `pgfn_devedores` em dívidas; PDF mostra total por origem e avisa quando a PGFN diz Negativa e o CADIN traz SIDA.
  **`falencias`** sai (pausada): falência vem da certidão de falência do TJ de cada UF.
- **Fonte indisponível no momento do pedido** (pausada, despublicada) vira "não consultada" e **não** acende o
  amarelo; só acende a fonte que foi tentada e não respondeu. Sem isso nenhum relatório sairia verde.
- **Processos** rodam quando a certidão do TJ **não saiu negativa** (positiva, indeterminada, "Em andamento"
  ou sem resposta) e nas UFs que só têm fonte processual. Motivo medido no smoke: as certidões do TJSP pelo
  SAJ direto são de duas etapas e voltam "Em andamento" — com "só positiva" o relatório de SP nunca teria
  processos.
- **Um lote por UF** (o motor grava um resultado por alvo por lote). O lote base usa a UF da **sede** (CNPJ)
  com federais, estaduais e municipais; o TJ da sede só entra se ela foi marcada.
- **UF do CPF:** sem UF marcada, usa a UF do endereço da base privada (nada de Skynet antes do pagamento).
- **Preço Comercial** (`margem_avulsa` `pct`): custo estimado + %, limitado ao preço de tabela. Corporativo
  assinado: custo estimado.
- **Leitura escrita:** Gemini com trava de números (só cita número longo que está nos fatos); sem chave ou
  com falha, sai texto por regra. Classe própria (`LeituraRelatorio`) — `LeituraAssistida` do dossiê não foi tocada.
- **Base privada no PDF:** só nome, nascimento, situação informada e até 3 endereços; telefone, e-mail e
  parentes ficam fora (minimização).
- PDF em Meus Arquivos (`arquivos/{user}/relatorio-…pdf`), conferência pública `rel`.

**Mapa UF → TJ (preenchido a partir das fontes liberadas):** certidões de uma etapa em SP, AL, RS, DF, RJ, MG,
BA e MS (só falência, PJ); GO com negativas cíveis/criminais PF em 1º/2º grau e cível PJ em 2º grau, além dos processos públicos Projudi; TO com negativas automáticas de 1º/2º grau e processos eproc; só processos em CE, AC, AM, SC, SE e PR; sem cobertura nas demais. TRF4
(PR/SC/RS) e TRF6 (MG) têm processos federais. Detalhe em `config/relatorios.php`.

**Smoke real (2026-10-07, pedido #1):** Banco do Brasil 00.000.000/0001-91, UF SP, conta admin (Comercial,
R$ 0,97). Sede DF → lote base DF + lote TJSP. Certidões do TJSP "Em andamento" → processos do e-SAJ 1º e 2º
grau: 1º grau com 40 páginas na origem, **20 buscadas e "Há mais 20 páginas (cerca de 500 processos)"
declarado no PDF**; 448 + 248 processos listados (30 mostrados por tribunal). Semáforo amarelo (STJ, CEAT,
CND Estadual DF, PGFN, processos; CND Federal sem resposta). PDF de 24 páginas, ~35 min no total — a etapa de processos levou ~28 min, perto do teto de 30
(`etapa_timeout_min`), porque a expansão de páginas roda na fila `expansao`, a última, abrindo a ficha de
cada processo. Esse teto era a regra em 07/10; desde 14/10/2026 o relatório espera todas as entregas ativas, sem limite para avançar com resposta pendente.

**Validação visual:** claro/escuro em desktop (1440) e celular (390), formulário identificado, grade de UFs,
preço e histórico.

**Relatório nas telas de histórico (2026-10-07):** um pedido abre 3 a 6 lotes e cada um arquiva os próprios
comprovantes (28 a 42 arquivos por pedido nos 3 primeiros). Agora o relatório é **uma linha** no histórico de
consultas (a do 1º lote; etapas num retrátil com link para cada lote) e **um item** em `/app/arquivos` (o PDF,
com os comprovantes num retrátil). Todos os arquivos continuam no disco e na cota; o PDF do relatório não é
excluível pela central (é o download de `/app/relatorios`). Lote de relatório sem pedido vira consulta comum.
Código: `RelatorioNoHistorico`, `AgrupadorRelatorios`; testes `RelatorioAgrupado{Historico,Arquivos}Test`.

## Log

- 2026-10-08 — Aprofundamento opcional do Essencial/Completo na fase 3: até 5 empresas ativas diretamente vinculadas, R$ 9,90 por empresa aprovado, desconto/piso conservador e devolução de slots não encontrados. Mesmo pedido, resultados/classificação/anexos separados, fontes indisponíveis declaradas; sem migration ou chamada externa nova. Suíte de 204 testes/826 asserções aprovada em banco e filesystem isolados; após ajuste final, 20 testes/99 asserções de aprofundamento/montagem aprovados. Pint e Chromium 1440/390/320 claro/escuro com APIs simuladas, foco, tema, recálculo e confirmação aprovados; PDF fictício revisado. Configuração aplicada em app/3 workers/scheduler e filas recarregadas. Evidências em `assets-privados/aprofundamento-empresas-20261008/`.

- 2026-10-08 — Completo implementado (§4.4), só admin, R$ 69/1 UF + R$ 9,90 extra; crédito/Quod PF/PJ e renda PF com minimização, semáforo preservado, piso conservador com paginação e proteção de débito concorrente. 173 testes/767 asserções, Pint, PDFs PF/PJ renderizados/extraídos/revisados e Chromium 1440/900/768/390/320 claro/escuro aprovados; fluxo com APIs simuladas, sem chamadas pagas nem migrations. Cache aplicado app/3 workers/scheduler, gates admin e preços/fontes conferidos no runtime; PIDs dos 3 workers renovados. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/relatorio-completo-20261008/`.

- 2026-10-08 — §4.4 reescrita como spec do Completo para a próxima sessão: score PF/PJ, renda PF e Quod comprovados na Sollos; CCF/SCR/PEP/veículos/sócios fora, preço proposto não aprovado, gates/cobrança/PDF/testes definidos. Catálogo e coluna do pedido verificados por leitura local, sem chamadas pagas. Implementação não realizada a pedido do usuário.

- 2026-10-08 — Anexos limitados aos documentos da origem em todos os relatórios, consultas e dossiês; PDFs sintéticos e trilha de requisições removidos da apresentação.

- 2026-10-07 — design aprovado em conversa e escrito.
- 2026-10-07 — PDF refeito como parecer de diligência com meia-capa na identidade da marca (§9): Inter embutida, QR na capa e no fecho, seções numeradas, linhas que não quebram; BB/SP de 24 para 16 páginas. 70 testes de Relatórios verdes.
- 2026-10-07 — Essencial construído (só admin), smoke BB/SP com teto de 20 páginas e validação visual; §14.

- 2026-10-07 — Redesign da vitrine e formulário, CTA com foco no documento, movimento reduzido e histórico em fichas; revisão visual dos dois temas em quatro larguras, alternância de tema e 8 testes HTTP aprovados, sem consultas pagas.

- 2026-10-07 — Autocomplete do acervo no campo principal, preenchimento do alvo e cotação segura; 12 testes HTTP/59 asserções, Pint e cenários no Chromium (nome, homônimos, documento, máscara, teclado/toque, vazio, erro e respostas atrasadas) em 1440/390/320 px, nos dois temas, sem chamadas pagas.

- 2026-10-07 — Entrada por nome fora do acervo concluída: fonte CPF existente com cobrança do catálogo/finalidade e RFB gratuita parcial; homônimos, estorno e reenvios verificados em 18 testes/97 asserções e Chromium 1440/390/320 px nos dois temas, com fontes simuladas sem chamada paga real.

- 2026-10-07 — Ajuste solicitado: o mesmo campo pesquisa o acervo e adiciona novos documentos, com inclusão pela carteira/resolver de Consultas e descoberta nominal dentro do dropdown. Teclado/toque, nomes, trechos de documentos e inclusão PF/PJ validados no Chromium em desktop/320/390 px claro/escuro; 18 testes de Relatórios e 32 das rotas compartilhadas de cadastro aprovados.
- 2026-10-07 — protesto pela Sollos: resumo sempre, datas só se positivo.
- 2026-10-07 — Relatório agrupado: uma linha no histórico de consultas e um item em Meus Arquivos (comprovantes em retrátil); §14.

- 2026-10-08 — Acompanhamento por pedido nas fases 4/5, novos pedidos durante a execução, atualização do histórico e retomada de pendências; Chromium desktop/mobile nos dois temas com APIs simuladas e regressão HTTP de dois alvos sem chamadas pagas.

- 2026-10-08 — Mapa GO conferido pela composição operacional PF/PJ e seleção explicita Projudi público; detalhes e limites na [ficha TJGO](../../provedores/tjgo/README.md), sem ampliar fontes de certidões.

- 2026-10-08 — GO passa a certidões e processos no mapa do R1, por tipo de pessoa e disponibilidade; criminal PJ 2º fica na consulta avulsa pela política do R1. Seleção declara PJ 1º/falência/positivas e legado/SEEU pendentes. Legenda evita promessa de cobertura integral. Contrato: [TJGO](../../provedores/tjgo/certidoes.md).

- 2026-10-08 — Usuário aprovou R$ 69 como preço base do Completo após comparação de concorrentes; decisão registrada em §4.4. Implementação permanece pendente para o próximo prompt.

- 2026-10-11 — Contrato atualizado para compensação por bloco prometido ausente, reserva única por PDF, reconciliação local e retenção aprovada; regras compartilhadas e evidências em [Relatórios](README.md#salvaguardas-em-implementação--11102026). Sem nova chamada paga. Decisão sobre reserva provisória de R$ 1 ainda pendente.

## Conhecer Empresa e Conhecer Pessoa (modelo novo, quem abre o Estúdio)

É um modelo dentro do R1: o pedido continua `tipo = essencial`, marcado por
`composicao.opcoes = {modelo: conhecer, relacao, credito}`. Sem migration.

- **Portão:** `relatorios.conhecer.liberado_para` (`RELATORIOS_CONHECER_LIBERADO_PARA`), `estudio` por
  padrão desde 30/12/2026 (admin e perfil Estúdio, `User::podeAcessarEstudio`), `admin`, `ninguem` ou `todos`. Vale junto com o gate do R1.
- **Preço:** R$ 39, mais R$ 15 com crédito, com o desconto do plano e o piso de custo do R1
  (`PrecoConhecer`). Os processos do Brasil todo estão no preço, sem adicional; o relatório incluso do plano não cobre. Crédito exige o primeiro depósito e a fonte de score disponível: senão orçamento e pedido recusam, sem cobrar.
- **Pôr no ar:** deploy sem relatório em andamento, reiniciar os workers logo depois e conferir os PIDs novos.
  Mudar o portão exige a variável no `.env`, `config:cache` e novo restart dos workers. Antes de abrir a clientes: um pedido real
  de empresa e um de pessoa, com OK do Felipe, medindo a etapa final.
- **Pedido aberto:** procurado por documento, tipo e modelo; o Conhecer e o Essencial não se confundem.
- **Várias fichas (30/12/2026):** `POST /app/relatorios/varios/orcamento` e `POST /app/relatorios/varios`, até
  `conhecer.max_alvos` (50) por pedido. Cada ficha vira um pedido comum, com o mesmo uuid em `composicao.grupo`, sem
  migration. `RelatorioPedidoService::abrirVarios` cobra a soma numa transação: abre todos ou nenhum, e repetir o mesmo
  `grupo` devolve os pedidos já feitos sem cobrar. Quem já tem Conhecer aberto e CNPJ que a Receita não conhece ficam
  fora do total. Só `conhecer.grupo_em_andamento` (4) pedidos de grupo andam por vez, no sistema inteiro; o avulso não
  espera. Sai um e-mail só, quando o último termina ou falha, com quantos ficaram prontos e quantos voltaram ao saldo.
- **Página de Relatórios (30/12/2026):** a lista de fichas é a de Consultas (`estudio-fichas.js`, ver design system).
  Conhecer Empresa e Conhecer Pessoa marcam o que cada ficha recebe; a gaveta mantém as três etapas e aceita uma ou
  várias. Sem ficha escolhida, Contratar Fornecedor e Cobrar Devedor pedem o CPF ou CNPJ na própria gaveta.
- **O que consulta** (`Conhecer\ComposicaoConhecer`): a identificação do R1; PGFN, CADIN, CNDT, as sanções
  nacionais e internacionais (CEIS, CNEP, improbidade, TCU, trabalho escravo, OFAC, ONU, offshore; CEPIM
  e leniência no CNPJ, CEAF e inabilitados no CPF); processos no Brasil todo
  (abaixo); crédito só quando pedido. Sem protesto e sem certidão além da CNDT.
- **Processos no Brasil todo (29/12/2026):** a mesma lista da busca nacional da API
  (`EspecificacaoBuscaProcessualNacional::fontesPara`), sem escolha de estado. A UF da sede ou do endereço só põe
  os tribunais dela na frente. São dois lotes fatiados (`cadeia_fatias`) na fila `api-busca`, divididos por sistema
  para nenhuma origem receber duas perguntas ao mesmo tempo; um elo que falha fecha o lote com o que já respondeu.
  - `composicao`: `processos.BR` (a lista), `processos_lotes` (as partes) e `fora_do_alcance` (as notas de
    `AlcanceBuscaNacional`, mais PR e SC no TRF4). Pedido de antes traz a UF no lugar de `BR` e termina como começou.
  - **Teto de gasto:** `conhecer.teto_tribunais` (R$ 3) por lote, em `resultado_resumo.teto_custo`, lido por
    `OrcamentoCustoConsulta` para o PJe do TJBA. Página extra só em fonte sem custo, até `paginas_por_tribunal` (5).
  - **Vaga:** `conhecer.ao_mesmo_tempo` (2) pedidos procuram processos por vez; os outros esperam sem lote aberto,
    porque o prazo do lote conta da abertura.
  - **Tempo:** 16 a 53 minutos nas buscas nacionais medidas (uma chegou a 84). Quase toda busca termina com algum
    tribunal sem resposta, então Falta Resposta é o fim comum de quem não tem achado.
  - **Resposta:** acima de dois tribunais, os motivos viram um só (`processos` ou `tribunais`), com as fontes em
    `fontes`. Sem nada: "Nenhum Processo Encontrado", nunca que não existe processo.
  - **Prévia:** `GET .../resultado?previa=1` traz o que já saiu com o pedido ainda em espera: "Ainda Procurando
    Processos" no lugar de Nada Contra e Falta Resposta, sem PDF e sem comprovante. Restrição e achado aparecem na hora.
  - **Aviso:** `RelatorioProntoNotification` por e-mail a quem pediu, sem dizer o que foi encontrado.
  - **PDF:** os tribunais são uma grade de siglas; só quem trouxe processo entra na lista de fontes e nos originais.
- **Carregamento da tela (29/12/2026):** `conhecer.blade.php` já traz o esqueleto da espera, do resultado ou do recado,
  para quem chega pelo e-mail; por Meus Pedidos quem desenha é `resultadoConhecer` (`estudio-esqueleto-paineis.js`), com as mesmas
  medidas. O logo da fonte vai por endereço (`DesenhoConhecer::endereco`, com a miniatura) e só é pedido perto da vista;
  o PDF segue com ele embutido. Fontes, sócios e mudanças usam `content-visibility`. Mudou o topo da tela, mude os dois esqueletos.
- **Base local** (`Conhecer\ListasConhecer`): PEP (só CPF), União Europeia e Reino Unido lidos direto das
  listas, com as fontes fechadas no catálogo. Sócios são procurados em PEP (máscara do CPF e nome), OFAC,
  ONU, UE e Reino Unido (só nome). Cada lista responde por si: a não carregada ou com falha e o sócio sem
  nome pesquisável ou sem CPF para a PEP são devolvidos à parte e nunca saem como limpos. PEP é indício (nome e
  6 dígitos do CPF): o resultado diz "falta confirmar", nunca que a pessoa exerce o cargo.
- **Piso de custo e cobertura:** o custo estimado soma identificação (com a busca por nome no CPF) e os
  processos do Brasil todo. A cobertura promete só o que vai em lote: a base local fica fora.
- **Execução** (`Conhecer\ExecutarRelatorioConhecer`): depois da identificação comum, um lote principal; a base local, a
  cadeia de sócios e os sócios nas listas; e dois lotes de processos. A base local vem antes porque os tribunais levam muito mais. Cada busca é gravada uma vez em `composicao` (`listas`, `listas_versoes`, `cadeia`,
  `listas_socios`); a que falha fica gravada como falha, nunca como limpa. CPF que a Receita não confirma
  segue, sem `aguardando_dados`.
- **Dados do resultado** (`Conhecer\ResultadoConhecer::montar`), os mesmos para a tela e o PDF: `pergunta`,
  `alvo`, `resposta`, `partes` (sempre 6), `tarefas` (até 5), `achados`, `fontes` (pendências primeiro),
  `cadeia` (empresa) ou `empresas` (pessoa), `linha_do_tempo`, `credito`, `totais`. O tom da parte
  sai dos motivos de `RespostaConhecer`. Cada tarefa traz em `texto` o que achamos e em `acao` só o que depende de
  quem lê (nulo quando nada depende); a página fica por conta do PDF, pelas chaves de `achados`. Os achados saem de `Conhecer\AchadosConhecer`. Em `fontes`, a lista
  traz o pior entre o alvo e os sócios, e `do_alvo` só o alvo; `nomes` diz o que cada lista respondeu de cada um.
  Busca dos sócios que falhou é linha em `fontes` e conta em `totais`. Semáforo e `achados` gravados no pedido também; não há leitura por IA.
- **Processos:** o lado vem do que o tribunal escreveu (`LaudoPessoa::papel`); sem lado legível não conta como
  contra. Falência: pela classe, com o alvo cobrado ou sem lado legível. Recuperação judicial: de qualquer lado,
  porque quem pede é a própria empresa. Lista lida em parte (`LeitorResultados::parcial`, a mesma conta do R1,
  mais `relacao_parcial`, `indice_truncado` e `varredura_cortada`) diz "Pelo Menos N Processos"; sem nenhum processo
  sai Sem Conclusão. Origem que declara mais processos do que a lista traz também é parcial e diz os dois números
  ("1.962 Processos, 100 Lidos"), a não ser que todas as páginas tenham sido lidas: aí a diferença é repetição.
  `varredura_cortada` é a marca da lista por grau do PDPJ que parou no limite de páginas; só o Conhecer a lê.
  Exceção: a marca que o TRF4 põe em toda busca por documento no 1º grau só pesa no PR e em SC, onde a busca não
  alcança o eproc, e para CPF, porque a cobertura do RS só foi provada com CNPJ. Empresa no RS fica com o aviso na
  fonte, sem pesar; no Brasil todo a marca não pesa para ninguém, e o limite é dito no que a busca não alcança. Isso vale a não ser que falte página ou processo, haja outra marca ou o tribunal tenha listado processo de
  numeração antiga.
- **Data de nascimento:** com a Receita fora do ar, a fonte diz que estava fora do ar; "Falta a data" só quando não
  há data. Recusa da Receita (não encontrado ou `608`) sai como "Não Confirmado", nunca como CPF que não existe.
- **Dívida no crédito:** o que seria Nada Contra ou Falta Resposta vira Pontos de Atenção; nunca manda parar, e com outro
  motivo de conferir ou parar não acrescenta nada. A parte das dívidas sai em tom de conferir: "Nada Público, Veja o
  Crédito", ou "Falta 1 Resposta" se uma fonte pública não respondeu. Score ruim sem dívida não muda nada.
- **Crédito pedido e score sem resposta:** `CoberturaRelatorio::compensar` devolve o que foi pago por ele,
  depois do desconto do plano, menos o que a cobertura já devolveu pelo bloco, em `estornos_parciais.credito`.
  O valor do crédito fica em `composicao.preco.credito`; pedido sem ele usa o preço da config.
- **PDF** (`Conhecer\PdfConhecer`, view `reports/relatorio/conhecer`, motor `Pdf\Documento`): página 1 com a resposta,
  a figura, as 6 perguntas e os Próximos Passos, cada um com a página do detalhe; 2 com situação, quem manda, listas e
  nome a confirmar; 3 com processos e fontes com a página da prova; depois o detalhe (até 10 processos, dizendo quantos
  ficaram de fora) e a relação de nomes que não coube, só quando existem. No fim, o Registro da Busca (uma tabela com
  uma linha por lista e outra com cada nome uma vez) e os originais. O alvo só entra no registro da lista que
  procuramos na nossa base, pelo `provedor` gravado com a hora em `_fontes_meta` (pedido antigo, sem ele: a
  configuração de hoje); os sócios, sempre. Fonte sem arquivo diz "Sem Comprovante". Nome curto de fonte: `NomeFonte::curto`.
- **Figura:** `public/images/relatorios/{empresa,pessoa}/<parte>-<tom>.png`, montada por `DesenhoConhecer` numa imagem só.
- **Valor devolvido:** o acerto vem depois de o pedido ficar pronto; aí o mesmo arquivo é refeito para dizer quanto
  voltou. Pedido isento nunca diz que voltou.
- **Tela** (`Conhecer\TelaConhecer`, view `investigacao/conhecer`, `estudio-conhecer-resultado.js`):
  `GET /app/relatorios/{id}/resultado` serve a página e, em JSON, o mesmo dado para o andamento. Estados: espera,
  data de nascimento, pronto e falhou. A espera sai da trilha e da composição, e conta tribunais (um só conta quando todos os sistemas dele responderam); a pergunta só fica pronta com a última
  resposta dela, e nenhum avanço é inventado. O total da
  espera é `ResultadoConhecer::previstas()`, a mesma lista do resultado. Cada pergunta desiste em 25 s e tenta de novo.
  Cada empresa da `cadeia` guarda o próprio `caminho`; a indireta sem ele (pedido antigo) sai à parte, sem ligação. As fatias da figura, os achados, as fontes e os sócios abrem os campos na
  gaveta. Não há decisão registrada: a ação é "Próximos Passos" e "Baixar PDF".
- **Comprovante:** `GET /app/relatorios/{id}/comprovante/{fonte}`, só de fonte do pedido, sem os dados de quem pediu,
  achado pela mesma busca do PDF (`PdfConhecer::anexo`). Fonte sem arquivo diz "Sem Comprovante".
- **Acesso:** as duas rotas respondem 404 a outra conta e a pedido de outro modelo. Não olham o portão: quem pagou abre
  o resultado mesmo com o portão fechado, que só barra pedido novo.
- **Totais:** lista que só achou um sócio, sem responder sobre o alvo, não conta em `totais.responderam`.
- **Pôr a tela no ar:** as rotas novas exigem `route:cache`. Pede quem abre o Estúdio; a página antiga segue para os demais.

