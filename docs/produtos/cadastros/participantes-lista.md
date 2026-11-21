---
status: concluido
atualizado: 2026-11-14
owner: OficialData
tags: [produtos, cadastros, participantes-lista]
---

# Listagem de Participantes — Movimentação, Origem e Badges de Consulta

## Busca automática em clientes e participantes — 14/11/2026

- [x] Ambas usam `data-filtros-auto`: digitação atualiza após 350 ms, selects aplicam sem recarga completa. Mantém `BuscaAlvos`, filtros avançados, seleção em lote e inicialização das ações; nova busca reinicia a paginação.

Log 14/11/2026 — Regressões de busca e revisão desktop/celular claro/escuro com fixtures. [Contrato e evidências](../../plataforma/spa.md#filtros-automáticos-de-listagens--14112026).

> **Status:** concluído (2026-07-03)
> **Rota:** `GET /app/participantes` — `ParticipanteController::index` + view `autenticado/monitoramento/participantes-importados.blade.php`

## Estado atual — 2026-09-25

- [x] Clientes e participantes usam os mesmos componentes `components/cadastros/`: cabeçalho, tabela responsiva, identidade, contato e consultas. As seções abaixo registram decisões históricas; o antigo cockpit e a tabela de largura fixa foram substituídos.
- [x] Advogado/imobiliária: identidade, contato, localização, consultas e ações. Contador conserva movimentação, regime e contexto fiscal (origem em participantes; quantidade de participantes em clientes).
- [x] Consultas recolhidas por padrão, consolidadas por fonte com `App\Services\Cadastros\ConsultaResumo`, classificação canônica, datas e vencimentos do registro de certidões. A fonte recente não apaga outras fontes do histórico.
- [x] Últimos cadastrados primeiro por padrão (criação + ID decrescentes); nome e movimentação continuam como opções.
- [x] Navegação pelo nome ou menu de ações nas duas telas, sem clique genérico na linha que intercepte detalhes. CPF continua bloqueado para seleção em lote; filtros, dossiê e `return_to` preservados.

## Log de progresso

- 2026-10-07 — Busca por nome das duas listas (e do "selecionar todos") passa por `BuscaAlvos::filtrarLista`, a mesma do seletor da consulta: termos em qualquer ordem, sem acento, nome fantasia, CNPJ com ou sem máscara, fallback com erro de digitação e relevância antes da ordem da tela. Em `/app/clientes` a busca de texto fazia `documento LIKE '%%'` e não filtrava ninguém. Teste: `tests/Feature/Clientes/BuscaPorNomeListasTest.php`.

- 2026-10-03 — Exportações PDF de clientes/participantes agrupadas em quatro colunas para a nova escala de impressão; CPF/CNPJ formatados sem quebra e sem perder zeros. Campos de cadastro e movimentação preservados.

- 2026-09-25 — Padronização canônica com componentes reais compartilhados e serviço único de consolidação. Removida classificação manual paralela da CND Federal na lista de participantes. Validação: 33 testes aprovados/160 assertions, 1 skip preexistente; Pint e Vite aprovados; renderização das duas listas nas três visões em produção como `www-data`, sem persistir preferências.

## Contexto

A listagem de participantes tinha três problemas:

1. **Sem movimentação** — a lista não mostrava o volume fiscal do participante (valor e nº de notas
   EFD), e ordenava por `created_at`, o que enterrava os participantes mais relevantes.
2. **Origem bugada** — a coluna Origem fazia `match($part->origem_tipo)` contra valores
   (`SPED_EFD_FISCAL`, `NFE`...) que **não existem no banco**: o n8n não preenche `origem_tipo`
   (799 de 804 vazios em prod; os poucos preenchidos são `xml`/`PROPRIO`). O badge renderizava
   vazio e o filtro de origem nunca casava nada.
3. **Só 1 badge de consulta** — apenas CND Federal aparecia; as demais fontes consultadas
   (Estadual, Municipal, FGTS, CNDT, SINTEGRA, Sanções CGU, Improbidade CNJ) ficavam invisíveis.

## Decisões

- **Movimentação**: `ParticipanteFiscalResumoService::resumoMovimentacao()` (1 query agregada em
  `efd_notas` com `origem_arquivo='fiscal'` + `cancelada=false`) passa a servir **três** usos no
  index: filtro de relação (papel), coluna de movimentação (valor + qtd) e badge de papel.
  Volume é de **todas as empresas/clientes** do usuário (sem recorte por cliente).
- **Ordenação**: padrão vira **valor movimentado desc** (subquery `SUM(valor_total)` em
  `efd_notas`, mesmos filtros fiscais), com param `ordem` whitelisted:
  `movimentacao` (default) | `recentes` | `nome`.
- **Origem derivada** (não confiar em `origem_tipo`): `ParticipanteOrigem` —
  `importacao_efd_id` preenchido → rótulo pelo `tipo_efd` da importação (`EFD ICMS/IPI` /
  `EFD PIS/COFINS`, nomes canônicos); `origem_tipo` legado `SPED_*` respeitado; `xml|NFE|NFSE` →
  XML; `MANUAL` → Manual; resto → "Não informada". O **filtro** de origem muda para grupos
  derivados: `efd` | `xml` | `manual` (aplicado por `aplicarFiltroOrigem()`, compartilhado com
  `todosIds`). Não é backfill de banco — apenas exibição/filtro; o n8n continua dono do dado.
  Desde 2026-07-13, a mesma fonte única atende também a ficha `/app/participante/{id}` e o detalhe
  do Score de Risco, incluindo o nome real do arquivo de importação.
- **Badges de consulta**: mesmo padrão da listagem de clientes (`DashboardController::clientes`) —
  `ResultadoDetalhePresenter::blocos($ultimoResultado)` + rótulo curto por fonte, cor via
  `CertidaoBadge` (fonte única de classificação). Substitui o badge solitário de CND Federal;
  a meta de validade da CND Federal permanece.
- **Coluna "Status de Consulta" removida** — só repetia `consulta_status_meta`, que já aparece
  na célula do participante. O espaço virou a coluna Movimentação.

## Arquivos

- `app/Http/Controllers/Dashboard/ParticipanteController.php` — index/todosIds
- `resources/views/autenticado/monitoramento/participantes-importados.blade.php`
- `tests/Feature/MonitoramentoParticipantesViewTest.php`
- `tests/Feature/Participantes/ParticipantesListaMovimentacaoTest.php` (novo)

## Fases

- [x] Controller: resumoMovimentacao servindo filtro+coluna, ordenação por volume, origem derivada, certidoes_badges
- [x] View: coluna Movimentação, strip de certidões, origem derivada, seletor de ordenação, filtro origem novo
- [x] todosIds espelhando o filtro de origem derivado
- [x] Testes atualizados + novos (ordenação por volume, badges, origem derivada/filtro)

## Extensão: `/app/clientes` (2026-07-03)

Mesma receita aplicada à lista de clientes (`DashboardController::clientes` + `clientes/index.blade.php`),
**melhorada**: coluna Movimentação traz total + breakdown `↓ entradas · ↑ saídas` (coloridos) + qtd de
notas + última emissão (`até MM/AAAA`), agregado por `cliente_id` em `efd_notas` (fiscal, não canceladas,
1 query pra página). Ordenação default por volume desc via `leftJoinSub` (com `withCount('participantes')`
re-aplicado após o `select('clientes.*')` — senão o count some), `ordem=movimentacao|nome|recentes`.
A coluna Contato (email/telefone, só telas xl) saiu — dado vive na ficha do cliente.

Dois acabamentos pós-review do usuário:
- **Movimentação unifica EFD + XML com dedup por chave de acesso**: a mesma nota costuma existir
  nas duas origens (importada por XML e depois via SPED, ou vice-versa — em prod 10/10 notas XML
  eram duplicatas). EFD (fiscal, não cancelada) vence; XML entra só quando a chave não está no EFD
  do usuário (`UNION ALL` + `NOT EXISTS`, closure `$notasUnificadas` usada na ordenação e na
  agregação da página). `tipo_nota` 0/1 do XML mapeia pra entrada/saída.
- **Certidões de consulta com ESCOPO CLIENTE**: resultados gravados com `cliente_id` direto (sem
  participante) não apareciam — a lista só resolvia via participante de mesmo documento e o cliente
  ficava "Não Consultado"/sem badges mesmo consultado. Agora os dois caminhos são buscados e vence
  o resultado mais recente.

Testes: `tests/Feature/Clientes/ClientesListaMovimentacaoTest.php` (7).
Nota: o componente `x-regime-tributario` foi reescrito em 2 linhas (valor + nota curta) — nota inline
com "—" era truncada nas colunas estreitas de ambas as listas.

## Navegação da sidebar (2026-07-03)

- [x] `Clientes` aponta diretamente para `/app/clientes`, sem submenu de cadastro.
- [x] `Participantes` aponta diretamente para `/app/participantes`, sem submenu de cadastro.
- [x] `Consulta CNPJ` aponta diretamente para `/app/consulta/nova`, sem submenu — Histórico e
  Planos viraram botões no header da tela (o header ganhou o padrão responsivo grid-2/flex das
  listagens). Histórico já linkava Nova Consulta; Planos já linkava "Usar plano" → nova.
- [x] A criação continua disponível pelos CTAs `Novo Cliente` e `Novo Participante` nos cabeçalhos
  das respectivas listagens.

Teste: `tests/Feature/SidebarTest.php` garante os links diretos e a ausência das rotas de criação na
sidebar.

## Padronização estrutural das duas listagens (2026-07-03)

Revisão completa de `/app/clientes` e `/app/participantes`, incluindo o aninhamento das `divs`.
A divergência principal era estrutural: clientes usava `space-y-6`, participantes combinava margens
manuais diferentes e ainda possuía um `</div>` excedente. Cabeçalhos, barras de seleção, tabelas,
paginação e modais também tinham padrões paralelos.

Decisões aplicadas:

- [x] Shell e cabeçalho compartilhados em `x-cadastro-lista-layout` (container, título, subtítulo,
  ações responsivas e ritmo vertical único).
- [x] Resumo e filtros com os mesmos cards, busca com ícone, cinco controles básicos e ordem visual.
- [x] Barra de seleção e ações em lote com a mesma responsividade, tipografia, botões e ícones.
- [x] Tabelas com sete colunas, mesmas larguras-base e ordem comum: cadastro, movimentação, regime,
  situação/certidões, contexto específico e ações.
- [x] Documento do cliente incorporado à célula principal, como já ocorria em participantes.
- [x] Estado vazio dentro do `tbody` e paginação dentro do card da tabela nas duas telas.
- [x] Modais de exclusão no padrão DANFE (`rounded border`, sem `rounded-xl`/sombras do padrão antigo).
- [x] Erro inline de clientes não reserva espaço quando vazio.

Cobertura: `tests/Feature/CadastrosListasEstruturaTest.php` valida o shell compartilhado e a ordem das
colunas; as suítes funcionais de clientes e participantes continuam cobrindo dados, filtros e ações.

## Dossiê em lote de participantes (2026-07-03)

Paridade de botões com `/app/clientes`: header (`btn-dossie-lote-header`, no lugar do "Voltar") e barra
de ações em lote (`btn-dossie-lote`, entre Exportar e Consultar) abrem o `modal-dossie-lote` —
"Participantes selecionados (N)" (default quando há seleção) ou "Todos os participantes (filtros
atuais)" via `/app/participantes/todos-ids`. Submit é form POST (download) para
`POST /app/participantes/dossie-lote` (`ParticipanteController::dossieLote`): reusa
`DossieParticipanteBuilder::montar` por participante, **ordena por volume EFD desc** e corta no mesmo
teto do lote de clientes (`DossieLoteBuilder::TETO_ITENS = 50`, os maiores entram primeiro; flag
`truncado` avisa no PDF). View nova `reports/dossie/participantes-lote.blade.php` (capa/índice +
`_bloco` por participante — mesma fonte única dos dossiês standalone). Diferença pro lote de clientes:
sem select "top N por cliente" (aqui o alvo já é o participante). Testes na suíte
`ParticipantesListaMovimentacaoTest` (PDF real + ownership + presença dos botões).
