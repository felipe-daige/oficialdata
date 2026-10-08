---
status: concluido
atualizado: 2026-09-24
owner: OficialData
tags: [plataforma, camada-consultas, ficha-alvo-painel]
---

# Ficha do alvo no painel de consulta

**Tela:** `/app/consultas` — card do alvo selecionado.
**Código:** `ConsultaController::certidoesAlvo` + `fichaCadastralAlvo` + `salvarInscricoesAlvo` ·
`resources/views/autenticado/consulta/partials/_ficha-alvo.blade.php` ·
`public/js/consulta-fontes.js` (`montarFichaAlvo`, `montarConsultasRetratil`, `ligarFichaCadastro`).
**Status:** entregue 2026-07-28.

## Contexto

Ao selecionar um alvo, o card abria direto no mosaico de certidões (`detalhe-blocos` com
`esperadasTodas` = TODAS as consultas possíveis, dezenas de cards), que enterrava o resto do
formulário. E o CNPJ não tinha nada equivalente ao formulário de dados do CPF — nenhuma
identidade à vista.

## O que a tela faz agora

1. **Ficha cadastral (PJ)** — sempre visível. Razão social, documento, badges de situação
   cadastral e regime tributário, grade com nome fantasia, município/UF, CNAE, porte, natureza
   jurídica, início de atividade, capital social e telefone. Lida do cadastro
   (`participantes`/`clientes`), **custo zero**. CPF não repete: os campos editáveis do
   formulário PF já são a ficha dele.
2. **Consultas e certidões** — bloco **retrátil, fechado por padrão**, com cabeçalho
   `N de M consultas já realizadas · última em dd/mm/aaaa hh:mm`. O mosaico só entra no DOM
   quando abre. Estado em `a.consultasAberto` (sobrevive ao re-render de `renderSelecionados()`).
3. **Empty-state** (CNPJ nunca enriquecido) — a ficha **busca sozinha** o cadastro na Receita
   (`POST /app/consulta/alvo/{tipo}/{id}/cadastro` → `ConsultaController::consultarCadastroAlvo`),
   pela mesma origem gratuita da fonte `cadastro` (`FichaCadastralPublica`, minhareceita, cache
   12 h), grava no alvo via `AtualizarFichaCadastralService` (preenche-se-vazio) e troca o bloco
   pela ficha preenchida. Sem lote, sem cobrança. O botão **"Consultar cadastro · Grátis"** fica
   como "tentar de novo" quando a Receita não responde. **Até 2026-09-23** o botão só marcava a
   fonte no seletor — na etapa 2 isso não tinha efeito visível e o usuário lia como botão morto.

4. **Consultar IE** (2026-09-24) — botão ao lado do campo de IE. Consulta o **CCC** (SVRS, todas as
   UFs, R$ 0) pela UF do cadastro: `POST /app/consulta/alvo/{tipo}/{id}/ie` →
   `ConsultaController::consultarIeAlvo` → `CccConsultaService`, que deixa o pedido em
   `storage/app/private/rpa/ccc/pedidos/` para o `docker/rpa/ferramentas/ccc-atendente.mjs` consultar
   no Chrome logado do `rpa-1` (o cookie gov.br nunca sai de lá). Preenche-se-vazio; divergência volta
   na resposta sem sobrescrever. **Várias IEs sem uma Normal clara** (ex.: produtor rural + substituto
   tributário): nada é gravado e a ficha lista cada uma com "Usar esta". **Janela fechada:** só admin executa (`App\Support\ConsultaIeCcc`,
   lido do ator); os demais veem o botão apagado com "Em breve". Depende de sessão gov.br humana —
   operação em `docs/provedores/sefaz-rs/sintegra.md` (2026-09-24).

## Decisão: a ficha é read-only, exceto IE e IM

**Regra dura.** Só `inscricao_estadual` e `inscricao_municipal` são editáveis
(`POST /app/consulta/alvo/{tipo}/{id}/inscricoes`). Todo o resto é read-only, com link
"Editar cadastro completo" (nova aba, sem `data-link` — navegar no SPA descartaria a seleção de
alvos/fontes) para o CRUD de participante/cliente.

