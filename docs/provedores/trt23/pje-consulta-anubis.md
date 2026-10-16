---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, contrato, trt23, pje, anubis]
---

# TRT23 — `pje-consulta-api` atrás do Anubis (contrato)

[Visão geral](README.md) · [Fontes](fontes.md) · [Provas](smokes.md)

A consulta processual por número do TRT23 (`pje.trt23.jus.br/pje-consulta-api`, 1º e 2º grau no
mesmo host, grau no cabeçalho `X-Grau-Instancia`) passou a ficar atrás do **Anubis** (techaro,
versão `v0.0.0-20261009023315-da1270fcb927`), um anti-robô de prova de trabalho. O contrato da API
em si é o mesmo dos outros TRTs ([`PjeConsultaApiProvider`](../../../app/Services/Consultas/Providers/PjeConsultaApiProvider.php)).
Medido em **2026-10-16**.

- Só a `pje-consulta-api` está protegida. A `pje-certidoes-api` (CEAT do TRT23) responde JSON sem
  Anubis — a certidão trabalhista não foi afetada.
- O CloudFront da frente barra UA curto (`Mozilla/5.0` → `403`): sempre o UA completo do config.

## O desafio

`GET` em qualquer caminho da API devolve `200` em **HTML** ("Making sure you're not a bot!"), com o
JSON em `<script id="anubis_challenge" type="application/json">`:

- `rules.algorithm = "fast"`, `rules.difficulty = 8`;
- `challenge.id` (UUID), `challenge.randomData` (128 hex);
- `challenge.metadata` grava **`X-Real-IP` e `User-Agent`** de quem pediu.

Junto vem o cookie `techaro.lol-anubis-cookie-verification-*` (30 min), que precisa voltar na
entrega.

## A prova

`sha256(randomData + decimal(nonce))` com `difficulty` dígitos hex zero no início (8 = 4 bytes =
2³² tentativas em média). `fast` e `slow` usam o mesmo PoW; `argon2id`/`hashx` são outra família
(wasm) e não são suportados.

| Executor | Taxa | Dificuldade 8 |
|---|---|---|
| PHP `hash()` | ~0,9 M/s | ~80 min — inviável |
| Binário C (OpenSSL/SHA-NI, midstate), 2 threads, `nice 19` | ~11,8 M/s | **330 s** (spike) |

A duração é geométrica: a média é ~5 min com 2 threads, mas cada desafio pode sair em segundos (a
1ª renovação agendada, 2026-10-16 01:30 SP, levou 10,77 s) ou passar de 10 min (timeout de 900 s; a
falha só adia para o próximo ciclo de 10 min).

## A entrega

`GET /.within.website/x/cmd/anubis/api/pass-challenge?id&response=<hash>&nonce&redir&elapsedTime`,
com o cookie de verificação → `302` + `Set-Cookie: techaro.lol-anubis-auth-347ddb4a=<JWT EdDSA>`.

- `exp − iat` = **604.800 s (7 dias)**.
- Claim `restriction`: preso ao **IP + UA + `Accept-Language`** de quem pediu. Trocar qualquer um
  invalida — medido: o mesmo cookie sem `Accept-Language` recebe o desafio de novo; com
  `pt-BR,pt;q=0.9` (`PjeConsultaApiProvider::ACCEPT_LANGUAGE`, usado pelos dois lados) devolve JSON.
- Com o cookie, a API volta a responder JSON; o captcha de imagem da ficha completa continua (2Captcha,
  como nos outros TRTs).

## Implementação

| Peça | Papel |
|---|---|
| [`bin/anubis-pow.c`](../../../app/Services/Consultas/Anubis/bin/anubis-pow.c) + `build.sh` | Solver nativo estático; binário fora do git |
| [`DesafioAnubis`](../../../app/Services/Consultas/Anubis/DesafioAnubis.php) | Lê o desafio; confere a prova em PHP |
| [`SolverAnubis`](../../../app/Services/Consultas/Anubis/SolverAnubis.php) | Roda o binário; recusa algoritmo/dificuldade fora do suportado antes de gastar CPU |
| [`PassaporteAnubis`](../../../app/Services/Consultas/Anubis/PassaporteAnubis.php) | Cookie no cache `database`; `exp` do JWT; quando renovar |
| [`RenovadorAnubis`](../../../app/Services/Consultas/Anubis/RenovadorAnubis.php) | Desafio → prova → entrega → confere que a origem aceita → grava |
| [`pje:anubis-renovar`](../../../app/Console/Commands/PjeAnubisRenovarCommand.php) | Scheduler, a cada 10 min (`runInBackground`, trava 30 min) |
| `PjeConsultaApiProvider` | Portal com `anubis: true` manda o cookie; desafio na resposta → invalida + `retry` |

Quando renovar: sem passaporte, ou faltando < 12 h → a qualquer hora; faltando < 48 h → só entre
02 h e 05 h (SP). Sem passaporte, o provider consulta sem cookie: se o TRT tirar o Anubis, nada trava.
O HTML do desafio **nunca** vira "nada consta".

Duas falhas seguidas com o passaporte vencendo em < 24 h → `AnubisPassaporteFalhouAdmin` (e-mail +
Telegram), no máximo a cada 6 h.

## Runbook

- Compilar o solver (host, raiz do repo): `sh app/Services/Consultas/Anubis/bin/build.sh`.
  `app/` é bind-mount em app, worker, scheduler e app-test: não precisa rebuild de imagem.
- Renovar à mão: `docker exec -u www-data oficialdata-scheduler-1 php artisan pje:anubis-renovar --portal=trt23 --forcar`.
- Dificuldade subiu ou algoritmo mudou: o comando falha com o motivo e alerta. Medir de novo; se não
  houver saída, pôr `trt23_pje_consulta_api_*` em `advocacia.fontes_em_manutencao`.
- Trocou de servidor/egresso: o cookie morre; a próxima consulta recebe o desafio e o ciclo renova.

## Por que não o DataJud

Comparado no mesmo processo (0000011-88.2026.5.23.0022) em 2026-10-16: o índice TRT23 do DataJud
(`api_publica_trt23`) estava parado em 05/10 (11 dias), sem partes, advogados, expedientes ou valor
da causa, e os movimentos vinham só por código/nome da TPU. O PJe é tempo real, com o texto do ato.
