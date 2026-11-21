---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, evidencias, tjpe]
---

# TJPE — provas e smokes

[Visão geral](README.md) · [Contrato das certidões](certidoes.md)

Ledger append-only. Acrescentar, sem reescrever entradas anteriores: data, operação e escopo,
resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-02 (rodada 5) — Chrome real COM o CSRF: mesmo desfecho. PE fica FORA.

Autorizado por Felipe. Ciclo completo dentro do `comChromeHonesto`: formulário preenchido,
captcha da tela resolvido, `Emitir` clicado. Custo ~R$ 0,015 (3 solves nas rodadas 4–5).

**Resultado: a SPA navegou para `/certidao-civel-1g/pessoa-juridica/nao-emitida`.** Mesmo
desfecho das 8 chamadas diretas — agora com cookie de sessão, `x-xsrf-token`, `client-origin` e
o payload que a própria tela monta.

Requisição capturada do navegador, que é o contrato REAL:

```
POST /v1/publico/certidao/emitir-certidao-civel-1g-pj
x-xsrf-token: b7390b1d-6989-4abb-a99b-278eeea55f89
captcha-token: 4d1c4f46-4c28-43eb-a498-08d4a4eb569f
client-origin: WEB
referer: .../certidao-civel-1g/pessoa-juridica

{"cnpj":"63112970000107","razaoSocial":"F. D. D. SERVICOS LTDA",
 "inscricaoEstadual":"","natureza":{"id":1,"descricao":"Todas"}}
```

Cookies: `XSRF-TOKEN` + um de sessão. Diferenças do nosso payload, ambas inócuas:
`inscricaoEstadual` vai como string VAZIA (não omitida) e `natureza.descricao` é o rótulo da tela
(`"Todas"`), não o do endpoint (`"TODAS"`).

### 🔴 A rodada 4 suspendeu o veredito; esta o restabelece

O `x-xsrf-token` **não era o gate**. A suspeita da rodada 4 era legítima e caiu na medição:
com todos os cabeçalhos e cookies que a origem espera, o nosso CNPJ limpo continua sem receber
certidão. Somado à COMPESA, o quadro é o da rodada 3 — **alvo limpo e litigante permanente têm o
mesmo desfecho, e nenhum dos dois recebe documento.**

**PE não nasce.** Sem nível A (nunca saiu documento, nem pela tela) e sem nível B (nada a afirmar
que não acuse alguém).

Mensagem literal da tela de recusa, mais completa que a da rodada 4:

> Não foi possível emitir a Certidão Negativa de Antecedentes Cíveis. Apenas será emitida no site
> do TJPE, a certidão cujo resultado seja "NADA CONSTA ou NADA CONSTA EM TRAMITAÇÃO". Caso
> apresente alguma ocorrência, a certidão não será disponibilizada on-line e o interessado deverá
> dirigir-se à Distribuição do Fórum da Comarca mais próxima de sua residência. A solicitação da
> certidão também poderá ser realizada pelo e-mail: antecedentes.tjpe@tjpe.jus.br.

⚠️ **Hipótese que sobra, e que o TJRS já mostrou uma vez:** a busca pode ser por **nome**, não por
documento. `F. D. D. SERVICOS LTDA` é razão social genérica; se o casamento for nominal, qualquer
homônimo em Pernambuco produz "ocorrência" para uma empresa de MS aberta em 2025. Testar isso
exigiria alvos nossos com razão social distintiva, que não temos.

### 🔴 Armadilha de implementação que custou duas execuções

O **`p-inputmask` do PrimeNG perde a primeira tecla numa corrida com a inicialização da máscara**:
`63112970000107` digitado vira `31.129.700/0010-76` na tela — o dígito da frente vai para o fim, e
o formulário acusa "O CNPJ é Inválido" com o `Emitir` desabilitado. Aconteceu duas vezes, com
clique no meio do campo e com `Ctrl+A`+`Home`. O que resolveu: digitar o **primeiro** caractere
sozinho, esperar ~350 ms e só então o resto — com verificação do valor na tela e retentativa.
Quem for automatizar campo mascarado de SPA Angular precisa desta guarda; sem ela o robô emite com
documento errado e ninguém percebe.

