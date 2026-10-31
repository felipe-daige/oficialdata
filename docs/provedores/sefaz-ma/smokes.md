---
status: concluido
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, evidencias, sefaz-ma]
---

# SEFAZ-MA — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## ✅ Primeiro ato — 31/10/2026, certidão emitida

Autorizado pelo Felipe. Alvo **nosso** (CNPJ da OficialData).

| Campo | Valor |
|---|---|
| Data | 31/10/2026, 03:22:08 (hora da origem) |
| Alvo | CNPJ próprio, `6311297…0107` |
| Desfecho | **NEGATIVA** |
| Certidão nº | **269601/26** |
| Validade | 29/01/2027 — **90 (noventa) dias**, o prazo mais longo das seis UFs |
| Tempo real | **9,25 s** (OCR + três passos do formulário) |
| Gasto nosso | **R$ 0,0150** — 1 tentativa de captcha. Certidão: "EMITIDA GRATUITAMENTE" |
| PDF | `assets-privados/smokes/2026-10-31-sefaz-ma/ma-negativa-269601-26.pdf` (4.011 bytes) |
| sha256 | `87692a16fe96d20881af7044c5460db54622bd8e8f07bf792fe2482f7ada5dbc` |

🟢 **MA certifica negativa para quem não é contribuinte dele**: o documento diz "CPF/CNPJ … NÃO
INSCRITO NO CADASTRO DE CONTRIBUINTES DO ICMS DO ESTADO MARANHÃO" e certifica assim mesmo — igual a
MT. Não é recusa, é o caso normal de alvo de fora do estado.

### Os três atos que falharam antes, e o que cada um ensinou

Ficam registrados porque o caminho errado tem valor. **R$ 0,045 no total**, nada emitido.

| # | Desfecho | O que estava errado |
|---|---|---|
| 1 | `retry`, `java.lang.NullPointerException` com HTTP 200 | mandei `tipoEmissao=2` com o documento no campo de IE, sem o passo de AJAX do rádio |
| 2 | idêntico, **mesmo hash de tela** | implementei o passo de AJAX, mas reparseei a resposta como página inteira — ela é **parcial**, sem `<form>`, então o parser devolveu `null` e caiu no formulário antigo |
| 3 | idêntico, **mesmo hash de novo** | corrigi a releitura e descobri que o campo **troca de nome** (`inscricaoEstadual` 9 → `cpfCnpj` 14), mas ainda submetia direto: faltava o passo do meio |

🔴 **O hash igual nas três foi o que me disse que eu estava consertando a coisa errada.** A tela de
erro era byte a byte a mesma, e só na terceira vez eu paguei o preço de ler o formulário inteiro em
vez de ajustar campo por campo — exatamente a lição que MT já havia cobrado dez dias antes neste
mesmo caderno.

🔴 **O quarto ato passou, mas voltou com um número FALSO**: `certidao_codigo = "EGATIVA"`, recortado
de "NEGATIVA" por uma expressão genérica. Pior que campo vazio, porque vai para o bloco do cliente
como se fosse o número da certidão. Corrigido contra o documento real, com teste.

## Medições sem custo — 2026-10-31 (R$ 0, sem emissão)

Tudo por GET público, com identificação honesta (`OficialData/1.0`).

| O que foi medido | Resultado |
|---|---|
| TLS antes do remendo | ❌ `unable to get local issuer certificate` — a origem serve **só a folha** |
| TLS com o intermediário do AIA | ✅ `http=200`, `ssl_verify_result=0`, **0,17 s** — verificação estrita |
| `GET …/emissaoCertidaoNegativa.jsf` | `200`, 12.397 bytes — o formulário real |
| Captcha | `<img>` RichFaces `Paint2DResource`, **100×25**, resposta de **4 caracteres** |
| Campos | no [contrato](certidao-debitos.md), com a grafia exata |

⚠️ **O OCR acertou de primeira no único ato que chegou lá** (1 tentativa, R$ 0,0150). Um acerto
**não é uma taxa**: a confiabilidade do OCR no captcha do MA segue por medir com volume.
