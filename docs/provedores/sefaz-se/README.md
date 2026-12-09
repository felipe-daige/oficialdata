---
status: concluido
atualizado: 2026-12-09
owner: OficialData
tags: [provedor, sefaz-se, cnd-estadual, robo-proprio]
---

# SEFAZ-SE: CND estadual própria, aberta para CNPJ e CPF em 09/12/2026

[Origens](../origens.md) · [Matriz27UFs](../sefaz-estaduais/portais-uf.md)

## Estado atual (09/12/2026)

**Aberta.** Gate `cnd_estadual_direta_se`, tela e API (`cnd-estadual-se` e a unificada com `uf=SE`).
Sem captcha, R$ 0 por pedido. O A1 da casa só serve para ENTRAR no portal: logado com ele, o
SicEmissao emite a certidão para qualquer CPF ou CNPJ digitado.

- **Prova de terceiro (decisiva):** logado com o nosso A1, certidão emitida para o CPF do dono,
  nº 795055/2026, 40 s. O PDF identifica o solicitante pelo documento pedido, sem citar a casa.
- **Caminho completo do sistema:** `RpaClient::sefazSeCertidao` (params do job: `pedido_id` UUID v5,
  `responsavel_id`) → atendente `rpa-cjf:3028` → PDF conferido pelo provider novo:
  CNPJ da casa nº 795128/2026 (33 s) e CPF do dono nº 795131/2026 (24 s), ambas negativas,
  validade 30 dias. Detalhe no [ledger](smokes.md).

### Contrato medido

| Etapa | O que acontece |
|---|---|
| Entrada | `portais-fazendario…/modulo?sistema=SERVICOSONLINE…` (`ENTRADA_SE` em `login.mjs`) |
| Login | SSO Keycloak `fazendario`, botão "Certificado Digital" → navegação a `portal-cert`, que pede certificado cliente. O Chrome não tem o A1: essa navegação é segurada com página local e refeita em Node (mTLS com o PFX, intermediária pública Sectigo R36 só neste cliente, sem seguir redirect). O 302 é o callback do broker, aberto no Chrome |
| Vínculo | `/vinculos` → card "Empresa Não Inscrita" do CNPJ da casa → OK. Confirmado por `POST mudar-vinculo` 204 seguido de token 200 |
| Formulário | iframe `sic-emissao…/private/certidao-negativa`, botões Inscrição Estadual / CPF / CNPJ, campo `cdPessoa` com máscara |
| Emissão | `POST sic.apps…/api/v1/certidaoNegativa/emitirCertidaoNegativa` `{cdPessoa, tpPessoa}` com bearer do aplicativo. `tpPessoa`: CPF=`PF`, CNPJ=`PJN`, IE=`PJC` (enum do bundle). Resposta `201`, `cdRetorno 201`, `dados.{nrCertidao, anoCertidao, templateCertidao, tpCertidao, nrAutenticacao, dtEmissao, dtValidade}` |
| PDF | `GET integracao-fazendario…/report/fazendario/sic/imprimirCertidao/{template}?nrCertidao&anoCertidao` (só esses dois; `cdPessoa` extra dá 500). O aplicativo baixa sozinho; o robô usa esse corpo e, se faltar, faz o GET com o bearer da emissão |
| Modelos vistos | `SIC_CertidaoNegativaPNCNaoCad` (PJ não inscrita, com a frase "não está inscrito no Cadastro de Contribuintes") e `SIC_CertidaoNegativaPFNaoCad` (PF) |

**Armadilhas medidas em 09/12:** clique no tipo antes do Angular ligar o botão não seleciona nada
(o robô repete até o campo aparecer); a máscara engole a 1ª tecla se a digitação começa logo depois
do foco (o robô pausa, digita devagar e confere os dígitos).

### Desfechos

- `SUCESSO`: PDF original; provider confere identificação do solicitante, número, datas (30 dias) e
  autenticação (`CertidaoSeDocumento`) e arquiva.
- `SE_NAO_EMITIU`: a origem respondeu sem certidão; vai ao cliente como falha sem cobrança, com a
  mensagem da origem. **Ainda não visto:** modelo positivo, contribuinte inscrito (CNPJ com IE) e
  texto da recusa. Certidão que não seja "Negativa" não é lida (null → retry), para não inventar
  veredito sem modelo medido. Primeiro caso real desses define o próximo passo.
- `SE_FALHOU_SEM_PDF`: login, formulário ou PDF falharam; repete até 3 vezes por pedido (reemitir em
  SE não custa e só gera outra certidão do mesmo alvo).

### Operação

- Código: `docker/rpa/src/sefaz-se/` (`login.mjs`, `certidao.mjs`; `certificado.mjs` fica porque o SP usa).
- Atendente: unit `oficialdata-sefaz-se` (`docker/rpa/infra/oficialdata-sefaz-se.service.in`), em
  `oficialdata-rpa-cjf-1`, porta 3028, `node --openssl-legacy-provider` (PFX com RC2 legado), release
  em `/estado/sefaz-se-api/releases/<sha8><hash8>`, pedidos em `/estado/sefaz-se-api/atos`.
- Senha do A1 em `/etc/oficialdata-sefaz-se.env` (root:600); PFX do sistema em `/dados/app/private/certificados/sistema/`.
- `.env`: `RPA_SEFAZ_SE_BASE_URL=http://rpa-cjf:3028` (`pronta()` exige).
- O A1 vence em 24/08/2027: renovar antes, ou SE para.

### Histórico: piloto antigo (removido em 09/12/2026)

As seções abaixo descrevem o piloto de 04 a 06/11/2026 (contêiner `oficialdata-rpa-se-autonomia-1`,
checkpoints cifrados, observação noturna, só o CNPJ da casa). O código desse piloto saiu do
repositório em 09/12/2026, substituído pelo robô acima; as provas continuam em `assets-privados/`.

