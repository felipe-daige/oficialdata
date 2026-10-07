---
status: em-andamento
atualizado: 2026-09-21
owner: OficialData
tags: [advocacia, certidoes, tjrs, rs, distribuicao, sul, pf]
---

> **Organização judicial (07/10/2026):** retomar pela [memória por tribunal](../../provedores/tribunais/tjrs.md). Este documento mantém o contexto do produto; disponibilidade e entrega exigem código/config e ledger atuais.

# Certidões do TJRS — 11 das 12 vendendo

> 📋 **Ficha do tribunal + registro do que foi construído.** O TJRS publica **12 documentos** num
> formulário só, gratuito e sem captcha. **Onze estão à venda**: 7 para CNPJ e CPF, 4 só para CPF.
> O 12º não é certidão de parte.
>
> Contexto e ordem das 27 UFs:
> [`certidoes-distribuicao-nacional.md`](certidoes-distribuicao-nacional.md) ·
> Contrato de fonte vendável:
> [`../../plataforma/rpa/contrato-fonte-comercial.md`](../../plataforma/rpa/contrato-fonte-comercial.md)

## 1. A origem

`www.tjrs.jus.br/proc/alvara/` — **três requisições HTTP gratuitas**, sem captcha, sem login e sem
certificado: abrir o formulário (cookie de sessão), `gera_alvara.php` (POST) e
`alvara.php?identificador=…&t=…` (GET), que devolve o PDF. Custo de ciclo **R$ 0,00**; preço
**R$ 1,00** cada, como toda certidão de tribunal do catálogo.

Escopo **ESTADUAL** no 1º grau: sem campo de comarca, e o documento declara abranger "todas as
Comarcas do Poder Judiciário Estadual". Validade de **90 dias** impressa, com código de controle de
32 hex conferível no site do tribunal.

## 2. Os 12 documentos

Medidos um a um em 2026-09-21 pelo `tjrs:smoke`, com emissão real nos dois ramos.

| # | Documento | Chave | Pessoa |
|---|---|---|---|
| 3 | Cível Negativa de 1º Grau | `certidao_tjrs_civel` | PF · PJ |
| 4 | 1º Grau — Família e Sucessões | `certidao_tjrs_familia` | PF · PJ |
| 5 | 1º Grau — Orfanológica | `certidao_tjrs_orfanologica` | PF · PJ |
| 6 | 1º Grau — Insolvência civil | `certidao_tjrs_insolvencia` | PF · PJ |
| 7 | 1º Grau — Falência | `certidao_tjrs_falencia` | PF · PJ |
| 8 | 1º Grau — Execuções Patrimoniais | `certidao_tjrs_execucao_patrimonial` | PF · PJ |
| 9 | 1º Grau — Execuções Fiscais | `certidao_tjrs_execucao_fiscal` | PF · PJ |
| 0 | Alvará de Folha Corrida | `certidao_tjrs_folha_corrida` | **só PF** |
| 2 | Criminal Negativa (1º grau) | `certidao_tjrs_criminal` | **só PF** |
| 1 | Criminal 2º Grau · LC 135/2010 | `certidao_tjrs_inelegibilidade_criminal` | **só PF** |
| 10 | Cível 2º Grau · LC 135/2010 | `certidao_tjrs_inelegibilidade_civel` | **só PF** |
| 11 | Quantitativo de Serventias | — | **não é certidão de parte**: escolhe município e redireciona para `dados_municipio_serventias.php` |

### 2.1 Três famílias, três contratos diferentes

Os documentos não são variações de um tema — cada família responde a uma pergunta diferente, e o
card de cada uma diz qual:

| Família | O que certifica | Frase do corpo |
|---|---|---|
| **1º grau cível** (3,4,5,6,7,8,9) | **distribuição** de ação em tramitação | "por não constar distribuição de … em tramitação" |
| **Criminais** (0, 2) | 🔴 **condenação**, não distribuição | "por não constar condenação criminal com trânsito em julgado [ou pena ativa]" |
| **LC 135/2010** (1, 10) | 🔴 **inelegibilidade**, não acervo de 2º grau | "certifico que não foram localizados feitos criminais/cíveis" |

