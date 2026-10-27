---
status: concluido
atualizado: 2026-10-27
owner: Felipe
tags: [verticais, advocacia, feats, vigilancia-da-parte]
---

## Contratação enxuta e mapa da cobertura — 27/10/2026

Desenho aprovado pelo Felipe em canvas antes da implementação (notebook e celular, claro/escuro).

- [x] **Cabe numa tela de notebook sem rolar a página.** Na contratação somem título, faixa de limite, avisos e rodapé legal da carteira; o cartão vai até a base da janela (`ajustarAltura()` em `vigilancia.js` grava `--vig-altura`, piso de 420 px) e só as listas rolam por dentro. Etapas viraram uma faixa compacta no cabeçalho do cartão.
- [x] **Etapa 1 — busca que acha:** sem acento, por várias palavras e por CPF/CNPJ com ou sem pontuação; realce do trecho; filtros com contagem (Todos/Clientes/Participantes/Sem vigilância); selecionados viram etiquetas removíveis; lista em colunas.
- [x] **Etapa 2 — frequência em cima, tribunais em grade** com botões 1º/2º (o checkbox cobre o botão, invisível), atalhos "1º grau em todos"/"1º e 2º em todos" e filtro sem acento. O painel "Sua seleção" saiu: o rodapé mostra combinações, quantas entram na cota, cobradas, já vigiadas e o total.
- [x] **Corrigido: etapa 2 dizia R$ 3,12/mês e a revisão, R$ 0,00.** A frequência semanal/mensal usava o preço da tabela sem saber da cota. O controller agora entrega `elegiveisCota` (`segmento|grau` → `FranquiaPartes::destinoElegivel`, sem o documento) e o JS aloca as vagas na mesma ordem de `PreviaVigilancia::calcular`; o cartão diz "R$ 0 na cota · N vagas · depois R$ X/mês". A revisão do servidor segue sendo a palavra final (o documento pode mudar o custo de um destino).
- [x] **Etapa 3 — mapa do Brasil:** `_vigilancia-mapa.blade.php` reaproveita os contornos IBGE de `relatorios/_mapa-ufs` (mesmo jeito do Radar, sem tocar no original). UF pintada por categoria: estadual marcado, só Justiça Federal (hachura), coberto e não marcado, sem cobertura. Clique/Enter num estado apaga na lista os tribunais que não o alcançam. UF por tribunal: `TribunalCnj::ufs()` (regiões federais na composição pós-TRF6). Combinação recusada não pinta.
- [x] Custo e condições numa coluna que rola sozinha em janela baixa; três condições à vista e o restante (inclusive o aviso legal) em "Todas as condições"; aceite no rodapé, ao lado de Ativar.
- [x] **Celular:** empilha (custo → mapa e lista → condições) com o rodapé preso à base; volta ao fluxo com o teclado aberto na busca. Revoga a decisão de 16/10 de manter o rodapé no fluxo no celular — o pedido de 27/10 foi rodapé fixo.

- [x] **Refino do mesmo dia:** cartões de frequência em duas linhas (nome e "N×/mês"; preço ou "Na cota · N vagas"); preço que varia entre tribunais vira "a partir de"; o preço fora da cota foi para o `title` do cartão e a conta exata fica no rodapé. No celular, cada frequência é uma linha. Tribunais agrupados em Justiça Estadual/Federal, com logo (`<x-logo-tribunal>`), sigla e jurisdição; no celular, uma coluna com "1º grau"/"2º grau" por extenso e atalhos com rótulo curto.

- [x] **F5 não perde a contratação:** rascunho (clientes, tribunais, frequência, etapa) na `sessionStorage` da aba (`vigilancia:rascunho:{usuario}`), gravado a cada renderização e apagado ao cancelar/descartar ou ativar. Na volta, só entra o que ainda existe na tela; se estava na revisão, ela é refeita no servidor (token novo, sem cobrança) e o aceite volta desmarcado. O envio sem resposta (`vigilancia:pendente:`) continua tendo precedência.
- [x] **Troca de etapa volta ao topo** (página e listas internas); o foco no título usa `preventScroll`. No celular a lista rolava a página e a etapa seguinte abria no meio.

Validação: `tests/Frontend/vigilancia.test.mjs` passou em 1440×960, 1366×640, 1024×768, 390×844 e 320×640, claro e escuro (busca, filtros, etiquetas, cota na etapa 2, mapa e filtro por estado, condições, sem rolagem da página no desktop, contraste AA, 409, recibo sem reenvio, duplo clique). Fixture passou a ter cadastro completo (sem a faixa "complete seu cadastro") e teto de custo da cota acima do catálogo de teste, para reproduzir o TJSP de produção na cota. `VigilanciaContratacaoTest`, `VigilanciaPrecoPorVerificacaoTest` e `CoberturaTribunaisTest` verdes. Sem contratação real.

## Acompanhamento visual — 25/10/2026

