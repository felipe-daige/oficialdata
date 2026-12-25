---
status: em-andamento
atualizado: 2026-12-25
owner: OficialData
tags: [provedor, origem, incra]
---

# INCRA — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [ccir](ccir.md): CCIR por robô próprio na tela pública do SNCR (`sncr_ccir_direta`), contrato medido em 25/12/2026.
- [sigef-catalogo](sigef-catalogo.md): contrato/contexto técnico existente; observar sua data.
- [sigef-parcelas](sigef-parcelas.md): contrato/contexto técnico existente; observar sua data.
- [sigef-smokes](sigef-smokes.md): contrato/contexto técnico existente; observar sua data.
- [sigef](sigef.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `incra_ccir`, `rpa_sigef_detalhes`, `rpa_sigef_parcelas`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- [x] 25/12/2026 — CCIR por robô próprio ([ccir](ccir.md)): `sncr_ccir_direta` liberada, tela pública do SNCR, hCaptcha sem desafio, PDF oficial como comprovante. A revenda está desligada desde 19/12.
- [x] 25/12/2026 — Chrome do SIGEF (`:92`) sai pelo proxy ISP (`"proxy": "isp"` no `docker/rpa/chromes.json`, ponte `ferramentas/ponte-isp.sh`): some a recusa F5 do IP da VPS; o captcha intermitente segue ([smokes](smokes.md)).
- [x] 20/12/2026 — A [saúde da Ficha](../../plataforma/api/relatorios.md#saúde-das-fontes) omite o [aviso antigo de reinício do SIGEF](smokes.md) nas fontes que voltaram a operar sob controle automático.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Sinal do atendente SIGEF — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

O vigia compartilhado passou a ler o batimento existente (45s), sem executar consulta nem solver. Processo atual com batimento não comprova sessão ou entrega: falhas/último fatal do fluxo e revalidação continuam registrados no ledger específico SIGEF. Perfil/navegador/atendente de outra tarefa preservados.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: sinal do atendente sigef revisado com implementação e produção; evidências e limites no ledger do órgão.

## Sessões e processos bloqueiam a venda — 19/10/2026

- [x] Atendente bloqueia `sigef_parcelas`/`sigef_detalhes_parcela` somente com o respectivo provider próprio selecionado e habilitado. Revenda preservada. Recuperação só solta bloqueio do vigia.

Log: 19/10/2026 — TDD reproduziu duas falhas antes da correção; 90 testes/205 asserções aprovados (vigia+breaker), Pint aprovado. Sem consulta externa, solver, cobrança ou estorno.

## Recuperação após reboot — 27/10/2026

- [x] Chrome92 recuperado no perfil original após backup fechado; CDP e supervisor ativos.
- [x] Atendente SIGEF retomado, batimento reconhecido pelo vigia; nenhuma consulta executada.
- [ ] Login humano gov.br: entrada oficial voltou a `/login`, com campo de autenticação.
- [ ] Prova funcional de consulta ainda pendente. As duas fontes seguem fora/manual para
  impedir que o mero batimento do atendente as reabra. Preservar essa retenção até validação.

Log27/10 — Recuperados Chrome92/atendente, sem reiniciar host/container. Evidências no
[ledger SIGEF](sigef-smokes.md#2026-10-27--recuperação-de-infraestrutura-sem-consulta).


## Revalidação SIGEF — 30/10/2026

- [x] Chrome92 PID793455 e atendente793738 continuam vivos; batimento atual no central.
- [ ] Autenticação e consulta funcional continuam pendentes; duas fontes fora/manual.

Log30/10 — Nenhum restart nem consulta; `atendidos=0`. [Ledger](sigef-smokes.md).
