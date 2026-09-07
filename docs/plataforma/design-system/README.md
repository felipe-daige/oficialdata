---
status: concluido
atualizado: 2026-09-03
owner: OficialData
tags: [plataforma, design-system]
---

# Design System — DANFE Modernizado

Todas as views da área autenticada (`resources/views/autenticado/`) seguem o padrão visual "DANFE Modernizado" — inspirado no layout formal de documentos fiscais brasileiros (DANFE/NF-e). Público-alvo: contadores e analistas fiscais que esperam uma interface sóbria e profissional.

**Regra geral:** NUNCA usar classes Tailwind de cor para backgrounds de badges (ex: `bg-indigo-700`). Tailwind CSS v4 compila para `oklch()` via CSS variables, que pode não renderizar em todos os browsers. Usar **sempre `style="background-color: #hex"` inline** para cores de destaque.

**Cor da marca (logo):** navy `#1e4679`. É a cor do wordmark “OficialData” e da caixa que recebe o
símbolo branco no header, sidebar, autenticação, e-mails e PDFs. O padrão visual dos PDFs gerados
(dompdf) vive em
[`../../produtos/relatorios-pdf/pdf-executivo-redesign.md`](../../produtos/relatorios-pdf/pdf-executivo-redesign.md),
não aqui (web ≠ print; dompdf não roda Tailwind).

### Cor de AÇÃO — navy, não slate (2026-08-16)

O mesmo `#1e4679` passou a ser a cor do que o usuário **aciona ou selecionou**. Antes disso a ação
usava `#1f2937`/`#111827` (dois escuros diferentes na mesma tela, aliás), e ao lado da logo o slate
lia como preto sujo em vez de cor.

| Superfície | Cor |
|---|---|
| Botão primário (`Executar`, `Continuar`, `Salvar`) | `#1e4679` inline + `hover:opacity-90` |
| Item ATIVO da sidebar — faixa `inset 3px` e ícone | `#1e4679` (`resources/css/app.css`, vale para **todas** as views) |
| Passo ativo de trilha, página ativa da paginação | `#1e4679` |
| Card/linha selecionada | borda 1px `#1e4679` + fundo `#f5f9fd` + selo de check `#1e4679` |
| **Chip de filtro ativo** | pastel: fundo `#dbeafe`, texto `#1d4ed8`, borda `#93c5fd` |

O chip foge do sólido de propósito: a faixa de filtros fica **acima** do conteúdo e, em bloco
escuro, pesa mais que o catálogo que ela filtra.

**Selecionado não se anuncia com anel grosso.** `box-shadow` de 2px em volta de 12 cards ao mesmo
tempo pesa mais que o conteúdo deles e faz o card parecer erro de validação. O sinal forte é o
**selo**; com ele, a borda pode ser de 1px. E controle de seleção (checkbox) desenhado em todo card
— marcado ou não — é ruído: quando o card inteiro é `<label>`, o input vive em `visually-hidden`
(clip, nunca `display:none` — ele precisa continuar focável e anunciado) e só o **resultado**
aparece.

`#1f2937` continua válido como **superfície escura estrutural e texto forte** — deixou de ser sinal
de ação. Implementação de referência: `resources/views/autenticado/consulta/fontes.blade.php` +
`public/js/consulta-fontes.js` (constantes `COR_ACAO*` no topo do init).

### Tema claro e escuro (2026-09-03)

O tema é transversal aos shells público, autenticado, autenticação, documentação da API, reaceite
e erros. O modo claro mantém a pintura histórica; o escuro usa os tokens `--ui-*` definidos em
`resources/css/dark-theme.css`, com superfícies azul-escuras em camadas — nunca inversão automática
nem preto puro.

- `resources/views/partials/theme-head.blade.php` resolve a preferência **antes do CSS**, evitando
  clarão claro na primeira pintura. Sem escolha manual, respeita `prefers-color-scheme`.
- `public/js/theme.js` é o controlador único. Persiste `light|dark` em
  `localStorage['oficialdata-theme']`, sincroniza abas do navegador e controles injetados pela SPA,
  e publica `oficialdata:themechange` para componentes gráficos que precisem reagir.
- `<x-theme-toggle>` é o único botão canônico. Ele aparece ao lado da marca no header da sidebar,
  no dashboard e no cabeçalho do perfil; todos refletem e alteram a mesma preferência.
- Componentes continuam usando o vocabulário existente (`bg-white`, `text-gray-*`, `border-*`,
  `.auth-control` e tokens `--od-*`). O tema escuro remapeia esse vocabulário; não se cria uma
  árvore paralela de views ou classes por página.
- PDFs e relatórios de impressão permanecem claros: são documentos, não superfícies da aplicação.

## Assinatura canônica da marca

- Componente web: `resources/views/components/brand-lockup.blade.php`.
- Símbolo recortado: `public/binary_files/logo/oficialdata-symbol-white.png`.
- Arquivo original preservado: `public/binary_files/logo/oficialdata-mark-master.jpg`.
- Ícones quadrados para favicon/metadata: `oficialdata-icon-256.png` e
  `oficialdata-icon-512.png`.
- O lockup é sempre **símbolo branco dentro da caixa navy + wordmark OficialData**. A escala pode
  mudar por contexto (`xs`, `sm`, `md`, `lg`), mas a geometria do símbolo não pode ser redesenhada,
  esticada nem recomposta.
- Header público, footer, sidebar, topbar mobile e autenticação usam esse mesmo componente. E-mail
  e PDF repetem a composição dentro das limitações do renderer.

## Padrões em arquivo próprio

O README cobre a regra geral; estes cinco tratam de um padrão específico, com o detalhe que
inflaria este arquivo. **Todos são normativos** — não são histórico.