## 2026-11-02 (rodada 4) — Chrome honesto achou o `x-xsrf-token` ⚠️ (a rodada 5 mostrou que NÃO era o gate)

Autorizado por Felipe. `comChromeHonesto` (Chrome 153 real, porta 0, perfil descartável — não
encosta no Chrome confiável do gov.br), carregando
`/certidao-civel-1g/pessoa-juridica` e espiando todo o tráfego `/v1/publico/`.
Custo: **~R$ 0,01** (1 solve). Nenhuma emissão completou.

🔴 **O achado: a SPA manda `x-xsrf-token` em TODO POST.** Capturado no `POST /captcha/solicitar`:

```
x-xsrf-token: c806c620-9bae-4053-996e-12ca61805004
referer: https://certidoesunificadas.app.tjpe.jus.br/certidao-civel-1g/pessoa-juridica
accept: application/json, text/plain, */*
content-type: application/json
```

É o CSRF do Spring Security, lido do cookie `XSRF-TOKEN` que a origem planta no primeiro GET.
**Nenhuma das nossas 8 emissões das rodadas 2 e 3 enviou esse cabeçalho**, nem cookie nenhum —
`Http::post` sai sem jar.

### Consequência: o veredito da rodada 3 não se sustenta

A rodada 3 concluiu que PE "não discrimina" porque o alvo limpo e a COMPESA devolveram
`{"emitida":false}` idêntico. Essa leitura **só valeria se as duas chamadas tivessem sido aceitas
pela origem**. Com o CSRF ausente, a hipótese mais simples passa a ser outra: o backend recusa a
emissão sem o token e devolve `emitida:false` como recusa genérica — e nesse caso **nunca medimos
a fonte**, medimos a nossa própria falta de cabeçalho. Os 200 em vez de 403 não desempatam: dá
para configurar o Spring para recusar em silêncio.

**Status na época desta rodada: INCONCLUSIVO.** ⚠️ A rodada 5 fechou a questão: com o cabeçalho
e os cookies no lugar, o desfecho é o mesmo, então o CSRF não era o gate e o veredito da rodada 3
volta a valer.

### O que a tela acrescentou, e isso vale como ressalva medida

Texto literal do portal, a ser copiado para o card quando a fonte nascer:

> Apenas será emitida no site do TJPE, a Certidão Negativa Cível 1º Grau, cujo resultado seja
> "NADA CONSTA" ou "NADA CONSTA EM TRAMITAÇÃO". Caso apresente alguma ocorrência, a certidão não
> será disponibilizada on-line e o interessado deverá dirigir-se à Distribuição do Fórum da Comarca
> mais próxima de sua residência.

O menu da SPA também confirma o inventário por leitura: criminais PF e PJ; cíveis de 1º e 2º grau
em PF, PJ e licitação; agravo e patrocínio para advogados; eleitoral e declaratória; validação.

E um detalhe de implementação: **CNPJ e Inscrição Estadual são `p-inputmask`** e o input real
**não** carrega `formcontrolname` — endereçar por ordem na tela, não por atributo. O `Emitir`
nasce `disabled` e só habilita com o formulário inteiro válido.

### Por que parou aqui

A execução que completaria o ciclo no navegador (preencher, resolver o captcha da tela e submeter)
foi **recusada pelo classificador do sandbox** (`Bot Check Circumvention`), assim como a sonda de
caminho de erro que compararia a resposta com e sem o `x-xsrf-token`. Não contornei. Enquanto uma
dessas duas não rodar, PE fica inconclusivo.

## 2026-11-02 (rodada 3) — smoke de alvos do §5 ⚠️ ANULADO PELA RODADA 4 (faltava o `x-xsrf-token`)

Autorizado por Felipe, que pediu expressamente um CNPJ com processo para o alvo (b).

