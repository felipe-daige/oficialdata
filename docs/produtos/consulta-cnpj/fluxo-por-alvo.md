---
status: em-andamento
atualizado: 2026-09-25
owner: OficialData
tags: [produtos, consulta-cnpj, ux, piloto]
---

# Consulta pelo alvo — etapa 1 "Quem você vai consultar?"

Nova entrada da consulta avulsa: **alvo primeiro, consultas depois**. Hoje `/app/consultas` abre
pelo catálogo (fontes → alvos → revisão). O piloto inverte a ordem numa **rota nova**, fechada para
admin, sem tocar no fluxo atual.

## Por que (medido em 2026-09-25, lotes de tela, sem o user 1 e sem o admin 562)

| Medida | Valor |
|---|---|
| Lotes com 1 alvo | 78 de 96 (81%) |
| Lotes com 1 fonte | 36 de 79 (46%) |
| Execuções `nao_aplicavel` | 42 de 780 (5%), 19 lotes, 6 contas |
| …delas por dado ou cobertura do ALVO | 36 (município/UF ausente, data de abertura, cidade fora do provedor, RG) |

Com o alvo conhecido antes, a etapa 2 filtra o catálogo e pede o dado que falta no cartão, em vez
de o cliente descobrir no resultado. O carrinho não é persistido: abandono na etapa 2 **não é
mensurável** hoje.

## Escopo desta entrega (piloto F1)

- Rota `GET /app/consultas/alvos`, gate `App\Support\ConsultaPorAlvo::liberada()`:
  `config('consulta_alvo.publico')` (`CONSULTA_ALVO_PUBLICO`, default `false`) **ou** ator admin.
  Mesmo desenho de `App\Support\BuscaBens` — lê o **ator**, nunca o dono da conta.
  Quem não passa é redirecionado para `/app/consultas`.
- Tela da etapa 1: campo único (CNPJ/CPF/nome), colar lista, carteira (**pedem atenção** ·
  clientes · participantes · grupos) e a **Relação de alvos**.
- **"Pedem atenção" é segmento da carteira, não painel de cards.** Cada alvo aparece com o motivo
  escrito embaixo do nome ("CNDT saiu positiva em 02/09/2026", "CND Federal vence em 3 dias"),
  do mais urgente ao nunca consultado. A primeira versão eram 3 cards com número e "Adicionar os
  N": o usuário punha na relação quem não via, por um motivo que não sabia. Não voltar aos cards.
  Apontamento traz também o que "positiva" quer dizer naquela certidão
  (`AtalhosCarteira::significadoPositiva`) e "Ver o resultado" (lote, em aba nova para não perder
  a relação). Nos segmentos Clientes/Participantes o selo de risco vem com `alerta_motivo_curto`
  escrito embaixo do nome — no celular não existe hover.
- **Handoff**: "Escolher consultas" leva para `/app/consultas?alvo=cliente:1,participante:2`, que o
  fluxo atual já aceita (máx. 50 refs, ownership conferido). Cobrança, motor e lote seguem o
  caminho de hoje — o piloto não cria endpoint que cobra.
- Endpoints novos, **somente leitura e sem custo**: `GET /app/consultas/alvos/atalhos` e
  `POST /app/consultas/alvos/previa` (ficha pública grátis, `FichaCadastralPublica`).
- Reaproveitados sem alteração: `nova.alvo.resolver`, `nova.alvo.resolver-lote`,
  `nova.participantes`, `nova.clientes`, `nova.participantes.grupo`.

Fora do escopo (F2+): etapa 2 com catálogo filtrado por `aplicavelPara()`, etapa 3 nova, relatório
na etapa 2, planilha `.xlsx` (o modo aparece como "em breve").

## Virada

1. ~~Piloto: só admin (flag desligada).~~
2. ✅ **Aberto em 2026-09-30:** `CONSULTA_ALVO_PUBLICO=true` no `.env` + `config:cache` + `queue:restart`.
   **As entradas seguem a MESMA flag** (`ConsultaPorAlvo::entrada()`): item "Consulta" da sidebar e
   "Nova consulta" do Ctrl+K levam a `/app/consultas/alvos`; o Ctrl+K ganha "Catálogo de consultas"
   (`/app/consultas`, que também nomeia a etapa de fontes na trilha do topo). **Voltar = `false` +
   `config:cache`** — sidebar e Ctrl+K voltam sozinhos para `/app/consultas`, sem deploy.
