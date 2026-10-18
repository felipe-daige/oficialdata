---
status: em-andamento
atualizado: 2026-10-18
owner: OficialData
tags: [provedor, origem, minhareceita]
---

# MinhaReceita — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Próximos passos e manutenção

- [x] Na ficha de CND, cadastro já entregue é reaproveitado localmente com data; atualização explícita roda uma vez por CNPJ, independente da quantidade de UFs. Sem mudança de contrato/conector. [Regra de apresentação](../../produtos/consulta-cnpj/README.md#cadastro-salvo-sem-repetir-a-receita--18102026).
- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-18 — Cadastro anterior reutilizado apenas como contexto da ficha CND, isolado por conta/documento/data; não há chamada automática nem comprovação de atualização nesta validação. Testes sintéticos no ledger.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