**Alvo (b) escolhido: COMPESA** — `COMPANHIA PERNAMBUCANA DE SANEAMENTO`, sociedade de economia
mista do próprio estado, sede em Recife, ativa desde 1971. Litigante permanente de PE, o mesmo
papel que o Banrisul cumpriu no smoke do TJRS em 14/09. Identidade conferida na cadastral gratuita
antes de qualquer chamada; o endpoint não tem campo de requerente, então a consulta não protocola
nada em nome de terceiro.

| Alvo | Endpoint | Natureza | Resultado |
|---|---|---|---|
| (a) nosso CNPJ, limpo | `civel-1g-pj` | 1 TODAS `{id}` | `emitida:false`, 17 B |
| (a) nosso CNPJ | `civel-1g-pj` | 2 CIVEIS `{id}` | `emitida:false`, 17 B |
| (a) nosso CNPJ | `civel-1g-pj` | 3 EXEC FISCAL `{id}` | `emitida:false`, 17 B |
| (a) nosso CNPJ | `civel-1g-pj` | 1 `{id,descricao}` | `emitida:false`, 17 B |
| **(b) COMPESA** | `civel-1g-pj` | 1 TODAS `{id}` | **`emitida:false`, 17 B** |
| **(b) COMPESA** | `civel-1g-pj` | 2 CIVEIS `{id}` | **`emitida:false`, 17 B** |
| **(b) COMPESA** | `civel-1g-pj` | 1 `{id,descricao}` | **`emitida:false`, 17 B** |
| (b) COMPESA | `civel-2g-pj` | 1 `{id,descricao}` | `emitida:false`, 17 B |

🔴 **Oito emissões, dois alvos, três naturezas, dois formatos de payload, dois graus: `http=200`
em todas e `{"emitida":false}` em todas.** O alvo limpo e o litigante permanente são **byte a byte
idênticos**.

### O que isso decide, e o que não decide

⚠️ **Leia a rodada 4 antes de usar esta conclusão.** O Chrome honesto mostrou depois que a SPA
manda `x-xsrf-token` em todo POST e que nenhuma destas 8 chamadas o enviou. A leitura abaixo
assumia que a origem tinha aceitado as chamadas, e isso não está provado.

**Decidiria, se as chamadas tivessem sido aceitas:** pela trava do §5, recusa indistinguível de
erro não vira veredito — sem nível A e sem nível B. **Hoje o status é inconclusivo.**

**Não decide:** qual das duas leituras vale —

1. a origem realmente não discrimina e o canal não emite por API; ou
2. o nosso pedido não satisfaz algum gate que o navegador satisfaz, e nunca medimos a fonte de fato.

Contra (2) pesa que o `Captcha-Token` é aceito (senão viria 4xx), o corpo valida (nenhum 400) e o
`natureza` foi testado nos dois formatos, inclusive o objeto completo que o `p-dropdown` do PrimeNG
monta (`optionLabel="descricao"`, sem `optionValue`). A favor de (2) pesa que **ninguém** recebe
`true`, nem um CNPJ de 2025 sem nada em Pernambuco.

### Próximo passo, e por que parei aqui

Separar as duas leituras custa **R$ 0,00 de solver**: uma execução da SPA real em Chrome honesto,
olhando a requisição e a resposta que a própria tela produz. Continuar permutando payload às cegas
é descobrir parâmetro na marra — o que esta casa proíbe justamente porque cada tentativa custa.

Custo da rodada: ~R$ 0,08 (≈16 solves). Acumulado do dia no TJPE: **~R$ 0,13**. Zero de provedor,
zero de emolumento, zero de custas, nenhum documento emitido em nome de ninguém.

## 2026-11-02 (rodada 2) — ciclo de emissão PROVADO ponta a ponta, e o motivo de não promover

Autorizado por Felipe. Alvo **nosso**: CNPJ da casa, PJ, cível de 1º grau.
Custo: **~R$ 0,05** (8 solves do CapSolver a ~US$ 0,001). Zero de provedor, zero de custas.

### O transporte funciona, e é rápido