## 05/11,20h31 — recuperação pelo job normal comprovada; reentrada discriminada

As provas de **emissão nova721856/API21**, recuperação719570/API22 e recuperação após reinício
19h08 permanecem preservadas. Não houve outra emissão. A observação06/11,06h10 ainda é futura:
horário conferido nesta rodada05/11,20h20–20h35; timer ativo, mesma ocorrência/sem reagendamento.

### Diagnóstico real e correções locais

- **API23:** a instrumentação reproduziu uma segunda navegação principal `GET/document` ao
  destino certificado **antes do retorno mTLS**; URL inteira/state/nonce idênticos ao primeiro
  pedido, comparados em memória. Não era iframe, nova transação nem expiração demonstrada.
  Sequência sustenta repetição após abortar a navegação que delegamos ao cliente mTLS.
  Guarda marcou `CERTIFICADO_SE_DESTINO_REPETIDO`; implementação ainda selecionou contexto
  depois da falha e ficou presa na limpeza. Chrome descartável e servidor nominal encerrados
  porPID/argv conferidos; API terminou615/sem documento. Perfis humanos não tocados.
- Correção: navegador recebe **página local de espera**, sem estado autenticado, no lugar do
  aborto inicial. Ela não é resposta da origem/mTLS nem comprova login; exige o únicoGETmTLS
  real302 e callback oficial, grants/contexto/refresh. Falha agora interrompe antes do vínculo,
  e encerramento de interceptação/pendências tem prazo; segunda autenticação continua recusada.
- **API24** distinguiu outra requisição: `GET/favicon.ico`, tipo `other`, estava sendo classificada
  como segundo certificado. A1real302, mas guarda interrompeu antes do contexto; sem documento615.
  Corrigido apenas o recurso decorativo exato, que **permanece bloqueado** sem invalidar autenticação;
  link de ícone local evita solicitá-lo. GETdocument, query/state, outra rota ou método não ganham
  exceção. Tentativas23/24 e suas reservas não foram repetidas nem apagadas.

### API25 — fluxo normal da aplicação, recuperação real e entrega privada

- [x] Conta comum9390000000051 em banco/fila/storage privados existentes, orçamento200/aceite202,
  fila1→worker normal→providerPHP→rota normal`POST /sefaz-se/certidao`, uma chamadaRPA.
  Preparação nominal importou retorno201/checkpoint da **certidão já existente719570**, com
  proveniência cifrada; nenhum201/novo pedido foi fabricado ou emitido nesta rodada.
- [x] GET com bearer antigo **401 real**→A1mTLS302→grants200→contexto204→refresh200 posterior→
  GETreport200. Nenhum humano, solver ouPOSTemissor. Documento arquivado pelo provider e
  downloadAPI200:211290bytes, SHA256
  `20ac5794f327a73eced3d160036b1c69ca3497f3189948e545e89c5614921ae0`.
- [x] ParserLaravel e comparação textual:719570/2026, CNPJ63.112.970/0001-07, autenticação
  20261105HLQMWJ, emissão05/11 **02:25:22**, validade05/12, mesmo escopo/PJnãoinscrita;
  só rodapé impresso20:31:17 mudou. Original nativo, sem sobrescrever os anteriores.
- [x] Replay manteve protocolo/ledger, conflito422, outra conta9390000000052 recebeu404 em
  status/PDF, fila0, tokens temporários revogados; fim20:31:19BRT. HTTP pelo KernelLaravel,
  não nova prova de transporteHTTPS externo. Resultado não é replay local: houve401/A1/GET200.

A falha19h05 não tinha o tipo/URL adicional registrados; as reproduções23/24 esclarecem falhas
locais atuais, sem provar retrospectivamente qual delas ocorreu naquela tentativa.

Total23–25:4GETreport(3×401+1×200),3GETsmTLS302,0POSTemissor; amostras não medem taxa de sucesso
ou capacidade sustentada. API23 falha é mantida mesmo tendo contexto204 posterior ao erro.
O diagnóstico sustenta duas falhas locais específicas, corrigidas e seguidas da entregaAPI25;
um sucesso posterior não encerra outros modos de falhaSSO/estabilidade/noite.

Runtime nominal em`oficialdata-rpa-se-autonomia-1`, release
`/estado/sefaz-se/job-recuperacao-release-20261105-2035`, manifesto
`3eb06addb7d4eaa95d3a15f8ecfd16e7a915249c4eb0421ac956916b80bfdb47`, porta interna3037,
base`/estado/sefaz-se-api/recuperacoes-job-20261105-3`; somente intenção/donoAPI25, emitirfalse.
`ferramentas/sefaz-se-recuperador-job.mjs` torna a preparação e rota reproduzíveis; runtime geral
não foi provisionado e o supervisor de display não reinicia esse servidor após queda do container.

**Noite preservada, release corrigida:** unidade agora aponta a
`/estado/sefaz-se/observacao-release-20261105-2040`, manifesto
`83022704c6ec8676785ce653920feb7c4dc22c667d9cb7d893a4a2423a719817`.
Plano/horário06h10–06h25/credencial obtida19h08/limites até2GET+umA1/0emissão permanecem iguais.
Não iniciar antes nem reagendar automaticamente. Houve novas autenticações da mesma conta até
**20h31**: o bearer19h08 ficou semuso, mas não declarar a conta ociosa desde19h08. Se não houver
novo acesso, intervalo semuso da conta até06h10 será cerca9h39. Eventual401 pode envolver expiração
ou revogação por outro login; não atribuir causa exclusiva só ao horário. Sem tráfego dekeepalive.
Conferir resultado/documento após a janela; nenhuma conclusão noturna antecipada.

