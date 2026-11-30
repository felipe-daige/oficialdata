---
status: em-andamento
atualizado: 2026-11-30
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, betha]
---

# Betha Cidadão Web: certidão negativa de imóvel (IPTU)

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md) · [Cobertura](cobertura-iptu.md)

Atende a chave `cnd_imovel_municipal` para as prefeituras clientes da Betha (`sistema`
`betha_cidadao_web` no mapa `consultas.cnd_imovel_municipal.municipios`), pelo roteador
`prefeitura_imovel`. Código: `App\Services\Consultas\Providers\BethaCidadaoWebProvider`.

## Origem

`https://e-gov.betha.com.br/cdweb`, servidor ÚNICO do fornecedor para todas as prefeituras
(JSF 1.x + RichFaces/A4J). Gratuito, sem login, sem certificado. HTTP puro, sem navegador. A
prefeitura é uma **entidade** do portal, escolhida por UF + código (Barbacena = `668`); o código
fica na linha do mapa (`entidade`). Cidade nova no Betha = uma linha.

O documento é o relatório `cnd-imovel-padrao`, em PDF: "CERTIDÃO NEGATIVA DE DÉBITOS" ou
"CERTIDÃO POSITIVA DE DÉBITOS", com número, validade (90 dias em Barbacena), data e hora,
contribuinte (CPF mascarado pela origem), inscrição, quadra, lote, matrícula, endereço e
"Código de Controle" (validação no site da prefeitura). **Sai com ou sem débito**: o veredito é o
título.

## Fluxo (medido em 30/11/2026)

Uma sessão (`JSESSIONID`), sem espera mínima. O caminho da versão (`/cdweb/03114-578/`) é lido da
página, nunca fixado.

1. GET `{base}/` → redireciona a `/cdweb/{versão}/main.faces`. Form `mainForm` com o seletor de UF.
2. POST A4J do seletor (`mainForm:estados` = valor do rótulo `"MG - Minas Gerais"`, hoje `17`; SP
   `20`, RJ `19`, ES `18`), com `AJAXREQUEST` = `containerId` e o `similarityGroupingId` como campo,
   ambos lidos do `onchange`. Volta a lista `mainForm:municipios` (códigos das entidades).
3. POST normal do form com `mainForm:municipios={entidade}` + `mainForm:selecionar-button` + o
   `ViewState` da lista → área do contribuinte (`contextPath = "/cdweb/{versão}/contribuinte"`).
4. GET `{área}/rel_cndimovel.faces`. 🔴 Confere `entidadeName="{entidade}"`: certidão de outra
   prefeitura nunca é pedida.
5. POST A4J da busca: campos do form + `mainForm:inscrImob` + `mainForm:btInscrImob` + `AJAXREQUEST`.
   Erros vêm em `sm1.add(..., message:"...")`; achado vem na tabela `mainForm:t-imoveis`
   (código interno do imóvel, inscrição, endereço, `setIRefer({código})`) e em campos novos
   (`iContribuintes`, `codigoInterno`, `comprovacao`, `finalidade`).
6. POST `{área}/report` com o `Report.getData(true)` do `bfc.js`: campos do form sem o prefixo
   `mainForm:`, sem botão, sem oculto sem `id`, sem `BETHA_SERIALIZABLE_DATA`/`ViewState`/
   `repParamsEncode`; `iReferList` = código do imóvel. Resposta `<report reportId="…"/>`.
7. O mesmo pedido + `reportId` (1ª volta), depois só `repType` + `reportId` a cada 3 s, até
   `<url object="null">/cdweb/…/reportasync.faces/anonymous_cnd-imovel-padrao_{n}.pdf</url>` ou
   `<message>` (recusa). ⚠️ O servidor fecha a conexão numa das voltas (medido nas três emissões):
   a volta fechada conta só como espera. ~3 a 6 s no total.
8. GET do PDF (`%PDF` exigido; texto lido pelo `CertidaoPdfParser`, que já lia o Jasper do
   WebCidadão). 🔴 O PDF tem de trazer a inscrição achada.

## Inscrição

A busca é por string EXATA, no formato do cadastro. A tela mostra uma máscara de exemplo
(`mensagemPadrao`, ex.: `XX.XX.XXX.XXXX.XXXX.XXX` em Barbacena), mas o cadastro de Barbacena guarda o
último grupo sem zeros (`02.02.009.0174.0006.1`): a inscrição do edital (`…0006.001`), só com
dígitos, ou sem o ponto não acha (medido). O driver tenta, de graça: como veio; na máscara da tela
(se veio só com dígitos, o último grupo leva o que sobrar, de 1 casa até o tamanho dele); e com o
último grupo sem zeros à esquerda. A linha achada tem de bater grupo a grupo com a tentativa.

Formatos medidos (30/11/2026, busca sem emitir):

