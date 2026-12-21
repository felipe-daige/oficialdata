---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [provedor, evidencias, sefaz-pe]
---

# SEFAZ-PE — ledger append-only

[Contrato e estado](README.md)

## 31/10/2026 — descoberta, sem emissão

- Chrome153 no RPA CJF: GPF→SSO SEFAZ→broker gov.br→login200; página de login com
  hCaptcha invisível, sem interação. GET inicial, nenhuma operação de autenticação.
- Chrome90 gov.br existente: abas novas GPF e GCC chegaram ao login; encerradas após
  medição. Sem credencial/cookie exportado nem alteração nas abas dos outros serviços.
- Nenhum CPF/CNPJ enviado, solver, proxy tarifado, emissão ou chamada InfoSimples. CustoR$0.
- Capturas sanitizadas em `assets-privados/cnd-estadual-descoberta-20261031/`, manifesto SHA256.
- Formulário, autorização de terceiro, POST, documento, veredito, datas, dedup e janela
  operacional ainda desconhecidos. Dependência concreta: autenticação humana no perfil preservado.

## 31/10/2026 — acesso humano preparado

- VNC temporário solicitado pelo usuário, autenticado, prazo30min e somente rede Docker/túnel SSH.
  Nova aba GPF deixada no login gov.br e instruções entregues para login/2FA/consentimento humanos,
  parando antes de emissão. Demais abas e perfil preservados; nenhuma credencial exportada.
- Autenticação/formulário ainda não comprovados; aguardar operador. Não há emissão/custo.

## 01/11/2026 — VNC reaberto para o IP do operador

- Pedido expresso para acesso direto com a mesma credencial. Porta5906 restrita ao IP
  informado/32, sem liberação ampla; timer remove as duas regras e encerra somente o VNC
  às04:48:58BRT. Timeout do processo limita também sua duração. Chrome90/perfil preservados.
- Listener e regras conferidos; nenhuma interação em login/2FA/consentimento ou emissão,
  nenhum custo externo e nenhum gate alterado. Credencial e estado OIDC não registrados aqui.

## 01/11/2026 — ERL0000900 na aba atual, inspeção sem nova tentativa

- Pedido explícito: inspecionar domínio/mensagem/etapa sem expor tokens/cookies, preservar
  perfil/sessão e não reiniciar, limpar cookies ou repetir login em loop.
- Às04:31:56BRT, Chrome90/PID322/perfil`govbr-recuperacao`, aba visível e em foco:
  domínio`sso.acesso.gov.br`, caminho`/login`, título`gov.br - Acesse sua conta`.
  Mensagem literal: **“Captcha inválido. Tente novamente. (ERL0000900)”**.
  Navegação atual via PerformanceNavigationTiming: **HTTP400**. Não foi feita nova requisição.
- Usuário confirmou **CPF→Continuar** como ação que gerou o erro. Tela atual de identificação
  CPF, campo vazio; sem campo de senha/2FA visível. Não lemos valor de CPF, senha, captcha,
  cookie ou autenticação. Nenhuma querystring/referrer completo persistido.
- Às04:33:39, API hCaptcha/execute carregadas; `onSubmit` chama`hcaptcha.execute` e callback
  submete`loginData`. Dois frames hCaptcha presentes, não visíveis. Presença não prova desafio
  validado. Cookies habilitados, HTTPS seguro, pt-BR, Chrome153;`webdriver=true` observado e
  preservado. NTP sincronizado; relógio host/container coerente. Causa não determinada.
- Às04:34:09, leitura do handler oficial QR:`showQrCode`, distinto, com XHR/modal/polling e sem
  referência direta a`hcaptcha`/`onSubmit` em seu corpo. Não equivale a dispensa de verificações.
  Usuário se ofereceu para QR; orientado **um teste humano** e parar ao retornar/novo erro,
  sem repetir CPF. Resultado do QR ainda não observado.
- Evidências:`assets-privados/govbr-erl-20261101/`, três JSONs sanitizados e manifestoSHA256.
  Somente nomes/metadados dos campos, nunca valores de token/cookie/credencial. CustoR$0,
  sem emissão/login automatizado/alteração de gate. Demais abas/perfis preservados.

## 01/11/2026 — atualização autorizada e erro após confirmação QR humana

- Usuário pediu atualizar a página; relatou QR também falhando depois do ERL0000900.
- Às04:44:57–04:44:58BRT, **um GET** da entrada GPF oficial na mesma aba, preservando perfil:
  `/login` passou deHTTP400/ERL0000900 paraHTTP200 sem erro. Não foi recarregado/enviado POST
  de autenticação, CPF, senha ou resposta de captcha pelo agente.
- Às04:45:52, antes de qualquer clique QR do agente, o guard encontrou **ERL0039300** e parou.
  Às04:46:06, leitura confirmou **“Captcha inválido. Tente novamente. (ERL0039300)”**,
  domínio`sso.acesso.gov.br`, caminho`/login`, HTTP400. Nenhum QR/token/cookie lido ou salvo.
- Usuário confirmou: QR apareceu, foi escaneado e o acesso foi confirmado no aplicativo gov.br
  antes do erro. Falha após confirmação humana, antes de retornar ao PE; causa ainda indeterminada.
  Não repetir QR/CPF na mesma condição em loop. Atualizar a tela/trocar para QR não resolveu.

## 01/11/2026 — comparação humana isolada preparada, sem resultado de login

- Mesmo nó/binário/egresso, Chrome de uso humano sem CDP ou atendente conectado; perfil novo
  `/estado/chromes/sefaz-humano-20261101-2/perfil`, display95. Sem stealth, troca de UA/sinais,
  proxy ou solver; entrada oficial GPF. OriginalPID322/perfil/abas preservados, sem limpeza/cópia.
- Primeiro preparo do display94 falhou: socket abstrato ocupado por outro nó, embora sem arquivo
  no filesystem local. Log preservado no diretório de preparação; nenhum Chrome existente tocado.
  Seleção corrigida para considerar sockets abstratos; display95/Chrome1943430 vivos e sem
  `DevToolsActivePort`. Capacidade conferida antes de abrir; não foi alterado limite do container.
- VNC5907, mesma credencial, restrito ao IP autorizado/32, expira05:19:54BRT; timer remove
  regras e encerra somente VNC. Chrome/perfil novo persistem. Listener/protocoloRFB conferidos.
  Operador orientado a um teste humano QR e parar no retorno/erro. Resultado pendente.
- Evidências sanitizadas acrescentadas a`assets-privados/govbr-erl-20261101/`, manifesto atualizado;
  a leitura anterior não foi substituída. Sem emissão/custo externo/alteração de gate. Perfil e
  automação diferem juntos: eventual comparação não isola causalidade individual.

## 01/11/2026 — autorização informada, retorno com erro PE e depois403

- Operador informou “autorizei o e-Fisco”, mas depois esclareceu não saber se ficou logado.
  Chrome humano1943430/display95/perfil separado preservados; ainda sem CDP/atendente.
- Leitura visual X11, excluindo barra de URL: por volta04:59BRT, tela com marca e-Fisco,
  **“Desculpe! Não foi possível concluir a operação com sucesso.”** Complemento:
  **“Tente novamente. Persistindo o problema, contate o suporte.”** Código de ocorrência
  **2026110104584410761467452-Producao**. Botão visível: “Clique aqui para prosseguir (p)”.
- Antes de clicar em continuação, nova leitura às05:02:48 mostrou outra tela: marca gov.br e
  **“Erro: 403 Forbidden”**. O agente não clicou nem navegou entre essas leituras; ação/causa da
  transição não reconstruídas. Marca visual não prova domínio ou status HTTP medido da resposta;
  endereço atual requer inspeção consentida ou informação humana sanitizada.
- Isso **não confirma sessão autenticada** ou acesso ao formulário. Não atribuir causa a
  horário, IP, CDP, cadastro ou permissão sem medição. Não foi repetido login, captcha ou emissão.
- Solicitado ao operador abrir nova aba`chrome://inspect/#remote-debugging` e habilitar o
  recurso nativo para permitir conexão consentida **no mesmo Chrome**, sem reiniciar/fechar a
  tela de erro. O diálogo final “Permitir” é humano; nenhum consentimento automatizado.
- Evidências:`assets-privados/govbr-erl-20261101/`, captura403 sem barra de URL, metadados e
  manifestoSHA256. A primeira tela PE está registrada como **transcrição visual**; seu arquivo
  temporário foi atualizado na captura seguinte e não é apresentado como screenshot preservado.
- Sem cookies/tokens/credenciais extraídos ou expostos, sem custo/gate/emissão alterados.

## 01/11/2026 — reabertura somente do acesso VNC expirado

- Operador pediu reabrir a conexão. Conferido: timer anterior expirou, listener e regras5907
  ausentes, mas Chrome1943430/display95/perfil humano continuavam vivos e preservados.
- Às05:27BRT, VNC5907 reaberto com a credencial existente, somente IP autorizado/32,
  até05:57:27BRT; timer e timeout encerram somente o VNC e removem as duas regras específicas.
- Sem reiniciar Chrome/container, criar perfil, navegar ou repetir login. Gates/emissões intactos.

## 01/11/2026 — localização do403 conferida e configuração interna aberta

- A pedido do operador, tela inspecionada **antes de responder**: marca gov.br e “Erro: 403
  Forbidden”. Às05:31:43BRT, OCR da barra de endereço identificou **`sso.acesso.gov.br/login`**.
  Pixels/texto integrais da barra ficaram apenas em memória; query/fragmento descartados antes
  de saída/registro. Não é leitura de cabeçalho HTTP nem confirma autenticação no PE.