Provas: `assets-privados/sefaz-sp-entrada-se-job-20261105-2035`,225artefatos, manifestoSHA256
`fa3aeb5bf3104a048bc6fc8f04a98cf97d7bbb5dd2e30a9e9bf0121d7b9a877a`.
38testesNode/10arquivos (36SE+2SP) passaram. Nenhuma emissão nova, solver, proxy ou gasto externo.
Gates públicos fechados, abertura conjunta, perfisSP/PE e demais pendências preservados.

Log05/11,20h35 — captura distinguiu GETdocument repetido e favicon; correções validadas pelo
jobAPI25 até arquivo/download/isolamento, sem nova emissão; noite futura comrelease atualizada.

## 05/11,19h08 — recuperação A1 após reinício completo comprovada; noite programada

**Emissão nova pelo job já comprovada:** relida offline a reserva/captura daAPI21:
POST201/umPOST/umGET, **721856/2026**, original SHA256
`8dcc618b4cce730a078c2e364869a2d036493c161c8e919eca051af8910c6509`.
A prova não usa719570. Não foi necessária outra emissão nesta rodada. API22 permanece prova
anterior de recuperação de719570 até Laravel/arquivo/download privado e isolamento.

- [x] Reiniciado somente `oficialdata-rpa-se-autonomia-1`, mesmo container/mount/A1readonly/
  checkpoints/init. Reinício final **05/11,19:05:20.418BRT**, supervisor/Xvfb recuperados.
  SP dedicado e RPA humano mantiveram início/PIDs; humanoSP2193895/80983903 e
  PE1943430/73636973 conferidos. Nenhum perfil compartilhado, limpo ou reiniciado.
- [x] Três observações limitadas, sem reexecutar reservas anteriores: `reinicio-20261105-1910`
  recebeu401 e falhou localmente `Unsupported PKCS12 PFX data` antes de HTTPmTLS; faltava
  compatibilidade legada por processo. Verificado offline: mesmoPFX falha sem a opção e
  funciona com `node --openssl-legacy-provider`. Não se desativa validaçãoTLS/hostname/CA.
  `conferirTlsCertificadoSe` valida suporte antes da rede; unidade reproduz a opção.
- [x] `...1915`:401→A1HTTP302→grants200, mas reentrada ao destino certificado antes de contexto.
  Guarda interrompeu `CERTIFICADO_SE_DESTINO_REPETIDO`, sem segundoA1/sem GETfinal. Instrumentada
  captura de tipo/frame/cadeia para distinguir navegação principal, iframe ou outra requisição.
  **A causa desta reentrada continua aberta**: sucesso seguinte não comprova sua correção.
- [x] `...1920`: **19:07:49.769401→A1HTTP302→grants200→contexto204→refresh200 posterior→
  report20019:08:14.670**, fim19:08:15.053. Chrome novo após reinício, nenhum humano/solver,
  uma autenticação real e doisGETs nesta observação. Recuperou o documento existente719570;
  não foi emissão nova nem replay local. Esta prova foi pelo executor RPA controlado, **sem
  nova chamadaAPI/Laravel**; a integraçãoAPI22 continua prova distinta anterior.
- [x] PDF nativo211289bytes, SHA256
  `dcd13bbe5c180bc9c1b9b6e0368ca35065fc5a013997f5f7ebf2a3fa46860c4f`, salvo no checkpoint.
  ParserLaravel existente conferiu CNPJ63.112.970/0001-07,719570/2026, autenticação20261105HLQMWJ,
  emissão05/11/2026 **02:25:22** e validade05/12/2026. Mesmo escopo/PJnãoinscrita e conteúdo
  fiscal; só rodapé de impressão passou para19:08:14. Não sobrescreve originais anteriores.

Total da rodada:4GETreport(3×401+1×200),2HTTPmTLS reais e1reserva local sem envio;0POSTemissor.
Portas nominais3035/3036 não são relançadas pelo supervisor de display após reinício; não
prometer retomada automática geral dos servidoresAPI. A ferramenta nova é executada uma vez
sob comando/unidade, com emitirfalse, travas e reservas duráveis; o piloto geral permanece fechado.

### Observação noturna — 06/11,06h10 BRT, ainda sem resultado

Timer `oficialdata-sefaz-se-observacao.timer` habilitado/ativo, próxima execução conferida:
**06/11/2026,06:10BRT**, uma ocorrência, Persistentfalse/Restartno; janela de plano06h10–06h25.
Não existe tráfego SE de manutenção durante a espera. Plano exige ao menos8h desde a conclusão
19h08 (intervalo esperado cerca11h02), usa **o bearer obtido19h08**, não o antigo da madrugada,
e abre Chrome novo se o servidor o recusar com401. Não inferir TTL pelo JWT ou pela espera.

- Limites: uma observação, máximo2GETreport/umA1/zeroemissão, solver ou humano; timeout interno210s,
  externo240s, sem retry.401 pode autorizar A1;403/recusa/indeterminado interrompem e exigem diagnóstico.
- Sucesso funcional: credencial após ociosidade medida na origem; se401, A1/contexto204/refresh200 e
  GET200 do mesmo719570, original/hash, identidade/escopo/datas pelo parser. SeGET200 direto, comprova
  reuso naquele intervalo, **não** reautenticação. Só processoativo ou200 de login não satisfazem.
- Resultado `SUCESSO` do RPA ainda exige conferência documental pelo provider/parser; não tomar
  magicPDF isolado como homologação. Conferir depois da execução os envelopes e documento.
- Se não executar/gerar resultado até06h25, registrar observação perdida/falha do agendamento,
  sem reagendar automaticamente. Comandos: `systemctl status oficialdata-sefaz-se-observacao.timer`,
  `journalctl -u oficialdata-sefaz-se-observacao.service`; nenhum desses emite. Sem alarme externo.