3. ✅ **2026-09-30:** `/app/consultas` SEM parâmetro redireciona para `/app/consultas/alvos` (mesma
   flag; `fontesIndex`). Saíram `nova.blade.php` e `ConsultaController::index` (legado sem rota).
4. ✅ **2026-09-30 — Fase A:** toda entrada na tela antiga (inclusive os ~15 atalhos com
   `?clientes=`/`?documento=`/`?fonte=`) é traduzida para o fluxo novo num ponto só. Fase B (tirar
   o código do modo antigo, depois de migrar o Contratar monitoramento) pendente. Detalhe:
   [virada da tela antiga](virada-tela-antiga.md).

## Desenho

Protótipo aprovado em 2026-09-25 (artifact "Consulta · etapa Alvos"). Relação de alvos no
idioma do DANFE (canhoto com picote, numeração 01, 02…), prévia da
ficha ao digitar um CNPJ completo. Celular: a relação vira barra grudada no rodapé (`position:
sticky`, não `fixed`: entre 768 e 1000px o rail da sidebar ocupa o canto esquerdo e uma barra
`fixed` passaria por cima dele).

## Onde está no código

- `app/Support/ConsultaPorAlvo.php` — gate do piloto (flag ou ator admin).
- `config/consulta_alvo.php` — `publico` (`CONSULTA_ALVO_PUBLICO`).
- `app/Http/Controllers/Dashboard/ConsultaAlvosController.php` — tela, atalhos e prévia.
- `app/Services/Consultas/AtalhosCarteira.php` — "quem pede atenção" (vencendo, com apontamento,
  clientes ativos nunca consultados). `atencao` é a lista que a tela mostra: um item por alvo, com
  os motivos (fonte + data), ordenada por urgência. `nomes`: nome e documento de cada ref. Fonte de
  `FonteSemVeredito` fica de fora — "Positiva" nela é "encontrei" (parcela do SIGEF, marca do INPI).
- `resources/views/autenticado/consulta/alvos.blade.php` — tela da etapa 1.
- `public/js/consulta-alvos.js` e `public/css/consulta-alvos.css` — comportamento e estilo próprios
  (sem classe Tailwind nova, sem build).
- `tests/Feature/Consulta/ConsultaPorAlvoTest.php` — gate, atalhos, prévia, tela e o handoff para
  `/app/consultas?alvo=…` (alvo de outra conta é descartado).

## Roteiro de validação (admin)

Feito à mão, logado com a conta admin em produção. Os passos 7 e 8 executam consulta de verdade
(o 8 cobra saldo): só rodar com o dono da conta de acordo.

1. Abrir `/app/consultas/alvos`. O segmento "Pedem atenção" mostra a contagem real; aberto, cada
   linha diz qual certidão vence ou saiu positiva, e quando.
2. Digitar um CNPJ que já está na carteira. A prévia mostra "Já está na sua carteira". Adicionar:
   ele entra na relação como 01.
3. Digitar um CNPJ que não está na carteira. A prévia traz a ficha da Receita. Adicionar: ele vira
   **cliente sozinho**, com razão social e endereço da Receita, e entra na relação (desde 2026-10-06).
   CPF fora da carteira ainda abre "Como guardar", porque pede a finalidade (LGPD).
4. Colar uma lista com CNPJs fora da carteira: eles são guardados como cliente sozinhos, em lotes de
   20 em série ("Guardando… N de M"), e a lista é reconferida. Depois, colar 5 documentos, sendo 1
   repetido e 1 com dígito verificador errado. As contagens batem:
   aparece "1 repetido, contado uma vez" (contado na tela, porque o servidor descarta a repetição
   sem avisar) e "1 inválido", com o motivo na lista abaixo. "Adicionar N" põe só os válidos na
   relação e, se sobrou alguém fora dela, os números são recontados na hora.
