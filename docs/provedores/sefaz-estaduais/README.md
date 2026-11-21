---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [provedor, origem, sefaz-estaduais]
---

> **Seletor multi-origem:** este diretório descreve fontes que escolhem município, UF ou regional. Não representa um órgão único; contratos locais específicos ficam na instituição correspondente.

# Secretarias estaduais da Fazenda — seletor — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [CND estadual própria, UF a UF](caminho-proprio.md): spec do caminho próprio — invariantes, peças por UF, conhecimentos adquiridos e ordem proposta.
- [Portais de emissão por UF](portais-uf.md): matriz atual das27UFs/pendência concreta e URLs oficiais, preservando a sondagem pública datada de29/10.

**05/11,23h25:** [SP](../sefaz-sp/README.md) executou captura passiva sempausarGov/hCaptcha.
2305foiQR:generate200/verify401, contador encerrava cedopor confundirpolling comlogin;JSONstatus
não preservado,401pode serespera. RelatoQR0039300→CPF0000900 nãoéprova pareada.2315separadaCPF
encerrou por tempo com0POST, hipótesepós-captcha ainda aberta. ClassificaçãoQR/continuaçãoA1
corrigidas; monitor2335implantado exige recuperação oficial apósrestart/perdacookie, uma reentrada
reservada najanela/semloops, autenticador ainda nãohomologado.36Node,0emissão/solver/gasto/restart.
SEaguarda06/11,06h10, semnovasprovas; perfis/gates/abertura conjunta/semfallback preservados.

**05/11,21h50:** [SP](../sefaz-sp/README.md) identificou403 emaba antiga e confirmou entrada
nova200. ERL0000900 foi visto emcontextos novos, mas as duas tentativas monitoradas tiveram
interferência local(timeoutDOM noPOST/operaçãorecusada semcorpo): controle ainda inconclusivo.
Captura passiva gov.br preparada, nãoexecutada. Chrome dedicado reiniciado no mesmo perfil;
SessionGovProd não sobreviveu(16→3cookies); bugdetecçãoZ/X corrigido/aplicado ao monitor2150.
Entrada pós-restart→login200, sem autenticação/emissão. PE/SP humanos preservados; SEsegue
aguardando06/11,06h10.24Node+pilotoChromium local;0emissão/solver/gasto, gatesfechados/semfallback.

**Direção vigente05/11,21h05:** suporte externo retirado dos próximos passos por instrução
do usuário. ExperimentoSP preparado desde entrada oficial, perfil preservado; encerrou21h por
janela com0POSTidentificação/0confirmaçãocaptcha/0certificado. A hipótese de contexto antigo ainda
não foi testada apóscaptcha. VNC/aba daintenção encerrados; contexto não reutilizável. Próxima
preparação aguarda conexãoVNC real antes de criar transação, uma confirmação nova em janela útil,
sem solver/emissão; não presume causa. SE aguarda06/11,06h10, sem repetir provas. Gates/abertura
conjunta/perfis/pendências das demaisUFs preservados. [Estado](../sefaz-sp/README.md).

**05/11,20h35:** [SE](../sefaz-se/README.md) discriminou reentrada(GETdocument idêntico durante
mTLS) e favicon indevidamente fatal; correções seguidas de **API25 normal**401→A1→contexto204→
report200→arquivo privado/download/isolamento, sem nova emissão. API23/24 falhas preservadas.
Noite06/11,06h10 ainda futura, mesma credencial19h08/limites, release corrigida; conta usada até20h31.
[SP](../sefaz-sp/README.md) capturou entradaSIDEB→SSO→gov.br/login200 em contexto novo, semERL,
cliques/captcha/certificado. Hipótese de contexto recusado segue parcial; suporte para revisão/não
enviado. RN:Chromium semresultado no limite65s; DNSresolvido/TCP443timeout8s direto, semcontrato
emissor medido.38Node,0novaemissão/solver/proxy/gasto; gates/perfis/abertura conjunta preservados.

**05/11,19h15:** [SE](../sefaz-se/README.md) confirmou offline a emissão nova721856/API21
anterior e recuperou719570 porA1 após reinício completo às19h08, sem humano; PFX local corrigido,
reentradaSSO falha preservada. Observação noturna única06/11,06h10 preparada/ativa, ainda futura,
sem tráfego de manutenção nem emissão. [SP](../sefaz-sp/README.md): erro já existia17h40; primeira
resposta falha capturada é400final17h48, sem redirects intermediários. Hipótese discriminante e
diagnóstico/canal oficial apresentados, sem novo captcha/login/envio.31Node,0novaemissão/solver/
gasto; gates públicos fechados, abertura conjunta/perfis/pendências restantes preservados.

05/11,18h50 — SE concluiu recuperação real após401 por A1/contexto204/refresh200/GETreport
719570→API22/arquivo privado/download; zero emissão nova/humano/solver. Bytes do report
regenerados com apenas rodapé/data de impressão diferentes; certidão/identidade/datas fiscais
preservadas. SP auditou contexto/pareamento: falha antes do certificado;400 é final da cadeia,
não comprovadamente direto do POST. Captura futura preparada, rascunho de suporte não enviado.
100Node/23arquivos passaram; custo externoR$0. Gates fechados/abertura conjunta, sem fallback;
perfis SP/PE e demais UFs preservados. [SP](../sefaz-sp/README.md), [SE](../sefaz-se/README.md).

## Contrato e autoridade

05/11,17h58 — SP pareou captcha aprovado/token nativo com recusa400/ERL0000900 no gov.br;
causa do aceite permanece aberta, sem novo solver ou emissão. Monitor dedicado corrigido,
sem novas tentativas de login, admissãofalse. SE mediu report401/credencial vencida e preparou
recuperação A1; prova parou antes do POSTcontexto/novo GET. Provas anteriores preservadas,
96Node locais passaram. [SP](../sefaz-sp/README.md),[SE](../sefaz-se/README.md),[matriz](portais-uf.md).

### Segundo card, restrito a admin — 04/11/2026

