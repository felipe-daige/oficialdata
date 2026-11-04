---
status: pendente
atualizado: 2026-11-03
owner: OficialData
tags: [handoff, rpa, captcha, tjpa, tjrj, frota, sessoes]
---

# Handoff — captcha, TJPA, TJRJ e a frota de RPA (03/11/2026)

Escrito para quem continua. **Nada do que está aqui precisa ser redescoberto**: o que está medido
está medido, e as decisões já tomadas estão com o porquê, para não serem relitigadas.

Gasto da sessão: **R$ 0,42** de um teto de R$ 5,00, todo em solver. Nenhum documento emitido em
nome de terceiro; o único ato real foi uma certidão do TJPA em **alvo nosso**, autorizada.

## 1. Em uma página: o que mudou

| | Antes | Agora |
|---|---|---|
| hCaptcha | comprava token pronto | **vence na própria aba**, com classificação de imagem |
| Driver | só a grade do gov.br | **grade e canvas**, detectando a forma a cada rodada |
| TJPA | nada | fonte provada: **PDF com fé pública na hora, R$ 0,00 de origem** |
| TJRJ | compra token (produto extinto) | módulo escrito, **não ligado** |
| Sessão morta | avisava o admin | **fecha a porta de venda sozinha** |
| Frota | sem padrão | análise, padrão de alocação, 4 ritos e runbook de rebuild |

**14 commits**, de `853faf37` a `2a4bee90` (dois deles, `bf20cbfb`/`6780b6de`/`30107402`, são de
outra sessão, no meio).

## 2. 🔴 As cinco coisas que não se discutem mais

Já foram medidas. Refazer a discussão custa dinheiro ou tempo.

1. **Comprar token de hCaptcha acabou** — CapSolver e 2Captcha tiraram do catálogo (fora da tabela
   de preços, fora do índice da API, páginas em 404). **Não é falta de saldo**: havia US$ 2,52 e
   US$ 3,19 nas contas. Não adianta procurar outro fornecedor: o caminho in-tab é mais barato
   **e** mais aceito.
2. **A forma do desafio é da RODADA, não da origem.** Um mesmo sitekey serviu 4 enunciados em 8
   giros. Qualquer robô que fixe a forma quebra sozinho um dia.
3. **Girar o desafio é de graça; classificar é pago.** Uma corrida caiu na variante adversária e
   pagou 4 classificações sem vencer.
4. **Não dá para resolver no navegador e postar pelo PHP.** O token é amarrado à sessão de quem o
   produziu. Ou o fluxo inteiro vai para a aba, ou não vai. É o que define o tamanho do TJRJ.
5. **Processo vivo não é prova de sessão viva.** Cinco sessões estavam caídas com todos os
   atendentes marcando VIVO.

Fonte: [playbook §2.7](playbook-rpa-novo.md) e a 6ª invariante.

## 3. Como terminar o TJRJ

Está escrito e testado, e **nada está ligado**. A ordem abaixo é uma escada: cada degrau só sobe
depois que o de baixo provou.

### Degrau 0 · Rebuild do `rpa-1` — **bloqueia tudo**

O código de `docker/rpa/src/` mora na IMAGEM. Sem rebuild, as rotas do TJRJ (e as do TJPA) não
existem no contêiner. Siga o [runbook](rebuild-rpa-1.md), que tem o resgate dos perfis antes.

### Degrau 1 · Provar as 5 telas **sem ato**, de graça

Com `RPA_TJRJ_PERMITIR_PROTOCOLO` **desligada** (o padrão), chame na ordem:

```
POST /tjrj/certidao/abrir   { requerente: {tipoPessoa:'PJ', nome:'F. D. D. SERVICOS LTDA',
                              documento:'63112970000107', email:'…', telefone:'(21)3133-2000'},
                              competencia:'CV', finalidade:'', complemento:'Auditoria',
                              comarca_id:'' }
POST /tjrj/certidao/desafio            ← devolve `forma`, enunciado e imagem
POST /tjrj/certidao/desafio/responder  ← até `desfecho: TOKEN`
POST /tjrj/certidao/protocolar         ← deve falhar com FONTE_EM_MANUTENCAO
```

