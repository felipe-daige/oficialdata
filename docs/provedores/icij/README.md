---
status: em-andamento
atualizado: 2026-12-07
owner: OficialData
tags: [provedor, origem, icij]
---

# ICIJ — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`.

**Base própria (`listas_publicas`, 07/12/2026):** `icij_offshore_leaks` também roda sobre o arquivo aberto da
origem carregado no banco `rfb` por `listas:sync`, R$ 0, com o envelope da revenda. Troca por
`.env` (`CONSULTAS_ICIJ_OFFSHORE_LEAKS_PROVIDER=listas_publicas`), reversível; padrão segue `infosimples`. Estado: pronta para ligar (decisão do Felipe sobre a licença em 08/12/2026; atribuição em `origem`).
Contrato, carga e busca: [listas públicas](../../plataforma/camada-consultas/listas-publicas.md).

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-12-07: Caminho próprio `listas_publicas` para `icij_offshore_leaks` (código, carga real em schema descartável, testes); padrão segue `infosimples`.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
