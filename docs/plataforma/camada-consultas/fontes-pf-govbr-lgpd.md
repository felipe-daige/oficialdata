---
status: concluido
atualizado: 2026-08-18
owner: OficialData
tags: [plataforma, camada-consultas, fontes-pf-govbr-lgpd]
---

# Handoff — Fontes PF, GOV.BR e safeguard LGPD (consulta avulsa)

> **Status:** entregue e EM PRODUÇÃO (2026-07-24). Este doc é o handoff para o próximo agente
> continuar. Commits `719b3fa`→`f5f2738` na branch `feat/troca-plano-proration-limites-admin`.
> **Precede:** code review (o Felipe roda a seguir). Ler ANTES de continuar qualquer trilha.

## 0. Contexto em uma frase

A consulta avulsa (`/app/consultas` → `ConsultaController::executarFontes`) passou a aceitar
**CPF** como alvo (antes CNPJ-only), ganhou **21 fontes PF** em produção, um **safeguard LGPD**
para dado sensível, e o **pipeline GOV.BR** (login do solicitante) provado com o SIGEF.

## 1. O que está NO AR (não mexer sem motivo)

### 21 fontes PF selecionáveis em produção
- **10 nativas PF+PJ** (`ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` no `.env`): `cadastro_pf`,
  `bcb_valores_receber`, `pgfn_devedores`, `tcu_cnp`, `tcu_cni_inidoneo`, `tcu_cni_inabilitado`,
  `inpi_marcas_titular`, `ibama_embargos`, `ibama_debitos`, `ibama_regularidade`.
- **9 ramos PF de fontes PJ-existentes** (`ADVOCACIA_FONTES_PF_LIBERADAS`): `cnd_federal`, `cndt`,
  `certidao_stj`, `certidao_trf`, `certidao_mpt`, `certidao_mpf`, `improbidade`, `ceis`, `cnep`.
- **2 sensíveis** (`ADVOCACIA_ANTECEDENTES_PF_HABILITADO` / `_MANDADO_PRISAO_HABILITADO` = true):
  `antecedentes_pf`, `mandado_prisao` — só rodam com o safeguard (§4).
- **1 GOV.BR**: `sigef_parcelas` (§5).

Todas com params CONFIRMADOS por smoke pago (contratos em
`docs/infosimples/README.md` §3.1.1/3.1.2).

## 2. Arquitetura — como plugar uma fonte nova (padrão da casa)

1 fonte = **1 classe `Fonte` + normalizer + registrar + config + smoke + teste**.

- **Classe:** `app/Services/Consultas/Fontes/Advocacia/{Nome}Fonte.php`. Estende
  `FonteCertidaoInfoSimples` (certidão single-call), `FonteListaInfoSimples` (lista: nada consta =
  Negativa, registros = Positiva), ou `FonteGovBrInfoSimples` (exige login gov.br — §5).
- **Contrato:** `chave()`, `slug()`, `custoCreditos()`, `aceitaPessoa()` (['PF'],['PJ'],['PF','PJ']),
  `params($alvo)`, `aplicavelPara($alvo)` (billable-safe: valida ANTES de chamar), `mapearSucesso()`.
- **`aceitaPessoa()`:** fonte NOVA usa `['PF','PJ']` fixo (já smokada). NÃO usar
  `tiposPessoaComPfValidado()` — esse é o gate de RAMO-PF das fontes PJ-existentes (lê
  `fontes_pf_liberadas`). Confundir os dois = fonte some do catálogo (bug corrigido em `f5f2738`).
- **Registrar:** `app/Providers/AppServiceProvider.php` (lista de `new ...Fonte`).
- **Config:** `consultas.fonte_nome.{chave}`, `consultas.fonte_etapa.{chave}` (grupo do strip SSE),
  `consultas.fontes.{chave}` (custo, env-overridável). Grupo da tela em `advocacia.grupos`.
- **Gate de smoke:** fontes novas ficam atrás de `validadaParaPublico()` (`pronta()` só true se a
  chave está em `advocacia.fontes_publicas_liberadas`). Abrir SÓ após smoke confirmar params.
- **Vitrine sem classe:** `advocacia.catalogo_fontes.{chave}` cria card "em manutenção"
  (`selecionavel=false`) para fonte planejada mas sem classe. Ao criar a classe, o card vira real.

### Ferramenta de smoke (reutilizável, NÃO cobra saldo)
```
php artisan consulta:smoke-fonte {chave} --cpf=X | --cnpj=Y \
  [--birthdate=AAAA-MM-DD --nome= --nome-mae= --nome-pai= --uf= --ano= --abertura= --com-cadastro --force]
```
- Chama 1 fonte no InfoSimples, imprime contrato cru (code, header.price/billable, errors[],
  chaves de data[0]), bypassa `pronta()` (valida ANTES de abrir o gate). NÃO cobra saldo, NÃO persiste.
