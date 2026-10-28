---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, justica-trabalho]
---

# Justiça do Trabalho — fontes compartilhadas — provas e smokes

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

## 2026-10-28 — mecanismo de vigilância CEAT, sem chamada externa

TDD local no app-test: contrato próprio, diff, positiva sem número, baixa, regional explícito,
recusa de SP sem município, erro/indeterminado, exclusão de homônimos e cota por destino.
Provider simulado, `Http::preventStrayRequests`, credenciais/guardas do container preservadas.
Custo desta validação: R$ 0. Não é smoke de emissão nem homologação de cobertura. Delta de
estado entregue na migration existente, instalação de produção pendente.