| Padrão | Doc | Cobre |
|---|---|---|
| **Card retrátil** de certidões/fontes | [`card-retratil.md`](card-retratil.md) | Componente único: colapsado por padrão, badge de status no header, corpo por `onclick` inline (cache-robusto), modal de comprovante |
| **Cards cadastrais universais** | [`cards-cadastrais-universais.md`](cards-cadastrais-universais.md) | Cliente e Participante com a mesma anatomia de ficha |
| **Controles autenticados** | [`controles-autenticados.md`](controles-autenticados.md) | Botões, inputs e ações padronizados na área logada |
| **Filtros em mobile** | [`filtros-mobile.md`](filtros-mobile.md) | Comportamento responsivo do bloco de filtros |
| **Movimento** | [`movimento.md`](movimento.md) | Esqueleto, carregamento adiado, entrada/saída e progresso. Portão de frequência, tokens de duração e curva, e o que deliberadamente NÃO anima |
| **Cartão de espera** de job assíncrono | [`progresso-card.md`](progresso-card.md) | Componente único da pergunta "já chegou?": tarja de estado, contador de unidades, barra, chips do que está rodando, achados e ações do desfecho. Serve consulta, clearance, importação EFD/XML, canvas, drawer e vigilância — e a fronteira com `<x-status-carregando>`, `<x-progresso>` e a trilha de etapas |
| **Previews de histórico** | [`previews-de-historico.md`](previews-de-historico.md) | A linha fechada de um histórico é um preview reconhecível, não um identificador técnico. Vale para Consulta CNPJ, Importações, Clearance em lote e Busca avulsa |

> Decisões visuais **da sidebar** não ficam aqui — vivem em
> [`../sidebar.md`](../sidebar.md), junto da arquitetura de informação do componente.

## Página

| Elemento | Classe/Estilo |
|----------|--------------|
| Fundo da página | `bg-gray-100 min-h-screen` |
| Container | `w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8` |
| Título da página | `text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide` |
| Subtítulo | `text-xs text-gray-500` |

**Por que largura total (2026-08-16).** O container era `max-w-7xl mx-auto` até a sidebar virar rail
retrátil ([`../sidebar.md`](../sidebar.md)): os 192px que o rail devolve ao recolher viravam margem
morta em vez de conteúdo. O respiro agora vem só do padding. As telas de cadastro herdam o container
do componente `<x-cockpit.layout>`, não da view.

**Exceção — largura de leitura não é largura de tela.** Formulário de coluna única e página de
mensagem continuam centrados no `max-w-*` que já tinham: `usuario/configuracoes` e
`admin/kits-editar` (`3xl`), `admin/planos-editar` (`4xl`), `admin/usuarios/edit` (`5xl`),
`admin/usuarios/create` (`7xl`), `sem-acesso` (`3xl`). Os dois
formulários de cadastro que herdam `<x-cockpit.layout>` (`clientes/novo`,
`monitoramento/novo-participante`) reimpõem o limite pela `class` do componente. Tela larga com card
esticado se resolve **acrescentando coluna** à grade (`xl:grid-cols-4`), nunca voltando a limitar o
container.

⚠️ **Barra fixa não é container de página.** `position: fixed` resolve contra a viewport, não contra
o shell, então uma barra em `w-full` começa em x=0 — debaixo do rail de 64px, que está no fluxo
(`.sidebar` é `sticky`). As barras de lote (`processos/acervo`, `alertas/central`) e a de salvar do
`admin/planos-editar` continuam **centradas** por isso. Efeito colateral conhecido e aceito: uma
barra centrada na viewport fica ~32px à esquerda do conteúdo, que é centrado no shell. Alinhar de
verdade pede `padding-left` só a partir de 768px — regra de CSS nova, logo rebuild do Tailwind.

## Blocos / Seções

| Elemento | Classe/Estilo |
|----------|--------------|
| Container do bloco | `bg-white rounded border border-gray-300 overflow-hidden` |
| Header do bloco | `bg-gray-50 px-4 py-2 border-b border-gray-200` |
| Label do header | `text-[10px] font-semibold text-gray-500 uppercase tracking-widest` |
| Contagem (badge no header) | `text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded` |

### Faixa NAVY no cabeçalho da tela (2026-09-02)

Uma tela cujo cabeçalho é `bg-gray-50` como qualquer outro bloco não tem âncora: o assunto da
página pesa o mesmo que um card de canto, e a leitura vira pilha de caixas brancas. Medido em
`processos/index` (11 superfícies brancas, navy usado 3× em 488 linhas) e `processos/show`
(14 brancas, **zero** navy — a tela nunca tinha sido migrada para a cor de ação de 2026-08-16).

**O cabeçalho da tela — e só ele — usa faixa `#1e4679` sólida.** Os blocos internos seguem com
`bg-gray-50`; se todos virassem navy, nenhum seria âncora de nada.

| Sobre a faixa navy | Cor |
|---|---|
| Título | branco |
| Texto de apoio | `#bfd4ec` |
| Link no texto de apoio | `#e8f0f9` |
| **Ação principal** | fundo `#ffffff`, texto `#1e4679` |
| **Ação secundária** | fundo `rgba(255,255,255,0.12)`, borda `rgba(255,255,255,0.45)`, texto branco |

🔴 **A hierarquia dos botões INVERTE sobre o navy.** Botão sólido escuro (`#1e4679`, o primário
padrão) desaparece contra a própria faixa — o que mais contrasta ali é o branco.

⚠️ **Peso de fonte de botão `.auth-control` vai no `style`, não em `font-bold`.** A regra global
`.auth-ui .auth-control` declara `font-weight: 500` e vence a classe utilitária: o botão não fica
mais forte e nada acusa.

### Modal: um esqueleto só, em toda tela (2026-09-02)

Todo modal que pede uma decisão tem a MESMA anatomia, e ela não é negociável por tela:

1. **faixa navy** com título (e subtítulo) — a mesma faixa do cabeçalho da página, para o modal ler
   como continuação dela e não como caixa de sistema;