- **Trava anti-cobrança:** setar `CONSULTAS_INFOSIMPLES_TESTE_{CPFS,CNPJS}` = só aquele documento
  passa; qualquer outro é bloqueado sem chamar. O comando avisa se a allowlist não cobre.
- `--com-cadastro` (PJ): roda minhareceita antes e injeta uf/município/razão/abertura no alvo —
  espelha o lote real (onde o cadastro roda junto e alimenta as fontes seguintes).
- **CADA chamada gasta ~R$0,20–0,30 REAL. 606/607/608/620 são BILLABLE.** Só rodar com autorização
  explícita do Felipe. CPF de teste dele: `08403652178`, nasc `2002-08-07`, mãe `Samira Devecchi`
  (SEM "Daige"), nome `Felipe Devecchi Daige`. CNPJ teste (HIDRATOP): `97551165000193`.

## 3. Alvo CPF (fundação, `719b3fa`)

- `Fonte::aceitaPessoa()` declara PF/PJ; `FonteRegistry`/`CatalogoFontesAvulsas` filtram a seleção
  pelo `tipo_pessoa` do alvo. `FonteInfoSimplesBase::params` monta `cpf`|`cnpj` por `tipo_pessoa`.
- Alvo PF reusa `Participante` (documento 11 díg, `tipo_documento` auto no `booted()`,
  `scopeSomenteCpf`) + `consulta_resultados`/`certidoes` (já agnósticos ao documento). NÃO há
  entidade PF dedicada (decisão Felipe: "juntar tudo, documento em vez de cpf/cnpj").

### A ficha do alvo PF só passou a EXIBIR o que foi consultado em 2026-08-18

O motor consultava e cobrava PF desde `719b3fa`, mas o **read-side** do perfil descartava CPF em
três pontos — a ficha de `/app/cliente/{id}` e `/app/participante/{id}` vinha vazia mesmo com
consulta paga e bem-sucedida no histórico (cliente 423 em prod: 4 resultados `sucesso`, 6 fontes,
ficha em branco). Consertado:

| Onde | O que fazia | Agora |
|---|---|---|
| `PerfilCnpjSnapshotService::resolver` | `strlen !== 14` devolvia snapshot vazio | aceita 11 e 14 |
| `PerfilConsultaHistoricoService::consultasCnpj` | idem, histórico do perfil vinha vazio | aceita 11 e 14 |
| `perfis/_certidoes.blade.php` | texto fixo "Certidões de CNPJ e cadastros fiscais não se aplicam a pessoa física" | renderiza os blocos PF; título vira **Certidões e Consultas** |
| `MinhaEmpresaController` | `'is_cpf' => false` fixo | `$empresa->is_cpf` (há empresa própria com CPF em prod) |

`Cliente::is_cpf` passou a existir (11 dígitos no documento), espelhando `Participante::is_cpf` e a
regra que `PerfilCnpjViewData::cadastro` já aplicava. Antes o perfil do cliente decidia por
`tipo_pessoa` e o card de cadastro decidia por comprimento — divergiram, a ficha mostrava título de
PJ sobre campos de PF.

O ramo DF-e (`consultasDfe`) segue CNPJ-only de propósito: sem `cliente_id`, um documento de 11
dígitos cairia numa query sem predicado e devolveria o acervo NF-e/CT-e inteiro do usuário.
Regressão coberta em `tests/Feature/PerfilCnpjUnificadoTest.php`.

## 4. Safeguard LGPD (dado sensível, `d8d5790`)

- Fonte sensível (`advocacia.fontes_sensiveis`) na seleção → exige `finalidade_sensivel` (≥10 chars)
  no POST. Sem ela: 422 `requer_finalidade_sensivel`, não cobra. Base legal do sistema
  (art. 11, II, "d") + finalidade + timestamp persistidos em `consulta_lotes.sensivel_*`.
- Autoridade: `CatalogoFontesAvulsas::{chavesSensiveis,selecaoTemSensivel}` + flag `sensivel` no
  `grupos()`. UI: bloco vermelho em `consulta-fontes.js` (`data-sensivel`, textarea obrigatória).
