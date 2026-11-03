---
status: em-andamento
atualizado: 2026-11-03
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

🟢 **A melhor UF com captcha, e a única que sai de graça.** O portal fica atrás de um gate que, no
navegador, roda Cloudflare Turnstile e cai para reCAPTCHA v3 — os dois pagos. O mesmo serviço aceita
**Altcha**, que é prova de trabalho: a origem manda um desafio assinado e quem resolve é a nossa CPU,
em ~100 ms. Medido e provado em 30/10/2026.

🔴 **Gate `cnd_estadual_direta_mt` segue FECHADO** (linha comentada em `config/advocacia.php`) mesmo
com a fonte homologada: a virada é **conjunta** com as demais CND estaduais (decisão de 30/10/2026).
Enquanto isso, `cnd_estadual` com `uf=MT` continua saindo pela InfoSimples, a ~R$ 0,24 por ato.

## Próximos passos e manutenção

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
