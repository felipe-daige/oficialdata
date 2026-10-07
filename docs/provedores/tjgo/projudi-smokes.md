---
status: em-andamento
atualizado: 2026-09-22
owner: OficialData
tags: [provedor, tjgo, smokes]
---

# Evidência operacional — Projudi TJGO

Ledger append-only. Nenhuma cobrança de saldo em nenhum smoke (comando não persiste, não fatura
o cliente — o custo abaixo é o que a OficialData pagou ao CapSolver).

## 2026-09-22 — Achado do caminho público (sondagem, sem captcha)

`GET projudi.tjgo.jus.br/` (200, 110.414 bytes, bate com o censo de 2026-09-02) tem 3 forms de
login E um link solto `./BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=24` ("Pública
processual", título "Consultar Processos de 1º e 2º grau"). `GET` desse link: 200, 35.689 bytes,
formulário com `CpfCnpjParte`/`NomeParte`/`ProcessoNumero` e Turnstile
(`sitekey: "0x4AAAAAABeYdOewv6AT0dzB"`). R$ 0 — só GET.

## 2026-09-22 — 1ª consulta real: Banco do Brasil (script de sondagem, fora da classe final)

Alvo `00000000000191`. Turnstile resolvido via `CapSolver::resolverTurnstile()` pela saída
residencial — **de primeira**, sem "Captcha inválida". POST devolveu `Consulta Todos Processos`,
15 processos na tabela, paginação até "Última" = página 1945 (15/página). Primeiro registro:
`5119738-92.2012.8.09.0051`, Polo Passivo `BANCO DO BRASIL S/A - AGENCIA Nº 1610-1`, Polo Ativo
`MUNICIPIO DE GOIANIA`, distribuição `10/09/2012 00:00:00`. HTML salvo como fixture
(`tests/Fixtures/Consultas/tjgo_projudi_bb.html`). Custo: 1 Turnstile (~R$ 0,03).

## 2026-09-22 — 2ª consulta real: CNPJ-teste sem processo (empty state)

Alvo `11222333000181` (CNPJ de teste, checksum válido, nenhuma entidade real). POST devolveu
`var mensagemErro = 'Nenhum Processo foi localizado.';` — sem tabela, sem erro de captcha. Fixture:
`tests/Fixtures/Consultas/tjgo_projudi_vazio.html`. Custo: 1 Turnstile (~R$ 0,03).

## 2026-09-22 — 3ª consulta real: pela classe final, busca por NÚMERO — resposta inesperada

`php artisan projudi:smoke-tjgo --processo=5271584-25.2013.8.09.0051` (um dos processos achados na
2ª consulta). `ProcessoNumero` enviado como dígitos puros (mesmo padrão do CPF/CNPJ). Resultado:
`status=retry`, "Resposta inesperada do TJGO (nem relação, nem 'nada consta')" — nem tabela nem a
mensagem de vazio. **Não remedido com outro formato** (com máscara) por custo — gap aberto em
[README §Gaps](projudi.md#gaps). Custo: 1 Turnstile (~R$ 0,03), sem entrega.

## 2026-09-22 — 4ª consulta real: pela classe final, busca por CPF/CNPJ — sucesso, pipeline completo

`php artisan projudi:smoke-tjgo 00000000000191`, agora pela classe de produção
(`ProjudiTjgoProvider` → `ProjudiTjgoResultadoParser` → `TjgoProjudiProcessosFonte`), não mais o
script de sondagem. `status=sucesso`, 15 processos, `tem_mais_paginas=true`, mesmos 5 primeiros
registros da 1ª consulta (mesma sessão de dados da origem). Confirma a classe real, não só o
script descartável. Custo: 1 Turnstile (~R$ 0,03).

**Total gasto nesta rodada: 4 tokens Turnstile, ~R$ 0,12.**

## 2026-09-22 — tentativa de medir ficha + página 2 ao vivo: TJGO fora do ar, R$ 0 gasto

Antes de implementar ficha (`Id_Processo`) e paginação, tentei medir as duas ao vivo reusando o
mesmo token de uma busca real (script de sondagem descartável, fora da classe final). Landing
(`GET /`) falhou em **3 sessões residenciais diferentes** (IPs distintos via `session-<random>`):
`504 Gateway Timeout` (11s), `cURL 35 TLS reset` (4s), `cURL 28 timeout` (15s) — nenhuma chegou a
comprar Turnstile. Proxy confirmado saudável à parte (`GET ifconfig.me/ip` pelo mesmo proxy: `200`,
IP BR). É a origem mesma fora do ar, não o proxy nem o código — bate com o `retry` real de produção
do mesmo dia ("O portal do TJGO não respondeu a página inicial", lote 720).

**Decisão:** implementar paginação sem a medição ao vivo (contrato do `buscaPublica(N)` já
totalmente lido da fixture estática da BB — reuso de token é comportamento do PRÓPRIO JS da
origem, não invenção nossa) e cobrir com fixture SINTÉTICA
(`tests/Fixtures/Consultas/tjgo_projudi_pagina2_sintetica.html`). Ficha (`Id_Processo`) fica
adiada — o formato de resposta é genuinamente desconhecido e não dá pra inferir de HTML nenhum já
capturado. Custo: **R$ 0** (nenhuma tentativa passou do landing).

**Pendência:** primeira expansão de página real em produção é a medição que faltou aqui — se vier
"resposta inesperada da origem", o reuso de token falhou (ver §Paginação no README).

## 2026-09-22 — ficha do processo (`Id_Processo`): sucesso, 15/15

Sonda descartável via `tinker` (fora da classe final), pergunta do Felipe: "o TJGO não tem 2º
grau?". Busca `CpfCnpjParte=00000000000191` pela residencial + Turnstile, e na MESMA sessão
`POST /BuscaProcesso` com `PaginaAtual=-1` + `Id_Processo` para cada linha da página 1. Resultado:
15/15 fichas `200` (`Dados Processo`, 127–287 KB), **reusando o token da busca** — nenhum captcha
extra por ficha. 14 com `Julgado 2º Grau: Não`, todas em vara/juizado; 1
(`5389361-43.2013.8.09.0144`, Silvânia) com `Sim` e o recurso só como movimentação (`Recurso
Autuado` → `Recurso Distribuído: 10ª Câmara Cível`), mesmo número. Nenhum processo parado na
Câmara na amostra. Contrato em [README §Ficha do processo](projudi.md#ficha-do-processo-medida-2026-09-22-1515-abertas).
Custo: **3 Turnstile (~R$ 0,09)** — 2 rodadas de 6 + 9 fichas, e uma 3ª rodada repetida por erro
de filtro de saída na sonda (o resultado já tinha sido gravado).

## 2026-09-22 — busca + fichas pela classe final: sucesso, 15/15

`ProjudiTjgoProvider` com `abrir_fichas=true` ligado só em runtime (tinker; config cache de prod
intocado), alvo `00000000000191`. 15/15 fichas abertas com o token da busca, `fichas_truncadas=0`,
nenhuma linha rasa. Todas `grau=1` (serventia de vara/juizado), 41–152 movimentações cada;
`5389361-43.2013.8.09.0144` com `julgado_segundo_grau=true` e recurso lido (Apelação Cível, 10ª
Câmara Cível, relator, 21/03/2025). Card: 14 × `1º grau`, 1 × `1º grau · já julgado no 2º grau`.
Ainda sem processo parado na Câmara para provar `grau=2` ao vivo. Custo: **1 Turnstile (~R$ 0,03)**.

## 2026-09-22 — Estado de Goiás (`01409580000138`): 2º grau medido, parser corrigido

Busca pela classe final com fichas (runtime), 15/15 fichas, **229 s**. 11 processos em 1º grau com
recurso lido (Câmaras, Assessoria de Recursos Constitucionais), 2 parados na Câmara
(`7026923-13.2010.8.09.0051`, `7085858-12.2011.8.09.0051`) — que saíram **sem grau e sem vara**:
a ficha do 2º grau não troca a `Serventia`, ganha o bloco "Dados Recurso" (`Serventia Recurso`) e
renomeia a de origem para `Serventia Origem`. Capturadas as duas fichas (sonda, mesmo token) e o
parser corrigido; fixture real `tjgo_projudi_ficha_camara.html`. Achados de brinde: classe
`Recurso Apelação (CPC)` perdia o `)` e órgão `3ª Câmara Cível (Conexão Relator) 7061504.13.2010`
saía com o sufixo. Custo: **2 Turnstile (~R$ 0,06)**.

## 2026-09-22 — juiz/relator via "Responsáveis pelo Processo"

Pergunta do Felipe: o card não mostrava o juiz. A ficha não traz magistrado; a página
"Responsáveis" (botão da ficha, `PaginaAtual=-4`) traz. Sonda (1 Turnstile) em 1º e 2º grau,
implementação, e busca real pela classe final no Estado de Goiás (1 Turnstile, 149 s): 2/2 relatores
no 2º grau, 7/13 juízes no 1º. Os 6 faltantes, sondados (2 Turnstile — o 1º gravou nada por
permissão de diretório): 2 eram `Magistrado UPJ` (cargo não aceito) e 1 tinha `Juiz` normal na
página — request instável; corrigidos com o cargo UPJ e 1 retry quando a tabela não vem. Custo da
rodada: **4 Turnstile (~R$ 0,12)**.

## 2026-09-23 — tempo da página: de ~150–230 s para 39 s (fichas em faixas paralelas)

Pergunta do Felipe: "impossível 20 páginas levarem uma hora". Medição por etapa (1 Turnstile):
landing 3,5 s · form 2,6 s · captcha 3,3 s · busca 9,4 s · ficha 3,4–5,1 s (453–763 KB, TTFB ~2,6 s
— o gargalo é o servidor começar a responder, não a banda) · "Responsáveis" ~2,5 s. Em fila: 30
pedidos × ~3 s. Paralelo na MESMA sessão (1 Turnstile): fichas 15/15 certas em 25 s, mas
"Responsáveis" 15/15 TROCADOS — a página mostra o último processo aberto na sessão. Faixas com
sessão PRÓPRIA (1 Turnstile): 15/15 fichas, 15/15 magistrados, 25 s, sem captcha extra (sessão nova
abre a ficha só com `Id_Processo` + token). Classe final no ar: 49 s com 2 fichas falhando → retry
de ficha → **39 s, 15/15 completos**. Custo da rodada: **5 Turnstile (~R$ 0,15)** (um timeout na
landing antes do captcha, sem custo).

## 2026-09-23 — sessão reaproveitada entre páginas; token vence em ~5 min

Pedido do Felipe (reaproveitar a busca entre páginas). (1) Mesma sessão + mesmo token, páginas
2–6 do Estado de Goiás: 15 processos novos cada, ~8 s por página, funcionando também após 60 s
parado (1 Turnstile). (2) Implementado com cache da sessão: páginas 2–3 sem captcha, mas numa
2ª passada (~6 min depois) TODAS as fichas falharam. (3) Sonda de expiração (1 Turnstile, 330 s de
espera): principal ✅, faixa já validada ✅, **faixa nova ❌** (volta o formulário), página 2 na
principal ✅ — o token vence em ~5 min e só vale para validar sessão nova. (4) Corrigido guardando
as faixas junto + fallback na sessão principal: página 1 → espera 6 min → páginas 2–4: **60/60
fichas, 60/60 magistrados, ~30 s por página, R$ 0 de captcha** (1 Turnstile). Achado de brinde:
`Goiânia - Central de Controle, Automação e Expedição de RPVs` (8 de 45) saía sem grau — regra
"comarca na frente → 1º grau". Custo da rodada: **3 Turnstile (~R$ 0,09)**.
