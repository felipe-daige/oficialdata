---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, origem, sefaz-ms, cnd-estadual, caminho-proprio]
---

# SEFAZ-MS — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Recuperação validada: origem e API, com intenção identificada

**Validado para a nova intenção privada9900000000001 de03/11,16h39–16h47:** o checkpoint
representa o pedido dessa conta/responsável e CNPJ63.112.970/0001-07, com UUIDestável do job.
Ele foi criado antes do POSTEmissao; não é checkpoint reconstruído da tentativa03h47.

1. Nova intenção: umOCR/Validar aceito, umPOSTEmissao200/ok e GETImprimir302 paraImpressao,
   na mesma sessãoPNDFIS. O primeiro processo parou por rota não permitida no piloto.
2. **Recuperação real na origem**, em outro processo03/11,16:41:59BRT: restauração do
   checkpoint cifrado e GETHTTPS `/pndfis/Home/Impressao` retornou200/119843bytes. Nenhum
   novoOCR/Validar/Emissao. A resposta e os headers dessa leitura estão preservados cifrados.
3. O original baixado foi arquivado e entregue no **mesmo protocoloAPI9900000000001**,
   com status/download200, identidade/datas e isolamento de outra conta conferidos.
4. Auditorias17h37 e19h41 foram **replays locais**, com toda rede bloqueada: comprovaram
   persistência/entrega/isolamento posteriores, não outra recuperaçãoHTTP na origem.

PDF recuperado: negativa vigente210059/2026, emitida07/10/2026, validade06/12/2026
(60dias do texto). O mesmo número histórico foi reentregue pela origem; não afirmar que foi
criado documento novo em03/11 nem atribuí-lo à tentativa perdida. SHA256
`741aace12a10853374654f520031adb49b961e0a5c831d0b8ada9de4ea7411e1`.

**Somente a tentativa antiga9800000000001/03h47 segue indeterminada quanto ao download.**
Seus Location/CookieJar/chaves não foram persistidos e não há como recuperá-los dos artefatos
atuais. Não manter a nova intenção validada como pendente de recuperação. Permanecem abertos
outros desfechos/alvos/capacidade, custo individualOCR desconhecido e abertura conjunta.
Log03/11 — cadeia real e replay discriminados por evidência, sem novo ato emissor.

## Retomada para sessão nova — 03/11/2026

**Última evidência:** cadeia real privada16h39–16h47, protocolo9900000000001:
API→fila/worker→checkpoint→Emissaook→Imprimir302→Impressao200/PDF→arquivo→API/download200.
Provas em `assets-privados/sefaz-estaduais-ms-sp-am-20261103/ms/` e [ledger](smokes.md).
A tentativa03:47/9800000000001 permanece indeterminada e foi preservada.

**Comprovado:** negativa histórica 210059/2026; na intenção privada 9800000000001 houve
um OCR, validação aceita/sessão preservada, Emissão ok e Imprimir 302 sem PDF. O processo
encerrou sem checkpoint de Location/CookieJar/chaves; não há recuperação executável dessa
intenção nos artefatos atuais. **Nova intenção:** 210059/2026 reentregue com identidade,
emissão07/10/2026/validade06/12/2026,119843bytes. O redirect desta intenção vai paraImpressao;
isso não reconstrói o destino perdido às03:47 nem explica recusas anteriores.

**Tentativas e freios:** 02/11 sem etapa completa, 03/11 00:31 com captcha recusado/zero
emissão, 03:47 com emissão aceita/sem download e 15:21 só auditoria. Não repetir OCR,
validação ou Emissão, não trocar solver/grafia, não limpar reserva/banco para tentar de novo.
O evento DOWNLOAD foi acrescentado após o último ato; não recompõe a captura perdida.
Custo individual CapSolver anterior desconhecido, sem transformar sentinela zero em custo.

**Próxima ação:** sustentar/desfechos/capacidade e recuperação futura no contrato medido,
sem repetir o ato concluído para demonstrar novidade. Checkpoint agora automático no fluxoAPI
do job, com UUID/responsável; ação internaRecuperarDocumentoApi entrega no mesmo protocolo
somente por download/local, sem novos lançamentos. Prova real privada própria concluída;
terceiros/CPF/IE/positiva/restrição/volume e abertura conjunta permanecem pendentes.

**Conferência17h37:** nova prova acima verificada no banco/KernelAPI privado e por replay
local, com rede de origem bloqueada. Original119843bytes/hash idêntico; outra conta404,
jobs0/tokens0, ledger intocado e conta semadmin. Inspeção visual do PDF confirmou CNPJ,
controle, data original e prazo de60dias. Não houve novoOCR/POST para repetir a prova pronta.

