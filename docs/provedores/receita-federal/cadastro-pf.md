---
status: em-andamento
atualizado: 2026-09-29
owner: OficialData
tags: [rpa, cadastro-pf, receita-federal, cpf, caminho-proprio, custo-zero, hcaptcha]
---

# Situação cadastral de CPF por robô próprio na Receita

A `cadastro_pf` sai da Receita pelo nosso robô em vez da InfoSimples `receita-federal/cpf` (~R$ 0,24
por chamada). **É a mesma fonte, com a mesma chave, o mesmo veredito e o mesmo envelope**: só o
provider troca, por `consultas.cadastro_pf_provider` (`infosimples` | `rpa_cadastro_pf`), como na
CNDT e no CRF FGTS. O ganho não é o dinheiro (~R$ 7/mês, ~32 consultas) — é cortar mais uma
dependência da InfoSimples.

🔴 **Sem fallback pago** (decisão do Felipe, 2026-09-29): robô não passou = INDETERMINADO/retry **sem
cobrar**. A InfoSimples só volta desligando a flag. Uma rede paga por baixo devolveria a dependência
que a fonte veio eliminar.

## Estado

- [x] Contrato da origem medido (2026-09-29) — formulário ASP + hCaptcha checkbox
- [x] Motor: `src/cadastro-pf/{pagina,consulta,desafio}.js` + testes de nó (rota + parsers)
- [x] Provider `RpaCadastroPfProvider` (envelope InfoSimples) + testes (6) · flip por env + testes (3)
- [x] `RpaClient::cadastroPfConsultar` + roteamento `/cadastro-pf/` + `config/rpa.php` + testes (2)
- [x] Serviço `rpa-cadastro-pf` no `docker-compose.yml` (profile `rpa`, imagem delta a construir)
- [x] Comando de smoke `cadastro-pf:smoke` (não cobra, não persiste)
- [x] **Imagem delta construída** (`rpa-20260930-cadastro-pf-e-amd64`, `FROM rpa-cjf-j` + `src/cadastro-pf/`; `src/jucer/` reusado) e nó `rpa-cadastro-pf` no ar (healthy)
- [x] **Smoke ao vivo** — 🔴 **GATE NÃO PASSOU** (ver §Smoke — resultado)
- [x] Proxy ISP testado — não resolveu
- [ ] ❌ Flip em produção — **BLOQUEADO** até o captcha ser aceito

> 🔴 **BLOQUEADO em 2026-09-30.** O hCaptcha PASSA na aba (2Captcha classifica, token nasce em
> ~52-60s), mas a Receita recusa no envio: **"O Anti-Robô não foi preenchido corretamente"**,
> constante em IP de datacenter, proxy ISP e com `idCheckedReCaptcha` forçado a `true`. Provável
> rejeição do token de solve automatizado no siteverify do hCaptcha, e/ou 2º captcha SERPRO
> (`funcoes03.js` cita `Token_captcha_serpro_gov_br`) — não confirmado (diagnóstico bloqueado). O
> caminho **não é viável como construído**; exige R&D de captcha dedicada. Nada flipado, provider
> segue `infosimples`, `RPA_CADASTRO_PF_BASE_URL` nunca escrito no `.env`.

## Contrato da origem (medido 2026-09-29)

- **Página:** `GET https://servicos.receita.fazenda.gov.br/Servicos/CPF/ConsultaSituacao/ConsultaPublica.asp`
- **Formulário ASP** `POST → ConsultaPublicaExibir.asp`: `txtCPF` (máscara `000.000.000-00`),
  `txtDataNascimento` (`ddmmaaaa`), `h-captcha-response` (preenchido pelo widget), `Enviar=Consultar`.
- **Captcha:** hCaptcha **checkbox visível** (`data-size="normal"`), sitekey
  `53be2ee7-5efc-494e-a3ba-c9258649c070`. Diferente da CND (invisível, passa 8/10 só com Chrome
  honesto): aqui o IP de datacenter cai no desafio de imagem **10/10** (medido).

### O captcha nasce em casa (padrão `jucer/desafio.js`)

🔴 Token comprado pronto (`HCaptchaTurboTask`) é **recusado** pela família RFB/gov.br
(`ERL0000900`/`ERL0033800`): carrega sessão/IP/navegador de quem resolveu. Aqui o 2Captcha só
**classifica os 9 ladrilhos** (`GridTask`) e diz quais clicar; quem move o mouse, fala com o
`hcaptcha.com` e recebe o token é a nossa própria aba. `src/cadastro-pf/desafio.js` reusa as
primitivas `lerDesafio`/`responderDesafio`/`recarregarDesafio` do `src/jucer/desafio.js` (DOM do
próprio hCaptcha, agnóstico de origem) e inlina o cliente 2Captcha (o nó `ceat` não vive nesta
imagem). O gatilho desta página é clicar o **checkbox**, não o botão de SPA do gov.br.

## Códigos de saída do nó (`POST /cadastro-pf/consultar`)

