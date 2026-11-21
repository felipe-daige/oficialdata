---
status: pendente
atualizado: 2026-11-07
owner: Felipe / Claude
tags: [consultas, catalogo, vitrine, ux, agrupamento, perguntas, tribunais]
---

# Catálogo por pergunta — um card por pergunta de negócio, a lista inteira por dentro

> **Desenho aprovado em 07/11/2026** (conversa com o Felipe, mockups em canvas aprovados).
> Nada construído. O plano de implementação é passo seguinte; este documento é a intenção, o
> porquê e as decisões já tomadas.
>
> **A regra que governa tudo:** *agrupar esconde a LISTA, nunca a capacidade.* É a mesma regra que
> a sidebar já segue — a visão esconde o menu, jamais bloqueia URL ou Ctrl+K
> ([sidebar](../sidebar.md)).
>
> **Fase 2 (10/11/2026):** a curadoria das perguntas do catálogo inteiro, as pautas por intenção e a
> lista do que o sistema NÃO entrega estão em
> [perguntas — fase 2](perguntas-fase-2-curadoria.md), pendentes de revisão do Felipe.

## 1. Intenção e o porquê

Hoje a vitrine de consultas vende **263 cards** em 12 grupos. O cliente que chega com um CPF ou
CNPJ na mão tem de saber, antes de clicar, em qual **sistema** o processo tramita, qual **órgão**
publica a sanção e qual **provedor** nós usamos por baixo. Nada disso é problema dele.

O caso que abriu a conversa: a Bahia. O TJBA tem **8 cards** no catálogo
(`tjba_saj_primeiro_grau`, `tjba_saj_segundo_grau`, `tjba_pje_primeiro_grau`,
`tjba_pje_segundo_grau`, `tjba_projudi_primeiro_grau`, `tjba_eproc_primeiro_grau`,
`tjba_carteira_cnpj`, `tjba_carteira_falencias_cnpj`) para responder **uma** pergunta: "esse CNPJ
tem processo na Bahia?". E a própria origem já é unificada — a consulta pública do TJBA
(`consultaprocessualapi.tjba.jus.br/api/processos`) devolve SAJPG, SAJSG, PJE1G e PROJUDI na
**mesma resposta**. Em 07/11/2026 isso produziu um defeito real: duas fontes nossas disputavam uma
chamada e **cada uma descartava as linhas da outra sem publicar o número**
([TJBA](../../provedores/tjba/README.md)). O card por sistema é o que fabrica esse erro.

Felipe, 05/10/2026, já havia levantado a ideia e pedido para **não construir na hora**. Em
07/11/2026 pediu: *"queria que os demais tribunais fossem unificados também"*, *"simplificar o
máximo possível pro meu cliente localizar tudo"* e, logo depois, o limite: *"o que não podemos
também é limitar totalmente o usuário; queremos simplificar, não cercar as consultas"*.

## 2. Objetivos

1. O cliente acha tudo sobre um alvo **sem saber** sistema, órgão ou provedor.
2. **Menos itens na lista, cards maiores**, cada um dizendo antes do clique: o que cobre, o que
   volta, quanto custa, quanto demora e **o que fica de fora**.
3. **Dois caminhos a partir do mesmo campo** (decisão do Felipe, 07/11): varrer tudo — que leva ao
   **relatório** — e cair num lugar específico.
4. Quem quer escolher base por base **continua escolhendo**, e ainda salva a escolha como conjunto
   próprio.
5. Nenhuma capacidade, preço, cota, escopo de API ou slug muda de valor por causa do agrupamento.

## 3. Não-objetivos

- Não é unificação de **origem**: TRF4, TJMT e TJSP têm portal unificado próprio, o resto não, e
  isso não está na nossa mão.
- Não mexe em preço de fonte, em cota, nem na escada comercial.
- Não cria fonte nova, não liga gate de fonte, não altera `pronta()` de nada.
- Não altera o canal API (escopo por slug segue por fonte).
- Não toca em monitoramento e vigilância além do que o partial compartilhado exigir.

