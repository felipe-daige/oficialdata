# OficialData

Plataforma SaaS de inteligência fiscal e tributária para contadores, escritórios contábeis e departamentos fiscais brasileiros.

![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-16-4169E1?logo=postgresql&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![Pest](https://img.shields.io/badge/Pest-4-8B5CF6)
![Licença](https://img.shields.io/badge/licença-proprietária-lightgrey)

---

## Trabalho nesta VPS

O checkout de produção deste repositório é `/var/www/html/oficialdata`. Leia [a orientação para agentes](docs/README.md#projetos-na-vps) antes dos exemplos de desenvolvimento local. A raiz `/var/www/html` no host reúne dois projetos. No contêiner PHP ela continua sendo a raiz da aplicação.

A [Ficha do Imóvel](https://github.com/felipe-daige/fichadoimovel) tem outro Laravel, outro PostgreSQL e deploy próprio. A OficialData fornece a [API de relatórios](docs/plataforma/api/relatorios.md). Alterações na vitrine, planos, pedidos, cobranças ou telas da Ficha vão ao repositório dela. Os arquivos remanescentes desta marca aqui são históricos ou de compatibilidade.

## O problema

O trabalho fiscal brasileiro produz volume enorme de dados estruturados — SPED, XML de NF-e/CT-e, certidões, cadastros da Receita — e quase nenhuma inteligência. Escritórios importam arquivos, conferem fornecedor por fornecedor em portais governamentais instáveis e descobrem inconsistências depois que viram autuação.

O OficialData inverte isso: consome os arquivos que a empresa já entrega ao fisco, cruza com fontes oficiais e devolve risco quantificado, alertas antes do prazo e visibilidade por cliente, participante e período.

---

## Capacidades

### Documentos fiscais

- Importação de **SPED EFD ICMS/IPI e EFD Contribuições** com parser próprio: detecção de tipo pelo registro `0000`, guarda de duplicidade por hash e período, tratamento de retificadora e preservação do arquivo bruto sob quota de armazenamento.
- Importação de **XML de NF-e/CT-e** em lote (ZIP), com consolidação de notas, itens e participantes.
- Extração de notas, itens, participantes, apurações de ICMS e PIS/COFINS, retenções na fonte e catálogo de itens/NCM.
- Detecção de divergências entre o declarado e o documentado.

### Consultas e compliance

- Consulta cadastral e de regularidade por CNPJ/CPF, em lote, com progresso em tempo real.
- Fontes: cadastro (Receita Federal), CND Federal (RFB/PGFN), CND Estadual, CND Municipal, CNDT, CRF/FGTS, Sintegra, além de fontes de sanções e antecedentes.
- Classificação determinística dos códigos de retorno de cada fonte (sucesso, não encontrado, indeterminado, erro de participante, retentável, fatal) — o que evita cobrar o cliente por falha de terceiro e permite retentativa segura.
- Pedido e acompanhamento de certidões, com leitura de caixa de entrada (IMAP) para captura de retorno assíncrono.

### Clearance de contrapartes

- Verificação de regularidade de contrapartes a partir dos documentos importados, com certificado digital A1 para consulta direta à SEFAZ.
- Relatório executivo, exposição fiscal por contraparte e divergências entre EFD e DF-e.

### Monitoramento contínuo

- Vigilância de participantes e processos judiciais, com varredura periódica, linha do tempo, classificação de movimentações e agenda de prazos.
- Notificação por e-mail e digest periódico; assinaturas com planos e cobrança por consumo.

### BI fiscal e score de risco

- Painéis de faturamento, compras, tributos, participantes e catálogo de itens.
- Score de risco por participante, composto por sinais cadastrais e de regularidade.
- **Crédito IBS/CBS (Reforma Tributária)**: estimativa de crédito gerado e crédito em risco por fornecedor, com premissas parametrizáveis por ambiente e fundamentação documentada.

### Plataforma

- Multiusuário com contas, convites, assentos e papéis.
- Saldo pré-pago em reais, assinaturas, recarga automática e integração de pagamentos com Mercado Pago (webhook validado por HMAC).
- Trilha de auditoria administrativa, painel de status de integrações e fluxo de LGPD (consentimento, exclusão programada).
- **API pública** (`/v1`) com `Authorization: Bearer` e escopo por fonte — ver a seção abaixo.
- **Caixa nos provedores** (`/app/admin/provedores`): ledger do custo real de cada chamada externa, saldo por fornecedor e margem medida por fonte.

---

## Arquitetura

```mermaid
flowchart TB
    subgraph cliente["Navegador"]
        UI["Blade + Tailwind<br/>navegação SPA por partials"]
        SSE["EventSource<br/>(progresso em tempo real)"]
    end

    subgraph http["Camada HTTP"]
        CTRL["Controllers<br/>Landing · Auth · Dashboard · Api"]
        MW["Middleware<br/>auth · EnsureAdmin · entitlements"]
    end

    subgraph dominio["Camada de domínio"]
        SVC["Services<br/>Efd · Consultas · Clearance · Monitoramento<br/>Bi · Reforma · Risk · Accounts"]
        MOD["Models (Eloquent)"]
    end

    subgraph async["Processamento assíncrono"]
        Q[("Fila<br/>driver database")]
        JOB["Jobs<br/>ProcessarEfdImportacao · ProcessarXmlImportacao<br/>ProcessarConsulta · ProcessarClearance · VarrerProcessos"]
        SCH["Scheduler<br/>schedule:work"]
    end

    subgraph ext["Fontes externas"]
        IS["InfoSimples"]
        MR["MinhaReceita"]
        SEF["SEFAZ (certificado A1)"]
        MP["Mercado Pago"]
        MAIL["SMTP · IMAP"]
    end

    DB[("PostgreSQL")]
    CACHE[("Cache<br/>progresso por usuário/aba")]

    UI --> CTRL
    CTRL --> MW --> SVC
    SVC --> MOD --> DB
    SVC --> Q --> JOB
    SCH --> JOB
    JOB --> SVC
    JOB --> CACHE
    CACHE --> SSE
    SVC --> IS & MR & SEF & MP & MAIL
```

**Princípios que a estrutura segue:**

- **Controller fino, service grosso.** Controllers validam, autorizam e delegam. Regra fiscal mora em `app/Services/`.
- **Trabalho longo nunca no request.** Importação, consulta e clearance viram Job. O request devolve um identificador e o front acompanha por SSE.
- **Fonte externa é isolada atrás de contrato.** `app/Services/Consultas/Contracts` define a interface; providers e fontes são substituíveis sem tocar no domínio.
- **Custo é decidido antes da chamada.** Guardas de elegibilidade e classificação de código de retorno impedem cobrança por falha de terceiro.

---

## Mapa do código

| Caminho | Responsabilidade |
| --- | --- |
| `app/Http/Controllers/Dashboard/` | Área autenticada — 51 controllers, um por área funcional |
| `app/Http/Controllers/Landing/` | Site público e captação de leads |
| `app/Http/Controllers/Api/` | Health check e webhook de pagamentos |
| `app/Services/Efd/` | Parser SPED (`Sped/`), handlers por registro (`Handlers/`), drivers por tipo e motor de persistência |
| `app/Services/Consultas/` | Registro de fontes, providers, classificação de códigos, persistência e apresentação de resultados |
| `app/Services/Clearance/` | Regularidade de contrapartes, SEFAZ, divergências e relatório executivo |
| `app/Services/Monitoramento/` | Varredura de processos, vigilância de partes, prazos, cobrança e notificações |
| `app/Services/Bi/` | Cruzamentos EFD × consultas × clearance e exportações |
| `app/Services/Reforma/` | Crédito IBS/CBS: estimativa, exposição por fornecedor e apresentação |
| `app/Services/Accounts/`, `Entitlements/`, `Subscription/` | Multiusuário, limites por plano e assinaturas |
| `app/Services/Lgpd/` | Consentimento, exclusão programada e retenção |
| `app/Jobs/` | Unidades de trabalho assíncrono |
| `app/Support/` | Utilitários puros e sem estado (CNPJ, formatação, catálogos) |
| `config/` | Configuração de domínio: `consultas`, `clearance`, `efd`, `reforma`, `monitoramento_processos`, `trial`, `legal` |
| `routes/web.php` | Rotas públicas e autenticadas, incluindo endpoints SSE |
| `database/migrations/` | 58 migrations |
| `tests/` | 574 arquivos de teste (Pest) |

---

## Pipelines assíncronos

Os quatro fluxos longos seguem o mesmo desenho: **valida → persiste registro de controle → despacha Job → publica progresso no cache → front lê por SSE**.

| Pipeline | Entrada | Job | Endpoint de progresso |
| --- | --- | --- | --- |
| Importação EFD | Arquivo SPED `.txt` | `ProcessarEfdImportacaoJob` | `/app/importacao/efd/progresso/stream` |
| Importação XML | ZIP de NF-e/CT-e | `ProcessarXmlImportacaoJob` | `/app/importacao/xml/progresso/stream` |
| Consulta CNPJ/CPF | Lista de documentos | `ProcessarConsultaJob` (`Bus::batch`) | `/app/consulta/progresso/stream` |
| Clearance | Contrapartes do período | `ProcessarClearanceJob` | painel de lote |

O `scheduler` mantém as rotinas periódicas — recálculo de alertas, expiração de importações travadas, reprocessamento de pendências, varredura de processos e vigilâncias, digest e resumos, concessão de saldo por assinatura e processamento de exclusões LGPD. Ver `routes/console.php`.

---

## Integrações externas

| Integração | Uso | Configuração |
| --- | --- | --- |
| **InfoSimples** | Certidões e consultas de regularidade | `config/consultas.php` |
| **MinhaReceita** | Cadastro CNPJ (dados abertos da Receita Federal) | `config/consultas.php` |
| **SEFAZ** | Consulta de DF-e com certificado digital A1 | `app/Services/Clearance/Sefaz` |
| **Mercado Pago** | Pagamentos, assinaturas e recarga automática | `config/services.php` |
| **SMTP (Hostinger)** | E-mail transacional | `config/mail.php` |
| **IMAP** | Captura de certidões recebidas por e-mail | `config/certidoes.php` |
| **RI Digital (ONR)** | Matrícula, certidão e pesquisa prévia de imóveis — saldo pré-pago nosso | `config/rpa.php` |
| **ViaCEP / ReceitaWS** | Complemento cadastral | `config/services.php` |

> A plataforma **não depende de orquestrador externo**. Toda extração de documento fiscal e toda consulta rodam dentro da aplicação Laravel, na fila própria. Referências a `n8n` remanescentes em comentários e no `.env.example` são resíduo do período anterior à migração e não têm efeito em runtime.

---

## API pública (`/v1`)

**Estado: só a porta existe.** Autenticação, escopo e emissão de token estão no ar; **nenhuma fonte
é chamável por API ainda** — falta o endpoint de consulta, o envelope de resposta e a cobrança.

O contrato que o cliente integra é `Authorization: Bearer <token>` com **escopo por fonte**
(`consultas:{slug}`) — padrão de mercado (RFC 6750; Stripe restricted keys, GitHub fine-grained
PAT). O Sanctum é apenas a implementação: trocá-lo um dia não é quebra de contrato.

| Rota | O que faz |
| --- | --- |
| `GET /v1/token` | Introspecção da própria credencial. Não cobra e não chama origem nenhuma |
| `/app/apis/tokens` | Emissão e revogação (só o dono da conta) |
| `/app/apis` · `/apis` | Marketplace autenticado e catálogo público |

Invariantes que **não** podem ser afrouxadas sem quebrar o modelo de segurança:

- 🔴 **`config('sanctum.guard')` fica vazio.** O default do pacote é `['web']`, e o guard do Sanctum
  tenta a sessão **antes** do bearer: com `web` na lista, um cookie de browser autenticaria a API
  sem token nenhum e o `TransientToken` concederia **todos** os escopos.
- **O token pertence à conta, não ao usuário.** Quem sai da empresa não leva a integração junto.
- **O escopo emissível deriva do catálogo** (`App\Support\Api\EscoposApi`), nunca de uma lista
  mantida à mão. Fonte sensível fica de fora por **ausência de escopo**, não por gate.
- **Curinga `*` é recusado em duas camadas** — o serviço nunca grava e o middleware barra na porta.
- **Token em query string é recusado explicitamente**, não ignorado: a URL vaza em log de proxy e
  no `Referer`.
- **`/v1` mora na raiz**, não sob `/api` — aquele prefixo já é do health check e dos webhooks do
  Mercado Pago.

> ⚠️ **Adicionar dependência derruba a produção inteira.** `vendor/` vem da imagem e `app/` vem de
> bind-mount: o código novo entra em produção ao salvar, o pacote só no rebuild. Chamada de classe
> de pacote novo em código de boot precisa de `class_exists()`; trait em model quente exige rebuild
> junto.

Contrato completo, incluindo as fases ainda não implementadas:
[`docs/plataforma/api/padrao-de-implementacao.md`](docs/plataforma/api/padrao-de-implementacao.md).

---

## Custo de fornecedor e margem

O custo real de cada chamada externa (`header.price`) é gravado em `provedor_custos` pelo
`ProviderObservado` — o mesmo decorator onde vive a camada de saúde, porque é por onde **toda**
chamada paga passa.

- **Saldo do RI Digital (ONR)**: lido no portal por RPA, e só sob clique (cada leitura é uma corrida
  de browser).
- **Saldo da InfoSimples**: eles não expõem endpoint de saldo, então é **derivado** — último marco
  conferido menos o gasto do ledger. A estimativa é sempre otimista, e a tela a rotula como tal.
- **Margem por fonte**: cruza o custo com `consulta_lotes.creditos_cobrados`. Custo zero é tratado
  como **não medido**, nunca como lucro.
- Alerta por e-mail em limiar configurável (`config/provedores.php`); **avisa e continua vendendo** —
  quem tira fonte do ar é o breaker de saúde, não o caixa.

---

## Modelo de dados

PostgreSQL, 64 models, agrupados por contexto:

| Contexto | Models principais |
| --- | --- |
| Identidade e acesso | `User`, `Account`, `AccountMember`, `AccountInvitation`, `AccountActivityLog` |
| Carteira e cobrança | `SaldoTransacao`, `MercadoPagoPayment`, `RecargaAutomatica`, `AccountSubscription`, `SubscriptionPlan` |
| Cadastro fiscal | `Cliente`, `Participante`, `ParticipanteGrupo`, `ParticipanteScore` |
| Documentos EFD | `EfdImportacao`, `EfdNota`, `EfdNotaItem`, `EfdApuracaoIcms`, `EfdApuracaoContribuicao`, `EfdRetencaoFonte`, `EfdDivergencia`, `EfdCatalogoItem` |
| Documentos XML | `XmlImportacao`, `XmlNota`, `XmlNotaItem` |
| Consultas | `ConsultaLote`, `ConsultaResultado`, `ConsultaPendencia`, `ConsultaKit`, `Certidao`, `CertidaoPedido` |
| Clearance | `NfeConsulta`, `CteConsulta`, `CertificadoDigital` |
| Monitoramento | `Processo`, `ProcessoMovimentacao`, `ProcessoAlteracao`, `ProcessoVinculo`, `VigilanciaParte`, `MonitoramentoAssinatura`, `MonitoramentoConsulta`, `MonitoramentoPlano` |
| Cálculos | `CalculoAtualizacao`, `LancamentoAtualizacao`, `CalculoCustoProcesso`, `ItemCustoProcesso`, `IndiceEconomicoCache` |
| Operação | `Alerta`, `AlertaAuditoria`, `IntegracaoStatus`, `AdminPendencia`, `AdminActionLog`, `FonteSaudeEvento`, `FontePreco` |
| LGPD | `ConsentLog`, `PrivCpfCadastro`, `PrivCpfOperacao`, `PrivCpfRelacionamento` |

---

## Stack

| Camada | Tecnologia |
| --- | --- |
| Backend | PHP 8.2+ · Laravel 12 |
| Banco | PostgreSQL 16 |
| Fila / cache / sessão | Driver `database` (Redis opcional) |
| Frontend | Blade · Tailwind CSS 4 · Vite 7 · JavaScript sem framework |
| Tempo real | Server-Sent Events |
| PDF / planilha | dompdf · OpenSpout |
| Testes | Pest 4 |
| Estilo de código | Laravel Pint |
| Empacotamento | Docker (multi-stage) · Nginx · PHP-FPM · Supervisor |
| Borda | Traefik com TLS automático |

---

## Rodando localmente

Os exemplos desta seção se destinam a uma instalação isolada. Na VPS de produção, use o [fluxo de worktree e testes](docs/README.md#projetos-na-vps).

### Pré-requisitos

PHP 8.2+, Composer, Node.js 20+ e uma instância PostgreSQL acessível.

### Ambiente local

```bash
cp .env.example .env
# ajuste DB_* e APP_URL antes de seguir

composer setup   # install + key:generate + migrate --force + npm install + npm run build
composer dev     # servidor, worker de fila e Vite em paralelo
```

> `composer setup` executa `php artisan migrate --force`. Confirme que o `.env` aponta para o banco correto antes de rodar.

### Ambiente containerizado

O `docker-compose.yml` define os papéis de execução:

| Serviço | Papel | Perfil |
| --- | --- | --- |
| `app` | Nginx + PHP-FPM (HTTP) | padrão |
| `scheduler` | `schedule:work` | padrão |
| `worker` | `queue:work` | `worker` |
| `app-test` | runner de testes e lint (imagem com devDependencies) | `test` |
| `mailpit` | captura de e-mail em desenvolvimento | padrão |

```bash
docker compose up -d                        # app + scheduler + mailpit
docker compose --profile worker up -d       # inclui o worker de fila
docker compose --profile test up -d app-test
```

Build de assets de produção:

```bash
npm run build
```

---

## Testes

Suíte em Pest, 574 arquivos entre `tests/Unit` e `tests/Feature`.

```bash
composer test                                    # config:clear + artisan test
./vendor/bin/pest                                # execução direta
./vendor/bin/pest tests/Feature/Consultas        # subconjunto
./vendor/bin/pest --filter=CndFederal
```

No ambiente containerizado, a suíte roda no serviço `app-test` — a imagem de produção instala dependências com `--no-dev` e não contém Pest:

```bash
docker compose --profile test exec app-test ./vendor/bin/pest
```

**Isolamento de banco.** O `phpunit.xml` força a conexão de teste, e o serviço `app-test` fixa `DB_DATABASE` no banco de testes por variável de ambiente — variável real vence o `.env` no Dotenv do Laravel. Existe um teste-guarda que aborta a suíte se o ambiente resolvido não for o de teste, para que `RefreshDatabase` jamais alcance dados reais.

**Determinismo.** Toggles operacionais (fontes pausadas, allowlists de teste, gates de liberação) são neutralizados no ambiente de teste, evitando que configuração de produção altere o resultado da suíte.

---

## Qualidade de código

```bash
./vendor/bin/pint          # aplica o estilo
./vendor/bin/pint --test   # verifica sem alterar
```

Convenções em vigor:

- Nomenclatura de domínio em português; termos técnicos de framework em inglês.
- Regra fiscal em service, nunca em controller ou view.
- Chamada a fonte externa sempre atrás de contrato, com classificação explícita do retorno.
- Migration nova exige alinhamento prévio — o conjunto atual é mantido de forma consolidada.
- `public/build/` é artefato de build, não código-fonte.

---

## Topologia de deploy

Papéis principais da OficialData. As filas têm réplicas e imagens que podem variar por serviço. Confira o estado real com `docker ps` e o Compose do projeto antes de recriar contêineres.

```
                  ┌──────────────┐
   HTTPS ────────▶│  app         │  Nginx + PHP-FPM
                  ├──────────────┤
                  │  worker      │  queue:work  (jobs longos)
                  ├──────────────┤
                  │  scheduler   │  schedule:work (rotinas periódicas)
                  └──────┬───────┘
                         │
                  ┌──────▼───────┐
                  │  PostgreSQL  │  rede interna, sem porta exposta
                  └──────────────┘
```

Pontos relevantes para operação:

- O banco fica em rede interna própria, sem publicação de porta no host.
- TLS é terminado na borda (Traefik, certificado automático); a aplicação confia em proxy via `TRUSTED_PROXIES` e restringe host por `TRUSTED_HOSTS`.
- O worker usa `--tries=3` com timeout ampliado: os jobs de consulta são idempotentes em retentativa, pulando fontes já persistidas e sem recobrar.
- `php artisan about`, `migrate:status`, `queue:failed` e `schedule:list` são os comandos de diagnóstico de rotina.

---

## Segurança e privacidade

- Autenticação de sessão do Laravel, cookie `Secure` em produção e `SESSION_ENCRYPT` configurável.
- Área administrativa isolada por middleware próprio, com registro de ações em `AdminActionLog`.
- Limites por plano aplicados no servidor (`app/Services/Entitlements/`) — o front nunca é fonte de verdade para permissão ou cota.
- Webhook de pagamento valida assinatura HMAC e nunca movimenta saldo pelo corpo da requisição: consulta a API do provedor e libera saldo de forma idempotente.
- Segredos vivem apenas em variáveis de ambiente; `.env`, chaves e certificados estão fora do versionamento.
- LGPD: registro de consentimento, rotina agendada de exclusão e separação dos dados de CPF em estruturas dedicadas.
- Massa de teste com dado fiscal real não é versionada; o teste correspondente é ignorado automaticamente na ausência do arquivo.

---

## Desenvolvimento

Este é um repositório de produto proprietário. Não há processo aberto de contribuição externa.

Para quem trabalha no código, antes de abrir um pull request:

```bash
./vendor/bin/pint --test
./vendor/bin/pest
```

Mudanças pequenas, com teste que descreve o comportamento pretendido, e sem alargar o escopo do que foi pedido.

---

## Licença

Software proprietário. Todos os direitos reservados. Ver [LICENSE](LICENSE).

O uso, cópia, modificação ou distribuição deste código sem autorização expressa por escrito do titular é proibido.