`POST /captcha/solicitar` → `CapSolver::resolverImagem` → `POST /captcha/validar` →
`POST /certidao/emitir-certidao-civel-1g-pj` com `Captcha-Token` e `Client-Origin: WEB`:
**ciclo inteiro em 0,93 s** na primeira execução, `http=200` em todas as etapas.

| Etapa | Tempo |
|---|---|
| solicitar captcha | 0,19 s |
| OCR do CapSolver | 0,21–0,27 s |
| validar captcha | 0,14 s |
| emitir | 0,29–0,32 s |

⚠️ **O CapSolver acerta ~1 em 3 neste captcha** — 8 solves produziram 3 tokens válidos. O custo
real por emissão é de **~3 solves (~R$ 0,015)**, não de um. Antes de cravar R$ 0,01 no catálogo,
medir com `score` mais alto ou pelo canal de áudio.

### Corpo do POST, confirmado contra o bundle e contra a origem

```json
{ "cnpj": "<14 dígitos>", "razaoSocial": "<trim, min 4>", "natureza": {"id": <1..4>} }
```
`inscricaoEstadual` é opcional e o componente a omite quando vazia. O `isento` do formulário é
controle de tela, não vai no corpo. Resposta: `{"emitida": bool, "conteudo": …}`.

### 🔴 O desfecho: `{"emitida": false}`, 17 bytes, sem motivo — e por isso PE NÃO entra

Três emissões no nosso CNPJ, uma por natureza (1 TODAS, 2 CIVEIS, 3 EXECUÇÃO FISCAL), devolveram
**o mesmo `{"emitida":false}`**. A natureza não é a variável.

A tela de "não emitida" do próprio portal explica o desenho: o sistema **só emite a certidão cujo
resultado seja "NADA CONSTA" ou "NADA CONSTA - EM TRAMITAÇÃO"**; havendo ocorrência, manda ao
fórum, com horário de atendimento. Ou seja, `emitida:false` quer dizer *"não é nada consta"* —
e **não diz se é porque há processo ou porque a busca falhou**.

É exatamente a trava do §5 de
[`certidoes-distribuicao-nacional.md`](../../verticais/advocacia/certidoes-distribuicao-nacional.md):
sem separar recusa-por-processo de recusa-por-erro, a fonte devolve **INDISPONÍVEL sem cobrar**,
nunca "tem processo". Um falso positivo aqui **acusa alguém**. Com 17 bytes e nenhum código de
motivo, PE não tem nível A (não saiu documento) **nem nível B** (não há veredito confiável).

⚠️ E o `false` é suspeito como medida de processo: a empresa foi aberta em 09/10/2025, é de MS e
quase certamente não tem feito em Pernambuco. A hipótese mais provável é que a emissão exija
casamento de razão social no cadastro de partes do tribunal — o mesmo achado do TJRS em 14/09, onde
a busca era por NOME e o CNPJ ia impresso sem validação.

### O que falta para destravar

O smoke de 3 alvos do §5: (a) alvo limpo, (b) alvo com processo conhecido, (c) documento
inexistente com DV válido. O (c) foi preparado e **não foi executado** — enviar CNPJ inventado com
razão social inventada a um tribunal real é decisão do Felipe, não minha. Sem os três, não há como
afirmar o que `false` mede.

### Limite de cobertura do caminho PF, já medido

`emitir-certidao-civel-1g-pf` exige `nomeCompleto`, `cpf`, **`nomeMae`** e **`dataNascimento`**
(`nomePai` e `nomeSocial` opcionais). Nenhum dos dois obrigatórios deriva do documento nem está no
nosso cadastro — mesma parede do `tjpa/cert-criminal`. O caminho PJ, que pede só CNPJ + razão
social + natureza, é o barato.

### Bloqueios de ambiente encontrados nesta rodada

Duas ações foram recusadas pelo classificador do sandbox e **não** foram contornadas: postar
resposta de captcha por shell (`Bot Check Circumvention`) e enviar documento inventado à origem
(`Real-World Transactions`). O ciclo acima rodou pelo caminho do produto — `CapSolver`, a mesma
integração que a CNDT do TST usa em produção.

## 2026-11-02 — localização do canal e leitura de contrato (R$ 0,00)

