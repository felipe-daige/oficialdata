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
