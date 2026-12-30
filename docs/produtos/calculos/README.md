---
status: em-andamento
atualizado: 2026-12-23
owner: OficialData
tags: [produtos, calculos]
---

# Cálculos

## Leitura dos PDFs — 14/10/2026

- [x] Memórias simples/completa e custo: resultado antecipado, corpo 11 pt, tabelas 10 pt e apoio 9 pt; total de custo lê os centavos canônicos. [Inventário, evidências e limites](../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


Área das **calculadoras jurídicas e simulações tributárias** do OficialData. Cada calculadora responde a uma pergunta
diferente, tem motor próprio (e tabelas quando persiste cálculos), e **nenhum total cruza de uma para a outra**. O que elas
compartilham é a listagem, a porta de criação e um conjunto de convenções.

Documentação por calculadora:

- [Atualização de Débito Judicial](atualizacao-judicial.md)
- [Cálculo de Custo de Processo](custo-processo.md)
- [Assistente em etapas — cumprimento de sentença e atualização simples](assistente.md) (implementado)

## Calculadoras dentro da Clara — 13/11/2026

- [x] Os quatro fluxos existentes abrem em cartões com etapas na conversa do assistente IA, com ampliação, respostas por mensagem/campos e rascunho privado da conversa. Os três jurídicos salvam somente após confirmação; o tributário continua sem salvar na lista/exportar. Motores e exports são os mesmos das telas independentes. [Contrato e validação](../assistente-ia/README.md#cálculos-em-cartões--13112026).
- Log: 2026-11-13 — Editores oficiais integrados ao chat; o autosave das telas independentes permanece, e a ponte no chat guarda rascunho até a confirmação humana.

## As calculadoras

| Calculadora | Pergunta que responde | Resultado | Estado |
|---|---|---|---|
| **Atualização de Débito Judicial** | Quanto vale **hoje** um valor de outra data? | Valor atualizado + juros + multa + honorários | ✅ Em produção |
| ↳ **Assistente** (porta em etapas da mesma calculadora) | Quanto o réu deve no cumprimento de sentença / quanto vale hoje | Total devido, com multa e honorários do art. 523 | ✅ Em produção ([assistente.md](assistente.md)) |
| **Cálculo de Custo de Processo** | Quanto **eu gasto** para tocar o processo? | Custo total no período + custo líquido | ✅ Em produção |
| **Simulador de regimes tributários** | Qual a carga anual estimada de cada regime? | Tributos por regime, impedimentos informados e menor carga do cenário | ✅ Simulação sem persistência |
| **Honorários** | Quanto **cobrar** pelo trabalho? | — | ⏳ Não construída |

A separação não é arbitrária: são três perguntas que um advogado faz em momentos distintos do
mesmo caso, com insumos distintos. Juntá-las num cálculo só produziria um número que não
significa nada — daí a regra de ouro da área: **nenhum total de uma calculadora entra na outra.**

Honorários já ocupa um slot desabilitado no seletor de "Novo cálculo", para o usuário saber que
está vindo em vez de procurar um menu que não existe.

- [x] 2026-10-01 — Custo de processo em três etapas didáticas, com resumo ao vivo e revisão antes de salvar/exportar.

- [x] 2026-10-08 — Atualizar um valor aceita parcelas mensais, juros por vencimento e PDF/Excel discriminados ([contrato](assistente.md#pagamento-em-parcelas-2026-10-08)).

## Navegação — 2026-09-25

- [x] Atualizar um valor alinhado ao design do cumprimento de sentença: valor destacado, período separado, opções de juros explicadas e identificação acessível.

- [x] Design do assistente de cumprimento de sentença: hierarquia, seleção, progresso, navegação e resultado responsivos.

- [x] Trilha `Home › Cálculos › <tipo>`, respeitando `?fluxo=sentenca|atualizacao` e com retorno à lista. Criação sem fluxo usa Atualizar um valor.
- Log: 2026-09-25 — Corrigidos agrupamento e rótulo da topbar no primeiro render e na navegação SPA.

## Simulador de regimes tributários (2026-10-06)

- [x] Resultado abre com projeção de 2026–2033 por regime, menor estimativa elegível por ano e indicação de impedimentos/ausência de estimativa. Mantém entradas constantes, sem inflação/crescimento; detalhamento por ano acessível apenas no resultado, em “Ver composição de”, sem alterar a projeção completa.

- [x] Assistente em quatro etapas: Empresa → Valores → Condições → Resultado, validação progressiva, resumo ao vivo, edição e nova simulação. Campos monetários começam vazios; a etapa Empresa pede apenas a atividade. A composição no resultado abre no ano atual disponível.
- [x] Estudo do HTML e dos dois textos em `calculadora-joao/`, integração, validação e revisão visual.
- URL autenticada: `/app/calculos/regimes-tributarios`; `/app/calculos/calculadora-joao` e `/calculos/calculadora-joao` redirecionam (302).
  Acesso nos cartões, no seletor de novo cálculo, na palette, nos atalhos do dashboard e no CTA da landing. Usa os gates existentes de Cálculos.
- `CalculosController::regimesTributarios` entrega partial em AJAX e shell no acesso direto.
  View `autenticado/calculos/regimes-tributarios.blade.php`, CSS isolado `public/css/regimes-tributarios.css`,
  motor e apresentação em `public/js/regimes-tributarios.js`; boot idempotente registrado no SPA.
- Comparação anual de lucro real, presumido, Simples e Simples híbrido (desde 2027), anos
  2026–2033, anexos I–V/Fator R, sublimite, encargos e restrições informadas. O motor do HTML
  foi separado do DOM, mantendo suas tabelas e aproximações. Esta ferramenta é uma simulação
  transitória no navegador: **não salva, não exporta, não cobra e não integra o UNION dos cálculos salvos**.
  Não há tabela ou migration nova nem duplicação de motor PHP/JS.
- Ajustes sobre o original: validação estrita dos números (sem NaN virar zero ou aceitar `1abc`),
  faturamento positivo, folha/compras não negativas, percentuais 0–100, prejuízo permitido,
  moeda com centavos e invalidação do resultado durante preenchimento inválido.
  Setor financeiro sinaliza obrigatoriedade, mas não estima valores com CSLL genérica de 9%.
  O badge obrigatório tem prioridade sobre menor carga.
- LC 224/2025: CSLL de 2026 considera acréscimo só nos três últimos trimestres.
  Com receita uniforme, a base é `pCS * R + pCS * 0,1 * max(0, R - 5 milhões) * 0,75`;
  nos anos seguintes o fator é 1. IRPJ mantém o acréscimo anual completo.
  Referência: [Receita Federal, perguntas e respostas da LC 224/2025](https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/perguntas-e-respostas/beneficios-fiscais/perguntas-e-respostas-reducao-dos-incentivos-e-beneficios-tributarios-v3-final.pdf/@@download/file).
- **Limitações explícitas:** receita uniforme usada também como RBT12 e receita do ano anterior;
  adicional IRPJ anualizado em R$ 240 mil; compras como base única de créditos; sem LALUR,
  IPI/ST, regimes especiais ou tributação de dividendos. As partilhas herdadas do HTML para
  Simples híbrido são aproximações, não tabelas oficiais homologadas da transição; CBS/IBS
  de referência são parâmetros de cenário. Hospital e transporte permanecem agrupados no
  modelo fornecido, sem validação de enquadramento/ICMS/ISS por atividade. A tela evidencia
  esses limites e não confirma elegibilidade fiscal. Não constitui apuração oficial de tributos.
- Janela de opção de 2027 conferida no [comunicado oficial do CGSN](https://www.gov.br/fazenda/pt-br/assuntos/noticias/2026/agosto/cgsn-atualiza-regras-do-simples-nacional-para-adequacao-a-reforma-tributaria-do-consumo).
- Validação: 10 testes Node (cenários manuais, limites, prejuízo, CPP, restrições, transição,
  CSLL 2026 e 816 combinações de atividade/ano/faturamento); 3 testes Pest/8 asserções
  (auth, partial e shell); Pint e build Vite aprovados. Chromium sobre a partial renderizada
  pelo Laravel e CSS real em 1440/390/320 px, claro/escuro, alternância, foco, campos inválidos,
  atividade, ano e reinicialização SPA. Cartão, seletor e listagem também revisados nos dois temas;
  cabeçalho/CTA corrigidos para contraste e estado vazio esclarece a ausência de persistência tributária.
  Revisão visual das partials sem sessão de usuário real.

## Listagem única — `/app/calculos`

Uma tela lista os cálculos salvos de **todas** as calculadoras, com filtro por tipo.

Antes eram duas listagens, uma por calculadora. Trocamos em 2026-07-31 por dois motivos:

1. **O modelo mental do usuário é "meus cálculos".** Advogado procurando o que fez semana passada
   não lembra se foi uma atualização ou um custo.
2. **A sidebar não escalava.** Duas entradas viravam três com Honorários, e a seção CONSULTAS já
   disputa espaço com o bloco FISCAL (que teve que virar colapsável por comprimento).

`App\Http\Controllers\Dashboard\CalculosController` monta a lista com um **`UNION ALL`** das duas
tabelas, envolvido em subquery e paginado no banco.

```
SELECT id, 'atualizacao'::text as tipo, ... FROM calculos_atualizacao   WHERE user_id = ?
UNION ALL
SELECT id, 'custo'::text       as tipo, ... FROM calculos_custo_processo WHERE user_id = ?
```

Três decisões que o código carrega e que é fácil desfazer sem querer:

- **Paginação no banco, não em PHP.** Buscar as duas listas e juntar em memória quebraria a
  paginação: a página 2 do merge não corresponde à página 2 de nenhuma das duas consultas.
- **Casts explícitos (`::text`, `::integer`, `::bigint`).** O Postgres exige que as colunas dos
  dois lados do UNION tenham o mesmo tipo, e `null` puro é `unknown`.
- **Nome do cliente em consulta em lote.** O UNION devolve `stdClass` cru e não aceita o eager
  loading do Eloquent, então os nomes vêm numa query só, depois da paginação. `cliente_nome`
  precisa ser atribuído em **toda** linha antes de a view tocar nela — inclusive nas sem cliente,
  senão é `Undefined property` na primeira linha sem vínculo.

### Por que não existe coluna "Valor"

Porque as duas calculadoras não têm um valor comparável, e forçar uma coluna significaria mentir
em metade das linhas:

- `calculos_custo_processo` **guarda snapshot** de `total_cents` — a conta é aritmética pura sobre
  dados próprios, então o número salvo continua correto.
- `calculos_atualizacao` **não guarda, de propósito** — o valor depende de série de índice externa
  (IPCA, SELIC) e muda todo mês. Um snapshot seria número velho apresentado como atual.

A solução é uma **segunda linha sob o título**, onde cada tipo resume o que sabe dizer:

```
Execução de sentença          [Atualização]   Tema 810 · 4 lançamentos
Reclamatória trabalhista      [Custo]         12 meses · R$ 48.320,00 · 9 linhas
```

### Layout da listagem (2026-09-25)

Faixa navy → **Começar um cálculo** com quatro cartões de mesma hierarquia (ícone, descrição e
"Começar cálculo") → **Meus cálculos**, com busca no cabeçalho e abas em uma linha própria.
No celular, os cartões ficam em uma coluna com descrições visíveis; as abas permitem rolagem
horizontal. Honorários fica como nota "Em breve", sem ocupar uma quarta opção desabilitada.
Tabela com `tabela-cards` no mobile e "Abrir" por linha. Cores seguem os tokens dos temas claro/escuro.

- [x] 2026-09-25 — Redesign da entrada `/app/atualizacao-judicial` (redirect para a lista filtrada): cartões, busca, abas e alvos de toque.

- Linha nascida no **assistente** mostra o fluxo ("Cumprimento de sentença · assistente"), lido de
  `respostas_assistente->>'fluxo'`, e não o regime — que lá é `personalizado` por construção.
- **Recém-salvo destacado:** `respostaSalvo` dos dois controllers faz flash de
  `calculo_salvo = "{tipo}-{id}"` e a listagem pinta a linha (`data-recem-salvo="1"`).
- A aba "Todos" tem chave `''`, não `null`: chave null de array PHP vira `''` e a aba nunca
  acendia.

## Salvamento automático (2026-10-02)

- [x] Rascunhos na conta desde a primeira edição real; abrir a tela vazia não cria registro.
- Assistente, atualização avançada e custo usam `public/js/calculo-autosave.js`: debounce de
  600 ms, fila serial, indicador de salvamento e tentativa novamente. O navegador guarda somente
  alterações ainda não confirmadas, por usuário/tipo/ID ou UUID de criação.
- `POST /app/calculos/rascunho` aceita preenchimento incompleto com `{editor, etapa, dados}`.
  `RascunhoCalculoController` usa escopo de conta, valida cliente, limita o corpo a 256 KiB,
  serializa a criação por UUID e rejeita revisão antiga (409). Retry idêntico não duplica.
  Conflito oferece “Carregar versão da conta”, com confirmação antes de descartar alterações locais.
- As tabelas de cada calculadora têm `rascunho` jsonb nullable, `chave_rascunho` UUID único por
  usuário e `revisao` integer. Nenhuma tabela ou migration nova. Delta aditivo aplicado ao banco
  em 2026-10-02; migrations existentes editadas para instalações novas.
- Resultado válido no assistente, revisão válida no custo ou prévia válida no avançado envia
  `PUT` ao mesmo ID com `automatico=true` e `revisao`. Validação e cálculo continuam no PHP;
  apenas depois do sucesso o rascunho é limpo. Nome vazio recebe título automático editável.
- A conclusão fica na tela, sem redirect. “Salvar agora” é uma tentativa adicional; endpoints
  antigos sem `automatico` mantêm o contrato de nome obrigatório e redirect à listagem.
- Edição posterior volta a rascunho; a tela invalida a prévia e o export até recalcular. A lista
  mostra **Rascunho / Continuar**, sem apresentar totais antigos como resultado do novo estado.
  Reabrir recupera a etapa e as entradas; cálculos concluídos conservam sua porta de entrada.
- [x] Mobile: banners compactos, quatro etapas do assistente visíveis na largura do celular, sem rolagem;
  explicação do custo recolhida na revisão, fora do preenchimento.

- 🔴 **O prefixo nu redireciona só em GET.** `Route::redirect('/', …)` registra ANY; com
  `route:cache` o matcher compilado entregava o `POST /app/atualizacao-judicial` (e
  `/app/custo-processo`) ao redirect, e **nenhum cálculo foi gravado em produção de 2026-07-31 a
  2026-09-25** (tabelas vazias). Sem cache a rota POST posterior sobrescreve a do redirect, então a
  suíte passava. Guarda: `tests/Feature/Calculos/RedirectNaoEngoleEscritaTest.php`, que compila a
  coleção como o `route:cache`.

### Exclusão pela listagem

Cada cálculo ou rascunho tem **Excluir** ao lado de Abrir/Continuar, com alvo de toque de 44 px.
A confirmação usa `x-modal-painel`, com cabeçalho navy, identificação do tipo e título, aviso de
exclusão definitiva e botão vermelho. No mobile, abre como painel inferior com ações de largura
completa. Cancelar recebe o foco inicial; Escape fecha, Tab permanece no modal e o foco retorna
ao botão de origem. O envio bloqueia cliques duplicados. Usa os endpoints DELETE existentes,
com CSRF e escopo da conta, e retorna à lista com confirmação da remoção.

Comportamento em `public/js/calculos-lista.js`, inicializado também pela navegação SPA. Validado
no Chromium em 320, 390 e 1280 px: abertura, cancelamento, teclado e envio único com DELETE
simulado. Suíte de features de cálculos: 32 testes e 151 assertions passando.

## Seletor de "Novo cálculo"

Com mais de uma calculadora, o botão "Novo cálculo" é ambíguo. A listagem não decide sozinha: o
botão abre um modal que pergunta qual conta o usuário quer fazer.

- Markup: `resources/views/autenticado/partials/modal-novo-calculo.blade.php`
- Comportamento: `public/js/novo-calculo-modal.js`, registrado em `resources/js/spa.js`

O gatilho é qualquer elemento com `[data-abrir-novo-calculo]`, e a escuta é **delegada no
`document`** — o botão vive fora do modal e é re-renderizado a cada troca de tela do SPA.

> **Armadilha já paga:** todo bundle de página deste repo precisa de um bloco de boot próprio
> (`DOMContentLoaded` / chamada imediata). O SPA só chama `window.init<Pagina>` nas **navegações**;
> num hit direto na URL o arquivo é executado mas ninguém chama a função. O modal nasceu sem esse
> bloco e não abria até o usuário navegar para outra tela e voltar.

## Convenções que toda calculadora segue

Contrato da área. Quem construir a de Honorários herda tudo isto:

### Dinheiro

**Inteiro em centavos, sempre.** Nenhum valor monetário vira float no caminho. A divisão por 100
acontece só na borda de exibição (`Dinheiro::brl()`, planilha, PDF).

Onde há multiplicador não-inteiro (4,33 semanas/mês, fator de correção), **cada linha arredonda
uma vez, no fim**, e o total é a soma de linhas já arredondadas — assim o que a tela mostra linha
a linha fecha com o rodapé, sem centavo órfão.

### Escopo de conta

Este repo **não tem global scope de tenant** nem coluna `tenant_id`. O escopo é explícito por
`user_id` em cada query.

- Cada model tem `scopeDoUsuario()`, e o controller **sempre** o aplica.
- **Route-model binding é proibido** nestes controllers: `Calculo $calculo` na assinatura
  resolveria por ID puro e serviria o cálculo de outra conta.
- `user_id` fica **fora do `$fillable`**: o dono vem do usuário autenticado, nunca do payload.
  Vale para o pai e para os filhos.
- `cliente_id` é validado com `Rule::exists()` escopado ao usuário — guard anti-IDOR.

### Persistência

- **Filhos são substituídos inteiros no update.** A tela manda sempre a lista completa; casar
  linha a linha só criaria caminho para órfão.
- Campo derivado **nunca é aceito da tela**. Onde há snapshot de total, ele é recalculado a partir
  do payload validado — um cliente adulterado poderia forjá-lo.

### Telas

- **Prévia ao vivo**: a tela recalcula por `POST .../previa` a cada edição (debounce 400 ms), sem
  persistir por esse endpoint. O autosave grava o rascunho separadamente e conclui após a prévia válida.
- **O total nunca é calculado no front.** Toda soma vem do motor em PHP; o JS só desenha. Duplicar
  a aritmética criaria duas verdades, e a que o usuário exporta seria a do PHP.
- **Resposta fora de ordem**: cada requisição de prévia carrega um número de sequência; só a
  última pinta a tela.
- **Export travado durante recálculo**, senão dá para baixar o PDF do cálculo anterior ao que está
  no formulário. E o controller **recusa export sem nenhuma linha com valor** (422) — a tela
  desabilita o botão, mas isso fecha o caminho por teclado, replay de request ou script.
- **"Como funciona" vive no editor, não na listagem.** É onde a conta está sendo feita. Cada
  calculadora tem o seu, num `<details>` colapsado, e um não aparece na tela da outra.
- **A ajuda lê o próprio motor.** Rótulos, base legal e constantes saem das classes, não de texto
  solto, e há teste cravando isso — se o motor mudar e o texto não acompanhar, o teste cai em vez
  de a documentação envelhecer calada.

### SPA

Contrato de `resources/js/spa.js`: navegação AJAX recebe só a partial; hit direto na URL recebe o
layout completo com a partial em `initialView`. O `RespondeAjax::isAjaxRequest()` decide.

Bundles de página são JS puro em `public/js/*.js`, expõem `window.init<Pagina>`, registram-se no
mapa `_spaScriptInitializers` e têm trava de idempotência (`dataset.<algo>Init`) — o SPA chama o
init a cada navegação e sem a trava os listeners empilham.

### Cobrança

**Nenhuma calculadora consome saldo nem tem gate de entitlement.** Não há provedor pago envolvido:
as séries de índice vêm de fontes públicas gratuitas (IBGE/SIDRA para o IPCA, IPEADATA, BCB) e ficam cacheadas; o custo de
processo é aritmética pura. Se alguma calculadora futura precisar de fonte paga, isso muda — e a
decisão tem que ser explícita, não herdada.

## Como adicionar uma calculadora nova

Checklist derivado das duas existentes. Ordem importa pouco, exceto que o motor vem primeiro
porque é ele que define o formato da memória.

1. **Motor** em `app/Services/<Nome>/Motor<Nome>.php` — função pura, sem I/O, recebe o payload e
   devolve a memória (linhas + totais + avisos). É o que os testes atacam de frente.
2. **Migration** com tabela pai + tabela de linhas. Pai leva `user_id` e `cliente_id` (nullable —
   cálculo avulso é válido).
3. **Models** com `scopeDoUsuario()`, `user_id` fora do `$fillable`, casts de centavos para `integer`.
4. **FormRequest** com as regras, relaxando título e obrigatórios na prévia e nos exports.
5. **Controller** com `create`, `show`, `store`, `update`, `destroy`, `previa`, `exportarPdf`,
   `exportarExcel`. Sem `index` — a listagem é a compartilhada.
6. **Rotas** em `routes/web.php`: literais (`/novo`, `/previa`) **antes** de `/{calculo}`, senão o
   `whereNumber` devolve 404 em vez de abrir a tela. O prefixo nu redireciona para
   `/app/calculos?tipo=<slug>`.
7. **Editor Blade** + partial `partials/como-funciona.blade.php`.
8. **Bundle JS** em `public/js/`, com bloco de boot, registrado no mapa do `spa.js`.
9. **Export** XLSX (`XlsxReport`) e PDF (`App\Support\Pdf\Calculo`, views em `pdf/calculo/`, ver `docs/plataforma/pdf.md`).
10. **Registrar o tipo** em `CalculosController::TIPOS` (label, título, URL, cor) e ensinar a view
    da listagem a montar a segunda linha do novo tipo.
11. **Card no modal** `partials/modal-novo-calculo.blade.php`.
12. **`PaletteRegistry`**: um atalho `/novo` (a listagem já está lá).
13. **Testes**: unit do motor com números conferíveis à mão + feature de controller (persistência,
    IDOR, validação, exports, telas) + casos na suíte de listagem.
14. **Doc** em `docs/produtos/calculos/<slug>.md` e linha na tabela deste README.

A sidebar **não** ganha item novo. É um item para todas.

## URLs

| URL | O que é |
|---|---|
| `/app/calculos` | Listagem única. `?tipo=atualizacao\|custo` filtra |
| `/app/atualizacao-judicial/novo?fluxo=sentenca\|atualizacao` | Assistente em etapas (cumprimento de sentença / atualizar um valor) |
| `/app/atualizacao-judicial/novo` · `/{id}` | Criação pelo assistente de atualização; `/{id}` reabre o assistente ou a memória registrada para leitura/exportação. `?avancado=1` não altera mais a tela |
| `/app/custo-processo/novo` · `/{id}` | Editor do custo |

### Redirects vivos

Três camadas, fruto de dois renames em julho de 2026. Todos **302, não 301** — 301 fica cacheado
no navegador para sempre e não há ganho de SEO em rota atrás de autenticação.

| De | Para | Por quê |
|---|---|---|
| `/app/calculo-judicial` | `/app/calculos?tipo=atualizacao` | Nome antigo, morto no rename de 2026-07-31 |
| `/app/calculo-judicial/{id}` | `/app/atualizacao-judicial/{id}` | O rename foi de **tabela**, não de linha: o ID é o mesmo cálculo |
| `/app/atualizacao-judicial` | `/app/calculos?tipo=atualizacao` | Listagem própria virou a única |
| `/app/custo-processo` | `/app/calculos?tipo=custo` | Idem |

O primeiro aponta **direto** para `/app/calculos`, não para `/app/atualizacao-judicial` — aquele
também virou redirect, e encadear dois saltos é gratuito de evitar.

## Mapa de arquivos

### Compartilhado

| Camada | Arquivo |
|---|---|
| Listagem | `app/Http/Controllers/Dashboard/CalculosController.php` |
| View | `resources/views/autenticado/calculos/index.blade.php` |
| Seletor | `resources/views/autenticado/partials/modal-novo-calculo.blade.php` + `public/js/novo-calculo-modal.js` |
| Sidebar | `resources/views/autenticado/partials/sidebar.blade.php` (item **Cálculos**) |
| Palette | `app/Support/PaletteRegistry.php` |

### Por calculadora

Ver [atualizacao-judicial.md](atualizacao-judicial.md) e [custo-processo.md](custo-processo.md).

## Testes

Validação do autosave em 2026-10-02: suíte PHP do módulo com 172 aprovados na rodada completa;
fixture de cliente corrigida para `PF`/`documento` e os 10 testes de rascunho reexecutados, todos
aprovados (82 assertions). Seis testes de concorrência/retry no JavaScript aprovados por
`node tests/Frontend/calculo-autosave.test.mjs`. Chromium: quatro fluxos até conclusão e quatro
recuperações após falha de rede/F5; mobile 320/390/768 px sem overflow da página, etapas em uma linha.
Banner do assistente no mobile: ~51 px. Após o ajuste de encaixe, as quatro etapas ficam visíveis simultaneamente, com número acima do rótulo curto. Pint nos arquivos PHP alterados.
O banco isolado `oficialdata_test_calculos` recebeu as colunas de autosave e a tabela já existente
`trial_qualificacoes`, que faltava e bloqueava o layout da suíte antiga.


| Arquivo | Cobre |
|---|---|
| `tests/Feature/Calculos/CalculosControllerTest.php` | UNION, ordenação misturada entre tipos, escopo por conta nos dois lados, filtro, contagens, resumo por tipo, ausência de N+1 no nome do cliente |
| `tests/Feature/Correcao/*` | Atualização de débito — motor, regimes, golden, controller; `AssistenteControllerTest` cobre o assistente |
| `tests/Unit/Correcao/AssistenteSentencaTest.php` | Respostas do assistente → payload do motor |
| `tests/Feature/CustoProcesso/*`, `tests/Unit/CustoProcesso/*` | Custo de processo — motor e controller |

> **Sobre rodar a suíte inteira:** `tests/Feature/CommandPaletteTest.php` usa `RefreshDatabase`,
> que roda `migrate:fresh` e **dropa todas as tabelas no meio da suíte** — o resto do repo roda sem
> `RefreshDatabase` (ver `tests/Pest.php`) e cria/limpa os próprios dados. O efeito é que
> `pest tests/Feature` devolve conjuntos de falhas **diferentes a cada rodada**, dependendo de
> quais testes calharam de rodar depois do wipe. Todas passam isoladas. Ao investigar uma falha
> aqui, **rode a suíte do módulo sozinha antes de acreditar no resultado da suíte completa.**

## Registro de decisões

| Data | Decisão |
|---|---|
| 2026-07-28 | Atualização de Débito Judicial entra em produção (portada do jusdock) |
| 2026-07-31 | Rename: "Cálculo Judicial" → "Atualização de Débito Judicial". O nome antigo sugeria genérico e o slot "honorários" precisava ficar livre |
| 2026-07-31 | Cálculo de Custo de Processo entra em produção. **Não infere nada sobre o escritório** — fornece campos, o usuário informa valores |
| 2026-07-31 | "Como funciona" migra da listagem para o editor de cada calculadora |
| 2026-07-31 | Listagens separadas viram `/app/calculos`; sidebar passa de dois itens para um; modal vira a única porta de criação |
| 2026-09-24 | Crítica de cliente ("informação demais", não achou o cálculo de sentença): a atualização ganha um **assistente em etapas** (cumprimento de sentença com/sem art. 523 + atualizar um valor) como porta padrão; o editor completo vira modo avançado. Ver [assistente.md](assistente.md) |
| 2026-09-25 | Assistente enxuto: sentença 7→4 etapas (Partes · Condenação · Índice e juros · Honorários; art. 523 vira checkbox opcional), atualização 4→2; busca no acervo e rota `/processos` removidas; passos com resumo no lugar dos chips. Ver [assistente.md](assistente.md) §2 |
| 2026-09-25 | Resultado do assistente redesenhado: composição com barra e subtotal, "Parâmetros do cálculo" com volta por etapa, Voltar sempre visível, copy jurídica, frase de regime do preset (não "Personalizado"). Ver [assistente.md](assistente.md) §3 |
| 2026-09-25 | **Salvar não gravava em produção** (redirect ANY do prefixo engolia o POST sob `route:cache`) — corrigido para GET-only. Nome do cálculo obrigatório nos três editores; salvar leva à listagem com a linha destacada; listagem redesenhada (Começar um cálculo, busca, fluxo do assistente, cards no mobile) |

## Downloads e juntada — 2026-10-09

- [x] Revisão a pedido do usuário: identificação fora da grade, processo/partes em 11 pt, título em 14 pt, rótulos em 9 pt e espaço de 15 pt antes dos lançamentos. Total antecipado removido (permanece na apuração); autenticação com menos padding apenas nestes PDFs, preservando o tamanho do QR. Exemplos curtos judicial e custo seguem em uma página. Revisão visual dos PDFs rasterizados; sem navegador desktop/mobile claro/escuro.

- [x] PDFs simples/completo e custo de processo em tabelas compactas para juntada; identificação enxuta, apuração e honorários agrupados, cabeçalhos repetidos e parcelas sem duplicação.
- **Registro histórico, substituído em 14/10/2026 pela escala 11/10/9 pt e resultado primeiro. Preferência de 09/10/2026 (referência Jusfy `6fbbcde4-c780-4da9-878f-322133fdae26.pdf`):** manter a leitura em lista/tabela do OficialData, usando a escala da referência (tabelas/apoio 8 pt, identificação inicialmente 10 pt, títulos de seção 12 pt). Esta orientação específica substitui o piso anterior de 10 pt nas tabelas destes PDFs. Inter preservada; explicações reduzidas a critérios e ressalvas necessários. Multa, custas e honorários contratados zerados não ocupam linhas na apuração.
- Validação com dompdf real e exemplos fictícios idênticos antes/depois: judicial completo com 3 lançamentos **3→1 página**, com 24 **10→3**; simples com 3 **2→1**, com 24 **4→2**; custo com 8 linhas/12 meses **3→1**. Contagens dependem do conteúdo. Conferidos documentos rasterizados, continuação de tabelas e apuração unida; 62 testes/219 asserções dos controllers, custo e downloads aprovados. Sem revisão no navegador desktop/celular claro/escuro nesta rodada: alteração restrita ao PDF, sempre claro.

- [x] Export de PDF/Excel nas três interfaces de cálculo mostra modal/spinner e impede requisições repetidas enquanto o arquivo é gerado; `finally` libera em erro ou sucesso.
- [x] PDF simples de atualização judicial (editor e assistente) discrimina valor nominal, descrição, tipo e data base de cada lançamento, com crédito sinalizado. Usa os centavos originais da memória existente; mantém totais, índices e cálculo.
- Validação: 37 testes/123 asserções em `DownloadSpinnerTest` + `AtualizacaoJudicialControllerTest`, regressão `tests/Frontend/downloads.test.mjs` e PDF fictício renderizado/rasterizado com débitos, crédito e custas; revisão do modal em desktop/celular claro/escuro.

## Log de progresso

- 2026-12-29. O Estúdio de Processos oferece Cumprimento de Sentença, Atualizar um Valor e leitura de memórias antigas, com totais calculados pelo motor PHP. Dentro do processo, o mesmo preenchimento abre na gaveta e continua em tela cheia na mesma etapa. A busca alcança título, número e partes.

- 2026-12-23 — PDFs da memória de cálculo e do custo do processo no desenho novo (Peça Jurídica, `docs/plataforma/pdf.md`): P1 Simples numa folha, critérios do Art. 798/524, versão do cálculo salvo e bens à penhora do caso.

- 2026-10-09 — Identificação ampliada e separada da memória de cálculo, com menos repetição e autenticação compacta para manter os exemplos curtos em uma página.

- 2026-10-09 — PDFs tabulares para juntada, escala de fonte da referência aprovada pelo usuário e textos diretos; redução de páginas medida com fixtures fictícias e revisão visual dos PDFs.

- 2026-10-09 — Modal de download e bloqueio de repetição nos exports; valores nominais de débitos/créditos/custas no PDF simples para juntada.

- [x] 2026-10-09 — Conferidas divulgações de setembro: IPCA, IPCA-E e IGP-M já disponíveis; `indices:atualizar inpc igpdi inccdi` atualizou banco e cache de agosto para setembro. Leitura pelo `RepositorioIndices` confirmou os seis índices em 09/2026; fontes gratuitas, sem alteração do motor.

- [x] 2026-10-09 — Reexecutado `indices:atualizar` para os 12 índices, sem falhas: IPCA/IPCA-E/INPC/IGP-M/IGP-DI/INCC-DI até 09/2026; SELIC/poupança/TR/CDI/TJLP/Taxa Legal com dados disponíveis de 10/2026. Mês corrente disponível não significa mês fechado.

- [x] 2026-10-08 — Parcelamento permite vencimentos individuais editáveis, mantendo o calendário mensal como padrão e os mesmos resultados/exportações.

- [x] 2026-10-08 — Corrigido valor original apagado ao perder o foco: aceita ponto decimal (1000.50 → 1.000,50), preserva texto inválido para correção e mantém milhar brasileiro. 21 testes de moeda e 6 de autosave aprovados; Chromium em 1440/390/320 px, claro/escuro, sobre partial Laravel sem sessão real, com troca de foco, retorno de etapa e alternância de tema.

- [x] 2026-10-07 — Etapa Valores com rótulos curtos: Faturamento anual, Lucro anual, Salários e pró-labore e Compras com crédito tributário; ajuda preserva lucro antes de IRPJ/CSLL e resumo usa os mesmos nomes. Revisão Chromium desktop/mobile nos temas claro/escuro sobre partial Laravel.

- [x] 2026-10-07 — Removido “Ano da simulação” da etapa Empresa; “Ver composição de” no resultado troca apenas os detalhes, mantendo a projeção 2026–2033. Testes Node e fluxo Chromium em 1440/390/320 px, claro/escuro, sobre partial Laravel sem sessão real.

- [x] 2026-10-06 — Projeção anual 2026–2033 no resultado do simulador, reutilizando o motor existente; tabela desktop e cartões por ano no celular. Testes Node e Chromium com valores confrontados por ano, claro/escuro em 1440/390/320 px; revisão em partial Laravel sem sessão real.

- [x] 2026-10-06 — Corrigido 500 em `/app/calculos`: renderizações CLI como root criaram Blade compilado sem escrita para www-data. Cache de views limpo; lista completa com dados existentes renderizada como www-data. Executar futuras renderizações CLI com `docker exec -u www-data -e HOME=/tmp`; renomeação validada por 10 testes Node, 3 Pest/9 asserções, build e revisão visual desktop/mobile claro/escuro.

- [x] 2026-10-06 — Nome público alterado para Simulador de regimes tributários; textos, arquivos, palette e URL atualizados, com redirects dos endereços antigos.

- [x] 2026-10-06 — Calculadora João integrada à área de Cálculos como simulação tributária anual; premissas documentadas, CSLL 2026 ajustada, entradas validadas e temas/responsividade conferidos.

- [x] 2026-10-05 — Vídeo comercial da landing: exemplo de atualização conferido no motor real, seleção até PDF compartilhável, 39s desktop/mobile, Inter, transições e trilha energética; dados fictícios e convite a explorar outras ferramentas. Produção registrada em `docs/comercial/criativos/video-demo/README.md`.

- [x] 2026-10-05 — Assistentes de sentença, atualização e custo de processo: cabeçalho e etapas compactos no desktop; navegação fixada na borda inferior durante a rolagem, sem botão acima do formulário.

- 2026-10-04 — Vitrine pública `/solucoes/calculadoras` apresenta cumprimento de sentença, atualização de valor e custo de processo, com links próprios no hero; motores e fluxos autenticados preservados.

- [x] 2026-10-02 — Cumprimento de sentença genérico: lista "Verbas do título" descrita pelo usuário (principal/custas, devida/paga, datas de correção e juros por verba). Ver [assistente.md](assistente.md) §2.1.
- [x] 2026-10-02 — `indices:atualizar` agendado (07h/13h) mantém todos os índices de correção no último mês publicado; antes IGP-M/IPCA-E paravam em 08/2026 por só atualizar sob demanda.

- [x] 2026-10-02 — Logo oficial (símbolo branco em caixa navy e nome em mono) no cabeçalho compartilhado dos PDFs simples/completo; conferida em PDF renderizado.

- [x] 2026-10-02 — Exportação judicial em PDF simples (identificação, apuração, honorários e ressalvas) ou completo (também lançamentos, fatores e fontes); visual DANFE com navy/azul, total destacado e leitura em preto de 11 pt. Botões nos dois editores, `modelo_pdf=simples|completo` validado; ausência mantém completo. Validação: 54 testes, 202 asserções e PDFs fictícios renderizados.

- [x] 2026-10-01 — PDF da atualização judicial (incluindo assistente) preparado para juntada: texto preto, corpo de 11 pt, notas de 10 pt e lançamentos em blocos com três colunas monetárias; apuração e honorários mantidos juntos na página. Validado com PDF fictício multipágina e 50 testes (185 asserções).

- [x] 2026-10-01 — Assistente: descrições opcionais em “Contratual ou outra” e “Outra data” preservadas no lançamento, resultado, PDF e Excel; mudança legal em cartões Sim/Não; barra de salvar acompanha a rolagem; rascunho local sinalizado e gravado a cada digitação, inclusive valores monetários.

- 2026-09-25 — Atualização simples com valor original em destaque, datas agrupadas, cartões de juros descritivos e rótulos persistentes nos campos opcionais; fluxo conferido em 1440, 390 e 320 px, temas claro/escuro. Validação: 19 testes, 92 asserções.

- 2026-09-25 — Assistente redesenhado com cabeçalho navy, etapas responsivas, leitura mínima de 14 px, campos de 44 px e resultado destacado; navegação e temas conferidos em 1440, 390 e 320 px.

- 2026-09-25 — Entrada de cálculos reorganizada com três cartões responsivos, descrições visíveis no celular e separação entre busca e abas; mantidos filtros, links SPA e destaque do recém-salvo. Validação: 19 testes da listagem (66 asserções).

- 2026-10-01 — Custo de processo ganhou etapas Período, Custos e Revisão, com design alinhado aos demais assistentes.

- 2026-10-02 — Rascunhos e conclusão automáticos nas calculadoras; retomada por etapa, proteção de concorrência, título automático e interface mobile compacta.

- [x] 2026-10-02 — Corrigida etapa 4 fora da tela: quatro colunas ajustadas à largura mobile, com rótulos curtos, sem rolagem horizontal.

- [x] 2026-10-02 — Datas de correção e juros contidas na largura mobile, altura de 44 px e normalização do controle nativo de data.

- 2026-10-02 — Conferido no Chromium em 320/360/390/430/768 px: quatro etapas inteiras, sem rolagem da faixa ou overflow da página; datas contidas no formulário com 44 px de altura.

- [x] 2026-10-02 — Exclusão direta de cálculos e rascunhos na listagem, com modal no padrão visual, identificação do registro, teclado acessível e painel inferior no mobile.

- [x] 2026-10-03 — Cumprimento de sentença: campos “O que este valor representa?” e “Como este valor entra na conta?”, com opções explícitas de somar/abater e explicação de que custas antecipadas a ressarcir somam ao débito.

- [x] 2026-10-03 — Campos monetários do assistente interpretam inteiros em reais (10000 → R$ 10.000,00), com vírgula para centavos e teclado decimal; formatação ao sair preserva a digitação e o autosave continua em centavos.

- [x] 2026-10-03 — Cumprimento de sentença: etapa “Valores” com quatro campos por item, ações separadas para custas/pagamentos e ajuda recolhida; contratos e cálculos salvos preservados. Validação: 53 testes e Chrome em 320/390/1440 px (inclusão, remoção, rascunho e retorno à etapa).

- [x] 2026-10-03 — Removido o bloco “Ajuda com valores e datas” da etapa Valores a pedido do usuário.

- Log: 2026-10-06 — Simulador redesenhado em quatro etapas; atalhos no dashboard e CTA público. Build, 10 testes Node, 11 testes Pest/99 asserções e revisão Chromium claro/escuro desktop/mobile aprovados; views de testes isoladas do cache da aplicação.


## Cálculos vinculados ao processo — 27/10/2026

- [x] Entradas da ficha usam assistentes de atualização e cumprimento de sentença; criação sem `fluxo` também abre atualização. Removido o atalho do resultado para o editor anterior.
- [x] Retorno aguarda o autosave e permanece na calculadora se salvar falhar; vínculo por CNJ normalizado e usuário preservado ao reabrir. Custos salvos também aparecem na ficha, com rota própria.
- Atualização iniciada pela ficha sugere valor da causa/data de distribuição e começa sem juros; cumprimento exige os valores da condenação informados pelo usuário. Recuperação de rascunho tem prioridade sobre sugestões.
- [x] Removidos a view, o JavaScript e o inicializador SPA do editor anterior; novos rascunhos desse editor são recusados. Memórias importadas sem respostas ficam disponíveis para leitura/exportação sem alterar os parâmetros originais. Contagem de produção em 27/10: zero memórias concluídas e zero rascunhos do editor retirado; um rascunho do assistente sem resultado.

Log 2026-10-27 — Corrigido percurso processo → assistente/custo → salvar → processo; regressão por conta e revisão de partials em Chromium em 16 cenários (390/1440 px, claro/escuro, três calculadoras e memória registrada), incluindo foco e alternância. Build Vite, Pint, quatro suítes Node e regressões PHP aprovados. Sem consultas pagas; não equivale a sessão autenticada real.
