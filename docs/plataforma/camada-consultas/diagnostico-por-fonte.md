---
status: concluido
atualizado: 2026-08-21
owner: agente executor (Claude), 2026-07-30
tags: [plataforma, camada-consultas, diagnostico-por-fonte]
---

# Diagnóstico de erro por (código, FONTE), não só por código

> **Status:** ✅ IMPLEMENTADA — F1–F5 entregues em 2026-07-30 (26 testes novos, suíte verde)
> **Owner:** agente executor (Claude), 2026-07-30
> **Backlog:** entrada "Expansão das consultas avulsas" em [`../../backlog.md`](../../backlog.md)

## O problema, em uma frase

O mesmo código de erro do InfoSimples significa **coisas diferentes em origens diferentes**, mas o
produto traduz esse código com **uma tabela única e global** — então, em toda fonte cuja origem usa o
código com outro sentido, o cliente paga a consulta e recebe uma orientação **errada**.

Caso que provou (smoke pago de 2026-07-30, `receita-federal/nirf`, R$ 0,26):

| | `620` no GOV.BR (`mte_certidao_debitos`, `pge_sp_cndt`, JUCESP) | `620` na Receita Federal (`nirf_imovel`) |
|---|---|---|
| O que a origem quis dizer | "autorize este serviço uma vez no gov.br" | "não tenho dados suficientes sobre este imóvel" |
| Ação do usuário | existe, e resolve | **não existe** |
| O que a tela dizia | correto | *"Bloqueada na origem — normalmente falta uma autorização prévia no portal do próprio órgão"* |

O cliente pagou R$ 0,26 e foi mandado resolver algo que não existe. Foi corrigido **na classe**
(`NirfImovelFonte::normalizar()`, commits `70d54b9`/`7cd1b7c`) — remendo certo para uma fonte, e
insuficiente para o produto: **a próxima fonte com a mesma armadilha repete o erro**, e ninguém vai
lembrar de olhar.

Não é hipótese distante. A mesma divergência já apareceu em:

- **`611`** — na CND Federal significa "a RFB não conseguiu emitir pela internet" (regra dura:
  INDETERMINADO, nunca irregular); em outras origens é dado incompleto genérico.
- **`612`** — em `cenprot_sp_protestos` é "nada consta" com abrangência declarada; em `pref_sp_ccm` é
  "cadastro não encontrado", que **não** equivale a certidão negativa; em `jucesp_nire_socio` é "não
  achei empresa", que é informação, não regularidade.
- **`606`/`607`** — quase sempre "nossa integração está desatualizada", mas em `antecedentes_sp` é
  "o RG não é paulista", que é do usuário e tem conserto.

## Estado atual (o que existia antes desta task — mantido como registro do diagnóstico)

São **duas superfícies**, as duas chaveadas SÓ por código, e as duas erram juntas:

| Superfície | Onde | O que decide |
|---|---|---|
| Texto do card de falha | `ResultadoDetalhePresenter::DIAGNOSTICO_CODIGO` (mapa `código => [rótulo, texto]`) consumido por `erroCert()` | o que o cliente LÊ |
| Oferta de reconsulta | `config('consultas.retry.codigo_motivo')` → `consultas.retry.motivos` → `RetryConsultaService::reconsultaUtil()` | se aparece o botão "Reconsultar" e a orientação/ícone |

Observações que o executor precisa ter em mãos antes de mexer:

- `erroCert()` já tem **um caso especial hardcoded** (`608`, antecedentes PF). Ele é a prova de que a
  necessidade existe e de que hoje ela é resolvida com `if` no presenter — que não escala.
- O erro chega ao presenter em `_fontes_erro[chave]`, no shape
  `{origem, codigo, status, tentativas}` (aceita string legada).
- A taxonomia de retry tem **dois eixos** por motivo: `responsavel`
  (`origem|usuario|plataforma|provedor`) e `reconsulta_util` (bool). É ela que decide se o botão
  aparece — errar aqui **cobra do cliente uma repetição que falha igual**.
- Existem interfaces ortogonais a `Fonte` já em uso: `FontePaginada`, `FonteDuasEtapas`,
  `FonteEntregaEmail`. **Este é o padrão da casa** para capacidade opcional — não mexer na interface
  `Fonte`, que obrigaria as ~60 classes existentes a implementar método novo.

## O que fazer

