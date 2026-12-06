---
status: em-andamento
atualizado: 2026-12-06
owner: OficialData
tags: [provedor, origem, pge-sp]
---

# PGE-SP — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [pge-sp-divida-ativa](pge-sp-divida-ativa.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `pge_sp`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

- [x] 06/12/2026 — Dívida Ativa própria passa a uma execução por ciclo, com diagnóstico HTTP na abertura do formulário.

- 2026-12-06 — Certidão Única SIDEB localizada no catálogo por PGE-SP na chave estadual existente. Piloto limitado aos dois CNPJs medidos. Suíte local com 10 testes aprovados, sem nova emissão externa.

- 06/12/2026 — Inclusão individual autorizada no piloto SIDEB para o alvo do lote 1268. Após preparar o navegador, o serviço informou AGUARDANDO_HUMANO. Nenhuma emissão iniciada.

- 06/12/2026 — Causa do "formato não reconhecido" da Dívida Ativa no lote 1268: a página renumerou os ids JSF do gatilho de tipo e do "Consultar". O provider passa a lê-los do formulário ([contrato](pge-sp-divida-ativa.md)).
