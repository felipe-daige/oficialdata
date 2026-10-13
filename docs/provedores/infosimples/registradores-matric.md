---
status: em-andamento
atualizado: 2026-09-25
owner: Claude
tags: [provedor, infosimples, registradores, imovel, contrato]
---

# Contrato — `registradores/matric/*` (RI Digital do ONR)

> 🔴 **Em substituição por robô próprio** (sem fallback para cá): spec em
> [`onr/robos-matricula-certidao.md`](../onr/robos-matricula-certidao.md). Este contrato segue valendo
> até a F5 de lá.

> **Origem:** página do painel autenticado da InfoSimples, colada pelo Felipe em **2026-08-10**,
> mais os smokes pagos do mesmo dia. Autoridade sobre parâmetro — o catálogo bruto
> ([`catalogo.md`](catalogo.md)) serve só para localizar slug.
> **Produto:** [`../../verticais/advocacia/expansao-endpoints-sp-brasil.md`](../../verticais/advocacia/expansao-endpoints-sp-brasil.md) §F6.

Origem no portal: `ridigital.org.br/VisualizarMatricula/MapaMatriculaOnline.aspx`.

## `registradores/matric/pedido`

`POST https://api.infosimples.com/api/v2/consultas/registradores/matric/pedido`,
corpo `application/x-www-form-urlencoded`.

| Parâmetro | Obrigatório | Valor |
|---|---|---|
| `token` | sim | chave da API |
| `email` | credencial | login do portal |
| `senha` | credencial | senha do portal |
| `pkcs12_cert` / `pkcs12_pass` | credencial | só no login por certificado A1 |
| `tipo_login` | não | **`saec`** (conta padrão, é o default) ou **`corporativo`** (área restrita) |
| `matricula` | sim | número da matrícula **ou CNM** |
| `uf` | sim | UF do cartório |
| `municipio` | sim | nome do município do cartório |
| `cartorio` | sim | **número inteiro** do cartório (1 = 1º RI) |
| `finalidade` | sim | **1, 2 ou 3** — ver abaixo |

`data[0]` no `200`: `numero_pedido` + `informacoes_conta{convenio, creditos,
normalizado_creditos, departamento, ecpf, ultimo_acesso, normalizado_ultimo_acesso}`.

### 🔴 `finalidade` é declaração jurídica, não parâmetro técnico

O solicitante declara ao cartório por que está olhando a matrícula. Os três valores **não são
intercambiáveis** e escolher errado é declaração falsa, não bug:

| Valor | Declaração |
|---|---|
| `1` | Investigação jurídico-econômica para avaliação de crédito, solvência ou responsabilidade civil |
| `2` | Investigação jurídica sobre o imóvel, sua titularidade ou limitações ao direito de propriedade |
| `3` | **O solicitante é titular de direito real registrado sobre o imóvel** |

Consequência dura para o produto: **`3` nunca pode ser default nem escolha do sistema.** Quem pede
due diligence de imóvel de terceiro não é titular; marcar `3` seria mentir ao cartório em nome do
cliente. O caso normal do vertical imobiliária é **`2`**; análise de crédito é **`1`**. Se algum dia
`3` for oferecido, tem que ser escolha explícita do cliente, com o texto da declaração à vista.

### ⚠️ `tipo_login=corporativo` apaga o saldo — e isso JÁ está coberto

`info-conta` devolve o saldo *"caso conta não seja corporativa"*. Ou seja, quando a conta PJ entrar
(ela é a área restrita/corporativo), **`creditos` deixa de vir** e o monitoramento por `info-conta`
para de responder. O código trata `null` como "não sei" e não como zero — o contrário travaria a
fila de vez.

### 🔴 O saldo derivado estava CONGELADO — corrigido em 2026-08-31

Medido no probe do dia: `info-conta` devolveu **R$ 81,30** e o derivado dizia **R$ 130,34**, o valor
do marco de 22/08 — parado, nove dias depois, com `gasto_desde_marco = 0`.