2. **corpo rolável** — a única parte que cresce;
3. **rodapé fixo** com o compromisso (o que se paga) e as ações.

No celular a caixa é uma **folha**: encosta na base, ocupa a largura inteira e arredonda só o topo.
Com margem dos quatro lados sobravam 358px de conteúdo, e o polegar alcança a base melhor que o
topo flutuante. Do `sm` para cima volta a ser modal centralizado.

O que isso conserta, medido nos modais de `/app/processos`: sem altura máxima nem área rolável, o
conteúdo passava da viewport do celular e o rodapé — onde ficam o custo e o botão que executa —
saía da tela sem jeito de alcançar.

| Peça | Componente |
|---|---|
| Esqueleto do modal | `<x-modal-painel id titulo subtitulo largura z fechar fechar-id :fundo :esc-externo>` (slots `titulo`, `subtitulo`, `chip`, `corpo`, `rodape`) |
| Botão do rodapé | `<x-botao-modal variante="principal\|saida\|perigo\|perigo-saida" tipo href>` |
| Fileira do rodapé | `<x-acoes-modal fechar\|fechar-id rotulo-cancelar>` |
| Botão na faixa navy | `<x-botao-faixa variante="principal\|secundaria" href>` |
| Gatilho da cobertura | `<x-botao-cobertura acao :compacto>` |
| Modal de cobertura | `<x-modal-cobertura id :tribunais titulo plano variante>` |
| Faixa de cobertura + limite | `<x-faixa-cobertura :tribunais acao>` |

**Abrir e fechar passam por `window.modalPainel(id, bool)`** (definido pelo `x-modal-painel`), nunca
por `classList` na mão: ele trava o scroll do corpo, centraliza sobre a ÁREA DE CONTEÚDO (a sidebar
ocupa 256px à esquerda no desktop, então "centro da viewport" cai torto) e devolve o scroll só
quando NENHUM outro painel continua aberto — os modais se abrem por dentro uns dos outros.

🔴 **Confirmação destrutiva leva `:fundo="false"`** — sair sem responder é a saída ambígua entre
"cancelei" e "cliquei fora sem querer" — e o **peso visual fica no botão que PRESERVA**: excluir sai
em contorno (`perigo-saida`), manter é a navy sólida que ocupa a linha.

⚠️ **`form=` para o submit.** Corpo e rodapé são divs IRMÃS no esqueleto: um `<form>` não pode abrir
no corpo e fechar no rodapé. O botão fica no rodapé e alcança o formulário pelo atributo `form` do
HTML5.

⚠️ **Botão do rodapé esconde por `style.display`, não pela classe `hidden`.** `x-botao-modal`
declara `inline-flex`, e no CSS buildado o `.inline-flex` vem DEPOIS do `.hidden` — a classe sozinha
não esconde nada, e falha em silêncio.

### Selo de estado sobre fundo escuro (2026-09-02)

Pílula sólida colorida não funciona sobre a faixa navy, e as duas tentativas erradas foram feitas
antes de acertar: o verde escuro (`#047857`) **sumiu** no navy, e o verde claro que o substituiu
virou doce chapado, fora do DANFE sóbrio.

**O que resolve é inverter quem carrega a cor:** ponto sólido de 6px + texto claro + fundo
translúcido `rgba(255,255,255,0.12)` com borda tênue. O olho acha o ponto de longe e nada disputa
com o assunto da tela.

Em fundo CLARO o mesmo selo usa a versão pastel — ex.: fundo `#ecfdf5`, texto `#065f46`, borda
`#a7f3d0`, ponto `#10b981`.

### Ação destrutiva não ocupa o canto nobre de linha de lista (2026-09-02)

`processos` mostrava "Parar de monitorar" em **toda** linha monitorada, na mesma posição em que as
linhas não-monitoradas põem o botão de assinar. Numa carteira monitorada, a ação mais repetida da
tela passava a ser desligar o produto, e o canto que deveria confirmar "está coberto" oferecia o
contrário.

⚠️ A versão anterior já tinha reconhecido o problema e resolvido **só apagando a cor** — mantendo a
posição. Meia correção: peso visual baixo não muda o fato de a ação destrutiva ser a única oferta
daquele canto.

**Regra:** o canto de ação de uma linha de lista mostra o ESTADO quando o item já está no estado
final; a ação destrutiva vive na tela de detalhe, onde o modal explica o que se perde e o que
acontece com o que já foi pago.

### Atalhos do dashboard (2026-08-21)

Grade de atalhos não é lista de botões desabilitados. Até 2026-08-21 os quatro atalhos do dashboard
eram retângulos vazios (`border-gray-300` + `text-gray-700`) e, ao lado dos KPIs, liam como campo
inativo. O padrão agora é **cartão**: tile de ícone 32px (`#eaf1fa` com traço `#1e4679`, que inverte
para navy sólido no hover), rótulo `text-sm font-semibold` em `#111827`, seta à direita (escondida
abaixo de `sm`) e altura mínima de 58px. O **primeiro** atalho de cada visão é o sólido navy — é a
ação principal daquela persona, e sem ele os quatro pesam igual.

Hover, tile e altura vivem num `<style>` do próprio partial
(`autenticado/dashboard/partials/atalhos.blade.php`): seriam classes Tailwind **novas**, e classe
nova só existe depois de `npm run build`.

## KPIs (Resumo Fiscal)

| Elemento | Classe/Estilo |
|----------|--------------|
| Grid | `grid grid-cols-2 lg:grid-cols-N divide-x divide-gray-200` |
| Label do KPI | `text-[10px] font-semibold text-gray-400 uppercase tracking-wide` |
| Valor do KPI | `text-lg font-bold text-gray-900` (NUNCA usar cores vibrantes) |
| Sub-valor (ex: R$) | `text-[11px] text-gray-500` |

