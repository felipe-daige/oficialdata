---
status: em-andamento
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, admin, reorganizacao-console]
---

# Console admin — reorganização (2026-08-10)

Status: **entregue** (código + testes + backfill de rótulos rodado em 2026-08-15). Falta validação manual em produção.

> ✅ **Backfill RODADO em 2026-08-15** (estava pendente desde a entrega de 2026-08-10, com CPF, RG
> e matrícula de terceiro dentro da chave). Saída real de produção:
>
> ```
> 113 de 429 movimentação(ões) mudam de rótulo.
> Aplicado: 113 rótulo(s) reescrito(s), 37 tier(s) corrigido(s), fila de triagem com 17 rótulo(s) a classificar.
> ```
>
> Conferência pós-execução: **0 de 429** movimentações e **0 de 17** rótulos ainda casam
> `/\d[\d.\-\/]{4,}/`; o maior rótulo tem 76 chars (teto 80). Dois rótulos colapsaram 3
> ocorrências cada (`convertidos os autos fisicos em eletronicos`, `remetidos os autos para local
> externo`) — a de-duplicação que a mudança prometia. Backup das duas tabelas tirado antes.
>
> **O backfill sozinho não bastava:** a chave ficou limpa, mas `exemplo_texto` continuava
> guardando o texto **cru** (a máscara existia só na view). Sete linhas tinham CPF/RG em repouso.
> Corrigido no mesmo dia: `MovimentacaoRotulo::mascararDocumentos()` virou fonte única e é aplicada
> **na escrita** (`registrarDesconhecido`), com a view reusando o mesmo método como rede para linha
> antiga. As 7 linhas existentes foram mascaradas.
>
> ⚠️ **Resíduo consciente:** o exemplo ainda contém o **nome** da parte quando o tribunal o escreve
> no corpo do ato. Documento tem padrão e some; nome não tem, e apagar por heurística estragaria a
> frase que o operador usa para reconhecer o tipo de ato. O mesmo texto já existe, legitimamente,
> em `processo_movimentacoes.texto`.

## Contexto

O console tinha **13 abas planas** numa faixa rolável, sem hierarquia. Quatro sintomas medidos em
produção antes da mudança:

| Tela | Sintoma medido |
|---|---|
| `/app/admin/certidoes-quarentena` | 18 pendentes, **14 sem PDF anexo** (não acionáveis). Badge vermelho permanente |
| `/app/admin/movimentacao-rotulos` | 17 rótulos, **17 desconhecidos, nenhum repetido** — o rótulo carregava a cauda variável do texto (e CPF/RG de terceiro) |
| `/app/admin/comercial` | **1 parâmetro** (`minimum_deposit`) + 1 override órfão invisível (`ledger_unidade`) |
| `/app/admin` | resumo + 3 cards que só linkavam; nenhuma fila de trabalho |
| `/app/admin/fontes` × `/app/admin/integracoes` | mesma entidade (83 fontes do catálogo × 91 linhas de saúde), dois eixos, duas telas |

## Navegação: 13 abas → 6 grupos + subaba

`resources/views/autenticado/admin/partials/nav.blade.php` passa a ter dois níveis. A view continua
passando `tab` = chave da **folha**; o grupo é derivado. Aliases (`integracoes`, `comercial`)
resolvem para a folha nova.

```
Visão Geral | Usuários | Fontes            | Comercial  | Operação              | Sistema
                         Catálogo e saúde    Planos       Pendências             Armazenamento
                         Consultas pendura.  Kits         Certidões por e-mail   Auditoria
                                             Parâmetros   Rótulos processuais
```

Badge: **vermelho** só para fila bloqueante (dinheiro retido, documento pago sem dono, prazo
vencido); **âmbar** para o resto. Fonte única da contagem: `FilaOperacionalService` — badge e tela
lendo de lugares diferentes é como um "18" sobrevive a uma fila vazia.

## Fontes: as duas telas viram uma

`AdminFontesController` passou a montar a **união** catálogo × `integracao_statuses`, agrupada por
família, problema primeiro. Uma linha por fonte responde de uma vez: está publicada? por quanto? a
origem responde? quem decidiu isso?

- **Um `<form>` por fonte** com os dois eixos (preço, publicação, status, mensagem, pin, limiares).
  HTML não aceita form aninhado e a linha já carrega o form de preço — por isso "devolver ao
  automático" é um **segundo submit** (`name="acao"`), não um form próprio.
- O POST em lote (`/app/admin/fontes` com `precos[]`/`ativos[]`) foi substituído por
  `POST /app/admin/fontes/{chave}`. Salvar 83 fontes de uma vez transformava qualquer engano em
  incidente de catálogo.
- `GET /app/admin/integracoes` → **301** para `/app/admin/fontes` (estava linkado em e-mail de
  alerta e em bookmark). As escritas (`PUT`/`POST`) continuam no endereço antigo.
- A regra do breaker saiu do controller para `App\Services\Admin\IntegracaoStatusEditor` — duas
  telas escrevendo a mesma linha com a regra copiada iam divergir.

### Desencontros que a tela agora mostra

Não apareciam em lugar nenhum antes:

- **fonte no catálogo sem linha de saúde** → invisível ao breaker (hoje: 0);
- **linha de saúde sem catálogo** → monitorada mas não vendável por aqui (hoje: 8 — 4 de plataforma
  e `jucesp_ficha`, `certidao_tjsp`, `certidao_tjsc`, `trt_processos`);
- **publicada com a origem fora** (hoje: 3 — `protestos`, `falencias`, `certidao_tjrj`, todas
  pausadas por env). ⚠️ Isto **não é venda quebrada**: `FonteRegistry::indisponivel` barra a
  execução e o alvo recebe INDISPONÍVEL sem cobrança. Custa conversão, não dinheiro — por isso
  âmbar.