**Preservar:** banco/fila privados e artefatos do protocolo, original histórico e reservas;
o piloto PHP antigo já encerrou. MS usa CookieJar HTTP por intenção, sem perfil humano a
copiar. Não tocar nos Chromes SP/PE ou nos serviços 3018/3019/3020 para diagnosticar MS.
Gate fechado/abertura conjunta, sem fallback pago. [Ordem e autorizações](../sefaz-estaduais/caminho-proprio.md#retomada-para-sessão-nova--03112026).

- [x] Memória de retomada e limites conferidos offline; nenhuma emissão nesta preparação.
- [x] Checkpoint privado cifrado e recuperação exclusiva de download testados offline em03/11,16h; ver contrato abaixo.
- [x] Checkpoint integrado ao jobAPI e prova real privada16h47: original/identidade/datas/arquivo/download/isolamento/replay.
- [ ] Homologação de outros alvos/desfechos/capacidade; tentativa03:47 permanece indeterminada.

Log 03/11/2026 — Retomada consolidada; intenção antiga indeterminada e custo OCR desconhecido,
sem novas operações.

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): a chave vendida, o provider, o estado do gate e o custo por ato.
- [CND estadual (Certidão Tributária)](certidao-debitos.md): contrato do PNDFIS público medido em 30/10/2026, base do caminho próprio no lugar da InfoSimples.
- [Smokes](smokes.md): ledger append-only da negativa 210059/2026 e das tentativas API posteriores sem PDF.

## Checkpoint seguro — 03/11,16h

Desde16h39, o jobAPI fornece UUIDestável/responsável e `CheckpointApi` monta automaticamente
o checkpoint no provider. Continua disponível injeção privada; não há parâmetro público de
disco/recuperação nem abertura de gate. Contexto cifrado com `Crypt`/APP_KEY,
vinculado à intenção e responsável, diretório0700/arquivos0600, trava exclusiva e gravação
atômica com fsync de arquivo/diretório antes do POST emissor e de cada GET de download.
Uma intenção reservada não volta a consultar. Emissão com resposta perdida/307/sem solicitação
continua indeterminada; não se repete. Redirect automático desativado inclusive no POST.

`recuperarDownload()` restaura o CookieJar da mesma intenção confirmada e só faz GET HTTPS
em `servicos.efazenda.ms.gov.br/pndfis/Home/Imprimir` e `/pndfis/Home/Impressao`, até quatro saltos por chamada. Guarda
Location/cookies privadamente antes de prosseguir; outro host, HTTP, login/erro, loop ou rota
desconhecida interrompem sem rede ao destino. Original obtido fica cifrado para replay local;
API mantém a conferência de identidade/escopo/datas. **Não há recuperação da tentativa03:47**,
que continua perdida. A nova intenção teve umOCR/umPOST, e a recuperação sóGET/local.
Contrato e limites completos em[certidao-debitos](certidao-debitos.md).

Log03/11,16h — checkpoint e retomada entre instâncias testados com HTTP/OCR simulados;
gate resolvido falso no app real, DI padrão sem checkpoint. Provas/testes no[ledger](smokes.md).

Log03/11,16h47 — prova real privada concluída no mesmo protocolo após recuperação do GET
Impressao; arquivo/download íntegros, outra conta404, replay local e ledger intocado. Custo
individual de uma tarefaCapSolver nova não informado; zero de origem, sem recarga/cascata.
99testesPHP/1716asserções e Pint aprovados. Gates fechados; workerAPI público não reiniciado.

Log03/11,19h41 — nova auditoria do protocolo9900000000001 já concluído, com rede bloqueada:
recuperação/replay local, APIstatus/download200 e mesmo original119843bytes/hash, outra
conta404 nos dois endpoints, jobs0/tokens0/ledger intocado. NenhumPOST/OCR adicional;
tentativa antiga9800000000001 permanece indeterminada. Prova noledger; não é homologação
de ingressoHTTPS público/escala ou dos demais alvos/desfechos.

Log03/11,17h45 — ligação API/checkpoint/recuperação interna consolidada, incluindo teste de
falha semPDF/identidade divergente: sem entrega/novoPOST; envelope602 no download do dono,
não404 (404 é isolamento de outra conta). Prova real no ledger; custosOCR continuam desconhecidos.

## Contrato e autoridade

Origem institucional: Secretaria de Estado de Fazenda de MS, sistema **PNDFIS**
(`servicos.efazenda.ms.gov.br/pndfis`). A chave comercial continua **`cnd_estadual`** — o caminho
próprio troca o executor, nunca o produto, o preço ou a cota.

