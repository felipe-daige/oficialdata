---
status: em-andamento
atualizado: 2026-12-17
owner: OficialData
tags: [provedor, sefaz-am, cnd-estadual, descoberta]
---

# Secretaria de Estado da Fazenda do Amazonas: negativa própria, gate aberto em 08/12/2026

> **08/12/2026: gate ABERTO por ordem do Felipe** (tela e `cnd-estadual-am`), com a InfoSimples
> sem saldo desde 02/12. A trava dos dois CNPJs do piloto saiu das três camadas (fonte, provider e
> robô); qualquer CNPJ numérico segue para o atendente `rpa-cjf:3021`. O parser só aceita negativa do
> PRÓPRIO alvo: positiva, contribuinte cadastrado na UF ou formulário novo viram `retry`, sem
> veredito e com estorno. Os outros desfechos e a capacidade sustentada seguem sem medição.
> Implantação depois do merge: release nova, restart só da unit da UF, `.env` e `config:cache`.

[Origens](../origens.md) · [Frente estadual](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- Este README: contrato do formulário e da negativa HTML própria, com limites de integração.
- [Catálogo operacional](catalogo-operacional.md): chave/origem/executor.
- [Ledger](smokes.md): observações,gasto e lacunas.

## Falha antes do desafio em 10/12/2026

As três intenções do lote 1528 ficaram apenas com `reserva.json`. A release ativa gravava
`desafio.json` antes de acionar o reCAPTCHA e retornava código genérico ao capturar falhas
anteriores. A sonda GET de 15/12 encontrou os campos esperados e o reCAPTCHA pronto.

O portal aplica o jQuery Mask em `.mascara-cpfcnpj`, com observador a cada 300 ms.
`removerMascara()` usa `#nrDocumento`. O plugin cancela o observador pelo seletor original,
portanto a chamada antiga deixava a máscara voltar durante a digitação. O robô agora desativa
a máscara pela classe e confere os 14 dígitos antes de reservar o desafio.

O journal recebe `SEFAZ_AM_FALHA` com `etapa`, `codigo` e contagem de POSTs registrada pela
guarda. Identificação do alvo, cookies e mensagens de exceção ficam fora desse log.

- [x] Diagnóstico GET, regressão da máscara e teste de log.
- [ ] Release do atendente e emissão de prova para o CNPJ da casa após OK do Felipe.

Log 15/12/2026. Corrigido o observador da máscara no preenchimento e registrada a etapa de
falha no journal. Evidência da sonda no [ledger](smokes.md#diagnóstico-do-lote-1528-em-15122026).

## Retentativa antes do POST

Com zero POSTs registrados pela guarda, o atendente bloqueia callbacks tardios,
encerra o Chrome e libera as reservas do atendente e da rota. O retorno
`AM_NADA_ENVIADO` com `posts: 0` vira `retry` sem cobrança no Laravel.
Uma nova chamada explícita pode usar o mesmo pedido. Com POST registrado,
a reserva é preservada e a falha de execução retorna
`ATO_AM_A_CONFERIR_SEM_REPETICAO`.

Log 17/12/2026. Duas tentativas com o mesmo pedido cobertas offline. A segunda
é admitida após falha antes do POST, e uma terceira é bloqueada após o envio
simulado. [Validação offline](smokes.md#validação-offline-da-retentativa-em-17122026).

## Contrato parcial —02/11,22h

Entrada:`https://sistemas.sefaz.am.gov.br/GAE/mnt/dividaAtiva/certidaoNegativa/emitirCertidaoNegativaNaoContPortal.do`. GET público eChromium153 real no nóRPA CJF,perfil descartável/headless,
sem disfarce,credenciais,solver ou emissão;POSTs bloqueados eTLS estrito.

**HTTPS/TLS estrito funcionou**,atualizando a pista antiga deHTTP.
Form POST na própria rota,`nrDocumento`,checkbox `csCompleto` (“CND completa”),hidden
`g-recaptcha-response`,submit `method`/id`botaoEmitir`. O campo chamado `method` encobre
a propriedadeDOM `form.method`; usar atributo conformeGET para ler o método. Depois doJS,
maxlength observado15,contra18 noHTMLbruto; não fixar máscara por hipótese. Iframe
`/GAE/html/recaptcha-script.html` eiframeCAS `online.sefaz.am.gov.br/cas/login` presentes.
**IframeCAS não comprova login obrigatório** na rotaNãoContribuinte. Nenhumalvo,checkbox
ou submit acionado;zero requisições nãoGET no período. Captcha não comprova necessidade
de intervenção obrigatória sem medir ocomportamento nativo.

## Estado e retomada

- [x] Descoberta do formulário público emChromium real, sem alvo naquela etapa.
- [x] Scripts de máscara/submit/captcha e valor CND completa medidos por GET em03/11,16h21.
- [x] Uma ação nativa controlada em03/11,19h44 entregou negativa HTML oficial/identidade/datas.
- [ ] Demais tipos/enums, CND completa, desfechos e atendimento além dos dois alvos medidos.
- [x] Identidade/escopo/datas/equivalência da negativa e API/arquivos/download conferidos.
- [x] Provider/fonte/API e proteção por intenção implementados; nenhum gate próprio aberto.
- [ ] Outros desfechos, estabilidade/capacidade sustentadas e abertura conjunta.

**Concluído no escopo medido:** dois CNPJs negativos, HTML original/PDF derivado, equivalência
negativa, API privada/arquivos/download e recuperação local. Próximo passo é ampliar desfechos
e capacidade quando houver dúvida concreta, sem repetir essas validações. Antes de submeter,apresentar alvo/operação/
custo/limite dentro da autorização vigente. Log02/11: descobertaR$0;pendências deAC/PR/MS/
SP/PE preservadas,abertura conjunta. Provas noledger.

## Contrato complementar —03/11,16h21

Chrome descartável/TLS estrito, nenhum alvo/clique/POST permitido/solver/login. A máscara
nativa troca CPF/CNPJ pela quantidade de dígitos; `maxlength=15` é efeito inicial do plugin,
não limite contratual do CNPJ. Submit oculto `method=emitir` executa `removerMascara()` e
desmascara `nrDocumento`. CheckboxCNDcompleta marcado envia `csCompleto=S`; não foi acionado.
Iframe público oferece botão reCAPTCHA com callback `onSubmit`: envia token por `postMessage`
ao pai, que preenche `g-recaptcha-response` e **clica o submit oculto automaticamente**.
Portanto obter/resolver o desafio pode iniciar emissão; montar guarda/reserva/captura antes
de interagir com o botão/callback. Não usar token para preparar sessão nem repetir callback.
O iframeCAS de loading continua sem provar login obrigatório no emissorNãoContribuinte.

Naquela medição, contrato de retorno/PDF/escopo/equivalência ainda era insuficiente; não nasceu provider/API.
Log03/11 — lacuna máscara/callback reduzida por scripts públicos, R$0/zeroatos. Próximo:
medição nativa limitada com guarda instalada antes do desafio, sem presumir cobertura pela
caixa “CND completa”; só integrar após original conferível. Evidência no[ledger](smokes.md).

## Original medido —03/11,19h44 BRT

Um desafio nativo e um POST autorizado para a OficialData, sem marcar CND completa,
entregaram a negativa **59141963**: CNPJ63.112.970/0001-07/F.D.D.SERVICOS LTDA,
emissão03/11/2026,18:44:32 na origem, validade03/12/2026. Não houve login, desafio humano,
solver pago ou segundo POST. Esse resultado isolado não homologa automação contínua.

Resposta200 **HTML oficial ISO-8859-1**,3959bytes, SHA256
`2ee565808d90d44df2d40d25e62011adfa40f284c8cd0fc169db7b73ea8896cc`.
Escopo escrito: sistemasSEFAZ e dívida ativa estadual/PGE, débitos fiscais em atraso;
certidão conjunta. A ação do formulário de visualização é
`/GAE/mnt/dividaAtiva/certidaoNegativa/visualizarCertidaoNegativaNaoContPortal.do`;
nenhum POST nessa ação foi feito. Não foi identificado PDF original/download separado.

HTML e brasão originais preservados; impressão Chromium local, sem rede/emissão,
gerou PDF derivado96945bytes/uma página, identidade/datas/escopo conferidos por texto e
visualmente. Não chamar a impressão de PDF original. Decodificar HTML conforme charset:
UTF-8 aplicado aos bytes latinos produz acentos incorretos sem indicar corrupção da origem.

`src/sefaz-am/{medicao,documento}.mjs` agora reconhece esse retorno HTML, valida identidade/
datas/escopo e encerra a captura; guarda reserva antes do desafio/POST, bloqueia duplicidade,
persiste recusas fora do contrato e impede callback tardio após falha. Dez casos locais AM
aprovados. Código de medição não é provider/API implantado nem prova de fila/capacidade.

- [x] Original HTML, impressão derivada e identidade/datas/escopo próprios conferidos.
- [x] Provider/API, reserva durável/recuperação local, arquivos/download e isolamento.
- [x] Equivalência da negativa com PDF históricoInfoSimples; dois alvos reais medidos.
- [ ] Outros desfechos/opçãoCNDcompleta, capacidade/estabilidade sustentadas.

Log03/11,19h52 — ato próprio entregou HTML, custo externo realR$0; intervenção humana não
necessária nessa tentativa. Priorizar integração privada e comparação histórica, reutilizando
o original para evitar outra emissão sem dúvida nova. Gates fechados/abertura conjunta.

## Integração e prova funcional —03/11,20h52–21h44

Provider`SefazAmCertidaoProvider`, fonte`CndEstadualDiretaAmFonte`, resolver e specAPI estadual
integrados. Chave vendida continua`cnd_estadual`; slugpróprio`sefaz-am/certidao-debitos`.
Gate`cnd_estadual_direta_am` **ausente da lista liberada**; spec permanece manutenção/fechada.
URL`rpa.sefaz_am.base_url` explicitamente necessária, padrão vazio, sem nó genérico/fallback.
Configuração do piloto é privada no processo, sem alterar env/gates globais ou liberar contas.

Serviço isolado3021 noCJF, unidade`oficialdata-sefaz-am.service`, release atual
`/estado/sefaz-am-api/releases/d25ef0e88e39524b`, manifestoSHA256
`d25ef0e88e39524bcce3e7873ee5c7ec81d5f71a4ef09f31d43bfcdc24b1dfd8`.
Reiniciou somente esse novo serviço após correção; SP/PE/3018/3019/DF3020 preservados.
`GET /estado` autenticado confirma processo/escopo, **não emissão funcional contínua**.

Contrato interno: POST`/sefaz-am/certidao` recebe documento/UUID/responsável do job confiável;
somente os dois CNPJs autorizados, CNDcompleta=false. Reserva durável e exclusiva antes de
abrirChrome; desafio/POST têm marcadores fsync e contextoAES-GCM cifrado, arquivos0600/dirs0700.
RPA serializa uma operação por vez. Nenhum segundoPOST ou novo desafio da mesma intenção,
inclusive após restart/resposta perdida/cache apagado; UUIDrepetido/conflitante é recusado.
Cada operação temChrome/perfil descartável separado, sem usar perfis humanosSP/PE.

POSTinterno`/sefaz-am/recuperar` só lê a reserva vinculada a responsável/alvo. Pode finalizar
impressão com HTML/brasão locais já salvos, semJavaScript/rede; nunca reloga ou reemite.
Trava por intenção impede duas recuperações simultâneas; resultado/hash divergentes não
viram sucesso. Ação internaLaravel`SefazAm/RecuperarDocumentoApi` reconcilia no mesmo protocolo,
sem débito/estorno novo. Não há parâmetro público de disco/URL/JavaScript/credencial.

**Ato funcional:** conta integradora comum em banco/fila privados, KernelHTTP→job/worker
real→RPA3021→SEFAZ; BrasilSalomão44.230.464/0001-60, um desafio nativo/umPOST20h52.
Negativa**59142062**, emissão03/11/2026/validade03/12/2026, nome/CNPJ/escopo conferidos.
HTML3971bytes original e PDF97010bytes derivado foram produzidos. A primeira entregaAPI
retornou615 por leitura nativa inadequada doPDFSkia, não por falha de emissão da SEFAZ.
Diagnóstico dos mesmos bytes: extratornativo1326caracteres ilegíveis; poppler1541caracteres
com dados idênticos aoHTML. Providercorrigido exige essa concordância, sem aceitar só tamanho.

**Recuperação21h44:** mesma intenção/protocolo**9900000000002**, uma chamada interna aoRPA
para ler os arquivos, zero requisiçãoSEFAZ/OCR/novoPOSTemissor. Provider→arquivos privados
Laravel→status200 e doisdownloads200, bytes idênticos. APIdeclara`documento_formato_original=html`,
`documento_pdf_tipo=impressao_derivada`; `documento_url` entrega impressão e
`documento_original_url` termina`?formato=original`. HTML é anexo comcharsetISO-8859-1,
nosniff/sandbox; PDF temheader`X-Documento-Versao: impressao-derivada`. Paths privados não
saem noJSON. Outra conta404 emstatus/PDF/HTML; replaylocal semRPA e ledger intocado/jobs0/
tokens temporários revogados. Não reemitir para tornar a prova linear após a correção.

**Equivalência comprovada para essa família negativa:** um evento histórico200 daInfoSimples,
PDF90911bytes associado aoresultado, entre86PDFs estaduais examinados, foi aceito pelo
mesmo verificador deCNPJ/datas/SEFAZ+DA/PGE. A [página pública do slug](https://infosimples.com/consultas/sefaz-am-certidao-debitos/)
aponta a mesma rotaNãoContribuinte. Semchamada paga de descoberta. Isso não homologaCPF/CGF,
outros desfechos ou opçãoCNDcompleta; não criarCRF/produto adicional.

Capacidade comprovada: fila serial1 e lote local20 comalvos alternados, UUIDs/conflitos/
isolamento. Não extrapolar vazão de duas negativas. Gasto externo real desta operaçãoR$0,
sem solver/proxy pago; tempoRPA15,236s inclui impressão, distinto da recuperação posterior.
Log03/11 — provaAPI privada negativa/terceiro concluída com recuperação; sem ingressoHTTPS
público ou promessa de disponibilidade. Monitoramento funcional/sustentação/desfechos pendentes.

## Recuperação técnica do atendente —03/11,21h55

A primeira atualização do serviço mostrou uma falha concreta de deploy: parar o clientehost
`docker exec` não encerrouNodea7bca4c840039da7 dentro do container. A versão seguinte não
ocupava3021 e o supervisor repetia inicialização, sem qualquer atoSEFAZ. O processo antigo
continuava servindo leitura dearquivos; isso não justificava declarar a nova release ativa.

Corrigido `ExecStop` por`src/sefaz-am/parar.mjs`: conferePID/ticks/argv da releaseAM,
ausência de pedidoRESERVADO/recuperação emcurso e só então enviaSIGTERM aoNode identificado.
Não encerraChrome/perfis humanos/container/outrosRPAs. Casos de identidade divergente ou
operação emandamento recusam parada, semforçar por tempo.

Reinício real21:55:28→21:55:29: PID434624/ticks97066830→PID434710/ticks97070466, mesma release
finald25ef0e88e39524b, endpoint200 antes/depois, NRestarts0/serviçoactive. Recuperação interna
dos mesmosHTML/PDF preservou ambos oshashes e recusou outroresponsável, sem emissão/OCR/
redeSEFAZ. Isso valida recuperação técnica/local do serviço, não disponibilidade contínua
da origem. WorkersAPI públicos não foram reiniciados, gates continuam fechados.

Log03/11,22h40 — revisão de30107402: o escopo acima permanece concluído com as provas existentes,
sem nova emissão. Não atribuir o PDF derivado à origem nem ampliar a negativa aos desfechos não medidos.
