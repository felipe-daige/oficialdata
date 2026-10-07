---
status: indefinido
atualizado: 2026-09-17
owner: OficialData
tags: [produtos, monitoramento-processos, lacunas, cobertura, risco]
---

> **Leitura por tribunal (07/10/2026):** este documento preserva medições e decisões datadas. Retome pelo [índice por estado](../../provedores/tribunais/estados.md); fontes/config atuais estão nas fichas dos tribunais. Contagens e pendências antigas abaixo não são o catálogo vigente.

> ⚠️ **Desatualizado em 2026-10-01** — o registry tem 34 tribunais e 67 destinos tribunal+grau vendáveis (21 TRTs, TJSC, TJDFT, TJPR, TJGO, TRF6…). Estado medido: [`estudo-cobertura-e-fila.md`](estudo-cobertura-e-fila.md).

# O que AINDA NÃO entregamos — levantamento honesto

> Levantado em 2026-09-02, medindo o que está no ar. Existe para que ninguém venda como completo o
> que está medido como incompleto. Cada item tem o número que o sustenta.

## 🟡 1. Prazos: resolvido no e-SAJ e no eproc, aberto no DataJud

> ✅ **Encolheu em 2026-09-14.** Era "o defeito mais grave da lista", e valia enquanto o
> `ClassificadorMovimentacao` só conhecia o vocabulário do e-SAJ (`Data da Publicação:`,
> `Relação: 0084/2026`, `contagem de prazo do ato`). Os 5 tribunais PJe que o item citava **saíram
> do projeto** no mesmo dia, e o eproc, que ficou no lugar, DECLARA o prazo.

| fonte | texto real | prazo detectado |
|---|---|---|
| e-SAJ | `Remetido ao DJE Relação: 0084/2026 … Data da Publicação: 25/02/2026` | ✅ 2026-02-25 |
| **eproc** | `… Prazo: 10 dias Status:ABERTO Data inicial da contagem do prazo: 09/09/2026 …` | ✅ **2026-09-09** |
| DataJud | `Intimação` · `Publicação` | ❌ nenhum |

O eproc é o caso fácil: a origem escreve data inicial, prazo em dias e data final no próprio evento
— não há o que inferir. Medido no TJMG em 2026-09-14, pela pilha real: **14 prazos datados em 64
movimentações** (1º grau) e **55 em 135** (2º grau), onde antes eram zero.

🔴 **A armadilha que o padrão evita** está no mesmo processo:
`Juntada de certidão - alteração do prazo - Motivo: FERIADO JUSTIÇA ESTADUAL em 14/08/2025` tem a
palavra "prazo" e tem data — e é FERIADO. Por isso o casamento é com a frase inteira
(`Data inicial da contagem do prazo:`), nunca com "a primeira data perto de prazo". Travado em
`ClassificadorMovimentacaoTest`.

**O que continua aberto:** o DataJud, que só publica o tipo do ato (`Intimação`, `Publicação`) sem
data de contagem. Ele é fonte de HISTÓRICO e nunca de alerta, então a agenda não depende dele —
mas quem ler esta seção procurando cobertura total precisa saber que ali não há prazo a extrair.

## 🟡 2. 2ª instância — encolheu de oito tribunais para quatro (2026-09-02)

~~Todas as fontes PJe declaram `grausAtendidos() === [1]`, e o `cposg` do e-SAJ só existe no TJSP.
Oito tribunais cobertos só no 1º grau.~~

**Resolvido em cinco:** TJAL, TJCE, TJAC, TJAM e TJMS ganharam 2º grau pelo e-SAJ — o veto anterior
errava o caminho (`cposg5`/`cposgcr`, não `cposg`) e o eixo (respondem por DOCUMENTO, não por
número). Detalhe em [`esaj-direto.md`](esaj-direto.md) §o 2º grau que estava vetado.

E o ganho passou do esperado: **estes acervos indexam por CPF/CNPJ**, o que o `cposg` do TJSP não
faz. Descoberta em grau recursal não existia em lugar nenhum do produto.

**Ainda só no 1º grau — quatro tribunais, todos PJe:** TJMA, TJMG, TJPE e TJRJ.
As fontes PJe seguem com `grausAtendidos() === [1]`.

> ⚠️ **Atualização 2026-09-17:** o parágrafo acima é de antes da saída do PJe. TJMG tem 1º e 2º grau
> pelo eproc desde 2026-09-14, e o **TJRJ entrou nos dois graus** — o 2º pelo host `-cp`, só pela
> saída residencial. TJMA e TJPE seguem sem cobertura nenhuma ([eproc direto](eproc-direto.md)).