**O que isso prova:** as 6 telas, as seis armadilhas, o captcha e o custo real. **O que custa:**
~2 classificações, R$ 0,05. **O que não acontece:** nenhum requerimento.

Se `abrir` falhar, a mensagem já diz em qual tela e com qual crítica do assistente — foi escrita
para isso.

### Degrau 2 · Um protocolo real, em alvo nosso, com o "ok" do Felipe

Ligar `RPA_TJRJ_PERMITIR_PROTOCOLO=true` e rodar o ciclo inteiro.

🔴 **É o único ponto que a medição de 03/11 NÃO alcançou**: a corrida parou antes de resolver o
captcha, então **o botão da tela de resumo nunca foi visto**. O código usa um seletor defensivo
(`confirmar|finalizar|solicitar|enviar|continuar`) e, se não achar, **lista o que havia na tela** —
um log resolve. Ajustar e seguir.

Confirmar também: o número do requerimento casa com `\d{4}\.\d{6,8}\.\d{3}-\d`.

### Degrau 3 · Trocar o transporte do provider

Só agora. `TjrjCertidoesProvider` passa a chamar `TjrjCertidaoRpaService` em vez de montar o POST,
e `resolverCaptcha()` sai. **Atrás de flag**, com o caminho antigo vivo até duas corridas reais
passarem.

🔴 **Preservar o que o provider já acerta e não foi remedido:** o teto de **10 requerimentos por
dia por requerente** (é o que torna "o requerente é o próprio consultado" uma decisão de produto),
a entrega por e-mail, a **conferência gratuita** e o mapa de comarcas. O robô não conta nada
disso — quem conhece o alvo é o Laravel.

### Degrau 4 · Limpeza

`TwoCaptcha::resolverHCaptcha` fica sem nenhum consumidor. Aí pode sair, junto com
`consultas.providers.tjrj_certidoes.custo_captcha`.

## 4. O que está aberto, por ordem de valor

| # | O quê | Para | Janela? | Onde |
|---|---|---|---|---|
| 1 | ✅ ~~**Onda C** — auditor `rpa:auditar-frota`~~ **FEITA 03/11**: seis invariantes, FALHA × SEM PROVA, 16 testes, e **44 violações** na primeira corrida real | — | não | [frota §8](organizacao-da-frota.md) |
| 2 | ❌ ~~**Onda G** — `tjto-atendente.mjs` para o repositório~~ **CANCELADA 03/11, premissa falsa**: já está no git (`ce7da457`), md5 idêntico nas três cópias, e o `.sh` o recopia do repositório a cada religamento. Em lugar dela: triar os 26 rascunhos de `/app`, 2 deles **divergentes** do repo | — | não | [rebuild §2](rebuild-rpa-1.md) |
| 3 | ✅ ~~**Onda A** — resgatar os 2 perfis de `/tmp` para `/estado`~~ **FEITA 03/11**: 2,2 G + 588 M + 26 `.mjs` em `/estado/resgate-20261103/`, `Cookies` conferidos | — | não | [rebuild §3](rebuild-rpa-1.md) |
| 4 | **Consertar as 5 sessões caídas** | `eproc_tjsp/tjsc`, `pdpj*`, `jucemg`, `mte` | sim | [CatalogoSessoes](../../../app/Support/Rpa/CatalogoSessoes.php) |
| 5 | **Ondas D/E** — contêineres no compose; separar os que dividem perfil | reboot deixa de derrubar CCC e JUCEES | sim | [frota §6](organizacao-da-frota.md) |
| 6 | **Onda F** — rebuild do `rpa-1` | liga TJPA e TJRJ | sim | [runbook](rebuild-rpa-1.md) |
| 7 | **TJPA vira fonte vendável** | `Fonte` + preço + catálogo + `pronta()` | depois do rebuild | [TJPA §11](../../provedores/tjpa/certidoes.md) |
| 8 | **TJRJ, degraus 1 a 4** | acima | depois do rebuild | esta página |

