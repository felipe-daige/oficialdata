---
status: pendente
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, tjal, eproc, ledger]
---

# TJAL / eproc — ledger

Append-only. Uma seção por medição, com data, o que foi provado e o que não foi.

## 2026-11-02 — fonte criada FECHADA: balanceador recusa o nosso egresso

**Por que a fonte existe.** O TJAL está migrando para o eproc unidade por unidade: desde
**20/07/2026** o 1º Juizado Especial Cível da Capital protocola no eproc, o SAJ fica com o legado e
há cronograma de implantação. A certidão de distribuição do próprio tribunal declara, por escrito,
que **não contempla processos do Sistema Eproc** — ou seja, o acervo do estado está partido e a nossa
descoberta por documento falava com um lado só. Endereço oficial, publicado pelo TJAL no bundle de
`tjal.jus.br/eproc`: `https://eproc1g.tjal.jus.br/`.

**O que impede a abertura.** Pelo egresso de produção, os dois graus devolvem **403 em todo
caminho**:

| caminho | desfecho |
|---|---|
| `eproc1g.tjal.jus.br/` | 403 (`server: awselb/2.0`, 520 bytes) |
| `eproc1g.tjal.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica` | 403 |
| `eproc1g.tjal.jus.br/eproc/externo_controlador.php?acao=principal` | 403 |
| `eproc1g.tjal.jus.br/eproc/imagens/logo.png` e `/favicon.ico` | 403 |
| `eproc2g.tjal.jus.br/...` | 403 |

Não é rota nem método: do **mesmo egresso**, `eproc1g.tjac.jus.br` devolve `200` com 62 KB e o TJSE
devolve `405`. É o retrato do `-cp` do TJRJ, que recusa datacenter no balanceador. Não há host
alternativo (`consultapublica`, `consulta` e `eproc-mni` do TJAL não resolvem em DNS) e o MNI mora no
mesmo host bloqueado.

**O que falta, e é só isto:** uma corrida pela **saída residencial**, que já é o caminho de produção
do TJSE e do TJRJ `-cp`. Enquanto ela não existir, não abrir o gate — fonte "coberta" que só sabe
dar `retry` é pior que tribunal descoberto.

**Como a fonte nasceu.** `tjal_eproc_primeiro_grau` e `tjal_eproc_segundo_grau` registradas, com
`via_proxy_residencial` no portal, `habilitado` em `false` (`EPROC_TJAL_{1G,2G}_HABILITADO`) e fora
de `advocacia.fontes_publicas_liberadas`: `pronta()` devolve `false` e as chaves não aparecem no
catálogo para PF nem PJ (conferido em produção). Entrada em `varredura_judicial.pendencias` explica
a ausência no kit. Três testes travam o estado fechado, inclusive um que liga o gate e exige
`pronta()` verdadeira — a asserção de fechado só vale porque pode virar.

⚠️ `prefixosDoSequencial()` vazio de propósito: em 300 publicações recentes do TJAL no DJEN não
apareceu sequencial `5…` (99,7% começa com `0`), então não há prefixo medido para o eproc disputar
número com o e-SAJ. Declarar chute mandaria leitura por número para o acervo errado.

Nenhuma consulta paga, emissão, solver ou alteração de gate nesta medição.

## 2026-11-02 (continuação) — flag de medição ligada, origem ainda não respondeu

`EPROC_TJAL_1G_HABILITADO=true` e `_2G_` acrescentados ao `.env` por append (inode e dono
`root:www-data 640` preservados) **só para medir**: a venda continua fechada, porque `pronta()`
exige também a chave em `advocacia.fontes_publicas_liberadas`, que NÃO foi liberada.

Antes do flag, a conferência recusava com "A consulta deste grau ainda não está habilitada" — ou seja,
o provider também lê o `habilitado`, não só `pronta()`. Depois do flag e do `config:cache` nos seis
containers, a corrida mudou de desfecho para **"O eproc não respondeu ao formulário de consulta"**
(`retry`): a fonte tentou de verdade e a origem não entregou o formulário.

Isso NÃO é "nada consta" e não libera nem condena a fonte.

### Isolamento do 403 — mesma data

Feito pelo CLIENTE DO PRODUTO (reflexão sobre `EprocProvider::portalDe/cliente/pegar`, que aplica a
cadeia de egresso declarada), não por `curl` solto:

| caminho | desfecho |
|---|---|
| host pelo DNS | **403** |
| nó `54.233.84.130` | **403** |
| nó `56.126.71.1` | **403** |
| saída usada na corrida | residencial BR confirmada: `191.242.144.220` contra `179.199.144.223` direto |