## Dados descritivos padronizados

Para comparar cadastros lado a lado sem cards de alturas inconsistentes, usar os componentes:

| Componente | Papel |
|---|---|
| `<x-dados-tabela>` | Renderer universal de `label`/`valor` em células DANFE. Usa `<dl>` semanticamente, exibe `—` para ausências e aceita `mono`, `full` e `title`. |
| `<x-parte-operacao-card>` | Envelope fixo para Cliente/Participante: header, nome em até duas linhas, uma faixa de status, tabela universal e rodapé para o cadastro completo. |
| `ParteOperacaoPresenter` | Fonte única do contrato de campos, formatação e links de Cliente/Participante; também aceita fallback documental quando ainda não há perfil cadastral. |

- Entidades comparadas devem receber **a mesma quantidade de campos, na mesma ordem**.
- Há dois contratos oficiais: `completo` (nove campos, para página de detalhe) e `compacto`
  (quatro campos, para drill-down e expansíveis). Não criar um terceiro conjunto ad hoc na Blade.
- Células regulares têm altura `h-14`; célula de largura total tem `h-16`. Texto excedente usa
  line clamp e pode preservar o valor completo em `title`.
- O grid externo usa `items-stretch`, mas não cria vazio arbitrário: os componentes têm o mesmo
  contrato estrutural e valores ausentes ocupam sua célula com `—`.
- Nome, descrição/nome fantasia, situação e rodapé possuem slots de altura fixa. Sem cadastro, o
  card continua íntegro e mostra `Perfil cadastral não disponível`, sem produzir link vazio.
- Dados de volume variável (certidões, alertas, itens, eventos e vínculos) ficam fora desses cards,
  em bloco próprio. Dossiês completos, tabelas, filtros e KPIs não usam este componente.
- Cores de status e papel continuam em `style="background-color: #hex"`, conforme a regra de badges.

## Resultado de consulta: ficha de leitura

Resultado pago atende primeiro quem precisa interpretar e provar o achado — especialmente advocacia
e imobiliárias —, não quem conhece o schema do provider. O padrão de `/app/consulta/lote/{id}` é:

1. achado em linguagem direta (`Leitura rápida`);
2. fonte oficial e estado por extenso;
3. data da consulta e identificação do alvo;
4. limitações de interpretação;
5. dados enviados à fonte;
6. comprovante oficial.

- Desktop e mobile usam o mesmo markup. Não manter tabela desktop + ficha mobile com informações
  divergentes.
- Resultado único nasce aberto. Lista com vários alvos recolhe o detalhe de cada ficha e usa ação
  textual `Ver resultado completo`; chevron sozinho não comunica a tarefa.
- Texto de dado usa no mínimo `text-sm` (14 px). Rótulo auxiliar usa `text-xs` ou 11 px; 9–10 px
  fica restrito a metadado denso, nunca ao conteúdo que decide o parecer.
- Status visível usa palavra inteira (`Nenhum resultado`, `Não concluída`, `Indisponível`), não
  abreviação como `S/DADO`, `N/C` ou `INDISP.`.
- Informação fiscal (`situação cadastral`, `regime tributário`) é condicional. Não ocupa espaço
  vazio nem vira eixo da ficha de CPF, processo, imóvel ou patrimônio.
- `Ver comprovante oficial` é ação primária sólida `#1e4679`, com texto branco, 40 px no desktop e
  44 px no mobile. Fica uma única vez na ficha principal; resultado aberto não repete a ação dentro
  da fonte. No celular, PDF abre no visualizador nativo.
- Card retrátil usa título em 14 px e ação textual `Ver detalhes` / `Ocultar detalhes`; não depende
  de seta pequena para explicar abertura.

## Filtros

| Elemento | Classe/Estilo |
|----------|--------------|
| Labels | `text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1` |
| Inputs/Selects | `border border-gray-300 rounded text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400` |
| Botão primário | `bg-gray-800 text-white hover:bg-gray-700 rounded text-sm font-medium` |
| Botão secundário | `bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded` |

### 🔴 `<input type="date">` mostra o formato do NAVEGADOR, não o do documento (2026-08-31)

O Chrome monta o `dd/mm/aaaa` do date picker pela **língua da interface dele** e ignora o
`lang="pt-BR"` — medido em headless nos dois lugares possíveis, no `<html>` e no próprio `<input>`:
os três casos renderizaram `mm/dd/yyyy`. Num navegador em inglês (ou num celular com sistema em
inglês), o campo pede a data **americana** a um brasileiro.

Não é cosmético. Quem digita `03/09` querendo 3 de setembro grava 9 de março, e:

- em campo de **validade** o registro nasce com prazo errado (foi como apareceu, no token de API);
- em **filtro de período** a tela devolve um recorte silenciosamente errado — e relatório de
  período errado é o que o cliente leva para a contabilidade dele.

**Padrão para campo de data novo:** `<input type="text">` com `inputmode="numeric"`,
`placeholder="DD/MM/AAAA"` e máscara no cliente; no servidor, `App\Support\DataBr::parse`, que lê
`d/m/Y` **e** ISO (então `curl`, teste e requisição antiga não param). Valor de `old()` volta pelo
`DataBr::formatar`, senão a submissão recusada devolve ISO dentro do campo mascarado. Data ilegível
vira **erro de validação**, nunca `null` — normalizar em silêncio emitiria "sem prazo" para quem
pediu prazo. Implementação de referência: `autenticado/apis/tokens.blade.php` +
`ApiTokenController::store`.

⚠️ **Dívida conhecida:** restam **24 `<input type="date">` em 13 telas** (filtros de `/app/notas`,
`/app/clearance/notas`, `/app/clearance/historico-notas`, `/app/bi/cruzamentos`,
`/app/bi/catalogo-itens`, `/app/consulta/historico`, 4 telas de `admin/`, além de
`clientes/novo`, `investigacao` e `atualizacao-judicial/editor`). Todas com o mesmo defeito.