| Cidade | Máscara da tela | Como o cadastro guarda | Edital → achou como |
|---|---|---|---|
| Barbacena | `XX.XX.XXX.XXXX.XXXX.XXX` | `02.02.009.0174.0006.1` | `…0006.001` → `…0006.1` |
| Varginha | `XX.XXX.XXXX.XXX` | `31.199.0370.000` | `311990370000` → na máscara (5 de 5) |
| Atibaia | `XX.XXX.XXX.XX.XXXXXXX.XXX` | `07.085.001.03.0121799.1` | 18 dígitos → último grupo de 1 casa |
| Divinópolis | `XX.XXX.XXXXX.XXXXX.XXXXX.XXX` | `01.036.00246.00136.00002.1` | o edital omite o `.1` final (4 de 4 achados com ele) |
| Ibirité | `XX.XX.XXX.XXXX.XXX.XXX.XXX` | `02.83.002.0109.001.000.1` | 1 de 5 editais achado |

Grupo inteiro faltando (Divinópolis sem o `.1`) não é completado: seria adivinhar dígito.

Há também a busca por "Código do imóvel" (código interno): o driver NÃO a usa, porque um número curto
de inscrição poderia casar com o código de outro imóvel.

## Desfechos

| Resposta | Desfecho |
|---|---|
| PDF "CERTIDÃO NEGATIVA DE DÉBITOS" | `sucesso`, `Negativa` |
| PDF "CERTIDÃO POSITIVA DE DÉBITOS" | `sucesso`, `Positiva` (emitida) |
| PDF "POSITIVA COM EFEITO(S) DE NEGATIVA" | `sucesso`, `Positiva com efeito de negativa` (frase ainda não vista no Betha) |
| "Não foi encontrado o imóvel para a inscrição imobiliária informada." (todas as tentativas) | `nao_encontrado`, frase da origem |
| Entidade fora da lista da UF | `fatal` (não está mais no portal) |
| `entidadeName` diferente | `retry` (abriu outra prefeitura) |
| Tela sem o campo de inscrição (só CPF/CNPJ) | `fatal` (a prefeitura só emite pelo documento do dono) |
| "O código de validação é inválido." | captcha novo (`?gen=true`) e nova leitura, até `tentativas_captcha` (3); depois `retry` |
| `<message>` no relatório | `fatal` com a frase da origem. Varginha: "Certidão não disponível para emissão: Para mais informações entre em contato com a Prefeitura" em 2 de 5 imóveis (provável débito: a cidade não emite a positiva pela internet) |
| Relatório sem `<url>` em `tentativas_relatorio` (10) voltas | `retry` |
| Documento sem `%PDF` ou sem a inscrição | `retry` |

Nada cobra da origem (`billable` falso); o preço é o da fonte.

## Modelos do PDF (30/11/2026)

O relatório é o mesmo (`cnd-imovel-padrao`), mas cada prefeitura edita o modelo:

- **Padrão** (Barbacena, Ibirité, Resende, Araras, Itaúna, Formiga, Batatais, Alfenas, Divinópolis):
  "Número / Validade" no topo, "Data: dd/mm/aaaa HHhMMmin" seguido do número, "Imóvel: {código} -
  Inscrição: {inscrição}", "Código de Controle". Validade de 30 a 90 dias.
- **Atibaia:** "CERTIDÃO POSITIVA DE DÉBITOS RELATIVOS AOS TRIBUTOS IMOBILIARIOS", número depois do
  nome da prefeitura, **sem validade impressa** (`data_validade` nulo), data no rodapé.
- **Varginha:** "CERTIDÃO NEGATIVA DE TRIBUTOS IMOBILIÁRIOS", "NÚMERO / VÁLIDO ATÉ", tabela
  "INSCRIÇÃO / CADASTRO / MATRÍCULA", data por extenso, "Número de controle: …", validade de 60 dias.
- **Divinópolis:** imprime a inscrição sem o último grupo (`…00002` para `…00002.1`): a guarda aceita
  quando o código interno do imóvel vem colado ("160521 - Inscrição: …").

## Captcha (3 entidades)

Ribeirão das Neves, Timóteo e Rincão pedem captcha de imagem: token cifrado em `textCaptcha`, imagem
em `{área}/bfcfaces/captcha.jpg?text={token}`, campo `mainForm:validationCaptcha` (até 6
caracteres), token novo em `bfcfaces/captcha.jpg?gen=true`. Lido pelo 2Captcha. **Sem emissão real
ainda**: acerto e custo não medidos; as três seguem fechadas.

## Cobertura (varredura de 30/11/2026, R$ 0)

110 entidades municipais do Sudeste na lista do portal (MG 61, SP 37, RJ 10, ES 2, contando
consultorias que aparecem como entidade). Para cada uma: entrada, tela da certidão e busca de um
código inexistente.

- **69 no mapa.** 🔴 Corrigido em 30/11/2026 (varredura dos campos da tela): **48 pela inscrição**
  (`inscrImob`; 3 com captcha) e **21 pelo CÓDIGO do imóvel** (`iImoveis`, sem campo de inscrição), o
  censo de 29/11 contava as 21 como inscrição. Maiores:
  Ribeirão das Neves (captcha), Divinópolis, Ibirité, Atibaia, Varginha, Conselheiro Lafaiete,
  Resende, Araras, Barbacena, Itaúna, Pará de Minas, Timóteo (captcha), Alfenas, Formiga, Mariana.
  ~3,3 mi hab.
