---
status: em-andamento
atualizado: 2026-10-20
owner: Felipe
tags: [rpa, sessoes, eproc, tjsp, keep-alive]
---

# Sessão eproc TJSP (Jus Postulandi) — Chrome próprio e keep-alive humano

> Desenho de 20/10/2026, aprovado pelo Felipe no mesmo dia. Frente-mãe:
> [sessões logadas](sessoes-logadas.md). Tribunal: [ficha TJSP](../../provedores/tjsp/README.md).
>
> Histórico substituído pela retomada abaixo: **Em espera (20/10/2026):** não implementar o Chrome dedicado antes da
> definição de arquitetura de sessões que o Codex está fazendo. Ao retomar, conferir se este desenho
> encaixa nela (ex.: keep-alive como cliente do "porteiro por Chrome" de
> [sessões logadas](sessoes-logadas.md)) e ajustar antes do plano de implementação, que já está
> escrito em 7 etapas (local, fora do git).

## Por que

A conta Jus Postulandi do eproc TJSP é a única via medida de **busca por CPF/CNPJ de terceiros**
no eproc (base SP: 1º grau Cível e Colégio Recursal Cível). Hoje a sessão vive num Chrome
compartilhado com o MTE (`:93`), sem porta de automação, e:

- caiu entre ~2h20 e ~11h parada (medido 19–20/10);
- **não religa sozinha**: o login por certificado devolve `Unable to extract user identity from
  specified certificate`. Só o login humano (certificado + 2FA) entra.

Sem manter a sessão de pé, a busca logada nunca vira fonte automática.

## O que o Felipe decidiu

- **Chrome só do eproc**, separado do `:93` (MTE intocado). Recurso extra é aceitável; desperdício não.
- **Keep-alive com comportamento humano** no navegador, como já existe para outras fontes.
- **Medição só com o keep-alive ligado**: não derrubar a sessão de propósito para medir ociosidade.
  Uma queda real vira a medição do limite.