Deixar a **fonte** declarar o significado dos códigos que ela reinterpreta, e as duas superfícies
perguntarem à fonte antes de cair no mapa global.

### Contrato proposto

```php
namespace App\Services\Consultas\Contracts;

interface FonteComDiagnostico
{
    /**
     * Como ESTA fonte interpreta um código de erro da origem. `null` = "use o diagnóstico global".
     *
     * @return array{
     *     rotulo: string,            // título curto do card
     *     texto: string,             // o que aconteceu + de quem é a ação (regra de redação abaixo)
     *     reconsulta_util?: bool,    // sobrescreve consultas.retry; ausente = mantém o global
     *     responsavel?: string,      // origem|usuario|plataforma|provedor
     * }|null
     */
    public function diagnosticoDe(int $codigo, array $raw = []): ?array;
}
```

`$raw` entra porque, em algumas origens, o mesmo código muda de sentido conforme a mensagem
(`errors[]`) — a fonte é o único lugar que sabe ler isso sem virar `if` no presenter.

⚠️ **`$raw` tem duas procedências (2026-08-21).** Na EXECUÇÃO é a resposta bruta do provedor. Na
RENDERIZAÇÃO do card, passou a ser o registro fino de `_fontes_erro`
(`{origem, codigo, status, tentativas, reconciliado?}`) — antes chegava vazio. A mudança nasceu do
`605` do cartório, onde o diagnóstico precisa variar com um fato descoberto DEPOIS da chamada: se a
reconciliação em `matric/lista` confirmou que nada foi protocolado, o texto pode afirmar que nenhum
emolumento foi cobrado; se não confirmou, não pode. As duas procedências nunca têm as mesmas chaves,
então override que lê `errors[]` continua devolvendo `null` na renderização, exatamente como antes.

### Fases

- [x] **F1 — Interface + resolver único.** Criar `FonteComDiagnostico` e um
      `DiagnosticoFonteResolver` (ou método no presenter que consulte o `FonteRegistry`) que devolve:
      diagnóstico da fonte se ela implementar a interface e responder não-nulo; senão, o global de
      hoje, **byte a byte igual**. Nenhuma mudança de texto para fonte sem override.
- [x] **F2 — Presenter usa o resolver.** `erroCert()` passa a perguntar ao resolver antes de aplicar
      `DIAGNOSTICO_CODIGO`. O `if ($codigo === 608)` hardcoded migra para
      `AntecedentesPfFonte::diagnosticoDe()` — sai do presenter, vai para quem conhece a origem.
- [x] **F3 — Retry usa o resolver.** `RetryConsultaService::motivoDe()`/`reconsultaUtil()` passam a
      aceitar a chave da fonte e respeitar `reconsulta_util`/`responsavel` do override. Sem isso a
      tela continua oferecendo "Reconsultar" onde repetir **é cobrado e falha igual**.
- [x] **F4 — Migrar os overrides que já existem espalhados.** Hoje cada um resolve à sua maneira:
      `NirfImovelFonte::normalizar()` (620 = dados insuficientes), o `608` do presenter, o `620` de
      autorização gov.br (`Concerns\CredencialGovBr` + `FonteGovBrInfoSimples`), o `611` da CND
      Federal. Todos passam a declarar `diagnosticoDe()`; comportamento visível **não muda**.
- [x] **F5 — Guard que impede a próxima fonte de repetir o erro.** Teste que varre o `FonteRegistry`
      e falha quando uma fonte implementa `FonteComDiagnostico` com shape inválido (código fora de
      600–699, `rotulo`/`texto` vazio, `responsavel` fora do enum). Mais uma linha no rito de fonte
      nova (ver "Como fica o rito", abaixo).

## Regras duras (não negociáveis)

1. **Fallback intocado.** Fonte que não implementa a interface tem de renderizar exatamente o texto
   de hoje. Esta feature não é uma revisão de copy — é um ponto de extensão.
2. **Nunca inventar veredito.** Diagnóstico explica a FALHA; não vira "Positiva"/"Negativa". Recusa da
   origem não é apontamento contra o alvo (foi o bug do `certidao_tcu` e o do falso "nada consta").
3. **Preservar a mensagem da origem.** O texto do override pode contextualizar, mas a frase literal do
   `errors[]` continua visível — é a evidência do que o cliente pagou.
4. **Nunca sugerir repetição inútil.** Regra de redação já vigente: primeiro de quem é o problema,
   depois se adianta repetir. `606/607/608/619/620` são **billable**: repetir cobra de novo.
