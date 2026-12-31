---
status: concluido
atualizado: 2026-12-20
owner: Felipe
tags: [produtos, relatorios, processamento, trilha, mapa, design]
---

# Trilha de processamento do relatório (passo 4 do assistente)

> Índice: [`README.md`](README.md). Vale para os cinco tipos de `/app/relatorios` (Essencial,
> Completo, Busca de bens, Inquilino, Compra de imóvel), que compartilham o pedido e o job por etapas.
> Desenho aprovado em 13/10/2026 a partir de um protótipo comparativo (opção "com mapa do Brasil",
> escolhida contra "só a trilha"). O protótipo não é versionado.

## 1. Objetivo

A trilha do passo 4 ("Processamento") substitui as quatro barras de etapa e o texto fixo por
origens, respostas e resultados do pedido. Também permanece disponível no resultado pronto.

A trilha mostra, enquanto o relatório roda:

- **onde** o pedido está, num mapa do Brasil com as UFs do pedido;
- **o quê**: cada origem consultada, com o estado real dela;
- **por quê**: quando a etapa de processos abre, qual resultado a abriu;
- **o que já apareceu**: apontamentos que já chegaram, pela mesma régua do PDF.

**Sucesso:** o cliente acompanha um pedido do início ao PDF sem sair da tela e sem ver nenhum número
que o sistema não mediu.

## 2. Decisões

| Decisão | Motivo |
|---|---|
| Mapa do Brasil no topo, tocável, filtrando a trilha | Escolha do Felipe entre as duas variantes do protótipo |
| Sem tabela, sem migration, sem rota nova | Tudo o que a trilha precisa já é gravado pelo motor de consultas |
| Sem estimativa de "quanto falta" | Só existe a hora em que cada origem terminou, não a duração; regra de não inventar prazo |
| Estados de origem vêm do `RedeOficialPresenter` | É a mesma leitura que a tela do lote de consulta usa; rótulos idênticos nas duas telas |
| Achados usam `LeitorResultados::situacao()` | É a régua da montagem do PDF; prévia e PDF não podem divergir |
| Trilha só no acompanhamento de UM pedido (`?trilha=1`) | `paraTela()` também alimenta o histórico (até 30 pedidos) e a lista de sócios, e o polling consulta todo pedido aberto |
| "Avisar por e-mail/WhatsApp quando pronto" fica fora | Exige envio novo no servidor; candidato a fase 2 |

## 3. Comportamento da tela

### 3.1 Desktop

- **Topo:** mapa (contornos IBGE de `_mapa-ufs.blade.php`) com as UFs do pedido coloridas pelo agregado (§4.3); tocar numa UF filtra a trilha. Abaixo, um chip por UF com sigla e `respondidas/total` (`SP · 5/8`) e o chip **Nacional**. O número fica no chip, e não no desenho, porque a posição de cada UF no SVG não é medível com a aba escondida e o chip garante a área de toque.
- **Resumo em faixa acima do mapa:** o cartão de espera único (`ProgressoCard.montar`, modo denso) com a etapa atual na tarja, `respondidas de total origens` no contador, barra indeterminada e "Iniciado às HH:MM · há N min" no detalhe, recalculado a cada leitura de 4 s. No desktop, tarja e conteúdo ficam na mesma faixa, sem coluna com a altura do mapa; no celular, cartão compacto antes do mapa. Mapa centralizado com até 620 px, sem dividir largura com o cartão. Após conclusão/falha, a barra de espera é ocultada por `semMedida()`. O `progresso-automacao.js` citado antes foi apagado na F5 do cartão único.
- **Trilha:** as quatro etapas com os rótulos de `RelatorioPedido::rotulosEtapas()` do tipo. Cada
  etapa expande a lista das suas origens com o rótulo de estado do presenter. A etapa atual nasce
  aberta; as outras, fechadas.
- **Motivo de processos:** a etapa de processos (ou equivalente do tipo) traz a frase do §6, por
  exemplo "SP: processos consultados porque TJSP · certidão cível voltou positiva". Etapa avaliada
  sem nada aberto: "Nenhuma pesquisa de processos foi aberta" — nunca "certidões negativas", porque uma
  positiva pode não abrir nada (UF sem pesquisa de processos, fonte fora do ar).
- **Total que cresce:** quando a etapa de processos abre lotes, o total sobe e a trilha diz
  "+N origens" seguido da frase do motivo (§6).
