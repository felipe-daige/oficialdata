---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, contrato, sefaz-ap, atf, chromium]
---

# SEFAZ-AP — contrato parcial DIA_060

[Estado](README.md) · [Ledger](smokes.md)

## Navegação medida em31/10/2026

Google Chrome153, headful no Xvfb do nó `oficialdata-rpa-cjf-1`, com infraestrutura
`navegador-honesto.js` existente, sem proxy pago, troca de identidade ou desativação de TLS.

1. GET `https://www.sefaz.ap.gov.br/sate/seg/SEGf_AcessarFuncao.jsp?cdFuncao=DIA_060` →200.
2. Frames `cabecalho`→`/sate/cabecalho.htm` e `contents`→
   `/sate/dia/DIAf_EmitirCertidaoDebito.do?limparSessao=true` →200.
3. O frame mostra “Emitir certidão de débito”, **Login: visitante**, função`DIA_060`.

O texto de navegador incompatível está em `<noframes>`. O shell e JavaScript antigos
(`X-UA-Compatible: IE=5,8,9`) não impedem por si o Chrome. As sondagens HTTP anteriores
foram interpretadas incorretamente. Cadeia incompleta/AP via HTTP já havia sido identificada;
o Chrome usado nesta rodada validou a navegação com TLS estrito, sem ajuste no sistema.

## Formulário e ponto de efeito

`document.forms[0]`: method`post`, action absoluta
`https://www.sefaz.ap.gov.br/sate/dia/DIAf_EmitirCertidaoDebito.do`, target**`blank`**.
O HTML tem `<form>` mal posicionado em tabela: seu `outerHTML` aparece vazio, mas os controles
originais pertencem a **`form.elements`**, confirmado em replay do HTML bruto no Chrome.
Não reconstruir formulário a partir do outerHTML serializado.

| Campo | Valor/comportamento medido |
|---|---|
| `hidAcao` | `gerar` |
| `hidHistorico` | `-1` |
| `hidLimpar` | vazio inicialmente; onclick de Submeter põe`true` |
| `rdbTpDocumento` | `1` IE (padrão), `2` CNPJ, `3` CPF |
| `edtNrDocumento` | texto, maxlength20, máscara no keypress conforme rádio |
| `btnAvancar` | submit, valor`Submeter` |

O rádio limpa o documento. O `onsubmit` chama `validaFormInicial()` e valida formato/DV por
`validaIdentificacao()`. **O POST pode criar certidão**; não o executar para descobrir campos.
O smoke usa os handlers nativos dos controles, nunca `form.submit()` para pular validação.
Selecionar tipo e preencher devem ser conferidos antes do único clique de envio.
O clique por coordenadas do Puppeteer travou no frame legado; replay offline reproduziu.
O adapter usa`radio.click()`/`botao.click()` no DOM e confere o rádio marcado. O CNPJ é
preenchido com pontuação canônica e eventos input/change, mantendo o onsubmit/DV nativos;
digitar tecla a tecla alterou o valor pela máscara legada no replay. Não se altera validação.

**CPF:** selecionar`3` adiciona visualmente `edtIdentidade` (RG), `edtExpeditor` e
`etdUnidadeFederativa`. O JS condiciona a obrigatoriedade à presença dos campos na coleção
do form; no replay, os controles dinâmicos apareceram no DOM mas não em `form.elements`.
Isso é particularidade do HTML legado, não dispensa comprovada de RG. CPF e IE não homologados;
o primeiro smoke cobre apenas CNPJ numérico. Não inventar os dados faltantes nem reutilizar RG alheio.

Nenhum captcha aparece no formulário/JavaScript de emissão medidos; não é prova de ausência
em etapas futuras. Não há solver pago nesse adapter. Tarifa/guia ou requisito inesperado interrompe
o ato; gratuidade da emissão ainda deve ser confirmada pelo documento/resposta.

## Smoke e limite de autorização

