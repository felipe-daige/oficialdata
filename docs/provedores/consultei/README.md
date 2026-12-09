---
status: congelado
atualizado: 2026-12-09
owner: Felipe
tags: [provedor, consultei, contrato, veicular, credito]
---

# Consultei: contrato da API

> 🔴 **Decisão do Felipe em 2026-12-09: não usar.** Preço de varejo (R$ 1,90 a R$ 49,90; veículos por
> CPF/CNPJ R$ 24,90 a R$ 25,20 contra R$ 1,80 da Direct Data) e o que não é veicular já temos mais
> barato (Sollos, robô próprio, base própria). Nenhuma chamada paga feita. O diretório fica como
> referência caso um dia valha (ex.: CRLV-e, gravame, leilão). Credenciais seguem no `.env`, conta
> com saldo R$ 0, então não há como gastar sem recarga.
>
> Até no veicular a AppConsultaAI cobra menos pelo mesmo produto (`../appconsultaai/catalogo.md`):
> veículos por CPF/CNPJ R$ 14,80 (aqui 25,20), proprietário atual R$ 2,00 (8,00), base nacional
> R$ 1,70 (BIN 11,70), gravame R$ 5,90 (14,40), Renajud/Renainf R$ 5,30 (15,30), histórico de
> proprietários R$ 14,80 (24,90). A Sollos cobre crédito, cadastral e protesto mais barato.

> **Catálogo e preços: [`catalogo.md`](catalogo.md).** O que cada consulta devolve:
> [`respostas.md`](respostas.md). Ledger de chamadas pagas: [`smokes.md`](smokes.md).
> Levantado em 2026-12-09 da documentação logada, **sem nenhuma chamada paga** (só saldo e
> homologação, que não cobram).

Bureau revendedor de consultas veiculares, cadastrais, de crédito e jurídicas. Painel
`https://app.iconsultei.com.br`, white-label da Credintegra (ASP.NET WebForms atrás de Cloudflare,
versão 2.3.3). Em 2026-10-07 a Sollos foi escolhida no lugar dela para crédito e cadastral
(`../sollos/catalogo.md`); a Consultei voltou à mesa em 2026-12-09 pelo grupo **veicular**, em
especial a busca de veículos por CPF/CNPJ (código 1027).

## 1. Credenciais e conta

No `.env` de produção, seção "Provedores pagos e chaves de API", nunca em repo, doc ou log:

| Chave | O que é |
|---|---|
| `CONSULTEI_API_KEY` | `ChaveAcesso` de produção (64 caracteres), recebida em 2026-12-09 |
| `CONSULTEI_LOGIN` / `CONSULTEI_SENHA` | Login do painel e da documentação. A senha foi trocada em 2026-12-09 porque o painel obriga a troca no 1º acesso |

`CONSULTEI_API_KEY` e `CONSULTEI_SENHA` são neutralizadas no serviço `app-test` do
`docker-compose.yml` (`teste-sem-acesso`), como toda credencial paga.

A chave é da conta **"Aivra", CNPJ 63.112.970/0001-07** (o da casa), confirmado pelo endpoint de
saldo em 2026-12-09. Conta **pré-paga**: sem saldo a consulta não roda. Saldo em 2026-12-09:
**R$ 0,00**.

## 2. Documentação

`https://app.iconsultei.com.br/docs/` tem **login próprio**: mesmo usuário e senha do painel, mais
o campo "formato" (`DropDownListTipoDocs`: `1` XML, `2` JSON). Usar JSON. Uma página por consulta
(aba "Consulta Unitária" e aba "Consulta em Lote"), mais Financeiro, Homologação, ATPV-e e Exemplos
de código. **A documentação não traz preço**: o preço só aparece no painel (`catalogo.md`).

Pegadinha do portal: a sessão cai ao abrir URL que não existe; navegar só pelos links dele.

## 3. Chamada unitária

