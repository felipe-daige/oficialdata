---
status: indefinido
atualizado: 2026-09-03
owner: OficialData
tags: [handoff, monitoramento-processos, esaj, eproc, pje, trt, djen]
---

> **Leitura por tribunal (07/10/2026):** este documento preserva medições e decisões datadas. Retome pelo [índice por estado](../../provedores/tribunais/estados.md); fontes/config atuais estão nas fichas dos tribunais. Contagens e pendências antigas abaixo não são o catálogo vigente.

# Handoff — 2º grau do e-SAJ, TRF6 no eproc, e o mapa nacional

> ## ✅ RESOLVIDO em 2026-09-03 — este handoff está FECHADO
>
> O §4 apontava um blocker único ("precisa de IP residencial") e dizia que **os outros 23 TRTs não
> têm nada**. Os dois pontos caíram:
>
> | o que o §4 pedia | desfecho |
> |---|---|
> | credencial residencial do IPRoyal | achada e plugada (`RPA_PROXY_RESIDENCIAL_*`), **ligada** |
> | `/pjekz/` dos 24 TRTs devolve `403` | era WAF por **ASN**, não por país — residencial dá `200` |
> | os 23 TRTs sem cobertura | **22 tribunais × 2 graus = 44 fontes no ar**, provadas em produção |
> | eproc de TJMS/TJAL/TJRS | TJMS destravado; TJAL é login; TJRS é regra por `acao` |
>
> Leia daqui em diante só como HISTÓRICO. O estado vivo está em:
> [`proxy-residencial-e-os-24-trts.md`](proxy-residencial-e-os-24-trts.md) ·
> [`trocas-de-card-tjmg-tjsp.md`](trocas-de-card-tjmg-tjsp.md) ·
> [`mapa-sistemas-tribunais.md`](mapa-sistemas-tribunais.md)

> Sessão longa. Este doc retoma do zero sem reler nada.
> **Tudo abaixo está NO AR e testado**, salvo o que estiver marcado como não construído.
> **Nada foi commitado** — a árvore é compartilhada com outras sessões. Commitar por pathspec
> exato, nunca `git add -A`.

---

## 1. O que entrou no ar nesta sessão

### 1.1 e-SAJ 2º grau — 4 tribunais + 1 tribunal novo

| tribunal | caminho | processos num só CNPJ | classes |
|---|---|---|---|
| TJAM | `cposgcr` | **1.857** | Apelação Cível |
| TJMS | `cposg5` | **783** | Apelação, Agravo |
| TJAL | `cposg5` | **456** | Apelação, Agravo, Embargos |
| TJCE | `cposg5` | **431** | ⚠️ **Turma Recursal**, não Câmara |
| TJAC | `cposg5` | **10** | Apelação, Recurso Inominado |

**O veto anterior errava DUAS coisas:** o caminho (`cposg5`/`cposgcr`, não `cposg` — o SAJ6
renomeou) e o eixo (respondem por **documento**, não por número; a medição antiga usou números do
DJEN cujo permalink já apontava para PJe/eproc — teste circular).

🔴 **A inversão que importa:** `TjspEsajSegundoGrauFonte::aceitaBuscaPorDocumento()` é `false`, e
está certo — mas isso é medição **do TJSP**, não da família. Os portais SAJ6 indexam o 2º grau por
CPF/CNPJ. Isso não fecha só a lacuna de 2ª instância: **abre descoberta por documento em grau
recursal**, que não existia em lugar nenhum do produto.

**TJMS entrou como tribunal novo.** O veto dizia "`200` de 5,7 KB, página de indisponibilidade" —
eram os 5,7 KB do **shell Next.js do portal SAJ6**, servido para qualquer rota inexistente.
⚠️ O **1º grau do TJMS exige reCAPTCHA v3** (sitekey `6Ld7VI4aAAAAAFv5gK5ePhA9j1sXMdAjV3_WX4Gg`) e
nasce com **trava dupla**: fora de `fontes_publicas_liberadas` **e** `pronta()` exigindo
`ESAJ_TJMS_1G_CAPTCHA_PRONTO`. O solve não está plugado.

