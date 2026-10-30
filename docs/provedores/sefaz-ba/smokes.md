---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, evidencias, sefaz-ba]
---

# SEFAZ-BA — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## 2026-10-30 — 1º ato: certidão NEGATIVA emitida, R$ 0

Autorizado pelo Felipe na sessão, alvo o nosso próprio CNPJ.

| Campo | Valor |
|---|---|
| Alvo | CNPJ `63112970000107` (OficialData), sem inscrição estadual na BA |
| Chamada | `GET` do formulário → `POST` do postback (`__EVENTTARGET=ctl00$PHConteudo$btnImprimir`, CNPJ mascarado) → `GET ../../Relatorios/Relatorio.aspx` |
| Desfecho | **`application/pdf` no 3º passo**, 99.715 bytes |
| Documento | `Certidão Negativa de Débitos Tributários`, nº **20265414051**, "não constam … pendências" |
| Razão social | **mascarada pela origem** (fileira de `X`) — alvo sem inscrição na BA |
| Emissão / validade | 30/10/2026 16:05 · **60 dias** (Portaria 918/99) → 29/12/2026 |
| Tempo | **2,32 s** nos três passos (1 amostra) |
| Custo | **R$ 0** na origem; R$ 0 de solver; nada cobrado de saldo |
| Execução | chamada direta ao provider em `oficialdata-app-1`, sem persistir e sem cobrar |
| Evidência | `assets-privados/smokes/2026-10-30-sefaz-ba/certidao-cnpj-63112970000107.pdf` · SHA-256 `b3e3ca79ce1f3a9d061f9fda7ebb3198eed4ff8ee31008a90f545c31813545c7` |
| Fixture | o TEXTO do documento real em `tests/Fixtures/SefazBa/negativa-real.txt` (o PDF real não é legível sem poppler, que o contêiner de teste não tem) |

🔴 **Dois achados do ato, os dois invisíveis por GET:**

1. **O postback NÃO entrega o documento.** Ele responde a página de novo, com
   `PHConteudo_div_mensagem` VAZIO, e manda `window.open('../../Relatorios/Relatorio.aspx')`. É esse
   `GET`, na mesma sessão, que devolve o PDF. A primeira tentativa do ato devolveu `retry`
   ("formato não reconhecido") justamente por parar no postback — com a certidão já emitida do outro
   lado. O postback **completo** (sem `__ASYNCPOST`) funciona; o delta assíncrono do UpdatePanel traz
   o mesmo script em `scriptBlock|ScriptContentNoTags`.
2. **O PDF do Crystal Reports não é legível pelo leitor nativo**: `TextoPdf::identityH` leu **0**
   caracteres e o `pdftotext -layout` leu 2.026. Virou `TextoPdf::melhorEsforco()`, que tenta o
   nativo e cai no poppler — sem ele, toda certidão da BA sairia INDETERMINADA com o documento
   anexado.

### O que AINDA não foi medido

- desfecho **Positiva** e **Positiva com efeito de negativa** (alvo com débito na BA);
- o **restritivo** (`restrita_regex` segue hipótese);
- emissão por **Inscrição Estadual** e por **CPF**;
- a conferência pública de autenticidade.

## Medições por GET — 2026-10-30 (R$ 0, sem emissão)

| O que foi medido | Resultado |
|---|---|
| `GET .../Modulos/Publico/EmissaoCertidao.aspx` | `200`, `server: SEFAZ-BA`, ASP.NET 4.0.30319; cookie `ASP.NET_SessionId` |
| Estado do WebForms | `__VIEWSTATE`, `__VIEWSTATEGENERATOR=33CE3C12`, `__EVENTVALIDATION` presentes |
| Captcha / login | nenhum no HTML; o viewstate traz "Usuário não autenticado" e o módulo é `/Publico/` |
| Submit | `<a>` com `__doPostBack('ctl00$PHConteudo$btnImprimir','')` — exige `__EVENTTARGET`, não há botão submit |
| Máscara | `MascaraCNPJ` (`00.000.000/0000-00`) e `MascaraCPF`; `maxlength` 18/14 = tamanho COM máscara |
| CNPJ alfanumérico | o campo aceita letras (`somenteNumerosLetras`) |

## Documento de referência — certidão pública de terceiro (não é nosso ato)

Para conhecer o layout do PDF antes de emitir, foi lida uma **certidão já publicada por um órgão
público** (UNEB, emitida em 27/01/2025, obtida no site da própria instituição). Serviu só para
mapear o texto: "Certidão Negativa de Débitos Tributários", `Certidão Nº:`, razão social, CNPJ,
"Emitida em dd/mm/aaaa, conforme Portaria nº 918/99, sendo válida por 60 dias" e o gerador
`RelCertidaoNegativa.rpt` (Crystal Reports). **Não houve consulta, emissão nem custo**, e a fixture
do repositório reproduz esse texto com dados NOSSOS.
