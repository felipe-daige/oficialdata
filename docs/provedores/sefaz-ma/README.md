---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, origem, sefaz-ma, cnd-estadual, caminho-proprio]
---

# SEFAZ-MA — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md) · [Caminho próprio por UF](../sefaz-estaduais/caminho-proprio.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): a chave vendida, o provider, o estado do gate e o custo por ato.
- [CND estadual](certidao-debitos.md): contrato do formulário JSF medido em 31/10/2026, incluindo a cadeia TLS que a origem não serve e o captcha de imagem.
- [Smokes](smokes.md): ledger append-only de atos na origem. ✅ **Primeira certidão em 31/10/2026**, mais os três atos que falharam antes.

## Contrato e autoridade

Origem institucional: Secretaria de Estado da Fazenda do Maranhão, aplicação **JSF/RichFaces**
(`sistemas1.sefaz.ma.gov.br/certidoes/jsp/emissaoCertidaoNegativa/emissaoCertidaoNegativa.jsf`).
A chave comercial continua **`cnd_estadual`** — o caminho próprio troca o executor, nunca o produto,
o preço ou a cota.

Provider no registry: `sefaz_ma_cnd`. Fonte: `CndEstadualDiretaMaFonte`, **fora do `FonteRegistry`**
— quem a devolve é o `CaminhoDiretoResolver::efetiva()` para alvo `uf=MA`, com o gate aberto.

🔴 **O MA passou meses como "não medido" por um diagnóstico errado.** A tabela de UFs dizia
"cadeia TLS incompleta; falta o intermediário no nosso bundle". A falta é na **resposta da origem**:
o servidor manda só a folha, sem o `GlobalSign GCC R3 DV TLS CA 2020`. Resolvido em 31/10/2026
buscando o elo no campo AIA do próprio certificado, com verificação **estrita**.

⚠️ **Custa, e dentro da regra.** O captcha é imagem de 4 caracteres resolvida por OCR comprado
(~R$ 0,015/tentativa) — ~16× mais barato que os ~R$ 0,24 da revenda, e por isso cabe na decisão de
31/10/2026 que autoriza pagar solucionador quando o ato sai abaixo da revenda.

🔴 **Gate `cnd_estadual_direta_ma` nasce FECHADO** (linha comentada em `config/advocacia.php`), e a
virada é conjunta com as demais CND estaduais (decisão de 30/10/2026).

## Próximos passos e manutenção

- [x] Cadeia TLS resolvida sem relaxar verificação (31/10/2026) — `Support\Egresso\CadeiaIncompleta`.
- [x] Contrato do formulário mapeado por GET público, com os campos e o captcha (31/10/2026).
- [x] Fonte, provider, ramo no resolver, gate fechado e **18 testes offline** (31/10/2026).
- [x] ✅ **Primeiro ato em 31/10/2026**: certidão NEGATIVA nº 269601/26, 9,25 s, R$ 0,0150 de OCR. Quatro tentativas — ver [ledger](smokes.md).
- [x] As duas hipóteses caíram: o fluxo tem **três passos A4J** e o campo do documento **troca de nome**; as expressões do PDF foram corrigidas contra o original (a primeira versão inventava o número).
- [x] Tempo parametrizado em `consultas.tempos_fontes.cnd_estadual.sefaz_ma_cnd` (9,3 s, 1 amostra).
- [ ] Medir a confiabilidade do OCR com volume: 1 acerto não é uma taxa.
- [ ] Medir os desfechos **Positiva** e **restritivo** (o restritivo é hipótese em config).

## Log

- 2026-10-31 — ✅ **MA entrega.** Certidão NEGATIVA nº 269601/26 em 9,25 s, R$ 0,0150. Três atos
  falharam antes com `NullPointerException` e a mesma tela byte a byte: o fluxo tem **três passos
  A4J**, o campo do documento **troca de nome** no meio, e quem diz se há documento é o
  `oncomplete` renderizado pelo servidor. Gate segue FECHADO — virada conjunta.
- 2026-10-31 — Diretório aberto. Cadeia TLS destravada (a falha era da origem, não do nosso
  bundle), formulário JSF mapeado por GET público, e o caminho próprio escrito com o gate FECHADO:
  provider, fonte, ramo do resolver e 18 testes sem rede. **Nenhuma certidão emitida**, nenhum
  preço, cota ou disponibilidade alterados.

## API estadual própria — homologação02/11,22h