A causa: `provedor_custos` tinha **zero** linhas de `ridigital`. Quem escreve ali é o
`ProviderObservado`, que registra o que a **InfoSimples** fatura (R$ 0,26/chamada) sob o provedor
`infosimples`. O **emolumento** — R$ 23 numa visualização, R$ 77 numa certidão — sai de outro caixa,
o do portal, e não era registrado em lugar nenhum.

Efeito: `SaldoProvedorService::situacao('ridigital')` descontava sempre zero, e o alerta de caixa
baixo **nunca dispararia** enquanto o marco estivesse acima do limiar — mesmo com o portal zerado.
Pior no cenário da conta PJ, onde o derivado deixa de ter o `info-conta` como rede.

Corrigido com `RegistroCustoProvedor::registrarEmolumento()`, chamado no mesmo ponto em que o pedido
aceito registra o bloqueio de duplicata (`CertidaoPedidoService`) — pedido aceito é emolumento que
saiu. Linha nomeada `emolumento/{fonte}` para a tela não misturar com chamada de API.

🟢 **O monitoramento não depende do `info-conta`** (conferido em 2026-08-31). `SaldoProvedorService::situacao()`
lê o saldo do ONR **no portal, por RPA**, e cai no DERIVADO (último marco conferido − gasto do
`provedor_custos` desde ele) quando a leitura falha. O alerta de caixa baixo
(`provedores:verificar-saldo`, no scheduler 2×/dia, com dias-restantes no e-mail e trava de 12 h)
continua funcionando igual. O que a conta corporativa custa é a conferência barata de R$ 0,20 — não
o monitoramento.

⚠️ **Registre um marco em `/app/admin/provedores` ao virar a conta.** O derivado parte do último
marco: sem um, `situacao()` devolve `desconhecido`, e saldo desconhecido **não** dispara alerta (de
propósito — alarme sem número viraria ruído permanente).

### 🔐 Certificado A1 da conta PJ (2026-08-31)

A credencial aceita **dois modos**, e o certificado vence quando configurado:

| Modo | Params enviados | Config |
|---|---|---|
| Certificado A1 | `pkcs12_cert` (base64 do `.pfx`) + `pkcs12_pass` | `CONSULTAS_REGISTRADORES_CERT_CAMINHO` + `_CERT_SENHA` |
| E-mail e senha | `email` + `senha` | `CONSULTAS_REGISTRADORES_LOGIN` + `_SENHA` |

🔴 **Nunca os dois juntos** — a API aceita um OU outro, e mandar o par completo além do certificado
deixa a origem escolher a conta por nós. Fonte única: o trait
`App\Services\Consultas\Fontes\Concerns\CredencialRegistradores`, usado pelas fontes **e** pelo
`RiDigitalExecutor` (a fila de represados) — enquanto o executor tinha cópia própria, a fila entraria
por e-mail e senha com as vendas entrando por certificado.

🔴 **Certificado configurado e ilegível PARA — não cai mais para e-mail/senha** (corrigido em
2026-09-12). Enquanto caía, a queda era o próprio acidente que o parágrafo acima descreve: desde que
a conta PJ existe, as duas credenciais são de **contas diferentes, com caixas diferentes**, e trocar
de uma para a outra sozinho faria o emolumento sair do lugar errado sem erro na tela. Hoje: `[]`,
`Log::error`, fonte INDISPONÍVEL — não chama, não cobra, não protocola.
Congelado em `tests/Unit/Consultas/CredencialRegistradoresTest.php`.

**Onde o `.pfx` mora:** `/var/www/segredos/ri-digital-ecnpj.pfx` no host, `0400 www-data`, bind
`:ro` em `app`, `worker` e `scheduler` — **já posto e conferido legível em 2026-09-12** (9.400 bytes,
o mesmo e-CNPJ `F D D SERVICOS LTDA:63112970000107` que o container do RPA apresenta por mTLS).
⚠️ O container do RPA lê por outro caminho (`/dados/app/private/certificados/sistema/`, o volume
`app_storage`) porque ali quem apresenta o certificado é o chromium, pelo banco NSS. **Fora do repositório** de propósito — dentro de `/var/www/html` ele dependeria de o
`.gitignore` continuar certo para não ser commitado. E `storage/` não serve: é VOLUME NOMEADO, então
o arquivo posto no host não aparece no container.

