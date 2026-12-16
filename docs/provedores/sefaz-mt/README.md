---
status: em-andamento
atualizado: 2026-12-16
owner: OficialData
tags: [provedor, origem, sefaz-mt, cnd-estadual, caminho-proprio]
---

# SEFAZ-MT — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): a chave vendida, o provider, o estado do gate e o custo por ato.
- [CND estadual](certidao-debitos.md): contrato do servlet público, homologado em 31/10/2026 — gate de captcha gratuito, emissão assíncrona e dedup da origem.
- [Smokes](smokes.md): ledger append-only de atos na origem. ✅ **Primeira certidão em 31/10/2026.**

## Contrato e autoridade

Origem institucional: Secretaria de Estado de Fazenda de Mato Grosso, servlet GeneXus
(`www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto`). A chave comercial continua
**`cnd_estadual`** — o caminho próprio troca o executor, nunca o produto, o preço ou a cota.

Provider no registry: `sefaz_mt_cnd` (gratuito; `billable: false`, `price: 0`). Fonte:
`CndEstadualDiretaMtFonte`, **fora do `FonteRegistry`** — quem a devolve é o
`CaminhoDiretoResolver::efetiva()` para alvo `uf=MT`, quando o gate está aberto.

O caminho próprio foi aberto em 10/11/2026. Em 15/12, o gate
`cnd_estadual_direta_mt` continuava configurado no Laravel e a API por UF estava registrada.
A configuração de roteamento é independente da disponibilidade da origem.

No incidente de 10/12 (lote 1535), o executor HTTP recebeu status 200 com a recusa do
Sefaz Segura antes da entrega do formulário. O acesso histórico via Altcha e as emissões de
outubro e novembro estão descritos abaixo e no [ledger](smokes.md).

## Diagnóstico do Sefaz Segura em 15/12/2026