Release`/estado/sefaz-se/observacao-release-20261105-1920`, manifesto
`2b7904be44d86e85037ba68f3d54c77546c933e33292e3662d1b97329cc3a22e`.
Plano`/estado/sefaz-se/observacao-noite-20261106.json`; resultado esperado em
`/estado/sefaz-se-api/observacoes/noite-20261106-0610/resultado-observacao.json`.
Código: `src/sefaz-se/observacao.mjs`, `certificado.mjs`, `autenticacao.mjs` e ferramenta
`ferramentas/sefaz-se-observar-recuperacao.mjs`; unidades reproduzíveis em`docker/rpa/infra/`.
Paths relativos de código acima partem de`docker/rpa/`. Reserva existente impede repetir a sonda.

**Autonomia observada:** uma recuperação A1 bem-sucedida após reinício, uma reentradaSSO falha
preservada; noite futura, sem disponibilidade contínua/TTL/capacidade demonstrados. Provisionamento
geral/reinício dos servidores de jobs, terceiros/desfechos, equivalência histórica e monitor funcional
continuam pendentes. Recuperação de documento não substitui nova emissãoAPI21 já comprovada.

Evidências: `assets-privados/sefaz-se-reinicio-sp-cadeia-20261105-1920`,126artefatos, manifestoSHA256
`60614f53b86cc41f89358ff79539209c1af038908853749870eb7af54a998ef9`.
31testesNode/8arquivos na release final passaram. Zero emissão nova/solver/gasto externo.
Gates públicos fechados/abertura conjunta, semfallbackpago; perfis SP/PE e demais pendências preservados.

Log05/11,19h15 — PFX local diagnosticado/corrigido, recuperação real após reinício até original
validado, observação noturna única instalada; falha intermitenteSSO preservada, nenhuma emissão nova.

## Recuperação 05/11,18h34–18h37 — A1 após401 até PDF e API22 comprovada

- [x] Corrigida confirmação nativa do vínculo em `autenticacao.mjs`: um único CNPJ próprio no
  mesmo diálogo, botão habilitado/visível/no viewport/sem obstrução, reserva antes de um clique.
  Select readonly é normal quando há um vínculo; não se remove disabled nem se fabrica POST.
  A falha17h53 permanece preservada: zero POSTcontexto, não uma recusa do servidor. A causa
  exata do clique anterior não foi isolada; a nova captura comprova o disparo e a aceitação.
- [x] **API22**, conta integradora comum9390000000021, banco/fila/storage privados existentes:
  orçamento200→aceite202→fila1→uma chamada RPA→A1GET302→callback/grants200→POSTcontexto204→
  refreshPOST200 posterior→**um GET real do report719570/2026**→arquivo privado→download200.
  Sem humano/solver e **zero POSTemissor**; runtime nominal3036/sem porta pública, emitirfalse.
- [x] A intenção de recuperação recebeu o retorno201 original e o401 real medido17h48, com
  proveniência/checkpoints cifrados; não foram uma emissão ou um401 novos desta rodada nem
  mock de resposta. O A1/contexto/refresh/GETreport desta execução foram reais. Reserva da
  falha17h53 intacta, sem reexecutá-la. Fluxo após credencial recusada validado neste escopo.
- [x] PDF nativo da origem **719570/2026**, CNPJ63.112.970/0001-07, autenticação20261105HLQMWJ,
  emissão05/11/2026 **02:25:22**, validade05/12/2026/30dias. Texto e imagem conferidos: negativa
  de impostos/taxas/multas administrativas, PJ não cadastrada, ressalva posterior; sem ampliarPGE.
  Report regenerou bytes:211289bytes, SHA256
  `fa1d9b6d9c0ad06d97c566978488c04b7274bd63755659d1f044ea615c068255`.
  Comparação com original anterior: apenas rodapé de impressão02:27:44→18:37:09 e metadado de
  criação; identidade, número, emissão, validade e escopo iguais. Não é hash idêntico nem nova
  certidão. Arquivo anterior preservado; novos bytes arquivados sem sobrescrevê-lo.
- [x] ReplayAPI mesmo protocolo/ledger intocado, conflito422; outra conta9390000000022 recebeu
  404 emstatus/PDF, fila0, tokens temporários revogados. Laravel pelo Kernel da aplicação;
  não é prova nova de transporte HTTPS externo. Processo novo com Chrome/rede proibidos
  recuperou o checkpoint e recusou outro dono: **replay local**, não outro GET/novo login.

`certidao.mjs` agora distingue `DOWNLOAD_ORIGEM_SEM_REEMISSAO` de `CHECKPOINT_SEM_REEMISSAO`
e informa origem/reautenticação nesta execução; ambos preservam `emissao_nova:false`.
Laboratório em `oficialdata-rpa-se-autonomia-1`, `/estado/sefaz-se/recuperacao-api-20261105-1840`,
servidor3036 e checkpoints `/estado/sefaz-se-api/recuperacoes-20261105-1840`; restrito a intenção/
dono, sem habilitar emissão geral ou alterar piloto3035. Não usar o servidor de prova como
supervisor/monitor funcional. Ajuste local de permissão do arquivo novo precedeu a execução;
falhas de preparação ocorreram antes da rede/reserva, sem atos adicionais na origem.

**Limites restantes:** recuperação após noite/reinício completo do executor autenticado,
provisionamento geral, terceiros/outros desfechos, PDFhistórico/equivalência, monitor e capacidade
sustentada. O replay de processo não substitui esses experimentos. Emissão721856/API21 anterior
continua concluída em seu escopo nominal;719570 nesta rodada é recuperação de documento existente.

