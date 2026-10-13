---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [incra, sigef, catalogo]
---

# Catálogo próprio INCRA/SIGEF

| Chave | Provider próprio ativo | Entrada | Preço público padrão | Base comercial ao custo | Estado |
|---|---|---|---|---|---|
| `sigef_parcelas` | `rpa_sigef_parcelas` | CPF/CNPJ do detentor | R$2,99 | R$0 | Positiva/negativa próprias e PDF; lote842 novo confirmado |
| `sigef_detalhes_parcela` | `rpa_sigef_detalhes` | Código da Parcela (UUID) | R$2,99 | R$0 | Ficha, job, PDF e patrimônio homologados; lote842 novo confirmado |

Origem gratuita, sem chamadas InfoSimples nem fallback implícito. Gates
independentes e a mesma sessão/fila. R$0 é a base comercial atual; **a operação
pode consumir captcha pago**. Preço final respeita plano, acordo e override de
`FontePreco`; API usa a mesma regra. Não mudar a tabela por inferência do captcha.

Referência operacional em `sigef.custo_captcha`: USD0.006 por tarefa concluída,
até quatro por tentativa (USD0.024 de referência). Sem classificação paga:USD0.
Falhas também podem consumir tarefas; custo de recusa pode ser desconhecido.
Custo operacional completo em reais ainda não homologado. R$0,30 da revenda
permanece apenas para seleção explícita antiga, não como custo próprio.

Admin → Fontes → edição de cada SIGEF mostra a referência e a base comercial
separadas do preço de venda. Contrato em [README](sigef.md), execução e custos
reais em [smokes](sigef-smokes.md). Captcha continua intermitente.
