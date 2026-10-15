---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedor, origem, semad-mg]
---

# SEMAD / órgãos ambientais de Minas Gerais — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [siam-mg](siam-mg.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `assistido`, `siam`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Falha parcial não comprova ausência no SIAM — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

SIAM mantém resultados positivos parciais com ressalva. Se um caminho reconhecido retorna zero e o outro falha/tem forma desconhecida, agora devolve retry; só zero reconhecido nos dois caminhos permite ausência. Testes simulados; HTTP público sem sessão, manutenção de login não se aplica.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: falha parcial não comprova ausência no siam revisado com implementação e produção; evidências e limites no ledger do órgão.