- **Filtro:** tocar numa UF (no mapa ou no chip) filtra a trilha; tocar de novo limpa.
- **Achados primeiro:** “O que exige atenção” fica sempre visível antes do mapa, com valor e dados da inscrição disponíveis, procedência e ações para localizar a fonte ou abrir o lote. “O que ficou sem confirmação” separa resultados inconclusivos e fontes sem conclusão. Fontes por etapa continuam em uma coluna; somente “Últimas respostas” fica recolhida.

### 3.2 Celular (≤ 560 px de largura do contêiner)

- Cartão compacto acima do mapa, que usa a largura disponível; chips de UF (44 px) filtram as fontes.
- Mesma coluna do desktop, com achados sempre expostos e ações que empilham quando necessário. Abrir respostas recentes não oculta as etapas.
- Sem abas nem barra adicional presa no topo; o cartão conserva etapa, tempo e contagem de respostas.

### 3.3 Pronto

A trilha se fecha num resumo ("23 origens, 2 com apontamento, 1 não concluída") com a lista
expansível das etapas; os achados continuam abertos acima do mapa, e o botão de baixar e o semáforo permanecem. O polling já para no estado pronto.

### 3.4 Situações de borda

| Situação | Tela |
|---|---|
| Pedido sem UFs | Mapa do Brasil visível sem estados destacados, com aviso abaixo; na Busca de bens, “Cartórios não incluídos” explica que nenhum estado foi selecionado. Outros tipos mostram “Pesquisa sem recorte por estado”. Fontes nacionais e dados retornados continuam acessíveis; não inferir ausência de imóveis |
| Origem demora ou certidão continua em emissão | Pedido permanece processando até a entrega ou falha terminal. Pedidos avançados pela regra antiga aguardam também antes da montagem; a trilha informa "Aguardando retorno da origem para concluir o relatório" |
| `aguardando_dados` (data de nascimento recusada) | Trilha parada em Identificação, com o formulário `#rel-form-dados` que já existe |
| Compra de imóvel aguardando matrícula | Identificação ("Matrícula") com o texto de `mensagem_andamento` que já existe |
| Certidão TJMS em emissão | Estado "Aguardando emissão", com o link de `certidoes_posteriores` que já existe |
| Pedido `falhou` | Trilha congelada; erro e estorno como hoje |
| Erro ao montar um lote | Só aquela etapa mostra "Não foi possível carregar o andamento desta etapa"; o resto renderiza; erro no log |
| Resposta sem `trilha` (cache antigo, pedido do histórico) | A tela cai nas quatro barras atuais |
| A montagem inteira da trilha falha | O controller loga e devolve o pedido sem `trilha` (nunca 500); a tela fica nas barras |
| Páginas extras (lote `expansao`) | Origem própria lida do `resultado_resumo` do lote ("Buscando páginas extras · 3 de 19"): o lote não tem linha de resultado e o presenter não o enxerga |
| Lote aberto, mas sem linha de resultado ainda | Origens "Aguardando execução", sem UF até a linha existir |

## 4. Contrato de dados

### 4.1 Onde entra

`RelatoriosController::show()` (o GET da tela a cada 4 s) acrescenta `trilha` ao payload de
`paraTela()` **só com `?trilha=1`**: a mesma rodada de polling acompanha todos os pedidos abertos do
histórico, e só o pedido que está na tela precisa da trilha. A carga inicial com `?pedido=` em
`index()` também leva a trilha.

`paraTela()` não muda. Histórico, sócios e as respostas de criação continuam sem trilha.

### 4.2 Formato

```json
{
  "gerada_em": "2026-10-13T14:02:11-03:00",
  "iniciado_em": "2026-10-13T13:58:40-03:00",
  "concluido_em": null,
  "totais": {"origens": 23, "respondidas": 11, "atencao": 2, "problemas": 1},
  "ufs": {
    "SP": {"estado": "atencao", "respondidas": 5, "total": 8},
    "MS": {"estado": "consultando", "respondidas": 1, "total": 4}
  },
  "nacional": {"estado": "ok", "respondidas": 5, "total": 11},
  "etapas": [
    {
      "chave": "processos",
      "rotulo": "Processos",
      "estado": "atual",
      "motivo": [{"uf": "SP", "tipo": "certidao", "fontes": ["certidao_tjsp_civel"], "situacoes": ["positiva"]}],
      "erro": false,
      "origens": [
        {"lote": 812, "chave": "processos_tjsp", "nome": "TJSP · processos", "sigla": "TJSP", "uf": "SP", "nacional": false, "estado": "processando", "rotulo": "Em consulta", "desfecho": null, "situacao": null, "apontamento": false, "em": null, "passou_do_prazo": false, "etapa": "processos"}
      ]
    }
  ],
  "achados": [{"chave": "certidao_tjsp_civel", "nome": "TJSP · certidão cível", "uf": "SP", "situacao": "positiva", "etapa": "principal"}],
  "agora": [{"chave": "cndt", "nome": "CNDT", "uf": null, "rotulo": "Resposta recebida", "em": "2026-10-13T14:01:58-03:00"}]
}
```

