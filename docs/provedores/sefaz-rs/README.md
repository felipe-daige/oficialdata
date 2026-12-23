---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, origem, sefaz-rs]
---

# SEFAZ-RS / SVRS — fontes e integrações

## CSF pela API em manutenção — 02/11,20h

- [x] Própria e Brasil Salomão autorizados atravessaramHTTPS→fila`api`→worker comercial→CSF
  original→arquivo→download;1070/1072,controles42671374/42671382,4,215/3,287s,R$0 externo.
- [x] CNPJ base,escopo/ressalvas,validade explícita31/12/2026 e hashes/texto/visual conferidos;
  replay202/protocolo preservado,conflito422 sem novo ato. Uma unidade da cota por pedido,
  saldo preservado. NaAPI uma tentativa/reserva persistente e sem pendência emissora;
  comportamento web existente preservado. Fonte ativa na web,ofertaAPI nova permanece fechada.
- [ ] Capacidade/disponibilidade sustentadas e liberação conjunta/CADDI. Duas operações
  não sãoSLA. Sem sessão humanaCSF/solver pago; não confundir com a sessãoCCC abaixo.

Contrato e hashes:[CSF](certidao-situacao-fiscal.md)/[ledger](smokes.md), canalAPI em
[contrato próprio](../../plataforma/api/cnd-estadual.md). Log02/11 — Dois alvos pelaAPI real,
sem mudança de preço/gate/cota ou fallback;supervisão de fila não substitui disponibilidadeCSF.

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [sintegra](sintegra.md): contrato/contexto técnico existente; observar sua data.
- [CND estadual (CSF)](certidao-situacao-fiscal.md): portal público com ALTCHA medido em 19/10/2026, base para caminho próprio no lugar da InfoSimples.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `ccc`; caminho direto deCND estadual: `sefaz_rs_csf`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [x] Leitura da CSF com observações antes ou depois da situação e validade com ou sem zeros à esquerda.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- 21/12/2026 · [CSF](certidao-situacao-fiscal.md) conferida nos dois layouts com testes locais, sem emissão. [Registro](smokes.md).
- 2026-11-19 — **CCC de volta (parado desde 10/11).** O par `rpa-humano-ccc` + `rpa-ccc-atendente-central` (modo porta CDP) segue parado; o atendente passou ao `rpa-1` em modo central (`CCC_SESSAO_CENTRAL=1`, lease na instância `govbr-recuperacao`, Chrome `:90`), lançador `docker/rpa/ferramentas/ccc-atendente.sh`, linha `ccc` do religador apontada para ele. A sessão gov.br do `:90` tinha caído; login pelo certificado só com captcha (Felipe, VNC). Consulta real no CNPJ da casa: SP e MS `nao_encontrado` em 12–20 s, R$ 0; a primeira chamada pegou `CAPACIDADE_ESGOTADA` (lease da partida), transitório.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## CCC: acesso recusado — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

Consulta da página de entrada, sem submeter documento: origem devolveu `/Erro/NivelGovBrInsuficiente`. Detector agora relata `ACESSO_RECUSADO`, separado de sessão ausente e de lista vazia. Atendente tem batimento, mas isso não corrige o nível de autorização. Operador precisa conferir nível/acesso na origem.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: ccc: acesso recusado revisado com implementação e produção; evidências e limites no ledger do órgão.

## CCC: recuperação após login humano — 15/10/2026 23:10 BRT

- [x] Formulário reutilizado em aba nova após login humano; monitor `VIVO`, atendente `VIVA` e `pronta()` verdadeiro, sem consulta por documento.
- [x] Corrigida retenção de `EXPIRADA` no atendente: reconcilia a cada 30s com o sinal recente e específico `ccc` do keep-alive existente, posterior à última consulta. Sinais antigos, futuros, técnicos ou de outra fonte não liberam a sessão.

A página de recusa informa exigência de conta prata ou superior. Operador declarou conta ouro; após novo login, `/NFE/CCC` apresentou `CodUf`, `CodInscrMf` e `BtnPesquisarCodInscrMf`. Isto comprova abertura/reutilização do formulário, não consulta integral nem renovação ilimitada. Somente o processo ocioso do atendente foi atualizado; navegador, perfis, abas e containers preservados. Contrato e prova no ledger deste diretório.

Log 15/10/2026 23:10 BRT: CCC recuperado após login humano; corrigido bloqueio residual no atendente, com 41 testes Node aprovados e sem consulta/solver/emissão/envio externo de teste.

## CCC: consulta real após recuperação — 16/10/2026

