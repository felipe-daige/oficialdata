---
status: concluido
atualizado: 2026-09-04
owner: OficialData
tags: [plataforma, camada-consultas, certidoes, desempenho, cnd-federal]
---

# Reuso da certidão vigente do acervo

**Status:** ✅ implementado (2026-09-04) · **Origem:** desempenho da CND Federal por robô próprio

## O problema, em uma linha

A CND Federal emitida pelo nosso robô leva **155–386 s** — renderizar uma SPA Angular e vencer um
hCaptcha probabilístico não sai por menos. A certidão vale **180 dias**. Quando o cliente já tem uma
válida no acervo, reemitir gasta minutos de espera dele para produzir um documento **idêntico** ao
que ele já tinha: a 2ª via é a mesma certidão, com o mesmo código de autenticidade.

🔴 **É assim que a InfoSimples responde em segundos numa fonte onde ela bate na MESMA parede que
nós.** O doc da CND registra que o `618` dela é a tradução do nosso `023` — mesmo portal, mesmo
captcha, mesma pontuação de risco. Duas coisas não podem ser verdade ao mesmo tempo: enfrentar um
captcha que aprova ~40 % das tentativas **e** responder em segundos. A menos que, na maioria das
vezes, não se emita nada. O provedor não é mais rápido emitindo — é mais rápido **não emitindo**.

## O desenho

`App\Services\Consultas\CertidaoVigenteReuso` é consultado pelo `ProcessarConsultaJob` logo antes de
`consultarFonte()`. Devolve o bloco normalizado pronto, ou `null` para "siga e consulte de verdade".

| Passo | Regra |
|---|---|
| Fonte participa? | `consultas.reaproveitar_vigente` — **lista fechada** |
| Acha a certidão | `certidoes` por `user_id` + `alvo_tipo` + `alvo_documento` + `tipo IN (família)` |
| Ainda serve? | `valida_ate >= hoje + margem_dias` (default **30**) |
| Documento existe? | `Storage::disk('local')->exists(arquivo_path)` |
| Entrega | arquiva uma **cópia** e devolve `via: 'acervo'` + `reaproveitada_de` |

## As cinco decisões que não se deduzem do código

**1. 🔴 COBRA normalmente.** Decisão de produto de 2026-09-04. O cliente comprou "uma CND Federal" e
recebe uma CND Federal válida, verificável no site da Receita. Não cobrar exigiria estorno parcial no
lote avulso (que cobra adiantado) e transformaria a pergunta *"o que você comprou"* em *"por qual
caminho isso saiu"* — exatamente o que o `CaminhoDiretoResolver` existe para o cliente não precisar
saber. Como o status é `sucesso`, `ehFalhaEstornavel()` é falso e nada entra em `$creditosFalhos`:
**nenhuma linha de cobrança foi escrita para isto funcionar.**

**2. 🔴 `custoCreditos: 0` e `billable: false`.** Nenhuma chamada saiu. Declarar custo aqui
inventaria gasto de provedor que não existe — ver memory `feedback-price-billable-e-custo-do-provedor`.

**3. 🔴 A família cruza as DUAS chaves do produto.** `certidoes.tipo` guarda quem EXECUTOU:
`cnd_federal` pelo provedor, `cnd_federal_direta` pelo robô. O produto é um só. Sem cruzar, uma
certidão emitida pelo robô fica invisível à consulta seguinte que caia no provedor — o reuso pegaria
metade dos casos **sem sintoma nenhum**.

**4. 🔴 Arquiva CÓPIA, não repassa o ponteiro.** Dois `consulta_resultados` apontando para o mesmo
arquivo se acoplam: apagar o de uma consulta cega a outra (ver memory
`feedback-deletedirectory-apaga-vizinhos`). Um PDF de CND tem ~78 KB — a cópia é mais barata que o
acoplamento.

**5. 🔴 `margem_dias` é utilidade, não folga técnica.** CND vencendo em 5 dias é recusada em
habilitação de licitação e em fechamento de contrato. Entregá-la cumpriria o pedido na letra e
falharia no propósito.

⚠️ **A linha canônica em `certidoes` NÃO é atualizada pelo reuso.** Ela continua apontando para a
emissão original — que é o fato. O `arquivo_path` dela segue o do documento emitido de verdade; a
cópia pertence ao novo `consulta_resultados`.

## Por que a lista é fechada

O mecanismo serve qualquer fonte que declare `FonteDocumentoVigente::documentoComVigencia()` — hoje
CNDT, CND estadual/municipal, certidões de distribuição do TJSP e outras. Ligar para todas de uma vez
mudaria **em silêncio** o que dezenas de fontes entregam, e cada uma tem sua própria resposta para
"reaproveitar é aceitável aqui?" (prazo de validade real, exigência do órgão que a recebe, se a
contraparte aceita 2ª via). Adicionar família é 1 linha de config — e uma decisão de produto por
produto, não um flag global.

## Cobertura

`tests/Feature/Consultas/CertidaoVigenteReusoTest.php` — 9 testes: entrega com veredito e código
preservados, cópia própria em vez de ponteiro compartilhado, cruzamento das duas chaves, recusa
dentro da margem, recusa de vencida, arquivo sumido, isolamento por usuário, isolamento por
`alvo_tipo`, e fonte fora da lista.

## Ver também

- [`../rpa/cnd-federal.md`](../../provedores/receita-federal/cnd-federal.md) — a fonte que motivou isto, e a decomposição de
  onde vão os 155–386 s
- [`auto-retry-e-dedup-intra-lote.md`](auto-retry-e-dedup-intra-lote.md) — o outro mecanismo que
  evita chamada repetida, no escopo de UM lote
