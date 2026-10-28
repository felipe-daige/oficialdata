---
status: em-andamento
atualizado: 2026-10-27
owner: OficialData
tags: [provedor, evidencias, tjto]
---

# TJTO — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [eproc-smokes](eproc-smokes.md).
- [sproc-smokes](sproc-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.


## 27/10/2026 — DNS e TCP após reboot

Atualização noturna21:08 BRT: getent retorna177.0.107.47 paraeproc1 e177.0.107.48
paraeproc2. HEAD HTTPS sem cookies/autenticação excede6s nos dois graus, tanto no host
quanto no nóRPA. Teste com antigoIP177.0.107.33 também expirou. DNS melhorou desde a
manhã; conectividade HTTPS não foi recuperada. Sem consulta por documento, gasto ou gate.

Sem autenticação ou documento consultado. Host e Docker: EAI_AGAIN; systemd-resolved detalha SERVFAIL/No Reachable Authority na delegação tjto.jus.br. `dig @1.1.1.1 eproc1.tjto.jus.br A` respondeu177.0.107.33; `dig @8.8.4.4 www.tjto.jus.br A` devolveu SERVFAIL com a mesma indicação de autoridade. Dois GETs às raízes eproc1/eproc2 usando `curl --resolve` e timeout6s: HTTP000, time_connect0, timeoutTCP. Não houve mudança do resolvedor persistente ou do egresso. CustoR$0, nove certidões permanecem fora/manual. Falha DNS adicional ao timeout anterior, sem causa conclusiva.
