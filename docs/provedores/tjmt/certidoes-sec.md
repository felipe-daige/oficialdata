---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, contrato, tjmt, certidoes, sec]
---

# TJMT — certidões pelo SEC (contrato)

[Visão geral](README.md) · [Processos](consulta-processual.md) · [Provas](smokes.md)

SEC = Sistema de Expedição de Certidão (`sec.tjmt.jus.br`), SPA React. Medido em **2026-10-15**
por leitura do bundle e por emissão real autorizada (CPF do próprio usuário). Implementado em
[`TjmtSecProvider`](../../../app/Services/Consultas/Providers/TjmtSecProvider.php) (provider `tjmt_sec`),
[`CertidaoTjmtDocumento`](../../../app/Services/Consultas/Tjmt/CertidaoTjmtDocumento.php) (leitor do PDF)
e [`TjmtCertidaoFonte`](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) (seis chaves).

## Regras da integração

- Sem CPF e data de nascimento a fonte nem é oferecida (`foraDeCobertura`, antes do débito).
- Nome vem do `consultar-documento`; sem nome, ou nascimento que não confere, não emite (`fatal`, estorna).
- O PDF é lido (`pdftotext`) e conferido — grau, tipo, CPF, nome e veredito; divergência é
  `DOCUMENTO_DIVERGENTE` (`fatal`, estorna), nunca "nada consta".
- `errorNumber: 99` (1º grau e homônimos do eleitoral) é recusa sem veredito: `fatal`, estorna.
- 2º grau com `processos: true` é veredito: `Positiva` sem documento, cobrada.
- Validade: 1º grau em dias úteis (`CalendarioForense`, ao meio-dia de SP); 2º grau em dias corridos.
- Alcance que muda a leitura vai no campo `leitura` dos chips do catálogo (`RessalvaDeLeitura`).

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

## Modalidades medidas (2026-10-15, emissão real)

| Modalidade | Chamada | Negativa (CPF do usuário) | Pessoa com processo (réu em ação penal pública) |
|---|---|---|---|
| Cível 1º grau | sec-api `emitir-certidao-negativa-com-busca` `tipoCertidao:["2"]` | PDF "NADA CONSTA … PROCESSOS CÍVEIS, EM ANDAMENTO, como RÉU" | — |
| Criminal 1º grau | idem `["1"]` | PDF idem, CRIMINAIS | **500 `errorNumber: 99`** "será necessário criar um pedido … Central de Distribuição" — recusa SEM veredito (pode ser homônimo) |
| Cível 2º grau | sec2 `emitir-certidao-negativa` `idOpcaoCertidao:1, idTipoCertidao:2, idTipoSituacaoProcesso:3` | PDF "NADA CONSTA … Cíveis … POLO ATIVO/PASSIVO, 20 anos" | — |
| Criminal 2º grau | idem `idTipoCertidao:1` | PDF idem, Criminais | **200 `{sucesso:false, processos:true}`** "não pode emitir a certidão negativa" — veredito explícito, sem documento |
| Eleitoral 1º grau (criminal) | sec-api `parte-homonima/verificar-partes-homonimas-eleitoral` → `certidao/emitir-certidao-eleitoral-com-busca` `{CPFRequerido, tipoAcao:[], tipoCertidao:["1"], NomeRequerido, DataNascimento}` → `documento/obter-documento-da-certidao-eleitoral {hash}` | PDF "CERTIDÃO CRIMINAL DE 1º GRAU PARA FINS ELEITORAIS … ANDAMENTO e ARQUIVADOS, NADA CONSTA" | **PDF POSITIVO**: "CONSTAM processos", classe, tipo de parte, variações de grafia (2 páginas) |
| Eleitoral 2º grau | sec2 `emitir-certidao-negativa` `idOpcaoCertidao:4, idTipoCertidao:3` | PDF "Para Fins Eleitorais … LC 64/1990 … NADA CONSTA … feitos Criminais" | PDF NADA CONSTA (alcance da LC 64/90 ≠ distribuição criminal) |

🔴 **O 2º grau emite sem conferir o nome:** uma emissão saiu com o nome EM BRANCO no PDF quando a
consulta da pessoa não devolveu nome. Nome é obrigatório antes de emitir, e o leitor do PDF confere
CPF **e** nome.