5. **Dinheiro é o teste final.** Se o override muda `reconsulta_util` para `true`, tem de estar certo
   que a repetição pode dar certo. Na dúvida, `false` — o usuário sempre pode consultar de novo pelo
   fluxo normal, mas ninguém devolve o que foi cobrado à toa.

## Como fica o rito de fonte nova (a parte que "vale para o futuro")

Hoje o rito manda registrar 4 coisas no presenter (ORDEM, braço do `match`, sigla, bucket) — está em
[`../../verticais/advocacia/`](../../verticais/advocacia/README.md) § "Frontend: os 4 registros". Esta spec acrescenta o
**5º registro**, e ele só é obrigatório quando a origem reinterpreta algum código:

> **5. Diagnóstico próprio.** Ao ler o contrato da origem no painel, conferir a tabela de códigos:
> se `611`, `612`, `620`, `606` ou `607` significarem nesta origem algo diferente do global,
> implementar `FonteComDiagnostico::diagnosticoDe()` na classe. Se significarem o mesmo, não
> implementar nada — o global cobre.

Onde documentar depois de implementar: **feito** — o rito de "Plugar uma fonte nova" em
[`../../verticais/advocacia/`](../../verticais/advocacia/README.md) ganhou o passo **6. Diagnóstico próprio**
(Testes e Gate viraram 7 e 8), e [`../../provedores/infosimples/`](../../provedores/infosimples/README.md) ganhou,
logo abaixo da tabela de códigos, o aviso de que ela é o sentido PADRÃO + uma tabela das
reinterpretações já declaradas em classe (o doc de contrato é onde o próximo agente olha antes de
gastar dinheiro).

## Testes

- **Unit do resolver:** fonte sem override devolve o texto global; fonte com override devolve o dela;
  override que retorna `null` para o código X cai no global; código desconhecido cai no default atual.
- **Regressão de texto:** snapshot dos textos atuais para ao menos 5 códigos (`601`, `606`, `608`,
  `615`, `620`) em uma fonte sem override — falha se alguém "melhorar" o copy sem querer.
- **NIRF:** `620` continua INDETERMINADO com a mensagem da Receita (hoje coberto em
  `tests/Unit/Advocacia/FontesRuraisTest.php`; migrar a asserção para o novo caminho sem perder a
  cobertura).
- **GOV.BR:** `620` continua "autorize uma vez no gov.br" **com** a URL de autorização.
- **Retry:** fonte cujo override marca `reconsulta_util = false` NÃO oferece o botão; fonte sem
  override mantém o comportamento de hoje.
- **Guard de shape** (F5), rodando sobre o registry inteiro.

Rodar sempre no container de teste:
`docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Advocacia tests/Unit/Consultas tests/Feature/Consultas'`.

## Decisões já tomadas

- **2026-07-30** — o significado do código pertence à FONTE, não ao presenter. Presenter e retry
  consultam; a fonte declara. Motivo: `if ($codigo === 608)` dentro do presenter já mostrou que a
  alternativa é acumular exceções num arquivo que ninguém lê ao criar a fonte seguinte.
- **2026-07-30** — interface ortogonal (`FonteComDiagnostico`), no padrão de `FontePaginada`, em vez
  de método novo em `Fonte` — que forçaria ~60 classes a implementar algo que 95% delas não precisa.

## Decisões fechadas na implementação

### O override muda o TEXTO e a AÇÃO; o ESTADO continua sendo do `normalizar()`

Era a decisão deixada em aberto de propósito. Fechada como a recomendação sugeria, e por três
motivos que só ficaram nítidos com o código na mão:

1. **Quem persiste decide o estado.** `normalizar()` roda uma vez, na consulta, com o `raw` inteiro
   em mãos, e o que ele devolve vira o bloco em `resultado_dados` — que alimenta `certidoes`, o
   score, o badge e o rollup do lote. `diagnosticoDe()` roda na LEITURA, a partir do registro fino
   que sobrou em `_fontes_erro` (`{origem, codigo, status, tentativas}`). Deixar a renderização
   mudar estado criaria dois donos da mesma verdade, e o card passaria a discordar do banco.