### Tamanho canônico dos controles autenticados

- Ações regulares usam `.auth-control`: **40 px** no desktop e **44 px** no mobile.
- `<select>` dentro de `.auth-ui` herda as mesmas alturas, fonte e alinhamento — **enquanto não
  declarar o próprio tamanho** (ver a regra abaixo).
- Paginação, botões de ícone e microações internas de tabelas são controles densos e ficam fora de `.auth-control`.
- A raiz `#app` do layout autenticado carrega `.auth-ui`; o contrato não afeta a landing pública.

### Barra de próximos passos

Telas de resultado ou detalhe com várias decisões usam `<x-proximos-passos>`. A barra distribui
as ações em uma coluna no celular, duas no tablet e fila horizontal apenas no desktop largo. A
ação principal usa o navy `#1e4679`; ações permanentes usam o slot `perigo`, abaixo de um divisor,
e nunca disputam a mesma hierarquia das ações de continuidade. Status e badges informativos
permanecem no cabeçalho da tela.

### `<select>` num formulário: quem declarou, manda (2026-08-20)

🔴 **Campo novo nasce com as MESMAS utilities dos campos que dividem a linha com ele.** É só isso —
não há helper de JS, classe especial nem ajuste inline a lembrar. O que segue explica por que a
regra precisa existir, para ninguém "consertar" o CSS de volta.

O bloco "Controles autenticados" (`resources/css/app.css`) mora **fora de `@layer`** para vencer
combinações antigas de `py-*`, e por isso vencia também o select que divide linha com `<input>` num
formulário. Medido em 2026-08-20 no card do alvo de `/app/consultas`: select **40px/14px/500**
contra inputs **32px/12px/400**, com as MESMAS classes escritas na Blade. Aparecia em qualquer
formulário compacto, e ficava óbvio quando o select era o único campo da linha (a "UF da consulta"
com a Pesquisa Prévia de bens marcada).

O critério agora é o que o autor do campo declarou, propriedade a propriedade:

| Propriedade | Canônica quando… | Do autor quando… |
|---|---|---|
| altura / padding vertical | o select não declara `py-*` | declara `py-*` |
| fonte (tamanho, altura de linha, peso) | não declara `text-xs\|sm\|base\|lg` nem `text-[NNpx]` | declara |

As duas condições são independentes de propósito: um select que só declara `py-1.5` cairia para os
**16px do `<body>`** se a tipografia saísse junto — pior que o desvio original.

**A barra de filtros (`[data-mobile-filters]`) fica FORA disso** e continua 100% canônica: lá o
`<input>` também é forçado a 40px, e soltar só o select criaria o desvio inverso (42 × 40) em toda
tela com filtro.

**Todo `<select>` da área autenticada usa `appearance: none` + seta em SVG.** Não é estética: com a
aparência nativa o Chrome **ignora `line-height`** (computa `normal`), e o select fica 1–2px mais
baixo que o input de classes idênticas — 31 × 32 no campo compacto, 40 × 42 no filtro de 13px.
Medido com `appearance: none`: 42 × 42. Sem a seta desenhada o campo perderia o indicador e viraria
uma caixa que parece aceitar digitação. O `padding-right` da seta é da regra, não do autor.

Auditoria (headless, 1440px, 10 telas): `/app/notas`, `/app/clearance/notas`, `/app/monitoramento`,
`/app/catalogo`, `/app/bi/cruzamentos`, `/app/score-fiscal`, `/app/consulta/historico` e
`/app/arquivos` ficaram sem divergência entre select e input da mesma linha.

### Raio canônico — dois valores, e só dois

| Superfície | Raio | Como se escreve |
|---|---|---|
| **Ações e campos** (`button`, `a`-botão, `input` de texto, `select`, `textarea`) | **8 px** | continua-se escrevendo `rounded` na Blade — o CSS eleva |
| **Estrutura**: blocos, headers, células, badges, KPIs | **4 px** | `rounded` |
| **Link que é card** (`<a>` envolvendo `div`/`p`/`dl`/título) | **4 px** | `rounded` — é estrutura, não ação |
| Controles **densos**: paginação, microações de tabela, chips | **4 px** | `rounded` + `text-[10px]` ou `py-0.5` |
| `checkbox` / `radio` | quadrado | inalterados — raio grande faz checkbox parecer radio |
| Pílulas e avatares | `rounded-full` | explícito, nunca alterado |

Origem: os cards **Histórico** e **Saldo** do header de `/app/consultas` nasceram com `rounded-lg`
enquanto o resto do app usava `rounded`. O raio maior venceu para o que é **clicável**; o corpo
documental (DANFE) segue em 4 px — arredondar tabela e badge transformaria o documento fiscal em
cartãozinho.

**Não escrever `rounded-lg` em botão novo.** O contrato mora numa regra única em
`resources/css/app.css` (bloco "Raio canônico dos controles autenticados", fora de `@layer`):

```css
.auth-ui :is(button, a, select, textarea, input:not([type="checkbox"]):not([type="radio"]))
    [class~="rounded"]:not([class*="rounded-"])
    :not([class~="py-0.5"]):not([class~="text-[10px]"])
    :not(:has(> :is(div, p, dl, table, ul, ol, h1, h2, h3, h4))) { border-radius: 0.5rem }
```

- `[class~="rounded"]` casa o token **exato** — quem escolheu `rounded-full`/`rounded-xl` fica intacto;
- `:not([class*="rounded-"])` protege combinações do tipo `rounded rounded-t-none`;
- `:not(:has(> bloco))` separa botão de card: **`<a>` não diz o que é, o conteúdo diz**. Botão
  embrulha inline (texto, `span`, `svg`); card embrulha bloco. Sem isso os avisos de
  `/app/clearance/alertas` — que usam a própria classe de bloco do DS dentro de um link —
  viravam cartões de 8 px.

