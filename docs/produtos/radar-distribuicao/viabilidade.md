# Radar de distribuição — viabilidade do pedido do cliente

> Análise feita em 19/10/2026, antes de construir. É o porquê do escopo da Fase 1 e o mapa do que
> falta para entregar o pedido inteiro. Estado e contrato vivem no [README](README.md).

## O pedido

Mensagem do cliente por WhatsApp, 19/10/2026:

> "queridão gostaria de saber se voces conseguem captar novos processos distribuidor por tema e em
> uma região — por exemplo, novas Recuperações Judiciais distribuidas no estado de SP, enviando para
> nós a inicial completa e os anexos"

O Felipe esclareceu em seguida: RJ foi só exemplo, **o pedido é tema + região, genérico**.

São duas entregas distintas:

1. **Descobrir** o processo novo do tema na região → entregue na Fase 1 (TJSP eproc).
2. **Mandar a inicial e os anexos** → não entregue; depende de acesso documental.

## 1. Descobrir: o que o índice cobre

Fonte: Lista de Distribuição pública do eproc do TJSP, coletada todo dia
([eproc-distribuicao-tjsp](../monitoramento-processos/eproc-distribuicao-tjsp.md)). Traz número,
classe, assunto, localidade, órgão, data/hora e partes **por nome** (sem CPF/CNPJ).

Medições no banco em 19/10/2026 (`eproc_distribuicoes`, tribunal `8.26`):

| recorte | número |
|---|---|
| processos no índice | 2.871.030 (1º grau) · 315.018 (2º grau) |
| volume diário | ~11 mil no 1º grau, ~2,7 mil no 2º |
| filtros disponíveis | 112 classes, 775 assuntos, 343 localidades (1º grau, desde 2025) |
| Recuperação Judicial (1º grau) | 341 desde 09/10/2025; **226 sem polo passivo** (~19/mês de pedidos) e 115 com réu (incidentes) |
| Falência | 779 desde 06/08/2025 |
| Recuperação Extrajudicial | 33 desde 20/10/2025 |
| Restituição na falência | 22 |

Onde caem as RJs: 1ª, 2ª e 3ª Varas de Falências e Recuperações Judiciais da Capital e as Varas
Regionais Empresariais das RAJs 1 a 10 — o que sugere que a competência empresarial já migrou para
o eproc. RJ por mês no índice: 21–46 (out/2025 a out/2026), contando incidentes.

**Ruído medido:** a classe "Recuperação Judicial" inclui incidentes lançados com a mesma classe
(habilitação, impugnação, classificação de créditos — ex.: credor PF × devedora PJ). Por isso o
filtro "sem polo passivo" está no plano (Fase 3 do README).

### O que fica de fora da descoberta

- **e-SAJ do TJSP:** ainda recebe parte da distribuição e não tem lista pública equivalente. Não se
  mediu quanto de RJ ainda entra por lá.
- **Outros estados:** nenhum índice equivalente. Tribunais em eproc **podem** publicar lista parecida
  (não medido; no TJBA o menu do eproc não mostrou link de Lista de Distribuição —
  `provedores/tjba/handoff-analise.md`). Tribunais em PJe, em geral, não publicam lista.
- **Justiça Federal e do Trabalho de SP:** não fazem parte deste índice.

## 2. Inicial e anexos: por que não saiu na Fase 1

- A consulta pública do eproc do TJSP por número (porta `consulta_unificada`) mostra capa, partes e
  eventos. **Documentos exigem login** com conta do próprio eproc (`sso.tjsp.jus.br`). Na ficha do
  TJSP o acesso documental do eproc consta como **não homologado**
  ([ficha](../../provedores/tjsp/README.md)).
- O Felipe não quer a OAB dele atrás das pesquisas dos clientes (decisão de 2026-10-01/02, registrada
  no doc do índice).
- Parte dos anexos de RJ costuma ir **sob sigilo** (relação de empregados, bens dos sócios — art. 51
  da Lei 11.101/2005); esses não abrem para terceiro nem com login.

Caminhos possíveis, em ordem de viabilidade:

| caminho | o que exige | custo/risco |
|---|---|---|
| (a) credencial eproc de advogado **do próprio escritório cliente** | o cliente fornece a conta; robô loga e baixa a pasta do processo | sessão, armazenamento de credencial de terceiro, PDFs grandes |
| (b) medir se a consulta pública por número expõe algum documento | Turnstile + proxy residencial por consulta | centavos por consulta, **precisa do OK do Felipe** (regra de teste pago); improvável trazer anexos |

Nada disso foi medido nem construído em 19/10/2026.

**Tentativa de 19/10/2026 (noite) — INCONCLUSIVA, R$ 0:** uma aba própria no Chrome confiável
(`tjsp-eproc-processos`, `rpa-1`) foi aberta em `eproc1g.tjsp.jus.br/eproc/index.php` **sem** o
`?sso=N` e caiu no login do SSO. Isso não prova ausência de sessão: o login por e-CNPJ entra pelo
**acesso alternativo com certificado** (Certisign → `index.php?sso=N`), outro caminho de entrada, e
outro agente trabalhava nessa sessão na mesma hora. Refazer só com o agente liberado, pela mesma
entrada da aba já logada. Aba própria fechada pelo `/json/close`; demais abas e Chrome intactos.
Mesmo com acesso, o e-CNPJ de empresa de tecnologia não é perfil de advogado/sociedade/assistente
do Provimento Conjunto 326/2025 — ver a [ficha do TJSP](../../provedores/tjsp/README.md).

**Medição de 19/10/2026 (~21:40), R$ 0 — RESPONDIDA:** o Felipe, pelo VNC, na sessão **Jus Postulandi**
autenticada (Chrome do display :93, eproc SP/1º grau), abriu três processos de terceiros: o pedido de
RJ `4203570-25.2026.8.26.0100`, o pedido de RJ `4196120-31.2026.8.26.0100` (24 eventos) e o
procedimento comum `4192923-68.2026.8.26.0100` (21ª–25ª Varas Cíveis). Nos três, os eventos das
partes aparecem como **"evento não gerou documento"** — inclusive a distribuição, que traz a inicial;
**só os atos do juiz (despacho/decisão) abrem**. Logo, **o perfil Jus Postulandi não entrega a inicial
nem os anexos** de processo de terceiro, e não é sigilo do processo (o comum se comportou igual).
Para entregar inicial e anexos, o caminho segue sendo a credencial eproc de **advogado** do escritório
cliente (caminho (a)); peças sob sigilo continuam fora em qualquer perfil. O que dá para entregar já:
número, classe, vara, partes, eventos e os despachos/decisões. Acesso VNC temporário (porta 5913 só
para o IP do Felipe) aberto e fechado na mesma hora; nada baixado.

## 3. Ética (OAB)

Se o escritório usar o radar para abordar devedores ou credores, vale o limite do Provimento
205/2021 sobre captação de clientela. A responsabilidade é do escritório, mas convém avisar na
liberação comercial.

## Resposta sugerida ao cliente (19/10/2026)

"Conseguimos avisar das RJs novas distribuídas em SP no mesmo dia, com número, vara e devedora. A
inicial com os anexos depende de acesso aos autos; estamos fechando isso e talvez precise de uma
credencial de advogado de vocês."
