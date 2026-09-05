---
status: em-andamento
atualizado: 2026-09-03
owner: OficialData
tags: [provedor, cnj, improbidade, contrato, rpa]
---

# CNJ Improbidade — contrato operacional

> Provider nativo do CNJ (HTTP + reCAPTCHA v2), entregando a **Certidão oficial** do CNJ como
> comprovante. Irmão do [`../cndt-tst/`](../cndt-tst/) (outra origem pública, sem login).
> Contrato técnico completo: [`../../plataforma/rpa/cnj-improbidade.md`](../../plataforma/rpa/cnj-improbidade.md).
> Ledger de smokes pagos: [`./smokes.md`](./smokes.md).

## Autenticação e envelope

- **Acesso:** público, sem login
- **reCAPTCHA:** v2 checkbox, sitekey `6Lf3eX8UAAAAAALvetl_ejEffDUcPP1Ir8sw9lJi`
- **Envelope:** sajax — `+:var res = <valor>; res;` com escape de aspas e newlines
- **Jar de cookies:** PHPSESSID + AWS ALB (`AWSALB`, `AWSALBCORS`, `INGRESSCOOKIE`), criado a cada consulta

## Fluxo de consulta

```
1. GET consultar_requerido.php (primaria cookies)
2. Resolver reCAPTCHA v2 via 2Captcha (5–62 s, variável)
3. GET ?rs=verificarCamposPesquisa — valida token server-side
4. GET ?rs=pesquisarRequeridoGetTabela — relação de condenações (pagina: 15 por página)
5. GET ?rs=verificaRequeridoPossuiCertidao — número de condenações
6. GET certidao.php?tipoCertidao=N|P — PDF direto (78 KB)
```

## Parâmetros exatos

| Função | Parâmetros (`rsargs[]`) | Notas |
|---|---|---|
| `verificarCamposPesquisa` | `['esfera','tribunal','orgao','cpf_cnpj','nome','tipoPessoa','txtImagem(token)']` | `tipoPessoa` = `F` (PF) \| `J` (PJ); sucesso = `'ok'` |
| `pesquisarRequeridoGetTabela` | Acima + `['I','0','POSICAO_INICIAL_PAGINACAO_PHP0','QUANTIDADE_REGISTROS_PAGINACAO15']` | relação no corpo; `Nenhum Requerido encontrado` = NEGATIVA |
| `verificaRequeridoPossuiCertidao` | `[cpf_cnpj, nome, tipoPessoa, token, '0', '15']` | sem token → 0; com condenações → número |
| `certidao.php` (GET) | `?tipoCertidao=N\|P&cpfCnpj=<doc>&tipoPessoa=F\|J` | PDF na hora, usa jar; cpfCnpj vazio → `500` |

## Veredito (payload)

| Shape | Ocorrência | Veredito |
|---|---|---|
| **NEGATIVA** | `<td class='msgmErro'>Nenhum Requerido encontrado.</td>` | nenhuma condenação; `registros: 0` |
| **POSITIVA** | linhas com `a[href*=visualizar_condenacao.php]` (nome) + `a[href*=visualizar_processo.php]` (processo) | lista com `registros > 0`; `registros_lista[]` com nome e processo; drilled condenação fora do MVP |
| **Certidão** | PDF em `GET certidao.php` | `tipoCertidao=N` (negativa) \| `P` (positiva); código extraído best-effort (ainda não implementado) |

## Custo e observações

- **Origem:** gratuita (HTTP puro, sem emolumento)
- **Custo real:** token 2Captcha reCAPTCHA v2 (~R$ 0,01/consulta) + automação + arquivamento
- **Diferencial vs. InfoSimples:** entrega a **Certidão oficial do CNJ** (PDF com código de validação) como `comprovante_arquivo`; a InfoSimples só renderiza parecer próprio
- **Encoding:** ISO-8859-1 → UTF-8 antes de parsear
- **Latência:** ~90 s/run (Fase 0, muito variável por 2Captcha)
- **Rate-limit:** nenhum observado em ~5 runs; ser gentil

## Códigos e comportamento

| Código | Significado | Tratamento |
|---|---|---|
| **200** | sucesso (certidão emitida) | persiste resultado + PDF |
| **613** | retry captcha ou falha de origem | auto-retry em job |
| **606** | defeito nosso (pré-condição, param) | fatal, sem recobrança |

**Fallback:** `CONSULTAS_IMPROBIDADE_FALLBACK=true` redireciona para InfoSimples (`cnj/improbidade`) em falha técnica da nativa.

## Pendências antes do flip em produção

- 🔴 **Smoke real de um positivo por documento** (CPF/CNPJ com condenação): os dois smokes de 2026-09-03 caíram em alvo limpo; shape positivo só foi visto em busca por nome
- Extração do **código de validação da certidão** no PDF (best-effort, streams FlateDecode)

---

## Referências

- Contrato técnico completo: [`../../plataforma/rpa/cnj-improbidade.md`](../../plataforma/rpa/cnj-improbidade.md)
- Ledger de smokes: [`./smokes.md`](./smokes.md)
- InfoSimples (alternativa paga): [`../infosimples/README.md`](../infosimples/README.md)
