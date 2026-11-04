---
status: pendente
atualizado: 2026-11-03
owner: OficialData
tags: [tjrj, cje, certidao, rpa, captcha]
---

# CJE do TJRJ no navegador — as 6 telas medidas

Medido em 03/11/2026 no Chrome honesto do `rpa-1`, com alvo **nosso** (CNPJ 63112970000107).
**Custo R$ 0,00, nenhum captcha resolvido, nada protocolado** — a trava abortava
`POST /validaresumo` e nem chegou a disparar, porque a corrida para na tela do captcha.

## Por que medir isto

O `TjrjCertidoesProvider` é **HTTP puro em PHP**: monta a sessão num `CookieJar`, compra um token
de hCaptcha e posta. 🔴 **Esse caminho morreu em 03/11**, quando CapSolver e 2Captcha tiraram o
hCaptcha do catálogo ([playbook §2.7](../../plataforma/rpa/playbook-rpa-novo.md)).

E não há meio-termo: **não dá para resolver no navegador e postar pelo PHP.** O token é amarrado à
sessão de quem o produziu — é o `ERL0033800` que o gov.br já nos ensinou. Ou o fluxo inteiro vai
para a aba, ou não vai. Por isso estas telas precisam estar medidas antes de o módulo existir.

## As 6 telas

| # | Tela | URL | O que ela quer |
|---|---|---|---|
| 1 | Seleção de modelo | `/certidao/judicial/solicitar` | link **"Busca por Modelos"** leva ao caminho por competência |
| 2 | Competências | `/certidao/judicial/acoes` | rádio `TipoModelo` + `input[name=add]` |
| 3 | Requerente | `/certidao/judicial/cadastrarequerente` | `TipoPessoa`, `Nome`, `Documento`, `Email`, `Telefone`, `ImpReq` |
| 4 | Requerido | `/certidao/judicial/cadastrarequerido` | vem pré-preenchido pelo `ImpReq`, mas ver §Armadilhas |
| 5 | Finalidade | `/certidao/judicial/finalidade` | `FinalidadeCombo`, `CompFinalidade`, `Comarca` |
| 6 | **Resumo** | `/certidao/judicial/resumo` | **hCaptcha**; o ato é `POST /validaresumo` |

`TipoModelo`: `CV` cível · `CR` criminal · `AF` fazendária · `FC` falência e concordata.

## 🔴 Quatro armadilhas, todas medidas

1. **O rádio de competência não tem texto.** A competência é o `value` (`CV`…), e casar por texto
   não acha nada: o assistente devolve *"Favor selecionar a finalidade para iniciar o
   requerimento"* e volta à mesma tela, o que parece travamento.
2. **O avanço é `input[type=button]`, com `onclick="validar()"`.** O `textContent` é **vazio** e o
   rótulo está no `value`. Procurar `button` ou `input[type=submit]` por texto não encontra nada —
   e o sintoma é "a tela não avança", sem erro.
3. **O `ImpReq` copia nome e documento, mas NÃO o tipo de pessoa.** A tela do requerido nasce em
   *Física* com um CNPJ no campo, e o assistente responde **"CPF ou CNPJ inválido"**. É preciso
   clicar `TipoPessoa=J` depois que a tela carrega.
4. **Mãe e pai são obrigatórios**, salvo marcando *"Não é possível informar"*
   (`IndMaeNPI` / `IndPaiNPI`). Para PJ, marcar é o caminho normal, não exceção — sem isso vem
   *"O nome deve ser informado ou marque a justificativa acima"*, duas vezes.

E uma quinta, que é nossa e vale para qualquer ASP.NET:

5. **O placeholder dos `select` tem `value="0"`, não vazio.** Testar por `!valor` dá a tela por
   preenchida, o `Continuar` reposta `/validafinalidade` e a corrida fica em círculo na mesma URL
   — exatamente o que pareceu "o CJE travou" antes de a causa ser lida.

E uma sexta, sobre medir: **o assistente guarda estado na SESSÃO.** `GET` direto em `/acoes` sem
ter passado por `/solicitar` cai em `erro.aspx` com `form action="../../erro.aspx"`. Qualquer
sonda tem de começar pela porta.

