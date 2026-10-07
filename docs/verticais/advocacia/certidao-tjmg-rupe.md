---
status: concluido
atualizado: 2026-09-16
owner: OficialData
tags: [advocacia, tjmg, certidao, rupe, rpa, captcha, duas-etapas, mg]
---

> **Organização judicial (07/10/2026):** retomar pela [memória por tribunal](../../provedores/tribunais/tjmg.md). Este documento mantém o contexto do produto; disponibilidade e entrega exigem código/config e ledger atuais.

# SDD — Certidão Judicial Cível e Criminal do TJMG (sistema RUPE)

> **Documento de desenho, escrito para ser implementado por quem não estava na sessão da
> descoberta.** O contrato da origem (§2) foi MEDIDO contra o portal real. Onde houver hipótese,
> está marcada como tal.
>
> ⚠️ **O estado corrente é o §0, logo abaixo. Este bloco é só a orientação de leitura.**
>
> **Onde a fonte está (2026-08-28):** as **duas naturezas vendem** — PF e PJ, R$ 1,00, R$ 0,00 de
> origem, comarca escolhível na tela. A **CÍVEL** foi provada em 2026-08-27 (solicitação
> `202608270035507109`); a **CRIMINAL** em 2026-08-28 (solicitação `202608280035512616`,
> "CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA", liberada no mesmo minuto).
>
> **F0–F5 estão entregues.** O defeito que tirou a criminal da venda mais cedo no mesmo dia foi
> isolado e corrigido: não era a ordem dos controles na tela (hipótese medida e refutada), era a
> **espera** — `conferirMontagem` lê o cliente, e o cliente estava certo enquanto a resposta do
> RichFaces ainda não tinha levado a escolha ao bean do servidor (§5.4).
>
> ⚠️ **Veredito, natureza e código de autenticação só existem DENTRO do PDF** — a tela de andamento
> não traz nenhum dos três (§5.4.1). Isso já estava mordendo a cível: certidão limpa saía
> `Indeterminada`.
>
> **F0 (em nome de quem se pede) foi decidida:** não existe termo de uso do RUPE, a cartilha da
> Corregedoria trata o pedido sobre terceiro como o fluxo normal, e **a OficialData assina** — com
> teto, trilha e a criminal como fonte sensível (§7.3).

## Comarca: quem não sabe qual é, não precisa saber (2026-08-31)

**Não existe "todas as comarcas" para pedir** — e não é limitação nossa: o próprio PDF diz que a
certidão *"abrange os processos apenas da comarca pesquisada, com exceção do SEEU"*. Cobrir Minas
inteira seria comprar 298 certidões.

O que dá para resolver é o **usuário não ter de saber**, e essa metade estava pela metade: a tela
casava o nome da cidade com o nome da comarca, o que acerta as **298 sedes** e deixava as outras
**556** com um campo obrigatório em branco e uma lista de 298 nomes para adivinhar — enquanto
`ComarcaTjmg::resolver()` sabia a resposta o tempo todo, no servidor, pelos 853 municípios.

Agora o mapa **município → comarca** viaja para o cliente (`#fontes-comarca-por-municipio`, só as
556 que não são sede, 16 KB) e o campo nasce preenchido para qualquer cidade de Minas: quem cadastra
o alvo em Acaiaca vê **Ponte Nova** escolhida, e só confere. Fora de MG a sugestão continua vazia de
propósito — nome de cidade se repete entre estados, e chutar a comarca mineira homônima cobraria uma
certidão que não fala do alvo.

Guarda: `tests/Feature/Advocacia/CamposAlvoNoFormularioTest.php`.


## 0. Retomada — leia isto primeiro

> **Handoff reescrito em 2026-08-28**, no fim da sessão que levou a fonte à venda **e descobriu que
> metade dela estava errada**. Leia o §0.2 antes de tocar em qualquer coisa.

### 0.1 Estado em uma linha

**As DUAS naturezas estão no ar e vendendo** — cível e criminal, PF e PJ, R$ 1,00, R$ 0,00 de
origem, comarca escolhível na tela.

🟢 **A TRAVA DE PROTOCOLO ESTÁ ABERTA desde 2026-09-03** (`RPA_TJMG_PERMITIR_PROTOCOLO=true`), por
decisão do Felipe: a integração é NOSSA e passou a poder protocolar de verdade. Até aqui ela era
aberta só para um teste e fechada logo depois — **não é mais**. Ver §0.3. A criminal foi provada em produção em 2026-08-28: solicitação
`202608280035512616`, **"CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA"**, liberada no mesmo minuto.

### 0.2 🔴 As três coisas que um novo contexto precisa saber

**1. A causa da entrega errada era a ESPERA, não a tela — e a hipótese que este doc publicava estava
errada.** O pedido criminal de 2026-08-28 (`202608280035508046`) devolveu "CERTIDÃO CÍVEL NEGATIVA".
Duas hipóteses foram publicadas aqui e as duas caíram na medição:

| Hipótese publicada | Veredito |
|---|---|
| O ajax dos selects devolve o rádio ao default | ❌ refutada (2026-08-28, contra o formulário real) |
| A natureza se perde entre o envio do código e o Salvar | ❌ **refutada pelo pedido real**: `escolhas_antes` leu **CRIMINAL** naquele exato ponto |

🟢 **O que sobrou, e é o que explica tudo:** `esperarAjax` era um **sleep cego**
(`waitForNetworkIdle` que nunca assenta, com o estouro engolido por um `.catch`). O CLIENTE mostrava
CRIMINAL — e `conferirMontagem` lê o cliente, por isso passava — enquanto a resposta do RichFaces
que leva a escolha ao **bean do servidor** ainda não tinha chegado. Tela certa, servidor no default.
É por isso que a cível nunca sofreu: `CIVEL` **é** o default.

**2. Nada de veredito, natureza ou código de autenticação existe na tela — só dentro do PDF.**
Medido no pedido criminal real: a tela de andamento traz situação, validade e solicitante, e mais
nada. Enquanto o Laravel lia só a tela, **uma certidão limpa saía `Indeterminada`** e o guarda de
natureza era decorativo. Hoje o RPA extrai o texto do PDF (`textoDoPdf`, streams `FlateDecode`, sem
dependência nova) e devolve `titulo` + `texto` junto do arquivo.

⚠️ **O título da criminal NÃO é "CERTIDÃO CRIMINAL NEGATIVA"** — é **"CERTIDÃO CRIMINAL E DE EXECUÇÃO
PENAL NEGATIVA"**. Casar pela frase inteira reprovaria a entrega certa.

**3. Nada está commitado** — §0.5.

### 0.2.1 O que fazer, em ordem

| # | O que | Por quê |
|---|---|---|
| **1** | **Commitar** | Por caminho, nunca `git add -A` — working tree compartilhado (§0.5) |
| 2 | ✅ **§5.5 FECHADO** | Número da solicitação no log assim que o `confirmar` volta **e** orçamento próprio do job (600 s base, 900 s com TJMG, teto derivado do `retry_after`) |
| 3 | Piloto | Medir frequência de **pendência** e de **homônimo** (§6, riscos 8 e 10) em pedidos de terceiros |

### 0.2.2 O que JÁ está feito (não refazer)

| Entregue em 2026-08-28 | Onde |
|---|---|
| Seletor de comarca na tela (3º campo de escopo, `<select>` das 298) | §4.1 |
| Mapa oficial município → comarca, 853 cidades, zero colisões | §4.2 |
| Aviso de prazo antes da compra (fecha a F5) | §5.3 / `config/advocacia.php` |
| `esperarAjax` com marcador positivo do A4J **e imagem do RPA reconstruída** | §5.4 |
| 🔴 **A comarca é o único controle MUDO da tela** — medido; a medição mora no `seletores.json` | §5.4 |
| Remontagem do formulário na etapa 2 + leitura viva da natureza antes do Salvar | §5.4 |
| Extração do texto do PDF: veredito, natureza e código de autenticação | §5.4 |
| Guarda de natureza no Laravel: documento de natureza errada não é entregue | §5.4 |
| Número da solicitação vai ao log assim que o `confirmar` volta | §5.5 |
| **Criminal de volta à venda**, com PDF real na mão | §5.4 |

### 0.3 A trava de protocolo (custa R$ 0,00, mas cria ato no tribunal)

> 🟢 **ABERTA desde 2026-09-03, nos dois lados.** Antes desta data a instrução aqui era "ligue para
> testar e **desligue de volta ao terminar**". Isso mudou: a decisão do Felipe foi trocar o gate
> para a nossa própria integração, em regime permanente. Quem for fechar de novo, feche
> conscientemente — a fonte continua à venda com a trava fechada (§0.3.1).

Estado conferido em 2026-09-03:

```
.env host                  RPA_TJMG_PERMITIR_PROTOCOLO=true   (inode preservado)
container oficialdata-rpa-1  printenv -> true                 (lê a env no BOOT, exige recreate)
Laravel (app + 3 workers + scheduler)  config('rpa.tjmg.permitir_protocolo') === true
teto diário                20 solicitações
```

⚠️ **Os workers precisam de `queue:restart` além do `config:cache`** — são processos longos e já
tinham bootado com a config antiga. Sem isso o gate abre na tela e continua fechado na fila.

🔴 Protocolar abre uma solicitação real num tribunal, assinada em nome do Felipe. Não tem desfazer.
**Abrir o gate, por si só, não cria ato nenhum** — só permite. O ato nasce quando alguém compra ou
roda o fluxo abaixo.

### 0.3.1 🔴 A fonte fica à venda mesmo com a trava fechada — e isso é de propósito

`CertidaoTjmgFonte::pronta()` **não** olha a trava: checa `rpa.ativo`, o token e a lista de
liberadas. A escolha está no docblock dela e é a mesma da `PesquisaPreviaBensFonte` — o card
aparece no catálogo com o preço certo em vez de sumir sem explicação.

⚠️ **Mas a promessa do docblock não estava sendo cumprida, e foi corrigido em 2026-09-03.** Ele
dizia que "quem tenta executar com a trava fechada recebe um indisponível EXPLÍCITO"; só que
`TJMG_PROTOCOLO_TRAVADO` não está em `RpaClient::CODIGOS_HUMANOS`, então
`RpaTjmgProvider::falha()` caía no `retry` genérico: o cliente esperava a fila inteira de
tentativas para receber uma recusa que já era certa na primeira chamada. **Repetir não abre trava.**

Agora existe `RpaClient::CODIGO_TJMG_TRAVADO` e o provider trata esse código como `fatal`. Provado
em 2026-09-03, simulando a trava fechada sem tocar a rede: `codigo=TJMG_PROTOCOLO_TRAVADO`,
`estado=FALHA`, desfecho **`fatal`** (antes `retry`).

### 0.3.2 Como fechar de volta, se precisar

```bash
# 1. .env do host (preserve o INODE — bind-mount de ARQUIVO quebra com save atômico)
sudo python3 -c "p='/var/www/html/.env'; f=open(p,'r+'); s=f.read(); f.seek(0); \
  f.write(s.replace('RPA_TJMG_PERMITIR_PROTOCOLO=true','RPA_TJMG_PERMITIR_PROTOCOLO=false',1)); f.truncate()"

# 2. o container lê a env no BOOT
docker compose --profile rpa up -d rpa

# 3. o Laravel lê do config cacheado — TODOS os containers, não só o app
for c in app worker-4 worker-5 worker-6 scheduler; do docker exec oficialdata-$c-1 php artisan config:cache; done

# 4. 🔴 os workers são processos LONGOS: sem isto seguem com a config antiga em memória
docker exec oficialdata-app-1 php artisan queue:restart
```

O fluxo completo de um pedido, como foi rodado (⚠️ **cada execução cria ato real no tribunal**):

```php
// etapa 1 — protocola e deixa a aba aberta (a página resolve o captcha sozinha, sem CapSolver)
$c = App\Support\ComarcaTjmg::porSlug('belo-horizonte');
$r = (new App\Services\Rpa\RpaClient)->tjmgIniciarCertidao([
    'nomePesquisado' => 'FELIPE DEVECCHI DAIGE', 'documento' => '08403652178',
    'natureza' => 'CRIMINAL', 'comarcaId' => $c['id'],
], '');

// etapa 2 — o código chega em certidoes@oficialdata.com.br (5 grupos de 4 dígitos)
$codigo = app(App\Services\Consultas\Inbox\CodigoVerificacaoTjmg::class)->esperar();
$g = (new App\Services\Rpa\RpaClient)->tjmgConfirmarCertidao($r['sessao'], $codigo, '');

// etapa 3 — situação + PDF (AQUI sim usa CapSolver)
$tok = (new App\Services\Captcha\CapSolver)->resolverRecaptchaV3(
    config('rpa.tjmg.captcha.sitekey'), config('rpa.tjmg.captcha.pagina_andamento'), 'submit');
(new App\Services\Rpa\RpaClient)->tjmgAndamentoCertidao($g['numeroSolicitacao'], $tok);
```

