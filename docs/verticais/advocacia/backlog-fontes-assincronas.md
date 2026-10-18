---
status: pendente
atualizado: 2026-10-18
owner: OficialData
tags: [verticais, advocacia, backlog-fontes-assincronas]
---

# Backlog — o relógio de expediente nas outras fontes assíncronas

> **Atualização de 18/10/2026:** o inventário e a tela canônica atuais estão no
> [produto de consultas](../../produtos/consulta-cnpj/README.md#espera-canônica-para-documentos-assíncronos--propostas-em-18102026).
> A opção “Espera com foco” foi implementada para todas as entregas diferidas, por estado real
> do pedido/bloco. A lista de sete abaixo e o painel com percentual/contador descrevem a rodada
> histórica de agosto, não o catálogo nem a interface atuais. O TRF3 hoje é single-call;
> timeouts de e-mail não comprovam prazo publicado. As 4h do inteiro teor são úteis e por pedido.
> A aferição de calendários específicos por origem continua pendente; não converter esse backlog
> em autorização para impor expediente de cartório aos tribunais ou teto universal de 4h.

Log: 18/10/2026 — Referência atualizada para inventário, componente canônico e limites do calendário;
histórico de agosto preservado, sem duplicar o mapa atual nesta memória local.

> **Aberto em:** 2026-08-12, depois do lote 303 · **Feito até aqui:** só `registradores_certidao`.
> **Decisão do dono do produto:** aplicar primeiro na certidão de inteiro teor, que é a que está
> vendendo e foi testada ponta a ponta, e só depois nas demais — "eles devem compartilhar todas as
> mesmas características, com suas peculiaridades mantidas".

## O que foi feito na certidão (o modelo a copiar)

| Peça | Onde |
|---|---|
| Relógio de expediente (soma minuto ÚTIL, pula noite/fim de semana/feriado) | `app/Services/Consultas/Cartorio/ExpedienteCartorio.php` |
| Contrato que liga a fonte ao relógio | `app/Services/Consultas/Contracts/FonteEntregaEmHorasUteis.php` |
| Agendamento passa pelo relógio | `CertidaoPedidoService::agendar()` |
| Previsão congelada no protocolo, exibida no card | `RegistradoresCertidaoFonte::previsaoEntrega()` + item "Previsão de entrega" |
| Pedido em fila deixa de contar como "consultado" | `ResultadoDetalhePresenter` (bucket `aguardando`) + badge "Em emissão" |
| Painel de acompanhamento (contador + linha do tempo) | `ResultadoDetalhePresenter::acompanhamentoPedido()` + `resources/views/autenticado/consulta/partials/_acompanhamento-pedido.blade.php` |
| Testes | `tests/Unit/Advocacia/ExpedienteCartorioTest.php`, `tests/Feature/Advocacia/CertidaoAgendaExpedienteTest.php`, `tests/Feature/Advocacia/CertidaoEmEmissaoNaoEhSucessoTest.php`, `tests/Feature/Advocacia/AcompanhamentoPedidoTest.php` |

O bucket `aguardando`, o badge "Em emissão" e o **painel de acompanhamento** já valem para qualquer
fonte que devolva `status_consulta = EM_EMISSAO` — são genéricos, disparados pelo estado, não pela
chave. O que falta por fonte é o RELÓGIO e a PREVISÃO.

## O painel de espera (o que reaproveitar tal e qual)

A regra de produto: **espera cega custa dinheiro**. Sem horário à vista, quem pagou conclui que
travou, pede de novo e paga o ato duas vezes — na certidão, R$ 76,98 não estornáveis por repetição.
Cada elemento do painel responde uma pergunta que, sem resposta, vira pedido duplicado ou chamado:

| Elemento | Pergunta que responde |
|---|---|
| Contador ao vivo (1 s) mirando o **próximo marco** | "Está andando?" |
| Marco de FECHAMENTO na fila de eventos | "Por que faltam 20 h se o prazo é de 4 h?" |
| Linha do tempo com horários absolutos | "Quando exatamente?" |
| Linha **"Devolvemos o valor"** | "E se não chegar?" |
| Barra de progresso em hora ÚTIL | "Por que não mexeu a noite toda?" |
| Faixa de prazo vencido | "Vocês desistiram?" |

Decisões que **não** devem ser reinventadas ao portar:

1. **O relógio de expediente fica no SERVIDOR.** O JS só conta até instantes já calculados
   (`eventos[].em`). Reimplementar feriado/fim de semana/fuso em JS cria duas verdades para o mesmo
   prazo, e a tela passa a discordar da agenda real de conferências.
2. **O contador mira o próximo marco, nunca o prazo final direto.** É o que impede um número de
   relógio de parede (20 h) aparecer sobre uma promessa de hora útil (4 h). A primeira versão errou
   exatamente isso e foi pega pelo dono do produto na primeira olhada.
3. **Só recarrega se um marco VENCEU com a página aberta.** A primeira versão dizia "recarrega uma
   vez" e era mentira: a trava `data-recarregado` morre com o DOM no reload, e o `sessionStorage` só
   limita a frequência. Com a lista de marcos já vazia vinda do servidor, a aba do cliente
   recarregava a cada ~60 s **para sempre**, perdendo scroll e estado, e sem chance de melhorar —
   recarregar não cria marco nenhum. Guarda correta: `data-tinhaFuturo`, marcado quando existe um
   marco futuro de verdade.
4. **Meio-termo de ênfase, achado em duas rodadas de revisão.** Painel inteiro âmbar (v1) gritava
   mais que o resultado da consulta; painel todo cinza (v2) sumiu no card e não sinalizava que ali
   havia algo pendente. O que ficou: **filete âmbar de 3px à esquerda** (mesmo idioma do "Parecer da
   análise"), fundo quase branco `#fffdf7`, e cor concentrada em três lugares — contador, ponto que
   pulsa e a etapa ATUAL da linha do tempo. O resto é a tipografia normal dos blocos
   (`text-[9px] uppercase text-gray-400` nos rótulos, `text-[11px]` nos valores).
5. **A barra enche rumo ao PRÓXIMO MARCO, não rumo ao prazo final.** Barra de "prazo consumido"
   fica imóvel a noite inteira, porque o prazo é em hora útil — e barra parada lê como travada, que
   é o oposto do que o painel existe para dizer. O quanto do prazo já correu vira um `· X% corrido`
   discreto na linha "Prazo do cartório", nunca um segundo percentual ao lado da barra.
6. **Marcador por etapa** (`✓` feito · `●` atual em âmbar · `○` futuro): sem ele, cinco horários
   viram uma tabela sem começo nem fim.
7. **Rótulos curtos** ("Prazo do cartório", não "Prazo do cartório (4 h úteis)"): a linha divide o
   card em duas colunas e frase comprida quebra.
8. **`divide-y` do Tailwind sai quase preto** neste contexto (herda `currentColor`): os filetes são
   `border-top` inline em `#f2e8d8`.
9. O pulso respeita `prefers-reduced-motion`.

Ao portar para outra fonte, o painel aparece sozinho assim que ela implementar
`FonteEntregaEmHorasUteis` e o bloco trouxer `previsao_entrega_em`. O que muda por fonte são os
RÓTULOS ("cartório" vira "tribunal") e o marco de devolução, que depende de `maxVerificacoes()`.

## As 7 que faltam

Todas implementam `FonteDuasEtapas` e hoje agendam em relógio corrido.

| Fonte | 1ª conferência | Teto | Peculiaridade que NÃO pode ser copiada por analogia |
|---|---|---|---|
| `registradores_matricula` | 1 min | 8 | Visualização é **quase síncrona** — não tem fila de horas. O relógio de expediente aqui provavelmente só atrapalha; medir antes. |
| `certidao_tjsp` | 120 min | 5 | Tribunal, não cartório: expediente forense (e feriado forense ≠ feriado bancário). |
| `certidao_tjrj` | 360 min | 6 | Idem, e prazo publicado bem maior. |
| `certidao_tjsc` | 360 min | 6 | Idem. |
| `certidao_tjms` | 60 min | 5 | Idem, prazo curto. |
| `certidao_trf` | — | — | Entrega por **e-mail** (`FonteEntregaEmail`), não por polling: o relógio muda o DEADLINE, não a conferência. |
| `certidao_trf3` | — | — | Idem. |

## Como aplicar em cada uma (roteiro)

1. **Medir o prazo publicado pela origem** e se ele é em horas/dias ÚTEIS ou corridos. Sem isso a
   previsão vira chute — e previsão errada na tela é pior que previsão nenhuma.
2. **Descobrir o expediente da origem.** Tribunal tem horário forense e feriado próprio; não herdar
   o 9h–16h do RI.
3. `implements FonteEntregaEmHorasUteis`, devolvendo a janela e o prazo publicado.
4. Reavaliar `prazoInicialMinutos`/`intervaloVerificacaoMinutos`/`maxVerificacoes`: com o relógio
   parando fora do expediente, o teto deixa de precisar absorver o fim de semana e sobra folga para
   conferir mais vezes DENTRO da janela útil.
5. **Conferir o custo por conferência da origem** antes de adensar. Na certidão é R$ 0,20 (inclusive
   no `612` de fila) contra ~R$ 20 de margem; numa fonte de margem menor a conta muda.
6. Acrescentar `previsao_entrega_em` ao bloco da etapa 1 — é o que alimenta "Previsão de entrega".

## Por que isso não é cosmético

No lote 303 o pedido saiu às 18h36 e o backoff de relógio agendava sete conferências entre 22h36 e
07h36, todas com o cartório fechado: **R$ 1,40 gastos sem chance de resposta** e sete das vinte
conferências da janela queimadas. A mesma janela, quando esgota, faz o motor **estornar o cliente
com o emolumento já perdido** — o prejuízo é nosso.

## Fora deste backlog, mas do mesmo assunto

- **"Sucesso: 1" no Resultado Consolidado** do topo do lote ainda conta a linha cujo documento não
  chegou. É contagem de `ConsultaResultado.status`, que é o que cobrança e estorno leem — mudar ali
  mexe em semântica de faturamento, não de tela. A linha e a Análise da Consulta já dizem "Em
  emissão".
- **Validade da certidão** continua não medida (camada de imagem do PDF): o cliente recebe o
  documento e **não** recebe aviso de vencimento. Maior lacuna funcional da frente.

---

# Backlog 2 — o que falta na certidão de inteiro teor

> Aberto em 2026-08-13, depois do ciclo completo do lote 303 dar certo:
> protocolo 18h36 de 12/08 → 3 conferências (09h30, 10h01, 10h32) → PDF arquivado,
> R$ 0,60 em conferências, dentro do prazo. **A venda funciona ponta a ponta.**

## 🔴 Bloqueio único: não há como ler o PDF neste ambiente

Duas lacunas dependem da MESMA coisa, e nenhuma delas é código de produto:

| Lacuna | Por que importa |
|---|---|
| `certidao_codigo` (validador ONR) não é extraído | É a **prova de fé pública**: o código que um juiz, um banco ou um cartório usa para conferir que o documento é autêntico, em `assinador-web.onr.org.br/docs/<código>`. Entregar a certidão sem guardá-lo é entregar meio produto. |
| Certidão não entra em `certidoes` | Sem a **validade**, ela fica fora do alerta de vencimento: o cliente recebe o documento e nunca é avisado que venceu. |

`RegistradoresCertidaoFonte::codigoValidador()` existe, está testado e **nunca teria
funcionado**: medido em 2026-08-13 contra o PDF real de 1 MB do pedido #8, a regex não
acha nada porque não há extrator de texto. O container não tem `pdftotext`
(poppler-utils) nem `smalot/pdfparser`.

**E instalar não é `composer require`.** `vendor/` NÃO é bind-mount — vive dentro da
imagem, e não há `composer` no container. Qualquer um dos caminhos exige:

```bash
# 1. editar o Dockerfile (poppler-utils OU composer require smalot/pdfparser)
# 2. rebuild + push  (🔴 precisa de sudo; credenciais sob /root — ver memória)
# 3. restart de app-1, worker-1, scheduler-1 e app-test-1
```

🔴 **Combinar antes.** A imagem `felipedaige/oficialdata` é compartilhada, e havia outro
agente trabalhando na mesma árvore em 2026-08-12/13. Rebuild no meio do trabalho dele
derruba o ambiente dos dois.

## Roteiro, quando o extrator existir

1. Extrair o texto do PDF já arquivado do pedido #8 (`certidao_pedidos.arquivo_path`,
   sob `storage/app/private/`) — **o documento está lá, não precisa comprar outro.**
2. Rodar `codigoValidador()` contra ele e conferir com o formato medido:
   `https://assinador-web.onr.org.br/docs/JEYHQ-AM7UC-JC75G-9VYYL` (4 grupos, 5 chars).
3. Persistir em `certidao_pedidos.certidao_codigo` no `concluir()`, e mostrar no card —
   hoje o campo existe e fica sempre vazio.
4. **Ler a VALIDADE no mesmo passo.** É o dado que falta para a certidão entrar em
   `certidoes` e no alerta de vencimento. Se estiver só na camada de imagem, aí sim é
   OCR — mas confira o texto primeiro, o validador saiu da camada de texto.

## Fora deste bloqueio

- **7 fontes assíncronas** ainda em relógio corrido — ver a primeira metade deste doc.
- **Saldo do portal ONR: ~R$ 14,88.** Não cobre outro pedido (R$ 76,98).
- **Lote 303 saiu de graça por decisão do dono do produto**: o estorno automático de
  R$ 98,00 da falha da madrugada não foi re-debitado depois da recuperação.

---

# Backlog 3 — o status da consulta mente em quase toda tela

> Aberto em 2026-08-13 pelo dono do produto, olhando o histórico:
> *"o lote 302 não emitiu e diz sucesso; outras que estão em emissão ficam como sucesso
> também. Esse preview do status e o status precisam ser arrumados em todos os lugares."*

## Os dois erros, com caso real

**1. Lote que falhou aparece como concluído com sucesso.**
Lote **302**: `lote.status = concluido`, mas seu único resultado é `status = erro` (a
certidão não foi emitida e o cliente foi estornado). O histórico pinta **"Finalizado"
em verde** — o status do LOTE só diz que o processamento terminou, e ninguém olha o
desfecho dos resultados.

**2. Documento pago e ainda em fila aparece como sucesso.**
A etapa 1 grava `ConsultaResultado.status = sucesso` de propósito: o pedido foi aceito e
cobrado, e é isso que cobrança e estorno leem. Mas para o cliente "Sucesso" significa
"chegou", e o documento não chegou.

## Por que uma correção não bastou

Isto já foi corrigido em **um** lugar — a linha da tabela em `/app/consulta/lote/{id}`
(`ConsultaController:4134`, que consulta `ConsultaResultado::temDocumentoEmEmissao()`).
As outras superfícies recalculam o status por conta própria, cada uma com seu `match`:

| Onde | Arquivo | O que erra hoje |
|---|---|---|
| Histórico de consultas · card e listagem | `ConsultaController::getConsultaLoteStatusMeta()` (~4018) → `consulta/historico.blade.php`, `partials/_historico-recente.blade.php` | Lote `concluido` → "Finalizado" verde, mesmo com todos os resultados em erro (caso 302) |
| Linha do lote (detalhe) | `ConsultaController` (~4134) | ✅ já trata "Em emissão" |
| Histórico do perfil (cliente/participante) | `PerfilConsultaHistoricoService::statusCnpj()` (~296) → `partials/_historico-consultas-perfil.blade.php` | `sucesso` → "Concluída" verde, sem olhar documento em fila |
| Clearance | `ClearanceController::statusMetaLote()` (~3580) | Mesmo padrão (outro domínio; conferir se aplica) |
| ~~Planilha do lote (CSV/XLSX)~~ | removida em 2026-09-29 — export do lote é só PDF | — |

**O defeito de fundo é a duplicação:** cinco `match` para a mesma pergunta. Corrigir um
por um garante que o próximo estado novo (hoje "em emissão"; amanhã outro) volte a
divergir. A entrega é **uma fonte única** que todas consultem.

## Como fazer

1. **Um resolvedor só**, ex. `App\Services\Consultas\StatusConsultaPresenter`, com dois
   métodos: `doResultado(ConsultaResultado): array{label,hex}` e
   `doLote(ConsultaLote): array{label,hex}`. Label + hex saem daí, de mais lugar nenhum.
2. **`doResultado`** já tem a regra pronta para copiar de `ConsultaController:4134`:
   `sucesso` + `temDocumentoEmEmissao()` → **"Em emissão"** `#b45309`. O `status` gravado
   NÃO muda — cobrança e estorno dependem dele.
3. **`doLote`** precisa olhar o desfecho, não só o processamento:
   - algum resultado com documento em fila → **"Em emissão"** `#b45309`;
   - nenhum sucesso e ao menos um erro → **"Falhou"** `#dc2626` (o caso 302);
   - sucessos e erros → **"Concluído com falhas"** `#b45309`;
   - todos sucesso → "Finalizado" `#047857`.
   Cuidado: `getContadoresResultados()` já faz esses COUNT — reusar, não somar de novo.
4. **Trocar as 5 chamadas** pelas do resolvedor, inclusive PDF e XLSX (lá o rótulo é
   texto puro; a cor não se aplica).
5. **Teste por superfície**, não só do resolvedor: um lote como o 302 (tudo erro) e um
   com certidão em fila, verificando o rótulo em cada tela — foi exatamente por não ter
   isso que a correção anterior ficou numa tela só.

## Verificação com dado real

- **Lote 302** — certidão não emitida, cliente estornado. Deve aparecer como falha, não
  como "Finalizado".
- **Lote 303** — hoje concluído com a certidão entregue: deve continuar verde. Antes das
  10h32 de 13/08 ele era o caso "Em emissão".