**Densidade se mede por `text-[10px]` ou `py-0.5`, nunca por `text-[11px]`/`py-1.5`.** Neste DS
11 px uppercase é tipografia de botão regular (ver o contrato de tamanho acima). A paginação segue
protegida porque combina os dois sinais: `px-3 py-1.5 text-[10px]`.

Como a regra é CSS e não marcação, ela também alcança botão montado em string de JS
(`public/js/*.js`) — não há nada a replicar view a view. Para conferir uma tela nova, meça o
`border-radius` computado no DOM em vez de olhar o print: foi assim que apareceram os card-links de
8 px e os checkboxes arredondados, invisíveis em revisão a olho.

### Comportamento responsivo dos filtros

- O container do filtro usa `data-mobile-filters`. O script global `public/js/mobile-filters.js` cria, abaixo de 768 px, uma gaveta **Filtros** fechada por padrão e reinicializa o comportamento após navegação SPA.
- No desktop o toggle mobile fica oculto e o DOM mantém o layout original (`display: contents`). Apenas a seção **Filtros avançados** da própria view permanece retrátil.
- A listagem de notas já possui toggle próprio e usa `data-mobile-filters-native` junto de `data-mobile-filters` para receber somente o contrato de toque.
- Campos mobile têm pelo menos 44 px e fonte de 16 px (evita zoom automático no iOS). Pares de ações usam `mobile-filter-actions`; filtros segmentados usam `mobile-filter-scroll`.
- Filtros com muitas dimensões deixam busca/contexto principal visíveis no desktop e movem dimensões secundárias para `<details>` com o label **Filtros avançados**.

## Carregamento (spinner + dim) — padrão único

Toda tela que recarrega conteúdo via AJAX (filtro, troca de aba, pivot) usa o mesmo par:
**pill com spinner** no header + **escurecimento das regiões que realmente recarregam**.
Nunca só um texto pequeno "Atualizando" — não lê como carregamento.

**Markup** (`resources/views/components/status-carregando.blade.php`):

```blade
{{-- 1. no header da tela --}}
<x-status-carregando />

{{-- 2. nas regiões que a requisição re-renderiza --}}
<div data-carregando class="bg-white rounded border border-gray-300">…</div>
```

**JS** (`public/js/status-carregando.js`, carregado pelo layout autenticado):

```js
const ui = window.StatusCarregando.criar(root);                    // alvos: [data-carregando]
const ui = window.StatusCarregando.criar(root, '.bi-tab-content'); // ou por seletor

ui.iniciar();                          // spinner + dim
ui.sucesso();                          // "Atualizado", some em 1400ms
ui.erro('Não foi possível atualizar'); // vermelho, permanece
ui.status(texto, tipo); ui.carregando(bool); // primitivas (controle fino de abort)
```

Regras duras:

- **Só marcar com `data-carregando` o que de fato recarrega.** Escurecer bloco estático
  (atalhos, atividade recente) é feedback mentiroso.
- **Dim aplicado por estilo inline**, não por classe Tailwind — o helper mexe em
  `opacity`/`pointer-events`/`aria-busy`.
- **Requisição abortada/superada não apaga o status**: quem assumiu a carga é quem fecha.
  Sem isso, filtro trocado duas vezes rápido apaga o spinner com a segunda carga em voo.
- **1ª carga com skeleton não leva dim** (`comStatus(fn, { dim: false })` no dashboard de
  notas): skeleton escurecido vira ruído. Dim é pra quando há dado velho na tela.
- **Nunca escrever a tag `x-status-carregando` dentro de comentário JS em `.blade.php`** —
  o Blade compila tag de componente até dentro de comentário e quebra o compile.

Telas no padrão: `/app/dashboard`, `/app/notas/dashboard`, `/app/bi/dashboard`.

### Filtro sem botão "Filtrar"

Tela com filtro AJAX aplica **na mudança do controle**, com debounce curto (250 ms) — não
tem botão "Filtrar". O dashboard de notas foi convertido em 2026-07-29 (botão removido).
Requisitos que vêm junto:

- **debounce** pra agrupar mexidas em sequência (competência inicial + final) numa requisição;
- **descarte de resposta velha** (contador de sequência ou `AbortController`) — sem isso a
  resposta lenta de um filtro antigo pinta dado errado por cima do novo;
- **spinner + dim** conforme acima, senão a tela parece não ter reagido ao filtro.

## Tabela Desktop

| Elemento | Classe/Estilo |
|----------|--------------|
| thead tr | `border-b border-gray-300` |
| th | `px-3 py-2.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50` |
| tbody | `divide-y divide-gray-100` |
| tr hover | `hover:bg-gray-50/50 transition-colors` |
| Texto principal | `text-sm text-gray-700` |
| Valor monetário | `text-sm font-semibold text-gray-900 text-right font-mono` |

## Badges — Cores Inline (hex obrigatório)

**IMPORTANTE:** Sempre usar `style="background-color: #hex"` + classe `text-white`. Nunca usar classes Tailwind de cor de fundo para badges.

```html
<span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
      style="background-color: #HEX">LABEL</span>
```

| Categoria | Variante | Cor hex |
|-----------|----------|---------|
| **Origem** | EFD | `#4338ca` (indigo-700) |
| **Origem** | XML | `#0f766e` (teal-700) |
| **Tipo operação** | Entrada | `#047857` (emerald-700) |
| **Tipo operação** | Saída | `#d97706` (amber-600) |
| **Modelo** | NF-e, CT-e, etc. | `#374151` (gray-700) |
| **Status** | OK | `#047857` (emerald-700) |
| **Status** | Divergente | `#d97706` (amber-600) |
| **Status** | Sem Mov. / Inativo | `#9ca3af` (gray-400) |
| **Código** | NCM, CFOP | `#4338ca` (indigo-700) |
| **Quantidade** | Contagem numérica | `#374151` (gray-700) |

