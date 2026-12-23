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

## 2026-12-16: 1º grau lento depois do desafio (OK do Felipe, ~R$ 0,04)

Um pedido nacional da Ficha (lote 1576) deixou a fonte `degradado` às 07:55, com a VPS sob limite de CPU.
Remedido com o limite retirado, CNPJ da casa, 1º grau:

| hora (SP) | caminho | resultado | tempo | custo |
|---|---|---|---|---|
| 08:53 | provider | `retry`: o desafio não publicou os parâmetros do Turnstile em 15 s | 27,7 s | R$ 0 |
| 08:56 | `buscarDocumento` direto, para ler a exceção | desafio resolvido e página liberada, mas a releitura estourou os 45 s de navegação (`executarPesquisa` ainda ausente) | 109 s | 1 token, ~R$ 0,04 |

O solver e a ponte funcionam; quem não carregou foi a página. O segundo custo não está em `provedor_custos`,
porque a leitura direta não passa pelo `RegistroCustoProvedor`. A fonte segue `degradado` (vende com aviso) até
uma consulta entregar. Última entrega registrada: 29/11/2026.

## 2026-12-20 — diagnóstico de entrada e regressão local do 1º grau

- A entrada pública respondeu HTTP 200 na medição IPv4. A leitura sem documento
  encontrou a página de espera, sem `fPP`, botão de pesquisa nem `executarPesquisa`.
  O status HTTP isolado é insuficiente para confirmar a disponibilidade.
- O log de 16/12 indicava `A4J` presente, `executarPesquisa` ausente e `fPP` ausente no
  estouro de navegação. O MJS em execução e o da base `d0c1451d3` tinham o mesmo
  SHA-256 iniciado em `1d65510d`. O atendente iniciava outro GET após a liberação.
- Com respostas simuladas, a ponte aproveitou o documento principal da própria aba,
  rejeitou origem errada, erro e conteúdo incompleto. O provider conservou a relação
  quando a ficha falhou. O teste de despesa confirmou no máximo uma tentativa por
  sessão mesmo com resposta incerta do fornecedor.
- R$ 0,00 nesta etapa. Nenhum documento enviado, emissão ou alteração de saúde.
  Pendente uma pesquisa completa por CNPJ após atualizar o atendente.

## 20/12/2026 — Controle do PJe e conferência por grau na base do CNJ

- Às 19h58 de Brasília, após a atualização pontual da ponte do PR #661, o atendente
  passou do PID 3216 para 3165172. Os seis navegadores de sessão foram preservados.
  Em uma única pesquisa com o CNPJ da empresa, `somente_relacao`, o formulário abriu
  e o POST retornou HTTP 403 em 16,01 s de consulta. Resultado `retry`, nenhum lançamento
  de captcha, R$ 0,00 e nenhuma emissão. A recusa não comprova ausência de processos.
- Às 20h01 de Brasília, consulta institucional de controle pelo transporte PDPJ,
  JTR 815, CNPJ público do INSS. Duas páginas HTTP 200 com 100 linhas cada.
  A conferência por grau encontrou 195 CNJs distintos no primeiro grau (100 + 95)
  e 32 no segundo. Um mesmo processo pode tramitar nos dois graus. Amostra parcial,
  sem inferência de total ou de negativa. Custo externo R$ 0,00.
- A medição usou o transporte e a conferência de tramitações. A escolha da combinada
  no orçamento, a recuperação do PJe e as respostas incompletas do CNJ foram exercitadas
  em testes isolados, sem criar pedido na Ficha.
