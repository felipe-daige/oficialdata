---
status: pendente
atualizado: 2026-09-12
owner: OficialData
tags: [advocacia, certidoes, tjsp, tjsc, govbr, eproc, caminho-direto]
---

# As certidões atrás do GOV.BR — eproc do TJSP e TJSC

> **O que é:** a última frente do TJSP que ainda sai pela revenda, mais o TJSC inteiro. Quatro fontes,
> R$ 2,00 a R$ 0,66 cada, todas presas atrás de **uma** porta: conta GOV.BR nível **prata ou ouro**.
>
> **Handoff escrito em 2026-09-12**, depois de o SAJ do TJSP fechar (7 de 10 fontes do TJSP passaram a
> sair por caminho nosso — ver [`certidoes-distribuicao-tjsp.md`](certidoes-distribuicao-tjsp.md)).
> Nada aqui foi construído. O que existe é medição gratuita, e ela é boa notícia.

## 1. As 4 fontes

| Chave | Tribunal | Preço hoje | Slug da revenda |
|---|---|---|---|
| `certidao_tjsp` | TJSP eproc 1º grau cível | R$ 2,00 | `tribunal/tjsp/pedido-civel` → `obter-cert-1grau` |
| `certidao_tjsp_civel_2grau` | TJSP eproc 2º grau cível | R$ 2,00 | idem, com `instancia=2` |
| `certidao_tjsp_criminal_eproc` | TJSP eproc criminal | R$ 2,00 | `tribunal/tjsp/pedido-criminal` → `obter-cert-1grau` |
| `certidao_tjsc` | TJSC (tribunal inteiro) | R$ 0,66 | a mais cara do catálogo |

🔴 **Não confundir com a família SAJ.** As 5 certidões de DISTRIBUIÇÃO do TJSP
(`certidao_tjsp_falencias`, `_inventarios`, `_civel`, `_criminal`, `_execucao_penal`) já são nossas
desde 2026-09-11/12 e vivem em `esaj.tjsp.jus.br/sco`, sem GOV.BR nenhum. Estas quatro são **outro
portal, outra base, outra autenticação**. Nenhuma linha do `SajCertidoesProvider` serve aqui.

🟢 **Elas se COMPLEMENTAM, e isso é do produto:** o rodapé da certidão 2488753 declara os feitos "nos
sistemas informatizados SAJ **e eproc**". Quem compra só a família SAJ leva METADE do 1º grau cível do
TJSP. Fechar esta frente não é economizar R$ 2,00 — é completar o documento.

## 2. 🟢 O achado que define a frente: é UM problema, não quatro

Medido em 2026-09-12, do IP de produção, com `curl` e GET apenas — R$ 0,00, nenhum ato:

`certidoes.tjsp.jus.br` e `certidoes.tjsc.jus.br` são **o mesmo sistema**. Mesma página inicial
(10.189 e 10.227 bytes), mesmo `<title>Certidão</title>`, mesmo texto de orientação, e a MESMA rota de
entrada `/identificarSolicitante`. Os dois avisam, com essas palavras:

> *"Para registrar um pedido de certidão é necessário entrar com suas credenciais no gov.br.
> **IMPORTANTE: Seu nível no gov.br deve ser ouro ou prata.**"*

**Resolver o GOV.BR uma vez abre as quatro fontes.** É por isso que esta frente vale mais que a soma
das partes, e é por isso que o TJSC saiu da fila do SAJ e veio para cá.

### A diferença entre os dois (medida, não suposta)

| | TJSP | TJSC |
|---|---|---|
| `/identificarSolicitante` leva a | **`sso.acesso.gov.br/authorize`** — direto no GOV.BR | `sso.tjsc.jus.br` (**Keycloak** próprio) que então faz broker para o `gov.br` |
| `client_id` | `p-certidoes.tjsp.jus.br` | `certidoes.tjsc.jus.br` |
| Resposta do nosso egresso | `200` | `400` (o `session_code` do Keycloak morre fora do navegador) |

**Comece pelo TJSP:** ele fala OIDC direto com o GOV.BR, sem o salto extra. O TJSC tem um Keycloak no
meio, que é onde o `400` nasce — não é bloqueio de IP.

### O contrato que o TJSP publica na própria URL

```
https://sso.acesso.gov.br/authorize
  ?kc_idp_hint=gov.br
  &response_type=code                        ← OAuth2 / OIDC, authorization code
  &redirect_uri=https://certidoes.tjsp.jus.br/identificarSolicitante
  &client_id=p-certidoes.tjsp.jus.br
  &nonce=…&state=…
  &scope=profile govbr_confiabilidades openid
```

