# Catálogo Skynet

> Serve para localizar e precificar. O contrato observado está no [`README.md`](README.md); não
> inferir formato de resposta desta tabela.

| Chave OficialData | Comando exato | Entrada | Venda | Estado em 2026-08-26 |
|---|---|---|---:|---|
| busca de CPF por nome | `/nome` | nome completo | R$ 9,90 | ligado na investigação |
| `investigativa_cpf` | `/cpf3` | CPF válido, 11 dígitos | R$ 19,90 | ligado como Fonte Investigativa |
| telefone | `/telefone` | DDD+número, sem separador | a definir | configurado, desligado |
| e-mail | `/email` | e-mail válido | a definir | configurado, desligado |
| placa | `/placa` | placa antiga ou Mercosul | a definir | configurado, desligado |
| CNPJ | `/cnpj` | CNPJ válido, 14 dígitos | a definir | configurado, desligado |

Preços de 18/12/2026, sem plano; os planos aplicam o desconto deles. A consulta por nome é uma ação de identificação; a
`investigativa_cpf` é uma `Fonte` normal do motor e persiste em `consulta_resultados`.

