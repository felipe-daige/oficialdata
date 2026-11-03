---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, origem, sefaz-ms, cnd-estadual, caminho-proprio]
---

# SEFAZ-MS — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): a chave vendida, o provider, o estado do gate e o custo por ato.
- [CND estadual (Certidão Tributária)](certidao-debitos.md): contrato do PNDFIS público medido em 30/10/2026, base do caminho próprio no lugar da InfoSimples.
- [Smokes](smokes.md): ledger append-only de atos na origem. **Um ato: a negativa 210059/2026, em 30/10/2026.**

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
- [ ] Medir a taxa de acerto do OCR: 1 ato, 1 tentativa — amostra de um não é taxa.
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
