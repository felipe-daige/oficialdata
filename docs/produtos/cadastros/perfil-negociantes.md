---
status: pendente
atualizado: 2026-06-26
owner: OficialData
tags: [produtos, cadastros, perfil-negociantes]
---

# Painel "Principais Negociantes" no perfil (Cliente / Participante)

> Status: **DESIGN aprovado (2026-06-26) — NÃO CONSTRUÍDO.**
>
> Conferido em 2026-08-15: não existe `NegociantesRiscoService`, não existe
> `_negociantes-perfil.blade.php`, não há rota nem migration. A única ocorrência da palavra no
> código é um comentário no `MinhaEmpresaController`. O painel de contrapartes segue existindo
> **só** no resultado da consulta (partial `relacionamento-fiscal`), que é justamente o ponto de
> partida deste desenho.

## Objetivo

Trazer pro perfil do **Cliente** e do **Participante** o painel de contrapartes
("principais negociantes") que hoje só existe no resultado da consulta
(`relacionamento-fiscal` partial), porém:

1. mais polido (estética DANFE, igual aos KPIs do perfil);
2. **com badge de risco por contraparte** — Score Fiscal + resumo de certidão, ou
   "não consultado";
3. ordenado por volume (maior exposição no topo) com **realce** de exposição;
4. **consultar inline** a contraparte não consultada — sem sair da página, reusando o
   motor de consulta existente.

A tela vira um **mapa de exposição** da carteira: Score dá o nível, certidão dá o
motivo, volume dá a prioridade, botão dá a ação.

## Decisões (brainstorming 2026-06-26)

- **Escopo:** ambos os perfis. Cliente = contrapartes externas (participantes) com
  risco real; Participante = tuas empresas (clientes/própria), badge `[PRÓPRIA]` (vínculo,
  não risco).
- **Fonte do risco:** Score Fiscal (`participante_scores.classificacao`) como badge
  primário + sublinha de 1 linha com a certidão problemática (via `CertidaoBadge` sobre
  `dados_consultados`). `nao_avaliado`/sem registro = "não consultado".
- **Consultar inline:** real, **reusando** `calcular-custo` + `executar` + módulo de
  progresso. **NÃO** construir caminho de cobrança novo (motor intocado).
- **Histórico obrigatório:** a consulta inline gera um `ConsultaLote` normal — aparece no
  histórico (`/app/consultas` + card "Histórico de Consultas" do perfil) e tem view de
  resultado (`/app/consulta/lote/{id}`), idêntico a qualquer consulta. Ao concluir, o modal
  oferece "ver resultado".

## Modelagem confirmada

- `participante_scores` **não é morph**: colunas `participante_id` e `cliente_id`
  separadas (unique cada). Lookup da contraparte = `ParticipanteScore::where('participante_id',$pid)->where('user_id',$uid)`.
- `classificacao` ∈ {baixo, medio, alto, critico, nao_avaliado}. Model já expõe
  `classificacaoLabel`, `classificacaoCor`, `classificacaoBadgeClass` — **reusar**.
- `participante_scores.dados_consultados` (jsonb) guarda o snapshot da última consulta →
  resumo de certidão (`cnd_federal`, `cndt`, `cnd_estadual`, `fgts`...) via `CertidaoBadge`
  **sem query extra**.
- `ClienteFiscalResumoService` já entrega `relacionamentos` (=participantes) com
  `papel`/`top_cfops`/`valor_entrada`/`valor_saida`, ordenado por volume. **Falta** incluir
  `participante_id` na linha (hoje omitido em `->map(fn($e,$pid)=>[...])`, linhas ~100-107).
- `ParticipanteFiscalResumoService.relacionamentos` (=empresas próprias) já tem
  `is_empresa_propria` → badge `[PRÓPRIA]`.

## Componentes

### 1. Enriquecimento de dados (service layer)
- `ClienteFiscalResumoService`: adicionar `'participante_id' => (int) $pid` na linha do
  relacionamento.
