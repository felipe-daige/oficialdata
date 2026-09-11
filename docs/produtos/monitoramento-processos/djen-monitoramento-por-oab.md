---
status: especificado-nao-construido
atualizado: 2026-09-10
owner: OficialData
tags: [produtos, monitoramento-processos, djen, oab, prazos, alerta]
---

# DJEN — monitoramento por OAB e detecção de prazo

> **NADA CONSTRUÍDO.** Este doc é a especificação. Toda medição citada foi feita em 2026-09-02 e
> está reproduzível pelos comandos da §Medições.

## Por que isto existe

Três lacunas medidas em `lacunas-cobertura.md`, e **uma fonte resolve as três**:

| lacuna | situação hoje | com DJEN |
|---|---|---|
| Prazos só no e-SAJ | agenda VAZIA nos 5 tribunais PJe | intimação com prazo no texto |
| Sem 2ª instância | 8 tribunais só no 1º grau | `Gabinete Desembargador…` aparece |
| 18 estaduais descobertos | TJRS, TJPR, TJSC, TJGO, TJDFT, TJBA… | **18 de 18 respondem** |

E abre um modelo de negócio que não temos: **monitorar por OAB**, não processo a processo. Uma
consulta com a OAB de um advogado devolveu **5.402 intimações**. É assim que escritório trabalha —
ele quer o que saiu PARA ELE hoje, não vigiar 300 processos um a um.

🔴 **A diferença que faz o DJEN servir onde o DataJud não serve:** DataJud tem 2 a 4 semanas de
atraso; **o DJEN tem dado do próprio dia** (medido: `data_disponibilizacao: 2026-09-02` em 18
tribunais, na mesma data da medição). É fonte de ALERTA, não de backfill.

## A API

`GET https://comunicaapi.pje.jus.br/api/v1/comunicacao`

⚠️ **Exigia proxy BR quando a produção era alemã** — `403` direto, `200` pelo proxy. Mesma trava do
PJe. ✅ **Remedido em 2026-09-10, do host de São Paulo: `200` DIRETO**, 161 KB em 0,89 s, sem proxy
nenhum. A trava era geo/ASN e caiu com a migração de 2026-09-06 — ver
[`../../plataforma/egresso-e-proxies.md`](../../plataforma/egresso-e-proxies.md).
⚠️ **Não precisa de captcha, token nem login.**

### Parâmetros MEDIDOS

| parâmetro | funciona | nota |
|---|---|---|
| `numeroProcesso` | ✅ | 20 dígitos sem máscara |
| `numeroOab` + `ufOab` | ✅ | **o eixo do produto** — 5.402 resultados numa OAB real |
| `siglaTribunal` | ✅ | filtra de verdade (conferido: 1º registro bate) |
| `dataDisponibilizacaoInicio` / `Fim` | ✅ | essencial para a varredura diária |
| `pagina` / `itensPorPagina` | ✅ | página 2 devolve ids distintos |
| `cpfCnpj` | 🔴 **IGNORADO** | devolve o mesmo que um parâmetro inventado — provado |
| `nomeParte` | 🔴 **IGNORADO** | idem |

🔴 O teste que prova a armadilha: `?parametroInvalidoXYZ=abc` devolve `count=10000` e o MESMO
primeiro registro que `?cpfCnpj=02558157000162`. **Filtro ignorado devolve o índice inteiro** — quem
não conferir vai apresentar "as intimações do cliente" mostrando as de outra pessoa.

### 🔴 Três correções medidas em 100 registros reais (2026-09-02)

Feitas depois de escrita a spec, sobre uma amostra de 100 registros de uma OAB real. As três mudam
a implementação:

**1. `texto` NÃO é limpo.** A spec dizia "TEXTO LIMPO, sem HTML". Medido: **52 de 100 vêm com
HTML** — STJ (17), TRF4 (20), TJSC, TJRJ, TJMG, TJPR, TRF2, TJRS. 20 com entidades (`&aacute;`), e
um registro com **211.414 chars**. Precisa de strip + decode antes do classificador, e de teto de
tamanho antes de gravar.

**2. O prazo em dias é raro.** A spec dizia "2 de 3 traziam". Medido nas 85 intimações da amostra:
`prazo … N (extenso)` em **16**, `prazo de N dias` em **14**, qualquer "N dias" em **24**, a
palavra `prazo` em **27**. Ou seja **cerca de 2 em cada 3 intimações entram na agenda com início e
SEM vencimento**. A regra "não inventar prazo" continua certa — mas ela governa a maioria dos
casos, não a minoria.

**3. `data_disponibilizacao` NÃO é o início do prazo.** CPC art. 224 §2º: publicação é o primeiro
dia útil seguinte à disponibilização; §3º: a contagem começa no dia útil seguinte à publicação. O
`ClassificadorMovimentacao` grava em `prazo_inicio_em` a `Data da Publicação` do e-SAJ, que **já é
a data legal**. Jogar `data_disponibilizacao` no mesmo campo mistura duas semânticas e erra 1–2
dias úteis, com feriado forense por tribunal por cima.

