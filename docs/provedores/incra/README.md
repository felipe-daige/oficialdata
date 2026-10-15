---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedor, origem, incra]
---

# INCRA — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [sigef-catalogo](sigef-catalogo.md): contrato/contexto técnico existente; observar sua data.
- [sigef-parcelas](sigef-parcelas.md): contrato/contexto técnico existente; observar sua data.
- [sigef-smokes](sigef-smokes.md): contrato/contexto técnico existente; observar sua data.
- [sigef](sigef.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `rpa_sigef_detalhes`, `rpa_sigef_parcelas`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Sinal do atendente SIGEF — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

O vigia compartilhado passou a ler o batimento existente (45s), sem executar consulta nem solver. Processo atual com batimento não comprova sessão ou entrega: falhas/último fatal do fluxo e revalidação continuam registrados no ledger específico SIGEF. Perfil/navegador/atendente de outra tarefa preservados.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: sinal do atendente sigef revisado com implementação e produção; evidências e limites no ledger do órgão.
