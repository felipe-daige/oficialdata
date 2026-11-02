---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tjrj, dcp, contrato]
---

# TJRJ — sistema antigo (DCP) pela Consulta Processual (contrato)

[Visão geral](README.md) · [Fontes](fontes.md) · [Smokes](smokes.md)

Medido em 2026-10-23, R$ 0 (sem login e sem captcha exigido), do IP de produção, sem proxy.
Implementação: `TjrjDcpProvider`. Fonte: `tjrj_dcp_processos` (`TjrjDcpProcessosFonte`).

## Por que existe

O acervo do TJRJ anterior ao eproc tem numeração `0…` e segue no sistema antigo (o próprio TJRJ o
chama de DCP, como em `processoMigradoDcpParaEproc`). O eproc não acha esses números (responde
`retry` por número) e o monitoramento mostrava "o tribunal não respondeu" para sempre. Caso que abriu
a frente: `0041110-05.2022.8.19.0001` (mandado de segurança, 11ª Vara de Fazenda Pública) e
`0066629-11.2024.8.19.0001` (execução fiscal, 17ª Vara de Fazenda Pública), monitorados desde
20/10/2026 sem nenhum andamento lido.

A fonte paga `tjrj_processos` (InfoSimples, `tribunal/tjrj/processo`) é outra coisa: busca por parte,
exige comarca e competência e nunca devolveu `200` (sempre `600`). Segue desligada.

## Escopo

- **Só por número, só 1º grau.** Fora da vitrine (`advocacia.grupos.processual`) e da vigilância por
  documento. Liberada em `advocacia.fontes_publicas_liberadas` para o motor.
- 🔴 **Consequência de cobertura, medida em 02/11/2026:** como a descoberta por documento não passa
  por aqui, o acervo legado `0…` **não é descobrível por CPF/CNPJ** — quem nos dá um documento do Rio
  recebe só o que o eproc (`3…`) enxerga. O controle por número do DCP passou 3/3 em 18 anos de
  acervo e três competências, a R$ 0 ([ledger](smokes.md)), o que mostra que o limite é de produto,
  não de leitura. Mesmo formato do buraco do TJCE (1º grau partido entre e-SAJ e PJe, descoberta só
  no e-SAJ). Não vender cobertura do Rio como integral por documento.
- 2º grau do sistema antigo (`ejud`, `ConsultaProcesso.aspx?N=…`) não implementado: é ASPX, e o mesmo
  CNJ pode ter recurso lá (o `0041110-05.2022` teve apelação na 8ª Câmara de Direito Público).
  ⚠️ **Medido em 02/11/2026:** por baixo daquele ASPX há um web service com **WSDL público**
  (`/ejud/WS/ConsultaEjud.asmx`), que responde POST JSON **sem reCAPTCHA** em 0,1–3,2 s e expõe
  `ConsultarProcessos(cnj, nome, oab, anoInicial, anoFinal)` — descoberta por NOME e OAB, nunca por
  CPF/CNPJ. Falta o controle positivo (um CNJ de 2º grau conhecido) antes de afirmar escopo; detalhes
  e o que ainda não se pode afirmar estão no [ledger](smokes.md).

## Roteamento entre DCP e eproc

- O número decide (`FonteReconheceNumero`, sistema `dcp`): a fonte reconhece o sequencial `0…` e quem
  está marcado `dcp`; o eproc do TJRJ (`3…`) não declara o contrato e fica com o resto.
- DCP sem o número, ou o TJRJ apontando outro sistema, devolve a vez ao eproc
  (`TribunalRouter::outrosSistemas`).
- Sem número (preço e cobertura por tribunal), o destino continua sendo o eproc: o DCP é registrado
  depois dele. Preço da varredura: a mesma escada do eproc do Rio (`advocacia.precos_por_plano`).
- ⚠️ A revenda `tjrj_eproc_processos` (InfoSimples, R$ 0,24) está em manutenção. Se sair dela, a cadeia
  "DCP vazio → outros sistemas" passa a considerá-la depois do eproc: rever antes de reabrir.

## Transporte

- SPA Angular em `https://www3.tjrj.jus.br/consultaprocessual/`; API JSON em
  `https://www3.tjrj.jus.br/consultaprocessual/api` (o `apiUrl` do bundle é `/consultaprocessual/api`).