- **17 só pelo CPF/CNPJ do dono** (sem campo de inscrição): Lagoa Santa, Andradas, Sarzedo, Boa
  Esperança, Nepomuceno, Orlândia e outras. Fora do mapa.
- **19 não abrem a área do contribuinte** pela entrada por UF (Francisco Morato, Cataguases,
  Araruama, Jacutinga e outras; provável migração para a Betha Cloud). Fora do mapa; sondar à parte.

Divinópolis também aparece com `divinopolis.mg.portal.betha.cloud` no site da prefeitura, mas a
entidade antiga responde no `cdweb`.

## Variante por código do imóvel (30/11/2026)

21 das 69 (~0,5 mi hab): Conselheiro Lafaiete, Mariana, Cachoeiras de Macacu, Jardinópolis, Serrana,
Aguaí, Itatiaia, Sacramento, Dois Córregos, Santa Gertrudes e menores. A tela não tem `inscrImob`;
tem `mainForm:iImoveis` (inteiro, até 10 dígitos) e o botão `mainForm:btIImoveis`. A busca devolve
código, inscrição e endereço do imóvel. O driver usa o código quando a tela não tem a inscrição; o
pedido tem de ser só dígitos (a inscrição com pontos, com letra ou longa demais volta `fatal` pedindo
o código do carnê, sem buscar) e a linha achada tem de ter o mesmo código. Busca grátis medida:
Jardinópolis `17389`, Serrana `1050425` e `900422`, Cachoeiras `76950` e `959079` (anúncios de
leilão). **Jardinópolis, Serrana e Cachoeiras de
Macacu abertas em 30/11/2026** (emissão pelo alvo do endpoint). As 21 têm `'identificador' => 'codigo'` no
mapa (e Itapeva e Embu-Guaçu no Conam): a lista da tela, do R2 e da API mostra "(código do imóvel)" e o
número fora do formato é recusado antes de cobrar (`InscricaoImobiliaria::codigo`).

## Ribeirão das Neves: fechada pelo PDF (30/11/2026)

A tela busca pela inscrição (com captcha) e emite, mas o modelo do PDF traz só o dono, o número, a
validade e "constam débitos"; não imprime inscrição, código nem endereço. Sem isso não dá para
conferir que o papel é do imóvel pedido, e o documento também não serve ao comprador. A trava de
inscrição segue valendo (`retry`).

## Abrir uma cidade

Emissão pelo alvo do endpoint em produção (como SP e BH), registro em [smokes](smokes.md),
`'ativo' => true` na linha e a chave em `api.cnd_imovel_cidades_provadas`. Inscrição pública de
prova: editais de leilão (Caixa) costumam publicar a inscrição municipal.

## Estado (30/11/2026)

**Abertas** (tela, R2 e API `certidao-iptu-{cidade}`), com emissão pelo alvo do endpoint:
Divinópolis, Ibirité, Atibaia, Varginha, Resende, Araras, Barbacena, Itaúna, Alfenas, Formiga,
Batatais, Lagoa da Prata, Socorro, Santa Fé do Sul, Jardinópolis, Serrana, Cachoeiras de Macacu, Cláudio, Pinheiral e Santa Rosa de Viterbo
(~1,82 mi hab). As outras 49: fechadas até a sua.

## Histórico

- 2026-11-30: 5ª prova: Cláudio (8242, positiva), Pinheiral (7627, positiva) e Santa Rosa de Viterbo (1823) abertas, 20 no total. O anúncio da Caixa tira o zero à esquerda (Cláudio `20106300190` é `02.01.063.0019.0`): a inscrição com os pontos e zeros do carnê acha; o número cru do anúncio, não.
- 2026-11-30: 4ª prova, pelo código do imóvel: Jardinópolis (44416, positiva), Serrana (5979) e Cachoeiras de Macacu (6142) abertas, 17 no total; a tela e a API avisam "código do imóvel".
- 2026-11-30: 3ª prova: Lagoa da Prata (nº 7208, positiva), Socorro (3568) e Santa Fé do Sul (4315, positiva) abertas, 14 no total; modelo de PDF de Socorro lido; variante por código do imóvel no driver; Ribeirão das Neves fechada pelo PDF.
- 2026-11-30: 2ª prova, Divinópolis e Varginha abertas (11 no total).
- 2026-11-30: prova pelo alvo do endpoint em 11 cidades; 9 abertas. Leitura dos modelos de Atibaia,
  Varginha e Divinópolis corrigida.

- 2026-11-30: driver HTTP `betha_cidadao_web`; três certidões reais em Barbacena por script (duas
  negativas, uma positiva, R$ 0); varredura das entidades do Sudeste; 69 linhas no mapa, fechadas.