🔴 **`govbr_confiabilidades` é o scope que carrega o "prata ou ouro".** Não é o portal que decide o
nível: ele PERGUNTA ao GOV.BR, e o GOV.BR responde os selos de confiabilidade da conta. Ou seja, a
exigência não tem contorno técnico do lado do tribunal — ela mora na conta.

## 3. 🔴 A pergunta que decide a frente, e que NÃO é técnica

**A credencial é de PESSOA, não de sistema.** Todo caminho direto que construímos até hoje (CND
Federal, JUCESP, SAJ, MPSP, TJMG) age em nome do consultado sobre um formulário público. Aqui é
diferente: alguém precisa **estar logado com a conta GOV.BR dele**, e o pedido sai no nome dessa
pessoa, como solicitante.

Antes de escrever código, responder:

1. **De quem é a conta?** Uma conta da empresa (CNPJ tem GOV.BR), a conta pessoal do dono, ou a conta
   do PRÓPRIO CLIENTE? As três têm consequências diferentes de responsabilidade e de LGPD.
2. **Vale o termo de uso?** Ler o do portal ANTES de automatizar. Foi exatamente isto que matou o
   robô do Registro Civil (CRC) em 2026-09-03: nenhum captcha, e ainda assim o termo vedava robô —
   ver [[project-termo-de-uso-veda-robo-crc]]. Custou o trabalho inteiro, depois de pronto.
3. **Existe convênio?** Tribunal costuma ter via institucional para escritório/empresa. Perguntar é
   grátis e pode dispensar o robô — mesmo caminho do convênio pedido ao ONR.

