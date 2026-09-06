---
status: concluido
atualizado: 2026-09-06
owner: OficialData
tags: [verticais, advocacia, skynet, telegram, investigacao, consultas]
---

# Buscas de pessoa pela ponte Telegram — placa, nome, telefone, e-mail

**Objetivo:** vender os quatro caminhos de busca do bot `@Skynet07Robot` nas DUAS superfícies —
vitrine `/app/consultas` (à la carte) e canvas `/app/investigacao` — sem escrever motor novo.

Desenho da ponte: [`../../../plataforma/telegram.md`](../../../plataforma/telegram.md).
Contrato do provedor: [`../../../provedores/skynet/README.md`](../../../provedores/skynet/README.md).

---

## 1. ENTREGUE em 2026-08-27 — as quatro vendendo

| Busca | Comando | Classe `Fonte` | Grupo da vitrine | Gate `.env` prod | Vende hoje |
|---|---|---|---|---|---|
| Ficha por CPF | `/cpf3` | `Fontes/Investigacao/InvestigativaCpfFonte` | `pessoa_fisica` | `SKYNET_CPF_HABILITADO=true` | ✅ |
| Dono do veículo pela placa | `/placa` | `Fontes/Advocacia/ConfirmacaoVeicularFonte` | `patrimonio` | `SKYNET_PLACA_HABILITADO=true` | ✅ |
| CPF pelo nome completo | `/nome` | `Fontes/Investigacao/BuscaCpfPorNomeFonte` | `pessoa_fisica` (1º) | `SKYNET_NOME_HABILITADO=true` | ✅ |
| Titular do telefone | `/telefone` | `Fontes/Investigacao/TitularTelefoneFonte` | `pessoa_fisica` | `SKYNET_TELEFONE_HABILITADO=true` | ✅ |
| Titular do e-mail | `/email` | `Fontes/Investigacao/TitularEmailFonte` | `pessoa_fisica` | `SKYNET_EMAIL_HABILITADO=true` | ✅ |

O que a execução mudou em relação ao plano abaixo — **leia antes de usar este doc como referência**:

1. **`/telefone` devolve ENDEREÇO completo.** Não estava previsto: o smoke mostrou logradouro,
   número, bairro, município, UF e CEP em registro ÚNICO (sem `RESULTADO`). É a única fonte do
   catálogo inteiro que responde "onde a pessoa está" a partir de um contato, e virou o argumento
   comercial dela.
2. **`/email` é o indício mais fraco do catálogo, e isso foi MEDIDO.** O smoke com um e-mail pessoal
   conhecido devolveu **pessoa que não é a titular**. Por isso a fonte devolve LISTA mesmo com um
   resultado só e **nunca** nomeia um titular — ao contrário de `/telefone` e `/placa`.
3. **`/email` e `/nome` têm a mesma forma e grafias DIFERENTES do documento** (`CPF/CNPJ` × `CPF`).
   Reusar o parser de um no outro grava "nada consta" sobre busca que achou gente.
4. **A `busca_cpf_por_nome` NÃO entra no modal do canvas** (`CATALOGO_FORA_DO_CANVAS`). O canvas já
   vende a mesma chamada por caminho próprio, que filtra máscara e grava identidade — listar a fonte
   crua ao lado seria o segundo controle para o mesmo clique. Contraria o item 1 da F3 original.
5. **`FonteSkynetBase::documento()` NÃO precisa de override** (a SDD dizia que sim). Só
   `aplicavelPara()` e `params()` o chamam; sobrescrevendo os dois, ele fica sem consumidor. O molde
   `ConfirmacaoVeicularFonte` já fazia assim — o código venceu o doc.
6. **Entrou trabalho não previsto: máscara e validação inline em TODO campo de parâmetro.** Origem:
   uma placa digitada com `0` no lugar de `O` era recusada sem dizer qual caractere estava errado.
   Ver a seção 7.

O que já existe e NÃO precisa ser reescrito:

- `App\Support\Telegram\ComandoSkynet` — enum com a grafia exata, `normalizar()`, `exigencia()`,
  `pessoal()`, `ativo()`. Os 6 comandos já estão declarados, inclusive `telefone` e `email`.
- `App\Services\Consultas\Providers\SkynetProvider` — job, throttle, estorno, breaker e trilha
  herdados. `estruturar()` já roteia `/nome`, `/placa` e `/cpf3`; `classificar()` idem.
- `App\Support\Telegram\RespostaSkynet` — parsers `nome()`, `cpf()`, `placa()` + o portão
  `reconhecida()`.
- `App\Services\Consultas\Fontes\FonteSkynetBase` — `pronta()` de gate triplo, `normalizar()` com
  os 4 estados, `bloco()`.