No Conhecer cada origem leva também `parte`, a pergunta do resultado em que ela entra (`identidade`, `vinculos`,
`dividas`, `processos`, `trabalhista`, `integridade`); origem sem parte definida sai `null`.

`nacional: true` = origem federal (CJF, dívidas, sanções, crédito…). `uf: null` com `nacional: false` = origem estadual cujo lote ainda não gravou a UF. `lote` distingue a mesma origem em lotes diferentes (páginas extras, pesquisa por UF). `estado` da etapa reaproveita a regra atual (`feita | atual | pendente`).

### 4.3 Estado agregado por UF e Nacional

Avaliado nesta ordem, primeiro que casar:

1. alguma origem `processando`, `aguardando_retorno` ou `em_emissao` → `consultando`;
2. alguma origem `falha` → `problema`;
3. alguma origem com `apontamento` (§4.4) → `atencao`;
4. todas as origens `recebida` → `ok`;
5. senão → `aguardando`.

"Respondidas" = origens `recebida`. `nao_aplicada` não conta no total nem no estado.

### 4.4 Achados

Origens `recebida` com `apontamento: true`, na ordem das etapas. `apontamento` é a régua da capa
do PDF, num lugar só: `Semaforo::apontamento($grupo, $situacao)` — positiva nos grupos de risco
(sanção, TJ, processos, protesto, dívida, fiscal, trabalhista, judicial federal, cadastral) e
indeterminada no fiscal. 🔴 Base privada, identificação e crédito respondem "positiva" ou
"indeterminada" sem ser apontamento (a `investigativa_cpf` grava `Positiva` em todo sucesso), e nunca
viram achado, cor de atenção nem "com apontamento". Na Busca de bens, o patrimônio positivo
(imóveis, União, rural, marcas, valores, participações) também é achado. Contagem de imóveis por UF
fica fora da v1: exigiria repetir a montagem do `MontarRelatorioBens`.

### 4.5 Agora

As 8 origens com `em` mais recente, em ordem decrescente.

## 5. Montagem no servidor — `App\Services\Relatorios\TrilhaRelatorio`

Classe nova, só leitura, `montar(RelatorioPedido $pedido): array`.

1. **Lotes por etapa:** `lotesDa($etapa)` para as quatro etapas; os lotes de `expansao` (páginas
   extras) entram na etapa de processos.
2. **Origens:** `RedeOficialPresenter::snapshot($lote)` → `alvos[0].fontes`. Um relatório tem um
   alvo por lote; se vier mais de um, as origens são concatenadas.
3. **Situação:** para origem `recebida`, `LeitorResultados::situacao()` sobre
   `GerarRelatorioJob::dadosDosLotes([$lote->id])`.
4. **UF da origem:** UF do lote quando a chave é estadual; `null` (Nacional) no resto.
   - UF do lote: `_alvo_contexto.uf` da linha de resultado (gravado no início do job). Na Busca de
     bens também existe `composicao.lotes_ufs[UF] = lote`, que cobre o intervalo antes da linha.
   - Chave estadual: aparece em `relatorios.tj.*`, `relatorios.trf_processos.*`,
     `relatorios.composicao.estaduais.*` ou é aberta por UF pelo `ComposicaoBens` /
     `ComposicaoInquilino`. Federais, dívidas, sanções, identificação, crédito, CJF, SPU, SIGEF,
     INPI e BCB ficam Nacional.
5. **Passou do prazo:** etapa anterior à atual (ou pedido pronto/falhou) e origem em `processando`,
   `espera` ou `aguardando_retorno`.
6. **Motivo:** lido de `composicao.processos_motivo` (§6). Ausente → `motivo: null`, sem frase.
7. **Erro isolado:** cada lote num `try/catch`; falha marca `erro: true` na etapa, loga com
   `pedido` e `lote`, e não derruba a resposta.