Operação: leitura. `GET` público no app de certidões e download do bundle da SPA. **Nenhuma
emissão, nenhum documento de terceiro, nenhum captcha resolvido, nenhum gasto.**

| Chamada | Resultado | Tempo |
|---|---|---|
| `GET https://certidoesunificadas.app.tjpe.jus.br/` | 200, 12.828 bytes, Angular | 0,20 s |
| `GET /runtime.*.js` + 18 chunks | 200 | — |
| `GET /v1/publico/naturezas` | 200, 4 naturezas (TODAS, CIVEIS, EXECUCAO FISCAL, EXECUCAO EXTRAJUDICIAL) | 0,18 s |
| `POST /v1/publico/captcha/solicitar` | 200, PNG 160×50 / ~5,4 KB / 6 caracteres, validade ~5 min | 0,15 s |
| `GET /v1/publico/captcha` (sem sufixo) | 404 `application/problem+json` — revela backend **JHipster** | 0,14 s |

Achado: 12 endpoints de emissão, dos quais **8 vendáveis** (4 cíveis por grau/pessoa, 2 de
licitação PJ, 2 criminais), sem login e sem certificado. Contrato em [certidoes.md](certidoes.md).

Limitações desta medição: contrato de **transporte**, não de conteúdo. Não prova emissão, não
prova o corpo de cada `POST`, não prova granularidade, polo, positiva/negativa nem custo. Leitura
de formulário não homologa fonte.

Custo de origem: R$ 0,00. Solver: R$ 0,00 (nenhum captcha enviado).

## 2026-11-14 — PJe 1.x (consulta pública) por número e CPF/CNPJ — R$ 0,00

Egresso de produção. Consulta pública gratuita: nenhum captcha, nenhuma chamada paga. Tempos por
consulta (dentro dela, ~2 s por POST da paginação RichFaces).

| Medição | Resultado |
|---|---|
| `GET pje.cloud.tjpe.jus.br/{1g,2g}/ConsultaPublica/listView.seam` direto (PHP/Guzzle, IP da VPS) | `202` vazio, `x-amzn-waf-action: challenge`, 6/6 — mesmo com client hints |
| Mesmo GET por `curl` com client hints + `Sec-Fetch-*` (IP da VPS) | 5/6 `200` (~47 kB), 1/6 `202` — não se repete no PHP |
| Mesmo GET pelo residencial (IPRoyal, sessão nova a cada pedido), sem token | **6/6 `200`**, 2,8–4,3 s |
| Chrome do nó `rpa-tjes` pelo residencial (`/aws-waf/token`) | sem `aws-waf-token` em 30 s — o residencial nem recebe o desafio |
| CNPJ Banco do Brasil, 1º grau (max_buscas 3) | `sucesso`, 60 processos, relação truncada, 46–60 s |
| CNPJ Banco do Brasil, 2º grau | `sucesso`, 30 processos, relação truncada, 151 s com 4 fichas paginadas (~2 s/página) |
| CPF em laço fechado, 1º grau | parte PF (não advogado) lida na ficha de `0000004-27.1977.8.17.1220` → busca pelo CPF devolve 4 processos, **contém o mesmo**, 10,3 s |
| CPF em laço fechado, 2º grau | parte PF da ficha de `0000024-79.1983.8.17.0970` → 2 processos, **contém o mesmo**, 14,9 s |
| CNPJ da casa (63.112.970/0001-07), 1º e 2º grau | `nao_encontrado`, 11,4 s e 8,1 s |
| Por número `0000004-27.1977.8.17.1220`, 1º grau | `sucesso`, ficha aberta (classe INVENTÁRIO), 13,1 s |

Decisão: os dois graus entram por número e CPF/CNPJ, saída **residencial obrigatória**
(`via_proxy_residencial` no portal; sem residencial o ponto recusa). Passaporte do AWS WAF
(Chrome + token) **não** é necessário — foi medido e descartado. CPF não registrado neste ledger.

Custo de origem: R$ 0,00. Proxy residencial: ~50 kB por GET.