## O captcha, na tela 6

```
script  https://js.hcaptcha.com/1/api.js?onload=onloadCallback&render=explicit&hl=pt-BR
sitekey 62febbd2-c2ac-4156-b9d9-e37347e954b5
frames  frame=checkbox  +  frame=challenge      size=normal, theme=light
```

🟢 **É o MESMO formato do TJPA**: caixa visível mais quadro de desafio. Logo o driver
`docker/rpa/src/hcaptcha-canvas.js` serve aqui **sem alteração** — inclusive a detecção de forma
(grade × canvas), que importa porque a forma é sorteada por sessão.

⚠️ O campo que leva o token no envio chama-se **`ReCAPTCHA`**, nome legado: é hCaptcha.
Não confiar no nome do campo para inferir o tipo do desafio.

## O módulo — escrito em 03/11, ainda não ligado

| Peça | Arquivo | Estado |
|---|---|---|
| Robô das 6 telas + captcha + ato | `docker/rpa/src/tjrj/certidao.js` | ✅ escrito |
| Trava de ato | `config.js` → `RPA_TJRJ_PERMITIR_PROTOCOLO` | ✅ **desligada por padrão** |
| Rotas (fila `tjrj` própria) | `servidor.js`, 5 rotas | ✅ |
| Cliente | `RpaClient::tjrjCertidao*` | ✅ 5 métodos |
| Orquestração | `App\Services\Tjrj\TjrjCertidaoRpaService` | ✅ |
| Laço do captcha, compartilhado com o TJPA | `App\Services\Captcha\DesafioNaAba` | ✅ |
| Testes | `tests/Unit/Advocacia/TjrjCertidaoRpaServiceTest.php` | ✅ 6 casos |

**Trava dupla no ato, de propósito:** a de configuração e, dentro do navegador, uma interceptação
que **aborta `POST /validaresumo`** enquanto a sessão não for explicitamente autorizada — e que é
reatada no `finally`, porque autorização é por ATO, não por sessão.

### O que ainda falta

1. `TjrjCertidoesProvider` passa a falar com o robô em vez de montar o POST — e `resolverCaptcha`
   sai. **Não feito ainda**: o provider está vendendo hoje, e trocar o transporte antes de o robô
   ter rodado uma vez de verdade seria apostar o que funciona contra o que nunca andou.
2. 🔴 Preservar o que já está certo no provider e **não** foi medido de novo aqui: o teto de **10
   requerimentos por dia por requerente** (é o que torna o requerente ser o próprio consultado uma
   decisão, não detalhe), a entrega por e-mail, a conferência gratuita e as comarcas.
3. Ligar só depois do rebuild do `rpa-1` ([runbook](../../plataforma/rpa/rebuild-rpa-1.md)), e a
   primeira corrida real tem de ser em alvo nosso, com o botão do resumo observado — é o único
   ponto que a medição de 03/11 **não** alcançou, porque ela parou antes de resolver o captcha.

Enquanto isso o TJRJ segue comprando token, e o risco é de **disponibilidade**: sem token o
provider devolve `retry`, nada é protocolado e nada é cobrado.

## Log

- 2026-11-03 (2ª parte) — **Módulo escrito**: robô das 6 telas, trava dupla no ato, 5 rotas em fila
  própria, cliente, orquestração e 6 testes. O laço do captcha virou peça compartilhada
  (`DesafioNaAba`), usada também pelo TJPA — a refatoração manteve os 8 testes de lá verdes. Nada
  ligado: o provider segue no caminho antigo até o robô rodar uma vez de verdade.

- 2026-11-03 — As 6 telas medidas no navegador, alvo nosso, R$ 0,00 e nada protocolado. Seis
  armadilhas registradas, entre elas as três que fazem a tela "travar sem erro" (rádio sem texto,
  avanço em `input[type=button]` e placeholder de `select` com `value="0"`). Confirmado que o
  hCaptcha do CJE tem o mesmo formato do TJPA, então o driver comum serve sem alteração.