- Tentativa anterior de ler somente URLs sem query do History em modoRO falhou ao abrir o
  arquivo; nenhum histórico foi obtido ou copiado. Localização acima vem da barra atual, não
  de inferência por marca visual ou navegação passada.
- Nova aba`chrome://inspect/#remote-debugging` aberta por teclado X11 no mesmo Chrome95,
  preservando aba403/perfil. Leitura visual confirmou **“Allow remote debugging for this browser
  instance” desmarcada**. O agente não clicou na caixa nem aprovou qualquer diálogo.
- A primeira leitura local do mapa de teclado falhou antes de enviar teclas; layout da requisição
  corrigido e validado antes do único atalho de nova aba. Sem ação em login/QR/formulário de emissão.
- Evidências sanitizadas/manifesto no diretório privado existente: endereço por OCR, captura
  da página interna sem barra de URL e metadata. Sem novo login, cookies/tokens exportados,
  restart, emissão, gasto ou mudança de gate. Aguarda habilitação e “Permitir” humanos.

## 01/11/2026 — recurso habilitado, consentimento da conexão ainda pendente

- Operador informou “permiti”; existência do endpoint local confirmou habilitação do recurso,
  sem registrar porta/caminho do endpoint. Isso não equivale ao consentimento de cada conexão.
- Às05:40BRT, captura X11 do conteúdo mostrou diálogo nativo **“Permitir a depuração remota?”**,
  botão **“Permitir”**, sobre a mesma tela gov.br **“Erro: 403 Forbidden”**. Perfil e abas
  preservados. Nenhum clique de consentimento realizado pelo agente.
- Duas solicitações de inspeção expiraram por timeout sem estabelecer conexão. Não houve
  leitura CDP, novo login, reload, limpeza de cookies ou emissão. Prazo da solicitação seguinte
  ampliado de60s para10min para permitir a interação humana, sem loop de reconexão automática.
- Prova privada:`assets-privados/govbr-erl-20261101/dialogo-consentimento-pendente-0540.png`,
  metadata sanitizada e manifestoSHA256 atualizado. Sem tokens/cookies/credenciais exportados,
  custo externo ou mudança de gate. Sessão funcional PE e status HTTP atual seguem não confirmados.

## 01/11/2026 — inspeção consentida e percurso alternativo, sem emissão

- Às05:43:08–05:43:37BRT, conexão consentida no mesmo Chrome1943430/perfil humano existente:
  `sso.acesso.gov.br/login`, texto **“Erro: 403 Forbidden”**, HTTP403 medido por
  PerformanceNavigationTiming, sem formulário/ERL. Leitura sem navegação nessa aba.
- Às05:43:47, um GET da entrada GPF em aba própria: HTTP200, título “Mensagem ao Usuário”,
  texto **“Desculpe! Não foi possível concluir a operação com sucesso.”**, complemento
  **“Tente novamente. Persistindo o problema, contate o suporte.”**, ocorrência
  **20261101054346332756471-Producao**. Campos ocultos tiveram somente nomes/tipos registrados,
  nunca valores. Não é formulário de emissão nem sucesso porHTTP200.