### 1.2 TRF6 saiu do acervo errado

A fonte `trf6_pje_processos` lê o sistema minoritário. Censo com números reais do DJEN:

```
VAZIO  6024237-62.2025.4.06.3800   nativo TRF6 (4.06)
VAZIO  6008977-72.2026.4.06.3811   nativo TRF6
VAZIO  6014218-14.2026.4.06.0000   nativo TRF6 (2º grau)
ACHOU  0007171-07.2005.4.01.3803   herdado do TRF1 (4.01)
ACHOU  0001739-35.2018.4.01.3808   herdado do TRF1
+ 3 inconclusivos (RETRY — 38% da amostra, e isso ninguém sabia)
```
**Zero exceção nas duas direções**, e o DJEN mostra **232 de 250** publicações saindo pelo eproc.

`trf6_eproc_processos` entrou e **vence o roteamento** (registrada ANTES da PJe no
`AppServiceProvider` — `fonteDoDestino()` devolve a primeira `pronta()`). A PJe fica atrás como
**queda estática**: se o eproc sair do ar, `pronta()` vira `false` e o roteador desce sozinho.

| | PJe (antes) | eproc (agora) |
|---|---|---|
| movimentações | 15 | **79 — trilha inteira, evento 1 ao 79** |
| ficha | sem juiz/valor | classe, assuntos com código CNJ, juiz, órgão |
| teor | ❌ | `acessar_documento_publico`, `200` **sem login**, 10 dos 79 |
| prazo | ❌ | **escrito no evento**: `Prazo de citação/intimação: 18/09/2026` |
| por CNPJ | sim | sim — **61 processos** medidos |

### 1.3 Números de roteamento

**13 tribunais · 20 pares tribunal+grau · busca por documento em 17.** Config cacheada nos 5
containers da imagem do app. App responde `200`.

---

## 2. 🔴 Decisões que custaram medição — não refazer

1. **O prefixo do app eproc MUDA por instalação:** `/eproc`, `/eproc1g`, `/eprocV2`,
   `/eproc_1g_prod`, `/eprocV2_prod_1grau`, `/consulta1g`. Testar só `/eproc` dá `404` em cinco
   tribunais que estão de pé. **O permalink do DJEN entrega o prefixo certo.**
2. **O muro de 10 eventos do eproc é do TJSP, não da família.** No TRF6 o link `&eventos=true` com
   o `hash` da ficha devolve a trilha inteira, sem login. Presumir teria entregue 1/3 do produto.
3. **O charset apaga 67 de 79 eventos sem erro nenhum.** A origem manda `iso-8859-1`; lido como
   UTF-8 o `preg_replace('/\s+/u')` do parser devolve `null` e todo evento acentuado vira string
   vazia. `EprocProvider::corpo()` converte antes de qualquer parse.
4. **`janela_movimentacoes` mentia.** O `FichaParser` rotula tudo `ultimos_10_eventos_publicos`.
   Com a trilha inteira isso faz a linha do tempo desenhar horizonte em processo completo. A
   convenção do produto é a **ausência** do campo; o provider apaga quando `menor === 1`.
5. **2Captcha, não CapSolver, no captcha do eproc.** Mesmo insumo: CapSolver devolveu `naa` para
   `Tnaa` e `4akj` para `4aKJ`; 2Captcha devolveu `tnaa` em 5,3 s.
6. **O eproc é case-insensitive** — `tnaa` foi aceito para `Tnaa`. É o que salva: nenhum solver
   acerta caixa. Se um eproc validar caixa, esta fonte para.
7. **Captcha errado devolve `200` com o formulário**, e a razão fica em
   `<textarea id="txaInfraValidacao">`. Sem ler isso, vira "processo não existe".
8. **No 2º grau um número CNJ pode ter mais de um recurso** — o `search.do` devolve relação em vez
   de ficha. Era `retry` (2 de 10 no TJAC). `abrirRelacao()` foi extraído e ligado.
