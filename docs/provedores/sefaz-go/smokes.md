---
status: pendente
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, evidencias, sefaz-go]
---

# SEFAZ-GO — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## Nenhum ato na origem até 2026-10-30

🔴 **A certidão de GO NUNCA foi emitida por nós.** O contrato de 30/10/2026 foi medido só com `GET`
público — formulário, campos, cookies, envelope de erro e a tela de confirmação de nome, que no
portal **antecede** a emissão. Não houve POST de confirmação, logo não há desfecho medido, PDF
arquivado nem tempo real. Medição por GET **não é smoke**, e `pronta()` segue `false`.

A primeira emissão depende de autorização explícita do Felipe, por chamada
(`CLAUDE.md` → Regras Críticas). Quando acontecer, registrar aqui: data e hora, alvo, `Certidao.Tipo`,
desfecho, número/autenticação da certidão, tempo medido, custo (R$ 0 na origem) e o caminho do PDF
em `assets-privados/`.

## Medições por GET — 2026-10-30 (R$ 0, sem emissão)

| O que foi medido | Resultado |
|---|---|
| `GET /Certidao/Emissao/` | `200`, formulário ASP clássico, sem captcha e sem login |
| Cookies | F5 ASM (`TS*`) + `ASPSESSIONID`; sem eles, recurso do mesmo host volta "Acesso Negado" |
| `GET certidao.asp` sem parâmetro | `400` + XML `<nws>`, `OCORREU O ERRO:1 TIPO DE DOCUMENTO INVALIDO!` |
| `certidao.asp` com `Certidao.TipoDocumento` e sem `Certidao.Tipo` | `400` + `OCORREU O ERRO:7 EMISSAO SUSPENSA PARA ESTE TIPO` |
| `certidao.asp` com `Certidao.Tipo=01` + tipo de documento | `200` HTML: **tela de confirmação do nome do contribuinte** — não emite |
| `GET /Certidao/Validacao/` | `200`, conferência pública por `Certidao.Numero` (8 dígitos) → `validar.asp` |