- `POST` JSON, IPv4 forçado, UA de navegador, `Origin`/`Referer` da SPA. Sem cookie.
- 🔴 **`decode_content: false`.** O `412` vem com `content-encoding: UTF-8` (inválido). Pedindo
  decodificação, o cURL aborta com o erro 61 e o Laravel lança exceção: o processo inexistente virava
  `retry`. As respostas `200` não declaram codificação.
- Tempo medido: 0,06–0,25 s por chamada; consulta completa 0,2–0,4 s.

## Captcha

O cliente da SPA lê a chave em `POST security/recuperar-site-key` e, se houver, manda reCAPTCHA v3 no
cabeçalho `recaptcha-token`. Em 2026-10-23 a chave voltou `204` (vazia) e as duas chamadas abaixo
responderam sem token. Se o captcha voltar, a recusa (412 com outra mensagem) vira `retry`.

## Chamadas

1. `processos/por-numeracao-unica` — corpo `{"tipoProcesso":"1","codigoProcesso":"0041110-05.2022.8.19.0001"}`.
   - `200` lista. Item com `tipoProcesso: 1` e **sem** `url` = DCP 1º grau; `numProcesso` é o número
     interno (`2022.001.034880-2`). Itens com `url` apontam outro sistema (eproc `tipoProcesso: 16`,
     PJe, Projudi, SEEU) ou o 2º grau no `ejud` (`tipoProcesso: 2`).
   - `412 ["O processo informado não foi encontrado."]` = não existe.
   - `412 ["Número do processo inválido.<cnj>"]` = dígito verificador errado.
2. `processos/por-numero/movimentos` — corpo `{"tipoProcesso":"1","codigoProcesso":"<interno>","indProcVolumoso":"N","ultimaOrdemExibida":null}`.
   Devolve o cabeçalho e **toda** a trilha em `movimentosProc` (64 atos em 115 KB no `0041110`).
   `por-numero/publica` devolve o mesmo cabeçalho só com o último ato (`ultMovimentoProc`).

## Resposta (movimentos)

- Cabeçalho: `codCnj`, `codProc`, `descRito` (classe), `txtAssunto`, `nome` (comarca), `descVara`,
  `dataDis`, `descSit` (situação), `personagensProcesso[]` (`nome`, `descPers` = papel, `sitPers`),
  `segundaInstProc[]`, `processoVolumoso`.
- Ato: `ordem` (sequência única; a distribuição vem sem), `dtMovimento` (a distribuição só tem `dt`),
  `descrMov`, `movimentosExibicao[]` com `tipoMovimento` e `detalhesMovimento[]` (`codigo`/`descricao`).
  Um ato pode juntar eventos ("Recebidos os autos" + "Remessa").

## Como o ato vira andamento

- Texto: os eventos do ato separados por ` | `, cada um com os detalhes `Código: valor` separados por
  `; `. Ficam de fora os detalhes de data (já estão no ato) e "Situação", que muda com o tempo e
  trocaria a identidade do ato. Ex.: `Recebidos os autos | Remessa - Destinatário: Tribunal de Justiça; Prazo: 15 dia(s)`.
- `ordem` vai como número do evento: dois atos iguais no mesmo dia continuam dois (mesma regra do
  Projudi do TJBA e do SEEU na gravação).
- Partes por papel, com o rótulo da origem (`autor`, `impetrado`, `exequente`, `executado`…), e os
  advogados por último.

## Desfechos

| Situação | Status |
|---|---|
| achado no DCP e trilha lida | `sucesso` (grau 1, `sistema_origem = DCP`) |
| inexistente, dígito errado, ou o TJRJ aponta outro sistema | `nao_encontrado` (a varredura então pergunta ao eproc) |
| 412 com outra mensagem (captcha), erro de servidor, movimentos de outro CNJ | `retry`, três tentativas |
| documento, outro tribunal, slug de outro grau, desligada | `fatal`, sem sair para a rede |

## Limites

- Processo volumoso pagina os movimentos (`indProcVolumoso`, `ultimaOrdemExibida`): contrato não
  medido. A fonte declara `janela_movimentacoes = eventos_publicos_parciais` em vez de afirmar trilha completa.
- Segredo de justiça (`indSegrJust`/`indSigilo`) não medido.