Provider no registry: `sefaz_ms_pndfis` (sem repasse ao cliente; `billable: false`, `price` = o que
o OCR custou). Fonte: `CndEstadualDiretaMsFonte`, **fora do `FonteRegistry`** — quem a devolve é o
`CaminhoDiretoResolver::efetiva()` para alvo `uf=MS`, quando o gate está aberto.

🔴 **Gate `cnd_estadual_direta_ms` nasce FECHADO** (linha comentada em `config/advocacia.php`), e a
virada é conjunta com as demais CND estaduais (decisão de 30/10/2026).

⚠️ **É a primeira UF própria que CUSTA**: o captcha de imagem é resolvido por OCR comprado
(~R$ 0,01–0,02 por tentativa) — ainda ~16× mais barato que os ~R$ 0,24 da revenda.

## Próximos passos e manutenção

- [x] Contrato dos 4 passos, campos e dedup da origem mapeados por GET + leitura do JS (30/10/2026).
- [x] Fonte, provider, ramo no resolver, gate fechado e 16 testes offline (30/10/2026).
- [x] ✅ **Primeiro ato em 30/10**, disparado pelo Felipe: negativa 210059/2026, 8,83 s, R$ 0,0150 de OCR ([ledger](smokes.md)).
- [x] Expressões de leitura conferidas contra o documento real — e **as três estavam erradas**, corrigidas no mesmo dia.
- [x] Tempo parametrizado em `consultas.tempos_fontes.cnd_estadual.sefaz_ms_pndfis` (8,8 s · 1 amostra).
- [ ] Medir a taxa de acerto do OCR; as amostras históricas e API, de capturas diferentes, não estabelecem taxa confiável.
- [ ] Exercitar a emissão NOVA (`chave`): o ato de 30/10 foi **reemissão** da vigente.
- [ ] Medir os desfechos **Positiva** e **restritivo**.

## Log

- 2026-10-30 — Diretório aberto com o contrato medido por GET público (R$ 0, sem emissão) e o código
  do caminho próprio escrito com o gate fechado. Nenhuma certidão emitida, nenhum preço, cota ou
  disponibilidade alterados.
- 2026-10-30 — **Ato real** autorizado e disparado pelo Felipe: negativa 210059/2026 em 8,83 s, R$ 0 de
  certidão e R$ 0,0150 de OCR. O ato reescreveu a leitura do PDF (número no título sob `NÚM:`,
  emissão por hora e data, prazo **por extenso**) e mostrou que `chavep` devolve a certidão vigente
  com a data original. Gate segue FECHADO; preço, cota e disponibilidade intactos.

## API estadual própria — homologação02/11,22h

MS passou no fluxoAPI local com texto de original,mas a rodada real terminou semPDF.
Primeira preparação manual expirou sem resposta; segunda intenção,após autorização explícita
doCapSolver, reconheceu OCR mas provider retornouretry/code0. Não repetir. Causa específica
da etapa não foi preservada no piloto,não atribuir aocaptcha ou à origem sem nova evidência.

Contrato anterior permanece créditos tributários/não tributários, dívida ativa e obrigações acessórias/cadastrais. Nova provaAPI não entregou documento e não amplia esse contrato.

- [x] API/fila/arquivo/download/isolamento/replay/falha cobertos localmente,sem rede externa.
- [ ] Prova funcional realAPI nesta rodada; banco/contas/fila privados,não abertura pública.
- [ ] Demais alvos,CPF/IE/positiva/restrição próprios,volume e disponibilidade sustentados.

CanalAPI agora exige assinaturaPDF,órgão eCNPJ/CPF associados no original,controle/emissão/
validade/situação legíveis antes doveredito; divergência estorna sem repetir. MT não reenvia
POST interceptado pelo gate naAPI;MS/MA limitam uma leitura de captcha por intenção. Política
web anterior preservada. Nenhum gate/preço/plano/cota alterado;abertura continua conjunta.