> ✅ **Atualização 2026-09-19:** `cposgcr` do TJSP (Colégio Recursal / Turma de Uniformização, ~490
> processos) entrou como SEGUNDA PORTA de `tjsp_esaj_segundo_grau` — mesclado com o `cposg` na
> busca por documento, página 1. Detalhe e gap de paginação em
> [`esaj-direto.md`](esaj-direto.md#colégio-recursal-do-tjsp-cposgcr--segunda-porta-do-2º-grau-2026-09-19).

⚠️ E há um acervo recursal ainda sem cobertura de 2ª instância:
- **TJCE é Turma Recursal, não Câmara.** Quem recorre de vara cível comum no Ceará continua sem
  cobertura de 2ª instância; a tela precisa dizer isso.

O DataJud enxerga as duas instâncias (as 17 peças do processo medido incluem apelação, embargos,
REsp e RExt), mas com 2 a 4 semanas de atraso e sem servir para alerta.

## 🔴 3. 17 dos 27 estaduais sem cobertura nenhuma

TJAP, TJBA, TJDFT, TJES, TJGO, TJMT, TJPA, TJPB, TJPR, TJPI, TJRN, TJRS, TJRO, TJRR, TJSC,
TJSE, TJTO. (~~TJMS~~ entrou em 2026-09-02.)

⚠️ **Lista de 2026-09-02, não reauditada.** Pelo menos ~~TJDFT~~ (PJe 2.x, 2026-09-19) e ~~TJPR~~
(Projudi, 2026-09-21) já saíram dela — ver `docs/backlog.md`. **TJGO também: fonte construída e
medida em 2026-09-22** (`tjgo_projudi_processos`, Projudi "Pública processual"), mas ainda
`PROJUDI_TJGO_HABILITADO=false` — código pronto, gate de deploy desligado (falta preço por plano e
canário próprio). Ver [docs/provedores/tjgo-projudi/README.md](../../provedores/tjgo-projudi/README.md).
Não relido tribunal a tribunal; quem for mexer aqui, confira o código antes de confiar na lista.

Entre eles **TJRS, TJPR, TJSC, TJGO, TJDFT e TJBA** — acervos grandes. O DataJud alcança quase
todos, mas só para histórico.

🔴 **A família e-SAJ está esgotada: são SEIS tribunais no país inteiro**, e todos já estão no ar.
Base: 660 combinações de host mais o censo de permalinks do DJEN nos 27 estaduais. Expandir daqui
exige motor NOVO, não mais um tribunal no mesmo motor.

O mapa de qual sistema cada tribunal roda — e o que cada um respondeu quando testado — está em
[`mapa-sistemas-tribunais.md`](mapa-sistemas-tribunais.md). Resumo: **eproc em 10, PJe em 15,
Projudi em 4**, e a maior alavanca é o eproc, cujo formulário público indexa por CPF/CNPJ **e por
OAB**.

## 🔴 3b. A cobertura que já vendemos está vazando (novo, 2026-09-02)

O censo do DJEN mostra o **TJSP publicando 144 em `eproc1g` contra 95 em `esaj`** — a migração já é
maioria no nosso maior tribunal. TJMS: 173 contra 68. TJAL: 49 contra 201.

O TJSP tem a segunda porta (`consulta_unificada`) por causa disso. **TJAL, TJMS e TJCE não têm**, e
ninguém mediu quanto do acervo deles já migrou. Processo que sai para o eproc some da trilha e-SAJ
**sem erro** — só um "não existe" que parece resposta.

Isto não é expansão. É dívida sobre cobertura que já está vendida, e por isso vem antes de
tribunal novo na fila.

## ⚠️ 4. Teor: cobertura baixa fora do e-SAJ

| processo | movimentos | documentos publicados | cobertura |
|---|---|---|---|
| TJMG 1999 | 699 | 10 | 1% |
| TJMG 2002 | 230 | 29 | 12% |
| **TRF1 2003** | — | **0** | **0%** |

O TRF1 — o maior ganho de cobertura da família, com 13 estados e o DF — **não publica documento
nenhum** na consulta pública. O OCR só resolve onde há PDF exposto.

⚠️ O OCR em si é bom (medido: 18/18 termos jurídicos, 13 citações de artigos, 0% de palavras
corrompidas, ~6,5 s/página a 300 DPI). O gargalo é quantos documentos o tribunal publica, não a
qualidade do reconhecimento.

## ⚠️ 5. Campos que o PJe não entrega

`juiz`, `valor da causa`, `petições diversas` e `audiências` — todos presentes no e-SAJ, ausentes no
PJe. Uma ficha de tribunal PJe é estruturalmente mais pobre, e a tela precisa dizer isso em vez de
mostrar campo vazio como se fosse ausência de informação no processo.

## ✅ Onde o produto ESTÁ completo

Os **6 tribunais e-SAJ, agora em 1º e 2º grau**: TJSP (1º+2º), TJAL, TJCE, TJAC, TJAM (1º+2º) e
TJMS (2º grau; o 1º está desligado por captcha). Trilha inteira com teor embutido, ao vivo, com
detecção de prazo funcionando. Provado contra o DataJud na mesma janela: **98 a 98**, sem perder um
movimento.

Em números de roteamento: **13 tribunais, 20 pares tribunal+grau, busca por CPF/CNPJ em 17.**

⚠️ Duas ressalvas que a tela precisa carregar, para "completo" não virar promessa falsa:
- **TJCE 2º grau é Turma Recursal**, não Câmara.
- **O e-SAJ está encolhendo** (§3b) — completo hoje não é completo daqui a um ano.