## 4. Anti-objetivos — o que torna isto um fracasso mesmo funcionando

- **Cercar.** Se o cliente perder o acesso a uma base que escolhia antes, falhou.
- **Caixa-preta na saída.** Se o resultado não disser, fonte por fonte, o que rodou, o que faltou e
  quanto custou, falhou — agrupar na entrada não autoriza opacidade na saída.
- **Afirmar ausência.** Base não consultada, faixa de data não varrida ou grau que não publica
  documento **nunca** podem aparecer como "nada consta". Pendência é nomeada, sempre.
- **Preço escondido.** Card agrupado que esconda que uma das bases é paga, ou botão de "completar"
  sem preço, falhou.
- **Diretório de cerimônia.** Nada de um segundo lugar para "caminho → nome": a trilha e o Ctrl+K
  leem o mesmo catálogo.

## 5. As quatro razões pelas quais um card existe hoje

Diagnóstico que organiza o trabalho inteiro. Só a quarta é escolha real do cliente.

| Razão | Exemplos medidos | O que fazer |
|---|---|---|
| **Caminho de execução** | `cnd_estadual` × `cnd_estadual_propria`; SAJ × PJe no mesmo tribunal | Nunca deveria ser card. Quem troca a instância é o resolver, não o cliente |
| **Formato do mesmo pedido** | JUCESP 5 (`completa`, `simplificada`, `documentos`, `documento`, `nire_socio`); SIGEF 2; CAR 2; protestos 3 (`protestos`, `protestos_resumo`, `cenprot_sp_protestos`); veicular 2 | Um card, opção por dentro |
| **Perguntas que o cliente sempre faz juntas** | Integridade 19; GeoSampa 10; dívida pública SP 6 (`pref_sp_divida_ativa`, `pref_sp_cadin`, `pref_sp_multas_unai`, `pge_sp_divida_ativa`, `pge_sp_cndt`, `sefaz_sp_cadin`); IBAMA 4 | Um card por **pergunta** |
| **Escolha jurídica real** | Modelo de certidão (cível, criminal, falência, inventário, juizado) | Fica, agrupado por tribunal **e finalidade** |

## 6. Escala medida (catálogo em 07/11/2026)

| Grupo hoje | Cards | Depois | Observação |
|---|---|---|---|
| `judicial` (certidões) | **101** | ~22 | TJGO 19, TJRS 11, TJTO 9, TJSP 9, TJBA 9, TJMT 6, TJMS 5 |
| `processual` | **55** | **22** (medido na Task 1 de 08/11: 21 de tribunal + 1 de processos administrativos; a estimativa anterior de 28 contava cada órgão não-tribunal como grupo próprio) | TJBA 8, TJAC 4, TJMS 4, TJSP 3, TJTO 3 |
| `integridade` | 19 | 2 | sanções nacionais (16) + risco internacional (OFAC, ONU, ICIJ) |
| `imoveis_registro` | 16 | ~6 | 10 dos 16 são `geosampa_*` do mesmo endereço |
| `passivo` | 15 | ~4 | dívida pública SP, protestos, falência, trabalhista |
| `fiscal` | 11 | ~8 | `cnd_estadual` × `cnd_estadual_propria` é o caso mais claro de todos |
| `ambiental` | 10 | 2–3 | IBAMA federal / CETESB-SVMA São Paulo |
| `imoveis_rural` | 8 | 2 | SIGEF 2, CAR 2, CAFIR/NIRF/CCIR |
| `societaria_licencas` | 8 | ~4 | JUCESP 5 → 1 |
| `pessoa_fisica`, `patrimonio`, `credito` | 20 | ~12 | Skynet já é a Investigação |
| **Total** | **263** | **~85** | Somando as linhas acima: 85. O "~65" que este documento afirmava era estimativa de cabeça, feita antes da medição por grupo — corrigido em 08/11/2026 |

## 7. A forma, como o Felipe aprovou

Mockups aprovados em 07/11/2026 (canvas de 5 artboards: escolha, resultado, escolha no escuro,
escolha no celular, resultado no celular).