Provas: `assets-privados/sefaz-sp-auditoria-se-recuperacao-20261105-1840`, 78 artefatos, manifesto SHA256
`6c565289a9036dcc205e97211d37018da9676f4db65939d0f84829e2b7c592c1`.
100 testes Node em 23 arquivos passaram; regressões locais não medem capacidade da origem.
Zero emissão nova, solver ou gasto externo nesta rodada. Gates públicos fechados, abertura
conjunta, perfis SP/PE e pendências das demais UFs preservados; sem fallback pago.

Log05/11,18h50 — recuperação A1 após401 comprovada até report/arquivo/API22, isolamento e replay;
PDF nativo regenerado com mesmo conteúdo fiscal, sem emissão nova ou intervenção humana.

## Continuação 05/11,17h48–17h54 — report401 e recuperação A1 preparada, ainda sem PDF novo

Uma sondagem GET do **report existente719570/2026**, sem emitir, usou a credencial cujo
`exp` anunciado venceu02:52:15BRT e recebeu **HTTP401**. A data do JWT foi apenas decodificada,
sem validação de assinatura; a recusa real comprova que essa credencial não recupera o report,
sem atribuir exclusivamente à expiração uma causa interna não publicada.

Implementado `recuperacao-autenticada.mjs`: somente após401 e intenção válida, reserva durável
antes do A1, um GET do report existente e zero emissão;403/erro indeterminado não disparam login.
Integração opcional `recuperarSessaoReport:true` na composição autenticada. Default permanece
desligado; checkpoint final já arquivado continua replay local sem rede. Queda após reserva
outra vez só permite inspeção, sem refazer autenticação/GET; fila/trava e dono preservados.

**Prova real da recuperação17:53:14→17:53:54:** A1GET302, callback e dois grantsPOST200,
vínculo próprio conferido no DOM. Após o clique, **zero POST mudar-vinculo** foi observado;
terminou `VINCULO_SE_SEM_CONFIRMACAO_SERVIDOR`, zero GET adicional de report/zero emissão.
Não é recusa de um POST pelo servidor: o pedido não foi disparado. Botão nativo constava
habilitado no HTML; causa do clique não concluído permanece aberta. Não repetir até diagnosticar.
Original719570 e novo721856/API21 anteriores permanecem íntegros e homologados no seu escopo.

Na rodada: um GETreport401, um A1mTLS,0POSTcontexto/0POSTemissor, nenhum humano/solver/gasto.
Código publicado apenas no laboratório `recuperacao-release-20261105-1800`; não mudou o piloto
nominal3035 nem o runtime compartilhado.96Node/23arquivos no conjuntoSP/SE passaram, incluindo
replay,401/403, reserva e isolamento; não comprovam a recuperação funcional interrompida.
Próxima evidência necessária: disparo/retorno do contexto e GET autenticado do mesmo documento,
identidade/escopo/datas conferidos, sem reemissão. Noite/restart/capacidade/equivalência permanecem.

Pacote `assets-privados/sefaz-sp-erl-se-report-20261105-1750`,54artefatos, manifestoSHA256
`822b0f1d37072d2172d5d942e1bf821ef2cbd5e7a32ce4a0db37c82698218a1b`.
Log05/11,17h58 — recusa401 real registrada, recuperação A1 implementada/testada localmente,
prova funcional parou antes do report; gates fechados/abertura conjunta e perfis SP/PE preservados.

## Continuação 05/11,16h49–16h52 — nova intenção integral pelo job/API privada

- [x] ProtocoloAPI21, conta comum9390000000011 em banco/fila privados existentes;
  orçamento200/aceite202, **uma chamadaRPA**. Sem mock da origem, perfil humano ou solver.
- [x] Composição nominal em`sefaz-se-piloto-a1.mjs`: A1mTLS uma vez→callback/grants nativos→
  vínculo próprio→POSTcontexto204→refreshPOST200 posterior→formulário→**umPOST emissor e
  umGET report**, guardas pareadas/checkpoints cifrados da mesma intenção.
- [x] Original **721856/2026**, autenticação`20261105GBUWPC`,212057bytes,
  SHA256`8dcc618b4cce730a078c2e364869a2d036493c161c8e919eca051af8910c6509`.
  Texto e imagem conferidos: CNPJ63.112.970/0001-07; emissão05/11/2026,16:50:47BRT,
  validade05/12/2026/30dias; negativa de impostos/taxas/multas administrativas, PJ não
  cadastrada e ressalva de cobrança posterior. Não há razão social nem coberturaPGE ampliada.
- [x] Provider/arquivo privado/status200/download200 preservaram bytes/hash. Replay manteve
  protocolo/ledger, conflito422, outra conta404 emstatus/PDF, fila1→0; tokens temporários
  revogados. EntradaHTTP pelo KernelLaravel da aplicação; não declarar esta rodada como
  nova prova de transporteHTTPS externo.
- [x] Outro processo recuperou o checkpoint novo com rede/Chrome proibidos, mesmohash e
  `emissao_nova:false`. É recuperação local; não é expiração de token nem reinício decontainer.
- [ ] Expiração completa/report com token vencido, noite/reinício autenticado, terceiros,
  outros desfechos, PDFhistórico/equivalência, capacidade e monitor funcional seguem abertos.

Executor nominal: `oficialdata-rpa-se-autonomia-1`, release
`/estado/sefaz-se/piloto-a1-20261105-1650`, porta interna3035/sem publicação externa,
uma intenção`8c3e6b08-81c2-5e0d-acc6-c03c53ed4408`/dono imutáveis; demais intenções recusadas.
Manifesto`8997e11be9b7ae55173692156c094fecc5d8e5f2dd4cc9e5ec3fafa724c07f72`.
Runtime compartilhado continuaemitirfalse; não abre gate nem configura emissão geral.
Nova emissão não usou o documento719570/API20, que permanecem preservados como prova anterior.