9. **O teste do conjunto de campos é `grau_slug`, NUNCA o caminho.** Com `cposg5`, comparar com
   `'cposg'` vira `false` em silêncio e manda campos do 1º grau ao 2º.

---

## 3. Mapa nacional (censo por permalink do DJEN, 2026-09-02)

**O método vale mais que a tabela:** o campo `link` de cada registro do DJEN é o permalink da
origem. 250 registros por `siglaTribunal` dizem qual sistema o tribunal usa HOJE, sem chutar host.

```
eproc    10 estaduais + TRF2/TRF4/TRF6 + STM + TJMMG/TJMRS
PJe      15 estaduais + TRF1/TRF3/TRF5 + os 24 TRTs + TST + TSE + TJMSP
Projudi  TJGO · TJPR · TJBA · TJAM
e-SAJ    6 tribunais — FECHADO, todos no ar
```

Detalhe completo em [`mapa-sistemas-tribunais.md`](mapa-sistemas-tribunais.md).

🔴 **O e-SAJ está encolhendo:** TJSP publica **144 no `eproc1g` contra 95 no `esaj`**.
TJMS 173×68. TJAL 49×201. Só o TJSP tem segunda porta.

**8 hosts eproc com formulário público completo (CPF/CNPJ *e* OAB), medidos:**
TJAC 1g+2g · TJSC 1g · TJMG 1g · TJRJ 1g · TRF6 1g+2g · STM · TJMMG · TJMRS 1g+2g

---

## 4. O próximo passo, e o blocker único

### 4.1 Os 24 TRTs — o veto antigo tem o caminho errado

`docker/rpa/src/config.js` registra os TRTs como FORA: "`202`/`403`/`405` ou `200` com ~1,8 KB
(casca de SPA) em `pje.trtN.jus.br/consultaprocessual/`".

🔴 **Mas o permalink do DJEN mostra que o caminho é `/pjekz/`**, não `/consultaprocessual/`:

```
https://pje.trt2.jus.br/pjekz/visualizacao/26083100300185500000483325149?instancia=1
https://pje.trt1.jus.br/pjekz/validacao/...?instancia=1
https://pje.trt15.jus.br/pjekz/validacao/...?instancia=2
```
Uniforme em TRT1, TRT2, TRT3 e TRT15, e o `?instancia=1|2` diz que **os dois graus moram no mesmo
host**. É exatamente o padrão do `cposg5`: veto real, caminho deduzido.

⚠️ **`/pjekz/` responde `403` (919 bytes) do nosso proxy**, em todos os caminhos testados.

Hoje só o **TRT2** tem cobertura, pela fonte PAGA `trt_processos` (InfoSimples, R$ 1,00, só por
número, `aceitaBuscaPorDocumento() === false`). **Os outros 23 não têm nada.**

### 4.2 🔴 Um único blocker destrava quatro coisas

| destino | sintoma |
|---|---|
| TJAL · TJMS · TJRS (eproc) | `403` em tudo, inclusive `/`, `server: awselb/2.0` |
| os 24 TRTs (`/pjekz/`) | `403` de 919 bytes |

**Migrar o host para o Brasil NÃO resolve** — já temos saída BR e ela leva o mesmo `403`:

```
proxy BR   147.15.13.82    São Paulo   AS31898 Oracle Corporation   -> 403
direto     178.104.14.138  Nuremberg   AS24940 Hetzner Online       -> 403
```
O comum não é país: é **ASN de datacenter**, que as regras gerenciadas do AWS WAF cobrem. `403`
imediato, corpo genérico, sem desafio, não muda com User-Agent de navegador.

➡️ **Precisa de IP residencial.** O usuário tem conta IPRoyale, mas **não existe nenhuma
credencial dela em `.env`, `config/`, `docker/` ou `/root/.env`** — a palavra só aparece em log de
conversa. **Pedir a API key.** Plugar como chave SEPARADA (`RPA_PROXY_RESIDENCIAL_*`), não
substituindo a Oracle: residencial é cobrado por GB, e mandar todo o tráfego e-SAJ por lá queima
dinheiro. Um teste destrava os quatro alvos de uma vez.

---