`POST https://api.iconsultei.com.br/json/service.aspx` · `Content-Type: application/json`.
A chave vai **no corpo**, não em header. Resposta síncrona.

```json
{
  "CodigoProduto": "1027",
  "Versao": "20180521",
  "ChaveAcesso": "<CONSULTEI_API_KEY>",
  "Info": { "Solicitante": "" },
  "Parametros": { "TipoPessoa": "F", "CPFCNPJ": "00000000191" },
  "WebHook": { "UrlCallBack": "" }
}
```

| Campo | Regra |
|---|---|
| `CodigoProduto` | Código da consulta (`catalogo.md`), **como string** (`"1027"`). É o mesmo `HfCodigoProduto` do painel |
| `Versao` | `"20180521"` nas consultas. Vazio ou inválido = erro. Versão antiga fica no ar por 15 dias após troca |
| `Info.Solicitante` | Opcional. CNPJ do cliente final, que precisa estar cadastrado lá antes |
| `Parametros` | Por consulta, grafia exata: `CPFCNPJ` (só números, 11 ou 14) + `TipoPessoa` (`F`/`J`); `Placa`; `Cep`; `UF` + `NomeCompleto`; `UF` + `DDD` + `Telefone`; CRLV-e PR aceita `UF`. Lista por consulta em `respostas.md` |
| `WebHook.UrlCallBack` | Opcional, HTTPS. Se a fonte atualizar a consulta depois, eles fazem POST com o resultado novo e o header `REQUISICAO_ID` = `HEADER.INFORMACOES_RETORNO.REQUISICAO` da original |

## 4. Resposta

Sempre `HTTP 200`; o resultado está no corpo.

- `HEADER.INFORMACOES_RETORNO.STATUS_RETORNO.CODIGO`: `"1"` sucesso, `"0"` erro (ex.: `HOUVE UM
  ERRO NA CONSULTA`). A doc não publica uma tabela de códigos além desses dois.
- `HEADER.INFORMACOES_RETORNO`: `CHAVE_CONSULTA` (id da consulta lá), `PRODUTO`, `CLIENTE`,
  `DATA_HORA_CONSULTA`, `REQUISICAO`, `TEMPO_RESPOSTA` (`INICIO`, `FINAL`, `INTERVALO` em segundos),
  **`PDF`** (link `api.iconsultei.com.br/tools/generate-pdf.aspx?file_code=...` com o relatório deles;
  a doc avisa que pode vir com marca do provedor, então para o cliente final montar layout nosso).
- `HEADER.PARAMETROS`: eco dos parâmetros (o documento volta **mascarado** em homologação).
- `HEADER.DADOS_RETORNADOS`: mapa de ~190 blocos possíveis com `"1"` para os que vieram. Serve para
  saber o que ler sem varrer o corpo.
- `HEADER.CONTROLE.OCORRENCIAS[]`: `CONTEUDO` / `FONTE` / `STATUS` por fonte interna consultada.
- Corpo: blocos por família (`CREDCADASTRAL`, `VEICULAR`, ...), cada sub-bloco com seu próprio
  `STATUS_RETORNO` e, quando é lista, `QUANTIDADE_OCORRENCIAS` + `OCORRENCIAS[]`.

Nenhum campo da resposta diz quanto foi cobrado. Para medir o custo real de uma chamada: saldo
antes e depois (§6).

## 5. Homologação (grátis)

`POST https://api.iconsultei.com.br/json/homologa.aspx`, mesmo corpo, com a chave **pública** de
homologação publicada na própria doc (página Homologação). Só responde para os documentos/placas da
lista "Degustação" daquela página (escolher a consulta no seletor mostra os parâmetros); fora da
lista volta `CODIGO 0` "RETORNO PARA HOMOLOGACAO NAO FOI ENCONTRADA". Os dados vêm mascarados
("NOME (DEMONSTRACAO)", placa `ZZZ0000`), mas a **estrutura é a real**. 56 das 65 consultas têm
degustação; não têm: CRLV-e AP, DF, MA, MS, MT, PA, Comunicado de Venda (1752), Desmonte Motor
(1018) e Recall (1016). O rótulo "NADA CONSTA" da lista não bate com a resposta (o 1027 marcado
"NADA CONSTA" devolveu 1 veículo).