## Paginação

| Elemento | Classe/Estilo |
|----------|--------------|
| Container | `border-t border-gray-300 px-4 py-3` |
| Info "Mostrando X–Y de Z" | `text-[10px] text-gray-500 uppercase tracking-wide` |
| Botão normal | `px-3 py-1.5 text-[10px] text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50` |
| Botão ativo | `text-[10px] font-bold text-white rounded` + `style="background-color: #1f2937"` |
| Botão disabled | `text-[10px] text-gray-400 bg-gray-100 border border-gray-200 rounded` |

## Mobile Cards

| Elemento | Classe/Estilo |
|----------|--------------|
| Container | `divide-y divide-gray-100` dentro do bloco branco |
| Card | `px-4 py-3` |
| Labels | `text-[10px] text-gray-400 uppercase` |
| Badges | Mesmos inline hex do desktop |
| Links de ação | `text-xs text-gray-600 hover:text-gray-900 hover:underline` |

### `.tabela-cards` — reflow automático de tabela em cards (preferido para listas)

Utilitário global em `resources/css/app.css` (fora do `@layer`, em `@media (max-width: 767px)`).
Abaixo de 768px cada `<tr>` vira um card e cada `<td>` uma linha rótulo→valor; no desktop a tabela
é idêntica ao normal. **Não duplica marcação** — mantém o mesmo DOM, então o JS de seleção/ordenação
e os testes de conteúdo continuam intactos (preferir a este padrão sobre marcação dupla
`hidden md:block` / `md:hidden` quando a tabela tem interação ou muitas colunas).

Uso:
1. adicionar a classe `tabela-cards` na `<table>`;
2. em cada `<td>` que deva exibir rótulo no card, colocar `data-label="Nome da coluna"` (o rótulo
   pode ser dinâmico, ex.: `data-label="{{ $formatarChave($header) }}"`);
3. deixar sem `data-label` a 1ª célula (vira título do card), checkbox, ações e `colspan` de estado
   vazio — essas ficam empilhadas sem rótulo.

O utilitário neutraliza larguras fixas de coluna (`w-40`, `max-w-[180px]`) no mobile. Requer
`npm run build` só na 1ª vez (o CSS já está no bundle). Tabelas financeiras densas (matrizes de
apuração) **não** usam este padrão — ficam em `overflow-x-auto` com scroll horizontal limpo.

## Links e Interações

| Elemento | Classe/Estilo |
|----------|--------------|
| Link em tabela | `text-gray-900 hover:text-gray-600 hover:underline` |
| Link de navegação | `text-gray-600 hover:text-gray-900 hover:underline` |
| Expand button | `text-gray-400 hover:text-gray-700 transition-colors` |

## Exportação — botão único "Exportar" + modal de formato

**Padrão canônico (desde 2026-07-08).** Toda tela com export usa **um** botão `Exportar` que abre um
**modal de formato**; nunca 3 botões inline soltos. Substituiu o antigo `<x-export-btn>` (removido) e os
pares "PDF + Planilha". Spec: `docs/superpowers/specs/2026-07-08-exportar-botao-unico-modal-design.md`.

**Fluxo:** `Exportar` → modal lista os formatos → ao escolher: (a) se o formato precisa de opções, abre um
**2º modal** encadeado; (b) senão baixa direto → em ambos, mostra o **overlay de carregamento** até o
arquivo chegar.

### Componentes

| Componente | Papel |
|---|---|
| `<x-export-menu id titulo descricao overlay>` | Botão único + `<x-modal>` de formato. Usa sempre o tamanho canônico `.auth-control`. |
| `<x-export-grupo label>` | Legenda de grupo dentro do modal: **`Documento`** (PDF) e **`Planilhas`** (XLSX/CSV). |
| `<x-export-option format …>` | Uma linha do modal. `format` = `pdf`\|`xlsx`\|`csv`. Três modos (abaixo). |
| `<x-download-overlay id texto>` | Spinner de carregamento (fullscreen), togglado pelo option. |

### Três modos do `<x-export-option>` (mutuamente exclusivos)

| Modo | Props | Quando |
|---|---|---|
| **GET** (iframe) | `path`, `query`, `extras`, `cliente-select` | Escopo vem de filtros na URL/selects (BI, Catálogo, Resumo, Alertas). |
| **POST `ids[]`** | `post-path`, `ids-fn`, `vazio-msg` | Escopo é a **seleção** da grade. `ids-fn` = nome de `window.<fn>()` que devolve os ids. |
| **Encadeia 2º modal** | `opens-modal` | O formato precisa de opções extras (ex.: PDF do BI → escopo + dossiês). |

- Todos os modos: limpam o cookie `bi_download`, mostram o overlay e fazem **poll da PRESENÇA** do cookie
  (o valor é criptografado pelo Laravel) para fechá-lo. O controller anexa o cookie via
  `SetsDownloadToken::comTokenDownload($resp, $request)` quando recebe `download_token`.
- **POST com overlay:** o form vai num `<iframe name>` (`fm.target`) — a página não navega e o cookie
  chega igual ao GET. É assim que Clientes/Participantes (POST `ids[]`) ganham o spinner.
- Cache-robusto: **onclick inline, sem JS-file** (imune ao cache de 1h dos `public/js/*`). Mesmo racional
  do `<x-modal>`/`<x-download-overlay>`.

### Copy e ícones (obrigatório)

- **XLSX e CSV são planilhas** — rótulos **"Planilha Excel (.xlsx)"** e **"Planilha CSV (.csv)"**, sob a
  legenda `Planilhas`; o PDF fica sob `Documento`.
