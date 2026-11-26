---
status: em-andamento
atualizado: 2026-11-26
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
| sem parâmetro | a própria `/app/consultas` desenha a etapa de alvos (era `/consultas` até 25/11/2026) |
| `?clientes=1,2` / `?participantes=3` | `?fluxo=alvos&alvo=cliente:1,cliente:2` / `participante:3` |
| `?alvo=…` | o mesmo, com `fluxo=alvos` |
| `?documento=X` na carteira (participante antes de cliente) | `?fluxo=alvos&alvo=<ref>` |
| `?documento=X` fora da carteira | `/app/consultas?documento=X` (etapa de alvos): campo de busca preenchido, prévia da Receita |
| só `?fonte=`/`?kit=` | `/app/consultas?fonte=…` (etapa de alvos): seguem no "Escolher fontes" |

- **O resto da query segue junto** (fonte, kit, campos do imóvel, `uf`…): é o `data-prefill` da etapa
  de fontes que os lê, igual à tela antiga. Na etapa de alvos, vão em `data-repasse` e são anexados
  ao "Escolher fontes" pelo `consulta-alvos.js`.
- 🔴 **Ref de outra conta é descartada** na tradução (ids conferidos contra o dono).
- `?clientes=` e `?participantes=` **não eram lidos por ninguém** desde a tela à la carte: os atalhos
  da ficha do participante, minha empresa, nota EFD, participantes importados e risco abriam o
  catálogo vazio. Com a tradução voltam a levar o alvo.

Testes: `tests/Feature/Consulta/ConsultaAlvosTourEChipsTest.php` (seção "fase A").

## Fase B1 — Contratar monitoramento pelo alvo ✅ (2026-09-30, no ar, **não commitado**)

`/app/monitoramento/contratar` (inclusive o "Monitorar esta seleção" do lote, com `?alvo=…&frequencia=`)
entra pela mesma tradução, marcado `modo=monitoramento` (`destinoNoFluxoPorAlvo(…, ['modo' => …])`).
Na etapa de fontes, `fluxo=alvos&modo=monitoramento` liga `$modoMonitoramento`: volta o bloco
"Com que frequência" (pré-marcado pelo `?frequencia=`), o botão vira **Contratar monitoramento** e o
envio sai como `fluxo=monitoramento` com a frequência escolhida — o `/executar` já aceitava.
🔴 Não commitado: as edições moram na etapa 2 do fluxo por alvo (`fontes.blade.php`,
`consulta-fontes.js`), que ainda é trabalho não commitado de outra sessão e não existe no HEAD.
Pendência de UX: a trilha do topo diz "Catálogo de consultas" nesse modo.

## Fase B2 — tirar o código do modo antigo (pendente)

Com a B1, o layout antigo (3 etapas) só aparece com a flag DESLIGADA — ele é o caminho de volta.
Removê-lo acaba com o rollback por flag, então só depois de alguns dias estável, e só depois de a
etapa 2 do fluxo por alvo estar commitada (são os mesmos arquivos, hoje editados por outra sessão).

## Log

- 2026-11-26: Destino sem alvo passou de `/consultas` para `/app/consultas`: quando a tradução é a própria URL, `fontesIndex` desenha a etapa de alvos em vez de redirecionar (`ehEstaUrl`). `/consultas` redireciona com 301. Ver [fluxo-por-alvo](fluxo-por-alvo.md).
- 2026-09-30 — Fase A no ar: tradução única em `fontesIndex`, etapa de alvos recebe `?documento=`
  e repassa fontes/kit/imóvel. `nova.blade.php` e `ConsultaController::index` removidos antes, no
  commit da virada.
- 2026-09-30 — B1 no ar: Contratar monitoramento pelo alvo (frequência na etapa de fontes). Testes: seção "fase B1" do `ConsultaAlvosTourEChipsTest`. Conferido no Chromium com a tela real: fonte marcada, mensal pré-marcado, botão Contratar monitoramento.