- [x] Resultado da ativação monta o mesmo acompanhamento da Rede Oficial de documento, CNJ, colagem e OAB. Centro identifica as partes; as fontes selecionadas aparecem com ressalva de andamento agregado, sem deduzir resposta por origem. Mantidos contratação, token, recibo e contador da rodada. Erro/ausência de andamento não anunciam sucesso. [Contrato](../../../plataforma/design-system/progresso-card.md#processos--rede-oficial-canônica-25102026).

Log 25/10/2026 — Primeira busca integrada à casca canônica; revisão desktop/celular claro/escuro, sem contratação real.


## Regra comercial por verificação — 18/10/2026

Decisão expressa: cada verificação de nova vigilância usa o preço avulso vigente do tribunal/grau
para a conta, com os benefícios do plano/acordo. Frequência apenas agenda; total mensal é
estimativa. TJSP Gratuito: R$3,90/verificação por documento/grau, não R$1/mês. Contratos mensais
anteriores e combinações incluídas preservados. Implementação e validação na
[documentação do produto](../../../produtos/monitoramento-processos/README.md#cobrança-da-vigilância-por-verificação--18102026).
Os valores mensais históricos abaixo não descrevem a nova contratação.


- [x] 18/10/2026 — Inicialização idempotente de Vigilância conferida no histórico sem scripts; entrada curta de 160 ms por opacidade e histórico imediato. Suíte funcional/visual de 1440/1024/390/320 claro/escuro e navegação transversal aprovadas, sem contratação real. [Registro](../../../plataforma/spa.md#áreas-de-uso-frequente--18102026).

- [x] 09/10/2026 — Inclusão explicitamente semanal, a cada 7 dias. Painel, modal e opção semanal exibem vagas disponíveis/limite da conta via `FranquiaPartes`, somando responsável e membros; canceladas e monitoramentos pagos não consomem o contador.

## Atualização vigente — 16/10/2026 — tela redesenhada

- [x] `/app/vigilancia` virou **carteira com detalhe** (lista pesquisável à esquerda, parte selecionada à direita; no celular, seletor com busca) e **contratação em três etapas na própria página** (Cliente → Cobertura e frequência → Revisão). Saíram o modal de seleção e a confirmação sobreposta; o modal fica só para gestão (trocar frequência, encerrar) e para a cobertura. Referências aprovadas em `assets-privados/vigilancia-revisao-final-20261016/referencias/` (03 = carteira; 02/04/05 = etapas; 01, modal, descartada).
- [x] **Revisão do lote no servidor:** `POST /app/vigilancia/previa` (`app.vigilancia.previa`) reaproveita `PreviaVigilancia` generalizada para N partes × M destinos (teto `LOTE_MAX`), devolvendo novas, incluídas na cota, já vigiadas, recusadas com motivo e total mensal. A ativação continua em `POST /app/vigilancia/lote` e só aceita o `previa_token` + `aceite` daquela revisão; seleção ou condição diferente devolve 409 e a tela volta à etapa 2 com as escolhas. `previa-acervo` segue aceitando uma parte só.
- [x] **Envio sem resposta não reenvia:** o token fica no `sessionStorage`; "Conferir ativação" só lê `recibo-acervo` (sobrevive ao F5). Duplo clique envia uma vez; o mesmo token devolve o recibo sem criar assinatura nem job.
- [x] Detalhe mostra por combinação: frequência (troca com valor da própria assinatura, inclusive perda da cota abaixo de 7 dias), custo cravado ou "Na cota do plano", estado real (aguardando 1ª verificação, verificada em, pausa por saldo/cobertura/documento/cota, fora da cobertura) e o recorte do acervo. Até 5 processos recentes por parte nos tribunais vigiados, numa query (`processosRecentes`), com aviso de que a lista é do acervo e de que movimentações são contratação separada.
- [x] Corrigida a contagem da faixa de cobertura: antes "N de 27 tribunais estaduais" somava os federais; agora estaduais e federais são contados à parte.
- [ ] Sem distinção visual entre verificação que **falhou** e verificação sem achado: `varrerUma` grava `ultima_varredura_em` nos dois casos e não há coluna de falha. A tela mostra **última tentativa** para esse carimbo, sem afirmar sucesso.
- [x] Polimento de 16/10: cabeçalho compacto durante a contratação, ação de nova contratação oculta e reabertura protegida para não apagar escolhas/envio; revisão com linguagem de produto e lista de clientes limitada com rolagem no celular. Cobertura e limites permanecem visíveis.

Validação do polimento: `VigilanciaContratacaoTest` passou (8 testes/49 asserções); Chromium em 1440/1024/390/320 px, claro/escuro, com regressão de reabertura preservando seleção e lista móvel rolável. HTML atual renderizado no banco de teste, rede interceptada, sem operações reais. As pastas `vigilancia-polimento-20261016/`, `vigilancia-redesign-20261016/` e `vigilancia-conceitos-20261016/` já não estavam em `assets-privados/` na revisão final; as evidências vigentes são as da revisão final, abaixo. `VIGILANCIA_CAPTURAS` permite escolher a pasta de saída da suíte. JS/CSS públicos versionados por `filemtime`, sem alteração do bundle Vite.

Log 16/10/2026 — Polimento pós-redesign validado: menos conteúdo repetido nas etapas, seleção protegida, lista móvel compacta e carimbo de tentativa sem afirmação de sucesso.

- [x] Revisão final de 16/10 (viewport real, teclado, toque e contraste medidos). Corrigido só o que foi reproduzido:
  - **Foco atrás do rodapé preso (desktop):** com Tab na etapa 1, o cliente focado ficava até 71 px (inteiro, em 1024 px) sob o rodapé sticky. `scroll-padding-bottom` do documento enquanto a contratação está aberta (≥ 901 px); medido 0 px.
  - **Lista móvel prendia o arrasto:** com `overscroll-behavior: contain`, chegar ao fim da lista não rolava a página; em 320×568 a lista ocupa 295 dos 316 px úteis e Cancelar/Continuar ficavam inalcançáveis pelo arrasto nela. Até 900 px a rolagem volta a ser devolvida à página (221 px medidos).
  - **Contraste AA no tema claro:** `--ui-text-muted` sobre o canvas dava 4,39:1 (subtítulo, resumo, aviso legal) e sobre o fundo de seleção 4,44:1 (item atual, opção, grau e frequência marcados). Passaram a `--ui-text-soft`; escuro já passava.
  - **Desfecho da primeira busca afirmava sucesso:** o job grava `concluido` também quando nenhuma parte foi varrida (cobrança recusada → pausa), e o cartão dizia "Primeira busca concluída… a partir de agora você é avisado". Agora: "Primeira busca encerrada" + carteira com última tentativa e pausas; rodada com `total = 0` vira cartão de atenção "Nenhuma busca foi feita nesta rodada". "Nenhum processo… nos tribunais vigiados" virou "no acervo destes tribunais".
  - Sem alteração: navegação entre etapas, reabertura, cancelamento com confirmação (Voltar/Esc mantêm revisão e aceite), aceite alcançável no fim da rolagem, nomes longos, carteira vazia e 28 clientes.
- [x] Limitação do topo corrigida em 16/10 no `topbar.js` compartilhado: recuo superior acompanha a altura real da faixa e do aviso. Revalidado em 320×568, 390 e desktop, claro/escuro, com e sem aviso: nenhum dos 28 clientes com foco encoberto. Evidências em `assets-privados/topbar-foco-20261016/`.

Validação da revisão final: suíte Chromium (`tests/Frontend/vigilancia.test.mjs`) em 1440/1024/390/320 px, claro/escuro, agora com contraste AA medido, foco fora do rodapé (asserção vermelha sem a correção: 46/71 px), rolagem devolvida no celular e rodada sem parte apta; `VigilanciaContratacaoTest` + `ProgressoCardAdocaoTest` (17 testes/81 asserções) e telas de `PartesEVigilanciaTest` (14/73). Rede interceptada, banco de teste, sem contratação, cancelamento ou consulta real. Capturas, `inspecao.json` e o roteiro de inspeção em `assets-privados/vigilancia-revisao-final-20261016/`. Só CSS/JS públicos com `filemtime`; sem build.

Log 16/10/2026 — Revisão final: foco sob o rodapé, arrasto preso na lista móvel, contraste do tema claro e desfecho otimista da primeira busca corrigidos; pendência de falha × silêncio do motor mantida.

## Atualização de 09/10/2026

- [x] Contador de vagas semanais da conta no painel de contratação, no modal e na opção “Semanal · a cada 7 dias”; consulta `FranquiaPartes`, compartilhada com membros. Limites mantidos1/2/3/5/10. Nenhuma alteração em cobertura ou cobrança das outras frequências.

- [x] Na escada de 09/10, combinação semanal inclusa por conta com `FranquiaPartes`:1/2/3/5/10slots, cliente×tribunal×grau, custo agregado≤R$ 0,08/verificação, intervalo≥7 dias e cap6/ciclo por combinação e limite global. Coluna`inclusa_plano`, inclusão reservada sob lock da conta. Pausa quando inclusão deixa de valer. Não oferecer diária ilimitada grátis pelo código enterprise do trial; cadências/excedentes usam tabela paga com piso agregado. Fontes/contratos continuam nas fichas dos tribunais; nenhuma alteração de cobertura nesta tarefa.


# Vigilância da parte (processo NOVO contra o cliente)

> **Status:** F1–F14 entregues — **fechada**. Venda LIGADA em 2026-08-03, com linha de base
> imediata após a cobrança e extrato mensal nos meses sem novidade. **Preço é a CADÊNCIA desde
> 2026-08-18** e **a varredura só roda em DIA ÚTIL desde 2026-08-19** — R$ 7 · 6 · 5 · 4,50 (todo dia
> útil, por plano; R$ 4,50 é preço de CUSTO no Corporativo, desde 2026-09-01) · R$ 3 (3 dias) · R$ 2 (semana) · R$ 1 (mês), por parte e por tribunal+grau.
> **Owner:** Felipe
> **Índice:** [`README.md`](README.md)
> **Depende de:** [digest-e-alertas.md](digest-e-alertas.md)

## Contexto

Hoje existem dois produtos e falta o do meio:

| | unidade | cobrança | responde |
|---|---|---|---|
| Monitoramento de processo | 1 processo | R$ 0,60 por verificação | "o que aconteceu no processo X?" |
| Busca por CPF/CNPJ | 1 parte | avulsa, uma vez | "que processos essa parte tem hoje?" |
| **Vigilância da parte** | 1 parte | **não existe** | **"entrou processo NOVO contra ela?"** |

É o que o advogado mais quer: descobrir a ação **antes da citação**. Quem só monitora processo já
conhecido não descobre o desconhecido — e é justamente o desconhecido que gera revelia.

O motor já existe inteiro:

- busca por documento (`/app/processos` → resolver + `fontes/executar`) — entregue 2026-08-01;
- varredura agendada com fila por custo e freio de consumo (`VarreduraProcessos`, freio v2);
- `PersistenciaProcessos` já distingue **processo novo** de processo conhecido (`$novo`), que é
  exatamente o evento a notificar;
- `MonitoramentoAssinatura` já suporta alvo = parte (é assim que a vertical de regularidade funciona).

Falta a **assinatura recorrente por parte** e a **regra de custo**.

## O problema de custo — a relação é paginada e cara

A busca por parte devolve relação paginada: **25 processos por página**, e o corpus da Vivo tinha
**40 páginas**. Página extra é chamada paga (R$ 0,50/página, `ExpansaoPaginasService`).

Vigiar uma parte com 1.000 processos varrendo tudo todo dia seria ruinoso e inútil. E há o achado
que decide o desenho: **a relação NÃO é ordenada por movimentação** (medido — a página 1 tinha o
processo que mexeu no dia e 15 parados há 10 meses), e a **paginação é instável** (5 dos 25 da
página 2 também estavam na página 1). Logo:

- ler só a página 1 **não** garante ver o processo novo;
- varrer N páginas **não** garante enumerar tudo.

A vigilância honesta é **probabilística e declarada**, não uma promessa de completude.

## Estado atual

**Vendável desde 2026-08-03** (`VIGILANCIA_PARTE_HABILITADA=true`). **Preço por CADÊNCIA desde
2026-08-18** — quem contrata escolhe o ritmo, e é o ritmo que define a mensalidade:

| cadência | R$/mês por parte, por tribunal+grau | varreduras/mês | custo real | margem |
|---|---|---|---|---|
| todo dia útil | **R$ 7** · R$ 6 (Pro) · **R$ 5** (Equipe ↑) | ~21 | R$ 4,20 | R$ 2,80 · 1,80 · 0,80 |
| a cada 3 dias | **R$ 3** | ~10 | R$ 2,00 | R$ 1,00 (33%) |
| toda semana | **R$ 2** | ~4,3 | R$ 0,86 | R$ 1,14 (57%) |
| 1x por mês | **R$ 1** | 1 | R$ 0,20 | R$ 0,80 (80%) |

Custo = R$ 0,20 por varredura (1 chamada de relação, 1 página) × dias ÚTEIS do mês ÷
`frequencia_dias`. Todo o resto é multiplicação — é o que permite explicar o preço numa frase
(*"R$ 5 por tribunal, por mês, olhando todo dia útil; quer mais barato, olha menos"*) e o que
manteve os valores em real inteiro.

**O degrau da linha diária é por PLANO** (`precos_por_plano`, 2026-08-19): R$ 7 no
Gratuito/Essencial, R$ 6 no Pro (R$ 299), **R$ 5 do Equipe (R$ 799) para cima**. É preço escrito à
mão, não `desconto_pct` — o percentual devolveria R$ 5,68 e quebraria justamente a tela que precisa
ser explicável. Só a diária tem degrau: a cada 3 dias custa R$ 2,00 e a semanal R$ 0,86, então
descer um real ali zeraria a margem.

⚠️ **`codigo` não é rótulo:** `escritorio` é o plano **Equipe** (R$ 799), `corporativo` é o
**Escritório** (R$ 1.200) e `enterprise` é o **Corporativo** (R$ 3.000).

Fonte única: `config('monitoramento_processos.vigilancia_parte.precos')`, com env por linha
(`VIGILANCIA_PARTE_PRECO_DIARIO`, `_3DIAS`, `_SEMANAL`, `_MENSAL`). ⚠️ O
`VIGILANCIA_PARTE_PRECO=49.00` que ficou no `.env` de prod **não é mais lido por nada** — a chave
`preco_mensal` do config deixou de existir.

**Três invariantes que o preço novo impõe:**

1. 🔴 **Desconto de plano NÃO incide** (`EntitlementService::descontoPercentual` já tinha a exceção
   de fonte de repasse; ganhou esta). Com margem de R$ 1,00, os 25% do tier de topo levariam a
   diária a R$ 5,25 contra custo de R$ 6,00 — desconto pago do próprio caixa. E quebraria os quatro
   números inteiros em centavos, na tela que precisa ser explicável.
2. 🔴 **`paginas_por_varredura` fica em 1.** É teto de chamadas por varredura: o teto de 3 triplica
   o custo (R$ 18,00/mês na diária) e afunda as quatro cadências.
3. **`preco_mensal` continua cravado na linha.** Mexer na tabela precifica assinatura nova e nunca
   remarca quem já paga (cravado em teste). Trocar de cadência é ação explícita
   (`VigilanciaPartes::alterarCadencia` + `PATCH /app/vigilancia/{id}/cadencia`), e o ciclo já pago
   não é refeito.

⚠️ O número continua sendo dedução de **custo e posicionamento**, não evidência de mercado —
nenhum advogado pagante validou.

## Plano de fases

- [x] **F1 — modelagem** (`vigilancias_parte` + `VigilanciaParte`, delta aplicado à mão em prod).
      Alvo = cliente **ou** participante, pela chave canônica do acervo. Unique por
      (parte, tribunal, grau) — assinar duas vezes cobraria dobrado pela mesma chamada. Pausa por
      saldo **pausa, não cancela**: cancelar exigiria recontratar e o usuário deixaria de ser
      avisado sem entender por quê.
- [x] **F2 — detecção de processo novo** (`VigilanciaPartes`): compara o acervo ANTES e DEPOIS da
      chamada. Alerta de severidade **alta**, sempre — descobrir tarde é revelia, então nunca
      degrada para digest. O `dedup_extra` inclui o id da vigilância e o do maior processo, senão a
      descoberta da semana seguinte casaria no hash desta e seria engolida.
- [x] **F3 — cadência e teto.** Teto duro `VigilanciaParte::PAGINAS_MAX = 3`, que vence o config
      mesmo se ele pedir mais. Rodízio de páginas com volta ao início — **amostragem declarada**,
      não enumeração.
- [x] **F4 — preço: R$ 49/parte/mês, por tribunal+grau** (Felipe, 2026-08-03). Escolhido acima dos
      R$ 29 de partida por uma razão específica: a **decisão sobre parte grande** (a Vivo tem 40
      páginas) seguia aberta, e a R$ 29 subir a amostragem para as 3 páginas do teto derrubaria a
      margem para 38% — obrigando a remarcar com cliente pagante dentro, a pior hora.
      **Superado por F13 (2026-08-18): o preço virou a cadência.**
- [x] **F5 — tela de cobertura no ato da compra** (`/app/vigilancia`): lista os tribunais e graus
      cobertos ANTES do preço, diz "ação fora desta lista não será detectada" e declara a
      amostragem com o mesmo peso do benefício. Cravado em teste, inclusive a ORDEM (cobertura
      antes do preço no documento).
- [x] **F6 — alerta de processo novo** com severidade alta, agrupado por usuário na entrega
      (`agruparEnvios`), como o resto do monitoramento.
- [x] **F7 — extrato mensal ("vigiamos X, nada novo").** `monitoramento:relatorio-vigilancia`,
      dia 1 às 09:00. Fecha um defeito de PERCEPÇÃO, não de funcionamento: a vigilância, dando
      certo, fica calada — e para quem paga a mensalidade, silêncio é indistinguível de serviço
      parado. Três regras definem o desenho:
      **(1) mensal, não semanal** — é prova de trabalho, não fila de trabalho, e um e-mail
      rotineiro demais treinaria o usuário a filtrar justamente o canal do alerta real;
      **(2) só quando NADA foi encontrado no período** — se apareceu processo novo, o alerta alto
      já provou o serviço e dizer "nada novo" no mesmo mês contradiria o que aconteceu;
      **(3) número REAL de verificações** (`vigilancias_parte.varreduras_total`, delta aplicado à
      mão em prod), nunca estimado por dias ÷ frequência — um produto que declara amostragem em
      vez de prometer completude não pode apresentar cálculo como se fosse medição.
      Vigilância que ainda não rodou não gera extrato: zero verificações faria o oposto do que a
      feature existe para fazer. A ressalva de amostragem viaja no corpo, porque este é justamente
      o e-mail em que o usuário poderia concluir que ausência de aviso = ausência de processo.

- [x] **F8 — contratação em lote (vários tribunais, várias partes).** A tela vendia uma combinação
      por submit: com 7 tribunais × 2 graus, vigiar uma carteira de 20 clientes exigia **280
      confirmações** — e ninguém confere 280 vezes o que está comprando, então o desenho antigo
      empurrava o usuário a vigiar de menos. Agora as duas listas são de seleção múltipla e o
      submit assina a matriz `partes × (tribunal+grau)`. Três regras que o lote obriga:
      **(1) a conta aparece antes do clique** — o painel soma ao vivo "N assinaturas novas ·
      R$ X/mês", porque a multiplicação parte × tribunal é exatamente o que passa despercebido numa
      tela de lote, e o confirm repete o valor e a recorrência;
      **(2) combinação já vigiada é ignorada, não recontratada** — re-selecionar a carteira inteira
      para incluir um cliente novo é o gesto natural, e ele não pode duplicar cobrança nem
      **remarcar** o preço cravado na compra (`assinar` deixou de reescrever assinatura viva);
      **(3) teto de `VigilanciaPartes::LOTE_MAX = 200` combinações por lote**, freio de dinheiro e
      não de performance — cada combinação é uma assinatura mensal cheia. Recusa individual (parte
      alheia, sem documento, tribunal descoberto) não derruba o lote: volta em `falhas` com o
      motivo, e a tela mostra o que **não** foi aceito, senão o usuário acharia que vigia parte que
      ninguém vigia. Rota `POST /app/vigilancia/lote`; a rota unitária continua.
      **Seleção em modal (2026-08-03):** as duas listas soltas na coluna faziam a página crescer com
      a carteira (dezenas de partes × tribunais) e empurravam a conta do lote — o número que decide a
      compra — para fora do campo de visão. O painel lateral ficou com preço, saldo, conta e botão;
      a escolha abre em modal, que **repete a conta no rodapé** para ninguém selecionar 40
      combinações e só descobrir o valor depois de fechar. A lista de partes já vigiadas ganhou
      teto de altura pelo mesmo motivo.
      ⚠️ **Achado do acabamento:** a primeira versão do modal virou uma parede porque as alturas
      estavam em classe arbitrária do Tailwind (`max-h-[46vh]`, `max-h-[88vh]`) e **essas classes não
      existem no CSS servido** — Tailwind só compila o que já viu, e o build roda com Node
      incompatível nesta máquina. Sem cap, o card crescia até o conteúdo. Toda altura desta tela é
      `style` inline (e a redução no celular vem de um `<style>` com media query). Mesmo motivo
      derrubou `disabled:bg-gray-400`/`disabled:text-gray-400`, trocadas por `disabled:opacity-50`,
      que existe. Antes de usar utilitário incomum aqui:
      `grep -F '.classe{' public/build/assets/app-*.css`.
      O modal também é centralizado sobre a **área de conteúdo** (desconta os 256px da sidebar,
      medidos em runtime): centrado na viewport, ele nasce visivelmente torto para quem está
      olhando o painel.
      ⚠️ **O botão que "não fazia nada" (2026-08-07).** Relato do celular, três causas somadas, todas
      com o mesmo efeito na tela — silêncio:
      **(1)** o `Vigiar` do modal ficava `disabled` enquanto a seleção estivesse incompleta, e botão
      cinza que não responde ao toque é indistinguível de botão quebrado. Agora ele continua
      clicável e o clique diz por toast o que falta escolher;
      **(2)** `confirm()` nativo — **no iOS o Safari passa a suprimir diálogos depois de alguns
      seguidos e devolve `false` calado**, então a compra morria sem erro nenhum na tela (o log do
      nginx confirmou: GET da tela pelo iPhone, nenhum POST em `/app/vigilancia/lote`). A
      confirmação virou diálogo da própria tela (`#vigilancia-confirma`), com o valor mensal em
      caixa destacada, o saldo, o que fica pausado se não couber e a ação escrita no botão
      ("Contratar — R$ 147,00/mês"). `alert()` de erro virou toast;
      **(3)** os dois botões do rodapé nasciam de tamanhos diferentes no celular: `flex-1` não
      iguala nada quando o piso é o `min-content` de cada um e o rótulo do primário carrega o preço
      ("Vigiar — R$ 1.470,00/mês"). No mobile eles **empilham em largura cheia**; lado a lado só a
      partir do `sm:`.
      A cor do botão de perigo é `style` inline pelo mesmo motivo já registrado acima: `bg-red-700`
      não existe no CSS servido, e o resultado era texto branco em fundo transparente — o botão
      sumia da tela.

- [x] **F11 — a carteira vigiada vira interruptor por tribunal** (2026-08-07). A lista era plana:
      uma linha por assinatura, com o mesmo nome repetido em cada tribunal e um "Cancelar" solto no
      fim. A pergunta que o usuário faz é outra — "o que eu estou vigiando do fulano?". Agora a
      lista **agrupa por parte**, com o total mensal dela no cabeçalho, e os tribunais moram num
      expansível onde cada tribunal/grau é uma caixa: ligar assina (`POST /app/vigilancia`),
      desligar cancela (`DELETE /app/vigilancia/{id}`), cada um com a confirmação que escreve o
      valor. É manutenção da assinatura que já existe — não passa pela contratação em lote, que é
      para comprar carteira nova. O cabeçalho recalcula sem recarregar, e o `Set` de já vigiadas é
      atualizado junto para a conta do lote não cobrar de novo o que acabou de ser ligado.
      **Assinatura em tribunal que saiu da cobertura continua listada** (marcada "tribunal
      indisponível"): sem a linha, seria cobrança mensal sem botão de desligar.
      ⚠️ Nome de parte vem do cadastro do usuário (razão social importada de XML) e termina dentro
      de `innerHTML` — no diálogo e no `showToast`, que monta a mensagem por template string. Passa
      por `vigilanciaEscapar()` antes; o toast recebe o texto cru porque quem escapa lá é o
      `vigilanciaAvisar`.

- [x] **F14 — varredura só em DIA ÚTIL e degrau por plano na diária** (2026-08-19).
      `App\Support\Monitoramento\CalendarioForense` empurra `proxima_varredura_em` que cair em
      sábado, domingo ou feriado nacional (fixos + móveis pela Páscoa; `easter_date()` não existe
      na imagem, o algoritmo é próprio). Empurra, nunca pula. A diária caiu de 30 para ~21
      chamadas/mês, e a folga virou o degrau R$ 7 · 6 · 5. Vale também para o monitoramento de
      processo, onde a economia vai direto para a fatura do cliente (~R$ 18 → ~R$ 12,60/mês).
      Recesso forense (art. 220 CPC) fica de fora de propósito: prazo não corre, mas distribuição
      acontece — parar um mês seria perder a ação nova.

- [x] **F13 — preço por CADÊNCIA (R$ 7/3/2/1) e troca de ritmo sem recomprar** (2026-08-18).
      O cliente escolhe a frequência na contratação (`frequencia_dias`, já coluna desde F1) e o
      preço vem da tabela `vigilancia_parte.precos`. Cadência fora da tabela é recusada em vez de
      arredondada — cobrar a linha de 7 dias por uma de 15 venderia metade do serviço pelo preço
      inteiro. Troca de ritmo em rota própria (`PATCH /app/vigilancia/{id}/cadencia`), sem cobrar
      ciclo novo e sem perder a linha de base. Desconto de plano **desligado** neste produto.

- [x] **F12 — a cobertura vira faixa + modal; a carteira vira a tela** (2026-08-11). Os dois cards
      de topo ("O que a vigilância faz" e "Onde vigiamos hoje") ocupavam meia tela com leitura que
      se faz **uma vez** e empurravam a carteira vigiada — a parte usada todo dia — para baixo da
      dobra. Agora: **faixa de duas linhas** com as siglas cobertas (`TJRJ 1º`, `TJSP 1º/2º`), o
      "N de 27 tribunais estaduais" e a ressalva; o inventário e a explicação moram no modal
      `#vigilancia-cobertura`, com botão fixo **no canto superior** ("Cobertura e limites", que
      substituiu o "Voltar" — a sidebar já leva a `/app/processos`).
      ⚠️ **O limite não foi para dentro do modal.** "Ação fora desta lista não será detectada" e
      "É amostragem, não garantia de completude" continuam na faixa, sem clique: esconder o limite
      atrás de um botão, num produto que se manifesta pelo **silêncio**, seria vender silêncio. O
      teste que crava a ORDEM (cobertura antes do preço no documento) continua valendo porque a
      faixa vem antes da coluna de preço.
      **Carteira (`Partes vigiadas`):** ganhou o compromisso mensal **da carteira inteira** (só dava
      para somar bloco a bloco na mão), chips de sigla no cabeçalho de cada parte (contar
      "2 tribunais/graus" diz o tamanho da conta; a sigla diz o **alcance**, que é o produto), a
      data da última verificação (vigilância que funciona fica calada — sem a data, "nada apareceu"
      e "nunca rodou" eram a mesma tela), documento ao lado do nome, ordem alfabética (vinha por
      `id` desc), filtro a partir de 6 partes, selo de estado por tribunal
      (`vigiando`/`pausada`/`indisponível`/`desligado`), faixa âmbar com link de recarga quando há
      pausa **por saldo**, e estado vazio com o botão de contratar junto — antes era um beco, com o
      botão só na coluna lateral, que no celular vem depois de toda a lista. Total, chips e selo
      são recalculados no toggle, sem reload. Abrir/fechar caixa virou `vigilanciaCaixa()` (eram
      duas cópias do mesmo bloco, e o desconto da sidebar já tinha divergido entre elas).

- [x] **F9 — cobertura da vigilância ≠ cobertura do monitoramento** (2026-08-03). A tela listava
      **TRT2 (1º e 2º grau)** como vigiável porque usava `coberturaDetalhada()`, que é a cobertura
      de quem endereça por NÚMERO. A unificada da Justiça do Trabalho (`tribunal/trt/processo`) só
      aceita `grau` + `numero_processo`: com CPF/CNPJ ela devolve `607` **cobrado**, sem processo
      nenhum. Assinar ali custaria a mensalidade por uma varredura incapaz de encontrar qualquer coisa
      — e o usuário não perceberia, porque este produto se manifesta pelo silêncio. Agora o roteador
      separa os dois eixos (`coberturaPorDocumento()` / `fontesPorDocumento()`, filtrando por
      `FonteProcessual::aceitaBuscaPorDocumento()`), a tela e o `assinar()` usam o de documento, e a
      recusa é específica ("neste tribunal só conseguimos acompanhar processo pelo número").
      É a mesma distinção que já mantém `trt_processos` fora do catálogo à la carte
      (`config/advocacia.php`) — e por isso a busca por CPF/CNPJ em `/app/processos` nunca ofereceu
      TRT. Junto: **vigilância pausada por indisponibilidade da origem não renova o ciclo** (cobrar
      mensalidade de quem não varre é cobrar pelo silêncio) e a pausa por cobertura é **limpa na
      primeira varredura bem-sucedida** — antes o selo "tribunal indisponível" ficava para sempre.

- [x] **F10 — primeiro ciclo e linha de base imediatos.** Assinar não espera até uma hora pelo
      scheduler: despacha um `VarrerVigilanciasParteJob` para a matriz inteira, que confirma o
      débito de cada assinatura e só então chama o tribunal. `CobrancaMonitoramento` trava a linha
      e impede débito duplicado na coincidência job × scheduler. Sem saldo pausa sem chamar; fonte
      fora do ar não cobra nem chama. Em ciclo já pago, cada dia indisponível estende
      `cobrado_ate`; ciclo vencido só renova quando a fonte reabre. O `--dry-run`, que antes cobrava
      antes de chegar ao guard, agora é realmente sem mutação.

## Cobertura — a parte que não pode ser vendida em silêncio

**Decisão do usuário (2026-08-01): a cobertura estadual fica como está — 7 dos 27 tribunais.** A
expansão para os demais estados acontece depois e é decisão dele.

Consequência dura para esta feature: "vigiamos processos novos contra seu cliente" **é falso fora
dos estados cobertos**, e o silêncio aqui é pior que em qualquer outra feature — o produto promete
justamente detectar o que o usuário não sabe que existe. Quem não sabe que existe também não
percebe que não foi avisado.

Portanto:

- a tela de contratação **lista os tribunais cobertos**, antes do pagamento;
- a assinatura declara o alcance ("vigiamos TJSP 1º e 2º grau; ação em SC não será detectada");
- quando a cobertura crescer, os assinantes existentes ganham o alcance novo sem recontratar.

## Testes

Em `tests/Feature/Monitoramento/PartesEVigilanciaTest.php` — 55 testes com os de partes.

- [x] Feature desligada: tela abre sem vender; assinar devolve 422 com o motivo; o comando não
      varre nem cobra.
- [x] Parte sem documento não pode ser vigiada e nem aparece na lista de contratação.
- [x] Tribunal fora da cobertura devolve 422; parte de outro usuário também.
- [x] Assinar duas vezes não duplica a cobrança; cancelar tira da fila; vigilância alheia dá 404.
- [x] A tela exibe os tribunais cobertos **antes** do preço e declara a amostragem.
- [x] Teto de páginas respeitado mesmo com o config pedindo 99; rodízio dá a volta.
- [x] Parte com DV inválido não vira chamada paga: o provider não é tocado e a vigilância pausa
      com `pausada_motivo = 'documento'`.
- [x] Ciclo vencido de vigilância com DV inválido não debita o cliente nem despausa a linha
      (`SEM_DOCUMENTO`) — o gate está antes do `liberarVigilancia()`.
- [x] Processo novo na relação gera alerta **alto**, com a amostragem declarada no próprio texto.
- [x] Segunda varredura sem processo novo **não** alerta de novo (a fronteira por `id` cobre).
- [x] Assinatura pausada por saldo não varre nem cobra — e **pausa, não cancela**.
- [x] O ciclo mensal cobra o preço da ASSINATURA (não o do config de hoje) e libera a varredura.
- [x] O preço vigente entra na assinatura nova sem remarcar quem já assinou.
- [x] Extrato mensal traz o número REAL de verificações, a sigla do tribunal e a ressalva.
- [x] Mês COM processo novo não recebe o extrato de "nada novo".
- [x] Vigilância que ainda não rodou não gera extrato de zero verificações.
- [x] O extrato não repete dentro do mês; feature desligada não manda extrato.
- [x] A varredura só conta a verificação que realmente consultou a fonte.
- [x] Job imediato cobra antes da linha de base; sem débito confirmado não chama o provider.
- [x] Indisponibilidade não renova nem consulta e devolve um dia no ciclo já pago.
- [x] `--dry-run` não cobra e não consulta.
- [x] O lote assina a matriz partes × tribunal/grau num submit e devolve a conta do servidor.
- [x] Repetir o lote não duplica cobrança **nem remarca** quem já assinou (preço antigo preservado
      com o config já alterado).
- [x] Combinação recusada (parte alheia, sem documento, tribunal descoberto) volta em `falhas` com
      o motivo e não derruba as boas do mesmo lote.
- [x] Teto de 200 combinações recusa **antes** de criar qualquer assinatura.
- [x] Lote com a feature desligada não vende.
- [x] A tela declara a multiplicação ("cada tribunal e grau é uma assinatura separada") e expõe o
      que já é vigiado, para a conta ao vivo não inflar o total.
- [x] A carteira agrupa por parte: duas assinaturas da mesma parte viram **um** item e um detalhe,
      com o total mensal somado, frequência e encerramento por tribunal/grau; tribunal novo entra
      pela contratação já com a parte escolhida.
- [x] Assinatura em tribunal fora da cobertura de hoje continua com "Encerrar".
- [x] `VigilanciaContratacaoTest`: revisão do lote sem escrita, já vigiada sem cobrança, parte
      alheia recusada sem vazar identidade, token + aceite, reenvio idempotente, 409 por seleção ou
      assinatura concorrente, teto na revisão, carteira com espera/pausa/verificação e processos do
      recorte.
- [x] `tests/Frontend/vigilancia.test.mjs` (Playwright, HTML real do banco de teste, escrita
      interceptada): 1440/1024/390/320 × claro/escuro, sem rolagem lateral; capturas em
      `assets-privados/vigilancia-redesign-20261016/`.

## Decisões já tomadas

- **Cobertura declarada no ato da compra**, sempre. Sem isso a feature não sobe.
- **Sem fan-out automático de páginas.** Regra dura da camada de consultas: buscar o resto é ação
  explícita e cobrada.
- **Amostragem é declarada.** Se a vigilância lê só parte da relação, a tela diz isso. "Vigilância
  parcial explicada" é produto; "vigilância total" que não é total é processo perdido.

## Decisões em aberto

- ~~**Preço e unidade**~~ — **decidido duas vezes.** R$ 49/parte/mês fixo em 2026-08-03;
  **reprecificado em 2026-08-18 para preço por CADÊNCIA** (R$ 7/3/2/1), porque o valor único só
  fazia sentido na diária e cobrava o mesmo de quem aceitava olhar 1x por mês. Falta a validação de
  MERCADO: nenhum advogado pagante disse que paga isso. Primeiro assinante é o teste.
- ~~**Percepção de valor quando nada acontece**~~ — **resolvido em 2026-08-03** pelo extrato mensal
  (F7). Fica em aberto só a calibragem: se o extrato provar pouco (cliente ainda cancelando), o
  próximo passo é incluir no corpo o que a vigilância JÁ evitou — mas isso exige medir revelia
  evitada, que a fonte não entrega.
- Assinar a parte deve **incluir** o monitoramento dos processos encontrados, ou são produtos
  empilhados? Incluir é mais simples de vender e mais caro de entregar.
- Parte com relação gigante (Vivo: 40 páginas): recusar, cobrar por faixa, ou vigiar só a página 1
  declaradamente? **O eixo mudou com o preço novo:** subir `paginas_por_varredura` deixou de ser
  opção (triplica o custo e afunda as 4 cadências), então o caminho passa a ser cadência mais
  rápida no rodízio ou cobrança POR PÁGINA — nunca teto maior em silêncio.

## Log de progresso

- 2026-09-06 — **Fechado o `607` anotado em 2026-09-01: era CNPJ de DV inválido, não instabilidade
  da origem.** O `tribunal/tjsp/segundo-grau` valida dígito verificador e devolve `607`
  **billable**; quem o alimentava era a vigilância do usuário de demonstração (`demo.video@`)
  sobre o `98765432000110` — o `$cnpjBoreal` do `VideoDemoSeeder`, vivo em produção. Treze
  chamadas de 23/08 a 04/09, R$ 2,60, uma por dia; a hora deslizava +1 h/dia porque o
  reagendamento é `now + frequência` e o tick do scheduler é horário. ⚠️ O 1º grau **não** valida
  DV: as mesmas partes voltavam `612`, igualmente billable — mesma queima, sem sintoma nenhum.
  **Guard:** `Documento::valido()` (novo; compõe `Cpf::valido`/`Cnpj::valido`) + gate em
  `VigilanciaPartes::varrerUma()` ANTES da chamada e em `CobrancaMonitoramento::cobrarVigilancia()`
  antes do débito. **Os dois são necessários**: `liberarVigilancia()` zera o `pausada_motivo`, então
  só o gate da varredura deixaria a mensalidade devolver a vigilância à fila todo mês.
  `normalizar()` **continua** tolerando DV quebrado — classificar e validar são perguntas
  diferentes, e há CNPJ de importação velha gravado que sempre classificou como CNPJ.
  PAUSA (`pausada_motivo = 'documento'`) em vez de adiar: o `VarrerVigilanciasParteCommand` só
  seleciona `null` ou `'cobertura'`, e nenhuma espera conserta um dígito verificador.
  Vigilâncias #29, #30 e #31 canceladas em produção (decisão do usuário). ⚠️ **Sobrou a #32** —
  mesmo usuário demo, `47283610000192`, também DV inválido, 12 varreduras já cobradas: fica ativa
  por ora, e o guard a neutraliza sem cancelar.

- 2026-09-01 — **O plano Corporativo passou a pagar o CUSTO na diária: R$ 4,50.** Pedido do usuário
  ("quero dar pros meus usuários que pagam o plano Corporativo o preço de custo ou o mais
  próximo"), depois de a revisão da tela expor que a escada achatava no topo: `escritorio`,
  `corporativo` e `enterprise` pagavam os mesmos R$ 5,00, enquanto todo outro eixo (`margem_onr_pct`
  25·15·10·5, `preco_avulsa_infosimples` 1,00·0,80·0,60·0,40) seguia diferenciando.
  ⚠️ **`enterprise` é o plano Corporativo (R$ 3.000)** — `corporativo` é o Escritório (R$ 1.200);
  o degrau foi para o `codigo` certo.
  **O piso é o mês PIOR, não a média.** Medidos os 84 meses de 2026–2032: os dias úteis variam de
  18 a 23, então o custo do mês vai de R$ 3,60 a **R$ 4,60** (média R$ 4,17). R$ 4,50 fica positivo
  em 75 dos 84 meses e **negativo em R$ 0,10 nos 9 meses de 23 dias úteis** — assumido, porque é
  R$ 0,10 por parte contra uma assinatura de R$ 3.000/mês. R$ 4,00 seria prejuízo em 78 dos 84.
  Custo por chamada confirmado no ledger `provedor_custos`, não em comentário: 72 chamadas
  `tribunal/tjsp/{primeiro,segundo}-grau` a R$ 0,2000, **todas billable** — `200`, `612` e `607`
  custam igual, então não existe varredura grátis.
  O desconto de plano continua FORA (`EntitlementService::descontoPercentual`); R$ 4,50 é a única
  exceção ao real inteiro e veio do custo, não de um percentual.
  Config: `VIGILANCIA_PARTE_PRECO_DIARIO_CORP` (default 4.50). `config:cache` refeito em app,
  scheduler e nos 3 workers + `queue:restart`.
  🔎 Achado de lado, não corrigido: `tribunal/tjsp/segundo-grau` devolveu `607` em 9 de 14 chamadas,
  todas cobradas — R$ 1,80 pagos sem entrega. Amostra pequena, mas vale medir antes de mexer em
  preço de novo.

- 2026-09-01 — **O modal de contratação foi refeito, e os cartões de cadência passaram a explicar o
  preço.** O modal era uma caixa de sistema: etiqueta cinza de 10px no lugar de título, `×` cru,
  duas listas sem cabeçalho com cara de `<select multiple>`, e nenhuma marcação visível de linha
  escolhida — 3 marcadas entre 28 partes não se achavam. Agora: título de 16px com a unidade de
  cobrança no subtítulo, listas em card com header próprio (rótulo · contagem · marcar todas), busca
  com ícone, colunas de altura igual (`items-stretch`), e linha marcada com fundo `#f5f9fd` + faixa
  navy via `:has(input:checked)` — CSS puro no `<style>` da view, porque `:has()` não é utility do
  Tailwind e classe inédita não sai sem `npm run build`.
  **Nos cartões de cadência entrou o preço POR VERIFICAÇÃO**, que é o que torna as quatro linhas
  comparáveis: soltos, "R$ 4,50" e "R$ 1,00" parecem caro e barato, quando a diária é a mais barata
  por trabalho entregue (R$ 0,21 contra R$ 1,00). Sem essa linha o usuário escolhe pelo número
  menor, que é o pior negócio dos quatro. O escolhido ganhou SELO de check (design system: o sinal
  forte é o selo, e com ele a borda pode ficar em 1px).
  ⚠️ **O selo é `<svg>`, não `<span>`, de propósito:** `vigilanciaCadenciaRotulo()` e o eco do painel
  leem `[data-cadencia-opcao="N"] span` — o rótulo precisa continuar sendo o PRIMEIRO `<span>` do
  cartão, senão as duas funções passam a ler o texto errado.
  ⚠️ `-mt-2` e `-mr-1` **não existem no CSS servido** e teriam saído sem efeito nenhum; trocados por
  estilo inline antes de render.
  Decidido não fatiar em etapas (a alternativa que o usuário ofereceu): as três escolhas são
  simultâneas — a cadência multiplica o que foi marcado nas duas listas, e separá-las esconderia o
  preço de quem ainda está escolhendo.

- 2026-09-01 — **A tela passou a caber num olho humano.** A view era um bloco de 10–13 px do mesmo
  cinza: nome da parte em 13 px, preço em 12, estado em 10 — nenhuma hierarquia, e o limite da
  cobertura (o requisito bloqueante da feature) tinha peso visual de rodapé legal. Aplicado o piso
  do design system (`docs/plataforma/design-system/README.md`: dado ≥ 14 px, rótulo auxiliar 11–12,
  9–10 só em metadado denso) e a **cor de ação navy `#1e4679`** — os botões e o diálogo de
  confirmação ainda usavam o `bg-gray-800`/`#1f2937`, que é o padrão anterior a 2026-08-16. Ações
  regulares foram para `.auth-control` (40 px desktop / 44 px toque). A linha da parte ganhou três
  níveis (nome · chips de alcance · linha de estado), o aviso de cobertura virou tarja âmbar, a
  cadência escolhida usa o par navy `#1e4679`/`#f5f9fd` e o gatilho do painel virou **ação textual**
  (`Ver tribunais` / `Ocultar tribunais`) em vez de `▾` solto. Sem faixa de KPIs — a resposta de
  dinheiro continua sendo a frase "R$ X/mês no total · N assinaturas", não uma grade de números.
  Nenhum contrato de JS mudou: ids, `data-*` e o gêmeo dos chips em JS foram acompanhados.
  ⚠️ O teto da lista subiu de 26 rem para 40 rem porque a linha, mais alta, passou a ser cortada ao
  meio — o que lê como tela quebrada, não como "tem mais abaixo".

- 2026-08-19 — **F14: dia útil vira regra, e a diária tem degrau por plano.** A pergunta que abriu
  isto foi do usuário: *"vamos consultar até no fim de semana?"* — e não, não faz sentido. O
  tribunal não distribui e o DJE não publica; consultar no sábado devolvia a relação de sexta e
  queimava R$ 0,20, ~9 vezes por mês na cadência diária (30% do custo do produto pago para reler o
  já sabido). Mesma classe de defeito que o `ExpedienteCartorio` corrigiu do outro lado em
  2026-08-12. Com o custo da diária caindo de R$ 6,00 para R$ 4,20, a folga foi repassada por
  plano: R$ 7 · R$ 6 (Pro) · **R$ 5 do Equipe (R$ 799) para cima**, decidido pelo usuário. O
  degrau é tabela escrita à mão, não percentual, porque `desconto_pct` devolveria R$ 5,68 — e este
  produto continua fora do desconto do tier. As 8 linhas de prod foram remarcadas de R$ 7 para
  R$ 5 (os dois donos assinam do Equipe para cima).

- 2026-08-18 — **F13: reprecificada por CADÊNCIA (R$ 7/3/2/1), desconto de plano DESLIGADO.** O
  R$ 49 fixo não era caro: era um número que só fazia sentido na varredura diária e cobrava o mesmo
  de quem aceitava olhar uma vez por mês — e o multiplicador tribunal+grau o transformava em R$ 294
  numa parte vigiada em 3 tribunais × 2 graus, que é a compra normal. Agora o cliente escolhe o
  ritmo e a conta cai para R$ 42 (diária) ou R$ 6 (mensal). Três achados do caminho: **(1)** o
  desconto do tier virou prejuízo com margem de R$ 1,00 (Corporativo pagaria R$ 5,25 por um serviço
  de R$ 6,00) e ganhou carve-out ao lado do de fonte de repasse; **(2)** trocar de cadência precisou
  de rota própria — cancelar e reassinar cobraria um ciclo inteiro na hora e apagaria a linha de
  base do acervo, fazendo todo processo conhecido parecer novo, então quem quisesse pagar menos
  pagaria mais para chegar lá; **(3)** `frequencia_dias` e `paginas_por_varredura` já eram COLUNA
  da tabela desde F1 — só o config global as escrevia, então a cadência por cliente não precisou de
  migration. As 8 linhas de prod (user 1 e a conta de vídeo demo; nenhum pagante) foram remarcadas
  de R$ 49 para R$ 7 por CLI, com `cobrado_ate` intacto: ciclo já cobrado não é refeito.

- 2026-08-03 — **F10 entregue: cobrança antes da chamada e linha de base imediata.** O scheduler
  horário deixou de ser a fronteira do primeiro ciclo. Job e scheduler compartilham a mesma trava
  financeira; indisponibilidade congela a renovação e devolve o período pago.

- 2026-08-03 — **F8 entregue: contratação em lote.** O defeito não era ergonômico e sim comercial:
  vender uma combinação por vez fazia o usuário contratar menos cobertura do que precisa, porque o
  custo em cliques crescia junto com o número de tribunais — justo o eixo que a expansão de
  cobertura vai multiplicar. O achado do caminho: `assinar` usava `updateOrCreate` e **reescrevia
  `preco_mensal` com o config de hoje** a cada reassinatura. Unitário, isso era raro; num lote, é o
  caso comum (re-selecionar a carteira para incluir um cliente novo) — teria virado remarcação
  silenciosa de quem já paga, no primeiro reajuste de preço. Assinatura viva agora volta intacta.

- 2026-08-03 — **F7 entregue: extrato mensal da vigilância.** Nasceu do risco de churn registrado
  no mesmo dia: o produto, funcionando, fica calado. Decisão que moldou tudo — **não mandar o
  extrato no mês em que houve alerta**: os dois e-mails juntos diriam coisas opostas sobre o mesmo
  período, e o que perde credibilidade é o alerta, que é o único insubstituível.

- 2026-08-01 — doc aberto; cobertura estadual congelada por decisão do usuário.
- 2026-08-03 — **F4 fechada: R$ 49/parte/mês. VENDA LIGADA** (`VIGILANCIA_PARTE_HABILITADA=true`),
  e com ela os dois testes que faltavam deixaram de ser opcionais: o caminho que DETECTA e o que
  COBRA agora estão cobertos (provider falso ponta a ponta, saldo zero pausando sem gastar chamada,
  ciclo cobrando o preço gravado na assinatura). Cobrir isso depois de ligar seria cobrir o código
  que já está tirando dinheiro do usuário.
- 2026-08-02 — **F1–F3, F5 e F6 entregues; venda TRAVADA em F4 (preço).** Tabela
  `vigilancias_parte`, `VigilanciaParte`, `VigilanciaPartes`, comando
  `monitoramento:varrer-vigilancias` (hourly, sai cedo com a feature desligada), `/app/vigilancia`
  com a cobertura declarada antes do preço. 24 testes.

### Log de 09/10/2026
- 2026-10-09 — Na escada de 09/10, combinação semanal inclusa por conta com `FranquiaPartes`:1/2/3/5/10slots, cliente×tribunal×grau, custo agregado≤R$ 0,08/verificação, intervalo≥7 dias e cap6/ciclo por combinação e limite global.

- 2026-10-09 — Contador semanal validado por teste de conta/equipe e revisão Chromium em desktop/celular, claro/escuro, sem overflow ou erros JS; frequência de 7 dias e preço fora da inclusão explícitos.

### Log de 16/10/2026
- 2026-10-16 — Redesign carteira + detalhe e contratação em três etapas na página; revisão do lote no servidor (`app.vigilancia.previa`), ativação por token com conferência de recibo; contagem estadual/federal corrigida; validado em Chromium 1440/1024/390/320, claro e escuro.