Evidências em`assets-privados/sefaz-sp-captura-se-job-20261105-1640/se/`, incluindo original,
capturas cifradas, metadadosAPI e replay; sem senha/A1/perfis/tokens.83testesNode/20arquivos
passaram; gasto externo incrementalR$0. Log05/11,16h52 — job integral nominal comprovado sem
humano, isolamento/entrega/replay conferidos; gatesfalse/abertura conjunta e semfallbackpago.

## Continuação05/11,15h49 — autenticador dojob validado sem nova emissão

`autenticacao.mjs` integra A1 oficial → callbackbroker → grantauthorization_code → seleção
do vínculo próprio “Empresa Não Inscrita” → POSTcontexto204 → refreshPOST200 **posterior**.
`criarAtendimentoAutenticadoSe` compõe esse autenticador e o formulário com captura cifrada
da própria intenção, dentro das travas existentes de pedido/navegador. Gate externo e autorização
nominal continuam separados; runtime compartilhado continua **emitirfalse/recuperação**.

**Prova real15:48:42→15:49:12 BRT,29,457s:** Chrome novo, uma chamada mTLS, umPOST de contexto,
nenhum humano; formulárioCNPJ próprio63.112.970/0001-07 normalizado eConfirmar habilitado.
Nenhum clique emissor/documento/solver nesta rodada. Não dependeu dos cookies do laboratório
anterior nem de perfil humano. OPDF719570/2026 anterior permaneceu211289bytes/mesmohash após
a manutenção; replay docheckpoint emprocesso novo, comrede/Chrome proibidos, devolveu o mesmo
PDF. Recuperação **local**, não outroGET daorigem ou provaAPI nova. Não confundir autenticação comprovada
com prova nova integral job→emissão→API, que ainda falta.

Falhas anteriores preservadas e corrigidas com captura discriminante:

- POSTRUM `/intake/v2/rum/events` nohostelastic era opcional; continuou bloqueado, mas deixou
  de contaminar a autenticação. OutrosPOSTs desconhecidos continuam recusados.
- `networkidle` terminou antes do redirectSSO; HTML final tinha o broker/login. Agora aguarda
  DOMterminal antes de interpretar ausência do botão como sessão reutilizável.
- RetornoOPTIONS não é confirmação; POSTcontexto204 não tem corpo. A captura não tenta mais
  ler esse corpo e exige refreshPOST200 posterior, em vez de aceitar token obtido antes do vínculo.
- Executor anterior acumulou207zumbis/limitePIDs atingido; semOOM observado. Laboratório antigo
  próprio encerrado comPID/início/perfil conferidos, depois apenas ocontainerSE dedicado foi
  recriado com **init:true**, mesmos mounts/checkpoints e A1readonly. Verificação posterior:
  zerozumbis, pids.events.max0/oom0, saúde técnicahealthy. SP/PE humanos não reiniciados.
  `init:true` entrou também no template fiscal; **não foi aplicado aoSP ativo** nesta manutenção.

Sete execuções instrumentadas: quatroGETsmTLS reservados, doisPOSTscontexto; as demais pararam
antes deautenticar. ZeroPOSTsemissores emtodas; erros não viraram sucesso nem produziram retry
cego. QuarentatestesNode locais passaram, incluindo204/OPTIONS, grants, identidade, checkpoint,
recuperação exclusiva, isolamento e duplicidade. Não ampliam capacidade daorigem.

**Próximo bloqueio:** provisionar a composição nominal noexecutor dejob e comprovar uma nova
intenção completa até odownloadAPI; recuperar report quando token expira, medir disponibilidade/
capacidade, terceiros/outrosdesfechos e equivalência histórica continuam pendentes. A prova
antiga de emissão e aAPI20 porrecuperação permanecem encerradas noescopo anterior.
Gates fechados/abertura conjunta, semfallback. Log05/11,15h49 — autenticador integrado e formulário
próprio reais semhumano; manutenção deórfãos aplicada somenteSE, gasto externo incrementalR$0.
Evidências e limites no[ledger](smokes.md).

## Estado05/11,02h44 — certidão719570/2026 original e API20

**Prova real nova:** A1/SSO e formulário nativo recuperados emRPA exclusivo; umPOST emissor
retornou201/cdRetorno201, certidão719570/2026/autenticação20261105HLQMWJ. PDF original211289bytes,
SHA256`d9904378772be8cf37135f7393cfc3d51d34c680cee8e29993c858301a88451a`, visual/texto conferidos:
CNPJ63.112.970/0001-07, emissão05/11/2026,02:25:22BRT, validade05/12/2026/30dias. Não há razão
social noPDF; identidade conferida peloCNPJ, sem inventar nome ou ampliar para terceiros.

**Cobertura medida:** negativa de débitos estaduais referentes a impostos, taxas ou multas
administrativas; declara não inscrição noCadastro deContribuintes deSE e ressalva dívidas
apuradas posteriormente. Não acrescentar coberturaPGE/dívidaativa por inferência.
Templateoriginal SIC_CertidaoNegativaPNCNaoCad, não impressãoHTML derivada.

**Cadeia comprovada:** emissão controlada peloRPA da intenção20 → recuperação real do report
existente → jobLaravel/API da conta comum9390000000001 → provider conferiuPDF → arquivo privado →
status/download200/mesmohash. Replay mesmo protocolo/ledgerintacto, conflito422, outra conta404
emstatus/PDF, fila1→0, uma chamadaRPA e tokens temporários revogados. Novo processo recuperou
somentearquivo comrede/Chrome proibidos e outro dono recusado. **Não é prova de emissão nova
integral nojob**: o ato aconteceu no navegador de laboratório; worker entregou porrecuperação.
Sem nova emissão para repetir validação já concluída.

### Contrato medido e proteção