8. **Cache:** `Cache::remember("relatorio-trilha:{$pedido->id}", 3, fn () => $this->calcular($pedido))` enquanto o pedido está
   aberto, para várias abas não multiplicarem as queries (2 a 8 lotes × ~4 queries). Pedido
   fechado não usa cache: não há polling.

## 6. Mudança no job — `composicao.processos_motivo`

O motivo hoje é calculado e descartado. Passa a ser gravado no mesmo `update` que grava
`composicao.processos`, sem migration.

```php
'processos_motivo' => [
    ['uf' => 'SP', 'tipo' => 'certidao', 'fontes' => ['certidao_tjsp_civel'], 'situacoes' => ['positiva']],
    ['uf' => 'PR', 'tipo' => 'sem_certidao'],
    ['uf' => null, 'tipo' => 'federal', 'fontes' => ['certidao_trf'], 'situacoes' => ['positiva']],
],
```

- **Essencial e Completo:** `GerarRelatorioJob::processosAPedir()` devolve o mapa e o motivo.
  `situacoes` guarda o que o leitor disse (`positiva`, `indeterminada`, `nao_respondeu`), porque
  "não saiu negativa" inclui "não respondeu" e a frase precisa dizer qual foi.
- **Inquilino:** `ExecutarRelatorioInquilino::processos()` sempre consulta processos nas UFs do
  pedido; grava `['tipo' => 'sempre']` por UF e o motivo de protestos quando houver.
- **Busca de bens e Compra de imóvel:** etapas de aprofundamento e vendedores não têm decisão
  condicional por certidão; ficam sem motivo na v1.

Frases (no front, a partir do `tipo`):

| tipo | Frase |
|---|---|
| `certidao` | "Abriu {tribunal} porque a certidão {natureza} de {UF} {voltou positiva / ficou indeterminada / não respondeu}" |
| `sem_certidao` | "{UF}: sem certidão do tribunal neste relatório; a pesquisa de processos é a evidência" |
| `federal` | "Abriu os TRFs porque a certidão do CJF {voltou positiva / ficou indeterminada / não respondeu}" |
| `protestos` | Apenas em trilhas históricas, para explicar uma consulta com datas já executada |
| `sempre` | "Processos consultados em todas as UFs do pedido" |

`sem_certidao` cobre UF sem certidão no `config/relatorios.php` e UF cuja certidão está fora do ar agora (o `ComposicaoEssencial` já filtra por disponibilidade); por isso a frase não diz "online".

🔴 **Depois do deploy:** `queue:restart` e conferir o PID dos workers (`docker top
oficialdata-worker-N -eo pid,etimes,cmd`); PID igual = não pegou, então `docker restart` dos três.

## 7. Front — `public/js/relatorio-trilha.js`

- Chamado por `pintarPedido(p)` quando `p.trilha` existe; senão, as quatro barras atuais.
- **Mapa:** clona o `svg.rel-mapa` do passo 3, troca as classes de seleção por `rel-trilha__uf-g`/`rel-trilha__contorno` e liga `data-filtro`, `role="button"` e `tabindex` só nas UFs do pedido. Preenchimento pelo token `--ui-tint-*-border` e contorno pelo `-text` (o `-bg` some no tema claro).
- **Repintura por diferença:** assinatura por origem (`chave|estado|situacao|em`). Só o nó que mudou
  é trocado; spinner, etapa expandida, filtro de UF e detalhes abertos sobrevivem entre ticks.
- **Estado de tela** (filtro, detalhes e etapas abertas) fica em memória por pedido; trocar de pedido limpa.
- **Listeners e timers** registrados em `window._cleanupFunctions` (SPA).
- **Acessibilidade:** UFs do mapa e chips são botões (Enter/Espaço), detalhes usam `details/summary` nativos, a trilha tem `aria-live="off"` e só a troca de etapa é anunciada (`aria-live="polite"`).
- Tipografia Inter, piso de 14 px; cores de badge por `style` inline, nunca classe Tailwind de cor.

## 8. Testes (Pest, `oficialdata-app-test-1`, sem chamada paga)

