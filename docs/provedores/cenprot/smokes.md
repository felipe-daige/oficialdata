---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, evidencias, cenprot]
---

# CENPROT — provas e smokes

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

- 17/12/2026 — Verificação de contrato sem chamada externa. `ProtestosFonte::params` envia somente `cpfCnpj` à Sollos #217. Orçamento e pedido sem UF testados com fila simulada em `DocumentosPessoaApiTest`. Sem nova homologação paga.

## 2026-12-20 — validação local da apresentação

Conferência de resultado nacional arquivado e testes automatizados da negativa com zero títulos, falha, resposta incompleta e contagem divergente. Nenhuma chamada externa ou cobrança.

## 20/12/2026 — Composição e histórico

Teste local com catálogo simulado. R1 escolheu a nacional com datas e, sem ela, a reserva
paulista. Sem as duas, registrou o tema como indisponível. Pedidos antigos continuaram legíveis,
sem nova consulta de protesto. Nenhuma emissão ou chamada externa. Custo R$ 0,00.
Ver [registro da Sollos](../sollos/smokes.md).

## 21/12/2026 — Retirada da consulta estadual

Validação local da remoção de `cenprot_sp_protestos` e dos aliases. O catálogo, a pergunta e o kit deixam de oferecer a fonte. Na indisponibilidade da nacional, os testes de composição registram a lacuna. Uma escolha antiga não gera compra da nacional. O histórico de uma conta de teste continua localizando o resultado pelo nome original, inclusive com a entrada direta do Estúdio. Conferência em desktop e celular, nos temas claro e escuro. Sem emissão ou consulta de origem. Custo R$ 0,00.