`node docker/rpa/src/sefaz-ap/smoke.mjs --cnpj=...` imprime o plano e **não abre navegador**.
No nó RPA, `--confirmo --saida=/caminho/privado` permite uma submissão e preserva resposta,
HTML/texto/captura e eventual download original. O marcador exclusivo`ato-iniciado.json`
impede repetir na mesma pasta. O interceptador CDP bloqueia POST adicional ou fora da action medida.
A captura usa`Fetch.getResponseBody` **antes do visualizador**, conforme precedente MPSP.
HTTP200 e`Content-Type:application/pdf` sozinhos não bastam: o corpo deve começar com`%PDF-`.
O primeiro ato mostrou que`response.buffer()` pode entregar apenas a casca HTML do plugin.

Provider`sefaz_ap_certidao`, fonte`CndEstadualDiretaApFonte` (somente PJ numérica), resolver por UF,
rota`POST /sefaz-ap/certidao` na fila serial existente e smoke Artisan estão escritos/testados.
**Rota implantada em02/11 no atendente estadual3018; baseURL interna configurada e gate fechado**.
Não houve rebuild/restart do container ou dos Chromes humanos. A release50ae8e6a-dd400a8b6df1
exige `pedido_id` UUID no envelope interno e conserva reserva durável contra replay.
O Laravel extrai por`TextoPdf::melhorEsforco`, confere alvo, título, controle, data/prazo e hash.
Desconhecido/positivo/restritivo ainda sem contrato retorna falha sem veredito; sem fallback pago.

Autorização atual do usuário abrange as UFs da migração e os CNPJs próprio/Brasil Salomão.
Antes do ato, registrar alvo/operação/custo/tentativas; não pedir novamente autorização já dada.
Falha depois do clique é pedido ambíguo; não repetir sozinho. O primeiro documento visível é
negativo, emitido31/10/2026,18:18:25, prazo60dias, controle`D401.7147.93D3.FE85`, CNPJ próprio.
Não há número separado do controle na amostra. Validade calculada pelo prazo declarado:30/12/2026.
O original visível contém ressalva de licitação e requerente localizado no Amapá; o normalizador
preserva aviso para ler o original. Essa descrição corresponde ao **primeiro ato**, cuja captura
original ficou incompleta. O segundo ato, autorizado separadamente, entregou PDF original:
**88DD.278F.93F5.25A6**, emissão31/10/2026,18:54:38, mesmo alvo/prazo60dias,
6.784bytes, SHA256`42059036f70f7693041831bf4fbb148b8910e6a68647e680b6ab51bb3a30683a`.
O PDF também condiciona validade à apresentação conjunta do cartão CPF/CNPJ da Receita; aviso
preservado na normalização. Original, texto extraído e teste do provider contra os bytes reais
estão disponíveis. A fixture transcrita e o PDF sintético continuam identificados como tais.
E2E medido em02/11 e dois alvos com fila1/identidade conferidos no [ledger](smokes.md);
volume sustentado, restrição ao contribuinte, processamento e positiva ainda por medir. **Não há
dedup observada:** os dois atos do mesmo alvo tiveram controle e horário novos. Não repetir sozinho.
Resposta desconhecida nunca vira negativa/positiva; a fonte implementa`FonteNaoIdempotente`.

## Validação de documento existente

O menu institucional publicado liga `cdFuncao=dia_114` à validação; Chrome abriu frame visitante
`/sate/dia/DIAf_ValidarCertidaoDebito.do?limparSessao=true`. Formulário POST no mesmo`.do`,
`hidAcao=validar`, tipos`1/2/3`, campos`edtNrDocumento`, `edtDtEmissao`, `edtHrEmissao`,
`edtCodCertidDebito`, seleção`tpCertidao` e botão`btnConsultar=Submeter`. Valores das opções
e retorno/reimpressão não medidos: tentativas de navegação seguintes expiraram **antes de POST**.
Não é prova de inviabilidade; também não autoriza refazer emissão para obter o original.

## Evidências

Capturas sanitizadas e manifesto em`assets-privados/cnd-estadual-descoberta-20261031/`.
HTML bruto e HTML serializado são distintos; somente o bruto conserva a associação original
dos controles ao ser reparseado. Cookies, identificadores de sessão e estados efêmeros ficam fora
do Git. Replay é evidência offline de comportamento, não emissão/homologação da origem.