5. Marcar 1 grupo da carteira. A relação mostra "Grupo · N".
6. Clicar em "Escolher consultas". A página vai para `/app/consultas?alvo=…` e abre na etapa 1
   (catálogo), porque o link não leva consulta nenhuma. Os alvos já estão carregados: a trilha
   mostra "N alvos" no passo 2. Escolher uma consulta e avançar: no passo 2 os alvos da relação
   aparecem marcados.
7. Escolher só `cadastro` (R$ 0) e executar. O lote sai igual a um lote do fluxo atual: em
   `consulta_lotes`, `origem` nulo e `creditos_cobrados = 0`.
8. Repetir os passos 6 e 7 com uma fonte paga barata em 1 alvo. Conferir `creditos_cobrados` do
   lote e o saldo da conta.
9. Entrar com uma conta que não é admin e abrir `/app/consultas/alvos`: deve voltar para
   `/app/consultas`.

## Log

- 2026-09-25 — Piloto F1 no ar só para admin: gate, rota, atalhos, prévia e tela da etapa 1. Validação manual pendente (roteiro acima).
- 2026-09-25 — Ajustes da revisão final: roteiro corrigido (passos 4 e 6), nomes nos atalhos, contagem de grupo, clientes inativos fora dos atalhos.
- 2026-09-25 — Sugestões enquanto digita: a partir de 2 letras ou 4 dígitos o campo lista os alvos da carteira (trecho do documento casa em qualquer posição), com destaque, ↑/↓, Enter e Esc. CPF completo procura na carteira antes de oferecer guardar.
- 2026-09-25 — Atalhos viram o segmento "Pedem atenção" da carteira, alvo a alvo com o motivo escrito (feedback: os cards marcavam gente sem dizer o que tinha). Fonte sem veredito (SIGEF, INPI…) deixou de contar como apontamento.
- 2026-09-25 — Alerta explicado: apontamento diz o que a certidão positiva significa e linka o resultado; selo de risco da carteira ganha o motivo por escrito (feedback: no celular não orientava).
- 2026-09-25 — "Risco Não Conclusivo" virou "Consulta incompleta" em todo o sistema, com a frase do que falta consultar sob o nome (cinza, não vermelho). Regra real é CND Federal + mais 1 certidão; textos que diziam "+2" corrigidos.

## Tour guiado e chips trancados (2026-09-30)

- [x] Tour guiado das duas etapas, para a virada: abre sozinho na 1ª visita do ator e pelo `?` da topbar ([tour guiado](../../plataforma/tour-guiado.md)).
- [x] Chips **Telefone** e **Placa** visíveis para todos, trancados (cadeado, `aria-disabled`, aviso com link do suporte) para a conta sem `titular_telefone` / `confirmacao_veicular` liberadas (`FonteSensivel`). Imóvel segue aberto (o depósito do RI Digital continua cobrado na etapa de fontes). É UX: catálogo e `/executar` seguem recusando.

- 2026-09-30 — Tour guiado (10 passos) e chips de telefone/placa trancados por conta; 36 testes do piloto verdes.
- 2026-09-30 — Virada: fluxo por alvo aberto a todos; sidebar e Ctrl+K apontam para ele pela própria flag. `app-test` fixa `CONSULTA_ALVO_PUBLICO=false` no compose (vale na próxima recriação). Roteiro de validação com consulta paga (passos 7 e 8) ainda não executado.
- 2026-10-06 — **CNPJ fora da carteira vira cliente sozinho** (pedido do Felipe: a tela pedia "adicionar à carteira" documento a documento, na busca e na lista colada). `App\Actions\Consultas\GuardarCnpjsNaCarteira` + `POST /app/consultas/alvos/carteira` (`throttle:60,1`): ficha pública da Receita (`FichaCadastralPublica::respostasDeMuitas`, minhareceita com cache de 12 h), teto do plano pelo `firstOrCreateClienteComCap`, ficha aplicada pelo `AtualizarFichaCadastralService`. Lotes de 20 por chamada, o front manda em série com progresso. Sem ficha não cria (`indisponivel`/`inexistente`, nunca cliente anônimo); no teto volta `limite`; quem já está na carteira volta como está. CPF continua no formulário (finalidade, LGPD). Validado com a Receita real em transação desfeita (5 documentos, 0,4 s). Testes: `tests/Feature/Consulta/GuardarCnpjsNaCarteiraTest.php` (10).