- **Ligar nova fonte sensível:** flip do flag COM o safeguard no ar (nunca sem).
- **Card da declaração reescrito (2026-08-18).** Era um parágrafo vermelho com uma caixa de texto:
  não dizia QUAL consulta puxou a exigência, não mostrava quanto falta para o mínimo e não dava
  ponto de partida — a saída rápida era escrever "consulta" e seguir, que é declaração nenhuma.
  Agora o card nomeia as consultas sensíveis marcadas (chips com `×` que as tiram da seleção ali
  mesmo), conta os caracteres contra o mínimo (`✓ finalidade declarada` quando fecha), oferece três
  exemplos de finalidade que só preenchem campo vazio e imprime base legal + retenção
  (`advocacia.sensivel.retencao_dias`). O mínimo agora vem do `data-minimo` renderizado pelo blade a
  partir de `advocacia.sensivel.finalidade_min` — o `10` deixou de estar escrito no JS em 3 lugares.
- **Gotcha caro:** `antecedentes_pf` dá 608 BILLABLE se nome/mãe/nascimento não baterem EXATO com a
  base da PF. O formulário PF de produção DEVE exigir os dados como constam na Receita.

## 5. Pipeline GOV.BR (`fb90d94`→`f5f2738`)

- **FATO:** `login_cpf`+`login_senha` (ou cert A1) são OBRIGATÓRIOS em CADA chamada. A "integração
  no painel InfoSimples" NÃO dispensa via API (provado: `registradores/info-conta` sem cred = 608).
- `FonteGovBrInfoSimples` (base): injeta credencial de `config('consultas.govbr')` + gate `pronta()`
  que exige credencial (sem ela INDISPONÍVEL, não cobra 608). `SigefParcelasFonte` = template.
- **Credencial de SISTEMA no `.env`** (`CONSULTAS_GOVBR_LOGIN_CPF`/`_LOGIN_SENHA`) — FASE DE
  VALIDAÇÃO apenas. Senha gov.br em texto NÃO é solução de prod (abre INSS/Receita/CNH).
  **MIGRAÇÃO planejada:** trocar `credencialGovBr()` pra ler cert A1 por-usuário — a Fonte não muda.
- **UX do 620:** serviço gov.br exige o titular AUTORIZAR manualmente 1x (SIGEF → sigef.incra.gov.br).
  `normalizar` detecta o 620 (msg "autorizar"+"gov.br") → bloco `AUTORIZACAO_PENDENTE` +
  `url_autorizacao`; `CertidaoBadge` = âmbar "Autorização pendente". Por-usuário, na 1ª consulta.

## 6. O QUE FALTA — por trilha (para o próximo agente)

### Trilha A — Replicar GOV.BR (barato, pipeline pronto)
- `sigef_requerimentos`: clonar `SigefParcelasFonte` (mesma base). Smoke com cred de sistema.
- `receita_situacao_fiscal`: idem, MAS **pausada na origem (615)** — esperar despausar.
- **Passo:** classe + registrar + config + `consulta:smoke-fonte` (autorizar Felipe) + abrir gate.

### Trilha B — Fluxo de input por CÓDIGO (destrava várias de uma vez)
O picker atual só seleciona CPF/CNPJ. Estas partem de código de imóvel/parcela — falta UX de input:
- `car_imovel`/`car_demonstrativo` (param `car`), `nirf_imovel` (`cib`/`nirf`),
  `sigef_detalhes_parcela` (código parcela), `onr_mapa_imovel` (CAR/endereço).
- `cafir_imovel` (`cpf`/`cnpj` + `codigo_imovel` CIB opcional), `sncr_ccir`/`spu_imovel`
  (CPF/CNPJ + código) — **estas partem de documento**, encaixam no picker com um campo extra.
- **Passo:** desenhar o input "consultar por código de imóvel" (spec própria); começar por
  `cafir_imovel`/`sncr_ccir`/`spu_imovel` (menos UX nova). Params públicos:
  `infosimples.com/consultas/{car-imovel,receita-federal-nirf,receita-federal-cafir}`.

### Trilha C — Fluxo de input por Nº DE PROCESSO
- `tjrj/tjsc/trf2/trf3/trf5/tse_processos` — input = número de processo (não documento). Falta UX.
- **Bloqueio de dado:** Felipe vai pedir ao sócio 1 nº de processo por tribunal para smoke.
- **Passo:** entry point "consultar por nº de processo" + 1 fonte-template + smoke com nº real.

### Trilha D — ARISP/Registradores (custódia de credencial própria)
- `arisp_matricula`/`arisp_certidao` — credencial do site **Registradores** (email+senha ou cert A1),
  NÃO gov.br (provado 608). Buscar matrícula real = fluxo `pedido→download` (2-etapas).
- As fontes `registradores/{info-conta,matric/lista}` que o Felipe testou são GESTÃO DE CONTA
  (saldo, pedidos do próprio usuário), NÃO investigação de parte — não plugar essas.
