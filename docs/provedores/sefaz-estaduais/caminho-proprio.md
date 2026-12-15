---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [provedor, sefaz-estaduais, cnd-estadual, caminho-proprio, spec]
---

# CND estadual própria, UF a UF — spec e conhecimentos adquiridos

[Visão geral](README.md) · [Portais por UF](portais-uf.md) · [Catálogo operacional](catalogo-operacional.md) · [Ledger](smokes.md)

> 🔴 **10/11/2026 — a venda pela API agora tem um endpoint por UF**, além da unificada:
> `POST /v1/consultas/cnd-estadual-{uf}`, **27 deles**, um por UF. Estado no fim daquele dia:
>
> | | UFs | Preço | Cliente |
> |---|---|---|---|
> | Caminho nosso, vendido | MG, RS, **MT** | R$ 0,33 / R$ 0,19 | aberto |
> | Revenda autorizada e provada | AC, PA, PE, RJ, RN, RO | R$ 0,66 / R$ 0,39 | aberto (TO própria desde 14/12/2026) |
> | Caminho nosso, gate fechado | AL AM AP BA CE DF GO MA MS PB RR SC SE SP | — | 404, só admin |
> | Autorizada à revenda e reprovada | ES, PR, PI | — | card, sem rota |
>
> ⚠️ **A abertura conjunta que este arquivo registra NÃO foi rompida**: as 14 de gate fechado seguem
> fechadas, e a spec de cada UF deriva o piso de `integravel()` do gate. O que mudou foi o MT, aberto
> caso a caso por decisão do Felipe depois de ato real (CND 0065762225), e as sete de REVENDA — que
> não têm caminho nosso e por isso não pertencem a esta frente.
>
> 🔴 **Descomentar o gate de uma UF passa a ter um segundo efeito**: além de trocar a execução na
> tela, tira o endpoint dela de admin. Exige `route:cache` junto do `config:cache` + `queue:restart`.
>
> Contrato, os sete mapas consertados, o preço por UF e os testes:
> `docs/plataforma/api/cnd-estadual.md`. Ledger das sondagens de revenda: [`smokes.md`](smokes.md).

**PE, 15/12/2026.** A [SEFAZ-PE](../sefaz-pe/README.md) tem caminho próprio para a
Certidão de Regularidade Fiscal em atendente dedicado na porta 3033, para CNPJ e CPF.
O gate segue fechado e a revenda de dívida ativa continua em venda. As medições da
ponte humana e da equivalência GPF/Portal abaixo são históricas.

**15/12/2026.** O [PI](../sefaz-pi/README.md) abriu o caminho próprio no SIAT público para CNPJ e CPF, após a recuperação de uma vigente e a emissão de uma negativa nova pelo provider.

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

**Continuação05/11,17h58:** [SP](../sefaz-sp/README.md) capturou uma confirmação humana
sem interceptação: hCaptcha200/pass:true/token emitido → POSTgov.br400 usando **o mesmo token**,
identidade/CSRF presentes e envio imediato; DOMERL0000900. Recusa no consumo pelo gov.br,
causa não determinada; não repetir imagens/solver. Monitor1747 substituiu inicialização
Puppeteer presa por CDP de páginas principais e timeout dentro do container, liberando a trava
em queda; rodadas reais registram recusa/admissãofalse/zero navegação iniciada. VNC encerrado.
[SE](../sefaz-se/README.md): um GET do report719570 com credencial vencida→401. Recuperação
A1 implementada opcional/fechada; prova autenticou mas não disparou POSTcontexto, parou sem
novo GET/PDF/emissão. Novo721856/API21 anterior continua comprovado.96Node/23arquivos passaram;
pacote54artefatos noledger. Gates públicos fechados,0solver/emissão/gasto novo, perfisSP/PE e
pendências das demaisUFs preservados. Próximo SP é diagnosticar o aceite gov.br, sem loop de login.

**Direção05/11,17h01–17h10:** Felipe autorizou login humano completo deSP para iniciar uma
sessão mantida/monitorada; substitui “somente resolver captcha” nesta intervenção. A confirmação
visual revelouOPTIONS`checkcaptcha` ainda abortado pelo guarda, corrigido/testado; experimento
A1 interrompido semPOST, Chrome/aba preservados. Observador do login normal e **timer persistente
dedicado240s** publicados; até17h10 o estado eraAGUARDANDO_LOGIN_COMPROVADO/zero rede/admissãofalse.
Não declarar sessão eterna, recuperação autônoma ou monitor funcional sem leitura nova válida.
Detalhes/limites/versões em[SP](../sefaz-sp/README.md); gatesfalse e SE721856/API21 preservados.

**Continuação05/11,16h53:** [SP](../sefaz-sp/README.md) executou captura discriminante:
OPTIONS nativo hCaptcha abortado pelo guarda, corrigido/comprovado200; imagens200, zeroabortos
na tentativa corrigida, mas0POSTA1/emissão/solver. Aceitaçãoe-CNPJ/SIDEB ainda aguarda resolução
visual com operador conectado; VNC temporário sem conexão registrada até16h53. Reservas antigas
consumidas não se repetem. [SE](../sefaz-se/README.md) concluiu **nova intenção integral**
jobA1/emissão721856/API21 privada, semhumano/solver, umPOST/umGET e replay emprocesso novo;
substitui a pendência de composição nominal abaixo, sem encerrar expiração/noite/restart,
report/capacidade/equivalência.83Node passaram, gates públicosfalse/semfallback e perfisSP/PE
preservados. PE humano tem perfil terminado em`/sefaz-humano-20261101-2/perfil`.

## Retomada prioritária SP — 05/11/2026,16h30 BRT

**Objetivo:** emissão própria deSP sem login humano recorrente, recuperando expiração, noite
sem uso e reinício, na janelaSIDEB de dias úteis06h–21hBRT. Autenticação recente viaVNC,
Chrome aberto e cookies persistidos não satisfazem autonomia. Gates públicos continuam
fechados/abertura conjunta, sem fallback pago. Não presumir o método daInfoSimples.

