---
status: em-andamento
atualizado: 2026-12-21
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

A consulta nacional `protestos` usa [Sollos](../sollos/README.md) #217 por CPF ou CNPJ (`cpfCnpj`), sem UF. A UF do cartório aparece na resposta.

- [x] A consulta de pessoa da Ficha e os relatórios R1 e R4 usam exclusivamente a nacional com datas. Quando ela está indisponível, os relatórios registram a lacuna e a consulta avulsa fica indisponível.

Log 21/12/2026 — [Retirada da consulta paulista](smokes.md). A pergunta não seleciona a nacional automaticamente e o kit Complemento São Paulo mantém as outras cinco fontes. A oferta, a API e os ciclos de monitoramento excluem as chaves retiradas. O histórico preserva resultados, comprovantes e estornos.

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
