---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, tjmt]
---

# TJMT — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-15 — Consulta Processual unificada, prova técnica (R$ 0)

Provider `tjmt_consulta` chamado direto no app de produção, fonte ainda não liberada; nada cobrado
nem gravado. Origem: `hellsgate.tjmt.jus.br/consultaprocessual`, sem login e sem captcha.

| Operação | Alvo | Resultado | Tempo |
|---|---|---|---|
| CNPJ, página 1 com fichas | BB `00000000000191` | `sucesso`, total 113.258 (1.888 páginas), 60 processos, 60 fichas abertas, identidade confirmada nos 60 | 25,3 s |
| Página 166 / 167 | BB | 58 itens / `fatal` (fora do alcance, sem chamar a origem) | — |
| Número PJe 2º grau | `1034124-04.2026.8.11.0000` | `sucesso`, grau 2, 32 movimentações | — |
| Número Apolo migrado | `0007620-10.2019.8.11.0004` | `sucesso`, **3 registros**: Apolo 1º (66 mov., arquivado), PJe 1º (256), PJe 2º (168, arquivado) | — |
| OAB 20607/MT, carteira (5 páginas) | advogado de controle | 299 registros / 270 números — PJe 281, Apolo 18; CPFs distintos 1 em todas as páginas; outra UF 0; 1 sem confirmação | 7,5 s |
| CPF PF | — | pendente (aguardando CPF autorizado) | — |

Achados que mudaram o código no mesmo dia:

- **Mesmo CNJ em vários sistemas/graus.** O recurso mantém o número e o processo migrado do Apolo
  também: a busca por número devolve todos. Como a persistência grava uma linha por número, o
  provider põe por último a instância com movimentação mais recente (é a que vence).
- **A OAB casa pela grafia gravada em cada sistema.** `MT20607` → 282 no PJe; `20607` → 16 no Apolo
  (`20.607`); `20607MT` → 1 no Apolo (`20607/MT`); sem sobreposição. O provider consulta as três.

Custo de origem: R$ 0.

## 2026-10-15 — Liberação em janela de admin e prova pelo produto

`tjmt_processos` liberada em `fontes_publicas_liberadas` + `fontes_janela_admin` (só admin compra);
`config:cache` em app/scheduler/workers e workers reciclados (PID conferido). Runtime: `pronta`,
em janela, `TribunalRouter::cobre('…8.11…')` = true, busca por OAB desligada.

| Prova | Resultado |
|---|---|
| Lote admin #956 (CNPJ BB, tela de consulta) | concluído; Positiva, total 113.258, 60 linhas, 1.888 páginas; 60 processos gravados (grau 2) |
| Visual #956 (claro/escuro, 1280 e 390 px) | ok, exceto "Instância": ` · ` quebrava o valor no card → trocado por travessão |
| Lote admin #957 (mesmo alvo, após a troca) | "Instância 2º grau — PJe" correto nos dois temas, desktop e celular |
| Monitoramento por número | aceito pelo roteador; não ativado (cobrança recorrente na conta admin) |

Custo de origem R$ 0; os dois lotes caíram na cota da conta admin (R$ 0 debitado).

## 2026-10-15 — Abertura ao cliente e busca por OAB

Com OK do usuário: `tjmt_processos` saiu de `fontes_janela_admin` (todo cliente compra) e a busca por
OAB foi ligada (`busca_por_oab` padrão `true`; desliga por `TJMT_CONSULTA_BUSCA_POR_OAB=false`).
Runtime: fora da janela, `pronta`, card selecionável sem motivo de manutenção, carteira OAB de MT
"completa".

CPF de pessoa física (autorizado pelo usuário, documento não registrado aqui): `nao_encontrado`, ou
seja, a origem aceitou a busca por CPF (nem `retry` nem `fatal`). Sem controle positivo de PF — o
parâmetro `parteCpfCnpj` é o mesmo já provado com o CNPJ do BB.