## 6. Financeiro

`POST https://api.iconsultei.com.br/json/financeiro/service.aspx`, `Versao` `"20260215"`:

- `Operacao "1"`: consultar saldo. **Grátis.** Devolve `RETORNO.SALDO` com `SALDO_ATUAL`,
  `SALDO_ANTERIOR`, `SALDO_BLOQUEADO`, `ULTIMA_ATUALIZACAO` (texto, vírgula decimal). Validado em
  2026-12-09.
- `Operacao "2"` + `Parametros.Valor` (`"250,00"`): "adicionar saldo". Não testado: a doc não diz
  como é pago. Não chamar sem falar com a Consultei.

## 7. Lote

`POST https://api.iconsultei.com.br/json/lote/service.aspx`, `Versao` `"20260215"`, `Operacao "1"`
inclui um arquivo: `Parametros.NomeOriginalArquivo` (`.txt`/`.csv`), `ArquivoBase64` (até 1 MB por
arquivo), `HashMD5` (sobre a string base64), `LeituraArquivo` (`1` todas as linhas, `2` pula
cabeçalho), `TipoResposta` (`1` XML, `2` JSON, `3` PDF, `4`/`5` CSV com XML/JSON por linha, `6` CSV,
`7` relatório unificado de crédito). Uma linha por alvo, campos separados por `;`. Agendamento e
webhook/e-mail opcionais. Responde `RETORNO.CHAVE_ARQUIVO` e `STATUS_PROCESSAMENTO` (`PENDENTE`). As
outras abas (recuperar status, forçar conclusão, cancelar, reiniciar) estão na página de cada
consulta; o texto completo está em `assets-privados/smokes/consultei-homologacao-20261209/doc-texto/`.

## 8. ATPV-e

A doc também tem a ATPV-e (autorização de transferência de veículo) para SP, MG e PR: cadastro,
exclusão, registro, alteração e visualização. Fora do nosso escopo hoje; texto no mesmo diretório.

## 9. Busca de veículos por CPF/CNPJ (1027)

`Parametros`: `TipoPessoa` + `CPFCNPJ`. A resposta traz `VEICULAR.VEICULOS_POR_DOCUMENTO` com
`QUANTIDADE_OCORRENCIAS` e, por veículo: `PLACA`, `RENAVAM`, `CHASSI`, `MARCA_MODELO`, `COR`,
`ANO_FABRICACAO`, `ANO_MODELO`, `UF`, `MUNICIPIO`, `SITUACAO`, `DOC_PROPRIETARIO`,
`NOME_PROPRIETARIO` e dados técnicos. **Junto** vem um pacote cadastral (`CREDCADASTRAL`: dados da
Receita ou identificação PF, sócios/participações, e-mails, telefones, endereços). Na degustação,
`UF`, `MUNICIPIO`, `ANO_MODELO` e `SITUACAO` vieram vazios, e **não há campo com a data da base**:
a mesma lacuna da Direct Data. Tempo da amostra: ~16 s.

**1333 "CONSULTEI CAR CPF/CNPJ" (R$ 24,90) é a mesma lista de veículos SEM o pacote cadastral**
("CAR" = carro). Amostra de ~52 s. "Nada consta" volta `CODIGO 1` com `QUANTIDADE_OCORRENCIAS "0"`
e lista vazia, ou seja, como sucesso: presumir que cobra até o smoke provar o contrário.

Antes de vender: a pergunta que só o smoke pago responde é cobertura (acha onde a Sollos #139 não
achou?) e atualidade (dono de hoje). Plano em `smokes.md`.