- `php artisan skynet:consultar {comando} {argumento}` — smoke pago sem cobrar saldo nem persistir.

O que falta: **parser de `/telefone` e `/email` (nunca medidos)** e **a casca de `Fonte` + os
registros de catálogo** de `/nome`, `/telefone` e `/email`.

---

## 2. Invariantes — quebrar qualquer uma custa dinheiro ou a conta do bot

1. **`ComandoSkynet` é o ÚNICO lugar da grafia.** `/cpf3` não é `/cpf`. Nenhuma string de comando
   nova em fonte, provider, controller ou JS.
2. **Argumento malformado é recusado ANTES de sair.** O bot não devolve erro: devolve "não
   encontrado" DEPOIS de consumir a consulta do plano. `normalizar()` é a peneira.
3. **Toda fonte Skynet é `FonteNaoIdempotente`.** A ponte é uma conta de USUÁRIO real e a mensagem
   é at-most-once: silêncio pode ter consumido a consulta do outro lado. Retry automático manda a
   mesma pergunta duas vezes — é o padrão de spam que custa a CONTA, não a mensagem. Implementar
   `motivoSemReteste()` com texto voltado ao cliente.
4. **`RespostaSkynet::VOCABULARIO` precisa de entrada ANTES de ligar o comando.** Sem entrada,
   `reconhecida()` cai no `trim($texto) !== ''` e QUALQUER texto (aviso de limite de plano, sessão
   recusada, flood) vira resposta faturada e grava "nada consta" sobre quem nunca foi consultado.
   Regra da função: **2 chaves distintas** do vocabulário na resposta.
5. **Parser nunca por adivinhação.** Fixture real primeiro (fase F1), parser depois.
6. **Sem comprovante, sem veredito.** Origem é bot de terceiro: nada de fé pública. Bucket `dados`
   no presenter, entrada em `SEM_VEREDITO`, sigla em `SIGLAS_DADOS`, `esferas => 'privada'`.
7. **Todas são fonte sensível.** Buscar pessoa a partir de dado pessoal exige finalidade declarada
   (`telegram.skynet.exigir_finalidade`, mín. 10 chars). Cada uma entra em
   `advocacia.fontes_sensiveis` com **gate próprio** — ligar a ficha de CPF não pode publicar junto
   a busca reversa de telefone. Efeito colateral desejado: fonte sensível fica fora do escopo
   emissível da API pública (`App\Support\Api\EscoposApi`) por construção.
8. **Preço R$ 1,00, fora do desconto.** Entra em `advocacia.precos_sem_desconto` e em
   `advocacia.preco_plano_excecoes` — consulta do plano do bot está fora da economia InfoSimples e
   o piso de R$ 0,40 do preço fixo por plano venderia abaixo do custo.
   Exceção já existente: `confirmacao_veicular` TEM escada por tier em
   `advocacia.precos_por_plano` — manter.
9. **Só entra em `$fontesPublicasValidadas`** (topo de `config/advocacia.php`) **depois do smoke com
   resposta real**, com o comentário dizendo a data e o arquivo da fixture.

---

## 3. Decisão de arquitetura — a entrada não é o documento do alvo

**Padrão adotado: o da placa.** O alvo do lote continua sendo o CPF/CNPJ (é quem paga, onde o
resultado pendura, e o que o presenter, o estorno e a investigação endereçam). O argumento da busca
viaja como **campo extra do alvo**:

```
tela (input) → POST dados_pf[i][<campo>] → ConsultaController monta $alvo['<campo>']
             → Fonte::aplicavelPara($alvo) lê o campo → Fonte::params($alvo) devolve ['argumento' => …]
             → SkynetProvider::consultar($slug, $params)
```

Referência viva: `ConfirmacaoVeicularFonte::placa()` (lê `$alvo['placa'] ?? $alvo['identificador']`)
e `ConsultaController.php:2764` (a linha que injeta `placa` no alvo — sem ela a fonte é sempre
inaplicável, o lote cobra, o job pula e estorna).

**Rejeitado: lote sem alvo.** Motor, cobrança, estorno, acervo, presenter e canvas todos assumem um
alvo documental. Busca reversa "não sei de quem é este telefone" continua atendida: o usuário
informa o alvo que está investigando e o telefone/e-mail no campo extra — o resultado é justamente
"o titular é/não é essa pessoa".

**Campos novos:** `nome_busca`, `telefone`, `email`.

⚠️ `nome_busca`, não `nome`: `nome` já existe em `advocacia.requisitos_pf` como o nome do TITULAR do
CPF (usado por certidões que exigem identidade). Reusar a chave faria o nome do alvo virar termo de
busca sozinho, e o campo mudaria de significado conforme a fonte marcada.

---

## 4. Fases