### 7.1 Tela de escolha

- **Alvo primeiro.** O documento é digitado antes de qualquer escolha — e isso **já é o estado
  atual** (`CONSULTA_ALVO_PUBLICO=true`). O topo mostra o que o registro já tem do alvo (razão
  social, situação, cidade, sócios) **sem executar consulta em page-load** (§10-B.4): em alvo novo,
  e em CPF, o bloco nasce com o documento e nada mais.
- **Coluna de perguntas** com busca (pergunta, tribunal ou base) e filtro de UF. Cada card traz
  caixa de seleção real, preço na linha do título, **chips do que tem atrás** (e-SAJ, PJe, Projudi,
  eproc / CGU, TCU, CNJ) e uma linha do que volta. O atrito aparece aqui: "pede endereço", "2 delas
  exigem o primeiro depósito", "só São Paulo capital".
- **Card grande da pergunta aberta**, ao lado: números medidos (quantas bases, quanto custa, tempo
  real, serve PJ e PF), **prévia do que você recebe** em 3 linhas, e o bloco **"Escolher o que
  entra"** com a lista completa em colunas agrupadas (ex.: Federais 13 · Tribunais de contas 5 ·
  Internacionais 3), mais `Marcar todas`, `Voltar ao padrão` e `Salvar como meu conjunto`.
- **Barra de total fixa no rodapé**, fora das colunas: "N perguntas · N bases · R$ X · ~T min", os
  chips do que foi escolhido, `Limpar` e `Consultar`. O preço mora onde a decisão acontece
  (memory `feedback_cota_visivel_no_ponto_da_decisao`).
- **Conjunto pessoal** vira card próprio na lista ("Meu conjunto — Locação, 9 bases").
- **Funil do relatório** no pé da coluna, com o texto **dizendo o que o relatório varre de fato** —
  a composição é curada em `config/relatorios.php` e não segue o catálogo de perguntas (§10-B.7).
  "Varre as N perguntas" seria falso.

### 7.2 Tela de resultado

- **Veredito primeiro, com o motivo**, não contagem: "Tem ponto de atenção, não tem impedimento" +
  a frase que sustenta (a ação ativa, o valor, há quantos dias se moveu).
- **Indicadores com significado**: em andamento × total, valor em discussão e em que polo, bases sem
  apontamento, movimento mais recente, custo.
- **Processos partidos em "em andamento" e "arquivados ou sem movimento"**, com **polo, valor,
  etiqueta do sistema** (`Projudi 1º`, `PJe 1º + 2º`, `e-SAJ 1º + 2º`, `eproc 1º`) e um auto por
  número CNJ, uma vez só.
- **Bloco de pendências com preço no botão**: "Completar · R$ 1,56", "Consultar · grátis", e o que
  é limite da origem aparece **sem botão** ("o grau não publica documento de pessoa física").
- **Trilha**: quem consultou, a que cliente a consulta está vinculada, validade da leitura
  ("reconsultar em 30 dias para licitação"), comprovante por base arquivado.
- **Saídas**: repetir a consulta, vigiar os processos em andamento, relatório completo.

### 7.3 Celular

Uma coluna; alvo colapsado; busca e UF na mesma linha; alvos de toque de 44 px; a lista longa de
bases vira acordeão com "Ver as N bases"; tabela de processos vira **cards**; barra de total fixa no
rodapé. Decisões tomadas no desenho e sujeitas a revisão: arquivados perdem o valor em destaque, e
as duas pendências do PJe (1º e 2º) viram uma linha com o preço somado.

## 8. Mecanismos que garantem "não cercar"

| Mecanismo | Estado hoje |
|---|---|
| Lista completa dentro do card, marcável base por base | a construir |
| `Voltar ao padrão` do agrupamento | a construir |
| Conjunto pessoal salvo como card | **já existe** (`preset-pessoal` no partial da vitrine) |
| Ctrl+K indexando toda fonte por nome e sigla | **já existe** (`PaletteRegistry`) |
| Resultado declarando fonte por fonte | parcial (o lote já guarda por fonte; a tela precisa do recorte) |
| API com escopo por slug, inalterada | **já existe** (`EscoposApi` deriva de `CatalogoApisProprias`) |
| Reconsulta e monitoramento por fonte | **já existe** |