Entrada oficialServiçosOnline → iframeprivadoSicEmissao; seletorIE/CPF/CNPJ, PJnãoinscrita
`tpPessoa=PJN`, campo`cdPessoa`. PrimeNG envolve oinputnativo; aguardar seleçãoCNPJ ativa,
inputnormalizado eConfirmar habilitado. Nenhumcaptcha noformulário emissor medido.

UmPOST `https://sic.apps.sefaz.se.gov.br/api/v1/certidaoNegativa/emitirCertidaoNegativa`, JSON
`{cdPessoa: "63112970000107", tpPessoa: "PJN"}`, autenticaçãoBearer nativa. Resposta201 contém
controle, número/ano/datas/texto/template. A guarda inicialmente barrou oOPTIONS antes de
qualquerPOST; prova cifrada post0/get0/sememissao.json autorizou uma retomada **da mesma intenção**,
com novo marcador imutável. A emissão201 seguinte foi capturada antes de liberar aoChrome;
guarda esperava200 e parou. Corrigido200/201; não reenviou emissão.

ReportoficialGET `https://integracao-fazendario.apps.sefaz.se.gov.br/report/fazendario/sic/imprimirCertidao/SIC_CertidaoNegativaPNCNaoCad`,
**somente `nrCertidao` e `anoCertidao`**, conformeModalVisualizarDadosPdf nochunkcommon.
PrimeiroGET de recuperação enviou campos extras e retornou500/rsUnknownReportParameter/cdPessoa;
segundoGET com a transformação nativa medida retornou200/PDF original. DoisGETs/umPOST no total,
nenhumsolver/gastoexternoR$0. Respostas/reservas antigas preservadas, sem reset ou reemissão.

Provider/parser/rotaRPA/API/fonte sobgate implementados; intençãoUUID/dono imutáveis, exclusão
porpedido/navegador e checkpointAES-GCM antes de transmitir. Resposta deve ter o mesmo
networkId/corpo; emissão indeterminada sem retorno só admite conferência/recuperação, nuncaPOST.
Runtime padrão está em **recuperação, emitirfalse**. Nova emissão exige integrar/provisionar
um autenticador oficial aojob; função de navegação não usa sessão humana implicitamente.

### Recuperação do navegador, equivalência e limites

O RPA compartilhado estava perto de3GiB e tinha contadores históricos deOOM; isso não determina
sozinho a causa doTargetcrashed. Novoscontainers isolados SP1GiB/SE1280MiB, /tmpefêmero,
supervisorXvfb, A1somenteleitura, zero perfis humanos/portas públicas. Nova coletaDOM seleciona
contentDocument doiframe quando está no mesmo processo, sem tomar oDOMdoportalpai e sem forçar
layout cominnerText. Formulário real foi lido e preenchido nesse ambiente; nofecho, zeroOOM
noscontainersnovos. Primeirorestart expôs travaXvfbantiga e foi corrigido naimagem/supervisor.
Healthcheck dessescontainers é técnico, não monitor de emissão funcional.