- Conferida [orientação oficial](https://www.sefaz.pe.gov.br/Servicos/ICMS/Paginas/Forms/DispForm.aspx?ID=9)
  que publica GPF sem conta gov.br, IE/CNPJ/CPF e CAPTCHA. Divergência entre publicação e
  comportamento observável registrada, sem inventar parâmetro ou caminho de contorno.
- Às05:44–05:46, Portal de Atendimento em nova aba: home públicaHTTP200; card Certidões
  abriu **“Necessário estar logado / Para consumir este serviço é necessário estar logado
  no GovBr”**. Link Login usa `sso.transdigital.ati.pe.gov.br/auth/realms/sefaz-prd/`, diferente
  do e-Fisco. Uma entrada pelo botão oficial abriuHTTP200 a estrutura Portal SEFAZ-PE com
  iframe da home, sem formulário. URL do iframe aberta em aba própria e menu “Portal de
  serviços” selecionado uma vez: estrutura/iframe, ainda sem formulário. Não houve QR,
  credenciais, 2FA, consentimento adicional ou logout acionados pelo agente.
- GETs separados de recursos estáticos via cliente HTTP anônimo devolveram401; não foi
  copiado estado do Chrome para esse cliente. Isso não mede status dos recursos no navegador
  autenticado e não determina a causa do conteúdo ausente. Nenhuma repetição desses GETs.
- Dependência específica registrada no contrato: suporte TELESEFAZ identificar a ocorrência e
  orientar acesso atual ao GPF/retorno funcional, inclusive divergência sobre login. Nenhum
  chamado enviado. Não inferir causa por IP/CDP, janela ou cadastro, nem inviabilidade.
- Evidências privadas em`assets-privados/govbr-erl-20261101/`: `consentida-inspecao-*.json`,
  screenshot do card exigindo login e manifestoSHA256. Sem queries OIDC, valores de campos,
  cookies/tokens/credenciais exportados. CustoR$0, emissão0, gates/chave/preço/cota inalterados.

## 01/11/2026 — conta reconhecida e pré-cadastro obrigatório medidos

- Às06:20–06:22BRT, leitura visual X11 do mesmo Chrome1943430/display95/perfil humano:
  Portal de Atendimento com conta reconhecida no cabeçalho. Não houve login/QR novo pelo agente.
- Card **Certidões** abriu **“Este é seu primeiro acesso”**, explicação **“Para prosseguir,
  é necessário realizar um pré-cadastro com os dados de seu endereço.”** Botão **“Seguir para
  cadastro”** acionado uma vez para abrir formulário, sem salvar. Tela **“Cadastro de Novo
  Contribuinte”** traz nome, CPF, CEP, logradouro, número, complemento, bairro, município, UF,
  e-mail, telefone e **“Cadastrar”**. Campos vazios conferidos às06:32. Nada preenchido/confirmado.
- Isso substitui a condição de retomada por **pré-cadastro humano no portal**. A inspeção anterior
  da página principal não lia o iframe e não sustentava concluir dependência exclusiva do suporte.
  Ocorrências e HTTP403/erro GPF anteriores continuam válidos nas respectivas medições; não
  determinam causa de ERL/403, expiração ou estado do portal reconhecido em outro documento.
- Às06:22:51BRT, somente VNC5907 reaberto até06:52:51, mesma credencial/IP autorizado/32,
  com encerramento automático. Operador orientado a preencher dados próprios e parar antes de
  emissão. Nenhum perfil/container reiniciado, cookie copiado, ato real ou gate aberto.
- Prova privada:`assets-privados/govbr-erl-20261101/portal-primeiro-acesso-0624.png`, captura
  de cadastro vazio, metadata e manifestoSHA256. Nenhum valor de campo ou estado OIDC persistido.

## 01/11/2026 — prevenção de diagnóstico incompleto, sem emissão

- Implementados observador PE e CLI local apenas de leitura: iframes acessíveis da mesma origem,
  estado por documento/serviço, marcadores de conta/cadastro/erro; nenhum cookie, valor de input,
  texto completo ou token sai do navegador. Aba gov.br antiga não invalida outra sessão.
- Conexão única por execução, trava exclusiva por perfil, consentimento nativo até10min e comandos
  apenas`ler`/`sair`; não há navegação, submissão ou reconexão automática. Conector compartilhado
  e mantenedores alheios preservados; não há adoção comercial do observador nem gate PE.
- **6 testes Node aprovados**. Piloto em Chrome real descartável, respostas integralmente
  interceptadas:2documentos, iframe lido, dados sintéticos excluídos, erro403 classificado
  independentemente e0submissões/requisições liberadas para origem. Primeira rodada identificou
  favicon automático abortado; fixture passou a respondê-lo localmente, sem abrir rede externa.
- Revisão automática impediu inicialmente a preparação no container por limite de uso, sem
  executar a operação; retomada autorizada pelo usuário passou pela mesma revisão. Ferramenta
  preparada em`/tmp/sefaz-pe-diagnostico-v1` sem substituir código dos atendentes ou reiniciar
  Chrome. Nova leitura do perfil real aguarda “Permitir” humano; não confundir piloto com essa prova.
- Custo externoR$0, sem chamada paga, emissão, abertura de gate ou alteração de preço/cota/chave.

## 01/11/2026 — retomada16:49, logout incompleto e entrada pública recuperada

- Inspeção visual antes de responder: diálogo nativo de depuração sobre mensagem **“Parâmetros
  ausentes: id_token_hint”**. OCR da barra em memória confirmou domínio
  `sso.transdigital.ati.pe.gov.br`, caminho`/auth/realms/sefaz-prd/protocol/openid-connect/logout`.
  Apenas nome do parâmetro registrado; nenhum token obtido, reconstruído ou enviado.
- Chrome1943430 e originalPID322 vivos. Processo exato da CLI de inspeção conferido ausente.
  O diálogo órfão foi cancelado por **Cancelar**, nunca aprovado automaticamente. Um GET da
  home oficial em **nova aba** carregou Portal de Atendimento com **Login com gov.br**.
  Não houve clique em login, preenchimento, QR, cadastro, logout ou emissão pelo agente nessa
  retomada. Causa/transição desde pré-cadastro e conclusão desse cadastro não reconstruídas.
- A CLI não está rodando. Novo consentimento somente quando operador estiver disponível,
  evitando nova solicitação sem humano. VNC5907 reaberto até17:20BRT, mesma credencial e IP/32,
  preservando Chrome/perfil e encerramento automático só do acesso.
- Observador inclui estado`ERRO_RETORNO_LOGOUT`, sem pedir token nem repetir autenticação.
  **7 testes Node aprovados**, piloto Chrome real descartável repetido e aprovado: iframe,
  exclusão de valores, erro antigo independente,0submissões/requisições liberadas para origem.
- Provas privadas no diretório existente: `logout-parametro-ausente-1649.png`/JSON e manifesto
  SHA256. Nenhum token/cookie exportado, gasto, emissão, gate ou condição comercial alterados.

## 01/11/2026 — VNC solicitado novamente, 17:38BRT

- Chrome1943430 vivo, home do Portal de Atendimento visualmente conferida com **Login com
  gov.br**. Nenhuma navegação, nova conexão CDP, login ou emissão realizado nesta reabertura.
- VNC5907 reaberto às17:38:38 até18:08:38BRT, mesma credencial, apenas IP autorizado/32;
  listener RFB conferido. Timer específico e timeout encerram somente acesso/regras próprios.
  Chrome/perfil/abas preservados. Não depende de encaminhar o resumo ao Astra primeiro.
- Custo externoR$0, gates e condições comerciais preservados. Credencial não registrada.

## 01/11/2026 — cadastro concluído, formulário Certidão Negativa acessível

- Operador informou **“PRONTO ME CADASTREI”**. Conexão CDP consentida às17:42:31BRT no mesmo
  Chrome/perfil, sem reinício; leitura às17:43:49 confirmou aviso primeiro acesso ausente,
  conta reconhecida e menu Certidões acessível dentro do iframe. Dados cadastrais não lidos.
- Selecionado somente card **Certidão Negativa**. Captura visual e leitura17:44:10: opções
  CNPJ/CPF/Inscrição Estadual, CNPJ inicialmente marcado, pesquisa vazia e **Pesquisar**.
  Sem captcha visível nessa etapa, sem inferir etapas posteriores. Não houve alvo preenchido,
  clique em Pesquisar, consulta, emissão ou chamada paga.
- Inputs radio nomes`929`/`930`/`931`, input`id=input-search` sem`name`, botão`type=submit`.
  Form genérico`method=get`/action home do iframe não define transporte Angular da pesquisa.
  Endpoint/payload/desfecho/documento ainda não medidos, sem provider ou homologação PE.
- Nova leitura detalhada de bindings/JavaScript referenciado preparada, uma conexão consentida,
  mantendo original/perfil/abas. Somente GET estático na própria origem, sem seguir redirects,
  sem executar handler ou endpoint de pesquisa. **9 testes Node aprovados**; teste inclui
  exclusão de query/dados e restrição a recurso JS referenciado.
- Evidências sanitizadas em`assets-privados/govbr-erl-20261101/`: `portal-pos-cadastro-*.json`,
  metadata, `portal-negativa-formulario-1744.png` e manifestoSHA256. Mantidos erros antigos sem
  usá-los para invalidar o formulário acessível na sessão atual. Gate/custo/preço/cota intactos.

## 01/11/2026 — bindings recuperados e coleta única preparada

- Consentimento informado pelo operador; leitura efetivamente salva às17:49:59BRT. Depois,
  processo interativo ausente, evidência recuperada do arquivo sem nova conexão para recuperá-la.
  Causa do encerramento não determinada; não foi perda do perfil ou prova de logout.
- Botão visível Pesquisar:`formatarCpnjCpfIe('37903370A10C00')`; argumento literal sem significado
  presumido. Campo`ng-model=filtro`, mudança`filtro = aplicarMascaraDocumento(filtro)`; radios
  modelo`selectedOption`/`onRadioButtonChange()`. Nenhum valor de campo lido ou preenchido.
  Nenhum handler, pesquisa, consulta ou emissão executado.
- CLI ganhou`--uma-leitura`: coleta DOM e fontes/definições públicas numa única conexão antes
  de desconectar, independente de stdin interativo. Execução via processo separado em`/tmp`,
  log privado, sem alterar processo do Chrome ou atendentes compartilhados. Mesma trava por
  perfil e consentimento nativo; não há reconexão automática nem aprovação de diálogo pelo agente.
- **11 testes Node aprovados** e piloto Chromium real com respostas interceptadas: leitura
  de iframe/handler/fontes estáticas, valores excluídos,0requisições liberadas para origem e
  0submissões. Modos interativo e único usam apenas leitura, sem endpoint de execução arbitrária.
- Às17:54, diálogo nativo visivelmente pendente sobre formulário vazio. Definição real do
  handler, payload, endpoint e obtenção do documento ainda não medidos. Custo externoR$0,
  sem solver, proxy pago, intermediário, gate aberto ou mudança de chave/preço/cota.

## 01/11/2026 — coleta única concluída, contrato estático e ato preparado

- Consentimento humano recebido: execução única terminou normalmente. Registro de contrato
  às17:57:08BRT, DOM e fontes salvos antes de desconectar. Nenhum handler/consulta executado.
- **Retificação da entrada anterior:** `formatarCpnjCpfIe` é função de máscara; o binding não
  era o ato de pesquisa. Botão Pesquisar usa`filtrar()` e chama`certidaoNegativa()` se filtro
  válido. Controller real`Frm_psfz_cert_negativaFormController.js`, HTTP200,13.082caracteres,
  lido como recurso já referenciado pelo portal; também lidos controllers/repositório auxiliares.
- Código chama`executeFaaS("IntegracaoSefazCertidao", request)` com operação`certidaoNegativa`,
  dados`tp`/`nuDoc` (documento sem pontuação). Tipos publicados: CNPJ2/CPF3/IE1. Referência
  `LOWCODE_CONFIG.jwtToken()` permaneceu código, nenhum valor obtido/exportado. Endpoint/método
  HTTP FaaS não medidos. Retorno esperado`result.response.data`, PDF em`base64`; abrir/baixar
  documento usa essa base64. Pesquisar deve ser tratado como ato potencial de emissão.
- Preparado smoke somente próprio, sem execução real: prévia sem`--confirmo` foi exercitada,
  sem browser/rede. Caminho autorizado exige um clique, marcador exclusivo, preflight e captura
  de PDF original/hash, sem reenvio ou classificação fiscal presumida. Nenhum alvo foi preenchido
  na sessão real, botão Pesquisar não acionado. Ainda falta autorização específica do operador.
- **17 testes Node aprovados** (11diagnóstico,6ato). Piloto Chromium real descartável, respostas
  interceptadas:1POST local, PDF sintético original preservado mesmo após remoção do form,
  segundo envio recusado,0requisições liberadas para origem. Não é emissão nem PDF PE real.
- Provas sanitizadas no diretório privado existente, manifestoSHA256 atualizado. Sem chamada
  paga, solver/proxy pago, alteração comercial ou abertura de gate. Provider PE permanece pendente.

## 01/11/2026 — ato01 próprio autorizado, original negativo capturado

- Autorização do operador **“autorizo prossiga”** após apresentação concreta: OficialData/F D D,
  CNPJ63.112.970/0001-07, selecionarCNPJ/Pesquisar uma vez/capturar original, R$0 previsto,
  sem solver/proxy pago, sem repetição, gate fechado. Não é autorização para outro alvo/novo ato.
- Chrome/perfil preservados; tela vazia/CNPJ conferida antes de iniciar. VNC5907 preparado até
  19:06BRT ao mesmo IP/32, para consentimento nativo humano. Um clique às18:37:58.571BRT,
  captura concluída18:38:00.649; PDF emitido18:37:59.1clique e0reenvios do robô.
- Retorno da operação: dados com somente`base64`. Bytes originais50.676, assinaturaPDF1.4,
  1página, sem criptografia/JavaScript. SHA256
  **2a9477330d9e9dbef32a597127e94ea9830c8d69821cb3bf20bc3542ceb34228**.
- Conferência textual/visual: **CERTIDÃO NEGATIVA DE DÉBITOS FISCAIS**, número
  **2026.000021511881-06**, CNPJ correto, emissão01/11/2026, validade explícita**29/01/2027**.
  Declara ausência de débito irregular inscrito na dívida ativa PE e identificação sem inscrição
  ativa no cadastro estadual. Exclui exigibilidade suspensa e não impede cobrança futura.
- Ressalva literal **“Inválida para Licitação Pública”**; documento adequado para licitação é a
  Certidão de Regularidade Fiscal. Não houve emissão dessa outra certidão. Escopo não é prova
  de regularidade fiscal geral; manter ressalva no normalizador e na mensagem da fonte.
- Evidências:`assets-privados/sefaz-pe-20261101/ato01/`: `documento-original.pdf`, texto extraído,
  `ato-iniciado.json`, `resultado.json`, manifestoSHA256. Hash comparado ao capturador.
  Nenhum cookie/token ou dado do cadastro humano exportado. Sem novo pedido para validar captura.
- Custo externo medidoR$0 (nenhuma cobrança apresentada, solver/proxy/intermediário ausentes),
  sem movimentação de saldo/cota de cliente. Gate fechado, preço/chave/abertura conjunta intactos.
- Não provados: terceiro, CPF/IE/alfanumérico, positiva/restritiva, escopo GCC, dedup, validação
  externa do número, TTL, mantenedor contínuo e volume. Primeiro PDF autoriza implementação
  conservadora offline; não libera venda ou mantém autenticação por si.

## 01/11/2026 — integração offline e ponte de sessão, sem novo ato

- Implementados provider/parser/fonte/resolvers/RpaClient/configuração/smoke Artisan e rotas
  internas PE no servidor/fila existentes. Serviço de sessão preparado em código, não implantado:
  só operação administrativa preparar pode pedir conexão consentida; consulta reutiliza a mesma
  conexão e nunca faz login/reconexão automática. Trava por perfil e exclusão durante captura.
- Provider/RPA limitados ao alvo próprio medido; fonte com mesma chave/preço/cota de`cnd_estadual`,
  gate comentado/baseURL vazia. Desfechos não medidos falham sem veredito. Documento mantém
  escopo dívida ativa e invalidez para licitação; PDF original usado como fixture, hash preservado.
- Primeiro teste identificou ordem diferente das datas na extração interna iText/RReport.
  Corrigida somente a leitura das duas disposições medidas, sem nova emissão ou inferência de
  prazo; validação exige datas válidas e validade posterior à emissão. GCC, positiva, alvo errado,
  documento sem ressalva, HTML/hash incorretos rejeitados. Job PE não reenvia nem cria pendência.
- Regressão offline das UFs próprias/card único: **158testes/609asserções** aprovados. Após
  guarda adicional que recusa normalizar desfecho PE não medido, **9testes PE/64asserções**
  aprovados. **22testes Node** (11diagnóstico+6ato+5ponte), pilotos Chromium registrados e Pint
  aprovados. Prévia Artisan sem`--confirmo` não enviou nada. Mocks impedem chamadas externas.
- Rodada ampliada foi inicialmente impedida pela revisão automática por limite de uso, antes
  de executar o comando; retomada solicitada pelo usuário passou pela mesma revisão. Não houve
  contorno da aprovação nem tentativa de emissão durante a validação.
- Configuração runtime conferida por leitura: gates GO/BA/MS/MT/MA/PR/AP/PE`false`, basePE
  vazia. Sem rebuild/restart, implantação de serviço, novo clique, chamada paga ou alteração
  comercial. Originais/manifesto em`assets-privados/sefaz-pe-20261101/ato01/` íntegros.
- Pendências: serviço/leases/TTL/recuperação em execução, terceiros, outros tipos/desfechos,
  validação de número existente e transporte HTTP sanitizado. Abertura conjunta preservada.


## 02/11/2026 — ponte implantada, sem nova emissão PE

- Atendente estadual separado no nó RPA existente,porta interna3018,token/fila existentes;
  `/sefaz-pe/preparar`,`/estado`,`/certidao` disponíveis sem substituir servidor3000 antigo.
  RPA_SEFAZ_PE_BASE_URL configurada e cache Laravel regenerado;gatePEfalse.
- Perfil configurado é o mesmo preservado `/estado/chromes/sefaz-humano-20261101-2/perfil`;
  conector versionado na release privada. A implantação não chamou preparar automaticamente,
  não pediu consentimento/login nem clicou Pesquisar. Estado técnicoAGUARDANDO_HUMANO.
- Restart somente do atendente passou:PID1943430 e início do Chrome mantidos;nenhum restart
  de container/Chrome,limpeza de cookies,exportação de sessão ou nova emissão PE.
- Dependência concreta para avançar: conexão nativa consentida do Chrome do PE;depois medir
  formulário/sessão,sem repetir emissão pelo mero estado técnico. TTL/reuso/terceiros e GCC
  continuam pendentes;original de dívida ativa e ressalva inválida para licitação preservados.
- Provas técnicas no diretório privado`assets-privados/sefaz-estaduais-implantacao-20261102/`.
  Custo novoPE R$0,chave/preço/cota/fallback/abertura conjunta mantidos.


## 02/11/2026 — sonda passiva implantada, aguarda consentimento PE

- Preparada/implantada rotaPOST`/sefaz-pe/sondar`,somente leitura DOM/frames já carregados
  pelo diagnóstico existente;não navega,limpa resultado,preenche,religa sessão ou emite.
  Chamada sem conexão apenas pede humano.6testes da pontePE passaram,incluindo sonda;
  conjunto atendente/SP/PE total21Node22,sem origem.
- Release91f087ce-a130d02215d2 implantada às12:14 por restart só do atendente,preservando
  os dois Chromes. PrepararPE pediu uma conexão nativa consentida ao perfil original;
  operador orientado a Permitir,sem login/refresh/Pesquisar. Sem reconexão automática.
- Estado técnicoAGUARDANDO_CONSENTIMENTO;nenhuma nova emissãoPE ou alteração comercial.
  Permissão aparece no Chrome antigo,que ainda contém uma aba histórica de500SP;essa
  tela não descreve o SP atual autenticado,em janela exclusiva. Evidências por órgão mantidas.


## 02/11/2026 — conexão PE consentida e retomada regular, sem emissão

- Operador confirmou Permitir;atendente confirmouCONEXAO_EXISTENTE às12:21. Sonda sóDOM
  encontrou SSO PE sem formulário. Um GET da home canônica na mesma aba retornou
  `https://atendimento.sefaz.pe.gov.br/lowcode/public/form/frm_psfz_home/default`,Central
  de Serviços/“Login de usuário”. Leitura passiva12:26:45 confirmaSEM_PROVA_FUNCIONAL.
- Solicitada só autenticação humana pelo botão oficial,com eventualQR/app,parando no
  retorno ao portal. Sem clicar Pesquisar/Emitir,limpar cookies,reiniciar perfil/Chrome,
  copiar sessão ou exportar credenciais. Conexão técnica não prova sessão fiscal autenticada.
- SP após reconexão técnica:formulário autenticado em705ms às12:26:59,sem novo login
  ou emissão. EstadoPREPARANDO anterior era conexão em andamento;não remover trava
  pertencente ao atendente nem interpretá-lo como TTL expirado.
- Provas sanitizadas:`assets-privados/sefaz-estaduais-implantacao-20261102/`. Zero novas
  submissões/custoR$0 nesta verificação;gates/preço/cota/chave/fallback preservados.


## 02/11/2026 — PE E2E via Laravel, uma submissão própria

- Autorização ampla vigente do operador para todos os UFs,sem novo pedido por ato;plano
  privado registrado antes da execução:CNPJ63112970000107/OficialData F D D,Portal de
  Atendimento → CNPJ → um Pesquisar → PDF original,R$0,sem retry/solver/proxy pago/fallback.
- Login humano renovado no mesmo perfil;às12:48:37 sonda confirmouCONTA_RECONHECIDA no
  iframe. Navegação regular pelo menuCertidões → Certidão Negativa abriu campo vazio/CNPJ.
  Sonda manteveCONTA_RECONHECIDA;essa classificação incompleta não era prova de form ausente.
- `cnd-estadual:smoke-direta PE --cnpj=63112970000107 --confirmo` acionou provider/ponte
  implantados,preflight específico antes do ato,marcador12:49:58.454BRT e um Pesquisar.
  ResultadoLaravel sucessoHTTP200 em**2,57s**,R$0,sem nova conexão/Permitir por pedido.
- Original**2026.000021515986-14**,**50.677bytes**,1página,CNPJ correto,emissão explícita
  **02/11/2026 12:49:59**,validade explícita**30/01/2027**,SHA256
  `cce8d92670ce3092b805467bcbf5c02b81779c8fb662061ecb36029bbce1e471`. Bytes/texto/visual
  conferidos. Escopo**dívida ativa**,alvo sem inscrição ativa e**Inválida para Licitação
  Pública** preservados no bloco normalizado;GCC não foi consultada. Número externo não validado.
- Provas/marker/plano/log/PDF/texto/manifesto em
  `assets-privados/sefaz-estaduais-implantacao-20261102/pe-ato01/`. Original01/11 preservado.
  Uma submissão nesta rodada,não provaTTL,terceiros,CPF/IE,positiva/restrição ou volume.
- Classificador da sonda exigia título e campo dentro de`form`;tela sem título não era
  reconhecida apesar do preflight específico funcionar. Correção preparada por estrutura
  Angular/handlers medidos,sem ler valores/executar funções. **12diagnóstico+6ponte=18testes
  Node22 passaram**,com caso sem título/form e recusa de handlers genéricos/outra origem.
  Esses6ponte se sobrepõem ao conjunto21 anterior. Correção **ainda não implantada**:manter
  a conexão consentida atual,aplicar na próxima manutenção do atendente. Sem novo ato para testá-la.
- Runtime permanece na release91f087ce-a130d02215d2;gates novos fechados,chave/preço/cota/card,
  ausência de fallback pago e abertura conjunta mantidos. Sem restart de Chrome/perfil/container.

## 02/11/2026 — monitor passivo, terceiro autorizado e equivalência pendente

- DOM13:22 reportou conta reconhecida; não é autenticação atual no servidor. Monitor passivo
  limitado começou13:32:22, sem navegação/reset de resultado/login/emissão; custoR$0.
- Usuário autorizou própria e Brasil Salomão,44.230.464/0001-60. Lista piloto/testes preparados;
  nenhum ato terceiroPE ainda. Guarda de ambiguidade durável e sonda para manutenção, não
  implantadas na release91f087ce-a130d02215d2.50Node/29PHP200asserções e piloto local passaram.
- Página pública da revenda consultada sem API paga: slug vendido aponta GPF/e-Fisco, enquanto
  nosso documento vem do Portal; orientação oficial distingue negativa/dívida ativa de CRF.
- Busca local só nos dois CNPJs: zero blocos históricosPE e zero certidõesPE arquivadas;606
  antigo não contém original. Não concluída equivalência com a fonte vendida. PDF próprio
  continua dívida ativa/sem inscrição ativa, **inválido para licitação**, sem transformar emGCC.
- Referências públicas e evidência em`assets-privados/sefaz-estaduais-reuso-20261102/`;
  nenhum novo documentoPE nem fallback/revenda/solver pago/gate nessa observação.

## 02/11/2026 — manutenção13:42 e guardas verificados sem emissão

- Release50ae8e6a-dd400a8b6df1, snapshot/manifesto conferidos; somente atendente estadual
  reiniciado, Chromes/perfis preservados. Gates AP/SP/PE/PB e demais novos fechados.
- Reserva por pedido e guardasPE implantados; replay e conflito recusados na infraestrutura
  para documento sintético rejeitado localmente por SP, sem visitar origem ou gerar documento.
  Recriação do registro em outro processo conservou recusa. Não generalizar isso a dedup de
  negócio com UUIDs novos; nem a ensaio de volume/concorrência entre processos RPA.
- SondaPE corrigida implantada, mas pontePE aguarda Permitir: solicitação voltou sem
  conexão confirmada/causa preservada, sem retry. Timeout/recusa são hipóteses; não há prova
  de expiração gov.br.
  SP reconectou tecnicamente; login humano/terceiro ainda pendentes. Nenhuma nova emissão.
- 54 testes Node e29 PHP/200asserções passaram, incluindo seis tarefas na fila real local com
  uma falha e isolamento de dois alvosSP em abas/arquivos distintos. São testes sem origem.
- Provas privadas: pre/pos-manutencao.json, manifestos e monitor-passivo-parcial.jsonl em
  `assets-privados/sefaz-estaduais-reuso-20261102/`.

## 02/11/2026 — retomada solicitada às13:54, sem emissão

- Operador perguntou como permitir e depois optou por celular, com IP a informar. VNC temporário
  renovado restritamente; aviso antigo cancelado com Escape, sem aprovação, uma nova conexão
  solicitada.13:57 ainda AGUARDANDO_CONSENTIMENTO; nenhum login/emissão/retry em loop.
- Falha da primeira conexão não teve causa preservada. Timeout/recusa permanecem hipóteses,
  não fato. Piloto local/socket simulado mostrou que comando inicial tem orçamento distinto
  do handshake; zero socket/browser real. Instrumentação da ponte preparada e testada para
  próxima manutenção, ainda fora da release; conector compartilhado preservado.

## 02/11/2026 — observação passiva concluída14:02:23

- Sete amostras entre13:32:22 e14:02:23,1800,656s, zero navegação/emissão/renovação.
  ConexãoSP presente em todas; PE alternou conectado/aguardando consentimento/aguardando humano.
- Não prova autenticação de servidor/TTL ou reuso emissor. Ensaio limitado encerrado, supervisor
  ativo; não existe novo canário funcional24/7 homologado nesta rodada. CustoR$0, gates intactos.
- Originais de amostras/resultado e manifesto final em
  `assets-privados/sefaz-estaduais-reuso-20261102/`. Aguardando IP celular para VNC restrito;
  nenhuma nova tentativa CDP ou QR iniciada em loop para prolongar sessão.

## 02/11/2026 — consentimento real, sonda corrigida e terceiro com original

-14:11:10: Permitir humano confirmado, ponte existente e sonda corrigida reconheceu formulário.
  Entrada pública14:11:54 mostrou Login; botão oficial recuperou conta14:12:32 sem QR/senha
  ou nova confirmação humana de login. Isso não prova expiração anterior nem TTL nominal.
- Brasil Salomão: marker14:13:56.240, PDF14:13:57,2026.000021516297-65,50680bytes,
  2,52sLaravel/R$0,sha`2899b74aaae63ebc8c2b05e681739f937dbb989429ca3f17fe2b15042d398c43`.
  CNPJ conferido e portal com razão social esperada; PDF só CNPJ completo.
- Volta pelo breadcrumb deixou campo vazio, mas contexto SPA conservou proteção do ato anterior.
  Tentativa própria14:16:16 parou no preflight/0,11s; diretório vazio, sem marker/POST confirmado.
  Um caminho interno da SPA abriu apenas shell; não é contrato de entrada reutilizável.
- Entrada regular nova sem apagar guard → formulário vazio → único POST próprio14:23:04.355,
  PDF2026.000021516321-21,50677bytes,2,51s/R$0,
  sha`04e5658f1f0b0ad20cdc2073373a47ee072f045f7e14b8a632d8d66b7b9066bc`.
- Mesma ponte/perfil sem nova conexão/Permitir por pedido; separação de bytes/marcadores/IDs.
  Replay/conflito do ID terceiro recusados antes da fila,4diretórios antes/depois, zero atos novos.
- Ambos validade explícita30/01/2027, dívida ativa/sem inscrição ativa/inválida licitação.
  Equivalência com revenda permanece pendente; sem teste sustentado/concorrência/CPF/IE/GCC.
- Piloto Chromium local: dois POSTs distintos interceptados, reuso SPA recusado e novo documento
  isolou contexto; zero requisições externas. Parser testa originais reais e troca de CNPJ.
- Provas em`assets-privados/sefaz-estaduais-reuso-20261102/pe-*/`; sonda tardia17:16 apenas
  DOM, sem prova de autenticação servidor. Gates fechados; sessão/perfil preservados.

## 02/11/2026 — equivalência reavaliada, sem emissão

- Catálogo públicoInfoSimples ainda apontaGPF`PREmitirCertidaoNegativaNarrativaDebitoFiscal`;
  captura publicada mostra negativa/narrativa. GET sem login redirecionaSSO. Novo caminho
  Portal não se torna equivalente apenas por nome/família ou sucesso técnico.
- Orientação oficialSEFAZ distingue negativa de dívida ativa e regularidade fiscal/CRF para
  licitação. Originais próprios mantêm literal dívida ativa/inválida para licitação pública.
- Sem original anterior da revenda dos dois alvos no acervo conferido. Pendência: comparar
  original já contratado do mesmo alvo/desfecho ou confirmação oficial verificável da
  transiçãoGPF→Portal. Nenhuma chamada paga de descoberta;nenhum novo documentoPE.
- API estadual própria excluiPE atéresolver equivalência. Ponte/perfil preservados na
  implantaçãoPB;diagnóstico adicionalPE aguarda manutenção3018,sem nova solicitaçãoPermitir.
- Fontes/limites noREADME;prova pública sanitizada em
  `assets-privados/sefaz-estaduais-pb-api-20261102/pe-equivalencia.json`.

- Atualização19:31 —3018 recebeuUUIDv4/v5 e diagnósticoPE na release`ff588c6b-ec61fc992217`;
  mesmos Chromes/PIDs/inícios,SP reconectado,PE conectado apósPermitir humano e formulário
  reconhecido sem emissão. WorkerAPI ocioso recarregado,sem afetar outros workers ou RPAs.

## 02/11/2026,20h18–20h25 — GPF original e comparação funcional

- Alvo próprio autorizado63.112.970/0001-07; URL exata publicada pelaInfoSimples:
  `https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal`.
  Login humano preservado; sem leitura de senha/cookies/tokens. Formulário medidoCNPJ/órgão
  ReceitaFederal, atualização assíncrona; preenchimento inicial foi apagado pela atualização
  e corrigido antes do ato. Nenhuma submissão nesse preparo, captcha não visível na amostra.
- Um cliqueEmitir às20:18:57, retorno sucesso, um cliqueSalvar documento; original
  `RelatorioCertidaoNegativaNaoInscrito.pdf`,50.678bytes,controle2026.000021519833-48,
  sha`0e83325360a60075a10de1fcee21137792784bb6c6dd2d4f41118607ff3f232d`.
  R$0 externo,zero solver/proxy pago/retry. CNPJ completo conferido,sem razão social;
  dívida ativa/sem inscrição ativa, exigibilidade suspensa excluída/cobrança futura,
  validade explícita30/01/2027 e **Inválida para Licitação Pública**.
- Texto integral comparado aoPortal2026.000021516321-21: igualdade após normalizar
  somente controle e instante do rodapé;visual conferido. Correspondência medida para
  negativaCNPJ sem IE ativa; não provaCPF/IE/narrativa/positiva/CRF ou execução intermediária.
  Nenhum novo ato doBrasilSalomão noGPF. Integração atual permanecePortal;gates fechados.
- Inspeção anterior morreu antes deabrir socket aos301.025ms. Conexão isolada`ws` com
  orçamento600s abriu/confirmouBrowser em154.084ms apósPermitir humano; perfil preservado.
  Não atribuir falha à expiração de login. CorreçãoPE separada,sem editar conector comum.
- SondaGPF de leitura implantada19:52 na release`1fb8b2ce-e61d7201c3f9`;sem reiniciar
  os Chromes. DuranteCLI exclusivo a pontePE3018 não possui conexão, sem monitorGPF contínuo.
  Provas privadas:`assets-privados/sefaz-estaduais-pb-api-20261102/pe-gpf-propria/`.

### 20:28 — transporte PE aplicado em manutenção

Release`16dee0cb-a834f7617ce8`,manifesto conferido,74Node aprovados. SóPE passa
WebSocketws com handshake600s;conector comum e comandos20s preservados. Cli diagnóstico
encerrado/trava liberada;ponteSP reconectou,PE aguardaPermitir humano. PIDs/inícios dos
Chromes1943430/73636973 e2193895/80983903 preservados;zero emissão na manutenção.
Semconsentimento não há leituraPE3018 ativa; não atribuir isso à expiração do login.

### 20:32 — consentimento e sonda reais após correção

Permitir humano confirmado;PE/SPCONEXAO_EXISTENTE. SondaPELEITURA_CONCLUIDA reconheceu
FORMULARIO_PORTAL_NEGATIVA. GPF em tela de sucesso anterior,sem novo formulário;classificação
SEM_PROVA_FUNCIONAL não representa expiração do login. Nenhum novo login/navegação/emissão.
Monitor passivo de7amostras/30min iniciou20:32:56 com ambas as conexões presentes,sem
prova deTTL no servidor;previsão21:02:56,resultado final pendente. Evidências noREADME.

## 02/11/2026 — contratoCADDI e busca histórica ampliada,sem emissão

Usuário determinou substituir o serviço atual `sefaz/pe/certidao-debitos`, preservando
ressalvas, sem novo produtoCRF. Página pública do slug reconferida semAPI paga: mesmoGPF
medido, paramsCNPJ/CPF/IE e retorno comcontrole/emissão/validade/mensagem. Ressalva
“Inválida para Licitação Pública” não é veto à substituição de um serviço equivalente.

Todos os alvos do banco local pesquisados:18eventos do slug exato, nenhum200;606/615/0
no lote1014, um resultado sem bloco/arquivoPE, zero certidõesPE.86PDFs estaduais arquivados
no disco privado lidos porpdftotext, nenhumPernambuco/SEFAZ-PE. Não foi localizadoPDF
histórico da revenda nesse acervo; não equivale a demonstrar diferença de cobertura ou
que nunca houvePDF fora dele. OriginalGPF próprio2026.000021519833-48 já confere comPortal
próprio salvocontrole/instante; Portal também provou terceiro. Homologado somente negativa
CNPJ semIEativa/dívida ativa/validade explícita e ressalvas; nãoCPF/IE/narrativa/positiva/CRF.

Monitor passivoPE/SP encerrou21:02:57BRT,7amostras desde20:32:56, conexões presentes em
todas e formulárioPortalPE reconhecido, zero emissão/login/navegação/intervenção; nãoTTL
no servidor nem monitor funcional permanente. Provas sanitizadas em
`assets-privados/sefaz-estaduais-caddi-20261102/{pe-historico-local.json,monitor-encerrado/}`.
Gate fechado/API ainda excluiPE por confronto histórico/desfechos pendentes, não pela
restrição de licitação isolada. Nenhuma chamada paga/fallback/solver ou mudança deperfil.

## 02/11/2026,22h26 — monitor passivo recorrente,sem emissão

Timer `oficialdata-sefaz-monitor-passivo.timer` ativado5min,release isolada
`eb4bcb0fd4e74bc2`;heartbeatatômico/trilhamensalprivados,log técnico semcredenciais.
SóGETestado ePOSTsondarDOM;zero emissão/login/navegação/solver,semreiniciar3018/perfis.
ConexõesSP/PE presentes,formulárioPortalPE reconhecido. Gasto externoR$0. Não confirma
login no servidor/TTL ou disponibilidadefuncional,não há alarmeexterno independente.
Manifesto/deploy e heartbeat em`assets-privados/sefaz-estaduais-cinco-api-20261102/`.
Equivalência/negativa dívidaativa/ressalvas/gates permanecem conformecontrato,semCRFnovo.


## 02/11/2026,22:50–23:02 — erro de logout e recuperação pendente

O timer manteve conexão CDP, mas registrou `ERRO_RETORNO_LOGOUT`. Domínio:
`sso.transdigital.ati.pe.gov.br`; caminho `/auth/realms/sefaz-prd/protocol/openid-connect/logout`;
mensagem pública: “Parâmetros ausentes: id_token_hint”. Etapa: retorno de logout do SSO,
não submissão de certidão. Nenhum token, cookie ou parâmetro de autenticação exportado.
A GPF antiga também ficou `SEM_PROVA_FUNCIONAL`, sem formulário reconhecido na leitura.
Não atribuir expiração/causa ao erro isolado ou à conexão CDP ainda presente.

Uma entrada regular `https://atendimento.sefaz.pe.gov.br/` foi aberta em aba nova do mesmo
perfil, preservando o callback antigo. Tela inicial apresentou “Login com gov.br”, sem conta
reconhecida; recuperação silenciosa não comprovada. Nenhuma autenticação nova ou emissão
confirmada. Não renovar callback em loop, limpar cookies ou reiniciar o Chrome.

VNC temporário preparado às23:01, por30min, somente para o IP do notebook já autorizado.
Pedido humano específico: na home PE, clicar uma vez em Login, concluir autenticação se
solicitada e parar ao retornar ao portal, sem refresh ou emissão. Resultado humano pendente.
A sessão SP exclusiva e os perfis foram preservados. Nenhum ato fiscal ou gasto externo.

Monitor atual usa release `aab8278d74e19959`; erro em aba antiga gera alerta conservador
para diagnóstico, não prova que todas as abas estão deslogadas. A sonda não verifica sessão
no servidor, não navega para manter login e não é canário funcional. Não inferir TTL a partir
deste evento. Evidências sanitizadas `pe-erro-logout-2250.json`, `pe-entrada-regular-2253.json`
e `pe-leitura-apos-entrada-login-2259.json` no diretório privado da rodada cinco-API.
Equivalência histórica, demais desfechos, API e escopo de dívida ativa permanecem pendentes
nos termos anteriores; a restrição para licitação, sozinha, não impede equivalência.


## 02/11/2026,23:55 — recuperação interativa confirmada na home

Após reabertura solicitada do VNC às23:54, o operador informou login por CPF/senha sem
captcha e sem2FA. Inspeção de tela e sonda às23:55:55 confirmaram `CONTA_RECONHECIDA` em
`https://atendimento.sefaz.pe.gov.br/lowcode/form/frm_psfz_home/default` e ponte conectada.
Sem navegação, refresh, novo login ou emissão pelo agente nessa conferência; gasto externoR$0.
Aba antiga `/protocol/openid-connect/logout` ainda mostra erro de retorno: não invalida a
conta reconhecida na home. O monitor conservador pode continuar pedindo diagnóstico por
essa aba; não converter o alerta em indisponibilidade de todas as sessões.

O operador levantou a hipótese de ter marcado confiança no navegador em outra sessão.
Não foi comprovado vínculo causal com ausência de captcha/2FA; nenhuma configuração de
segurança foi alterada nem cookie/token lido para testar a hipótese. Essa amostra mede
uma recuperação COM intervenção humana, não renovação automática ou eliminação futura
de2FA. Frequência operacional deste intervalo: uma nova autenticação humana confirmada
entre a home sem conta reconhecida às22:53 e a leitura autenticada às23:55; tempo ativo
não cronometrado. Não somar logins SP a PE nem extrapolar frequência diária/TTL nominal.

Nova operação, reuso posterior e desfechos continuam pendentes; nenhuma certidão nesta
verificação. Gates fechados, escopo de dívida ativa e equivalência histórica/API preservados.
Provas sanitizadas em `assets-privados/sefaz-pe-recuperacao-2355-20261102/`.


## 03/11/2026,00:10–02:42 — navegação retomada sem emissão

Mesmos ChromePID1943430/início73636973 e perfil humano. Depois do login humano23:55,
navegação nativa por Serviços para Empresa → categoria Certidões → Certidão Negativa;
sem refazer autenticação, preencher alvo ou clicar Pesquisar. Formulário apareceu com
CNPJ/CPF/IE e campo vazio, reconhecido pela sonda às00:10:38.987. Às02:42:35 a leitura
continuava `FORMULARIO_PORTAL_NEGATIVA`. Intervalo entre leituras2h31m57s; não comprova
sessão servidor, nova operação nem TTL. Origem/gasto externoR$0, zero certidões nesta rodada.

Auxiliar de ponteiro X11 inicialmente não conferiu posição e parou ANTES de clicar; corrigida
estrutura WarpPointer, posição validada por QueryPointer. Erro do auxiliar não foi atribuído
ao portal e não provocou login/refresh/reemissão. Nenhum perfil reiniciado/limpo/substituído.

Monitor passivo testado73Node/aplicado às00:18, release `/estado/sefaz-estaduais/monitor-releases/d85a837bec82352d`,
manifesto `d85a837bec82352de68980935c4c106196af76d6f7e2bb6eb93ae43a664572bf`.
Só unit do monitor recebeu nova release, sem restart3018/3019/Chromes. DOM Portal reconhecido
com aba antiga erro/logout passou a `PONTE_E_DOM_OBSERVADOS`, aviso de logout preservado e
contador falhas0. Outros erros/login não são mascarados. Não mede autenticação atual,
capacidade, disponibilidade funcional ou renovação automática. Timer segue ativo5min.
Rollback para release anterior aab8278d74e19959 somente na unit técnica, preservando perfis.

Ainda pendentes: confronto histórico da revenda, outros desfechos/CPF/IE/IEativa, integração
API, nova operação após recuperação e capacidade. Cobertura permanece negativa de dívida
ativa, inválida para licitação, sem ampliar para regularidade geral ou CRF. Gates fechados.
Provas privadas: `assets-privados/sefaz-estaduais-continuacao-20261103/`.
VNC temporário23:54–00:24 era restrito ao notebook; conexão humana não é necessária para cada
sondagem. Sem nova ação humana solicitada nesta etapa.


## 03/11/2026,02:50 e03:12 — observação sem navegação

Sondas de leituraDOM mantiveram FORMULARIO_PORTAL_NEGATIVA; última03:12:42BRT,
3h02m04s desde a leitura do formulário00:10:38. Sem login, refresh, alvo, Pesquisar,
emissão ou gasto externo nesta rodada. Chrome1943430/início73636973 preservado;
SP2193895/início80983903 também. Aviso de logout antigo continua separado pelo monitor.
Isso mede permanência doDOM carregado, não autenticação atual no servidor/TTL; recuperação
automática e nova operação após login humano continuam não comprovadas. Equivalência/API
pendentes conforme contrato. Nada de emissão como keep-alive; nova frente não apaga PE.
Provas em `assets-privados/sefaz-estaduais-rodada0300-20261103/`.


## 03/11,03:58 — observação de reuso sem tráfego emissor

FormulárioPortal reconhecido noDOM03:48:26 e03:58:20, sem navegar/login/emitir nesta rodada.
Desde00:10:38, são3h47m42 entre a primeira e a última observação do formulário, **nãoTTL
nem prova de sessão no servidor**. Aba antiga de logout permanece aviso separado e não
anula a observação do formulário. Monitor atualizado só no snapshot passivo, sem reiniciar
Chrome/3018 ou novoPermitir. Perfis/PIDs/inícios preservados.

Nova operação após recuperação e equivalência com `sefaz/pe/certidao-debitos` continuam
pendentes. Documentos medidos: negativa de dívida ativa, ressalvas e inválida para licitação;
restrição por si não impede substituir serviço equivalente. Não ampliar para regularidade
fiscal geral ou exigir escolha de novo produto. Nenhuma emissão para sustentar sessão,
nenhum gasto externo. Evidências: `assets-privados/sefaz-estaduais-sequencia0347-20261103/`.


## 03/11/2026,15h25 — equivalência parcial reconferida, sem documento novo

Releitura offline dos originais própriosGPF50678bytes ePortal50677bytes: hashes originais
conferem e texto é idêntico após substituir somente controle/horário e normalizar espaços.
Resumo da comparação guardaSHA256 do texto normalizado, identidade própria e validade
30/01/2027. Dívida ativa/semIEativa/ressalvas e inválida licitação permanecem literais.
Página pública do slug contratado ainda apontaGPF; sem chamada paga de descoberta.
Isso preserva equivalência parcial já medida, sem homologaçao de histórico da revenda,
CPF/IE/narrativa/positiva ou regularidade fiscal geral. Não se investigou novo produtoCRF.

LeituraDOM15:24:57 e15:26 encontrou abaslogout/GPF sem prova funcional, não mais o formulário
Portal reconhecido anteriormente. Não mede expiração/autenticação de servidor. Ponte técnica
responde, mesmos perfis/PIDs/inícios e nenhum restart/limpeza/login/emissão nesta rodada.
Pendências: original histórico ou confirmação verificável de contrato equivalente e
recuperação para nova operação. Nenhuma emissão como manutenção de sessão. Gasto realR$0.
Provas: `assets-privados/sefaz-estaduais-retomada1517-20261103/pe-*.json`.


## 03/11/2026 — registro de retomada, sem nova sondagem ou emissão

Última evidência permanece a comparação/leitura15h24–15h26 em
`assets-privados/sefaz-estaduais-retomada1517-20261103/pe-equivalencia.json` e
`pe-dom.json`; manifesto conferido offline. Negativa própria GPF↔Portal correspondente
nesta amostra CNPJ semIEativa, dívida ativa/inválida licitação, não equivalência histórica
integral. Ausência do formulário nessa leitura não comprova expiração do servidor.

[README](README.md#retomada-para-sessão-nova--03112026) registra busca de original já
contratado/contrato verificável como próxima ação; sem prova manter equivalência parcial e
exclusãoAPI. Recuperação posterior deve parar para humano se login/consentimento exigido,
sem Pesquisar/loop/keep-alive. Preservar perfilPE/Chrome1943430/início73636973, SP, pontes,
reservas e monitor; sem copiar credenciais. Não descobrir via chamada paga nem ampliar para
novoCRF. Zero nova navegação/login/solver/emissão/gasto adicional nesta preparação.


## 03/11/2026,16h12–16h23 — continuidade sem nova emissão

Lido apenas último estado já produzido pelo monitor:16:12:27BRT/release16dee0cb-a834f7617ce8,
pontePE/SP conectadas/ociosas; PEcom DOMERRO_RETORNO_LOGOUT eSEM_PROVA_FUNCIONAL, batimento
recente e75falhas técnicas consecutivas. Não converter esse contador em75logins ou falhas de
emissão; não mede TTL/servidor. PIDs/inícios e perfisPE/SP preservados16h23, sem reiniciar3018
para aplicar patchSP. Nenhuma navegaçãoPE/Pesquisar/login/consentimento/solver/gasto novo.

Equivalência parcial GPF↔Portal da negativaDA/CNPJsemIEativa e ressalva licitação preservadas,
sem nova chamadaInfoSimples ou busca histórica já concluída sem dúvida nova. Não ampliado para
CRF; exclusãoAPI/gate fechado mantidos. Recuperação/prova histórica/desfechos/volume pendentes.


## 03/11/2026,17h43 — preservação durante implantação SP, sem emitir

PontePE permaneceCONEXAO_EXISTENTE/ocioso; sonda passiva reconhece abaslogout/GPF sem prova
funcional, não formulárioPortal nem autenticação atual de servidor. Nenhuma navegação, login,
Pesquisar, emissão, limpeza ou restart. SondaSP foi implantada em unidade separada, sem
carregar/desconectarPE. Perfis/PIDs/inícios preservados; equivalência parcialGPF/Portal e
limitação por ausência do original histórico continuam conforme contrato existente.
Somente negativaDA/inválida licitação, sem ampliação paraCRF ou nova descoberta paga.
Não paralisou outras validações; MS completou entrega privada e SP sonda real. GastoR$0.
Provas em `assets-privados/sefaz-estaduais-consolidacao1745-20261103/pe-passivo.json`.

## 10/12/2026 — login de máquina e formulário novo, sem PDF (backend 500)

Sessão Claude, OK do Felipe para o clique de autorização. Chrome do SP (perfil isolado, CDP 9346).

| Etapa | Resultado |
|---|---|
| Home → "Login com gov.br" → login pelo e-CNPJ | passou; 0 rodadas na 1ª vez, 4 rodadas (R$ 0,08) na 2ª |
| Tela gov.br "Autorização para compartilhamento de Dados Pessoais, e-Fisco - Sefaz PE" | **Autorizar** clicado uma vez (OK do Felipe) |
| Serviço | Certidões e Cadastro → **Certidão de Regularidade Fiscal** (`frm_psfz_cert_regularidade_fiscal`, v13): CNPJ (2), CPF (3), IE (1) |
| Pesquisar | abre modal "Verificação" com **Cloudflare Turnstile invisível** (`action=emitir_certidao_negativa`); o Chrome real libera "Prosseguir" sozinho em 11 a 15 s, sem solver |
| Prosseguir | `POST /lowcode/faas/run/IntegracaoSefazCertidao` `{execute: certidaoRegularidadeFiscal, data: {tp, nuDoc, tokenBso}}` → HTTP 200 com `response.status 500 "Erro interno do Servidor"` |

Quatro tentativas no CNPJ da casa e uma no CPF do dono, entre 05h55 e 06h10, todas com o mesmo 500.
Nada emitido, R$ 0 de emissão. Hipóteses em aberto: serviço da SEFAZ fora nesse horário, token do
Turnstile recusado no servidor ou identidade do login por e-CNPJ. Próximo passo: repetir uma vez em
horário comercial.

## 15/12/2026: Regularidade Fiscal

- **03h50, BRT.** No CNPJ da casa, o serviço do Portal devolveu HTTP 200 e
  `context.response.data` com `base64PDF`, `listIrregularidades: []` e `protocolo`.
  O resultado foi observado como negativo. O PDF não foi guardado. O relato não
  preservou protocolo, SHA-256, texto, validade ou regra de licitação.
- **08h12, BRT.** Sessão do Portal caída. O gov.br apresentou a variante sem
  opção de certificado, com `client_id=efisco.sefaz.pe.gov.br`. A tentativa
  seguinte foi barrada por `FREIO_INTERVALO_MINIMO`, sem rodadas nem emissão.
- **15h26 a 15h28, BRT.** Primeiro smoke do próprio código, rota 3033 no
  `oficialdata-rpa-1`, no CNPJ da casa. Chrome, perfil temporário e Xvfb
  exclusivos, com A1 do NSS existente. O gov.br aceitou chegar ao hCaptcha,
  mas depois de duas rodadas o relogin terminou ainda no gov.br, sem desafio
  visível. Custo estimado de R$ 0,04. O fluxo parou antes da pesquisa,
  sem certidão, protocolo, SHA-256 ou prazo de validade. Temporários removidos.

- **15h57 a 15h59, BRT.** Segunda e última tentativa do código no CNPJ da casa,
  após o intervalo regular do freio. Duas rodadas, R$ 0,04 estimados. A volta ao
  Portal não chegou ao formulário e o atendente devolveu
  `RELOGIN_PE_SEM_RETORNO_AO_FORMULARIO`. Total dos dois smokes próprios de R$ 0,08
  estimados. Nenhum envio de pesquisa ou emissão. Sem PDF, protocolo, SHA-256,
  situação documental ou validade. Os temporários da segunda tentativa foram removidos.

### 15/12/2026: validação local da sessão compartilhada

O teste do atendente usa o mesmo objeto SP para `GET /sefaz-sp/estado` e a decisão de login do PE.
Sessão válida e login no PE devolvem `SESSAO_SP_VIVA_PE_SEM_LOGIN`, com zero rodadas e zero cobrança.
Tela de login confirmada na sonda SP permite consultar o freio do grupo `sefaz-pe`. Estado
indeterminado bloqueia o relogin. Cenários simulados, sem nova navegação na origem ou gasto.

- **21h25 a 21h27, BRT.** Primeira tentativa pelo caminho completo (provider com `pedido_id` UUID e
  `responsavel_api_id`, atendente 3033 na release `083833e5`, Chrome do SP `:9346`). O SP estava
  com a sessão expirada (`sessao_valida: false`), então o PE relogou no grupo `sefaz-pe`: 2 rodadas,
  R$ 0,04, "Login Único aceitou". O perfil antigo do SP passou onde o perfil temporário dos smokes
  da tarde não passava. Em seguida o robô parou em `CONSENTIMENTO_DIVERGENTE`, sem clicar: a tela
  do gov.br traz a linha "Serviço: e-Fisco - Sefaz PE" e o filtro só aceitava "e-Fisco - Sefaz PE".
  Nada emitido; o provider devolveu `fatal` sem cobrança. Filtro corrigido para aceitar o prefixo
  "Serviço:".
- **cerca de 22h, BRT.** Duas tentativas pelo caminho completo na release `e7d8c8a8` (filtro do
  consentimento corrigido), sem relogin e sem gasto. As duas terminaram em `FORMULARIO_PE_INDISPONIVEL`
  depois dos 45 s de espera. Na hora a culpa foi posta na carga do servidor (load perto de 99); a
  medição de 16/12 mostrou a causa real, abaixo.

### 16/12/2026: volta em branco depois de Autorizar

- **08h50 a 08h52, BRT.** Caminho completo no CNPJ da casa, release `e7d8c8a8`, carga normal. O PE
  relogou no grupo `sefaz-pe`: 2 rodadas, R$ 0,04, "Login Único aceitou". Depois de 45 s sem chegar
  ao formulário, o atendente devolveu `RELOGIN_PE_SEM_RETORNO_AO_FORMULARIO`; o provider respondeu
  `fatal` sem cobrança. Total dos relogins de PE pelo caminho completo: R$ 0,08.
- **08h55 a 08h57, BRT.** Leitura sem emissão, numa aba do Chrome do SP. "Login com gov.br" foi direto
  ao consentimento, sem novo login. Depois do clique em Autorizar, o gov.br devolveu
  `/portalsefaz/lowcode/form/frm_psfz_home/default`, que ficou em branco por 40 s, e `lerEntradaPe`
  não reconhecia esse caminho. O endereço direto do formulário mostrou o botão Pesquisar com a sessão
  ativa. Correção: esse retorno conta como `PORTAL_AUTENTICADO`, e o robô abre o formulário. Sem
  Pesquisar, sem PDF, R$ 0.
- **21h05 a 21h07, BRT.** Caminho completo no CNPJ da casa, release `8e0c3469` (com #480 e #481).
  Relogin no grupo `sefaz-pe`: 2 rodadas, R$ 0,04, "Login Único aceitou". Depois, 45 s sem
  formulário: `RELOGIN_PE_SEM_RETORNO_AO_FORMULARIO`, agora gravado no registro do pedido e no log
  `sefaz_pe.sem_pdf`. Sem emissão, sem cobrança. Total dos relogins de PE pelo caminho completo: R$ 0,12.
- **21h10 a 21h12, BRT.** Leitura sem emissão, gov.br vivo: o formulário abre direto, e
  Login → Autorizar → `/portalsefaz/` em branco → formulário funciona em 2 s. A falha fica, então,
  no caminho com sessão do portal vencida: o retorno em branco é onde o portal cria a sessão, e sair
  dele na hora devolve a home com "Login com gov.br", que o robô só clicava uma vez. Correção: esperar
  4 s no retorno, repetir a entrada até 3 vezes e registrar no journal `PE_SEM_FORMULARIO` com o
  último estado e o endereço, se ainda assim faltar o formulário. R$ 0.
- **21h11 a 21h12, BRT.** Caminho completo com gov.br e portal vivos, release `8e0c3469`, sem relogin
  (R$ 0). O robô chegou ao formulário, pesquisou e clicou em Prosseguir depois da verificação, mas
  não captou resposta em 60 s: `RESULTADO_INDETERMINADO_SEM_REPETICAO`. Não se sabe se o pedido saiu.
- **21h13 a 21h14, BRT.** Script de referência de 15/12 com registro de rede, no CNPJ da casa. A
  verificação da Cloudflare ficou em "Verificando..." por 40 s e Prosseguir não habilitou; nenhum
  POST de emissão. Sem PDF, R$ 0. Paramos de insistir na noite. Correção: trazer a aba para a frente
  (o Chrome é compartilhado com as abas do SP) antes da verificação e do clique, esperar 120 s pela
  resposta e separar `PROSSEGUIR_SEM_ENVIO` (pedido não saiu) de `RESULTADO_INDETERMINADO_SEM_REPETICAO`.
  As fotos de antes e depois devem ser da tela `:95` (onde roda o Chrome `:9346`), não da `:99`.

### 17/12/2026: login devolvido ao SIDEB de SP

- **12h38 a 12h41, BRT.** Release `1a83318e` (#501), reiniciada em horário de SP com OK do Felipe.
  Caminho completo no CNPJ da casa. Relogin no grupo `sefaz-pe`: 2 rodadas, R$ 0,04, "Login Único
  aceitou". O journal novo (`PE_SEM_FORMULARIO`) mostrou a causa: o login feito na aba do PE devolveu
  a cadeia ao SIDEB de SP (`www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND`), porque o
  Chrome e a sessão gov.br são do SP. A aba ficou fora do portal e o robô esperou até
  `RELOGIN_PE_SEM_RETORNO_AO_FORMULARIO`. Sem emissão, sem cobrança. O script de prova no worker-1
  morreu no meio (reinício dos workers por outra sessão); o resultado veio do registro do pedido.
  Correção: página fora do portal e do gov.br vira `FORA_DO_PORTAL`, e o robô volta ao portal e entra
  de novo (até 2 vezes). Total dos relogins de PE pelo caminho completo: R$ 0,16.
- **12h43 a 12h45, BRT.** Caminho completo com gov.br vivo (sem relogin, R$ 0). O robô chegou ao
  formulário, passou a verificação e clicou em Prosseguir, mas devolveu `PROSSEGUIR_SEM_ENVIO` (#501).
- **12h45 a 12h46, BRT.** Script de referência com registro de XHR, `fetch` e cliques, no CNPJ da casa,
  R$ 0. Verificação em 8 s, Prosseguir clicado, `POST /lowcode/faas/run/IntegracaoSefazCertidao`
  HTTP 200 com `base64PDF`, `listIrregularidades: []` e protocolo. **PDF real**: Certidão de
  Regularidade Fiscal nº 2026.000022873082-19, emitida em 17/12/2026 12h46, situação REGULAR (lida como
  `NEGATIVA` pelo robô e pelo `CertidaoPeDocumento`), válida até 16/03/2027, com a ressalva de
  licitação condicional a contribuinte localizado em PE; 70.453 bytes, SHA-256
  `74bdb564c8f939604ec4370c31b7a818a0d20536f2b4efca1cf2719b3f56040c`. A causa da falha do robô
  apareceu no corpo: o portal manda `{params: {execute, input_token}, data: {tp, nuDoc, tokenBso}}`, e o
  observador só aceitava `execute` na raiz, então o pedido saía e a resposta era ignorada (vale
  também para 16/12 21h11 e 17/12 12h43, que provavelmente emitiram na origem sem captura). Correção
  no mesmo PR. Este PDF não abre o gate: falta a emissão pelo caminho completo do sistema.
- **12h49 a 12h50, BRT.** Release `18942d76` (#504), reiniciada em horário de SP com OK do Felipe.
  Caminho completo, gov.br vivo, R$ 0. O robô fez o caminho inteiro em 27 s e captou a resposta, mas
  a origem respondeu erro: `ORIGEM_INDISPONIVEL`, 4 min depois da emissão pelo script.
- **13h22, BRT. EMISSÃO PELO CAMINHO COMPLETO.** Provider `sefaz_pe_regularidade` pelo
  `ProviderResolver`, com `pedido_id` UUID e `responsavel_api_id`, atendente `rpa:3033` na release
  `18942d76`, CNPJ da casa, sem relogin, R$ 0, 29,6 s. Certidão de Regularidade Fiscal
  nº **2026.000022873482-53**, protocolo `202600002287348253`, emitida em 17/12/2026, situação REGULAR
  (`Negativa` no bloco), válida até **16/03/2027** (data do PDF, `validade_calculada: false`), sem
  irregularidades, ressalva de licitação condicional a contribuinte localizado em PE. SHA-256
  `110d480d33f089093d7af2ad7a8b4b4d8ab1f470979d04b2e4a52e8c8d2731c5`, arquivado em
  `comprovantes/1/2026/12/`. Registro do pedido `CONCLUIDO`. Em seguida, `RPA_SEFAZ_PE_BASE_URL`
  passou de `http://rpa:3018` para `http://rpa:3033` (backup `/root/env-20261217-antes-pe`),
  `config:cache` em 15 contêineres e os 11 workers com PID novo. Gate aberto neste commit.

### 21/12/2026: relogin e emissão no mesmo pedido

- **13h11 a 13h13, BRT.** Primeira prova do caminho completo com a sessão gov.br vencida (quatro dias
  sem pedido de PE), gate aberto, release `18942d76`, CNPJ da casa. O robô relogou no grupo `sefaz-pe`
  (2 rodadas, R$ 0,04, "Login Único aceitou"), voltou ao portal, autorizou, abriu o formulário e
  emitiu no mesmo pedido, em 129,7 s. Certidão de Regularidade Fiscal nº **2026.000023011346-85**,
  emitida em 21/12/2026, situação REGULAR (`Negativa` no bloco), válida até **20/03/2027**, ressalva de
  licitação condicional a contribuinte localizado em PE, SHA-256
  `923662ece586f429d6f40dcacf2ece0c514efe6abec29118317893403eee914d`. Registro do pedido `CONCLUIDO`.
  Até aqui não houve pedido real de cliente para PE desde a abertura em 17/12.