2. **O `raw` não sobrevive.** A distinção mais cara — o `620` de autorização gov.br × o `620` de
   dado inválido — só se faz lendo `errors[]`. Na hora do card essa mensagem não existe mais. Um
   estado decidido ali seria decidido com menos informação do que o `normalizar()` tinha. (Desde
   2026-08-21 o `_fontes_erro` chega inteiro ao override — mas isso é MAIS contexto para o texto,
   não autorização para decidir estado: a divisão acima segue valendo.)
3. **O retry também consulta o diagnóstico**, e retry não tem nada que mexer em estado de bloco.

Consequência prática: o `620` do NIRF continua virando `INDETERMINADO` dentro da classe (como saiu
em `70d54b9`), e o override só garante que, se o card de FALHA aparecer por qualquer caminho, o
texto não volte a mandar autorizar num portal inexistente. As duas formas de resolver deixaram de
competir: cada uma responde por uma coisa.

### O override vale como veto de reconsulta; o `reconsulta_util` global segue informativo

`pendentesRetry()` passa a mover para `inelegiveis` (motivo `reconsulta_inutil`) a fonte cujo
override declara `reconsulta_util => false`. O global NÃO ganhou esse poder, embora vários códigos
já o marquem `false` no config.

A assimetria é deliberada: hoje o `620` global é `false` e a fonte segue elegível — porque em muitas
origens repetir DEPOIS de corrigir o cadastro funciona, e tirar o botão de todas elas seria uma
mudança de comportamento que esta task não pediu (e que ninguém auditou fonte a fonte). O override,
ao contrário, é uma afirmação específica de quem leu o contrato daquela origem. Quem assina, veta.

### Quem declara `reconsulta_util` é só quem tem evidência PAGA — hoje, o NIRF

Na entrega da F4 (`7699bbe`) **nenhum** dos quatro migrados declarou o eixo: o veto nasceu
implementado, testado e sem dono, porque declarar `false` sem evidência remove um caminho que hoje
funciona. Regra 5 puxa nos dois sentidos — não cobrar repetição inútil, mas também não amputar o que
não se auditou.

Durou até o primeiro olhar na tela. O card do NIRF afirmava *"Repetir a consulta é cobrado e devolve
a mesma resposta"* com o botão **Reconsultar** logo abaixo da frase: o cliente lê, clica no que está
à mão e paga R$ 0,26 pelo mesmo erro. Texto e oferta não podem discordar dentro do mesmo card.

`nirf_imovel` passou a declarar `reconsulta_util => false` em `222b6c3` — é a única fonte com
evidência **paga** de que a repetição é inútil (smoke de 2026-07-30: a Receita não tem dados
suficientes sobre o imóvel, e a regularização é presencial). `cnd_federal`, `antecedentes_pf` e a
família GOV.BR seguem omitindo o eixo, e por bons motivos: no `608` dos antecedentes, corrigida a
ficha, repetir FUNCIONA; no `620` do gov.br, autorizada a primeira vez, repetir FUNCIONA.

**Critério para a próxima:** declarar o eixo exige (a) evidência de que a causa não muda sozinha e
(b) um texto que já diga isso ao cliente. Texto que promete "não adianta repetir" sem o veto é um
card que se contradiz; veto sem o texto é um botão que some sem explicação.

## Objeções e divergências registradas (não implementadas)

Escritas aqui em vez de viradas em código, porque a **regra dura 1** congela a copy global e esta
task é ponto de extensão, não revisão de texto.

