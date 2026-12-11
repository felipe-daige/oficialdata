---
status: congelado
atualizado: 2026-12-10
owner: OficialData
tags: [produtos, importacao-efd, sped, motor]
---

# Importação EFD (SPED)

> 🔴 **Área apagada em 10/12/2026** (reforma da navegação, entrega 3): rotas, telas, código e tabelas
> saíram da plataforma. Este documento ficou como registro histórico; não descreve nada que exista.
> Dump dos dados no servidor: `/root/backup-fiscal-20261210/fiscal.dump`.


## Filtros do histórico EFD/XML — 14/11/2026

- [x] Busca automática por cliente/documento/arquivo, seletor EFD/XML e competência. EFD cruza o período declarado; XML cruza a emissão das notas e encontra clientes resolvidos por nota quando não há cliente único no cabeçalho.
- [x] Queries restritas à conta; vazio filtrado distinto de nenhuma importação. Nome PF aparece no preview quando vinculado ao cabeçalho.

Log 14/11/2026 — Regressões EFD/XML e revisão desktop/celular claro/escuro aprovadas. [Contrato e evidências](../../plataforma/spa.md#filtros-automáticos-de-listagens--14112026).

> **Roda 100% no Laravel.** O n8n saiu do OficialData em 2026-07-23 e a extração EFD foi o último uso
> a migrar. Não há webhook, `API_TOKEN` nem endpoint de entrada — o upload despacha
> `ProcessarEfdImportacaoJob` na fila `database` e o container `worker` executa.
>
> Estado conferido contra o código e o banco em **2026-08-15**.

## Fluxo

```text
EfdImportacaoController::upload
  → valida, detecta tipo, DEDUPLICA (escopado por cliente_id), checa quota
  → cria efd_importacoes (arquivo_base64 = SPED bruto)
  → ProcessarEfdImportacaoJob (fila database, worker)
      L1 SpedParser + ContextWalker      tokenizer streaming, pai→filho
      L2 FiscalDriver / ContribDriver    + 1 handler por registro
      L3 PersistenciaEngine              3 passadas em streaming, sem OOM
      L5 ProgressoEmitter                escreve DIRETO no cache (SSE), sem callback HTTP
  → FinalizarImportacaoService           resumo_final + EfdAuditoriaService (oráculo)
```

Arquitetura detalhada, camadas e harness de shadow: [`motor-laravel.md`](motor-laravel.md).
Runbook de validação de lote: [`validacao-lote-14-efds.md`](validacao-lote-14-efds.md).
Reconciliação computado × declarado: [`validacao-confiabilidade/`](validacao-confiabilidade/README.md).

## Onde o dado cai

| Chave do resumo | Registros SPED | Tabela |
|---|---|---|
| `participantes` | 0150 | `participantes` (tabela compartilhada — **não** existe `efd_participantes`) |
| `catalogo` | 0200 | `efd_catalogo_itens` |
| `notas_servicos` | A100 + A170 | `efd_notas` + `efd_notas_itens` |
| `notas_mercadorias` | C100 + C170 | `efd_notas` + `efd_notas_itens` |
| `notas_transportes` | D100 + D190 | `efd_notas` + `efd_notas_itens` |
| `apuracao_pis_cofins` | M100 → M610 | `efd_apuracoes_contribuicoes` |
| `apuracao_icms` | E100 → E520 | `efd_apuracoes_icms` |
| `retencoes_fonte` | F600 | `efd_retencoes_fonte` |

`efd_notas.origem_arquivo`: `fiscal` (ICMS/IPI, blocos C/D) · `contribuicoes` (PIS/COFINS, bloco A).
Classificação modelo → bloco tem fonte única em `App\Support\Efd\ModeloDocumento`.

`tipo_efd` usa **exclusivamente** os valores canônicos `EFD ICMS/IPI` e `EFD PIS/COFINS`. Valores
antigos (`EFD_FISCAL`, `EFD_CONTRIB`, `EFD Fiscal`, `EFD Contribuições`) foram migrados — comparar
contra os canônicos.

Retrocompatibilidade: `resumo_final` antigo usa as chaves `A`, `C`, `D`; o frontend aceita ambas.

## Operacional

- **Importação travada:** `IMPORTACAO_STALE_MINUTOS=15` no `.env` (o default do
  `config/importacao.php` é 3, insuficiente — SPED PIS/COFINS leva ~5 min). O scheduler
  `importacao:expirar-travadas` roda `everyMinute` e marca a importação zumbi como `erro`.
- **Dedup no upload** é escopado pelo `cliente_id` do request e roda **antes** da criação da
  importação. O dedup de `0200` no `PersistenciaEngine` é global por `(cliente_id, cod_item)`.
- Editar job exige `docker restart oficialdata-worker-1` — o worker carrega o código na subida.
- **Ações do detalhe:** nova importação e exportação ficam na barra responsiva abaixo do
  cabeçalho. Excluir importação fica numa faixa permanente separada; tipo, período e status
  continuam como badges informativos no cabeçalho.

## Log

- **2026-08-31** — Detalhe da importação adotou a barra compartilhada de ações, com controles
  canônicos no mobile/desktop e exclusão visualmente separada.
- **2026-08-15** — Diretório revisado contra código e banco: 14 → 4 arquivos. Dez specs foram para
  [`../../_arquivo/specs-concluidas/importacao-efd/`](../../_arquivo/specs-concluidas/importacao-efd/)
  por descreverem estado que não existe mais. Quatro delas afirmavam **pendência ou bug aberto que
  já estava resolvido**, e uma era ativamente perigosa:
  - `saidas-efd-icms-ausentes-2026-05-17.md` — "🔴 CRÍTICO · notas de SAÍDA não são importadas ·
    **Não corrigido**". O banco tem **13.267 notas de saída fiscal** contra 7.005 de entrada: saída
    é a maioria. Bug resolvido, doc nunca atualizado.
  - `inconsistencias-extracao-2026-05-15.md` — auditoria reaberta por causa do item acima.
  - `timeout-progresso-2026-05-19.md` — "aberto". `ExpirarImportacoesTravadas` + scheduler existem.
  - `c190-design-2026-05-17.md` — "pendente execução". `HandlerC190.php` e `HandlerD190.php` existem.
  - `dedup-importacao.md` + `dedup-importacao-plan.md` (906 linhas de plano) — dedup está no
    `PersistenciaEngine` e no `EfdImportacaoController`.
  - Este `README.md` dizia que importações "seguem o fluxo normal de fila/**webhook**" — não há
    webhook desde 2026-07-23.
- 2026-06-11 — Upload EFD reaberto; modo manutenção removido da UI, do controller e da config.