🔴 **O TJRS não emite cível de 2º grau genérica pela internet.** Os dois documentos de 2º grau são
da Lei da Ficha Limpa, e o PDF declara que *"não atesta, necessariamente, a existência de
condenações"*, que lista só os processos que **em tese** gerariam inelegibilidade por condenação de
órgão colegiado, e que *"o enquadramento … ficará sob a análise da Justiça Eleitoral"*. O cível
ainda exclui as classes incidentais e as das Vice-Presidências. Vender isso como "certidão cível de
2º grau" entregaria um "nada consta" que o documento não dá — é o falso negativo do `certidao_tcu`.

⚠️ **O título impresso nas nove de 1º grau é o MESMO** ("CERTIDÃO JUDICIAL CÍVEL NEGATIVA"). Quem
separa é a frase do corpo, e é por isso que cada fonte tem `natureza()`. A conferência é cruzada em
teste: cada uma aceita a sua e recusa as dez outras. E a natureza do **alvará** CONTÉM a da
**criminal** ("…com trânsito em julgado" + "ou pena ativa"), então a da criminal é ancorada nas duas
pontas — sem isso, um documento aceitaria o outro.

### 2.2 A recusa tem DUAS causas independentes

Medido em 2026-09-21, no mesmo dia e com a mesma sessão:

| Alvo | Resultado nos 12 |
|---|---|
| `51093616000195` DOM PUB PRODUCOES (CNPJ) | **7 emitem**, 5 recusam |
| `63112970000107` F. D. D. SERVICOS (CNPJ) | **os 12 recusam** |
| CPF completo (RG + órgão + mãe + nascimento) | **11 emitem** |

1. **O documento.** Com nome, endereço e sessão idênticos, 7 emitiram e 5 recusaram — controle
   interno perfeito. A recusa dos tipos 0, 1, 2 e 10 para CNPJ é do DOCUMENTO: eles são de PF.
2. **O nome.** O `F. D. D. SERVICOS LTDA` — o CNPJ da medição de 14/09, que vive nas fixtures — é
   recusado em TODOS, inclusive nos sete que a outra empresa emite. **Há nomes que o tribunal recusa
   em bloco**, o que CONFIRMA o §5 do levantamento nacional. A origem não mudou entre 14/09 e 21/09;
   mudou a empresa consultada.

⚠️ **Consequência para quem medir de novo:** um alvo só não distingue as duas causas. Rodar sempre o
tipo 3 (que se sabe emitir) junto do tipo em teste — se o 3 também recusar, o problema é o NOME e o
teste daquele tipo não vale.

## 3. O que a origem exige

| Ramo | Campos |
|---|---|
| **PJ** | `nome`, `cnpj`, `endereco` |
| **PF** (qualquer documento) | `nome` + os 5 obrigatórios — **sem endereço** |

🔴 **Endereço NÃO é cobrado de pessoa física.** Medido no segundo alvo PF: os sete de 1º grau
emitiram para um CPF sem endereço nenhum, e o documento sai com a lacuna (`"Endereço - ."`). Exigi-lo
de PF esconderia a fonte de quase todo CPF, porque endereço de pessoa física raramente está no
cadastro. De PJ segue exigido: ali ele vem sempre da Receita.

🔴 **Os CINCO que destravam PF: `rg`, `orgao_expedidor`, `uf_rg`, `nome_mae`, `birthdate`.**
Declarados em `advocacia.requisitos_pf`, que é o que faz a tela pedir antes de cobrar.

⚠️ **`uf_rg` está na lista por MEDIÇÃO, não pelo formulário — e essa é a armadilha da fonte.** A
tela do TJRS não marca a UF do RG como obrigatória (ela não tem a classe `campo`), mas o servidor
recusa sem ela: medido em 2026-09-21 no mesmo alvo, no mesmo minuto — sem `ufRg` recusa, com `ufRg`
emite. 🔴 **E recusa com a página GENÉRICA**, a mesma da homonímia. Ou seja: uma falha nossa saía
vestida de "o tribunal não distingue processo de homônimo", o cliente lia "indisponível, nada
cobrado" e ninguém descobria que o pedido ia incompleto. Foi o que fez o primeiro lote real (705)
voltar com 9 INDISPONÍVEL.

⚠️ **`nacionalidade` e `estado_civil` ficam FORA dos requisitos de propósito.** A origem emite sem
eles (medido) e o documento sai com a lacuna em branco — `"PARTE, , , RG 1234567"`. Preencher por
default escreveria "Brasileiro, Solteiro" sobre alguém: afirmação falsa em documento oficial. Eles
viajam quando o cadastro os tem, convertidos em código por `EstadoCivilTjrs` e `NacionalidadeTjrs`.

