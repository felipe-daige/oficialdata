# TJPB — provas e smokes

[Visão geral](README.md) · [Fontes](fontes.md)

Ledger append-only: data, operação, resultado, custo. Nunca salvar segredo ou sessão aqui.

## 2026-11-16 — desafio do Cloudflare resolvido na nossa aba (autorizado pelo Felipe)

- `consultapublica.tjpb.jus.br` (1º grau) e `consultapublica-pjesg.tjpb.jus.br/pje2g` (2º; `pje.tjpb.jus.br/pje2g`
  redireciona) servem o desafio do Cloudflare ("Um momento…", 429) de forma **intermitente** — numa rodada a aba
  nova entrou direto. O `curl` leva 429 "Just a moment" sempre (impressão digital do cliente).
- **Como passa:** um gancho em `turnstile.render` guarda `sitekey`/`action: managed`/`cData`/`chlPageData`; o token
  se resolve no 2Captcha (`TurnstileTaskProxyless` com esses campos e o UA da aba) e volta pelo callback. O Cloudflare
  emite o `cf_clearance` e a página vira "Consulta pública · TJPB - 1º Grau" — a tela PJe 1.x do TJCE, captcha
  desligado. Custo medido pelo saldo: **US$ 0,0075** por desafio, token em ~12 s.
- **Na ponte:** a entrada devolve `{desafio}` ao Laravel, que resolve (`TwoCaptcha::resolverTurnstileDesafio`) e manda
  `TOKEN`; a chave do solver não sai do Laravel.

| hora (SP) | grau | consulta | resultado | tempo |
|---|---|---|---|---|
| 04:20 | 1º | CNPJ do BB | `sucesso`, 30 com corte + ficha (259 movimentos, 4ª Vara Cível de Campina Grande) | 96,8 s |
| 04:30 | 1º | CNPJ próprio | `nao_encontrado` | 30,3 s |
| 04:25 | 2º | CNPJ do BB | `retry`: passou do desafio, a pesquisa não respondeu em 60 s | 140 s |
| 04:28 | 2º | CNPJ próprio | `retry`: a própria página levou mais de 45 s | 52 s |

A ficha imprime CPF **completo**, mas só dos advogados; as partes vêm sem documento — sem laço fechado de CPF.
**Decisão:** `tjpb_pje_primeiro_grau` só para CNPJ, uma pesquisa por consulta e trava de 90 s; 2º grau fora até
responder. Publicada às 04:40 de 16/11 (depois de conferir que a única outra mudança pendente em `config/`, o provider
`appconsultaai`, era inerte: sem token, sem fonte).

## 2026-11-16 (madrugada) — 2º grau remedido; custo do desafio no ledger

| hora (SP) | grau | consulta | resultado | tempo |
|---|---|---|---|---|
| 04:48 | 2º | CNPJ próprio | `nao_encontrado` | 125 s |
| 04:52 | 2º | CNPJ do BB | `retry`: 2Captcha recusou a tarefa ("Server is overloaded", sem cobrança) | 9 s |
| 04:54 | 2º | CNPJ do BB | `retry`: desafio resolvido, mas a página do 2º grau estourou 45 s ao carregar | 112 s |

O 2º grau responde, mas devagar demais (125 s num vazio) para entrar no ar; segue fora. Duas correções saíram
dessa rodada: (1) o solver ganha uma **segunda tentativa** quando recusa a tarefa; (2) a consulta que resolve
desafio declara o custo em `price` (`pje_legado.custo_desafio`, R$ 0,04 por token, `billable: false`) e o
`RegistroCustoProvedor` grava como gasto nosso em `provedor_custos`.
