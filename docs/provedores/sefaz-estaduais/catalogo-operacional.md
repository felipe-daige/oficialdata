---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [provedor, catalogo, sefaz-estaduais]
---

# Secretarias estaduais da Fazenda — seletor — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [cnd_estadual](../../../app/Services/Consultas/Fontes/CndEstadualFonte.php) | `infosimples` | Terceiro | sim | sim / sim | → `cnd_estadual_direta_mg` (condicional ao alvo/config) |
| [sintegra](../../../app/Services/Consultas/Fontes/SintegraFonte.php) | `infosimples` | Terceiro | sim | fora da vitrine / sim | — |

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

## Evidência e regras compartilhadas

05/11,15h49 — SP permanece bloqueado para autonomia: sonda06h05 executou e o experimentoA1
parou antes domTLS emhCaptcha gov.br semimagem; sem novo solver/emissão. SE tem autenticador
integrado/A1→contexto204/refresh200→formulário próprio reais emChrome novo, zero nova emissão;
original/API20 porrecuperação preservados. Jobintegral/capacidade ainda pendentes, runtimeSE
emitirfalse. Não alterar disponibilidade pública pela nova prova parcial. Ver[matriz](portais-uf.md).

### Piloto web administrativo — 04/11/2026

O pedido explícito de um segundo card cria `cnd_estadual_propria` (**CND Estadual — própria**).
A fonte atual permanece com seus caminhos e gates. O novo card é restrito ao **ator admin**,
inclusive quando opera outra conta; ser membro de uma conta cujo responsável é admin não
concede acesso. A autorização é conferida também antes da execução na fila.

O piloto usa uma UF por alvo, mantém blocos/resultados separados e não recorre à revenda.
Readiness técnico é independente do gate público: a seleção admite apenas os executores
explicitamente mapeados e configurados, respeitando tipos de documento e alvos de cada UF.
SP, PE, AL e SC continuam fora da emissão deste piloto enquanto persistirem os bloqueios
documentados. Preço/cota usam a referência existente de CND estadual; o novo card não integra
kits nem autoriza abertura pública conjunta. Provas de emissão e limites continuam nos ledgers
estaduais, sem inferir homologação de `pronta()` ou da presença do card.

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
