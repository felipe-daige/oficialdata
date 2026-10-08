---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, onr]
---

# ONR — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-07 — saldos das duas contas e abandono MG #15

A pedido do usuário, leitura de saldo apenas, sem pesquisa, matrícula, certidão ou emolumento. Conta pessoal (`principal`, RPA pesquisa prévia): R$ 20,46. Conta PJ OficialData (`registradores/info-conta`, matrícula/certidão): R$ 76,92, code 200. InfoSimples: duas chamadas billable de R$ 0,20 cada (R$ 0,40 total); primeira code 606 por omissão de `email` na seleção manual de parâmetros, corrigida usando o trait canônico `CredencialRegistradores`. Não representa homologação R3. Evidência sem segredo: `assets-privados/r3-homologacao/saldos-contas.json`.

Pedido local MG #15 estava `enfileirado` com erro `SEM_SALDO`, sem protocolo, slug, cobrança, pagamento ou queda de saldo; não havia job de pesquisa na fila. Usuário autorizou abandonar. Transição sob lock para `falha`, erro `ABANDONADO_USUARIO` com erro anterior preservado; linha mantida para auditoria. Reserva caiu de R$ 44,90 para R$ 0,00. Disponível pessoal R$ 20,46; `comporta(7.62)` = true para SP. Nenhuma credencial ou conta foi trocada.
