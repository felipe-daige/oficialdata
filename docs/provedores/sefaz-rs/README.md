---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedor, origem, sefaz-rs]
---

# SEFAZ-RS / SVRS — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [sintegra](sintegra.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `ccc`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## CCC: acesso recusado — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

Consulta da página de entrada, sem submeter documento: origem devolveu `/Erro/NivelGovBrInsuficiente`. Detector agora relata `ACESSO_RECUSADO`, separado de sessão ausente e de lista vazia. Atendente tem batimento, mas isso não corrige o nível de autorização. Operador precisa conferir nível/acesso na origem.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: ccc: acesso recusado revisado com implementação e produção; evidências e limites no ledger do órgão.
