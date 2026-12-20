---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [provedor, origem, cenprot]
---

# CENPROT — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

A consulta nacional `protestos` usa [Sollos](../sollos/README.md) #217 por CPF ou CNPJ (`cpfCnpj`), sem UF. A UF do cartório aparece na resposta. A consulta estadual `cenprot_sp_protestos` é distinta e usa InfoSimples.

- [x] A composição de R1 e R4 escolhe a nacional com datas e usa a paulista como reserva,
  limitada ao estado de São Paulo. A consulta avulsa da Ficha exige a nacional com datas.

Log 20/12/2026 — [Retirada do resumo nacional](smokes.md) do catálogo e da composição.
Os resultados já gravados mantêm o rótulo e o tratamento da negativa.

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Apresentação do resultado nacional

Em `protestos` e nos resultados históricos de `protestos_resumo`, uma negativa explícita com `nada_consta`, zero títulos e sem registros recebe o selo verde Sem protestos. O código técnico `NAO_ENCONTRADO` isolado não confirma a negativa. O estado visual não altera o retorno armazenado nem a cobrança.
