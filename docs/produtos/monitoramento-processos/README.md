---
status: em-andamento
atualizado: 2026-10-07
owner: Felipe
tags: [produtos, monitoramento-processos]
---

> **Organização judicial (07/10/2026):** trabalhar pelo [índice por estado](../../provedores/tribunais/estados.md), que leva à memória de cada tribunal. A frente atual e as pendências ficam no índice e na ficha do tribunal. Contratos e smokes continuam nos provedores de cada sistema.

# Monitoramento de movimentações processuais

- [x] 2026-10-01 — Grupo Jurídico com Processos, Prazos e audiências e Vigilância diretos; as quatro abas processuais permanecem para navegação interna, com URLs e Ctrl+K preservados.

> **Status:** em andamento — painel, acervo e cobertura implementados; os planos históricos abaixo não representam o estado completo atual.
> **Owner:** Felipe
> **Backlog:** adicionar entrada em `docs/backlog.md`

## Correção da integração em 2026-09-21

- [x] Lote 700: ambos os graus falharam antes da chamada externa porque `ProjudiPublicoProvider` não implementava `ConsultaProvider`. Interface e `nome()` adicionados; teste de regressão cobre `ProviderResolver` → `ProviderObservado`, caminho usado pelos jobs. Lote original sem cobrança e sem consulta ao TJPR.

## Ajustes recentes de interface

- [x] 2026-09-21 — Logos dos modais padronizadas em quadrados de 40px; TJPR, TJSC e TJAL exibem apenas o símbolo por janela CSS curada, preservando arquivos originais e proporções.

- [x] 2026-09-21 — Logos locais nos modais de cobertura, busca por documento e seleção da vigilância, com componente compartilhado também nas coberturas TRF/CEAT. SVG ou imagens com resolução superior ao tamanho exibido; TRTs usam símbolo nacional da Justiça do Trabalho. TJAL/TJMS usam marcas oficiais no lugar de símbolos estaduais; procedência em `config/orgaos.php`.

- [x] 2026-09-21 — Cobertura dos tribunais em lista compacta com instâncias e valores alinhados, siglas em ordem natural (regiões numéricas), busca preservada e linhas responsivas.

- [x] 2026-09-21 — Modal da chave eproc com identificação destacada, campo em card próprio, orientações resumidas, aviso contextual de substituição/remoção e resultado acessível; ações no rodapé fixo.

- [x] 2026-09-21 — Lista da busca por documento ordenada pela sigla do tribunal e pelo grau:
  1º e 2º juntos, TJs em ordem alfabética e TRFs por região. Ordem independente do catálogo
  e dos nomes comerciais; compartilhada por painel e acervo.

- [x] 2026-09-21 — Busca por CPF/CNPJ com janela de até 1120 px, identificação no topo,
  tribunais em linhas e total/ação no rodapé fixo. Filtros por nome/sigla e somente selecionados
  afetam só a visualização; fontes ocultas pelo filtro continuam no total e envio. Seleção salva
  e compatibilidade PF/PJ preservadas. Mesmo componente no painel e acervo.

- [x] 2026-09-20 — **Ampliação RS/SC/PR implementada com gates desligados:** quatro fontes eproc
  nos dois graus de RS/SC e duas fontes SCMPP/Projudi por número no PR. Reutilizam roteamento,
  persistência e varredura. Corrigidos uso da chave opcional no eproc, consulta por número quando
  há chave no grupo, identificação do processo retornado e declaração de histórico incompleto.
  Fallback HTTP alternativo no SC; portal assistido nos três estados. **Não está liberado para
  produção:** RS segue em 403; SC tem número/CNPJ positivos com Turnstile e aguarda CPF/acompanhamento; PR recusa acesso anônimo previsto no §5º. Sem PJe,
  DataJud ou DJEN na ampliação. [RS](../../provedores/tjrs-eproc/README.md),
  [SC](../../provedores/tjsc-eproc/README.md), [PR](../../provedores/tjpr-scmpp/README.md).
- [ ] Homologar RS/SC com respostas reais nos dois graus e PR após esclarecer acesso anônimo com SETI; só então
  ativar a cobertura. Testes simulados não autorizam anunciar histórico integral ou cobertura real.

