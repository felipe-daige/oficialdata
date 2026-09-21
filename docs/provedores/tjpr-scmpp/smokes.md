---
status: em-andamento
atualizado: 2026-09-20
owner: OficialData
tags: [provedor, tjpr, smokes]
---

# Evidência operacional — SCMPP

Ledger append-only. Nenhuma consulta autenticada executada.

- 2026-09-20 — GET do WSDL do 1º grau: HTTP 200, 37.630 bytes; confirmou campos e namespaces. Leitura sem autenticação ou CAPTCHA pago. Formulário público acessível com reCAPTCHA Enterprise e ação assinada. **Não comprova entrega de processos.**

## 2026-09-20 — SOAP público recusado, reprodução independente

UA `Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36`, SOAP 1.1 `consultarProcesso`, número público de exemplo do manual `00155884420108160012`; endpoints `projudiIntercomunicacaoWebService222` e `projudiIntercomunicacaoWebService2G222`. Nos dois graus:

| Credenciais | HTTP/bytes | sucesso | mensagem literal |
|---|---|---|---|
| Elementos ausentes | 200/494 | false | Usuário web service ou login não informado. |
| Elementos vazios | 200/494 | false | Usuário web service ou login não informado. |
| Valores inventados de teste | 200/474 | false | Usuário não encontrado. |

Confirma o relato recebido de Claude. Sem credenciais reais, dados processuais ou custo. A Resolução 532-OE §5º dispensa cadastro/login/senha, mas **estes dois endpoints recusaram acesso anônimo**. Isso não demonstra inexistência universal de outro endpoint. Os oito caminhos 404 citados por Claude não foram repetidos nesta sessão. Evidência temporária `/tmp/recheck-pr*.html` e `/tmp/recheck-sul-results.json`. Gates mantidos desligados.
