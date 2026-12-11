---
status: congelado
atualizado: 2026-12-10
owner: OficialData
tags: [produtos, clearance]
---

# Clearance DF-e

> 🔴 **Área apagada em 10/12/2026** (reforma da navegação, entrega 3): rotas, telas, código e tabelas
> saíram da plataforma. Este documento ficou como registro histórico; não descreve nada que exista.
> Dump dos dados no servidor: `/root/backup-fiscal-20261210/fiscal.dump`.


## Busca nos históricos — 14/11/2026

- [x] Lotes buscam cliente/partes/documentos/chave/número dos snapshots além de lote e erro. Busca avulsa também ignora acentos e normaliza documentos; cliente PF usa nome quando não há razão social.
- [x] Ambos atualizam enquanto se digita; preservam fluxo lote/avulsa, conta, filtros e detalhes expansíveis.

Log 14/11/2026 — Testes de busca PF, partes, documento mascarado, ausência de resultado e previews aprovados; revisão desktop/celular claro/escuro em fixtures. [Contrato e evidências](../../plataforma/spa.md#filtros-automáticos-de-listagens--14112026).

## Leitura dos PDFs — 14/10/2026

- [x] PDFs de dashboard, busca e lote: exposição na abertura e divergências em fichas, com valores/justificativas integrais. [Inventário, evidências e limites](../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


Validação de documento fiscal (NF-e, CT-e) contra a SEFAZ via InfoSimples. Roda **100% no Laravel**
desde 2026-06-08 — não há n8n em nenhum caminho. Estado conferido contra código e banco em
**2026-08-31**.

> 🔴 **Correção de 2026-08-15.** Este README abria dizendo que o snapshot SEFAZ vive em colunas de
> `xml_notas` (`situacao_sefaz`, `verificado_sefaz_em`, `consulta_lote_id`). **Essas três colunas
> nunca existiram** — conferido no schema. Era a decisão de 2026-04-27, revertida em 2026-05-12
> quando se constatou que `nfe_consultas`/`cte_consultas` nunca tinham sido dropadas. O README
> ficou na versão revertida.

## Os dois acervos, e por que são separados

| | O que guarda | Tabela |
|---|---|---|
| **Acervo do contador** | O que foi declarado/importado | `xml_notas` (import XML) · `efd_notas` (SPED) |
| **Snapshot SEFAZ** | A última verificação por documento | `nfe_consultas` · `cte_consultas` |

Ligados por `(user_id, chave_acesso)`. "Declarado × SEFAZ" é **JOIN explícito** entre os dois — o
que o contador declarou não se mistura com o que a SEFAZ respondeu. Custo: a listagem precisa do JOIN.

`UNIQUE (user_id, chave_acesso)` em cada tabela de snapshot ⇒ **UPSERT puro**: só a verificação mais
recente sobrevive. Histórico relacional é dívida conhecida (exigiria dropar a unique e adicionar
`(user_id, chave_acesso, consultado_em)`); abrir só com demanda real.

## Motor

```text
lote:    ClearanceController::validar        ┐
avulsa:  ClearanceController::consultarNfe   ┘→ ClearanceLoteService::iniciarComItens
  → Bus::batch(ProcessarClearanceJob)          fila database
  → DocumentoConsultaService                   InfoSimples receita-federal/{nfe,cte}
  → {Nfe,Cte}SnapshotNormalizer → SnapshotPersister → nfe_consultas | cte_consultas
  → FecharClearanceLoteService
```

**Lote e busca avulsa compartilham o motor.** Fazem a MESMA chamada externa e gravam o MESMO
snapshot — por isso têm o mesmo preço.

| Item | Valor | Fonte única |
|---|---|---|
| Clearance por documento | **R$ 1,00** | `ValidacaoContabilService::CUSTO_DOCUMENTO` |
| Clearance **Full** por documento | **R$ 2,00** | `ValidacaoContabilService::CUSTO_DOCUMENTO_FULL` |

O param da chave na InfoSimples chama-se **`nfe`** / **`cte`**, não `chave`. NFS-e é bloqueada.

## Gates e idempotência

- `CLEARANCE_BUSCA_AVULSA_HABILITADA=true` no `.env` (default do config é `false`) — busca avulsa
  **ativa em produção** desde 2026-07-11.
- `cliente_id` é obrigatório na avulsa.
- Dedup contra acervo **e** snapshot antes de cobrar; `reconsultar=true` força e recobra.
- **Precheck** (`POST /app/clearance/buscar/precheck`) roda antes do submit: chave já no acervo
  bloqueia a avulsa e oferece o clearance da nota pelo mesmo preço. O guard server-side de cobrança
  permanece como defesa — o precheck é UX, não autorização.
- No resultado concluído da busca avulsa, abrir o detalhe, iniciar nova busca e exportar ficam na
  barra responsiva de próximos passos. O status permanece no cabeçalho do resultado; não volta a
  competir visualmente com as ações.
- A URL canônica do resultado avulso é `GET /app/clearance/lote/{id}`; PDF, XLSX e CSV ficam sob
  `/app/clearance/lote/{id}/{formato}`. O endereço antigo `/buscar/resultado/{id}` responde com
  redirect permanente e preserva query string e formato.

## Código

| Responsabilidade | Onde |
|---|---|
| Controller | `app/Http/Controllers/Dashboard/ClearanceController.php` |
| Motor do lote | `app/Services/Clearance/ClearanceLoteService.php` · `FecharClearanceLoteService.php` |
| Consulta e snapshot | `app/Services/Clearance/Sefaz/` (`DocumentoConsultaService`, normalizers, `DocumentoSnapshot`) |
| Contraparte mascarada | `app/Services/Clearance/CnpjMascaradoResolver.php` |
| Regularidade da contraparte | `RegularidadeContraparteService.php` (reusa o motor da Consulta CNPJ) |
| Divergência declarado × SEFAZ | `DivergenciaService.php` |
| Smoke pago sem cobrar nem persistir | `php artisan clearance:smoke {chave} {nfe\|cte}` |

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|
| ❔ `indefinido` | [`acabamento-laravel.md`](../../_arquivo/specs-concluidas/clearance/acabamento-laravel.md) | Clearance DF-e — Acabamento Laravel (detalhe, listagem e resultado) |
| ❔ `indefinido` | [`busca-avulsa-precheck-classificacao.md`](busca-avulsa-precheck-classificacao.md) | Busca Avulsa — Precheck, Auto-cadastro e Classificação de Partes |
| ✅ `concluido` | [`certificado-a1.md`](certificado-a1.md) | Consulta SEFAZ com Certificado Digital A1 (Camada B — consumo) |
| 🔧 `em-andamento` | [`clearance-full-camada-a.md`](clearance-full-camada-a.md) | Clearance Full — Camada A (regularidade da contraparte) |
| ✅ `concluido` | [`itens-na-listagem-e-detalhe.md`](itens-na-listagem-e-detalhe.md) | Itens negociados no expansivo da listagem e no detalhe da nota (Clearance) |
| ❔ `indefinido` | [`n8n-README.md`](../../_arquivo/specs-concluidas/clearance/n8n-README.md) | Clearance DF-e — Documentação operacional do n8n |
| ✅ `concluido` | [`ordenacao-volume-listagem.md`](../../_arquivo/specs-concluidas/clearance/ordenacao-volume-listagem.md) | Ordenação inicial da listagem por volume |
| ✅ `concluido` | [`pdf-executivo.md`](pdf-executivo.md) | PDF Executivo — Resultado de Clearance |
| ❔ `indefinido` | [`pendencias-implementacao.md`](../../_arquivo/specs-concluidas/clearance/pendencias-implementacao.md) | Clearance NF-e / CT-e — Pendências de Implementação |
| 📐 `pendente` | [`score-fiscal.md`](score-fiscal.md) | Score Fiscal — Substituir Simulação por Dados Reais |
| ❔ `indefinido` | [`sintegra-enriquecimento-ie.md`](../../_arquivo/specs-concluidas/clearance/sintegra-enriquecimento-ie.md) | Enriquecimento avulso de IE via SINTEGRA (removido) |
| ✅ `concluido` | [`status-consulta-listagem.md`](../../_arquivo/specs-concluidas/clearance/status-consulta-listagem.md) | Status de consulta na listagem de notas |

## Produto

| Doc | Conteúdo |
|---|---|
| [`planos.md`](../../_arquivo/specs-concluidas/clearance/planos.md) | Estrutura comercial dos planos de clearance (V1/V2) |
| [`integracao-infosimples-nfe.md`](../../_arquivo/specs-concluidas/integracao-infosimples-nfe.md) | Como Clearance consome InfoSimples para NF-e/CT-e |
| [`provedores/infosimples/contrato-nfe-cte.md`](../../provedores/infosimples/contrato-nfe-cte.md) | Schema dos outputs InfoSimples NF-e/CT-e |
| [`cnpj-mascarado/`](cnpj-mascarado.md) | Contraparte mascarada na consulta sem certificado (`00000...`/`RAIZ***`): `CnpjMascaradoResolver`, identificação por sufixo+nome, política de colisão — ✅ 2026-07-11 |

## Pipeline

| Doc | Conteúdo |
|---|---|
| [`efd-resumo-final-payload.md`](efd-resumo-final-payload.md) | Estrutura do `resumo_final` gravado ao fim da extração EFD (formato mantido; hoje quem monta é o motor Laravel) |
| [`../../_arquivo/n8n/`](../../_arquivo/n8n/README.md) | Code nodes e queries do n8n para clearance e busca avulsa (NF-e + CT-e) |

## Tasks ativas (linkadas do backlog)

Cada task aqui tem arquivo dedicado com plano de fases + progresso. Ver `docs/backlog.md` pra status raso.

- _(criar arquivos dedicados conforme as tasks abaixo entrarem em andamento)_
- ~~Busca avulsa NF-e e CT-e ponta-a-ponta~~ ✅ **CONCLUÍDA + ATIVADA 2026-07-11** — 100% Laravel (motor do lote compartilhado via `iniciarComItens`), flag `CLEARANCE_BUSCA_AVULSA_HABILITADA=true` em prod, smoke real validado. Plano executado: `docs/superpowers/plans/2026-06-08-busca-avulsa-nfe-cte.md`
- Clearance em lote — fechamento do pipeline e classificação operacional
- PDF executivo do resultado de clearance

## Histórico (specs arqueológicas)

Specs de design originais ficam em `docs/superpowers/specs/`:
- `2026-04-10-clearance-nfe-design.md`
- `2026-04-17-buscar-nfe-redesign-design.md`
- `2026-04-19-nfe-cte-consultas-design.md` (SUPERSEDED — `nfe_consultas`/`cte_consultas` foram removidas)
- `2026-04-24-clearance-resultado-tratamento-exposicao-design.md`
- `2026-04-28-clearance-comparacao-declarado-sefaz-design.md`

Specs antes de 2026-04-30 podem referenciar paths antigos (`docs/infosimples-nfe-outputs.md`, `docs/n8n-clearance/`).


## Log de progresso

- 2026-09-06: teste do painel sem fallback de senha e com banco definido no ambiente, permitindo validação isolada da migração.