A sonda em Chrome com perfil descartável abriu o formulário público em uma navegação.
O documento principal retornou HTTP 200. Nenhuma recusa, etapa visível de verificação ou
widget de CAPTCHA apareceu nos 7,6 s de observação. A etapa de emissão e a portabilidade
da sessão ficaram sem prova. Detalhes no [ledger](smokes.md#sonda-de-navegação-em-15122026).

A reprodução offline com a página de recusa em HTTP 200 provocou GET e tentativa de
POST. Ambos foram interceptados localmente. O provider HTTP agora exige o formulário
emissor antes de montar os campos do pedido.

## Atendente Chrome

O caminho próprio usa uma unit no nó CJF, porta 3031, e o padrão dos atendentes
estaduais. O Chrome tem perfil descartável e preserva a identificação de automação.
A presença do formulário é conferida antes de preencher e novamente antes do envio.
Após selecionar CPF ou CNPJ, o atendente espera a máscara e o limite do campo
correspondentes. Aplica a máscara ao valor inteiro, dispara os eventos do formulário
e só avança quando o valor normalizado coincide com o documento do pedido.
Uma recusa do Sefaz Segura ou desafio ativo encerra o fluxo. A guarda registra cada
POST na reserva antes de liberá-lo. O primeiro usa `origem=76`. Na tela de certidão
vigente, o atendente aciona uma vez o link “Emitir nova Certidão”, que usa `origem=62`.
A guarda confere o tipo e o documento nessa confirmação e barra qualquer terceiro POST.

A reserva vincula UUID, documento e responsável. As duas rotas internas leem o
resultado gravado em uma repetição da mesma intenção, sem reabrir o Chrome. O
resultado e o PDF ficam em diretório privado. O robô captura os bytes originais do
PDF no CDP. O Laravel confere o hash, o texto, o número e o documento antes de
entregar. O journal registra código e etapa de falha. Para divergência de
preenchimento, registra apenas as contagens de caracteres esperados e lidos.

Com `rpa.sefaz_mt.base_url` vazia, segue o executor HTTP. Com URL preenchida,
o provider `sefaz_mt_cnd` chama o atendente e encerra em caso de falha nesse
caminho. O gate comercial é o mesmo nos dois casos.

- [x] Sonda de entrada e regressão do bloqueio HTTP.
- [x] Atendente Chrome, reserva e conferência do PDF cobertos em simulação.
- [x] Primeira prova interrompida antes do envio. Falha de preenchimento reproduzida e corrigida offline.
- [x] Prova da máscara passou pelo formulário e parou na tela de certidão vigente.
- [x] Confirmação de emissão nova coberta com a fixture do portal e CDP simulado.
- [x] Release e prova direta da confirmação entregaram o PDF original com dois POSTs.
- [ ] Ativação do executor Chrome no Laravel após confirmação do deploy PHP.

## Evidência histórica e lacunas

- [x] Contrato do servlet e do gate mapeado por GET público (30/10/2026).
- [x] ✅ **O gate abre em HTTP puro**: `validate` com `provider: altcha` respondeu `{"valid":true}` e liberou o formulário real — R$ 0, sem emissão, com OK do Felipe.
- [x] Fonte, provider, ramo no resolver, gate fechado e testes offline (30/10/2026).
- [x] ✅ **Primeiro ato concluído em 31/10/2026**: CND nº 0065617687, NEGATIVA, solicitação 450212, **31,13 s**, **R$ 0**. A causa das falhas de 30/10 era o **User-Agent falso** — ver [contrato](certidao-debitos.md) e [ledger](smokes.md).
- [x] Expressões de leitura do PDF conferidas contra o documento real; o número (`CND Nº`) não casava com padrão nenhum.
- [x] Tempo parametrizado em `consultas.tempos_fontes.cnd_estadual.sefaz_mt_cnd` (31,1 s, 1 amostra).
- [ ] Medir os desfechos **Positiva** e **restritivo** — o restritivo segue **hipótese** e nunca vira débito.
- [ ] Mais amostras de tempo: 1 ato não é uma média, e a espera da origem pode variar com a fila dela.
- [ ] Se algum dia for preciso a certidão **vigente** em vez de uma nova, implementar o segundo formulário do `origem=57`.

## Log

- 2026-12-16. A prova direta confirmou a CND negativa nº 0066303297 com dois POSTs. [Prova real](smokes.md#prova-da-confirmação-de-emissão-em-16122026-9h09-brt)
- 2026-12-16. Confirmar “Emitir nova Certidão” na tela vigente passou a integrar a mesma intenção no Chrome. [Validação offline](smokes.md#validação-offline-da-confirmação-em-16122026)
- 2026-12-15. Corrigida a divergência no preenchimento da CND após reproduzir a compensação atrasada do cursor. Nova prova pendente. [Evidência offline](smokes.md#reprodução-offline-do-preenchimento-em-15122026)
- 2026-12-15. Defesa do executor HTTP e atendente Chrome com PDF original implementados e testados localmente. Prova real pendente.
- 2026-10-31 — ✅ **MT entrega.** Certidão NEGATIVA nº 0065617687 emitida no nosso CNPJ em 31,13 s,
  a R$ 0, com o gate de captcha aberto por prova de trabalho nossa. O que destravou foi parar de
  fingir ser Chrome: o F5 recusava o UA falso, e o `curl` honesto do mesmo contêiner passava. O ato
  revelou que MT é **assíncrono** (requerimento + espera de 15 s), tem **dedup** de certidão
  vigente e usa `origem` como despachante de etapa. Gate segue FECHADO: a virada é conjunta com as
  demais CND estaduais.
- 2026-10-30 — Diretório aberto com o contrato medido por GET público e **um** POST autorizado, só no
  gate de captcha (R$ 0, sem emissão e sem documento no corpo), que provou o caminho gratuito. Código
  do caminho próprio escrito com o gate FECHADO. Nenhuma certidão emitida, nenhum preço, cota ou
  disponibilidade alterados.

## API estadual própria — homologação02/11,22h

Um ato próprio63.112.970/0001-07 concluiu KernelHTTP privado → fila database/worker real →
provider/origem → PDF arquivado → download200. Controle**0065626607**,
10290bytes,SHA256`c00e2f49e5f049ba5f2c50e3b367b6820cbd4d0a975bc51ed56d91fabed43503`. Identidade/texto/visual
conferidos. Outro dono404,replay202/mesmo protocolo,conflito422,sem job extra/reemissão.

Créditos tributários/não tributáriosSEFAZ/PGE, excluindo obrigações ainda não informatizadas/integradas; identidadeCNPJ e validade explícita31/12/2026. Não tratar qualquer certidão como regularidade irrestrita.

- [x] API/fila/arquivo/download/isolamento/replay/falha cobertos localmente,sem rede externa.
- [x] Prova funcional realAPI nesta rodada; banco/contas/fila privados,não abertura pública.
- [ ] Demais alvos,CPF/IE/positiva/restrição próprios,volume e disponibilidade sustentados.

CanalAPI agora exige assinaturaPDF,órgão eCNPJ/CPF associados no original,controle/emissão/
validade/situação legíveis antes doveredito; divergência estorna sem repetir. MT não reenvia
POST interceptado pelo gate naAPI;MS/MA limitam uma leitura de captcha por intenção. Política
web anterior preservada. Nenhum gate/preço/plano/cota alterado;abertura continua conjunta.

Equivalência: [slug atual](https://infosimples.com/consultas/sefaz-mt-certidao-debitos/)
aponta a mesma família/portal. PDFs históricos locais foram encontrados por eventos do
slug mesmo com`uf=null` no bloco; órgão conferido no conteúdo,sem inferir ausência por esse
campo. Comparação do contrato negativo registrada noledger; outros desfechos não se
homologam por essa correspondência.

Log02/11,22h — API e conferência do original reforçadas;154testesPHP/1329asserções e
72 testes Node locais aprovados. Provas/gastos em`assets-privados/sefaz-estaduais-cinco-api-20261102/`.


## Revisão03/11 — API e fila

- [x] Prova privadaAPI com conta comum de02/11 reutilizada, hash do original reconferido;
  orçamento/aceite/fila/arquivo/download/isolamento/replay já completos, sem nova emissão.
- [x] Lote **local**20intenções, teto5emvoo e429sem débito extra, arquivos entregues.
- [ ] Terceiro/desfechos e recuperação/volume/disponibilidade sustentados na origem;
  abertura conjunta permanece separada. Nenhuma capacidade comercial deduzida do lote.

Log03/11 — lacuna local de fila coberta, originais preservados e gate fechado; [ledger](smokes.md).