## 9. Restrições técnicas que o plano tem de respeitar

- **O partial da vitrine é compartilhado de propósito** entre consulta avulsa e monitoramento
  (`resources/views/autenticado/consulta/partials/_catalogo-fontes.blade.php`). Quem adapta é o
  controller, não o markup. Mexer ali mexe nas duas telas.
- **O grupo de hoje vem de `config('advocacia.grupos')`** e é montado por
  `App\Services\Advocacia\CatalogoFontesAvulsas`. A "pergunta" deve nascer como **dado de
  configuração**, não como `if` por fonte.
- **O motor não precisa mudar.** Um lote já aceita N fontes, já roda `Bus::batch`, já estorna por
  fonte fatal e já fecha com `resultado_resumo`. A pergunta é, no limite, uma **seleção
  pré-marcada com cara de card** — caminho mais barato e o que o plano deve avaliar primeiro.
- **Aplicabilidade é por célula `(fonte, alvo)`** (`AplicabilidadeMatriz`,
  [doc](aplicabilidade-por-alvo.md)): o card marca só o que serve ao alvo. Exemplo que não pode ser
  violado: `tjba_saj_segundo_grau` é **PJ apenas** — o grau não publica CPF em superfície nenhuma.
- **Preço é a soma das fontes marcadas**, com as exceções que já existem
  (`advocacia.preco_plano_excecoes`, `advocacia.precos_sem_desconto`, cota por fonte × alvo em
  `EscadaPlanos`). O card exibe faixa quando o nível muda o preço ("grátis até R$ 1,56").
- **Badge nunca usa classe Tailwind de cor** — `style="background-color: #hex"` inline
  ([design system](../design-system/README.md)). Classe Tailwind nova exige `npm run build`.
- **Validação obrigatória em light e dark, desktop e celular**, antes de concluir qualquer etapa
  (preferência permanente do Felipe, 05/10/2026). O par light/dark dos mockups já existe para a tela
  de escolha; falta o do resultado.
- **Nenhum agente commita** (06/11/2026): a entrega fica na working tree.
- Rota nova exige `route:cache`; mudança em `config/advocacia.php` exige `config:cache` em app,
  worker e scheduler **com `queue:restart` imediatamente depois**.

## 10. Decisões do Felipe que faltam — bloqueiam partes do plano

Revisado em 07/11/2026 contra o código, depois da leitura de um revisor independente. Duas das
cinco decisões originais **já estavam respondidas pelo código** e saíram da lista:

- ~~Liberar o relatório para não-admin~~ — **já liberado**: `.env:578` traz
  `RELATORIOS_LIBERADO_PARA=todos` (e `COMPLETO`/`BENS`/`INQUILINO`/`IMOVEL` idem). O card "Gerar
  relatório" nasce aceso. A afirmação anterior deste documento (`=admin`) era falsa.
- ~~O campo único substitui a vitrine?~~ — **alvo-primeiro já é o estado atual**:
  `.env:497` traz `CONSULTA_ALVO_PUBLICO=true` e `ConsultaPorAlvo::entrada()` manda todo mundo para
  `/consultas`; a virada de 30/09/2026 em `ConsultaController::fontesIndex` já traduz a entrada
  inteira, e só "Contratar monitoramento" ficou no layout velho. O que sobrava — a lista de
  perguntas substitui a grade da etapa Fontes ou vira terceira tela — é decisão de autor (§10-B).

### 10.1 ✅ RESOLVIDA em 07/11/2026 — a pergunta gasta 1 ordinária, e o pago já está fora da cota

Felipe, 07/11: *"gosto das categorias atuais, ordinárias, extraordinárias e emolumentos"* — as três
ficam como estão. E a medição no código mostrou que **a separação que faltava já existe**:
`config('planos.ordinarias')` é uma **lista fixa de ~170 chaves**, e ela praticamente coincide com o
que não nos custa nada:

- Das 19 bases de integridade, as **12 de custo R$ 0,00 estão na lista** (TCU ×6, `improbidade`,
  `ceis`, `cnep`, `cepim`, `leniencia`, `ceaf`). **Fora dela ficaram exatamente as 7 que custam**:
  `cgu_cnc` e `cgu_cnc_agente_publico` (R$ 0,24), `tce_sp_apenados` (0,24),
  `sit_trabalho_escravo` (0,20), `ofac_sancoes` (0,20), `onu_sancoes` (0,20),
  `icij_offshore_leaks` (0,24).
- No TJBA, **`tjba_saj_*`, `tjba_projudi_primeiro_grau`, `tjba_eproc_primeiro_grau` e as duas de
  carteira estão na lista**; **`tjba_pje_primeiro_grau` e `tjba_pje_segundo_grau` não estão** — e o
  PJe é justamente o único caro (captcha, custo R$ 0,40 por chamada, até 40 por partição).

**Regra adotada (decisão de autor, derrubável):**

| Categoria | Como a pergunta cobra |
|---|---|
| **Ordinária** | **1 por pergunta**, por alvo, cobrindo todas as fontes marcadas que estão em `planos.ordinarias` — quantas forem |
| **Extraordinária** | fonte marcada que está fora da lista cobra por fonte, como hoje, com o desconto do plano (e o preço próprio onde existe: PJe BA, protestos) |
| **Emolumento** | inalterado: repasse + taxa do degrau; cortesia nunca cobre |

O card declara antes do clique: *"1 ordinária + R$ X de extras"*. Receita por ordinária hoje:
R$ 3,27 (Essencial) a R$ 2,81 (Comercial) — contra R$ 0,00 de custo no conjunto gratuito, então a
regra não abre buraco de margem e o Essencial deixa de estourar. **Nada muda comercialmente**: nem
preço de plano, nem cota, nem a lista de ordinárias.

Fica para o plano: o que acontece quando a pergunta tem fonte da lista **e** fora dela com o mesmo
clique (a soma precisa aparecer como duas linhas, não uma), e se `FranquiaCota` reserva a unidade
por pergunta ou segue reservando por célula e o card apenas apresenta 1.

### 10.1-bis Histórico — a pergunta como estava formulada antes da medição

`EixoFranquia::unidades()` devolve **1 por célula `(fonte, alvo)`** na escada ordinária, e fonte só
fica fora da cota quando **não tem eixo** (`FranquiaCota`: `'fonte_fora_da_cota'` quando
`$eixo === null`) — **ser gratuita não isenta**. A cota do Essencial é **15 ordinárias/mês**
(`config/planos.php`). Logo, com a regra de hoje, **um clique no card de sanções (16 bases marcadas)
estoura o mês inteiro do plano de entrada**, e `Marcar todas` num card de tribunal faz o mesmo.

Isto conflita com o objetivo §2.5 ("nada muda de valor por causa do agrupamento"), que implica N.

- Se a resposta é **"a pergunta conta 1"**: é mudança comercial em `EscadaPlanos`/`FranquiaCota`,
  com o molde que já existe para o cartório ONR (`planos.onr.taxas_na_cota`) e atualização da
  memória comercial.
- Se é **N**: o card precisa publicar a matemática de cota em destaque, e o conjunto marcado por
  padrão tem de caber no plano de quem está olhando — outra tela e outro back-end.

### 10.2 ✅ DECIDIDA em 08/11/2026 — "Completar" cobra piso por custo

**Felipe escolheu a regra A: `(custo + R$ 0,10) ÷ 0,85`, e o desconto do plano não desce abaixo
desse piso** — a mesma regra que o topo (Empresarial/Parceiro) já usa para extraordinária. Vale para
o "Completar" da varredura particionada por data.

Por que não as alternativas: preço **fixo** perde dinheiro em todo degrau, porque o desconto come a
margem de um custo que não encolhe. Medido nos dois graus do PJe da BA (custo real R$ 3,16):