⚠️ **A sessão da etapa 1 morre com o rebuild do contêiner** — não reconstrua entre as etapas.

### 0.4 Armadilhas que já custaram caro — não reaprender

1. 🔴 **Registrar fonte no `AppServiceProvider` sem implementar os contratos derruba a APLICAÇÃO
   INTEIRA em 500**, não só a fonte: o `FonteRegistry` é construído no boot. `php -l` **passa** (o
   erro é de instanciação). Custou ~6 min de produção nesta sessão. **Instancie a classe uma vez
   antes de registrar.** Memory: `feedback-fonte-nova-derruba-boot`.
2. **`docker/` vem da IMAGEM**, não é bind-mount: mudança lá exige
   `docker compose --profile rpa up -d --build rpa`. Diferente de `app/` e `config/`.
3. **`ImapInboxReader::naoLidos()` marca como lido ao ler** — por isso existe o
   `CodigoVerificacaoTjmg`, que varre sem consumir. Não "simplifique" um no outro.
4. As **sete armadilhas da tela do RUPE** estão no §2.3–2.5 e no log; todas falham **caladas**.
5. O rol de comarcas e os seletores foram medidos na versão `v9.33.3_20260826142708` do sistema —
   ela subiu de versão no meio da sessão sem quebrar nada, mas **reconferir é grátis** (§10).
6. 🔴 **O HTML que o RPA arquiva NÃO é prova do que o usuário escolheu.** Valor posto por JS é
   *propriedade*, não *atributo*, e `page.content()` serializa o atributo do servidor: o
   `checked="checked"` aparece no CIVEL mesmo com o rádio vivo em CRIMINAL. Eu usei esse arquivo
   como evidência em 2026-08-28, publiquei uma causa raiz errada e tive de retratá-la. Para saber o
   que está marcado, leia `.checked` na página VIVA.
7. **O worker roda com `--timeout=600` e o fluxo do TJMG consumia 568 s.** Estourar mata o job
   DEPOIS de o tribunal já ter protocolado — dinheiro volta, mas a certidão fica órfã (§5.5).
8. **A fila do Laravel tem `retry_after=1000`**: um job morto fica ~17 min "reservado" antes de ser
   reexecutado. Ver `jobs=1` parado por 10 min é isso, não é worker travado.
9. **`docker/rpa/testes` roda contra a cópia da IMAGEM.** Para exercitar código editado no host sem
   mexer no contêiner vivo: copiar `src/`, `testes/` e `seletores.json` para um diretório temporário
   dentro do contêiner, ligar `node_modules` por symlink e rodar `node --test` lá.

### 0.5 Nada está commitado

⚠️ **O working tree é COMPARTILHADO com outras sessões** — `git add -A` engole trabalho alheio
(memory `feedback-sessao-paralela-git-add`). Adicione por caminho. Em 2026-08-28 havia uma
refatoração de terceiros em curso no `_catalogo-fontes.blade.php`.

**Novos (untracked):**

```
app/Support/ComarcaTjmg.php                     config/comarcas_tjmg.php
app/Services/Captcha/                           (CapSolver + v3, nunca foi commitado)
app/Services/Consultas/Fontes/Advocacia/CertidaoTjmg{,Civel,Criminal}Fonte.php
app/Services/Consultas/Providers/RpaTjmgProvider.php
app/Services/Consultas/Inbox/CodigoVerificacaoTjmg.php
docker/rpa/src/tjmg/certidao.js                 docker/rpa/testes/tjmg.test.js
tests/Feature/Rpa/{CertidaoTjmgFonteTest,TjmgCertidaoRpaTest}.php
tests/Feature/Advocacia/TjmgPrazoNaVitrineTest.php
tests/Unit/Support/ComarcaTjmgTest.php          tests/Unit/Captcha/CapSolverV3Test.php
docs/verticais/advocacia/certidao-tjmg-rupe.md  (este doc — `docs/verticais/` é local, fora do git)
```

⚠️ **Mudanças de 2026-09-03 (também não commitadas):** `RpaClient` (constante
`CODIGO_TJMG_TRAVADO`) e `RpaTjmgProvider` (trava fechada vira `fatal`, não `retry` — §0.3.1).
E no `.env`, que não é git: `RPA_TJMG_PERMITIR_PROTOCOLO=true`.

**Modificados:** `AppServiceProvider`, `ResultadoDetalhePresenter`, `RpaClient`, `ProviderResolver`,
`ConsultaController`, `Api/V1/{ExecutarConsulta,Orcamento}Controller`, `CatalogoApiService`,
`EscopoConsulta`, `config/{consultas,advocacia,rpa}.php`,
`docker/rpa/{seletores.json,src/{config,erros,navegador,servidor}.js}`,
`public/js/{campos-consulta,consulta-fontes}.js`,
`resources/views/autenticado/consulta/fontes.blade.php`, `docker-compose.yml`,
`tests/Pest.php`, `tests/Feature/Advocacia/{EscopoConsultaEscolhido,CamposAlvoNoFormulario}Test.php`,
`tests/Unit/Advocacia/FontesSpPublicacaoTest.php`.

🔴 **Ao commitar, `config/advocacia.php` carrega uma decisão de produto**, não só código: a linha
`'certidao_tjmg_criminal'` em `$fontesPublicasValidadas` é o que põe a criminal à venda. Ela voltou
em 2026-08-28, depois do §5.4 fechado e com PDF real na mão (solicitação `202608280035512616`) —
antes disso estava comentada de propósito. Reabrir sem o guard de natureza (`RpaTjmgProvider::exigirNatureza`)
recoloca à venda uma fonte que pode entregar o documento errado.

### 0.6 Verificar que ainda está tudo de pé

```bash
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Support tests/Feature/Rpa'   # 224 verdes
docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'                      # 37 (imagem) / 39 com o fix

# 🔴 INVERTIDO em 2026-09-03: a trava agora tem de estar ABERTA, e as DUAS naturezas à venda
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute='
  echo config("rpa.tjmg.permitir_protocolo") ? "trava aberta" : "TRAVA FECHADA (errado desde 2026-09-03)", "\n";
  echo count(config("comarcas_tjmg.municipios")), " municipios no mapa\n";
  $c = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);
  foreach ($c->grupos("PF") as $g) foreach (($g["fontes"] ?? []) as $f)
    if (str_starts_with($f["chave"], "certidao_tjmg"))
      printf("%s vende=%s\n", $f["chave"], $f["selecionavel"] ? "SIM" : "nao");'
```

Esperado: `trava aberta` · `853 municipios no mapa` · `certidao_tjmg_civel vende=SIM` ·
`certidao_tjmg_criminal vende=SIM` (conferido na vitrine de produção em 2026-08-28, PF e PJ).

⚠️ **2026-09-03:** os 5 testes de `tests/Feature/Rpa` passam **75/75 quando rodados por
arquivo**. Rodando a pasta inteira caem 2 por `QueryException` (colisão de banco entre sessões) e
3 de `PesquisaPrevia*` que são de OUTRA frente — `PesquisaPreviaService.php` está modificado e
`ReconciliacaoPesquisaPrevia.php` é arquivo novo de outra sessão. Rodar isolado antes de investigar.

⚠️ **Três testes vermelhos em `tests/Feature/Advocacia` NÃO são desta frente**
(`ExpansaoPaginasBotaoTest`, `GruposImoveisTest`, `CertidaoEmEmissaoNaoEhSucessoTest`): outra sessão
extraiu `App\Support\CorCategoria` do `_catalogo-fontes.blade.php` em 2026-08-28 e não atualizou os
testes. Conferido por mtime — nenhum arquivo dessa refatoração foi tocado aqui.

---

## 1. Por que isto existe

**Não existe certidão cível/criminal estadual de Minas Gerais em fornecedor nenhum.** A InfoSimples
não tem o slug; o único do TJMG é `tribunal/tjmg/processo`, que devolve relação processual sem
veredito. Foi o buraco que sobrou do pedido da UTAM ([`utam.md`](../utam.md)) e vale muito além dele:
é a certidão que due diligence pede em todo negócio com contraparte mineira.

A avaliação anterior (2026-08-24, registrada na `utam.md`) concluiu **"RPA aqui é beco"** com três
argumentos. Dois caíram na medição de 2026-08-27, e o terceiro mudou de natureza:

| Argumento de 2026-08-24 | O que a medição mostrou |
|---|---|
| "o portal devolve `403` de WAF a datacenter" | Verdade **só para `www.tjmg.jus.br`**. O sistema de certidões é **outro host** — `rupe.tjmg.jus.br` — e ele responde `200` ao nosso servidor |
| "roda JSF/RichFaces com ViewState, jsessionid e reCAPTCHA" | Verdade, e **nada disso é bloqueio**: é o mesmo JSF + captcha que a `cnd_municipal_direta` já resolve em produção desde 2026-08-27 |
| "a positiva passa por análise humana e volta por e-mail" | **Verdade e continua valendo** — mas isso é a trilha de 2 ETAPAS que já está no ar (`CertidaoPedido` + IMAP), não um impedimento |

⚠️ **A lição que o próximo levantamento deve herdar:** o portal institucional do órgão não é o
sistema do órgão. Medir `www.tjmg.jus.br` e concluir "fechado" é o mesmo erro que se cometeu com
Piumhi, onde o site da prefeitura bloqueava e o sistema tributário — em outro domínio — estava
aberto. Ver [`../../plataforma/camada-consultas/webcidadao.md`](../../plataforma/camada-consultas/webcidadao.md).

## 2. Contrato medido (2026-08-27)

Versão do sistema no rodapé: **`v9.33.2_20260811153700`**. Anote a versão ao reconferir — os ids do
JSF mudam com ela.

### 2.1 Acesso

| Host | Resposta ao nosso IP |
|---|---|
| `www.tjmg.jus.br` | 🔴 `403` — WAF bloqueia datacenter. **Não é o caminho** |
| `rupe.tjmg.jus.br` | ✅ `200` |
| `www8.tjmg.jus.br` | ✅ responde (a rota `certidaoJudicial/faces/emitirCertidao.xhtml` que aparece em buscas está **morta, 404** — não perseguir) |
| `certidaojudicial.tjmg.jus.br` · `sistemas.tjmg.jus.br` | não resolvem |

🔴 **`rupe.tjmg.jus.br` responde por trás de um F5 BIG-IP com desafio JavaScript** (`f5_cspm`, cookie
`f5avr…_cspm_` calculado por script). **`curl` puro recebe a página do desafio, não o conteúdo** — e
foi isso que o levantamento anterior leu. Navegador real resolve sozinho, sem intervenção: o
contêiner de RPA (`oficialdata-rpa-1`, chromium) abriu as duas telas na primeira tentativa.

**Consequência de arquitetura: esta fonte EXIGE o contêiner de RPA.** Não é HTTP direto como CETESB,
SIAM e WebCidadão. É a primeira fonte de certidão que precisa de browser.

### 2.2 As duas telas públicas (sem login)

```
CRIAR    https://rupe.tjmg.jus.br/rupe/justica/publico/certidoes/criarSolicitacaoCertidao.rupe?solicitacaoPublica=true
ANDAMENTO https://rupe.tjmg.jus.br/rupe/justica/publico/certidoes/consultarAndamentoSolicitacaoCertidao.rupe?solicitacaoPublica=true
```

Ambas são JSF com `javax.faces.ViewState`, e o `action` do form carrega o `jsessionid`:
`/rupe/justica/publico/certidoes/criarSolicitacaoCertidao.rupe;jsessionid=<ID>.node1`.

### 2.3 Campos da tela de CRIAÇÃO (medidos, nomes exatos)

Prefixo comum: `formCriacaoSolicitacaoCertidao:`. Charset da página: **ISO-8859-1**.