A [fonte atual publicada](https://infosimples.com/consultas/sefaz-se-certidao-debitos/) emite
CertidãoNegativaSE e aponta a mesma página institucional/entrada, admitindoCNPJ/CPF/IE.
Família e campos da negativaPJ conferem com o contrato público; **não foi encontradoPDFhistórico
SE do alvo noacervo pesquisado**, portanto equivalência histórica binária/desfechos/CPF/IE ainda
não comprovados. Não chamar aAPI paga para descoberta. Não vender esta amostra como toda cobertura.

- [x] Emissão própria719570/2026 e recuperação real deoriginal identificadas separadamente.
- [x] Job/API porrecuperação, arquivo privado/download/isolamento/replay comprovados.
- [ ] Job integral: autenticação/reautenticaçãoA1 → formulário → emissão → PDF sem operador técnico.
- [ ] Expiração completa/reloginA1 nojob, recuperação report com token expirado, outros alvos/
  desfechos/equivalência histórica, monitor funcional e capacidade sustentada.

Regressões finais86Node/12PHP/46asserções; testes locais não substituem as provas acima.
Gates novos/publicaçãoAPI fechados, abertura conjunta, perfisSP/PE preservados, semfallbackpago.
Log05/11,02h44 — original719570 eAPI20 porrecuperação comprovados; autonomia integral dojob,
capacidade e disponibilidade comercial permanecem pendentes. Provas no[ledger](smokes.md).

## Documentos neste diretório

- Este README: contrato parcial e condição para avançar.
- [Catálogo operacional](catalogo-operacional.md): chave, origem e executor.
- [Smokes](smokes.md): medições/custos/evidências.

## Descoberta04/11/2026,21h50–21h56 BRT

Chromium real descartável/CJF, sem perfil humano, credencial ou alvo; POSTs bloqueados antes do
envio. Zero emissão, solver ou custo externo. Quatro entradas distintas:

| Entrada | Comportamento medido |
|---|---|
| `/SitePages/emissao_certidao_negativa.aspx` | HTTP200, wrapperSharePoint; iframe `https://sic-emissao.apps.sefaz.se.gov.br/certidao-negativa` |
| Iframe diretamente | Shell200, Angular termina `/public/404`, “Página não encontrada”, sem formulário emissor |
| `/private/certidao-negativa`, publicada no bundle | Guarda nativa→SSO fazendário; HTTP400 “Parâmentro inválido: redirect_uri”, antes do login |
| ServiçosOnline da carta oficial | Portal pai→mesmoSSO, agoraHTTP200/“Entrar na sua conta”, opção “Certificado Digital” e form `kc-form-login`; sem autenticar |

A [carta oficial](https://www.sefaz.se.gov.br/SitePages/servicos_cidadao.aspx) publica a entrada:
`https://portais-fazendario.apps.sefaz.se.gov.br/private/portal-fazendario/modulo?sistema=SERVICOSONLINE&descricao=Servi%C3%A7os%20Online&menu=S88ddff7d`.
As páginas institucionais `/SitePages/certidoes.aspx` e `/SitePages/emissao.aspx` também deram200
noCJF; a primeira publica ligação ao portal pai. O erro do leitorweb externo não prova erro500
na infraestruturaRPA, cujoGET foi200.

**Correção:** `__REQUESTDIGEST`, `__VIEWSTATE` e reCAPTCHA da página externa não são contrato do
emissor atual. O iframe é outro aplicativo. O403 noiframe de statusKeycloak em navegador novo
não prova expiração ou credencial recusada. A entrada oficial evita o redirect_uri inválido da
rota isolada, sem alterar queriesOAuth, guardas ou sessões.

Main público2115114bytes/SHA256
`029660bd440d1b5919a68792f4fda4a6b07f064b8f1064284507aa155896f15c`:
pai `private`, guardaKeycloak, filha `certidao-negativa`; `public`403/404 e wildcard404.
Chunk545 carrega identificação e visualizaçãoPDF. Isso não é contratoPOST, PDF entregue ou
autenticação aceita. Nenhum endpoint protegido chamado à parte ou credencial embutida usada.
Bundle e capturas completos preservados cifrados.

## Condição para implementar

Na descoberta04/11 faltavam formulário/POST/documento. A rodada05/11 acima mediu esses itens e
entregou719570 porAPI/recuperação. Continuam pendentes autenticador integrado aojob, expiração
completa/recuperação com token vencido, equivalência histórica e capacidade/monitor funcional.
A1/refresh aceitos não encerram essas lacunas. Nenhum login humano solicitado.

- [x] Página/iframe/rotas e entrada oficial medidas emChromium, zeroPOST/alvo/custo.
- [x] Autenticação oficial por A1PJ próprio, contexto e refresh nativo medidos semVNC.
- [x] Formulário/POST201 emissor, documento próprio/provider/API/download porrecuperação.
- [ ] Expiração completa, jobautônomo, equivalência histórica/desfechos e capacidade.

Gates novos fechados, abertura conjunta/chave atual preservadas, sem fallback pago. SP/PE
mantidos nos mesmos perfis. RJ conserva a recusa explícita histórica; RO/AM/MS e outras
pendências intactas. Log04/11 — apósRR integral, SE avançou do wrapper para entrada oficial/SSO.

## A1 próprio e sessão nativa — 04/11,22h27 a 05/11,01h

O login oferece gov.br e “Certificado Digital”. A opção oficial redirecionou ao broker
`login-certificado` e ao host `portal-cert.apps.sefaz.se.gov.br`; handshakeTLS pediu certificado
cliente. No RPAprincipal, o A1 existente da própria OficialData foi conferido sem exportar chave
privada ou imprimir senha, válido até24/08/2027. Não houve uso dos perfis humanosSP/PE.

`src/sefaz-se/certificado.mjs` valida destino/callback/titular/prazo, reserva cifrada durável
antes de umGET mTLS, não segue redirects no cliente certificado e recusa segundo uso.
Primeiro preparo falhou por PKCS12/RC2 legado antes de rede; suporte legado foi limitado ao
processo leitor/cliente. TentativaTLS seguinte falhou por cadeia incompleta da origem:
`UNABLE_TO_VERIFY_LEAF_SIGNATURE`. A correção sustentada foi incluir **só nesse cliente** a
intermediária públicaSectigoR36 já existente, mantendo raízes/hostname/TLS verificados;
nenhuma alteração global deTLS/NSS ou 2FA.

Na tentativa3, umGET mTLS retornou302 ao callback nativo; Chrome completou broker/login e
trocaauthorization_code200. Servidor retornou200 emdetalhes/vínculos da própria empresa.
Em processos/Chromes descartáveis novos, cookies cifrados da **mesma autenticação** permitiram
reuso e POSTsnativosrefresh_token200. O servidor concedeu refresh_token/expires_in3600;
é duração anunciada do token, não duração observada máxima nem garantia de renovação ilimitada.

Seleção do vínculo existente “Empresa Não Inscrita” foi conferida peloCNPJ próprio e reservada
antes doPOST nativo `mudar-vinculo`:204, seguido derefresh200/detalhes-vínculo/perfis/sistemas200.
Não houve criação de vínculo. Uma primeira seleção foi barrada pela nossa guarda, e outra
parou antes doPOST por seletor ainda não pronto; não são recusas de credencial do órgão.
PortalServiçosOnline abriu móduloEmissão/CertidãoNegativa e iframeprivadoSicEmissao200.

Coleta posterior `form1` confirmou novamente token/detalhes/vínculo/menu/iframe200, mas a
avaliaçãoDOM do iframe terminou em **Target crashed** e não produziu o inventário de campos.
Preservar as respostas já capturadas: não chamar isso de expiração/autenticação recusada ou
contrato emissor comprovado. Próxima leitura precisa de capturaDOM limitada/instrumentação de
falha do renderer antes de outro ato. ZeroPOST emissor, zero documento, solver ou custo externo.

**Prova separada:** autenticação A1/reuso/refresh/contexto reais, sem intervenção humana;
emissão/provider/Laravel/API/identidade/escopo/datas/equivalência permanecem não homologados.
O A1PJ aceito aqui não prova aplicabilidade ao fluxo gov.br deSP. Segredos/URLsOAuth/cookies e
corpos preservadosAES-GCM; artefatos em `/estado/sefaz-se/mtls-20261105-{1,2,3}` e cópia privada
referenciada noledger. Três testes locais do cliente certificado aprovados; não são prova de
autonomia24/7. SP volta a ser prioridade; a sessãoSE não será mantida por emissões.
Log05/11 — alternativa oficial A1 autenticou semVNC e refresh nativo foi aceito; formulário
continua pendente após falha do renderer, gates fechados e pendências nacionais preservadas.
