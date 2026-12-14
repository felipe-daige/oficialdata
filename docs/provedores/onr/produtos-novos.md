---
status: em-andamento
atualizado: 2026-12-08
owner: OficialData
tags: [provedor, onr, catalogo, precos]
---

# ONR: produtos do RI Digital que ainda não vendemos

> **05/12/2026, API:** as quatorze certidões por tipo abriram também na API pública (`EspecificacaoCertidaoRiTipo`,
> contrato em `docs/plataforma/api/README.md`). A de usucapião leva os documentos: cada um sobe antes em `POST /v1/anexos`
> (o mesmo guardado da tela, `AnexosOnr`) e a cotação recebe os códigos em `campos.anexos`. A pesquisa nacional abriu na API
> em 06/12 (PR #203; orçamento na hora, um lote da prévia por estado; `f4-f5-multi-uf-e-qualificada.md`). O monitor registral
> abriu na API em 06/12, o e-Protocolo em 07/12 (título em `POST /v1/anexos`, cotação no robô, pedido com a versão e um GET do
> pedido até o fim; orçamento provado ponta a ponta em 08/12) e a pesquisa qualificada em 08/12 (mesmo desenho; a resposta de
> cada cartório ainda é lida à mão e enviada pela equipe).
> Provadas em produção no mesmo dia até o preço, sem pedido: ônus em Dourados/MS (R$ 57,57 + R$ 4,90) e usucapião com
> documento de teste em Florianópolis/SC (R$ 105,59 + R$ 4,90): **R$ 0** (`smokes.md`). O orçamento da nacional foi
> provado em 06/12 (MS e SP, R$ 2,90 + R$ 16,90 + R$ 7,62), sem pedido: **R$ 0**. O do monitor também, em 06/12
> (1º RI de Florianópolis/SC, R$ 70,40 + R$ 4,90), sem pedido: **R$ 0**.
>
> **05/12/2026: dezoito dos dezenove estão À VENDA, abertos a todos** (as 14 certidões por tipo, a pesquisa qualificada,
> a pesquisa nacional, o monitor registral e o e-Protocolo), cada um pela tela própria e com a página pública
> `/solucoes/imoveis`. Só a indisponibilidade de bens (CNIB) segue "Em breve". Portões e histórico: `docs/operacao/env.md`
> (local). O primeiro pedido real de cada produto é o teste: monitor (tela depois do "Concluir") e e-Protocolo (páginas 2 a
> 4) ainda não foram vistos com pedido pago. O texto abaixo é o registro de como cada um foi construído.

Dezenove produtos entraram como **"Em breve"** em 30/11/2026 (pedido do Felipe; os oito primeiros e, no mesmo dia, as dez certidões e a indisponibilidade de bens): card na vitrine
(`?roadmap=1`) e página na documentação da API, **sem endpoint e sem robô**. Nenhum tem
classe no `FonteRegistry`. Desde 02/12/2026 (Felipe) todo card mostra **o nosso preço**
(`App\Support\Onr\PrecoPrevistoOnr`): a taxa da família (abaixo) no plano de quem vê, "+ cartório", e a linha
"valor do cartório informado após o pedido"; o tooltip traz a faixa medida na tabela pública, quando há. Em breve
leva "previsto"; a certidão por tipo aberta leva o botão "Ver preço e pedir" para a tela própria. Na API, a taxa
avulso × Integrador "a partir de", mais o emolumento; o CNIB, sem cartório, na faixa de caminho próprio. A condição de preço
é calculada uma vez por taxa a cada catálogo (`$condicoes`, 03/12/2026): por card eram 126 leituras de conta e
plano em `/app/processos`. `localizar por endereço` segue fora, por decisão do Felipe.

Classe base: `App\Services\Api\EspecificacaoOnrEmBreve` (a porta fechada é testada em
`OnrEmBreveTest` e no `CatalogoApisPropriasTest`). Abrir um produto: criar a fonte, trocar a base da
spec e tirar `solicita_orcamento` do card, tudo com o ato real provado antes.

| Produto | Chave | Slug da API | Como o ONR oferece |
|---|---|---|---|
| Pesquisa qualificada | `registradores_pesquisa_qualificada` | `pesquisa-qualificada` | `/CE/DefaultCE.aspx`; desenho em [F5](f4-f5-multi-uf-e-qualificada.md) |
| Certidão de ônus | `registradores_certidao_onus` | `certidao-onus-reais` | Certidão Digital; vários tipos parecidos, ver abaixo |
| Vintenária | `registradores_certidao_vintenaria` | `certidao-vintenaria` | Certidão Digital; valor quase sempre por cálculo do cartório |
| Transcrição | `registradores_certidao_transcricao` | `certidao-transcricao` | Certidão Digital |
| Documento arquivado | `registradores_documento_arquivado` | `certidao-documento-arquivado` | Certidão Digital |
| Monitor registral | `registradores_monitor_registral` | `monitor-registral` | menu próprio do RI Digital e `monitorregistral.asmx` |
| e-Protocolo | `registradores_eprotocolo` | `protocolo-eletronico` | `/eProtocolo/` e `eprotocolo.asmx`; emolumento do registro calculado pelo cartório |
| Pesquisa prévia nacional | `pesquisa_previa_nacional` | `pesquisa-previa-nacional` | a F4 multi-UF, 26 pedidos pagos |
| Indisponibilidade de bens | `cnib_indisponibilidade` | `indisponibilidade-de-bens` | site da CNIB; só conferência do relatório do titular, ver abaixo |
| Certidão de propriedade (positiva ou negativa) | `registradores_certidao_propriedade` | `certidao-propriedade` | Certidão Digital; linha de `EspecificacaoCertidaoRiTipo::TIPOS` |
| Certidão de pacto antenupcial | `registradores_certidao_pacto` | `certidao-pacto-antenupcial` | Certidão Digital; linha de `EspecificacaoCertidaoRiTipo::TIPOS` |
| Certidão de convenção de condomínio | `registradores_certidao_condominio` | `certidao-convencao-condominio` | Certidão Digital; linha de `EspecificacaoCertidaoRiTipo::TIPOS` |
| Certidão de garantias (Livro 3) | `registradores_certidao_livro3_garantias` | `certidao-livro3-garantias` | Certidão Digital; linha de `EspecificacaoCertidaoRiTipo::TIPOS` |
| Certidão de outros registros (Livro 3) | `registradores_certidao_livro3_auxiliar` | `certidao-livro3-auxiliar` | Certidão Digital; linha de `EspecificacaoCertidaoRiTipo::TIPOS` |
| Certidão do agronegócio | `registradores_certidao_agronegocio` | `certidao-agronegocio` | Certidão Digital; linha de `EspecificacaoCertidaoRiTipo::TIPOS` |
| Certidão por quesitos | `registradores_certidao_quesitos` | `certidao-por-quesitos` | Certidão Digital; linha de `EspecificacaoCertidaoRiTipo::TIPOS` |
| Certidão negativa de penhor | `registradores_certidao_negativa_penhor` | `certidao-negativa-penhor` | Certidão Digital; linha de `EspecificacaoCertidaoRiTipo::TIPOS` |
| Certidão para fins de usucapião | `registradores_certidao_usucapiao` | `certidao-usucapiao` | Certidão Digital; linha de `EspecificacaoCertidaoRiTipo::TIPOS` |
| Certidão da situação jurídica atualizada do imóvel | `registradores_certidao_situacao_juridica` | `certidao-situacao-juridica` | Certidão Digital; linha de `EspecificacaoCertidaoRiTipo::TIPOS` |

## Emolumento por estado (R$, 30/11/2026, sem login e sem custo)

Página pública `ConsultaTaxas`, um cartório por estado: o primeiro da lista na capital, ou na
primeira cidade que o serviço lista quando a capital não aparece (¹: AC/Assis Brasil, AM/Itacoatiara, BA/Brumado, CE/Catarina, GO/Perolândia, MA/Paço do Lumiar, MS/Anaurilândia, MT/Alta Floresta, PE/Brejinho, RN/Acari). É amostra: outro cartório do mesmo
estado pode ter outro valor. Sem a nossa taxa. A fonte dos números no código é
`App\Support\Onr\TabelaPublicaOnr`.

`cálculo` = valor informado depois do pedido, em até 24 horas do expediente · `inativo` = o cartório
consultado não oferece · `sem valor` = a origem devolveu 0,00 (desconhecido, nunca grátis) · `-` =
não aparece na tabela.

| UF | Pesquisa qualificada | Monitor registral | Ônus e Alienações | Vintenária | Transcrição | Documento arquivado |
|---|---|---|---|---|---|---|
| AC | 9,60 | 105,64 ¹ | cálculo | 185,80 | cálculo | cálculo |
| AL | 45,29 | - | inativo | 181,12 | inativo | inativo |
| AM | 51,34 | 296,04 ¹ | 127,22 | 127,22 | 293,04 | cálculo |
| AP | 36,60 | - | inativo | cálculo | 109,77 | 31,36 |
| BA | 39,58 | 237,56 ¹ | 118,78 | 178,18 | 118,78 | cálculo |
| CE | 12,75 | sem valor ¹ | cálculo | cálculo | cálculo | cálculo |
| DF | 12,90 | 88,56 | - | - | 44,28 | - |
| ES | 8,42 | 16,84 | 96,06 | cálculo | 96,06 | cálculo |
| GO | 28,81 | 278,22 ¹ | inativo | cálculo | 139,93 | cálculo |
| MA | sem valor ¹ | - | cálculo | cálculo | cálculo | cálculo |
| MG | 14,16 | 84,98 | - | inativo | 42,49 | 66,30 |
| MS | 17,47 | 87,86 ¹ | 57,57 | cálculo | 57,57 | 57,57 |
| MT | 24,98 | 149,90 ¹ | 74,95 | 74,95 | 74,95 | cálculo |
| PA | 17,83 | 135,82 | inativo | inativo | 199,94 | cálculo |
| PB | 47,81 | 361,80 | 180,90 | 180,90 | 180,90 | 180,90 |
| PE | 6,24 | sem valor ¹ | 62,52 | inativo | 62,52 | inativo |
| PI | 31,50 | 32,02 | 51,98 | 51,98 | 51,98 | inativo |
| PR | 15,84 | 160,26 | 80,13 | cálculo | 80,13 | 80,13 |
| RJ | 52,18 | 104,36 | inativo | inativo | 193,54 | cálculo |
| RN | 19,48 ¹ | - | 209,65 | cálculo | 143,64 | inativo |
| RO | 12,45 | 82,28 | 41,14 | cálculo | 41,14 | cálculo |
| RR | 10,96 | - | cálculo | cálculo | cálculo | cálculo |
| RS | 29,02 | 169,24 | inativo | cálculo | 84,62 | cálculo |
| SC | 11,73 | 70,40 | inativo | cálculo | 35,20 | cálculo |
| SE | 24,43 | 146,60 | 76,42 | cálculo | 76,42 | cálculo |
| SP | 7,62 | 15,24 | 76,54 | cálculo | 76,54 | 76,54 |
| TO | 17,58 | - | 60,58 | 60,58 | 60,58 | 60,58 |

## Prazo publicado (SLA do cartório, não medição nossa)

- Certidões da tabela acima: **5 dias úteis**. As que a tabela publica em 4 horas úteis são o inteiro
  teor por matrícula, o pacto antenupcial por registro e as de Livro 3 por número de registro.
- Pesquisa qualificada: imediata se nada consta, até 5 dias úteis com ocorrência (texto da página,
  ver F5). Monitor registral, e-Protocolo e pesquisa nacional: **sem prazo publicado**.

## O que os números mostram

- **Monitor registral:** 21 estados na tabela, e em vários só em poucas cidades. De R$ 15,24 (SP) a
  R$ 361,80 (PB). O contrato público devolve `VlPedidoMensal`, `QtdeMeses` e `VlTotal`, o que sugere
  valor **por mês**, mas a tabela não diz; confirmar no formulário antes de prometer. É a peça do
  "vigia até a escritura", e fora de SP e ES ela é cara.
- **Pesquisa qualificada:** 26 estados com valor, de R$ 6,24 (PE) a R$ 52,18 (RJ), por cartório. É a de
  maior cobertura e a mais barata.
- **Certidão de ônus:** não existe um tipo único. "Ônus e Alienações" atende 18 dos 27 (14 com valor, 4
  por cálculo). Somando os tipos irmãos, 25 oferecem algum por matrícula; DF e RJ, nenhum na amostra.
- **Vintenária e documento arquivado:** maioria por cálculo do cartório. O fluxo é o da
  [cadeia dominial](cadeia-dominial.md) (orçamento, aprovação, emissão).

## As dez certidões (mesma amostra)

Valor e prazo de uma forma de pedir por certidão (`pedido_por` na linha da classe). Por estado: `TabelaPublicaOnr`. Os campos da documentação vêm do
contrato público `certidoes.asmx`, lido sem chamar método.

| Certidão | Com valor (menor a maior) | Por cálculo | Inativo | Fora da tabela | Prazo publicado |
|---|---|---|---|---|---|
| Certidão de propriedade (positiva ou negativa) | 19: R$ 35,20 (SC) a R$ 193,54 (RJ) | 8 | 0 | 0 | 5 dias úteis (26 de 27) |
| Certidão de pacto antenupcial | 21: R$ 35,20 (SC) a R$ 193,54 (RJ) | 5 | 0 | 1 | 5 dias úteis (25 de 26) |
| Certidão de convenção de condomínio | 17: R$ 35,20 (SC) a R$ 193,54 (RJ) | 5 | 4 | 1 | 5 dias úteis (25 de 26) |
| Certidão de garantias (Livro 3) | 14: R$ 35,20 (SC) a R$ 193,54 (RJ) | 7 | 5 | 1 | 5 dias úteis (25 de 26) |
| Certidão de outros registros (Livro 3) | 18: R$ 35,20 (SC) a R$ 193,54 (RJ) | 6 | 3 | 0 | 5 dias úteis (26 de 27) |
| Certidão do agronegócio | 8: R$ 60,58 (TO) a R$ 180,90 (PB) | 6 | 3 | 10 | 5 dias úteis (4 de 17) |
| Certidão por quesitos | 8: R$ 35,20 (SC) a R$ 293,04 (AM) | 5 | 13 | 1 | 5 dias úteis (26 de 26) |
| Certidão negativa de penhor | 5: R$ 35,20 (SC) a R$ 118,78 (BA) | 2 | 15 | 5 | 5 dias úteis (22 de 22) |
| Certidão para fins de usucapião | 4: R$ 60,58 (TO) a R$ 118,78 (BA) | 6 | 13 | 4 | 5 dias úteis (22 de 23) |
| Certidão da situação jurídica atualizada do imóvel | 4: R$ 60,58 (TO) a R$ 199,94 (PA) | 2 | 10 | 11 | 5 dias úteis (9 de 16) |

Agronegócio: só 4 de 17 cartórios publicam prazo, então a página não mostra prazo.

## Formulário da Certidão Digital por tipo (medido em 01/12/2026, R$ 0, logado)

Pela rota de medição do robô (`POST /onr/certidao/medir-pedido`, que recusa todo botão que paga), até a
tela de confirmação. Mesmo assistente do inteiro teor (`CertidaoDigital/Formulario.aspx`): o passo 4 tem
`TipoCertidao:ddlTipoCertidao` (postback) e `TipoCertidao:ddlPedidoPor` (postback) e depois uma tela de
digitação que depende do **par** tipo + "pedido por". Amostra: 1º RI de Dourados/MS (cidade 1581,
cartório 2392, CNS 062661), 1º e 4º RI de São Paulo (cidade 1, cartórios 1 e 4) e 1º de Taquaritinga/SP
(cidade 272, cartório 336).

**Tipos (valor do `ddlTipoCertidao`):** 1 Positiva/Negativa de Propriedade · 2 Vintenária · 3 Inteiro
Teor · 4 Transcrição · 5 Pacto Antenupcial · 6 Ônus e Alienações · 7 Documento Arquivado · 8 Convenção de
Condomínio · 9 Livro 3 Garantias · 10 Outros Registros Livro 3 Auxiliar · 18 Cadeia Dominial · 21 Situação
Jurídica Atualizada · 22 Agronegócio. A lista é **por cartório**: Dourados não tem 9 nem 18; o 4º de SP não
tem 6 nem 7; o 21 só apareceu em Dourados. **Quesitos, negativa de penhor e usucapião não apareceram em
nenhum dos quatro** (estão na tabela pública; falta achar um cartório que ofereça).

| Tipo | Pedido por (valor) | Tela de digitação (campos) | Dourados |
|---|---|---|---|
| 3 Inteiro teor | 4 matrícula, 9 endereço | `PorMatriculaComComplemento` (`hdnIDCartorio` = CNS, `hdnTags`) | R$ 57,57, 4 h úteis |
| 6 Ônus | 4 matrícula, 5 transcrição, 9 endereço | matrícula: `PorMatriculaComComplemento`; transcrição: `PorTranscricao` | R$ 57,57, 5 d |
| 2 Vintenária | 4, 5, 9 | matrícula: `PorMatriculaVintenaria:txtMatricula` | **R$ 0,00 (orça depois)**, 5 d |
| 4 Transcrição | 5 transcrição, 9 | `PorTranscricaoComComplemento:txtTranscricao` (+ data, livro, inf.) | R$ 57,57, 5 d |
| 7 Documento arquivado | 4 matrícula, 10 protocolo, 11 registro livro 3 | matrícula: `PorMatriculaAto` (`txtMatricula`, `txtAto` obrigatório); `PorProtocolo:txtProtocolo`; `PorRegistroAto` | R$ 57,57, 5 d |
| 1 Propriedade | 6 nome, 9 | `PorTipoPessoa` (`ddlTipoPessoa` 1 PF / 2 PJ; PF `txtNome`+`txtCpf`, PJ `txtRazao`+`txtCNPJ` depois do postback) | **R$ 0,00**, 5 d |
| 5 Pacto | 7 registro, 8 pactuantes | `PorRegistroCasamento:txtRegistro` (+ data); `PorPactuantes` (cônjuges e CPFs) | R$ 57,57, 4 h |
| 8 Condomínio | 9, 11, 12 nome | `PorCondominio:txtCondominio` (botão `btnGoNext`) | R$ 57,57, 5 d |
| 9 Livro 3 Garantias | 6 nome, 11 registro | não medido até a confirmação | - |
| 10 Livro 3 Auxiliar | 6 nome, 11 registro | `PorTipoPessoaGarantia` (`txtNome`, `txtCpf`, `txtRG`) | R$ 57,57, 5 d |
| 21 Situação jurídica | 4, 9 | `PorMatriculaComComplemento` | R$ 87,05, 5 d |
| 22 Agronegócio | 11, 15 busca de garantias | `PorBuscaDeGarantias` (CPF/CNPJ e nome do devedor, safra `2025/2026`, produto) | **R$ 0,00**, 5 d |

- O botão que leva à confirmação é `btnGerar`/`btnGerar4`/`btnGoNext` conforme a tela; a confirmação é a
  mesma do inteiro teor (`Confirmacao_gdvConfirmacao`, finalidade, `btnSaldoCreditos` + "Concluir").
- **R$ 0,00 na confirmação = valor por cálculo do cartório**, o mesmo fluxo da cadeia dominial (pedido sem
  custo, orçamento depois, quitação).
- Endereço (9) tem tela própria com CEP e pesquisa (`PorEndereco`), não medida até a confirmação.
- Telas redigidas em `storage/app/private/rpa/ridigital/medir-pedido/2026-12-01T19-4*` e `T19-5*`.
- **Prova do preparo ao vivo (01/12/2026, R$ 0, contêiner temporário com a sessão só leitura):** as 20
  combinações do catálogo chegaram ao preço. Correções que a prova trouxe: registro do Livro 3 nos tipos
  9 e 10 usa a tela `PorRegistro` (só `txtRegistro`); nos tipos 7, 8 e 22 usa `PorRegistroAto` com o nº do
  ato obrigatório; pacto por pactuantes exige data do casamento e os dois CPFs. São Paulo 1º RI: ônus e
  Livro 3 garantias a R$ 76,54 (igual à tabela); 9/6 em Dourados = `TIPO_INDISPONIVEL`.

### Robô (F1, 01/12/2026): `docker/rpa-onr/src/onr/ridigital/certidao-tipos.js`

Módulo próprio; o código do inteiro teor e da cadeia não foi tocado. Catálogo fechado de 20 combinações
(`PARES`); o corpo traz campos semânticos (`matricula`, `transcricao`, `ato`, `protocolo`, `registro`,
`nome`, `documento`, `tipo_pessoa`, `conjuge1_nome`, `conjuge1_cpf`, `conjuge2_nome`, `conjuge2_cpf`,
`data_casamento`, `condominio`, `produto`, `safra`, `data`, `livro`) e o nome no portal sai do catálogo.

| Rota | Custo | Estados |
|---|---|---|
| `POST /onr/certidao-tipo/preparar` | R$ 0, leitura | `SUCESSO` (`modo` tabelado ou orcamento, `emolumento`, `prazo`, `saldo`, `cns`, `pedido_permitido`), `TIPO_INDISPONIVEL`, `DADOS_RECUSADOS`, `PEDIDO_INVALIDO` |
| `POST /onr/certidao-tipo/pedido` | **pago** (tabelado) | os do inteiro teor (`PROTOCOLADO`, `JA_EXISTE`, `AMBIGUO`, `COTACAO_DIVERGENTE`, `TETO_EXCEDIDO`, `SEM_SALDO`, `CREDITO_INDISPONIVEL`, `NAO_ENVIADO`, `PROTOCOLO_DESLIGADO`, `NAO_AUTORIZADO`, `CHAVE_DIVERGENTE`, `PEDIDO_INVALIDO`) e `MODO_DIVERGENTE`, `TIPO_INDISPONIVEL`, `DADOS_RECUSADOS`, `PAR_NAO_MEDIDO` |
| `POST /onr/certidao-tipo/orcamento` | R$ 0 no portal (cartório orça depois) | os da cadeia (`PROTOCOLADO`, `JA_EXISTE`, `AMBIGUO`, `COTACAO_DIVERGENTE` se a tela tiver valor, `NAO_ENVIADO`, `PROTOCOLO_DESLIGADO`, `NAO_AUTORIZADO`, `CHAVE_DIVERGENTE`, `PEDIDO_INVALIDO`) |
| `POST /onr/certidao-tipo/estado` | R$ 0 | intenção guardada; `AUSENTE` não prova ausência de ato |

- Portão `RPA_ONR_CERTIDAO_TIPOS_PERMITIR` (padrão `false`); autorização da produção com rota
  `certidao-tipo` (valor máximo = emolumento) ou `certidao-tipo-orcamento`; intenção em
  `/estado/onr/certidao-tipo/pedidos`, um clique por chave. Entre os dois cliques do tabelado a tela é
  conferida com a regra do tipo (a do inteiro teor exige matrícula de inteiro teor e pararia no meio).
- Revisão independente de 01/12 (corrigida no mesmo dia, cada uma com teste): a rota confere a identidade
  do pedido guardado (mesma chave com outro alvo ou outra rota = `CHAVE_DIVERGENTE`); o preparo devolve a
  tela crua (sem ela o "Concluir" do orçamento não saía); pré-condições do clique antes da reserva; CNM de 16
  dígitos só na tela que mostra o CNS, e com o CNS do cartório; número com letra ou barra recusado (não vira
  outro número); data impossível e safra não consecutiva recusadas; orçamento confere a autorização de novo
  dentro da fila e respeita quem desistiu; o tipo é reconferido depois do postback; combinação nova nasce
  não medida. Prova ao vivo refeita nas 20 combinações; imagem com 344 testes.
- **Pendente:** ler o orçamento e quitar nos tipos de orçamento (os da cadeia conferem matrícula; o
  carrinho de outro tipo só se mede com um pedido real ao cartório, sem custo, que depende de OK); pedido
  por endereço; quesitos, negativa de penhor e usucapião; o lado Laravel (F2).

**Robô no ar em 01/12/2026 19:07** (PR #99, `2cf248dc`, imagem `rpa-20261201-onr-b-amd64`), com o portão
`RPA_ONR_CERTIDAO_TIPOS_PERMITIR` desligado. Prova R$ 0 em produção: ônus em Dourados R$ 57,57 em 5 s;
pedido e orçamento `PROTOCOLO_DESLIGADO`; pesquisa qualificada e saldo do ONR sem mudança.

### Sistema (F2a, 01/12/2026): tela própria, só o modo tabelado, ABERTO a todos desde 03/12/2026

🟢 Portões do sistema e do robô ligados em 03/12/2026 01:20 (decisão do Felipe, "abrir agora, vigiado"). Cotação
provada em produção até o preço (pedido #172, ônus, 1º de Dourados/MS, 57,57, cancelado, sem débito). **Nenhum
pedido pago ainda:** o 1º cliente é o teste; a entrega automática do PDF destes tipos não foi medida. A API segue
fechada. O robô recusa emolumento acima de R$ 150 (`rpa.onr.teto_emolumento`) já na cotação.

Mesma forma da pesquisa qualificada (já revisada): `CertidaoRiTipoPedido` (estados e dinheiro),
`CertidaoRiTipoRobo` (cotar, enviar, reconciliar), `AndarCertidaoRiTipoJob` (fila `rpa`, `$tries = 1`, sem
`WithoutOverlapping`), `onr:conferir-certidoes-tipo` (a cada 2 min) e `onr:resolver-certidao-tipo`, tela
`/app/consultas/certidoes-imovel`. Catálogo Laravel `App\Support\Onr\CertidoesRiTipo` (espelho do `PARES`
do robô) e uma `RegistradoresCertidaoTipoFonte` por produto, para a conferência achar a fonte pelo `tipo`.

- **Portões** (`consultas.registradores.certidoes_tipo`): `CONSULTAS_REGISTRADORES_CERTIDOES_TIPO_HABILITADO`
  (padrão `false`: tela e rotas 404, card segue "Em breve"), `..._SOMENTE_ADMIN` (padrão `true`), `..._LIMITE`
  (padrão 10 envios pagos ainda sem protocolo; a emissão no cartório não conta, Felipe 03/12/2026; -1 = sem
  limite). Exige 1º depósito.
- **Preço:** valor do cartório cotado ao vivo + taxa do inteiro teor (`PrecoOnr::detalhar('registradores_certidao', …)`):
  Gratuito, ônus em SP 1º, 57,57 + 39,90 = **97,47**.
- **Estados:** `ctipo_cotando` → `ctipo_cotada` (versão, 60 min) → `ctipo_enviando` → protocolo `P…D` →
  `solicitada` com `slug_obter` de conferência: a partir daí o sweep `certidoes:verificar-pedidos` entrega como
  entrega o inteiro teor. Saídas sem cobrança: `ctipo_cancelada` e `falhou`.
- **Modo orçamento** (o cartório informa o valor depois): a cotação encerra sem cobrança com "disponível em
  breve". O modo depende do CARTÓRIO, não só do tipo (vintenária é fixa em AC, AM, MT, PB, PI e TO).
- Alvo do pedido = empresa própria (como a cadeia). Sem registro em `cartorio_documentos_pedidos`: a mesma
  certidão (mesmo escopo) não é pedida de novo por 10 dias.
- **Conferência da entrega:** a cada 15 min (`intervaloVerificacaoSegundos`). Prazo = o que o cartório cotou
  (`prazo_minutos`, mesmo com a instância compartilhada do registro); sem cotação, 5 dias úteis do expediente.
  Limite antes de devolver o valor: o MAIOR entre 10 dias úteis e 3× o prazo cotado, para não estornar ato já
  pago por um cartório que demora mais que o padrão.
- **Vitrine:** com o portão fechado (ou sem piloto para a conta) o card fica "Em breve" e só aparece no "o que
  vem por aí" (`?roadmap=1`, contado e escondido pelo estado do card, não pelo registro). Com o portão aberto
  para a conta, o card mostra a taxa, selo "Ativa" e o botão "Ver preço e pedir" para a tela, nunca o carrinho.
- **Falta:** fluxo de orçamento (F2b, depende de medir o carrinho com um pedido real: OK do Felipe); conferir se
  o PDF desses tipos traz o código do validador (`FonteExigeCodigoNoPdf`); sem ele a entrega cai no caminho de
  entrega manual que já existe; API e card com chamada para a tela na abertura.

### Quesitos, negativa de penhor e usucapião (03/12/2026, R$ 0)

Não aparecem em Dourados nem em São Paulo; aparecem no 1º ao 4º RI de Florianópolis, no 1º ao 4º de Porto Alegre e
no 1º de Palmas (`ddlTipoCertidao` 13 Por Quesitos, 14 Negativa de Penhor, 16 Usucapião; lá também 12, 15, 17, 19 e 20,
irmãos do ônus). Medição pela rota `medir-pedido`; telas em `medir-pedido/2026-12-03T19-1*`.

| Tipo | Pedido por | Tela | Preço ao vivo |
|---|---|---|---|
| 13 Quesitos | 4 matrícula, 5 transcrição, 9 endereço, 11 registro Livro 3 | as do ônus (`PorMatriculaComComplemento`, `PorTranscricaoComComplemento`, `PorRegistro`); **as perguntas vão em `txtObservacao`** | tabelado: SC 1º R$ 35,20, TO 1º R$ 60,58, 5 dias úteis |
| 14 Negativa de penhor | 6 nome (só CPF), 11 registro Livro 3 | `PorTipoPessoaGarantia`, `PorRegistro` | tabelado: SC 1º R$ 35,20, TO 1º R$ 60,58 |
| 16 Usucapião | 13 "Para fins de usucapião" | `PorFinsDeUsucapiao`: **dez anexos** (requerimento, planta, ART, pagamento da ART, memorial, ofício, histórico de posse, certidão de confrontações, procuração, petição), PDF/JPG até 200 MB, por `uploadifive` | não medido |

- Robô: pares `13/4`, `13/5`, `13/11`, `14/6`, `14/11` no `PARES`, campo `quesitos` (10 a 1500 caracteres, sem
  marcação). As cinco chegaram ao preço ao vivo nos dois cartórios (10 preparos, contêiner temporário com a sessão só
  leitura e todos os portões pagos desligados); saldo do ONR igual antes e depois (R$ 225,40).
- Sistema: `CertidoesRiTipo` ganhou os dois produtos e a trava POR PRODUTO `consultas.registradores.certidoes_tipo.fechadas`
  (`CONSULTAS_REGISTRADORES_CERTIDOES_TIPO_FECHADAS`; padrão = quesitos e penhor). Fechada: card "Em breve", fora da tela,
  cotação recusada. Abrir = OK do Felipe, linha vazia no `.env`, `config:cache` e workers. Quesitos na tela é caixa de texto.
- **Usucapião (03/12/2026, noite):** construída com os anexos e fechada pela mesma trava (`fechadas` passa a incluir
  `registradores_certidao_usucapiao`). O ONR recebe cada arquivo num POST multipart a `FlashUpload/Uploadify.aspx`
  (campo `Filedata`, PDF ou JPG) e devolve um id, que vai no hidden `PorFinsDeUsucapiao:id<Caixa>`; sem anexo o
  "Prosseguir" volta à mesma tela, com um chega à confirmação. Na tela, dez caixas de documento (até 20 MB cada, 100 MB
  no total); cada arquivo sobe na hora para `anexos-onr/{conta}/{uuid}.pdf|jpg` no disco privado (`AnexosOnr`), a
  cotação troca o token por caminho + sha256, e o robô (`anexos-onr.js`) confere o hash antes de enviar. Par `16/13`
  provado até o preço com um PDF de teste: Florianópolis R$ 105,59, Palmas R$ 60,58. Falta: apagar os anexos depois da
  entrega (hoje ficam no disco privado da conta).
- A rota da cotação limitava cada campo a 200 caracteres, o que recusaria quesitos longos (até 1500): corrigido junto.

## Monitor registral (03 e 04/12/2026): construído; aberto a todos em 05/12/2026

Medição R$ 0 com a nossa sessão. O mapa `MR/MapaMR.aspx` liga 15 UFs direto ao formulário
`frmSolicitacaoMR.aspx?UF=<id>&convenio=0` (DF, ES, MG, MS, MT, PA, PB, PI, PR, RJ, RO, RS, SC, SE, SP). A lista de celular do
mesmo mapa usa `convenio=1`, que manda ao "Acesso Conveniado" (outro login): o robô nunca usa. Formulário: `dpdCidade`
(postback), `dpdCartorio` (ordinal), `txtMatricula`, datas que o servidor fixa em 30 dias, `btnGerar` ("Prosseguir") e a
confirmação com "Emolumentos ao cartório + ISS: R$ X" e `btnConcluir` ("Concluir Pedido"), o ATO PAGO. Sem captcha. Vigia por
30 dias ou até a primeira ocorrência. Preço ao vivo (= tabela pública): 1º RI de Florianópolis R$ 70,40, 1º de São Paulo
R$ 15,24, 1º de Belo Horizonte R$ 84,98 (~40 s por cotação).

- Robô (`mr-pedido.js`): `POST /onr/mr/preparar` (R$ 0), `/onr/mr/pedido` (portão `RPA_ONR_MR_PERMITIR`, padrão desligado;
  autorização `mr-pedido` com valor máximo; intenção em `/estado/onr/mr/pedidos`; um clique por chave), `/onr/mr/estado`,
  `/onr/mr/listagem` (status por protocolo). A tela depois do "Concluir" e a listagem com linha nunca foram vistas: o protocolo
  só é aceito quando inequívoco, e sem ele o pedido fica AMBIGUO para a equipe.
- Sistema (`MonitorRegistral`, `MonitorRegistralRobo`, `AndarMonitorRegistralJob`, `onr:conferir-monitores` a cada 5 min):
  tela `/app/consultas/monitor-registral`, preço = valor do cartório + taxa do inteiro teor, débito único, envio pago uma vez,
  devolução só com prova, acompanhamento do status a cada 6 h; "Finalizado" antes do fim dos 30 dias vira "houve mudança na
  matrícula". Portão `CONSULTAS_REGISTRADORES_MONITOR_HABILITADO` (padrão `false`) e `..._SOMENTE_ADMIN` (padrão `true`). O card
  do catálogo leva à tela quando o portão abre para quem vê (`PortaTelaPropriaFonte`, 04/12/2026); fechado, "Em breve".
  O robô só enxerga `RPA_ONR_MR_PERMITIR` com a linha no `docker-compose.yml` (faltava até 04/12/2026).
- API pública (06/12/2026, `MonitorRegistralApiController`): `POST /v1/orcamento/monitor-registral` abre a cotação com
  `canal = api` (preço do canal API), `GET /v1/consultas/monitor-registral/{pedido}` mostra cotação, envio e monitoramento
  (`monitorando`, depois `encerrado` com `motivo` `ocorrencia`, `prazo` ou `cancelado`), e `POST /v1/consultas/monitor-registral`
  com `pedido` + `versao` confirma pela regra da tela, num lote de origem `api`. Sem webhook. Abre com a tela.
- Falta: o primeiro pedido real para medir a tela depois do "Concluir", a linha da listagem e onde o ONR mostra a ocorrência.

## e-Protocolo (04/12/2026): construído; aberto a todos em 05/12/2026, telas 2 a 4 não vistas

Medido a R$ 0 só até a página 1 (`eProtocolo/frm_cadastro_contrato.aspx?UF=<id>&convenio=0&xml=0&idc=&r=&agb=&req=0`). Abrir DIRETO:
pelo mapa (`MapaApresentacao.aspx`, aviso "é necessário ter créditos para o pagamento da prenotação") a troca de estado trava o
`page.evaluate`. Versão antiga em 23 UFs; AC, AP, DF e RO só na versão nova, fora. Página 1: reCAPTCHA v2 comum (sitekey
`6Lf36p0l...`, o Laravel resolve e o token entra por `correctCaptcha`), tipo de serviço (registro/averbação ou exame e cálculo), tipo
do título (13 opções), data/livro/folhas, partes (`AddOutorgante`/`AddOutorgado` montam `hdnOutorgantes` = `CPF;doc;NOME;|`),
cartório (`MontaComboCartorio(comarca, uf)` por AjaxPro), apresentante (a casa) e nota fiscal (dados do login), e o tabelionato na
escritura pública. O campo de matrícula está escondido nesta versão. Prova ao vivo da página 1 (escritura, partes e tabelionato,
parando ANTES do "Prosseguir"): SC e SP preenchidas e conferidas, sem rascunho e sem custo.

Felipe, 04/12/2026: "robô direto, se der algum problema nós consertamos". As páginas 2 a 4 (anexar o título, confirmação com a
prenotação, protocolo) só aparecem com um título real; passar da página 1 cria o rascunho no ONR (sem custo). Por isso o robô
(`ep-pedido.js`) DETECTA cada uma com guarda: envio pelo `uploadScript` da configuração `uploadifive` (Node, hash conferido),
confirmação pelo maior R$ da tela e um único botão Concluir/Confirmar; tela diferente para ANTES de pagar e fica guardada em
`rpa/ridigital/ep/`. Pedido pago atrás de `RPA_ONR_EP_PERMITIR` (desligado) e da autorização `ep-pedido`. A cotação e o pedido
passam pela página 1 cada um (dois rascunhos por pedido no ONR).

- Sistema (`EProtocolo`, `EProtocoloRobo`, `AndarEProtocoloJob`, `onr:conferir-eprotocolos`): tela `/app/consultas/protocolo-eletronico`
  com dados do título, partes, tabelionato e o PDF (`AnexosOnr::pdfDaConta`); preço = prenotação + taxa da cadeia; débito único;
  devolução só com prova; dúvida para a equipe, que recebe e-mail a cada passo e quando a cotação falha. Depois do protocolo o
  pedido fica `ep_protocolado`: exigências e custas do registro a equipe acompanha.
- Portão `CONSULTAS_REGISTRADORES_EPROTOCOLO_HABILITADO` (padrão `false`) e `..._SOMENTE_ADMIN` (padrão `true`); o card leva à
  tela quando abre (`PortaTelaPropriaFonte`, 04/12/2026). `RPA_ONR_EP_PERMITIR` passou a chegar ao robô pelo `docker-compose.yml`.
- Acompanhamento depois do protocolo (06/12/2026): a "Listagem de Títulos e-Protocolo"
  (`eProtocolo/listagem_contratos.aspx?convenio=0&xml=0`) foi medida a R$ 0 com a sessão própria, sem nenhum título nosso. Sem
  `convenio=0&xml=0` o portal manda ao "Acesso Conveniado" com o alerta "Sua sessão expirou!". Tabela `Grid` com Detalhes Pedido,
  Protocolo, Dt. Pedido, Status, Dt. Status, Pagamentos, Nota Exigência e Mensagem; filtro pelo número em `txtNumero` e datas
  `txtDataDe`/`txtDataAte` (padrão: últimos 90 dias; o portal só mostra pedidos de 2022 em diante). Situações do filtro: Aguardando
  Pagamento, Devolvido, Em aberto, Expedição de Intimação, Intimação em novo endereço, Intimação por Edital, Intimado, Não
  Intimado, Nota de Exigência, Pagamento Efetivado, Pedido de Cancelamento de Prenotação, Prazo Suspenso, Prenotação Cancelada -
  Finalizado sem prática do Ato, Prenotado, Processando, Reaberto - Não Concluído e Registrado /Averbado. Há também a aba
  "Arquivos de resposta".
- Robô (`listarEP`, `POST /onr/ep/listagem`, imagem `rpa-20261206-onr-i-amd64`): filtra pelo protocolo desde 01/01/2022 e lê a
  linha pelas colunas do cabeçalho; em Pagamentos, Nota Exigência e Mensagem só diz se há algo na célula (linha real ainda não
  vista). Provado ao vivo a R$ 0 com um protocolo inexistente. Sistema: `onr:conferir-eprotocolos` agenda a leitura uma hora depois
  do protocolo e a cada 3 h (`EProtocolo::ACOMPANHAR_A_CADA_HORAS`); `EProtocolo::atualizarStatus` grava a situação, troca o rótulo
  da tela (exigência, aguardando pagamento, registrado, cancelado, devolvido) e o e-mail vai à equipe a cada mudança. Registro ou
  cancelamento da prenotação encerra o acompanhamento.
- Falta: o primeiro título real para ver as páginas 2 a 4, o protocolo e uma linha da listagem; depois, baixar a nota de
  exigência e pagar as custas do registro com aprovação do cliente (como a cadeia dominial).

## Indisponibilidade de bens (CNIB): não há consulta de terceiro

Conferido em 30/11/2026 no site oficial (`indisponibilidade.onr.org.br`, páginas públicas, R$ 0): o menu
tem **Consulta Pessoal** (certificado digital do próprio titular, gratuita), **Consultar Cancelamento** e
**Validar Relatório** (pelo hash, com desafio na tela). Não há consulta pública por CPF/CNPJ; o registro
de imóveis a anunciou em 17/02/2025 para o 1º semestre daquele ano. Blogs dizem que já existe, e o site
não mostra. Também não foi lido o texto do Provimento CNJ 188/2024 (o CNJ devolveu 403).

Por isso o card promete só **conferir o relatório que o vendedor emitiu**. Não pedir certificado A1 de
cliente para consultar por ele, e não contornar o acesso: se a consulta pública abrir, o contrato muda e aí
a consulta de terceiro vale ser medida.

**08/12/2026 (Felipe autorizou emitir o relatório da própria empresa e usar captcha pago):**
- *Validar Relatório* (`/home/validar`, POST `/home/validarhashrecaptcha` com `hash` de 10 ou 40 caracteres e o token do
  reCAPTCHA Enterprise): no navegador do `rpa-onr`, o clique na caixa abre o desafio de imagens; o 2Captcha (`GridTask`)
  acerta as grades, mas o Google devolve desafio novo a cada resposta e nunca entrega o token (3x3 dinâmico e 4x4, 15 rodadas,
  ~R$ 0,30). Com código inventado, sem token, nada chega à CNIB. Ainda não tentado: um dos Chromes confiáveis do gov.br.
- *Consulta Pessoal* (o relatório da própria empresa): assinatura pelo componente **Lacuna Web PKI** (`GET /PersonalReportSignature`
  devolve um token do Rest PKI em `autenticador.onr.org.br`; `signWithRestPki` assina no programa nativo da Lacuna, fora do
  JavaScript; o formulário vai a `/PersonalReportSignature/AssinarDigital`). Emitir pelo robô exige instalar extensão e programa
  nativo da Lacuna num Chrome com o certificado A1. Não feito.
- Sem relatório verdadeiro e sem o token, o produto segue **em breve**.

## Fora desta leva

No menu do site, sem card: acompanhamento registral, usucapião extrajudicial,
regularização fundiária, validar certidão e verificador de CNM. Os tipos irmãos da certidão de ônus ficam
dentro do produto de ônus.

## Antes de abrir qualquer um

- [x] Taxa da casa por produto (Felipe, 01/12/2026): pesquisas = taxa da pesquisa prévia, por pedido; certidão
  com valor fixo na UF = taxa do inteiro teor; certidão com orçamento ("cálculo") = taxa da cadeia dominial.
  Os quatro restantes (Felipe, 02/12/2026, "por família"): pesquisa prévia nacional = taxa da prévia, por
  pedido; monitor registral = taxa do inteiro teor; protocolo eletrônico (o cartório calcula) = taxa da cadeia;
  indisponibilidade (CNIB, sem cartório) = consulta comum, R$ 2,99 na tela e faixa própria na API.
- [ ] Preparo no robô até a confirmação, R$ 0, para ver campos e preço reais. Parcial: certidões medidas em 01/12, quesitos e penhor em 03/12 (seções acima); falta endereço; monitor medido em 03/12, e-protocolo só a página 1 (04/12).
- [ ] Ato pago em alvo próprio, com OK do Felipe, e PDF conferido.
- [x] Monitor: valor por 30 dias (ou até a primeira ocorrência), 15 UFs no mapa, medido em 03/12/2026. Falta ver o aviso de ocorrência num pedido real.
- [ ] Os contratos `.asmx` são públicos, mas chamar exige convênio de parceiro, que não temos. O caminho
  é o robô no site, como os que já funcionam.

## Exceção à regra do catálogo

Desde 28/07/2026 o catálogo só aceita fonte com classe (`FontesSpScaffoldTest`). Estes dezenove são a exceção
pedida e confirmada pelo Felipe em 30/11/2026, em lista literal no teste. Na vitrine ficam fora da grade; o link "Ver o
que vem por aí" voltou a aparecer, com 19 itens. Na documentação pública da API o selo é "Em desenvolvimento".

## Log

- 2026-12-08: CNIB medida com autorização do Felipe: conferência de relatório barrada pelo reCAPTCHA Enterprise (desafios sem fim no robô, ~R$ 0,30 no 2Captcha) e relatório próprio exige o Lacuna Web PKI; segue em breve (seção da CNIB).
- 2026-12-08: pesquisa qualificada provada pela API em produção (pedido 201, CNPJ da casa, 1º RI de São Paulo): cotada R$ 7,62 + R$ 2,90 = R$ 10,52, sem pedido, **R$ 0**.
- 2026-12-08: pesquisa qualificada aberta na API pública (`PesquisaQualificadaApiController`, `EspecificacaoPesquisaQualificada` sai do "em breve"): orçamento com `cpf_cnpj`, cidade e números dos cartórios, pedido com a versão, GET até `respondida`. Só fica fora da API a indisponibilidade de bens (CNIB).
- 2026-12-08: e-Protocolo, 9ª prova R$ 0 (pedido 200, imagem onr-p): **cotada** pela API em ~52 s, prenotação R$ 65,14 + taxa R$ 7,90 = R$ 73,04, vale 1 h. Orçamento funciona ponta a ponta; o pedido (clique pago) segue sem prova, a página 4 só aparece com título real.
- 2026-12-08: e-Protocolo, 8ª prova R$ 0 (pedido 199, imagem onr-o) chegou à CONFIRMAÇÃO (`frm_contrato_taxa.aspx`): prenotação + ISS R$ 65,14 (ISS R$ 2,55) no 1º RI de Florianópolis, botão que paga "Prosseguir" (`btnProsseguir`) e a pergunta "Deseja a certidão do inteiro teor do registro?" (`dpdCertIntTeor`) já marcada SIM. Robô: valor lido do `lblValorTotal` (o saldo de créditos aparece na mesma tela e é maior, "o maior R$" leria o saldo), clique pago aceita "Prosseguir" só nessa tela, inteiro teor "Não" salvo `inteiro_teor: true` (entra na identidade do pedido), e lista de cartórios vazia vira falha recuperável em vez de "cartório não recebe" (7ª prova, pedido 198, foi lentidão). A API ainda não expõe `inteiro_teor`. Imagem `rpa-20261208-onr-p-amd64`. Falta ver a página 4, só com protocolo pago.
- 2026-12-08: e-Protocolo, 6ª prova R$ 0 (pedido 197, imagem onr-n): o "Avançar" escondido é só o postback que REGISTRA o anexo; a página 2 volta com a grade ("titulo", Assinatura ICP-Brasil NÃO, "1 item novo") e um "Prosseguir" submit visível (`btnProsseguir`), que leva à confirmação. Robô segue esse passo (`prosseguirComAnexoEP`). Imagem `rpa-20261208-onr-o-amd64`.
- 2026-12-08: e-Protocolo, 5ª prova R$ 0 (pedido 196, imagem onr-m): o título SUBIU ao rascunho do ONR (`Uploadify.aspx` aceitou), mas o clique no "Avançar" falhou ("Node is either not clickable"): o botão mora num `<span id="spConfirmar" style="display: none">` e o site o aciona por script (`$("#btnConfirmar").trigger("click")`). O robô passa a clicar por script, como o site. Imagem `rpa-20261208-onr-n-amd64`.
- 2026-12-08: e-Protocolo: 4ª prova R$ 0 pela API (pedido 195), com créditos que cobrem a prenotação, passou da página 1 e mostrou pela 1ª vez a página 2 (anexar). Ela não batia com o que o robô supunha: o id do arquivo entra em `hidIDAnexo` com `+=` (script `../FlashUpload/Uploadify.aspx`) e há dois "avançar", o submit `btnConfirmar` e o `prosseguirBoleto` do modal de boleto. Robô corrigido (`botaoAvancarEP` escolhe o submit) e o alerta de "saldo insuficiente" da página 1 vira `SALDO_INSUFICIENTE` em vez de `LAYOUT_DESCONHECIDO`. Imagem `rpa-20261208-onr-m-amd64`. Páginas 3 e 4 ainda não vistas.
- 2026-12-07: e-Protocolo, 2ª prova R$ 0 (pedido 192, imagem onr-k): o mesmo erro do telefone. `dadosApresentante` (o clique em "próprio usuário") preenche o apresentante DEPOIS do clique e apagava o telefone posto junto. O robô agora espera o e-mail aparecer, põe o telefone se vazio e confere que ficou (senão para antes do "Prosseguir"); conferido ao vivo com `soPagina1` (telefone ainda preenchido 3 s depois). Imagem `rpa-20261207-onr-l-amd64`.
- 2026-12-07: e-Protocolo: a 1ª cotação real (prova R$ 0 pela API) parou no "Prosseguir" da página 1 com "O Campo DDD do Telefone é de preenchimento obrigatório": a página puxa do cadastro da conta nome, e-mail e endereço do apresentante, não o telefone (`txt_ddd`, `txt_telefone`). O robô passa a ler o telefone do cadastro (`Auth/frmMinhaConta.aspx`, `telefoneDaConta`) e copiá-lo quando vazio; cadastro sem telefone recusa antes do "Prosseguir". Imagem `rpa-20261207-onr-k-amd64`. Até aqui nenhum e-Protocolo, da tela ou da API, passaria da página 1.
- 2026-12-07: pesquisa qualificada acompanhada depois do envio: listagem `CE/ListagemPesquisasCE.aspx` medida (R$ 0) e lida pelo robô a cada 3 h; detalhe na [F5](f4-f5-multi-uf-e-qualificada.md).
- 2026-12-07: e-Protocolo na API pública (Felipe): título por `POST /v1/anexos`, prenotação cotada no robô, confirmação com a versão pela regra da tela e a situação no cartório pelo GET do pedido.
- 2026-12-07: certidão por orçamento (F2b) medida até o valor, R$ 0: o cartório informa em até 24 h úteis (Dourados levou ~10 h), o cliente tem 3 dias para pagar, e o valor só aparece no carrinho depois de "Gerar Pagamento" (R$ 25,11 na propriedade de Dourados); pagar é "Concluir" + forma de pagamento + "Concluir pedido" (não medido). Novo pedido `P26120220977D` aguardando o cartório. Detalhe em `smokes.md`.
- 2026-12-06: e-Protocolo acompanhado depois do protocolo: listagem do ONR medida e lida pelo robô a cada 3 h (R$ 0); exigências e custas seguem com a equipe.
- 2026-12-06: monitor registral na API pública, com a mesma cotação, confirmação e acompanhamento da tela.
- 2026-12-05: as treze certidões por tipo (sem a de usucapião) na API pública: cotação R$ 0 no robô, confirmação com a
  versão pela regra da tela, preço do canal API.
- 2026-12-05: abertos a todos (OK do Felipe, 04/12): quesitos, negativa de penhor, usucapião (trava por produto vazia),
  pesquisa nacional, monitor registral e e-Protocolo; `rpa-onr` recriado com os portões `MR` e `EP`. Vigia do caixa bateu
  (R$ 199,88) logo depois.
- 2026-12-04: vitrine pública. Página `/solucoes/imoveis` (`ImoveisPublicos`) com tudo do cartório por necessidade; selo "Em breve"
  no catálogo público só no que não se compra; produto da tela própria aberto a todos deixou de aparecer "Em breve" para o
  visitante sem conta (contrato `FonteDaTelaPropria`); nacional, monitor e e-Protocolo ganharam a porta do card.
- 2026-12-04: e-Protocolo construído (robô + tela) e fechado; página 1 provada ao vivo em SC e SP sem prosseguir (R$ 0); páginas 2 a 4 detectadas com guarda.
- 2026-12-04: monitor registral construído (robô + tela) e fechado; preparo provado ao vivo em SC, SP e MG (R$ 0).
- 2026-12-03: certidão para fins de usucapião com os documentos do cliente (anexos), provada até o preço (R$ 0) e fechada; quesitos longos passam pela rota.
- 2026-12-03: pesquisa prévia nacional construída em tela própria e fechada (`CONSULTAS_REGISTRADORES_PREVIA_NACIONAL_HABILITADO`); desenho e regras na [F4](f4-f5-multi-uf-e-qualificada.md).
- 2026-12-03: quesitos e negativa de penhor no robô e no sistema, provados até o preço (R$ 0, Florianópolis e Palmas), fechados pela trava por produto; usucapião medido (dez anexos), fora por ora.
- 2026-12-01: sistema das certidões por tipo (F2a): tela, cotação ao vivo, débito único, envio pago uma vez e entrega pela conferência do inteiro teor; só o modo tabelado; portão fechado.
- 2026-12-01: robô das certidões por tipo (F1): preparo provado ao vivo nas 20 combinações (R$ 0); pedido tabelado e de orçamento atrás de portão; imagem `rpa-20261201-onr-b-amd64` (344 testes, depois da revisão). Lado Laravel a seguir.
- 2026-12-02: taxa dos quatro restantes decidida por família; card mostra a taxa + "valor do cartório informado após o pedido" (em breve e aberto); abertura vigiada das 11 certidões por tipo autorizada pelo Felipe.
- 2026-12-03 01:41: **1º pedido real de orçamento por tipo, R$ 0** (OK do Felipe): propriedade (tipo 1, pedido por nome e CNPJ), 1º RI de Dourados/MS, CNPJ da casa. Protocolo `P26120127133D`, lote interno 1246, chave `60e99da5-db1a-4f1b-8e00-394da51e5b2a`; saldo do ONR igual antes e depois (156,12). 🔴 Não reenviar e não quitar: serve para medir a resposta do cartório (prazo na tela: 5 dias úteis) e o carrinho. O `RpaClient` ainda não lista os estados de `/onr/certidao-tipo/orcamento` em `ESTADOS_INTERMEDIARIOS` e devolve `FALHA` por cima do `PROTOCOLADO`: corrigir na F2b.
- 2026-12-03: certidões por tipo abertas a todos (valor fixo).
- 2026-12-03: o limite das certidões por tipo vira freio de envio sem protocolo (10) e não conta mais a emissão: com 1, um pedido pararia a venda por dias.
- 2026-12-03: card aberto não promete o fluxo orçado (F2b) nem chama de "previsto" o que já vende; `CatalogoApisPropriasTest`, vermelho na `main` desde o #112, passa a provar que abrir a tela não abre a API.
- 2026-12-02: preço previsto nos cards em breve (vitrine e API) para a pesquisa qualificada e as 14 certidões; os outros quatro seguem sem preço.
- 2026-12-01: formulário da Certidão Digital medido por tipo até a confirmação (R$ 0, 4 cartórios): 13 tipos, 15 formas de pedir, preço fixo ou "orça depois" por tipo.
- 2026-12-01: taxa por tipo aprovada (pesquisa / certidão fixa / certidão com orçamento); pesquisa qualificada R$ 29,90 por pedido.
- 2026-11-30: levantamento público (75 consultas à tabela, R$ 0), 8 cards e 8 páginas da API em breve; no mesmo dia, mais 10 certidões e a indisponibilidade de bens.