Armadilhas do HTML do tribunal, medidas: o `<select name="sexo">` carrega `id="nacionalidade"` (erro
deles — no POST vale o `name`); `orgaoExpedidor` tem `maxlength=3` ("SSP", não "SSP/RS");
`nacionalidade` e `estadoCivil` são **códigos**; `dataNascimento` é `dd/mm/aaaa`.

## 4. 🔴 O 2º grau identifica pelo RG, não pelo nome

Medido duas vezes na cível de 2º grau: enviado `FELIPE DEVECCHI DAIGE` / mãe `SAMIRA DEVECCHI
DAIGE`, o PDF voltou com **`FELIPE DEVECCHI MOSER`, filho de `SAMIRA DEVECCHI`**. A criminal de 2º
grau ecoou o que foi enviado.

**Ou seja: naquele documento o tribunal resolve a PESSOA no cadastro dele, pelo RG, e imprime o nome
como ele está lá** — o oposto do 1º grau, que pesquisa pelo nome que mandamos. Tecnicamente é
identidade melhor (o §5 nacional, "a busca é por NOME", não vale para ele). Em produto, obriga duas
coisas:

- o card avisa que o nome impresso pode divergir do cadastro do cliente (peso 4);
- 🔴 **a conferência de identidade passa a ser pelo RG.** Os dois de 2º grau **não imprimem CPF**,
  então a trava que protege as outras nove (`documento_certidao` × `documento_consultado`) não tem o
  que comparar. `CertidaoTjrsDocumento::rg()` existe para isso — inclusive descolando a data, que o
  gerador cola no número (`"RG 241026721 de setembro"` = RG 2410267 + dia 21).

E **sem RG a origem recusa** os dois. É a armadilha da TJSC: RG não se deriva do documento e quase
nunca está no cadastro, então a fonte some para quem não o preencher. O `requisitos_pf` pede antes
de cobrar, que é o melhor que dá para fazer.

## 5. Código e smoke

`TjrsCertidoesProvider` + `TjrsDistribuicaoFonteBase` (7) + `TjrsInelegibilidadeFonteBase` (2) + 11
subclasses + `CertidaoTjrsDocumento` + `EstadoCivilTjrs` + `NacionalidadeTjrs` +
`TjrsCertidoesSmokeCommand`. Testes: `tests/Unit/Advocacia/TjrsDistribuicaoFonteTest.php` (conferência
cruzada das 11 naturezas, requisitos PF, âncora por RG) e `TjrsCertidoesProviderTest.php`.

⚠️ **Os PDFs de PF não entram como fixture.** Eles trazem RG, CPF, filiação e nascimento de uma
pessoa; o que o teste precisa proteger é a LEITURA, e ela mora no texto — as fórmulas são testadas
com texto sintético. As fixtures em `tests/Fixtures/Tjrs/` são só documentos de PJ.

**Smoke, sem cobrar e sem persistir (emite certidão real, R$ 0):**

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tjrs:smoke todos \
  51093616000195 'DOM PUB PRODUCOES E ESTRUTURAS LTDA' --endereco='RUA CINCO 630'
