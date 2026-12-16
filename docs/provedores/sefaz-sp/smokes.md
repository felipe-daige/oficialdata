---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [provedor, evidencias, sefaz-sp]
---

# SEFAZ-SP — ledger append-only

[Contrato e estado](README.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-18 — CND-SP / Hidratop fora da janela, teste autorizado

- Autorização: pedido expresso do usuário para consultar agora usando a Hidratop.
- Alvo: HIDRATOP COMERCIO DE PECAS E SERVICOS HIDRAULICOS LTDA, CNPJ `97551165000193`.
  Cadastro local tem UF `MS`; consulta deliberadamente dirigida a `SP` para testar esse portal,
  sem alterar o cadastro ou afirmar que SP é seu domicílio.
- Execução única às 17h33 BRT (domingo): `InfoSimplesProvider::consultar`, slug
  `sefaz/sp/certidao-debitos`, parâmetros da `CndEstadualFonte`, respeitando throttle.
  Sem passar pelo gate local de horário; sem mudar configuração global, criar lote ou debitar
  saldo de cliente. Sem retry.
- Resultado: `code=615`, `status=retry`, `data_count=0`, `header.billable=false`,
  `header.price="0.0"`. Mensagem: API temporariamente pausada; motivo provável informado pelo
  provedor é instabilidade na origem. Não houve certidão.
- Evidência privada: `assets-privados/smokes/2026-10-18-sefaz-sp-hidratop/resposta.json`,
  sem token ou parâmetros de autenticação.
- Limite: prova indisponibilidade do caminho comercial naquele instante; não prova tentativa
  de emissão na origem, causa por horário, funcionamento 24h ou compatibilidade com SIDEB.
  Custo de provedor R$ 0,00; nenhum solver utilizado.

## 31/10/2026 — descoberta Chromium, sem emissão

- Chrome153, nó RPA CJF existente: home SIDEB HTTP200, menu/Blazor e aviso de janela
  dias úteis06h–21h medidos. Sábado~18hBRT: não é teste dentro do atendimento.
- Aba própria no Chrome90 do principal, perfil `govbr-recuperacao`: `EmitirECND`
  chegou ao login gov.br; aba de sondagem encerrada, demais abas preservadas.
- Nenhum CPF/CNPJ enviado, login/2FA/consentimento automatizado, captcha resolvido,
  emissão ou custo externo. Não há número, PDF, desfecho ou tempo de emissão homologados.
- Capturas sanitizadas: `assets-privados/cnd-estadual-descoberta-20261031/`, manifesto SHA256.
  Não guardar querystrings OIDC, CSRF, cookies ou credenciais no Git.
- Dependência concreta: login humano e medição na janela de atendimento. Não é inviabilidade.

## 31/10/2026 — acesso humano preparado, sem autenticação comprovada

- Usuário pediu preparação VNC e orientação; acesso autenticado temporário por30min no display90
  do perfil`govbr-recuperacao`, somente rede Docker e túnel SSH, sem publicar porta/firewall.
- Nenhum Chrome/perfil reiniciado ou copiado; não automatizar login/2FA/consentimento. SP ainda
  exige janela útil; formulário autenticado/ato não foram medidos. Credencial não entra neste ledger.

## 01/11/2026 — SIDEB público no Chrome humano consentido

- Às05:48:04BRT (domingo), GET da home SIDEB em aba própria do Chrome humano preservado,
  mesmo nó RPA: HTTP200, visitante, menu e aviso **dias úteis06h–21h, horário de Brasília**.
  Fora da janela; não é prova de disponibilidade de emissão ou falha de autenticação.
- Sem entrar no login, informar alvo, acessar pendências ou emitir. CustoR$0; nenhum gate,
  preço, cota, chave comercial ou fallback alterado. Login humano e formulário na janela útil
  continuam pendentes, sem descartar essa frente ao registrar a dependência PE.
- Prova sanitizada no diretório privado`assets-privados/govbr-erl-20261101/`,
  `consentida-inspecao-*.json` com instante08:48:04UTC, manifestoSHA256. Sem cookies/tokens.

## 01/11/2026 — entrada exata do catálogo, 22:24BRT, sem emissão

- Usuário enviou`https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND`.
  Página pública InfoSimples`/consultas/sefaz-sp-certidao-debitos/` conferida por GET,HTTP200:
  fonte consultada aponta exatamente essa URL e informa dias úteis06h–21h. Slug usado no
  código e catálogo local:`sefaz/sp/certidao-debitos`. Sem chamada à API paga ou token.
- Um GET do endereço exato em **nova aba** do Chrome1943430/display95/perfil humano preservado:
  tela de identificação gov.br, domínio`sso.acesso.gov.br` por OCR/visual, CPF vazio e opção QR,
  sem erro visível. Caminho OCR`login2` não tratado como exato sem DOM; status HTTP não medido.
  Solicitação nativa de localização visível, não respondida pelo agente. Nenhum login, CPF,
  captcha, consentimento, alvo ou emissão automatizado. Abas/perfil PE mantidos.
- Domingo22:24, fora da janela publicada; não prova emissão fora dela, falha por horário ou
  impossibilidade de autenticar. Descoberta/login humano podem avançar sem presumir emissão.
- VNC5907 reaberto até22:55:21BRT, mesma credencial/IP autorizado/32, encerramento automático
  somente do acesso/regras próprias. Perfil/Chrome sem reinício. Operador orientado a login
  humano e parar no SIDEB/erro, antes de emissão; nenhuma repetição automática.
- Provas privadas:`assets-privados/sefaz-sp-20261101/`, screenshot sem barra de URL,
  metadata sanitizada e manifestoSHA256. CustoR$0, gates/preço/cota/chave/abertura conjunta intactos.

## 01/11/2026 — QR humano confirmado, retorno SIDEB com HTTP500

- Operador confirmou: imediatamente antes do erro, escaneou o QR e confirmou o acesso no
  aplicativo gov.br. Não foi automação de login/2FA/consentimento pelo agente.
- Às22:28–22:29BRT, Chrome mostrou “Esta página não está funcionando”, domínio
  `www4.fazenda.sp.gov.br`, mensagem de que não consegue atender à solicitação e
  `HTTP ERROR 500`. Caminho da barra por OCR: `/SIDEB/CertidaoNegativaDebitos/signin-wsfed`;
  domínio confirmado visualmente, query e fragmento descartados antes do registro.
  Status é o exibido pelo Chrome; headers/corpo de resposta e redirects não coletados.
- Preservada a aba do erro, um GET da home SIDEB em outra aba do mesmo Chrome terminou
  no mesmo caminho por OCR e mesma tela HTTP500, observado às22:29:48BRT. Nenhum novo login
  humano, refresh ou reenvio direto do callback. Chrome/perfil/cookies preservados.
- Comparação independente às22:32:42BRT: um GET público da home, sem credenciais/sessão
  do Chrome, respondeu HTTP200 e publicou dias úteis06h–21h Brasília. Não mede emissão.
- Conclusão limitada: falha observada no retorno ao SIDEB após aprovação no aplicativo,
  antes do formulário; não comprova sessão SIDEB válida, causa por horário ou bloqueio por
  automação. Domingo fora da janela; não é teste de atendimento útil ou inviabilidade.
- Retomada: entrada regular em dia útil06h–21h, mesmo perfil, sem replay do callback ou
  login em loop. Se persistir nessa condição, preparar relato sanitizado ao suporte SIDEB;
  dependência de intervenção do órgão ainda não comprovada. Emissão exigirá ato específico.
- Evidências privadas:`assets-privados/sefaz-sp-20261101/retorno-signin-wsfed-500-2228.{png,json}`,
  `home-apos-500-2229.{png,json}`, `home-publica-comparacao-500.json` e manifestoSHA256.
  A metadata inicial registra confirmação humana ainda pendente; a posterior inclui a resposta
  do operador, preservando a sequência. Sem tokens/cookies/credenciais nos artefatos.
- Emissões0; custo externoR$0; gates, chave, preço, cota, ausência de fallback pago e abertura
  conjunta preservados. Não há contrato de formulário ou retorno suficiente para provider SP.

## 01/11/2026 — diagnóstico adicional alcança emissor autenticado, sem emissão

- Pedido do operador: testar SP antes de esperar pela janela útil. Quatro rotas conhecidas
  sondadas anonimamente por GET: home e `/Validacao`200; `/Login` e `/EmitirECND` redirecionam
  pelo `www.identityprd.fazenda.sp.gov.br` até `idp.sp.gov.br`. Primeira coleta parou nesse
  domínio por allowlist; o302 final não era falha do órgão. Sessões HTTP transitórias,
  sem cookies do Chrome humano. Três scripts públicos200, auxiliares de UI/logout/expiração;
  nenhuma regra neles prova ausência de controle de horário no servidor. FAQ público200,
  sem trecho pertinente extraído; sem conclusão adicional por essa leitura.
- Cadeia anônima completa por urllib terminou431 no broker gov.br do IDP. **Não reproduziu
  em Chrome153 descartável**: mesma entrada chegou ao login gov.br, HTTP200, CPF vazio,
  sem500/431/ERL. Browser isolado só permitiu GET/HEAD, bloqueando POSTs de configuração
  hCaptcha; não é teste de captcha ou autenticação completa. O431 não foi atribuído ao Chrome
  humano nem à causa do500. Perfil descartável separado, sem copiar ou reiniciar o humano.
- Às22:36BRT, `/Validacao` em nova aba do Chrome humano abriu formulário público, campo vazio,
  Visitante e aviso útil06h–21h. Sem clicar Validar/Reemitir; status HTTP não coletado nessa aba.
- Operador clicou **Permitir** na inspeção nativa. Às22:40:55–22:40:56BRT, **uma entrada regular**
  por GET `/EmitirECND`, com captura sanitizada de rede, reconheceu a sessão SSO existente.
  Páginas do SSO executaram seus POSTs de autenticação, sem cliques de login/QR pelo agente:
  retorno por POST `/signin-wsfed` →302 →GET `/EmitirECND` →200. Duração1,131s entre primeiro
  request e resposta final; não inclui consentimento. Nome do operador e formulário autenticado
  visíveis. Não houve novo QR. O500 anterior não se repetiu; causa segue indeterminada.
- No formulário, seletor **CNPJ Base/CPF**. Um clique abriu opções, outro selecionou CNPJ Base:
  campo vazio, instrução para **8primeiros dígitos** e botão **Emitir** visualmente habilitado.
  Nenhum alvo digitado ou clique Emitir; não se testou validação, pedido, PDF ou reemissão.
  Não inferir funcionamento emissor fora do horário pela disponibilidade do formulário.
- Rede mostrou um cookie recusado na resposta do IDP por `NameValuePairExceedsMaxSize`, na
  navegação que **concluiu** autenticação. Sem nexo causal demonstrado com500 anterior; demais
  motivos de elegibilidade domínio/caminho não são falha por si. Nenhum cookie alterado.
  Registro contém só método, origem/caminho, nomes de campos de query, status, contagens e
  motivos de bloqueio; sem valores de query, tokens, cookies, headers completos ou corpos.
- Sanitizador local:5asserções aprovadas, incluindo segredos sentinela em query/cookies/POST,
  hosts estranhos e respostas sem documento conhecido. Inspetor desconectou após formulário,
  sem fechar abas, reiniciar Chrome ou reconectar automaticamente. Nova navegação não foi
  replay direto do callback. Nenhuma garantia de eliminação futura do500 ou TTL da sessão.
- Provas privadas:`assets-privados/sefaz-sp-20261101/diagnostico-publico/`, JSONs de rotas,
  recursos/FAQ, cadeia anônima, Chrome anônimo, rede humana consentida, screenshots sem barra
  de URL, resultado/limites e manifestoSHA256. Emissões0; custoR$0; invariantes comerciais intactos.
- Próximo teste emissor exige autorização própria: alvo/CNPJ base, um clique Emitir, custo,
  número de tentativas e ciência da janela, sem retry. Contrato do retorno, escopo/PDF,
  terceiros, TTL/concorrência e integração comercial SP ainda pendentes.

## 01/11/2026 — autorização ampliada e preparação do primeiro ato SP

- Operador autorizou: “autorizo em todos os UFs nem precisa me pedir”. Essa instrução
  substitui o pedido por emissão da entrada anterior para esta migração; limites de custo,
  gates fechados, ausência de fallback pago e proibição de loop continuam vigentes.
- Ato preparado: própria OficialData/F D D,CNPJ63.112.970/0001-07,base63112970; um clique
  Emitir no SIDEB autenticado, custo externo previstoR$0, sem solver/proxy pago ou retry.
  Chrome ainda exibia o formulário autenticado, campo vazio. Nenhum ato disparado na preparação.
- Usuário notou muitas abas: são diagnósticos preservados, não uma exigência de operação.
  Preparado inventário por domínio/caminho, sem tokens/valores de query. Limpeza restrita a
  erros500 SP e validação visitante vazia já documentados; emissor ativo, PE e outras sessões
  devem permanecer. Nenhuma aba fechada antes de conferir o inventário consentido.
- Inspetor único preparado com captura de PDF HTTP/Blob e marcador exclusivo antes do clique;
  `node --check` aprovado. Consentimento nativo do Chrome continua humano, não automatizado.
  VNC reaberto somente para IP autorizado/32, mesma credencial, prazo30min; Chrome e perfil
  sem restart/limpeza. Essa preparação não é prova de emissão ou teste positivo do capturador.
- Evidência privada:`assets-privados/sefaz-sp-20261101/preparacao-ato01/`, plano/script e
  manifestoSHA256. Emissões0 nesta preparação; autorização de emissão não abre gates.

## 01/11/2026 — primeiro clique Emitir SP, retorno ao login e efeito indeterminado

- Autorização ampla do operador registrada na entrada anterior; alvo própria OficialData/
  F D D,CNPJ63.112.970/0001-07,base63112970, custo externo previstoR$0, um clique, sem retry.
- Conexão de inspeção preparada terminou `CDP_INDISPONIVEL` às23:34:22BRT, sem inventário,
  contrato capturado, fechamento de abas ou ato. Operador informou Permitir posteriormente.
  Conferência X11 às23:46 encontrou emissor autenticado visível, campo vazio. Não houve
  reinício, limpeza de cookies ou novo login para essa leitura.
- Campo CNPJ Base preenchido por teclado nativo; captura visual confirmou exatamente63112970.
  Marcador exclusivo no host às23:48:02BRT, outro no RPA antes do clique. Um clique em Emitir
  enviado por X11, sem repetição. Esse clique não é contagem de requests ou prova de emissão.
- Leitura seguinte às23:48:14BRT: domínio`sso.acesso.gov.br`, tela login com CPF vazio e opção
  QR; solicitação de localização não respondida pelo agente. Não houve PDF, número ou confirmação
  capturados. Não afirmar pedido criado nem ausência dele; status HTTP/cadeia/evento Blazor
  não coletados no ato. Captura visual preservada; nenhum token/cookie exportado.
- Resultado **indeterminado**, dependência de login humano observada. Tela anterior autenticada
  não provou sessão válida no momento da operação; causa,TTL e ponto de efeito desconhecidos.
  Domingo23:48, fora da janela publicada; isso não prova que horário causou o redirecionamento.
- Retomada: humano autentica por QR, sem clicar Emitir; conector já provado foi preparado
  para observar o retorno e conferir **Minhas Solicitações** antes de considerar novo ato.
  Nenhum retry automático; custo externo conhecidoR$0, sem solver/proxy/API paga/gate.
- Abas extras ainda preservadas: limpeza seletiva preparada, mas não executada sem inventário.
  Emissor ativo/PE/outras sessões não serão fechados por mera contagem de abas.
- Prova privada:`assets-privados/sefaz-sp-20261101/ato01/`,preflight.png,ato-iniciado.json,
  retorno-login.png,resultado.json e manifestoSHA256. Contagem: **1clique**, emissão/documento
  não comprovados. Não há contrato de retorno suficiente para provider comercial SP.

## 02/11/2026 — refresh relatado, CapsLock medido e perfil SP exclusivo preparado

- Operador permitiu inspeção e relatou refresh antes de entrar no gov.br. Às01:03BRT,
  conector ativo e tela atual de Validação/Reemissão como Visitante, campo vazio. Não prova
  sessão SIDEB reconhecida nessa aba nem que refresh causou falha. Inventário inicial11abas.
- Uma entrada regular na mesma aba às01:04 mostrou IDPSP “Cookie not found. Please make
  sure cookies are enabled in your browser.”. Mensagem transitória observada visualmente,
  screenshot dessa etapa não preservada. Leitura posterior mostrou callback canônico
  `www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/signin-wsfed`,HTTP ERROR500 visual.
  Sem novo login/captcha/consentimento automatizado, refresh ou replay direto do callback.
- Diagnóstico próprio: auxiliar de digitação X11 ignorava CapsLock. QueryPointer mostrou
  CapsLock ligado e Shift/Ctrl/Alt soltos. DOM leu caminho exato
  `/sideb/cERTIDAOnEGATIVAdEBITOS/vALIDACAO`, não mero OCR. Preferências consultadas sem
  regra explícita de bloqueio de cookies; não é prova de habilitação efetiva por request.
- SQLite do perfil vivo aberto **somente leitura**, consulta agrupada de domínio/path/flags/
  contagem/tamanho cifrado, sem SELECT de valores ou nomes completos e sem cópia do banco.
  Cookies autenticação SP no path canônico; também há sessão/cookies em paths invertidos.
  Isso sustenta hipótese de incompatibilidade de path, não diagnóstico final do500. A
  [RFC6265§5.1.4](https://www.rfc-editor.org/rfc/rfc6265#section-5.1.4) define comparação por
  identidade/prefixo de path; diferenças de caixa não são equivalentes nesse algoritmo.
- Auxiliar corrigido: respeita LockMask e rejeita outros modificadores humanos ativos antes
  de digitar;104casos ASCII com CapsLock ligado/desligado aprovados. Uma entrada regular
  pela home após correção ainda terminou500. Portanto CapsLock não está provado como causa
  suficiente nem única. Auxiliar antigo não deve ser reutilizado para URLs autenticadas.
- Inventário passou11→4abas durante a rodada. O agente não enviou comando de limpeza;
  autoria da mudança não determinada. PE, inspeção e duas abas SP restantes observadas.
- Comparação preparada às01:14BRT: novo Chrome normal em perfil persistente **exclusivo SP**,
  `/estado/chromes/sefaz-sp-isolado-20261102/perfil`, mesmo RPA/display95. Perfil antigo/PE
  preservados, sem copiar sessão ou reiniciar navegador anterior. Inspeção própria do novo
  perfil definida no lançamento, listener127.0.0.1:9346 validado, sem publicação CDP externa.
  Uma entrada canônica via CDP chegou a `sso.acesso.gov.br/login`,CPF vazio e opção QR;
 1aba. Tamanho da janela ajustado para VNC; login solicitado ao humano, sem clicar Emitir.
- Limites: comparação pós-login ainda pendente; não prova causa/solução, disponibilidade
  fora da janela ou escala. Depois de autenticar, conferir Minhas Solicitações antes de
  considerar outro ato; primeiro clique anterior continua indeterminado. Emissões novas0,
  custoR$0, gates/chave/preço/cota/fallback/decisão conjunta preservados.
- Provas privadas:`assets-privados/sefaz-sp-20261102/`,inventários antes/depois, path DOM,
  screenshot inicial Visitante e posterior500, metadados agrupados, auxiliar corrigido,
  resumo/limites e manifestoSHA256. Sem tokens/cookies/credenciais exportados.

## 02/11/2026 — perfil exclusivo autenticado, ato02 com original e validação existente

- Operador confirmou QR na janela exclusiva. Retorno observado01:16:54–01:16:56BRT:
  broker gov.br/IDPSP e bridges SSO completos, POST signin-wsfed302 e GET EmitirECND200,
  autenticado. Uma aba no perfil exclusivo; anterior/PE intactos. Não prova solução definitiva
  do perfil anterior, causa do500 ou TTL/concorrência.
- **Minhas Solicitações** em `/Solicitacoes/MinhasSolicitacoes`: filtros de tributos e status
  administrativos, todos selecionados, campo vazio, “Nenhum resultado encontrado”. Não é
  prova de que o primeiro clique não emitiu; lista de emissão/dedup não demonstrada.
- Contrato DOM/JS conferido: POST tradicional em `/EmitirECND`,formEmitir,campos
  tipoDocumento/cnpjBase/cpf/numeroDocumento/antiforgery; JS copia base ao campo oculto e
  valida8caracteres. Select CNPJ/CPF, inputcnpjBase maxlength8. Assets Blazor no layout não
  fazem do submit um evento Blazor. Nenhum token/valor antiforgery exportado.
- Sob autorização ampla vigente, novo ato controlado para própria OficialData/F D D,
  CNPJ63.112.970/0001-07/base63112970: **um clique Emitir** com marcador exclusivo. Resultado
 01:24:10BRT: `/EmitirECND/CertidaoEmitida`,sucesso para a base. Sem repetição automática.
- Expandir “ver mais informações” revelou “Baixar eCND”. **Um clique Baixar** no mesmo
  resultado, sem novo Emitir: GET `/EmitirECND/BaixarCertidao`,parâmetros públicos de contrato
  numeroDocumento/tipoCertidao/dataEmissao/idConsultaPGE. Identificador PGE não exportado.
  Original capturado antes do visualizador por resposta HTTP; Blob/download tinham guardas
  adicionais. Preparação do capturador entre as etapas não é latência do órgão.
- PDF1.7,1página,228.730bytes,SHA256
  `47ccb5f450ba25838bb51d10ed1bad6b4977c45ec774943bb4caab7abb88cea6`.
  **CERTIDÃO NEGATIVA**,nº**8843B540B02C7**,CNPJ base63.112.970; escopo SFP/PGE, tributos
  estaduais e dívida ativa, matriz/filiais. Prazo literal90dias, sem inventar data de vencimento.
- **Divergência:** tela/linkdataEmissao=`02/11/2026 01:24:10`; PDF=`11/02/2026 01:24:10`.
  Metadata de criação do arquivo02/11/2026 01:27:13. Não normalizar automaticamente como
  dd/MM, trocar formato por suposição ou modificar o original. Interpretação necessita
  contexto/guarda explícita; essa amostra não homologa formato em outras datas.
- Uma validação da certidão existente: NumeroCertidao8843B540B02C7, POST
  `/Validacao/ValidarOuReemitir` com antiforgery do browser. HTTP200 e mesma tela de sucesso
  para base63112970, pesquisa02/11/2026 01:27:13. Nenhum novo clique Baixar após validar.
  Reconheceu o número, mas não exibiu vencimento nem resolveu a divergência do PDF.
- Horário01:24–01:30BRT fora do aviso útil06h–21h; sucesso real dessa emissão não prova24/7.
  Custo conhecidoR$0, sem solver/proxy/API paga, gates/chave/preço/cota/fallback/abertura
  conjunta intactos. Primeiro ato permanece indeterminado; terceiros/CPF/CPEN não medidos.
- Provas privadas:`assets-privados/sefaz-sp-20261102/ato02/`,original PDF/texto,resultado,
  marcadores,contratos/eventos sanitizados,resumo e manifesto; validação em
  `validacao-8843B540B02C7/`. Evidências de login/cookies permanecem no diretório pai.

## 02/11/2026 — integração/adapter e guarda de datas, validação offline

- Sem outra emissão: original8843B540B02C7 usado como fixture imutável. Parser não interpreta
  o PDF isoladamente: exige base do link igual ao alvo/PDF e igualdade do instante ao ler
  dataEmissao do link como dd/MM e a impressão como MM/dd. Para esta amostra normaliza
  2026-11-02, calcula2027-01-31 pelo prazo literal90dias, marca validade_calculada e preserva
  ambos os valores/formato/ressalva. A validação anterior não é usada como prova de vencimento.
  Contexto ausente, base divergente, data impossível ou diferença de segundo são recusados.
- Provider/fonte/resolvers/RpaClient/smoke preparados, chave/preço/cota inalterados. Gate
  cnd_estadual_direta_sp comentado e baseURL default vazia. Provider só aceita CNPJ próprio
  medido e PDF/hash/escopo negativo; não inventa CPF/CPEN/terceiros, restrições ou débito.
- Adapter/ponte no servidor/fila existentes: preparar conecta Chrome já iniciado no perfil
  exclusivo; consulta não lança navegador, conecta, reloga ou tenta solver/proxy pago.
  Endpoint CDP só loopback, processo/porta/perfil conferidos, trava compartilhada no perfil.
  Marcador persistente bloqueia novo ato após ambiguidade inclusive em reconexão; uma aba
  própria por pedido, arquivada/fechada no sucesso, preservada na ambiguidade. Sem tocar PE.
- Testes PHP do SP:8/62 iniciais; regressão estaduais+card único167/675; depois apenas marca
  explícita de validade calculada, SP8/63. Conjuntos se sobrepõem; não somar contagens.
- Node22:8casos da ponte aprovados (config/loopback/perfil/privacidade/link/trava/concorrência/
  sucesso/ambiguidade). Chrome153 descartável e servidor local:2pilotos reais,1POST local e
 1GET local por cenário, original preservado/HTML recusado, **zero requests à origem**.
  Perfil humano e endpoint comercial não usados no piloto. Sintaxe e Pint11arquivos aprovados.
- Runtime: prévia Artisan SP **sem --confirmo** enviou nada; gateSPfalse,baseURL vazia;
  AP/PEfalse. Módulo SP ausente do serviço RPA em execução; nenhum deploy/restart de imagem,
  configuração comercial ou liberação. Chromes1943430 e2193895/perfis anteriores e exclusivo
  preservados. Falta implantação, TTL/retomada, outros alvos/desfechos/amostras, abertura conjunta.


## 02/11/2026 — atendente implantado e sondagem GET pede humano

- Processo estadual separado em release privada no mesmo nó RPA,porta interna3018 com
  token/fila existentes;URL SP configurada no Laravel,gateSPfalse. Imagem/container,servidor
  antigo3000 e Chromes não reiniciados. Módulo implantado na release,não em`/app/src`.
- Preparar conectou ao Chrome exclusivo existente PID2193895/perfil/porta9346 conferidos.
  Às11:47:44BRT,POST administrativo`/sefaz-sp/sondar` fez um GET do formulário em aba
  própria e a fechou: **AGUARDANDO_HUMANO**,login gov.br,sem500,sem emissão,**1.159ms**.
  Intervalo desde login01:16 não mede TTL exato ou ociosidade contínua;comprova somente a
  necessidade atual de intervenção humana. Não conclui inviabilidade ou causa por horário.
- Restart só do atendente às11:51:HTTP200/novo processo;Chrome2193895 e1943430 com mesmo
  início. Preparar reconectou ao perfil,sem login automático. Não é prova de sessão válida.
- VNC temporário e entrada regular de login preparados,sem clicar QR/consentimento/Emitir
  pelo agente. Renovação humana pendente;autorização ampla não permite automatizar login.
-14testes Node22 (5HTTP+9ponteSP) passaram:sonda não cria marcador nem chama capturador,
  token inválido/query/corpo excessivo recusados. Custo novoSP R$0,nenhuma nova emissão.
- Provas:`assets-privados/sefaz-estaduais-implantacao-20261102/`,implantação,manifesto de
  release,sondagem,identidades/restart e runtime. Gate/baseURL são conceitos distintos:base
  agora aponta ao atendente;venda continua fechada.

## 02/11/2026 — QR autorizado no app, acompanhamento do browser interrompido

- Operador relatou confirmação no app sem avanço do navegador. Às12:00BRT,tela em
  `sso.acesso.gov.br/login`,modalQR aberto,semERL/500 visível. QR não foi arquivado/exportado;
  nenhum refresh ou repetição foi acionado antes de diagnosticar.
- Observação passiva12:01:20–12:01:45,25s,zero requests novos do fluxo autorizado. DOM
  completo,visível,cookies habilitados,modal aberto;hcaptcha e widget carregados. Isso não
  homologa sucesso de captcha ou explica a resposta do servidor.
- Runtime devolveu **TypeError** lendo propriedade**status**,documento`/login`,linha869
  (índiceCDP). Estrutura do código QR extraída com todos os literais redigidos no browser:
  callback de erro lê `xhr.responseJSON.status` sem guarda antes de agendar nova consulta.
  Estado localcanceladofalse/intervalo5s,mas nenhuma consulta em25s;erro interrompe rotina.
- Limite:status/formato da resposta que originou a primeira exceção não foi capturado.
  Não atribuir à noite/TTL,IP,conta,QR inválido,captcha ou janela SIDEB sem prova. Não alterar
  callback/captcha/JavaScript do gov.br para contornar a falha.
- Evidências salvas;uma entrada regular nova no mesmo perfil,sem limpar cookies ou reiniciar,
  chegou à identificação comQR fechado. Observador começou **antes** da tentativa humana,
  só status/caminhos/formato/chaves e presença booleana de status/token;nenhum valor de
  token,CSRF,cookie,QR ou corpo bruto gravado. Operador orientado a uma tentativa e aguardar.
- Provas:`assets-privados/sefaz-estaduais-implantacao-20261102/qr-diagnostico/`,observação,
  estrutura redigida/erro e limites. EmissõesSP novas0,custoR$0,gates fechados. AP/PE e
  diagnóstico do primeiro ato indeterminado preservados.


## 02/11/2026 — renovação QR concluída e prova E2E SP implantada

- Na entrada regular nova,observador começou antes do QR humano. Registrou respostas de
  criação200JSON e acompanhamento401JSON;às12:08:50 uma consulta recebeu **403,text/html,
  nãoJSON**,semcampo status/token,e o browser lançou TypeError lendo status na linha869.
  Houve também resposta200JSON válida às12:08:55. Valores de tokens/CSRF/QR/cookies não
  gravados;somente status,mime,campos e presença booleana. Sem patch ou callbacks de login.
- Operador confirmou retorno ao SIDEB. Às12:10:16,emissorHTTP200 e DOM autenticado;isso
  recuperou o fluxo,preservando a causa do403 como desconhecida. Não prometer que não volta.
- Sonda do atendente às12:11:29:formulário autenticado,407ms,sem emissão. Sob autorização
  ampla vigente,plano/marcador exclusivo para própria OficialData/F D D,base63112970,um
  Emitir/um Baixar,R$0,sem retry. Artisan próprio passou porRpaClient/atendente/Chrome/parser.
- Resultado12:11:38BRT:sucesso200,**negativa B427F6B195C73**,original228.210bytes,**2,30s**.
  SHA256`d76a066801f9f0bf8312187fe5d2a31be669e386722dfb8e0d9ed3eac8937a2e`.
  EscopoSFP/PGE,matriz/filiais,sem ampliar CPF/terceiros/CPEN pela amostra própria.
- PDF imprime11/02/2026 12:11:37,link02/11/2026 12:11:37;guarda pareou base/instante,
  emissão normalizada02/11/2026 e validade calculada31/01/2027 pelo prazo literal90dias.
  Ambos os brutos/formato/ressalva evalidade_calculada=true preservados;PDF não modificado.
- Não é retry automático do primeiro ato indeterminado;este novo teste controlado validou
  a implantação sob autorização vigente. Sem solver/proxy/InfoSimples,lote ou saldo de cliente.
  GateSPfalse;latência única não homologa TTL/volume. Janela publicada não foi alterada.
- Provas:`assets-privados/sefaz-estaduais-implantacao-20261102/sp-ato01/`,plano/log Artisan,
  originalPDF/texto/resultado/manifesto;redeQR sanitizada em`qr-diagnostico/`.

## 02/11/2026 — expiração observada sem emissão

- Último formulário autenticado12:26:59; sonda GET13:22:29 retornou login gov.br/597ms,
  sem500, ato emissor ou novo login automático. Conexão técnica permaneceu existente.
- Intervalo55min31s entre observações não comprova TTL nominal; reentrada regular no mesmo
  perfil preparada para QR humano. Às13:35:56 ainda no `/login`, sem códigoERL, sem QR novo
  acionado pelo agente. Perfil e sessão preservados; VNC temporário restrito ao IP autorizado.
- Alvo terceiro autorizado pelo usuário identificado como44.230.464/0001-60, BRASIL SALOMAO
  E MATTHES ADVOCACIA; lista piloto fechada em código/testes. Ainda nenhum ato desse alvoSP.
- Monitor técnico passivo13:32–14:02 previsto, sem navegar/emitir/renovar. Provas privadas
  `assets-privados/sefaz-estaduais-reuso-20261102/`; externoR$0, gates intactos.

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

## 02/11/2026 — observação passiva concluída14:02:23

- Sete amostras entre13:32:22 e14:02:23,1800,656s, zero navegação/emissão/renovação.
  ConexãoSP presente em todas; PE alternou conectado/aguardando consentimento/aguardando humano.
- Não prova autenticação de servidor/TTL ou reuso emissor. Ensaio limitado encerrado, supervisor
  ativo; não existe novo canário funcional24/7 homologado nesta rodada. CustoR$0, gates intactos.
- Originais de amostras/resultado e manifesto final em
  `assets-privados/sefaz-estaduais-reuso-20261102/`. Aguardando IP celular para VNC restrito;
  nenhuma nova tentativa CDP ou QR iniciada em loop para prolongar sessão.

## 02/11/2026 — recuperação humana, dois alvos e isolamento reais

-14:33:43BRT: usuário informou login; leitura da aba existente confirmou SIDEB/EmitirECND,
  autenticado/formulário, sem500/ERL, sem refresh/ato pela inspeção. Método humano não inferido.
- Própria: único POST14:35:42,3ECAB9ADDF48E,227596bytes,2,58sLaravel/R$0;
  SHA256`f1dd9b7db3ca7520fe7c68bf4c00149d68f98a0fe38c8c476018bc2ab7f30841`.
- Brasil Salomão: único POST14:37:15,83234F183084B,229273bytes,2,60s/R$0;
  SHA256`b05967a5322554030abdcd534e453a5075ead7bc61697ef74e20afbe5083237c`.
- Mesma ponte/sessão e abas próprias distintas; CNPJ base/escopo matriz-filiais SFP/PGE, data
  brutaMM/dd pareada à origemdd/MM e prazo90dias conferidos; validade calculada31/01/2027.
  PDF não imprime razão social nem CNPJ14completo. Sem CPEN/CPF/outros alvos/volume homologados.
- Replay de ID concluído e conflito de CNPJ recusados antes de fila;3diretórios antes/depois,
  sem PDF no retorno. Medição17:16:46 voltou ao login/1188ms, sem500; intervalo desde14:37:15
  não é TTL nominal. Recuperação após nova autenticação comprovada, sem loop/keep-alive emissor.
- Planos/logs/originais/marcadores/replay em`assets-privados/sefaz-estaduais-reuso-20261102/`.
  Fonte/preço/cota/fallback/abertura conjunta preservados, gate fechado.

## 02/11/2026 — recuperação após login semQR e nova operação19h18

- Entrada18:59 voltou ao gov.br/992ms,zero emissão. Operador concluiu loginCPF/senha semQR
  e relatou500;inspeção19:13:48 confirmou retorno
  `www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/signin-wsfed`,HTTP500.
  Histórico gov.br→SSO estadual registrado somente com domínio/caminho,sem queries/tokens/cookies.
- Primeira sonda regular pós500 indeterminada/1001ms. Reentrada observada19:17 percorreu
  SSO e terminouEmitirECND200/formulário/Sair,sem credenciais ou login humano novos.
  Causa500 aberta. CatálogoInfoSimples publica exatamenteEmitirECND, não outro portal.
- Novo ato próprio19:18:10:umPOST e umdownload,2,974sLaravel/R$0,
  **C283221B19508**,228170bytes,original arquivado porwww-data,
  SHA256`11305df3c2298946105efc65aedf7f20142fd39d1dafac7cfdaabfa03ede5c3e`.
  Base63112970/SFP-PGE/matriz-filiais/datas pareadas/prazo90dias conferidos;validade calculada
  31/01/2027. Não usou emissão para manter sessão. Perfil/ponte preservados.
- Quatro autenticações humanas neste histórico01:16/12:10/14:33/19h13; não extrapolar taxa
  diária ouTTL. Preparo19:00:33→documento19:18:10=17min37s, inclui disponibilidade humana,
  não esforço ativo cronometrado. Dependência recorrente limita escala;volume não homologado.
- Provas privadas`assets-privados/sefaz-estaduais-pb-api-20261102/sp-*`;gate fechado.
  UUIDv5 dos jobsAPI AP/SP/PE ainda depende de manutenção3018;esta operação usouUUIDv4.

- Atualização19:31 —3018 recebeuUUIDv4/v5 e diagnósticoPE na release`ff588c6b-ec61fc992217`;
  mesmos Chromes/PIDs/inícios,SP reconectado,PE conectado apósPermitir humano e formulário
  reconhecido sem emissão. WorkerAPI ocioso recarregado,sem afetar outros workers ou RPAs.

## 02/11/2026 — observação consolidada para CADDI,sem emissão

Monitor20:32:56.308–21:02:57.075BRT,7amostras a cada5min, conexãoSP existente em todas,
zero navegação/login/emissão/intervenção. Resultado não medeTTL/autenticação atual no
servidor. Monitor finito encerrado, supervisor técnico separado de canário funcional.
Quatro autenticações humanas confirmadas no período01:16–19:13 do dia02/11 (primeira+3
renovações); intervalos10h54/2h23/4h40 contêm lacunas, não sãoTTL ou taxa diária futura.
PermitirCDP contado separadamente. Recuperação anterior17min37 inclui espera pelo operador;
esforço ativo não cronometrado. Impede prometer operação autônoma contínua àCADDI.
Prova privada:`assets-privados/sefaz-estaduais-caddi-20261102/monitor-encerrado/`. Gate fechado.

## 02/11/2026,22h27 — entrada regular e sonda preparada

GET único emaba de diagnóstico noChrome dedicado,semnovo login,emissão ou refreshcallback:
302SIDEB→SSOestadual→gov.br/authorize200,sem500. Coleta encerrou durante transição,
não provando tela final delogin/expiração. Rodadafora da janela06h–21h de diasúteis,
semusar horário como diagnóstico causal. Aba própria fechada,perfil eabas humanas intactos.
GastoR$0. SondaDOMterminal/redirecionamento separada foi testada12Node e fica pronta para
manutenção3018,sem aplicar restart agora. Timer passivoSP/PE5min aplicado separadamente
semnavegação/login/emissão;não mede servidor/SLA. Provas no diretórioprivado da rodada.


### Leitura da aba antiga às22:52 e proteção da sonda

Inspeção visual mostrou o SIDEB com “Failed to resume the session. Please reload the page.”
sobre o formulário anterior. Mensagem de retomada da aplicação, sem prova isolada de
expiração do login gov.br. Nenhum refresh, novo login ou emissão nesta observação.
Quatro autenticações humanas no dia continuam a frequência observada, sem quinto login
confirmado ou duração de trabalho ativo cronometrada. Fora da janela publicada não é causa
fechada do erro; a medição dentro da janela continua necessária.

Patch pronto para manutenção passa a devolver `SESSAO_INTERROMPIDA` mesmo se o formulário
e “Sair” ainda existirem sob esse erro;12testes da sonda passam dentro da suíte estadual
72/72. Ainda não aplicado ao3018, que continua na release16dee0cb-a834f7617ce8.


## 03/11,03:57 — DOM atual, sem navegação ou emissão

LeituraCDP no Chrome dedicado preservado: quatro abasSIDEB, uma emCertidaoEmitida e três
noEmitirECND. As três têm formulário/Sair; nenhuma exibe500 ou avisoFailedtoresume nesta
leitura. Não fechar abas humanas ou apagar perfil. EsseDOM não confirma autenticação
atual no servidor e não apaga o erro visto anteriormente.

Nenhuma quinta autenticação confirmada. Quatro logins humanos registrados no dia02/11,
sem extrapolar frequência diária/TTL; tempo ativo do operador não foi cronometrado.
Às03:57 estamos fora da janela publicada dias úteis06h–21hBRT: não testar emissão/atribuir
indisponibilidade à janela com base nessa leitura. Próxima verificação funcional de recuperação
é entrada regular na janela, aguardando oSSO terminar, sem refresh de callback ou loop.
Patch de espera/classificação continua pronto para manutenção3018; restart desse atendente
pode exigir novo consentimentoPE, portanto preservar conexões enquanto não houver operador
para essa retomada. Arquitetura dedicadaSP já existe; escala autônoma não comprovada.
Evidência: `assets-privados/sefaz-estaduais-sequencia0347-20261103/`. Nenhum gasto externo, login ou documento novo.


## 03/11/2026,15h17 — sessão aferida no servidor sem emissão

POST interno apenas à sonda existente: ela abriu aba própria, fez um GET regularEmitirECND
e encerrou essa aba. Terça-feira15:17:21BRT, dentro da janela publicada06h–21h. Resultado
AGUARDANDO_HUMANO/login gov.br, sem formulário/Sair e sem500,3.000ms. Não se usou emissão
para testar sessão; nenhum refresh de callback, cookie limpo ou tentativa de login automática.
A necessidade atual de humano está medida; TTL nominal não foi obtido do intervalo ocioso.

Para a ação humana, outra entrada regular única deixou o login à frente no mesmo perfil.
VNC temporário/mesma senha, restrito ao IP autorizado170.245.25.114, fechamento agendado
15h47BRT. Login solicitado mas ainda não confirmado nesta observação; não contar como
quinta autenticação nem extrapolar quatro logins do dia02/11 para frequência diária.
SP/PE preservam PIDs/inícios originais conferidos15:26. R$0, zero emissão.
Próximo passo: após confirmação humana, nova verificação regular sem emitir para confirmar
a recuperação; patch3018 continua pronto, sem manutenção que rompa a conexãoPE.
Provas: `assets-privados/sefaz-estaduais-retomada1517-20261103/sp-servidor.json` e perfis.


## 03/11/2026,15h47–15h52 — captcha humano, erroSSO20 e recuperação sem emissão

Operador informou login realizado, captcha exigido e nenhuma solicitação de2FA. Registrar
como relato humano, sem inferir causa por navegador confiável ou ausência futura de2FA.
Inspeção atual15:47:31 encontrou, em foco,
`www.identityprd.fazenda.sp.gov.br/v003/Sefaz.Identity.STS.IDP_SP.SSO/LoginSSO.aspx`,
títuloErro/mensagem “Ocorreu um problema com a solicitação. Tente novamente mais tarde.
Problema (20) no acesso. Tente novamente.” Instante público da tela15:46:43.279.
Domínio/mensagem/etapa registrados; sem queries, tokens, cookies ou valores de campos.

Sem atualizar o retorno nem refazer login, uma entrada regular própria percorreuSSOestadual
e retornouSIDEB/EmitirECND200, formulário/Sair, sem500/erro20/sessão interrompida, às15:48:41.
Tempo4,362s; trocasPOST de autenticação nativas, nenhumPOST emissor. Perfil humano preservado.
Segunda entrada regular às15:49:35:HTTP200 em2,009s, sem outro login. O guarda dessa leitura
bloqueou umPOST não autenticador; Performance indicounegotiate sem sucesso. A captura não
correlacionourequestId, portanto não alegar certeza só desse registro. Não classificar o
formulário SSR sozinho como prontidão interativa nem a falha da sonda como falha da origem.

Corrigida apenas a leitura descartável da aba criada pela sonda, permitindo rotas exatas
Blazor e bloqueandoPOST emissor. Terceira entrada15:51:50 respondeu200 em2,599s: formulário
vazio/CSRF presente/Sair, negotiatePOST200 e canalBlazor GET/POST200, zero bloqueios, sem
avisoBlazor/erro de sessão visível. Nenhum handshakeWebSocket101 observado; não declarar
transporteWebSocket homologado. Aba regular à frente; aba de erro anterior preservada.

Total nesta rodada:3entradas regulares limitadas para verificar recuperação/reuso/corrigir
a captura, **zero emissão, download ou novo login** após a intervenção humana relatada.
R$0 externo; esforço ativo do humano não cronometrado. Uma intervenção em03/11, separada das
quatro autenticações de02/11. Isso não forneceTTL nominal ou promessa de autonomia contínua.
PerfisSP/PE mantêm PIDs/inícios originais; VNC fechou pelo timer previsto, sem necessidade
de reabertura ou novo consentimento. Nenhuma manutenção3018 aplicada; patch anterior continua
pronto e gates fechados. Provas: `assets-privados/sefaz-sp-recuperacao1547-20261103/`.

Selagem:12arquivos conferidos, manifestoSHA256
`1f293cef792f6c506818ffc35dc0510faaf825d2745f5239c326b1a8c91914bc`.
Verificação foi real e sem emissão; nenhuma mudança de código produtivo ou teste local foi
usada como substituto de prova funcional. Nenhum cookie/token exportado para essa trilha.


## 03/11/2026 — registro de retomada, sem nova sondagem ou emissão

Última evidência continua a recuperação15h48–15h52 e inicialização200 sem ato emissor;
`assets-privados/sefaz-sp-recuperacao1547-20261103/SHA256SUMS` conferido offline,11entradas.
A conta histórica de12arquivos inclui o manifesto. Nenhuma saúde/sessão foi revalidada.
Uma intervenção humana03/11 e quatro autenticações02/11 permanecem amostras separadas.

[README](README.md#retomada-para-sessão-nova--03112026) registra revisão offline do patch/
manutenção isolada como próxima ação, freio se houver disputa/ato/consentimento pendente e
intervenção humana somente quando realmente exigida. Patch preparado não foi implantado
nesta etapa. Preservar perfilSP, Chrome2193895/início80983903, PE1943430/início73636973,
3018/3019/3020/3000, reservas e VNC já encerrado. Não renovar login/callback ou emitir como
keep-alive. TTL/causas/2FA/esforço/escala continuam abertos. Zero nova operação/custo externo.


## 03/11/2026,16h23 — sonda e preservação, sem emissão

Patch preparado agora protege a sonda contra POST emissor/download, permite inicialização
Blazor/SSO já medida e classifica erro20/avisoBlazor.14testes locais passaram, incluindo
isolamento/reuso/concorrência/reserva indeterminada; não é implantação.3018 continua na
release16dee0cb-a834f7617ce8, sem restart/reconexãoPE nesta rodada.

Uma entrada regular pela fila existente respondeu, mas o coletor chamou `Response.status()`
em vez da propriedade e perdeu o resultado. Não atribuir essa falha à SEFAZ. Uma única nova
leitura corretiva, dentro da janela útil, retornou HTTP200/SONDAGEM_INDETERMINADA em1093ms
às16:23:28. DOM já aberto lido separadamente16:23:58: quatro formulários/Sair e uma aba
antigaerro20, sem erro de retomada/500 nessas leituras. Isso não recompõe a resposta anterior
nem prova autenticação atual/TTL; nenhum login exigido foi demonstrado, nenhum humano pedido.

PIDs/inícios conferidos:SP2193895/80983903 ePE1943430/73636973, mesmos perfis. Nenhuma emissão,
download, alvo digitado, captcha, solver, login ou limpeza. R$0; arquivo sanitizado
`assets-privados/sefaz-estaduais-retomada-tecnica-20261103/sp-sonda-existente.json`. Manutenção
isolada3018/consentimentoPE se necessário/validação funcional do patch continuam pendentes.


## 03/11/2026,16h47 e17h37 — sonda segura implantada sem interromper PE

Código `sondarBrowserSp` extraído do serviço e unidadeoneshot separada implantada em
`/estado/sefaz-sp/sonda-releases/b206820ba961809a`, manifestoSHA256
`b206820ba961809a57ff9e0eecb0e4a1763327294bf4b37550d93b3a5b790e44`, conferido no runtime.
Template versionado em `docker/rpa/infra/oficialdata-sefaz-sp-sonda-isolada.service.in`.
Não há timer; não navega/emite para renovar sessão. VerificaPID/início/argv/perfil, ausência
de ato pendente e atendenteSP ocioso antes/depois de conectar; lock exclusivo de sondas.
Não homologa corrida com o emissor: só executar sob demanda/sem ato em voo.

Unidade `oficialdata-sefaz-sp-sonda-isolada.service` realizou entrada regular16:47:56,
login gov.br exigido/1896ms. Conferência17:37:07 retornoumesmoestado/1756ms, sem500/erro20,
zero bloqueios/Emitir/download/login automático. Isso confirma necessidade de humano nessas
duas observações, nãoTTL ou exigência de relogin por hora. Recuperação15h52 preservada.

Atendente3018 continua release16dee0cb-a834f7617ce8 e iniciado02/11,20:28:31, sem restart;
sonda antiga nessa release não foi substituída. PontePE respondeuCONEXAO_EXISTENTE/ocioso
às17:43, mesmos perfis/PIDs/iníciosSP2193895/80983903 ePE1943430/73636973 preservados.
NenhumPermitirPE necessário.17testesNode22 aprovados; testes locais não substituem o login
e a validação funcional de recuperação após o humano.

VNC anterior expirou17h20. Reabertura17h37 limitada ao IP170.245.25.114/credencial habitual,
com fechamento agendado18h07; somente a aba de login já existente foi trazida à frente,
sem nova navegação. Uma autenticação humana especificamente solicitada, ainda não confirmada
no fechamento desta entrada. Não contar a solicitação como login. GastoR$0/zero emissões.
Provas na selagem `assets-privados/sefaz-estaduais-consolidacao1745-20261103/`.


## 03/11/2026,19h15–19h30 — recuperação e mantenedor de aplicação

Usuário informou novo login19h15; método/captcha/2FA desta rodada não especificados.
CapturaX11 somente leitura mostrouIDPSP “Cookie not found. Please make sure cookies are
enabled in your browser.” Domínio/caminho público:
`idp.sp.gov.br/auth/realms/idpsp/broker/govbr/endpoint`. Sem refresh do retorno, exclusão de
cookies ou nova autenticação. Não concluir que cookies estejam desabilitados. Coletor
Puppeteer de DOM travou e foi encerrado apenas peloPID/início/argv exatos, preservandoChrome.

Uma entrada regular guardada19:19:57 percorreuSSO/gov.br/authorize e devolveuSIDEB200,
formulário/Sair, sem erro20/500/retomada,4,597s; zero emissão e sem novo login humano.
Metadados em memória confirmaramFedAuth* de sessão semExpires, mudança de três fragmentos
após recuperação e cookiesSSO distintos por domínio. Valores/tokens/query nunca persistidos.
KEYCLOAK_SESSION comMaxAge2592000 não prova que a autenticaçãoSP dura30dias.

Revisão do playbook constatou que não havia mantenedor periódico da aplicaçãoSP; monitor
passivo/sonda sob demanda não o substituíam. Mantenedor implantado19:25:51 em unidade/timer
separados, uma aba própria, GET200 semcache/sem emissão. Primeira rodada19:25:50 abreformulário;
segunda19:25:51 reutilizaGET direto/sem reentrada, cookiesauth sem alteração nessa amostra.
Cadência5min experimental; não inventarTTL porcookies de sessão nem prometer renovação.
Pausa persistida em login/indeterminado impede reentrada/relogin em loop.

Release do mantenedor2058343a28582696/SHA256 completo noREADME; monitor26d1815c852ecfaa
passa a publicar o sinal sem segredo, separando formulário/último sucesso/pausa e atraso.
Atendente3018 iniciado02/11,20:28:31 e perfisSP/PE preservados; semrestart/PermitirPE.
Duas intervenções humanas confirmadas03/11 (15h46 e esta19h15), quatro em02/11: amostras
separadas, não frequência prevista. Gasto externoR$0/nenhuma certidão nova nesta rodada.
Nove testes locais do mantenedor mais oito de monitor/sonda passiva aprovados, sem usar
esses testes como prova de duração. Evidências: `assets-privados/sefaz-sp-manter-20261103/`.

Primeiro ciclo após5min:19:30:51.888, GET200/sem reentrada/bloqueios/mudança dosFedAuth,
sem novo login ou emissão. Três rodadas desde19:25:50.596, intervalo301,292s; não éTTL
nem prova de renovação rolante.13arquivos privados selados, manifestoSHA256
`b4c73d3875d7780066faba832918edff9dfb537f40d902d19b668784cf2af8f2`.

## 03/11/2026,19h41–19h52 — 200 autenticado conferido e observação continuada

Release isolada atualizada parac2d9d3a1e2db2a91, sem reiniciarChrome/3018/PE, limpar cookies
ou refazerlogin. GET19:41:40.870 e seguintes registram mesma rotaSIDEB/formulário/Sair,
sem erro/login. `conteudo_autenticado` explicita o critério já utilizado na classificação.
Não se tomouHTTP200 sozinho comoautenticação.

Chromium real com respostas todas locais: nova resposta login200 recusada mesmo quando o
DOM anterior continua comSair; HTMLerro200 e503 recusados; apenas200/formulário/Sair aceito.
Zero redeSEFAZ/ato no piloto.17testes locais do mantenedor/monitor aprovados separadamente.

Fotografia19h52: oito rodadas autenticadas desde19:25:50.596 até19:51:45.206BRT,
1554,610s/25min54,610s. Sem expiração/recusa/nova intervenção humana/ato nesse intervalo.
MetadadosFedAuth sem alteração; não demonstram renovação nemteto. Recuperação regular19h19
é anterior e não comprova recuperação pós-expiração sob manutenção. Timer segue ativo5min;
pausa persistente evita rede/relogin nas rodadas após indeterminado/login. Sem necessidade
humana atual. R$0. Provas privadas em`assets-privados/sefaz-estaduais-observacao1955-20261103/sp/`.

Fechamento19h57: nona leitura19:56:46.467 manteve mesma rota/formulário/Sair/sem erro/login,
sem reentrada, emissão ou alteraçãoFedAuth. Intervalo desde19:25:50.596:1855,871s/
30min55,871s autenticados observados. Sem expiração/recusa/novo humano nesse intervalo;
não éTTL nem prova de renovação. Timer continua ativo. Pacote complementar selado no ledger
estadual; snapshots19h52 e19h57 preservados separadamente.

## 03/11/2026,20h22 — perda de autenticação apesar do mantenedor

Histórico auditado sem rede:13sucessos autenticados19:25:50.596→20:17:04.799BRT, intervalo
51min14,203s. Primeiro login observado20:22:07.260: HTTP200, domínio/etapalogin gov.br,
semformulário/SairSIDEB, uma reentrada regular e um pedido bloqueado. Pausa persistida;
20h27/20h32/20h37 registram zero requisição nova. LogsystemdResultsuccess não é autenticação.
Máximo308s entre leituras autenticadas. FedAuth* presentes/sem alteração nas rodadas;
SP/PE mantêmPID/ticks. Não houve reinício, limpeza ou nova emissão para manter sessão.

Esses fatos reduzem hipóteses de mantenedor parado/reinício/perda deFedAuth; não distinguem
teto fixo, renovação não acionada, inatividade do estado servidor, expiraçãoSSO ou recurso
auxiliar bloqueado. Não havia captura discriminante deheaders/cadeia do instante da falha.
Não chamar51min deTTL. O evento ocorreu antes21h, dentro da janela histórica publicada.

VNC aberto antes do novo critério para recolocar serviço, depois retirado/encerrado20h39.
Uma aba regular de login foi preparada; não houve autenticação humana nova confirmada.
Solicitação substituída: só pedir outro login com hipótese/captura/conclusão específicas.
Inspeção sem navegação das abas existentes reconheceu login gov.br com opção certificado e
aba antigaIDP comProblema20; erro antigo não atribuído à ocorrência20h22.

Telemetria sanitizada e exclusão mútua preparadas/testadas, ainda não implantadas; template
deSPdedicado preparado, não iniciado.26testes locaisNode passaram diretamente no host;
supervisor e prova pósVNC não são validação24/7. Originalestado/histórico permanecem no
volumeSP; coletor de diagnóstico local preparado. Gate fechado/sem fallback pago/R$0 adicional.

Atualização21h45: telemetria implantada na unidadeisolada/releasecbf5afa0b648fe6c, com pausa
preservada e zero rede; timer permanece ativo para registrar estado/pausa, não tentar login.
Campo`verificacao_rede_em` explicita ausência de nova verificação. Trava comum no emissor3018
continua preparada, fora da release viva; não confundir módulo no pacote do mantenedor com
troca do processo emissor. TemplateSPdedicado não ativado. PerfisSP/PE/3018 preservados.

## 03/11,22h19–22h39 — inventário SIDEB/SSO e telemetria, sem novo login

Leitura passivaCDP comexclusão: cookies distintosSIDEB/SSO-SEFAZ/IDP-SP presentes como cookies
de sessão no cliente; valores e caminhos identificadores omitidos. Não comprova validade no
servidor nem recupera a cadeia antiga. Último sucesso20:17:04.799/primeiro login20:22:07.260
mantidos;51min14,203s entre sucessos observados, nuncaTTL.28ciclos pausados sem rede22h39,
mesmos PID/inícioSP/PE; nenhuma navegação, login ou emissão nessa comparação.

`camadas.mjs` e integração antes/depois testados e implantados22h32 emreleasea8e8350715f07cd8,
pausa preservada/timerativo; só osdois arquivos próprios sobre dependências da release anterior.
Causa e autonomia24/7 não encerradas. Experimento/critério de conclusão noREADME; não houve
pedidoVNC para simples restabelecimento. Dedicado3022 nãoiniciado, emissor3018 intocado.
Provas privadas:`assets-privados/sefaz-ce-api-sp-camadas-20261103/sp/`; custo externoR$ 0.

## 03/11,23h28–23h50 — captura completa e experimento de uma ocorrência

Aplicada release261934f12724de9b ao mantenedor pausado; diferença efetiva sórede-manutencao.
Novos campos: sequência, Location sanitizado, cookies enviados/bloqueios pornome e hosts
auxiliares. Testes semsegredos aprovados;zero navegação/renovação/emissão. Histórico não foi
reconstituído; perda20h17→20h22/51min14s/causaaberta mantidos. Timerpausado não é observação
deautenticação. PID/início/perfisSP/PE e3018 preservados.

Experimento único agendado04/11 às06h05BRT, reservado/bloqueado fora dehorário ecomemissor
ocupado: uma entrada regular comcaptura, semlogin/emissão e semretomar mantenedor. Plano/
critérios noREADME; resultado futuro separado. Nenhum login solicitado. Sessão95min após
umlogin humano é protocolo condicional, não realizado ou pedido nesta rodada. R$0 externo.


## 04/11,01h02 BRT — auditoria sem rede à origem

Experimento06h05 ainda futuro: timeractive/NextElapse correto, serviço sem início/resultado.
Sem falha de disparo ou reagendamento. SP2193895/ticks80983903 ePE1943430/ticks73636973,
perfis conferidos por/proc, semCDP/login/emissão. Nenhuma nova evidência de TTL ou reusoSSO.


04/11,01h57 BRT — relógio anterior ao timer06h05; timer ativo/serviço ainda sem início e
resultado ausente. PerfisSP/PE conferem PID/início/caminho. Zero navegação/login/emissão,
gasto externoR$0; não é prova de autenticação atual nem falha do agendamento.


## Ledger — resultado do experimento04/11,06h05 — análise17h40 BRT

A unidade executou06:05:05–06:05:12 BRT/exit0. Resultado observado06:05:12.869, reserva e
resultado preservados em `/estado/sefaz-sp/experimento-20261104`. Não houve falta de disparo,
reagendamento, login, emissão ou tentativa posterior para restabelecer o serviço.

Cadeia medida: SIDEB/EmitirECND **302** → IdentitySEFAZ **302** → IDP-SP/OpenID **303** →
gov.br/authorize, com transição posterior **302/login** → loginHTTP200. Estado terminal
AGUARDANDO_INTERVENCAO_HUMANA, formulário=false/Sair=false/mesma_rota=false/login=true.
O HTTP200 era da página de login. Zero requisições bloqueadas pela guarda; renovação no
servidor NÃO_COMPROVADA. Não interpretar cópias de resposta/ExtraInfo na telemetria como novas
entradas regulares; o experimento foi reservado uma vez e realizou o fluxo nativo delimitado.

FedAuth/FedAuthC1/C2/C3 do SIDEB foram efetivamente enviados sem bloqueios de domínio/caminho;
FedAuth/C1/C2 e ASP.NET_SessionId adequados à rota de SSO também foram enviados. Cookies de
outros escopos bloqueados por DomainMismatch/NotOnPath são esperados, não perda global do jar.
IDP enviou AUTH_SESSION_ID e recebeu outro; isso é estado de fluxo, não prova de autenticação
renovada. No gov.br os eventos de cookies enviados capturados estão vazios, embora o inventário
local conserve cookie de infraestruturaINGRESSCOOKIE. Não inferir uma sessão gov.br válida de
cookie de infraestrutura ou da existência de outros cookies omitidos por privacidade.

**Conclusão limitada:** a credencial local do SIDEB não foi suficiente e a reentrada oficial
não recuperou silenciosamente SIDEB/SSO nessa manhã. “SSO ainda válido que recupera SIDEB” não
foi demonstrado. Perda total de cookies no cliente e bloqueio do nosso guarda não explicam
esta execução. A captura não revela o TTL interno nem por que a sessão perdeu validade entre
20:17–20:22 na noite anterior; nessa perda inicial faltava a mesma cadeia completa. Tampouco
prova política do órgão obrigando autenticação humana periódica.

A pausa do mantenedor e os perfis foram preservados. Não usar novos logins como correção
operacional provisória. **Autonomia24/7 segue não atendida.** Ambiente dedicado prepara
isolamento, sem criar direito de renovação no órgão. Alternativa oficialM2M/renovação delegada
continua a confirmar com contrato da SEFAZ; não há alternativa autônoma homologada nem fallback
pago ativado. Para uma nova autenticação ser útil, o experimento já descrito deve capturar a
próxima perda desde o início autenticado e a única reentrada, com pausa imediata na recusa;
sem acompanhamento e captura prontos, não pedir VNC. Nenhum login solicitado nesta análise.
Log04/11 — experimento executado analisado; cookies enviados/recusa/SSO distinguidos, sem
prometer TTL, sessão permanente ou autonomia.


Provas privadas seladas: `/var/www/html/assets-privados/sefaz-sc-job-al-rr-20261104` — 133 artefatos+SHA256SUMS,
SHA256 do manifesto `7e18139a46cb6f440d24923c579bd7067df96a995e0fd680bc1c8fd6e662eac7`. Inclui original/atos/capturas cifradasSC,
API isolada, comparaçãoAL, descobertaRR e resultadoSP06h05. Pacotes anteriores preservados;
sem chave de solver, token interno ou credenciais temporáriasAPI em claro.


Anexo final de verificação: `/var/www/html/assets-privados/sefaz-sc-job-al-rr-20261104-verificacao-final` —6artefatos+SHA256SUMS,
manifestoSHA256`a0c3a29a68dbaf37a8499dd9e0b8b99c3d8ce52a1a06a7b1b7344775480f863c`. Guarda a regressãoNode35, código adicional
conferido, gates efetivos fechados e leitura final de processo/perfilSP/PE e monitorCE.
Não altera o pacote selado original nem representa nova emissão.


04/11/2026 — leitura oficial sem autenticação: discoverygov.br semrefresh_token anunciado;
IDP-SP anunciarefresh_token/client_credentials/offline_access no realm, sem provar concessão
aoSIDEB/renovação upstream. Certificado/dispositivo confiável são opções oficiais ainda não
homologadas para autonomia. Experimento06h05 falhou silenciosamente e não foi reagendado;
zero novo login/token/emissão. Capturas públicas e estado em `/var/www/html/assets-privados/sefaz-rr-sc-al-sp-20261104-1750`,
manifesto`360d4b1e38f8de5770d9368c3c8644dfbb43cd57c2dc750c7fb33b0a2b659bf6`. PerfisSP/PE com mesmosPIDs/inícios conferidos19h51; sem prometersessão permanente.

Verificação final20h14:93Node/91PHP/1792asserções e gates/perfis preservados; anexo`/var/www/html/assets-privados/sefaz-rr-sc-al-sp-20261104-1750-anexo-grid`, manifesto`421f5fe4e660da666babca73f1892cb0d7d0f419cf7bb83245602cb2c130ea0c`. EtapaSC separada, nenhuma emissão adicionalRR/AL/SP.

## 05/11,00h49–01h10 BRT — dedicado exclusivo, diagnóstico de uma entrada preparado

Chrome novoPID3113100/início106754711/perfilautonomia-20261105/display108; antigosSP2193895/
80983903 ePE1943430/73636973 preservados por/proc. Perfil/base0700, CDPloopback/porta dinâmica,
PID/argv e endpoint conferidos, capturas sensíveisAES-GCM. QuedaSIGKILL apenas do executor novo
seguida de reconexão ao mesmo Chrome; segunda posse recusada porflock. **Sem autenticação
nesse teste: não comprova recuperação de sessão autenticada nem da emissão.**

Auditoria de28JSONs de5pacotes antigos não encontrouwresult/prazosSAML;max_age encontrado era
atributo deSet-Cookie. Cadeia04/11 já demonstra cookiesSIDEB/SSO enviados/guarda sem bloqueios,
sem recuperação silenciosa; não demonstraTTL, limite fixo ou política de login periódico.
Nova telemetria captura valores limitadosprompt/max_age/wfresh e datasSAML sem assertion,
identidade ou segredo. Metadados de prazo não validam assinatura nem garantemTTLSIDEB.

Entrada de contasgov.br primeiro teve inicialização bloqueada pela nossa guarda. JavaScript
público medido permitiu corrigir o contrato da inicialização nativa, uma vez, chegando ao
login200/CPF/certificado. Seleção posterior de certificado não enviouPOST de seleção nemA1:
auxiliareshCaptcha foram barrados pela guarda; não é recusa do e-CNPJ nem prova de inviabilidade.
Nenhuma autenticação concluída, emissão, solver ou gasto externo. Oficialgov.br descreveCPF/
certificado pessoa física e2FA;36meses referem-se ao nívelouro. Usuário só teme-CNPJ, alternativa
por e-CPF não provisionada; A1 aceito emSE não transfere homologação paraSP.

Sonda nova com reserva/replay/indeterminação sem repetição implantada. Execução fora da janela
retornouAGUARDANDO_JANELA_BRT semrede. Timer único novo05/11,06h05BRT ativo, separado do04/11
consumido, no perfilnovo: medir parâmetros nativos do clienteSIDEB, zero login/emissão e parada
na tela de login. Não medeTTL nem recupera sessão antiga.43testesNodeSP aprovados; mantenedor
antigo pausado/emissor3018 intacto, público fechado e autonomia/monitor de admissão pendentes.

Provas privadas: `assets-privados/sefaz-sp-dedicado-se-certificado-20261105`,376artefatos,
manifestoSHA256 `cf791a64d77f6f36f6bf38bfd70bde07c4220b03b457a608326eac855f22d8f1`.
Perfis Chrome/PFX/senhas não copiados. Custo externo novoR$0, sem fallback pago ouVNC.

## 05/11,01h23→02h44 BRT — horário futuro, executor isolado e hipótese e-CNPJ corrigida

Relógio02h44BRT antes de06h05: timeractive/messma ocorrência, serviço seminício/término e
semresultado. Não houve falha de disparo ou reagendamento. Nenhum login/atoSIDEB novo.
Continua a prova04/11 de recuperação silenciosa frustrada, sem conclusãoTTL/cause.

RPA SP exclusivo1GiB/384PIDs, semportas públicas/perfis humanos, A1readOnly; SE isolado1280MiB.
Código emimagem fiscal/supervisor/tmp efêmero; saúde doXvfb não é sessão autenticada. Restart
completo preservou perfil e cookie sintético .invalid, sem autenticação deorigem. PID antes/depois
417→42 no teste; apósprovisionarA1, PID66/início107420886. Não extrapolar para SIDEB.
Laboratório antigo3113100/106754711 foi encerrado com identidade conferida, perfil preservado.
SP humano2193895/80983903 ePE1943430/73636973 intactos nofecho; CEpassivo/arquivos íntegros sememitir.

**Correção sustentada por fontes oficiais:** FAQLoginÚnico admite A1/A3 dePFouPJ; tutorialvínculo
explica login peloe-CNPJ noCPF do representante. Não elevar nível/criarconta viae-CNPJ não é
proibição dessa autenticação. Não exigir e-CPF como bloqueio antecipado. A1 próprio conferido
somente emmetadados, válidoaté24/08/2027, chave não exportada; aceitaçãoSIDEB/2FA não medidas.

HTML nativo anterior publicaformaction dePOST https://certificado.sso.acesso.gov.br/login,
operação login-certificate. Cliente mTLS/testes e ferramenta explícita preparados, umPOST nativo
comCSRF/captcha originais/checkpoint cifrado, semseguir redirects emNode/remover2FA ou enviar
credencial a outrohost. Ferramenta ainda **não executada**; nenhum limite consumido/autenticação
provada por ela. Exige resultado da sonda/janela/execução explícita; nãoagendada por conta própria.
Resumo doformaction sanitizado, original sócifrado; nenhumcookie/token no relatório.

Mesma sonda06h05 passa a rodar no perfilautonomia-20261105-2 do containerSP; ExecStartPost
interpreta somentemetadados jácapturados e escreve diagnóstico-analise, semoutra rede. Tests
recusam concluir refresh/TTL/autonomia comlogin200/cookies/scopeoffline ou formulárioisolado.
86Node/12PHP/46asserções da rodada final, distintos da prova funcional de emissãoSE. AutonomiaSP,
recuperação após expiração/reinício autenticado e monitor de admissão continuam pendentes.
Nenhuma necessidade humana demonstrada, zeroVNC/solver/custoexternoSP.

Provas: `assets-privados/sefaz-se-api-sp-isolado-20261105`,610artefatos, manifestoSHA256
`af65be827bc44f8fe7326d56649f21534bb7edef94219ad602bffea14d26fb7c`.
Anexo: `assets-privados/sefaz-se-api-sp-isolado-20261105-verificacao`,31artefatos, manifestoSHA256
`b8a28675afe08eb2eff10d219d0e9b81c4bcd519c6bcbf79911f5894ad14c9e3`.
Gates públicos fechados, abertura conjunta/semfallbackpago e perfis preservados.

## 05/11,06h05 e15h15–15h46 — política deentrada; desafio antes doA1

- Journal confirma serviço06:05:00→06:05:07/sucesso técnico e resultado09:05:07.716Z.
  Unidade transitória coletada depois não é disparo perdido. Perfil exclusivo novo→login200,
  zero bloqueios/emissões; nenhuma sessãoSIDEB prévia nesseperfil para inferir expiração.
- Cadeia WS-Fed/Identity/IDP-SP/gov.br: wfresh0, max_age3600 noIDP-SP, promptpresentevazio,
  openid semoffline_access. Nenhum token/refresh observado; não é TTL doSIDEB nem causa
  demonstrada da perda20h17→20h22 antiga. Nenhum parâmetro deautenticação alterado.
- Experimento reservadoA1 parou antes doPOST porDOMnão terminal. Retomada imutável somente
  com0POST/nenhuma reserva anterior corrigiu espera e abriu hCaptcha nogov.br. Fasevisual
  delimitada20min encerrou antes domTLS; captura15h34 registra “Por favor, tentar novamente”,
  zero canvas/ladrilhos. FORMA_INESPERADA do leitor é falha depreflight, sem compra desolver;
  causa da recusa não determinada. ResourceTimingHTTP0/bytes0 não identifica causa.
- **TotalnovoSP:0POSTcertificado,0CPF/senha/2FA/consentimento,0emissão,0tarefas/R$0.**
  Limites antigos desolver deoutrasUFs preservados. VNC próprio restrito/temporário foi
  fechado e timer cancelado. SP2193895/80983903 ePE1943430/73636973 humanos mantêm identidade.
- Guarda corrigida/testada distingue recusa semimagem de imagem pendente e captura rede do
  widget cifrada. Não executada como outro login; nenhum loop ou novoVNC para restabelecer.
  Aceitaçãoe-CNPJ/2FA/renovação/autonomia/capacidade seguem pendentes, sem concluir inviabilidade.
- Pacote `assets-privados/sefaz-sp-entrada-se-autenticacao-20261105-1515`,188artefatos,
  manifestoSHA256`e8a19bf7c3802b88a758fd1662108af1912bdcc0cc2f0dbe128f14bde9fe2390`.
  URLs/corpos/sessão só cifrados; parâmetros resumidos sanitizados.40Node locais no conjunto
  SP/SE/infra; gates públicos fechados/abertura conjunta, semfallbackpago.
  Anexo11artefatos `assets-privados/sefaz-sp-entrada-se-autenticacao-20261105-1515-verificacao`,
  manifestoSHA256`73314a0c65dae00f9c018a7e593a1c06e3fdcf5f600c7128be0e6bcccf170b7b`:
  código final/testes, gates públicosSP/SEfalse, perfis/monitor e replaySE local pósrestart.

## 05/11,16h30 — conferência documental para retomada, sem operação externa

README/SP e spec estadual consolidados após leitura do código, estado/processos/unidades e
resultados existentes. DedicadoPID66/início107420886/display108/perfilautonomia-20261105-2;
supervisorPID1/healthXvfb99, seminit ainda. SP/PE humanos mesmosPIDs/inícios,3018 preservado;
mantenedor pausado/zero rede/último sucesso03/11,20:17:04.799BRT. Sonda04/11 falhou na
recuperação silenciosa;05/11executou emperfilnovo, não noite autenticada. Captura do captcha
e parada semimagem em878b5894 diferem dos hashes da releaseSP viva; não declaradas implantadas.

Manifestos reconferidos:188+11arquivos dospacotes15h15/verificação,133 do04/11SC-job/AL/RR,
12 doSPmanter03/11,72 daobservação19h55 e110 deCE/API/SPcamadas: **526arquivos/6manifestos íntegros**.
25testesNode em7arquivos passaram localmente, sem origem. Nenhuma captura selada alterada.
Próximo experimento/reservas consumidas/orçamentoSPzero e proteção dePE explicitados; nenhum
novo login, captcha, mTLS, emissão, download daorigem ou gasto. Não foi criadohandoff.

## 05/11,16h38–16h53 — captura discriminante e preflight nativo corrigido

Partidaed1d9441, sem mudanças posterioresSP. Chrome dedicado66/107420886 e perfis humanos
SP/PE preservados; PE reconferido com sufixo`/perfil`, omitido na fotografia16h30.

Reserva`certificado-rede-20261105`: uma entradaSIDEB/umclique nativo; capturas de rede/CDP,
DOM/iframes/imagem cifradas. Nove imagens reais capturadas; recusa final sem imagem. Um aborto
local comprovado: OPTIONS de`api.hcaptcha.com/getcaptcha/{chave pública}`, origemnewassets,
preflightPOST/content-type. Não é prova retroativa da causa da recusa15h34.

Reserva`certificado-preflight-20261105`: nova hipótese/correção restrita doOPTIONS medido,
releases distintas/markers antigos preservados. Preflight/widget200 e18respostas de imagens200;
zero abortos locais/zero falhas de captura. Terminou em recusa sem imagem antes de resolução;
não há prova de recusa doA1. **Ambas:0POSTcertificado/0emissão/0downloadcertidão/0solver/R$0.**
Nenhum OAuth/CSRF/captcha/2FA alterado. A correçãoPNG da segunda release também consta no código;
primeira imagem recuperada offline doUint8Array cifrado, sem repetir acesso.

VNC temporário preparado com IP atual informado e fechamento15min; nenhuma conexão registrada
até16h53. Modo`--desafio-vnc-20261105` preparado/não executado, dependente do operador conectado
e da prova preflight anterior; não repetir os comandos consumidos nem comprar solver sem limite.
AceitaçãoA1/2FA/autenticaçãoSIDEB/noite/restart/monitor de admissão seguem pendentes.

Manifestos das releases: captura`0dc3b46bb6eb9886c28667bf791136aa12b72b265f8004aee75288cc0e9edfad`;
preflight`c86ced5d81c7f1fb58a6cb6dfbd8ab3a869999930c2147f98b65c28a9f8dca06`.
Pacote desta rodada`assets-privados/sefaz-sp-captura-se-job-20261105-1640`, semA1/perfis/tokens;
83testesNode locais em20arquivos passaram. SE avançou emparalelo até721856/API21 integral,
registrado no[ledgerSE](../sefaz-se/smokes.md). Gates públicosfalse/abertura conjunta/semfallback.

## 05/11,16h57–17h10 — confirmação visual bloqueada; login completo autorizado/monitor instalado

Operador conectou aoVNC. Reserva`certificado-vnc-20261105` executou uma entrada/clique;
imagens carregaram, mas o guarda abortouOPTIONS da confirmação`/checkcaptcha/{chave}/{id}`
emapi.hcaptcha.com/hcaptcha.com, origemnewassets, POST/content-type. Confirmações não foram
entregues ao serviço. Código corrigido/testado, sem classificar isso comoA1 recusado.
Experimento interrompido após conferirPID/início/argv e ausência de reservaPOSTcertificado;
Chrome/aba preservados. Interrupção imutável registrada; não reexecutar esse modo por faltar
seu resultadoJSON terminal. Todos os atosSP desta rodada:0POSTA1/0emissão/0solver/R$0.

Felipe autorizou login humano completo às17h01, priorizando manutenção/monitoramento. VNC
restrito ao IP atual pornova janela15min; observador`login-humano-20261105` anexado à mesma
aba, sem nova entrada automática, CPF/senha/2FA automatizados ou emissão. Até17h10 não há
prova de loginSIDEB nem leitura autenticada nova. Release/login
`857c7a2dd3999c8b7ea3a7ae72cb5cc4af1a55730aa6fd035da9cefae06410da`.

Monitor persistente habilitado/ativo,240s, release1712/manifesto
`ab6f05643e2bc532b1bbda6b5d53c87599015c2c5cbd1afedcf1ee8391f4a34c`;
execuções17h09/17h10 registraramAGUARDANDO_LOGIN_COMPROVADO/admissãofalse/zero rede.
Testes adicionais cobrem frescor360s, janela, perda/pausa e falha técnica sem segredo.
Primeiro GETautenticado do monitor, duração/renovação, noite/restart e integração de admissão/
alertaexterno pendentes. Monitor técnicoativo não prova sessão viva. Mantenedor antigo pausado,
3018/SP/PE humanos/gates públicosfalse preservados; semfallbackpago.

17h16 — monitor atualizado imutavelmente para`release-monitor-20261105-1716`, manifesto
`8062411c296b05c5005ec765f74a913c92b943e316984df52b968e7de2045590`:
login tardio reconhecido peloDOM apenas para liberar nova leitura do servidor, sem admissão
porDOM.86testesNode/21arquivos passaram. Timerenabled/active, aguardandologin/zero rede;
VNC estendido15min com fechamento porPID/início e regras próprias agendado, Chrome preservado.

17h19 — observador encerrou17:18:30.611BRT comLOGIN_HUMANO_NAO_CONCLUIDO/zero falhas de
captura/zero emissão. Monitor1716 executado:AGUARDANDO_LOGIN_COMPROVADO/admissãofalse/zero
rede; reconhecimento de login tardio preparado, confirmação funcional ainda pendente. CDP
dinâmico real conectado/Browser.getVersion sem origem, Chrome153/PID66 preservado. Gates
públicos de16UFsfalse reconferidos. VNC restrito tem fechamento agendado; nenhuma promessa de
sessão eterna ou recuperação autônoma. SE721856/API21 integral permanece válido no seu escopo.

Pacote final`assets-privados/sefaz-sp-captura-se-job-20261105-1640`:1788arquivos conferidos,
incluindo manifestos internos; manifestoSHA256
`f52d3dd89293dfbc1e33248070cadf80050814ccec4a42d379446cfc8a05f934`.
Contém capturas cifradasSP/SE, metadados/resultados, releases, unidades/journal,86testes ePDFSE;
exclui A1, senhas/tokens emclaro, perfis e senha/regrasVNC. Pacotes selados anteriores intactos.

## 05/11,17h40–17h58 — ERL0000900 pareado, sem nova emissão ou solver

Inspeção local preservou domínio sso.acesso.gov.br/rota login, mensagem “Captcha inválido.
Tente novamente. (ERL0000900)”. Usuário confirmou que ocorreu após as imagens. Nenhum refresh,
reinício, limpeza ou novo clique automático. Captura passiva sem Fetch/interceptação preparada;
uma confirmação humana às17:48:23: checkcaptchaHTTP200/pass:true/token emitido/validade120s,
seguida imediatamente porPOSTgov.br/login400/enter-account-id comCPF eCSRF presentes e
**o mesmo token**, comparação porhash somente interna. DOMERL0000900; HTML também contém
ERL0010000, sem prova de exibição desse segundo código. Zero falhas de captura. Resultado
GOVBR_RECUSOU_TOKEN_PAREADO_DO_HCAPTCHA; causa do consumo recusado não determinada.
Não prova captcha lido errado, expiração, bloqueioIP/porta ou recusa do certificado.
Nenhum valor de identidade/senha/CSRF/token foi persistido emclaro pelo observador.

Monitor1716 teve timeout17h31/trava temporariamente ocupada; CDP direto conseguiu ler a
aba enquanto Puppeteer aguardava. Correção1747 usa apenas páginas principais e prazo dentro
do container, antes do limite systemd. Teste local timeout/liberaçãoflock passou. Primeiro
pacote1745 faltou dependênciaato.mjs e falhou antes de operar; substituído por releasecompleta
1747/manifesto b1c32c40e0cfd464668f5bffbfd43f6fcc6a9361ca679d6b925eb2f392ff0a39.
Captura passiva1750/manifesto abf1f525228f3d79638f46004f997e63e3dbe8a12e7b8b90d27fd6b6f115cea7.
Rodadas17h42/17h48/17h52/17h55 reais terminam LOGIN_GOVBR_RECUSADO/ERL0000900/admissãofalse,
sem iniciar rede deorigem. Timer240s retomado após observação; sem alerta externo/admissão3018.

VNC5912 encerrado/timerfechamento cancelado; SPChrome66/início107420886, humanoSP2193895/
80983903 ePE1943430/73636973 preservados. **0POSTA1SP/0emissões/0solver/R$0**.96Node em23arquivos
passaram no conjuntoSP/SE, sem ampliar prova de autonomia. Gates públicos fechados/abertura conjunta.
Pacote novo `assets-privados/sefaz-sp-erl-se-report-20261105-1750`,54artefatos,
manifestoSHA256`822b0f1d37072d2172d5d942e1bf821ef2cbd5e7a32ce4a0db37c82698218a1b`.
Pendências: motivo de recusa gov.br, aceitaçãoe-CNPJ/SSO/SIDEB e recuperação autônoma; não repetir
o captcha aprovado nem reexecutar a reserva diagnóstica já consumida.


## 2026-11-05,18h50 — auditoria sem novo ato; retificação HTTP

## Auditoria 05/11,18h45 — etapa identificada; causa do HTTP400 ainda aberta

**Retificação da atribuição HTTP abaixo:** a captura17h48 guardou a resposta final da cadeia,
mas não os redirecionamentos imediatos. Portanto, a cadeia após o POST terminou em400;
não está comprovado que o próprio POST recebeu400 em vez de um GET redirecionado.
O formulário era `enter-account-id`: identificação por CPF **antes do envio do certificado,
da autenticação concluída e do retorno ao SIDEB**. Não foi uma recusa mTLS do e-CNPJ.

A auditoria dos checkpoints cifrados confirmou destino HTTPS, `client_id`/`authorization_id`
únicos, iguais à página17h40, e action do formulário igual ao destino enviado. O contexto já
existia havia ao menos7min49,467s; o prazo aceito pelo servidor não foi capturado. Token do
widget aprovado/pareado, validade anunciada120s e envio imediato; não há evidência de token
simplesmente ausente ou de expiração por espera após sua emissão. Oito cookies, incluindo o
de sessão gov.br, persistiram entre capturas anteriores; isso **não prova quais cookies foram
enviados17h48 nem sua validade no servidor**. CSRF estava presente, mas seu valor fora descartado:
comparação com DOM é impossível retroativamente. Date do servidor e redirects não foram salvos.
Relógio local conferido com NTP sincronizado; não determina o relógio do servidor naquela hora.

As leituras autenticadas03/11,19h51/19h56 mostram formulário/Sair reais no SIDEB. São posteriores
ao login, sem uma cadeia hCaptcha→gov.br comparável: não isolam a causa atual. Último autenticado
20:17:04.799 e primeiro login20:22:07.260 delimitam perda, sem provar TTL, inatividade ou renovação.

Consultadas por GET público as orientações oficiais de [navegador](https://acesso.gov.br/faq/_perguntasdafaq/navegador.html),
[autenticação/certificado](https://acesso.gov.br/faq/_perguntasdafaq/autenticacao.html),
[problemas com certificado](https://acesso.gov.br/faq/_perguntasdafaq/problemanacontadeacessocomertificadodogital.html)
e [erro403](https://www.gov.br/governodigital/pt-br/acessibilidade-e-usuario/atendimento-gov.br/duvidas-na-conta-gov.br/erro-403-ao-fazer-o-login).
Nenhuma dessas páginas explica especificamente ERL0000900/HTTP400. Orientações genéricas de
limpeza/reinício ou VPN/IP para403 não diagnosticam este400 e não foram aplicadas. Automação,
IP, CSRF inválido e contexto vencido continuam hipóteses, sem causa atribuída.

`sp/diagnostico-suporte-govbr.txt` no pacote abaixo é rascunho sanitizado **não enviado**:
domínio/etapa/horários/códigos e perguntas sobre validade do contexto e contrato oficial e-CNPJ;
sem identidade, cookies, tokens, CSRF ou identificadores OAuth. Envio depende de autorização.

### Próxima captura preparada, sem nova tentativa

Código/testes `docker/rpa/src/sefaz-sp/diagnostico-captcha.mjs`, ferramenta homônima em
`ferramentas/` e teste em `testes/`: snapshot de sessão/CSRF por hash, metadados de cookies
associados/bloqueados, Origin/Referer, Date/expiração e cadeia de redirects/método final.
Distingue desconhecido de ausente/divergente; valores secretos não são registrados em claro.
**Preparado/testado, não publicado nem executado no SP nesta rodada.** Prefixo/reserva antigos
consumidos permanecem intactos: não executar o comando antigo de novo.

Experimento futuro, somente com hipótese discriminante: transação oficial recém-iniciada,
mesmo perfil, observação passiva antes da ação, uma única confirmação delimitada, zero emissão.
Distinguir continuidade DOM→POST e recusa inicial de recusa após redirect. Sucesso diagnóstico:
headers/cookies/CSRF pareados, redirect e resposta atribuídos, ou falta explicitamente registrada;
interromper em erro, 2FA/consentimento ou captura incompleta, sem retry/solver automático.
Ainda não solicitado login/captcha nem autorizado novo gasto SP. Não prova por si só autonomia.

Dedicado `oficialdata-rpa-sp-autonomia-1`, base `/estado/sefaz-sp/autonomia-20261105-2`, Chrome
66/início107420886/perfil persistente preservados. Monitor release1747/timer240s continua com
admissãofalse/AGUARDANDO_LOGIN_COMPROVADO; não renova autenticação nem comprova servidor válido.
Supervisor mede processo/Xvfb, não sessão; não foi reiniciado. HumanoSP2193895/80983903 e
PE1943430/73636973 mantidos, sem compartilhamento de perfil. Autonomia após expiração/noite/
reinício e alternativa oficial e-CNPJ aceita pelo SIDEB continuam pendentes. Nenhum VNC aberto.

Provas: `assets-privados/sefaz-sp-auditoria-se-recuperacao-20261105-1840`, 78 artefatos, manifesto SHA256
`6c565289a9036dcc205e97211d37018da9676f4db65939d0f84829e2b7c592c1`.
100 testes Node em 23 arquivos passaram; regressões locais não medem capacidade da origem.
Zero emissão nova, solver ou gasto externo nesta rodada. Gates públicos fechados, abertura
conjunta, perfis SP/PE e pendências das demais UFs preservados; sem fallback pago.

Log05/11,18h50 — auditoria delimitou a falha antes do certificado, corrigiu a atribuição do400,
preparou captura discriminante e rascunho de suporte; sem repetir captcha/login ou emitir.


## 2026-11-05,19h15 — reinício SE e cadeia SP

05/11,19h15 — snapshot17h40 já tinhaERL0000900 no mesmo contexto da confirmação17h48.
Primeira resposta falha preservada na captura:400final17:48:24.107; redirects intermediários
não gravados impedem ir além. Hipótese: contexto já recusado; não é causa comprovada.
Diagnóstico sanitizado/canal oficial para revisão noREADME, sem envio/login/captcha novo.
Autonomia permanece bloqueada, perfis preservados e gates públicos fechados.

Evidências: `assets-privados/sefaz-se-reinicio-sp-cadeia-20261105-1920`,126artefatos, manifestoSHA256
`60614f53b86cc41f89358ff79539209c1af038908853749870eb7af54a998ef9`.
31testesNode/8arquivos na release final passaram. Zero emissão nova/solver/gasto externo.
Gates públicos fechados/abertura conjunta, semfallbackpago; perfis SP/PE e demais pendências preservados.


## 2026-11-05,20h35 — job SE e entrada oficial SP

05/11,20h35 — nova entrada oficial capturada desdeSIDEB atégov.br/login200, contexto diferente,
semERL/sem bloqueios locais;0clique login/captcha/certificado. Hipótese de contexto antigo recusado
permanece parcial, sem consumo novo do token ou autonomia. Texto sanitizado/canal de suporte no
README para revisão, não enviado; monitor/gates/perfis preservados.

Provas: `assets-privados/sefaz-sp-entrada-se-job-20261105-2035`,225artefatos, manifestoSHA256
`fa3aeb5bf3104a048bc6fc8f04a98cf97d7bbb5dd2e30a9e9bf0121d7b9a877a`.
38testesNode/10arquivos (36SE+2SP) passaram. Nenhuma emissão nova, solver, proxy ou gasto externo.
Gates públicos fechados, abertura conjunta, perfisSP/PE e demais pendências preservados.


## 2026-11-05,21h05 — experimento novo preparado, janela encerrou sem submissão

Suporte externo retirado por instrução do usuário; nenhum contato enviado. Experimento único
SP partiu da entrada oficial na mesma sessão/perfil, captura pronta20h57. ConexãoPuppeteer
inicial travou antes dereserva/rede e foi corrigida sem reiniciarChrome; primeiro cliente próprio
encerrado porPID/argv/ausência dereserva conferidos. Release2058 executou a entrada e parou
**21:00:00.727BRT**:0POSTCPF/0confirmaçãocaptcha/0A1/0emissão/0solver, falhascaptura0. Não é
prova de recusa/correção apóscaptcha nem de autonomia; não atribuir a causa ao contexto antigo.
HTML comERL0010000 não comprova exibição. VNC semconexão de cliente registrada foi fechado junto
àsregras temporárias; apenasaba própriadaintenção encerrada, Chrome/perfis/abas anteriores intactos.
Preparação2105 agoraaguardaVNC efetivo antesdecriar transação; testada, semnovaentrada deorigem.
SEaguarda06/11,06h10, semrepetirprovas. Não reexecutar reserva2055nemreutilizar contexto/token.

Provas: `assets-privados/sefaz-sp-transacao-nova-20261105-2055`,224artefatos, manifestoSHA256
`c6d920ea35488e17adf43f4d3c36380a7d9c0fae6e1a59ab88a8fe734ebbbabb`.
16testesNode/3arquivos passaram.0POSTidentificação/0confirmaçãohCaptcha/0certificado/0emissão/
0solver/gasto externoR$0. PerfisSP/PE e gates públicosfechados/abertura conjunta preservados.


## 2026-11-05,21h50 — contexto403, controles comprometidos e reinícioSP

403 atual matched authorization17h40; GET novo21h13→login200/semERL. AutenticaçãoGov.br separada
do emissor após21h, sem sondar/emissõesSIDEB.2115: umcheckcaptcha200/pass:true, POSTobservado,
interceptorRuntime.callFunctionOn timeout;token/CSRF não pareados, inspeção posterior HTTP400/
ERL0000900 no contexto novo.2120: confirmação adicional autorizada, captura guardouoperação
recusada semcorpo; contadoresaceitos0 não significamzeroPOST nativo. Usuário relatouCPF/QR,
DOMqrcode-login não prova operação enviada. Não repetir automaticamente ou declarar causa remota.
Correção deobservação síncrona→pilotoChromium loopback/POST303/CSRFpareado1289ms; passivoGov
semFetch preparado e testado, ainda não executado no órgão. Script público oficial conferido,
sem alteração deJS, pagamento, solver ou envio asuporte.
Browser.close sóChromeSP66→Z/semCDP; antiga detecção confundiaZ comativo. Corrigida e retomou
Chrome82025/início114286556 no mesmo perfil/Xvfb, container ePEpreservados.16→3cookies,
SessionGovProd ausente após encerramentonormal; nenhuma limpeza manual. Leitura apósrestart→
login200, semtestepós-captcha/autenticação. Monitor2150aplicado:21h46admissãofalse/0rede.

Provas: `assets-privados/sefaz-sp-403-govbr-20261105-2120`,483artefatos, manifestoSHA256
`47b62eb1545f7e2d80d9a7556dc69e8faad01bcf8f8860089d9d29e1dd5bc00b`.
24testesNode/4arquivos passaram; pilotoChromium local separado, não prova login gov.br.
Zero emissões, solver, proxy ou gasto externo. Suporte retirado; gates públicos fechados,
abertura conjunta, perfis humanosSP/PE e pendências das demaisUFs preservados. SE aguarda06/11,06h10.


## 2026-11-05,23h25 — passivo real, QRauxiliar e recuperação doexecutor

2305: captura desdeSIDEB sem interceptaçãoGov/hCaptcha; doisPOSTs foramgenerate-qrcode200 e
verify-qrcode-status401, não duas submissões humanas. Contador encerrou23:09:30; classificador
corrigido. Código nativo usaAUTHORIZATION_PENDING/SLOW_DOWN comoespera;JSONstatus daquele401
não foi salvo. Inspeção posterior mostrou400/ERL0039300; usuário relatouCPFposterior0000900,
fora dacaptura. Não atribuir causa remota nemtratar comoCPFpareado.
2315: nova transaçãoCPF inicialmentesemERL, conectadaVNC,0POSTaté23:22:42.609; terminou portempo,
sem captchaconfirmado/certificado. VNC/aba daintenção encerrados; perfis/abas antigas preservados.
RecuperaçãoExecutorSP implantada2335: restart/perdacookie exigem GET/reentradaoficial única e
reserva durável najanela, semloop/reimportarcookies; autenticador nãohomologado continua false.
Rodada23h23admissãofalse/0rede; semnovo restartouemissão.36Node passaram,SEaguarda06h10.

Provas: `assets-privados/sefaz-sp-passivo-recuperacao-20261105-2305`,495artefatos,
manifestoSHA256`5ceef6b231bed1b2d97fe7c82b6762335bbb94d8d703d24db5558ddcc4cdd15d`.
36testesNode/6arquivos passaram.0emissão/solver/proxy/gasto externo e nenhum novo reinício.
PerfisSP/PE preservados, gates públicos fechados/abertura conjunta e suporte externo excluído.


## 2026-11-06,06h04 — revenda SP ponta a ponta com a NOSSA credencial gov.br: 200, R$ 0,28, 32,85 s

Chamada paga única, autorizada pelo Felipe em 06/11 ~00h55 na janela do SIDEB (dias úteis
06h–21h BRT). Alvo próprio: CNPJ `63112970000107`.

- Execução: `php artisan consulta:smoke-fonte cnd_estadual --cnpj=63112970000107 --uf=SP --force`,
  06:04:45 BRT, sem lote, sem débito de saldo e sem persistir. Slug `sefaz/sp/certidao-debitos`,
  params montados pela própria `CndEstadualFonte` — `cnpj`, `uf` e o par `login_cpf`/`login_senha`.
- Resultado: `code=200`, `billable=true`, `header.price="0.28"`, `data_count=1`. Certidão
  **negativa** nº `69D7A3EF3FB6C`, emissão 06/11/2026, validade 04/02/2027, "não constam débitos",
  com `site_receipt` em PDF. `remote_ip=179.199.144.223` (o nosso).
- 🔴 **O preço real do slug é R$ 0,28, não os R$ 0,24 autorizados.** A autorização foi dada em cima
  da estimativa antiga; o cobrado veio no `header.price` da própria resposta. Diferença de R$ 0,04
  numa chamada única, registrada aqui para não virar premissa errada na próxima conta.
- Tempo: **32,85 s** de parede, dos quais `elapsed_time_in_milliseconds=30989` dentro da
  InfoSimples. É o custo de autenticar no gov.br E emitir, por pedido.
- 🔴 Isto fecha a pergunta de qual credencial a revenda usa: ela aceitou a NOSSA, sem `606`
  (credencial ausente) e sem `620` (autorização manual pendente, como o MG exigiu). A exigência de
  login em SP está **medida**, e o caminho pago está homologado para SP.
- Evidência privada: `assets-privados/smokes/2026-11-06-sefaz-sp-revenda-cnpj-proprio/resposta.json`
  (`sha256 498b66a492370ce2f50d8622aa295c5c39815fed2b441743915c62a253e02693`), com
  `login_cpf_md5`/`login_senha_md5` redigidos — MD5 de credencial viva não fica em artefato.

## 2026-11-06,06h02 — cadeia A1 em HTTP puro parou em 431, antes do gov.br; R$ 0

Execução única, R$ 0, zero rede paga: `ferramentas/sefaz-sp-autenticar-a1.mjs`, dentro de
`oficialdata-rpa-sp-autonomia-1` (contêiner preservado, Chrome logado intacto).

- Desfecho `INDETERMINADO_SEM_REPETICAO`, `http=431`, `post_certificado=0`, `total_ms=249`,
  7 saltos. **Nenhuma emissão, nenhum solver, nenhum POST de certificado.**
- Marcos: `www4.fazenda.sp.gov.br` 302 (90 ms) → `www.identityprd.fazenda.sp.gov.br` 302×4
  (43/35/15/14 ms) → `idp.sp.gov.br` 303 (39 ms) → `idp.sp.gov.br` **431** (11 ms).
- 🔴 O 431 é "Request Header Fields Too Large" e a causa está medida nos artefatos cifrados: o
  Keycloak do `idp.sp.gov.br` devolve `KC_RESTART` com **5.888 bytes**; com `AUTH_SESSION_ID` e o
  cookie de afinidade o header `Cookie` fica em **6.036 bytes**, e o `location` do mesmo 303 traz
  uma URL de **3.422 bytes** (o `client_data` carrega o estado inteiro). ~9,5 KB de requisição em
  **HTTP/1.1** — acima do buffer de cabeçalho da borda, que respondeu sem `server` e com corpo
  vazio.
- 🔴 **Não é limite do órgão e não responde a pergunta do captcha.** A cadeia nem chegou ao
  `sso.acesso.gov.br/login`, logo `CAPTCHA_EXIGIDO_NA_ENTRADA_CERTIFICADO` segue **não medido**. O
  navegador passa por essa mesma camada porque negocia HTTP/2, onde o cabeçalho vai comprimido por
  HPACK e os limites são outros. É defeito do nosso transporte, não recusa da origem.
- Artefatos cifrados (aes-256-gcm) em `/estado/sefaz-sp/a1-20261106-0605` dentro do contêiner:
  8 arquivos, um por salto. Chave derivada do `RPA_TOKEN`; nada em claro, nenhum valor de cookie.

## 2026-11-06,16h02–17h15 — cadeia A1 própria: 5 execuções, R$ 0, zero POST respondido

Todas sem emissão, sem solver, sem gasto externo e com o contêiner `oficialdata-rpa-sp-autonomia-1`
e o Chrome logado preservados. Artefatos cifrados (aes-256-gcm) em `/estado/sefaz-sp/a1-2026110
6-{0605,h2,1615,1620,1632}` dentro do contêiner; chave derivada do `RPA_TOKEN`, nada em claro.

| Hora | Transporte | Onde parou | O que provou |
|---|---|---|---|
| 06h02 | HTTP/1.1 | `431` no `idp.sp.gov.br` | teto de cabeçalho; defeito nosso, não recusa da origem |
| 16h12 | HTTP/2 | `431` no mesmo salto | protocolo NÃO era a causa; hipótese derrubada pela medição |
| 16h15 | + teto de cookie | `500` no login do gov.br | `431` resolvido; cadeia alcança o gov.br |
| 16h16 | + `Domain` último | `500`, afinidade de pod de pé | ingress preservado (sem `Set-Cookie` novo no salto) |
| 16h25 | + identidade de navegador | **formulário do certificado LIDO**, POST montado | 🔴 **não há captcha no login por certificado**; morreu no nosso PKCS12 |
| 16h32 | + A1 em PEM | F5 Shape no `/authorize` | anti-bot acordado pela nossa própria cadência |

Sonda auxiliar de leitura (endpoint público `.well-known/openid-configuration`, zero ato, R$ 0):
o bloco de cabeçalho do `idp.sp.gov.br` passa com ~7 KB (`406`) e devolve `431` a partir de ~8 KB,
com e sem `user-agent`, em HTTP/1.1 e em HTTP/2.

🔴 **O POST do certificado nunca foi respondido pela origem.** Em 16h25 falhou localmente antes de
sair (`Unsupported PKCS12 PFX data`); em 16h32 a cadeia parou antes do `/login`. Uma sexta tentativa
espaçada estava agendada para ~17h21 e foi **encerrada sem rodar** com a decisão de parar a frente.
Não registrar aceitação do A1 como medida: ela não existe.

## 2026-11-06,17h32 — o POST do certificado FOI respondido: `302` → `400`, hCaptcha

Sexta execução, uma só, 64 min depois do último contato (16h32), dentro da janela útil do SIDEB.
R$ 0, **zero emissão**, zero solver, zero gasto externo. Um POST de certificado, sem repetição
(`CERTIFICADO_SP_SEM_REPETICAO` barrou a segunda tentativa da máquina de estado). Contêiner
`oficialdata-rpa-sp-autonomia-1` e Chrome logado preservados; nada recriado. Artefatos cifrados
(aes-256-gcm, chave derivada do `RPA_TOKEN`, nada em claro, nenhum valor de cookie/CSRF) em
`/estado/sefaz-sp/a1-20261106-1738`, 15 arquivos.

| Etapa | Medido |
|---|---|
| Transporte por host | `www4` http/1.1 · `identityprd` h2 · `idp.sp.gov.br` h2 · `sso.acesso.gov.br` http/1.1 · `certificado.sso.acesso.gov.br` http/1.1 (ALPN antes do ato) |
| F5 Shape | só o cookie `TS4666e2e5027`, **sem desafio** — o espaçamento resolveu |
| A1 no TLS | `bytes_chave: 1704`, `certificados: 4`, `origem: pkcs12-legacy-em-memoria` |
| Página lida antes do POST (`a1-10`) | `GET sso.acesso.gov.br/login` **200**, já exibindo `FERL0010000`; `hcaptcha` ×45 e 1 `sitekey` na MESMA página do `login-certificate` |
| POST do certificado (`a1-14`) | `POST certificado.sso.acesso.gov.br/login?client_id=idp.sp.gov.br&authorization_id=…` → **302**, `content-length: 0`, **sem `set-cookie` de sessão** |
| Retorno (`a1-15`) | `GET sso.acesso.gov.br/login` → **400**: `FERL0010000` “Não foi possível validar o hCaptcha” + `ERL0033600` “Ocorreu um erro na requisição” |

🔴 **Desfecho: o gov.br exige validação de hCaptcha no servidor para o login, inclusive na rota do
certificado.** Fecha com 05/11,17h48 (token de hCaptcha resolvido → `400`/`ERL0000900`): com token
ele recusa, sem token ele recusa. A leitura de 16h25 (“não há captcha no login por certificado”)
media ausência de CAMPO no formulário, não ausência de exigência — **corrigida**.

Limites desta medição: não separa “certificado recusado” de “contexto sem hCaptcha válido”, porque a
página já vinha com o erro; o `302` sem `set-cookie` prova apenas que **nenhuma sessão nasceu**.
Nenhum solver foi executado, nenhum cookie alterado, nenhum JavaScript do gov.br modificado.

## 2026-11-09,20h42 — cadeia inteira pelo ISP BR, e o F5 Shape barrou ANTES do certificado

Primeira corrida do A1 por egresso declarado (`RPA_SP_PROXY=isp`). R$ 0, zero emissão, zero solver,
**`post_certificado: 0`**. Guardas `CERTIFICADO_SP_SEM_REPETICAO` e `FORA_JANELA_SP` no lugar.

| Etapa | Resultado |
|---|---|
| Controle neutro de egresso | `200`, `ip=200.234.132.153`, `AS10704 ML Telecom`, `BR`, **`confere: true`** |
| `www4.fazenda.sp.gov.br/SIDEB/.../EmitirECND` | `302` → STS da SEFAZ (http/1.1) |
| `identityprd` LoginPortalSSO → Account/Login → IDP_SP.SSO | `302`/`302`/`302`/`302` (h2) |
| `idp.sp.gov.br/.../auth` | `303` → broker govbr (h2) |
| `idp.sp.gov.br/.../broker/govbr/login` | `303` → `sso.acesso.gov.br/authorize` |
| `sso.acesso.gov.br/authorize` | `302` → `/login?client_id=idp.sp.gov.br&authorization_id=1a1c2b17547` |
| `sso.acesso.gov.br/login` | **`200`, 7.306 B — desafio JS do F5 Shape** |
| Desfecho | `FALHA_SEM_REPETICAO` / `ENTRADA_CERTIFICADO_SP_AUSENTE` |

🔴 **O `200` final NÃO é a tela de login.** Marcadores lidos no artefato decifrado: `bobcmn`,
`failureConfig`, `TSPD`, `ie9rgb4` presentes; `<form>`, `<input>` e o título do gov.br **ausentes**;
`set-cookie` de três cookies `TS*` com `Max-Age=30`. Cliente HTTP puro não executa o JS, então não
existe entrada de certificado para extrair — o `ENTRADA_CERTIFICADO_SP_AUSENTE` é veredito do
**desafio**, não da origem e não do hCaptcha. **A corrida não respondeu a pergunta do score.**

🔴 **E ela derruba a afirmação de 06/11: o F5 Shape NÃO se resolve com espaçamento.** Havia **3 dias**
de silêncio (último contato real 06/11,17h32) e ele desafiou igual. A variável que mudou foi o
EGRESSO — 06/11 saiu direto e passou com só o cookie `TS*`; hoje saiu pelo ISP e foi desafiado. Ou o
F5 pontua pior a faixa do IPRoyal, ou o desafio é rotativo; **com uma corrida de cada não se separa
as duas**. Não repetir a frase "64 min de silêncio bastam" como se fosse mecanismo conhecido.

- 2026-12-06 — Certidão Única SIDEB localizada no catálogo por PGE-SP na chave estadual existente. Piloto limitado aos dois CNPJs medidos. Suíte local com 10 testes aprovados, sem nova emissão externa.

- 06/12/2026 — SIDEB: reconexão ao Chrome dedicado antes da emissão quando o transporte cai. Teste local cobre perda de conexão e ato anterior pendente. Monitor de autonomia parado desde 23/11; login atual não comprovado.
- 06/12/2026 — Inclusão individual autorizada no piloto SIDEB para o alvo do lote 1268. Após preparar o navegador, o serviço informou AGUARDANDO_HUMANO. Nenhuma emissão iniciada.
- 07/12/2026, 18h59 — Certidão Única do alvo do lote 1268 com login humano por certificado no Chrome
  `:95` (VNC só para o IP do operador, fechado depois). Origem respondeu `resultado=Positiva`
  ("débitos vinculados ao documento pesquisado"), sem PDF a baixar; R$ 0. O robô esperava PDF e
  devolveu `RESULTADO_INDETERMINADO_SEM_REPETICAO`, deixando `ato-a-conferir.json`; conferido à mão
  e arquivado na pasta do ato. "Ver Débitos" exige procuração (MGP). Sessão das 14h20 caiu antes
  das 18h54, como o teto de 1 h previa. Corrigido no robô: positiva vira `estado: POSITIVA`.
- 08/12/2026, 09h10 — Relogin automático no SIDEB pelo e-CNPJ: cópia de teste de
  `ferramentas/govbr-relogar-certificado.mjs` com entrada `.../EmitirECND`, Chrome `:95` com a
  sessão caída (sonda `AGUARDANDO_HUMANO`). Certificado escolhido pela política managed, hCaptcha
  por GridTask do 2Captcha: 2 rodadas, R$ 0,04, ~46 s; sonda seguinte `FORMULARIO_AUTENTICADO`.
  Sem emissão. Autorizado pelo Felipe.
- 08/12/2026, 09h37 — Primeira emissão por CPF no SIDEB (caso de cliente do lote 1289, pedido do
  Felipe), feita à mão no Chrome `:95` com a sessão do relogin automático das 09h10, um clique, R$ 0.
  Formulário oferece `CNPJ Base` e `CPF` (campo `#cpf`, 11 dígitos). Resultado `Negativa`, PDF
  original baixado pelo link `BaixarCertidao` (`tipoCertidao=Negativa`). Diferença medida: no PDF de
  CPF a data sai em dia/mês (`08/12/2026 09:37:19`, igual ao `dataHora` da URL); no de CNPJ (02/11)
  saía em mês/dia. Suporte a CPF na fonte fica para depois, com essa data conferida.
- 08/12/2026, 10h22 — Primeira emissão pelo caminho novo (#278 no ar): pedido ao atendente 3018 com a
  sessão caída; o serviço relogou sozinho (livro `/estado/govbr-manter`, grupo `sefaz-sp`, 2 rodadas,
  R$ 0,04) e emitiu a negativa do CNPJ da casa em 77 s (nº 2509446744984, sha256 `e32298e1…`). O
  Laravel recusou o PDF: a data agora sai em dia/mês (`08/12/2026 10:23:23`, igual ao link); em 02/11
  saía em mês/dia. Leitor passa a aceitar os dois formatos quando casam com o instante do link.
- 08/12/2026, 14h51 — Primeiro pedido por CPF ao atendente 3018 (release `397ade6b`, CPF do dono)
  voltou `PEDIDO_INVALIDO` na fronteira, antes de qualquer ato: o registro de pedidos aceitava só 14
  dígitos. Nada emitido, R$ 0. Conserto: CPF passa na fronteira só para SP.

## 15/12/2026, 14h47: positiva com efeito de negativa

O pedido do incidente redirecionou para `CertidaoEmitida` com
`resultado=PositivaComEfeitoNegativo` e `dataHora=15/12/2026 14:47:42` BRT.
O atendente devolveu `RESULTADO_INDETERMINADO_SEM_REPETICAO` e registrou
`ato-a-conferir.json`. Os pedidos seguintes recebiam `CONFERIR_ATO_ANTERIOR`
inclusive para outros alvos.

Conferência manual de leitura no Chrome do SP em 15/12, na aba já aberta.
O texto informou a emissão da certidão positiva de efeito negativo e mostrou
a base do alvo. O link **Baixar eCND** estava no DOM, recolhido no painel
de detalhes. `tipoCertidao=PositivaComEfeitoNegativo`, base, horário e
identificador coincidiam com a URL do resultado. A inspeção foi de leitura,
sem abrir nova página, clicar, baixar ou emitir. Gasto adicional de R$ 0.
O marcador em produção ficou preservado para a migração da versão.

Os testes locais simularam o download por um clique, o resultado sem PDF e a
positiva simples. A transferência real dos bytes da certidão do incidente
segue sem medição nesta tarefa.

## 16/12/2026, 09h06: prova da versão do PR #462

`cnd-estadual:smoke-direta SP --cnpj=63112970000107 --confirmo`, release `c7e80dc96f8372d5` no atendente 3018, sessão
reconectada pelo `/sefaz-sp/preparar` sem relogin. Negativa, código `1299E8A7F3F02`, emitida 16/12/2026 09:06:14, validade
16/03/2027, data do PDF conferida com o `dataEmissao` do portal, sha256 `bf72c00d…`. 15,6 s, R$ 0 de origem, sem captcha.