- [x] Consulta gratuita SP/CNPJ executada pelo serviço Laravel, fila e atendente existentes: IE `105506330112`, Normal, Habilitado, NFe, um registro em 3,52s.
- [x] Corrigida leitura de tabelas aninhadas: detalhes/histórico não entram como contribuintes; cabeçalho desconhecido e linha inválida retornam erro.

Log 16/10/2026 00:16 BRT: smoke real autorizado confirmou consulta CCC após login humano; parser corrigido e validado com 11 testes Node e 11 PHP (49 asserções). Custo R$ 0, sem emissão ou mudanças comerciais. Expiração real/renovação automática continuam sem nova prova.

## Sessões e processos bloqueiam a venda — 19/10/2026

- [x] `ccc_ie` bloqueia por sessão CCC/atendente parado ou expirado; recuperação exige ambas as dependências positivas e preserva decisão manual/outra causa.

Log: 19/10/2026 — TDD reproduziu duas falhas antes da correção; 90 testes/205 asserções aprovados (vigia+breaker), Pint aprovado. Sem consulta externa, solver, cobrança ou estorno.

## Retomada da supervisão CCC — 20/10/2026

Keep-alive retomado sob supervisor comum, sem solver/login: relato SEM_CHROME, perfil govbr fechado. Atendente CCC continua parado e fonte fora. Recuperação comercial pendente; ledger em smokes.md.


## Infraestrutura central — 20/10/2026, retomada noturna

Atendente CCC recuperado no perfil persistente do display90; heartbeat atual EXPIRADA. Página de entrada chegou ao gov.br, portanto autenticação humana continua necessária. Porta CDP relida do perfil após desconexão; religador supervisiona processo sem fechar Chrome.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.


Log 21/10/2026 — CCC: reserva central de processo/aba ativada no atendente ocioso, fila vazia, Chrome preservado. 34 testes aprovados (11 CCC); heartbeat novo DESCONHECIDA, sem consulta externa e sem declaração de recuperação comercial. Backup e rollback em docs/plataforma/rpa/contrato-sessoes.md, seção Adoção consentida e reserva legada.


Log 21/10/2026 — CCC preparado para login humano em rpa-humano-ccc, volume rpa-perfil-ccc, rede própria172.17.0.3 e limites1CPU/1GiB. Chrome sem CDP, entrada oficial /NFE/CCC, VNC5905 temporário restrito ao IP autorizado com expiração15min. Atendente produtivo preservado EXPIRADA, fila vazia. Login, integração e consulta real ainda pendentes; sem reativação comercial.


Log 21/10/2026 — CCC isolado: login confirmado visualmente em /NFE/CCC com identificação autenticada e formulário de consulta. Usuário habilitou depuração; núcleo compartilhado instalado no rpa-humano-ccc com catálogo ccc-humano externo/consentido, sem reinício automático. Keep-alive existente, intervalo2min, primeira rodada VIVO conferida06:21:25Z e leases{}. RPA_TOKEN/TWOCAPTCHA_KEY vazios, sinais apenas locais. Nenhuma consulta por documento, emissão ou reativação comercial. Atendente produtivo ainda no perfil antigo; migração e smoke real pendentes.


Log 21/10/2026 — Consulta CCC pelo comLease executada no piloto: SP/CNPJ empresarial61301776000136 retornou sucesso,1registro,IE105506330112. CustoR$0, sem emissão ou alteração comercial. Implementado adaptador central com parser existente, cliqueCDP, rejeição de resultado antigo e validação de formulário. Atendente aceita CCC_SESSAO_CENTRAL=1 (opt-in), valida sessão antes da fila, sem Puppeteer nesse modo. Ainda NÃO ativado na fila produtiva. Em13:31:41Z, removida pausa humana aplicada durante diagnóstico de teclado; keep-alive voltou VIVO sem novo login, preservando sessão durante~7h.55 testes aprovados no conjunto CCC/núcleo/keep-alive.


Log 21/10/2026 14:47 BRT — CCC central ativado na fila produtiva em rpa-ccc-atendente-central, compartilhando namespaces PID/rede e volume de perfil com rpa-humano-ccc; somente a fila CCC montada do storage da aplicação. Consulta gratuita pelo CccConsultaService::consultar (SP, CNPJ empresarial já homologado): sucesso, 1 registro, IE105506330112, 3,03s. Heartbeat17:47:34Z VIVA/atendidos1, keep-alive VIVO17:46:45Z e leases{}; legado ausente e launcher confirmou preservação do central.55 testes Node aprovados, sintaxe Bash válida. CustoR$0, sem emissão, alteração comercial ou reinício do Chrome. Retomada após reinício ainda depende de consentimento; sem restart automático.