## 5. Arquivos desta sessão

**Novos:**
`Providers/EprocProvider.php` · `Fontes/Advocacia/Trf6EprocProcessosFonte.php` ·
`Fontes/Advocacia/{Tjal,Tjce,Tjac,Tjam}EsajSegundoGrauFonte.php` ·
`Fontes/Advocacia/Tjms{Primeiro,Segundo}EsajGrauFonte` (nomes reais: `TjmsEsajPrimeiroGrauFonte.php`, `TjmsEsajSegundoGrauFonte.php`) ·
`tests/Unit/Advocacia/{EprocTrf6Test,EsajSegundoGrauSaj6Test}.php` ·
`tests/Fixtures/{Eproc,Esaj}/*.html` (HTML REAL, o do eproc em latin-1 de propósito) ·
`docs/produtos/monitoramento-processos/mapa-sistemas-tribunais.md`

**Modificados:**
`Providers/EsajProvider.php` (caderno por config, `grau_slug` no lugar do caminho,
`buscarPorDocumento` do 2º grau, `abrirRelacao()` extraído) · `EsajProcessosFonteBase` ·
`ProviderResolver` · `AppServiceProvider` · `ResultadoDetalhePresenter` (ORDEM + SIGLAS) ·
`config/consultas.php` (bloco `eproc` novo, `cadernos` por tribunal, portal TJMS) ·
`config/advocacia.php` (liberadas, escada das 7 chaves, grupo) ·
`tests/Unit/Advocacia/FontesSpPublicacaoTest.php`

---

## 6. Estado dos testes

**20 passando isolados** (11 do eproc + 9 do e-SAJ 2º grau).
⚠️ A suíte completa **não fecha agora**: outra sessão está reconstruindo o banco de teste
(`relation "migrations" does not exist`, `relation "fonte_precos" does not exist`). É colisão
entre sessões, não regressão — rodar isolado antes de investigar.

---

## 7. Aberto, e é consciente

1. **O card da vitrine do TRF6 aponta para o PJe.** O monitoramento já sai pelo eproc, mas a
   consulta avulsa do card nomeia `trf6_pje_processos`, que devolve `nao_encontrado` para processo
   nativo. Trocar o card é decisão de vitrine.
2. **2º grau do TRF6 não entrou.** `eproc2g.trf6.jus.br` responde com o formulário completo e está
   declarado na config, mas **nenhum processo foi consultado nele**. Portal que responde não é
   acervo medido.
3. **O teor do documento** abre `200` sem login, mas a página é invólucro de 46 caracteres úteis —
   vem mais um salto adiante, não medido. O `FichaParser` já colhe o `documento_url`.
4. **`www4.tjal.jus.br` é outro acervo.** 749 contra 568 do `www2` que usamos (2º grau: 477×456),
   estável, página 1 com intersecção ZERO. Não é superconjunto provado — medir a união antes.
5. **`cposgcr` do TJSP: 491 processos**, indexa por documento (o `cposg` não). É o Colégio
   Recursal. Precisa virar segunda porta do 2º grau — o router devolve UMA fonte por tribunal+grau.
6. **A spec do DJEN tem 3 correções medidas** já gravadas em
   [`djen-monitoramento-por-oab.md`](djen-monitoramento-por-oab.md): `texto` vem com HTML em 52 de
   100; prazo em dias aparece em ~1/3 das intimações e não 2/3; `data_disponibilizacao` **não** é o
   início do prazo (CPC 224 §2º). O calendário forense virou pré-requisito do F2.

---

## 8. Custo — o que mudou

`trf6_eproc_processos` é a **ÚNICA fonte processual de robô próprio que custa do nosso caixa**:
~R$ 0,015 de 2Captcha por chamada. Ficou na escada cheia igual à gêmea PJe — no Corporativo
(R$ 0,00) a margem é **negativa**. A decisão está escrita em `config/advocacia.php`: a alternativa
era cobrar mais caro para o cliente deixar de receber resposta errada.

Todas as outras fontes de robô próprio (e-SAJ, PJe, DataJud) seguem em **R$ 0,00**.
