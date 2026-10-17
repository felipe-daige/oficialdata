---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, caixa]
---

# CAIXA — provas e smokes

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

## 2026-10-17 — correção de agenda, sem nova consulta

CRF regular passou a agendar renovação no primeiro dia útil após o vencimento, conforme a
observação já registrada em 16/10 (retorno da CRF vigente na tentativa antecipada). Testes locais
cobrem a agenda e feriado/fim de semana; **R$ 0**, nenhuma consulta, emissão ou solver nesta sessão.
Não é novo smoke nem comprovação de emissão após vencer. Detalhes e pendência de e2e em
[avisos da renovação](../../produtos/consulta-cnpj/monitoramento-continuo/renovacao-avisos.md).