Log 21/10/2026 18:22 BRT — Auditoria longitudinal: CCC perdeu conexão técnica às18:01 após cerca de3h de leituras positivas desde a retomada14:44. Consulta pela fila às18:13 retornou erro apesar de heartbeat VIVA; tela mantinha portal autenticado e modal de consentimento. Não atribuir a expiração de cookies: causa inicial da desconexão não comprovada. Corrigidos falso VIVA após falha técnica, gate local para exigir VIVA explícito e pausa do núcleo após invalidar CDP consentido. Testes:57 Node e16 PHP/63 asserções, Pint aprovado. Consumidores atualizados com Chrome preservado; retomada funcional ainda aguardando consentimento do keep-alive. Sem cobrança, emissão ou alteração comercial.


## CCC após reboot — 27/10/2026

- [x] Operador consentiu atendente e mantenedor; formulário autenticado e três ciclos VIVO confirmados até11:25 BRT.
- [x] Recuperação funcional SP/CNPJ confirmada às11:49:16: um registro em2,53s, inclusive com aba inicialmente em segundo plano. Corrigido foco da aba exclusiva antes do clique; diagnóstico fechado identificou CCC_RESULTADO_NAO_CONFIRMADO.17 testes CCC passaram após regressão falhar antes do ajuste.
- [ ] Reconciliação comercial pendente: ccc_ie continua fora; sinal antigo do govbr90 ainda precisa ser substituído pelo produtor isolado correto, em coordenação com monitor.

Log27/10 11:30 — Sessão preservada, consulta ainda não validada; evidência no ledger e continuidade no handoff compartilhado.

Atualização noturna27/10 — Mantenedor isolado ficou VIVO até19:59:08; timeout de navegação20:01:31 acionou pausa. Produtor antigoCCC removido do mantenedor90 e do espelho; isolado passou a relatar pelo endpoint existente. Estado local de pausa traduzido para INDEFINIDO no contratoHTTP. Sem alterar código do monitor; consentimento e recuperação atual pendentes.

Validação21:04 — Consentimento/login humano concluído, mantenedor VIVO com `relato ok`,
atendente VIVA. Consulta gratuita SP/CNPJ homologado: sucesso1registro/3,03s. Catálogo
ccc_ie operacional/auto desde21:03:35, sem forçar gate. VNC encerrado; duas abas necessárias.

- [x] Container humano e volume original recuperados sem recreate, após backup do perfil fechado e `PRAGMA quick_check=ok`. Captura X11 atual confirma usuário autenticado, Sair e formulárioCCC.
- [x] Atendente central reconectado com consentimento humano; VIVA/atendidos1 e mantenedor VIVO às11:51, leases vazios. Marcador anti-legado mantido. VNC e regras temporárias encerrados; pausa de trabalho solicitada antes da próxima fonte.

Log27/10 — Perfil e autenticação visual preservados; infraestrutura recuperada, integração funcional aguardando humano. [Handoff](../../plataforma/rpa/handoff-pos-reboot.md).


## CCC — revalidação de30/10/2026

- [ ] Autenticação atual pendente de revalidação: último VIVO28/10 20:00:17BRT, timeout de navegação20:02:40 e pausa persistente.
- [x] Chrome/perfil e atendente1684 preservados; mantenedor59686 recebeu patches mantendo pausa; sinal central INDEFINIDO e fonte fora/auto.

Log30/10 — Corrigida reconstrução do horário da falha, sem pedido de consulta nem alteração comercial. [Ledger](smokes.md).

## CSF — CADDI em conta comum isolada,02/11,21h

Um ato para63112970000107 em conta semadmin/banco/Kernel/fila privados entregou original
42671374,92564bytes,SHA256
`c58c789f4547bedc8a7610125791ee8fe61f9c693cc634882d806fd113237374`. Orçamento/débito
fictícioR$0,30; R$0 externo; worker real, download200 e identidadeCNPJ base/ressalvas
conferidos.1,836s nesta amostra. Outro dono404, replay202/mesmo protocolo e conflito422
sem ato adicional. Controle igual ao visto1070, bytes/hash diferentes: não exigir controle
novo para provar isolamento. Tokens revogados, produção financeira e ofertaweb preservadas.

API segue somenteadmin: contaCADDI pela entrada pública, abertura conjunta e política de
restrição semPDF pendentes. Em teste de conta comum, restrita ao contribuinte conclui cobrada
semPDF;503 estorna e não repete. MonitorCCC não provaCSF; sem volume/ disponibilidade
sustentada medidos. Log02/11,21h: prova privada comum e ledger atualizados, sem gates novos,
preçoR$0,22 apenas simulado no [contratoCADDI](../../plataforma/api/cnd-estadual.md).