🔴 **A certidão IMPRIME quem pediu.** O `docs/backlog.md` #21 registra que a credencial de SISTEMA da
revenda é prata e que isso *"sai impresso na certidão"*. Ou seja: hoje o documento que o cliente recebe
já nomeia um solicitante que não é ele. Trocar o caminho troca esse nome para o NOSSO — e isso é
decisão de produto, não detalhe de implementação. Vale conferir num PDF real de `certidao_tjsp` já
entregue (temos: pedido #29, certidão 2515707) **antes** de desenhar qualquer coisa: é leitura de
arquivo nosso, custo zero, e diz exatamente como o portal qualifica o solicitante.

⚠️ **Se a resposta for "a conta é do cliente"**, o desenho muda de natureza: vira *atendimento
assistido* (o cliente autoriza e a etapa 1 é humana), não caminho direto. Já existe esse padrão na
casa — `FonteAtendimentoAssistido` — e ele é uma resposta legítima, não um fracasso.

## 3.1 🔴 Certificado digital NÃO dispensa o gov.br — e a porta é murada (medido 2026-09-13)

A pergunta natural ("não dá para usar o certificado em vez da conta?") foi medida, R$ 0, nenhum ato.

**O certificado não substitui o gov.br: ele substitui a SENHA dentro do gov.br.** A tela do SSO
oferece "Seu certificado digital" (A1/A3 local) e "em nuvem" (SerproID, SafeID, BirdID, Certisign,
Vidaas, DS Cloud, Syngular) — mas quem autentica continua sendo o gov.br, e o `client_id` do
pedido segue sendo o do TJSP.

🔴 **E automatizar esse clique esbarra em quebra-cabeça visual.** No Chrome amd64 do
`oficialdata-rpa-1`, com o nosso e-CNPJ já no banco NSS e a política `AutoSelectCertificateForUrls`
cobrindo `sso.acesso.gov.br` (o modal nativo não abre), clicar em "Seu certificado digital" **não
navega**: abre um hCaptcha pedindo *"Selecione todos os objetos feitos de madeira"*. A rede mostra
`api.hcaptcha.com/checksiteconfig` e chamadas `/TSPD/` (F5 Shape, anti-bot de sessão).

É a mesma parede da [CNC da CGU](../../plataforma/rpa/) — puzzle visual, que decidimos **não**
construir — e prima do `023` da Receita, que consumiu 23 sessões. Print e detalhes:
`assets-privados/smokes/2026-09-13-govbr-certificado/`.

⚠️ **Não provado:** se o gov.br aceita **e-CNPJ** para login (a parede impediu chegar lá; por `curl`
o POST devolve `403`). E o **termo de uso não foi obtido** — o link da tela é SPA e devolve corpo
vazio. Ler antes de qualquer automação, pelo precedente do CRC.

🟢 **O que isso NÃO impede:** login humano por certificado funciona normalmente. Um desenho com
etapa 1 humana (`FonteAtendimentoAssistido`) ou sessão longa aberta à mão continua de pé — e passa
a ser o caminho mais provável desta frente.

## 4. Caminho técnico, SE a decisão do §3 liberar

O GOV.BR é OIDC padrão e bem documentado. Duas rotas:

- **Sessão de navegador** (mais provável): o `rpa-1` já tem Google Chrome amd64 e o `RpaClient`; o
  login GOV.BR é o mesmo fluxo que outras fontes nossas já enfrentam (ver
  [[project-consultas-govbr-credencial]], onde `login_cpf`/`senha` são params por chamada). O que
  muda aqui é que a sessão precisa **durar**: renovar a cada pedido é lento e chama atenção.
- **Cliente OIDC registrado**: exige o tribunal cadastrar nosso `client_id`. É a via limpa, e depende
  do mesmo convênio do item 3 do §3.

Medições que faltam, todas **gratuitas** (nenhuma protocola nada):
- [ ] Fazer UM login manual no `certidoes.tjsp.jus.br` com conta prata/ouro e **gravar as páginas** —
      é o que revela o formulário de pedido, os modelos e o que o portal exige além do GOV.BR.
- [ ] Ver se a sessão sobrevive a cookie persistido (define se dá para renovar raramente).
- [ ] Conferir se o download da certidão emitida é, como no SAJ, **HTTP puro sem captcha** — no SAJ a
      etapa 2 era grátis e idempotente, e foi ela que pagou metade do ganho da frente.
- [ ] Repetir no TJSC, que tem o Keycloak a mais.

## 5. O que herdar do SAJ (não redescobrir)

A frente do SAJ deixou padrões que valem aqui inteiros — leia
[`certidoes-distribuicao-tjsp.md`](certidoes-distribuicao-tjsp.md) §5 e §7 antes de começar:

- **Duas etapas = dois gates.** Conferir é idempotente e barato; protocolar é ato jurídico. Separe,
  e ligue o de conferência primeiro — ele começa a render antes de o protocolo estar provado.
- **O que o modelo não declara, não se envia.** No SAJ, mandar `dtNascimento` num modelo que não o
  declara derruba todo alvo nascido antes de 1968.
- **Abra o PDF real antes de liberar.** O TJMS escreve "verifiquei" onde o TJSP escreve "verificou", e
  isso virou INDETERMINADO numa certidão limpa. Tribunal novo, fixture nova.
- **Preço é do PRODUTO, não do caminho.** `custoCreditos()` lê a env da vendida. Zero na direta daria
  a certidão de graça a todo plano.
- **A revenda continua registrada** como saída de emergência: tirar a chave `*_direta` da liberação
  faz a paga voltar, sem deploy.
- **Sem fallback pago por baixo** (decisão de 2026-09-04): o que o caminho direto não entrega vira
  desfecho honesto, sem certidão e sem cobrança.

## 5.1 Decisão de 2026-09-13: revenda por ora, sessão longa em teste

**Felipe decidiu:** manter as 4 na revenda InfoSimples (são R$ 0,84 de gasto histórico — a margem
não paga furar a parede do §3.1) e **medir se a sessão do gov.br sobrevive**.

A hipótese: login humano por certificado UMA vez, sessão persistida, robô reusando enquanto durar.
Se a sessão durar dias, o humano entra raramente e todo o resto (pedir, conferir, baixar) é nosso —
e provavelmente é HTTP simples, como no TJSP e no TJAL.

A infraestrutura já existe e é reusável: `docker/rpa/src/sessao.js` guarda cookie jar em volume
(`oficialdata_rpa_estado`), escrito para o ONR sob a invariante *"sessão é recurso único; login é a
parte cara e frágil, faz uma vez e usa muitas"*. Respeita `expiraEm` declarado pelo portal quando
existe.

**Medições, na ordem e todas grátis:**

- [ ] Login humano em `certidoes.tjsp.jus.br` com certificado; capturar os cookies da sessão.
- [ ] Guardar em `/estado/govbr/` pelo `sessao.js` e abrir o formulário de pedido pelo robô, **sem
      protocolar** — prova que a sessão viaja.
- [ ] Sondar de hora em hora até morrer: é isso que diz se o modelo se paga (horas = inviável;
      dias = viável).
- [ ] Ver se o portal declara expiração (como o PNB declara), para não re-logar à toa.
- [ ] Só então: a etapa 2 (baixar) tem captcha? No SAJ não tinha, e foi ela que pagou metade do
      ganho da frente.

⚠️ Enquanto isso, **nada muda para o cliente**: as 4 seguem vendendo pela revenda, normalmente.

## 6. Estado para quem pega

Nada construído. Rastreado na **pendência #21** do kanban do admin (`/app/admin/pendencias`), junto da frente de
venda nova — a certidão de TJAL, TJCE, TJAC e TJAM, que não existe nem como revenda.

As 4 seguem vendendo pela InfoSimples, normalmente, e **não há urgência técnica** —
o que existe é margem na mesa e um documento incompleto (§1). A primeira tarefa não é código: é o §3.
