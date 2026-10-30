---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, origem, jucer]
---

# JUCER — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [junta-comercial-ro](junta-comercial-ro.md): contrato/contexto técnico existente; observar sua data.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Vigilância das juntas — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

JUCEES, JUCESE e JUCEMG com sinal autenticado atual; JUCEMG reentrou por SSO. As outras 16 juntas do catálogo de encadeamento não estão inscritas no processo atual. Teto fixo/renovação além do SSO continuam datados nas provas anteriores. Nenhuma certidão ou custa nova.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: vigilância das juntas revisado com implementação e produção; evidências e limites no ledger do órgão.


## Infraestrutura central — 20/10/2026, retomada noturna

Vigilância compartilhada das juntas: JUCEES/JUCESE chegaram ao gov.br e JUCEMG ao broker do Portal de Serviços. Perfil legado recuperado em volume persistente/display90, original preservado. Login humano pendente; demais juntas não consultadas.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.


Log 21/10/2026 02:25 BRT — JUCESE: após consentimento humano durante a conexão ativa, núcleo comLease validou /certidao-online/ e /s/meus-dados em www.agiliza.se.gov.br como AUTENTICADO. Perfil novo preservado no piloto94; aba própria, sem emissão, pagamento ou modificação comercial. Prova de formulário/reutilização após CDP, não de emissão nem durabilidade. Tentativas anteriores expiraram aguardando consentimento.


Log 21/10/2026 — JUCESE: keep-alive existente implantado no piloto94 sob comLease e conexão consentida reutilizada. Rodadas05:27:56Z e05:30:14Z VIVO, duas páginas autenticadas por rodada, sem reentrada ou nova autorização entre elas; lease vazio. 34 testes aprovados. Sem emissão, custos ou publicação comercial. Duas rodadas não comprovam durabilidade longa nem recuperação pós-reboot.


Log 21/10/2026 — JUCEES preparada em container rpa-humano-jucees, perfil persistente separado, rede própria e limites1CPU/1GiB (não reserva exclusiva). Chrome sem CDP no Simplifica ES, VNC temporário restrito ao operador. Login humano pendente; sem consulta/emissão ou reativação comercial. JUCESE separada chegou a14 leituras positivas em~29min. Procedimento e limites em contrato-sessoes.md.


Log 21/10/2026 — JUCEES: login confirmado por inspeção visual X11 no container isolado, sem CDP. Página /s/meus-dados exibiu identificação autenticada e /certidao-online/ exibiu seleção de certidões. A página pública /page/servicos inicial não foi tomada como prova. Nenhum pedido, emissão, pagamento ou alteração de cadastro. Falta integrar conexão consentida e keep-alive; dados pessoais não transcritos no ledger.


Log 21/10/2026 03:13 BRT — JUCEES: corrigido host oficial alternativo simplifica.es.gov.br (sem www), observado no redirecionamento real. Detector antigo recusava host e recuperação de /home; lista explícita agora aceita somente os dois hosts oficiais. 34 testes passaram, incluindo domínio semelhante recusado e ausência de marcador não autenticada. Keep-alive corrigido implantado só no container JUCEES; consentimento humano confirmou rodada06:13:23Z VIVO nas duas páginas, lease vazio. Sem emissão, pagamento ou reativação comercial. Manutenção prolongada e pós-reboot pendentes.


Log 21/10/2026 — Limite da correção JUCEES: rodada06:16:42Z voltou a INDEFINIDO em /home após rodada positiva06:13:23Z. Aceitar host alternativo não resolveu integralmente o retorno404; não declarar estabilidade nem atribuir toda a causa ao www. JUCESE permanece positiva em22 leituras até06:15:06Z. Sessões preservadas; investigação do fluxo de manutenção pendente.


Log 21/10/2026 10:35BRT — Revalidação após horas: JUCEES Chrome vivo com modal de consentimento, conexão perdida; JUCESE Chrome ausente, oom_kill0, causa de encerramento não comprovada. JUCESE recuperado do mesmo perfil após backup privado do perfil fechado; tela indicou encerramento incorreto e redirecionou ao gov.br. Não comprova recuperação de autenticação. Ambas pausadas: AGUARDANDO_INTERVENCAO_HUMANA/PAUSA_OPERACIONAL. Núcleo agora pausa persistente após falha de conexão consentida para impedir novas modais por rodada. Proteção implantada nos keep-alives das juntas; nenhum restart de93.


## Vigilância compartilhada — revalidação de30/10/2026

- [x] Transporte de JUCESE/JUCEES continua vindo dos respectivos isolados; patches carregados nos mantenedores pausados, preservando Chrome/perfis.
- [ ] JUCESE/JUCEES sem autenticação atual comprovada; JUCEMG CAIU com leitura atual no90.

Log30/10 — Pausa não é sessão expirada comprovada. Horários originais recuperados pelo histórico; [ledger](smokes.md). Nenhuma certidão ou mudança comercial.