### Pausa por env é read-only (armadilha corrigida em 2026-08-10)

A pausa de `CONSULTAS_FONTES_PAUSADAS` é **overlay em memória** (`aplicarPausaPorEnv`): a linha do
banco pode estar `operacional`. A primeira versão da tela renderizava esse valor num `<select>`
editável — e salvar gravava `fora` com `origem = manual`. Como **linha fechada à mão nunca é
reaberta pelo automático** (`IntegracaoStatus::aceitaEscritaAutomatica`), a fonte ficaria morta mesmo
depois de sair do `.env`, sem ninguém saber por quê.

Hoje: nesse estado o bloco de disponibilidade é **texto, não formulário**; o botão "devolver ao
controle automático" some (ele não desfaz uma pausa que vem do `.env`); e `salvar()` ignora os campos
de saúde e recusa `acao=automatizar` com explicação — defesa do lado do servidor, não só da tela.
Preço e publicação continuam editáveis.

### Layout do expansível

Sete campos numa faixa só não diziam que preço e breaker são decisões diferentes. Agora são dois
`<fieldset>` rotulados — **"O que vendemos"** × **"A origem responde?"** — com um aviso único no topo
(antes o banner de diagnóstico e o "Evidência:" empilhavam dizendo quase a mesma coisa). "Fixar
(min)" virou "Congelar por (min)"; sem campo editável, o botão Salvar nem aparece.

## Visão Geral vira cockpit

A seção "Operação agora" (3 cards que linkavam) virou **"Precisa de você agora"**: uma linha por
fila, na ordem do custo de deixar parado, com contagem e link. Fila zerada **continua na lista**, em
verde — sumir quando zera esconde a informação de que ela foi checada.

Fonte: `App\Services\Admin\FilaOperacionalService`.

## Quarentena de certidões: só o acionável

A dor é real e específica: certidão de TRF/CJF chega **só por e-mail**, horas depois do pedido pago;
sem casamento, o PDF morre na caixa. O que estava errado era o **critério de entrada**.

- **Sem PDF anexo não vira fila.** `CertidaoEmailIngestor::quarentenar` grava a linha já resolvida
  com `MOTIVO_SEM_ANEXO` — a evidência de que o e-mail chegou continua auditável, mas fora da fila
  e fora do badge. Aviso intermediário do tribunal ("Pedido de Certidão Aceito") e marketing de
  terceiro deixam de virar trabalho.
- `scopeAcionaveis()` (`resolvido_em` nulo **e** `anexo_path` presente) cobre as linhas legadas sem
  tocar em dado de produção; a tela lista as antigas num bloco colapsado com "Arquivar todos".
- Assunto passa a ser decodificado (`assunto_legivel`): o IMAP entrega
  `=?utf-8?Q?Certid=C3=A3o?=` e a tela mostrava isso cru.
- Sem pedido aberto `entrega=email`, a tela **diz isso** em vez de oferecer um select vazio.

**Efeito medido:** fila 18 → **4**, e os 4 são PDFs reais do CJF (`Certidão Unificada da Justiça
Federal`) que estavam enterrados sob 14 itens de ruído.

## Rótulos de movimentação: convergência e PII

O rótulo é a chave entre movimentação, seed e override do admin. A normalização não cortava a cauda
variável, então cada movimentação gerava um rótulo inédito — classificar uma linha não classificava
nenhuma outra — e o rótulo carregava dado pessoal:

```
homologado o calculo homologo o calculo retro, em relacao ao sentenciado <nome>, cpf: <cpf>, mtr: …
remetidos os autos para local externo tipo de local de destino: digitalizacao empresa terceirizada…
```

`ClassificadorMovimentacao::rotulo()` ganhou os separadores medidos no corpus, uma rede de segurança
que **trunca na primeira sequência longa de dígitos** (sempre identificador, nunca tipo de ato),
corte em palavra inteira e teto de 80 chars (nenhum padrão do seed passa de 57 — o casamento é por
prefixo, então nada é perdido). O exemplo exibido na tela também sai mascarado.

Depois: `homologado o calculo` · `remetidos os autos para local externo` (colapsa 3 ocorrências).

**Backfill obrigatório** — sem ele os rótulos gravados viram chaves mortas:

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan movimentacao:renormalizar-rotulos          # simula
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan movimentacao:renormalizar-rotulos --force  # aplica
```

O comando re-chaveia os overrides de triagem (a decisão do admin continua valendo), apaga a fila de
desconhecidos (é derivada) e reclassifica o histórico com a fila limpa.

## Comercial

`Comercial` virou grupo (Planos · Kits · Parâmetros) — a tela de 1 parâmetro deixa de ser aba de
primeiro nível. `ComercialParametroService` ganhou `orfaos()`/`removerOrfao()`: override cuja chave
saiu do código não aparecia em tela nem afetava nada, o que é pior que um valor errado — ninguém
sabe que está lá. Hoje: 1 (`ledger_unidade`).

## Pendências

- [ ] Rodar `movimentacao:renormalizar-rotulos --force` em produção.
- [ ] Revisar os 4 PDFs do CJF na quarentena (pedidos podem ter expirado antes do e-mail chegar) e
      arquivar os 14 legados sem anexo.
- [ ] Decidir `protestos` / `falencias` / `certidao_tjrj`: reabrir na origem ou despublicar.
- [ ] Remover o override órfão `ledger_unidade`.
- [ ] Conferir por que `jucesp_ficha`, `certidao_tjsp`, `certidao_tjsc` e `trt_processos` têm saúde
      mas não estão em `advocacia.grupos`.
