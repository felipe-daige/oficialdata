---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedor, origem, mte]
---

# MTE — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [mte-certidao](mte-certidao.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `mte_sit`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Sessão e atendente separados — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

Visita real ao formulário inicialmente retornou `/Entrar`, embora o status antigo do atendente ainda dissesse VIVA. Entrada reconhecida como LOGIN; reentrada pelo SSO chegou ao formulário com `Consulta.NrInscricao` e `inscricaoEmpregadorDropdownList`. Sessão VIVO e processo com batimento atual; nenhuma emissão realizada.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: sessão e atendente separados revisado com implementação e produção; evidências e limites no ledger do órgão.
