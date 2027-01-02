---
status: concluido
atualizado: 2026-09-08
owner: OficialData
tags: [verticais, advocacia, fontes]
---

# Fontes — inventário e contratos que custam dinheiro

Como saber quais fontes existem, e o que cada uma exige de entrada. Cada item aqui foi pago ou
levantado em doc pública — errar de novo custa R$ 0,20–0,26 por tentativa (606/607 são billable).

Arquitetura e gates: [`README.md`](README.md). Contratos completos:
[`../../provedores/infosimples/`](../../provedores/infosimples/README.md).

## O inventário vive no código, não aqui

Lista hardcodada apodrece. Para o estado real:

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
\$cat = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);
foreach (\$cat->grupos() as \$nome => \$g) {
    \$fs = \$g['fontes'] ?? \$g;
    foreach (\$fs as \$k => \$f) {
        \$chave = is_array(\$f) ? (\$f['chave'] ?? \$k) : \$k;
        echo \$nome.' | '.\$chave.' | '.((is_array(\$f) && (\$f['em_manutencao'] ?? false)) ? 'manutencao' : 'ATIVA').PHP_EOL;
    }
}"
```

Grupos da vitrine: `fiscal`, `judicial`, `integridade`, `processual`, `passivo`, `patrimonio`,
`ambiental`, `imoveis`, `pessoa_fisica`.

Fonte em manutenção é fonte **registrada e testada** cujo `pronta()` é falso — falta smoke,
credencial, habilitação da conta InfoSimples, ou a origem está pausada. Não aparece selecionável e
não cobra.

## Entradas obrigatórias por fonte

Fonte que descobre entrada faltando devolve `INDISPONIVEL` **sem cobrar**. Nunca chutar.

| Fonte | Exige, além do documento | Por quê |
|---|---|---|
| `ceat_trt` | **razão social** (`nome`), **`cpf_solicitante`** e **TRT no ar** | sem `nome` a origem devolve 606; alguns TRTs (ex. TRT24) exigem o CPF de quem solicita; 5 TRTs estão fora do ar (ver abaixo) |
| `certidao_mpt` | **`uf`** | 607 sem ela |
| `certidao_trf` | **`tipo`** (1 = cível) e **`email`** | 606 sem eles |
| `certidao_trf_criminal` | **`tipo=2`** e **`email`** | mesmo endpoint da cível — `tipo` é escalar, então são 2 chamadas e 2 fontes |
| `certidao_tjsp_civel_2grau` | **`instancia=2`** + credencial GOV.BR | só no CÍVEL: o `pedido-criminal` não publica o param, e o portal público de 2º grau (`scosg`) tem 1 modelo só (eleitoral) |
| `certidao_mpsp_civel` / `_criminal` | nome + documento | robô próprio, origem gratuita; veredito e validade lidos do PDF por `pdftotext` |
| `jucesp_simplificada` | sede em **SP** + credencial GOV.BR | a Junta só tem ato de empresa registrada em SP; `612` é billable |
| `jucesp_documentos` | **`nire`** + sede em SP + credencial | a origem **recusa CNPJ**: `606` billable (R$ 0,28) dizendo "NIRE deve ser informado". O NIRE sai da simplificada ou da ficha |
| `jucesp_documento` | **`registro`** (+ `protocolo`) + `nire` | o param é `registro`, NÃO `protocolo` — descoberto em `606` billable. Os dois saem de `jucesp_documentos` |
| `sefaz_sp_cadin` (fora de venda desde 02/01/2027, InfoSimples sem saldo) | sede/alvo em **SP** para fazer sentido | consulta ao CADIN do ESTADO; nada-consta de outro ente não vale aqui |
| `cnd_municipal` | município mapeado, no ar e (às vezes) **inscrição municipal** | slug `pref/{uf}/{cidade}/cnd` não é gerável do nome; mapa tem **76 entradas / 71 municípios** após a poda de 2026-07-29 |
| `cnd_estadual` | UF coberta | UF fora da cobertura é chamada cobrada à toa |
| `cadastro_pf` | nascimento | — |
| `antecedentes_pf` | nome, nascimento, filiação, UF de nascimento | + declaração de finalidade (LGPD) |
| `ibama_autuacoes` | **`ano`** | um ano por chamada — não varrer vários (cada um é cobrado). Origem lenta: timeout próprio de 300s |
| `cgu_cnc_agente_publico` | **CPF** | PF-only **por contrato da origem** (`cgu/cnc-tipo2` não publica `cnpj`), não por gate nosso |

### Cobertura parcial: avisar ANTES do débito

Fonte cuja cobertura é **mapa** — atende este município/UF e não atende aquele — deve implementar
`Contracts\FonteCoberturaAlvo::foraDeCobertura($alvo)`. `aplicavelPara()` continua sendo a
autoridade final, mas roda dentro do job: tarde demais para mudar a decisão de compra.

🔴 Lote 517: a cliente comprou a `cnd_municipal` para um CNPJ de Maceió/AL. Nada quebrou e nada foi
cobrado, mas ela só descobriu na tela do resultado, olhando uma célula vazia de um lote pelo qual
esperou. Com o contrato implementado, a etapa 3 diz na hora — e a `AplicabilidadeMatriz` consulta em
todos os modos, preview incluído, porque a resposta não custa chamada externa.

Duas regras ao implementar:

- **Devolver `null` quando não dá para saber** (município ainda desconhecido). "Não sei" nunca vira
  aviso: alarme falso tira da venda uma consulta que teria rodado.
- **Consultar TODOS os caminhos de execução antes de dizer não.** A `cnd_municipal` olha o provedor
  *e* a integração direta na prefeitura — só o provedor recusaria Piumhi/MG, que o motor entrega.

Detalhes e o contrato completo em `docs/plataforma/camada-consultas/aplicabilidade-por-alvo.md`.

**`cpf_solicitante` é o CPF do DONO DA CONTA** (`users.cpf`), não uma config de sistema. Coletado no
signup (obrigatório para `persona = advogado`, opcional para os demais para não friccionar o funil
fiscal), editável em `/app/perfil`, injetado por `ProcessarConsultaJob` em todo lote. Sem CPF no
perfil, a CEAT fica indisponível em vez de queimar um 606.

**`email` das certidões** é a caixa de **sistema** (`advocacia.email_solicitante`), nunca a do
usuário — é ela que o tribunal usa como remetente e que o IMAP lê.

### CEAT: 5 TRTs fora do ar derrubam 7 UFs (2026-07-29)

TRT7 (**CE**), TRT8 (**PA**, **AP**), TRT11 (**AM**, **RR**), TRT16 (**MA**) e TRT20 (**SE**) estão
indisponíveis na origem. Alvo sediado nessas UFs recebe INDISPONÍVEL **sem cobrar**, com mensagem
que aponta a CNDT (nacional) como alternativa. Config `consultas.ceat.trts_indisponiveis` —
reabrir é tirar do CSV, sem deploy.

Não confundir com **TRT22 (PI)**, que é `SEM_CEAT`: nunca teve endpoint de CEAT, só consulta
processual. Um é estado temporário da origem, o outro é ausência permanente.

Os três estados são exibidos ao usuário desde 2026-08-14: `CeatTrtFonte::coberturaPorTrt()` é a
fonte única do painel que abre na vitrine e no `/app/status`. Vocabulário obrigatório lá —
"indisponível no momento", nunca "fora do ar" nem "degradado" (`StatusPaginaTest`).

### CND Municipal: 3 estados por município, não 2

"Está no mapa" não significa "sai a certidão". `CndMunicipalFonte::coberturaPorUf()` é a fonte
única da vitrine e devolve os três:

| Estado | O que é | Efeito |
|---|---|---|
| `disponivel` | consulta roda | — |
| `fora_do_ar` | origem pausada/indisponível (6 municípios hoje) | INDISPONÍVEL sem cobrar |
| `requer_im` | prefeitura exige inscrição municipal (Ribeirão Preto) | INDISPONÍVEL sem cobrar até a IM ser cadastrada |

⚠️ **7 municípios foram REMOVIDOS do mapa em 2026-07-29** — o slug saiu do catálogo da InfoSimples
e devolvia `602` (serviço inválido), que é fatal e não entra em retry: Dores do Indaiá, Martinho
Campos, Ubá, Itaituba, Ampére, Imbituba e Colinas. Eram 9 linhas no mapa, porque duas tinham alias.
**Esses não voltam** (≠ pausa, que volta).

Mapa hardcoded apodrece em silêncio quando o catálogo do provedor muda. Vale auditar contra
[`../../provedores/infosimples/catalogo.md`](../../provedores/infosimples/catalogo.md) periodicamente.

### CEAT em São Paulo resolve por MUNICÍPIO, não por UF

SP é o único estado com dois TRTs. `CeatTrtFonte::SP_TRT2_MUNICIPIOS` lista os 46 municípios do
**TRT2** (Grande SP, Ibiúna, Baixada Santista menos Mongaguá/Itanhaém/Peruíbe); **todo o resto do
estado é TRT15/Campinas** — Ribeirão Preto, Campinas, Sorocaba, São José dos Campos.

Mandar o interior para o TRT2 devolvia **negativa falsa** por R$ 1,00 cobrado: o tribunal
simplesmente não enxerga processo de outra região. O município vem do cadastro (RFB, que roda antes
por etapa) e é comparado em forma canônica por `FonteInfoSimplesBase::normalizarCidade` — a mesma
usada pela CND Municipal. **Sem município em SP → `INDISPONIVEL`.**

Dois mapas corrigidos junto: **TRT6 (PE)** usa `tribunal/trt6/certidao`, não `/ceat`; **TRT22 (PI)**
não publica CEAT.

**CEAT ≠ CNDT.** CNDT são débitos trabalhistas consolidados no TST; CEAT são ações em andamento por
região. Complementares — é argumento de venda, não redundância.

**Cobertura incompleta em capitais:** TRT2, TRT7 (CE) e TRT10 (DF/TO) têm **dois** endpoints, `ceat`
(processos físicos) e `ceat-digital`. Só o de físicos é consultado, então processo digital não
aparece. Fechar exige a fonte disparar 2 chamadas e conjugar o veredito — hoje `Fonte` = 1 chamada.

## Preços reais observados (`header.price`)

| Fonte | Preço |
|---|---|
| STJ, CEAT, TCU, trf2-eproc, trf5, `sit_trabalho_escravo`, `pref_sp_cadin`, **TJSP 1º e 2º grau** | R$ 0,20 |
| TRF unificada, MPT, improbidade, ~~CEIS, CNEP~~, **PGE-SP dívida ativa** | R$ 0,24 |
| MPF | R$ 0,26 |
| TSE PJe | ~R$ 0,26 (0,06 adicional) |
| TJRJ (2 etapas) | R$ 2,00 |

Preço de venda default é R$ 1,00 por fonte — margem confortável, salvo nas 2 etapas.

> **CEIS, CNEP, CEPIM e acordos de leniência migraram para provider nativo** (`PortalTransparenciaProvider`,
> API oficial de dados abertos da CGU) — 2026-09-03. Origem oficial, **gratuita**, com paginação real
> (sem o truncamento de 15 registros da revenda). Custo de provedor **R$ 0** para as 4 no ramo
> `portal_transparencia`; a linha R$ 0,24 acima vale só enquanto o flip da fonte
> (`CONSULTAS_{CEIS,CNEP,CEPIM,LENIENCIA}_PROVIDER`, default `infosimples`) não for virado. Sem
> fallback. Contrato: [`../../provedores/portal-transparencia/README.md`](../../provedores/cgu/portal-transparencia.md).

## Dívida ativa PGE-SP

Único caso do grupo `passivo` com `200` real reproduzido (smoke 2026-07-27, 4 CDAs de ICMS,
R$ 44,8 mi). O contrato tem três armadilhas:

- **`cda` (singular) é o detalhe de UMA CDA** — a primeira —, não o consolidado. No smoke,
  `receitas_debito` (principal/juros/multa/honorários) somava R$ 32,8 mi de uma CDA enquanto
  `cdas_valor_total` era R$ 44,8 mi das quatro. Exibir os dois colados faz o usuário ler um como
  decomposição do outro.
- **`normalizad_valor_atualizado`** (sem o "o") é grafia **do provedor**, confirmada no corpo real.
  A classe escuta as duas grafias para sobreviver a uma eventual correção da origem.
- **`cdas_valor_total`** veio number, mas o painel documenta valor formatado em pt-BR noutros modos
  — a classe normaliza para float sempre.

`cdas_lista` vem inteira em 1 chamada: a classe usa `RelacaoProcessualCompleta` (teto 200), senão
devedor contumaz de ICMS seria truncado em 20.

## Fontes processuais

**Os federais não paginam; o TJSP pagina.** TRF2, TRF5 e TSE devolvem os **números de todos** os
processos da parte em 1 chamada, com detalhe (`assunto`, `ultimo_evento`) só de um deles. Logo:

- "a parte litiga? quantos e quais?" está resolvido em 1 chamada — `total_registros` é honesto.
- detalhe dos processos 2..N exige 1 drill por número, **billable cada**. Se um dia for construído,
  é ação cobrada sob demanda, nunca N chamadas automáticas no lote.

**O TJSP é a exceção: 25 por página** (`pagina` na entrada, `pagina_atual` + total na saída). O MVP
consulta só a página 1, porque cada página seguinte é uma chamada cobrada. Consequência no
contrato interno das duas fontes do TJSP: `total_registros` conta apenas a página trazida,
`tem_mais_paginas` liga o aviso do card e a mensagem diz **"pelo menos N"** — nunca um total que
não temos. No smoke, uma operadora tinha 40 páginas no 1º grau: afirmar "25 processos" seria vender
um falso número.

Chaves de lista por endpoint: trf2-eproc `processos_lista`, trf5 `lista_processos_encontrados`, tse
`processos`, tjsp 1º grau `processos`, tjsp 2º grau `lista_processos`.

**⚠️ `lista_processos` (TJSP 2º grau) é lista de NÚMEROS soltos, não de objetos** — única fonte
processual assim. O normalizador genérico transformava cada string em registro vazio; o tratamento
vive em `TjspProcessosFonteBase`. O detalhe que vem junto na resposta é gravado em
`processo_detalhado` e **não é o primeiro item da lista** (no smoke a relação tinha números de 2º
grau e o detalhe era um processo de origem) — por isso o rótulo não promete ordem.

**1º e 2º grau do TJSP são acervos separados de verdade**, não redundância de catálogo: o mesmo
CNPJ com 40 páginas no 1º grau devolveu `612` (nada consta) no 2º. Vender só uma das duas entrega
meia resposta.

**TJSP está no ar para PJ e PF, ambos com `200` positivo.** O PF foi liberado antes da prova (o
smoke com o CPF de teste deu `612`, e a hipótese era que o e-SAJ talvez não indexasse CPF de
parte); a dúvida caiu no primeiro uso real: o lote 271 (2026-07-29, CPF) voltou `200` com 4
processos — inventário, execução e duas ações populares. **O e-SAJ indexa CPF de parte.** Falso
negativo por não-indexação está descartado para o 1º grau; o 2º grau ainda não teve `200` em CPF.

**trf2 aponta para o eproc** (`tribunal/trf2/processo-eproc`), não para o `/processo` (Apolo, acervo
antigo) — são acervos diferentes e uma chamada não vê a outra. O eproc é onde nasce o processo
federal novo. **Apolo não serve de fallback:** devolveu **620 billable** — cobra e não lista.

Existe variante eproc também para TJRJ e TJSP. Regra: sem demanda, 1 fonte por tribunal, e a eproc é
a preferida.

**`tribunal/trt/processo` (unificada, 24 TRTs) não aceita CPF/CNPJ** — só `grau` + `numero_processo`.
É drill-down, não busca por parte. Trabalhista por parte é `ceat_trt`.

**Disponibilidade:** trf2-eproc apresentou 600 ("erro inesperado", free, retry) em janelas ruins;
trf5 devolveu 615 (site fora do ar). O classificador já trata os dois como retry. Não prometer SLA.

## Imóvel em São Paulo

Núcleo em manutenção: falta habilitação da conta InfoSimples (603) e credencial de login da
Prefeitura. O contrato, porém, já está levantado e tem armadilhas caras:

- **O SQL do imóvel é 1 identificador (11 dígitos) com 3 nomes de param**: `cadastro_imovel`
  (dados-imovel, debitos-iptu), `sql` (iptu, valor-ref, divida-ativa), `numero_contribuinte`
  (iptu2via). Não é chave composta; `ano`/`parcela`/`data_consulta` são dimensões.
- **`normalizado_sql` está INVERTIDO entre endpoints** — nunca usar como identidade. Normalizar do
  lado do OficialData (`preg_replace('/\D/', '', ...)`). Para valores e áreas, os `normalizado_*`
  (float) são confiáveis.
- **`iptu` é CERTIDÃO**, não ficha — `FonteCertidaoInfoSimples`, alimenta `certidoes` e os alertas.
- **`dados-imovel.contribuintes[].cpf` é PII**: a ficha revela o CPF do dono. Finalidade e retenção
  antes de persistir; mascarar em log.
- **`iptu2via` emite instrumento de pagamento** (código de barras + PIX) — tratar como documento.
- **Dois "endpoints de imóvel" são de VEÍCULO**: `diario-oficial/sp/valor-venal` é IPVA e o ramo por
  placa de `divida-ativa` é multa de trânsito.

## ONR: a cobertura muda por SERVIÇO (2026-08-14)

Medido na cascata pública (`php artisan onr:medir-cobertura`, sem custo, 27 UFs × 2 serviços):
visualização de matrícula alcança **3.090** municípios, certidão de inteiro teor alcança **3.347**.
A da certidão CONTÉM a da visualização — 257 municípios em 17 UFs emitem inteiro teor sem oferecer
visualização, e nenhum no sentido contrário. No Amapá são 14 dos 15 (Macapá incluído).

Por isso `CotacaoRiDigital::municipios($uf, $servico)` tem o serviço na assinatura **e na chave de
cache** (`chaveCacheMunicipios()`). Três lugares consomem essa lista e todos precisam do serviço
certo: o autocomplete (`ConsultaController::municipiosCartorio`, param `fonte` com allowlist), a
mensagem de `RegistradoresCertidaoFonte::motivoIndisponivel()` e — o que dói — o **curto-circuito
dentro de `cotacao()`**, que recusa o município antes da cascata. Com a lista errada ali, a certidão
não era cotada nos 257 municípios que só ela atende, e sem preço o gate a deixava insendável.

Snapshot da vitrine em `CoberturaOnr` (+ o comando que o regrava, com diff da medição anterior). O
`medido_em` só avança em medição completa: `--uf=SP` mantém a data antiga, senão o painel anuncia
como conferido o que não foi medido.

## Inscrição municipal

Resolvida **uma vez** e persistida no perfil; nunca reconsultada — só a certidão é. Cadeia grátis:
perfil → cross-cadastro → `emit_im` do XML. A resposta da própria CND Municipal traz
`inscricao_municipal`, e o job grava no perfil, o que cobre a maioria dos municípios sem chamada
extra. Município que exige IM de entrada e não tem endpoint de cadastro depende de EFD/XML/manual.
Sem IM → `INDISPONIVEL`, não erro.

## Fontes pausadas na origem

InfoSimples pausa endpoints globalmente quando o site oficial está instável. `CONSULTAS_FONTES_PAUSADAS`
(CSV) faz `pronta()` virar falso: some da tela e do registry, não roda nem cobra. Reabrir é remover
do env e re-testar — zero código.

~~`protestos` (IEPTB) é serviço **restrito** na InfoSimples~~ — **não se aplica mais desde
2026-08-27**: a chave passou a ser servida pela **Direct Data** (`ProtestosOnline`), que lê o mesmo
IEPTB sem formulário de habilitação, sem login GOV.BR e sem limite diário por login. As condições
para ela vender hoje são outras: `CONSULTAS_DIRECTDATA_ATIVO=true`, a chave em
`ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` e a saída de `CONSULTAS_FONTES_PAUSADAS` (onde ficou como
resíduo da origem antiga). Contrato:
[`../../provedores/directdata/README.md`](../../provedores/directdata/README.md) §6.