### F0 — placa: JÁ ESTÁ NO AR (2026-08-27). Não refazer.

🔴 **`confirmacao_veicular` está completa e vendendo.** Classe, parser, fixture
`tests/Fixtures/Skynet/placa.txt`, `catalogo_fontes`, grupo `patrimonio`, esfera `privada`, preço
cheio R$ 1,00 + escada por plano (0,40 / 0,60 / 0,80), `preco_plano_excecoes`, `fontes_sensiveis`,
`$fontesPublicasValidadas`, teste `tests/Unit/Advocacia/ConfirmacaoVeicularFonteTest.php`. O gate
`SKYNET_PLACA_HABILITADO=true` está no `.env` **e** conferido dentro do container. Executa em linha
no drawer do canvas **e** no painel à la carte. Ela é o **molde** das três fontes da F2 — leia antes
de escrever qualquer linha.

Sobra desta fase, se ainda não estiver feito:

1. Conferir na tela que `placa` é campo **digitável** na venda avulsa. O comentário em
   `config/advocacia.php` (`requisitos_alvo.confirmacao_veicular`) e em `public/js/campos-consulta.js`
   diz "vem por prefill, o usuário não digita" — o input já existe em `CAMPOS_ALVO`; se ele só
   aparece com prefill, ajustar o `placeholder` e o comentário.
2. Conferir o modal de finalidade (é fonte sensível) e o preço na etapa 3.

⚠️ Mexer no `.env`: Edit/Write troca o dono para `claude:claude` e derruba o app —
`chgrp www-data .env && chmod 640 .env` depois, conferir com `grep` **dentro** do container (save
atômico quebra bind de arquivo) e `php artisan config:cache` como `www-data` em **app, worker e
scheduler**.

### F1 — smoke pago de `/telefone` e `/email` (bloqueia a F2)

Sem resposta real não há parser nem vocabulário. Usar dado próprio conhecido (telefone/e-mail do
Felipe), nunca de terceiro:

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 \
  php artisan skynet:consultar telefone 67999999999 --finalidade="smoke de contrato" --json \
  > /var/www/html/assets-privados/smokes/skynet-telefone-2026-XX-XX.txt 2>&1
