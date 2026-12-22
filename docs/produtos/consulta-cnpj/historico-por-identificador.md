---
status: em-andamento
atualizado: 2026-12-22
owner: Felipe + Claude
tags: [produtos, consulta-cnpj, fluxo-por-alvo, historico]
---

# Histórico por identificador — "Você já consultou"

## Lista de matrículas nos modais — 17/10/2026

- [x] `GET /app/consultas/alvos/matriculas?termo=&pagina=1` (`ConsultaEspecificaController::matriculas`, `MatriculasDaConta`) é uma operação tipada de leitura local, distinta da busca exata dos outros identificadores. Aceita termo vazio e prefixo normalizado de número/CNM (até 40 caracteres), prioriza igualdade e devolve até 10 itens por bloco e sinalizadores `mais_consultadas`/`mais_encontradas`. Não consulta provedor nem dispara orçamento, descoberta ou emissão.
- `consultadas`: parâmetros efetivamente guardados no contexto de resultados com fontes de matrícula, no mesmo recorte de lote/retenção do histórico. `encontradas`: imóveis com `detalhes.matricula` em `bens_encontrados`, escopo do dono, retenção do bem e, quando ligado a lote, retenção/visibilidade desse lote. O middleware resolve ator/dono e permissões do módulo; leitura não habilita execução para membros de leitura.
- Identidade: número normalizado + ordinal do cartório + município/UF. Registros incompletos conservam o ID e não são fundidos por número. Coincidência completa prefere Já consultadas, marca `tambem_encontrada` e recupera associação válida do bem quando o cadastro da consulta foi excluído. Ordinal desconhecido permanece pendente; não se adivinha cartório.
- Cada item devolve referência autorizada, dados conhecidos, origem, data, associação ainda pertencente à conta e ações disponíveis. Referência local não é credencial: o pedido aceita os dados editáveis de um imóvel e revalida o alvo por `user_id`; execução relê os gates. Não se recebe ID de documento para contornar a rota privada.
- `estado` distingue disponível, ausente, excluído e em emissão. `documento_url` só existe para arquivo local acessível da conta, sem exclusão/emissão; usa `app.consulta.comprovante`. `ver_url` abre resultado existente sem executar. Bem descoberto não recebe documento por inferência e não prova titularidade.
- Na etapa Alvos, os cartões abrem os novos modais. Matrícula exige escolha de serviço antes de revelar a lista; seleção de histórico preserva o serviço escolhido. Os deep links antigos da etapa Fontes continuam compatíveis. Os contratos exatos de `buscar()` e `encontrados()` abaixo permanecem vigentes para a busca geral.