- [x] 2026-09-19 — **Colégio Recursal do TJSP (`cposgcr`) entrou como segunda porta do 2º grau
  e-SAJ**, junto do `cposg` (Câmaras) — acervo separado, também indexado por documento, com
  interseção zero medida (INSS: 495 × 2 processos). Roda sempre na página 1 da busca por
  documento, não só quando a porta principal diz vazio. `TribunalRouter` segue com uma fonte por
  tribunal+grau — `cposgcr` é chamada de dentro do `tjsp_esaj_segundo_grau`, não fonte nova.
  Detalhe, gap de paginação e testes: [e-SAJ direto](esaj-direto.md#colégio-recursal-do-tjsp-cposgcr--segunda-porta-do-2º-grau-2026-09-19).

- [x] 2026-09-17 — **Cobertura estadual foi de 7 para 8 tribunais: TJRJ entrou pelo eproc, nos DOIS graus** (o 2º pelo host de consulta pública `eproc2g-cp`, só pela saída residencial). Busca por número e por CPF/CNPJ, trilha completa e prazo declarado no evento. A instalação exigiu três chaves novas no `EprocProvider` — Turnstile, fixar o único nó do balanceador que atende e sessão com captcha para abrir ficha — e as duas revendas do TJRJ saíram da prateleira. E2E real: R$ 0,01 por busca ([eproc direto](eproc-direto.md#tjrj--a-instalação-que-mudou-três-regras-da-família-2026-09-17)).

- [x] 2026-09-16 — 🔴 **Processo não nasce mais sem pasta.** `App\Services\Monitoramento\ParteDoProcesso`
  virou a decisão única de cliente/participante na criação: parte escolhida (id de outra conta agora
  é **422**, não mais zerado em silêncio) → pasta do processo **principal** quando é apenso →
  empresa própria → recusa. O que motivou: 3 dos 5 processos monitorados de uma conta estavam sem
  pasta, todos apensos do mesmo pai, e sem pasta cada um vira uma chamada paga própria
  (`chaveDeVarredura()` → `avulso{id}`). O modal perdeu a opção "Sem vínculo"; o grupo "Sem vínculo"
  do acervo sobrevive como **balde de conserto**, com a ação `Vincular` em cada linha órfã e
  sugestão pronta. Sem backfill automático, de propósito — ver
  [acervo por cliente](acervo-por-cliente.md#sem-vínculo-virou-balde-de-conserto-2026-09-16) e
  [apensos](../../verticais/advocacia/feats/apensos-e-processos-ligados.md).

- [x] 2026-09-15 — **Cobertura estadual foi de 6 para 7 tribunais: TJMG entrou pelo eproc**, 1º e 2º grau, com busca por parte e trilha completa. No mesmo dia as 5 leituras pelo PJe saíram do projeto, e com elas TJMA, TJPE e TRF1 ficaram sem cobertura — a família e-SAJ/eproc não os atende. A agenda de prazos passou a funcionar fora do e-SAJ: o eproc declara a data inicial no próprio evento ([eproc direto](eproc-direto.md), [lacunas §1](lacunas-cobertura.md)).

- [x] 2026-09-10 — Atualização após “Monitorar também” identifica o resultado da consulta, permitindo novas atualizações do mesmo processo na mesma aba sem loop de recarga; 6 testes JavaScript passaram, incluindo marca antiga de sessão.

- [x] 2026-09-10 — Processos ligados: ficha existente abre sem nova consulta/cobrança; consulta em andamento mantém o cartão padrão mesmo após gravar o cadastro, e a conclusão atualiza a ficha também quando retorna zero movimentações. Validação: 68 testes de espera/vínculos e 4 testes JavaScript; nenhuma chamada paga.

- [x] 2026-09-09 — Seletores de clientes nas buscas por CNJ e CPF/CNPJ usam `Cliente::nomeExibicao()` com os campos de PF/PJ carregados e ordenação pelo rótulo; cadastros sem nome exibem documento formatado (ou ID). Corrigidas opções em branco para PF. `ProcessosTelaTest`: 22 testes, 94 asserções, incluindo renderização nos dois seletores do painel/acervo e isolamento entre contas.

- [x] 2026-09-09 — “Escolher partes e tribunais” segue os modais de cobertura e busca: largura de 960 px, cabeçalho destacado, frequência e seleções numeradas, partes na lateral, tribunais em cards com preço e resumo no rodapé fixo. Celular mantém abas e rolagem única; nomes completos, foco visível e filtro com rótulo acessível.

  Validação: Blade renderizado como `www-data` com dados fictícios; Chromium em 320, 390, 640, 768 e 1440 px, claro/escuro, sem overflow horizontal e com rodapé visível. Abas, seleção, frequência e fechamento passaram sem erro JavaScript. `PartesEVigilanciaTest`: 30 passaram e 48 falharam, incluindo ausência de `vigilancias_parte`/`participantes.documento` no banco de testes e expectativa de preço divergente; suíte não está verde.

- [x] 2026-09-08 — Histórico inicial e ampliação do histórico separados de novidades por `processo_movimentacoes.historica`; badges, filtros, painel, trava e linha do tempo usam a mesma classificação. Badge âmbar conta todos os processos sem monitoramento; [detalhes e validação](acervo-por-cliente.md#historico-e-novidades).

- [x] 2026-09-08 — Clientes do acervo em lista com divisórias, identificação e avisos à esquerda, métricas alinhadas e ação à direita; layout responsivo, sem espaço reservado para avisos ausentes; [detalhes](acervo-por-cliente.md).

- [x] 2026-09-07 — Acervo redesenhado com grade inicial de clientes na largura inteira, painel aberto somente após seleção e retorno à grade; busca e paginação dentro do cliente (15 processos, acesso além dos 200), filtros e página retomados ao selecionar novamente e cards com partes, identificação e movimentação expansível; [estado e validação](acervo-por-cliente.md).

- [x] 2026-09-07 — Cobertura da vigilância exibe preço unitário por varredura e tribunal/grau via PrecoMonitoramento::anotarCobertura, conforme o plano do usuário, sem multiplicação pela frequência mensal.

- [x] 2026-09-07 — Cadastro na busca compactado: documento novo usa o nome editável sem ficha duplicada, aviso repetido removido, espaçamentos menores e custo alinhado à contagem em card lateral compacto.

- [x] 2026-09-06 — Busca por CPF/CNPJ: a seleção de tribunais deixou de ser descartada a cada abertura do modal (`localStorage['processos:busca:tribunais-fora']`, guardando as exclusões) e o botão passou a dizer `Buscar em N tribunais · R$ X,XX`. O lote #591 saiu nos 17 tribunais com o usuário achando que marcara 2 — ver [`busca-por-documento.md`](busca-por-documento.md).

- [x] 2026-09-07 — Botão de entrada e modal por CNJ renomeados para “Buscar por número CNJ”, com identificação em card, título destacado, custo por verificação em card e ação explícita “Buscar e monitorar”.

- [x] 2026-09-07 — Busca por CPF/CNPJ compartilhada pelo painel e acervo: modal de 960 px, identificação lateral, tribunais em cards com seleção e preços, custo em card na coluna esquerda e ação no rodapé; celular em coluna única, seguindo Cobertura e limites.

- [x] 2026-09-06 — Restaurada largura do redesign (modal 960 px, lateral 240 px); textos de funcionamento e limites encurtados em processos/acervo e vigilância, mantendo ressalvas e regras de cobrança. Lateral sem rolagem própria.

- [x] 2026-09-06 — Corrigido 500 do modal causado por cache Blade gerado como root. Propriedade de `storage/framework/views` restaurada para `www-data`; executar cache de views com `docker exec --user www-data oficialdata-app-1 php artisan view:cache`. Renderização real como www-data e 7 testes de cobertura validados.

- [x] 2026-09-06 — Contexto da cobertura em coluna mais larga, tipografia de 14 px e espaçamentos compactos, sem rolagem própria. Somente o catálogo rola no desktop; celular mantém fluxo único.

- [x] 2026-09-06 — Redesign do modal de cobertura: painel lateral com total e limites, catálogo em cards com preços por grau, busca local por sigla/estado sem distinção de acentos, resultado vazio e rodapé fixo. Layout de uma coluna no celular, cores dos temas claro/escuro.

- [x] 2026-09-06 — Modal compartilhado de cobertura no painel, acervo e vigilância: título com hierarquia própria, contagem junto da lista, largura de 768 px no desktop, descrição e instâncias sem truncamento no celular e ressalva com borda âmbar. Build e compilação Blade concluídos; `CoberturaTribunaisTest`: 7 testes, 24 asserções.

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|
| ✅ `concluido` | [`acervo-por-cliente.md`](acervo-por-cliente.md) | Acervo em tela própria + leitura por cliente |
| ✅ `concluido` | [`busca-por-documento.md`](busca-por-documento.md) | Busca de processos por CPF/CNPJ |
| ⏳ `em-andamento` | [`eproc-direto.md`](eproc-direto.md) | TRF6, TJMG e TJRJ operacionais; RS/SC implementados, aguardando homologação |
| ✅ `concluido` | [`espera-fora-do-modal.md`](espera-fora-do-modal.md) | A espera sai do modal |
| ✅ `concluido` | [`linha-do-tempo.md`](linha-do-tempo.md) | Linha do tempo do processo (`/app/processos/{id}`) |
| 🟡 `em-andamento` | [`monitorar-a-partir-do-card.md`](monitorar-a-partir-do-card.md) | Botão "Monitorar" nos processos listados nos cards de consulta (processo e/ou vigilância, cobertura pelo `TribunalRouter`) |
| ✅ `concluido` | [`painel-precisa-de-voce.md`](painel-precisa-de-voce.md) | Painel `/app/processos` — "o que precisa de você" |
| ✅ `concluido` | [`estudo-cobertura-e-fila.md`](estudo-cobertura-e-fila.md) | Estudo de 2026-10-01: cobertura, busca (número/CPF/OAB), frescor, custo e fila por sistema |
| ⏳ `em-andamento` | [`fila-varredura.md`](fila-varredura.md) | Redesenho da fila da varredura (despacho por origem, vencimento espalhado, prioridade, medidor) |
| ⏸️ `pendente` | [`eproc-expansao-2026-10.md`](eproc-expansao-2026-10.md) | Spec para outro agente: eproc do TJAC, TJMS e TJSE (roteamento por número), TJTO a investigar |
| ⏸️ `pendente` | [`eproc-trf2.md`](eproc-trf2.md) | Spec para outro agente: eproc do TRF2 (JFRJ, JFES, 2º grau), campos sorteados, seção pelo número |

## Contexto

Feature pedida por sócio: avisar o cliente quando um processo dele se mexe. O produto atual já
monitora **regularidade** (certidões, situação cadastral) via `MonitoramentoAssinatura`; falta
monitorar **andamento processual**.

Decisão tomada em 2026-07-31, depois de medir as alternativas: **fonte única InfoSimples**, via
`tjsp_primeiro_grau` (e irmãs processuais). Ver [Alternativas descartadas](#alternativas-descartadas).

## Base de evidência — smokes pagos (2026-07-31)

Nove chamadas reais, R$ 1,80 no total, alvo `02558157000162` (Telefônica Brasil / Vivo — litigante
massivo, escolhido porque smoke que só produz "nada consta" não valida fonte de lista).

| # | chamada | resultado |
|---|---|---|
| 1 | `tjsp_primeiro_grau` pág. 1 | `200`, 25 processos, `paginas: 40` |
| 2 | idem pág. 40 | `200`, 25 processos — distribuições mais **antigas** (2018) |
| 3 | idem pág. 2 | `200`, 25 processos — **5 repetidos da pág. 1** |
| 4-5 | repetição das págs. 1 e 2, ~40 min depois | conjunto da pág. 1 **mudou**; da pág. 2 manteve-se, com ordem trocada |
| 6-8 | págs. 3, 4, 5 | bloco contíguo para medir cobertura real |
| 9 | pág. 1 com `processo=0041913-62.2006.8.26.0224` | `200`, 1 processo, `paginas: 1`, **ainda 5 movimentações** |

Corpus resultante: **70 processos distintos, 350 movimentações, 95 rótulos distintos.**
JSON cru preservado (`tjsp_p{1,2,40}.json`) — reler é grátis, repetir custa outra consulta.

O comando ganhou `--dump=` e `--pagina=` para isso (`ConsultaSmokeFonteCommand`): o sumário só
imprimia as *chaves* do 1º item, e coleção aninhada e ordem só se leem no cru.

## Contrato da fonte

`data[0]`: `pagina_atual`, `paginas`, `processos[]`, `site_receipt`.

Cada item de `processos[]` traz o núcleo identificador (`processo`, `classe`, `assunto`, `foro`,
`vara`, `juiz`, `distribuicao`, `valor_acao`, polos conforme a classe) mais as coleções aninhadas
`ultimas_movimentacoes`, `peticoes_diversas`, `incidentes`, `apensos`, `audiencias`,
`historico_classes`.

```json
"ultimas_movimentacoes": [
  {"data": "31/07/2026", "movimento": "Certidão de Publicação Expedida Relação: 0567/2026 Data da Publicação: 03/08/2026"},
  {"data": "30/07/2026", "movimento": "Remetido ao DJE Relação: 0567/2026 Teor do ato: Vistos. Cuida-se de embargos..."}
]
```

O texto carrega o **teor do ato**, não só o rótulo.

⚠️ `TjspPrimeiroGrauFonte::camposResumo()` **descarta `ultimas_movimentacoes` hoje** — decisão
explícita do MVP ("ninguém pediu andamento ainda"). É o primeiro ponto a mudar.

## Os três achados que definem o desenho

### 1. A janela é de exatamente 5 movimentações

Todos os processos vieram com 5. É teto fixo, não "as que houver". Não é problema de **acurácia** —
o conteúdo é exato, com data e teor — é de **profundidade**, e ela dói em dois momentos distintos.

**Momento 1 — primeira captura.** Só existem as 5 últimas, sempre. Quanto de história isso cobre,
medido em 147 processos com janela cheia:

| | span das 5 |
|---|---|
| mínimo | 0 dias |
| p10 | 6 dias |
| **mediana** | **72 dias** |
| p90 | 469 dias |
| máximo | 622 dias |

O histórico profundo **não existe nesta fonte**. Ele se acumula das nossas varreduras em diante —
com uma exceção valiosa, `peticoes_diversas` (ver "Coleções que já pagamos" abaixo).

**Momento 2 — entre varreduras.** Só se perde com mais de 5 movimentações entre duas checagens.
Máximo de movimentações num mesmo dia, por processo:

| no mesmo dia | processos |
|---|---|
| 1 | 16 |
| 2 | 87 |
| 3 | 41 |
| 4 | 2 |
| **5** | **1** |

**1 de 147 (0,7%)** chegou a 5 num único dia. Com varredura diária o risco de perda é ~1%, só nos
picos — e quando ocorre, é **detectado** (ver "Regra da lacuna").

**Por que a cadência diária é requisito, com número:**

| janela cobre menos de | processos |
|---|---|
| 1 dia | 1% |
| 3 dias | 5% |
| **7 dias** | **11%** |
| 30 dias | 38% |

Semanal perderia movimentação em 11% dos processos; mensal, em 38%. Diária é correção, não preço.

### 2. A relação não é ordenada por movimentação

Medido: ordenação por movimentação recente = `False`. A página 1 contém simultaneamente o processo
que mexeu **hoje** (posição 2) e 15 parados desde 24/09/2025. Processo que movimenta **não sobe** —
a chave de ordenação dele não mudou.

**Consequência:** ler só a página 1 vende falso negativo. É defeito de correção, não de custo.

### 3. A paginação é INSTÁVEL — o achado mais grave

5 dos 25 processos da página 2 **também aparecem na página 1**:

```
1003643-47.2024.8.26.0344   pos p1: 6   pos p2: 5
1005214-53.2024.8.26.0344   pos p1: 7   pos p2: 6
1505899-42.2020.8.26.0344   pos p1: 3   pos p2: 7
1505903-79.2020.8.26.0344   pos p1: 4   pos p2: 8
1508120-61.2021.8.26.0344   pos p1: 5   pos p2: 9
```

50 slots lidos → **45 processos distintos**.

Causa: empate massivo na chave de ordenação. 32 dos 50 registros compartilham exatamente
`24/09/2025 às 01:39 - Direcionada` (evento de redistribuição em massa), 15 compartilham
`18/07/2025 às 01:41`. Ordenação com empate e sem critério de desempate produz fronteira de página
não-determinística entre requisições.

**Quantificado (5 chamadas adicionais):**

| medição | resultado |
|---|---|
| duplicata entre páginas adjacentes | pág. 1 ∩ 2 = 5 · pág. 2 ∩ 3 = 3 · não-adjacentes = 0 |
| cobertura do bloco contíguo págs. 1-5 | 125 slots ⇒ **117 distintos — 6% de perda** |
| repetição da mesma página ~40 min depois | pág. 1 **trocou 5 dos 25**; pág. 2 manteve o conjunto e trocou a ordem |
| onde a troca ocorre | as 7 primeiras posições (chave única) vieram **idênticas**; as 5 substituições foram **todas** dentro do bloco empatado `24/09/2025 às 01:39` |

Ou seja: o prefixo de chave única é estável; **o bloco empatado embaralha**. A instabilidade é
localizada, não caótica — mas basta para produzir omissão.

**Consequências duras:**

- varrer as N páginas **não garante** enumerar todos os processos — duplicata é inofensiva
  (dedup por número), **omissão é silenciosa**;
- **não existe "página estável" por processo** — a ideia de varredura escalonada por página (varrer
  as quentes todo dia, as frias semanalmente) está **morta**;
- `paginas × 25` é estimativa superior, não contagem. A contagem real é a união dos números
  distintos vistos, e ela **converge** ao longo das varreduras — não fecha numa só.

Adicionalmente, a ordenação também não é monotônica entre páginas (`p1.max <= p2.min` = `False`),
embora a página 40 seja claramente a das distribuições mais antigas (2018). A hipótese de usar a
última página como detector barato de processo novo **não se sustenta**.

## Arquitetura

### Princípio

Monitora-se **documento**, não processo. O alvo da assinatura segue sendo participante/cliente —
que `MonitoramentoAssinatura` já suporta. Não nasce tipo de alvo novo. O processo é *resultado* do
monitoramento, não entrada dele.

Isso também é o que garante **completude**: a fonte enumera o acervo. Push de tribunal e cadastro
manual dependem de alguém lembrar de cadastrar — falso negativo silencioso.

### Dados

Duas tabelas novas, **dentro de migration existente** (regra do projeto: nunca criar migration nova).

**`processos`**
`user_id`, `participante_id`/`cliente_id`, `fonte_chave`, `numero_cnj`, `tribunal`, `grau`,
`classe`, `assunto`, `foro`, `vara`, `juiz`, `valor_acao`, `polos` jsonb, `distribuicao_em`,
`primeira_vez_em`, `ultima_vez_visto_em`, `ultima_verificacao_em`, `ativo`.
UNIQUE `(user_id, numero_cnj)`.

Sem `pagina_origem` — a página não é estável (achado 3).

`ultima_vez_visto_em` existe por causa da omissão silenciosa: processo não visto numa varredura
**não é excluído**, só fica com a data velha. Some por K varreduras seguidas ⇒ sinaliza (encerrado
ou omitido), nunca apaga.

**`processo_movimentacoes`**
`processo_id`, `data`, `texto`, `hash`, `tier`, `detectada_em`, `notificada_em`.
UNIQUE `(processo_id, data, hash)`.

Trade-off do hash: duas movimentações idênticas no mesmo dia colapsam em uma. Perda mínima, e a
idempotência é obrigatória — com paginação instável o mesmo processo aparece 2x na mesma varredura.

### Captura

`ultimas_movimentacoes` entra em `camposResumo()`. `ProcessarConsultaJob` e
`TjspProcessosFonteBase::params()` **já aceitam `pagina`** no alvo — o pipeline não muda.

`PersistenciaProcessos` extrai processos + movimentações do resultado normalizado.

#### Coleções que já pagamos e hoje descartamos

Medido no corpus (147 processos). Tudo isto vem **na mesma chamada de R$ 0,20** e é jogado fora
pelo `camposResumo()` atual:

| coleção | preenchimento | itens | conteúdo |
|---|---|---|---|
| **`peticoes_diversas`** | **147/147** | **7.735** | `{data, tipo}` — ~53 por processo |
| `historico_classes` | 12/147 | 29 | `{data, tipo, classe, area, motivo}` |
| `apensos` | 6/147 | 6 | vínculo entre processos |
| `audiencias` | 1/147 | 1 | `{data, audiencia, situacao, quantidade_pessoas}` |
| `incidentes` | 0/147 | 0 | — |

`peticoes_diversas` é o achado que compensa a rasura da janela de 5: é **histórico profundo,
datado, de graça**. A timeline nasce rasa em movimentações e rica em petições.

`audiencias` tem preenchimento baixo **nesta** carteira porque é quase toda execução fiscal —
numa carteira de litígio é o "quando" que o advogado mais quer. Capturar mesmo assim.

### Diff

`MovimentacaoDiffService`: recebe as 5 movimentações, insere as inéditas, devolve as novas.

- datas vêm `dd/mm/yyyy` ⇒ **`DataBr::parse`**, nunca `Carbon::parse` (lê como `m/d/Y` e vira falso
  positivo — ver memory `project-databr-parse-icone-painel`);
- **salvaguarda da janela de 5:** se as 5 vierem *todas* mais novas que a última conhecida,
  houve perda no meio. Marca o processo como `possivel_lacuna`.

⚠️ **Não existe remédio para a lacuna.** Medido: consultar por `processo` devolve 1 processo,
`paginas: 1` — e **ainda 5 movimentações**. A janela é do endpoint, não do modo de consulta. Não há
"consulta profunda" a oferecer. A lacuna só se **previne**, encurtando o intervalo: alvo que
lacunou entra em varredura diária compulsória, e a UI marca o buraco na timeline em vez de fingir
que a série é contínua.

### Varredura

Escalonamento por página está descartado (achado 3). O que sobra e é sólido: **varredura completa,
com frequência modulada pelo calor do ALVO** (não da página).

- alvo com movimentação recente ⇒ varredura diária
- alvo seco ⇒ backoff 1 → 2 → 4 dias, **teto 4**

Teto 4 e não 7 porque um processo dormente pode acordar e queimar as 5 vagas em 2 dias.

Cobertura converge entre varreduras: um processo omitido hoje reaparece amanhã, porque a omissão
vem do embaralhamento do bloco empatado e não de um ponto cego fixo. A **fonte de verdade é a união
acumulada** de números distintos, que só cresce — nunca uma varredura isolada. Isso precisa estar
escrito no termo: a garantia é de convergência, não de completude instantânea.

Custo por varredura = R$ 0,20 × `paginas`.

### Modo processo-a-processo (carteira grande)

Medido: `processo=NNN` devolve 1 processo, `paginas: 1`, mesmo preço R$ 0,20.

Para carteira grande isso vira o modo **melhor**, não só o mais barato: R$ 0,20 por processo
selecionado, **sem paginação e portanto sem omissão** — cobertura garantida nos que importam.

> Carteira de 1.000 processos: varredura completa custa R$ 8,00/dia e entrega ~94% por passada.
> Vinte processos selecionados custam R$ 4,00/dia e entregam 100% deles.

A UI oferece os dois: "monitorar a carteira toda" (convergente) ou "monitorar estes N processos"
(exato). Cliente de 1 página não vê essa escolha — para ele a varredura já é exata.

### Cobertura — não é nacional

Contado no catálogo (`docs/infosimples.md`): **41 endpoints de processo**, só o TSE restrito.

| segmento | cobertura |
|---|---|
| **Trabalho** | 22 de 24 TRTs — faltam TRT3 (MG) e TRT23 (MT) |
| **Federal** | 5 de 6 TRFs — ⚠️ **TRF4 não existe** (RS/SC/PR) |
| **Estadual** | **7 de 27** — SP, RJ, MG, RS, PR, SC, BA |
| **Superiores** | **nenhum** — STJ só tem certidão negativa; STF e TST, nada |

Os 7 estaduais são os de maior litigância do país, mas 20 estados ficam de fora — e não é questão
de implementar: **não existem no catálogo da InfoSimples**.

**Consequências obrigatórias:**

1. **Nunca anunciar "cobertura nacional".** Página de cobertura honesta, com a lista.
2. **Checar cobertura antes de cobrar.** O número CNJ diz o tribunal (`J.TR`); o `TribunalRouter`
   responde "monitoramos" ou "ainda não". Cobrar R$ 15/mês por processo que não se consegue
   consultar é o pior defeito possível do produto.
3. **DJEN (fase 2) é o que fecha o nacional.** É alimentado por todos os tribunais. Não cobre toda
   movimentação, mas cobre o tier CRÍTICO — o prazo — em qualquer lugar do país. Esse passou a ser
   o argumento mais forte pró-DJEN, acima do custo.

Expansão de tribunais é **trabalho separado, de outro agente** — spec e divisão de
responsabilidade em [`expansao-tribunais.md`](expansao-tribunais.md).

> 🔴 **A tabela acima descreve o CATÁLOGO PAGO, e ele deixou de ser o único caminho em 2026-09-01.**
> O TJSP passou a ser lido DIRETO do portal público, por R$ 0,00, nos **dois graus**, entregando
> **mais** que o endpoint pago (105 movimentações contra 5, com o teor dos atos), e o TJAL entrou
> como cobertura NOVA — Alagoas não existe no catálogo da InfoSimples. É a execução do "a alavanca
> é a FONTE, não a etiqueta" da §Cobrança, pelo caminho da raspagem própria.
>
> | | grátis | InfoSimples |
> |---|---|---|
> | TJSP 1º grau (`cpopg`) | ✅ R$ 0,00 | R$ 0,20 |
> | TJSP 2º grau (`cposg`) | ✅ R$ 0,00 | R$ 0,20 |
> | acervo do eproc (`4xxxxxx`, 34% dos ativos) | ✅ ~R$ 0,01 | **`612`, nada, cobra** |
> | segredo de justiça (21%) | parede declarada | **registro vazio, `200`, cobra** |
> | busca por CPF/CNPJ da parte | ✅ 1º grau (2º grau não indexa) | ✅ |
>
> Censo de 99 processos reais, arquitetura, as armadilhas e as próximas famílias (PJe, eproc,
> Projudi) em [`esaj-direto.md`](esaj-direto.md). Para conferir uma consulta sem gastar nada:
> `php artisan esaj:smoke <numero>`.

### Cobrança

**Redefinido em 2026-08-18: R$ 0,60 por VERIFICAÇÃO de processo.** Preço único, sem faixa de
volume. Fonte única: `PrecoMonitoramento` + `config/monitoramento_processos.php` (config, e não
constante, porque o preço é hipótese comercial até haver cliente pagante — ajustar não deve exigir
deploy).

🔴 **Preço por USUÁRIO virou escada FIXA por plano em 2026-08-22 — o parágrafo acima descreve só o
preço de TABELA, que sobrou como referência.** 3ª aplicação do mesmo padrão de `margem_onr_pct`
(repasse ONR) e `preco_avulsa_infosimples` (InfoSimples avulsa): a capability
`preco_varredura_processo` (lida por `EntitlementService::precoVarreduraProcesso` e
`PrecoMonitoramento::porVarreduraDe`) SUBSTITUI o `desconto_pct` do tier nesta cobrança, não soma
com ele. MESMA escada da InfoSimples avulsa, por `codigo`:

| `codigo` | nome exibido | preço/varredura |
|---|---|---|
| `enterprise` | Corporativo | R$ 0,40 |
| `corporativo` | Escritório | R$ 0,60 |
| `escritorio` | Equipe | R$ 0,80 |
| `profissional` / `essencial` / `free` | Pro / Essencial / Gratuito | R$ 1,00 |

Custo real segue R$ 0,20/varredura — margem de 50% a 80% em todo degrau. `Processo::PRECO_VARREDURA`
e `porVarredura()` (config `por_varredura`, R$ 0,60) continuam existindo, mas só como preço de
TABELA/referência — não são mais o valor debitado. Editável em `/app/admin/planos` (campo "Preço
varredura processo").

> 🔴 **A unidade mudou de MÊS para VERIFICAÇÃO.** Até 2026-08-17 vigorava mensalidade regressiva de
> R$ 15 / 14 / 13 / 12 por processo/mês, cobrada por ciclo em `cobrado_ate`. Quem ler doc, código ou
> teste antigo vai encontrar "ciclo", "mês pago" e "faixa de volume" — nada disso existe mais no
> monitoramento de processo. A **vigilância da parte continua mensal**, mas com o valor definido
> pela CADÊNCIA desde 2026-08-18 (R$ 7 todo dia · R$ 3 a cada 3 dias · R$ 2 por semana · R$ 1 por
> mês) — e é por isso que `CobrancaMonitoramento` tem dois regimes na mesma classe.

**Por que a unidade mudou.** A mensalidade não era comparável com número nenhum em tela e obrigava
o cliente a apostar um mês inteiro para descobrir o preço. Cobrar por verificação diz o que o
produto faz — uma consulta paga ao tribunal — e cadência mais lenta custa menos de verdade.
**Unidade confirmada em 2026-08-19**, com o benchmark corrigido abaixo.

🔴 **CORREÇÃO 2026-08-19.** Este parágrafo dizia "o concorrente cobra R$ 0,80 por processo
verificado, ficamos 25% abaixo". Errado: o R$ 0,80 sai da tabela de API da **Judit**, na linha
*Monitoramento Processual*, cuja unidade é **por processo, POR MÊS, com atualização diária inclusa**
(R$ 1,50 no compromisso de R$ 1 mil/mês · R$ 0,68 no de R$ 20 mil · R$ 0,45 no de R$ 35 mil).
Na mesma unidade, por processo/mês no ritmo diário (21 dias úteis):

| | R$/processo/mês |
|---|---|
| **nós** (R$ 0,60/verificação) | **R$ 12,60** — R$ 9,45 no plano de topo |
| Escavador (varejo: 3 / 10 / 20 processos por R$ 9,90 / 29,90 / 49,90) | R$ 2,50 – 3,30 |
| Judit plataforma (R$ 39,90 / 89,90 / 249,90 por 8 / 20 / 59) | R$ 4,24 – 4,99 |
| Judit API (atacado) | R$ 0,45 – 1,50 |
| Jusfy (R$ 47 – 227/mês, ilimitado) | tende a zero |

Não estamos abaixo do mercado: estamos ~4x acima do varejo e ~15x acima do atacado no diário. Só a
cadência semanal (R$ 1,35 – 1,80/mês) fica competitiva.

⚠️ **A alavanca é a FONTE, não a etiqueta.** A Judit revende consulta por R$ 0,07–0,25 e a nossa
custa R$ 0,20 (InfoSimples): quem cobra R$ 2/processo/mês tem raspagem própria ou lê o DataJud/DJEN
do CNJ, que é público, com custo marginal perto de zero. Baixar o preço sem trocar a origem do dado
é vender abaixo do custo.

**Margem.** Custo real: R$ 0,20 por chamada ao provedor.

| cenário | recebe | custa | margem |
|---|---|---|---|
| 1 processo, 1 chamada (pior caso) | R$ 0,60 | R$ 0,20 | **66%** |
| 25 processos da mesma parte, 1 chamada | R$ 15,00 | R$ 0,20 | 98% |

O agrupamento (`VarreduraProcessos`: uma consulta por documento cobre até 25 processos da mesma
parte) deixou de ser aposta e virou margem limpa — antes o desconto de volume era uma **aposta** na
correlação entre carteira grande e carteira concentrada, e o piso de R$ 12 existia para sobreviver
ao pior caso. Com preço por verificação não há pior caso: a unidade cobrada acompanha a unidade
consumida.

Regras de implementação:

- **Cobrança e varredura são a mesma lista.** `VarrerProcessosMonitoradosCommand` seleciona os
  vencidos, cobra cada um e varre só quem pagou. O passe separado que cobrava o ciclo mensal de até
  500 processos por tick não existe mais — cobrar quem não vai ser consultado nesta rodada é debitar
  por serviço não prestado.
- **Só `COBRADO` autoriza chamar o tribunal.** `cobrarProcesso` devolve também `AGENDADA`,
  `SEM_SALDO`, `SEM_COBERTURA` e `INATIVO`, e nenhum deles libera consulta. No modelo mensal
  `VIGENTE` liberava, porque a consulta já estava paga; hoje não existe consulta paga adiantada.
- **A reserva é `proxima_varredura_em`, não `cobrado_ate`.** Quem cobra grava a data 15 minutos à
  frente ANTES de debitar; o concorrente encontra a reserva e devolve `AGENDADA` sem cobrar de
  novo. É isso que mantém job imediato × scheduler idempotentes. ⚠️ A coluna `processos.cobrado_ate`
  ficou **sem uso** — não é lida nem escrita (segue viva para `vigilancias_parte`).
- **Estorno automático quando a verificação cobrada não entrega.** `VarreduraProcessos::estornar()`
  devolve o valor nos dois desfechos sem nenhuma resposta do tribunal: fonte fora do ar e
  `respostas === 0`. Tipo de lançamento `monitoramento_processo_refund`, grupo `processos` no
  extrato. Resposta parcial **não** estorna — o alvo que não veio na paginação tem o fallback por
  número, e grupo que recebeu dados foi atendido. No modelo mensal esse risco não existia: a
  mensalidade absorvia a tentativa perdida e ainda compensava esticando `cobrado_ate` em um dia.
- **Processo vindo da busca por documento não é cobrado na ativação.** `VarrerProcessosJob` faz a
  partição ANTES da cobrança: quem já tem linha de base não será consultado, logo não paga. Antes a
  ordem era a inversa (cobrava todos, depois decidia quem consultar), o que abria o mês que o
  processo ia consumir — com preço por verificação, seria débito por consulta que nunca acontece.
- **Gate de saldo na ativação é UMA verificação**, não a projeção do mês: exigir 30 adiantadas
  recusaria quem tem saldo para começar, e o produto pausa sozinho, sem dívida, se o saldo acabar
  depois.
- **O desconto do plano de assinatura multiplica o preço** *(2026-08-17)*. A capability
  `desconto_pct` do tier (0 / 0 / 5 / 12 / 18 / 25 na escada free → enterprise) incide sobre o
  unitário: Enterprise paga 0,60 × 0,75 = **R$ 0,45** por verificação. `porVarreduraDe()` já devolve
  com desconto; `porVarredura()` é a tabela crua, usada só para exibir.
  🔴 **Varredura só em DIA ÚTIL** *(2026-08-19)*. `App\Support\Monitoramento\CalendarioForense`
  empurra `proxima_varredura_em` que cair em sábado, domingo ou feriado nacional para o próximo dia
  útil (empurra, nunca pula). O tribunal não distribui e o DJE não publica nesses dias, então a
  verificação devolveria a resposta do dia anterior — e aqui a cobrança é POR VERIFICAÇÃO, então
  quem pagava por ela era o cliente: o ritmo diário caiu de ~R$ 18,00 para ~R$ 12,60/mês. Desligável
  por `MONITORAMENTO_SO_DIA_UTIL=false`; feriado local entra em `MONITORAMENTO_FERIADOS_EXTRA`.
  Recesso forense (art. 220 CPC) **não** entra: prazo não corre, mas distribuição acontece.

  🔴 **A vigilância da parte NÃO desconta** *(desde 2026-08-18)*. Com a tabela por cadência
  (R$ 7/3/2/1) a margem virou ~R$ 1,00/mês por assinatura: os 25% do tier de topo levariam a diária
  a R$ 5,25 contra custo real de R$ 6,00. `cobrarVigilancia` debita `preco_mensal` limpo — a coluna
  guarda o preço cravado na compra, e quem troca de ritmo usa `alterarCadencia`, que reescreve o
  valor sem refazer o ciclo já pago.

#### O período virou preço — duas consequências

⚠️ **A cadência adaptativa passou a decidir a fatura.** No modo automático o motor afrouxa
1 → 2 → 4 dias quando nada se move (`MonitorarProcessoService::agendarProxima`). Enquanto o preço
era mensal, essa economia ficava com a casa e a conta do cliente não mudava. Agora vai para o
cliente: um processo dormente cai sozinho de ~R$ 18 para ~R$ 4,50 no mês.

Isso é bom para os dois lados, mas significa que **quem escolhe quantas cobranças acontecem é o
motor**. Daí a regra dura de UI: nenhuma tela promete valor mensal fechado. Toda projeção é marcada
`≈` e "no ritmo atual", e `PrecoMonitoramento` batiza os métodos com `Estimado` para não deixar
dúvida sobre o que é número certo (`porVarreduraDe`) e o que é estimativa (`mensalEstimadoDe`,
`mensalEstimadoPorProcesso`).

⚠️ **O argumento de `Processo::PERIODOS` inverteu.** Quinzenal (25% de risco) e mensal (38%) foram
removidos em 2026-07-31 com o argumento "o preço é o mesmo em qualquer período, então intervalo
longo troca risco por NADA". Esse argumento morreu — semanal custa 1/7 do diário. **A remoção
continua de pé pelo outro motivo**, que nunca dependeu do preço: o dano não é proporcional ao
percentual; o cliente não sente "38%", sente uma intimação perdida. Com desconto real por trás, a
opção seria pior que antes, porque ganharia cara de boa ideia.

Pela mesma razão o `<details>` do modal de período mudou de lado: dizia "intervalo maior **não**
reduz o preço" e agora diz que reduz — esconder isso seria vender caro por omissão —, mas anuncia a
economia e o risco no mesmo fôlego, senão vira cupom para perder prazo.

**Instrumentar desde o dia 1:** chamadas por processo por mês. É o número que diz quanto o
agrupamento está de fato rendendo, e aparece na primeira semana de uso real.

A unidade de CUSTO continua sendo o alvo consultado, não o processo:

```
custo = R$ 0,20 × alvos consultados × dias  →  R$ 6,00/mês por alvo checado diariamente
```

Um "alvo" é uma parte (traz até 25 processos) **ou** um processo avulso. Carteira concentrada dilui
(Vivo: 1.000 processos em 40 alvos ⇒ R$ 0,24/processo); carteira fragmentada não (50 processos de 30
clientes ⇒ 30 alvos ⇒ R$ 3,60/processo). Com o preço por verificação essa dispersão deixou de ser
risco de margem — ela é repassada, porque o cliente com carteira fragmentada consome mais
verificações.

Duas alavancas seguem reduzindo o custo:

1. **Agrupar por parte automaticamente.** O usuário pensa em processos; o motor escolhe a chamada
   mais barata que os cobre. 50 processos de 30 partes ⇒ 30 chamadas, não 50.
2. **Cadência adaptativa.** Só 5% dos processos têm janela menor que 3 dias. Quente diário, frio a
   cada 3 dias. ⚠️ Esta agora reduz também a RECEITA — ver acima.

⚠️ O benchmark externo foi levantado em 2026-08-19 (Judit, Escavador, Jusfy, Judit plataforma) e
está na §Cobrança. Ele mede PREÇO DE TABELA publicado, não o que um escritório real paga; e as
páginas do Escavador e do comparativo do TrackJud responderam 403, então aqueles números vieram de
resultado de busca, não da fonte. Confirmar antes de virar argumento comercial.

### Alerta

Detector `processo_movimentado` no `AlertaCentralService`. Classificação em 3 tiers — spec completa
em **[`filtro-movimentacoes.md`](filtro-movimentacoes.md)**.

- e-mail imediato só para tier CRÍTICO
- RELEVANTE entra no digest diário e no `ResumoSemanalService`
- RUÍDO nunca notifica, só aparece na timeline

Disparo sempre **depois** do `DB::transaction` retornar e em try/catch próprio (memory
`project-emails-transacionais`).

#### Gate de cobertura — só processo assinado gera aviso

**Regra dura (2026-08-06): `PersistenciaProcessos::gravar()` não notifica processo com
`monitorado = false`.** Vale para os três caminhos que persistem acervo — varredura do
monitoramento, vigilância da parte e consulta avulsa à la carte.

Existe porque **a chamada é por PARTE e a resposta traz até 25 processos dela**. Um processo pago
arrasta os irmãos da mesma parte no mesmo tribunal pelo mesmo preço, e sem o gate todos eles
notificavam. Medido em produção antes do fix: **5 dos 8 alertas de monitoramento já emitidos eram
de processo sem assinatura** — 62% do canal era ruído que ninguém comprou. Caso que abriu a
investigação: `1044270-58.2025.8.26.0506` (`monitorado = false`, `cobrado_ate` nulo) mandou "Dados
do processo mudaram" na varredura das 6h porque um irmão do cliente 423 estava monitorado.

O que o gate NÃO faz: parar de gravar. O dado já foi pago naquela resposta, é o acervo do usuário e
continua aparecendo na tela com o destaque de novidade (que compara `detectada_em` com
`processos.visto_em`, a leitura do usuário — nunca com `notificada_em`, o aviso do robô). O gate
corta o **aviso ativo**, que é a única coisa que a assinatura vende.

Processo sem assinatura tem a fila de pendência **drenada** (`silenciar()`), não deixada aberta:
pendência é reavaliada em toda captura, então a fila cresceria para sempre — e o dia em que o
usuário assinasse, a primeira varredura despejaria o histórico inteiro como alerta. É o mesmo
despejo que a linha de base evita.

#### Trava comercial — o produto é UM processo

**Regra dura (2026-08-06): em processo sem assinatura, movimentação e alteração que chegaram DEPOIS
da descoberta não têm o teor exibido.** O gate acima cortou o e-mail; esta trava corta a tela.

Sem ela o dado de carona competia com a coisa vendida: quem assina 3 processos lia a movimentação
dos 29 que vêm no mesmo pacote e não tinha motivo para assinar o resto. Medido no acervo de
produção: **82 processos, 3 pagos, 79 não** — e 3 dos não pagos já haviam recebido 12 movimentações
de graça.

A fronteira é a DESCOBERTA, não a assinatura: o que veio na busca continua aberto (o usuário pagou
por aquela chamada); o que chega por varredura é o que a assinatura vende.

- **Fonte única da regra:** `ProcessoMovimentacao::aposDescoberta()` (por objeto, para a trilha) e
  `scopeAposDescoberta()` (SQL correlacionado, para os contadores da listagem). Mudança tem de tocar
  as duas.
- **Tolerância de 5 minutos** (`TOLERANCIA_DESCOBERTA_MINUTOS`): `gravarUm()` estampa
  `primeira_vez_em = now()` antes de percorrer as movimentações, e cada uma chama `now()` de novo —
  um `>` cru marcaria a linha de base inteira como novidade posterior. A captura seguinte é diária
  no mínimo, então não há falso negativo.
- **RUÍDO não trava.** A oferta não pode prometer "Remetidos os Autos para o Cartório Distribuidor".
- **O que fica grátis:** existência do processo, classe, vara, foro, juiz, partes e tudo que veio na
  descoberta. É a vitrine, e é ela que faz o usuário descobrir o que vale assinar. Esconder o acervo
  foi considerado e descartado: não economiza nada (o dado já veio pago) e mata o gancho de venda.

**Onde a trava aparece:**

| Superfície | O que faz |
|---|---|
| Linha do tempo | Um cartão só (`tipo = travado`), datado no ATO mais recente, com a contagem, a existência de prazo (nunca a data) e o botão. Absorve a ressalva da carona e **suprime a trava** — dois cards vermelhos com dois botões para a mesma compra era ruído auto-infligido. |
| Rodapé da linha do acervo | A oferta **ocupa o lugar** de "Última movimentação". Renderizar `$ultima` ali anulava a trava inteira: cadeado no cabeçalho e o teor do ato dois centímetros abaixo. |
| Badge da linha | `travadas_count` (vermelho `#b91c1c`), **no lugar** de "N novas" — os dois contariam o mesmo fato com palavras diferentes. Não zera na visita, só na assinatura. |
| Grupo do cliente | Conta PROCESSOS sem acompanhamento, não movimentações: a assinatura é por processo. |
| Banner do acervo | `totaisTopo['travados']` + atalho para o recorte `?filtro=travados`. |

**Atalho de assinatura em lote:** o banner leva ao recorte e o JS **pré-marca** os checkboxes
(`data-travadas` na própria linha, contado na mesma query). A barra do rodapé que já existia mostra
o total ao vivo com o preço da faixa resultante, o usuário desmarca e confirma. Nunca assina direto:
dois cliques virando R$ 180/mês recorrentes é a receita do estorno.

`data-filtro` é renderizado pelo SERVIDOR (não `window.location.search`): na navegação SPA o init da
página pode rodar antes do `pushState`, e a seleção chegaria vazia justamente na vez em que o usuário
clicou na oferta.

⚠️ **Dois contadores foram consertados junto**, porque o dreno do gate preenche `notificada_em` em
todo processo sem assinatura e os dois liam essa coluna: o filtro `movimentados` ("Com novidade")
ficava vazio e `totaisTopo['nao_vistas']` caía para perto de zero. Ambos agora medem contra
`visto_em`. **Não voltar a usar `notificada_em` como proxy de "novo".**

⚠️ **Emoji não serve de ícone aqui.** O `🔒` dos badges saiu como tofu (□) no render de verificação —
é SVG inline. Ver memory `feedback-renderizar-antes-de-entregar-ui`.

#### Carona ≠ cobertura

Processo sem assinatura que cai na chamada de um irmão monitorado é **lido de carona**:
`ultima_verificacao_em` avança, movimentação nova entra, a trilha continua andando. Na tela isso é
indistinguível de cobertura — e não é: a leitura morre no dia em que o irmão deixar de ser
monitorado, sem aviso nenhum.

`Processo::lidoDeCarona()` responde isso, e a tela declara em dois lugares: a trava da linha do
tempo vira **"Daqui em diante é carona, não cobertura"** (badge `Sem alerta próprio`) e o rodapé da
trilha para de afirmar "nada foi acrescentado depois dessa data", que é falso na carona. Mesma
regra de honestidade do `apensosDescobertos()`.

`Processo::chaveDeVarredura()` é a fonte ÚNICA do agrupamento — `(usuário, parte, tribunal, grau)`.
`VarreduraProcessos::agrupar()` monta os lotes por ela e `lidoDeCarona()` a usa para saber quem
mais entra na mesma chamada; duas cópias divergiriam e a divergência apareceria como cobertura
falsa. **`grau` entrou na chave em 2026-08-06**: a Fonte é escolhida por `grausAtendidos()` e tem
slug fixo (`tribunal/tjsp/primeiro-grau`), então num grupo misto o grau do primeiro processo
escolhia a fonte de todos — o de 2º grau nunca vinha na resposta, caía no fallback por número e era
reconsultado no acervo ERRADO. Uma chamada paga por varredura que não podia achar nada, para
sempre, num processo cuja cobertura o cliente pagou.

#### Gatilho e conteúdo são independentes

Decisão de 2026-07-31, depois de considerar e descartar "notificar sempre as 5 últimas":

- **gatilho = diff.** Só notifica quando aparece movimentação inédita.
- **conteúdo = as 5, com as novas destacadas.** Custo zero (já vêm na resposta) e o advogado lê a
  nova em contexto sem abrir nada.

Notificar sempre as 5 quebra porque a mediana do span é **72 dias**: processo parado mandaria as
mesmas 5 todo dia, 30 e-mails idênticos por mês. Canal silenciado é prazo perdido — a regra
destruiria o sinal que pretende entregar.

A promessa ao usuário ("mostramos sempre as 5 últimas") continua verdadeira: ela vale para a **tela**.
O lugar do "sempre disponível" é a timeline, não a caixa de entrada.

Granularidade: **um e-mail por cliente por dia**, agrupando os processos que se moveram — nunca um
e-mail por processo.

#### Regra da lacuna

O aviso de possível perda dispara **apenas quando as 5 são inéditas**, nunca em diff parcial:

| das 5, quantas são novas | âncora com o conhecido | avisa? |
|---|---|---|
| 1 a 4 | ≥1 movimentação já conhecida | **não** — continuidade provada |
| 5 | nenhuma | **sim** — pode ter caído uma 6ª pela janela |

Diff parcial prova continuidade; avisar ali seria alarme falso em toda notificação, o mesmo erro de
"sempre mandar as 5". Medido: dispara em ~1% dos processos com cadência diária — raro, logo crível.

⚠️ **Primeira captura não é lacuna.** As 5 são inéditas por definição; é linha de base. Mensagem
distinta, exibida uma vez ("o histórico anterior não é fornecido por esta fonte").

O buraco é **datável** — entre a última movimentação conhecida e a mais antiga das 5 novas:

> ⚠️ Pode ter havido movimentação entre **12/07** e **29/07** que não conseguimos listar — esta
> fonte devolve apenas as 5 últimas.

Fica marcado na timeline também, não só no e-mail. Buraco declarado permanece declarado.

### UI

`/app/processos` com listagem e timeline por processo. Bloco no dossiê do participante. Item na
sidebar CONSULTAS + `PaletteRegistry` com o mesmo gate.

Badge explícito de **monitoramento PAUSADO** quando o saldo acaba, com aviso antes da pausa —
pausa silenciosa em produto de prazo é o risco jurídico do negócio. Termo deixando claro que o
serviço é auxiliar e não substitui o diário oficial.

#### A linha do acervo — reforma de 2026-08-06

**A faixa rotulada de 6 colunas morreu. Não recriar.** Ela dava nome a cada dado e alinhava tudo numa
grade, mas as medições do acervo real condenaram 4 das 6 colunas:

| Coluna | Medição | Destino |
|---|---|---|
| `Tribunal` | **1 valor distinto em 82 processos** (100% `8.26`) | removida — já está dentro do número CNJ ao lado |
| `Área` | 98% `Cível` | só quando o **filtro por área está ativo** |
| `Verificado em` | mesmo timestamp em toda linha (varredura roda em lote) | uma linha no topo; na linha, só quando **diverge** |
| `Movimentações` | número sem função decisória | removida |
| `Foro / vara` + `Parte` | variam de verdade | viraram **linha de texto** |

Custavam ~35% da altura da linha para dizer o que era igual em tudo; com ~200px × 25, a página tinha
5.000px de rolagem. **Regra: rótulo só se paga quando o valor varia.**

Tentativa descartada para a área: "mostrar quando o acervo tem mais de uma". O acervo medido tem 2
áreas distintas mas 98% de um valor só, então a regra reimprimia `Cível` em 24 das 25 linhas — a
coluna morta voltando por outra porta.

**O PRAZO subiu para o cabeçalho da linha**, antes de qualquer outro badge. Era a informação mais
cara do produto morando no rodapé cinza: 60 dos 82 processos têm prazo, e um deles anunciava
"Prazo a partir de 05/08" no dia 06 — prazo correndo sussurrando. Dois estados: `Prazo desde`
(vermelho `#b91c1c`, já corre) e `Prazo em` (âmbar `#b45309`, futuro).

⚠️ **O badge de prazo tem JANELA: `AgendaPrazos::DIAS_ATRAS`.** `max(prazo_inicio_em)` devolve o mais
recente conhecido, que pode ser de meses atrás — e prazo processual dura 5 a 15 dias. Sem a janela a
tela mostrava "PRAZO DESDE 08/06" em vermelho no dia 06/08: alarme sobre algo encerrado há dois
meses, que é a fadiga que faz o usuário parar de ler os badges vermelhos que importam. **Reusar a
constante da agenda, nunca um número próprio** — duas definições fariam as telas discordarem sobre o
que está em curso.

⚠️ **Prazo nunca aparece em processo TRAVADO:** a data do prazo é exatamente o que a trava comercial
esconde.

Outras três correções da mesma reforma:

- **Última movimentação virou uma LINHA** (data · ponto do tier · texto), sem faixa cinza nem rótulo.
  O bloco com fundo próprio fazia cada processo parecer DOIS itens — 25 linhas viravam 50 blocos
  visuais. O badge de prazo que vinha por aqui saiu: com o prazo no cabeçalho, ele imprimia a mesma
  data duas vezes na mesma linha.
- **Ordenação explícita** (`?ordem=`): `utilidade` (padrão, o que a tela sempre fez) · `prazo` ·
  `movimentacao` · `valor`. A ordem por utilidade era invisível E inegociável. Valor forjado degrada
  para o padrão. `NULLS LAST` explícito nas duas ordenações por subquery — no PostgreSQL o default de
  `DESC` é `NULLS FIRST`, e sem isso a ordenação por prazo encheria a primeira página de processos
  sem prazo. Desempate final por `id` em TODA ordenação: sem chave estável, duas páginas do mesmo
  filtro repetem ou perdem linhas.
- **Densidade `compacto`/`detalhado`**, lembrada na **sessão** (`processos.densidade`). Sessão e não
  query string: é preferência do usuário, não recorte do conteúdo — carregar `densidade=` em todo
  link sujaria paginação e histórico do SPA, e bastaria um link sem o parâmetro para a lista voltar
  sozinha ao outro modo.
- **Peso das ações:** `Parar de monitorar` é destrutivo e ocupava a mesma posição de destaque em que
  as outras linhas põem o botão escuro de assinar. Continua no mesmo lugar (mover machucaria a
  descoberta) mas em corpo menor e cinza claro.

⚠️ `prazosPorProcesso()` usa `get()` + `mapWithKeys`, **nunca `pluck('prazo', 'processo_id')`**: o
`pluck` do query builder reescreve o `select` com as duas colunas pedidas e descarta o
`max(prazo_inicio_em) as prazo` do `selectRaw` — a coleção voltava vazia e o badge simplesmente não
aparecia, sem erro nenhum.

⚠️ **Texto de badge e frase testável numa expressão só.** Rótulo e data em duas linhas de blade
herdam o newline da indentação no meio da frase: `Prazo em 11/08/2026` deixa de existir como string
contígua, atrapalha leitor de tela e some do Ctrl+F. Aconteceu duas vezes nesta feature.

#### Parar de monitorar (modal, 2026-08-03)

Era um `confirm()` nativo ("Parar de monitorar este processo? O histórico já coletado continua
disponível.") e errava as três coisas que decidem o clique:

1. **não dizia QUAL processo** — numa listagem de 25 linhas, "este processo" é indistinguível entre
   a linha certa e a de cima, e o erro só aparece semanas depois, como silêncio;
2. **respondia o medo errado** — quem para um monitoramento arrisca a movimentação FUTURA, não a
   passada; garantir o histórico não é a informação que falta;
3. **não falava de dinheiro** — quanto este processo vinha custando, e o que exatamente para de ser
   cobrado.

O modal (`resources/views/autenticado/processos/_modal-parar-monitoramento.blade.php`, incluído
pelo painel, pelo acervo e pelo detalhe — o detalhe não pode incluir `_modais`, que exige variáveis
do acervo) mostra, nesta ordem: identidade do processo → o que PARA (âmbar) → o que FICA →
vigilância da parte, se houver → cobrança, colada nos botões. O botão sólido é **Manter
monitorado**: em produto de prazo, o peso visual vai para o clique que continua protegendo.

⚠️ **Duas seções do modal morreram em 2026-08-18** com o preço por verificação: a perda de faixa de
volume (não há faixa — tirar um processo não encarece os outros) e o aviso de ciclo já pago (não há
ciclo — parar interrompe a cobrança na hora, sem resíduo). O elemento `#parar-faixa` segue no blade
escondido pelo JS, para não quebrar quem tiver HTML em cache.

Os números vêm todos de `GET /app/processos/{id}/desmonitorar/previa`
(`ProcessosController::previaDesmonitorar`) — leitura pura de banco, sem custo, pela mesma regra do
precheck do clearance. Nada disso existe no DOM da linha clicada: o ritmo de verificação e o gasto
estimado deste processo (`frequencia_dias`, `preco_varredura`, `mensal_estimado`) só existem no
servidor. Prévia que falha cai no `confirm()` antigo — a prévia é conveniência, e ninguém pode ficar
preso pagando por um processo que não quer mais.

**O que `desativar()` garante** (`PararMonitoramentoTest`): `monitorado = false`,
`proxima_varredura_em = null`, `monitoramento_pausado_motivo = 'manual'`. Com isso o scheduler não
o alcança (`vencidos()` filtra `monitorado`), o `VarrerProcessosJob` o descarta e
`CobrancaMonitoramento::cobrarProcesso` devolve `INATIVO` mesmo se chamado direto. O acervo fica.

⚠️ A promessa do modal sobre religar MUDOU em 2026-08-18. Era "o ciclo já pago vale até tal dia,
religar não cobra de novo"; hoje é mais simples e mais honesta: **religar não cobra nada por si**, e
a próxima cobrança acontece na próxima verificação de verdade.

## Alternativas descartadas

| fonte | por que não |
|---|---|
| **DataJud (CNJ)** | Tem todas as movimentações e é grátis, mas a carga é em lote e irregular. Medido em 2026-07-31: TJSP e TRF4 5 dias de atraso, TJRS/TJRJ 6, TJMS 8, **TRT2 15**. Sem partes, sem teor. Serve para histórico, não para alerta. |
| **MNI (webservice oficial)** | `consultarProcesso` é o jeito "certo", mas 4 endpoints probados devolveram 404 / 302 / 403 / timeout. Exige convênio e credencial por tribunal. Projeto de integração institucional, não de produto. |
| **DJEN / API Comunica** | Grátis, mesmo dia, tem partes e teor, é a fonte legal do prazo. Mas publica só **comunicação** (citação/intimação) — não publica juntada, conclusos, despacho interno. E o host de produção é geobloqueado do VPS atual (Hetzner/Nuremberg): `403 blocked access from your country`. **Fase 2**, quando houver saída BR. |
| **Push nativo do tribunal** (e-SAJ Push, PJe Push) | Grátis e por movimentação, mas é opt-in processo a processo feito por humano ⇒ falso negativo silencioso; o e-mail fica na conta do advogado; sem histórico; N parsers que quebram calados; o tribunal se declara "meramente informativo". Serve como acelerador opcional sobre o polling, nunca como fundação. |
| **Agregadores** (Judit, Escavador, Codilo) | Resolveram o problema (90+ tribunais, webhook), mas preço não é público — `api.escavador.com/servicos` devolve 403 sem sessão. **Pendente: pedir cotação** para usar como piso de comparação. |

## Fases

- [x] **F0 — costura com a expansão de tribunais** *(2026-07-31)*. Interface
      `App\Services\Consultas\Contracts\FonteProcessual` criada e implementada por
      `TjspProcessosFonteBase` (+ `grausAtendidos()` nos dois graus). O monitoramento não conhece
      tribunal nenhum: fala só por este contrato, e tribunal novo entra registrando a fonte no
      `AppServiceProvider`. Param `processo` plumbado e provado por smoke. 12 testes verdes,
      suíte advocacia inteira verde (550 / 2933).
- [x] **F1 — captura e persistência** *(2026-07-31)*. Migration `2026_07_31_000003_create_processos_tables`
      (arquivo novo autorizado pelo dono); models `Processo` (com `normalizarNumero`,
      `tribunalDoNumero`, `formatarNumero`) e `ProcessoMovimentacao` (`hashDe`, constantes de tier);
      `PersistenciaProcessos` agnóstico de tribunal; trait `ProcessosDeRelacaoSimples` com
      `registrosDe()`/`dadosProcessoDe()` para o caso comum; enganche no `ProcessarConsultaJob`
      (mesmo padrão lateral de `FonteDuasEtapas`/`FonteEntregaEmail`, em try/catch — falha nunca
      derruba a consulta); `ultimas_movimentacoes` no `camposResumo()`. **8 testes contra as
      fixtures pagas**, suíte advocacia verde (427).
- [x] **F2 — diff, classificador e alerta** *(2026-07-31)*.
  - `ClassificadorMovimentacao`: rótulo normalizado por corte em separadores, casamento por
    PREFIXO (nunca substring — `suspensao do prazo` ≠ `processo suspenso`), 3 tiers, fail-open com
    fila de triagem, extração de `Data da Publicação` e `Relação:`. Medido no corpus de 1.005
    movimentações: **47% ruído · 31% crítico · 21% relevante, zero rótulos desconhecidos**.
  - Tabela `movimentacao_rotulos` + model com override cacheado e invalidação no save.
  - `NotificadorMovimentacoes`: agrupa o par DJE/Certidão pela `Relação:` (1 alerta, não 2),
    ruído sai da fila sem avisar, prazo futuro vai no título, lacuna declarada na descrição.
    Alerta `processo_movimentado` (alta) / `processo_movimentado_informativo` (baixa) via
    `AlertaCentralService::registrarAlertaMonitoramento` — tipo novo não exige tocar em mais nada.
  - **Linha de base ≠ processo novo** (bug pego em teste): o silêncio da primeira captura amarra
    em "não havia movimentação conhecida", não em "o processo é novo". No monitoramento por número
    o usuário cadastra o processo ANTES da varredura — amarrar em `$novo` faria cada cadastro
    manual despejar 5 alertas, e a primeira varredura da Vivo, 1.000.
  - [ ] E-mail do digest (o alerta já existe na central; falta o disparo agrupado por cliente/dia).
- [x] **F3 — assinatura, varredura e cobrança** *(2026-07-31)*.
  - `TribunalRouter`: resolve `J.TR` → fonte varrendo o registry atrás de `FonteProcessual`.
    **Sem mapa hardcoded** — tribunal novo entra registrando a fonte. `cobre()` e
    `motivoNaoCobre()` bloqueiam a venda antes de cobrar por tribunal descoberto.
  - Assinatura mora no próprio `processos` (`monitorado`, `frequencia_dias`,
    `proxima_varredura_em`, `cobrado_ate`): 1 processo = 1 unidade de cobrança = 1 linha; tabela
    de junção não representaria nada a mais.
  - `VarreduraProcessos`: **agrupa por (usuário, parte, tribunal)** — 25 processos do mesmo CNPJ
    viram 1 chamada. Processo sem parte cai no modo por número (cobertura exata, sem paginação).
    Alvo monitorado que não apareceu na varredura por documento tem **fallback por número** —
    é a defesa contra os ~6% de omissão da paginação instável.
  - Cadência adaptativa 1 → 2 → 4 dias (teto `FREQUENCIA_MAX_DIAS`), volta a diário ao primeiro
    sinal de movimentação; **lacuna força diário**, já que consulta profunda não existe.
  - **Período escolhido pelo cliente** *(2026-07-31)*: `frequencia_escolhida` (null = automático)
    com as opções de `Processo::PERIODOS` — **diário (recomendado), 2 dias, 3 dias, semanal**.
    Escolha **desliga o backoff**: respeitar o pedido é o ponto de existir a opção. Trocar aplica
    na hora, não no ciclo seguinte.
    - **O risco de cada período aparece na tela**, e é MEDIDO no corpus (fração cujas 5 últimas
      movimentações cobrem menos que o intervalo): 1d→1% · 2d→3% · 3d→5% · **7d→11%**.
    - ⚠️ **Quinzenal (25%) e mensal (38%) foram cortados** na mesma sessão em que nasceram. Com
      preço único, escolher intervalo longo troca risco por **nada** — só escolheria quem não leu o
      aviso. E o dano não é proporcional ao percentual: o cliente não sente "38%", sente uma
      intimação perdida. Oferecer opção que quebra a promessa do produto e se defender com nota de
      rodapé é armadilha, não escolha informada. Teto de risco do catálogo: **11%**.
    - O motivo legítimo da opção é **controle** (previsibilidade: "verifica toda segunda"), não
      economia. Monitoramento barato de processo dormente seria outro produto, com outra promessa
      e outro preço — não uma linha escondida num `<select>`.
    - **Preço não muda com o período** (R$ 15 sempre), e a tela diz isso — senão o usuário escolhe
      o intervalo maior achando que economiza e só aumenta o próprio risco.
    - **Período retirado do catálogo degrada para automático** (`periodoFixadoPeloCliente()` exige
      valor ainda válido): quem escolheu mensal não fica preso ao período de maior risco que o
      produto não oferece mais.
    - **Lacuna sobrepõe a escolha** e força diário, mas `frequencia_escolhida` é preservada e volta
      a valer; a tela explica a substituição em vez de deixar o seletor mentindo.
  - `VarrerProcessosJob` cobra e traz a linha de base sem esperar o scheduler. ⚠️ Processo já
    trazido pela busca **não é cobrado** (revisto em 2026-08-18): ele não será consultado, e cobrar
    sem consultar é débito por serviço não prestado. Antes o job cobrava o ciclo mensal dele.
  - `monitoramento:varrer-processos` (scheduler **hourly**, `withoutOverlapping`) cobra e varre a
    MESMA lista de vencidos. Saldo insuficiente **pausa, não cancela**; fonte gated não cobra e não
    chama o provider. Pausa por `saldo` e por `cobertura` são repescadas pelo próprio comando (D+1)
    — excluí-las prenderia o processo para sempre, agora que não há passe de cobrança separado.
  - O débito roda **fora** da transação do lock, depois de a reserva de `proxima_varredura_em`
    estar gravada: `SaldoService::deduct` dispara efeitos que assumem estar depois do commit (auto
    top-up, aviso de saldo baixo com marcador em **cache**, que não faz rollback). Débito recusado
    desfaz a reserva e pausa por saldo. Idempotência continua na reserva, não no lock do débito.
  - **Não há proration porque não há mês**: parar de monitorar interrompe a cobrança na hora, e
    nada fica pendurado. A pergunta que a versão mensal precisava responder ("perco o mês pago?")
    deixou de existir.
  - **Não passa pelo `ProcessarConsultaJob`**: ele assume alvo com documento e é código
    compartilhado com produção e com a expansão de tribunais. O caminho direto é mais simples e
    não arrisca o pipeline de consulta CNPJ.
- [x] **F4 — UI** *(2026-07-31)*. `ProcessosController` + 6 rotas; `/app/processos` (fila de
      trabalho), `/app/processos/{id}` (timeline). A cobertura deixou de ser rota em 2026-09-01: virou o modal
      `Tribunais atendidos` (`<x-modal-cobertura>`) dentro de `/app/processos`. Sidebar em CONSULTAS
      + 2 entradas no `PaletteRegistry`. Blades validadas com `php -l` e **renderizadas em
      chromium headless antes de entregar** — o screenshot pegou 3 defeitos que o teste não pega:
  - a listagem ordenava por data e enterrava os monitorados ⇒ passou a ordenar por **utilidade**
    (novidade não vista → monitorado → resto);
  - a movimentação em destaque era **ruído** ("Remetidos os Autos para o Cartório Distribuidor")
    ⇒ passa a preferir a mais recente que **não** seja ruído, e só cai no ruído se não houver
    outra. 47% do corpus é ruído: sem isso a tela sugeria que nada relevante aconteceu;
  - teor de decisão com 300+ palavras dominava a tela ⇒ `<details>` com "Ler o teor completo".
  - Badge de **PAUSADO** (saldo/cobertura), lacuna declarada com datas, e o disclaimer de serviço
    auxiliar em toda página.
- [x] **F4b — faixas de volume** *(2026-07-31)*, ~~15 / 14 / 13 / 12 por processo/mês~~
      **REVERTIDA em 2026-08-18**. `PrecoMonitoramento` continua sendo a fonte única do preço, mas
      não há mais escada: R$ 0,60 por verificação, igual para qualquer carteira. O banner de
      próxima faixa na listagem, a tabela de faixas no modal e o aviso de perda de faixa na prévia
      de desmonitorar foram removidos junto. Ver §Cobrança.
- [x] **F4d — preço por verificação** *(2026-08-18, unidade confirmada em 2026-08-19)*. Troca da
      unidade cobrada (mês → varredura). A justificativa original — "bater com o concorrente, que
      cobra R$ 0,80 por processo verificado" — estava errada na leitura do benchmark (aquele preço é
      por processo/mês); a unidade foi mantida assim mesmo, porque é a que corresponde ao nosso
      custo real (uma chamada paga por consulta). Ver a correção na §Cobrança. Inclui o estorno
      automático da verificação cobrada que não entregou, a inversão da ordem
      partição/cobrança no `VarrerProcessosJob`, e a fusão dos dois passes do comando de varredura.
      `processos.cobrado_ate` ficou sem uso. Ver §Cobrança.
- [x] **F4e — preço fixo por plano** *(2026-08-22)*. Preço por USUÁRIO deixou de ser
      `desconto_pct` sobre o preço de tabela e virou capability fixa `preco_varredura_processo`
      (mesma escada da InfoSimples avulsa: Corporativo R$0,40 · Escritório R$0,60 · Equipe R$0,80 ·
      demais R$1,00). 3ª aplicação do mesmo padrão (`margem_onr_pct`, `preco_avulsa_infosimples`).
      `porVarredura()`/`Processo::PRECO_VARREDURA` (R$0,60) viraram só preço de TABELA/referência —
      não são mais o valor debitado. Ver §Cobrança.
- [x] **F4c — aviso de saldo antes da pausa** *(2026-07-31)*. Resolvido de forma **GLOBAL**, não
      por produto: `SaldoBaixoNotifier` roda em `SaldoService::deduct` (ao lado do auto top-up),
      que é o único ponto por onde todo consumo passa — consulta CNPJ, clearance, monitoramento
      contínuo e monitoramento de processos. Um aviso por produto seria inconsistente entre eles e
      envelheceria a cada produto novo.
  - **Base em consumo, não em valor fixo**: média de débitos dos últimos 30 dias ⇒ "seu saldo dá
    para ~N dias". R$ 50 é folga para quem gasta R$ 20/mês e véspera de pane para quem gasta
    R$ 600 — o número acionável é dias, não reais.
  - Degraus 15 / 7 / 3 dias (severidade baixa/média/alta), com **throttle de 7 dias por degrau**:
    um lote de 40 notas gera UM aviso, não 40. Degrau mais grave reavalia e **escala o mesmo
    alerta** (o upsert do `AlertaCentralService` é por `(user, tipo)`) — dois avisos de saldo
    simultâneos seriam ruído.
  - **Recarga resolve o alerta e destrava os degraus.** Sem isso o throttle faria um novo período
    de saldo baixo passar mudo, e o segundo susto é pior que o primeiro.
  - Saldo **zerado** não entra aqui: cada produto já pausa e sinaliza. Este notificador cobre só o
    que antecede a pausa.
  - Falha no aviso **nunca derruba o débito** (captura `Throwable`) — o dinheiro já saiu e a
    operação do usuário está em curso. Testado com a central de alertas fora do ar.
- [x] **F5 — fila de triagem de rótulos** *(2026-07-31)*. `/app/admin/movimentacao-rotulos`
      (`EnsureAdmin`), aba própria no nav do admin com badge de pendentes.
  - Ordena **desconhecidos primeiro**, e dentro deles por ocorrências — rótulo visto 500 vezes
    classificado errado polui 500 alertas.
  - Mostra o `exemplo_texto` sob cada rótulo: o rótulo sozinho raramente diz se o ato gera prazo.
  - Classificar **reclassifica o histórico** já gravado com aquele rótulo. Deixar o passado errado
    manteria a timeline poluída, e no sentido inverso movimentação crítica presa em ruído nunca
    teria virado alerta.
  - "Voltar ao padrão" apaga o override e devolve ao seed — desfazer sem precisar adivinhar qual
    era a classificação original.
  - Toda triagem entra no `AdminActionLog` com de/para e quantas movimentações foram afetadas.
- [ ] **F6 — outras fontes processuais.** TJSP 2º grau (⚠️ `lista_processos[]` é lista de STRINGS e
      `movimentacoes[]` só vem do drill, que não corresponde ao item 0), TRF2/TRF5, e os slugs
      `tribunal/*/processo` de R$ 0,04.

F1 + F2 já entregam produto vendável para cliente de 1 página, que é a maioria.

## Testes

- unit do classificador de tier contra o corpus real dos 350 movimentos (fixture do smoke)
- unit do diff: idempotência com o mesmo processo aparecendo 2x na mesma varredura
- unit do `DataBr::parse` em `dd/mm/yyyy` ambíguo (ex.: `03/08/2026`)
- feature: varredura que omite um processo não o exclui, só não atualiza `ultima_vez_visto_em`
- feature: 5 movimentações todas inéditas ⇒ marca `possivel_lacuna`
- feature: assinatura pausada por saldo não silencia o badge

## Decisões em aberto

1. **Preço por porte** — faixas concretas por número de páginas. Depende da cotação dos agregadores.
2. **Teto de páginas por assinatura** — aceitar carteira de 40 páginas ou exigir plano específico?
3. ~~**Consulta por número de processo**~~ ✅ **RESOLVIDO 2026-07-31.** Param plumbado em
   `TjspProcessosFonteBase::params()` via `chaveParamProcesso()` (2º grau usa `numero_processo`) e
   validado em smoke: filtra certo, `paginas: 1`, R$ 0,20 — mas **não amplia a janela de 5**. Serve
   ao modo processo-a-processo, não à consulta profunda (que não existe).
4. **Saída BR** para destravar o DJEN na fase 2 (~R$ 20–40/mês fixos).

## Riscos

- **Omissão silenciosa da paginação instável.** Mitigado por convergência entre varreduras e por
  nunca excluir processo não-visto. Precisa estar no termo.
- **Rótulo novo não classificado.** Mitigado por fail-open (default alerta) + fila de triagem.
- **Pausa por saldo em produto de prazo.** Aviso antes, badge explícito, termo.
- **Deploy:** rota nova referenciada na sidebar derruba a área logada inteira em 500 se faltar
  `route:cache` (memory `feedback-deploy-route-cache`).

## Log de progresso

- 2026-10-02 — TJSP eproc pelo nome da parte: índice diário da Lista de Distribuição pública (~11 mil processos/dia no 1º grau), fonte `tjsp_eproc_distribuicao` no ar e lida pela vigilância ([doc](eproc-distribuicao-tjsp.md)).

- 2026-10-01 — TRF4 no ar pela Consulta Processual Unificada (`consulta.trf4.jus.br`): número nas três seções e no TRF, CPF/CNPJ no 1º e 2º grau; no PR e em SC a busca por documento só alcança processos antigos. TJSP: eproc sem busca pública por parte ([provedor](../../provedores/trf4-consulta/README.md)).

- [x] 2026-10-01 — Fase 3: cinco fontes eproc TJAC/TJMS (1º/2º) e TJSE (1º) homologadas por número/CNPJ e ativadas a pedido do usuário; 27 testes/147 asserções, prazos extraídos, catálogo e roteamento conferidos. Cards e-SAJ/eproc separados; TJSE 2º segue fora. Gates no .env, caches recarregados e PIDs dos três workers renovados.

- 2026-10-01 — Expansão eproc, Fase 2 ([spec](eproc-expansao-2026-10.md#fase-2--resultado-2026-10-01)): 5 fontes eproc (TJAC 1º/2º, TJMS 1º/2º, TJSE 1º) registradas e DESLIGADAS; `TribunalRouter` escolhe e-SAJ × eproc pelo número (`FonteReconheceNumero`), varredura tenta o outro sistema antes de aceitar "não localizado", vigilância lê os dois acervos, `MigracaoDeSistema` reconhece o TJAC. 26 testes com HTML real.

- 2026-10-01 — Expansão eproc, Fase 1 medida ([spec](eproc-expansao-2026-10.md#fase-1--resultado-2026-10-01)): TJAC direto/imagem, TJMS e TJSE só pela residencial (TJMS 2º e TJSE em hosts `-download`/`-down` por `302` fixo), teto 1.000 nos três 1º graus, TJSE 2º sem acervo, `MigracaoDeSistema` cego à frase do TJAC, TJTO atrás de gov.br. ~R$ 0,29 em captcha.

- 2026-10-01 — Fila da varredura redesenhada ([spec](fila-varredura.md)): o comando despacha `VarrerLoteMonitoradoJob` por origem na fila `monitoramento` (cobrança dentro do job, uma origem por vez), vencimento espalhado em 03:00–06:00 SP por processo, prazo aberto fura a fila, atraso medido em `Cache monitoramento:fila:ultima`.

- 2026-10-01 — Processo que MIGROU de sistema (e-SAJ → eproc/PJe, mesmo número) é detectado pela frase do tribunal (`MigracaoDeSistema`): TJSP → eproc passa a ser lido pela porta eproc, por número; destino que não lemos pausa como `migrado`, sem cobrar, com selo na tela. No acervo: 1 TJSP monitorado e 19 TJCE.

- 2026-10-01 — 🔴 Cota de processos cobra só o EXCEDENTE: os N monitorados mais antigos são os inclusos (antes, 19 num plano de 18 pagavam os 19, e 18 também), e a franquia passou a valer antes da escada por fonte — com a escada na frente nenhum tribunal de robô próprio respeitava a cota. TJPR fora do monitoramento (Projudi sem movimentações); DJEN/digest/resumos no relógio de SP.

- 2026-10-01 — 🔴 TJSP 1º grau: trilha sob demanda (`carregarMovimentacoesAjax.do`) voltou a ser lida — o monitoramento do TJSP gravou zero movimentações por ~1 dia ([e-SAJ direto](esaj-direto.md)).

- 2026-10-01 — Estudo de cobertura e fila ([estudo](estudo-cobertura-e-fila.md)): 🔴 TJSP e-SAJ sem trilha desde 01/10 (movimentações via `carregarMovimentacoesAjax.do`); TJPR sem movimentação; TRT é a ficha mais rica; DataJud atrasa até 388 dias; fila ociosa (29 processos), desenho por origem proposto.

- 2026-10-01 — Feedback da sidebar: Prazos e Vigilância voltam ao acesso direto, em grupo Jurídico discreto.

- 2026-10-01 — Navegação processual consolidada em um item da sidebar e quatro abas (`AbasConta`).

- 2026-09-30 — [x] `/app/oab` paginada: publicações de 15 em 15 e processos encontrados de 20 em 20 (`pi`/`pc` independentes, página além do fim cai na última), troca só da lista clicada sem recarregar, total real no cabeçalho. Antes as listas paravam calado em 100/500.

- 2026-09-30 — [x] "Consultar agora" na tela de todo processo (ao lado do Monitorar; "Verificar agora" quando monitorado): consulta única com preço no botão, estorno se o tribunal não responder, só acompanha se já há varredura em curso e reserva `proxima_varredura_em` para o agendador não cobrar junto. Tribunal não atendido: botão desabilitado com motivo + portal.

- 2026-09-29 — Monitoramento por OAB (F3) no ar: `/app/oab` com cadastro de OAB, histórico e varredura do DJEN, alerta por processo, carteira pela busca por OAB nos tribunais e cobertura por estado. Sem cobrança nem teto. Aguardando teste do Felipe. Ver [`djen-monitoramento-por-oab.md`](djen-monitoramento-por-oab.md).

- 2026-09-29 — Busca por OAB (3º eixo) no `EsajProvider`/`EprocProvider` + `App\Support\Oab`; fonte repassa só onde medido (TJSP 1º/2º, TJCE, TJAC, TJAL, TJMG, TJSC, TJRJ 1º). Smoke TJSP 155, TJCE 27, TJSC 1.000. Falta F3 (alvo OAB na tela). Ver [`djen-monitoramento-por-oab.md`](djen-monitoramento-por-oab.md).

- 2026-09-29 — Medição DJEN × acervo por OAB (4 OABs reais + censo de busca por OAB nos tribunais): ilimitado por OAB é vendável como alerta de intimações, não como carteira completa; consultar com prefixo da UF. Detalhe: [`djen-monitoramento-por-oab.md`](djen-monitoramento-por-oab.md#acervo-por-oab--medição-de-2026-09-29-veredito-sobre-ilimitado-por-oab).

- 2026-09-29 — Botão "Monitorar" nos processos listados nos cards de consulta: número CNJ estruturado no presenter, prévia `POST /app/processos/opcoes-do-card` (processo + vigilância), confirmação pelas rotas de sempre. Spec: [`monitorar-a-partir-do-card.md`](monitorar-a-partir-do-card.md).

- 2026-09-25 — TJSP eproc (consulta unificada) voltou a abrir: sem o proxy da Oracle, sai pelo residencial com sessão pegajosa. Processo 215 relido com foro Matão; 2 testes novos em `EsajCoberturaTjspTest`.

- 2026-09-21 — Logos quadradas de tamanho uniforme em todos os modais que usam `logo-tribunal`.

- 2026-09-21 — Identidade dos tribunais padronizada nos modais com logos locais e proporção preservada.

- 2026-09-21 — Modal compartilhado de cobertura: cards substituídos por linhas e ordenação natural por sigla.

- 2026-09-21 — Ordenação da busca por documento passou a usar tribunal/grau declarados pelas fontes,
  substituindo a sequência de inclusão no catálogo; teste de ordenação atualizado para painel e acervo.

- 2026-09-21 — Redesign da busca por documento: 22 testes de tela (95 asserções), 3 regressões
  JavaScript de filtros/cobrança e build passaram. Chromium: 320/390/768/1440 px, claro/escuro,
  sem overflow horizontal e com total/ação visíveis; envio interceptado comprovou seleção fora
  do filtro. Suíte de confirmação mantém 4 falhas preexistentes, reproduzidas no HEAD anterior.
  Nenhuma consulta paga.

- 2026-09-20 — Ampliação Sul implementada e não ativada: 99 testes (75 de fontes/motor e 24 de interface/varredura) passaram, Pint e sintaxe JavaScript conferidos; PR aguarda credencial, RS/SC aguardam desbloqueio/homologação, sem consultas pagas.

- 2026-09-10 — Trava de recarga da trilha passou de marca permanente por processo para versão do resultado; conferidos os vínculos 2712/2713 do processo 2711, com consultas concluídas sem movimentações.

- 2026-09-10 — Corrigida a espera no detalhe de processos ligados: conclusão sem movimentações atualiza a ficha automaticamente; abrir acervo pronto não consulta novamente.

- 2026-09-20 — Contraprova Sul: corrigida sonda TJSC sem User-Agent, Turnstile identificado; RS 403 e autenticação exigida nos dois SOAP do PR reproduzidos. Ver ledgers dos provedores.

- [x] 2026-09-20 — TJSC: POST Turnstile e sessão HTTP homologados por número/CNPJ nos dois graus; 1.000 registros por relação, fichas amostradas com 69/59 eventos, parcialidade preservada. Testes de cookie incluem domínio, caminho, HTTPS e renovação. Gates desligados até CPF/acompanhamento; evidências e estimativa de custo no ledger TJSC.

- 2026-09-20 — Correção TJSC validada com 74 testes de regressão e Pint; nove soluções Turnstile na homologação (estimativa R$ 0,09, sem débito de cliente). SCMPP passa a descartar complementos conforme §6º.

- 2026-09-20 — TJSC: CPF autorizado retornou nenhum registro nos dois graus; reconhecido marcador real de resposta vazia com 23 testes aprovados. Falta ocorrência positiva por CPF e acompanhamento recorrente; gates desligados.

- [x] 2026-09-21 — Filtro de tribunal visível no acervo geral e por cliente, com opções da conta e seleção preservada na paginação e navegação local.

- [x] 2026-10-05 — TRF6 2º grau medido, integrado e ligado: INSS 1.000 (teto declarado), número com 16 eventos e prazo; Chrome honesto sem conta, fixtures reais, testes e PIDs renovados ([contrato](../../provedores/trf6-eproc/README.md)).
- [x] 2026-10-06 — TJTO 1º/2º medidos e integrados com sessão gov.br encadeada, fixtures reais, gates e reentrada; TJRS 403 também em Chrome honesto nos dois graus, prova registrada e frente encerrada.

## TJTO — cobertura integral em avaliação (2026-10-06)

- [x] Eproc 1º/2º permanece autenticado; inventário oficial ampliado para SPROC, SEEU e SICAP judicial.
- [x] Fase 1 SPROC: consulta pública nominal e ficha real com 22 movimentos; número antigo sem CNJ, vínculo com eproc pendente.
- [ ] SEEU positivo por número/documento: AWS WAF persistiu em Chrome honesto direto/residencial após dois vouchers. Fonte nacional existente não acompanha por número.
- [x] SPROC histórico cível PJ paginado, confirmado por CNPJ, ativo por env; sem acompanhamento do protocolo antigo.
- [ ] Correspondência SPROC/CNJ e acesso SICAP: ainda não homologados.

Log: 2026-10-06 — Não declarar TJTO integral; três acervos adicionais documentados com provas e impedimentos no [contrato TJTO](../../provedores/tjto-eproc/README.md#tjto-além-do-eproc--fase-1-em-2026-10-06).

- 2026-10-06 — [SPROC TJTO](../../provedores/tjto-sproc/README.md) publicado: 372 processos confirmados, 43/22 movimentos nos smokes, 23 testes/173 asserções, workers renovados; SEEU/SICAP pendentes.

- [x] 2026-10-07 — Organização judicial por estado e tribunal concluída: 27 UFs, fichas individuais, fontes locais conferidas e memórias redirecionadas ([entrada](../../provedores/tribunais/estados.md)); homologação das fontes continua independente.