**Rito da virada — os dois passos, nesta ordem:**

```bash
# 1. GRÁTIS: o certificado abre com a senha? é o CNPJ certo? está na validade?
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 \
  php artisan consulta:validar-certificado-ridigital

# 2. R$ 0,26, sem emolumento e sem protocolar: a ORIGEM aceita a credencial?
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 \
  php artisan consulta:probe-registradores-conta --tipo-login=corporativo --force > smoke.txt 2>&1
```

🔴 **O passo 1 existe porque o `608` é ambíguo e faturado.** Senha errada, `.pfx` de outra empresa,
certificado vencido e `tipo_login` trocado devolvem todos o mesmo código pago. O comando local
elimina as três primeiras hipóteses de graça — e avisa quando o certificado vence em menos de 30
dias, porque certificado vencido não falha claro na origem: vira erro de autenticação faturado.

O probe usa a credencial REAL (a mesma do trait) e diz o modo em que entrou. `608` com certificado =
conferir, **uma coisa por vez**: o `.pfx` é o e-CNPJ da conta do portal e está na validade? a senha?
o `tipo_login`? Cada tentativa é faturada.

## `registradores/matric/download`

Params: credencial + `numero_pedido`. **Não usa saldo do portal** — o emolumento já foi pago no
`pedido`. Mesma coisa para `matric/lista` e `matric/recibo`.

## `registradores/matric/lista`

Params: **só a credencial** (`email`, `senha`, `tipo_login` opcional). `200` em ~2 s, R$ 0,20,
`billable: true`. **Não protocola ato e não usa saldo do portal** — listar não gera emolumento, então
é seguro repetir.

🔴 **A resposta vem ANINHADA**: os pedidos estão em `data[0].pedidos[]`, ao lado de
`data[0].informacoes_conta`. Ler `data[]` direto devolve um "pedido" sem nenhum campo — a sonda
levou de 2026-08-10 a 2026-08-12 para achar isso, e o mesmo engano dentro do motor faria toda
reconciliação falhar em silêncio (nenhum casamento fecha ⇒ todo `605` estornado como se nada
tivesse sido protocolado).

Forma de um item, medida em 2026-08-21:

| Campo | Exemplo | Nota |
|---|---|---|
| `protocolo` | `VM030158741` | é o `numero_pedido` do `matric/download` |
| `data` | `11/08/2026` | **d/m/Y, sem hora, em horário de Brasília** — parse por `DataBr` |
| `matricula` | `10000` | pode vir com zeros à esquerda |
| `cartorio` | `01º - TAQUARITINGA - SP` | **rótulo**, não o inteiro do `pedido`; contém município e UF |
| `valor_total` / `normalizado_valor_total` | `R$ 23,08` / `23.08` | emolumento efetivamente cobrado |

`data[0].informacoes_conta` traz o **saldo do portal** (`normalizado_creditos`) — a mesma informação
do `info-conta`, pelo mesmo preço, com os pedidos de brinde.

⚠️ **Não cobre `certid/*`.** Confirmado 2026-08-12 (com uma certidão vigente na conta) e reconfirmado
2026-08-21. Os módulos do portal são estanques; a idempotência da certidão depende de estado nosso
(`cartorio_documentos_pedidos`), não desta rota.

## Erros medidos em 2026-08-10 (todos faturados)

| Situação | code | Mensagem |
|---|---|---|
| `finalidade` ausente | `606` | `O parâmetro 'finalidade' deve estar preenchido.` |
| `finalidade` como texto | `606` | idem — o valor precisa ser 1/2/3 |
| Portal sem crédito | `620` | `Não há saldo suficiente para completar essa operação.` + `Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação.` |
| Matrícula já pedida | `620` | `A matrícula já foi solicitada para o cartório selecionado.` + `Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação.` |