Log: 17/10/2026 — Lista paginada e modais integrados; isolamento de conta/membro/ator, retenção, identidade incompleta, prefixo/CNM, documentos e recuperação de envio verificados em banco exclusivo e Chromium com transporte interceptado. [Entrega e limites](fluxo-por-alvo.md#implementação-dos-modais--17102026). Sem chamada paga.

Pacote C da rodada de 2026-10-02 (A: nome da PF + UF + spinner · B: atalho direto · C: este ·
D: titular automático). Contexto do fluxo: [`fluxo-por-alvo.md`](fluxo-por-alvo.md).

## Problema

A busca da etapa Alvos (`/app/consultas/alvos`) acha CPF e CNPJ na carteira, mas não acha o que
foi consultado POR OUTRO IDENTIFICADOR. A Lucia pesquisou a matrícula 8990 em dois cartórios
(lotes 789 e 810) e, para repetir ou rever, precisava lembrar a data e garimpar o histórico. O
mesmo vale para telefone, e-mail e placa.

## Decisões

- **Escopo (a): só o que o usuário CONSULTOU** — o identificador que ele digitou numa consulta.
  O que as consultas DESCOBRIRAM (`bens_encontrados`, telefones da investigação) fica para depois,
  como bloco separado ("Encontrado em consultas"), para não misturar "eu pesquisei" com "apareceu
  num resultado". Decisão do Felipe, 2026-10-06.
- **Sem tabela nova.** A busca lê `consulta_resultados.resultado_dados->'_alvo_contexto'` (jsonb),
  onde o motor já grava os parâmetros de cada alvo. Medido em 2026-10-06: 529 resultados no banco
  todo — 5 com matrícula, 14 telefone, 4 e-mail, 8 placa. Índice de expressão só quando o volume
  pedir (e então editando a migration existente + delta manual, regra do projeto).
- **Mesmo escopo e retenção do histórico.** Lotes do `user_id` dono da conta, dentro de
  `EntitlementService::retencaoMeses()` — a busca nunca mostra o que o histórico esconde
  (`ConsultaController::consultaCnpjLotesQuery`).
- **Repetir passa pela confirmação.** "Consultar de novo" usa o atalho do pacote B: dados
  preenchidos, confirmação com preço, nada cobrado sem o clique.

## Classificação do termo digitado

Função pura, espelhada no JS (rótulo do bloco) e no PHP (autoridade da busca):

| Termo | Tipo | Chave em `_alvo_contexto` | Normalização |
|---|---|---|---|
| contém `@` | e-mail | `email` | minúsculas, trim |
| `^[A-Z]{3}-?\d[A-Z0-9]\d{2}$` (case-insensitive) | placa | `placa` | maiúsculas, sem `-`/espaço |
| 10–11 dígitos (com ou sem `55`) | telefone | `telefone` | só dígitos, sem DDI `55` |
| 1–9 dígitos, ou alfanumérico curto (`[A-Za-z0-9./-]{1,20}`) sem ser placa | matrícula | `imovel_matricula` | trim; comparação sem pontos/traços |

- Igualdade EXATA após normalização: "8990" casa 8990, nunca 89901 nem 18990.
- 11 dígitos são telefone E CPF ao mesmo tempo: o bloco "Você já consultou" aparece junto das
  sugestões de carteira de hoje, sem substituí-las.
- Termo vazio ou só com letras (nome) não dispara esta busca.

## Servidor

`GET /app/consultas/alvos/ja-consultados?termo=…` → `ConsultaAlvosController::jaConsultados`,
mesma guarda de acesso das outras rotas da etapa Alvos. Rota nova exige `route:cache`.
A busca pelo e-mail de Outros Alvos usa o endereço inteiro, até 254 caracteres. Acima desse
limite a resposta vem vazia para evitar coincidências com outro endereço. Os demais termos
mantêm o limite de 80 caracteres.

Serviço `App\Services\Consultas\HistoricoPorIdentificador`:

1. Classifica o termo (tabela acima). Sem tipo → `[]`.
2. Consulta `consulta_resultados` dos lotes visíveis no histórico (mesmo recorte de
   `consultaCnpjLotesQuery`: `user_id` do dono, `deConsulta()`, sem lote da empresa própria, dentro
   da retenção), com a chave do tipo igual ao termo normalizado **e o bloco da fonte presente no
   resultado**:

   | Tipo | Fontes que contam |
   |---|---|
   | matrícula | `registradores_matricula`, `registradores_certidao` |
   | telefone | `titular_telefone` |
   | e-mail | `titular_email` |
   | placa | `confirmacao_veicular` |

   🔴 O filtro por fonte não é enfeite: `_alvo_contexto` também guarda o telefone e o e-mail DA
   PESSOA (dados PF do alvo), e sem ele o bloco diria "você consultou este telefone" de uma
   certidão qualquer. Medido em 2026-10-06 numa linha com telefone + placa + e-mail juntos.
3. Agrupa por (tipo, identificador, cartório, município, UF) — a mesma matrícula em dois
   cartórios são dois imóveis. Mantém o lote mais recente de cada grupo.
4. Até 5 grupos, do mais recente para o mais antigo.

Resposta por grupo:

```json
{
  "tipo": "matricula",
  "identificador": "8990",
  "rotulo": "Matrícula 8990 · 1º RI · Fartura/SP",
  "fonte": "registradores_matricula",
  "fonte_nome": "Visualização de matrícula",
  "consultado_em": "2026-09-30",
  "lote_id": 810,
  "alvo_ref": "cliente:630",
  "alvo_nome": "Lucia Devecchi",
  "dados": { "imovel_matricula": "8990", "imovel_cartorio": "1", "imovel_municipio": "PIRAJU", "imovel_uf": "SP" }
}
```

- `dados` traz só campos da lista fechada `CAMPOS_RASCUNHO` (imóvel/lugar/registro), nunca dado
  pessoal (nascimento, mãe, RG) — mesma decisão LGPD do rascunho da etapa 2.
- `alvo_ref` sai `null` quando o cadastro foi excluído (`participante_id`/`cliente_id` nulos);
  a tela cai na empresa própria, como o atalho já faz.
- Para telefone/e-mail/placa, `dados` é só o próprio identificador.

## Tela (etapa Alvos)

Dentro do painel de sugestões, ACIMA das linhas de cliente/participante, um bloco
**"Você já consultou"** quando a resposta não vier vazia:

```
Você já consultou
Matrícula 8990 · 1º RI · Piraju/SP          30/09 · Lucia Devecchi
   [Ver resultado]   [Consultar de novo]
Matrícula 8990 · 1º RI · Fartura/SP         28/09 · Lucia Devecchi
   [Ver resultado]   [Consultar de novo]
```

- **Ver resultado** → `/app/consulta/lote/{id}` (SPA, `data-link`).
- **Consultar de novo** → grava `:entrada` (`ref`, `campo`, `fonte`, `valor`) e `:dados`
  (`{ ref: dados }`) no `sessionStorage` com as chaves que a etapa 2 já lê, e navega para
  `/app/consultas?fluxo=alvos&alvo=<ref>`. O pacote B abre os dados que faltarem e a confirmação.
- A busca roda em paralelo às duas de carteira, com o mesmo `previaSeq` (resposta velha não
  pinta) e debounce já existente. Falha ou 4xx: o bloco não aparece, as sugestões de carteira
  seguem normais.
- Botões com alvo de toque ≥ 44px, texto ≥ 14px (público leigo e mais velho).

## Encontrado em consultas (2026-10-08)

Segundo bloco, abaixo de "Você já consultou": o que uma consulta DESCOBRIU sem o usuário ter
digitado. Decisão do Felipe (2026-10-08): entram **matrículas, placas, telefones/e-mails e
empresas**; cada linha tem **Ver** + **Consultar** (com confirmação de preço antes de cobrar).

Mesma rota (`ja-consultados`), chave nova `encontrados` na resposta —
`HistoricoPorIdentificador::encontrados()`:

| Termo | Onde procura | Ver | Consultar |
|---|---|---|---|
| matrícula | `bens_encontrados` com matrícula (`detalhes.matricula`, exata) | ficha de bens do alvo | link da oferta `registradores_matricula` de `OfertasPatrimonio::paraBem` (o mesmo do canvas; cartório resolvido) |
| placa | `bens_encontrados` veículo (placa normalizada) | ficha de bens | oferta `confirmacao_veicular` (some quando já confirmada) |
| CNPJ (14 dígitos válidos) | `bens_encontrados` empresa | ficha de bens | — (a sugestão de carteira logo abaixo já cadastra/consulta o CNPJ) |
| telefone / e-mail | `investigativa_cpf.telefones[].numero` / `.emails[]` dos lotes visíveis | resultado do lote | busca reversa (`titular_telefone`/`titular_email`) com a pessoa da ficha como alvo, pelo atalho do "Consultar de novo" |

- Fontes que são o próprio "consultado" (ex.: placa vinda de `confirmacao_veicular`) ficam fora,
  para não repetir a linha do bloco de cima.
- Escopo da conta (`user_id`) e retenção do plano (`consultado_em` do bem; lote para contatos).
- Uma linha por (identificador, cartório, alvo); até 5. Medido em prod: 17 ms.
- Visual conferido em harness com o CSS real (`consulta-alvos.css` + build), claro/escuro, 1280 e
  390 px: sem rolagem horizontal, botões ≥ 44 px. Falta a conferência na página viva.

## Fora de escopo

- Nós do grafo da investigação que não viram `bens_encontrados` nem ficha investigativa.
- Busca por SQL/CAR/CIB/NIRF (1 linha medida no banco todo).
- Titular automático de telefone/e-mail — é o pacote D.

## Testes

- `HistoricoPorIdentificadorTest` (unit/feature):
  - classifica e-mail, placa (Mercosul e antiga), telefone com e sem `55`, matrícula;
  - acha a 8990 e não a 89901;
  - agrupa mesma matrícula em cartórios diferentes em dois grupos;
  - não devolve lote de outra conta nem lote fora da retenção do plano;
  - `dados` não carrega campo pessoal;
  - `alvo_ref` nulo quando o cadastro foi excluído.
- Rota: guarda de acesso igual às da etapa Alvos; termo sem tipo → `[]`.
- JS (asserção de string, padrão de `ConsultaAlvosTourEChipsTest`): bloco antes das sugestões,
  "Consultar de novo" grava `:entrada` + `:dados`.

## Log de progresso

- 2026-10-06 — desenho aprovado no chat (abordagem 1: busca direta no jsonb; escopo (a)).
- 2026-10-06 — filtro por fonte acrescentado (o contexto guarda telefone/e-mail da própria pessoa).
  Pedido novo do Felipe — telefone pesquisado ligado ao CPF/CNPJ do titular no canvas de
  investigação — vai para o pacote D, que já cria o titular.
- 2026-10-06 — implementado e no ar: `HistoricoPorIdentificador` (commit `d85398a8`), rota
  `app.consulta.alvos.ja-consultados` (`8734ba9a`), bloco "Você já consultou" + "Consultar de novo"
  na etapa Alvos e atalho de e-mail/certidão de inteiro teor na etapa 2 (sem commit: dependem do
  WIP do fluxo por alvo). Conferido em prod: Lucia + "8990" → Piraju/SP (lote 810) e Fartura/SP
  (lote 789). Falta: validação no celular → `concluido`.
- 2026-10-08 — "Encontrado em consultas" implementado (serviço + rota + bloco JS); testes
  `EncontradoEmConsultasTest` (6). JS segue sem commit, junto do WIP do fluxo por alvo.

