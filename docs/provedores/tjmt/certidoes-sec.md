---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedor, contrato, tjmt, certidoes, sec]
---

# TJMT — certidões pelo SEC (contrato)

[Visão geral](README.md) · [Processos](consulta-processual.md) · [Provas](smokes.md)

SEC = Sistema de Expedição de Certidão (`sec.tjmt.jus.br`), SPA React. Medido em **2026-10-15**
por leitura do bundle e por emissão real autorizada (CPF do próprio usuário). Ainda **sem classe
`Fonte`**: os cards `certidao_tjmt_civel`/`certidao_tjmt_criminal` seguem em manutenção.

## Transporte

- 🔴 **Todo `*.tjmt.jus.br` reseta ClientHello com ML-KEM** (`X25519MLKEM768`): Chrome 153 não abre
  o SEC (`ERR_CONNECTION_RESET`). curl/PHP passam (curvas clássicas). Caminho: HTTP direto no PHP.
- Backends: `https://sec-api.tjmt.jus.br` (padrão) e `https://hellsgate.tjmt.jus.br/sec2gestao` (novo).
  Recurso no caminho: `/{nome}/{ação}` (ex.: `/certidao/emitir-certidao-negativa-com-busca`). JSON.
- reCAPTCHA **v3**, chave `6LcMi8woAAAAAAugqjQJZj_kvD50tTkHK2YNH3-U`, ação `submit`, token no
  CABEÇALHO `gToken`. `CapSolver::resolverRecaptchaV3` (proxyless) foi aceito.
- Captcha de imagem: `GET sec-api/captcha` → JPEG 250×100 + cookie `captcha-key`; resposta nos
  cabeçalhos `captcha-key`/`captcha-answer`. Medido: com resposta VAZIA do solver o
  `consultar-documento` passou — o v3 é o que valida.

## Negativa PF online — 1º grau (sec-api)

1. `GET /pessoa/consultar-documento?documento&requerente&forcarAtualizacao=false&consultaLocal=false&dataNascimento=dd/mm/aaaa`
   com `gToken` → `result.nome`, `nomeMae`, `comparacaoDataNascimento`. **Exige data de nascimento.**
2. `POST /certidao/emitir-certidao-negativa-com-busca` `{documento, nomeParte, tipoAcao: [], tipoCertidao: ["1","2"]}`
   (1 criminal, 2 cível, 4 falência), cabeçalho `certivaoNegativa: true` → `result.hash`.
   (`/certidao/emitir-negativa` com o mesmo corpo → 500.)
3. `POST /documento/obter-documento` `{hash}` → PDF.

PDF: "Certidão de Distribuição de Processos de 1º Grau", nº, NADA CONSTA de processos criminais ou
cíveis **em andamento, como réu**, nome, CPF, nascimento e filiação; gratuita (Provimento 24/2019-CGJ);
validade 30 dias úteis; Justiça Militar incluída na criminal; autenticidade por nº + CPF por 3 meses.

## Negativa PF online — 2º grau (sec2gestao)

`POST /certidao/emitir-certidao-negativa` `{requerente, requerenteCpfCnpj, requerido, requeridoCpfCnpj,
idOpcaoCertidao: 1, idTipoCertidao: 1|2|3, idTipoSituacaoProcesso: 1|2|3}` (3 = ambos; a tela usa
requerente = requerido) → `{sucesso, certidao: <guid>, processos: bool, mensagem}`.
PDF: `GET /certidao/obter-certidao-pdf?idCertidao=<guid>`.

PDF: "Certidão de Distribuição — Segundo Grau, feitos de competência originária e recursos", NADA
CONSTA cível e criminal, polo ativo/passivo, 20 anos, Proteus + PJe; gratuita; validade 60 dias.

## Ainda não medido

- Resultado **positivo** (o online só emite negativa; positiva vira pedido pago — "busca avançada").
- Eleitoral 1º grau (`/certidao/emitir-certidao-eleitoral-com-busca`) e 2º grau.
- PJ (só por pedido com guia), falência, antecedentes, militância, objeto e pé — custas pelo
  Provimento 28/2026-CGJ: 1º grau R$ 51,13 / 2º grau R$ 25,57 até 1 ano de busca, + R$ 7,05 / R$ 3,53
  por ano até R$ 118,30.
