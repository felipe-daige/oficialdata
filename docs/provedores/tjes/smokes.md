---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [judicial, tribunal, tjes, smokes]
---

# TJES — ledger de provas

[Visão geral](README.md) · [Fontes](fontes.md)

Append-only. Alvo de ato real é sempre **nosso** (CNPJ da OficialData / CPF do dono).
Nenhuma linha aqui gastou emolumento ou chamada de provedor: a certidão do TJES é **gratuita**.

## 2026-11-05 — transporte

| Alvo | Transporte | Resultado |
|---|---|---|
| `api.ipify.org` (controle) | Chrome honesto + residencial BR | `200`, IP residencial brasileiro — ferramenta OK |
| `www.tjes.jus.br` | Chrome honesto + residencial BR | `200`, título `TJES »`, 15,9 s, 5,9 MB (768 KB abortando imagem/CSS/fonte/mídia) |
| `sistemas.tjes.jus.br` | Chrome honesto + residencial BR | `200` |
| `pje.tjes.jus.br/pje/ConsultaPublica/listView.seam` | idem | `300` → `portaldeservicos.pdpj.jus.br/consulta` → SSO gov.br (JUSBR) |
| `pje.tjes.jus.br/pje/login.seam` | idem | `Human Verification` |
| `sistemas.tjes.jus.br/ejud/` | idem | `200` → `autenticacao02.tjes.jus.br` (CPF + senha) |

Custo: **R$ 0,00** de provedor. Único consumo: banda do proxy residencial (ordem de 1 MB no total).

## 2026-11-05 — emissões reais (alvo: nosso CNPJ, PJ)

| Nº da certidão | Grau / natureza | Veredito | Tempo | PDF |
|---|---|---|---|---|
| 2026626306 | 1ª instância · Todas (exceto família) | NADA CONSTA | 40,0 s | — (primeira emissão, antes de guardar o PDF) |
| 2026626318 | 1ª instância · Todas (exceto família) | NADA CONSTA | 44,5 s | `assets-privados/tjes/tjes-1g-todas.pdf` |
| 2026626319 | 2ª instância · Cível | NADA CONSTA | 11,5 s | `assets-privados/tjes/tjes-2g-civel.pdf` |
| 2026626321 | 2ª instância · Criminal | NADA CONSTA | 11,6 s | `assets-privados/tjes/tjes-2g-criminal.pdf` |

Bases que a certidão declara ter consultado: **E-Jud, SIEP, PROJUDI e PJe-1G**. Validade 30 dias.
A 1ª instância é ~4× mais lenta que a 2ª — a primeira emissão de uma janela paga o aquecimento.

**Não provado:** veredito POSITIVO (nosso alvo não tem processo no ES) e qualquer emissão de **PF**
(o formulário exige Nome da Mãe).

## 2026-11-05 (tarde) — emissões PELO NÓ `rpa-tjes`, ponta a ponta

Mesmo alvo (nosso CNPJ) e mesma origem, agora pelo caminho do produto: provider `rpa_tjes` →
`RpaClient::tjesCertidao()` → nó → PDF no volume → adoção em `comprovantes/`.

| Nº da certidão | Grau / natureza | Veredito | Tempo | Proxy | Observação |
|---|---|---|---|---|---|
| 2026626473 | 1ª inst · Todas exceto família | NADA CONSTA | 67 s | 66 KB | primeiro pedido do nó; PDF 58,4 KB |
| 2026626504 | 2ª inst · Cível | NADA CONSTA | 16 s | 53 KB | chain completa, bloco `Negativa` + validade 05/12/2026 |

PDF adotado: `comprovantes/1/2026/11/...` (via `ComprovanteArquivador::adotarArquivoDoRpa`).
Custo de provedor: **R$ 0,00**. Consumo residencial por emissão: **53–66 KB** — a home crua do TJES
tem 5,9 MB, e a diferença é o filtro de tráfego de fundo do Chrome mais o aborto de
imagem/CSS/fonte.

## 2026-11-05 — PF: a origem CONFERE o nome da mãe contra o cadastro

Tentativa com o CPF do dono (1ª instância, todas exceto família) voltou no próprio formulário:

