---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [provedor, sefaz-se, cnd-estadual, descoberta]
---

# SEFAZ-SE — A1, emissão e API integral comprovados no alvo próprio; estabilidade pendente

[Origens](../origens.md) · [Matriz27UFs](../sefaz-estaduais/portais-uf.md)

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
