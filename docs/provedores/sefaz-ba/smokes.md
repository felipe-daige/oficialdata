---
status: pendente
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, evidencias, sefaz-ba]
---

# SEFAZ-BA — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## Nenhum ato na origem até 2026-10-30

🔴 **A certidão da BA NUNCA foi emitida por nós.** O contrato de 30/10/2026 saiu só de `GET`
público: formulário, campos ocultos do WebForms, cookie de sessão e o alvo do postback. Não houve
POST, logo não há desfecho medido, PDF nosso arquivado nem tempo real. Medição por GET **não é
smoke**, e `pronta()` segue `false`.

A primeira emissão depende de autorização explícita do Felipe, por chamada
(`CLAUDE.md` → Regras Críticas). Quando acontecer, registrar aqui: data e hora, alvo, desfecho,
número da certidão, tempo medido, custo (R$ 0 na origem) e o caminho do PDF em `assets-privados/`.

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
