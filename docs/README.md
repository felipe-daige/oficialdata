---
status: em-andamento
atualizado: 2027-01-01
owner: Claude
tags: [documentacao, convencao, indice]
---

> **Fontes próprias e revenda:** contratos específicos agora ficam nos [diretórios das origens](provedores/origens.md); cada órgão reúne seus serviços, catálogo e smokes. Este documento mantém regras compartilhadas do projeto.

> **Organização judicial (07/10/2026):** trabalhar pelo [índice por estado](provedores/tribunais/estados.md), que leva à memória de cada tribunal. A frente atual e as pendências ficam no índice e na ficha do tribunal. Contratos e smokes continuam nos provedores de cada sistema.

# OficialData — Documentação

## Projetos na VPS

No host, `/var/www/html` é a pasta pai. Confira o mapa em `/var/www/html/README.md`. Os arquivos locais `AGENTS.md` e `CLAUDE.md` desta aplicação complementam as regras do repositório.

| Onde agir | Responsabilidade |
|---|---|
| `/var/www/html/oficialdata` · felipe-daige/oficialdata | Produto OficialData, fontes, robôs e servidor da [API de relatórios](plataforma/api/relatorios.md). Banco `oficialdata` no contêiner `postgres`. |
| `/var/www/html/fichadoimovel` · felipe-daige/fichadoimovel | [Produto Ficha](https://github.com/felipe-daige/fichadoimovel/blob/main/docs/produtos/ficha-do-imovel.md), cliente HTTP, pedidos, assinaturas, pagamentos e arquivos privados. Banco `ficha` em `fichadoimovel-pg-ficha-1`. |

1. Confira a tarefa e a árvore de trabalho. Os dois diretórios acima são produção. Na OficialData execute `/var/www/html/oficialdata/scripts/agente/nova-tarefa <agente> <tarefa>` e entre em `/var/www/trabalho/<agente>-<tarefa>`. Na Ficha siga o README próprio.
2. Na worktree da OficialData rode `scripts/agente/pest <arquivo>` e `scripts/agente/pint <arquivo>`. Se a branch for anterior à mudança de pastas, invoque esses scripts por caminho absoluto a partir da worktree, usando a versão em `/var/www/html/oficialdata/scripts/agente/`.
   Teste de tela: `node tests/Browser/<arquivo>.mjs`, sem escolher navegador. A máquina roda 2 navegadores e 2 suítes Pest por vez; "esperando vaga" é fila. Todos ficam na `testes.slice` (4 GB e 2 dos 4 núcleos somados, sem swap; unidade em `scripts/agente/testes.slice`, instalada em `/etc/systemd/system`). Os dados de exemplo gerados pelo PHP valem 20 minutos e são refeitos quando o código muda; `SEM_CACHE_PHP=1` força. Quem precisa do Chromium inteiro, como o leitor de PDF, pede `channel: "chromium"`; `NAVEGADOR_COMPLETO=1` força para todos. Importe o navegador sempre de `tests/Browser/Admin/playwright.mjs`.
3. Commit e PR no repositório da tarefa. Para alterar um contrato HTTP, valide cliente e servidor separadamente e preserve a compatibilidade durante os dois deploys. Somente com autorização do Felipe integre e publique. A prévia é `/var/www/html/oficialdata/scripts/deploy/puxar --ver`. O mesmo script sem a opção efetua o deploy da OficialData.
4. Confira `https://oficialdata.com.br/api/health`, `/login`, workers e agenda. Recriar o servidor web pode causar 502 até o início do Nginx e PHP-FPM. Se persistir, confira processo, rede do Traefik e logs antes de repetir qualquer operação.

A Ficha usa HTTPS e o próprio ambiente. O perfil `ficha-legado`, a base antiga bloqueada e `.env.ficha` pertencem à transição. Nunca iniciar o processamento antigo em paralelo. A pasta privada `assets-privados` da OficialData também tem um link na pasta pai necessário a um robô.

> **Porta de entrada única.** Se você é um agente e não sabe onde procurar ou onde salvar,
> a resposta está neste arquivo. Não varra `docs/` com `find`/`glob` antes de ler a tabela
> de decisão abaixo — ela resolve em 1 salto.

> 📌 **Sessão de 2026-08-21/22:** o que foi entregue, o que falta e as armadilhas pagas estão em
> [`plataforma/handoff-sessao-2026-08-22.md`](plataforma/handoff-sessao-2026-08-22.md). Apagar quando as pendências fecharem.

## Protocolo — a ordem das coisas

> **Nenhuma linha de código antes da Fase 1.** Este projeto tem 215 docs e 8 meses de decisões; ir
> direto ao código refaz o que já foi decidido, e ir direto ao doc acredita no que já mudou.

### Fase 0 — Orientar (minutos, não segundos)

1. Abra **este arquivo** e use a [tabela de decisão](#tabela-de-decisão--onde-procurar). Ela resolve
   em 1 salto. **Não varra `docs/` com `glob`/`grep` antes disso** — 293 arquivos em `_arquivo/`
   descrevem sistemas que não existem mais e vão aparecer na sua busca com cara de verdade.
2. Leia o `README.md` do bucket, quando ele existir, e a seção **"Documentos neste diretório"**.
   `produtos/` é a exceção atual: seus pontos de entrada estão indexados na tabela deste README.
3. Leia o **frontmatter** antes do corpo. `status: indefinido` significa *ainda não revisado* — trate
   o conteúdo como suspeito por padrão.

### Fase 1 — Verificar (o passo que não se pula)

**Um doc é uma afirmação datada, não a verdade.** Em 2026-08-15 a auditoria encontrou quatro docs
declarando entrega concluída cujos artefatos não existiam, e um marcado `🔴 CRÍTICO · não corrigido`
sobre um bug resolvido meses antes. Antes de agir sobre o que o doc diz, teste o que ele afirma:

| O doc cita | Verifique com |
|---|---|
| `app/...`, `tests/...` | o arquivo existe? |
| rota `/app/...` | `artisan route:list` |
| tabela | [`plataforma/schema.md`](plataforma/schema.md), ou `pg_tables` |
| `artisan x:y` | `artisan list` |
| `config('x.y')` | a chave resolvida no container |
| "está pendente / não corrigido / falta" | **procure o artefato mesmo assim** — foi aqui que quatro pendências fantasmas apareceram |

O placar atual de cada uma está em [Homologação](#homologação--como-validar-que-os-docs-batem-com-o-código),
com os comandos que o regeneram.

**Divergiu? O código vence, sempre.** E corrigir o doc faz parte da tarefa — não é trabalho extra
nem fica para depois. Quem descobriu a divergência é quem tem o contexto para consertá-la.

### Fase 2 — Ler o código

Só agora, e guiado pelo mapa que sobreviveu à Fase 1.

### Fase 3 — Trabalhar

### Fase 4 — Registrar, no mesmo commit

| Você fez | Registre em |
|---|---|
| Mexeu numa feature | `README.md` dela: `status`, `atualizado`, checkbox de fase, 1 linha no Log |
| Criou/alterou tabela | [`plataforma/schema.md`](plataforma/schema.md) — **no mesmo commit da migration** |
| Plugou provedor externo | `provedores/<nome>/` com os 3 arquivos do molde |
| Gastou chamada paga | `provedores/<x>/smokes.md` — data, alvo, resultado, custo |
| Abriu ou fechou task | `backlog.md`, **1 linha** |
| Moveu ou renomeou doc | **varra o código**: 432 referências a `docs/...` vivem em docblocks |

## Como nasce uma feature

Toda feature tem **um lar nominal só**, com nome próprio, dentro do bucket certo. O que muda com o
tamanho é a forma, não a regra:

```
produtos/minha-feature.md              ← nasce assim: arquivo único, header padrão
produtos/minha-feature/README.md       ← vira isto quando precisar do 2º arquivo
produtos/minha-feature/parser.md          (mkdir + mv + ajustar links: 1 minuto)
```

**Diretório existe a partir de 2 arquivos.** Diretório com um `README.md` sozinho é cerimônia vazia
— foram 26 deles eliminados em 2026-08-15. O ponto de entrada é `<x>/README.md` quando há diretório
e `<x>.md` quando não há; as duas formas valem, e promover uma na outra é barato.

**Escolher o bucket é escolher o eixo:**

| A feature… | Bucket |
|---|---|
| tem rota, tela e preço | `produtos/` |
| é motor que outras features atravessam | `plataforma/` |
| é um fornecedor de dado externo | `provedores/` |
| é o mesmo motor empacotado para outro ICP | `verticais/` |
| é preço, plano, aquisição ou criativo | `comercial/` |
| é runbook de operar e consertar | `operacao/` |

Se não coube em nenhum, **o bucket escolhido está errado** — não crie um oitavo. E o arquivo abre
com o [header padrão](#header-padrão-de-um-readme-de-feature): frontmatter + Contexto + Estado atual
+ Fluxos + Gaps + Testes + Decisões + Log.

## Tabela de decisão — onde PROCURAR

| Sua pergunta | Vá direto para |
|---|---|
| "Como o provedor X responde? Qual o param exato? Que código de erro é billable?" | [`provedores/`](provedores/) |
| "Que fonte existe? Quanto custa? Qual o slug?" | `provedores/<x>/catalogo.md` |
| "Isso já foi provado numa chamada paga? Quanto custou?" | `provedores/<x>/smokes.md` |
| "Como uma fonte vira venda? Breaker, estorno, retry, pendura, progresso" | [`plataforma/camada-consultas/`](plataforma/camada-consultas/README.md) |
| "Como vendemos consulta por API? O que a tela `/apis` publica? O que falta pra existir API?" | [`plataforma/api/`](plataforma/api/README.md) |
| "A fonte parou depois que trocamos de servidor / preciso de proxy pra falar com ela?" | [`plataforma/egresso-e-proxies.md`](plataforma/egresso-e-proxies.md) |
| "O que um RPA novo tem de declarar pra nascer vendável?" | [`plataforma/rpa/contrato-fonte-comercial.md`](plataforma/rpa/contrato-fonte-comercial.md) |
| "Como a tela/fluxo Y funciona? Que rota, controller, model?" | `produtos/<y>/README.md` |
| "O que o ICP advogado/imobiliária compra? Que kit, que desconto?" | [`verticais/`](verticais/) |
| "Quanto custa o plano? Como está a landing? Qual o pitch?" | [`comercial/`](comercial/) |
| "Como faço deploy? Por que a VPS travou? Como restauro o banco?" | [`operacao/`](operacao/) |
| "Regra visual, badge, cor, sidebar, SPA, e-mail, LGPD, multiusuário" | [`plataforma/`](plataforma/) |
| "Onde esse dado mora? Que tabela guarda isso?" | [`plataforma/schema.md`](plataforma/schema.md) — mapa das 75 tabelas de domínio |
| "O que está em andamento agora?" | [`backlog.md`](backlog.md) |
| "Como o n8n fazia isso antes? Que spec gerou esse código?" | [`_arquivo/`](_arquivo/README.md) — **só com pedido explícito** |

## Tabela de decisão — onde SALVAR depois de uma task

**Regra dura: terminar uma task NÃO cria arquivo novo.** Atualiza o `README.md` da feature —
status, checkbox de fase e uma linha no Log de progresso.

| O que você fez | Onde registra |
|---|---|
| Mexeu em produto existente | `produtos/<x>/README.md` — atualiza status/checkbox + 1 linha no Log |
| Contexto cresceu demais pro README | `.md` irmão no MESMO dir, linkado do README. Nunca inflar o README além de ~600 linhas |
| Produto novo | `produtos/<novo>/README.md` com o header padrão (abaixo) |
| Provedor externo novo | `provedores/<nome>/` com os 3 arquivos do molde — ver [`provedores/`](provedores/README.md) |
| Mudou o motor de consultas (Fonte, breaker, estorno, retry) | `plataforma/camada-consultas/README.md` |
| Runbook operacional (deploy, backup, incidente) | `operacao/` |
| Handoff de sessão datado | Permitido, mas **nasce com validade**: quando a task fecha, o conteúdo útil migra pro README da feature e o handoff é **APAGADO**. Em 2026-08-21 catorze deles foram removidos de uma vez — handoff concluído que sobrevive vira segunda fonte de verdade, e a versão velha é a que alguém lê primeiro. `_arquivo/handoffs-de-sessao/` não existe mais |
| Task nova ou concluída | `backlog.md` recebe **1 linha**. O texto longo vive no README da feature |

**Nunca:**
- `.md` solto na raiz de `docs/` (exceções: `README.md`, `backlog.md`)
- Editar qualquer coisa dentro de `_arquivo/` — é congelado
- Criar diretório de topo novo. São 7 e é o teto; se não coube, escolheu o bucket errado
- **Diretório para um arquivo só.** Diretório existe a partir de **2 arquivos**. Tema único é um
  `.md` no bucket pai — `plataforma/sidebar.md`, não `plataforma/sidebar/README.md`
- Binário (`.mp4`, `.png`, `.csv`, `.pdf`, script, deck) dentro de `docs/` — vai para
  `/var/www/html/assets-privados/`. O `docs/` vivo é **100% markdown**

**Ponto de entrada de uma feature:** `<x>/README.md` quando tem diretório (2+ arquivos), ou
`<x>.md` quando é arquivo único. As duas formas valem; o que não vale é diretório com um arquivo
dentro.

## Os 7 buckets

| Bucket | Eixo | Regra de entrada |
|---|---|---|
| [`plataforma/`](plataforma/) | **Como** o sistema é construído | Transversal. Não vende nada sozinho |
| [`provedores/`](provedores/README.md) | **De quem** o dado vem | 1 dir por fornecedor externo |
| [`produtos/`](produtos/) | **O que** o cliente compra | Tem rota, tela e preço |
| [`verticais/`](verticais/) | **Para quem** empacotamos | Mesmo motor, kit e ICP diferentes |
| [`comercial/`](comercial/) | Como cobramos e adquirimos | Preço, plano, landing, lead, criativo |
| [`operacao/`](operacao/) | Como rodamos e consertamos | Runbook, infra, observabilidade |
| [`_arquivo/`](_arquivo/README.md) | Congelado | Só provenance. Agente não lê salvo pedido explícito |

### `plataforma/` — motor e transversais

| Pasta | Conteúdo |
|---|---|
| [`plataforma/camada-consultas/`](plataforma/camada-consultas/README.md) | **Hub do motor de consultas**: `Fonte`/`FonteRegistry`, provider, progresso SSE, estorno, retry/reconsulta, `saude-fontes/` (breaker + pendura), `status-page/`, comprovantes, paginação paga |
| [`plataforma/rpa/`](plataforma/rpa/README.md) | **Camada RPA** — portal autenticado como fonte quando não há API. Invariantes, contrato-adapter e checklist de alvo novo; alvo 1 é o ONR/RI Digital |
| [`plataforma/pagamento-de-custas.md`](plataforma/pagamento-de-custas.md) | ⏳ **Pagar a ORIGEM** quando o pedido só existe depois da guia compensada (PR, BA, CE). Contrato único com `assistido` e `btg`; o Mercado Pago só recebe, não paga |
| [`plataforma/egresso-e-proxies.md`](plataforma/egresso-e-proxies.md) | **De qual IP cada fonte é falada.** Os dois proxies (navegador × residencial), quem precisa de cada um — 9 TRTs e a CNDT recusam o datacenter — e o método para refazer a medição ao trocar de servidor |
| [`plataforma/dump-rfb.md`](provedores/receita-federal/dump-rfb.md) | **Dump da RFB** — quadro societário nacional carregado aqui dentro (banco `rfb`, carga mensal, `rfb:socios-sync`) |
| [`plataforma/pdf.md`](plataforma/pdf.md) | PDFs da OficialData, componentes, geração em partes e estado dos seis tipos |
| [`plataforma/design-system/`](plataforma/design-system/README.md) | DANFE Modernizado — regra visual de toda view autenticada |
| [`plataforma/canais-de-contato.md`](plataforma/canais-de-contato.md) | **Dois WhatsApp e qual toca.** Suporte técnico × número da empresa: a pergunta que decide, o mapa de cada superfície e por que nenhum número volta a ser cravado em blade |
| [`plataforma/telas-de-erro.md`](plataforma/telas-de-erro.md) | As 7 telas de erro (401→503) no DANFE Modernizado. Favicon explícito, por que o 500 não pode tocar em sessão nem em banco, e por que `@vite` em comentário mata a view |
| [`plataforma/sidebar.md`](plataforma/sidebar.md) | Navegação, visão contador/advogado, Ctrl+K |
| [`plataforma/topbar.md`](plataforma/topbar.md) | Faixa do topo: trilha, saldo, tour, novidades (+ console admin), alertas |
| [`plataforma/tour-guiado.md`](plataforma/tour-guiado.md) | Tour guiado (holofote + passos de fazer): motor, regras e o tour da consulta pelo alvo |
| [`plataforma/spa.md`](plataforma/spa.md) · [`plataforma/sidebar.md`](plataforma/sidebar.md) | Interceptor `data-link`, ordem de scripts, navegação e Ctrl+K |
| [`plataforma/carregamento.md`](plataforma/carregamento.md) | **O que cada tela paga antes do primeiro pixel.** Medição por arquivo, o que saiu do head (Leaflet, Swiper, ApexCharts), cache imutável por `?v=`, `gzip_static` do `/build/` e o contrato do bloco adiado |
| [`plataforma/emails/`](plataforma/emails/README.md) | Disparos transacionais, matriz e dark mode |
| [`plataforma/telegram.md`](plataforma/telegram.md) | Canal de **plantão** do operador (saldo de provedor, fonte fora da venda, canário do RPA). Não é canal de cliente |
| [`plataforma/whatsapp.md`](plataforma/whatsapp.md) | **Inbox de WhatsApp (Evolution/Baileys)** — contrato, webhook, anexos, `@lid` sem telefone, nova conversa e busca de contatos. 🔴 O `55` que faltava em todo envio e por que falha de envio não pode virar bolha na tela |
| [`plataforma/perfil-marketing.md`](plataforma/perfil-marketing.md) | **Fila de leads** (`/app/marketing`) — split, fronteira de dados, registro de contato, retorno e a **boas-vindas automática da Clara** no cadastro (mutirão removido em 18/11/2026), com os freios contra ban |
| [`plataforma/identidade/`](plataforma/identidade/README.md) | Cliente × Participante × papel |
| [`plataforma/multiusuario/`](plataforma/multiusuario.md) | Conta, membros, convites, papéis, assentos |
| [`plataforma/lgpd/`](plataforma/lgpd/README.md) · [`plataforma/seguranca/`](plataforma/seguranca/) · [`plataforma/multiusuario.md`](plataforma/multiusuario.md) | Consentimento, aceite, anonimização, hardening, conta e assentos |

### `provedores/` — de onde vem o dado

| Pasta | Estado |
|---|---|
| [`provedores/infosimples/`](provedores/infosimples/README.md) | Provedor principal hoje. Contrato + catálogo + ledger de smokes |
| [`provedores/directdata/`](provedores/directdata/README.md) | Contrato levantado do OpenAPI 2026-08-14 (146 endpoints, 721 schemas) + cardápio comercial |
| [`provedores/cndt-tst/`](provedores/tst/cndt.md) | CNDT própria por RPA sobre `cndt-certidao.tst.jus.br` (TST). F3 ativa em produção desde 2026-09-01; OCR por 2Captcha. Fallback InfoSimples reversível por `CONSULTAS_CNDT_PROVIDER` |
| [`provedores/openai/`](provedores/openai/README.md) | LLM e embeddings; Responses integrado à leitura de matrícula e ao analista de uso. Configuração e ledger no diretório do provedor |

**A divisão de 3 camadas vale para todo provedor** — ver [`provedores/`](provedores/README.md):
`catalogo.md` (localizar e precificar, **nunca inferir contrato**) · `README.md` (contrato: auth,
envelope, códigos, params com grafia exata) · `smokes.md` (o que já foi provado pago).

### `produtos/`

| Pasta | Conteúdo |
|---|---|
| [`produtos/colaboracao.md`](produtos/colaboracao.md) | Tarefas opcionais, conversas, delegação, revisão e avisos da equipe |
| [`produtos/kyc-empresa.md`](produtos/kyc-empresa.md) | KYC de empresa por CNPJ, na API e na tela, só admin até o smoke pago |
| [`produtos/quanto-vale.md`](produtos/quanto-vale.md) | Preço de apartamento pelas vendas do ITBI, para a Ficha do Imóvel |
| [`produtos/leiloes.md`](produtos/leiloes.md) | Leilões de imóveis na capital paulista para a Ficha do Imóvel |
| [`produtos/leitura-matricula.md`](produtos/leitura-matricula.md) | Leitura da matrícula por IA, com titulares, cadeia de donos, ônus e acesso pelo Estúdio |
| [`produtos/consulta-cnpj/`](produtos/consulta-cnpj/README.md) | Consulta CNPJ/CPF por fonte + monitoramento contínuo |
| [`produtos/consulta-publica/`](produtos/consulta-publica/README.md) | `/consulta` — dossiê de CNPJ grátis, sem login, com export e modal do catálogo |
| [`produtos/clearance/`](produtos/clearance/README.md) | Clearance DF-e — NF-e, CT-e, busca avulsa, CNPJ mascarado |
| [`produtos/busca-de-bens/estado-atual.md`](produtos/busca-de-bens/estado-atual.md) | Patrimônio rastreável de CPF/CNPJ. **`estado-atual.md` é o doc vivo** |
| [`produtos/investigacao/`](produtos/investigacao/README.md) | `/app/investigacao` — canvas relacional de CPF/CNPJ, com fatos derivados e anotações salvas |
| [`produtos/monitoramento-processos/`](produtos/monitoramento-processos/README.md) | Movimentações processuais, prazos, vigilância da parte |
| [`produtos/radar-distribuicao/`](produtos/radar-distribuicao/README.md) | Processo novo por tema e região (eproc TJSP), aviso por e-mail — só admin em teste |
| [`produtos/importacao-efd/`](produtos/importacao-efd/README.md) | Motor SPED Laravel + validação de confiabilidade |
| [`produtos/importacao-xml/`](produtos/importacao-xml/README.md) | NF-e, NFS-e, CT-e |
| [`produtos/notas-fiscais/`](produtos/notas-fiscais/README.md) | Listagem, detalhe, dashboard e resumo fiscal |
| [`produtos/catalogo-itens/`](produtos/catalogo-itens/README.md) | Catálogo EFD × itens de nota |
| [`produtos/bi/`](produtos/bi/README.md) | Cruzamentos analíticos |
| [`produtos/score-risco/`](produtos/score-risco/README.md) | Score + alertas |
| [`produtos/jurisprudencia/`](produtos/jurisprudencia/README.md) | IA de jurisprudência — spec + medição de volume/custo (pendente, F0) |
| [`produtos/calculos/`](produtos/calculos/README.md) | Calculadoras jurídicas |
| [`produtos/arquivos/`](produtos/arquivos/README.md) | Central de uploads, comprovantes, quota |
| [`produtos/cadastros/`](produtos/cadastros/) | Minha empresa, clientes, participantes |
| [`produtos/relatorios-pdf/`](produtos/relatorios-pdf/) · [`produtos/admin/`](produtos/admin/README.md) · [`produtos/payments.md`](produtos/payments.md) | Superfícies de apoio |

### `verticais/`

**Os três lado a lado, com a divisão de funções: [`verticais/README.md`](verticais/README.md).**

| Vertical | Visão no código | O que só ele tem |
|---|---|---|
| 🧾 [`verticais/contabilidade.md`](verticais/contabilidade.md) | `contador` | Importa documento (EFD/XML), clearance, BI fiscal. Escada de fontes **fixa** |
| ⚖️ [`verticais/advocacia/`](verticais/advocacia/README.md) | `advogado` | Acompanha processo no tempo: prazos, certidões, busca de bens, cálculos. Catálogo **à la carte** |
| 🏢 [`verticais/imobiliaria/README.md`](verticais/imobiliaria/README.md) | `imobiliaria` | Consulta pontual antes de assinar: dossiê de compra/venda e locação, fontes do imóvel. O checklist do cliente (Anexo I) linha a linha em [`anexo-imovel-sp.md`](verticais/imobiliaria/anexo-imovel-sp.md) |

### `comercial/` · `operacao/`

`comercial/`: [`comercial/precos-planos/`](comercial/precos-planos/README.md) · [`comercial/landing/`](comercial/landing/README.md) · [`comercial/leads/`](comercial/leads/) · [`comercial/instrumentacao-tracking.md`](comercial/instrumentacao-tracking.md) · [`comercial/google-ads.md`](comercial/google-ads.md) · [`comercial/criativos/`](comercial/criativos/README.md)

`operacao/`: [`operacao/backup-restore.md`](operacao/backup-restore.md) · [`operacao/observabilidade/`](operacao/observabilidade.md) · [`operacao/migracao-dominio.md`](operacao/migracao-dominio.md) · [`operacao/timezone.md`](operacao/timezone.md) · [`operacao/observabilidade.md`](operacao/observabilidade.md)

## Header padrão de um README de feature

Todo `README.md` de feature abre com frontmatter YAML — é o que permite filtrar sem abrir o arquivo:

```markdown
---
status: em-andamento        # pendente | em-andamento | concluido | congelado
atualizado: 2026-08-15
owner: Claude
tags: [consultas, provedor, pago]
---

# <Título da feature>

## Contexto
Por que existe e qual o estado atual.

## Estado atual / Arquitetura
O que existe hoje (rotas, controllers, models, integrações).

## Fluxos
Cada fluxo principal com inputs/outputs e contratos.

## Gaps / Plano de fases
- [ ] Fase 1: ...

## Testes
Cobertura existente + roteiro de validação manual.

## Decisões já tomadas
Com data e racional.

## Decisões em aberto
O que ainda depende de input.

## Log de progresso
- AAAA-MM-DD — entrega/decisão.
```

**Vocabulário de `status`** (fechado — não inventar valor novo):

| Valor | Significa |
|---|---|
| `pendente` | Desenhado, não construído |
| `em-andamento` | Código em voo, ou entregue com pendência operacional aberta |
| `concluido` | Entregue e sem pendência. Candidato natural a `_arquivo/` quando ninguém mais o cita |
| `congelado` | Não vai avançar; fica por decisão registrada |
| `indefinido` | **Ainda não revisado.** Gerado em massa em 2026-08-15 para os docs que não declaravam status no corpo. **Zerado em 2026-08-15** — nenhum doc vivo usa mais este valor. Se algum voltar a aparecer, é doc novo que nasceu sem passar pela Fase 1 |

Filtrar sem abrir nada:
```bash
grep -rl "^status: em-andamento" docs --include=*.md      # o que está em voo
grep -rl "^status: indefinido"   docs --include=*.md      # o que falta revisar
grep -c  "^status: concluido"  -r docs --include=*.md     # candidatos a arquivo
```

## Regras de conteúdo

- **Binário nunca entra em `docs/`.** Vídeo, imagem, CSV, PDF e fonte vão para
  `/var/www/html/assets-privados/` (também fora do git). O `.md` fica em `docs/` e linka o path.
  Motivo: `docs/` já foi 534 MB e todo `glob`/`find` de agente varria isso.
- **Data absoluta, nunca relativa.** "semana passada" não sobrevive à próxima sessão.
- **Cite o que mediu.** Número sem base de medição vira folclore — dizer contra o quê foi contado.

## Homologação — como validar que os docs batem com o código

> Rodada em **2026-08-15** (duas vezes: na reorganização e no fim da revisão de conteúdo). Um doc
> só é confiável se as asserções verificáveis dentro dele passam. Estas são baratas e decisivas — a
> fonte da verdade é sempre o app rodando, nunca outro doc.

| Asserção | Confere hoje | Como verificar |
|---|---|---|
| Caminho de código entre crases | **385/419** (92%) | `os.path.exists` em cada `` `app/...` ``, `` `tests/...` `` |
| Rota `/app/...` citada | **232/243** (95%) | `artisan route:list --json` |
| Comando `artisan x:y` | **50/52** (96%) | `artisan list --format=json` |
| Chave `config('x.y')` | **17/19** (89%) | array de config achatado dentro do container |
| Tabela do banco | **74/74** (100%) | `pg_tables` × [`plataforma/schema.md`](plataforma/schema.md) |
| Link entre docs | **0 quebrados** | resolução de cada `](...)` relativo |
| Referência a `docs/…` no código | **61/61** | `grep` em `app/`, `config/`, `tests/`, `routes/`, `docker-compose.yml` |
| Docs `status: indefinido` | **0** (era 109) | `grep -rl "^status: indefinido" docs --include=*.md` |

> **Medido em 2026-08-15, contando só os 208 `.md` vivos** (fora de `_arquivo/`). A rodada anterior
> publicou `510/548` e `242/247` porque varria também o `_arquivo/`, congelado — os denominadores
> não são comparáveis; o que importa é que **o que não confere está anotado dentro do próprio doc**.
> Os 34 caminhos e as 11 rotas que restam são, na quase totalidade, menções que o doc **declara**
> mortas (`BiConsultasEfdService`, `xml:backfill-itens`, retry de clearance) mais três falsos
> positivos do extrator: `/app/notas/efd/{id}` é servida por `app/notas/{origem}/{id}`,
> `/app/consulta/lote/285` é exemplo concreto e `config/marca.php` é citado justamente por **não**
> existir de propósito.

O que não bate está **anotado dentro do próprio doc**, dizendo que aquele nome não existe. Anotar é
melhor que apagar: saber que o desenho previa `BiConsultasEfdService` e a implementação escolheu
`CruzamentosConsultasClearanceService` é informação — desde que ninguém confunda as duas.

### Reproduzir

```bash
# 1. rotas, comandos e config, do app em execução
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan route:list --json > /tmp/rotas.json
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan list --format=json > /tmp/cmds.json

# 2. tabelas reais
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute="
  foreach (DB::select(\"select tablename from pg_tables where schemaname='public' order by tablename\") as \$t)
    printf('%-46s %7d'.PHP_EOL, \$t->tablename, DB::table(\$t->tablename)->count());"

# 3. caminhos de código citados nos docs que não existem
grep -rhoP '`(?:app|resources|config|routes|database|public|tests)/[A-Za-z0-9_./-]+\.(?:php|blade\.php|js|css|sql)`' docs --include=*.md \
  | tr -d '`' | sort -u | while read p; do [ -e "$p" ] || echo "MORTO: $p"; done

# 4. links entre docs
python3 - <<'EOF'
import os,re
for r,_,fs in os.walk('docs'):
    if '_arquivo' in r: continue
    for f in (x for x in fs if x.endswith('.md')):
        p=os.path.join(r,f)
        for m in re.finditer(r'\]\(([^)#\s]+)\)', open(p,encoding='utf-8').read()):
            t=m.group(1)
            if t.startswith(('http','#','mailto','/var/www')): continue
            if not os.path.exists(os.path.normpath(os.path.join(r,t))): print('QUEBRADO',p,'->',t)
EOF
```

⚠️ **Mover doc obriga a varrer o código junto.** 432 referências a `docs/...` vivem em docblocks de
`app/`, `config/`, `tests/` e `routes/`. Reescrever **alvo e rótulo** do link: corrigir só o alvo
deixa um link cujo **texto** aponta para o caminho velho e cujo **destino** aponta para o novo — mente para quem lê sem clicar.

## Versionamento

`docs/` está no `.gitignore`, com **negação explícita** para os buckets técnicos: `plataforma/`,
`provedores/`, `produtos/`, mais `README.md` e `backlog.md` são **versionados**. `comercial/`,
`operacao/` (tem runbook e detalhe de infra), `verticais/` e `_arquivo/` seguem locais.

Isso é intencional: contrato de provedor é o que dói mais perder — descobrir param na marra custa
chamada paga.

## Log de reorganização

- **2026-08-15 (fase 1)** — Estrutura. 63 diretórios de topo → 7 buckets; 534 MB → ~9 MB (todo
  binário migrado para `assets-privados/`); 227 dos 474 `.md` identificados como arqueologia e
  movidos para `_arquivo/`. Nenhum `.md` perdido (conferido contra backup, arquivo por arquivo).
  Bucket `provedores/` criado para a entrada de fornecedores além da InfoSimples.
- **2026-08-15 (fase 2, em curso)** — Revisão de conteúdo, bucket a bucket, contra o **código**.
  - `provedores/` ✅ — molde de 3 arquivos aplicado à InfoSimples (contrato · catálogo · smokes);
    contradições numéricas e estado de `.env` corrigidos; catálogo conferido (810 slugs, 203
    restritos, 86 famílias — bate exato).
  - `plataforma/camada-consultas/` ✅ — 22 → 14 arquivos, zero subdiretório. Hub reescrito contra o
    código; 6 specs concluídas sem referência foram para `_arquivo/specs-concluidas/`.
  - **Todo diretório de 1 arquivo foi eliminado** em todos os buckets.
  - **Revisão de conteúdo CONCLUÍDA (2026-08-15).** Os 109 docs `indefinido` restantes foram lidos
    contra código, `route:list` e banco, bucket a bucket: `comercial/` (31) · `produtos/` (51) ·
    `verticais/` (11) · `plataforma/` (12) · `operacao/` (2) · `provedores/` (1) · `backlog.md`.
    Cinco declaravam entrega concluída sem artefato (schema tipado do XML, painel de negociantes,
    visão unificada de catálogo — esta ao contrário, dada como não construída e no ar —, placeholder
    do Score Fiscal, services de BI). Nenhum foi apagado: implementação superada ganha banner
    de-para; entrega fantasma ganha tabela "o doc diz × a realidade".
  - Frontmatter derivado em 238 arquivos (do que cada doc já declarava, não inventado).
  - 🔴 **432 referências a `docs/...` viviam em docblocks do código** (`app/`, `config/`, `tests/`,
    `routes/`) e quebraram com a mudança de paths — todas reescritas e verificadas. Mover doc neste
    repositório **obriga a varrer o código junto**.