- `tests/Feature/Relatorios/TrilhaRelatorioTest.php`
  - Essencial com SP+MS: origens agrupadas por etapa, UF certa por origem, Nacional certo;
  - lote sem linha de resultado → "Aguardando execução", `uf: null`;
  - lote de `expansao` dentro de processos;
  - rótulos de etapa de Busca de bens, Inquilino e Compra de imóvel;
  - agregado por UF nas cinco regras do §4.3;
  - achados só com positiva/indeterminada;
  - `passou_do_prazo` depois de a etapa avançar;
  - lote que lança exceção não derruba as outras etapas.
- Teste do job: `processos_motivo` em certidão positiva, UF sem certidão online, CJF e protestos;
  Inquilino com `sempre`.
- Controller: `show()` traz `trilha`; o histórico do `index()` não.
- Cada asserção nova é quebrada de propósito uma vez para ver o vermelho antes de aceitar o verde.

## 9. Validação visual e entrada no ar

- Claro e escuro, desktop e celular (1440/390/320 px), contraste, foco, hover e alternância de tema.
- Pedido em andamento real é pago: só com OK do Felipe por chamada. Sem ele, validar com pedido
  pronto do histórico e com dados simulados nos estados do §3.4.
- Acesso acompanha o gate do produto; a liberação comercial para clientes autenticados em 13/10/2026 está registrada no README. A trilha não cria um gate adicional.

## 10. Fora do escopo

- Estimativa de tempo restante (volta quando houver duração medida por origem).
- Aviso por e-mail/WhatsApp quando o relatório ficar pronto.
- Contagem de imóveis por UF na Busca de bens.
- Motivo da etapa de aprofundamento (Busca de bens) e de vendedores (Compra de imóvel).

## Log

- 14/10/2026 — Resumo compacto acima do mapa ampliado, sem barra após conclusão/falha; uma coluna com fontes em largura completa, detalhes recolhíveis com nomes/explicações e aviso abaixo do mapa para pedidos sem UFs; mapa permanece visível por preferência do usuário. Regressão de filtros, teclado, polling e SPA e revisão Chromium claro/escuro desktop/celular registradas no README.

- 13/10/2026 — Revisão final (revisor independente) e correções com teste vermelho→verde: (1) achados e cor de atenção pela régua do PDF (`Semaforo::apontamento`), sem base privada/identificação/crédito; (2) motivo vazio diz "Nenhuma pesquisa de processos foi aberta"; (3) páginas extras como origem própria lida do lote de expansão; (4) barra do celular presa abaixo da topbar móvel; (5) pedido terminado decidido pelo status (PDF expirado); (6) sigla do mapa também filtra e o clone perde o estado do passo 3; (9) falha da trilha não derruba o polling. Pest 297 verdes; testes de tela verdes.
- 13/10/2026 — Trilha no ar para admin (commits `8ea070c`..`eca619f` + integração). Pest: 293 testes de `tests/Feature/Relatorios` verdes, incluindo `TrilhaRelatorioTest` (23). Tela: `relatorios-trilha.test.mjs` (módulo, 1440/390/320 px claro/escuro: filtro por chip/mapa/teclado, repintura por diferença, abas, barra presa, escape de HTML, pronto) e `relatorios-trilha-tela.test.mjs` (página real, 1440/390 claro/escuro: carga com `?pedido=`, polling com `?trilha=1` só no pedido da tela, troca de pedido, limpeza ao sair pelo SPA). Evidências em `assets-privados/relatorios-trilha-20261013/`. Validação visual nas capturas; sem pedido real em andamento (é pago) e sem chamada paga. Pendências fora do escopo: trilho do `.motion-barra` sem cor no tema escuro (componente compartilhado) e `relatorios-conteudo.test.mjs` já quebrado pelo seletor `.rel-conteudo-fechar`, que casa também com o modal de sócios.
- 13/10/2026 — Spec escrita a partir do protótipo comparativo; opção com mapa aprovada. Dados
  conferidos no código: estados do `RedeOficialPresenter`, UF em `_alvo_contexto.uf` e
  `composicao.lotes_ufs`, motivo de processos calculado e não gravado, `paraTela()` usado no
  histórico. Nenhuma linha de código alterada.

Log: 14/10/2026 — Achados deixam de ficar recolhidos: dados de leitura compartilhados com o PDF, `achados[].detalhe/lote` e `pendencias[]` no payload. Ações por teclado, clareza dos estados e revisão nos dois temas registradas no README. Nenhuma mudança de fonte/cobrança.

- 14/10/2026 — Espera de consultas/emissão sem avanço pelo tempo decorrido; montagem protegida nos cinco tipos. Prévia mobile e validações no README.