- Novo: `app/Services/Consultas/NegociantesRiscoService.php` — recebe a lista de
  `relacionamentos` + `user_id`, faz **1 query** `ParticipanteScore::whereIn('participante_id', $ids)`
  e devolve, por `participante_id`: `{classificacao, score_total, badge_hex, badge_label,
  certidao_resumo, consultado:bool}`. `certidao_resumo` = 1ª certidão irregular encontrada
  no `dados_consultados` (CertidaoBadge). Sem score → `consultado:false`.
  - Isolado, testável, 1 responsabilidade: mapear participantes → risco de exibição.

### 2. View (partial)
- Novo `resources/views/autenticado/partials/_negociantes-perfil.blade.php`, derivado de
  `relacionamento-fiscal` mas:
  - estética DANFE (swatch hex, mono, `border-b-2` accent — igual KPIs do perfil);
  - coluna de badge à direita do nome (score/certidão/[PRÓPRIA]/[NÃO CONSULTADO]);
  - realce de exposição: faixa lateral âmbar (`border-l-4`, hex inline) quando
    `volume_alto AND (irregular OR nao_consultado)`. `volume_alto` = acima da mediana dos
    relacionamentos exibidos (ou top-N config).
  - reusa `_panorama-seletor` (mostrar N) e `_panorama-cfop-linha` onde fizer sentido.
- Badges com **hex inline** (regra dura do DS — nunca classe Tailwind de cor pra bg).

### 3. Placement
- Card "Principais negociantes" na coluna principal, logo abaixo de "Movimentações", nos
  dois perfis (`monitoramento/participante.blade.php`, `clientes/show.blade.php`).
- Controllers (`ParticipanteController::show`, `DashboardController` cliente/detalhes)
  montam o resumo fiscal + passam `negociantes` (relacionamentos enriquecidos) à view.

### 4. Consultar inline (modal)
- Botão "Consultar" na linha não consultada (só perfil Cliente; contrapartes externas).
- Modal DS (`<x-modal>`, onclick inline — padrão cache-robusto):
  - lista planos ativos (default = nenhum/primeiro com score; gratuito só dá cadastral).
  - chama `POST /app/consulta/calcular-custo` → preview custo/saldo do 1 participante.
  - confirma → `POST /app/consulta/executar` com `participante_ids:[pid]`, `plano_id`,
    `tab_id` (uuid).
  - progresso: reusa `progresso-automacao.js` + SSE `progresso:{user}:{tab_id}`.
  - ao concluir: oferece **"ver resultado"** (`/app/consulta/lote/{id}`) e recarrega o
    partial de negociantes (badge preenche). Lote já aparece no histórico.
- **Backend:** zero novo no motor de cobrança. Endpoints já existem e validam ownership,
  cap gratuito, saldo. (Ref. `ConsultaController::calcularCusto`/`executar`.)
- Segurança: nunca confiar no front — `executar` já revalida `user_id`/ownership do
  participante e saldo. Manter.

## Fora de escopo (YAGNI)
- Histórico relacional de score por contraparte (já existe `participante_scores` +
  `score:backfill`).
- Consultar várias contrapartes de uma vez no inline (multi-seleção fica na tela Nova
  Consulta; link secundário "abrir na Nova Consulta").

## Fases / progresso
- [ ] F1 — `NegociantesRiscoService` + teste (mapeamento participante→risco, não-consultado).
- [ ] F2 — `ClienteFiscalResumoService` carrega `participante_id` + teste.
- [ ] F3 — partial `_negociantes-perfil` (DANFE, badge, realce) + wiring nos 2 controllers/views.
- [ ] F4 — modal consultar inline (reuso calcular-custo/executar/progresso) + "ver resultado".
- [ ] F5 — validação manual e2e no browser (prod) + screenshots.

## Testes
- Unit: `NegociantesRiscoService` — participante com score baixo/alto/critico, sem score
  (não consultado), certidão irregular extraída de `dados_consultados`.
- Feature: perfil Cliente renderiza painel com badge correto; perfil Participante mostra
  `[PRÓPRIA]`; smoke (nenhum 5xx).
- Reuso: não duplicar lógica de cobrança — inline bate nos endpoints existentes.

## Riscos / notas
- Host = PROD: views/controllers refletem ao vivo. Editar com cuidado, `view:clear` após.
- `participante_scores.unique(participante_id)` → 1 score por participante (último). OK pro badge.
- Badge usar `classificacaoCor`/`Label` do model (fonte única) — não reinventar cores.
