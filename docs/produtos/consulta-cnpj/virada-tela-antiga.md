---
status: em-andamento
atualizado: 2026-09-30
owner: OficialData
tags: [produtos, consulta-cnpj, virada, legado]
---

# Virada: a tela antiga de consulta sai de cena

Parte da [consulta pelo alvo](fluxo-por-alvo.md). Com `CONSULTA_ALVO_PUBLICO` ligada, **ninguém mais
vê a tela antiga** (`/app/consultas` pelo catálogo): toda entrada nela é traduzida para o fluxo novo.
A flag desfaz tudo — desligada, a tela antiga volta a responder como antes.

## Fase A — ponto único de tradução ✅ (2026-09-30)

`ConsultaController::fontesIndex` → `destinoNoFluxoPorAlvo()`. Vale fora do Contratar monitoramento
e sem `fluxo=alvos` (que já é a etapa 2 do fluxo novo). Os ~15 atalhos espalhados pelas telas
**não foram editados**: a tradução está num lugar só.

| Entrada antiga | Destino |
|---|---|
| sem parâmetro | `/app/consultas/alvos` |
| `?clientes=1,2` / `?participantes=3` | `?fluxo=alvos&alvo=cliente:1,cliente:2` / `participante:3` |
| `?alvo=…` | o mesmo, com `fluxo=alvos` |
| `?documento=X` na carteira (participante antes de cliente) | `?fluxo=alvos&alvo=<ref>` |
| `?documento=X` fora da carteira | `/app/consultas/alvos?documento=X` — campo de busca preenchido, prévia da Receita |
| só `?fonte=`/`?kit=` | `/app/consultas/alvos?fonte=…` — seguem no "Escolher fontes" |

- **O resto da query segue junto** (fonte, kit, campos do imóvel, `uf`…): é o `data-prefill` da etapa
  de fontes que os lê, igual à tela antiga. Na etapa de alvos, vão em `data-repasse` e são anexados
  ao "Escolher fontes" pelo `consulta-alvos.js`.
- 🔴 **Ref de outra conta é descartada** na tradução (ids conferidos contra o dono).
- `?clientes=` e `?participantes=` **não eram lidos por ninguém** desde a tela à la carte: os atalhos
  da ficha do participante, minha empresa, nota EFD, participantes importados e risco abriam o
  catálogo vazio. Com a tradução voltam a levar o alvo.

Testes: `tests/Feature/Consulta/ConsultaAlvosTourEChipsTest.php` (seção "fase A").

## Fase B — tirar o código do modo antigo (pendente)

Não é código morto ainda: o **Contratar monitoramento** (`/app/monitoramento/contratar`) usa o
mesmo `fontes.blade.php` e `consulta-fontes.js` no layout antigo (3 etapas, alvos no meio).
Ordem: migrar o Contratar para o estilo do fluxo por alvo → remover os ramos do modo tradicional
do blade e do JS → trocar os atalhos para apontarem direto ao fluxo novo (opcional; a tradução
já cobre). Só depois de alguns dias da Fase A estável.

## Log

- 2026-09-30 — Fase A no ar: tradução única em `fontesIndex`, etapa de alvos recebe `?documento=`
  e repassa fontes/kit/imóvel. `nova.blade.php` e `ConsultaController::index` removidos antes, no
  commit da virada.
