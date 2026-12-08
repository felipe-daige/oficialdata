---
status: concluido
atualizado: 2026-12-08
owner: Felipe / Claude
tags: [consultas, planos, cota, franquia, preco, cartorio]
---

# Cota diária de consultas

Decisão do Felipe em 08/12/2026: a escada troca a cota mensal de fontes "ordinárias" por uma cota de
consultas **por dia**, com excedente fixo. Tudo atrás da flag `planos.cota_diaria.ativa`
(env `PLANOS_COTA_DIARIA`, padrão `false`): desligada, a escada mensal de 14/10/2026 segue intacta,
inclusive os textos. **Ligada em produção em 08/12/2026.** A suíte trava a flag desligada
(`phpunit.xml`); teste que a quer liga por `config()`.

## Grade

| Plano | Preço | Consultas por dia | Cartório sem taxa por dia | Taxa de cartório fora da cota (prévia / matrícula / inteiro teor) |
|---|---|---|---|---|
| Essencial | R$ 49 | 10 | 0 | 6 / 8 / 10 |
| Profissional | R$ 109 | 25 | 0 | 4 / 5 / 7 |
| Escritório | R$ 297 | 75 | 3 | 2,90 / 3,90 / 4,90 |
| Comercial (`corporativo`) | **R$ 599** (era 899) | 175 | 8 | 1,90 / 1,90 / 2,90 (cadeia 4,90) |

Gratuito sem cota (avulso de sempre). Empresarial sai da tabela: card "Sob consulta". Acordo
personalizado e Parceiro seguem na cota **mensal** do acordo. Trial manual do Comercial ganha os 175
por dia. Planos Investigação: fora desta rodada.

## Contrato

- **Capabilities** (seeder, só com a flag): `consultas_inclusas_dia`, `cartorio_inclusos_dia`,
  `excedente_cota` (0,50). `margem_avulsa` continua gravada: relatórios e Ficha a leem; a consulta a
  ignora. Fonte: `config('planos.cota_diaria')` e `EscadaPlanos::oferta()`.
- **Janela**: o dia de São Paulo (`FranquiaCota::inicioDoDia()`, meia-noite SP em UTC). Eixo
  `consultas` usa o dia quando há `consultas_inclusas_dia`; eixo novo `cartorio`
  (`EixoFranquia::CARTORIO`) cobre prévia, matrícula e inteiro teor, nunca a cadeia dominial.
- **Fora da cota** (`CatalogoFontesAvulsas`, modo de regra `cota_diaria`): consulta da cota sai a
  R$ 0,50 na tela, nunca acima do preço do Gratuito da fonte; fonte sensível guarda o piso de R$ 1;
  busca processual de preço único conta como UMA consulta (`max(0,50, piso de custo)`). Revenda e o
  resto saem pelo preço do Gratuito, sem desconto de plano. Pela API vale o canal de sempre.
- **Localização fica fora da cota** (`planos.fontes_localizacao`): 10 por dia dariam 300 por mês no
  plano de R$ 49, acima do Investigação Ilimitado e do teto da ponte.
- **Cartório**: dentro da cota diária de cartório, `PrecoOnr::taxaNaCota()` = 0 (só o emolumento);
  fora dela, a taxa do degrau (`EscadaPlanos::taxasPorDegrau()`, que acrescenta o degrau do
  Comercial). A faixa de volume do cartório vale só pela API: na tela o desconto é o plano.
- **Medidor**: `FranquiaConsumo::paraUsuario()` conta o dia e traz o eixo `cartorio`, o mesmo número
  da cobrança.
- **Contas de mês** (economia do plano, valor da unidade): `EscadaPlanos::cotaMensalEquivalente()` =
  dia × 30, um teto.
- **Vitrine**: `MatrizPlanos` (card, matriz, resumo), `HomeAoVivo`, páginas de preço, dúvidas, llms,
  tela de planos, catálogo ("Na cota" / "À parte"), modal de processos e proposta em PDF. Com a flag,
  nenhum texto ao cliente fala em "ordinária" ou "extraordinária".
- **Vigia**: `planos:vigiar-cota-diaria`, 23:50 SP. Avisa o admin (e-mail e Telegram) quando a conta
  passa de 50 consultas em fontes pagas (custo > R$ 0,01) no dia, ou bate a cota cheia 5 dias
  seguidos (`planos.cota_diaria.alarme`). Só avisa.

## Ligar em produção

1. `PLANOS_COTA_DIARIA=true` no `.env` (cuidado com dono e permissão do arquivo).
2. `config:cache` como `www-data` em app, worker e scheduler, e logo depois `queue:restart` com
   conferência de PID nos workers (inclusive `worker-api` e `worker-assistente-*`).
3. `php artisan db:seed --class=SubscriptionPlanSeeder --force`: grava as capabilities e o preço de
   R$ 599 do Comercial.
4. Conferir `/precos`, a home e `/app/planos` em claro e escuro.

Assinante do Comercial a R$ 899 continua pagando o que contratou até alguém migrar a assinatura no
Asaas; o seeder muda o preço da tabela, não a cobrança recorrente. Na virada (08/12/2026) não havia
nenhum: só o Escritório da conta 542 e o Comercial da conta 1, os dois fora do Asaas.

## Pendências

- [x] Ligar a flag (08/12/2026, pedido do Felipe).
- [ ] Seção Brasil Salomão da proposta em PDF: a comparação "Escritório Especial 150 por mês x
      Escritório" perde sentido com 75 por dia.
- [ ] Empresarial (480 por mês) e Parceiro (480 por mês, R$ 699) ficam abaixo do Comercial de
      R$ 599 com 175 por dia: rever a oferta.
- [ ] Planos Investigação na mesma lógica (rodada seguinte).

## Log

- 08/12/2026: implementado atrás da flag (PR #295), desligado.
- 08/12/2026: merge, deploy e flag ligada; seeder gravou 10/25/75/175 e o Comercial a R$ 599.
  Vigia `planos:vigiar-cota-diaria` agendado às 23:50. Backup do `.env` e dos planos em `/root`.