Por instrução do Felipe, a vitrine passa a separar **CND Estadual** (oferta atual) e
**CND Estadual — própria** (`cnd_estadual_propria`, piloto administrativo). O segundo é oculto
para usuários comuns e valida o ator administrador no aceite e na fila. Escolhe uma UF por
alvo, preserva resultados separados e reutiliza as proteções de intenção/checkpoint existentes.
Não abre gates públicos, não usa fallback pago e não amplia o escopo homologado das UFs.
Contrato atualizado na [spec](caminho-proprio.md#o-que-muda-e-o-que-não-muda) e no
[catálogo](catalogo-operacional.md#piloto-web-administrativo--04112026).

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`.

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Retomada para sessão nova — 03/11/2026

**Direção05/11,17h10:** login humano completoSP agora autorizado; experimento de certificado
interrompido semPOST após revelarpreflightcheckcaptcha abortado. Observador daaba existente e
timer persistente dedicado240s instalados; aguardam prova do login/servidor, sem rede antes dela.
Autonomia/noite/restart/renovação não comprovadas, sem promessa de sessão eterna. Estado atual
em[SP](../sefaz-sp/README.md); SE721856/API21 integral nominal preservado, gates públicosfalse.

**Atualização05/11,16h53:** [SP](../sefaz-sp/README.md): preflight nativo hCaptcha corrigido
após captura discriminante; widget/imagens200 e semabortos locais na tentativa corrigida,
ainda0POSTA1/emissão/solver. Resolução visual aguarda operadorVNC conectado, sem repetir reservas.
[SE](../sefaz-se/README.md): novo job nominalA1→contexto→emissão721856→API21 privada integral,
umPOST/umGET, arquivo/download/isolamento e replay local emprocesso novo comprovados semhumano.
Expiração/noite/restart autenticado/report/capacidade/equivalência continuam pendentes;
83testesNode passaram, perfisSP/PE/gates públicosfalse/abertura conjunta preservados.

**Atualização05/11,15h49:** [SP](../sefaz-sp/README.md) teve sonda06h05 executada: login200 no
perfilnovo, wfresh0/max_age3600/promptvazio, semTTL/refresh comprovados. Experimentoe-CNPJ parou
nohCaptcha gov.br recusado/semimagem, antes domTLS; zero solver/emissão/gasto, VNC encerrado.
[SE](../sefaz-se/README.md) agora tem autenticador integrado validado: Chrome novo/A1/contexto204/
refresh200→formulário próprio semhumano/semnovaemissão; init aplicado somenteSE, PDF719570 íntegro.
Ainda falta emissão nova pelojobintegral; API20 anterior érecuperação. [Matriz27UFs](portais-uf.md)
preserva demaispendências, perfis humanosSP/PE/gates/abertura conjunta e semfallbackpago.
Log05/11,15h49 — quarentatestesNode locais; nenhum ato emissor novo ou mudança comercial.

Começar pela [seção de retomada na spec](caminho-proprio.md#retomada-para-sessão-nova--03112026):
objetivo, autorizações e limite histórico da preparação5fb4c4d2, matriz das 27 UFs, ordem e critérios
de interrupção. Depois ler [MS](../sefaz-ms/README.md), [RO](../sefaz-ro/README.md),
[SP](../sefaz-sp/README.md) e [PE](../sefaz-pe/README.md). MS já concluiu uma nova intenção
API privada com checkpoint cifrado/recuperação GET/PDF arquivado, preservando a antiga como
indeterminada. RO segue em diagnóstico; SP recuperou19h19 e tem mantenedor da aplicação
ativo desde19h25, sem emissão; PE equivalência parcial/recuperação abertas. AC bloqueado, PR congelado,
demais UFs preservadas na [matriz](portais-uf.md#matriz-atual-das-27-ufs).

- [x] Preparação documental nos arquivos existentes, manifestos conferidos offline; sem emissão.
- [ ] Homologação integral, capacidade/monitoramento e decisão conjunta de abertura pendentes.

Log 03/11/2026 — Retomada consolidada com evidências, freios de repetição, perfis/processos
e commits; nenhum novo handoff, emissão, login, solver ou manutenção.

## Frente anterior —03/11,21h55

MS: nova intenção privada9900000000001 comprovou API/fila/worker, checkpoint automático antes
do POST, GETImprimir302→Impressao200/original, arquivo/download200/isolamento/replay local.
Auditoria19h41 confirmou replay/API/download idêntico e outra conta404, rede bloqueada.
Tentativa antiga9800000000001 continua indeterminada; custo individualOCR desconhecido.
RO: segunda captura auditada, retorno302/erro genérico sem causa/referênciaPDF;
nenhum terceiroPOST/provider; capturaNetworkExtraInfo integrada/testada localmente. GO/BA/MT:
provas privadas preservadas; DF/MA: monitor passivo ativo, sem novos testes emissores.
SP: após login humano19h15 e retornoIDP sem contexto, entrada regular recuperouSIDEB200.
Lacuna de mantenedor periódico identificada no playbook: corrigida com GET da aplicação
em unidade separada19h25, pausa quando exige humano/diagnóstico, monitor integrado.
TrezeGETs autenticados até20h17/51min14s; login20h22 apesar da cadência, cookies/processos
preservados. Pausado/sem rede repetitiva; telemetria implantada em pausa eSPdedicado preparado,
sem restart3018/PE. Autonomia24/7 érequisito e segue não atendida, causa/renovação abertas.
PE: equivalência parcialGPF/Portal preservada, semCRF. AM: provider/APIprivada/RPA3021,
terceiro59142062, HTMLoriginal ePDFderivado/arquivos/download/isolamento/recuperação local
concluídos; equivalência negativa comhistóricoInfoSimples comprovada. Escala/outrosdesfechos
pendentes. CE: próximaUF, contrato público/Chromium medido semato. ROprecisa explicação/referência antes de terceiroPOST;
[matriz27UFs](portais-uf.md#matriz-atual-das-27-ufs) e [ledger](smokes.md) discriminam pendências.
Gates novos fechados, abertura conjunta e sem fallback pago. Sem trabalho comercial nesta etapa.

- [x] Retomada técnica16h executada: diagnósticoRO, checkpointMS e sondaSP testados, contratoAM ampliado sem emitir.
Log03/11,16h — detalhes e limites nos órgãos/[ledger](smokes.md);97testesPHP/1675asserções,
checkpoint final adicional e34Node locais, zero gasto novo. Pendências27UFs preservadas.

## Fotografia anterior — dois alvos, sessões e PB

Gates novos continuam fechados; própria63.112.970/0001-07 e Brasil Salomão44.230.464/0001-60
expressamente autorizados. Preço/cota/card/chave/fallback e abertura conjunta preservados.
AC bloqueado e PR congelado mantêm evidências e condições de retomada.

| UF | Funciona e foi medido | Capacidade/concorrência | Monitoramento e humano |
|---|---|---|---|
| AP | Dois originais corretos viaLaravel/R$0;6,86s e13,65s incluindo fila | Duas chegadas simultâneas, execução serial6754/6829ms, perfil isolado por pedido;sem carga sustentada | Sem sessão humana/TTL;status técnico disponível,sem canário funcional novo |
| SP | Recuperação19h: login semQR→callback500→reentrada regular/SSO200,sem outro login;novo originalC283221B19508/2,974s/R$0 arquivado | Dois alvos já emitidos sequencialmente;novo ato após recuperação,sem volume sustentado/agregado | Quatro autenticações humanas registradas neste dia;TTL nominal aberto,operação assistida ainda limita escala |
| PE | Sonda corrigida validada14:11;SSO recuperou sem QR;dois originais2,52/2,51s/R$0;IDs/bytes distintos/replay recusado | Sequencial;breadcrumb SPA não prepara outro ato:preflight impediuPOST,entrada regular nova funcionou. Sem volume ou preparo automático | DOM tardio não prova sessão servidor;ponte ativa,humano só se conexão/login exigir. Equivalência comercial continua aberta |
| PB | Ponte exclusiva3019/URL implantadas;própria+terceiro viaLaravel/arquivo,9,357/17,411s;API1069/HTTPS/PDF original/R$0 | Duas chegadas juntas,execução serial9,307/8,072s;perfis/PDFs isolados,replay/conflito/restart recusados sem ato novo;sem volume sustentado | Supervisor técnico ativo,sem canário funcional agendado;nenhuma intervenção humana nas amostras,captcha somente se ocorrer |

Monitor passivo30min concluído com7amostras/zero navegação ou emissão; supervisor técnico3018
ativo, **sem canário funcional24/7 novo**. Não se emite para manter sessão viva. As observações
não determinam TTL nominal. PB opera isolado na release`ff588c6b-ec61fc992217`;3018 permanece
`16dee0cb-a834f7617ce8` após manutençãoPE20:28, com escopoAP/SP/PE eUUIDv4/v5. Diagnóstico
adicionalPE aplicado;SP reconectou ePE confirmouPermitir/formulário19:31. Mesmos PIDs/inícios
dos Chromes; nenhum login/emissão na manutenção. WorkerAPI recarregado ocioso19:31.
Os198testesPHP/869asserções e60Node eram a regressão de preparação anterior; provas atuais
de implantação/emissão e limitações estão nos ledgers dos órgãos.
Escopo PE: dívida ativa/inválida para licitação; equivalência ao slug vendido é pendência
mesmo após terceiro bem-sucedido. PB tem escopo/ressalvas próprios, não herdar AP.

### API e procedimento PB — implantação isolada02/11

Rotas `/v1/orcamento/cnd-estadual` e `/v1/consultas/cnd-estadual` registradas em manutenção,
apenas admin; clientes recebem404, sem token401. Mesma chave`cnd_estadual`, preço/cota comuns.
Orçamento e job recusam UF/alvo sem caminho próprio liberado, sem revenda; PE excluído por
equivalência. MG/RS anteriores preservados. [Contrato e prova API](../../plataforma/api/README.md#cnd-estadual-própria-em-manutenção--02112026).

PB: executar snapshot conferido porSHA256 com `RPA_ESTADUAIS_UFS=PB`,
`RPA_ESTADUAIS_PORTA=3019`,`RPA_ESTADUAIS_ESTADO_DIR=/estado/sefaz-pb/atendente` e
`RPA_SEFAZ_PB_ATOS_DIR=/estado/sefaz-pb/atos`, token existente eDISPLAY95. Dependências da
imagem por link privado; nenhuma porta externa. Unidade exclusiva`oficialdata-sefaz-pb.service`
usa`parar.mjs` com o mesmo estadoPB para validar PID/início/argv antes deSIGTERM. Não alterar
unidade3018, conector compartilhado, perfis ou Chromes. Backoff30s/3partidas por10min.
RecargaAPI: a imagem temStopSignalSIGQUIT eCLI sempcntl. Com filaAPI ociosa, um job técnico
nessa fila marcou`app('queue.worker')->shouldQuit=true`;encerrou entre jobs e a recarga
terminou19:31:07,semSIGKILL ou`queue:restart` global. Demais workers/RPAs preservados.
URLPB explícita aplicada ao`.env` e somente à entradaPB dos caches gerados, preservando
demais configurações concorrentes; processos PHP longos precisam recarregar configuração
na manutenção antes de tráfego comercial. Gates permanecem fechados.

Verificar antes/depois: PID/início1943430/73636973 e2193895/80983903, estados das conexões
3018 iguais;3019`GET /estado` sóPB, rotasSP404, token inválido401; unidadeactive e manifesto.
Prova funcional deve ser ato autorizado separado, como os originais no [ledgerPB](../sefaz-pb/smokes.md).
Rollback:`systemctl disable --now oficialdata-sefaz-pb.service`; retirar sóURLPB; manter3018,
perfis, originais e reservas. Não apagar reserva para retentar. Pilotos Laravel com
`docker exec -u www-data` para arquivo privado legível pela aplicação.


## Próximos passos e manutenção

- [x] Marca local para as 27 UFs nos resultados de CND, incluindo MG própria; identificação pelo lugar consultado, com [acervo e validação](../../produtos/consulta-cnpj/README.md#marcas-oficiais-nas-cnds--15102026). Sem mudança de disponibilidade, contrato ou execução.
- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.
- [ ] **CND estadual própria por UF**: MG/RS ativos;novos gates fechados/abertura conjunta. AP/SP/PE com própria+Brasil Salomão/PDFs conferidos;SP recuperou sessão19h e novo ato2,974s/R$0,mas login humano limita escala. PB3019 isolada com dois alvos/fila real/arquivos/API1069/downloadHTTPS;3018 recebeuUUIDv5/sondaPE sem reiniciar perfis. PE equivalência comercial aberta/inválida licitação;CADDI/capacidade/disponibilidade sustentadas pendentes. AC bloqueado/PR congelado com evidências preservadas. [Spec e invariantes](caminho-proprio.md#frente-atual--api-e-recuperação-das-sessões).

## Atendente estadual isolado — implantação02/11/2026

`docker/rpa/src/sefaz-estaduais/servidor.mjs`,processo separado **dentro do nó RPA existente**,
sem recriar container,editar compose,substituir servidor3000 ou reiniciar Chrome. Usa o token
RPA e `emFila` existentes; escopo AP/SP/PE,rotaexata,corpo máximo4KB,sem API arbitrária de
CDP/JavaScript/cookies. `GET /estado` autenticado só lê estado técnico; não prepara nem emite.

| Operação | Estado medido |
|---|---|
| Rotas internas | `/sefaz-ap/certidao`;SP/PE`/preparar`,`/estado`,`/certidao`,`/sondar`;sondaSP só GET do formulário,PE só DOM carregado |
| Endereço | `http://rpa:3018`,somente rede Docker,sem porta host/Traefik;sem token401,com token200 |
| Laravel | `RPA_SEFAZ_AP_BASE_URL`,`RPA_SEFAZ_SP_BASE_URL`,`RPA_SEFAZ_PE_BASE_URL` apontam ao endereço interno;cache regenerado |
| Supervisor | `oficialdata-sefaz-estaduais.service`,enabled/active,backoff30s,limite3partidas/10min |
| Release inicial | `/estado/sefaz-estaduais/releases/91f087ce-414ae7ca5616`,snapshot do código conferido por manifestoSHA256;dependências da imagem atual via link privado |
| Release com sondaPE | `/estado/sefaz-estaduais/releases/91f087ce-a130d02215d2`,implantada12:14,21testes Node aprovados,sem restart de Chrome |
| Persistência | Código/estado/perfis no volume`/estado`;PID/início/argumento conferidos por`parar.mjs`,SIGTERM só no atendente |
| Restart testado | Atendente recuperado eHTTP200;Chromes1943430/2193895 com mesmo início,sem emissão ou perda do processo do navegador |

O supervisor recupera **o atendente**,não cria Chrome nem autentica. SP usa o perfil exclusivo
já iniciado/loopback9346;PE requer conexão humana consentida no perfil anterior;AP usa Chrome
descartável por pedido. Conexões não são preparadas automaticamente ao iniciar. Sonda gratuita
não confere emissão nem abre gate. Fotografia do cgroup:2629MiB/3072MiB,sem homologação de
volume/concorrência com outros RPAs. Nenhum monitor/porta de venda foi alterado.

Inspeção técnica:`systemctl show oficialdata-sefaz-estaduais.service -p ActiveState -p ExecMainStatus`.
Rollback:`systemctl disable --now oficialdata-sefaz-estaduais.service`;se necessário,retirar
somente as três URLs estaduais do`.env` e regenerar config. **Manter gates fechados,perfis,
Chromes,evidências e demais serviços.** Não remover marcador de ato ambíguo sem conferência.
Provas/manifestos em`assets-privados/sefaz-estaduais-implantacao-20261102/`;smokes emissores
nos ledgers dos órgãos. Estado de conexão ouHTTP200 não equivale à homologação comercial.

## Reuso, isolamento e manutenção preparada — 02/11 após13h22

**Atualização13:42–13:51:** manutenção aplicada na release
`50ae8e6a-dd400a8b6df1`, manifestoSHA256 conferido. Só o atendente reiniciou;
Chromes1943430/2193895 mantiveram início73636973/80983903. HTTP/revisão/token/gates
conferidos; SP reconectou. PE solicitou Permitir humano e voltou a AGUARDANDO_HUMANO sem conexão
confirmada; o conector não preservou a causa. Timeout/recusa são hipóteses, não medições. Não houve nova tentativa em loop. Replay e conflito
foram recusados na infraestrutura com alvo sintético localmente rejeitado, zero origem/ato;
registro recriado em processo separado também recusou replay. Sonda/guardas estão na
release, mas a verificação funcional da sonda PE aguarda conexão consentida.


O monitor `docker/rpa/src/sefaz-estaduais/monitor.mjs` separa observação de emissão:
somente `GET /estado` e DOM já carregado PE, sete amostras a cada5min por30min. Não navega,
prepara conexão, autentica ou emite. Começou às13:32:22BRT; arquivo privado
`/estado/sefaz-estaduais/evidencias/reuso-20261102-1333/monitor-passivo.jsonl`.
Tela carregada pode sobreviver à expiração: **não prova autenticação no servidor nem TTL**.
É monitor limitado, não canário24/7 ou mecanismo de manter sessão viva.

**Ensaio concluído14:02:23BRT:** sete amostras,1800,656s, zero navegação/emissão. SP
permaneceu conectado tecnicamente nas sete; PE passou por conectado, aguardando consentimento
e aguardando humano. Não houve aferição de autenticação no servidor. Monitor limitado encerrado;
supervisor do atendente segue ativo, sem novo canário funcional24/7. Evidência final/resultado
em `assets-privados/sefaz-estaduais-reuso-20261102/monitor-passivo-final.jsonl` e
`monitor-resultado.json`. Novo acompanhamento funcional deve partir de consentimento/login
confirmados e terminar em sonda explícita sem emissão; não usar documentos como keep-alive.

SP estava autenticado às12:26:59; um GET às13:22:29 voltou ao login em597ms, sem500.
Os55min31s entre observações não são TTL nominal. Não houve emissão para prolongar sessão.
Reentrada regular no mesmo perfil preparada; recuperação humana ainda não confirmada.
A janela publicada permanece útil06h–21h; sucesso em02/11 não prova24/7.

AP reutiliza atendente/fila, mas **descarta Chrome/perfil por pedido**. Dois pedidos
simultâneos autorizados foram executados sem sobreposição:6,754s e6,829s no nó;
6,86s e13,65s no Laravel. Validada só amostra de dois pedidos com concorrência1, sem capacidade
sustentada ou concorrência agregada entre processos RPA. Cada processo Node tem fila própria.

Aplicada reserva durável por `(UF,pedido_id)` no atendente3018: replay inclusive após
reinício não enfileira/emite; ID com outro CNPJ é recusado; registro não guarda nem devolve PDF.
`RpaClient` envia UUID por chamada e aceita ID explícito. **UUIDs novos do mesmo alvo não são
deduplicados**: falta propagar identidade de negócio persistente entre jobs. Reserva não expira
sozinha. PE ganhou bloqueio persistente de ato ambíguo equivalente à guarda SP. Esses guardas
estão na nova release; não estavam na anterior. Testes Node50/50, PHP29/200 e piloto Chromium
com um POST interceptado/zero requisição externa passaram.

### Procedimento de manutenção da sonda e guardas

1. Registrar release/estado, PIDs/início dos Chromes. Recusar troca com ato em voo, preparação
   ou consentimento pendente, ou marcador ambíguo sem conferência. Manter gates fechados.
2. Criar snapshot privado revisado/manifestoSHA256; incluir diagnósticoPE/teste, pontes, atos,
   servidor, registro e monitor. Dependências da imagem atual por link privado.
3. Conferir testes acima e somente os hunks estaduais do `RpaClient`. Atualizar apenas os
   caminhos da unidade `oficialdata-sefaz-estaduais.service`, verificar unidade/manifesto e
   reiniciar **só o atendente**, preservando Chrome/container/perfis.
4. Verificar revisão/HTTP/token/gates. Preparar SP; PE pode exigir **Permitir humano** para
   reconectar. Consentimento CDP não é login gov.br.
5. A sonda PE deve reconhecer `FORMULARIO_PORTAL_NEGATIVA` por estrutura/handlers medidos,
   sem título/`form`, leitura de valores ou execução. `CONTA_RECONHECIDA` não prova sessão
   no servidor. Verificar replay por pedido recusado/inválido, sem emissão.
6. Falha: retornar unidade à release anterior e preservar reservas/perfis/evidências/gates;
   não repetir ato. Release antiga não tem os novos guardas; suspender smokes até recompor
   contrato de `pedido_id`.

**Falha anterior:** release antiga omitia formulárioPE sem título/form e reportava só conta
reconhecida; a correção está aplicada, com validação real pendente do consentimento. Enquanto
a ponte estiver desconectada, a sonda não lê o DOM. Mesmo conectada, não mede TTL de servidor
nem renova autenticação; preflight emissor continua independente.

## Log

- 2026-11-02 — SP/PE concluíram ambos alvos autorizados e reuso/isolamento/replay;PB dois
  originaisREGULAR/R$0,provider/integração prontos,sem implantar rota.198PHP/869asserções e
 60Node passaram. Monitor30min encerrado,TTL/volume e equivalênciaPE pendentes;gates fechados.

- 2026-11-02 — Manutenção50ae8e6a-dd400a8b6df1 aplicada sem reiniciar Chrome/container;
  replay/conflito recusados na infraestrutura sem origem. SP reconectou; pontePE
  não conectou e não preservou a causa; não confundir com login expirado.54Node/29PHP200asserções passaram.

- 2026-11-02 — AP: dois alvos autorizados, dois PDFs corretos, fila serial medida; SP expirado
  entre observações, recuperação humana preparada; monitor passivo de30min sem navegação/emissão.
  PB visitante medido em2,846s/zeroPOST. Guardas duráveis e manutenção preparados/testados;
  equivalência PE segue pendente, com escopo de dívida ativa e restrição de licitação.

- 2026-11-02 — PE completou E2E Laravel em2,57s/R$0 após login humano;PDF original
  2026.000021515986-14,validade explícita30/01/2027,escopo dívida ativa/inválida licitação.
  Gate fechado;sonda corrigida/testada ainda fora da release,preservada conexão atual.

- 2026-11-02 — PE conectado após Permitir humano;Central de Serviços requer login. SP
  reconectou após restart do atendente e leu formulário autenticado em705ms,sem novo login
  ou emissão. PREPARANDO era conexão técnica em andamento,não prova de sessão expirada.

- 2026-11-02 — SP recuperou QR e passou E2E no atendente em2,30s/original B427F6B195C73,
  R$0;403HTML/TypeError do acompanhamentoQR preservados. SondaPE implantada,21testesNode
  aprovados;aguardaPermitir humano,sem nova emissãoPE/gate.
- 2026-11-02 — Atendente/URLs AP/SP/PE implantados com gates fechados;restart só do processo
  preservou os Chromes. AP próprio E2E9,04s/R$0 com original,SP GET exige humano,PE conexão
  humana pendente.14testes Node aprovados,evidências nos órgãos e no diretório privado.
- 2026-11-02 — SP: integração/adapter/testes preparados com original e guarda de datas
  pareadas ao link; sem nova emissão, deploy ou gate. Datas brutas/limites preservados no órgão.
- 2026-11-02 — SP exclusivo entregou original negativo próprio8843B540B02C7,R$0, fora
  da janela anunciada; fluxo HTML/validação medidos e divergência de datas preservada.
  Sem inferir24/7, normalizar validade, abrir gates ou apagar pendências AC/PR/AP/PE.
- 2026-11-01 — SP: diagnóstico adicional chegou ao emissor autenticado com sessão SSO
  preservada, callback302→200 fora da janela, sem novo QR ou emissão. Campos CNPJ Base/CPF
  medidos; causa do500 anterior desconhecida. Provas no órgão, gates/oferta intactos.
- 2026-11-01 — PE teve único ato próprio autorizado com original; escopo dívida ativa e ressalva
  de licitação preservados. Integração/ponte preparadas/testadas, sem implantar ou abrir gates;
  SP aguarda janela útil, AC/PR mantidos. Estado por órgão e ledger atualizados juntos.
- 2026-10-31 — Alterações documentais pendentes revisadas; AC bloqueado após descoberta e
  continuidade AP→SP→PE registrada com contratos por órgão. Navegação Chromium e sessão
  existente medidas; sem abertura de gate nem inferência de inviabilidade por captcha/timeout.
- 2026-10-31 — Rodada AC: menu GeneXus medido sem documento, mas assistente redireciona para
  acesso negado mesmo pela entrada oficial Chromium; contrato parcial e evidências no
  [órgão](../sefaz-ac/README.md). Sem emissão/provider/gate AC. Retry PR protegido e testado.

- 2026-10-31 — Estado dos seis caminhos novos conferido em código/config e ledgers; handoff de AC detalhado na spec, com gates preservados.
- 2026-10-30 — Spec do caminho próprio aberta em [caminho-proprio.md](caminho-proprio.md): invariantes herdadas de MG/RS/CND Federal/TCU, peças por UF, conhecimentos das sondagens e ordem (GO e BA primeiro; MS e MT depois). Sem código, gate, preço ou emissão.
- 2026-10-29 — 27 portais de CND estadual registrados em [portais-uf.md](portais-uf.md), coletados pelo operador nas páginas públicas da InfoSimples e sondados por GET público (R$ 0, sem login, sem emissão). Resultados: 20 UFs respondem, SP e PE caem em SSO gov.br, ES/RN/PA não respondem ao nosso egresso, AP/MA falham por cadeia TLS incompleta da origem e a URL de RR devolve 404. Nenhum contrato, gate, preço ou disponibilidade alterado.
- 2026-10-18 — Ficha CND usa cadastro anterior como contexto local, com data, sem repetir Receita por UF. Atualização cadastral explícita continua única e independente; sem alteração do conector/escopo estadual. Validação sintética no ledger.
- 2026-10-18 — Revisão final: seleção de CND Estadual dispensa consulta cadastral implícita, preservando a seleção explícita; cadastro histórico deduplicado e painel auxiliar removido. Contrato da origem/UF/resolver mantido, sem nova emissão. Workers sinalizados para recarga graciosa; provas no ledger.
- 2026-10-18 — Correção de apresentação do lote991: rede central e ficha consolidada distinguem as UFs, preservando brasões e resultados individuais. Contratos/executores mantidos; leitura local confirmou AC/AL/ES, sem reemissão. Prova sintética no ledger.
- 2026-10-18 — CND avulsa admite seleção explícita de UFs no modal, com as27 marcas locais, cotação/revisão e lotes por estado. Resolver, credenciais, janela, conectores e gates mantidos; indisponibilidade é conferida por UF antes de cobrar. Validação sintética no ledger, sem emissão paga ou ampliação de homologação.

- 2026-10-15 — Marcas estaduais nos resultados e índice lateral, preservadas nos dois temas; procedência/resolução/hash registrados. Revisão sintética e testes locais, sem nova emissão ou débito; registro no ledger.
- 2026-10-14 — Pendência registrada: CND Estadual própria por UF, priorizada pelo volume de 30 dias.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

## Incidente Gabriel — PE, MG e RS — 19/10/2026

- [x] PE: lista gov.br de produção MG/PE; credencial existente agora segue nos parâmetros. Sem credencial, gate impede chamada. Aceitação/consentimento ainda não homologados.
- [ ] PE no lote1014: duas tentativas autorizadas em 19/10 (backfill) voltaram `615` não faturado, "A API foi pausada temporariamente" — a InfoSimples pausou `sefaz/pe/certidao-debitos` por instabilidade da origem. Repetir quando ela reabrir.
- [x] MG403 nos lotes1010/1027: causa fechada pela regra oficial da SEFAZ-MG (Positiva só sai para o próprio contribuinte). O 403 vira `sucesso` com status `Restrita ao contribuinte`, sem acusar débito ([contrato](../../plataforma/camada-consultas/sefaz-mg-cdt.md)). Reprocessados em 19/10 pelo `consultas:backfill-fonte` (R$ 0, robô próprio): as duas linhas mostram `Restrita ao contribuinte`.
- [x] RS620 nos lotes1018/1028: causa medida no portal. Às 22h a SEFAZ-RS estava "em processamento", e a InfoSimples devolve isso como `620`. Repetido em 19/10: "disponível apenas para o sujeito" (não é negativa). Caminho próprio NO AR desde 19/10 ([CSF RS](../sefaz-rs/certidao-situacao-fiscal.md)), no lugar da InfoSimples; os dois lotes foram reprocessados por ele (R$ 0) e mostram `Restrita ao contribuinte`.
- [x] PI no lote1015 (matriz `04648053000174`, primeira CND PI da base): `200` com `mensagem` "Operação realizada com sucesso", `conseguiu_emitir=false`, `status` nulo. O comprovante sintetizado da InfoSimples diz "SEFAZ / PI / Solicitar Certidão Negativa de Débitos": a rota só SOLICITA e não devolve documento, então a tela fica sem veredito e o lote foi cobrado como sucesso. Causa achada na doc pública da InfoSimples: o PI tem duas etapas, `sefaz/pi/certidao-debitos` (solicita, "a emissão não é em tempo real") e `sefaz/pi/visualizar-cert` (`cnpj`/`cpf` + `tipo_certidao`, devolve a certidão quando pronta). Contrato do `visualizar-cert` colado do painel em 19/10 (`tipo_certidao` ∈ `cnd`·`cnda`; R$ 0,24 + R$ 0,04 adicional). Implementado `CndEstadualPiFonte` (sob a chave `cnd_estadual`, gate `cnd_estadual_pi_duas_etapas`): etapa 1 vira "Em andamento" e abre `CertidaoPedido` com `uf=PI` na correlação; a conferência (10 min, 30 min, 1 h, 2 h, depois 6 h; até 8) usa `tipo_certidao=cnd`. `CertidaoPedidoService::verificar()` acha a fonte pela UF quando o registry devolve a genérica. **Entregue em 19/10:** pedido #118 aberto para o lote 1015 e conferido (1 chamada `visualizar-cert`): CERTIDÃO NEGATIVA DE DÉBITOS nº 2600010233002208, emitida em 18/10 22:13 (já estava pronta; faltava só a etapa 2), válida até 17/12/2026, PDF assinado pela SEFAZ-PI arquivado no card.
- [x] Decisão do operador 19/10: avisar o cliente com tudo corrigido, sem estorno. Cumprida às 23:32 UTC (WhatsApp, conversa48, msgs 787–794): MTE ×5 e PI com PDFs, MG/RS restritas ao contribuinte, PE pendente (InfoSimples pausada) e CND Federal 611 explicada. **Falta só o PE**: 14 tentativas em 19/10 (615 "API pausada" e um 502 da InfoSimples, sem custo); loop encerrado a pedido do operador às ~21:00. Para retomar: `consultas:backfill-fonte cnd_estadual --status=AUSENTE --lote=1014`; ao sair, avisar o Gabriel com o PDF. Pendente também a proposta de saúde por UF na `cnd_estadual` (RS/PE/PI diluídos no breaker) e canário do RS.

Log: 19/10/2026 — PE configurada e diagnósticos MG/RS revalidados em persistência/código; propostas ainda pendentes, sem movimentação financeira ou nova emissão.

Revisão financeira local19/10: `ConsultaLote::totalEstornado()` = R$0 e `custoLiquido()` = R$4,90 em cada lote RS1018/1028. Proposta ao operador: exceção de devolução dos R$9,80 pela ausência de veredito, somente após OK expresso; nada lançado. Não confundir custo faturado pelo fornecedor com veredito entregue, nem aplicar exceção global a todos os620.

## Caminho próprio de CND estadual — levantamento PE e PI — 19/10/2026

Só leitura das páginas públicas (GET), sem login e sem emissão. RS já está no ar ([CSF RS](../sefaz-rs/certidao-situacao-fiscal.md)).

- [ ] **PI** — certidão no app `https://siatweb.sefaz.pi.gov.br/certidao` (lista pública em `painel-admin-ws/aplicacoes/portal/listar`, código 103), que responde `401` sem login. O SSO (Keycloak `siatweb-sso`, realm `nsw-sefaz`, client `controle-acesso-sefaz`) aceita gov.br, CPF + senha (com reCAPTCHA) e **certificado digital por mTLS** num host próprio, `siatweb-certificado.sefaz.pi.gov.br`, que pede certificado ICP-Brasil no handshake. É o mesmo desenho do CDT de MG (`SefazMgSessao`), então o A1 da F D D deve servir. Falta medir: login com o A1, se emite para terceiro e se a emissão é em duas etapas (a InfoSimples separa `certidao-debitos`, que solicita, de `visualizar-cert`).
  - **Medido em 19/10 (autorizado, sem emissão):** o nginx do host de certificado aceita o A1 da F D D (AC SERPRORFBv5 está na lista ICP-Brasil), mas o Keycloak recusa com `warn=900004`, "Não foi possível localizar um usuário ativo vinculado a esse certificado" (texto em `controle-acesso-ws/mensagens/900004`). Ou seja: o login por certificado funciona tecnicamente; falta **credenciar** a F D D no SIAT Web (`siatweb.sefaz.pi.gov.br/credenciamento`: CPF/CNPJ, IE, endereço, contato e anexos de documentos). Depois do cadastro, medir se emite para terceiro. Não há caminho público conhecido sem login. **Credenciamento descartado (19/10):** as 9 categorias do cadastro SIAT exigem vínculo com o PI (contribuinte do ICMS, contador ou representante indicado na Ficha Cadastral, inventariante, empresa baixada, veículo no PI, comércio exterior); "CPF ou CNPJ não inscrito" é só para acompanhar auto de infração. Nenhuma se aplica à F D D, então PI segue pela InfoSimples em duas etapas (`certidao-debitos` → `visualizar-cert`).
- [ ] **PE** — `efisco.sefaz.pe.gov.br/sfi_trb_gcc/PREmitirCertidaoRegularidadeFiscal` redireciona para o SSO `sso.sefaz.pe.gov.br` (realm `sefazpe`), que manda direto ao broker gov.br: não há certificado nem senha própria. Robô próprio exigiria sessão gov.br em navegador (mesma infraestrutura do MTE/juntas). Por ora segue na InfoSimples com a credencial gov.br já configurada.

Log: 19/10/2026 — levantamento por GET das páginas públicas de PE e PI; custo R$ 0, sem login, emissão ou cobrança.

## Atualização20h25 — API funcional MG/RS e correspondência GPF/Portal

- [x] MG1071/1073 eRS1070/1072: própria eBrasilSalomão porHTTPS real, orçamento/aceite,
  filaapi/worker comercial/arquivo/acompanhamento/download e replay sem novos atos.
  Identidades/escopos/ressalvas/hashes conferidos nos ledgers. R$0 externo,uma unidade da
  cota por pedido; novos gates/API pública fechados,webMG/RS preservada.
- [x] CanalAPI: fonte não idempotente,RSuma tentativa,MGsem reenvio401/419;UUIDv5 e reserva
  atômica privada fora do cache bloqueiam entrega repetida do job. Datas legadas→ISO estrito.
  Última recarga do workerAPI ocioso19:58:36BRT,sem reiniciar demaisworkers/RPAs.
- [x] PE20:18:57: um atoGPF próprio/R$0, original2026.000021519833-48;texto igual aoPortal
  exceto controle/instante, mesma dívida ativa/semIE ativa/inválida licitação. Correspondência
  medida desta negativa, nãoCPF/IE/narrativa/positiva/CRF ou execução do intermediário.
  Provider atualPortal não foi trocado;PE ainda excluída daAPI e gate fechado.
- [ ] Monitoramento: SP20:05:52SONDAGEM_INDETERMINADA não comprova expiração;sem nova
  emissão. PECLI exclusivo temporário confirmou socket/Browser apósPermitir; ponte3018
  desconectada durante a inspeção. Falha anterior de socket aos301s medida, correção sóPE
  aplicada20:28/release`16dee0cb-a834f7617ce8`,mesmosChromes,SP reconectado ePE aguardando
  Permitir. CLI diagnóstico encerrado,sem monitorPE conectado atéconsentimento;nenhum
  canário funcional24/7 novo.
- [ ] Capacidade/disponibilidade e validação com conta/integraçãoCADDI;provas acima não sãoSLA.

Regressão109PHP/1187asserções maisMG4011teste/6asserções,Pint9arquivos e74Node aprovados.
SondaGPF aplicada19:52 sem reiniciarChromes; procedimento/limites noREADMEPE e ledger.
Log02/11,20h25 — APIsMG/RS com dois alvos reais e originalGPF comparado;gates,preço,cota,
abertura conjunta e ausência de fallback preservados;AC bloqueado/PR congelado mantidos.

### Reconexão confirmada20:32 e observação passiva

ApósPermitir humano,pontePE confirmouCONEXAO_EXISTENTE e sondaLEITURA_CONCLUIDA com
FORMULARIO_PORTAL_NEGATIVA;SP tambémCONEXAO_EXISTENTE. Sem login,navegação ou emissão.
GPF está na tela de sucesso do ato anterior;SEM_PROVA_FUNCIONAL nesse resultado não é
login expirado nem falha da emissão. Correção de transporte validada em produção.
Monitor passivo existente iniciado20:32:56,7amostras/30min,previsão até21:02:56BRT;
primeira amostra positiva para ambas as conexões. Só estado técnico/DOM,sem renovar login
ou manter sessão viva por documentos. Resultado final/TTL no servidor ainda não medidos.
Provas:`assets-privados/sefaz-estaduais-pb-api-20261102/verificacao-apos-permitir-2032-20261102.json`;
coleta privada`/estado/sefaz-estaduais/evidencias/monitor-pos-gpf-2033-20261102/`.
Log02/11,20:32 — conexãoPE reconfirmada após manutenção; monitor passivo limitado ativo,
sem necessidade dePermitir por pedido e sem promessa de disponibilidade permanente.

## Validação comercial CADDI —02/11,21h

- [x] Conta comum semadmin em Kernel/banco/fila privados: MG/RS/AP/PB, quatro atos reais
  totais próprios/R$0 externo, orçamento/débito fictícioR$0,30/UF e quatro originais
  conferidos; outra conta404. Origem real, sem liberação pública ou financeiro de produção.
- [x] Carga localAP/PB:100intençõesRPA e20API porUF, fila serial, replay/conflito, falha
  estornada; limites5emvoo/conta e60req/min/token. Não é capacidade real/navegador/origem.
- [x] MonitorSP/PE encerrado20:32:56–21:02:57,7amostras, conexões presentes, nenhuma emissão
  ou intervenção. Só ponte/DOM, não autenticação atual nem monitor funcional permanente.
- [x] PE: alvo comercial é substituir aCND atual equivalente, semCRF novo; ressalva de
  licitação não veta substituição.18eventos históricos do slug sem200/PDF,86PDFs estaduais
  locais semPE; equivalênciaGPF↔Portal negativa própria comprovada, sem histórico revendido
  disponível nesta busca para confronto. Demais desfechos não homologados;API ainda excluiPE.
- [ ] Oferta públicaCADDI/conta real, política de resultado restrito cobrado semPDF, custo
  rateado/tempo recorrente e capacidade agregada. SP:4autenticações no período observado
  do dia, sem renovação autônoma. Novos gates fechados e abertura conjunta preservados.

Log02/11,21h: [matriz curta e simulaçãoR$0,22](../../plataforma/api/cnd-estadual.md)
registradas com hipóteses explícitas para500/1.000/5.000 efetivamente encaminhados;
sem afirmar custo total zero, disponibilidade contínua ou abertura comercial.

## Continuidade02/11,22h — API e observação recorrente

- [x] GO/BA/MS/MT/MA naAPI com assinatura/órgão/identidade/campos doPDF conferidos;
  154PHP/1329asserções e 72 Node aprovados,sem origens externas nos testes.
- [x] GO77420642/BA20265468274/MT0065626607/MA269601-26 viaKernelHTTP privado,fila/worker
  reais,arquivo/download200,outra conta404,replay/conflito sematoextra. Originais/hashes
  nosórgãos. MA devolveu emissão31/10 comnovo rodapé;guardar datasoriginais.
- [ ] MS: OCRCapSolver reconhecido após autorização específica,mas rodadaAPI semPDF,
  retrycode0/estorno/zerojobs/semrepetição. Diagnóstico daetapa ficouindeterminado.
- [x] Acervo darevenda comparado semchamada paga: blocos comUFnull escondiam PDFs;
  corrigida busca porconteúdo. Equivalência dasfamílias negativas medida,demais desfechos
  próprios/CPF/IE/terceiros novos permanecemabertos,não inferir do endpointpublicado.
- [x] Timer técnicoSP/PE a cada5min,sem navegação/login/emissão,heartbeat privado e trilha
  mensal,estado de silêncio>15min. Não comprovaTTL/autenticação servidor/disponibilidade.
- [ ] SP: entradaregular22h27 chegou aoSSO sem500,fora janela publicada;não concluir
  causa porhorário/expiração durante redirecionamento. Correção daesperaDOM testada/pronta
  parapróxima manutenção,semrestart doatendente/Chromes para aplicá-la agora.
- [ ] PE: ponte conectada, mas às22:50 a leitura identificou erro no retorno de logout.
  Recuperação funcional pendente; não deduzir expiração pelo erro isolado. Negativa de dívida
  ativa/ressalvas GPF↔Portal preservadas, equivalência histórica e demais desfechos pendentes.

[DF](../sefaz-df/README.md),[RO](../sefaz-ro/README.md),[AM](../sefaz-am/README.md):
formulários medidos emChromium153 real no nóCJF comfolga,semPOST/alvo/emissão. DF13campos/
Turnstile,ROselect/captcha próprio,AMHTTPS/framesreCAPTCHA eCAS;efeitos dePOSTs bloqueados
e diferenças decontrato explícitos. Não implementar emissor porhipótese.

Log02/11,22h: prioridade técnica cumprida até asdependências medidas;gastos reais apenas
noledger,novos gates fechados/abertura conjunta,sem mexer em preço/plano/cota/proposta.
AC bloqueado/PR congelado,PB/AP/MG/RS e suaspendências preservados.

### Monitor passivo aplicado e procedimento

`oficialdata-sefaz-monitor-passivo.timer` ativoa cada5min,serviceoneshot90s,release
`/estado/sefaz-estaduais/monitor-releases/aab8278d74e19959`, manifesto SHA256
`aab8278d74e19959cda3011f3bfe2bb276cafe1f907ea3c55c70c59b141af566`.
Primeira aplicação: `eb4bcb0fd4e74bc2`; atualização às22:50 acrescentou a detecção
de erros/login visíveis, sem confundir conexão CDP com sessão autenticada.
Não reinicia3018/3019,Chrome,perfil oulogin;coletaGET `/estado` ePOST técnico
`/sefaz-pe/sondar`,que sólêDOM,nãoemite. NenhumPOSTde emissão como keep-alive.
Estadoatômico0600 em`/estado/sefaz-estaduais/monitor-passivo/estado.json`,trilha mensal
privada;logjournal sóevento/estado/counter/hora. Não envia alertas externos.

Aplicação: gerar releaseimutável com`src/sefaz-estaduais/{sonda-passiva,monitor}.mjs`,
`src/config.js` e`seletores.json`,conferir `sha256sum -c SHA256SUMS` no nó. Substituir
`@RELEASE@` no template `docker/rpa/infra/oficialdata-sefaz-monitor-passivo.service.in`
pelo diretório conferido;instalar com o`.timer` irmão em`/etc/systemd/system`,verificar
`systemd-analyze verify`,`systemctl daemon-reload` e`enable --now` apenasdotimer.
Verificar serviceExitStatus0,timeractive,próximo disparo e heartbeat recente;comparar
PIDs/inícios dos perfis antes/depois. Rollback:`systemctl disable --now
oficialdata-sefaz-monitor-passivo.timer`;preservar perfis,reservas e evidências.

Falha remanescente: a sondanão verifica autenticação no servidor. Batimentoatrasa>15min é
detectado na coleta seguinte ou aoconferir`estado.json`;não há alarme externo independente
se o própriotimerparar. Contadores/estado técnico nãoabrem gates ou provam capacidade/SLA.


Atualização às23:02: PE mostrou erro de retorno/logout sem `id_token_hint`; entrada regular
chegou à home com Login, recuperação funcional ainda não comprovada. Ação humana específica
via VNC temporário solicitada, demais frentes continuam. SP mostrou erro de retomada na aba
antiga; patch pronto também rejeita esse estado como formulário utilizável. Suíte final:
154 testes PHP/1329 asserções e72Node, incluindo12da sonda SP. Detalhes nos ledgers dos órgãos.


## Continuidade03/11 — retomada PE, OCR API e descoberta DF

- [x] MS/MA: seleção CapSolver nativa somenteAPI e sem cascata, padrão produção/web preservado.
  Diagnóstico MS por etapa/HTTP/UUID sem dados do alvo; formulário HTTPfalho não gastaOCR.
- [x] Um novo ato MS autorizado: uma tarefaOCR e uma validação, captcha recusado/zeroPOST
  de emissão/zeroPDF, estorno privado e sem repetição. Causa da recusa ainda aberta.
- [x] PE: formulário retomado sem outro login após o humano23:55; DOM reconhecido00:10–02:42,
  sem emissão. Monitor5min corrigido para aba antiga de logout, perfis/ponte preservados.
- [x] DF: JavaScript público correto, bootstrap200 e painel/radios medidos em Chromium;
  payload/relatório só estáticos, sem ato ou contratoPDF suficiente para provider.
- [ ] MSprova funcionalAPI, MAprova nativa real, SPpatch/recuperação na janela útil,
  PEequivalência/API/nova operação e demais UFs/desfechos/volume permanecem abertos.

181PHP/1440asserções,73Node ePint8arquivos aprovados; nenhuma nova tarefaMA ou emissãoPE.
Monitor atualrelease `d85a837bec82352d`, manifesto/runbook noledgerPE; não é canário funcional.
Log03/11 — continuidade técnica registrada, gastos reais noledger; gates novos fechados,
abertura conjunta, sem preço/plano/cota/proposta. ACbloqueado/PRcongelado preservados.


## Rodada03/11,03h — MA nativa, DF implementado e limites de MS

- [x] MA nativa: conta comum/API/fila/provider/arquivo/download reais, uma tarefa OCR,
  uma ação emissora e download; identidade/datas/escopo conferidos, outra conta404 e replay
  sem novo ato. Padrão produção/web preservado; custo individual solver não informado.
- [x] DF: primeiro original medido e segundo ato planejado pela API privada, provider/fonte/
  resolver e atendente3020 isolado noCJF. Negativa própria inclui DA, finalidadeJuntoGDF,
  datas explícitas; gate fechado/URL produção vazia. Lote12 local, pico1, não capacidade real.
- [x] MS: evidências separadas por intenção; imagem/OCR mais antigos não explicam recusa
  recente sem captura correspondente. SondaGET preservou jar atual; causa antiga aberta.
  Observador privado pronto/testado para futuro teste limitado, sem nova tarefa/validação.
- [x] PE: DOM formulário reconhecido até03:12 sem emissão/renovação; nãoTTL no servidor.
- [ ] DFterceiros/CPF/cadastrado/positiva/restrição/equivalência histórica integral, MS API
  funcional, MAoutros alvos/desfechos/volume e SP/PE/AC/PR anteriores permanecem pendentes.

197PHP/1597asserções,78Node ePint aprovados. Provas/gastos nos órgãos e noledger conjunto.
MonitorDF é processo/GETestado, ainda sem canário funcional recorrente; SP/PE timer5min
permanece técnico. Log03/11 — dois originais DF e MA nativa entregues, sem ampliar cobertura
ou abrir gates; limpeza dos bancos temporários fica pendente a pedido do usuário.


## Atualização03/11,03:58

- [x] MS: captura pareada real aceita pelo captcha, falha posterior302 isolada, sem repetir;
  captura de download sanitizada/testada. API funcionalMS ainda pendente.
- [x] GO/BA/MT: provaAPI conta comum já completa, hashes reconferidos e lote local20porUF.
- [x] DF/MA: monitor existente5min integrado, origem/processo/prova histórica separados,
  duas amostras sem emissão/OCR/login e sem restart dos perfis.
- [x] SP/PE: DOM atual observado sem emissão para manter sessão; limites humanos/TTL,
  janelaSP e escopo/equivalênciaPE preservados.
- [x] [Matriz27UFs atualizada](portais-uf.md#matriz-atual-das-27-ufs), RO
  escolhida pelo contrato/acesso medidos; próxima lacuna é ato/resultado/PDF antes do provider.
- [ ] MSdownload, manutenção/recuperaçãoSP, recuperação/equivalênciaPE, demais desfechos,
  terceiros, sustentação operacional e alarme independente continuam pendentes.

Log03/11 — prova real, capacidade local, acesso e saúde documentados separadamente;
[ledger](smokes.md). Gates novos fechados, abertura conjunta e ausência de fallback pago.


### Aplicar e verificar o monitor DF/MA

1. Montar snapshot imutável de `monitor.mjs`, `sonda-passiva.mjs`, `saude-origens.mjs`,
   `src/config.js` e `seletores.json`; incluir em `cadeias/` o intermediário MA canônico de
   `app/Support/Egresso/cadeias/globalsign-gcc-r3-dv-tls-ca-2020.pem`. Conferir SHA256SUMS.
2. Referenciar os PDFs já conferidos em `provas-funcionais.json` privado, somente UF,
   ambiente HOMOLOGACAO_PRIVADA, instante e hash; não registrar credenciais ou declarar
   disponibilidade atual. Nunca gerar novo documento para atualizar essa referência.
3. Conferir que a unidade atual ainda aponta à release esperada, trocar somente o caminho
   ExecStart da sonda, daemon-reload e disparar o oneshot. Manter timer e atendentes/perfis.
4. Conferir Result=success/ExecMainStatus=0, timer ativo, novo batimento e avisos de origem;
   DF/MA devem separar processo, GET e prova histórica. Comparar PID/início dos Chromes.
   Rollback: voltar somente o caminho da sonda à release anterior d85a837bec82352d; não
   retirar perfis ou reservas. O rollback perde as novas leituras DF/MA, sem alterar gates.

Validação desta sequência: 63 testes API/1471 asserções, 26 MS/147 asserções e 10 Node no
runtime22.23.2 aprovados; Pint nos3arquivos PHP alterados. O subconjunto API afetado porMS
foi revalidado após o diagnóstico. Evidências privadas com30arquivos, manifestoSHA256
`53d98841f9dd1c7cfecdd3716bc308f62455eccaf92eb6aeba2c7ce924457e15`, em
`assets-privados/sefaz-estaduais-sequencia0347-20261103/`. Nenhum teste local substitui
validação funcional. Monitoração sem emissão não prova capacidade ou disponibilidade.

## Fotografia intermediária —03/11,22h40

CE avançou a negativa CADINE/HTML original ePDF derivado, equivalência histórica negativa,
provider/API/arquivos/recuperação privada com conta comum. O ato antecedeu o protocolo:
entrega200/hashes/isolamento/replay/restart comprovam **reuso local**, não nova emissão pelojob.
Serviço3023/emissãofalse eURL global vazia; primeira emissão API/outros alvos/desfechos/capacidade
continuam pendentes. SPganhou inventárioSIDEB/SSO e telemetria porcamada, aplicado empausa;
causa/renovação/24/7 não provadas, sempedido de login para restabelecer. AM/MSconcluídos no
escopo comprovado, sem repetição; MSé certidão vigente de 07/10, só antiga indeterminada. ROsem
hipótese para novoPOST; próxima descobertaAL. [Spec](caminho-proprio.md), [matriz](portais-uf.md)
e[ledger](smokes.md) mantêm todas aspendências. Gates fechados/abertura conjunta/R$ 0 externo
adicional, nenhum fallback pago ou trabalho comercial. Log03/11 — originalCE e recuperaçãoAPI,
telemetria SP implantada sem retomar sessão;62Node e79PHP/1683asserções aprovados.

## Fotografia anterior —03/11,22h55

CE também concluiu **nova emissão pelo job da API**: protocolo9900000000004/negativa202626504607,
reserva nativa pré-POST, arquivo privado/downloads de HTML original ePDF derivado/identidade/
escopo/isolamento/replay/recuperação local conferidos. A prova anterior era reuso; ambas
permanecem separadas nos[contrato/ledgerCE](../sefaz-ce/README.md). Terceiro, outros desfechos,
capacidade sustentada e monitor funcional continuam pendentes. Atendente temporário3024
encerrado; permanente3023/emissãofalse, URLglobal vazia/gates públicos fechados.
SP continua sem causa/renovação/24/7 comprovadas, com telemetria aplicada em pausa e sem novo
login; AM/MS concluídos no escopo medido, ROsemhipótese para terceiroPOST. Próxima descobertaAL.
Log03/11,22h55 — emissãoAPI nativa comprovada, gasto externo adicionalR$0; abertura conjunta
mantida, sem fallback pago ou alterações comerciais.

## Frente atual —03/11,23h50

[CE](../sefaz-ce/README.md): terceiroBrasilSalomão/protocolo9900000000005/negativa202626504739
concluído pelaAPI nativa, HTMLoriginal/PDFderivado/isolamento e recuperação poralvo conferidos.
Monitor periódico5min implantado distingue processo/GETorigem/arquivo+hash+identidade/última
emissãoAPI validada;nãoemite nemconfunde arquivo recuperável comnova emissão disponível.
Outrosdesfechos semalvo adequado/escala eabertura conjunta permanecem pendentes.

[AL](../sefaz-al/README.md): contrato Angular/hCaptcha medido, reserva/guardas/recuperação
preparadas antes doato; uma negativaoriginal56AC-A0C2-B761-49C4 própria, imagemclassificada
automaticamente emduas tarefas autorizadas/US$0,012real. Validação200/POST200/7373bytes,
CNPJ/escopo/datas/visual/equivalência histórica conferidos. Provider/API/arquivo/download
porrecuperação privada9900000000006 medidos; erros deintegração/propriedade preservados,
semreemitir. **Orquestração emissora/classificador numúnico pedidoAPI ainda pendente**;
reuso posterior não valecomo prova dessa execução. Terceiro/desfechos/escala/monitorAL abertos.

[SP](../sefaz-sp/README.md): registros afastam reinício/remoçãoFedAuth paraocorrência, masnão
determinam camada/causa/TTL. Captura completada eaplicada empausa; experimento únicoagendado
04/11 às06h05BRT, entrada regular instrumentada/sememitir oulogin. O mantenedor pausado não
está observando autenticação. Eventual novo login sócomexperimento detalhado, não pararestaurar.
Requisitoautonomia24/7 segue pendente; alternativaoficial ainda não homologada.

AM/MS concluídos noescopo comprovado, semnovosatos; MSreentrega vigente07/10/sóantiga
indeterminada eAMHTMLoriginal/PDFderivado preservados. ROsegue sembase discriminante para
terceiroPOST; não bloqueouCE/AL. Demais27UFs/PE preservados na[matriz](portais-uf.md).
Gates novosfechados, abertura conjunta, semfallbackpago e semtrabalho comercial. Log03/11 —
terceiro/monitorCE, originalAL/entregaAPI eexperimentoSP preparados semapagar limites.


## Continuidade04/11,01h BRT — AL integrado; SC original e API por recuperação

[AL](../sefaz-al/README.md): job único, checkpoint cifrado, exclusão e recuperação implementados;
prova real nova não entregouPDF:4tarefas autorizadas/US$0,024,0validações/0emissões. Imagens
revelaram classificação contrária ao enunciado; correções testadas sem repetir às cegas. Original
03/11 recuperado no novo3027 sem origem, com proveniência mantida. Monitor/escala ainda pendentes.

[SC](../sefaz-sc/README.md): descoberta → captcha assistido local →1POST → original porGET pareado,
controle260140514066776/CNPJ/nome/escopo/datas conferidos. API comum privada por **reuso posterior**
até download, outra conta404/replay/conflito conferidos. Custo externoR$0; não é emissão autônoma
pelojob. Equivalência negativaPJ semICMS confirmada em2PDFs históricos; demais desfechos pendentes.
ES continua com timeout de acesso medido, sem classificar inviabilidade permanente.

[SP](../sefaz-sp/README.md):06h05 ainda futuro na conferência01h02, timerativo/semresultado,
sem falha de disparo ou reagendamento. Causa/TTL/renovação e24/7 continuam abertos; nenhum login
solicitado, perfisSP/PE intactos. CE mantém monitor de processo/origem/arquivos própria+terceiro,
sem nova emissão. AM/MS no escopo comprovado e RO sem hipótese para terceiroPOST preservados.

Regressão final41Node/10PHP/86verificações, bancos exclusivos sem limpeza das provas. Todos os
gates novos/URLs globaisAL/SC/CE fechados; chave comercial, abertura conjunta e ausência de
fallback pago preservadas. Sem mudanças comerciais. Próximo avanço: confiabilidade do desafioAL
e emissor nativoSC no job, conservando as demais pendências da matriz27UFs.


## Continuidade04/11,02h — SC novo job, autonomia separada

[SC](../sefaz-sc/README.md) emitiu nova260140514072741 no protocolo8/API comum→fila→RPA→
arquivo→download, com captcha assistido local; recuperação local do novo original conferida.
Autonomia/escala/monitor SC pendentes. [AL](../sefaz-al/README.md) teve callback03/11
HTTP200/success:false esclarecido e quatro classificações comparadas, sem novo gasto; emissão
autônoma no job pendente. [RR](../sefaz-rr/README.md) tem formulário/scripts GeneXus medidos,
semPOST. SP06h05 ainda futuro na conferência01h57, CE monitorado sem nova emissão, AM/MS/RO/PE
preservados. Matriz27UFs separa autonomia, recuperação/download e disponibilidade comercial.
32Node/86PHP/1749asserções passaram em isolamento; gates novos fechados/abertura conjunta.

## Seletor de estados e mapa de disponibilidade — 04/11/2026

A `cnd_estadual_propria` passou a usar o MESMO seletor de UFs da revenda. Antes o card existia e a
UF vinha do endereço do alvo, então um alvo sediado em GO não tinha como pedir a certidão de outro
estado — que é o pedido inteiro da fonte. A lista de chaves que abrem o seletor virou
`CndEstadualMultiUf::CHAVES` (`cnd_estadual`, `cnd_estadual_propria`), servida à tela em
`#cnd-multiuf-chaves`: antes a tela repetia a string no JS, e foi por isso que a própria nasceu sem
o seletor.

A seleção de UF é UMA por alvo (`cnd_estadual_ufs`) e vale para as duas fontes marcadas; o lote
segue fatiado por estado, uma fatia por UF. 🔴 A exclusão por indisponibilidade passou a ser POR
CHAVE: em RO a revenda roda sozinha, porque a própria não tem caminho lá. Antes o
`$aplicaveis = []` derrubava as duas juntas — com uma fonte só isso não aparecia.

Cada card com recorte por estado ganhou um botão `N UFs` que abre o mapa do Brasil
(`_catalogo-mapa-uf.blade.php`, contornos IBGE reaproveitados de `relatorios/_mapa-ufs` sem tocar
naquele arquivo). Três faixas: atendido, em homologação, sem cobertura. 48 cards do catálogo têm
mapa hoje — as duas CND estaduais, o SINTEGRA e as processuais, que derivam a UF do segmento CNJ.

🔴 **A cobertura sai de `CoberturaUf`, a mesma tabela que o gate consulta** — mapa verde num estado
que a execução recusa vende o que não entrega. `UFS_COM_CAMINHO` é a segunda escrita da tabela do
`CaminhoDiretoResolver`, e quem impede as duas de divergirem é o teste que percorre as 27 UFs e
exige que o resolver troque a instância exatamente nessas e em nenhuma outra.

Medido em produção em 04/11: 9 UFs atendidas (AP BA GO MA MT MS MG PB RS) e 7 em homologação. AM,
CE e DF têm caminho no resolver mas estão **sem `base_url`/token de RPA** — o mapa os mostra em
homologação porque a execução os recusaria. PE (equivalência parcial), SP (autonomia da sessão) e
AL/SC (emissão pelo job) seguem como a matriz de 27 UFs já registrava.

### O seletor só oferece estado atendido — 04/11/2026

A lista das 27 UFs saiu. O seletor monta a partir da tabela `#mapa-uf-cobertura` (a mesma que o
mapa pinta e que o gate consulta) e oferece só o que está `disponivel`. "Em homologação" não entra:
tem caminho medido e não emite sozinho, então oferecê-lo era vender o que o backend recusa depois.

É **união** entre as CNDs marcadas, não interseção: com as duas, um estado que só a revenda cobre
segue comprável — a própria não roda lá e a exclusão já é por chave. Medido: só a própria → 8 no
ambiente de teste (9 em produção); as duas → 27; ao desmarcar a revenda, os 27 selecionados são
**podados** para os 8 válidos em vez de virarem 422 na confirmação.

Sem a tabela na página (tela que inclua a grade sem o mapa) o seletor cai nas 27 e quem barra segue
sendo o backend. O teste `publica na página a cobertura por estado que o seletor de UFs consome`
trava a igualdade entre o oferecido e o executável.


Atualização04/11,17h40BRT — o experimentoSP agendado06h05 **executou**: SIDEB recebeuFedAuth,
mas redirecionou viaSSO/IDP até login gov.br. HTTP200final não era autenticado; sem bloqueio do
guarda, login ou reemissão. Reuso silencioso não ocorreu, causa/TTL da perda original e solução
oficialautônoma ainda pendentes. SC emissão nova pelojob comprovada com captcha assistido;
AL e SC seguem sem homologação de emissão autônoma. Nenhum gate aberto nesta frente.


## Avanço04/11 — RR emitida e API por recuperação; SC/AL/SP com limites explícitos

RR0170E6 original/CNPJ/escopo/datas e família histórica negativa conferidos; protocolo9 em
conta comum/banco exclusivo recuperou o mesmoPDF pelo job/arquivo/download, com isolamento e
replay. Não é emissão autônoma pelo job; captcha foi assistido. AL agora bloqueiaHTTP200 com
success:false e exige pareamento da imagem antes do clique, sem gasto novo. SP: recuperação
silenciosa06h05 falhou; metadados oficiais distinguemrefresh do broker de upstream, sem concessão
SIDEB homologada. SC mantém emissão assistida comprovada e autonomia pendente; classificador
local integrado foi recusado em teste sem emissão. [Matriz27UFs](portais-uf.md#matriz-atual-das-27-ufs)
e ledgers institucionais guardam provas/limites. Gates públicos/API fechados, abertura conjunta,
perfisSP/PE preservados, sem fallback pago ou alterações comerciais.

SC20h14 — duasGridTask nominalmente autorizadas consumidas/US$0,012; primeira revelou grade
dinâmica e sustentou correção, segunda confirmou reposição semVerificar prematuro. Sem token
final, POSTSEF ou emissão; autonomiaSC continua pendente.93Node e91PHP/1792asserções; gates
públicos/API fechados e perfis preservados. Provas/custos no[ledgerSC](../sefaz-sc/smokes.md).

## Avanço04/11,21h20 — RR emitiu no job; entrega recuperada, conclusão direta pendente

[RR](../sefaz-rr/README.md): novo015134 emitido porOCR local dentro do job17, com checkpoint
cifrado antes do ato; timeoutCDP depois do retorno emissor200. Recuperação fez somente umGET
pareado na origem e concluiu provider/arquivo/API/download, identidade/escopo/datas e isolamento.
É emissão integrada real seguida de reconciliação explícita; não é mero reuso prévio, nem prova
de um único job concluído diretamente. Correção do clique testada localmente; job18 parou noOCR.
Nove jobs/umPOST emissor, falhas preservadas porintenção; R$0 externo. OCR e prova direta corrigida
bloqueiam a conclusão, além de terceiro/monitor/capacidade. Classificador pago nominalRR preparado,
sem tarefa nova; autorização específica pedida, sem reaproveitar limites de outrasUFs.

SC:duasGridTask/US$0,012 anteriores, limite consumido; grade dinâmica exige classificar novas
imagens, sem interpretar continuação como token/sucesso. AL:success:false permanece falha,
quatro tarefas/US$0,024 anteriores sem entrega, zero gasto novo. SP:experimento06h05 executado e
recuperação silenciosa falhou; falta grant/renovação concedidos ao clienteSIDEB, sem novo login,
reagenda ou promessa de24/7. Não confundir suporte do realm a refresh com direito do cliente.

MonitorCE21h16 conferiu origem200 e arquivos própria/terceiro sem emissão; disponibilidade
contínua não homologada. Perfis/PIDs SP/PE preservados, gates novos e API pública fechados,
cardRR indisponível. AM/MS/RO/PE e demais pendências da matriz27UFs preservadas, sem fallback pago
ou trabalho comercial. Provas reais, recuperação e capacidade continuam separadas.

## Avanço04/11,22h — RR integral sem intervenção; SE no portal oficial

[RR](../sefaz-rr/README.md): protocolo19/conta comum concluiu job→origem→novo00131E/PDF original→
provider→arquivo privado→downloadAPI200, **sem intervenção manual ou reconciliação externa**.
UmaImageToTextTask2Captcha, **US$0,0055** retornados; limite nominal1/1 consumido. PreflightCDP/
checkpoint/intenção nova comprovados antes de executar; seisPOSTs/um emissor/umGET. Identidade,
escopo/datas/hash/isolamento/replay/fila conferidos; novo processo recuperou somentearquivo,
sem rede/OCR/Chrome/novo gasto. Provas17/9 continuam recuperação/reuso, separadas do job19 novo.
Uma amostra não homologa terceiros, taxaOCR, sustentação, concorrência ou24/7; cardRR indisponível,
gates/URL/API pública fechados. Não houve mudança comercial, solver alternativo ou fallback pago.

ApósRR, [SE](../sefaz-se/README.md) medido emChromium: wrapperSharePoint não é contrato emissor;
iframe antigo404, rota publicada isoladaSSO400/redirect_uri, entradaServiçosOnline oficial→login200.
Entrada oficial corrigida identificada sem login/alvo/POST/solver; falta autenticação permitida,
sessão e contrato emissor/documento/equivalência antes de implementar provider. RJ mantém a recusa
histórica, sem nova sondagem sem hipótese. SC/AL sem novos gastos; SP sem novo login/reagenda,
CE monitorado sem emissão e perfisSP/PE preservados. PendênciasAM/MS/RO/PE e demaisUFs intactas.
Provas/custos e matriz27UFs atualizados; abertura conjunta permanece decisão separada.

## Avanço05/11 — SP dedicado, autenticação SE e guardas sem novas emissões

Prioridade[SP](../sefaz-sp/README.md): Chrome/perfil novo exclusivo implantado, queda do executor,
reconexão ao mesmo Chrome e exclusão mútua reais, **sem autenticação nesse teste**. PerfisSP/PE
anteriores intactos.28registros antigos auditados não contêm prazosSAML; telemetria passa a
capturar parâmetrosOAuth/WS-Fed e somente datas anunciadas da federação, sem segredos.
Uma entrada diagnóstica nova05/11,06h05BRT agendada, semlogin/emissão, para o clienteSIDEB;
não reexecuta o timer04/11 nem retoma mantenedor pausado. Requisito autônomo continua aberto.
Usuário possui sóe-CNPJ; certificadoCPF/modalidade institucional e renovaçãoSIDEB não homologados.
Navegação periódica não garante superar limite fixo; não pedir login só para restabelecimento.

[SE](../sefaz-se/README.md): A1PJ próprio autenticou pelo broker oficial semVNC, reuso entre
processos/refresh nativo200/contexto próprio204/iframeEmissão200 comprovados. LeituraDOM
posterior terminouTargetcrashed; formulário/emissão/provider/API/equivalência ainda pendentes.
LinkSE confereREADME.md existente; nenhumREDME.md encontrado. Não transferir sucessoA1 paraSP.

[RR](../sefaz-rr/README.md): prova00131E/job19 preservada. Guarda de provisionamento do piloto
preparada/testada, configuração efetiva insuficiente, portanto não habilitado. Hooks do card
conferidos na workingtree/base administrativa ainda fora doHEAD, explicitamente separados.
[SC](../sefaz-sc/README.md) propaga limite nominal ao resolvedor;[AL](../sefaz-al/README.md)
confere respostaCDP contra pedido reservado. Correções locais, sem tarefa/validação/emissão nova.
127Node/38PHP/235asserções e visualRRclaro/escurodesktop/celular registrados; não substituem
validação funcional. CE monitor ativo/arquivos própria+terceiro íntegros, sem ato de manutenção.

Pacote privado376artefatos, manifestoSHA256
`cf791a64d77f6f36f6bf38bfd70bde07c4220b03b457a608326eac855f22d8f1`:
`assets-privados/sefaz-sp-dedicado-se-certificado-20261105`. Gasto externo incrementalR$0.
Matriz27UFs atualizada; AM/MS concluídos no escopo anterior, RO/PE/demais pendências preservadas.
Gates novos fechados, abertura conjunta e ausência de fallback pago mantidas, sem mudança comercial.

## Avanço05/11,02h44 — SE emitiu e entregou porAPI; SP aguarda o mesmo06h05

[SE](../sefaz-se/README.md) recuperou formulário emRPA isolado e emitiu719570/2026 porumPOST201,
original211289bytes/identidade/escopo/datas conferidos. DoisGETs de report (500 parâmetroindevido,
200 após transformação nativa corrigida), semreemissão. API20 conta comum concluiu worker→RPA→
checkpoint→provider→arquivo privado→download200/replay/isolamento, tokens revogados/fila0.
**Emissão controlada peloRPA eAPI porrecuperação**, não jobnovaemissãoautônomo; autenticador
integrado/expiração/equivalência histórica/terceiros/monitor/capacidade permanecem pendentes.

[SP](../sefaz-sp/README.md): às02h44 oexperimento06h05 ainda futuro/serviçonãoiniciado;
mesmo timer, semreagendar ou autenticar. NovoRPA isolado/A1readonly/restart/cookiesintético
conferidos; healthcheck sóprocesso/display. FAQoficial confirmae-CNPJ como modalidade de login,
corrigindo a necessidade antecipada dee-CPF. ClientePOSTmTLS nativo preparado/testado, não
executado; análise semrede ligada àmesmasonde06h05. AceitaçãoSIDEB/2FA/renovação ainda pendentes.

86Node/12PHP/46asserções; originais/capturas cifradas e610artefatos +31deverificação noledger.
Gasto externo novoR$0/zero solver. SP/PE humanos eCE monitor preservados; demais27UFs mantêm
suas pendências/gates fechados/abertura conjunta, semfallbackpago ou alteraçõescomerciais.