| `estado` | Significado | Provider → RespostaProvider |
|---|---|---|
| `SUCESSO` | situação + campos + comprovante | `sucesso` (envelope InfoSimples, `origemRespondeu:true`) |
| `NAO_ENCONTRADO` | CPF não consta / data divergente | `nao_encontrado` (`origemRespondeu:true`) |
| `CAPTCHA_FALHOU` | esgotou as rodadas de grade | `retry` (`billable:false`, `origemRespondeu:false`) |
| `ORIGEM_INDISPONIVEL` / `NAVEGADOR` | forma inesperada / falha de navegação | `retry` (idem) |
| `ENTRADA_INVALIDA` | CPF/nascimento ausentes | `fatal` (retry não ajuda) |

Robô nosso é sempre `billable:false`, `price:0.0`. `origemRespondeu` só é `true` quando a Receita
respondeu SOBRE o alvo — senão falha de captcha votaria no breaker como queda de origem (lição da
CNDT, [saúde das fontes](../../plataforma/camada-consultas/saude-fontes.md)).

## Envelope (formato InfoSimples)

`data[0]` traz `situacao_cadastral`, `nome`, `cpf`, `data_nascimento`, `data_inscricao`, `ano_obito`
(0 = vivo; `> 0` = falecido — o `0` não passa pelo `array_filter`), `consulta_comprovante` (código de
controle da RFB, não URL) e `arquivo_rpa` (path do comprovante arquivado). `CadastroPfFonte::normalizar()`
lê sem ramo novo.

## Proxy — a MEDIR no smoke

O IP de datacenter cai no desafio, mas o token, resolvido em casa, **pode nascer válido mesmo assim**.
Passo 1 do smoke: resolver **sem proxy** e submeter. Token aceito (página devolve a situação)? → sem
proxy. Só se recusar, ligar o proxy ISP estático do IPRoyal (a família `.gov` recusa
residencial/mobile — lição do CRF FGTS), com o POST saindo pelo MESMO proxy que resolveu.

## Deploy (imagem delta)

🔴 **Nunca `docker compose build rpa`** — a imagem do `rpa-1` diverge da árvore e o rebuild reverte
produção + mata o Chrome do login humano gov.br (memory `project-rpa-imagem-diverge-working-tree`).
Imagem DELTA `FROM` a do `rpa-cjf` (que traz `src/jucer/`) + `src/cadastro-pf/` + a rota no
`servidor.js` dela, num serviço próprio (`rpa-cadastro-pf`), roteado por `RpaClient::baseUrlDe()`.

Chaves de `.env` do operador (não escritas no deploy — os defaults em `config/*.php` deixam a feature
inerte sem elas):

```
RPA_CADASTRO_PF_BASE_URL=http://rpa-cadastro-pf:3000   # vazio = cai no base_url normal, indisponível sem cobrar
RPA_CADASTRO_PF_TIMEOUT=180
CONSULTAS_CADASTRO_PF_PROVIDER=infosimples             # vira rpa_cadastro_pf SÓ depois do smoke aprovar
TWOCAPTCHA_KEY=...                                     # já existe no nó de captcha
```

Ligar o flip: editar `.env` (🔴 `chgrp www-data .env && chmod 640 .env` antes de restart) →
`config:cache` em app + 3 workers + scheduler → `queue:restart` → conferir o PID do worker.

## Smoke (o gate)

```
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan cadastro-pf:smoke {cpf} {ddmmaaaa}
```

Não cobra saldo nem persiste. Alvo de controle: 1 CPF `REGULAR` + 1 `TITULAR FALECIDO`.

### Resultado (2026-09-30) — GATE NÃO PASSOU

- ✅ Transporte OK: app-1 → nó, nó → Receita (direto e via ISP).
- ✅ hCaptcha resolvido na aba: 2Captcha `GridTask` classifica, `h-captcha-response` enche em ~52-60s.
- ❌ **Residencial IPRoyal não chega em `.gov`** (2026-09-30): o próprio proxy recusa o CONNECT para
  `servicos.receita.fazenda.gov.br:443` com **403** (`ERR_TUNNEL_CONNECTION_FAILED`). Só o ISP alcança
  `.gov` (mesma parede do CRF FGTS), e o token do ISP é rejeitado no siteverify. Mobile idem (não chega).
- ❌ **Envio recusado pela Receita:** "O Anti-Robô não foi preenchido corretamente", constante em
  (a) IP datacenter, (b) proxy ISP IPRoyal, (c) `idCheckedReCaptcha` forçado a `true` antes do submit.
- Diagnóstico da página: `recaptchaCallback` é **`undefined`** (o flag `idCheckedReCaptcha` nunca vira
  `true` por conta própria); `ValidarDados('Recaptcha')` checa `h-recaptcha-response` (inexistente) e
  é bypassado por TypeError; o `h-captcha-response` **está dentro do `theForm`** e é enviado.
- **Hipóteses do bloqueio** (não confirmadas — diagnóstico de navegação foi barrado): o siteverify do
  hCaptcha rejeita o token de solve automatizado por grade; e/ou há um 2º captcha SERPRO
  (`funcoes03.js` cita `Token_captcha_serpro_gov_br`/`Texto_captcha_serpro_gov_br`).
- **Próximo, se retomar:** confirmar se há captcha SERPRO; testar solve por TOKEN (não grade) com
  proxy residencial + ponte; ou reavaliar viabilidade. Custo do smoke: ~5 solves 2Captcha (~R$0,10),
  zero saldo de cliente.