- **O `608` global tem cara de `antecedentes_pf`.** O texto que TODA fonte renderiza hoje fala em
  "nome, nome da mãe e data de nascimento" e manda corrigir a ficha do alvo. Foi escrito para a PF.
  Ele foi preservado byte a byte no `DiagnosticoFonteResolver` e passou a ser declarado também por
  `AntecedentesPfFonte` (dona real dele), com um teste travando a igualdade entre os dois enquanto
  ambos existirem. **Recomendação de follow-up:** neutralizar o global (algo como "a origem recusou
  os dados enviados") e deixar o específico só na fonte. Muda copy → precisa de decisão do dono.
- **`608` nas fontes GOV.BR pode ser a credencial do SOLICITANTE, não o dado do alvo.** Nessas
  fontes o login vai em cada chamada; um `608` de login renderiza hoje "corrija a ficha do alvo",
  que é orientação errada — e o alvo não tem o que corrigir. **Não foi declarado override**: o
  `608` também pode ser o CPF/CNPJ do alvo, e sem evidência (nenhuma chamada paga nesta task) o
  texto novo poderia errar na direção oposta. Registrado em `docs/infosimples/README.md`.
- **O `620` da `cnd_federal` significa "emita para o CNPJ da matriz"** (está comentado em
  `CndFederalFonte::params()`). Não virou override porque o `params()` já manda sempre a matriz —
  o `620` que sobrar tem outra causa, e um texto sobre matriz confundiria mais do que ajuda.
- **`612` divergente em `pref_sp_ccm` e `jucesp_nire_socio`** (a spec já apontava): não virou
  override porque `612` não é falha — vira veredito no `normalizar()`, e portanto nem chega ao card
  de erro. É problema de vocabulário de veredito, não de diagnóstico; fica para a task certa.

## Decisões em aberto

- **Vale expor o override no admin** (`/app/admin/fontes`) para ajuste sem deploy? Fica de fora do
  escopo até alguém pedir — texto de erro não muda com a frequência de um preço.

## Log de progresso

- 2026-08-16 — Eixo interno `responsavel` renomeado de marca para o termo neutro `plataforma`.

- 2026-07-30 — **veto do NIRF ligado** (`222b6c3`, outra sessão): `nirf_imovel` declara
  `reconsulta_util => false`. O mecanismo da F3 saiu pronto e sem dono; o card ficou dizendo "não
  adianta repetir" ao lado do botão que repete. Fecha a ressalva registrada abaixo — a seção
  "Nenhum override da F4 declara `reconsulta_util`" virou o critério de quando declarar.

- 2026-07-30 — **F1–F5 implementadas.** Zero chamada externa (nenhum código 6xx foi provocado: os
  testes montam o `raw` na mão a partir do que já está documentado). Suíte dos 4 diretórios verde:
  **853 testes / 4092 asserções** (eram 827 — 26 novos).

  Código:
  - `app/Services/Consultas/Contracts/FonteComDiagnostico.php` — interface ortogonal (F1);
  - `app/Services/Consultas/DiagnosticoFonteResolver.php` — resolver único + tabela GLOBAL, que
    saiu do presenter (`const DIAGNOSTICO_CODIGO`) e veio inteira para cá, texto por texto (F1);
  - `ResultadoDetalhePresenter::erroCert()` — consulta o resolver; o `if ($codigo === 608)` morreu,
    e a precedência dele (antes do ramo "órgão fora do ar") foi preservada no ponto do override (F2);
  - `RetryConsultaService::motivoDe()/reconsultaUtil()` aceitam a chave da fonte; `pendentesRetry()`
    move para `inelegiveis` (motivo `reconsulta_inutil`) quem o override vetar (F3);
  - `FonteRegistry::todas()` — existe para o guarda varrer o catálogo real, não uma lista paralela;
  - overrides declarados por `NirfImovelFonte` (620), `CndFederalFonte` (611), `AntecedentesPfFonte`
    (608) e `Concerns\CredencialGovBr` (620 de autorização, exigindo a mensagem da origem) — as
    classes GOV.BR/JUCESP passaram a declarar a interface (F4).

  Testes: `tests/Unit/Consultas/DiagnosticoFonteResolverTest.php` (resolver + **regressão de texto**
  em 601/606/608/615/620 numa fonte sem override), `DiagnosticoFontesMigradasTest.php` (as 4 fontes
  migradas, estado × texto), `DiagnosticoShapeGuardTest.php` (F5, varre o registry),
  `tests/Feature/Consultas/RetryDiagnosticoFonteTest.php` (veto de reconsulta),
  `tests/Support/FonteDiagnosticoFake.php` (fonte de mentira reutilizável).

  Docs: `docs/advocacia/README.md` ganhou o passo 6 do rito ("Diagnóstico próprio") e
  `docs/infosimples/README.md` ganhou, sob a tabela de códigos, o aviso de que ela é o sentido
  PADRÃO + a tabela de reinterpretações por fonte + as divergências ainda não declaradas.

  **O que o usuário vê de diferente: nada**, exceto nas fontes migradas — e mesmo nelas, só no
  caminho em que o card de FALHA aparece (que hoje o `normalizar()` já evita nas três de veredito).

- 2026-07-30 — spec criada a partir do smoke pago do `receita-federal/nirf` (`620` = "dados
  insuficientes", não "autorize no portal"). O conserto pontual saiu em `70d54b9`/`7cd1b7c`; esta spec
  é o conserto estrutural, para que a fonte nº 60 não repita o mesmo erro.