**Por que IE/IM podem:** não estão no `$map` do `AtualizarFichaCadastralService` — a minhareceita
não devolve nenhuma das duas. Só entram por EFD 0000, XML, colheita da CND ou digitação. E
`CndMunicipalFonte::motivoIndisponivel()` manda literalmente *"Cadastre a IM no perfil do CNPJ
para consultar"* — era beco sem saída no exato momento em que o usuário agiria. Gravada, a IM é
lida no passo 1 do `InscricaoMunicipalResolver` e **nunca mais é reconsultada**.

**Por que o resto não pode:** `AtualizarFichaCadastralService` é **preenche-se-vazio** (só escreve
quando o campo está vazio; único volátil é `situacao_cadastral`). Um valor digitado por cima não
é apenas dado errado — ele deixa o campo não-vazio e **blinda permanentemente a RFB de gravar
ali**. E CNAE alimenta o `RegimeEstimadoResolver` (CNAE 64/65 = Lucro Real), o score de risco e o
BI. Editar `situacao_cadastral` seria pior: sumiria no próximo `aplicar()`, silenciosamente.

Campo apagado grava **NULL**, não `''` — o `InscricaoMunicipalResolver` testa `whereNotNull` +
`!= ''` no cross-cadastro.

## Gotchas

- A ficha é HTML pronto do servidor injetado por `innerHTML`; `<script>` não executa. Os
  listeners são presos em `ligarFichaCadastro()` depois da injeção.
- Valor digitado mora em `a.inscricoes` — `renderSelecionados()` recria o DOM e a ficha volta do
  cache HTML com o `value` original do servidor.
- **Não** chamar `sincronizar()` no sucesso do save: ele reconstrói a ficha e o aviso
  "✓ Guardado" sumiria no mesmo tick. O gate da CND Municipal por IM é server-side
  (`aplicavelPara`), então não há o que reavaliar no front.
- Rota nova → `route:cache` em app, worker e scheduler. Sem isso o `route()` do partial derruba
  o painel.

## Testes

`tests/Feature/Advocacia/CertidoesAlvoTest.php` — 13 testes: ficha sem consulta anterior, regime
"Não consultado", CPF sem regime, contadores do retrátil, IE/IM editáveis × RFB read-only,
empty-state grátis, gravação/apagamento de IE-IM, recusa em CPF (422) e ownership (404).

## Vínculo do alvo na lista de busca (2026-08-18)

`participantes.cliente_id` é NOT NULL — todo participante existe no contexto de um cliente — mas a
linha da lista de `/app/consultas` nunca mostrava esse vínculo. Quem tem a carteira inteira
pendurada na **empresa própria** via só contrapartes soltas, sem cliente associado em lugar nenhum
da tela.

- `linhaResultado` passou a imprimir `🏠 Cliente: <nome>` abaixo do documento, **suprimido** quando o
  resumo fiscal logo abaixo já nomeia a MESMA empresa (senão é a mesma informação duas vezes).
- A empresa própria **é o usuário** (mesmo `user_id`, cadastro separado só para carregar
  CNPJ/IE/endereço): a linha dela diz "Sua empresa", e na lista de clientes o badge deixa de ser
  "Cliente" e vira "Sua empresa".
- `ConsultaController::vinculoClienteAlvo` é a fonte do rótulo: `razao_social` → `nome` → nome da
  empresa do usuário → nome do usuário. Nunca vazio. Vale para a conta cujo cadastro de empresa
  própria não tem razão social (conta PF, ou registro criado pelo `EnsureEmpresaPropriaExists`, que
  grava `razao_social` nula em PF) — cair em `—` escondia justamente o vínculo que nunca falta.
  Mesma cadeia em `ParticipanteFiscalResumoService` (`empresa_nome`) e em
  `formatarFiscalResumoLista` (`empresa_label`).
