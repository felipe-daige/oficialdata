---
status: em-andamento
atualizado: 2026-12-22
owner: OficialData
tags: [provedor, origem, receita-federal]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# Receita Federal — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [cadastro-pf](cadastro-pf.md): contrato/contexto técnico existente; observar sua data.
- [cnd-federal](cnd-federal.md): contrato/contexto técnico existente; observar sua data.
- A avulsa `empresas-socio` da Ficha usa `participacao_societaria` no provider próprio `rfb_dump`. [Contrato do parceiro](../../plataforma/api/relatorios.md).
- [dump-rfb](dump-rfb.md): contrato/contexto técnico existente; observar sua data.
- [cib](cib.md): CIB do imóvel pela tela da Receita, atendente no Chrome `:98` (22/12/2026).

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `minhareceita`, `rfb_certidoes`, `rfb_dump`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

- 19/12/2026 — A consulta de participação societária usa a tabela de assinantes da Ficha. [Regras comerciais](../../produtos/ficha-do-imovel.md). A integração e a cobrança da API permanecem iguais.

- 22/12/2026 — CIB do imóvel: atendente próprio no rpa-1 (Chrome `:98`, login com hCaptcha pelo 2Captcha). [Contrato](cib.md).
