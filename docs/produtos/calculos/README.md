---
status: em-andamento
atualizado: 2026-09-25
owner: OficialData
tags: [produtos, calculos]
---

# Cálculos

Área das **calculadoras jurídicas** do OficialData. Cada calculadora responde a uma pergunta
diferente, tem motor e tabelas próprios, e **nenhum total cruza de uma para a outra**. O que elas
compartilham é a listagem, a porta de criação e um conjunto de convenções.

Documentação por calculadora:

- [Atualização de Débito Judicial](atualizacao-judicial.md)
- [Cálculo de Custo de Processo](custo-processo.md)
- [Assistente em etapas — cumprimento de sentença e atualização simples](assistente.md) (spec, pendente)

## As calculadoras

| Calculadora | Pergunta que responde | Resultado | Estado |
|---|---|---|---|
| **Atualização de Débito Judicial** | Quanto vale **hoje** um valor de outra data? | Valor atualizado + juros + multa + honorários | ✅ Em produção |
| ↳ **Assistente** (porta em etapas da mesma calculadora) | Quanto o réu deve no cumprimento de sentença / quanto vale hoje | Total devido, com multa e honorários do art. 523 | ✅ Em produção ([assistente.md](assistente.md)) |
| **Cálculo de Custo de Processo** | Quanto **eu gasto** para tocar o processo? | Custo total no período + custo líquido | ✅ Em produção |
| **Honorários** | Quanto **cobrar** pelo trabalho? | — | ⏳ Não construída |

A separação não é arbitrária: são três perguntas que um advogado faz em momentos distintos do
mesmo caso, com insumos distintos. Juntá-las num cálculo só produziria um número que não
significa nada — daí a regra de ouro da área: **nenhum total de uma calculadora entra na outra.**

Honorários já ocupa um slot desabilitado no seletor de "Novo cálculo", para o usuário saber que
está vindo em vez de procurar um menu que não existe.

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
  persistir. Salvar é opcional.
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
9. **Export** XLSX (`XlsxReport`) e PDF (view em `pdf/memoria.blade.php`, layout `reports.layout`).
10. **Registrar o tipo** em `CalculosController::TIPOS` (label, título, URL, cor) e ensinar a view
    da listagem a montar a segunda linha do novo tipo.
11. **Card no modal** `partials/modal-novo-calculo.blade.php`.
12. **`PaletteRegistry`**: um atalho `/novo` (a listagem já está lá).
13. **Testes**: unit do motor com números conferíveis à mão + feature de controller (persistência,
    IDOR, validação, exports, telas) + casos na suíte de listagem.
14. **Doc** em `docs/calculos/<slug>.md` e linha na tabela deste README.

A sidebar **não** ganha item novo. É um item para todas.

## URLs

| URL | O que é |
|---|---|
| `/app/calculos` | Listagem única. `?tipo=atualizacao\|custo` filtra |
| `/app/atualizacao-judicial/novo?fluxo=sentenca\|atualizacao` | Assistente em etapas (cumprimento de sentença / atualizar um valor) |
| `/app/atualizacao-judicial/novo` · `/{id}` | Editor completo (modo avançado). `/{id}` de cálculo nascido no assistente reabre no resultado dele; `?avancado=1` força o editor |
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
