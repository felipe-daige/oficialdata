---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedor, evidencias, jucer]
---

# JUCER — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-15 — Auditoria de sessão e intervenção

JUCEES, JUCESE e JUCEMG com sinal autenticado atual; JUCEMG reentrou por SSO. As outras 16 juntas do catálogo de encadeamento não estão inscritas no processo atual. Teto fixo/renovação além do SSO continuam datados nas provas anteriores. Nenhuma certidão ou custa nova.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.


## Infraestrutura central — 20/10/2026, retomada noturna

Em23:56–23:57UTC, entradas JUCEES e JUCESE classificadas GOVBR e JUCEMG BROKER; nenhum pedido de certidão ou custo. Keep-alive retomado apontando ao perfil persistente, sem solver ou relogin automatizado.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.


Log 21/10/2026 02:25 BRT — JUCESE: após consentimento humano durante a conexão ativa, núcleo comLease validou /certidao-online/ e /s/meus-dados em www.agiliza.se.gov.br como AUTENTICADO. Perfil novo preservado no piloto94; aba própria, sem emissão, pagamento ou modificação comercial. Prova de formulário/reutilização após CDP, não de emissão nem durabilidade. Tentativas anteriores expiraram aguardando consentimento.


Log 21/10/2026 — JUCESE: keep-alive existente implantado no piloto94 sob comLease e conexão consentida reutilizada. Rodadas05:27:56Z e05:30:14Z VIVO, duas páginas autenticadas por rodada, sem reentrada ou nova autorização entre elas; lease vazio. 34 testes aprovados. Sem emissão, custos ou publicação comercial. Duas rodadas não comprovam durabilidade longa nem recuperação pós-reboot.


Log 21/10/2026 — JUCEES preparada em container rpa-humano-jucees, perfil persistente separado, rede própria e limites1CPU/1GiB (não reserva exclusiva). Chrome sem CDP no Simplifica ES, VNC temporário restrito ao operador. Login humano pendente; sem consulta/emissão ou reativação comercial. JUCESE separada chegou a14 leituras positivas em~29min. Procedimento e limites em contrato-sessoes.md.


Log 21/10/2026 — JUCEES: login confirmado por inspeção visual X11 no container isolado, sem CDP. Página /s/meus-dados exibiu identificação autenticada e /certidao-online/ exibiu seleção de certidões. A página pública /page/servicos inicial não foi tomada como prova. Nenhum pedido, emissão, pagamento ou alteração de cadastro. Falta integrar conexão consentida e keep-alive; dados pessoais não transcritos no ledger.


Log 21/10/2026 03:13 BRT — JUCEES: corrigido host oficial alternativo simplifica.es.gov.br (sem www), observado no redirecionamento real. Detector antigo recusava host e recuperação de /home; lista explícita agora aceita somente os dois hosts oficiais. 34 testes passaram, incluindo domínio semelhante recusado e ausência de marcador não autenticada. Keep-alive corrigido implantado só no container JUCEES; consentimento humano confirmou rodada06:13:23Z VIVO nas duas páginas, lease vazio. Sem emissão, pagamento ou reativação comercial. Manutenção prolongada e pós-reboot pendentes.


Log 21/10/2026 — Limite da correção JUCEES: rodada06:16:42Z voltou a INDEFINIDO em /home após rodada positiva06:13:23Z. Aceitar host alternativo não resolveu integralmente o retorno404; não declarar estabilidade nem atribuir toda a causa ao www. JUCESE permanece positiva em22 leituras até06:15:06Z. Sessões preservadas; investigação do fluxo de manutenção pendente.


Log 21/10/2026 10:35BRT — Revalidação após horas: JUCEES Chrome vivo com modal de consentimento, conexão perdida; JUCESE Chrome ausente, oom_kill0, causa de encerramento não comprovada. JUCESE recuperado do mesmo perfil após backup privado do perfil fechado; tela indicou encerramento incorreto e redirecionou ao gov.br. Não comprova recuperação de autenticação. Ambas pausadas: AGUARDANDO_INTERVENCAO_HUMANA/PAUSA_OPERACIONAL. Núcleo agora pausa persistente após falha de conexão consentida para impedir novas modais por rodada. Proteção implantada nos keep-alives das juntas; nenhum restart de93.


## 2026-10-30 — sinais das juntas, sem certidão

JUCESE último VIVO28/10 03:19:27BRT; falha desde03:22:49. JUCEES sem novo VIVO no
histórico desde21/10; login informado em27/10 permanece sem confirmação automatizada.
Às02:05BRT de30/10, ambas pausadas, transportadas como INDEFINIDO ao vigia; leitura
recente é da pausa. JUCEMG CAIU com sondas atuais no90. Chrome e perfis preservados;
mantenedores JUCESE51654/JUCEES40431 únicos, patches carregados sem remover pausa.
Histórico de falha JUCEES restaurado para21/10 09:36:10BRT. Nenhum pedido/custa/emissão.
Consentimento e depois validação de login permanecem pendentes.