| Campo | Tipo | Valores medidos |
|---|---|---|
| `tipoInstanciaCertidao` | radio | `PRIMEIRA_INSTANCIA` · `SEGUNDA_INSTANCIA` |
| `tipoCertidaoCertidao` | select | `NORMAL` · `VINTENARIA` · `INSOLVENCIA` · `EXECUCAO_CIVEL` · Tutela/Curatela · Falência e Concordata |
| **`tipoNaturezaCertidao`** | radio | **`CIVEL` · `CRIMINAL`** ← o que o produto quer |
| `comarcaCertidao2` | select | **298 comarcas**, `value` = id interno do TJMG (ABAETÉ=7, ABRE CAMPO=1). Rol em `config/comarcas_tjmg.php` |
| `tipoDocPesquisado` | radio | `DOCUMENTO_CPF` · `DOCUMENTO_CNPJ`. 🔴 **dispara ajax que CRIA os campos abaixo** |
| `nomePesquisado` | text | nome do consultado |
| `nomeSolicitante` | text | 🔴 quem PEDE — ver §7 |
| `cpfSolicitante` | text | 🔴 idem |
| `email` + `confirmacaoEmail` | text | destino do código e do aviso |
| `codigoVerificacao` | text | preenchido com o código que chega no e-mail |

🔴 **O documento do pesquisado NÃO está no DOM da carga limpa.** Marcar `tipoDocPesquisado` dispara
ajax do JSF que **cria** os campos — e trocar de CPF para CNPJ remove os do anterior:

| Radio | Campos que aparecem |
|---|---|
| `DOCUMENTO_CPF` | `cpfPesquisa` · `identidadePesquisado` · `nomeMaePesquisado` · `nomePaiPesquisado` |
| `DOCUMENTO_CNPJ` | `cnpjPesquisa` |

⚠️ **Preencher sem esperar o campo nascer não falha com barulho:** escreve num campo que não existe
e o pedido vai ao tribunal **sem o documento** — justamente o dado que a cartilha diz separar o alvo
dos homônimos. A ordem é marcar o radio → esperar o campo → preencher, e a ausência é FALHA.

Escondidos, e **os três primeiros são o mecanismo** (§2.5) — sem eles a tela não submete:

| Campo | id | Papel |
|---|---|---|
| `g-recaptcha-response` | **`responseCaptcha`** (id SEM prefixo de form) | onde o token do v3 é escrito |
| `gerarCodigoVerificacao` | `gerarCodigoVerificacao` | `true` = o submit é "me manda o código por e-mail"; vazio = é "grava a solicitação" |
| `abrirPopupEmailVerificacao` | idem | `false` na carga |
| `javax.faces.ViewState` · `autoScroll` · `panelStatusOpenedState` · `panelStatusFracionadoOpenedState` | — | bagagem do JSF/PrimeFaces, repassar como veio |

Botões — 🔴 **o visível não é o que submete:**

| Botão | Tipo | O que é |
|---|---|---|
| `enviaRecapthca` | `submit`, rótulo **Salvar** | o que o humano clica. **Grafia com typo é da origem.** Só chama o JS do iframe |
| `btnGerarCodigo` | `button` | idem, para o fluxo do código por e-mail |
| **`gravarNovaSolicitacao`** | `button` | 🔴 **o submit de verdade.** É ele que o iframe clica depois de escrever o token |

### 2.4 Campos da tela de ANDAMENTO

Prefixo: `formConsultaSolicitacaoCertidao:`. Mesma mecânica de dois botões da tela de criação.

| Campo | Tipo | Conteúdo |
|---|---|---|
| `codigoValidacao` | text | número da solicitação devolvido na criação |
| `cpfSolicitante` | text | o MESMO CPF usado no pedido |
| `filtrosConsultaSolicitacao` | hidden | filtro da "Pesquisa Avançada", vem preenchido |
| `g-recaptcha-response` | hidden, id `responseCaptcha` | token do v3 |
| `enviaRecaptcha` | `submit`, rótulo **Pesquisar** | o visível (aqui **sem** o typo — conferir os dois) |
| **`pesquisar`** | `button`, rótulo **Pesquisar** | 🔴 **o submit de verdade**, clicado pelo iframe |

### 2.5 Captcha — e como a tela realmente submete

**reCAPTCHA v3 INVISIBLE**, sitekey `6LeQY7AUAAAAAEfngXYog4Pmim0eNDxc8kvhHfQy`,
**`pageAction` = `submit`** — medida, igual nos quatro fluxos.

⚠️ **`pageAction` não é enfeite:** ela é assinada dentro do token, e token gerado com ação
diferente da que o backend espera é recusado parecendo "token inválido". Ler do JS da origem,
nunca supor.

O captcha **não roda na página**: roda num IFRAME hospedado pelo próprio RUPE,
`https://rupe.tjmg.jus.br/rupe/recaptcha.html`, cujo JS é a chave de toda a automação:

```js
grecaptcha.execute('6LeQ…HfQy', {action: 'submit'}).then(function(token) {
    parent.document.getElementById("responseCaptcha").value = token;
    parent.document.getElementById("formCriacaoSolicitacaoCertidao:gravarNovaSolicitacao").click();
});
```

🟢 **Consequência boa, e é a maior descoberta da medição:** o iframe só faz duas coisas — escrever
o token num campo do PAI e clicar num botão do PAI. Logo **o RPA não precisa interagir com o
iframe, nem com o `grecaptcha`, nem com o widget**: pega o token do CapSolver, escreve em
`#responseCaptcha` e clica no botão real. Quatro fluxos, mesma receita:

| Fluxo | Escreve | Clica |
|---|---|---|
| criar solicitação | `#responseCaptcha` | `formCriacaoSolicitacaoCertidao:gravarNovaSolicitacao` |
| gerar código por e-mail | `#responseCaptcha` **e** `#gerarCodigoVerificacao = true` | o MESMO `gravarNovaSolicitacao` |
| consultar andamento | `#responseCaptcha` | `formConsultaSolicitacaoCertidao:pesquisar` |
| autenticar documento | `#responseCaptcha` | `formAutenticarDocumento:pesquisarDocumento` |

O 4º fluxo **não estava no levantamento anterior**: existe uma tela pública de autenticação de
documento por código. Vale medir na F3 — se ela devolve o PDF só com o código da certidão, é um
caminho de recuperação que não depende do CPF do solicitante, o que interage direto com o §7.

**No CapSolver o tipo é `ReCaptchaV3TaskProxyLess`** — diferente do `ReCaptchaV2TaskProxyLess`.
✅ **Implementado em 2026-08-27:** `CapSolver::resolverRecaptchaV3($siteKey, $pageUrl, $pageAction,
$scoreMinimo = null)`, na MESMA classe (as duas entradas públicas delegam a um `resolver()`
privado). Testes em `tests/Unit/Captcha/CapSolverV3Test.php`.

⚠️ **v3 devolve SCORE, e quem corta é o site.** Token bem formado pode ser recusado por score baixo
— IP de datacenter puxa o score para baixo. Falha assim é NOSSA: devolve `retry`, não cobra, e não
vira veredito do alvo. Se acontecer no smoke, o caminho é proxy residencial, que muda o custo e
merece decisão à parte (§6, risco 2).

### 2.6 Regras do produto na origem (fonte: cartilha oficial da Corregedoria)