Equivalência: [slug atual](https://infosimples.com/consultas/sefaz-ms-certidao-debitos/)
aponta a mesma família/portal. PDFs históricos locais foram encontrados por eventos do
slug mesmo com`uf=null` no bloco; órgão conferido no conteúdo,sem inferir ausência por esse
campo. Comparação do contrato negativo registrada noledger; outros desfechos não se
homologam por essa correspondência.

Log02/11,22h — API e conferência do original reforçadas;154testesPHP/1329asserções e
72 testes Node locais aprovados. Provas/gastos em`assets-privados/sefaz-estaduais-cinco-api-20261102/`.


O piloto desta rodada usou o cliente CapSolver existente por adaptador de arquivo, com
uma tarefa autorizada nesta UF. A seleção permanente do solver no provider não foi alterada;
integração desse motor no fluxo definitivo e seu gasto individual continuam pendentes.
Isso não autoriza novas tarefas pagas ou submissões além do limite desta rodada.


## Continuidade03/11 — OCR nativo e falha localizada

- [x] API aceita seleção explícita `consultas.providers.sefaz_ms.ocr_api`: `2captcha`
  (padrão preservado) ou `capsolver`, sem cascata; opção inválida/sem chave fecha antes da rede.
- [x] Trilha `cnd_estadual_etapa` registra UUID por operação, etapa, resultado, HTTP e tempo;
  sem alvo, URL, cookie, chave ou corpo. Não iniciar OCR quando o formulário falha HTTP.
- [x] Novo ato expressamente autorizado às00:31: uma tarefa CapSolver reconhecida, uma
  validação HTTP200/JSON, **captcha recusado**, zero POSTs de emissão e nenhum PDF. Protocolo
  privado9500000000001 estornado integralmente, tokens revogados e fila vazia; sem repetição.
- [ ] Causa da recusa: leitura OCR versus vínculo de sessão/desafio ainda não distinguida.
  GET público posterior confirmou campos e rotas, sem nova submissão ou tarefa paga.
- [ ] Prova funcional real da API MS, outros alvos/desfechos e capacidade continuam pendentes.

Cliente nativo testado localmente; seleção CapSolver não persistida em produção e gate fechado.
Não atribuir o custo histórico fixo do TwoCaptcha ao CapSolver: uma tarefa ocorreu, mas custo
individual não foi informado. Sentinela0 no banco privado do piloto não é gasto real zero.
Log03/11 — diagnóstico agora mediu recusa de captcha antes da emissão; limites e provas no
[ledger](smokes.md). A amostra não prova inviabilidade ou taxa de acerto.


## Diagnóstico03/11,03h — evidências por rodada e captura corrigida

Imagem/OCR preservados pertencem ao ato02/11,22:37, sem validação íntegra correspondente;
ato03/11,00:31 preservou recusa/tempos, mas não imagem/textoOCR. Não é possível provar a
causa misturando essas amostras.621ms tornam espera longa não observada no ato recente;
TTL do servidor e vínculo da sessão antiga seguem sem prova.

Uma sonda nova sóGET, semOCR/validação/emissão, conservou2cookies entre formulário e
imagem, sem alteração dojar,354ms. Confirma esse trecho do cliente atual, não a sessão antiga.
- [x] Observador privado opcional captura imagem/textoOCR/texto submetido, tempos e resultado
  fechado de validação, por operação; compara CookieJar em memória e exporta só booleanos.
- [ ] Nenhuma correção de letras/caso/solver ou nova tentativa foi inferida sem evidência.
  Captura pronta para um futuro teste limitado e auditável, não repetição cega.
Log03/11 — lacuna de evidência corrigida/testada; causa da recusa e prova API MS pendentes.


## Continuidade03/11,03:47

- [x] Captura pareada real confirmou OCR aceito e sessão preservada, uma tarefa/validação.
- [x] Falha posterior isolada: Emissaook→Imprimir302, semPDF; estorno privado, sem retentar.
- [x] Captura DOWNLOAD sanitizada e teste local preparados, preservando transporte padrão.
- [ ] Destino/causa do302 continuam indeterminados. Auditoria posterior confirmou ausência
  de checkpoint da mesma tentativa; recuperação não é mais possível sem criar outra intenção.
  API real ainda sem documento. Não diagnosticar a recusa anterior usando esta tentativa aceita.

Log03/11 — prova/limites e condição de retomada registrados no [ledger](smokes.md); nenhum
novo teste automático ou mudança de gate. Banco privado preservado, limpeza não bloqueia.

## Auditoria da recuperação — 03/11, 15h21

O processo PHP do protocolo privado9800000000001 encerrou. Artefatos e campos do resultado
foram conferidos sem rede: não guardam `Location`, CookieJar, `chave`/`chavep` nem
`solicitacao`. A comparação HMAC anterior só comprovava continuidade em memória; não é
checkpoint recuperável. O observador DOWNLOAD foi acrescentado depois daquele ato.

Resultado: **indeterminado por perda do contexto necessário à recuperação**, sem prova de
que o destino fosse PDF existente, autenticação ou erro. Não é evidência de expiração na
origem. Zero reenvio de emissão, zero tarefa OCR ou GET de sessão substituta nesta auditoria.
O custo real individual da tarefa MS anterior permanece **desconhecido** até conciliação.
Log03/11 — causa da impossibilidade e limites registrados no [ledger](smokes.md); gate fechado.

Log03/11,22h40 — revisão de30107402: recuperação real na origem eAPI da nova intenção concluídas
no escopo comprovado; nenhum novoOCR/Emissao/GET repetido. A certidão é a vigente de07/10,
não emissão nova em03/11. Só intenção antiga9800000000001 mantém download indeterminado.