# um documento só: troque "todos" por 0..11
# PF: CPF no lugar do CNPJ + --mae= --nascimento=dd/mm/aaaa --rg= --orgao= --sexo= --uf-rg=
```

🔴 **Fonte nova exige `config:cache` nos 5 contêineres (app, 3 workers, scheduler) + `queue:restart`.**
Sem o restart o `FonteRegistry` do worker é o de antes, `fontesDe()` devolve vazio, o batch fecha em
0 s e o lote **cobra sem entregar** (foi o lote #423).

## 5.1 Segundo alvo PF — 2026-09-21

Rodado num CPF diferente, com RG, órgão e nome da mãe informados e **sem endereço**: **10 dos 12
emitiram**. O que ele provou, e que um alvo só não provava:

| Achado | Consequência |
|---|---|
| Os 7 de 1º grau emitiram **sem endereço** | `endereco` saiu dos requisitos de PF (§3) — a fonte passa a servir qualquer CPF com os 4 campos |
| **O tipo 1 recusou** neste alvo e emitiu no primeiro | A recusa por pessoa existe em PF também, como já se sabia em PJ (§2.2). Desfecho seguro: INDISPONÍVEL, sem cobrar |
| O tipo 10 imprimiu o nome **que enviamos** | Refina o §4: o tribunal imprime o nome DO CADASTRO DELE quando tem registro da pessoa; sem registro, ecoa o que foi enviado |

🔴 **E revelou um defeito nosso:** o `tjrs:smoke` tinha `--nacionalidade=1` e `--estado-civil=1` como
DEFAULT, então o documento saiu afirmando "Brasileiro, Solteiro" sobre alguém que não informou nem
uma coisa nem outra. Corrigido nos dois lugares (opção do comando e default do provider): vazio
agora é vazio, e a lacuna do documento é a resposta honesta. A `Fonte` nunca teve o defeito — ela já
omitia campo vazio.

## 5.2 O primeiro lote REAL — e os três elos que faltavam (2026-09-21)

Até aqui tudo tinha sido provado até `normalizar()`. O primeiro lote de verdade (user 1, 11 fontes,
um alvo PF) mostrou que o caminho **tela → controller → alvo → job** estava quebrado em três pontos
que nenhum teste da fonte podia ver:

| Elo | O que faltava | Quem sofria |
|---|---|---|
| `orgao_expedidor` | não existia: nem input, nem validação, nem montagem do alvo | **11 do TJRS + 9 do TJBA** |
| `nacionalidade`, `estado_civil` | validados, mas nunca entregues ao alvo | **9 do TJBA**, exigidas desde 2026-09-17 |
| `uf_rg` | idem, e a origem exige (§3) | **11 do TJRS** |

🔴 **Os três produziam o MESMO sintoma**: INDISPONÍVEL com a recusa genérica do tribunal. Como essa
recusa é legítima em muitos casos, o defeito não tinha como chamar atenção sozinho — a fonte
parecia estar funcionando e "só" não achando ninguém.

Lote de referência: **707**, 10 das 11 Negativa com código de controle e PDF arquivado.

E o `RotulosCamposCompletosTest`, que o `config/advocacia.php` cita desde sempre, **não existia**.
Escrito agora, achou de imediato que `orgao_expedidor`, `nacionalidade` e `estado_civil` não tinham
rótulo — a mensagem de indisponibilidade mostrava a chave crua.

## 5.3 A criminal de 2º grau é INTERMITENTE

`certidao_tjrs_inelegibilidade_criminal` (tipo 1) recusa em janelas, e não é o alvo nem o pedido.
Medido em 2026-09-21, tudo no mesmo minuto:

| Observação | Resultado |
|---|---|
| Tipo 1, alvo A, params idênticos aos que emitiram de manhã | recusa |
| Tipo 1, alvo B | recusa |
| **Tipo 10** (o gêmeo cível de 2º grau), alvo A, mesmo segundo | **emite** |
| Tipo 1, alvo A, às 12:53 — duas vezes | emitiu |

Se fosse cadastro, o gêmeo falharia junto (mesma chave, mesmo RG). Se fossem params, não teria
emitido antes. Se fosse recusa por pessoa, não pegaria dois alvos ao mesmo tempo. O tipo 1 ainda
aborta em ~10 s contra ~14 s do gêmeo: ele não completa a busca.

**A intermitência é de SEGUNDOS, e por isso ela se resolve sozinha.** Três tentativas seguidas no
mesmo alvo, no mesmo minuto: sucesso (29,9 s), recusa (10,1 s), sucesso (17,5 s) — **2 de 3**. O
padrão do tempo é o diagnóstico: **o sucesso é LENTO e a falha é RÁPIDA**, ou seja o tribunal desiste
da busca e devolve a página de sempre.

🟢 **Por isso a recusa dos tipos 1 e 10 é `retry`, não `fatal`** (`TjrsCertidoesProvider::ehSegundoGrau`).
A origem é gratuita, então retentar custa só latência, e o `retentarFontes` do `ProcessarConsultaJob`
faz isso sozinho — a fonte é idempotente, logo `retestavel` é `true`. 🟢 **E o teto delas é 3,
não o global de 2** (`consultas.retry.auto.por_fonte`): a 2/3 por tentativa isso leva a entrega
de ~89% para ~96%. O porquê de o teto ser por fonte, e não global, está em
[`../../plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md`](../../plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md) §"Teto por fonte". ⚠️ **No 1º grau ela continua
`fatal`, de propósito:** lá a recusa é ESTÁVEL por nome (o `F. D. D. SERVICOS LTDA` foi recusado nos
12 documentos ao longo de horas), e retentar só chegaria no mesmo lugar mais devagar.

🔴 **Não ligar breaker nesta fonte.** A recusa por base fora do ar é IDÊNTICA à recusa por pessoa,
então o breaker tiraria da venda uma fonte saudável por causa de dois alvos legítimos — foi o
incidente da CNDT em 2026-09-14. Pelo mesmo motivo o provider declara `origemRespondeu: true` em
toda resposta com página na mão, inclusive na recusa: sem isso o `billable: false` de robô próprio
seria lido como queda da origem.

## 6. O que falta

- [ ] Um **terceiro alvo PF**, se quiser medir a TAXA de recusa — os dois primeiros deram 11/12 e
      10/12. Não é pré-requisito: recusa não cobra
- [ ] Certidão **POSITIVA** nunca foi vista no TJRS, em ramo nenhum, e o §5 nacional diz que ela não
      sai pela internet
- [ ] Ampliar `NacionalidadeTjrs` além de Brasileiro, quando aparecer alvo estrangeiro (os 238
      códigos estão no HTML do formulário)

## 7. Log

- 2026-09-14 — As 2 primeiras à venda (cível e falência), com o smoke de 3 alvos do §5 nacional.
- 2026-09-21 — Os 12 documentos medidos com emissão real, nos dois ramos. **+5 fontes PJ** (família
  e sucessões, orfanológica, insolvência civil, execuções patrimoniais, execuções fiscais).
  `natureza()` ganhou o fallback da orfanológica, a única que não fala em "distribuição".
- 2026-09-21 — Reconferido que a recusa tem DUAS causas (§2.2): o `F. D. D. SERVICOS LTDA` da
  medição de 14/09 é recusado nos 12, enquanto a outra empresa emite 7. O tipo 3 vira o CONTROLE de
  toda medição futura.
- 2026-09-21 — Medido que a intermitência da criminal de 2º grau é de SEGUNDOS (2 de 3 no mesmo
  minuto, sucesso lento × falha rápida): a recusa dos dois de 2º grau virou `retry` e o auto-retry
  do job a absorve. O 1º grau segue `fatal` (§5.3).
- 2026-09-21 — **Primeiro lote REAL (707)**: 10/11 Negativa. Ele achou os três elos quebrados
  entre a tela e a fonte (§5.2) — `orgao_expedidor`, `nacionalidade`/`estado_civil` e `uf_rg` —, que
  deixavam as 11 do TJRS e as 9 do TJBA INDISPONÍVEL para todo CPF, sempre com a recusa genérica do
  tribunal no lugar do erro real. E mediu que a criminal de 2º grau é intermitente (§5.3).
- 2026-09-21 — **Segundo alvo PF**: 10/12, endereço saiu dos requisitos de PF (a origem não o
  cobra), recusa por pessoa confirmada também em PF, e corrigido o default do smoke que afirmava
  "Brasileiro, Solteiro" em documento de pessoa real. Ver §5.1.
- 2026-09-21 — **Ramo PF PROVADO e aberto**: os 4 campos que a origem cobra foram isolados em três
  rodadas, e **11 dos 12 documentos emitiram**. As 7 de 1º grau passaram a aceitar PF e nasceram
  **+4 fontes só de PF** (alvará de folha corrida, criminal de 1º grau e as duas da LC 135/2010).
  O leitor aprendeu as 3 fórmulas novas de negativa e ganhou `rg()`. Achado que mudou o desenho: o
  cível de 2º grau **identifica pelo RG e imprime o nome do cadastro do tribunal** (§4).
- 2026-09-21 — **Frase de leitura reescrita** nas 6 certidões 1º grau que a tinham (cível, falência,
  família, orfanológica, insolvência, execução patrimonial/fiscal): de "Pesquisa pelo NOME: o CNPJ
  impresso na certidão não é validado pelo tribunal." para "TJRS não confere o CNPJ — só o nome.
  Confira a razão social no PDF antes de confiar na certidão." — cliente não entendia a frase
  original no card de resultado. Reconfirmado ao vivo com controle A/B/C (tipo 3, mesmo CNPJ real
  com nome trocado → recusa; CNPJ inventado com nome certo → negativa limpa): o tribunal decide
  100% pelo nome, CNPJ é só o que sai impresso.
