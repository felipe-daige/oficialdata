---
status: em-andamento
atualizado: 2026-12-22
owner: Felipe / Claude
tags: [plataforma, identidade]
---

# Identidade do alvo

- [x] 22/12/2026 — A migration de clientes cria `clientes`, `participantes` e seus vínculos. O SQL de identidade instala funções e gatilhos. Para consolidar também as duplicidades anteriores, use o comando `identidades:consolidar-cliente-participante`. [Instalação e conferência do esquema](../schema.md#instalação-limpa).

- [x] 19/12/2026 — Piloto de [Pessoas](pessoas.md) com origens por conta e histórico de relações por caso. A conversão geral segue aberta.

- [x] 19/12/2026 — [Plano de Pessoas e origens](pessoas.md) com 34 FKs conferidas no banco de teste. Conversão pendente.

## Histórico do modelo Cliente × Participante

A seção abaixo registra o modelo anterior à retirada dos módulos contábeis em 10/12. A aplicação ainda depende dos dois cadastros.

> **Status:** F0 ✅ (2026-08-01) · F1 ✅ (2026-08-06, 14 commits `da31af8`..`a1af911`) · F5 ✅ (2026-08-06) · F2 ✅ (2026-08-07, 11 commits `95f158b`..`cb5dd73`) · F3 🟡 **caminho não destrutivo entregue por CLI** (2026-08-18). Falta a tela com preview (balde 2).
> **Owner:** Felipe / Claude
> **Base existente:** `database/sql/identidade_cliente_participante.sql`,
> [[project-identidade-cliente-participante-movimento]], [`../camada-consultas/criar-alvo-avulso.md`](../camada-consultas/criar-alvo-avulso.md)

## Os dois tipos, em uma frase

**Cliente** é entidade de **posse**: recebe importação EFD/XML, apuração, estoque, catálogo,
certificado digital. **Participante** é entidade **observada**: recebe consulta, certidão, score,
processo. A diferença não é hierárquica — é sobre onde o dado tem coluna para morar.

A contagem histórica de 32 e 14 FKs mudou para 21 em `clientes` e 13 em `participantes` no schema de teste de 19/12.

### Só participante tem dono; cliente não

> **Participante existe no contexto de um cliente** → `participantes.cliente_id`, obrigatório.
> **Cliente existe no contexto do usuário** → o campo já existe e chama-se `user_id`.

`clientes` **não tem** coluna de correlação — nem pai, nem dono, nem vínculo com a empresa própria.
Todo cliente pendura direto no usuário; são irmãos, e a empresa própria é apenas mais um cliente
com `is_empresa_propria = true`. "O cliente pertence ao escritório" já é verdade implícita: o
usuário **é** o escritório. Criar coluna apontando para a empresa própria duplicaria `user_id` e
produziria uma segunda verdade para manter em sincronia — **não fazer**.

É isso que dá sentido às 3 opções do modal de alvo: *"minha empresa"* e *"um cliente meu"* escolhem
**qual cliente é o contexto**; *"cadastrar como cliente"* promove o documento para fora da
necessidade de contexto.

(Agrupamento cliente↔cliente — holding e subsidiárias — não é isto e não está em escopo. Matriz e
filial já são cobertas pelo campo `cnpj_matriz`.)

## Problema

O sistema tem **quatro portas** por onde um CPF/CNPJ novo entra, e cada uma decide sozinha o que
criar:

| Porta | Cria | `cliente_id` resultante |
|---|---|---|
| Form `/app/participantes` (`ParticipanteController::store`) | Participante | **nullable** — pode ficar `NULL` |
| Form `/app/clientes` (`ClienteController::store`) | Cliente | — |
| Modal `/app/consultas` (`ConsultaController::resolverAlvo`) | escolha entre 3 opções | nunca `NULL` |
| Modal `/app/processos` (`processos.js` → mesmo endpoint) | escolha entre 3 opções | nunca `NULL` |

Três consequências:

**1. A mesma pergunta tem respostas diferentes.** O modal pergunta onde guardar; os formulários
decidem pela tela que o usuário abriu. Em produção isso já produziu **2 participantes sem dono
nenhum** (`cliente_id IS NULL`) — estado que o modal nunca gera e que nenhuma tela sabe listar.

**2. "Pendurado na empresa própria" carrega dois significados.** São 448 participantes ali:

```
origem NULL   448  →  447 COM nota real   (contraparte comercial legítima)
origem MANUAL   4  →    0 com nota        (CNPJ que o usuário só investigou)
origem SPED     1  →    0 com nota        (resíduo de importação)
```

O rótulo da opção diverge entre as duas telas que chamam o MESMO endpoint com o MESMO valor
`propria`: `/app/consultas` diz *"Só consultar (guardar no meu histórico)"*, `/app/processos` diz
*"Parte relacionada à minha empresa"*. Semânticas opostas.

**Isto não suja número nenhum.** Principais Negociantes e Panorama Fiscal derivam de
`ClienteFiscalResumoService`, que lê **notas** — investigado sem nota vale R$ 0 e nunca entra no
ranking. O incômodo é na *lista* (`ParticipanteController:450` filtra por `cliente_id`), não na
apuração.

**3. A conversão só existe num sentido.** Participante → Cliente funciona
(`resolverAlvo` com `associacao=novo_cliente` → trigger `clientes_identidade_exclusiva_merge`).
Cliente → Participante não existe.

## Por que agora

Hoje o desalinhamento vale 4 linhas de 448 (0,9%). No vertical advocacia **todo alvo é investigado
sem nota** — um escritório com 200 partes contrárias joga as 200 no mesmo balde da empresa própria.
A decisão vale pelo que vem, não pelo que está.

## Decisões tomadas (Felipe, 2026-08-01)

1. **Rebaixar cliente → participante É permitido**, inclusive com movimento. Com movimento, o
   usuário é avisado de que o único caminho é **apagar histórico e movimentações**, vê o que será
   mantido e o que será apagado, e só então confirma.
2. **O que participante sabe guardar, migra** (consultas, processos, certidões, score…). Não se
   apaga o que tem coluna de destino.
3. **`papel` será construído** (Parte B), e não adiado — a pressa é a advocacia.
4. **Papel é DECLARADO, com comando de auditoria** que reporta divergência sem corrigir sozinho.
   Padrão já estabelecido no projeto (`efd:auditar-itens-catalogo`).
5. **Ordem: A → B → C.**

---

## F0 — `processos` na consolidação ✅ (2026-08-01)

Bug encontrado durante o desenho. `oficialdata_consolidar_participante_cliente` migra 9 tabelas de
participante → cliente, mas foi escrita antes de `processos` existir. A função termina em
`DELETE FROM participantes` e `processos.participante_id` é `ON DELETE SET NULL`: promover um
participante **zerava a parte de todos os processos dele**.

A assinatura de monitoramento mora na própria linha de `processos`
(`monitorado`/`cobrado_ate` — 1 processo = 1 assinatura), então ela **sobrevivia**: o usuário
seguiria pagando R$ 15/mês por um processo invisível no recorte por parte de `/app/processos`,
que é a única forma de chegar nele pela carteira.

```sql
UPDATE processos
   SET participante_id = NULL,
       cliente_id = p_cliente_id
 WHERE participante_id = p_participante_id;
```

Sem dedup: o unique de `processos` é `(user_id, numero_cnj)` e não envolve a parte.
`processo_movimentacoes` e `processo_alteracoes` penduram em `processos.id` com CASCADE — seguem o
processo, que é atualizado e não apagado.

Aplicado em produção via `IdentidadeClienteParticipanteService::instalarEConsolidar()` (script
idempotente; 0 duplicidades pendentes na hora, então o bloco de backfill foi no-op). **Não houve
backfill de dados**: 50 processos, 0 órfãos — o bug ainda não tinha disparado.

Teste: `tests/Feature/IdentidadeClienteParticipanteTest.php` —
*"acervo processual: o processo da parte consolidada passa a apontar para o cliente"*.

---

## F1 — Parte A: uma pergunta só, em todas as portas ✅ (2026-08-06)

Entregue em 14 commits (`da31af8`..`a1af911`). Os checkboxes abaixo ficam como registro do que foi
feito; o plano de execução, com os 11 passos por task, está em
[`plano-f1-portas.md`](plano-f1-portas.md).

- [ ] As 4 portas fazem a mesma pergunta, com os **mesmos rótulos**. O texto vem de uma fonte
      única (`App\Support\` ou config), não copiado em cada blade — a divergência
      `/app/consultas` × `/app/processos` nasceu de dois textos escritos à mão.
- [ ] **Fechar os 3 pontos de criação que hoje gravam `cliente_id` nulo.** Auditado — não é só o
      formulário:

      | Ponto | Situação |
      |---|---|
      | `ParticipanteController:196` | `cliente_id` validado como `nullable` |
      | `MonitoramentoController:454` (CNPJs avulsos) | não passa o campo — **sempre** nulo |
      | `XmlImportacaoController:1385` (`updateOrCreate`) | não passa o campo no payload |
      | `ConsultaController:2670` | passa `$clienteId`, que pode chegar nulo |

      Os dois primeiros criam participante por decisão de código, não do usuário — precisam de um
      destino explícito (empresa própria) antes de qualquer trava. `ParticipanteAutoCadastroService`
      e `ConsultaController::resolverAlvo` já resolvem o dono corretamente.
- [ ] **Formulário: remover a escotilha.** O campo já existe
      (`monitoramento/novo-participante.blade.php:236`) — o problema é a opção
      `<option value="">Não associar</option>` na linha 246, que foi por onde saíram os 2 órfãos.
      Vira obrigatório, **sem default**, empresa própria no topo da lista. Rótulo alinhado com o
      modal ("Como guardar este documento"), não `Cliente Associado` — o usuário não pensa em
      chave estrangeira.

      **Sem default e não pré-selecionado na empresa própria**, mesmo sendo o caso mais comum
      (448 de 800): select pré-preenchido não é lido, e o custo de errar aqui é o mesmo do modal —
      dado pago arquivado no lugar errado. Um clique a mais é o preço da escolha consciente.
- [ ] `ParticipanteController::store` e `update` passam a exigir `cliente_id` (422 com mensagem de
      domínio, igual ao guard de documento já existente na linha 147).
- [ ] Backfill dos 2 participantes órfãos → empresa própria do dono.
- [ ] **Só depois:** `participantes.cliente_id` vira `NOT NULL`. ALTER manual em prod, coluna
      editada na migration existente `2026_01_14_000001_create_participantes_table.php`.

**Por que NOT NULL e não só validação de app:** o estado órfão não é alcançável por nenhuma tela
hoje — quem o produziu foram caminhos de código, não usuários. Validação de app não impede o
próximo caminho de código. Mas a trava vem **por último**: subir `NOT NULL` antes de fechar os 3
pontos derruba importação XML e adição de CNPJ avulso em produção.

## F2 — Parte B: `papel` no participante ✅ (2026-08-07)

Entregue em 11 commits (`95f158b`..`cb5dd73`). O plano de execução, com as 6 tasks e os passos de
cada uma, está em [`plano-f2-papel.md`](plano-f2-papel.md).

- [x] Coluna `papel` em `participantes`: `contraparte_comercial` | `parte_processual` |
      `investigado`. Editada na migration existente + ALTER manual em prod. **Fechada como
      `NOT NULL DEFAULT 'investigado'` + `CHECK`** — a trava é de BANCO, não de formulário, porque
      os estados inválidos que apareceram em produção na F1 vieram de caminhos de CÓDIGO, e
      validação de app não impede o próximo.
- [x] **As portas gravam `papel` na criação.** Eram 9, não 4 — ver "As 9 portas" abaixo.
- [x] Backfill (`participantes:backfill-papel`, idempotente por `WHERE papel IS NULL`).
- [x] Filtro por papel em `/app/participantes` e no picker de alvo, incluindo `todosIds()` e os
      dois blocos JS de ação em lote.
- [x] Comando `participantes:auditar-papel` — **reporta** divergência, não corrige.

### O que rodou em produção

```
participantes:backfill-papel     →  800 contraparte_comercial · 2 parte_processual · 7 investigado
                                    (809 linhas, zero NULL)
participantes:auditar-papel      →  0 divergentes · 1 múltiplo
   1528 · 07298800000180 · declarado Parte processual · observado Parte processual · nota+processo
```

**`divergentes = 0` é o sinal que valida o desenho todo**, e não é coincidência: as subqueries
`EXISTS` do backfill e da auditoria são byte-idênticas, e ambos chamam `PapelParticipante::derivar()`
em vez de reimplementar a precedência. Se as duas pudessem discordar, a auditoria acusaria
divergência falsa para sempre.

O único `múltiplo` é a USINA CONQUISTA DO PONTAL — o caso real que decidiu a precedência.

### Precedência — decidida pelo Felipe (2026-08-06)

```
parte_processual  >  contraparte_comercial  >  investigado
```

O caso que forçou a decisão: **USINA CONQUISTA DO PONTAL, 1.078 notas E 25 processos**. As duas
coisas são verdade e a coluna só aceita uma.

Litígio vence, por três razões em ordem de peso:

1. **O filtro pequeno é o que se lê.** `contraparte_comercial` devolve 801 linhas — ninguém abre
   esse filtro para *achar* alguém. `parte_processual` devolve 2, e essa lista se lê inteira. Tirar
   a USINA do balde grande custa 1/801, invisível; tirar do pequeno custa metade da lista. E a
   assimetria só cresce: o balde fiscal engorda sozinho a cada importação, o processual só quando
   uma pessoa age.
2. **Ato humano vence efeito colateral de import.** A USINA nasceu pelo SPED em 2026-06-11; os 25
   processos foram vinculados à mão em 2026-08-01. Entre "um arquivo mencionou este CNPJ" e "alguém
   escolheu vincular 25 processos a ele", a segunda é a declaração.
3. **É a direção do produto** — na advocacia o balde processual *é* o produto.

Não se auto-corrige, por desenho: SPED novo com a USINA não reclassifica nada. É para isso que
existe a auditoria.

### A porta é a resposta — não há pergunta nova

A spec dizia "as 4 portas passam a gravar `papel` (a pergunta já existe)". A pergunta que já existia
é a do **vínculo** (`VinculoParticipante`, "Como guardar este documento"), que responde *de quem é*,
não *o que é*. São perguntas diferentes.

**Decisão: a porta responde por si.** Nenhum modal ganhou um segundo grupo de rádios. Só o
formulário manual pergunta — é a única porta sem contexto próprio.

Por que não repetir o rito da F1 ("um clique a mais é o preço da escolha consciente"): lá o custo de
errar era *dado pago arquivado no lugar errado*. Aqui é zero — **papel não é gate** (regra dura nº 4).
Cobrar um clique em toda consulta por um campo que não muda comportamento é atrito sem contrapartida.
O campo é editável na ficha e a auditoria expõe o drift.

**Rejeitado: promover o papel automaticamente quando um processo é vinculado.** Seria derivado de um
fato real, e é tentador — mas contraria a decisão nº 4 do Felipe: auto-promoção é correção
silenciosa. Reabrir com dado na mão se a auditoria mostrar que o drift é grande.

### As 11 portas

O plano enumerou 4, depois 7. A auditoria encontrou duas escritas indiretas (`firstOrNew` e query
builder); depois, processos e investigação passaram a declarar o contexto pela mesma porta
canônica. O inventário atual tem **11 entradas**.

| # | Porta | Papel | Descoberta |
|---|---|---|---|
| 1 | `ParticipanteController::store`/`update` (form manual) | escolha do usuário (obrigatório, sem default) | plano |
| 2 | `ConsultaController::resolverAlvo` via `/app/consultas` | `investigado` | plano |
| 3 | `ConsultaController::resolverAlvo` via `/app/processos` | `parte_processual` | plano |
| 4 | `ConsultaController::adicionarCnpj` | `investigado` | plano |
| 5 | `MonitoramentoController` (CNPJs avulsos) | `investigado` | plano |
| 6 | `XmlNotaImporter::participante` | `contraparte_comercial` | plano |
| 7 | `XmlImportacaoController::salvarCnpjsNovos` | `contraparte_comercial` | plano |
| 8 | `ParticipanteAutoCadastroService` (clearance) | `contraparte_comercial` | plano |
| 9 | **`DefinirClienteXmlService::criarOuAtualizarParticipante`** | `contraparte_comercial` | ⚠️ execução (`firstOrNew`) |
| 10 | **`Handler0150` + `PersistenciaEngine` (EFD/SPED)** | `contraparte_comercial` | ⚠️ review final (`DB::table` cru) |
| 11 | `ConsultaController::resolverAlvo` via `/app/investigacao/{id}` (canvas) | raiz → `Cliente`; relacionado → `Participante` `investigado`, ambos com `origem_tipo = INVESTIGACAO` | 2026-08-23 |

> **A 11ª responde pela posição do nó.** A raiz escolhida pelo usuário vira `Cliente`; os documentos
> encontrados viram participantes `investigado` dela. O servidor rederiva a posição a partir de
> `investigacoes.alvo_documento`, ignora a associação enviada pelo browser e bloqueia relacionado
> enquanto a raiz não existir. A finalidade LGPD é da INVESTIGAÇÃO
> (`investigacoes.finalidade_lgpd`), lida do banco e herdada por cada PF guardada no quadro.

> **A décima é a de MAIOR VOLUME do produto** — o registro 0150 é a tabela de contrapartes do SPED, e
> um arquivo registra centenas delas. Passou despercebida porque `PersistenciaEngine` insere com
> `DB::table('participantes')->insertOrIgnore()`, sem tocar no Eloquent.
>
> **O default `investigado` foi o que a tornou detectável.** Se o default fosse
> `contraparte_comercial` — o valor estatisticamente provável — a omissão teria produzido o rótulo
> certo por acidente e ninguém veria nunca. Como é `investigado`, cada SPED novo encheria a auditoria
> de `divergente` e afogaria o achado real. Foi exatamente o cenário que o docblock de
> `PapelParticipante::PADRAO` previu.

**Regra para quem mexer nisto depois:** escritor novo de `participantes` **declara `papel`**. Se
esquecer, herda `investigado` do banco — não quebra, não loga, e vira ruído na auditoria. Ao procurar
os escritores, o grep precisa cobrir `create|updateOrCreate|firstOrCreate|firstOrNew|new Participante`
**e** inserção crua (`DB::table('participantes')->insert*`).

**`insertOrIgnore` protege a declaração alheia de graça:** linha em conflito é pulada, nunca
atualizada — então um EFD posterior não relabela quem outra porta já classificou. Nas portas que
usam `updateOrCreate`/`firstOrNew`, a mesma garantia exigiu guard explícito
(`wasRecentlyCreated` / `! $participante->exists`), porque reabrir a tela de uma importação antiga
dispara escrita — o mesmo gatilho traiçoeiro que custou 3 correções na F1.

### `papel` era palavra ocupada — a colisão desfeita

`ParticipanteFiscalResumoService::resumoMovimentacao()` já devolvia uma chave `papel` com valores
`fornecedor`/`cliente`/`ambos`: é **relação fiscal derivada das notas**, outra coisa. A tela já sabia
disso (o `title` do badge dizia "Relação fiscal segundo suas notas EFD"), mas o nome era o mesmo.

Renomeado onde a ambiguidade existia: atributos de model (`papel_badge_*` → `relacao_badge_*`), o
contrato do `ParticipanteListagemBuilder` (`papel`/`papel_classe` → `relacao`/`relacao_classe`) e os
cabeçalhos do PDF/XLSX/CSV, que diziam "Papel" para a relação fiscal — um usuário podia filtrar
*Papel = Parte processual*, exportar, e receber um documento com a coluna **Papel** escrita
"Fornecedor".

A chave interna `$mov['papel']` **dentro do service** ficou como está: vive num serviço que só fala
de movimentação, e renomear arrastaria `ConsultaController` e outros consumidores para dentro de uma
task que não é sobre isso.

### Testes

`tests/Feature/Identidade/PapelNasPortasTest.php` (papel por porta, backfill, auditoria, filtro,
trava de banco, paridade do "selecionar todos") · `tests/Unit/Support/PapelParticipanteTest.php`
(valores, precedência, fallbacks) · `tests/Feature/Efd/FiscalHandlersTest.php` (0150).

### Estado da base (medido em 2026-08-06, antes de começar)

```
809 participantes · 18 clientes
  801  com nota fiscal          → contraparte_comercial
    2  em processos             → parte_processual
    7  sem nada                 → investigado
```

**O F2 resolve hoje 7 linhas em 809 (0,9%).** O número não mudou de ordem de grandeza desde o
desenho — a justificativa continua sendo inteiramente a projeção da advocacia (escritório com
centenas de partes contrárias, todas sem nota), não a dor atual. Construir agora com 809 linhas é
barato; construir depois com dezenas de milhares, não. Decisão consciente do Felipe, reafirmada em
2026-08-06.

Note que os três buckets **não são mutuamente exclusivos por construção** — um participante pode ter
nota E aparecer num processo. O backfill precisa de uma ordem de precedência explícita; a sugerida
é `parte_processual` > `contraparte_comercial` > `investigado`, porque litígio é o fato mais
específico. Confirmar com o Felipe se essa precedência serve, ou se o caso "é os dois" pede outra
resposta.

**Declarado, não derivado.** Derivado nunca mente, mas custa `EXISTS` em 3 tabelas por linha em
toda listagem; com o volume que a advocacia projeta (escritório grande, dezenas de milhares de
partes) isso vira custo de query permanente para resolver drift que é raro. Declarado é O(1) na
leitura, e o comando de auditoria torna o drift **visível** em vez de silencioso — que é o único
problema real do declarado.

**Papel não é gate de nada.** Não bloqueia consulta, não muda preço, não esconde rota. É
classificação de carteira. Um papel errado deve ser um incômodo de organização, nunca uma porta
fechada.

## F3 — Parte C: rebaixar cliente → participante

### Balde 1 — migra (participante tem coluna equivalente)

| Tabela | de | para |
|---|---|---|
| `consulta_resultados` | `cliente_id` | `participante_id` |
| `participante_scores` | `cliente_id` | `participante_id` |
| `certidoes` | `cliente_id` (+ `alvo_tipo`) | `participante_id` |
| `certidao_pedidos` | `cliente_id` | `participante_id` |
| `alertas` | `cliente_id` | `participante_id` |
| `monitoramento_assinaturas` | `cliente_id` | `participante_id` |
| `monitoramento_consultas` | `cliente_id` | `participante_id` |
| `processos` | `cliente_id` | `participante_id` |
| `vigilancias_parte` | `cliente_id` | `participante_id` |

São **exatamente as 9** que a consolidação participante → cliente já migra. A lista não é nova —
é o espelho de código que já existe e já foi testado.

> **`vigilancias_parte` entrou em 2026-08-06** (a 14ª FK para `participantes`). A consolidação já a
> trata, com dedup antes do update: o unique é `(user_id, cliente_id, tribunal, grau)` e a mesma
> parte pode já estar vigiada pelo lado do cliente. A omissão aqui seria pior que nas outras — a FK
> é `ON DELETE CASCADE`, então o `DELETE FROM participantes` do fim da função apagaria **uma
> assinatura ativa e cobrada por mês**, e o usuário simplesmente pararia de ser avisado.
>
> **Lição para o F3:** a lista de tabelas do balde 1 não é estável — ela cresce a cada alvo novo do
> produto. O rebaixamento deve derivá-la das FKs em tempo de execução, ou no mínimo ter um teste que
> falhe quando aparecer uma coluna de alvo não coberta.

### Balde 2 — apaga, e só com consentimento

| Grupo | Tabelas |
|---|---|
| Escrituração fiscal | `efd_importacoes`, `efd_notas` + `efd_notas_itens`, `efd_apuracoes_icms`, `efd_apuracoes_contribuicoes`, `efd_retencoes_fonte`, `efd_estoque`, `efd_catalogo_itens`, `efd_catalogo_historico` |
| XML | `xml_importacoes`, `xml_notas` (+ `xml_notas_itens`) |
| Clearance | `nfe_consultas`, `cte_consultas` |
| Sensível | `certificados_digitais`, `priv_docs`, `priv_cpf_cadastro`, `priv_cpf_operacoes`, `priv_cpf_relacionamentos` |
| Cálculos | `calculos_atualizacao`, `calculos_custo_processo` |

**Regra dura: deletar explicitamente, nunca confiar no CASCADE.** Metade dessas FKs é
`ON DELETE SET NULL`, não `CASCADE` — apagar o cliente deixaria `efd_importacoes` sem dono,
`xml_notas` sem dono, `priv_docs` sem titular. Órfão silencioso é pior que apagado: não aparece em
tela nenhuma, não soma em KPI nenhum, e continua ocupando espaço e trilha LGPD.

`certificados_digitais` e `priv_*` são dado sensível — a exclusão precisa aparecer **nominalmente**
no preview, não diluída em "e mais 12 tabelas".

### Balde 3 — órfãos a redirecionar

| O que | Destino |
|---|---|
| `participantes.cliente_id` apontando para o cliente rebaixado | empresa própria do dono (casa com F1, que proíbe `NULL`) |
| `efd_notas.contraparte_cliente_id` | `NULL` — o carimbo some, a nota fica |
| `consulta_lotes.cliente_id` | `NULL` — é escopo de evento passado |

### Fluxo

1. **Preview** (`GET`, não cobra, não muda nada): duas colunas — *"isto será mantido"* e *"isto será
   apagado permanentemente"* — com contagem real por tabela, lida do banco.
2. **Sem nada no balde 2:** rebaixa direto, sem cerimônia.
3. **Com algo no balde 2:** confirmação explícita. O preview é a tela, não um `confirm()`.
4. **Execução em uma transação:** cria o participante (copiando os campos cadastrais), reaponta o
   balde 1, deleta o balde 2, redireciona o balde 3, apaga o cliente.

### Ordem importa

O trigger de consolidação (`clientes_identidade_exclusiva_merge`) dispara em INSERT/UPDATE de
**`clientes`**, não de `participantes` — e `oficialdata_guardar_participante_exclusivo` sempre
aceita o INSERT (só serializa com advisory lock). Então criar o participante enquanto o cliente
ainda existe **não** dispara re-consolidação. A transação é segura, mas a ordem acima não é
opcional: inverter (apagar o cliente primeiro) perderia os vínculos do balde 1 pelo
`ON DELETE SET NULL`/`CASCADE` antes de haver para onde migrá-los.

### Estado em produção

7 clientes fora a empresa própria. **3 têm EFD, 1 tem XML, 3 são donos de participantes.** O
caminho destrutivo é o caso comum, não a exceção — o preview é a feature, não um detalhe de UX.

### 🟡 Entregue por CLI: o caminho SEM balde 2 (2026-08-18)

`php artisan clientes:rebaixar-participante {ids...} [--user=N] [--force]`
(`app/Console/Commands/RebaixarClienteParaParticipante.php`) faz o fluxo do F3 **restrito ao caso
em que o balde 2 está vazio**: se houver qualquer linha de posse, o cliente é **bloqueado** com o
nome da tabela e a contagem, em vez de apagar. Dry-run é o padrão; `--force` executa. A tela com
preview de duas colunas continua sendo o F3 de verdade — isto cobre o caso comum do alvo de
consulta, não o do cliente com escrituração.

- **Balde 1** migra em transação, com dedup antes de cada update (o unique do lado do participante
  vence): `alertas`, `bens_encontrados` (+ `alvo_tipo`), `certidoes` (+ `alvo_tipo`),
  `certidao_pedidos` (+ `alvo_tipo`), `consulta_resultados`, `monitoramento_assinaturas`,
  `monitoramento_consultas`, `participante_scores`, `processos`, `vigilancias_parte`.
  **`bens_encontrados` não estava na tabela do balde 1** — apareceu depois, e foi o teste de
  cobertura que a encontrou. É exatamente a lição registrada acima: a lista não é estável.
- **Balde 3** vira bloqueio, não redirecionamento: `participantes.cliente_id` e
  `efd_notas.contraparte_cliente_id` no cliente = "ele é cliente de verdade".
  `consulta_lotes.cliente_id` continua indo pra `NULL` (escopo de evento passado).
- **`participantes.ultima_consulta_em` precisa ser carimbado à mão.** `clientes` não tem a coluna —
  do lado do cliente quem responde "quando foi consultado" é o documento em `consulta_resultados`;
  do lado do participante a coluna **é** a fonte (`ParticipanteController` filtra e rotula por ela).
  Sem o carimbo o alvo recém-rebaixado volta como "Nunca consultado" com o histórico inteiro
  embaixo — foi o que aconteceu na primeira execução em produção.
- Preserva `origem_ref` (a finalidade LGPD declarada na criação do alvo) e grava
  `papel = investigado`.
- Teste: `tests/Feature/Identidade/RebaixarClienteParaParticipanteTest.php` (7 casos). O último
  deriva das FKs quais tabelas têm coluna de alvo nos DOIS lados e **falha quando uma delas não
  aparece no comando** — a rede que o aviso do balde 1 pedia.

**Rodado em produção (2026-08-18, user 1):** 9 clientes que na verdade eram alvos de consulta
(`origem_ref.fonte = consulta_alvo_avulso`, finalidades "Curiosidade" / "Investigação") voltaram a
ser participantes da empresa própria — 90 vínculos reapontados, zero órfãos. Backup dos registros
originais em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/backups-historicos/backups/2026-08-18-rebaixa-clientes-alvo.json`.

> **A causa está a montante, e continua aberta:** o modal de alvo avulso
> (`resources/views/autenticado/consulta/fontes.blade.php`) oferece "Cadastrar como Cliente" no
> mesmo nível das outras duas opções, e é a única que não pede nada além do clique — as outras
> exigem empresa própria ou escolher um cliente no select. Alvo de diligência entra na carteira
> pelo caminho de menor atrito. Task em `docs/backlog.md`.
>
> 🔴 **Direção revertida por decisão de produto (2026-09-17, Felipe):** em vez de rebaixar a
> opção, TODA tela que pergunta o vínculo passou a mostrá-la **primeiro e já marcada**
> (`VinculoParticipante::padrao()` = `novo_cliente`; consultas, `/app/processos` e o "Guardar" do
> resultado). O atrito para virar Cliente agora é zero cliques — o risco medido em 2026-08-18 fica
> **aceito, não resolvido**. A rede de segurança é o F3 (rebaixar Cliente → Participante), hoje só
> por CLI; a tela com preview passa a ser a única mitigação pendente.

---

## F4 — Reverter o rebaixamento (janela de 30 dias)

Pedido do Felipe (2026-08-01): permitir desfazer sem perder dado, **se** não custar armazenamento
demais. Custa **zero adicional** — a chave é não arquivar a saída, e sim manter a entrada.

### Medição que decide o desenho

```
DERIVADAS (o que o rebaixamento apaga)     FONTE (o que já está guardado hoje)
efd_notas          21 MB  / 27.695         efd_importacoes.arquivo_base64
efd_notas_itens    28 MB  / 34.346           17 MB de SPED bruto
efd_catalogo_itens  2,6 MB / 9.583           ~10 MB comprimidos na tabela
apurações           0,35 MB
                  ───────
                   ~52 MB
```

Tudo nas 52 MB é derivado do `arquivo_base64` pelo motor Laravel (`ProcessarEfdImportacaoJob`), que
não faz chamada externa. Então:

> **Rebaixar** = apagar as derivadas (libera 52 MB) e **estacionar** a importação.
> **Reverter** = reimportar da fonte que nunca saiu do lugar.

### A reimportação não órfãna nada — verificado

Todas as FKs para `efd_notas.id` e `efd_importacoes.id` são internas ao subsistema EFD
(`efd_notas_itens`, `efd_notas_consolidados`, apurações, catálogo + histórico, retenções,
divergências). **Nada de fora aponta para uma nota por id** — alertas e clearance ligam por
`chave_acesso`/`documento`. IDs novos da reimportação não quebram referência externa.

### O que não segue a regra

| Grupo | Tratamento | Motivo |
|---|---|---|
| XML | arquivar as linhas | `xml_importacoes` **não** guarda o XML bruto (só `filename` + contadores) — não é reimportável. Irrelevante em tamanho: 456 kB / 10 notas |
| `nfe_consultas`, `cte_consultas` | arquivar as linhas | consulta paga, não derivável, uma linha por documento |
| `priv_*`, `certificados_digitais` | **não arquivar** | LGPD: apagar é apagar; guardar cópia "por via das dúvidas" é o oposto do que a lei pede. Certificado é arquivo do próprio usuário — ele reenvia |

### Regras

- **Estacionar ≠ órfão.** A importação preservada ganha estado explícito, não um `cliente_id` nulo
  por omissão. A regra dura nº 5 continua valendo: nenhuma FK fica nula por descuido.
- **Janela de 30 dias**, depois expurgo da importação estacionada. Sem teto, o espaço liberado
  volta como dívida permanente.
- **Reversão é job, não botão** — SPED PIS/COFINS leva ~5 min para reprocessar.
- **Não é restauração byte a byte.** A reimportação roda o motor de HOJE; se o parser evoluiu no
  intervalo, o resultado sai levemente diferente do original. Na prática é bom (correções entram),
  mas precisa estar dito **na tela**, não só nesta spec.
- **A trilha de F3 registra a reversão também** (`account_activity_logs`), com o mesmo shape.

## F5 — Origem do cliente nunca é "indefinida" ✅ (2026-08-06)

Achado a partir de uma observação do Felipe sobre `/app/consulta/lote/285`.

`App\Support\ClienteOrigem::dados()` decidia o rótulo por `origem_tipo === 'PROPRIO'`. Ninguém
escreve essa string: `EnsureEmpresaPropriaExists` cria o registro com `is_empresa_propria => true`
e mais nada. **O branch que imprimiria "Empresa própria" era código morto** — e a única entidade
cujo dono é conhecido por definição caía no fallback.

A flag virou a autoridade, e **vem antes da procedência**: a empresa própria costuma ser justamente
a que tem SPED importado, e deixar a importação vencer a rotularia como mais um cliente da carteira.
`is_empresa_propria` responde *de quem é este cadastro*; `origem_tipo`, *por onde ele entrou* —
perguntas diferentes, e só a primeira decide o rótulo.

**O backfill previsto não era necessário** — verificado em produção, não presumido. Os 4 cadastros
com `origem_tipo` nulo que não são empresa própria já resolvem certo em tempo de execução: 3 exibem
a importação real (`EFD ICMS/IPI`, `EFD PIS/COFINS`) e 1 cai em `Manual`, que é o que ele é. Gravar
a coluna congelaria um valor que o fallback deriva com mais precisão.

Resultado: as 4 empresas próprias da base saíram de origem indefinida para "Empresa própria".

Commit `8629d5c`. Testes: `tests/Unit/Clientes/ClienteOrigemTest.php` — a flag identifica, e vence a
importação vinculada.

## Invariante do vínculo provisório (F1, fechada em 2026-08-06)

`origem_ref.dono_provisorio` marca o vínculo posto por CÓDIGO enquanto o dono do lote está
indefinido. Existe porque, pós-F1, "dono == empresa própria" **deixou de significar provisório** —
a empresa própria virou o dono padrão de quase tudo que nasce por código.

> **A invariante:** `dono_provisorio` só é `true` enquanto o dono ainda for o placeholder do
> importer. Quem declara um dono — por qualquer porta — encerra a provisoriedade.

São **4 escritores** de `participantes.cliente_id`, e todos a respeitam:

| Escritor | Comportamento |
|---|---|
| `XmlNotaImporter` | MARCA quando o dono cai no fallback (`! $clienteId && ! $imp->cliente_id`) |
| `DefinirClienteXmlService` | LIMPA ao transferir; só transfere com o flag presente **e** dono ainda sendo o padrão |
| `ParticipanteController::update` | LIMPA — todo update da ficha é declaração explícita |
| `XmlImportacaoController::salvarCnpjsNovos` | LIMPA sob cliente real; MARCA quando cai no fallback |

Mais `ClienteController::reatribuirParticipantes`, que LIMPA: voltar de um cliente excluído é fato
declarado, não espera por decisão.

Três correções foram necessárias para chegar aqui, todas pelo mesmo sintoma — participante com dono
declarado sendo movido em silêncio. **Ao acrescentar um escritor novo de `cliente_id`, decida
explicitamente o que ele faz com o flag.** O gatilho é traiçoeiro: `XmlImportacaoController::show`
chama `autoDefinirSeClienteExistente` num **GET**, então basta reabrir a tela de uma importação
antiga para a transferência disparar.

## A chave do documento — CPF e CNPJ (2026-08-31)

Cliente e Participante são a mesma pessoa jurídica vista de dois lados, e a única coisa que os
liga é o documento. Então a **forma canônica do documento** é regra de identidade, não detalhe de
formatação.

> 🔴 **`App\Support\Documento::normalizar()` é a chave.** Nenhum lugar que compare, indexe,
> agrupe ou grave documento pode usar `preg_replace('/\D/')`.

Pela **IN RFB 2.229/2024**, em vigor desde julho de 2026, o CNPJ tem **letra**: a raiz (8) e a
ordem (4) aceitam `A-Z`, e só os dois dígitos verificadores continuam numéricos. O primeiro já
está no dump da RFB — `00000000E08G12`, uma agência do Banco do Brasil aberta em 31/07/2026. Um
strip numérico transforma isso em `0000000012` e a identidade se perde **em silêncio**.

Como a coluna guarda CPF **ou** CNPJ, `normalizar()` desempata pelo dígito verificador:

- **Sem letra:** devolve os dígitos. Comportamento histórico intacto, DV nenhum exigido — CNPJ de
  DV inválido (dado velho, dado de teste) continua sendo CNPJ.
- **Com letra, 14 posições e mod-11 fechando:** CNPJ alfanumérico.
- **Com letra e DV não fechando:** a letra era rótulo (`"CPF 12345678901"` também mede 14) — vale
  o numérico embutido.

O DV é o único sinal confiável: um CNPJ alfanumérico pode ter **exatamente 11 dígitos** depois do
strip (raiz numérica + ordem com 3 letras + DV), e medir `Cnpj::digitos()` o classificava como CPF.

**Dentro do Postgres a regra tem um gêmeo:** `Documento::sqlChave($coluna)` e os predicados
`sqlEhCnpj` / `sqlEhCpf` / `sqlEhDocumento`. Mudou a regra num lado, mude no outro. Antes deles a
expressão `regexp_replace(coalesce(documento, ''), '[^0-9]', '', 'g')` estava escrita à mão em 27
lugares, e `length(...) = 14` era o gêmeo do mesmo bug: o CNPJ com letra sumia do filtro.

Três coisas que **não** devem ser "corrigidas" numa varredura futura:

- **`Cnpj::digitos()` continua numérico.** É a base do ramo CPF; preservar letra ali faria o
  rótulo em `"CPF 123.456.789-01"` medir 14 e um CPF virar CNPJ.
- **`CnpjMascaradoResolver` usa `Cnpj::normalizar()`**, não `Documento::normalizar()`. Ele
  reconhece a máscara da SEFAZ por DV que não fecha — e o desempate do `Documento` devolveria o
  numérico embutido justamente nesse caso, cegando o resolver.
- **`SnapshotNormalizer::digits()` continua numérico**: também serve chave de acesso de 44. O
  documento saiu para o método irmão `documento()`.

Os ~106 `preg_replace('/\D/')` que sobraram em `app/` não são documento (CEP, telefone, chave de
acesso, processo, NIRE, matrícula, RG, título, inscrição estadual, NCM, CNAE) ou são ramo CPF.

⚠️ `identidades_declaradas.documento` é `varchar(11)` — cabe CPF, **não** cabe CNPJ. É o único
lugar do schema onde o alfanumérico não entraria, e hoje é intencional (a tabela guarda CPF).

## Regras duras (não regredir)

1. **Invariante escopada por movimento** continua valendo nos dois sentidos: participante COM
   movimento sobrevive à promoção; cliente COM movimento só rebaixa com consentimento explícito.
2. **CNPJ mascarado nunca vira Participante nem Cliente** (`CnpjMascaradoResolver`).
3. **PF exige finalidade declarada** (LGPD) em qualquer criação ou reclassificação que crie
   registro novo.
4. **Papel não é gate.** Nunca bloquear rota, consulta ou preço por papel.
5. **Rebaixamento nunca deixa órfão.** Toda FK do cliente rebaixado termina migrada, apagada ou
   redirecionada — nenhuma fica `NULL` por omissão.
6. **Documento tem UMA chave: `Documento::normalizar()`** (e `Documento::sqlChave()` no SQL).
   `preg_replace('/\D/')` sobre documento é regressão — come a letra do CNPJ alfanumérico e a
   leitura falha **calada**, devolvendo lista vazia.

## Testes

**F0 (feito):** promoção de participante com processo monitorado preserva o vínculo de parte e a
assinatura.

**F1:** form recusa `cliente_id` nulo; as 4 portas devolvem o mesmo conjunto de opções; backfill
não toca participante que já tem dono.

**F2 (feito):** papel gravado em cada uma das 9 portas; backfill classifica os 3 casos e não
sobrescreve declaração; auditoria acusa divergência sem alterar linha; o banco recusa valor fora do
enum e dá `investigado` a quem nasce sem declaração; o filtro chega às ações em lote.

**F3:** preview conta certo por tabela; rebaixamento sem movimento não pede confirmação;
rebaixamento com movimento sem consentimento é recusado; balde 1 chega inteiro no participante;
balde 2 não deixa órfão (`SELECT` por `cliente_id` do id apagado volta 0 em cada tabela);
participantes do cliente rebaixado vão para a empresa própria; assinatura de monitoramento
sobrevive apontando para o participante.

## Questões fechadas (Felipe, 2026-08-03)

- **Excluir cliente REATRIBUI seus participantes à empresa própria** — nunca apaga junto, nunca
  deixa órfão. `ClienteController::destroy` hoje faz `$cliente->delete()` sem tratar participantes;
  com a FK `set null` eles viram órfãos em silêncio, que é o defeito que o F1 existe para matar.
  A FK vira `restrict` como rede de segurança, não como caminho: o `destroy` reatribui antes.
- **A reatribuição precisa ser VISÍVEL.** Participante que muda de dono sem explicação aparece na
  empresa própria do usuário sem que ele saiba de onde veio. A proveniência (`veio do cliente X,
  excluído em DD/MM`) fica em `origem_ref`, e a tela do participante mostra.

## Questões fechadas (Felipe, 2026-08-01)

- **Rebaixar a empresa própria é PROIBIDO.** Guard explícito, não só ausência de botão — o
  middleware `EnsureEmpresaPropriaExists` a recriaria no request seguinte, produzindo duplicata do
  próprio CNPJ do usuário. Recusa com mensagem de domínio.
- **Trilha do rebaixamento destrutivo vai em `account_activity_logs`.** A tabela já existe com o
  shape exato (`actor_user_id`, `acao`, `subject_type`, `subject_id`, `detalhes`, `ip`) e está
  **vazia** — construída e nunca usada. `detalhes` guarda a contagem por tabela do que foi apagado,
  igual ao que o preview mostrou.

  **Não usar `admin_action_logs`:** rebaixar é o usuário agindo sobre dado próprio, não admin
  agindo sobre terceiro. Misturar os dois sujaria a trilha administrativa, que existe justamente
  para separar "a casa mexeu" de "o dono mexeu".