- Cada option tem **2 linhas**: `descricao` = o que vem **dentro** do arquivo (específico da tela, ex.
  "uma linha por cliente…"); `diferenca` = o que o **formato** é (default no componente, sobrescrevível).
  Diferença padrão: PDF = documento pronto p/ ler/imprimir; XLSX = formatado, abas, números (soma/pivota);
  CSV = texto puro, 1 tabela, universal. **Exceção:** onde o CSV é ZIP multi-seção (BI), sobrescrever a
  `diferenca` (a frase "uma tabela só" seria falsa).
- **Ícone e tinta por formato** (hex inline — regra de badges vale aqui): PDF folha `#b91c1c` · XLSX grade
  `#047857` · CSV linhas `#1d4ed8`. Nunca o mesmo ícone genérico para os três.

> **Armadilha Blade (design system de componentes):** nunca escrever uma tag `<x-algo>` **literal** em
> comentário (`//`, `{{-- --}}`, dentro de `@php`/`<script>`) — o Blade a compila como componente real e
> quebra a view. `compileString()` não detecta; o gate é **compilar + `php -l` + render HTTP**. Grep de
> defesa: `grep -rn "//.*<x-" resources/views/`.

## Sidebar — Arquitetura da informação

A sidebar autenticada segue cinco domínios, nesta ordem:

- `Painel`: visão geral, arquivos e status operacional; Alertas permanece como ação fixa da marca.
- `Consultas`: produtos transversais — consulta avulsa e monitoramento recorrente de CNPJ.
- `Direito`: monitoramento processual, acervo, prazos, vigilância, cálculos e cobertura de tribunais.
- `Fiscal`: notas, importações, Clearance e Inteligência Fiscal (BI, resumo e score).
- `Cadastros`: empresa, clientes e participantes.

`Direito` é expansível e nasce aberto para advogado; `Fiscal` nasce aberto para contador; a visão
imobiliária começa com os dois blocos especializados recolhidos. Isso é empacotamento visual, não
permissão: deep links autoabrem a seção e nenhum destino é removido. Ao criar uma tela, primeiro
definir seu domínio; não promover fluxos internos a seções ou wrappers intermediários.

## Gráficos (ApexCharts)

| Elemento | Valor |
|----------|-------|
| Cor de barras (série única) | `#374151` (gray-700) |
| Grid | `borderColor: '#e5e7eb'` (gray-200) |
| Donut (multi-categoria) | `['#374151','#047857','#d97706','#dc2626','#7c3aed','#0891b2','#ea580c','#65a30d','#db2777','#4f46e5']` |
| Labels de gráfico | `text-[10px] font-semibold text-gray-400 uppercase tracking-wide` |

## Alertas

| Elemento | Classe/Estilo |
|----------|--------------|
| Container | `bg-white rounded border border-gray-300 p-4` |
| Borda lateral colorida | `border-l-4` + cor contextual (danger: `border-l-red-500`, warning: `border-l-amber-500`, info: `border-l-blue-500`) |
| Texto | `text-sm text-gray-700` |

## Views já convertidas (referência)

- `autenticado/importacao/efd-nota.blade.php` — detalhe da nota fiscal
- `autenticado/notas-fiscais/index.blade.php` — listagem de notas
- `autenticado/catalogo/index.blade.php` — catálogo de produtos
- `autenticado/bi/index.blade.php` + `public/js/bi.js` — BI Fiscal dashboard
- `autenticado/dashboard/index.blade.php` — Dashboard principal
- `autenticado/clearance/index.blade.php` — Clearance Dashboard
- `autenticado/clearance/notas.blade.php` + `public/js/clearance-notas.js` — Clearance Verificar Notas
- `autenticado/clearance/buscar.blade.php` + `public/js/clearance-buscar.js` — Busca avulsa de DF-e
- `autenticado/resumo-fiscal/index.blade.php` — Resumo Fiscal

**Padrão de exportação (botão único → modal)** aplicado em: BI Fiscal, Catálogo de Itens, Resumo Fiscal,
Alertas (central), Clientes, Participantes e Clearance (resultado do lote). Componentes: `resources/views/components/export-menu.blade.php`,
`export-option.blade.php`, `export-grupo.blade.php`.

## Views pendentes de conversão

Não há uma frente ampla de conversão aberta. A dívida visual autenticada foi fechada em
2026-04-15; novas entradas aqui exigem regressão específica reproduzida, não uma varredura genérica.

## Log de progresso

- 2026-09-03 — `/app/suporte` ganhou cabeçalho navy, formulário com hierarquia e estados de campo
  acessíveis, contexto de erro legível e cards laterais de canais e orientação responsiva.
- 2026-09-03 — Tema claro/escuro global com prepaint sem flash, preferência persistente,
  sincronização entre sidebar/dashboard/perfil e cobertura dos shells público e autenticado.
- 2026-08-31 — Criado `<x-proximos-passos>` e aplicado a resultados de consulta/clearance,
  perfis de cliente/participante e detalhes de importação EFD/XML. Ações destrutivas passaram a
  ter faixa separada.
- 2026-08-30 — Ficha responsiva de resultado substituiu tabela desktop + ficha mobile; tipografia
  de leitura subiu para 14 px, estados ficaram por extenso, chevrons deram lugar a ações textuais e
  comprovante oficial virou botão primário navy com alvo de toque móvel.

- 2026-08-20 — `<select>` parou de ser forçado ao tamanho canônico quando declara o próprio `py-*`
  + tamanho de fonte, e toda a área autenticada passou a desenhar a seta com `appearance: none`
  (única forma de o select respeitar `line-height` e casar com o input ao lado). Helper
  `alinharSelectComInputs()` de `public/js/consulta-fontes.js` removido; 4 selects de
  `/app/consultas` alinhados ao campo de busca. Ver "quem declarou, manda".
- 2026-08-16 — Documentado o lockup OficialData compartilhado e corrigido o estado da conversão
  visual autenticada.