- **Passo:** feature de custódia de credencial dedicada (adiada). Só com demanda real.

### Trilha E — Custódia cert A1 por-usuário (migração do GOV.BR)
- Substituir a credencial de sistema (§5) por cert A1 por-usuário: upload `.pfx` + senha, encriptar
  no padrão AES-256-GCM da InfoSimples, passar `pkcs12_cert`/`pkcs12_pass`. `FonteGovBrInfoSimples`
  não muda — só `credencialGovBr()`. Feature de segurança dedicada. Desaconselhado custodiar SENHA
  gov.br (só cert A1). Ver decisão em `docs/infosimples/README.md`.

### Trilha F — Criar alvo avulso (spec pronto, não implementado)
- `docs/consultas/criar-alvo-avulso.md`: digitar CPF/CNPJ novo + associação obrigatória. Destrava o
  uso real das PF (hoje só consulta quem já está no sistema). 5 fases desenhadas, 3 decisões abertas.

### Aguardando terceiros (nada a codar)
- `quitacao_eleitoral`: form de habilitação enviado à InfoSimples (~3 dias úteis).
- `protestos`: conta APROVADA (email) mas endpoint pausado (615) — esperar despausar.
- `falencias`, `ibama_autuacoes`: 615/605 na origem.

## 7. GOTCHAS operacionais (não repetir os erros da sessão)

- **`.env` + `sed -i` troca o INODE** (owner vira claude:claude, www-data para de ler, bind mount
  quebra). Usar **append `>>`** (preserva inode) OU pedir Felipe editar. Se usar sed:
  `sudo chown claude:www-data .env && chmod 640` + `docker compose up -d --force-recreate app worker scheduler`.
- **Config cacheado em prod:** `bootstrap/cache/config.php` existe. Editar `config/*.php` OU `.env`
  NÃO reflete até `php artisan config:cache` (como www-data, `-e HOME=/tmp`) em app+worker+scheduler.
- **Artisan como www-data:** `docker exec -u www-data -e HOME=/tmp` (root deixa view/cache
  root-owned e quebra PHP-FPM em prod).
- **Container de teste:** `.env` de prod montado vaza flags — `ADVOCACIA_FONTES_*_LIBERADAS` e
  `_HABILITADO` neutralizados no `docker-compose.yml` (serviço `app-test`). Testes de "gate vazio"
  zeram os flags explícito. Rodar: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest ...'`.
- **Worker:** restartar (`docker compose up -d --force-recreate worker`) após editar Job/Fonte.
- **Diretiva Blade citada dentro de comentário `{{-- --}}` é COMPILADA.** O compilador processa
  diretivas ANTES de descartar comentários, então uma citação com parêntese (`@` + nome + `(`)
  abre um bloco PHP que o fim de bloco seguinte fecha — e todo o HTML entre os dois vira código e
  some da página, **sem erro nenhum**. Foi o que apagou o chip `cert-chip` (sigla colorida + tooltip
  de cada fonte) de TODA tela que inclui `consulta/partials/detalhe-blocos.blade.php`. Diretiva sem
  parêntese não dispara. Varredura: comentário Blade não pode conter `@nome(`.

## 8. Commits da sessão (ordem)
```
719b3fa fontes PF nativas + expansão avulsa; identidade cliente×participante por movimento
d41e4fb smoke PF pago — comando de smoke + bug falecido do cadastro_pf
52b93d7 smoke-fonte ganha --com-cadastro e --abertura (valida PJ)
7ad9980 liga gate PF em improbidade e certidao_mpt
d8d5790 safeguard LGPD para fonte sensível (declaração + auditoria)
4a1c9f0 smoke-fonte mapeia --uf também para uf_nascimento
fb90d94 fonte GOV.BR (SIGEF parcelas) com credencial de sistema
efc2a85 SIGEF parcelas validado (pipeline GOV.BR provado) + 612=Negativa
9ac16f5 UX do 620 GOV.BR — autorização de 1ª vez vira estado acionável
f5f2738 SIGEF aceitaPessoa fixo em [PF,PJ]
```
Nota: `719b3fa` inclui também a invariante identidade cliente×participante por MOVIMENTO +
reparo de 876 notas órfãs (R$20,2M) — ver memory `project-identidade-cliente-participante-movimento`.

## 9. Memórias relacionadas
`project-consultas-pf-nativas`, `project-consultas-govbr-credencial`,
`project-consultas-fonte-sensivel-lgpd`, `project-consultas-criar-alvo-avulso`,
`project-identidade-cliente-participante-movimento`, `reference-infosimples-endpoints-doc`.