- **Quando cair:** aviso no WhatsApp administrativo e a fonte sai do ar (sem cobrar, sem "nada
  consta" falso), voltando sozinha quando o login for refeito.
- O mecanismo entra no **playbook** das fontes delicadas com sessão logada.

## Objetivos

1. Chrome dedicado (rótulo `eproc-tjsp-jus`): display próprio, CDP só em `127.0.0.1`, perfil num
   volume persistente (`/estado/…`), para a confiança do 2FA sobreviver a restart do `rpa-1`.
2. Login humano uma vez pelo VNC, acessado por **túnel SSH** (sem porta aberta para a internet).
3. Processo de keep-alive no `rpa-1`, em aba própria, que alterna intervalos e ações humanas e
   detecta: logada, encerrada, reentrou sozinha, Chrome sumiu.
4. Batimento em arquivo no storage compartilhado (`rpa/eproc-tjsp-jus/status.json`, formato do
   atendente do MTE) e alvo novo no `JuntasSessaoVigia` com sinal de sessão.
5. Medição: um registro por visita (hora, estado, login em, viva há X min, ação, reentrou) e um
   resumo legível; "logada há X h" visível no painel de sessões do admin.
6. Ganchos de venda: o `mapaVenda()` aceita a futura fonte da busca logada dependendo desse alvo,
   para ela cair junto com a sessão.
7. Seção no `playbook-rpa-novo.md`: "fonte delicada com sessão logada — Chrome próprio, keep-alive
   humano, vigia".

## Fora do escopo

- Plugar a busca logada como fonte vendável (próximo projeto; nasce presa a este alvo).
- Medir ociosidade derrubando a sessão; relogin automático por certificado em loop.
- Mexer no Chrome `:93`, no MTE ou nas abas antigas do eproc nele.

## O que seria fracasso mesmo funcionando

- Padrão de robô: intervalo fixo, sempre a mesma sequência de cliques, pedido a cada minuto.
- Busca de parte, envio de formulário ou qualquer ação que gere registro no processo.
- Tentar o certificado repetidas vezes depois de cair (risco de bloqueio da conta).
- Gravar cookie, token ou query string em log, doc ou commit.
- Consumir CPU à toa no VPS (teto ~40% e Chrome sem GPU): nada de loop apertado ou várias abas.

## Restrições conhecidas

- Restart do `rpa-1` mata o Chrome e a sessão (cookie de sessão). O vigia detecta pelo silêncio do
  batimento e avisa; a confiança do 2FA no perfil persistente reduz o relogin a certificado + 2FA.
- Base SP e base EF/2º grau são clientes diferentes no SSO; só a SP tem busca de terceiros, então
  é ela que o keep-alive mantém.
- Risco institucional: a Res. TJSP 963/2025 (art. 20, V) trata de robôs não autorizados. O
  keep-alive só navega como o titular navegaria, mas o risco existe e foi aceito pelo Felipe.

## Decisões do construtor (marcadas como minhas)

- Intervalo inicial aleatório entre 7 e 18 min, ações sorteadas (painel, "Consultar Processos",
  rolagem, pausa de leitura), movimento de mouse em curva por eventos de entrada do CDP.
- Ao detectar sessão encerrada: **uma** tentativa de reentrar pela entrada da aplicação (SSO
  silencioso). Sem sucesso, estado `EXPIRADA` e não tenta de novo até novo login humano.
- Reaproveitar `login-humano-vnc.sh` (`abrir` com perfil persistente) e o padrão de
  `govbr-manter.mjs`/`mte-atendente.mjs` em vez de mecanismo novo. Script novo
  `docker/rpa/ferramentas/eproc-jus-manter.mjs`, enviado ao container como os outros.
- Batimento do processo a cada 60 s, separado das visitas; o vigia considera parado após 3 min.
  "Logada desde" = primeira visita que viu a sessão viva depois do login humano.
- Túnel: `x11vnc` escuta só no IP interno do container; o Felipe conecta com
  `ssh -L 5901:<ip-do-container>:<porta> root@<vps>` e abre `localhost:5901` no cliente VNC.

## Log

- 2026-10-20 — Retomada autorizada: componentes desacoplados implementados e13 testes
  aprovados, sem implantação em produção nem alteração dos arquivos compartilhados.
  Plano local lido em `docs/superpowers/plans/2026-10-20-sessao-eproc-tjsp-jus.md`.

## Retomada — implementação e dependências verificadas

| Etapa original | Entrega desta retomada | Estado |
|---|---|---|
| 1 Lógica pura | Classificação por origem/painel/login/desafio, cadência7–18min, transições, batimento; expiração nunca conserva VIVA | IMPLEMENTADA_NAO_ATIVADA |
| 2 Mantenedor | Laço cancelável com heartbeat independente, visitas exclusivas, uma reentrada após queda, registros atômicos600 e resumo de episódios | IMPLEMENTADA_NAO_ATIVADA |
| 3 Chrome e launcher | Não alterados; adaptação por `porta-jus.mjs`, sem gerenciador paralelo | EM_EXECUCAO |
| 4 Vigia/venda | Contrato de arquivo preparado, nenhuma edição em JuntasSessaoVigia | EM_EXECUCAO |
| 5 Catálogo/painel | Reservado ao monitor; não alterado | EM_EXECUCAO |
| 6 Documentação | Este registro, ficha e ledger atualizados; playbook compartilhado e sessoes-logadas intocados | EM_EXECUCAO |
| 7 Implantação/medição | Não iniciada; Chrome93/MTE preservados | AGUARDANDO_INTERVENCAO_HUMANA |

Arquivos novos: `ferramentas/eproc-jus-manter.mjs`,
`src/tjsp-eproc/{porta-jus,consulta-jus,registros-jus}.mjs` e três testes `eproc-jus-*.test.js`.
Não há entrada CLI que abra navegador, tarefa agendada, alteração de gate ou fonte comercial nova.
Plano adaptado ao pedido atual: sem PID lock paralelo, sem movimentos simulados para
disfarçar automação, sem aprovação automática de diálogos. Lease e conexão pertencem ao núcleo.

### Contrato exato pendente com infraestrutura

- `infraestrutura.comLease('eproc-tjsp-jus', async page => ...)`: entregar aba própria
  consentida e liberar lease em finally; métodos `goto`, `content`, `lerUrl`, com teto por operação.
  O núcleo atual tem CLI adquirir/liberar e gestor de processos, mas não fornece essa função
  de conexão/aba. `porta-jus.mjs` é consumidor injetável, não implementação concorrente.
- Manifesto dedicado com perfil persistente no volume, display exclusivo e CDP loopback.
  Não copiar perfil vivo do93. Certificado/confiança precisam ser provisionados legitimamente.
- Host lança mantenedor sob supervisão da instância e injeta publicador de status:
  `/dados/app/private/rpa/eproc-tjsp-jus/status.json`, batimento60s, silêncio180s.
- Monitor integra alvo `eproc_tjsp_jus` e futura chave `tjsp_eproc_documento` somente
  após validação. Consumir sessão e prova recente, não apenas heartbeat.

### Consulta documental (ampliação pedida nesta retomada)

Orquestrador desativado por padrão: valida CPF/CNPJ numéricos com verificadores,
recusa base diferente deSP, limita páginas, deduplica CNJ, detecta total inconsistente
ou página repetida, distingue PARCIAL/INDETERMINADA/SEM_RESULTADOS_NO_ESCOPO.
SemResultado exige marcador vazio explícito e total0; ausência de linhas não prova negativa.
DTO inicial só contém números, total e escopo; não expõe links assinados/documentos.
Seletores reais e extração DOM aguardam sessão autenticada; interfaces
`formulario.pesquisar(page,pedido)` e `formulario.proximaPagina(page)` ainda sem adaptador
homologado. Não confundir os testes sintéticos com consulta real integrada à OficialData.

### Estado real e intervenção

Chrome93 PID79561 vivo; MTE VIVA. Inspeção VNC local, sem CDP novo: aba SP inicialmente
ERR_CONNECTION_RESET, depois carregou tela de login oficial, sem painel autenticado.
GET gratuito sem cookies à entradaSP e SSO retornou302. Sem prova de bloqueio externo.
AbaSP deixada selecionada para login humano (certificado/2FA ou credenciais oficiais).
Nenhum certificado clicado automaticamente, cookie exportado ou aba fechada.
Primeira captura falhou por arquivo temporário sem permissão; imagem histórica descartada
e captura repetida com arquivo exclusivo. Evidência válida: `/tmp/jus-sp-atual.png`.
Testes: `node docker/rpa/testes/eproc-jus-{manter,consulta,registros}.test.js`
(executar cada arquivo):13 aprovados no host e no Node22 do container, sem rede.
Nova implementação não implantada. Acesso ao login preparado por VNC privado por15min:
`ssh -N -L 5902:172.18.0.6:5902 usuario@179.199.144.223`, viewer127.0.0.1:5902,
senha existente; sem regra de firewall nova.

- 2026-10-20 — Desenho escrito e aprovado; plano de 7 etapas pronto. Implementação em espera pela
  arquitetura de sessões do Codex. Sessão Jus Postulandi do `:93` expirada desde antes de 11h33.