➡️ **Consequência de ordem:** o calendário forense (dias úteis + feriados por tribunal) deixa de
ser item solto e vira **pré-requisito do F2**. Sem ele o F2 entrega meia agenda — e conserta também
a agenda do e-SAJ, que hoje marca início e nunca vencimento.

### Campos que a spec não listou e que importam

`meio` (D=98, E=2 na amostra) · `meiocompleto` · `tipoDocumento` · `nomeClasse` / `codigoClasse` ·
`ativo` · `status` · **`motivo_cancelamento`** · **`data_cancelamento`**.

🔴 **Publicação pode ser CANCELADA e republicada.** A amostra veio 100% ativa, então esse caminho
**nunca vai ser exercitado por acaso** — precisa de varredura de reconciliação própria. Sem ela a
agenda segura prazo que foi anulado.

⚠️ E `count` **satura em 10000** para qualquer consulta: não é total. O filtro `siglaTribunal`
funciona de verdade (conferido: 40/40 no tribunal certo), mas quem ler `count` como volume vai
reportar número inventado.

### O que cada registro traz

```
data_disponibilizacao   2026-08-17          <- a data que inicia o prazo
siglaTribunal           TJMG
tipoComunicacao         Intimação           <- o gatilho do prazo
nomeOrgao               TJMG - 12ª CÂMARA CÍVEL
texto                   (até 11.924 chars, TEXTO LIMPO, sem HTML)
numero_processo         12602823119998130024
numeroprocessocommascara 1260282-31.1999.8.13.0024
link                    (permalink no portal do tribunal)
destinatarios           [{nome, polo}]      <- partes COM polo
destinatarioadvogados   [{nome, numero_oab, uf_oab}]
```

## Cobertura medida

**Estaduais que hoje NÃO temos — 18 de 18 respondem, com dado do dia:**
TJRS · TJPR · TJSC · TJGO · TJDFT · TJBA · TJPA · TJES · TJMS · TJMT · TJPB · TJRN · TJPI · TJSE ·
TJRO · TJTO · TJAP · TJRR

**Federais, trabalhistas e superiores: 14 de 15.** Só o STF veio vazio.

## O que construir

### F1 — fonte DJEN por processo
`DjenProvider` + `DjenIntimacoesFonte`, slug `djen/processo`. Passa pelo container de RPA **ou** por
HTTP direto com o proxy BR (é JSON, não precisa de navegador — decidir na implementação; HTTP direto
é mais barato).

### F2 — o gatilho de prazo 🔴 a lacuna crítica
`ClassificadorMovimentacao` hoje deriva `prazo_inicio_em` de padrões que só existem no e-SAJ
(`Data da Publicação:`, `Relação: 0084/2026`). O DJEN entrega o equivalente estruturado:
`tipoComunicacao = Intimação` + `data_disponibilizacao`.

⚠️ **O prazo em dias está no TEXTO, em português** — `"prazo comum de 15 (quinze) dias"`,
`"prazo comum de 5 (cinco) dias"`. Extrair exige regex sobre o texto, e **nem toda intimação declara
prazo** (medido: 2 de 3 traziam). Quando não houver, gravar a data de disponibilização e NÃO
inventar o prazo — prazo errado é pior que prazo ausente.

### F3 — monitoramento por OAB (produto novo)
Assinatura de uma OAB, varredura diária por `dataDisponibilizacao`, alerta com as intimações do dia.
Não existe hoje: o monitoramento é por processo (`Processo`) e por parte (`VigilanciaParte`).
Precisa de modelo próprio, tela e cobrança.

### F4 — teor por DJEN nos processos já monitorados
Casar `numeroProcesso` com os processos na carteira e enriquecer a movimentação com o texto integral.

## Medições (reproduzir antes de mexer)

```bash
PX="http://oficialdata:<senha>@147.15.13.82:44311"   # RPA_PROXY_* do .env
B=https://comunicaapi.pje.jus.br/api/v1/comunicacao

curl -s -x "$PX" "$B?numeroProcesso=12602823119998130024"          # 14 publicações
curl -s -x "$PX" "$B?numeroOab=95237&ufOab=RJ&itensPorPagina=3"    # 5.402
curl -s -x "$PX" "$B?siglaTribunal=TJRS&itensPorPagina=1"          # dado do dia
curl -s -x "$PX" "$B?parametroInvalidoXYZ=abc&itensPorPagina=3"    # prova do filtro ignorado
```

## O que o DJEN NÃO faz

- **Não substitui a trilha.** Só o que foi PUBLICADO no diário: 14 publicações contra 699
  movimentos no mesmo processo. Processo que anda sem publicação não aparece.
- **Não acha por CPF/CNPJ** — provado que o parâmetro é ignorado. Descoberta continua sendo e-SAJ/PJe.
- **Não traz a ficha** (classe, valor da causa, partes do processo como cadastro).