| Regra | Essencial paga | Comercial paga | Margem |
|---|---|---|---|
| **A · piso por custo (escolhida)** | R$ 3,95 | R$ 3,95 | **+R$ 0,79 em todo degrau** |
| B · fixo R$ 1,56/grau | R$ 2,65 | R$ 0,62 | −R$ 0,51 a −R$ 2,54 |
| C · fixo R$ 4,00/grau | R$ 6,80 | R$ 1,60 | +R$ 3,64 a −R$ 1,56 |

**Teto de janelas deixa de ser necessário** e sai do escopo: o captcha custa **R$ 0,04** e a partição
paga um por janela, então completar os 32 do 1º grau custa ~R$ 1,28 e os 31 do 2º ~R$ 1,24 — não
existe o "32 × captcha ≈ R$ 50" que a revisão temeu (ela usou R$ 1,56 como preço unitário, que é o
custo da partição INTEIRA). Com o piso, qualquer número de janelas sai com margem.

O que o plano ainda resolve: `ExpansaoPaginasService` vende **página** (R$ 0,50/pág) e isto é
**janela de data** — avaliar se o mesmo serviço absorve o eixo novo ou se nasce um contrato irmão,
reaproveitando `tempo_max_s`/`orcamento_job.extra_por_fonte`, que o TJBA ganhou em 07/11.

### 10.2-bis O prejuízo que já existe hoje, antes desta frente

O PJe da BA vende **R$ 1,00 de tabela** e custa até **R$ 1,56 por grau** — perde em todos os
degraus (Gratuito −R$ 1,16 … Comercial −R$ 2,76). A frente não criou isso; só o tornou visível,
porque o card tem de publicar o preço de completar. Com a regra A o caso fecha.

### 10.2-ter Como fica nos outros tribunais — medido em 08/11/2026

As 55 fontes de `grupos.processual`, uma por uma:

| Situação | Quantas | Quem | Efeito |
|---|---|---|---|
| Custo R$ 0,00, dentro de `planos.ordinarias` | **41** | todo e-SAJ, eproc, Projudi, TRF4, TJMT, TJGO, TJDFT, TJMG, TJRJ, TJSC… | 1 ordinária, custo zero, **nenhuma decisão de preço** |
| Custo R$ 0,04, dentro da cota | 2 | `tjba_eproc_primeiro_grau`, `tjba_projudi_primeiro_grau` | 1 ordinária |
| Pagas, fora da cota, com margem | 8 | CARF, CVM, TRF2, MP-SP, CADE, CNJ-SEEU (R$ 0,20–0,24 × tabela R$ 1,00) | extraordinária, inalterada |
| **Pagas, fora da cota, no prejuízo** | **2** | `tjba_pje_primeiro_grau`, `tjba_pje_segundo_grau` | resolvidas pela regra A |
| Custo **não medido** (`null` no config) | 3 | `tse_processos`, `trf5_processos`, `comprot_processo` | peso 1 por padrão; medir no ledger antes de volume |

Logo **26 dos 28 tribunais** não têm decisão de preço: a regra "1 ordinária por pergunta" resolve
todos de uma vez.

Dois defeitos de lista achados na medição, sem custo para corrigir e fora do caminho crítico:

- **`tjto_eproc_segundo_grau` está FORA de `planos.ordinarias`** enquanto o 1º grau do mesmo tribunal
  está dentro — mesma origem, custo zero nos dois. Inconsistência da lista, não decisão.
- **TSE, TRF5 e COMPROT têm `CustoFonte::de()` nulo.** Peso 1 por omissão; medir.

### 10.3 ⏸ Finalidades da certidão — fase 2, e a finalidade declarada FICA

Felipe, 08/11/2026, decidiu duas coisas aqui:

- **A finalidade declarada não sai do sistema.** Ele cogitou remover ("cansei de digitar"), e a
  medição mostrou que o campo tem dois donos: o parâmetro da ORIGEM (TJSP `ADVOCACIA_TJSP_FINALIDADE`,
  listas do TJRJ por ramo e competência, "conteúdo pretendido" do TJGO) e o **controle de LGPD**
  (`advocacia.sensivel.finalidade_min`, exigido em 8 controllers, gravado na trilha de
  `consulta_lotes`, e exigência contratual do bureau de crédito a cada consulta). Ele desistiu da
  remoção. **Nada é removido.** Se o incômodo voltar, a saída é guardar e reaproveitar, não apagar.
- **A lista de finalidades é fase 2**, junto das certidões — a fase 1 é tribunais + integridade.

### 10.4 Quais agrupamentos entram na primeira fase

Recomendação (adotada pelo revisor): tribunais (55 → 22, medido em 08/11) e integridade (19 → 2) — 74 dos 263 cards,
cobrindo os dois extremos: muitos sistemas por tribunal e muitas bases por pergunta.

## 10-B. Decisões que tomei como autor — confira ao ler

Nenhuma delas é sua; estão aqui para você derrubar se discordar.

1. **A finalidade da certidão é rótulo NOSSO**, que pré-marca modelos, e **não** é enviada à origem.
   Motivo: `finalidade` é parâmetro da origem com **grafia exata e vocabulário por tribunal, ramo e
   competência** (no TJRJ, cível do interior tem 7 opções e cível da Capital 68), hoje congelado em
   env por tribunal, e **grafia errada falha em SILÊNCIO** — o assistente volta à tela anterior sem
   recado. Levar o rótulo à origem seria uma tabela de tradução por tribunal × ramo × competência,
   cada célula exigindo smoke. Fica para frente própria.
2. **Consolidar fonte de origem unificada (o caso TJBA) está FORA desta frente.** A pergunta é
   invólucro de seleção; as 6 fontes de processo da BA continuam existindo e podem re-disparar a
   mesma chamada. A fase 1 verifica se a dedup intra-lote (`md5(provider|slug|params)`,
   [doc](auto-retry-e-dedup-intra-lote.md)) já colapsa as duas SAJ; consolidar chave comercial é
   outra frente, porque toca `FonteRegistry`, histórico de lote e escopo de API.
3. **A tela de resultado de §7.2 vale só para lote vindo de pergunta.** Não reescreve o resultado de
   lote histórico nem o de monitoramento — eles não têm o dado que ela mostra. Duas apresentações
   convivem; é a maior variação de tamanho do plano e esta é a ponta barata.
4. **A cadastral do topo NÃO executa consulta em page-load.** Mostra o que o registro já tem
   (`resolverAlvo()` hoje só cria/acha Cliente e Participante). Motivo: o cap do Gratuito é de
   **5 consultas por conta** antes da primeira compra, e alvo digitado e abandonado queimaria uma; e
   **para CPF não existe cadastral grátis** (`cadastro_pf` custa R$ 0,24 e exige `birthdate`). Em
   alvo sem registro, o bloco nasce com o documento e nada mais — sem prometer o que não tem.
5. **Kit e pergunta não mostram dois preços para o mesmo conjunto.** Já existem `ConsultaKit`
   globais (com `desconto_percentual` ou `preco_fixo`) e presets do usuário. Quando um kit cobre o
   mesmo conjunto de uma pergunta, o card exibe o preço do **kit** (o menor), nunca os dois lado a
   lado. Sem migração de dado na fase 1.
6. **Monitoramento fica fora da fase 1.** A pergunta vive no **controller/view-model**, e o partial
   compartilhado segue intacto. Motivo: monitoramento recusa **fonte por fonte**
   (`chavesMonitoraveis()`, `motivoNaoMonitoravel()` — a SAJ do TJBA, por exemplo, está fora de
   monitoramento e de vigilância), e pergunta que mistura monitorável com não-monitorável não tem
   resposta única.
7. **A composição do relatório NÃO muda nesta frente.** `config/relatorios.php` traz composição
   curada (sanções = 6 fontes, contra as 16–19 do card; sem ambiental, imóveis, societária ou
   processual por tribunal). Portanto o texto do funil **não** pode dizer "varre as N perguntas": diz
   o que o relatório varre de fato. Alinhar R1 ao catálogo de perguntas é outra entrega.