```

**Redirecionar a saída para arquivo ANTES de rodar**: reler é grátis, repetir cobra. `--json`
imprime o retorno cru, que é o que interessa para escrever o parser.

⚠️ **O comando morre no gate antes de gastar.** `SkynetService::consultar()` levanta
`COMANDO_DESLIGADO` quando `telegram.skynet.comandos.<x>` é `false`, e os dois nascem assim. Para o
smoke: ligar `SKYNET_TELEFONE_HABILITADO` / `SKYNET_EMAIL_HABILITADO` no `.env`, `config:cache`,
rodar, e **desligar de volta** até a F2 fechar — comando ligado sem fonte no catálogo não vende
nada, mas deixa a porta aberta.

Entregar da F1:
- `tests/Fixtures/Skynet/telefone.txt` e `tests/Fixtures/Skynet/email.txt`, **sanitizados**
  (documento e contato reais trocados por valores fictícios coerentes com o formato).
- 1 linha por smoke em `docs/provedores/skynet/smokes.md` (ledger append-only).
- O formato descrito em `docs/provedores/skynet/README.md`.

Se o bot **não** atender um dos dois comandos, parar ali: registrar no ledger, deixar a fonte fora
do catálogo e seguir com o que responde. Não inventar parser para resposta não medida.

### F2 — três fontes novas no catálogo

Classes (todas `extends FonteSkynetBase implements FonteNaoIdempotente`):

| Chave | Classe | Comando | Campo de entrada | `aceitaPessoa()` |
|---|---|---|---|---|
| `busca_cpf_por_nome` | `Fontes/Investigacao/BuscaCpfPorNomeFonte` | `/nome` | `nome_busca` | `['PF','PJ']` |
| `titular_telefone` | `Fontes/Investigacao/TitularTelefoneFonte` | `/telefone` | `telefone` | `['PF','PJ']` |
| `titular_email` | `Fontes/Investigacao/TitularEmailFonte` | `/email` | `email` | `['PF','PJ']` |

`aceitaPessoa` é `['PF','PJ']` nas três porque **a entrada não é o documento do alvo**: quem procura
o titular de um telefone a partir do CNPJ da empresa investigada tem a mesma pergunta legítima.

🔴 **`FonteSkynetBase` assume CPF do alvo em três métodos** — `aplicavelPara()`, `params()` e
`documento()`. As três fontes novas partem de um argumento que NÃO é o documento do alvo, então
sobrescrevem os três, como a `ConfirmacaoVeicularFonte` fez para a placa. Herdar qualquer um deles
faz a fonte buscar o CPF do alvo em vez do que o usuário digitou.

Cada classe implementa, no molde da `ConfirmacaoVeicularFonte`: `chave()`, `slug()`, `comando()`,
`aceitaPessoa()`, `aplicavelPara()`, `params()`, `motivoIndisponivel()`, `motivoSemReteste()`,
`mapearSucesso()` e o helper privado que lê o campo do alvo (aceitando também `identificador`).

Registro — **7 pontos, e o 7º é o que morde**. Fonte registrada, precificada e liberada fica
INVISÍVEL sem ele:

1. `app/Providers/AppServiceProvider.php:~187` — instanciar no array do `FonteRegistry`.
2. `app/Support/Telegram/RespostaSkynet.php` — `VOCABULARIO['/telefone']`, `VOCABULARIO['/email']`
   e os parsers `telefone()` / `email()` (dos fixtures da F1). `/nome` já tem os dois.
3. `app/Services/Consultas/Providers/SkynetProvider.php` — casos novos em `estruturar()` e
   `classificar()` para `/telefone` e `/email`. `/nome` já está roteado.
4. `config/advocacia.php` — **confira a grafia das chaves, elas não são intuitivas**:
   - `catalogo_fontes.<chave>` (`:516`, **não** `catalogo`): `tipos_pessoa`, `documentos_label`,
     `descricao`, `especificidades` — obrigatório um chip "Sem fé pública" e um "Indício", a origem
     é agregador privado.
   - `requisitos_alvo.<chave> => ['<campo>']`
   - `rotulos_campos.<campo>` (`RotulosCamposCompletosTest` cobra)
   - `esferas.<chave> => 'privada'` (`EsferaFonteCompletaTest` cobra)
   - `precos.<chave> => 1.00` · `precos_sem_desconto[]` · `preco_plano_excecoes[]`
   - `precos_por_plano.<chave>` **só se** houver escada por tier (a `confirmacao_veicular` tem;
     decidir por fonte, não copiar por reflexo)
   - `fontes_sensiveis.<chave> => (bool) env('SKYNET_<X>_HABILITADO', false)`
   - `$fontesPublicasValidadas[]` **só depois do smoke** (F1)
5. `config/consultas.php` — rótulo em `fonte_nome` (`:502`) e categoria em `fonte_etapa` (`:385`,
   o mapa que leva `confirmacao_veicular => 'patrimonio'`).
6. `app/Services/Consultas/ResultadoDetalhePresenter.php` — `ORDEM` (`:31`), `SIGLAS_DADOS`
   (`:174`), `SEM_VEREDITO` (`:449`) e o `match` de `blocos()` (`:732`) com um `bloco<Nome>()` novo.
   Sem `SEM_VEREDITO` o `CertidaoBadge` lê `status: "Positiva"` como pendência e carimba **Atenção
   em vermelho sobre o achado que o cliente pagou**.
   `config/orgaos.php` (`por_fonte`, `:446`) fica **de fora de propósito**: não há órgão emissor —
   atribuir a marca do Detran a dado de agregador privado seria mentira institucional.
7. 🔴 `config/advocacia.php` → **`grupos`** (`:1974`). É a AUTORIDADE da vitrine: `grupos()` itera
   por ela e `chavesDisponiveis()` sai daí. Fora dela `pronta()` responde `true` e a tela **nunca**
   oferece a fonte. As três vão em `grupos.pessoa_fisica.fontes[]` (a placa está em `patrimonio`,
   ao lado da `historico_veicular`, que é o par dela).

Mais dois pontos fora da lista de 7, porque são de tela e não de catálogo:

8. `public/js/campos-consulta.js` — 3 entradas em `CAMPOS_ALVO` (`nome_busca` texto,
   `telefone` `inputMode:'tel'` máscara `digitos`, `email` `tipo:'email'`).
   ⚠️ `CAMPOS_ALVO` mora **aqui**, não em `consulta-fontes.js` — aquele só consome via
   `window.CamposConsulta` (`REGISTRO_CAMPOS`).
9. `app/Http/Controllers/Dashboard/ConsultaController.php` — **4 lugares**, todos obrigatórios:
   regex/validação `dados_pf.*.<campo>` nos DOIS pontos (`:1554` e `:2563`), teto de tamanho no mapa
   de `:1210`, injeção no `$montarAlvo` (`:2764`) e o campo em `dadosPfDoContexto()` (`:4378`).
   Faltando a injeção no alvo, a fonte é **sempre inaplicável**: o lote cobra, o job pula e estorna.
   Já aconteceu com `parcela_codigo` — o comentário 🔴 dessa linha está lá contando a história.

### F3 — as mesmas fontes dentro da investigação

Boa notícia: `InvestigacaoController::catalogo()` (:2407) lê o **mesmo** `CatalogoFontesAvulsas`.
Fonte que entra no catálogo já aparece no modal "ver catálogo" do canvas. Falta:

1. **Prefill do argumento a partir do nó.** O canvas precisa mandar o campo extra junto do clique,
   como já faz com a placa do bem (`ConfirmacaoVeicularFonte` aceita `$alvo['identificador']`
   justamente para isso). Cada fonte nova deve aceitar o campo **e** `identificador`, para o clique
   nascido de um contato projetado na ficha investigativa (`/cpf3` já projeta `E-MAILS`,
   `TELEFONES PROPRIETÁRIO`, `TELEFONES COMERCIAIS` e `TELEFONES REFERENCIAIS`) funcionar sem que a
   tela renomeie campo.
2. **Passo fixo no card, quando couber.** `InvestigacaoController::EXPANSOES` (:119) é a lista de
   passos oferecidos direto no nó (teto de 4 por card, ver `passosDisponiveis()` :718). Avaliar
   entrar com `busca_cpf_por_nome` — as outras duas dependem de um contato já descoberto e cabem
   melhor como ação do contato do que do card.
3. **Não duplicar o que já existe.** `App\Services\Investigacao\BuscarCpfPorNome` continua sendo o
   caminho do nó **mascarado** (filtra por dígitos publicados pela Receita, confirma candidato único
   sozinho, grava `identidades_declaradas`). A `BuscaCpfPorNomeFonte` do catálogo é a venda avulsa
   da MESMA chamada, sem a lógica de máscara. As duas coexistem — a razão está no docblock de
   `DescobrirIdentidadePorCpf` (:20), que faz o mesmo par com a `InvestigativaCpfFonte`. Preço
   idêntico (R$ 1,00) nos dois caminhos, para que a superfície não vire arbitragem.

### F4 — testes, gates e docs

Testes (Pest, container `oficialdata-app-test-1`):

- `tests/Unit/RespostaSkynetTest.php` — parser de `/telefone` e `/email` contra as fixtures, mais
  o portão `reconhecida()` recusando texto fora do formato (aviso de plano) em cada comando novo.
- `tests/Unit/Advocacia/` — 1 arquivo por fonte, no molde de `ConfirmacaoVeicularFonteTest.php`:
  `aplicavelPara()` falso sem o campo, `params()` com o argumento normalizado, `mapearSucesso()`,
  `pronta()` respeitando o gate triplo.
- Feature: fonte marcada sem o campo obrigatório → 422 nomeando o campo pelo rótulo humano; fonte
  sensível sem finalidade → 422; lote com a fonte cobra uma vez e estorna quando o bot silencia.
- Guardas existentes que passam a cobrir as novas: `RotulosCamposCompletosTest`,
  `EsferaFonteCompletaTest`, `FontesSpPublicacaoTest`.

```bash
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/RespostaSkynetTest.php tests/Unit/Advocacia tests/Feature/SkynetComandosTest.php'
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pint app config public/js'
```

🔴 **Dois testes já estão vermelhos e NÃO são desta task — mas um deles é o guarda desta task.**
Medido em 2026-08-27 no `app-test`:

| Teste | Falhas | Causa | O que fazer |
|---|---|---|---|
| `tests/Feature/Advocacia/CamposAlvoNoFormularioTest.php:81` | 1 | Lê `public/js/consulta-fontes.js` procurando `chave: '<campo>'`, mas `CAMPOS_ALVO` foi extraído para `campos-consulta.js` | **Consertar ANTES da F2** — apontar o helper `jsConsultaFontes()` para `campos-consulta.js`. É exatamente o teste que existe para pegar "campo exigido sem input", a armadilha do ponto 8/9 acima. Enquanto estiver vermelho, ninguém está protegido |
| `tests/Unit/Advocacia/CatalogoFontesAvulsasTest.php:70` e `:125` | 2 | Asseguram a lista de grupos com `imoveis`, e o config partiu em `imoveis_registro` / `imoveis_rural` | Atualizar as duas asserções. Independente desta task, mas some da saída do Pest e para de mascarar falha nova |

Gates para o go-live (`.env` de prod, um por comando, todos nascem `false`):
`SKYNET_PLACA_HABILITADO`, `SKYNET_NOME_HABILITADO`, `SKYNET_TELEFONE_HABILITADO`,
`SKYNET_EMAIL_HABILITADO`. Depois: `config:cache` em app, worker e scheduler.
Rota nova (se houver) exige `route:cache` — sem ele a área logada inteira cai em 500.

Docs a atualizar **no mesmo commit**:
- `docs/provedores/skynet/README.md` — contrato dos comandos novos (formato de entrada, âncoras da
  resposta, o que é `nao_encontrado`).
- `docs/provedores/skynet/smokes.md` — ledger dos smokes pagos.
- `docs/plataforma/telegram.md` — se a ponte ganhar comportamento novo.
- Este arquivo — `status`, `atualizado` e o Log de progresso.
- `docs/backlog.md` — 1 linha.

---

## 5. Ordem de execução e critério de pronto

```
F0 ✅ (placa já no ar)  →  F1 (smoke telefone+email)  →  F2 (3 fontes)  →  F3 (canvas)  →  F4 (testes/docs)
                          └─ em paralelo: consertar CamposAlvoNoFormularioTest (guarda da F2)
