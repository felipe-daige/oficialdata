---
status: concluido
atualizado: 2026-12-25
owner: OficialData
tags: [provedor, incra, ccir, rural, robo-proprio]
---

# CCIR do Incra por robô próprio (`sncr_ccir_direta`)

[Visão geral](README.md) · [Smokes](smokes.md) · [Catálogo](catalogo-operacional.md)

Caminho direto da `sncr_ccir` desde 25/12/2026. O lote vende `sncr_ccir`; o `CaminhoDiretoResolver` troca
pela `sncr_ccir_direta` quando ela está em `advocacia.fontes_publicas_liberadas` e o atendente bate. A revenda
(InfoSimples) está desligada desde 19/12/2026, então sem o robô o CCIR fica indisponível, sem cobrança.

## A origem

Tela pública `https://sncr.serpro.gov.br/ccir/emissao` (JSF/PrimeFaces). Não pede gov.br.

| Campo | Seletor | Regra |
|---|---|---|
| Código do imóvel rural | `#inputCodigoImovel` | 13 dígitos, com máscara (`908.070.000.175-6`) |
| UF sede | `#selectUfSede` | valor numérico; o texto é o nome por extenso ("Mato Grosso Do Sul") |
| Município sede | `#selectMunicipioSede` | lista carregada por AJAX depois da UF, nomes em maiúsculas |
| Pessoa titular declarante | `#selectTipoPessoa:0` (PF) / `:1` (PJ) | PJ redesenha o painel (`cpfCnpjPanel`) |
| CPF / CNPJ do titular | `#inputCpf` / `#inputCnpj` | obrigatório; digitar DEPOIS do painel redesenhar e conferir o valor |
| Natureza jurídica (só PJ) | `#selectNaturezaJuridica` | 96 opções, a tabela da Receita ("Sociedade Anônima Fechada") |
| hCaptcha | caixinha, sitekey `a9ff0054-…` | liberou sem desafio nas 4 emissões medidas, Chrome honesto novo |
| Avançar | `#botaoEmitir` | leva a `/ccir/opcoesCcir` |

Desfechos medidos:

- **Sucesso**: `opcoesCcir` mostra os dados do certificado (código, denominação, sede, número do CCIR,
  datas, taxa, situação do pagamento e do CCIR) e o botão "Baixar CCIR", que baixa `CCIR<numero>.pdf`
  (2 páginas, ~700 kB, com número de autenticidade).
- **Titular que não confere**: volta ao formulário com `.ui-messages-error` "Dados informados divergentes com o
  cadastro. Procure o posto do INCRA mais próximo."
- Revenda já tinha visto (agosto): "Imóvel não está ativo" e "Dados informados divergentes".

## O caminho

- Robô: `docker/rpa/ferramentas/ccir-atendente.mjs`, fora da imagem, no `rpa-1`. Lançador idempotente
  `ccir-atendente.sh` (copia o `.mjs` e o `docker/rpa/src/hcaptcha-canvas.js` para `/estado/ccir-atendente/`,
  sobe Xvfb `:87` e o node com a chave do 2Captcha só no processo). O religador do host o religa (linha `ccir`).
- Um Chrome honesto novo por pedido (`/app/src/navegador-honesto.js`), sem perfil nem proxy, IP da VPS.
- Desafio do hCaptcha, se abrir: girado de graça até enunciado tratável e classificado no 2Captcha (grade ou
  canvas); quem clica e recebe o token é a aba.
- Fila de arquivo em `storage/app/private/rpa/ccir/` (`pedidos/`, `respostas/`, `status.json`); PDF em
  `storage/app/rpa/ccir/`, adotado pelo job como comprovante (`arquivoDoRpa`).
- Laravel: `Incra\CcirFila` (espera `rpa.ccir.espera`, 170 s) → `IncraCcirProvider` (`incra_ccir`) →
  `SncrCcirDiretaFonte` (herda entrada, mapeamento e preço da `SncrCcirFonte`). O texto do PDF
  (`pdftotext -layout`, no rpa-1) é lido por `Incra\CcirDocumento` no formato `data[0]` da revenda, com as
  matrículas já separadas em `_registros`.
- Nada cobrado fora do sucesso: recusa da origem é `fatal` com `origemRespondeu` (o recado vai ao cliente);
  atendente parado é `fatal`; silêncio é `retry`.

## Custo

Origem gratuita. Captcha R$ 0 nas medições (sem desafio). Preço do produto: o da `sncr_ccir`
(`CONSULTA_CREDITOS_SNCR_CCIR`).

## Log

- 25/12/2026: robô, fonte direta e resolver; provado com CCIR real e titular divergente (ver [smokes](smokes.md)).
- 25/12/2026: titular PF liberado (CPF de teste recusado pelo Incra com "dados divergentes", R$ 0) e documento `ccir` na API de documentos da Ficha ([relatorios](../../plataforma/api/relatorios.md)).