Preço observado: **R$ 0,20** (`info-conta` e `matric/lista`) e **R$ 0,28** (`matric/pedido`,
inclusive nos erros). Média de duração do `pedido` no painel: **155,3 s** — acima do timeout global
de 120 s.

### 🔴 O `605` é AMBÍGUO, e o teto de timeout já acabou

`605` (`billable: false`, `price: 0.0`) diz que **a resposta não chegou**, não que o cartório deixou
de processar. Sob ele cabem dois mundos opostos: emolumento gasto com documento órfão, ou nada
protocolado. Medido duas vezes:

| Data | Timeout do slug | Desfecho |
|---|---|---|
| 2026-08-11 | 300 s | `605` — subiu para 540 s |
| 2026-08-21 (lote **#354**) | 540 s | `605` de novo, em 540 s exatos |

**Subir o número não é mais opção.** O provider soma 10 s (550 s de HTTP), o clamp da InfoSimples é
580/600 s e o worker roda com `--timeout=600`: passar disso faz o worker matar o job, e com
`$tries = 3` o Laravel o repõe na fila — a segunda volta protocolaria um **segundo ato registral**
pelo mesmo imóvel, pago e sem estorno.

A saída é reconciliar, não esperar mais. Desde 2026-08-21 o motor implementa isso
(`FonteReconciliavelPorLista` + `ReconciliacaoMatriculaOnr`): no `605`, e também em qualquer
reexecução do job (`attempts() > 1`), ele pergunta ao `matric/lista` o que a origem registrou. Achou
protocolo ⇒ o valor fica e a etapa 2 entrega; não achou ⇒ estorno com a frase definitiva. O
casamento é conservador de propósito — matrícula + cartório + município/UF + janela do dia +
protocolo ainda sem dono em `cartorio_documentos_pedidos` —, porque **a conta no portal é uma só
para toda a carteira** e casar frouxo entregaria o documento de um cliente a outro.

**Etapa 1 nunca é `SUCESSO` (2026-09-25, lote #774).** O `200` do `matric/pedido` traz o
`numero_pedido` e um `site_receipt` que é **print da tela do portal**, não a matrícula. A fonte
herdava o `normalizar()` da base e o card dizia "concluído" com esse print no botão até a etapa 2
chegar (~2 min no #774, ~48 min no #355). Desde então `RegistradoresMatriculaFonte::normalizar()`
espelha a certidão: com protocolo, `EM_EMISSAO`, sem `comprovante`, e a mensagem diz o protocolo e
que a matrícula chega sozinha.

**Resposta muda (`code 0`) é o mesmo caso (2026-09-25, lote #773).** O `matric/pedido` voltou em
~98 s com um corpo que não era JSON — o balanceador da InfoSimples (`via: 1.1 google`) respondeu
no lugar da API. Sem `code` no corpo o provider devolve `0`, que o classificador chama de `fatal`, e
a reconciliação (só no `retry`) e o sweep (só no `605`) deixavam passar: estorno sem ninguém
perguntar ao portal. Desde então, em fonte não idempotente, `code 0` sem `header` vira `retry` e
entra nas duas redes, e o log `InfoSimples consulta` grava `http_status` + `corpo_inicio`. No #773
a conferência posterior (`matric/lista`) confirmou que nada foi protocolado — o estorno estava certo.

O `620` de saldo é o gatilho da fila represada (`FilaCreditoService`). Casar por MENSAGEM, nunca
pelo código: `620` é o mesmo código de cartório fora do ar.

### 🔴 O `620` de "já solicitada" é bloqueio de CONTA, não de cliente

Medido em 2026-08-11 (lotes **#298** e **#299**): o smoke pago da manhã (`VM030132758` — matrícula
21916, 1º RI de Taquaritinga/SP) deixou o pedido vigente na conta do portal, e **toda** tentativa
posterior da mesma matrícula no mesmo cartório voltou `620` com essa mensagem. Duas consequências:

1. **Dinheiro.** A recusa é faturada pela InfoSimples e vira `erro_participante`, que não está em
   `ResultadoFonte::ehFalhaEstornavel()`. Resultado: R$ 44,00 cobrados por tentativa, R$ 88,00 sem
   estorno. Corrigido pelo contrato `FonteBloqueioReembolsavel` (reclassifica para `fatal`); os
   R$ 88,00 foram devolvidos à mão.
2. **Produto, ainda em aberto.** O OficialData intermedia com **uma conta PJ única**, então o
   bloqueio não é por cliente: se o cliente A pedir a matrícula X hoje, o cliente B leva `620` na
   mesma matrícula enquanto o pedido de A estiver vigente. Hoje o B recebe uma recusa educada e o
   dinheiro de volta — mas não recebe o documento. A saída técnica é reconciliar em `matric/lista`
   e servir o `matric/download` do pedido existente (que **não** gasta saldo do portal); serve o
   documento sem pagar emolumento duas vezes, e por isso é decisão comercial/jurídica antes de ser
   decisão de código.

Prazo de vigência do bloqueio: **não medido**. O link do documento expira em ~7 dias; se o bloqueio
seguir a mesma janela, ainda é suposição. O `matric/lista` traz `data` por pedido mas **não traz
estado nem validade**, então ele localiza o pedido sem medir a janela.

## Runbook — "o cartório protocolou ou não?"

O `605` deixa uma pergunta de dinheiro em aberto, e ela tem **três** desfechos. Os dois primeiros o
sistema fecha sozinho; o terceiro é o que exige gente.

| A origem respondeu? | Achou o pedido? | O que o sistema faz | Sobra algo? |
|---|---|---|---|
| sim | **sim** | retém o valor, cria a etapa 2, entrega o documento, registra o bloqueio | não |
| sim | não | estorna e diz ao cliente que **nada foi cobrado** pelo cartório | não |
| **não** (portal mudo, ambíguo) | — | estorna e **não promete nada** sobre o emolumento | **sim: a dúvida** |

A terceira linha é a que já custou dinheiro: o cliente é estornado sob incerteza e, se o pedido
existia, o emolumento saiu do nosso caixa e o documento fica órfão. Ela agora tem fila e dono.

```bash
# O que está em dúvida agora — não chama a origem, não gasta nada
php artisan consulta:reconciliar-cartorio --pendentes

# Conferir (1 chamada ~R$ 0,20 confere a fila INTEIRA — a lista é da conta, não do imóvel)
php artisan consulta:reconciliar-cartorio

# Um lote específico
php artisan consulta:reconciliar-cartorio --lote=354

# Incluir as que já bateram o teto de tentativas
php artisan consulta:reconciliar-cartorio --pendentes --incluir-desistidas
```

O sweep roda sozinho a cada 30 min (`routes/console.php`) e **não gasta nada quando a fila está
vazia** — sem dúvida, ele sai antes de tocar na origem. Depois de
`DuvidasReconciliacaoCartorio::TETO_TENTATIVAS` rodadas sem resposta, para de tentar e a dúvida
aparece em `--pendentes` marcada `[DESISTIU]`: dali em diante é conferência humana no portal.

### Quando um pedido órfão é achado

O cliente **não é recobrado**. O estorno já aconteceu; cobrar de novo dias depois por algo que ele
não pediu outra vez é pior que absorver o emolumento. O documento é entregue pela etapa 2 e o
emolumento fica por nossa conta — o custo de ter dado timeout.

### "Consultado com" — os parâmetros ao lado do resultado

Desde 2026-08-21 o card mostra **o que foi pedido**, não só o que voltou. Responde as três perguntas
que antes exigiam abrir o banco: o pedido saiu com o dado certo? de qual imóvel é esta falha? o que
redigito para pedir de novo?

🔴 **Os valores NÃO saem de `Fonte::params()`** — aquele array vai ao provedor e carrega credencial
(`email`/`senha` do portal, `login_cpf` do GOV.BR), e o card também vira export e PDF. A fonte é
`advocacia.requisitos_alvo` / `requisitos_pf` (só campos de ALVO) cruzada com o `_alvo_contexto`,
com os rótulos de `advocacia.rotulos_campos` — os mesmos que o formulário usa, então o cliente lê no
resultado a mesma palavra que leu em cima do input.

Consequência: cada fonte mostra os SEUS parâmetros. A matrícula exibe imóvel/cartório/município/UF;
o `antecedentes_pf`, nome e nascimento. Fonte sem requisito declarado não mostra bloco nenhum, e
lote anterior ao contexto de imóvel também não — melhor vazio que inventado.

### A tela precisa de saída — "não repetimos sozinho" ≠ "você não pode repetir"

A trava de idempotência protege o cliente de pagar dois emolumentos. Ela **não** proíbe o cliente de
pedir de novo — o texto da própria fonte termina em *"pode pedir de novo quando quiser"*. Em
2026-08-21 a UI lia a trava como proibição e os três caminhos da tela caíam juntos:

| Caminho | Por que sumia | Corrigido |
|---|---|---|
| `↻ Reconsultar` | preso a `alvos` (elegíveis); inelegível não conta | botão `Ver por que a fonte falhou` abre o mesmo modal |
| `Comunicar com o suporte` | exigia `tentativas >= 1`, e esta fonte nunca acumula tentativa | falha `nao_idempotente` conta como "sem auto-serviço" e libera o suporte |
| `Consultar novamente` | matriz recusa por `falta_dado` (lote sem `imovel_*`) | resolvido para lotes novos pelo contexto; lote velho ganha link para a tela de consulta |

O modal com a explicação **já existia montado no HTML** — faltava o botão que o abre. Ao mexer numa
regra que remove uma ação da tela, conferir se sobrou pelo menos um caminho adiante.

### 🔴 Não foi cartório errado — e não pode ser

A primeira suspeita num `605` é dado errado (cartório, município, matrícula). **Estruturalmente não
é possível**: `RegistradoresMatriculaFonte::aplicavelPara()` exige `precoPara() !== null`, ou seja,
**cotação bem-sucedida no portal**, antes de qualquer cobrança. Município inexistente, cartório sem
tabela ou nome digitado errado não cotam — e a fonte cai em INDISPONÍVEL **sem chamar e sem
cobrar**, com o motivo na tela (inclusive o "Você quis dizer...?" do `municipioParecido`).

Conferido no lote **#354**: a cotação do 1º RI de Dourados/MS ficou no cache
(`ridigital:taxa:v2:3:MS:dourados:1` = R$ 21,92) com carimbo de **17:27:10**, oito segundos antes do
débito das 17:27:18. O portal estava vivo, o cartório existe e tem tabela. O `605` foi só lentidão.

**Corolário para diagnóstico:** num `605` desta fonte, o dado do imóvel já passou por validação
paga. Procure a causa na origem (lentidão, fila do cartório), não no cadastro.

## Ainda em aberto

- **Janela do bloqueio de duplicata** — `matric/lista` não devolve estado nem validade do pedido,
  então `consultas.registradores.janela_bloqueio_dias` (7) segue palpite.
- `certid/*` (certidão de inteiro teor) — contrato não colado; assumir que difere. E **sem
  `certid/lista`**: a certidão não tem rota de reconciliação, o que torna o `605` dela irrecuperável
  (R$ 76,98 de emolumento). Trava própria antes do primeiro pedido continua sendo o único caminho.
- Coluna **"Doc. Fiscais"** aparece na listagem de pedidos do portal. É provavelmente onde sai o
  comprovante que sustenta o repasse na nota — confirmar o que ela entrega antes de fechar a
  modelagem fiscal.