```

F1 bloqueia F2 só para `/telefone` e `/email`. A `BuscaCpfPorNomeFonte` (`/nome`) já tem parser,
fixture e vocabulário — pode ser feita em paralelo à F1.

**Pronto quando**, para cada uma das quatro buscas:

- [x] aparece em `/app/consultas` com preço, descrição e chip de especificidade
- [x] aparece no modal de catálogo de `/app/investigacao` — **com uma exceção deliberada**: a
      `busca_cpf_por_nome` fica FORA (`CATALOGO_FORA_DO_CANVAS`), porque aquela tela já vende a mesma
      chamada por caminho próprio e melhor. Ver o item 4 da seção 1.
- [x] pede o campo de entrada com rótulo humano e recusa argumento malformado **antes** de cobrar
- [x] exige finalidade declarada e grava a trilha
- [x] o resultado aparece no detalhe do lote (os 4 registros do presenter) sem badge de veredito
- [x] silêncio do bot estorna e **não** reagenda sozinho (`FonteNaoIdempotente` nas três novas)
- [x] texto fora do formato conhecido não fatura e não grava "nada consta" (`VOCABULARIO` das duas
      novas, medido contra fixture)

## 6. Máscara e aviso de digitação — entrou junto, não estava no plano

**O caso (2026-08-27):** consulta por placa com `AT01C35` — um zero no lugar da letra `O`, o engano
de quem lê placa de foto. A máscara do campo era `codigo`, que aceita qualquer alfanumérico; o campo
ficou verde, o `Executar` recusou com "Complete os dados do alvo", e o usuário reescreveu o mesmo
valor sem enxergar qual caractere estava errado. **Gasto zero** (a fonte ficou INDISPONÍVEL, que é o
desenho certo), mas a venda não aconteceu.

Eram dois defeitos, e nenhum era da placa em particular:

1. campo de parâmetro **sem máscara** aceita o caractere impossível;
2. o problema do valor só aparecia no **POST**, longe do input que o causou.

**Correção, num lugar só.** `public/js/campos-consulta.js` é o registro que as DUAS telas consomem —
`/app/consultas` (`consulta-fontes.js`) e o drawer do canvas (`investigacao.js`). Regra escrita à mão
em uma delas volta a divergir da outra, que é exatamente como a checagem de UF acabou existindo só na
vitrine.

- **Máscara `placa`, corrigida POR POSIÇÃO.** As duas formas brasileiras têm as mesmas casas fixas:
  1ª–3ª sempre LETRA, 4ª sempre DÍGITO, 6ª e 7ª sempre DÍGITO. Só a 5ª aceita as duas (dígito no
  antigo `ABC1234`, letra no Mercosul `ABC1D23`). Logo `0` numa casa de letra **só pode** ser um `O`
  mal lido — a troca é lossless, não chute. `AT01C35` vira `ATO1C35` enquanto se digita.
  ⚠️ A correção **para** nos pares ambíguos: `P`↔`0` não é corrigível (`P` é letra válida na 1ª–3ª,
  `0` é dígito válido na 4ª), e trocar um pelo outro seria a tela inventando placa.
- **`validarCampo(chave, valor)`**, exportado do registro e chamado pelas duas telas. Cada campo
  declara `valida:` e a frase aparece EMBAIXO do input, durante a digitação. A da placa diz **qual
  casa** está errada e **qual caractere** foi digitado — "formato inválido" foi o que o usuário leu
  sem conseguir achar o zero no meio das letras.
- **Máscara em todo campo livre que sobrou:** `nome`/`nome_mae`/`nome_pai`/`nome_busca` (máscara
  `nome`), `uf_nascimento` (`uf`), `titulo_eleitoral` e `rg_digito` (`digitos`), `ano` (`digitos`).
  Única exceção declarada: **`rg`**, cujo formato varia por estado — filtrar mutilaria documento
  válido de alguém.
- As checagens de UF e de cartório escritas à mão nas duas telas **foram removidas**: viraram
  entradas de `VALIDACOES`. Teste guarda contra o retorno delas.

Guarda: `tests/Feature/Advocacia/MascarasDeEntradaTest.php` — nenhum campo de parâmetro pode ser
texto livre, o aviso da placa tem de nomear posição e caractere, e o que a máscara produz tem de ser
aceito por `ComandoSkynet::Placa->normalizar()` (tela verde e POST recusando o mesmo valor é o
divórcio que o teste impede).

## 7. A saída do CPF descoberto — guardar no cadastro (2026-09-06)

A `/nome` é a única fonte da vitrine que **produz** um documento em vez de partir dele. Até aqui,
o documento produzido morria na tela: o card imprimia os candidatos e acabava. Quem tinha pago para
descobrir o CPF o recadastrava **à mão** em outra aba, redigitando o número e o nome que a origem
já havia devolvido — e CPF digitado à mão é como nasce ficha sobre documento errado.

**O que entrou:** um botão por candidato, no próprio card
(`ResultadoDetalhePresenter::acoesCadastroDeCandidatos`), com escolha de arquivamento
(`VinculoParticipante`) e `POST /app/consulta/resultado/{resultado}/guardar-documento`
(`ConsultaController::guardarDocumentoDoResultado`). **Não consulta e não cobra** — cria a ficha e
para; o texto da confirmação diz isso com todas as letras, porque todo outro botão daquele card
gasta dinheiro.

**Três decisões que o desenho não podia trocar:**

1. 🔴 **Nunca automático.** Homônimo é o caso NORMAL da fonte. Promover sozinha o primeiro
   candidato faria o sistema afirmar uma identidade que não tem como sustentar — e é justamente a
   decisão do usuário que o comprovante da fonte registra (`fichasComprovante` imprime **os
   descartados**). A regra espelha `BuscarCpfPorNome::promoveSozinha()`, que só grava identidade
   quando os seis dígitos publicados pela Receita deixam UM candidato de pé; aqui não há máscara
   nenhuma para desempatar.
2. 🔴 **A finalidade de LGPD é a do LOTE, lida do banco** (`consulta_lotes.sensivel_finalidade`),
   nunca do payload. O documento é de um terceiro que não pediu nada, e a única declaração legítima
   sobre ele é a que o usuário escreveu para comprar a fonte sensível que o produziu — com carimbo
   de tempo do momento em que o dado foi obtido. Lote sem finalidade: a rota recusa (`422
   requer_finalidade_pf`) e a tela manda cadastrar pelo fluxo normal, que pede a declaração na hora.
3. 🔴 **O documento tem de ter sido NOMEADO por aquele resultado**
   (`App\Services\Consultas\DocumentosNomeados::contem()`). Sem esse guard a rota vira um
   cadastrador genérico de CPF que empresta a finalidade de um lote qualquer: bastaria trocar o
   número no corpo do POST para carimbar qualquer pessoa com uma declaração escrita para outra
   coisa. É por isso que `DocumentosNomeados` é peça ÚNICA — o presenter usa a mesma lista para
   acender o selo `No seu cadastro`, e duas cópias fariam a porta aceitar o que a tela nunca ofereceu.

**Achado no caminho:** o selo `No seu cadastro` **nunca acendia** nesta fonte. `carregarCruzamento`
lia `busca_cpf_por_nome.documento`, chave que a fonte jamais gravou (ela devolve `candidatos`) — e
era a fonte em que o selo mais decide. Corrigido junto, com o cruzamento migrado para
`DocumentosNomeados`.

**Quem já é gente do usuário não vira botão:** tem ficha, e oferecer "guardar" ali convidaria à
duplicata que a invariante de identidade proíbe. O selo na linha já diz o que precisa ser dito.

Guardas: `tests/Feature/Consultas/GuardarDocumentoDescobertoTest.php` (5 casos — trilha LGPD do
lote, documento forjado, lote sem finalidade, não-duplicação, conta alheia) e 3 casos novos em
`tests/Feature/Investigacao/CruzamentoContatoTest.php` (selo na lista, ações só para quem falta,
nenhuma ação quando todos já são cadastro).

## 8. Log de progresso

| Data | O que |
|---|---|
| 2026-08-27 | SDD escrita. Estado medido no código: `/cpf3` no ar; `/placa` pronta e desligada; `/nome` só na investigação; `/telefone` e `/email` sem parser e sem fixture. |
| 2026-08-27 | **ENTREGUE.** F0 conferida (placa digitável na venda avulsa; o comentário dizia "só prefill" e mentia). F1: 3 smokes pagos — `/telefone` 1×, `/email` 2× (os dois caminhos). F2: `BuscaCpfPorNomeFonte`, `TitularTelefoneFonte` e `TitularEmailFonte` nos 9 pontos de registro. F3: canvas herda pelo catálogo; `busca_cpf_por_nome` fica FORA do modal de propósito. F4: 3 arquivos de teste novos (45 casos), 4 vermelhos pré-existentes corrigidos. **Achados que mudaram o desenho:** `/telefone` devolve ENDEREÇO (não estava previsto e virou o argumento da fonte); `/email` devolveu pessoa ERRADA para um e-mail conhecido, então devolve lista e nunca nomeia titular; `/nome` e `/email` têm a mesma forma e grafias diferentes do documento (`CPF` × `CPF/CNPJ`). |
| 2026-08-27 | **Máscara e aviso de digitação em todo campo de parâmetro** (seção 6), a partir de uma placa digitada com `0` no lugar de `O`. Máscara posicional da placa + `validarCampo` compartilhado pelas duas telas + máscara nos campos que ainda eram texto livre. |
| 2026-08-27 | **Comprovante das 5 fontes do bot, com geolocalização.** Auditoria de 4.000 resultados mostrou que o gap real não eram as 100 fontes "sem contrato" — as outras recebem a certidão da própria origem: só `cnd_municipal` (22 consultas!) e as 5 da ponte entregavam sem papel. Achado estrutural: o comprovante sintético era **uma tabela** (`registros × colunas`), forma certa para CETESB/SIAM e errada para ficha e dossiê — achatar o veículo em tabela põe "cor" com o mesmo peso de "alienação fiduciária", que é o campo que decide a penhora. Entrou a 2ª forma (`FonteComprovanteFicha`) e a seção de mapa (`FonteComprovanteLocalizavel`), separada de `capturas` porque satélite/fachada são leitura NOSSA e não tela da origem. Cada ficha foi desenhada pelo USO: telefone abre por titular+endereço (citação), investigativa imprime contatos item a item (recomprar a ficha para reler é pagar duas vezes), busca por nome preserva **os candidatos descartados** (é registro de decisão, não dado), e-mail abre pela ressalva (valor defensivo — o smoke devolveu a pessoa errada), veículo abre por restrição+CRV. Achados no caminho: `FonteSkynetBase` **nunca setava `status_consulta`**, e sem ele o job não gerava comprovante nenhum; e o badge da peça olhava só `registros`, então um documento com titular e endereço abria com "NADA CONSTA" em verde — visto no PDF renderizado, não no código. 9 testes novos. |
| 2026-08-27 | 🔴 **Lote #423 cobrou R$ 1,00 e entregou nada.** Causa: as fontes foram registradas no `AppServiceProvider` às 07:33, os workers tinham subido às 07:16 — o worker é processo longo e carrega o `FonteRegistry` na memória ao subir, então `fontesDe(['titular_telefone'])` devolveu vazio, o job não rodou fonte nenhuma e o batch fechou em 0 segundo. **Nada estornou**, porque o estorno preciso soma o que os JOBS gravam no cache e não houve job de fonte. Corrigido em três frentes: (1) `queue:restart` + estorno manual do #423; (2) rede de segurança no `FecharLoteService` — lote sem nenhum `consultado_em` devolve o que sobrou do cobrado, com log de alarme e trava contra estorno em dobro (4 testes); (3) `queue:restart` entrou no ritual de deploy do `CLAUDE.md` e virou invariante nº 10 da camada de consultas. Achado de tabela: `PersistenciaCnpj::gravarContextoAlvo` tem um **5º allowlist** de campos, e faltavam nele `placa` (pré-existente), `nome_busca`, `telefone` e `email` — sem isso o "Consultar novamente" pedia o dado de novo. |
| 2026-09-06 | **A saída do CPF descoberto** (seção 8): botão por candidato guarda a pessoa no cadastro, sem consultar e sem cobrar, com a finalidade LGPD lida do LOTE e guard de que o documento saiu daquele resultado (`DocumentosNomeados`, peça única). Achado: o selo `No seu cadastro` NUNCA acendia nesta fonte — o cruzamento lia `busca_cpf_por_nome.documento`, chave que ela nunca gravou. 8 testes novos. |
| 2026-08-27 | Revisada contra outra sessão + reconferida no código. Correções: **`/placa` JÁ ESTÁ NO AR** (gate virou `true` no `.env` durante o dia, grupo `patrimonio`) — a F0 vira só conferência e a fonte passa a ser o MOLDE; chaves de config corrigidas (`catalogo_fontes` ≠ `catalogo`, `fonte_nome` + `fonte_etapa` ≠ `nomes`/`categorias`); `advocacia.grupos` promovido a 7º ponto do registro (é a autoridade da vitrine); `documento()` somado aos métodos que a base assume em CPF; `ConsultaController` são 4 lugares (`dadosPfDoContexto` faltava); `orgaos.por_fonte` fica de fora de propósito; registrados os 3 testes vermelhos pré-existentes, um deles o guarda desta task. |