> O nome da mãe informado não corresponde ao cadastro. Verifique a grafia e tente novamente.

Classificado como `CADASTRO_DIVERGENTE` → **`fatal`, sem cobrança**, com a frase da origem na tela.
🔴 Não é instabilidade: repetir com o mesmo dado falha para sempre. **PF segue não homologado por
falta da grafia exata do cadastro**, não por falta de código. O nome usado na tentativa está na
evidência privada, não aqui.

## 2026-11-05 — dois defeitos encontrados pela primeira emissão real

1. **Ponte do proxy não fechava com túnel vivo** → nó preso em `TJES_OCUPADO`, recusando toda
   consulta com o portal no ar. Causa: `servidor.close()` espera as conexões, e o residencial
   mantém keep-alive. Conserto: destruir sockets + `closeAllConnections()` + `unref()` + corrida de
   1 s. Regressão coberta em `docker/rpa/testes/tjes.test.mjs` (o teste PRENDE a suíte na versão
   antiga — sintoma certo).
2. **A imagem do `rpa-1` não tem `src/navegador-honesto.js`** (existe só no contêiner). O delta do
   TJES nasce da imagem do `rpa-ceat`. Conferir `ls` na IMAGEM, não no contêiner.

## 2026-11-05 (noite) — PF homologado e os TRÊS desfechos do ES medidos

| Alvo | Pedido | Desfecho | Tempo |
|---|---|---|---|
| CPF do dono (PF) | 1ª inst · todas exceto família | 🟢 certidão **2026626560**, NADA CONSTA | 13,5 s |
| PJ de terceiro, 2016 arquivado | 1ª inst · todas | certidão **2026626567**, NADA CONSTA | 42 s |
| PJ de terceiro, processo de 2026 | 1ª inst · todas | 🔴 **IMPEDIMENTO: 26 processos** (Positiva, sem PDF) | 39–44 s |
| PJ de milhares de registros (banco) | 1ª inst · todas | 🔴 a ORIGEM encerra a conexão (`ERR_CONNECTION_CLOSED`) após ~4 min → `TIMEOUT`, sem cobrar | 248 s |

**PF só passou na segunda grafia.** O cadastro aceita **"Samira Devecchi"** e recusa "Samira Devecchi
Daige" — a origem compara o nome da mãe com o cadastro oficial e devolve o motivo escrito. Nome na
evidência privada, não aqui.

🔴 **O "positivo" do TJES é o IMPEDIMENTO, e vem SEM PDF:**

> ⚠ IMPEDIMENTO ENCONTRADO — O sistema identificou registros em 26 processos que impossibilitam a
> emissão online de certidão negativa para [razão social].

Virou desfecho de sucesso com `processos_encontrados`; o veredito é **Positiva com contagem** e
**INDETERMINADO sem contagem** (a própria tela pede para "revisar os dados informados", então
impedimento sem número pode ser identificação fraca — e aí não se acusa ninguém).

⚠️ **Limite medido: "NADA CONSTA" não prova ausência histórica.** Um CNPJ com processo de 2016 no ES
(intimação pública no DJEN) recebeu negativa; outro, com processo de 2026, recebeu impedimento. O
corte parece ser registro ATIVO, não histórico — está escrito no card da fonte.

⚠️ **Alvo bank-scale não recebe veredito nenhum:** o portal desiste antes de se pronunciar. Tratado
como `TIMEOUT` recuperável, sem cobrança.

**Como os alvos positivos foram achados, de graça:** API pública do **DJEN**
(`comunicaapi.pje.jus.br/api/v1/comunicacao?siglaTribunal=TJES`), que devolve as intimações com os
nomes das partes; o CNPJ saiu do TEXTO da própria intimação e foi conferido no minhareceita. Zero
chamada paga.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

| Chave | Resultado |
|---|---|
| `certidao_tjes` | negativa, `2026671385` |
| `certidao_tjes_civel_2g` | negativa, `2026671386` |
| `certidao_tjes_criminal_2g` | negativa, `2026671387` |

Custo: banda do residencial no nó `rpa-tjes`.
