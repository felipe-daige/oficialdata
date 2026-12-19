---
status: em-andamento
atualizado: 2026-12-19
owner: OficialData
tags: [provedor, evidencias, receita-federal]
---

# Receita Federal — provas e smokes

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

## 18/12/2026 | Empresas em que é sócio

Somente fixtures locais de CPF e CNPJ na API e na Ficha. Conferidos preço, retorno vazio, devolução por indisponibilidade e ausência dos demais sócios no JSON e no texto extraído do PDF. Sem chamada real ou paga e sem validação da carga em produção.

## 2026-12-19 — Preço de assinante da Ficha

A consulta de participação societária usa a tabela de assinantes da Ficha. Catálogo consultado em leitura. Cotação simulada em teste de aplicação, sem emissão nem chamada paga.