Começar pela[retomada SP conferida](../sefaz-sp/README.md#retomada-sp--fotografia-conferida-em-0511202616h30-brt):
contém infraestrutura/versão implantada, cronologia, autorizações, código/testes, evidências
e experimento com hipótese/limites/interrupção. Nenhum novo handoff ou operação externa nesta
preparação; mudanças de outras sessões devem permanecer intactas.

- Dedicado `oficialdata-rpa-sp-autonomia-1`, base `/estado/sefaz-sp/autonomia-20261105-2`,
  perfil `/estado/sefaz-sp/autonomia-20261105-2/perfil`, ChromePID66/início107420886,
  display`:108`. Supervisor/healthy medem processo/Xvfb`:99`, não sessãoSIDEB. A1readonly,
  CDPloopback, exclusão por`executor.lock`. SP seminit ainda; template teminit, aplicado sóSE.
- Mantenedor antigo pausado, timerativo maszero rede; ponte3018/release16dee0cb-a834f7617ce8
  preservada. Último conteúdo autenticado comprovado: **03/11,20:17:04.799BRT**; login20:22:07.260
  delimita perda, sem determinar TTL/causa.13sucessos/51min14,203s não provam renovação.
- Noite03→04/11: reentrada06h05 enviou cookiesSIDEB/SSO, zero bloqueios, terminou emlogin200;
  recuperação silenciosa falhou. Sonda05/11,06h05 executou no perfil **novo**, login200;
  wfresh0/max_age3600/promptvazio não são TTL ou concessão de refresh. Não reagendar essas
  ocorrências consumidas nem alegar sessãoSSO válida sem prova.
- Experimentoe-CNPJ chegou ao hCaptcha **gov.br antes domTLS**; widget recusado/semimagem,
 0POSTcertificado/solver/emissão, causa não determinada. Correções de captura/parada estão
  em`878b5894`, **fora da release SP executada**; publicar versão imutável antes da nova prova.
  Reservas `certificado`, `certificado-retomada`, `certificado-humano` consumidas: não apagar
  markers nem repetir os comandos antigos. Ausência de reservaPOST não libera replay desses atos.
- Próximo avanço: preparar invocador com prefixo/reserva novos no **mesmo perfil**, captura
  pareada de bloqueio local/resposta/falha de transporte e DOM do widget; uma entrada/umclique,
  no máximo umPOSTmTLS nativo após desafio válido, **zero emissão/download/solver pago**.
  Parar na recusa,2FA/consentimento, erro/indeterminado ou5min semimagem; não girar desafios.
  VNC somente para a ação visual que permita medir a aceitação doA1, com captura pronta,
  sem tomar esse diagnóstico assistido por autonomia homologada. Nãoexecutado nesta preparação.
- Autorizações amplas da migração/ambiente/A1 continuam; própria63.112.970/0001-07 e
  BrasilSalomão44.230.464/0001-60 já autorizados. Não há orçamento nominal de solverSP;
  outros limites consumidos não se transferem. Só pedir limite específico com imagem utilizável.
- Pacotes conferidos: `assets-privados/sefaz-sp-entrada-se-autenticacao-20261105-1515/` e
  `...-verificacao/`,188+11arquivos; manifestos/hashes e demaisprovas noREADME/ledgerSP.
  Noite04/11 em`assets-privados/sefaz-sc-job-al-rr-20261104/sp/experimento/`.
  Seis manifestos/526arquivos e25testesNode locais conferidos nesta preparação, sem rede deorigem.

**Preservar:** noRPAcompartilhado, SP humanoPID2193895/início80983903/perfil
`/estado/chromes/sefaz-sp-isolado-20261102/perfil` e **PE humanoPID1943430/início73636973/perfil
`/estado/chromes/sefaz-humano-20261101-2`**. Mesmas identidades conferidas; reconferir antes
de manutenção. Não reiniciarcontainer/ponte3018, compartilhar/copiar perfil vivo, limpar cookies
ou matar processo só peloPID. VNC anterior fechado, sem reabertura automática.

Enquanto SP depender de intervenção externa, avançar em[SE](../sefaz-se/README.md) pelo
autenticador A1/contexto204/refresh200→formulário real15h49: composição nominal e novaemissão
integral pelojob/API pendentes; API20 antiga foi recuperação de719570/2026. AM/MS/RR mantêm
asprovas noescopo concluído, MS antiga indeterminada; RO sem hipótese para terceiroPOST;
PE equivalência parcial sem ampliarCRF; AL/SC sem autonomia/limites pagos consumidos;
AC bloqueado/PR congelado, CE monitorado. Demais pendências preservadas na[matriz27UFs](portais-uf.md).
Após autenticaçãoSP positiva, medir inatividade/noite/restart e pedidos separados com monitor
de admissão; não substituir essas provas por reativação repetida do mantenedor ou novoVNC.

Log05/11,16h30 — preparação de retomada conferida nos artefatos existentes, sem emissão,
login, solver, alteração comercial ou arquivo dehandoff. Autoridade operacional detalhada noSP.

Pedido do Felipe em 14/10/2026: substituir gradualmente a revenda InfoSimples
(`sefaz/{uf}/certidao-debitos`, ~R$ 0,24 por ato) por caminhos próprios estaduais.
**MG** ([CDT por A1/mTLS](../sefaz-mg/README.md)) e **RS**
([CSF no portal público](../sefaz-rs/certidao-situacao-fiscal.md)) já estão ativos.
**GO, BA, MS, MT e MA** têm provider, fonte, resolver, testes offline e negativa com PDF
registrada no ledger de cada órgão, mas os cinco gates seguem fechados. **PR** também tem
provider/fonte/resolver e gate fechado: houve negativa na origem, porém o PDF não veio; após
recusa HTTP 403 por automação no terceiro ato, a frente foi congelada
([contrato e ledger](../sefaz-pr/README.md)). Os demais estados seguem na revenda, salvo as
particularidades já documentadas por UF.

🔴 **Decisão do Felipe em 30/10/2026: o gate não vira UF por UF.** Primeiro se constrói o caminho
próprio de **todas** as CND estaduais; depois se vira o gate de todas de uma vez. Enquanto isso cada
UF nova nasce e permanece fechada, saindo pela InfoSimples — o que também dá tempo de medir Positiva
e restritivo em cada portal antes de qualquer cliente passar por ali.
**Fotografia histórica03/11,21h55 (estado vigente na retomada acima): AM concluiu provider/APIprivada/terceiro/HTMLoriginal/PDFderivado,
arquivo/download/isolamento e recuperação local; equivalência negativa histórica conferida.
MS9900000000001 validou checkpoint→recuperação realGET naorigem→API; replays locais separados,
só antiga9800000000001 indeterminada. SP perdeu autenticação20h22 sob manutenção, sem perda
deFedAuth/reinício; autonomia24/7 pendente, pausa e telemetria isoladas, sem novo login apenas
para restabelecer. RO segue sem causa/terceiroPOST. CE é próximaUF em medição de contrato.
PE conserva equivalência parcialGPF/Portal; GO/BA/MT e DF/MA mantêm provas/limites.
AC está bloqueado após descoberta**, com evidências e condição de retomada no
[órgão](../sefaz-ac/README.md). As faixas de transporte das UFs pendentes vêm de
sondagens datadas; GET e bundle não homologam POST, desfecho ou PDF. Captcha, navegador e
timeout isolado não provam inviabilidade. Ver a [matriz das27UFs](portais-uf.md#matriz-atual-das-27-ufs)
e a [retomada para sessão nova](#retomada-para-sessão-nova--03112026).

## O que muda e o que não muda

O cliente continua comprando **`cnd_estadual`**, com os caminhos e gates existentes.
**Decisão do Felipe em 04/11/2026:** adicionar um segundo card, **CND Estadual — própria**,
com chave `cnd_estadual_propria`, visível e executável somente pelo ator administrador.
Esse piloto web não abre os gates públicos nem autoriza fallback pago. A seleção própria
deve preservar as restrições técnicas de cada UF, a identidade da intenção e a recuperação
sem reemitir. O administrador escolhe uma UF por alvo; emissão incompleta ou sessão sem
autonomia não se tornam homologadas por aparecerem no catálogo.
Esta decisão substitui a exigência anterior de card único exclusivamente para o piloto admin;
não altera preço/cota da oferta atual nem a decisão de abertura pública conjunta.

## Invariantes (todas vêm de precedente, não de preferência)

1. **Na oferta atual a chave vendida continua `cnd_estadual`; só o `provider()` muda.** O par de
   `CaminhoDiretoResolver::CAMINHOS_DIRETOS` é 1:1 e já está ocupado por `cnd_estadual_direta_mg`;
   a chave administrativa nova não deve ocupar esse par nem alterar os seus aliases.
   Toda UF nova segue o desenho do RS: classe **fora** do `FonteRegistry`, devolvida por
   `CaminhoDiretoResolver::efetiva()` quando a UF do alvo casa e o gate está aberto
   ([`CndEstadualDiretaRsFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaRsFonte.php)).
2. **Preço é do produto, não do caminho.** `custoCreditos()` devolve `consultas.fontes.cnd_estadual`.
   Declarar `0` daria CND estadual grátis a todos, inclusive no plano de entrada — gratuidade mora em
   `fontes_inclusas` do plano.
3. **Sem fallback pago.** Precedente da CND Federal (decisão do Felipe em 04/09, no docblock do
   `RfbCertidoesProvider`) e do RS, que substituiu a revenda em vez de se somar a ela. Gate fechado =
   a UF volta à InfoSimples sem deploy. Gate aberto e robô sem entregar = `retry`/estorno, **nunca
   veredito**. Uma rede paga por baixo devolveria a dependência que o caminho veio eliminar.
4. **Consultar pode emitir.** O POST pode criar documento; MS e PR também reentregaram uma
   certidão vigente com a data original. Decidir dedup e retry antes de repetir; a troca de
   instância acontece antes da dedup por chave persistida. Não supor emissão nova nem data nova.
5. **Restrição não é débito.** MG devolve `403` quando só o próprio contribuinte pode ver a certidão;
   RS tem mensagem equivalente. A fonte deve separar documento, restrição, processamento e falha;
   em AC, a grafia e existência de cada desfecho dependem de medição. Mensagem desconhecida não
   vira Positiva nem Negativa.
6. **Gate por UF em `advocacia.fontes_publicas_liberadas`**, token `cnd_estadual_direta_{uf}`
   (`config/advocacia.php:794` já tem o do RS). Abrir e fechar é config, não código.
7. **Tempo medido e parametrizado** em `consultas.tempos_fontes.cnd_estadual.{provider}`, com amostra
   e condições — PoW e captcha mudam a ordem de grandeza, e a tela precisa dizer a verdade.
8. **Autorização vigente do Felipe,01/11/2026:** “autorizo em todos os UFs nem precisa me
   pedir”. Substitui a exigência anterior de novo OK por emissão nesta migração. Prosseguir
   com atos necessários ao contrato, registrando alvo, operação, custo e limite; não autoriza
   abrir gates, alterar preço/cota, ligar fallback pago ou repetir em loop. Alvo corrente:
   própria OficialData/F D D, CNPJ63.112.970/0001-07, e Brasil Salomão44.230.464/0001-60,
   expressamente autorizados em02/11. SP confereCNPJ base;umPOST por alvo/rodada,sem retry.
   Preservar limites financeiros já acordados. O comando de smoke sem `--confirmo` continua
   apenas prévia; manter marcadores exclusivos e guardas técnicas contra repetição. Cada ato
   real entra no ledger do órgão com data, alvo, custo e desfecho. Pedidos humanos de login,
   2FA e consentimento nativo permanecem intervenções concretas quando necessários.

## Frente atual — API e recuperação das sessões

### Retomada para sessão nova — 03/11/2026

**Objetivo:** substituir a execução revendida de `cnd_estadual` nas 27 UFs por caminhos
próprios com original, identidade, escopo, datas e desfechos conferidos, integrados à fila,
arquivo e download da API. A migração continua aberta; formulário, gate pronto ou teste local
não encerram homologação. A preparação5fb4c4d2 terminou em **03/11,15h52BRT**, somente
documental/offline. A matriz abaixo incorpora o avanço até21h55; atos posteriores são
discriminados nos ledgers, sem transformar replays em novas emissões.

**Autorizações vigentes e precedência:** a autorização ampla de 01/11 para trabalhar em todas
as UFs e os dois CNPJs autorizados em 02/11 (item 8) permanecem registrados. **A instrução
da preparação encerrada no commit5fb4c4d2 foi consolidar documentos sem novas emissões**.
A retomada técnica foi autorizada em03/11, preservando os pré-requisitos por órgão; essa
restrição da preparação não exige pedir novamente a autorização ampla. As tentativas já consumidas não
ganham nova autorização de retry ao trocar de sessão. Depois desta etapa, retomar pelos
pré-requisitos de cada órgão, declarando intenção, alvo, custo e limite antes de eventual ato;
não pedir de novo autorização ampla já concedida nem extrapolar seus limites financeiros.
Autorizações pontuais de OCR MS/MA já foram consumidas; não autorizam recarga, cascata ou
novas tarefas ilimitadas. Custo individual CapSolver não informado continua desconhecido.

Novos gates fechados e abertura conjunta (30/10); MG/RS web preservados. A API segue em
manutenção/admin, com testes de conta comum privados, sem admissão pública. Mesma chave,
card, preço e cota; sem fallback pago na execução própria e sem trabalho comercial nesta
etapa. Limpeza dos bancos temporários foi expressamente adiada e não bloqueia a migração.

### Matriz atual e pendências das 27 UFs

O detalhamento por UF continua na [matriz de 27 linhas](portais-uf.md#matriz-atual-das-27-ufs).
Este quadro agrupa o estado para decidir a retomada; nenhuma UF foi encerrada por sair do foco.

| UF(s) | Último estado comprovado | Pendência que permanece |
|---|---|---|
| MG, RS | Web própria ativa; originais/API privada própria e terceiro | Sustentação, capacidade/desfechos e decisão de abertura API; preservar A1/mTLS MG e CSF RS |
| GO, BA, MT, MA | Originais e cadeia API privada com conta comum; provas reutilizadas sem emissão nova | Terceiro/desfechos/recuperação/volume; MA sem presumir PGE, MT sem repetir POST após WAF; OCR real de MA a conciliar |
| AP, PB, DF | **AP com gate ABERTO desde 07/12/2026; PB e DF desde 08/12/2026, sem a trava dos dois CNPJs** (tela e API). Originais e API privada; AP/PB dois alvos e fila serial, DF dois originais próprios | Desfechos/capacidade sustentada; DF terceiro/contribuinte cadastrado/equivalência histórica; lote local não mede vazão da origem |
| MS | Nova intenção9900000000001 com checkpoint prévio, recuperação realGET16h41 eAPI/download validados; replays posteriores locais | Só antiga9800000000001 indeterminada; outros alvos/desfechos/capacidade e custoOCR individual desconhecido |
| RO | Dois POSTs próprios15h18/15h21, ambos302/erro; auditoria16h20 confirmou imagem/pedido/sessão pareados | Causa/referênciaPDF continuam insuficientes para terceiroPOST. Original/identidade/escopo/equivalência antes de provider/API |
| SP | 13leituras autenticadas/51min14s; login20h22 apesar da manutenção, cookies/processos preservados; telemetria implantada em pausa | Operação autônoma24/7 não atendida. Causa/renovação/recuperaçãoSSO, exclusão do emissor e arquitetura isolada pendentes; novo login só para experimento concreto |
| PE | Originais Portal/GPF próprios equivalentes nesta negativa CNPJ sem IE ativa; conferência 15h25 | Histórico da revenda ou contrato verificável; recuperação/nova operação/desfechos; API excluída. Somente dívida ativa, inválida para licitação; sem exigir novo produto CRF |
| AM | **Gate ABERTO desde 08/12/2026, sem a trava dos dois CNPJs** (tela e API). Dois alvos negativos; APIprivada/fila/RPA/HTMLoriginal/PDFderivado/arquivos/download e recuperação local/isolamento/restart validados; equivalência negativa histórica | Outrosdesfechos/CPF/CGF/CNDcompleta, sustentação/capacidade e liberação conjunta; semnova emissão para repetir prova |
| AC | Menu oficial termina em acesso negado | Acesso regular ao assistente/orientação do órgão antes de retomar; bloqueio preservado |
| PR | Negativa visual sem PDF; recusa 403 posterior | Frente congelada até acesso regular autorizado; sem contornar recusa ou gastar outro token automaticamente |
| CE | PróximaUF: Chromium/formulário eJS nativos, POSTconsultar/GETPDF contratados porleitura | Uma intenção/desafio/POST/download pareados; original/identidade/escopo/datas/equivalência antes de provider/API |
| AL, RJ, SC, SE, RR, TO | Descobertas públicas datadas, sem original próprio homologado | Medir fluxo nativo/desafio/submit/entrega por UF; RR no host corrigido, SC no host final SAT, TO reimpressão não substitui emissor |
| ES, PA, RN | GETs históricos com timeout/vazio | Revalidar alcance regular em Chromium e separar rede de origem antes de contrato; RN conferir domínio final UVT |
| PI | Portal público do SIAT e PDF original medidos | Caminho próprio aberto em 15/12/2026 para CNPJ e CPF. Nó CJF, porta 3032. [Contrato](../sefaz-pi/README.md) |

### Ordem dos próximos passos

1. **Conferir contexto local:** ler esta seção, matriz e fichas MS/RO/SP/PE; validar artefatos,
   guardas e commits abaixo antes de executar. Não reexecutar scripts privados já consumidos.
   Sucesso: saber a última intenção de cada UF e suas reservas; falta de prova é lacuna, não
   motivo para emitir novamente. Preservar bancos, arquivos, reservas e perfis.
2. **RO primeiro:** diagnóstico offline `ro-segundo/`/formulário/JS concluído16h20; pareamento
   confirmado, causa/referênciaPDF ausentes. Não repetir auditoria sem dúvida nova.
   Sucesso: explicação verificável do erro ou referência funcional nativa para retorno/PDF.
   Sem isso, interromper antes do terceiro POST, manter RO em descoberta e avançar AM.
   Provider/fonte/API só depois de original e contrato suficientes.
3. **MS:** fluxo novo validado; não preparar outro piloto para repetir a recuperação já provada.
   Preservar checkpoint e arquivos da intenção9900000000001, distinguir GETreal16h41 dos
   replays locais. Só antiga9800000000001 continua indeterminada; nenhum reenvio para recuperá-la.
4. **SP e PE sem canário emissor:** SPpausado após20h22; diagnosticar causa e renovação permitida,
   não pedir outro login só para restabelecer. Captura discriminante e critério de conclusão
   antes de experimento humano; autonomia24/7 érequisito ainda não atendido. Telemetriaisolada
   implantada em pausa, emissor dedicado preparado, preservandoPE/3018. ParaPE, manter escopoDA/
   equivalência parcial e limitação dohistóricoPDF; sem ampliar paraCRF ou emitir para manter sessão.
5. **AM e próximaUFCE:** conservar prova negativa/APIprivada e equivalência jáconcluídas,
   medir sustentação/outrosdesfechos sem repetir atos semdúvida. CEsegue contrato nativo medido;
   não esperarSP/PE/RO para descoberta independente. AC bloqueado, PR congelado e PI sem credenciamento mantêm suas
   condições. Não repetir provas GO/BA/MT/MA/AP/PB/DF apenas para reconstituir a sessão.
6. **Fechamento futuro:** conferir desfechos/terceiros/equivalência, capacidade, recuperação,
   monitoramento e alarme externo de silêncio. Só então avaliar abertura conjunta; testes de
   carga locais, timer ativo ou poucos PDFs não autorizam oferta contínua/SLA.

### Processos, provas e commits a preservar

SP: perfil `/estado/chromes/sefaz-sp-isolado-20261102/perfil`, Chrome PID 2193895/início
80983903, CDP somente loopback 9346. PE: `/estado/chromes/sefaz-humano-20261101-2/perfil`,
Chrome PID 1943430/início 73636973, display 95; perfil gov.br anterior também preservado.
São identificadores da última fotografia, não ordem para matar/recriar processos. Conferir
PID, início e argv antes de qualquer manutenção; não copiar perfil vivo/cookies nem remover locks.

Preservar nó RPA principal/servidor 3000, atendente AP/SP/PE 3018
(`oficialdata-sefaz-estaduais.service`, última release registrada `16dee0cb-a834f7617ce8`),
PB isolada 3019 e DF/CJF 3020, conector comum e timer passivo de 5 min. MS não tem piloto
emissor em execução; tem checkpoint concluído/replay executável da nova intenção. AMisolado3021
e arquivos/reservas persistentes preservados. RO usa Chrome descartável no CJF, sem login humano.
Nenhum container/Chrome reiniciado nesta preparação; VNC SP já encerrado pelo timer, sem
reabertura automática. Configurações/credenciais ficam nos locais existentes, fora dos docs.

Provas privadas: `assets-privados/sefaz-estaduais-retomada1517-20261103/` (MS/RO/PE),
`assets-privados/sefaz-sp-recuperacao1547-20261103/` (SP) e
`assets-privados/sefaz-estaduais-sequencia0347-20261103/` (MS pareado e sequência anterior).
Os três `SHA256SUMS` foram conferidos offline nesta preparação: respectivamente 37, 11 e
30 entradas, todas íntegras. As contagens históricas de 38/12 arquivos incluem o próprio
manifesto. Ler resumos/ledgers antes de arquivos privados com headers; não transcrever
cookies, tokens, chaves ou credenciais. Ledgers dos órgãos discriminam o que foi medido.

Commits confirmados: `59ba0426` (recuperação SP sem emitir), `3383b5c8` (RO/MS/PE e sessão SP),
`497ec15e` (MS pareado/monitor DF-MA/matriz 27), `c787f46c` (DF/MA API privada), `07a64de3`
(OCR API/recuperação PE). Não tratá-los como prova de implantação de patches ainda preparados.

- [x] Retomada consolidada nos documentos existentes, evidências locais conferidas, sem emissão.
- [ ] Migração/homologação das 27 UFs e decisão conjunta de abertura continuam pendentes.

Log 03/11/2026 — Preparação documental: objetivo, autorizações, matriz, ordem, limites de
repetição e preservação operacional atualizados; nenhuma emissão, solver ou manutenção nova.

### Execução da retomada —03/11,16h

- [x] ROauditado: PNG/hash/592c/campos/sessão pareados; nenhuma causa ou referênciaPDF nova,
  portanto nenhum terceiroPOST/provider/API. Não repetir auditoria sem dúvida concreta.
- [x] MScheckpoint cifrado vinculado à intenção/responsável, trava/fsync antes do POST/GET,
  retomadaGET entre instâncias/302→PDF/replay testados offline, inclusive bloqueio307 noPOST.
  API/fila não ligam checkpoint automaticamente; tentativa03:47 continua indeterminada.
- [x] SPpatch de sonda protegido/testado, fora3018. Leitura da release atual indeterminada16h23;
  DOMseparado não comprova servidor. Nenhum login exigido demonstrado ou pedido por precaução.
- [x] PEescopoDA/ressalva licitação/exclusãoAPI preservados, semCRF ou busca paga repetida.
- [x] AMscripts públicos medidos: máscara removida no submit, `csCompleto=S`, callbackcaptcha
  aciona submit oculto. Preparar guarda antes de interagir com desafio; original ainda falta.
- [ ] MSprova real futura/ligação segura à fila, SPmanutenção preservandoPE/validação do patch,
  PErecuperação/equivalência geral e pendências das27UFs continuam na matriz e nos órgãos.

Log03/11,16h —97PHP/1675asserções na regressãoMS/API, nove testes finais decheckpoint/70asserções
e34Node locais; Pint aprovado. R$0 externo/zeroemissões/OCR/login/restart. GatesMS/SP/PEfalse
resolvidos noapp; mesmosPIDs/inícios/perfis humanos. Ledgers atualizados, sem novo handoff.

## Próxima frente — AC GeneXus

**Handoff anterior preservado:** AC deixou de ser a frente atual após a descoberta abaixo.
Sua retomada exige acesso regular ao assistente ou orientação da SEFAZ-AC; não apagar a pendência.
Menções históricas abaixo a OK pontual não anulam a autorização ampla vigente do item8;
permanecem contrato suficiente, limites financeiros, registro por ato e gates fechados.

**Atualização desta frente — 31/10/2026:** [contrato parcial AC](../sefaz-ac/certidao-debitos.md)
e [ledger](../sefaz-ac/smokes.md) agora existem. GETs e navegação regular pelo menu público em
Chromium terminam em `acesso-negado`/404; o menu GeneXus `TABLECND.CLICK` foi medido sem documento,
mas não o assistente. HTTPS existe no host com TLS estrito, corrigindo a hipótese abaixo de
HTTP exclusivo; o transporte dos passos seguintes permanece desconhecido. Nenhuma emissão,
solver ou chamada InfoSimples. Não há provider/fonte/gate AC: implementação aguarda contrato
medido, sem inventar POST nem tentar transpor a recusa. Gates novos seguem fechados.
O risco PR descrito ao fim desta seção foi corrigido: `FonteNaoIdempotente`, com regressão do
job para 403 e timeout (um pedido/token, zero pendências). Isso não reabre a frente congelada.

**Estado anterior à rodada atual de 31/10/2026:** não havia `SefazAc...Provider`, `CndEstadualDiretaAcFonte`,
ramo AC no `CaminhoDiretoResolver`, gate AC em `config/advocacia.php`, nem diretório
`docs/provedores/sefaz-ac/`. A [sondagem existente](portais-uf.md) registra GET 200 em
`http://sefazonline.ac.gov.br/sefazonline/app.cndprincipal`, **HTTP sem TLS**, GeneXus
WorkWithPlus e assistente em quatro passos. Não se viu captcha na primeira tela. Um POST de
formulário anotado na sondagem não avançou do primeiro passo; a hipótese é envelope AJAX
`gxajaxReq` com `GX_AJAX_KEY`, `GX_AJAX_IV` e `AJAX_SECURITY_TOKEN`. Não há transcrição bruta
localizada nem contrato de POST validado: esses nomes são pista para descoberta, não parâmetros
aprovados. O tráfego HTTP expõe dados do alvo; avaliar isso antes de qualquer ato com CPF/CNPJ.

1. **Descoberta sem emissão:** guardar HTML/bundles públicos e, se necessário, observar uma
   navegação manual sem enviar documento. Registrar em `sefaz-ac/certidao-debitos.md` a URL
   final, cookies, evento de cada passo, cabeçalhos, estado retornado, limites, captcha em
   etapas posteriores e o ponto exato que cria a certidão. Preservar captura sanitizada em
   `assets-privados/`; não inventar request GeneXus a partir dos nomes acima. Se avançar exigir
   documento/POST com efeito desconhecido, parar e pedir OK para aquele ato.
2. **Implementação offline, depois do contrato medido:** usar
   `CndEstadualDiretaPortalFonteBase` com `chave() = cnd_estadual`, provider no
   `ProviderResolver`, ramo por UF em `CaminhoDiretoResolver::efetiva()`, gate
   `cnd_estadual_direta_ac` fechado e entrada no smoke direto. A classe fica fora do
   `FonteRegistry`; preço/cota/card continuam os da vendida. Não criar migration. Testar com
   fixtures sanitizadas do tráfego real: sessão/estado, passo duplicado, documento inválido,
   resposta desconhecida, restrição ao contribuinte, processamento, PDF e dedup. A ausência
   desses desfechos na amostra deve ficar explícita no contrato e nos testes, sem simular
   homologação. Comparar custo de solver, se aparecer captcha, com a revenda.
3. **Ato e gate:** só depois do OK específico, executar
   `php artisan cnd-estadual:smoke-direta AC --cnpj=… --confirmo` no container principal.
   Sem `--confirmo`, o comando só mostra o plano; `consulta:smoke-fonte` alcança a revenda.
   Conferir PDF original, identidade do alvo, número, veredito, emissão, validade, hash,
   reemissão/dedup e tempo/custo. Registrar a prova no `sefaz-ac/smokes.md` e atualizar
   catálogo, índice de origens e esta spec no mesmo commit da implementação. Se houver recusa,
   formato desconhecido, PDF ausente ou custo excessivo, manter gate fechado; a revenda
   continua no caminho normal. Não usar `pronta()` como prova de entrega. A abertura comercial
   continua sujeita à decisão conjunta de 30/10.

**Validação para o executor:** conferir a assinatura do comando com
`docker exec oficialdata-app-1 php artisan list --raw`; rodar o teste offline novo junto de
`tests/Feature/Consultas/CndEstadualDiretaPrTest.php` e de um teste de roteamento por UF via
`docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest <arquivos>'`. Conferir no código
que gate fechado seleciona a revenda e gate aberto seleciona AC só quando `uf=AC`; o teste
não deve chamar a origem, o solver ou a InfoSimples. Registrar as lacunas reais do PDF e dos
desfechos no contrato, sem marcar homologação pelo teste.

**Risco de retry corrigido nesta rodada, antes de qualquer gate:** o PR devolve `retry` para a recusa 403,
e `CndEstadualDiretaPrFonte` agora implementa `FonteNaoIdempotente`. O
`ProcessarConsultaJob` marca `retestavel: ! $naoIdempotente` e pode auto-retentar todo
`retry` retestável. Texto dizendo “repetir só gasta token” não desativa essa passagem.
O caminho completo de falha está coberto em `CndEstadualDiretaPrTest`: recusa explícita e pedido
ambíguo não abrem nova emissão/token automaticamente nem criam pendência. Gates preservados.

## Peças por UF

| Peça | Onde | Observação |
|---|---|---|
| `CndEstadualDireta{Uf}Fonte` | `app/Services/Consultas/Fontes/Advocacia/` | estende [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) (desde 30/10/2026) e declara só `UF`, `GATE`, `provider()`, `slug()`, órgão e estado. `chave()` = `cnd_estadual`; **não** registrar no `FonteRegistry`. ⚠️ A do RS é a mesma forma escrita ANTES da base e segue em pé sozinha — migrar quando ela precisar de mudança, não para fazer número |
| `Sefaz{Uf}...Provider` | `app/Services/Consultas/Providers/` | implementa `ConsultaProvider`; separar custo da origem/solver do preço do produto (`price` pode refletir OCR/token) |
| ramo no resolver | `CaminhoDiretoResolver::efetiva()` | exige `pronta()` **e** `aplicavelPara($alvo)` (UF) |
| gate | `config/advocacia.php` → `fontes_publicas_liberadas` | 1 linha |
| contrato do órgão | `docs/provedores/sefaz-{uf}/` | 3 arquivos quando virar diretório; contrato medido, desfechos, tempo |
| ledger | `docs/provedores/sefaz-{uf}/smokes.md` | append-only, 1 linha por ato pago/emitido |
| smoke do ato | `php artisan cnd-estadual:smoke-direta {UF} --cnpj=… [--confirmo]` | ignora o gate (a homologação vem ANTES dele), não cobra e não persiste; **sem `--confirmo` só mostra o que faria**. O `consulta:smoke-fonte` NÃO serve: ele resolve pelo `FonteRegistry`, onde estas fontes não estão, e cairia na InfoSimples paga |

## Conhecimentos adquiridos

### Captcha — o que já sabemos resolver em casa

- **Altcha é prova de trabalho: resolve no worker, sem navegador e sem solver pago.** Já temos duas
  implementações — [`AltchaPow`](../../../app/Services/Consultas/Tcu/AltchaPow.php) (TCU: PBKDF2,
  payload com `challenge`+`solution`, ~2,6 mil tentativas / ~10 s de CPU, um desafio por emissão) e a
  variante `sha256(salt.n)` embutida no
  [`SefazRsCsfProvider`](../../../app/Services/Consultas/Providers/SefazRsCsfProvider.php). ✅ **MT é a
  terceira**, com a sua própria (`SefazMtCndProvider::provaDeTrabalho`): `sha256(salt.n)`, 41 a 65
  mil iterações, 40 a 107 ms, e teto NOSSO sobre o `maxnumber` da origem.
  🔴 **A condição desta dívida venceu em 31/10/2026**: eram "dois solvers, unificar quando a 3ª UF
  usar Altcha". Agora são **três** — TCU (PBKDF2, payload `challenge`+`solution`), RS e MT
  (`sha256(salt.n)`, payload base64 com a assinatura da origem intacta). As duas famílias de payload
  são diferentes de verdade, então unificar é extrair o LAÇO da prova, não o envelope. Tarefa aberta,
  não feita junto do ato para não misturar refatoração com homologação.
- 🔴 **"Captcha de imagem próprio resolve com OCR local" era FALSO** — corrigido em 30/10/2026. Não
  há `tesseract` na imagem do app, e pôr binário novo lá é rebuild de imagem, que o CLAUDE.md trata
  como risco de derrubar produção. MS (`/pndfis/Captcha/Show`, PNG 140×40) resolve por **OCR
  comprado** (`TwoCaptcha::resolverImagem`, ~R$ 0,015/tentativa) — o mesmo caminho do CADIN-SP, e
  ainda ~16× mais barato que os ~R$ 0,24 da revenda. O campo da origem chama-se `CaptchaNumero` e
  leva o TEXTO da imagem.
- **reCAPTCHA v2 checkbox** tem cascata paga já construída ([`RecaptchaV2Cascata`](../../../app/Services/Captcha/RecaptchaV2Cascata.php), sobre `TwoCaptcha`) — é decisão
  econômica, não técnica: comparar o custo por ato com os ~R$ 0,24 da revenda antes de abrir a UF.
- **reCAPTCHA invisible/v3, hCaptcha e Turnstile empurram para navegador**: token por score ou por
  comportamento. CE (invisible), AL (hCaptcha), DF (Turnstile).

### Ler o documento é metade do trabalho

- 🔴 **O leitor nativo de PDF devolve ZERO em PDF com fluxo de objetos** — não texto errado, zero —, e
  zero vira INDETERMINADO com o documento certinho anexado. Medido em 30/10 na SEFAZ-BA (Crystal
  Reports): `TextoPdf::identityH` leu 0 e o `pdftotext` leu 2.026 caracteres. Virou
  [`TextoPdf::melhorEsforco()`](../../../app/Services/Consultas/Pdf/TextoPdf.php), que tenta o nativo
  e cai no poppler. **Toda UF nova usa `melhorEsforco`**, não `identityH`: GO é legível pelo nativo e
  BA não, e isso não se descobre antes de ter o PDF na mão. ⚠️ O poppler existe na imagem de produção
  e **não** no contêiner de teste — por isso o teste confere as expressões contra o TEXTO extraído, e
  não contra o PDF real.
- **A validade quase nunca é uma data.** GO imprime "VALIDA POR 120 DIAS" e BA "válida por 60 dias";
  nenhuma das duas diz "válida até". A data sai de emissão + os dias que o DOCUMENTO declara — prazo
  fixo no código mente no dia em que o estado mudar o seu.
- **O nome do consultado pode vir mascarado.** Para alvo sem inscrição estadual, GO imprime "VALIDA
  PARA O CNPJ INFORMADO NESTE DOCUMENTO" e BA uma fileira de `X`. Devolver isso como razão social é
  pior que não devolver nada.

### Fornecedores se repetem — o robô rende por fornecedor, não por UF

| Stack | UFs | Consequência |
|---|---|---|
| ASP.NET WebForms (`__VIEWSTATE`, `__EVENTVALIDATION`) | BA, RS, SC, SE | POST determinístico, chato mas estável; RS já provou o desenho |
| GeneXus (`GXState`, estado serializado) | AC, TO | HTTP possível, estado frágil; medir antes de prometer |
| ATF (`SEGf_AcessarFuncao.jsp?cdFuncao=…`) | AP, PB | mesmo fornecedor: achar o código da função de emissão abre as duas |
| ASP clássico | GO | o mais simples do conjunto |
| SPA (Angular/Vue/Next/Nuxt) | DF, AL, PR, MG, PI, RJ | o formulário é API: mapear endpoints antes de decidir faixa |
| SSO gov.br (Keycloak + broker) | SP, PE | sessão em Chrome, infra de [sessões logadas](../../plataforma/rpa/sessoes-logadas.md) |

### Sobre medir

- **O catálogo da InfoSimples dá o slug, não o portal** — e o link "oficial" pode ser página
  institucional em vez do app (foi o caso de TO: o app é `com.cnd.hecwbcnd01`).
- **Egresso antes de conclusão:** ES, RN e PA não respondem ao nosso IP e RJ serve um interstitial
  anti-bot da F5. O padrão é o mesmo do [CNDT/TST](../tst/cndt-tst.md) com datacenter — reconfirmar por
  [proxy BR](../../plataforma/egresso-e-proxies.md) antes de dizer que o portal está fora.
- **TLS incompleto é problema da origem, não convite a relaxar:** AP e MA não enviam o intermediário
  (Soluti e GlobalSign). Resolve juntando a cadeia; desligar verificação de certificado não é opção.
- **GET público é de graça e responde quase tudo** (forma do formulário, provedor de captcha, stack,
  nome dos campos). O que ele não responde é desfecho e PDF — isso custa um ato.

## Observação e validação de terceiros — 02/11 após13h22

Usuário autorizou própria e Brasil Salomão (44.230.464/0001-60). AP entregou dois PDFs
corretos/R$0, chegadas simultâneas e fila1 sem sobreposição; não é volume sustentado.
SP expirou entre observações, recuperação humana pendente; PE DOM não afere TTL de servidor.
Monitor passivo limitado30min não navega, renova ou emite. Guardas por UUID e sonda aplicados13:42; validação PE aguarda consentimento. Procedimento
no [atendente](README.md#reuso-isolamento-e-manutenção-preparada--0211-após13h22).
PE mantém dívida ativa/inválida licitação e pendência de equivalência com o slug vendido.
PB agora tem contrato visitante independente, ainda sem documento/provider; AC/PR mantidos.

## Retomada concluída nesta rodada — 02/11 após14h11

SP e PE completaram os dois CNPJs autorizados, mesma conexão porUF e originais corretos.
SP renovou humano,doisPOSTs únicos,abas separadas,2,58/2,60s;PE recuperouSSO sem QR e fez
2,52/2,51s,mas exige novo contexto de documento entre pedidos. ReusoSPA recusado antes de
POST;sem apagar guard. Replay/conflicto de IDs reais emSP/PE recusados sem novos atos.
Monitor passivo30min encerrado,sem navegação/emissão/TTL nominal. SP17:16 voltou ao login;
PE sóDOM. PB começou com dois originaisREGULAR/R$0 e implementação preparada;
**implantação18h57** agora exclusiva3019, preservandoSP/PE. Própria+terceiro atravessaram
Laravel/RPA/arquivo em fila real9,357/17,411s;replay/conflito/restart não emitiram. API1069
concluiu com worker database e downloadHTTPS original;1068 foi recusado internamente sem ato.
SP19h: login semQR retornou500 emsignin-wsfed;reentrada regular recuperouSSO200 sem outro
login e novo originalC283221B19508 concluiu2,974s/R$0. Quatro autenticações humanas no
histórico deste dia limitam escala;não sãoTTL/SLA. [Estado porUF](README.md#estado-desta-rodada--dois-alvos-sessões-e-pb).
Gates/abertura conjunta intactos; AC bloqueado/PR congelado. PE equivalência comercial aberta.


## Ordem proposta

| Fase | UFs | Por quê |
|---|---|---|
| 1 | **GO**, **BA** | ✅ **as duas EMITIRAM em 30/10** (GO nº 77359855, 1,14 s; BA nº 20265414051, 2,32 s; R$ 0 cada). Gates fechados até a virada conjunta |
| 2 | **MS**, **MT** | ✅ **as duas EMITIRAM**: MS em 30/10 (nº 210059/2026, 8,83 s, R$ 0,0150 de OCR) e MT em 31/10 (CND 0065617687, 31,13 s, **R$ 0** — captcha por prova de trabalho). Os dois com gate fechado |
| bloqueada | **AC** | Menu medido em Chromium termina em acesso negado; preservar evidências e obter acesso regular ao assistente antes de medir emissão. [Estado](../sefaz-ac/README.md) |
| 3, medida | **AP** | Atendente implantado; própria e terceiro autorizado com PDF e fila serial em02/11. Histórico: segundo ato autorizado: negativa com **PDF original**, controle88DD.278F.93F5.25A6, R$0. Provider/fonte/resolver/testes escritos, gate fechado; demais desfechos e volume sustentado pendentes. [Contrato e ato](../sefaz-ap/README.md) |
| pausada | **PR** | Negativa 40727028-20 em 31/10, sem PDF; datas resolvidas no segundo ato, recusa 403 por automação no terceiro. Gate fechado, frente congelada no [ledger](../sefaz-pr/smokes.md) |
| a decidir | AM, SC, RO, SE, CE, TO, DF, AL | Captcha de terceiro ou navegador; cada contrato e custo ainda precisam de prova própria. A recusa do PR não homologa nem inviabiliza outra UF |
| 4 → 5 | **SP**, **PE** | E2E próprio medido; reuso/terceiros em validação. SP: sessão expirou entre12:26/13:22; renovar humano. PE: dívida ativa, inválida licitação, equivalência com revenda pendente |
| 6, implantada em manutenção | **PB** | ATF060/3019 próprio+terceiro em fila real/PDFs arquivados/R$0;API1069/downloadHTTPS;sem volume sustentado ou gate. [Órgão](../sefaz-pb/README.md) |
| — | ES, RN, PA | 🔴 **diagnosticados em 31/10**, três causas distintas (ES: só o host da certidão fechado, o pai responde · RN: `/24` inteira fechada · PA: aceita TLS e emudece em todo caminho). Falta UM teste pela saída residencial para separar veto ao nosso ASN de origem fora do ar |
| pausada | **RR** | O formulário GeneXus faz a verificação observada no navegador; caminho próprio não priorizado. Segue na revenda; reavaliar contrato ou acesso com a SEFAZ-RR se houver demanda |
| concluída, gate fechado | **MA** | ✅ **EMITIU em 31/10** (certidão 269601/26, 9,25 s, R$ 0,0150 de OCR). Cadeia TLS completada pelo AIA com verificação estrita; JSF/RichFaces em **três passos A4J**, com o campo do documento trocando de nome no meio. 26 testes |
| PDF original | PI | CND própria aberta pelo SIAT público. Atendente na porta 3032. [Medições](../sefaz-pi/smokes.md) |

## Pronto por UF

| Critério | GO | BA | MS | MT | MA |
|---|---|---|---|---|---|
| contrato medido no doc do órgão (grafia exata, envelope, códigos) | ✅ 30/10 | ✅ 30/10 | ✅ 30/10 | ✅ 31/10 | ✅ 31/10 |
| os três desfechos tratados, com o restritivo **nunca** virando débito | ✅ (o restritivo é **hipótese** em config até o 1º ato) | ✅ (idem) | ✅ (idem) | ✅ (idem) | ✅ (idem) |
| teste automatizado do provider (sem rede) e do ramo do resolver | ✅ 13 casos | ✅ 14 casos | ✅ 16 casos | ✅ 27 casos | ✅ 26 casos |
| gate escrito e a revenda intacta como saída sem deploy | ✅ **fechado** | ✅ **fechado** | ✅ **fechado** | ✅ **fechado** | ✅ **fechado** |
| ato real autorizado pelo Felipe, no ledger, com PDF arquivado | ✅ 30/10 (negativa 77359855) | ✅ 30/10 (negativa 20265414051) | ✅ 30/10 (negativa 210059/2026) | ✅ 31/10 (negativa CND 0065617687) | ✅ 31/10 (negativa 269601/26) |
| tempo real medido e parametrizado, com amostra e condições | ✅ 1,1 s · 1 amostra | ✅ 2,3 s · 1 amostra | ✅ 8,8 s · 1 amostra (o OCR domina) | ✅ 31,1 s · 1 amostra (a espera da origem domina) | ✅ 9,3 s · 1 amostra (OCR + 3 passos) |
| desfecho **Positiva** medido | ⬜ | ⬜ | ⬜ | ⬜ | ⬜ |
| `queue:restart` depois do deploy — fonte/binding novo não existe no worker de pé | ✅ 30/10 | ✅ 30/10 | ✅ 30/10 | ✅ 31/10 | ✅ 31/10 |

⚠️ **MS tem uma linha a mais por medir:** o ato exercitou a **reemissão** da certidão vigente
(`chavep`), não a emissão nova (`chave`). O tempo de 8,8 s é de reemissão.

⚠️ **MT é a única assíncrona das cinco**, e isso muda a conta de tempo: a origem enfileira o pedido
e manda voltar em 15 s, então 31 s não é lentidão nossa — é a fila dela. Em compensação é a **única
UF com captcha que sai de graça** (prova de trabalho, ~100 ms de CPU) e a certidão é **conjunta**
SEFAZ + PGE.

🔴 **A lição de método de MT vale para todas as UFs que faltam.** As três tentativas de ato que
falharam não eram limite de taxa: o provider se dizia "Chrome 131" sem nenhum traço de Chrome, e o
F5 da origem recusava — enquanto `curl`, honesto, era atendido do mesmo contêiner. **Cliente HTTP
nasce se identificando.** Se a origem recusar quem se identifica, isso é a origem dizendo não, e a
decisão sobe para o Felipe; variar cabeçalho até o WAF aceitar é contorno de verificação de bot, e
foi barrado de propósito.

🔴 **A ordem não se inverte:** o gate só abre depois do ato, porque é o ato que diz o desfecho, o
texto do PDF e o tempo. Abrir antes seria vender um caminho cujo resultado ninguém viu. E, pela
decisão de 30/10, a abertura é **uma só, para todas as UFs** — não se abre UF por UF conforme vão
ficando prontas.

## Fora de escopo

Dívida ativa e CADIN estaduais (`sefaz/{uf}/divida-ativa`, `sefaz/{uf}/cadin`) são outros produtos.
Preço, cota e card único não mudam. Nada aqui autoriza unificar card ou alterar a vitrine.

## Riscos

- **Emitir sem querer**: o portal emite no POST. Medição para aqui no GET enquanto não houver OK.
- **Origem muda sem aviso** (viewstate, sitekey, provedor de captcha): o gate por UF é o freio.
- **Captcha encarece**: UF de reCAPTCHA pago pode custar mais que a revenda — medir por ato.
- **Volume baixo por UF**: fora de SP/MS/DF/RJ/SC o ganho é pequeno; a economia real está em evitar o
  `606`/`615`/`620` faturado sem certidão, não no preço unitário.

## Log

- 2026-11-02 — PE login humano renovado e um atoE2E próprio viaLaravel:2,57s/R$0,
  original2026.000021515986-14,válido30/01/2027. Escopo/ressalva preservados;gate fechado.
  Sonda sem título/form corrigida,testada e reservada à próxima manutenção do atendente.

- 2026-11-02 — PE conexão consentida após Permitir;Central de Serviços requer login humano.
  SP reconectado ao atendente leu formulário autenticado em705ms,sem login/emissão.

- 2026-11-02 — SP E2E implantado após renovaçãoQR:original B427F6B195C73,2,30s,R$0;
  acompanhamentoQR403HTML/TypeError medido,sem patch de autenticação. SondaPE implantada,
  consentimento humano pendente;21testesNode passaram,gates fechados.
- 2026-11-02 — Atendente estadual isolado implantado/URLs configuradas,gates fechados;
  restart preservou Chromes. AP E2E9,04s/PDF original,R$0;SP sondaGET pede humano,PE conexão
  humana pendente.14testes Node e prova de token/rede;limites e ledger por órgão atualizados.
- 2026-11-02 — SP integrado com adapter preparado e datas pareadas ao link; fixture real,
  regressão167/675,SP8/63,8Node e2pilotos Chromium locais aprovados sem origem. Gate/baseURL
  fechados, serviço não implantado, novos atos e demais pendências preservados.
- 2026-11-02 — SP: perfil exclusivo autenticou e ato02 entregou PDF original negativo
  8843B540B02C7,228.730bytes,R$0. POST HTML/etapa Baixar e validação por número medidos;
  datas UI/PDF divergentes preservadas. Sem vencimento presumido, nova chave ou abertura de gate.
- 2026-11-02 — SP: erro de CapsLock no auxiliar corrigido/testado, metadados de path
  medidos sem cookies exportados;500 persiste, causa aberta. Perfil SP exclusivo preparado
  para comparação, aguardando QR humano, sem novo ato ou alteração comercial.
- 2026-11-01 — SP: primeiro clique Emitir/base63112970 às23:48 retornou ao login, sem
  PDF/confirmação; efeito indeterminado. Sem repetir, retomar humano e conferir solicitações;
  provas/marcadores no órgão. Gates, preço/cota e demais frentes preservados.
- 2026-11-01 — Autorização atualizada pelo operador: emissões em todas as UFs desta migração
  sem novo pedido por ato, preservando limites financeiros/gates/fallback. Ato SP próprio
  preparado com captura/anti-repetição; consentimento nativo pendente, nenhuma nova emissão.
- 2026-11-01 — SP avançou antes da janela: diagnóstico consentido, nova entrada regular
  reconheceu SSO e abriu emissor200 sem novo QR; opções CNPJ Base/CPF medidas. Nenhuma
  emissão, cookie exportado ou gate alterado; causa do500 anterior permanece indeterminada.
- 2026-11-01 — SP: QR confirmado pelo operador, retorno SIDEB500 antes do formulário;
  home pública200. Evidências no órgão, perfil preservado, causa indeterminada fora da janela.
  Retomada útil sem replay/login em loop; nenhuma emissão ou alteração comercial.
- 2026-11-01 — PE avançou: portal reconhece conta, Certidões exige pré-cadastro humano.
  Formulário aberto sem salvar; diagnóstico de iframe corrigido com6testes/piloto Chrome
  offline. Suporte é condicional após cadastro; nenhuma emissão/abertura de gate.
- 2026-11-01 — PE inspecionado com consentimento no Chrome preservado: gov.br403, GPF200
  com erro/ocorrência, portal alternativo sem formulário. Retomada com TELESEFAZ especificada;
  SP público200 no domingo, fora da janela útil. Gates/emissões/preço/cota preservados.
- 2026-10-31 — Continuidade AP→SP→PE: AP abriu frame visitante em Chromium, corrigindo a
  interpretação de `noframes`; SP janela útil conferida, SP/PE aguardam login humano. AC
  bloqueado com condição de retomada. Documentação pendente revisada; gates/oferta preservados.
- 2026-10-31 — AP: um POST autorizado, negativa/controle/data/prazo visíveis, R$0. PDF original
  não arquivado; captura CDP corrigida e validada localmente. Provider/fonte/rota/resolvers/smoke,
  40 testes AP+PR/152asserções e9 Node aprovados; gate/baseURL fechados. SP/PE com VNC temporário
  no perfil preservado, aguardando operador; nenhuma emissão SP/PE.
- 2026-10-31 — AP segundo ato autorizado: PDF original6.784bytes arquivado, controle88DD.278F.93F5.25A6,
  validade60dias, custoR$0; parser/provider conferidos nos bytes reais, ressalvas preservadas.
  Controles/horários novos nos dois atos, sem dedup presumida. Gate/baseURL permanecem fechados.
- 2026-10-31 — Estado conferido contra providers, resolver, gates e ledgers; PR separado de
  entrega com PDF e frente AC especificada até o próximo ato. Nenhuma chamada ou gate alterado.
- 2026-10-31 — ✅ **MA emitiu: certidão 269601/26, NEGATIVA, 9,25 s, R$ 0,0150.** Quatro tentativas,
  e o que me atrasou foi diagnóstico, não origem: as três primeiras devolveram
  `java.lang.NullPointerException` com HTTP 200 e **a mesma tela byte a byte**. Hash igual é sinal
  de que se conserta a coisa errada, e só na terceira eu voltei a ler o formulário INTEIRO — a
  lição que MT já havia cobrado. O fluxo tem **três passos A4J** (selecionar tipo → pedir certidão →
  buscar documento), o campo do documento **troca de nome** no meio (`inscricaoEstadual` 9 →
  `cpfCnpj` 14), a resposta do A4J é **parcial** (sem `<form>`), e quem diz se há documento é o
  `oncomplete` que o servidor renderiza (`if(false)` = não há). O ato que passou voltou com número
  **falso** (`EGATIVA`, recortado de "NEGATIVA"): quinta UF seguida com o parser errado, e a
  primeira em que o erro foi positivo em vez de nulo. 26 testes.
- 2026-10-31 — **MA escrito, e a peça de cadeia TLS nasceu com ele.** Provider `sefaz_ma_cnd`,
  `CndEstadualDiretaMaFonte`, ramo no resolver, gate FECHADO e 18 testes sem rede. Dois cuidados que
  valem para qualquer origem JSF: o `jsessionid` da action **não é opcional** (postar na URL limpa
  perde o `ViewState`), e os `id` do JSF **são gerados** — o campo da resposta do captcha é achado
  pela ESTRUTURA (`maxlength=4`), não pelo nome, senão o deploy da origem quebra a fonte em silêncio
  com sintoma de "captcha recusado". `Support\Egresso\CadeiaIncompleta` guarda os elos que AP e MA
  não servem, sempre com verificação estrita — **nunca** `verify => false`. Infra criada só agora,
  com o primeiro consumidor, como estava combinado. Nenhum ato: falta o OK por chamada.
- 2026-10-31 — **AP e MA destravados, e a culpa não era do nosso bundle.** A spec dizia "falta o
  intermediário no nosso bundle"; a falha é da ORIGEM, que não serve o emissor da própria folha — AP
  manda cinco certificados e nenhum deles encadeia, MA manda só a folha. O próprio certificado diz
  onde buscar o emissor (campo AIA), e com ele concatenado ao bundle do sistema os dois respondem
  `200` com **verificação estrita** (`ssl_verify_result=0`): é completar a cadeia, não abrir exceção
  de confiança, e não se troca isso por `verify => false`. **MA** ficou mapeado por inteiro —
  JSF/RichFaces, `form1:tipoEmissao` 1=IE/2=CPF-CNPJ trocando o campo por AJAX, `javax.faces.ViewState`
  e captcha de **imagem de 4 caracteres**: cai na faixa do MS, que já sabemos operar por OCR a
  ~R$ 0,015. **AP** responde mas é shell de app legado (`IE=5,8,9`) montado por JS, então falta achar
  o endpoint da função. Infra de bundle de CA **não** foi criada: nenhum provider usa bundle próprio
  hoje, e a peça nasce junto da primeira fonte de AP ou MA.
- 2026-10-31 — **ES, RN e PA diagnosticados por camada; RR encontrado.** O rótulo "sem resposta ao
  nosso egresso" cobria os três e estava errado em dois: em ES e PA o domínio-pai responde `200`
  para nós, então não há veto ao nosso endereço inteiro — a origem fechou aquele host (ES) ou aceita
  TLS e emudece em todo caminho e versão de HTTP (PA, que tem dois A records alternando). Em RN a
  `/24` inteira está fechada. 🔴 **Falta um teste só** — repetir pela saída residencial, o que
  separa veto ao ASN de datacenter de origem fora do ar; o Felipe autorizou, mas o classificador do
  agente barra o agente de rotear por proxy para host que recusa nosso IP, então precisa ser rodado
  por ele. Achado de infra no caminho: o proxy **Oracle BR** está morto (não aceita conexão), e quem
  funciona é o **residencial IPRoyal** — não confundir os dois. **RR**: o `404` era host errado no
  nosso doc, não URL inválida; o serviço vive em `portalweb.sefaz.rr.gov.br`, é GeneXus como MT, e
  os campos estão mapeados — o captcha ficou sem caracterizar.
- 2026-10-31 — 🟡 **PR emitiu, e duas das minhas premissas caíram no mesmo ato.** Certidão
  40727028-20, NEGATIVA, 8,5 s, R$ 0,0200, executado pelo Felipe. **O token foi aceito sem proxy, de
  primeira**: a exigência de saída residencial que eu havia escrito era extrapolação do Projudi do
  TJPR (`.jus.br`) estendida a um portal `.gov.br` sem medir. E **o fluxo saiu síncrono** — o ramo
  assíncrono, implementado e testado, nunca rodou contra a origem. Em troca, a certidão veio **sem o
  PDF**: o `certidaoExportar` não aceita o `numeroCertidao`, e `dataEmissao`/`dataValidade` não
  existem na resposta. Sexta UF seguida provando que ler o contrato pelo front não basta. O desfecho
  passou a carregar `documento_ausente` e a guardar o objeto da origem em disco, para o próximo ato
  resolver por LEITURA — cada ato do PR custa um token. **Gate fechado por motivo concreto: certidão
  sem PDF não é entrega.**
- 2026-10-31 — **PR escrito, e a conta do solver fechou.** O preço saiu dos NOSSOS custos de
  reCAPTCHA em produção (R$ 0,015 a 0,04 por token) contra os ~R$ 0,24 da revenda, dentro da regra
  do Felipe de pagar solucionador quando o ato sai mais barato. 🔴 **Mas PR exige saída
  residencial**, e isso é medição, não cautela: o `createAssessment` da origem julga a reputação do
  egresso, e do datacenter todo token — v3, v3-enterprise, v2-enterprise — volta recusado. Quem
  ensinou foi o Projudi do **TJPR**, o mesmo estado. Token e pedido saem pelo mesmo nó com sessão
  pegajosa; sem saída configurada o provider não toca na origem. Criado
  `CapSolver::resolverRecaptchaV3Enterprise`. Também travado em teste o que separa polling de
  pedido novo: voltar é repostar com o MESMO `tokenRequisicao` e **sem** documento. 20 testes, gate
  FECHADO, nenhum POST dado.
- 2026-10-31 — **PR mapeado por GET (R$ 0), e a fase 3 caiu.** A spec tratava PR como o próximo
  passo fácil por "não ter captcha visível"; o bundle Vue mostra `VueReCaptcha` com
  `useEnterprise: true` e `executeRecaptcha('CDWPORTAL_automatica')` — **Enterprise v3 por score**,
  a pior faixa para HTTP e a mais caras de resolver. Em troca, a API é a melhor que vimos em UF
  alguma: base `/cdwportal`, JSON com envelope `ack`, dedup por booleano (`novaCertidao`) em vez de
  tela intermediária, endpoint próprio para a Positiva, PDF por `certidaoExportar/{id}/arquivo`,
  pendências como lista, e `429` com `x-ratelimit-reset` dizendo a cadência. PR também é assíncrono
  (`tokenRequisicao` + `socket.io`), o que para nós é polling. **Segunda vez na semana que "o
  endpoint/arquivo público diz uma coisa e o build diz outra"** — depois do `providers` de MT. Sem
  código: depende de decidir o custo do solucionador contra os ~R$ 0,24 da revenda.
- 2026-10-31 — ✅ **MT emitiu: CND 0065617687, NEGATIVA, 31,13 s, R$ 0.** O que destravou foi parar
  de fingir ser Chrome — o User-Agent falso era o que o F5 recusava, não limite de taxa. O ato
  revelou quatro coisas que o mapeamento por GET não mostrava: MT é **assíncrono** (requerimento +
  `meta refresh` de 15 s, com número de solicitação na URL), o navegador **não manda** o
  `botaoSubmit` (o `onSubmit` desabilita os botões antes de enviar) e manda os ocultos vazios,
  existe **dedup** de certidão vigente, e `origem` é despachante de etapa (60 entrada · 76 enviar ·
  62 emitir nova · 57 reimprimir, que na verdade abre um segundo formulário). O número da CND
  (`CND Nº`) não casava com padrão nenhum — **quarta UF seguida** em que ler o PDF "de cabeça"
  errou. 27 testes, gate ainda fechado. Tela não reconhecida agora é **guardada em disco**, que foi
  o que permitiu mapear a assincronia sem gastar atos adivinhando.
- 2026-10-30 — **MT escrito, e o captcha saiu de graça.** Com OK do Felipe, um POST só no gate
  (R$ 0, sem emissão, sem documento no corpo) provou que o `validate` aceita `provider: altcha`: a
  prova de trabalho resolvida aqui em ~100 ms liberou o formulário real. MT vira a única UF com
  captcha de custo zero — o navegador pagaria Turnstile. Dois cuidados que o código carrega: o teto
  da prova é NOSSO (o `maxnumber` vem de fora e prenderia um worker), e o gate **perde o body do
  POST**, caso em que o servlet não viu o pedido e reenviar é seguro. Fonte, provider, resolver,
  gate fechado e 20 testes. 🔴 O ato autorizado no mesmo dia **não passou**: o ASM recusou o desafio
  para o cliente HTTP da aplicação, enquanto o `curl` do mesmo contêiner recebia 200 no mesmo
  minuto. Nada emitido, R$ 0, e a investigação seguinte esbarra em contorno de verificação de bot.
- 2026-10-30 — **MT mapeado por GET, com uma lição nova de método: endpoint de capacidade não é
  configuração.** `/auth/captcha/api/providers` de MT responde `["cloudflare","altcha","google"]`, e
  esta spec tratou isso como se o Altcha (prova de trabalho, de graça) fosse o caminho — chamando MT
  de "melhor caso das UFs com captcha". O `init()` do `captcha.js` desmente: a lista executada está
  cravada no build como `["cloudflare","google"]`. O que a origem SABE fazer e o que ela FAZ naquela
  página são perguntas diferentes, e só a segunda decide custo. Detalhes e os dois achados de WAF em
  [portais-uf](portais-uf.md#mt-o-altcha-está-no-servidor-mas-não-no-navegador--medido-em-30102026).
- 2026-10-30 — **MS emitiu**, e a terceira UF seguida confirmou a regra: **mapear por GET não revela o
  documento**. O ato voltou `sucesso` com a situação e mais nada, porque os três rótulos de PDF que eu
  havia escrito sem ver certidão nenhuma estavam todos errados — em MS o número vem no próprio
  título (`NÚM:210059/2026`), a emissão vem como "às HH:MM:SS horas do dia DD/MM/AAAA" e o prazo de
  validade vem **por extenso** ("sessenta dias"), o que nenhuma regex de dígito pega. Segundo achado,
  este sobre produto: a reemissão devolveu a certidão vigente **com a data original**, de 23 dias
  antes. É o dedup da origem fazendo exatamente o que se quer (nada de ato à toa), com a
  consequência de entregar documento com data antiga a quem exige emissão recente — a data real
  passou a aparecer no bloco, e inverter o padrão é uma linha de config.
- 2026-10-30 — **MS escrito sem gastar nada**, e com duas lições: o fluxo real de um portal pode não
  ser o `form action` do HTML (são quatro passos por AJAX, e o `Validar` separa captcha de emissão), e
  **a origem pode fazer dedup por nós** — `possuiCertidao` + `chavep` reemitem a certidão vigente em
  vez de gerar outra, que é exatamente a invariante de que dedup decide ANTES de repetir. Correção de
  spec no mesmo commit: o captcha de MS **não** tem OCR local.
- 2026-10-30 — **BA emitiu também**, e com duas lições que valem para as próximas UFs: o postback do
  WebForms **não** entrega o documento (manda abrir `../../Relatorios/Relatorio.aspx`, e é esse GET,
  na mesma sessão, que devolve o PDF — parar antes é concluir "formato não reconhecido" com a certidão
  já emitida), e o PDF do Crystal Reports não é legível pelo leitor nativo, o que criou
  `TextoPdf::melhorEsforco()`. Certidão negativa 20265414051, 2,32 s, R$ 0. **Decisão do Felipe no
  mesmo dia: construir todas as UFs e virar o gate de todas de uma vez**, em vez de abrir UF por UF.
- 2026-10-30 — **GO emitiu: o primeiro desfecho real do caminho próprio estadual depois do RS.**
  Certidão negativa 77359855 no nosso CNPJ, 1,14 s, R$ 0, PDF arquivado no ledger do órgão, parser
  ajustado ao texto medido (título = situação, validade em DIAS somada à emissão, data por extenso) e
  tempo parametrizado. O documento declara-se prova de regularidade estadual (art. 68, III, da Lei
  14.133/2021), o que encerra a dúvida de escopo do tipo 01. Gate segue fechado: Positiva e restritivo
  ainda não têm desfecho medido.
- 2026-10-30 — **GO e BA medidos e escritos, gates fechados.** Contrato de cada portal mapeado só por
  `GET` público (R$ 0, sem POST, sem emissão), cada órgão com diretório próprio e ledger vazio por
  honestidade. Nasceu a `CndEstadualDiretaPortalFonteBase`, que passa a carregar os três desfechos
  para toda UF nova. Dois achados: em **GO** a emissão tem dois passos e o primeiro só confirma o
  nome (medição gratuita de contrato inteiro), e o portal devolve nome de contribuinte para qualquer
  documento, sem captcha e sem conferir dígito verificador; em **BA** o documento vai mascarado e o
  submit é `__doPostBack`. Nenhum preço, cota, card ou disponibilidade alterado.
- 2026-10-30 — Spec aberta a partir das duas sondagens de 29/10, com invariantes tiradas dos caminhos
  de MG, RS, CND Federal e TCU. Nenhum código, gate, preço ou contrato alterado; nenhuma emissão.

## Atualização02/11,20h25 — continuidade sem abertura comercial

PB3019 isolada, dois alvos/fila/perfis/PDFs/replay apósrestart eAPI1069 funcionais.
MG1071/1073 eRS1070/1072 medidos naAPI porHTTPS/filaapi/worker comercial/arquivo/download,
própria eBrasilSalomão; contratos/ressalvas e hashes nos órgãos. PolíticaAPI de tentativa
única e intenção persistente fora do cache aplicada,sem modificar awebexistente.
PEGPF do endereço publicado pela revenda entregou original próprio2026.000021519833-48,
texto igual aoPortal salvo controle/instante: correspondência desta negativaCNPJ semIEativa,
nãoCPF/IE/narrativa/positiva/CRF ou execução intermediária. Dívida ativa/inválida licitação
continuam explícitas ePE segue fora daAPI. PonteGPF em diagnóstico não é vigia permanente.
SP20:05SONDAGEM_INDETERMINADA sem emissão não prova login expirado. Capacidade/disponibilidade
sustentadas, esforço operacional e validaçãoCADDI continuam pendentes. Novos gates fechados,
abertura conjunta,sem fallback pago;AC bloqueado/PR congelado com condições preservadas.

## Atualização02/11,21h — validaçãoCADDI e custo

Conta integradora comum validada em processo privado/banco/fila exclusivos, com providers
reaisMG/RS/AP/PB e quatro originais próprios, um ato/R$0 externo porUF. Débito fictício
R$0,30/UF, outra conta404; isso não abre aAPI pública somenteadmin. AP agora informa
validade calculada/escopo/situação literal. Carga exclusivamente local100intençõesRPA+20API
porUF AP/PB mede fila/isolamento/replay/falha, não vazão real ou folga agregada3018/3019.

Monitor passivo terminou21:02:57 com7amostras/conexõesSP/PE, zero emissão/intervenção;
sem provaTTL/servidor ou vigia funcional permanente. SP teve4logins humanos no período
observado do dia; não cabe prometer operação autônoma contínua ou frequência diária futura.
PE: manter substituição do serviço vigente, sem exigirCRF novo pela ressalva de licitação.
GPF/Portal coincidem na negativaCNPJ semIEativa; busca em todos os alvos/eventos e86PDFs
locais não trouxe PDFPE histórico da revenda. Pendência é comparação concreta dessa entrega
e demais desfechos, não inviabilidade porcaptcha/navegador/ressalva. APIPE ainda excluída.

[Matriz/custosCADDI](../../plataforma/api/cnd-estadual.md):R$0,22 somente como simulação,
infra/suporte por premissas, falhas sem entrega no numerador e nenhuma inflação de demanda
por catálogo. RestriçãoMG/RS é resultado cobrado semPDF na regra atual: alinhar comCADDI
antes de pactuar pagamento por documento. MG/RSweb preservados; novos gates fechados,
liberação comercial e abertura conjunta são decisões separadas. AC/PR sem mudança.

## Continuidade02/11,22h — cincoUFsAPI e descoberta independente

GO/BA/MS/MT/MA reforçados noAPI:PDF/órgão/identidade/camposlegíveis antes doveredito,
escopo/validadecalculada;MTsemreenvio,MS/MAumcaptcha porintenção.154PHP/1329asserções
e 72 Node passaram. GO/BA/MT/MA entregaram originais viaKernelprivado/fila/worker/origem/
arquivo/download,isolamento/replay/conflito conferidos. MS reconheceu OCRautorizado mas
terminou semPDF/retry0/estorno/semrepetição;causaespecífica não preservada,não inferir
inviabilidade. DoisCaptchaCapSolver (umMS/umMA) expressamente autorizados após rejeição
inicial doauto-review;saldoUSDsemvariaçãoobservada,custoindividual nãoinformado,semrecarga.
Gastos reaisapenas noledger,semtrabalho em preço/plano/cota/proposta.

PDFshistóricos darevenda achados apesarUFnull noJSON;comparação dasfamílias/ressalvas
registrada emcadaórgão,semextrapolarpositiva/CPF/IE/terceiros. MonitorpassivoSP/PE5min
implantado semnavegação/renovação/emissão,revisão de silêncio/técnica,não servidor/SLA.
SPentrada22h27chegouaoSSOsem500;forajanela e transição nãoprova expiração. Patchda
sondaDOMterminaltestado/prontoparamanutenção,semreiniciarconexõesagora. PEpendências
históricas/desfechos/APIpreservadas,dívidaativa/inválidalicitação,semnovoprodutoCRF.

[DF](../sefaz-df/README.md),[RO](../sefaz-ro/README.md),[AM](../sefaz-am/README.md)
avançaram emChromiumreal noCJF,semPOST/alvo/documento:formulários,captchas/frames e
diferenças medidos. Sondas comPOSTauxiliarbloqueado nãoprovam falha deórgão.
ACbloqueado/PRcongelado;PB/AP/MG/RS e pendências anteriores preservados.
Novosgatesfechados,semfallbackrevendido;abertura continua conjunta.


Atualização23:02: PE com erro no retorno de logout e home regular sem conta reconhecida;
uma autenticação humana solicitada pelo VNC temporário, sem nova emissão. SP com erro de
retomada na aba antiga, patch preparado para não confundir esse formulário com sessão
utilizável.72Node aprovados; procedimento de aplicação no README SP. Não diagnosticar TTL
ou causa de indisponibilidade por essas telas isoladas. Demais frentes seguem independentes.


Atualização02/11,23:55: PE voltou à home com `CONTA_RECONHECIDA` após login humano por
CPF/senha, sem captcha/2FA segundo relato. Recuperação interativa comprovada, sem emissão;
confiança no navegador como causa é hipótese. Reuso em nova operação, recuperação automática
e TTL continuam pendentes. Erro de logout em aba antiga não anula a home autenticada.


## Atualização03/11 — pendências preservadas e avanço independente

MS/MA: seleçãoOCR CapSolver nativa API, sem cascata e sem mudança do padrão de produção.
Um novo atoMS expressamente autorizado consumiu uma tarefa e uma validação; origem recusou
captcha, zeroPOSTemissão/zeroPDF e estorno no banco privado. Etapa agora conhecida, causa
aberta. Não repetir sem nova intenção/limite; custo individualOCR não informado. MA só testes.
PE: login humano recuperou home23:55; navegação nativa abriu formulário00:10 sem novo login,
sem alvo/Pesquisar. DOM reconhecido até02:42; não prova autorização atual/TTL. Monitor5min
separa erro de logout antigo como aviso quando há formulário, sem reiniciar3018/Chromes.
DF: bundleGET correto e bootstrapmenuPOST200, formulário/radios/campos nativos medidos;
chamadaCloudflare/Jasper só estáticos. Nenhum documento, não implementar retorno por hipótese.
181PHP/1440asserções e73Node passaram. SPpatch continua pronto para manutenção/janela útil;
PEequivalência/API/desfechos, demaisUFs/volume e AC/PR continuam pendentes. Gates fechados,
abertura conjunta, ausência de fallback e chave comercial preservadas; sem trabalho econômico.


## Rodada03/11,03h — implementação DF e homologação MA nativa

DF recebeu móduloRPA/guardas, conferidor do PDF, provider, fonte, resolver e integraçãoAPI.
Dois atos planejados próprios, sem solver/R$0 externo: descobertaoriginal321200823012026 e
cadeia privadaAPI321200823022026. Conta comum/fila/worker/RPA3020/arquivo/download200,
isolamento/replay/conflito conferidos. FinalidadeJuntoGDF, tributos distritais inclusive DA,
CNPJ não cadastrado. PDFmanda sobre JSON com número vazio/data0001. Serviço isoladoCJF,
gatefalse/URL produção vazia, nenhuma alteração nos perfis humanos ou3018/3019.
MA completou clienteCapSolver nativo pelaAPI real, controle269601/26/dataoriginal31/10
preservados; uma tarefaOCR/açãoemissora e download, outrodono404/replaysemato. Padrão de
produção preservado; custo individualOCR não informado. Não extrapolar para clientes/volume.
MS investigado sem novas submissões: última recusa não tem imagem/OCR correspondentes,
conjunto anterior não fecha causa. Nova sondaGET conservou cookies atuais; observador
privado corrige captura porintenção antes de futuro teste limitado. Sem inventar correção
OCR/caso/expiração nem trocar solver. PEobservado porDOMaté03:12 sem emitir para sustentar.
197PHP/1597asserções e78Node. Gates novos fechados/abertura conjunta, sem fallback ou
mudança comercial. Limpeza adiada expressamente, sem bloquear a migração. AC/PR/SP/PE e
as demais UFs/desfechos/capacidade continuam com pendências preservadas.


## Continuidade03/11,03:58 — prova pareada, API e monitoramento

MS fez a única tentativa controlada autorizada: OCR aceito e sessão preservada, Emissaook,
Imprimir302 semPDF. Não repetir; destino do redirect não foi capturado pelo piloto com
redirects bloqueados. EventoDOWNLOAD sanitizado e teste local prontos. A API ainda não tem
prova funcionalMS; recusas antigas continuam sem causa determinada.

GO/BA/MT já completaram a cadeia privada com conta comum: hashes reconferidos e nenhuma
nova emissão. Lote local ampliado para20porUF, teto5emvoo e pressão429sem débito extra,
sem inferir capacidade/disponibilidade dasSEFAZ. DF/MA têm timer5min com GETsem sessão,
estado técnicoDF3020 e referência histórica datada/hash, sem canário emissor; alarme externo
independente do próprio timer ainda falta.

SP/PE continuam preservados. LeituraSP03:57: três formulários/Sair, sem500 na amostra,
fora da janela publicada. Quatro logins humanos em02/11 não viramTTL/frequência diária.
PE03:58: formulárioDOM presente3h47m42 após primeira leitura, sem autenticação do servidor
comprovada; nova operação/equivalência histórica continuam pendentes e não será emitida
certidão para manter sessão viva. EscopoPE segue somente negativaDA, inválida licitação.

A [matriz atual das27UFs](portais-uf.md#matriz-atual-das-27-ufs) contém
uma pendência concreta porUF. **Próxima implementaçãoRO**, pela entrada pública e seleção
CNPJ/captchaPNG embutido medidos; falta retorno/PDF/escopo antes de provider/API. AM na
sequência; AC bloqueado/PR congelado e demais pendências preservados. Gates novos fechados,
sem fallback pago ou trabalho comercial. Bancos temporários não foram limpos por instrução.
Log03/11 — provas no [ledger estadual](smokes.md) e nos respectivos órgãos, no mesmo commit.


## Continuidade03/11,15h27 — recuperação e resultado controlado

MS teve a recuperação auditada sem rede: não há processo/checkpoint da intenção anterior,
portanto destino do302 e documento permanecem indeterminados, sem reemissão; custoOCR real
individual desconhecido. RO mediu doisPOSTs controlados próprios/zeroPDF, segundo11,283s e
mesmoJSESSIONID; ambos erro genérico302. Guardas/captura preparados e seis testes locais,
mas resultado/original/identidade/equivalência ainda insuficientes para provider/API.
SP mediu necessidade de login no servidor dentro da janela15:17, sem500/ato; humano chamado
pelo VNC habitual. PE conserva equivalência parcial negativaDA/GPF/Portal reconferida e
restrição licitação, semCRF. DemaisUFs/provas e gates preservados na matriz27.
Log03/11 — R$0 adicional, nenhuma tarefa paga; ledgers dos órgãos detalham fatos/hipóteses.


## Continuidade03/11,17h45 — MS entregue e sonda SP implantada

Código/artefatos além de dfa35598 foram verificados antes de executar: já havia nova intenção
MS16h39–16h47, não repetir para demonstrar novidade. Integrados checkpoint automático
API/UUID/responsável e recuperação interna exclusiva do download no mesmo protocolo; prova
real privada9900000000001 entregou original/identidade/datas/arquivo/API200/isolamento/replay.
Antiga9800000000001 mantém diagnóstico indeterminado, custo individualCapSolver desconhecido.

SPsonda corrigida implantada em unidadeisolada sob demanda, preservando3018/PE/Chromes;
login exigido16:47/17:37, humano especificamente chamado, sem emissão/renovação automática.
ROcapturas diagnosticadas sem causa verificável e semterceiroPOST, PEescopoDA/equivalência
parcial semCRF preservados. Pendências não paralisaram entregaMS ou implantaçãoSP.
101casosPHP distintos validados/17NodeSP, fonte real conferida separadamente dos testes.
Nenhum gate novo aberto, fallback pago ou mudança comercial; bancos temporários preservados.


## Continuidade03/11,19h30 — preservar SIDEB conforme playbook

Usuário cobrou preservação de sessão: revisão confirmou ausência de mantenedor da aplicaçãoSP.
Corrigido em unidade separada com GETautenticado periódico/sem emissão, estado datado e pausa
persistente sem loop de login. Recuperação regular após login humano19h15 funcionou; primeiro
GET/reuso reais20019h25, monitor integrado19h27. Cadência5min experimental, sem declararTTL
ou manutenção indefinida; renovação/teto fixo seguem sob medição. MesmoSP/PE/3018 preservados.
Nenhuma certidão foi emitida para manter sessão. Gates fechados/abertura conjunta, demais
pendências e custosOCR desconhecidosMS preservados. Procedimento e provas no órgãoSP.

## Continuidade03/11,19h52 — observação SP e original HTML AM

SP manteve oito leituras autenticadas19:25:50→19:51:45,25min54s, sem expiração/recusa/nova
intervenção/ato no intervalo. Conteúdo novoHTTP200 precisa mesma rotaSIDEB/formulário/Sair,
sem erro/login; critérios agora explícitos no histórico. PilotoChromium local recusou
login200 mesmo com DOM anterior autenticado. Timer ativo5min/pausa persistente; TTL/renovação/
teto fixo e recuperação pós-expiração sob manutenção ainda não medidos. PerfisSP/PE/3018 intactos.

MS: replay da intenção9900000000001 reconferido naAPI comum privada com toda rede bloqueada,
original/download idênticos, isolamento404, jobs0/tokens0/ledger intocado. Nenhum novoOCR/POST;
antiga9800000000001 indeterminada e custo individualOCR desconhecido preservados.

AM: ato próprio autorizado limitado a um desafio nativo/umPOST entregou negativa59141963 em
HTML oficialISO-8859-1, identidade/datas/SEFAZ+DA/PGE conferidos; original e brasão arquivados
privadamente, impressãoPDF derivada offline/uma página validada. Não há PDF original observado.
MatcherHTML e guarda contra callback tardio/falha preparados/testados; provider/API/checkpoint/
fila/isolamento/equivalência e outros desfechos ainda necessários. Um ato não prova escala.

RO: capturaNetworkExtraInfo integrada e validada emChromium sóloopback; não preenche causa
dos dois302antigos nem autoriza repetição cega. Sem terceiroPOST/provider. PE segueDA e
equivalência parcial/ausência históricoPDF, semCRF.36casosNode distintos aprovados, pilotos
locais separados da prova realAM. Gasto externo adicionalR$0; sem preços, fallback pago ou
abertura individual. Bancos temporários preservados, matriz27 atualizada/pendências mantidas.

## Continuidade03/11,21h55 — AM/API concluída e requisito24/7 SP

AM: provider/fonte/resolver/spec e serviço isolado3021 implementados. Terceiro autorizado
BrasilSalomão teve umdesafio/umPOST, negativa59142062; HTMLoriginal/PDFderivado preservados.
Falha inicial615 foi do extratorPDFLaravel, diagnosticada nos mesmos bytes e corrigida;
recuperação local na mesma intenção9900000000002 completouarquivo/status/downloads200,
isolamento404/replay/ledgerintocado, sem nova emissão. Equivalência negativa histórica
InfoSimples comprovada. ReinícioAM seguro porPID/início/ociosidade e leitura local antes/
depois validados, sem tocarSP/PE/DF. Serial1/lote local20, sem alegar capacidade de origem.

MS: nova intenção9900000000001 validada porcheckpoint prévio, recuperação realGETImpressao200
16h41/119843bytes eAPIarquivo/download; auditorias17h37/19h41 são replayslocais. Só antiga
9800000000001 segue indeterminada. Documento recuperado é vigente210059/2026/07out–06dez,
não certidão nova datada03/11. Custo individualOCR permanece desconhecido.

SP:13leituras autenticadas19h25→20h17/51min14s, login20h22 sob manutenção. Semreinício/perda
FedAuth nas capturas; teto fixo/inatividade/renovação/SSO/guarda continuam hipóteses. Pausa
mantida semrede, telemetria nova implantada pausada; trava noemissor e arquiteturaSPdedicada
preparadas sem reiniciar3018/PE. Requisito éautonomia24/7, não atendido por sucesso pósVNC.
Pedido de login para simples restabelecimento retirado; novo só comexperimento discriminante.
Fontes oficiais revisadas não documentam nas páginas consultadas refresh/APIdelegávelSIDEB;
não concluir inexistência nem usar legadoeCND como certidãoúnica equivalente.

CE: próximaUF escolhida poracesso/contrato, Chromium200/formulário/scripts medidos, POSTPesquisar
eGETPDF identificados semacionar; original/escopo/datas/equivalência pendentes. ROsemhipótese
discriminante nova permanece semterceiroPOST; headers adicionais não justificam repetir.
PE/DemaisUFs mantidos.74testesPHP e79Node aprovados, prova real discriminada dos testes.
Gasto externo adicionalR$0, sem fallback pago, preços/planos/cotas ou abertura individual.

## Avanço após30107402 —03/11,22h40

[CE](../sefaz-ce/README.md): um POST real próprio22h19 eGETpareado22h21 entregaram negativa
CADINE 202626503910, emissão03/11/26/validade02/01/27. HTML original, PDF derivado offline,
identidade/escopo e equivalência da negativa histórica InfoSimples conferidos (resultado1947,
UFnull exigiu associação peloevento/arquivo). Provider/fonte/resolver/API/arquivos/recuperação
implementados; conta comum 9900000000003 recuperou esse artefato **preexistente** viaRPA 3023,
status/downloads200/hashes/404outra conta/replay/fila0/restart medidos. Isso não comprova
nova emissão pelojob nem checkpoint API pré-emissão. Lote local de 20/pico 1 serial não é capacidade
externa; serviço ativo só prova processo. EmissãoRPAfalse/URL global vazia/gate fechado.

[SP](../sefaz-sp/README.md): comparação passiva das quatro camadas e telemetriaantes/depois
implantada em pausa22h32, sem reiniciar 3018/Chromes. Perda20h17→20h22 continua semcausa/TTL;
SSOantigo não foi capturado, cookies atuais não fecham diagnóstico. Critério deexperimento
escrito; nenhum novo login pedido. [AM](../sefaz-am/README.md)/[MS](../sefaz-ms/README.md)
concluídos no escopo jácomprovado, sem novos atos; MSreentrega vigente de 07/10 e só antiga
indeterminada, AMHTML original/PDF derivado. ROsemhipótese discriminante para terceiroPOST.

PróximaUF porcontrato/acesso: AL, mediçãoChromium do formulário/desafio nativo sem presumir
contratoCE/AM; não iniciarPOST semcaptura/hipótese. Pendências27UFs/perfisPE mantidos,
gates fechados e abertura conjunta/sem fallback pago/sem mudanças comerciais. Provas e limites
no[ledger](smokes.md) e na[matriz](portais-uf.md#matriz-atual-das-27-ufs).

### Complemento22h55 — lacuna de emissãoCE pelo job encerrada

Protocolo9900000000004 em conta comum emitiu nova negativaCADINE202626504607 pelo fluxo nativo
provider→Laravel/API→fila→RPA→SEFAZ→HTML original/PDF derivado→arquivos/downloads200. Reserva
antes do desafio/POST, umPOST/umGET pareados, mesma intenção; outra conta404/replay/conflito/
fila0/recuperação local conferidos. O atendente temporário de um ato encerrou; permanente3023
segue emissãofalse/URLglobal vazia, gates fechados. Prova anterior9900000000003 continua como
reuso distinto, sem reatribuir seu checkpoint. Gasto externo adicionalR$0.
Terceiro/desfechos/capacidade/monitor funcionalCE eSP24/7 continuam pendentes; próximaAL.

## Continuidade após31fc7c22/bfebe0f9 —03/11,23h50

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


## Continuidade04/11,02h — emissão integrada SC comprovada com assistência

Autoridade atual: [SC](../sefaz-sc/README.md) e [matriz27UFs](portais-uf.md). Protocolo8
comprovou nova260140514072741 porAPI/fila/job/RPA/original/arquivo/download, distinta da
recuperação00h55 do original00h43. Buscar pode listar vigentes; Solicitar nova CND é segundo
evento nativo, com checkpoint cifrado e no máximo um ato por etapa. Captcha assistido local
permanece limite: não declarar emissão autônoma AL/SC concluída. AL comparado sem novo gasto,
RR GET/formulário medidos semPOST. SP timer06h05 permanece futuro na conferência01h57; CE
monitorado, perfisSP/PE preservados. Gates novos fechados, abertura conjunta e sem fallback pago.


## Nota do mapa por UF — 04/11

A nota do mapa do card ficou enxuta a pedido do Felipe: `UFS_EM_HOMOLOGACAO` agora traz AL/SC
como "Documento obtido; emissão pendente." e PE com nota VAZIA (estado em homologação sem
texto). UF sem caminho próprio fica INDISPONÍVEL sem nota ("Sem fluxo próprio concluído."
saiu). `CndEstadualPropriaFonte::coberturaPorUf` degrada nota vazia para `null`, então o mapa
mostra só o estado. Estados e gates inalterados; `CndEstadualPropriaAdminTest` segue verde
(27 testes/166 asserções).


Atualização04/11,17h40BRT — SP06h05 foi executado/analisado: cookiesSIDEB/SSO enviados,
redirecionamento até login gov.br, sem bloqueio do guarda e sem recuperação silenciosa.
TTL/causa da perda20:17→20:22 não determinados; não pedir login para restabelecer. Autoridade
no [contratoSP](../sefaz-sp/README.md). Demais provas/pendências da matriz preservadas.


## Frente atual — 04/11 após8412e9a5

RR avançou a original0170E6 e API por recuperação de documento existente, sem repetir emissão
no job. SC recebeu classificação local automática, sem token na medição; autonomia ainda
pendente e prova assistida anterior preservada. AL exige success:true e imagem pareada antes
do clique; não há nova tarefa pagaAL. SP: experimento06h05 executado/recuperação silenciosa
falhou; mecanismos oficiais de refresh/M2M do realm não comprovam concessãoSIDEB, sem novo
login ou reagendamento. Ver contratos/ledgers dos órgãos e [matriz27UFs](portais-uf.md#matriz-atual-das-27-ufs).
AM/MS encerrados nos escopos comprovados; PE semampliaçãoCRF e RO semnovoPOST. Novos gates/API
fechados, abertura conjunta, perfis humanos preservados e ausência de fallback pago mantidos.

SC20h14 — duasGridTask nominalmente autorizadas consumidas/US$0,012; primeira revelou grade
dinâmica e sustentou correção, segunda confirmou reposição semVerificar prematuro. Sem token
final, POSTSEF ou emissão; autonomiaSC continua pendente.93Node e91PHP/1792asserções; gates
públicos/API fechados e perfis preservados. Provas/custos no[ledgerSC](../sefaz-sc/smokes.md).

### Continuação04/11,21h20 — RR no job e recuperação real, sem promover oferta

A partir dec4893f4d: atendente nativoRR agora temOCR offline, captura/reserva cifrada antes do
ato, travas porUUID/navegador, download estrito de mesma origem e recuperação sem reemissão.
Protocolo17/conta comum emitiu novo015134 automaticamente; o cliqueCDP travou após o retorno200.
Reconciliação do mesmo protocolo fez somente oGET pendente→provider→arquivo privado→API/download,
conferindo alvo/escopo/datas/hash, replay sem novo lançamento, conflito422, outra conta404/fila0.
A emissão automática real está comprovada; conclusão direta do job corrigido não está, pois a
prova18 parou noOCR. O original0170E6/protocolo9 continua sendo reuso, sem reclassificar seu histórico.

Falhas dos nove jobs10–18 e seisPOSTs preparatórios das sondas separadas preservados. Falso
consenso doOCR foi identificado, pontuação deixou de ser reparada e leituras divergentes passam
a impedir confirmação. Não basta confiança alta nem uma emissão correta para inferir taxa de
acerto/escala. TarefaOCR paga nominalRR preparada/testada localmente, sem uso e aguardando limite
específico. Custo externoRRR$0; nenhuma atribuição de custo zero ao suporte ou à infraestrutura.

SC/AL seguem com diagnósticos/limites pagos anteriores, sem nova compra. SP não tem renovação
oficial concedida aoSIDEB demonstrada; experimento06h05 falhou, mantenedor pausado, timer sem
nova execução, perfisSP/PE preservados. CE monitorado sem emissão; AM/MS/RO/PE e demaisUFs não
perdem suas limitações. Gates/API pública fechados, cardRR indisponível, abertura conjunta e
sem fallback pago; nenhum preço/plano/cota/proposta alterado. Próxima provaRR deve discriminar
conclusão direta corrigida, sem repetir emissão para preencher matriz.

### Continuação04/11,22h — RR fecha o job controlado; próxima frenteSE

Autorização nominal deuma2CaptchaRR consumida exatamenteuma vez: tarefa84328936448/US$0,0055.
Protocolo19/conta comum gerou00131E no jobcorrigido, PDF original7033bytes, identidade/escopo/datas
conferidos→arquivo privado→downloadAPI200 sem intervenção manual/reconciliação. CDP/checkpoint/
recuperação preparados, intenção nova conferida antes; umPOST emissor e umGET. Replay, conflito422,
outra conta404/fila0 e recuperação local em novo processo/sem rede preservaram hash e custo;
sem nova compra. Provas17/015134 e9/0170E6 mantidas como recuperação/reuso, respectivamente.

Gates novos/URLRR/API pública fechados/cardRR indisponível: falta terceiro/desfechos/taxaOCR/
capacidade/monitorRR/sustentação, sem inferir24/7 da amostra. Não habilitar solver indefinidamente
com o limite nominal consumido nem repetir emissão para manter sessão. Nenhum preço/plano/cota
ou proposta alterado; sem fallback pago. Prova selada noledgerRR no mesmo commit.

SE avançou em quatro navegações públicas: wrapperSharePoint200→iframeSicEmissao/rota404; rota
publicada privada→SSO400/redirect_uri; entradaServiçosOnline publicada oficialmente→SSO/login200.
O portal pai é a entrada regular a prosseguir; não pedir login para corrigir a rota isolada400.
Falta medir autenticação permitida/sessão e formulário/POST emissor, depois equivalência/provider/
API. ZeroPOST/alvo/solver/emissãoSE, R$0. Diretório institucionalSE criado com contrato parcial,
catálogo e ledger. RJ/RO/AM/MS e demais pendências preservadas; SP/PE intactos, CE monitor ativo.

### Continuação05/11 — SP prioritário e certificado SE medido

[SP](../sefaz-sp/README.md) recebeu Chrome/RPA dedicado autorizado com perfil novo, sem copiar
cookies/perfil humano. Queda do executor/reconexão/exclusão verificadas de fato, sem sessão
autenticada; não satisfaz autonomia.28JSONs históricos auditados não preservam assertion/prazos;
novos metadadosOAuth/WS-Fed preparados. Experimento único05/11,06h05BRT no perfil novo medirá
parâmetros do clienteSIDEB/etapa terminal, zero login/emissão, reserva antes da entrada e
indeterminação sem repetição. Timer04/11 consumido/mantenedor pausado/perfisSP/PE preservados.
Sóe-CNPJ disponível; e-CPF/renovação institucional oficial ainda sem alternativa homologada.
Nenhum novo login humano solicitado, nenhuma navegação aleatória para sustentar sessão.

Enquanto SP aguarda janela, [SE](../sefaz-se/README.md) autenticou viaA1 próprio, broker/callback
nativos, refresh200/reuso entre processos e contexto204. Portal/iframeEmissão200; avaliaçãoDOM
posteriorTargetcrashed, logo formulário/POST/provider/API/documento/equivalência não concluídos.
Não ampliar essa prova à autonomia24/7 ou ao gov.br deSP. CorreçõesSC de orçamento eAL de
pareamentoCDP testadas sem tarefas pagas;RRjob19 preservado, piloto não habilitado por falta de
configuração. Base administrativa do card ainda fora doHEAD, hooks preservados separadamente.
AM/MS/RO/PE/demais pendências da matriz mantidas; nenhum gasto externo novo, sem fallback pago.
Gates públicos fechados e abertura conjunta permanecem; próxima leitura é o resultadoSP06h05.

### Continuação05/11,02h44 — SE719570/API20 porrecuperação, SP semnovoresultado ainda

SE: auditarcapturas antigas confirmouzeroPOST emissor; formulário recuperado noRPA isolado.
Umaemissão201→719570/2026; guardasOPTIONS/201 corrigidas semreenviar. ReportGET500 porparâmetros
indevidos eGET200 após contratoModalnativo corrigido. PDF original/CNPJ/escopo/05/11→05/12
conferidos, provider/arquivo privado/downloadAPI20 porcontacomum/isolamento/replay comprovados.
Emissão foradoworker eentrega porrecuperação, nãojobintegral autônomo; runtimeemitirfalse.
Faltam integrarautenticador, expiração/token de report, equivalência histórica/terceiros/
monitorfuncional/capacidade. Fontepublicada/contratonegativo comparados semchamada paga.

SP: 06h05aindafuturoàs02h44; timeroriginalmantido/serviçonãoiniciado. Isolamento emcontainer,
restart comcookiesintético eA1readonly comprovados; semloginSIDEB ouTTL. Fontesoficiais admitem
e-CNPJ paraautenticação do representante, portanto e-CPF nãoé pré-requisito demonstrado.
Cliente mTLS deumPOST nativo preparado/testado masnãoexecutado. Mesmasonde06h05 captura/análise
sanitizada, semredeadicional; lerresultado antesdeautenticar. Nenhuma necessidadeVNC demonstrada.

86Node/12PHP/46asserções finais, gastoexternonovoR$0. Provas emledgersSP/SE; gatepúblico/API,
aberturaconjunta/perfisSP/PE preservados. AM/MS/RR encerrados sónoescopo anterior; RO/PE/SC/AL
edemaisUFs comsuaspendências intactas, semfallbackpago ou trabalhocomercial.

### Continuação05/11,15h49 — SP06h05 analisado; SE autenticador integrado real

SP: journal confirma06:05:00→06:05:07/sucesso técnico. Perfil novo chegou a login200, sem
sessãoSIDEB prévia; cadeiaWS-Fed/Identity/IDP-SP/gov.br temwfresh0/max_age3600/promptvazio,
sem grant/refresh observado. Parâmetros de entrada não demonstram TTL nem causa da perda
antiga20h17→20h22. Experimentoe-CNPJ corrigiu esperaDOM e chegou nohCaptcha gov.br, antes
do certificado; widget mostrou “Por favor, tentar novamente” e zeroimagens. Fase delimitada
encerrou com0POSTcertificado/solver/emissão/gasto; captura cifrada, causa não determinada.
Guarda visual corrigida/testada para interromper recusa semimagem e capturar rede, sem outra
execução de login. VNC encerrado; não solicitar repetição humana para apenas restabelecer.
AceitaçãoA1/2FA/reentrada oficial e autonomia continuam bloqueios concretos, sem concluir
inviabilidade porcaptcha. [Contrato/ledgerSP](../sefaz-sp/README.md).

SE: autenticadorcomponível aojob implementado; prova emChrome novo/A1 oficial→contexto204→
refreshPOST200 posterior→formulário próprio pronto,15:48:42→15:49:12,semhumano. RUMopcional
segue bloqueado sem contaminarSSO, DOMterminal aguardado, OPTIONS/204 capturados corretamente.
Recriado apenasexecutorSE cominit:true após207zumbis/limitePIDs; zerozumbis/recusasPIDs/OOM
depois, A1readonly/checkpoints preservados e original719570 intacto. Sete execuções diagnósticas,
quatroGETsmTLS e doisPOSTscontexto, **zeroPOSTs emissores/nova certidão**. Runtimeemitirfalse;
composição nominal/nova intenção integral atéAPI ainda pendentes. API20 anterior permanece
prova de recuperação real, sem repetir sua validação. [Contrato/ledgerSE](../sefaz-se/README.md).

40testesNode locais; pacote privado188artefatos/manifesto noledger. Perfis humanosSP/PE
conferidos pelos mesmosPIDs/inícios, CEpassivo preservado, AM/MS/RR e demais27UFs sem repetir
provas concluídas. Gates públicos fechados/abertura conjunta, zero gasto incremental/semfallback.