🔴 **A saída residencial NÃO resolve o TJAL.** Era a hipótese principal, pelo precedente do `-cp` do
TJRJ (403 do nó, não do IP), e foi descartada por medição: `fixar_no` varreu os dois nós e os dois
recusaram pelo IP residencial brasileiro. `fixar_no` ficou declarado no portal, com esta ressalva.

O que sobra como hipótese é o **fingerprint do cliente HTTP** (TLS/cabeçalhos), que o projeto já
venceu em outra borda com o navegador honesto (`navegador_honesto` + `NavegadorTransporte`). **Não
declarei esse flag**, porque não consegui medi-lo: três tentativas de sondagem — `curl` por proxy,
`curl --resolve` por nó e chamada direta ao transporte de navegador — foram barradas pelo ambiente
do agente, não pela origem. Fica como o próximo passo, para quem puder rodar:

    docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan consulta:conferir-tribunal \
      tjal_eproc_primeiro_grau --cpf=<CPF com acervo em AL> --permitir-paga

com `navegador_honesto => true` no portal e `EPROC_TJAL_1G_HABILITADO=true`.

### Estado em que a fonte ficou

Flags de medição **desligados de volta** (`EPROC_TJAL_1G/2G_HABILITADO=false`, `.env` reescrito no
lugar, inode `529742` e dono `root:www-data 640` preservados), `config:cache` nos seis containers e
workers reiniciados. Conferido em produção: `pronta()` = `false` e as duas chaves fora do catálogo
para PF e PJ. Nada foi vendido, nenhuma consulta paga, nenhuma emissão.

## 2026-11-02 — o navegador honesto NÃO foi medido: o atendente só aceita o TRF6

Duas corridas com `navegador_honesto => true` (uma com `fixar_no`, outra sem) devolveram
"o eproc não respondeu ao formulário". Parecia veredito da borda do TJAL; não é.

🔴 O atendente do transporte (`docker/rpa/ferramentas/eproc-transporte-atendente.mjs`) tem
**allowlist de um host só** — a primeira linha do arquivo diz "Só TRF6 2º" e o `validar()` recusa
qualquer coisa que não seja `eproc2g.trf6.jus.br` com `Error('destino recusado')`. Com
`navegador_honesto` ligado, `EprocProvider::pegar()` vai direto ao navegador, o atendente recusa, e
`NavegadorTransporte::requisitar()` devolve `null` — mesma mensagem que "origem não respondeu". O
Chrome real **nunca chamou o TJAL**.

⚠️ Portanto, das três hipóteses do 403 do TJAL: egresso de datacenter **descartado** (403 também
pelo residencial BR), nó do balanceador **descartado** (403 nos dois), e fingerprint de cliente HTTP
**ainda em aberto**, porque o teste não aconteceu.

**Custo de testá-la.** O atendente roda de `/app/ferramentas/` dentro do `oficialdata-rpa-1`, e
`/app` vem da IMAGEM: as montagens do container são só `/dados`, `/estado` e `zoneinfo`. Ampliar o
allowlist exige tocar a imagem, e **recriar o `rpa-1` mata as sessões gov.br** que estão de pé ali
(memória do projeto). Três caminhos, nenhum tomado por conta própria:

1. `docker cp` do atendente corrigido para o container em pé e reinício só do processo Node — mede
   hoje, preserva sessões, mas cria divergência imagem × working tree, que precisa de commit depois.
2. Commitar a mudança e reconstruir a imagem do RPA num momento escolhido, aceitando o relogin
   gov.br.
3. Parar aqui: o eproc do TJAL hoje é uma unidade (1º Juizado Especial Cível da Capital).

Flags do experimento revertidos: portal volta a `fixar_no => true` sem `navegador_honesto`, e
`EPROC_TJAL_1G_HABILITADO=false`. `pronta()` segue `false`, chaves fora do catálogo.

## 2026-11-02 — veredito: nem o Chrome real passa. Quatro transportes recusados

Com o atendente da ponte ampliado (abaixo), a corrida com navegador honesto finalmente CHEGOU ao
TJAL. O que voltou:

```
causa    : Waiting for selector `#frmProcessoLista` failed: 20000ms exceeded
url atual: https://eproc1g.tjal.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica
titulo   : 403 Forbidden
forms    : []   campos: []
```

`page.goto()` não lança em 403 — o seletor estourou porque a página entregue é a de erro. Ou seja:
**Chrome real, com fingerprint de navegador completo, também recebe 403.**

| transporte | egresso | desfecho |
|---|---|---|
| cliente HTTP do produto | datacenter | 403 |
| cliente HTTP do produto | residencial BR (`191.242.144.220`) | 403 |
| cliente HTTP, nó fixado (2 nós do balanceador) | datacenter + residencial | 403 nos dois |
| **Chrome real (navegador honesto)** | datacenter do nó RPA | **403** |

Única combinação não medida: navegador honesto SAINDO pelo residencial. Pelo acumulado, a aposta é
que também dá 403 — a borda do TJAL parece liberar só redes específicas (VPN/ISP do tribunal), não
discriminar cliente. **Fonte permanece fechada**, agora com veredito, não com dúvida.

### O que foi corrigido na ponte de navegação (e por que fica)

`docker/rpa/ferramentas/eproc-transporte-atendente.mjs` tinha o TRF6 cravado em três lugares, e os
dois últimos abortariam QUALQUER tribunal novo mesmo com o allowlist aberto:

1. `validar()` recusava host diferente de `eproc2g.trf6.jus.br` → virou `HOSTS_PERMITIDOS` (TRF6 2º,
   TJAL 1º e 2º). Caminho e ação continuam presos ao formulário de consulta pública: é a trava de
   segurança da ponte, porque navegação com Chrome real e destino livre seria procuração em branco.
2. "sessão fora da origem" (POST) comparava com o host do TRF6 → agora compara com o host DO PEDIDO,
   que é mais estrito do que allowlist.
3. "redirecionamento fora da origem" rodava também no GET contra o host do TRF6 → agora confere o
   allowlist.
4. O `catch` engolia a causa (`erro` genérico, log vazio). Agora registra `causa` e, quando possível,
   `urlAtual`, `titulo`, ids de formulário e nomes de campo — **sem conteúdo processual**. Foi
   exatamente isso que produziu o veredito acima; antes, três corridas diferentes davam a mesma
   mensagem inútil.

Teste do atendente atualizado e aprovado (3 testes): hosts do allowlist passam, host de fora é
recusado, e o rádio que apaga o documento continua travado.

🔴 **DIVERGÊNCIA imagem × container, deliberada e temporária.** `/app` do `oficialdata-rpa-1` vem da
IMAGEM; o arquivo corrigido entrou por `docker cp` + `install` como root e o processo do atendente foi
reiniciado sozinho (PPID 0, ninguém o respawna; Chrome gov.br em `:90` intocado). Backup do original
em `/app/ferramentas/eproc-transporte-atendente.mjs.orig-20261102`. **O próximo build da imagem do RPA
tem de carregar o arquivo do repositório**, senão a correção desaparece em silêncio no recreate.

Flags de medição revertidos: portal com `fixar_no => true` e sem `navegador_honesto`,
`EPROC_TJAL_1G/2G_HABILITADO=false`. `pronta()` = `false`, chaves fora do catálogo. Nenhuma consulta
paga, emissão ou captcha nesta frente.

## 2026-11-02 (adendo) — o contraste com o TJBA é o que fecha o estado

No mesmo dia, o PJe de 2º grau do **TJBA** dava 403 pelo mesmo egresso de produção e **abriu pela
saída residencial**, com o controle por número voltando na primeira tentativa
([ledger do TJBA](../tjba/smokes.md)). Isso separa duas coisas que o 403 sozinho confunde:

| Borda | Datacenter | Residencial | Chrome real |
|---|---|---|---|
| TJBA, PJe 2º grau | 403 | **abre** | não precisou |
| TJAL, eproc 1º e 2º | 403 | **403** | **403** (título da página: `403 Forbidden`) |

Ou seja: o TJAL não recusa *datacenter*, recusa **tudo que não está na lista dele**. O 403 do TJBA era
um problema de rota, resolvido declarando o egresso; o do TJAL não é — e por isso a fonte fica fechada
com limite escrito, não com dúvida. Junta-se a isso a declaração da própria certidão do TJAL, de que
ela **não contempla o Sistema Eproc**: o estado tem acervo partido e nenhum dos dois lados é alcançável
por nós hoje, a descoberta por documento segue só pelo e-SAJ, e o eproc não entra no catálogo.

Resta uma única combinação não medida — navegador honesto **saindo pelo residencial**. Pelo acumulado
a aposta é 403, e ela não muda o veredito comercial: nada a abrir hoje.