Um ato próprio63.112.970/0001-07 concluiu KernelHTTP privado → fila database/worker real →
provider/origem → PDF arquivado → download200. Controle**269601/26**,
4023bytes,SHA256`98107c3903028766693cfffc11fc068aa68e366817cc168218805985a224664c`. Identidade/texto/visual
conferidos. Outro dono404,replay202/mesmo protocolo,conflito422,sem job extra/reemissão.

Somente tributos estaduais administrados pelaSEFAZ; não presumir dívida ativaPGE. SemIEICMS, CNPJ completo,90dias e validade explícita29/01/2027; origem devolveu controle/data originais31/10.

- [x] API/fila/arquivo/download/isolamento/replay/falha cobertos localmente,sem rede externa.
- [x] Prova funcional realAPI nesta rodada; banco/contas/fila privados,não abertura pública.
- [ ] Demais alvos,CPF/IE/positiva/restrição próprios,volume e disponibilidade sustentados.

CanalAPI agora exige assinaturaPDF,órgão eCNPJ/CPF associados no original,controle/emissão/
validade/situação legíveis antes doveredito; divergência estorna sem repetir. MT não reenvia
POST interceptado pelo gate naAPI;MS/MA limitam uma leitura de captcha por intenção. Política
web anterior preservada. Nenhum gate/preço/plano/cota alterado;abertura continua conjunta.

Equivalência: [slug atual](https://infosimples.com/consultas/sefaz-ma-certidao-debitos/)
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


## Continuidade03/11 — seleção nativa de OCR na API

- [x] `SEFAZ_MA_OCR_API=capsolver` suportado explicitamente pelo provider, sem adaptador
  manual e sem cascata; padrão `2captcha` e caminho web preservados, gate fechado.
- [x] Envia só imagem/case. Resultado CapSolver deve conter quatro caracteres alfanuméricos
  antes da submissão, pois o serviço não recebe min/max nessa tarefa. Sem solução/tamanho
  errado: retry, sem ato e sem segunda tarefa no canal API.
- [x] Testes locais com original arquivado, rejeição OCR/isolamento de seleção e sem chave.
- [ ] Prova real pelo cliente nativo: não executada nesta rodada, sem nova tarefa/ato MA.

Custo real anterior continua conforme ledger, individual CapSolver não informado; o valor
configurado legado não se transforma em custo medido do novo motor. Log03/11: integração
nativa pronta/testada e padrão preservado; pendências de desfechos/volume continuam.


## Cliente nativo no fluxo API real —03/11,03h

- [x] Conta comum/banco/fila privados: cliente CapSolver nativo → JSF → PDF arquivado →
  download200. Uma tarefa e uma ação emissora A4J; POST final somente de download.
- [x] Controle269601/26, emissão original31/10, validade29/01/2027, rodapé03/11 03:00:12,
  identidade/texto/visual/hash conferidos; outra conta404, replay/conflito sem novo ato.
- [ ] Cliente nativo com terceiros/desfechos adicionais, volume e disponibilidade sustentados.

OrigemR$0; uma tarefaOCR ocorreu, custo individual não informado. Nenhuma recarga/cascata.
Padrão2captcha/web e gates de produção preservados; seleção nativa só nesta prova privada.
Log03/11 — integração completa comprovada na negativa própria; escopo continua somente
tributos administrados pelaSEFAZ, sem presumir dívida ativaPGE. Provas noledger.


## Monitoramento03/11

- [x] Saúde integrada ao timer passivo existente: alcanceHTTP comTLS estrito e última
  entrega privada datada/hash. DF tem estado técnico do atendente separado; MA é providerHTTP.
- [x] Duas amostrasGET200, nenhuma emissão/OCR/login para manter sessão viva.
- [ ] Disponibilidade funcional contínua, capacidade sustentada e alarme externo de silêncio
  continuam não comprovados. Monitor não substitui validação funcional nem equivalência.

Log03/11 — monitor ativo com dimensões separadas; limites dos documentos/desfechos e
contratos anteriores permanecem no [ledger](smokes.md). Gate fechado.

- 09/12/2026 — CND estadual do MA ABERTA (Felipe, cobertura própria das UFs): smoke no CNPJ da casa voltou
  negativa (reemissão da vigente), OCR R$ 0,015; gate `cnd_estadual_direta_ma` na lista liberada. Provider
  HTTP do Laravel, sem robô nem porta. CNPJ e CPF. Ledger: [smokes](smokes.md).