**Fonte primária:** [`cartilha_certidoes_usuario_interno.pdf`](https://rupe.tjmg.jus.br/rupe/geral/documentos/cartilha_certidoes_usuario_interno.pdf)
— *"Cartilha para solicitação e emissão de certidões pelo sistema RUPE pela nova sistemática de
processamento de certidão"*, **Corregedoria-Geral de Justiça, Belo Horizonte, outubro de 2019**,
15 páginas, digitalizada (sem camada de texto — lida página a página em 2026-08-27). É o único
documento normativo do fluxo que está legível por máquina: **`www.tjmg.jus.br` devolve `403` a
TUDO**, inclusive a buscadores e a navegador real.

- **Gratuita.** Custo de origem R$ 0 — como CETESB, SIAM e WebCidadão.
- **1ª instância:** cível e criminal. **2ª instância:** cível, criminal e eleitoral.
- 🔴 **A certidão é POR COMARCA, não estadual** — §4.
- **PF e PJ**, com `Pessoa: FÍSICA | JURÍDICA` no formulário interno e `DOCUMENTO_CPF`/`DOCUMENTO_CNPJ` no público.
- **CPF/CNPJ não são obrigatórios na busca**, mas *"caso sejam informados deverão constar, para
  propiciar a emissão de forma mais correta"*. **Sempre mandar o documento** — é ele que separa o
  alvo dos homônimos.

**O caminho tem TRÊS saídas, não uma.** O desenho anterior supunha que toda solicitação espera 48 h
de análise humana; a cartilha diz outra coisa:

| Saída | O que a cartilha diz | O que significa para o produto |
|---|---|---|
| **Emissão direta** | 🟢 **MEDIDO em 2026-08-27: a certidão saiu NA HORA.** Pedido protocolado às 20:43, liberado às 20:43 — segundos, não dias. Confere com a cartilha: *"Caso o sistema identifique uma inconsistência na emissão direta, seu pedido será registrado para análise"* | **Este é o caminho comum, não a exceção.** O produto pode entregar em tempo de tela na maioria dos casos, e cair para assíncrono só quando houver inconsistência |
| **Análise humana** | *"A previsão da liberação da certidão para o solicitante é informada automaticamente pelo sistema como **2 dias úteis**"*, e o servidor pode **editar essa previsão** | ⚠️ **Não são "48 horas": são 2 DIAS ÚTEIS, prorrogáveis.** É o TETO do caminho lento, não o prazo normal — o normal, medido, é imediato |
| 🔴 **Pendência** | O servidor pode atribuir pendência, e aí o solicitante *"deverá **comparecer ao Fórum da comarca** de posse dos documentos da pessoa cuja certidão foi solicitada (identidade e CPF/CNPJ)"* | **Ramo que a automação NÃO fecha.** Estado terminal: devolve o dinheiro e explica. Ver §6 |

Mais dois estados que a máquina de 2 etapas precisa conhecer:

- **CANCELAMENTO pelo servidor**, com motivo obrigatório e e-mail automático ao solicitante — o
  exemplo da própria cartilha é dado errado no pedido, com instrução de *abrir nova solicitação*.
  Terminal, e **reprotocolar é decisão do produto, nunca do job**.
- **HOMÔNIMO**: na aba Complemento o servidor marca *"Não é possível distinguir a pessoa informada
  de possíveis homônimos"*. 🔴 Certidão positiva com essa marca **não é veredito sobre o alvo** —
  é "achei alguém com esse nome". Tratar como `INDETERMINADO`, nunca como Positiva (§5.2).

🟢 **Validade medida: 90 dias.** A tela de andamento declarou *"Válida em 27/08/2026. Válida até
25/11/2026"* — exatamente 90 dias, o que alimenta `FonteDocumentoVigente` e os alertas de
vencimento sem precisar ler o PDF.

🔴 **O PDF morre em 3 meses na origem.** E a tela de andamento diz a mesma coisa por outras
palavras: *"após esta data a certidão será excluída do sistema"* — a exclusão coincide com o
vencimento. A cartilha mostra o aviso do sistema: *"Documento de
certidão criado com sucesso. **Este documento será excluído após 3 meses**."* Arquivar o PDF na
entrega é obrigatório, não otimização — o `ComprovanteArquivador` já faz isso, mas aqui a origem
não é um espelho: passados 3 meses **não existe mais de onde rebaixar**.

## 3. O que já existe e deve ser REUSADO

Esta fonte não inaugura nada: ela combina três mecanismos que já rodam em produção. **Implementar do
zero qualquer um deles é erro de revisão.**

| Peça | Onde | O que faz |
|---|---|---|
| **Trilha de 2 etapas** | `App\Models\CertidaoPedido` + `App\Services\Consultas\CertidaoPedidoService` (`criar()`, `criarEmail()`, `verificar()`, `finalizarPorEmail()`) | Pedido assíncrono: protocola, guarda `correlacao`, reagenda `proxima_verificacao_em`, fecha quando o documento chega |
| **Leitura de e-mail (IMAP)** | `App\Services\Consultas\Inbox\{ImapInboxReader,CertidaoEmailIngestor}` + comando `certidoes:ler-inbox` (`LerInboxCertidoes`) | Lê a caixa e casa a mensagem com o pedido |
| **Polling agendado** | comando `VerificarCertidaoPedidos` | Reconsulta o andamento e finaliza |
| **Captcha** | `App\Services\Captcha\CapSolver` | Hoje v2; estender para v3 (§2.5) |
| **Contêiner de RPA** | `docker/rpa/` (`src/servidor.js`, `seletores.json`, fila, sessão, mutex, canário) + `App\Services\Rpa\RpaClient` | Browser real. Rota nova entra no mapa `rotas` do `servidor.js`; **seletor nunca vai solto no código, vai em `seletores.json` versionado** |
| **Documento com prazo** | contrato `App\Services\Consultas\Contracts\FonteDocumentoVigente` | Faz a certidão virar linha em `certidoes` e entrar nos alertas de vencimento |

**Fontes de 2 etapas já no ar, para copiar o formato** (leia UMA antes de escrever a nova):
`TjrjPedidoFonte`, `TjscPedidoCertidaoFonte`, `TjmsPedidoFonte`, `CertidaoTrf3Fonte`.

Colunas de `certidao_pedidos` (já existem, **não criar migration**): `estado`, `correlacao`,
`tentativas`, `proxima_verificacao_em`, `status_certidao`, `certidao_codigo`, `arquivo_path`,
`resultado_bloco`, `entrega`, `alvo_contexto`, `entregue_apos_estorno_em`.

## 4. 🔴 A decisão de produto que vem ANTES do código: comarca

**A certidão do TJMG é emitida POR COMARCA.** Não existe "certidão cível de Minas Gerais" — existe
"certidão cível da comarca de Belo Horizonte". São **298** (contadas no `<select>`, não estimadas).

Isso não é detalhe de formulário; muda o que se vende:

| Opção | O que significa | Custo por consulta |
|---|---|---|
| **A. Comarca do domicílio** | Usa o município do alvo (mesma origem que a `cnd_municipal` usa) e mapeia município → comarca | 1 pedido |
| **B. Comarca escolhida pelo usuário** | Campo na tela, como já existe em `fontes_por_uf` (`App\Support\EscopoConsulta`) | 1 pedido |
| **C. Varredura estadual** | N pedidos, um por comarca | 298 pedidos — **inviável** |

**Recomendação: B, com A como default.** É o padrão que a plataforma já usa para CND estadual e
CEAT/TRT (a UF é parâmetro escolhido, com o cadastro como sugestão), e o usuário de due diligence
sabe onde a contraparte opera. A **C não deve nem ser oferecida**: 298 pedidos humanos por consulta
derrubaria a fila do tribunal e é abuso de serviço público gratuito.

✅ **O rol existe desde 2026-08-27:** `config/comarcas_tjmg.php` (298 comarcas, slug canônico de
`normalizarCidade` => id interno do TJMG + nome como a origem escreve) e `App\Support\ComarcaTjmg`
(`todas`, `porSlug`, `porId`, `resolver`, `opcoes`). Testes em
`tests/Unit/Support/ComarcaTjmgTest.php`. **A opção B está destravada.**

⚠️ **Município ≠ comarca, e a opção A continua PARCIAL.** Uma comarca cobre vários municípios;
`ComarcaTjmg::resolver()` casa o município **SEDE** (as 298) e devolve `null` nos outros ~555
municípios de MG. `null` quer dizer **"não sei qual"**, nunca "não tem" — quem chama pergunta ao
usuário. Nunca chutar a comarca vizinha: certidão da comarca errada é documento inútil que o
cliente pagou. O mapa completo exige o rol oficial município → comarca do TJMG, que ainda não está
na mão.

### 4.1 Como o seletor ficou (entregue em 2026-08-28)

A comarca virou o **terceiro campo de escopo territorial**, ao lado da UF e do município, e não um
requisito de alvo. A diferença importa: requisito trava o botão Executar, escopo em branco continua
valendo o cadastro — que é exatamente o comportamento de antes deste campo existir.

| Peça | O que faz |
|---|---|
| `EscopoConsulta::CAMPO_COMARCA` + `EscopoConsulta::TODOS` | A chave `comarca` e a lista canônica dos campos de escopo, na ordem em que a tela os desenha |
| `advocacia.fontes_por_comarca` | Quais fontes usam o campo — hoje as duas do TJMG |
| `ComarcaTjmg::regra()` | Validação na porta: comarca fora do rol dá **422 no campo**, e não uma fonte que some da lista sem explicação |
| `CAMPOS_ALVO` (`campos-consulta.js`), entrada `comarca` | `controle: 'lista'` — desenha `<select>`, o mesmo caminho que a UF já usava |
| `#fontes-opcoes-escopo` (`consulta/fontes.blade.php`) | Serve as 298 opções reais (`ComarcaTjmg::opcoes()`), só quando alguma fonte usa o campo |
| `comarcaSugerida()` (`consulta-fontes.js`) | Pré-seleciona pela cidade do alvo, **só em MG** — nome de município se repete entre estados, e casar um homônimo tornaria a fonte aplicável sozinha, cobrando uma certidão que não fala do alvo |

🔴 **Por que NÃO foi `fontes_por_municipio`**, que era o caminho curto anotado no handoff: os dois
campos convivem no MESMO alvo com valores diferentes. A CND Municipal quer a cidade da sede (853
possíveis em MG) e o TJMG quer a comarca competente (298) — que só é a mesma cidade quando o alvo
mora numa sede. Sobrepor os dois faria escolher a comarca **trocar o slug da CND**, e a CND cobra.

O que a tela ganhou junto: uma linha própria explicando que a certidão cobre só a comarca pedida, e
o `motivoIndisponivel` agora aponta o campo (*"escolha a comarca competente em Onde consultar"*) em
vez de descrever um beco.

⚠️ **Isto não resolve o mapa município → comarca**, e não tenta: a sugestão automática continua
acertando só as 298 sedes. A diferença é que agora o usuário tem onde escolher nos outros ~555
municípios, que era o que faltava para a venda ser completa.

### 4.2 O mapa município → comarca (colhido em 2026-08-28)

O §4 dizia que o rol oficial "ainda não está na mão". **Está**, e o caminho é público e gratuito:

```
www8.tjmg.jus.br/servicos/gj/guia/primeira_instancia/consulta.do
  ?codigoComposto=MG_<id>&opcConsulta=3          # 3 = "Municípios e Distritos Integrantes"
```

⚠️ Três armadilhas na coleta, todas custaram uma passada:

1. **O `localidades_MG.pdf` que a busca oferece é um stub de 6 linhas** que só manda consultar o
   Guia. Quem para nele conclui que o dado não existe.
2. **As linhas da tabela não fecham `</tr>`.** Regex que exija o fechamento perde toda comarca de
   linha única — foram 19 "vazias" que na verdade tinham dado.
3. **Município e distrito vêm na MESMA tabela**, separados só pelo `colspan` da primeira célula
   (município ocupa as duas colunas; distrito deixa a primeira vazia). Confundi-los inflaria o mapa
   com 764 nomes que não são municípios e podem colidir com cidades de outras comarcas.

✅ **O resultado fecha com a realidade: 853 municípios — o total exato de Minas — com zero colisões
e zero comarcas vazias.** É essa conferência que autoriza usar o mapa para tornar uma consulta PAGA
aplicável; sem ela, comarca errada entrega documento inútil já pago. Vive em
`config/comarcas_tjmg.php` (`municipios`), e `ComarcaTjmg::resolver()` o consulta antes do
fallback pelo rol de comarcas. **556 dos 853 municípios não são sede** — são exatamente esses que
antes deixavam a fonte indisponível.

🔴 **Os dois sistemas do TJMG divergem na grafia:** o RUPE escreve `BRASÓPOLIS`, o Guia escreve
`Brazópolis` (a oficial). Cruzar os dois por nome exige o alias, ou uma comarca some calada.

## 5. Arquitetura proposta

Segue o padrão das fontes de certidão assíncrona já no ar. Nada aqui é novo em forma — só em alvo.

```
CndTjmgCertidaoFonte (Fonte, FonteDocumentoVigente, FonteDuasEtapas)
        │  params: natureza (CIVEL|CRIMINAL), instancia, comarca, documento, nome
        ▼
RupeTjmgProvider (ConsultaProvider)  ── fala com ──▶  contêiner RPA  ──▶  rupe.tjmg.jus.br
        │                                              (rotas novas no servidor.js)
        │  etapa 1: criar solicitação → devolve nº + CPF do solicitante
        ▼
CertidaoPedido (estado=aguardando, correlacao=nº da solicitação)
        │
        │  ~48h, análise humana
        ▼
VerificarCertidaoPedidos (scheduler)  ──▶  tela de ANDAMENTO  ──▶  PDF
        │                                   (ou CertidaoEmailIngestor, pelo aviso do e-mail)
        ▼
CertidaoRegistro → tabela `certidoes` → alertas de vencimento
```

### 5.1 Rotas no contêiner de RPA — ✅ implementadas em 2026-08-27

São **três**, não duas, e a divisão é a resposta ao problema do código preso à sessão:

| Rota | O que faz | Protocola? |
|---|---|---|
| `POST /tjmg/certidao/iniciar` | abre a tela, marca o radio do documento, **espera o ajax revelar o campo**, preenche tudo, escreve o token do v3, dispara o pedido de código — e **deixa a aba aberta**, devolvendo um `sessao` | 🔴 sim |
| `POST /tjmg/certidao/confirmar` | recebe `{sessao, codigo, captchaToken}`, preenche o código na MESMA aba, zera a flag e grava a solicitação | 🔴 sim |
| `POST /tjmg/certidao/andamento` | consulta por (número, CPF do solicitante), sem estado | não |

**Por que nem B1 nem B2, e sim uma terceira forma.** O código de verificação chega na NOSSA caixa,
que quem lê é o Laravel (`certidoes:ler-inbox`, IMAP). B1 — o contêiner bloquear esperando o e-mail
— exigiria um segundo cliente IMAP em Node. B2 — serializar `jsessionid` + `ViewState` e remontar
depois — depende de a sessão do JBoss sobreviver, o que **não foi medido**. A forma escolhida evita
as duas apostas: **a aba fica viva no contêiner**, guardada num mapa por `sessao`, e o Laravel volta
com o código quando o IMAP o entregar. Nada é serializado, nada é adivinhado.

Custos assumidos, e as defesas de cada um:

- **aba viva consome chromium** dentro de 1 g de VPS → teto de `RPA_TJMG_SESSOES_MAX` (3) e um
  **varredor a cada 30 s** que fecha o que passou de `RPA_TJMG_SESSAO_TETO_MS` (5 min). Aba varrida
  = pedido que **nunca chegou a existir**: ninguém é cobrado;
- **a fila não é bloqueada**: `iniciar` e `confirmar` são entradas separadas, na fila `tjmg`, que
  tem mutex próprio e não disputa com o ONR;
- `abrirContextoSolto()` (novo em `navegador.js`) é a única porta que devolve aba sem fechá-la — e
  o docblock dela diz, com todas as letras, para não usar em mais nada.

🔴 **Onde o captcha é resolvido: no Laravel, e o token viaja no corpo.** Cada chamada precisa de
exatamente UM token, e resolver no contêiner significaria um segundo CapSolver em Node. O
`CapSolver::resolverRecaptchaV3` já existe (F2); a ação é `submit`.

🟢 **Submeter é simples** (§2.5): escrever o token em `#responseCaptcha` e clicar no botão REAL. Os
seletores estão em `docker/rpa/seletores.json` (`alvos.tjmg`, versão `2026-08-27.1`), nunca soltos
no código.

⚠️ **`docker/` NÃO é bind-mount** — vem da imagem. Mudança aqui só entra em produção com
**rebuild da imagem do RPA**, diferente de `app/` e `config/`, que refletem ao salvar.

### 5.1.1 O PDF — contrato medido (2026-08-27)

O botão **"Visualizar certidão"** só existe quando o documento foi liberado: é o marcador POSITIVO
de "tem PDF", melhor que interpretar a frase da situação. O `onclick` dele carrega os três valores
vivos que o download exige:

```js
baixarArquivo('CERTIDAO_NORMAL_35507109.pdf', '805421027', 'f5920e9a8f28aeb65f20a27c879478d8', true, true, false)
//             tituloDoc                        idArquivo    hashArquivo
```

E `baixarArquivo()` (em `/rupe/geral/scripts/functions.js`) monta:

```
POST /rupe/assinarConteudo    (application/x-www-form-urlencoded)
acao=download · viewFile · desenveloparArquivoAssinado · adicionarLinkValidacao
idArquivoDownload · tituloDoc · hashArquivo
```

⚠️ `desenveloparArquivoAssinado` tem **typo da origem**, como `enviaRecapthca`. Copiar como está.

🔴 **O fetch roda DENTRO da página**, nunca pelo Node: é o que herda o cookie do desafio F5 e o
`jsessionid`. De fora, o endpoint devolve o desafio, não o arquivo. E o resultado é conferido pela
assinatura `%PDF` — sem isso, uma página de erro de 2 KB viraria "certidão baixada" e o cliente
receberia HTML no lugar do documento.

**O que o PDF diz, e muda o produto:**

| Achado | Consequência |
|---|---|
| Título literal: **"CERTIDÃO CÍVEL NEGATIVA"**, com *"NADA CONSTA em tramitação contra"* | O veredito sai do TÍTULO, não de interpretar corpo de texto |
| *"Certidão expedida **gratuitamente** através da internet, nos termos do caput do art. 8º da **Resolução 121/2010 do CNJ**"* | 🟢 **É a base normativa que faltava no §7.** A norma que autoriza a expedição pela internet é do CNJ, e o próprio documento a cita |
| *"a informação do número do CPF/CNPJ é de **responsabilidade do solicitante**… sendo pesquisados o nome e o CPF/CNPJ **exatamente como digitados**"* | 🔴 Nome errado = certidão inútil e a culpa é nossa. O nome tem de vir da ficha cadastral, nunca digitado à mão |
| *"podendo confirmar a autenticidade… pelo prazo de **3 (três) meses** após a sua expedição"* | Bate com os 90 dias de validade e com a exclusão do arquivo na origem |
| *"abrange os processos… **apenas da comarca pesquisada**, com exceção do SEEU, cujo sistema unificado abrange **todas as comarcas** do Estado" | ⚠️ Confirma o §4 no próprio documento: a certidão é POR COMARCA. Só a execução penal é estadual |
| *"somente se refere à existência de feitos judiciais **em andamento** (processos ativos)"* (Provimento 355/2018) | Negativa aqui **não** significa "nunca teve processo". A tela de venda precisa dizer isso |
| **Código de Autenticação** `2608-2720-4321-0534-5707` no rodapé | É o `certidao_codigo` do `CertidaoRegistro`, e a chave da 4ª tela (`autenticarDocumento`) |

### 5.2 Taxonomia da fonte

- **É certidão de verdade** (documento com validade e código) → implementa `FonteDocumentoVigente`,
  alimenta `certidoes` e os alertas. **Não** é fonte de lista nem de dado.
- **Cível e criminal são DUAS fontes**, não uma com parâmetro — mesmo motivo do
  `certidao_trf6_civel` / `certidao_trf6_criminal`: `tipoNaturezaCertidao` é escalar, e o cliente
  compra uma, a outra ou as duas. Sugestão de chaves: `certidao_tjmg_civel`, `certidao_tjmg_criminal`.
- **PF e PJ**: o formulário tem `DOCUMENTO_CPF` e `DOCUMENTO_CNPJ` nativos.
- 🔴 **Positiva não é irregularidade automática.** A certidão positiva do TJMG lista processos; o
  veredito segue a regra do `FonteCertidaoInfoSimples` (`Negativa`/`Positiva`/`Positiva com efeito de
  negativa`), e **documento ilegível ou pedido não concluído nunca vira Positiva** — vira
  `EM ANDAMENTO` ou `INDETERMINADO`, como já faz `CertidaoRegistro::STATUS_NAO_EMITIDA`.

### 5.3 Dinheiro

Origem gratuita, e o custo real por consulta é: 1 resolução de captcha v3 (~US$ 0,0008) + 1 sessão
de browser + polling. Preço ao cliente segue o teto do plano (`preco_avulsa_infosimples`), como as
outras certidões — **não** criar preço especial.

🔴 **Pedido protocolado não é idempotente.** Reexecução do job **não pode reprotocolar**: é o mesmo
problema do `matric/pedido` do ONR, e a solução já existe — `FonteNaoIdempotente` +
`fecharSemRepetirPedido()` no `ProcessarConsultaJob` (o job pergunta o ANDAMENTO em vez de repetir a
criação). Implementar a interface desde o primeiro commit, não depois.

### 5.4 ✅ A criminal entregava CÍVEL — causa achada, corrigida e provada

**O primeiro pedido criminal real reprovou a fonte.** Solicitação `202608280035508046`, disparada
pela tela (lote 431) com `natureza=CRIMINAL`. O TJMG liberou e o PDF veio escrito:

> **CERTIDÃO CÍVEL NEGATIVA** — *"revendo os registros de distribuição de ação de NATUREZA CÍVEL
> nesta comarca… NADA CONSTA em tramitação contra"*

⚠️ **A primeira versão desta seção deu uma causa raiz ERRADA** ("o ajax dos selects re-renderiza o
bloco e devolve o rádio ao default"). Ela se apoiava no HTML que o RPA arquiva — e **esse arquivo
não é evidência**: valor posto por JS é *propriedade*, não *atributo*, e `page.content()` serializa
o atributo original do servidor. O `checked="checked"` em CIVEL aparece lá mesmo quando o rádio vivo
está em CRIMINAL. O aviso está no próprio `certidao.js` (linha ~450) e foi ignorado.

**Medido em 2026-08-28, contra o formulário público, sem protocolar nada:**

| Hipótese | Veredito |
|---|---|
| Os selects (tipo/comarca) desfazem a escolha do rádio | ❌ **REFUTADA** — CRIMINAL sobrevive aos dois selects e a +4 s |
| A lista de `tipoCertidaoCertidao` muda com a natureza (e `NORMAL` seria cível) | ❌ **REFUTADA** — as 6 opções são idênticas nas duas naturezas |
| `esperarAjax` não espera o ajax | ✅ **CONFIRMADA** — ver abaixo |

🔴 **Defeito confirmado e independente: `esperarAjax` é um sleep cego.**

```js
page.waitForNetworkIdle({ idleTime: 500, timeout: 5000 }).catch(() => undefined)
```

Medido: **nunca assenta** (5002 ms, timeout estourado e engolido pelo `.catch`). O comentário do
próprio arquivo já dizia por quê — *"o badge do reCAPTCHA mantém tráfego de fundo, então 'rede
parada' é raro"* — mas a consequência não foi tirada: toda "espera de ajax" desta tela era, na
prática, uma pausa fixa de 5 s que **não garantia que a resposta chegou**.

✅ **CORRIGIDO em 2026-08-28** (código escrito e testado; **falta o rebuild da imagem** para valer em
produção — `docker/` não é bind-mount). A espera passou a usar o marcador POSITIVO que a própria
biblioteca da tela oferece: `A4J.AJAX.AddListener({onafterajax})` conta as respostas CONCLUÍDAS, e
`esperarAjax` exige o contador AVANÇAR — estourou o teto, **falha alto** em vez de seguir calada.

| Ação | Espera antiga (cega) | Marcador A4J (medido) |
|---|---|---|
| rádio | 5000 ms | **325 ms** |
| select | 5000 ms | **422 ms** |

🔴 **A marca é colhida ANTES da ação, nunca depois** — entre o clique e a leitura cabe a resposta
inteira, e uma marca tardia faria a espera aguardar um segundo ajax que nunca vem. Vale para
`marcarRadio`, `selecionar` e `submeterEEsperar`; o sensor é instalado no `abrirTela`.

🟢 **Efeito colateral que ataca o §5.5:** são ~20 esperas por pedido, então trocar 5 s cegos por
~350 ms reais devolve **cerca de um minuto e meio** ao orçamento do job — o mesmo orçamento que
estourou no lote 431. Testes: 2 novos em `docker/rpa/testes/tjmg.test.js` (39 verdes, rodados contra
o código editado numa cópia isolada; o container vivo segue com a imagem).

⚠️ Isto **não fecha** a causa do cível — segue aberta abaixo.

🔴 **A comarca é o ÚNICO controle MUDO da tela — e exigir ajax dela travava a montagem inteira.**

Medido em 2026-08-28, com o sensor do A4J contra o formulário real, um controle por vez:

| Controle | Contador do `onafterajax` | Tempo |
|---|---|---|
| `tipoDocPesquisado` = CPF | 0 → 1 | 333 ms |
| `tipoInstanciaCertidao` | 1 → 2 | 432 ms |
| `tipoNaturezaCertidao` = CRIMINAL | 2 → 3 | 325 ms |
| `tipoCertidaoCertidao` = NORMAL | 3 → 4 | 453 ms |
| 🔴 `comarcaCertidao2` = 30 | **4 → 4** | **não dispara nada** (6 s de observação) |

O valor da comarca simplesmente cola, sem ajax. Com a espera nova exigindo o contador avançar em
TODO controle, a montagem morria em 15 s de teto com *"o ajax do RichFaces não respondeu"* — uma
mensagem que acusa a tela quando o defeito era a suposição. A medição virou dado no
`seletores.json` (`disparaAjax`), não regra no código, e `esperarAjax` ganhou dois botões separados:
**teto** (quanto esperar) e **exigir** (estourar ou seguir). No `submeterEEsperar` o contador é
**acelerador, não juiz**: quem prova o desfecho do submit é o modal "Aguarde" sumindo e as mensagens
do JSF, que foi o que gravou a cível de 2026-08-27 sob espera cega.

🟢 **A montagem inteira com `natureza=CRIMINAL` roda em ~11 s contra o portal real** (ensaio com a
trava fechada, sem protocolar), contra os 568 s do fluxo completo do lote 431.

**A correção que funcionou: a espera passou a ser um marcador POSITIVO.**

🔴 **A causa era a espera, e o pedido real a isolou.** Duas hipóteses foram publicadas nesta seção e
as duas caíram:

| Hipótese | Como caiu |
|---|---|
| O ajax dos selects devolve o rádio ao default | Medida contra o formulário real: CRIMINAL sobrevive aos dois selects e a +4 s |
| A natureza se perde entre o envio do código e o Salvar | **Medida no pedido real `202608280035512616`**: `escolhas_antes` leu `natureza: CRIMINAL` exatamente ali |

🟢 **O que resta explica tudo:** `esperarAjax` era um sleep cego, e `conferirMontagem` lê o
**cliente**. A tela mostrava CRIMINAL, a conferência passava, e a resposta do RichFaces que leva a
escolha ao **bean do servidor** ainda não tinha chegado quando o próximo submit saiu. Tela certa,
servidor no default — e o default é `CIVEL`, que é precisamente por que a cível nunca sofreu.

A lição é de método, não de tela: **conferir o cliente não prova o servidor.** Onde a origem oferece
um marcador do próprio ciclo — aqui o `onafterajax` do A4J —, é ele que decide quando seguir.

**As três camadas que ficaram** (a primeira é a correção; as outras duas impedem que o mesmo tipo de
erro volte a ser silencioso):

1. **`esperarAjax` exige o contador do `onafterajax` avançar**, e falha alto se não avançar. Onde a
   medição diz que não há ajax (`disparaAjax: false`), ela segue sem barulho.
2. **A etapa 2 remonta o formulário inteiro** antes do Salvar e relê a natureza VIVA
   (`lerEscolhasVivas`), recusando o submit se ela não for a pedida. `montar()` era closure dentro da
   `iniciarSolicitacao`; virou `montarFormulario` no módulo para a etapa 2 poder chamá-la.
3. **`RpaTjmgProvider::exigirNatureza`** compara o documento LIBERADO contra o pedido: divergiu, é
   `fatal`, o valor volta e **o documento é descartado da resposta** — entregar com um aviso ao lado
   ainda o deixaria virar arquivo em `certidoes` e veredito no parecer.

🔴 **`lerEscolhasVivas` lê `.checked` e `.value` na PÁGINA, nunca no HTML arquivado.** Valor posto
por JS é *propriedade*; `page.content()` serializa o *atributo* que veio do servidor. Foi essa
confusão que publicou a primeira causa raiz errada. Há teste guardando a distinção: numa tela com
`checked="checked"` no CIVEL e o CRIMINAL marcado por script, a leitura viva diz CRIMINAL e o arquivo
segue dizendo CIVEL.

### 5.4.1 🔴 Veredito, natureza e código de autenticação só existem DENTRO do PDF

Medido no pedido criminal real `202608280035512616`. A tela de andamento, na íntegra do que traz:

```
Solicitação de certidão de número 202608280035512616
Certidão liberada em 28/08/26 11:03
Situação: Liberada em 28/08/2026. Válida até 26/11/2026 (após esta data a certidão será excluída…)
Solicitante: FELIPE DEVECCHI DAIGE (CPF:084.036.521-78)
```

Não há **NEGATIVA**, não há **natureza**, não há **Código de Autenticação**. Os três só existem no
arquivo. Consequências que estavam vivas em produção e foram fechadas aqui:

- `vereditoDoTexto` lia a tela, não achava veredito e devolvia **`Indeterminada` para uma certidão
  limpa** — o cliente pagava e não recebia resposta. Vale para a **cível**, que já vendia.
- `codigoAutenticacao` devolvia `null` pelo mesmo motivo.
- O guarda de natureza seria **decorativo**: comparando contra a tela, nunca acusaria nada.

O RPA passou a extrair o texto no `baixarPdf`, onde os bytes já estão em mãos: os streams do PDF são
`FlateDecode` sem criptografia, então `inflateSync` + os literais dos operadores de texto bastam —
**nenhuma dependência nova** (o `vendor/` do RPA vem da imagem, e pacote novo é rebuild). Volta
`titulo` e `texto` junto do arquivo. Provado contra o PDF real: título e código extraídos.

⚠️ **O título da criminal NÃO é "CERTIDÃO CRIMINAL NEGATIVA"** — é
**"CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA"**. Casar pela frase inteira reprovaria a entrega
certa. Os dois títulos medidos:

| Natureza | Título no PDF | Corpo |
|---|---|---|
| Cível | `CERTIDÃO CÍVEL NEGATIVA` | "…ação de NATUREZA CÍVEL nesta comarca" |
| Criminal | `CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA` | "…ação de NATUREZA PENAL nesta comarca" |

🔴 **O TÍTULO decide sozinho quando existe.** O corpo é boilerplate do CNJ e cita sistemas dos dois
lados ("Execução Unificada", "Juizado Especial"): decidir por ele convida o falso positivo.

**Custo do fluxo, medido no pedido criminal:** etapa 1 **69 s** · e-mail **22 s** · etapa 2 **123 s**
· andamento + PDF ~40 s. Total ~**254 s**, contra os 568 s do lote 431 — com folga confortável nos
600 s do worker.

🔴 **Por que isto era pior que uma fonte quebrada:** ela não falhava, **entregava**. Cobrava por
criminal, devolvia cível, e o veredito lido do "NEGATIVA" cível viraria uma **ficha criminal limpa
falsa** num parecer de due diligence.

### 5.5 🔴 O lote perde o resultado de um pedido já protocolado (timeout do worker)

Também no lote 431: o RPA fez as três chamadas com sucesso (`iniciar` 122s → `confirmar` 74s →
`andamento` 39s), a certidão foi liberada, **e o Laravel nunca gravou nada**. O lote fechou com
`status=erro` e estorno.

Cronologia: job reservado às 07:49:26, RPA terminou às 07:58:54 — **568 s**. O worker roda com
`--timeout=600`, então aos 600 s ele matou o job ~30 s depois da última chamada, no meio da
persistência.

**O estorno funcionou** (`FonteNaoIdempotente` → `fecharSemRepetirPedido`: não reprotocolou, saldo
voltou de R$ 300,47 para R$ 300,87), então ninguém pagou por nada. Mas o desfecho é ruim de outro
jeito: **existe uma certidão órfã no tribunal**, emitida em nome do solicitante, que o cliente não
recebe. E o número da solicitação **não é persistido em lugar nenhum** antes do fim do job — só foi
recuperado aqui lendo a caixa de e-mail (`rupe@tjmg.jus.br`, assunto *"Certidão de número … liberada
com sucesso"*).

Duas correções que o caso pede, ambas por fazer:

1. ✅ **Gravar o número da solicitação assim que o `confirmar` volta** — feito em 2026-08-28, por
   log: `Log::warning('tjmg: solicitação PROTOCOLADA no tribunal', …)` sai ANTES do andamento, com o
   número, a natureza, o documento, a comarca e as duas leituras vivas da tela. Um job morto depois
   do protocolo deixa de perder o único fio que leva ao documento. **Persistir em banco
   (`CertidaoPedido`) segue por fazer** — log é trilha, não estado.
2. ✅ **Encaixar o fluxo no orçamento do worker** — FEITO em 2026-08-28, e a urgência foi medida:
   o lote 432 (duas naturezas num alvo) fechou em **591 s de 600**, nove segundos de folga.
   `ProcessarConsultaJob` ganhou `$timeout` calculado no construtor a partir das fontes pedidas
   (`consultas.orcamento_job`: base 600 + 300 por certidão do TJMG). 🔴 O teto é **derivado do
   `retry_after` da fila** (1000 s), nunca escolhido: job que o ultrapassa é re-reservado enquanto
   ainda roda, e numa fonte não idempotente isso protocola o MESMO pedido duas vezes no tribunal.
   Hoje: consulta comum 600 s, com TJMG 900 s. Testes em
   `tests/Feature/Advocacia/OrcamentoJobConsultaTest.php`.

## 6. Riscos, na ordem em que devem ser derrubados

| # | Risco | Como medir / mitigar |
|---|---|---|
| 1 | **`cpfSolicitante` — em nome de quem?** | 🟡 **Leitura feita em 2026-08-27 (§7): não existe termo de uso, e a única restrição de legitimidade da cartilha mira a certidão Histórica (CAC), que não é pública.** Falta a DECISÃO do dono do negócio |
| 2 | **Score do reCAPTCHA v3** pode recusar mesmo com token válido | `CapSolver::resolverRecaptchaV3` já existe; falta o smoke real. Se recusar, o caminho é proxy residencial — que muda o custo e merece decisão à parte |
| 3 | **Sessão viva esperando o e-mail** (§5.1) | Medir quanto tempo o e-mail leva e se o JBoss mantém a sessão |
| 4 | **O prazo não é 48 h: são 2 DIAS ÚTEIS, prorrogáveis pelo servidor** (§2.6) | Produto assíncrono já existe (`CertidaoPedido`), mas a TELA precisa dizer o prazo ANTES da compra — e dizer o prazo CERTO. Pedido de sexta vence na terça |
| 8 | 🔴 **Pendência: o tribunal pode exigir comparecimento ao Fórum** com os documentos do alvo (§2.6) | Ramo que a automação não fecha. Estado terminal com **estorno** e motivo honesto. Medir a frequência no piloto: se for comum, o produto não se sustenta em A |
| 9 | **Cancelamento pelo servidor** (dado errado, engano da comarca), com e-mail automático (§2.6) | Terminal. Reprotocolar é decisão do produto, **nunca** do job — `FonteNaoIdempotente` já cobre |
| 10 | 🔴 **Positiva por HOMÔNIMO** — o servidor marca "não foi possível distinguir de possíveis homônimos" (§2.6) | Nunca virar Positiva: é `INDETERMINADO`. Sempre mandar CPF/CNPJ na busca, que é o que separa o alvo |
| 11 | **O PDF é apagado na origem após 3 meses** (§2.6) | Arquivar na entrega é obrigatório. Passados 3 meses não há de onde rebaixar de novo |
| 5 | **Mapa município → comarca** só cobre a SEDE | O rol das 298 comarcas está em `config/comarcas_tjmg.php` (opção B destravada). O município não-sede segue sem mapa: buscar o rol oficial do TJMG (§4) |
| 6 | **Volume/abuso** — serviço público gratuito com análise humana | Teto por dia e por alvo. Nunca varredura de comarcas (§4-C) |
| 7 | Ids do JSF mudam com a versão do sistema | Ler do HTML por âncora estável, **nunca id fixo** — é a armadilha nº 3 do WebCidadão |

## 7. Fase 0 — em nome de quem se pede

**O pedido é assinado: `nomeSolicitante` + `cpfSolicitante` são obrigatórios**, e é para o e-mail
dessa pessoa que vão o código de verificação e o aviso de liberação. Diferente de toda fonte que
temos hoje, aqui alguém se identifica perante o tribunal.

### 7.1 O que a leitura de 2026-08-27 achou

**Não existe "termo de uso" do RUPE.** Nenhuma das quatro telas públicas tem link para termo,
política ou regulamento; o rodapé é só copyright. E o portal institucional está fechado: `403` para
o nosso IP, para navegador real e **também para buscador** — ou seja, não há documento de termos
para ler, nem escondido.

O que existe é a **cartilha da Corregedoria-Geral de Justiça** (§2.6), e ela responde a pergunta
por três evidências convergentes:

**1. Solicitante e pesquisado são pessoas DIFERENTES, por desenho.** O formulário separa dois
blocos. *"**Dados da Certidão:** Informar nome e dados da **pessoa cujo nome constará da
certidão**"* × *"**Solicitante:** Informar o nome, CPF e e-mail **da pessoa que dirigiu-se à Central
de Certidões ou à Secretaria para solicitar a certidão**, sendo o nome e o CPF obrigatórios"*.
Um formulário que exigisse identidade entre os dois não teria dois blocos.

**2. A ÚNICA restrição de legitimidade que a cartilha enuncia é de OUTRA certidão — e essa foi
tirada do público.** Literal, p. 15:

> *"A Certidão histórica (CAC) somente pode ser entregue ao próprio interessado, ao seu procurador
> legalmente constituído ou mediante requisição judicial, **por isso ela não é liberada para
> solicitação externa ao público**."*

Ou seja: onde o TJMG quis restringir a quem pede, ele **restringiu e removeu do formulário
público**. A certidão **Normal** cível/criminal — a que interessa — segue no formulário público,
sem nenhuma cláusula equivalente. O mesmo padrão aparece na Executiva 828 CPC, onde a cartilha diz
que *"o solicitante será o advogado ou parte interessada"*: quando querem qualificar quem pede,
escrevem.

**3. O fluxo público foi desenhado para NÃO exigir presença nem vínculo.** *"não havendo
necessidade de comparecer ao Fórum da comarca, tanto para solicitação quanto para recebimento"*.

### 7.2 Leitura honesta do que isso autoriza — e do que não

✅ **Não há proibição documentada** de pedir certidão Normal sobre terceiro, nem de fazê-lo em nome
próprio. O caminho **A (OficialData como solicitante)** não esbarra em regra escrita conhecida.

⚠️ **Ausência de proibição não é autorização expressa.** A cartilha é manual operacional da
Corregedoria, não regulamento de uso do serviço público; ela descreve o que o servidor faz, e o
silêncio sobre volume e finalidade é silêncio, não licença. Três limites que continuam de pé:

- **O nome de quem assina fica no pedido.** Milhares de solicitações sobre terceiros saindo de um
  CPF só é um padrão visível para o tribunal, e nada impede que a Corregedoria passe a exigir
  qualificação depois. O produto tem de sobreviver a essa mudança — por isso teto e trilha.
- **A certidão CRIMINAL sobre terceiro é dado pessoal sensível pela leitura corrente da LGPD.**
  A plataforma já tem o mecanismo: `advocacia.fontes_sensiveis` exige finalidade declarada (≥10
  caracteres) e grava trilha. **`certidao_tjmg_criminal` nasce sensível**; a cível, não.
- **É serviço público gratuito com trabalho humano atrás.** Teto por dia e por alvo, e nunca
  varredura de comarcas (§4-C).

### 7.3 Recomendação

**A, com teto, trilha e a criminal como fonte sensível.** É o único caminho que fecha a automação
(o código de verificação cai na NOSSA caixa, que o IMAP já lê), é o mesmo desenho das credenciais
de sistema das fontes GOV.BR (memory `project-consultas-govbr-credencial`), e não colide com regra
escrita nenhuma.

**B (cliente assina) continua sendo o plano de contingência**, não uma opção pior: se o TJMG passar
a qualificar quem pede, o produto vira semiassistido — o cliente recebe o código no e-mail dele e
digita. Vale desenhar a F3 de modo que trocar o solicitante seja **configuração, não reescrita**.

**C (híbrido: nosso e-mail com CPF do cliente) segue vetado.** Declarar como solicitante alguém que
não recebe o aviso desalinha a identidade do pedido do canal de entrega, e é o único arranjo que a
cartilha contraria de frente: o e-mail é *"da pessoa que solicitou"*.

⛔ **A decisão é do dono do negócio.** O que mudou em 2026-08-27 é que ela deixou de estar no
escuro: não há termo a violar, há um manual que descreve o pedido por terceiro como o fluxo normal,
e há uma restrição explícita que mira OUTRA certidão.

## 8. Fases sugeridas

| Fase | Entrega | Estado |
|---|---|---|
| **F1** | Rol de comarcas (`config/comarcas_tjmg.php` + `App\Support\ComarcaTjmg`) + testes | ✅ **entregue 2026-08-27.** Opção B do §4 destravada; opção A cobre só o município sede |
| **F2** | `CapSolver::resolverRecaptchaV3()` + testes | ✅ **entregue 2026-08-27.** Falta o smoke real contra o RUPE (risco 2) |
| **F0** | Decisão do §7 + leitura dos termos de uso do RUPE | 🟡 **leitura FEITA em 2026-08-27** (não existe termo; a cartilha da Corregedoria descreve pedido por terceiro como fluxo normal). ⛔ **A DECISÃO segue aberta e bloqueia F3 em diante** |
| **F3** | Rotas de RPA + `seletores.json` + travas + testes | ✅ **ENTREGUE E PROVADA em 2026-08-27.** Gate cumprido: solicitação `202608270035507109` protocolada e **liberada na hora**, ponta a ponta pela automação, R$ 0,00. Falta medir o download do PDF ("Visualizar certidão") |
| **F4** | Provider + as 2 fontes + `FonteNaoIdempotente` + presenter + testes | ✅ **ENTREGUE 2026-08-27.** `RpaTjmgProvider`, `CertidaoTjmgFonte` (base) + `…CivelFonte`/`…CriminalFonte`, `CodigoVerificacaoTjmg` (IMAP sem consumir), registro no `FonteRegistry`, presenter (ordem · siglas · origem), preço, esfera, kit, catálogo e `fontes_sensiveis`. 10 testes novos; a suíte de advocacia fecha em 848 verdes. **Falta**: lote real validado PELA TELA, e o veredito da CRIMINAL nunca foi visto |
| **F5** | Vitrine, gate de venda, aviso de prazo antes da compra | ✅ **ENTREGUE 2026-08-28.** Chip "MG · por comarca", texto explicando que Negativa = sem processo EM ANDAMENTO, **seletor de comarca** (§4.1), **mapa das 853 cidades** (§4.2) e **chip de prazo** com o caminho lento e o ramo de pendência ditos antes da compra. ⚠️ Só a CÍVEL está vendendo — a criminal saiu em 2026-08-28 (§5.4) |
| **F6** | Devolver a criminal à venda | 🔴 **ABERTA e é a prioridade.** Depende de achar por que `natureza=CRIMINAL` produz certidão cível (§5.4) — custa um pedido real. Enquanto não fechar, `certidao_tjmg_criminal` fica fora de `advocacia.fontes_publicas_liberadas` |
| **F7** | Não perder pedido já protocolado | 🔴 **ABERTA** (§5.5): gravar o número da solicitação assim que o `confirmar` volta, e encaixar o fluxo no timeout do worker. O fix do `esperarAjax` já devolve ~1min30 do orçamento, mas falta o **rebuild da imagem** |

**Por que F1 e F2 vieram antes da F0:** nenhuma das duas protocola nada nem escolhe quem assina —
são o rol público de comarcas e um tipo de tarefa a mais no resolvedor de captcha, úteis mesmo se
a resposta do §7 for "não seguir". F3 em diante toca o tribunal e por isso espera.

## 9. O ângulo de revenda por API

A porta `/v1` já existe (Bearer + escopo POR FONTE, `docs/plataforma/api/padrao-de-implementacao.md`),
mas **hoje nenhuma fonte é chamável por ela** — as fases 2–8 do padrão (envelope, dinheiro, tempo,
limites) seguem por fazer.

Uma fonte assíncrona de 48 h **não cabe no contrato síncrono** que o padrão desenha: pede
`submit → 202 + id` e depois `GET status` ou webhook. Isso é desenho de API novo, não um endpoint a
mais — e é exatamente a "Fase tempo" que o padrão adiou.

**Ordem sensata:** provar a fonte no produto primeiro (F0–F5), e só então desenhar o contrato
assíncrono da API com ela como caso de uso real. Vender por API uma fonte cujo comportamento
assíncrono ainda não foi observado em produção é desenhar contrato sobre suposição.

⚠️ **Nota comercial:** a certidão é **gratuita e pública** na origem. O que se revende é a
automação, a normalização, o arquivamento e o alerta de vencimento — não o dado. Isso precisa estar
claro na oferta, e é o mesmo argumento que já vale para CETESB, SIAM e a CND direta.

## 10. Como reconferir o que está aqui (custo R$ 0)

Tudo abaixo foi feito sem protocolar nada. O contêiner `oficialdata-rpa-1` tem chromium em
`/usr/bin/chromium` e o puppeteer em `/app/node_modules`.

```bash
# a tela responde ao nosso IP? (F5 exige BROWSER — curl puro devolve o desafio)
docker exec oficialdata-rpa-1 node -e "…puppeteer… goto('https://rupe.tjmg.jus.br/rupe/')"

# curl puro, para VER o desafio F5 e não se enganar de novo
docker exec oficialdata-app-1 curl -sk -m 20 -A "Mozilla/5.0 Chrome/131" \
  "https://rupe.tjmg.jus.br/rupe/" | head -c 300     # devolve f5_cspm, não a página
```

A cartilha da Corregedoria (§2.6) é PDF digitalizado, sem camada de texto — `strings` não devolve
nada e resumo automático falha. Ler página a página, como imagem. Ela está no próprio RUPE
(`/rupe/geral/documentos/cartilha_certidoes_usuario_interno.pdf`) e é a única fonte normativa
legível: `www.tjmg.jus.br` devolve `403` a navegador real E a buscador.

Os scripts de recon usados na medição ficaram em
`/tmp/claude-1001/.../scratchpad/rupe{,2,3}.mjs` — **são temporários e somem**; o que vale é o
contrato desta seção 2.

## 11. Log

- **2026-08-28 (10ª sessão)** — §5.5 fechado e o PDF passou a chegar ao cliente. 🔴 **Três defeitos
  que só a consulta REAL do item 2 da UTAM revelou** (lote 432, alvo `07464960000151`, Piumhi/MG,
  as 5 fontes estaduais de MG num lote só): (1) **veredito, natureza e código de autenticação não
  existem na tela de andamento — só dentro do PDF**; enquanto o Laravel lia a tela, certidão limpa
  saía `Indeterminada` e o guarda de natureza era decorativo. O `baixarPdf` passou a extrair o
  texto do arquivo (`FlateDecode` + `inflateSync`, sem dependência nova). (2) **`arquivo_path`
  guardava o caminho do CONTÊINER** (`/dados/app/rpa/…`): volume compartilhado, endereço não — PDF
  gravado, do tamanho certo, e a tela sem documento. Agora o RPA devolve o relativo e o job adota o
  arquivo para `comprovantes/{user}/` pelo `adotarArquivoDoRpa`; backfill do lote 432 feito, sem
  novo protocolo. (3) **591 s de 600 no worker** — nove segundos de folga; job ganhou orçamento
  próprio derivado do `retry_after`. Resultado do lote: **cível e criminal Negativas** com PDF,
  código e validade, CADIN-MG e protesto-MG Negativas, CND estadual estornada. Testes: **993
  Laravel** verdes (as 5 vermelhas são de outras frentes) + 43 Node.
- **2026-08-28 (9ª sessão)** — 🟢 **A CRIMINAL FUNCIONA E VOLTOU À VENDA.** Solicitação
  `202608280035512616`, comarca Belo Horizonte, **"CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA"**,
  liberada no mesmo minuto, PDF de 15 KB baixado, válida até 26/11/2026. R$ 0,00 de origem.
  🔴 **A causa não era nenhuma das duas hipóteses que este doc publicava** — o pedido real leu
  `escolhas_antes: natureza=CRIMINAL`, provando que a tela nunca perdeu a escolha. A causa era o
  `esperarAjax` cego: `conferirMontagem` lê o CLIENTE, e o cliente estava certo enquanto a resposta
  que leva a escolha ao BEAN do servidor ainda não tinha chegado. Tela certa, servidor no default —
  e o default é `CIVEL`, que é por que a cível nunca sofreu. Lição de método: **conferir o cliente
  não prova o servidor.** 🔴 Segunda descoberta, e ela já estava mordendo a cível em produção:
  **veredito, natureza e código de autenticação NÃO existem na tela de andamento, só dentro do PDF**
  — uma certidão limpa saía `Indeterminada`, com o cliente pagando e sem resposta. O `baixarPdf`
  passou a extrair o texto do arquivo (streams `FlateDecode`, `inflateSync`, sem dependência nova) e
  a devolver `titulo` + `texto`. ⚠️ O título da criminal **não** é "CERTIDÃO CRIMINAL NEGATIVA".
  Terceira medição: **o select de comarca é o ÚNICO controle mudo da tela** — não dispara ajax, e a
  espera nova travava a montagem inteira em 15 s por causa dele; virou dado no `seletores.json`
  (`disparaAjax`), não regra no código. Entregues junto: remontagem do formulário na etapa 2,
  `lerEscolhasVivas`, `exigirNatureza` no provider (natureza errada = `fatal` + estorno + documento
  descartado), número da solicitação no log assim que o `confirmar` volta, imagem do RPA
  reconstruída. Fluxo completo em ~254 s (era 568 s). Testes: **43 Node** + **234 Laravel** verdes,
  8 casos novos em `TjmgNaturezaDivergenteTest`. Trava de protocolo reaberta e **fechada de volta**.
- **2026-08-28 (8ª sessão)** — Fluxo real reparado e revalidado ponta a ponta. Causas combinadas:
  trava `RPA_TJMG_PERMITIR_PROTOCOLO=false`; `RpaTjmgProvider` ainda retornava `array` enquanto o
  motor atual exige `RespostaProvider`; rota Node de `iniciar` exigia token externo embora a
  própria página resolva o captcha nessa etapa; leitor fotografava a caixa depois do disparo e
  podia classificar entrega rápida como código antigo. Corrigidos contrato, validação e ordem da
  fotografia. Pedido cível real `202608280035508046`: código solicitado às 04:56, lido e aceito
  automaticamente, solicitação gravada às 04:58, certidão liberada e PDF baixado, válida até
  26/11/2026. Gate permaneceu ligado por autorização explícita do owner. Testes: 17 Laravel + 37
  Node verdes.
- **2026-08-28 (7ª sessão, parte 3)** — 🔴 **A criminal reprovou no primeiro pedido real e saiu da
  venda.** Pedimos `natureza=CRIMINAL` (lote 431, pela tela) e o TJMG devolveu **"CERTIDÃO CÍVEL
  NEGATIVA"**. A cível não é afetada: ela pede CIVEL, que é o default da tela, e por isso acerta
  **mesmo que a natureza esteja sendo perdida** — é essa coincidência que escondeu o defeito.
  ⚠️ **Escrevi uma causa raiz errada e a corrigi na mesma sessão.** Afirmei que o ajax dos selects
  devolvia o rádio ao default, apoiado no HTML que o RPA arquiva. Esse arquivo **não serve de prova**:
  valor posto por JS é propriedade, não atributo, e `page.content()` serializa o atributo do
  servidor — o `checked` em CIVEL aparece lá mesmo com o rádio vivo em CRIMINAL. O `certidao.js`
  avisa isso na linha ~450 e eu usei o arquivo como evidência assim mesmo.
  **Medido depois, contra o formulário público e sem protocolar:** os selects **NÃO** desfazem a
  escolha (CRIMINAL sobrevive a +4 s) e a lista de `tipoCertidaoCertidao` é **idêntica** nas duas
  naturezas. Duas hipóteses refutadas; a causa segue aberta, e o que falta medir está depois do
  `exigirTrava()` — custa um pedido real, que não dei sozinho (§5.4).
  ✅ **Corrigido na mesma sessão: `esperarAjax` nunca esperava.** `waitForNetworkIdle` mediu
  5002 ms sem assentar e o `.catch()` engole o timeout — o badge do reCAPTCHA mantém tráfego de
  fundo, então "rede parada" nunca acontece. Todas as esperas do fluxo eram pausas fixas de 5 s que
  não garantiam nada. **Trocado pelo marcador positivo do próprio A4J** (`onafterajax` contado, com
  a marca colhida ANTES da ação e falha alta no estouro): 325 ms no rádio e 422 ms no select, contra
  5 s cegos. Como são ~20 esperas por pedido, isso devolve ~1min30 ao orçamento do job — o mesmo que
  estourou no §5.5. 39 testes verdes no contêiner. ⚠️ **Falta o rebuild da imagem** (`docker/` vem
  da imagem, não do bind-mount), e o container vivo segue com o código antigo.
  🔴 **Segundo achado, do mesmo lote: o motor perde o resultado de um pedido já protocolado** (§5.5).
  O RPA levou 568 s contra os 600 s do `--timeout` do worker; o job foi morto ~30 s após a última
  chamada, antes de gravar. O estorno funcionou (saldo voltou íntegro, sem reprotocolar), mas ficou
  uma certidão órfã no tribunal e **o número da solicitação não é persistido em lugar nenhum** —
  só foi recuperado lendo a caixa de e-mail. Duas correções propostas no §5.5.
  ✅ **Mapa município → comarca colhido** (§4.2): 853 municípios, o total exato de MG, zero colisões,
  direto do Guia Judiciário do TJMG. `ComarcaTjmg::resolver()` passou a usá-lo — **556 municípios
  que antes deixavam a fonte indisponível agora resolvem sozinhos**. 5 testes novos.
  ⚠️ Fica registrado que o `localidades_MG.pdf` que os buscadores oferecem é um **stub** que só
  aponta para o Guia, que as linhas da tabela **não fecham `</tr>`** (regex estrita perde comarca de
  linha única) e que município e distrito vêm na mesma tabela, separados só pelo `colspan`.
- **2026-08-28 (7ª sessão, parte 2)** — **F5 fechada: o prazo passou a ser dito ANTES da compra.**
  Chip `Prazo: 2 dias úteis` (`PESO_ENTREGA`) nas duas naturezas, com as três coisas medidas juntas:
  a emissão direta é o caminho COMUM (prometer 2 dias por padrão seria pessimismo que perde venda),
  a análise é de **2 DIAS ÚTEIS prorrogáveis** pelo servidor (pedido de sexta vence na terça, e por
  isso não se escreve "48h"), e existe o ramo terminal de **pendência com comparecimento ao Fórum**,
  que a automação não fecha e devolve o valor. O número sai do MESMO env de
  `rpa.tjmg.prazo_dias_uteis` — cujo comentário já dizia ser "o prazo que a TELA promete", enquanto
  nada na tela o lia. `TjmgPrazoNaVitrineTest` guarda a igualdade dos dois lados.
  🔴 **Divergência corrigida de passagem:** o card do `tjmg_processos` afirmava *"Não existe
  certidão cível ou criminal estadual de MG disponível"*. Era verdade até 2026-08-27 e virou o pior
  tipo de texto de vitrine — o que nega o produto vendido na mesma tela. Agora aponta as duas
  certidões como as outras consultas do catálogo.
- **2026-08-28 (7ª sessão)** — **seletor de comarca entregue** (§4.1): a comarca virou o terceiro
  campo de escopo territorial, com `<select>` das 298 na tela do `/app/consultas`. O caminho curto
  que o handoff anotava — acrescentar as chaves em `advocacia.fontes_por_municipio` — foi
  **descartado depois de olhar o alvo**: os dois campos convivem no mesmo alvo com valores
  DIFERENTES (a CND Municipal quer a cidade da sede, o TJMG quer a comarca competente), e sobrepô-los
  faria escolher a comarca trocar o slug de uma fonte que COBRA. Peças: `EscopoConsulta::CAMPO_COMARCA`
  + `TODOS`, `advocacia.fontes_por_comarca`, `ComarcaTjmg::regra()`, entrada `comarca` em
  `CAMPOS_ALVO` com `controle: 'lista'`, tag `#fontes-opcoes-escopo` no blade e `comarcaSugerida()`
  no JS. **Limpeza que veio junto:** o par `[uf, municipio]` estava escrito à mão em 4 lugares
  (preview de preço + os dois montadores de alvo da API pública + `camposDe`) e virou
  `EscopoConsulta::TODOS`; o `CatalogoApiService` publicava o parâmetro por ternário, e um terceiro
  campo cairia calado no ramo do município — virou `match`. 5 testes novos, verdes; a suíte de
  advocacia + support + API fecha em 742 (a única vermelha, `cobertura-municipal-modal`, é de outra
  sessão: o id sumiu do working tree e está intacto no HEAD).
  ⚠️ **Pré-seleção só em MG, de propósito**: nome de município se repete entre estados, e casar
  "Cachoeira" de outra UF com a comarca mineira homônima tornaria a fonte aplicável sozinha —
  cobrando uma certidão que não fala do alvo. Fora de MG a escolha é explícita.
  **Não feito:** a validação PELA TELA (clicar no `/app/consultas` com alvo e fonte marcados) — a
  conferência foi estrutural (a página em produção serve a tag com as 298 e o checkbox anuncia o
  escopo `comarca`), e o clique ponta a ponta é o item 3 do §0.2, que protocola de verdade.
- **2026-08-27 (6ª sessão)** — **F4 entregue** e a fonte está no catálogo, vendável a R$ 1,00 (PF e
  PJ). Peças: `RpaTjmgProvider` (orquestra iniciar → e-mail → confirmar → andamento numa chamada,
  porque a emissão costuma ser imediata), `CertidaoTjmgFonte` + as duas naturezas,
  `CodigoVerificacaoTjmg`. Este último **não reusa `ImapInboxReader::naoLidos()` de propósito**:
  aquele MARCA COMO LIDO ao ler o corpo, o que é certo para a ingestão e seria um bug aqui — um
  poll consumiria o e-mail na primeira passagem e as seguintes achariam a caixa vazia (foi o que
  fez um pedido bem-sucedido parecer perdido nesta mesma sessão).
  🔴 **Incidente: derrubei a produção por ~6 minutos.** Registrei as duas fontes no
  `AppServiceProvider` enquanto a classe-pai ainda declarava `FonteDocumentoVigente,
  FonteNaoIdempotente` sem implementar `blocoCertidao()` e `motivoSemReteste()`. `php -l` passa (o
  erro é de instanciação, não de sintaxe) e o `FonteRegistry` é construído no BOOT — o container de
  serviços não monta e **a aplicação inteira** responde 500. Outra sessão comentou as linhas para
  levantar. Regra que fica no comentário do próprio arquivo: **fonte nova só entra naquela lista
  depois de `php -l` E de instanciar a classe uma vez.** Mesma família de
  `[[feedback-dependencia-nova-quebra-prod]]`.
- **2026-09-16** — 🔴 **As duas ressalvas de leitura passaram a viajar com o RESULTADO.** A mensagem
  do desfecho entregue era `null`: o cliente recebia a palavra *"Negativa"* sozinha, e lia "não tem
  processo em Minas Gerais". Os avisos existiam, com peso 4, mas em
  `advocacia.catalogo_fontes.especificidades` — que o `ResultadoDetalhePresenter` **não enxerga** e o
  e-mail de entrega também não (ele leva só `chave` + `status`). O card morre na compra.
  Hoje a mensagem diz, nos DOIS vereditos: que a certidão é **por comarca** e **qual** comarca cobre
  (nomeada, de 298), e que só responde por **processos ATIVOS** (Provimento 355/2018), logo não é
  histórico. ⚠️ Achado do caminho: `ComarcaTjmg::resolver()` devolve o REGISTRO, não o id — teste que
  compara a comarca com o próprio campo do bloco passa mesmo nomeando a comarca errada; comparar com
  o literal esperado.

- **2026-08-27 (5ª sessão)** — 🟢 **PROVADO EM PRODUÇÃO.** Solicitação `202608270035507109`
  (cível · 1ª instância · Belo Horizonte · CPF do dono da conta) protocolada e **LIBERADA no mesmo
  minuto**, válida até 25/11/2026. Custo R$ 0,00.
  **Sete armadilhas medidas, todas custaram uma corrida cada — e nenhuma daria erro visível:**
  (1) o `btnGerarCodigo` **não** passa pelo captcha (é `A4J.AJAX.Submit` com `ajaxSingle`); seguir a
  função `onClickGerarCodigo` do iframe clica no Salvar com o código vazio e o JSF recusa **em
  silêncio**, porque o include de mensagens do fieldset está COMENTADO no fonte;
  (2) ele abre um **MODAL** cujo botão `formEmailCodigoVerificacao:gerarCodigoVerificacaoCertidao` é
  quem manda o e-mail;
  (3) **todo controle de escolha** (radios E os dois selects) dispara ajax que re-renderiza e
  **apaga os campos de texto já preenchidos** — regra: primeiro tudo que re-renderiza, depois todo o
  texto, nunca intercalar;
  (4) o ajax é **assíncrono**, então a conferência de leitura passava antes de a resposta chegar e
  apagar: é preciso esperar a rede assentar entre um controle e o outro;
  (5) o teto dessa espera tem de ser CURTO (5 s) — com 15 s o pior caso somava mais que os 180 s do
  `rpa.timeout` e a chamada morria por fora;
  (6) o Salvar da etapa 2 **navega**, e sem armar a espera de navegação antes do clique a leitura
  morre com "detached Frame" — perdendo o resultado de um pedido que FOI gravado;
  (7) o RichFaces mostra um modal **"Aguarde"** durante o processamento; ler a tela com ele aberto
  devolve a tela anterior e faz sucesso parecer falha.
  **Duas descobertas que mudam o produto:** a emissão é **IMEDIATA** quando não há inconsistência
  (os "2 dias úteis" são o teto do caminho lento, não a regra), e a certidão vale **90 dias**, dado
  que a própria tela de andamento declara. Também medido: a etapa 2 **não consome CapSolver** — o
  botão visível chama o iframe, que roda o grecaptcha de verdade no nosso chromium. Durante a
  sessão o sistema do TJMG subiu de `v9.33.2_20260811153700` para `v9.33.3_20260826142708` sem
  quebrar nenhum seletor.
- **2026-08-27 (4ª sessão)** — **F0 DECIDIDA** (a OficialData assina, com teto, trilha e a criminal
  como fonte sensível) e **F3 escrita**: 3 rotas no contêiner (`iniciar`/`confirmar`/`andamento`),
  bloco `alvos.tjmg` em `seletores.json` (versão `2026-08-27.1`), `abrirContextoSolto()` no
  `navegador.js`, código de falha `DESAFIO_ANTIBOT`, trava dupla `RPA_TJMG_PERMITIR_PROTOCOLO`,
  `RpaClient::tjmg*`, bloco `rpa.tjmg` no config. 5 testes de contêiner + 6 de Laravel, verdes; a
  suíte do RPA inteira segue verde (35 no contêiner, 113 no Laravel). **Medição nova que mudou o
  código:** o radio `tipoDocPesquisado` dispara ajax do JSF que **cria** os campos do documento
  (`cpfPesquisa` + identidade/mãe/pai no CPF; `cnpjPesquisa` no CNPJ) — eles não existem na carga
  limpa, e preencher sem esperar mandaria o pedido SEM o documento. Também medido: o submit real
  `gravarNovaSolicitacao` é **oculto** (`offsetParent` nulo), só clique programático o alcança.
  🔴 **Zero pedido protocolado; as telas de resposta continuam sem medição, e é isso que a trava
  guarda.**
- **2026-08-27 (3ª sessão)** — **F0 lida** (a decisão continua com o dono do negócio). Achados que
  mudam o desenho, todos da cartilha oficial da Corregedoria-Geral (out/2019), lida página a página:
  (a) **não existe termo de uso** do RUPE, e `www.tjmg.jus.br` é `403` até para buscador; (b) a
  única restrição de legitimidade — *"somente ao próprio interessado, ao seu procurador legalmente
  constituído ou mediante requisição judicial"* — é da certidão **Histórica (CAC)**, e é justamente
  por isso que ela **não é liberada ao público**; a Normal cível/criminal não tem cláusula
  equivalente; (c) solicitante e pesquisado são blocos **separados** do formulário, por desenho;
  (d) o prazo **não é 48 h, são 2 dias úteis prorrogáveis**, e há caminho de **emissão direta**
  quando não há inconsistência; (e) três estados novos e terminais: **pendência com comparecimento
  ao Fórum**, **cancelamento pelo servidor** e **positiva por homônimo** (que é `INDETERMINADO`, não
  Positiva); (f) **o PDF é apagado na origem após 3 meses**. Confirmado também que
  `www8.tjmg.jus.br/certidaoJudicial/…` segue `404` — o resultado de busca que a lista viva é
  índice velho.
- **2026-08-27 (2ª sessão)** — **F1 e F2 entregues** e contrato corrigido por nova medição, ainda
  sem protocolar nada. O que mudou de fato no desenho: (a) o captcha vive num **iframe do próprio
  RUPE** (`/rupe/recaptcha.html`) que só escreve o token em `#responseCaptcha` e clica no botão
  real — o RPA não precisa tocar no `grecaptcha`; (b) **`pageAction` = `submit`**, medida, e não
  suposta; (c) **o botão visível não submete** — `enviaRecapthca`/`enviaRecaptcha` só chamam o JS,
  quem submete é `gravarNovaSolicitacao` (criação) e `pesquisar` (andamento); (d) existe um **4º
  fluxo**, `formAutenticarDocumento:pesquisarDocumento`, que pode recuperar o PDF por código sem o
  CPF do solicitante — medir na F3; (e) são **298** comarcas, com id interno não-alfabético
  (ABAETÉ=7, ABRE CAMPO=1), agora em `config/comarcas_tjmg.php`. Entregue: `ComarcaTjmg`,
  `CapSolver::resolverRecaptchaV3`, 9 testes verdes. **F0 segue aberta e bloqueando a F3.**
- **2026-08-27** — SDD escrito a partir de medição real. Reverte a conclusão de 2026-08-24
  ("RPA é beco"): o bloqueio era do host institucional, não do sistema de certidões. Contrato das
  duas telas, nomes exatos dos campos, sitekey do v3 e regras do produto na origem, todos medidos.
  **Zero pedido protocolado, zero real gasto.** Nenhuma linha de código escrita — F0 é decisão.