**1, 2 e 3 estão resolvidos** (03/11, 2ª e 3ª partes): a onda C entregou o auditor, a A o resgate, e a G caiu por premissa falsa. O que resta todo depende de janela sua — consertar as 5 sessões caídas, as ondas D/E, o rebuild e, depois dele, TJPA e TJRJ.

🔴 **Correção de quem continuou:** o item 2 desta tabela estava errado. `tjto-atendente.mjs` nunca
esteve fora do git, e dizer o contrário dava urgência a uma tarefa inexistente enquanto escondia o
resíduo real — 26 rascunhos soltos em `/app`, dois com conteúdo divergente da versão versionada, e
`node /tmp/es-pa.mjs` rodando há 22 h com o arquivo já apagado do disco (perda consumada).

## 5. Pendências herdadas, que NÃO são desta sessão

Não foram tocadas de propósito; o Felipe pediu que ficassem.

- `EprocTjrjTest` — 2 asserções vermelhas, pedido explícito de não consertar. Hoje são 3, com
  `EprocTjacTjmsTjseTest`.
- `ExpandirPaginasJobTest.php:64` — aborta a execução conjunta da suíte (colisão de helper de
  outra sessão). Excluir das rodadas e relatar.
- `AdicionarAPastaTest.php` — idem.
- `PainelFontesPropriasTest` — **13 vermelhos**, de trabalho em curso de outra sessão.
- `tjba_pje_segundo_grau` — volta à prateleira no primeiro sucesso real; não forçar o breaker.

## 6. Armadilha de ambiente que vai te morder

🔴 **Toda vez que commitei um arquivo NOVO, o índice compartilhado apareceu em seguida com `D`
(deleção estagiada) para ele.** Os arquivos ficam intactos no disco, mas um `git commit` descuidado
de outra sessão apagaria código bom.

Contorno usado o tempo todo nesta sessão, e recomendado: commitar por **índice temporário**
(`GIT_INDEX_FILE` + `git read-tree HEAD` + `git hash-object -w` + `git update-index --cacheinfo`),
nunca `git commit -a`, e **nunca `git commit --only <paths>`** — este relê a working tree e, numa
árvore compartilhada, leva junto o que outra sessão deixou pela metade. Foi assim que 31 linhas do
`docs/backlog.md` se perderam e precisaram ser restauradas (`4cb04f3b`).

## 7. Mapa rápido do código novo

| Peça | Arquivo |
|---|---|
| Driver de hCaptcha (detecta forma, gira de graça, recorta, clica) | `docker/rpa/src/hcaptcha-canvas.js` |
| Robô do TJPA | `docker/rpa/src/tjpa/certidao.js` |
| Robô do TJRJ | `docker/rpa/src/tjrj/certidao.js` |
| Laço do captcha, compartilhado | `App\Services\Captcha\DesafioNaAba` |
| Classificadores | `TwoCaptcha::classificarGrade` · `::resolverCoordenadas` |
| Orquestração | `App\Services\Tjpa\TjpaCertidaoService` · `App\Services\Tjrj\TjrjCertidaoRpaService` |
| Porta de venda por sessão | `App\Services\Consultas\Saude\PortaDeVendaSessoes` |

Travas de ato, as duas **desligadas por padrão**: `RPA_TJPA_PERMITIR_EMISSAO` e
`RPA_TJRJ_PERMITIR_PROTOCOLO`.

Testes: `tests/Unit/Advocacia/TjpaCertidaoServiceTest.php` (8),
`tests/Unit/Advocacia/TjrjCertidaoRpaServiceTest.php` (6),
`tests/Feature/Saude/PortaDeVendaSessoesTest.php` (7).

## Log

- 2026-11-03 — Handoff criado a pedido, ao fim da sessão de captcha/TJPA/TJRJ/frota.
