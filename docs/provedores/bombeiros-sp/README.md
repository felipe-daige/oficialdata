---
status: em-andamento
atualizado: 2026-12-07
owner: OficialData
tags: [provedor, origem, bombeiros-sp]
---

# Corpo de Bombeiros de São Paulo — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [bombeiros-sp](bombeiros-sp.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `bombeiros_sp`.

Chaves: `pm_sp_licenca_bombeiros` (endereço da sede pelo CNPJ) e `avcb_imovel` (endereço do
imóvel digitado, PF e PJ, API `avcb-imovel-sp`; aberta em 07/12/2026 depois da prova real, ver [smokes](smokes.md)).

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-12-07 — Nada consta diz "nenhuma licença vigente" (a consulta pública só lista vigentes); doc da API `avcb-imovel-sp` explica `NAO_ENCONTRADO` e a faixa.
- 2026-12-07 — AVCB por faixa: número sem registro próprio lê a lista da via (GET grátis) e aceita licença cujo complemento abrange o número; sem licença, cita até 3 vizinhas do mesmo lado. Caso real: AVCB 769422 em "1082, complemento 1090". [Regra](bombeiros-sp.md#regras).
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