Validade: 1º grau 30 dias úteis; 2º grau 60 dias. Todas gratuitas (Provimento 24/2019-CGJ / Portaria
739/2022-PRES). ~6 s por emissão (consulta + emissão + PDF), 1 token reCAPTCHA v3 cada.

## Pedidos pagos (S2b) — medido, ESTACIONADO

🔴 **Decisão de 2026-10-16:** nenhuma certidão com custas sai agora. Volta quando o pagamento da
guia estiver automatizado. Medido por leitura do bundle e pelo simulador de custas, que não gera
guia. Nenhuma guia foi emitida e nada foi pago.

**Fluxo 1º grau:**

1. Guia: `POST arrecadacao-api/emissorguiadescritiva/primeira-instancia/certidao-negativa`
   `{comarca, nomeParte, cpfCnpj, quantidade, pagante, paganteCpfCnpj}`.
2. Pedido: `POST sec-api/pedido/criar-pedido-com-boleto` (formulário + `guia`). Volta o nº do pedido.
3. A Central de Distribuição da comarca faz a busca, que abrange **todo o estado**: a comarca só
   escolhe quem atende. Prazo de **5 dias úteis contados do 1º dia útil após a compensação**.
4. Entrega por e-mail do requerente e no "Acompanhar Pedido" público
   (`GET sec-api/pedido/consulta-publica?tipoConsulta=codigoPedido&busca=<nº>`, últimos 60 dias).
   Com status 3 (Expedida) aparece a 2ª via por `idCertidao`.

**Fluxo 2º grau:** o mesmo, pelo sec2gestao, com a guia em `emissorguiadescritiva/segunda-instancia/certidao-negativa`
(`comarca: 999`; payload montado por `buildGuiaSec2ApiPayload`: `cpf`, `requeridoCpfCnpj`,
`paganteCpfCnpj`, `quantidade`).

**O pedido exige:** endereço do requerido (UF, cidade, logradouro, número, CEP), e-mail e telefone do
requerente.

**Opções** (`GET sec-api/valueslists`): tipo criminal (1) / cível (2) / ambos; situação em andamento
(1) / arquivado (2) / ambos; parte autor (1) / réu (2) / ambos; anos de 1 a 99; filtro `tipoAcao`
(`2-1` falência e concordata, `2-2` RJ, `2-3` recuperação extrajudicial, `2-6` execução fiscal…).
"Certidão de falência" é a cível filtrada por esse `tipoAcao`.

**Gratuidade:** PF com CPF do requerente = CPF do requerido sai como `criar-pedido-simples`, sem
guia. É o caminho da **positiva** do 1º grau que a negativa online recusa (`errorNumber: 99`). PJ
sempre paga.

**Guia = boleto Banco do Brasil em favor do FUNAJURIS**, com linha digitável. A tela não mostra PIX;
o modelo tem um campo `dataPix`, ainda não confirmado.

**Custas medidas pelo simulador em 2026-10-16**
(`POST arrecadacao-api/simulador/{primeira|segunda}-instancia/certidao-negativa`, sem captcha):

| Grau | 1 ano | Por ano a mais | Exemplos |
|---|---|---|---|
| 1º | R$ 43,37 | R$ 5,98 | 5 anos R$ 67,29; teto R$ 100,33 a partir de 11 anos |
| 2º | R$ 21,68 | R$ 2,98 | 5 anos R$ 33,60; 20 anos R$ 78,30 |

⚠️ Este doc citava o Provimento 28/2026-CGJ (R$ 51,13 / R$ 25,57, + R$ 7,05 / R$ 3,53 por ano, teto
R$ 118,30). A origem **não cobra isso hoje**: provável tabela futura. Vale o simulador.

**Fora do S2b quando ele voltar** (escopo decidido: PJ 1º e PJ 2º grau): busca avançada PF,
antecedentes criminais, militância, objeto e pé, pedido eleitoral.

## Sessão e vigilância — 16/10/2026

As seis modalidades online usam jar e desafio por operação (`C1/T1`), sem sessão humana persistente a manter. O observador comum vê HTTP/retry/fatal no uso; a telemetria cobre scheduler/containers. Falha prolongada pode gerar lembrete na janela existente de6h; isso não é canário da forma/contrato. Nenhuma nova emissão/solver nesta revisão. Estado por modalidade e limites na [matriz de saúde](../origens.md#inclusões-revalidadas-no-registry--16102026), evidências no ledger deste órgão.