8. **A lista de perguntas substitui a grade dentro da etapa Fontes** que já existe — não nasce uma
   terceira tela.

## 11. O que fica para quem implementar

- Onde a "pergunta" mora em configuração: chave nova (`advocacia.perguntas`) ou um nível a mais em
  `advocacia.grupos`, com a lista de fontes, o default marcado e o texto do card.
- Como o card compõe preço, tempo e cobertura **a partir das fontes**, sem tabela paralela — o mesmo
  princípio do `EscoposApi`, que deriva do catálogo em vez de repetir lista à mão.
- Como o resultado agrega por pergunta sem perder o recorte por fonte, aproveitando o que
  `resultado_resumo` já guarda; verificar o que a dedup intra-lote já faz
  ([doc](auto-retry-e-dedup-intra-lote.md)) antes de escrever dedup por CNJ.
- Se a etapa de progresso (`MetadadosFonte::grupo`) passa a falar em perguntas ou continua por
  grupo técnico.
- O par light/dark e o celular de cada tela nova, com a validação visual registrada.

## 12. Log

- 10/11/2026 — **Fase 2 construída** ([curadoria e log detalhado](perguntas-fase-2-curadoria.md)): o
  grupo `judicial` saiu de zero perguntas para 58, as 31 perguntas nomeadas e as 7 pautas por intenção
  estão no banco com tela admin em `/app/admin/perguntas`, e o assistente passou a responder por intenção
  (`roteiro_consulta`). As Tasks 3 a 7 do [plano da fase 1](../../superpowers/plans/2026-11-08-catalogo-por-pergunta-fase-1.md)
  (piso por custo, cota por pergunta, tela de escolha, resultado agrupado, guardas) seguem **não feitas**;
  as Tasks 1 e 2 daquele plano já estavam na árvore e a fase 2 construiu sobre elas.

- 10/11/2026 — Fase 2 ganhou curadoria própria ([doc](perguntas-fase-2-curadoria.md)): ~36 perguntas
  nomeadas cobrindo os 12 grupos, 7 pautas por intenção, e a tabela de autoconsciência (o que o
  sistema não responde). Medido: as 24 perguntas da fase 1 cobrem 67 de 230 fontes de PF, e o grupo
  `judicial` (89 fontes de PF) não tem pergunta nenhuma. Pedido do Felipe: escopo largo e a camada
  editável no banco, porque kits e relatórios serão reeditados.

- 07/11/2026 — Desenho aprovado pelo Felipe depois de 5 artboards de mockup. Catálogo medido em
  263 cards / 12 grupos; alvo ~65. Nada construído; próximo passo é o plano de implementação.
- 08/11/2026 — **Nenhuma decisão bloqueia mais.** Cota: 1 ordinária por pergunta (§10.1).
  "Completar": piso por custo, `(custo + R$ 0,10) ÷ 0,85`, escolhido pelo Felipe (§10.2) — teto de
  janelas saiu do escopo, porque o captcha é R$ 0,04 e completar um grau custa ~R$ 1,28. As 55 fontes
  processuais medidas: 41 custam R$ 0,00 e estão na cota, e só as 2 do PJe da BA davam prejuízo
  (§10.2-ter). Finalidade declarada FICA no sistema; lista de finalidades é fase 2 (§10.3).
  Próximo passo: plano de implementação.
- 07/11/2026 — Revisão independente de quem implementaria, conferida no código. Duas decisões
  caíram por já estarem respondidas (`RELATORIOS_LIBERADO_PARA=todos`, `CONSULTA_ALVO_PUBLICO=true`)
  e **uma nova apareceu, a mais cara: cota 1 × N por pergunta** — `EixoFranquia::unidades()` conta
  1 por célula `(fonte, alvo)` e gratuita não é isenta, então 16 bases de sanção estouram as 15
  ordinárias/mês do Essencial. Oito decisões de autor registradas em §10-B.
