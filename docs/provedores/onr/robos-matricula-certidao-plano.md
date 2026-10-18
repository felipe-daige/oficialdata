---
status: concluido
atualizado: 2026-10-13
owner: OficialData
tags: [provedor, onr, ridigital, rpa, plano]
---

# Robôs do RI Digital — plano F0 · F1 · F2a (conferência própria)

**Estado atual (10/10/2026):** visualização de matrícula implementada, homologada e ativa
em produção, incluindo pedido próprio. Contrato vigente no [README](README.md), provas e
custos no [ledger](smokes.md). O corpo abaixo conserva o plano original de leitura de
08/10; suas afirmações de protocolo fechado e etapas não marcadas não descrevem o runtime
atual da matrícula. Os snippets antigos abaixo são históricos; na certidão o contrato vigente
usa `riCertidaoListagem`/`riCertidaoDocumento`, `rpa_ridigital_certidao`,
`ri:certidao-conferir` e `ri_certidao_max_anexos`. O anexo é uma chave opaca `c=`,
obtida em lista → detalhe; download por fetch Node com redirect oficial, sem login automático.
Tasks 1–7 concluídas para a certidão: conferente ativo em `onr-n`, #85 comprovado sem gasto,
179 testes no build e 83 Laravel/302 asserts. Emissão própria fora deste corte. Consulte o README e ledger antes de executar os exemplos históricos.
**13/10/2026:** as correções da revisão final (painel com a cadência da direta, fallback por nome
só de dígitos, chave do anexo mascarada fora do provider) e a trava anti-recibo (`186c3de0`) estão
commitadas; nenhum pedido de inteiro teor entrou desde a ativação. Próximo corte, em plano novo:
F4 (pedido próprio da certidão), F2b (reconciliação e órfãos) e F5 (desligar a InfoSimples).

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Conferir e baixar a certidão de inteiro teor e a visualização de matrícula pelo NOSSO robô no RI Digital (conta PJ, nó `rpa-onr`), escolhendo o documento pela prova e nunca pela ordem da tela — o defeito do pedido #85 deixa de existir, inclusive para pedidos protocolados pela InfoSimples.

**Architecture:** Rotas de LEITURA no `rpa-onr` (listagem "Meus pedidos" com todos os anexos; download de um anexo por id para o volume `/dados`), um provider Laravel `rpa_ridigital` que orquestra listagem → anexos → prova, e duas fontes diretas (`registradores_*_direta`, `FonteCertidaoDireta`) que o `CaminhoDiretoResolver` usa como CONFERENTE via `pronta()`. O protocolo continua na InfoSimples até o plano F3/F4 (`protocoloPronto()` = `false`).

**Tech Stack:** Node 20 + puppeteer-core 23 na imagem delta do `rpa-onr` (testes `node:test`, rodam no build); PHP 8.3 / Laravel 12 (Pest no `oficialdata-app-test-1`); `pdftotext` (presente no nó e no app).

**Spec:** [`robos-matricula-certidao.md`](robos-matricula-certidao.md) — ler antes.

**Fora deste plano (e por quê):**
- **F2b — reconciliação pela listagem própria + varredura de órfãos.** A reconciliação casa por
  matrícula + cartório + data (`ReconciliacaoMatriculaOnr::casa`), e a grade de certidão colada do
  portal **não tem coluna de matrícula** (só Protocolo, Cartório, Tipo, Status, Download, Mensagem).
  Se a matrícula só aparece no "Detalhes", o desenho muda. Plano próprio, escrito com o que a Task 1
  medir.
- **F3/F4 — pedido próprio** e **F5 — desligar a InfoSimples**: plano seguinte, com os tempos medidos.

## Global Constraints

- Sem fallback automático para a InfoSimples (decisão de 2026-10-08).
- Contrato de venda inalterado: chaves `registradores_matricula`/`registradores_certidao`, preços, cartões, API, webhook.
- Este plano NÃO protocola: `protocoloPronto()` das diretas devolve `false`; o robô não ganha rota de pedido.
- Toda chamada ao robô aqui é LEITURA, R$ 0 (não gasta emolumento nem chamada paga).
- Prova da certidão: `~assinador-web\.onr\.org\.br/docs/([A-Z0-9]{4,6}(?:-[A-Z0-9]{4,6}){2,4})~i` (idêntica a `RegistradoresCertidaoFonte::REGEX_VALIDADOR`).
- Prova da visualização: `/SOLICITADO\s+POR\s*:/i` ou `/Visualiza[çc][ãa]o\s+disponibilizada\s+pelo\s+RI\s+Digital/i` sobre o texto do `pdftotext`.
- A ordem dos anexos na tela nunca decide nada.
- Rotas de leitura do RI ficam FORA do disjuntor do ONR (`RpaClient::ROTAS_ONR_FORA_DO_DISJUNTOR`) — falha delas não pode tirar a Pesquisa Prévia do ar.
- Nenhuma migration; nada de schema.
- Robô: só imagem DELTA do `rpa-onr` (`docker/rpa-onr/Dockerfile`); nunca `docker compose build rpa`, nunca recriar o `rpa-1`, nunca `docker cp` PARA caminho montado.
- Texto ao cliente: sem emoji, frase de gente.
- Commits: `git commit -o <caminhos> -m "..."` (sessões concorrentes dividem working tree E stage), mensagem terminando com a linha `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Anexos fora de ordem, ou um terceiro aparecendo depois** → a escolha é pela prova; testes na Task 2 (ordem invertida) e na Task 5 (certidão com id MENOR que o recibo).
2. **Sessão caída no meio** (a listagem manda para `Acesso.aspx`) → `SESSAO_EXPIRADA` → provider `retry` → `retryTecnico` no motor, nunca falha do pedido; teste na Task 5 e na Task 6.
3. **Protocolo que não aparece na listagem** (página padrão sem ele) → "em aberto", nunca terminal; testes na Task 2 e na Task 5.
4. **Download que devolve HTML** (sessão expira no clique) → não grava, não prova; teste de `ehPdf` na Task 3.
5. **Visualização "em aberto"** → hoje a `RegistradoresMatriculaFonte` não implementa `FonteEtapa2Processando`, e um `nao_encontrado` do provider faria o motor ESTORNAR. A direta da matrícula implementa a interface; teste na Task 8.

## Antes de começar — contexto operacional (ler inteiro)

- **A working tree É produção.** `app/ config/ database/ resources/ routes/` são montados nos containers; salvar já vale. Workers guardam código e config na memória: depois de mudar provider/serviço/fonte, reciclar (abaixo).
- **Testes PHP:** `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest <arquivo>'`. O banco de teste é dividido com outras sessões: deadlock no `RefreshDatabase` = rodar de novo, não é regressão. Pint: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pint <arquivos>'`.
- **Testes do robô** rodam no BUILD (`RUN node --test ...`). Para rodar antes do build, sobre a imagem em uso (o código dela fica em `/app/src`, e os módulos novos importam `../../erros.js` de lá):
  ```bash
  cd /var/www/html && docker run --rm \
    -v "$PWD/docker/rpa-onr/src/onr/ridigital:/app/src/onr/ridigital:ro" \
    -v "$PWD/docker/rpa-onr/testes:/app/testes:ro" \
    -w /app --entrypoint node felipedaige/oficialdata:rpa-20261008-onr-g-amd64 \
    --test testes/<arquivo>.test.js
  ```
  (troque a tag pela que estiver no `docker-compose.yml`, serviço `rpa-onr`).
- **Build e publicação do nó** (não toca o `rpa-1`):
  1. Conferir que a árvore bate com o que roda (docker cp DE container para `/tmp` é seguro; o contrário é proibido):
     ```bash
     rm -rf /tmp/rpa-onr-src && docker cp oficialdata-rpa-onr-1:/app/src /tmp/rpa-onr-src
     for f in config.js servidor.js onr/login.js onr/pnb.js; do diff -q /tmp/rpa-onr-src/$f docker/rpa-onr/src/$f; done
     ```
     Divergiu → PARAR: outra sessão publicou imagem nova; incorporar o que ela tem antes de buildar.
  2. `docker build -t felipedaige/oficialdata:rpa-$(date +%Y%m%d)-onr-<letra>-amd64 docker/rpa-onr` (letra seguinte à da tag em uso).
  3. Trocar a tag no `docker-compose.yml` (serviço `rpa-onr`) e `docker compose up -d rpa-onr`.
  4. A sessão PJ mora no volume `rpa_onr_estado` e sobrevive ao recreate. Conferir:
     `docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute='print_r(app(\App\Services\Rpa\RpaClient::class)->sessao());'`.
     Caída → o login é HUMANO (Web PKI com o e-CNPJ): pedir ao Felipe para logar no navegador e importar o cabeçalho `Cookie` direto no `rpa-onr` (`POST /onr/sessao/importar`; ver [pesquisa-previa-escala](pesquisa-previa-escala.md) § Retomar daqui). Não existe login automático da conta PJ.
- **Config em produção** (só quando a task mexe em `config/*.php`):
  ```bash
  for c in oficialdata-app-1 oficialdata-scheduler-1 oficialdata-worker-1 oficialdata-worker-2 oficialdata-worker-3; do docker exec -u www-data -e HOME=/tmp $c php artisan config:cache; done
  for w in oficialdata-worker-1 oficialdata-worker-2 oficialdata-worker-3; do docker top $w -eo pid,cmd | grep queue:work | head -1; done   # anotar PIDs
  docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan queue:restart
  # repetir o docker top: PID igual = não reciclou → docker restart oficialdata-worker-1 oficialdata-worker-2 oficialdata-worker-3
  ```
  Mudou só código PHP de serviço/provider/fonte (sem config)? Só o `queue:restart` + conferência de PIDs.
- **Pedido real para homologar:** #85, protocolo `P26100250427D` (1º RI de Dourados/MS), com DOIS anexos: `52444573` (recibo do cartório, sem validador) e `52444574` (a certidão, validador `86X33-P6XAX-ADGT5-VLF95`, sha256 `f4adb203edee6d9968a9c00d2320e4fcada9ddf0882b9c75086802f8c1374fb7`). Os PDFs baixados à mão estão em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/referencias/onr/pedido-85/` (fora do git).

## Mapa de arquivos

Robô (`docker/rpa-onr/`):

| Arquivo | Responsabilidade |
|---|---|
| `src/onr/ridigital/paginas.js` | URLs permitidas; "caiu no login" |
| `src/onr/ridigital/redigir.js` | mascarar CPF, CNPJ, e-mail e token antes de gravar |
| `src/onr/ridigital/tabelas.js` | `extrairTabelas()` — roda DENTRO da página |
| `src/onr/ridigital/espiar.js` | F0: grava HTML + tabelas redigidos |
| `src/onr/ridigital/listagem.js` | `normalizarListagem()`, `anexosDoPedido()` (puras) + `listar()` |
| `src/onr/ridigital/prova.js` | `provaDoTexto()`, `ehPdf()` (puras) + `textoDoPdf()` |
| `src/onr/ridigital/download.js` | `pastaDeDownload()` (copiada do CEAT) + `baixarAnexo()` |
| `src/servidor.js` | rotas `/onr/ridigital/espiar`, `/onr/{certidao,vm}/listagem`, `/onr/{certidao,vm}/documento` |
| `Dockerfile` | COPY dos novos + testes no build |
| `testes/ridigital-{base,listagem,prova}.test.js`, `testes/fixtures/` | testes puros + fixtures da F0 |

Laravel:

| Arquivo | Responsabilidade |
|---|---|
| `app/Services/Rpa/RpaClient.php` | `riEspiar()`, `riListagem()`, `riDocumento()`; rotas fora do disjuntor |
| `config/rpa.php` | `onr.ri_listagem_timeout`, `onr.ri_documento_timeout`, `onr.ri_max_anexos` |
| `app/Services/Consultas/Providers/RpaRiDigitalProvider.php` | provider `rpa_ridigital`: listagem → anexos → prova |
| `app/Services/Consultas/ProviderResolver.php`, `config/provedores.php` | registro e rótulo do provider |
| `app/Services/Consultas/Fontes/Advocacia/RegistradoresCertidaoDiretaFonte.php` | conferente da certidão |
| `app/Services/Consultas/Fontes/Advocacia/RegistradoresMatriculaDiretaFonte.php` | conferente da visualização |
| `app/Services/Consultas/Fontes/Advocacia/RegistradoresCertidaoFonte.php` | 1ª conferência curta quando a direta confere |
| `app/Providers/AppServiceProvider.php` | registro das fontes |
| `app/Services/Consultas/CaminhoDiretoResolver.php` | pares em `CAMINHOS_DIRETOS` |
| `config/consultas.php`, `config/advocacia.php` | rótulos/categorias das diretas; liberação (Tasks 7 e 8) |
| `app/Console/Commands/RiConferirCommand.php` | `ri:conferir` — diagnóstico R$ 0 |
| `tests/Feature/Advocacia/RiDigitalConferenciaTest.php` | RpaClient, provider, fontes, motor |

---

## Task 1 (F0): espiar as duas listagens e colher fixtures — R$ 0

**Files:**
- Create: `docker/rpa-onr/src/onr/ridigital/paginas.js`, `redigir.js`, `tabelas.js`, `espiar.js`
- Create: `docker/rpa-onr/testes/ridigital-base.test.js`, `docker/rpa-onr/testes/fixtures/.gitkeep`
- Modify: `docker/rpa-onr/src/servidor.js` (rota), `docker/rpa-onr/Dockerfile`, `docker-compose.yml` (tag)
- Modify: `app/Services/Rpa/RpaClient.php` (`riEspiar`, fora do disjuntor)
- Create: `tests/Feature/Advocacia/RiDigitalConferenciaTest.php`
- Modify: `docs/provedores/onr/robos-matricula-certidao.md` (§3.1, §4.5, §5.6 com o medido)

**Interfaces:**
- Produces (robô): `POST /onr/ridigital/espiar {servico: 'certidao'|'vm'}` → `{estado, servico, url_final, tabelas, linhas, html, json, duracao_ms}` (`html`/`json` relativos a `storage/`).
- Produces (robô, puras): `urlDaPagina(servico): string`, `caiuNoLogin(url): boolean`, `redigir(texto): string`, `extrairTabelas(): Array<{indice, id, contexto, linhas: [{celulas: [{texto, acoes: [{tag, texto, atributos}]}]}]}>`.
- Produces (Laravel): `RpaClient::riEspiar(string $servico): array`.

- [x] **Step 1: teste puro que falha**

`docker/rpa-onr/testes/ridigital-base.test.js`:
```js
import assert from 'node:assert/strict';
import test from 'node:test';

import { caiuNoLogin, urlDaPagina } from '../src/onr/ridigital/paginas.js';
import { redigir } from '../src/onr/ridigital/redigir.js';

test('só as duas listagens do RI Digital são navegáveis', () => {
  assert.equal(urlDaPagina('certidao'), 'https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx');
  assert.equal(urlDaPagina('vm'), 'https://ridigital.org.br/VisualizarMatricula/ListagemPedidosVM.aspx');
  assert.throws(() => urlDaPagina('../Admin'), /serviço desconhecido/);
});

test('tela de login no lugar da listagem é sessão caída', () => {
  assert.equal(caiuNoLogin('https://ridigital.org.br/Acesso.aspx?ReturnUrl=%2fCertidaoDigital'), true);
  assert.equal(caiuNoLogin('https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx'), false);
});

test('redige CPF, CNPJ e e-mail sem tocar protocolo, anexo e matrícula', () => {
  const t = redigir('CPF 015.400.228-38 CNPJ 52.345.463/0001-99 a@b.com.br P26100250427D S26100270024D_52444574 19.097');
  assert.doesNotMatch(t, /015\.400\.228-38|52\.345\.463\/0001-99|a@b\.com\.br/);
  assert.match(t, /P26100250427D/);
  assert.match(t, /52444574/);
  assert.match(t, /19\.097/);
});
```

- [x] **Step 2: rodar e ver falhar**

Rodar com o comando de "Testes do robô" (acima) para `testes/ridigital-base.test.js`.
Esperado: FAIL `ERR_MODULE_NOT_FOUND` em `paginas.js`.

- [x] **Step 3: implementar**

`docker/rpa-onr/src/onr/ridigital/paginas.js`:
```js
import { CODIGO, FalhaRpa } from '../../erros.js';

/**
 * As duas telas "Meus pedidos" do RI Digital que os robôs de matrícula e certidão leem. Nada além
 * delas é navegado por este módulo. docs/provedores/onr/robos-matricula-certidao.md
 */
export const PAGINAS = Object.freeze({
  vm: 'https://ridigital.org.br/VisualizarMatricula/ListagemPedidosVM.aspx',
  certidao: 'https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx',
});

export const urlDaPagina = (servico) => {
  const url = PAGINAS[servico];
  if (!url) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `serviço desconhecido: ${String(servico)}`);
  return url;
};

/** O portal manda para o login quando a sessão caiu — e devolve 200, então só a URL denuncia. */
export const caiuNoLogin = (url) => /\/(Acesso|LoginGeral)\.aspx/i.test(String(url ?? ''));
```

`docker/rpa-onr/src/onr/ridigital/redigir.js`:
```js
/**
 * Mascara dado pessoal antes de HTML ou JSON da listagem irem para disco ou fixture versionada.
 * Protocolo (`P26100250427D`), anexo (`52444574`) e matrícula (`19.097`) não casam com nenhum
 * padrão abaixo — são o que os testes precisam ler.
 */
export const redigir = (texto) =>
  String(texto ?? '')
    .replace(/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/g, '***.***.***-**')
    .replace(/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/g, '**.***.***/****-**')
    .replace(/[\w.+-]+@[\w-]+\.[\w.-]+/g, '***@***')
    .replace(/(accessTokenRIDigital=|eyJ)[\w.-]{20,}/g, '$1***');
```

`docker/rpa-onr/src/onr/ridigital/tabelas.js`:
```js
/**
 * Roda DENTRO da página (`page.evaluate(extrairTabelas)`): toda tabela, linha por linha, com o texto
 * e os atributos de cada link/botão. Genérico de propósito — quem dá sentido às colunas é o
 * `normalizarListagem()`, puro e testado sobre a fixture. Não pode referenciar nada de fora da função.
 */
export function extrairTabelas() {
  const limpo = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
  const texto = (el) => limpo(el?.innerText ?? el?.textContent);
  const ATRIBUTOS = ['href', 'onclick', 'id', 'name', 'title', 'value', 'target'];
  const acoes = (raiz) =>
    [...raiz.querySelectorAll('a, input, button')].map((el) => ({
      tag: el.tagName.toLowerCase(),
      texto: texto(el),
      atributos: Object.fromEntries(ATRIBUTOS.map((a) => [a, el.getAttribute(a)]).filter(([, v]) => v)),
    }));
  // O número do pedido ("Nº Pedido P26100250427D") fica FORA da grade, logo acima dela.
  const contexto = (tabela) => {
    const partes = [];
    for (let el = tabela.previousElementSibling, n = 0; el && n < 6; el = el.previousElementSibling, n += 1) {
      partes.unshift(texto(el));
    }
    return limpo(partes.join(' ')).slice(-400);
  };

  return [...document.querySelectorAll('table')].map((tabela, indice) => ({
    indice,
    id: tabela.id || null,
    contexto: contexto(tabela),
    linhas: [...tabela.rows].map((tr) => ({
      celulas: [...tr.cells].map((td) => ({ texto: texto(td), acoes: acoes(td) })),
    })),
  }));
}
```

`docker/rpa-onr/src/onr/ridigital/espiar.js`:
```js
import { mkdir, writeFile } from 'node:fs/promises';

import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin, urlDaPagina } from './paginas.js';
import { redigir } from './redigir.js';
import { extrairTabelas } from './tabelas.js';

const PASTA = 'app/private/rpa/ridigital/espiar';

/** F0: abre a listagem e guarda HTML + tabelas REDIGIDOS no volume `/dados` (= `storage/`). Não clica em nada. */
export const espiar = async (page, { servico }) => {
  const inicio = Date.now();
  await page.goto(urlDaPagina(servico), { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'a listagem do RI Digital mandou para o login');
  }

  const tabelas = await page.evaluate(extrairTabelas);
  const html = await page.content();
  const nome = `${new Date().toISOString().replace(/[:.]/g, '-')}-${servico}`;

  await mkdir(`/dados/${PASTA}`, { recursive: true });
  await writeFile(`/dados/${PASTA}/${nome}.html`, redigir(html));
  await writeFile(`/dados/${PASTA}/${nome}.json`, redigir(JSON.stringify(tabelas, null, 2)));

  return {
    estado: ESTADO.SUCESSO,
    servico,
    url_final: page.url(),
    tabelas: tabelas.length,
    linhas: tabelas.reduce((n, t) => n + t.linhas.length, 0),
    html: `${PASTA}/${nome}.html`,
    json: `${PASTA}/${nome}.json`,
    duracao_ms: Date.now() - inicio,
  };
};
```

- [x] **Step 4: rodar e ver passar** — mesmo comando. Esperado: 3 testes `ok`.

- [x] **Step 5: rota, Dockerfile e cliente Laravel (com teste)**

Em `docker/rpa-onr/src/servidor.js`, junto dos outros imports de `./onr/`:
```js
import { espiar as espiarRiDigital } from './onr/ridigital/espiar.js';
```
E, depois da rota `'POST /onr/sessao/manter'`:
```js
  // F0 dos robôs de matrícula/certidão (docs/provedores/onr/robos-matricula-certidao.md): LÊ a
  // listagem "Meus pedidos" e guarda HTML + tabelas REDIGIDOS no volume. Não pede, não paga.
  'POST /onr/ridigital/espiar': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'ri-espiar', () =>
      comPagina(async (page) => {
        await garantirSessao(page);
        return espiarRiDigital(page, { servico: String(corpo.servico ?? '') });
      }),
    );
  },
```

`docker/rpa-onr/Dockerfile` — trocar o bloco de COPY/RUN por:
```dockerfile
COPY src/config.js src/servidor.js /app/src/
COPY src/onr/login.js src/onr/pnb.js /app/src/onr/
COPY src/onr/ridigital/ /app/src/onr/ridigital/
COPY testes/pnb-resultado.test.js testes/ridigital-*.test.js /app/testes/
COPY testes/fixtures/ /app/testes/fixtures/

RUN node --check /app/src/servidor.js \
 && node --test /app/testes/pnb-resultado.test.js /app/testes/pnb.test.js /app/testes/ridigital-*.test.js
```
(e acrescentar `src/onr/ridigital/*` à lista de "Arquivos copiados" do cabeçalho do Dockerfile). Criar `docker/rpa-onr/testes/fixtures/.gitkeep` vazio.

Teste Laravel — `tests/Feature/Advocacia/RiDigitalConferenciaTest.php`:
```php
<?php

use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaDisponibilidade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/**
 * Robôs próprios do RI Digital — conferência (docs/provedores/onr/robos-matricula-certidao.md).
 * Pedido #85 (2026-10-08): o recibo do cartório saiu como certidão porque a revenda só baixa o
 * 1º anexo. Aqui a escolha é do documento que PROVA ser a certidão.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'rpa.token' => 'tok',
        'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'rpa.onr.conta' => 'pj-a1',
    ]);
});

it('espiar a listagem vai ao nó do ONR e não mexe no disjuntor da pesquisa prévia', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT'], 200)]);

    foreach (range(1, 3) as $_) {
        app(RpaClient::class)->riEspiar('certidao');
    }

    Http::assertSent(fn ($r) => $r->url() === 'http://rpa-onr:3000/onr/ridigital/espiar' && $r['servico'] === 'certidao');
    expect(app(RpaDisponibilidade::class)->disponivel())->toBeTrue();
});
```
Rodar: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Advocacia/RiDigitalConferenciaTest.php'` → FAIL (`riEspiar` não existe).

Em `app/Services/Rpa/RpaClient.php`:
```php
    private const ROTAS_ONR_FORA_DO_DISJUNTOR = [
        '/onr/pnb/resultado',
        '/onr/pnb/comprovante',
        // Robôs de matrícula/certidão: só LEEM pedido existente. Tela que mudou ali não diz nada
        // sobre o ONR aceitar Pesquisa Prévia — e o disjuntor dela é o que some com o card de todos.
        '/onr/ridigital/espiar',
        '/onr/certidao/listagem',
        '/onr/certidao/documento',
        '/onr/vm/listagem',
        '/onr/vm/documento',
    ];
```
E, junto dos métodos do ONR:
```php
    /**
     * F0 dos robôs de matrícula/certidão: o nó abre "Meus pedidos" e grava HTML + tabelas
     * REDIGIDOS em `storage/app/private/rpa/ridigital/espiar/`. Leitura, R$ 0.
     *
     * @return array<string, mixed>
     */
    public function riEspiar(string $servico): array
    {
        return $this->chamar('post', '/onr/ridigital/espiar', ['servico' => $servico], 90);
    }
```
Rodar o teste → PASS. Pint no `RpaClient.php` e no teste.

- [x] **Step 6: publicar o nó** — seguir "Build e publicação do nó" (letra seguinte, hoje `h`). Conferir a sessão.

- [x] **Step 7: colher e registrar (R$ 0)**

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute='$c=app(\App\Services\Rpa\RpaClient::class); print_r($c->riEspiar("certidao")); print_r($c->riEspiar("vm"));'
```
Para cada `json` devolvido:
```bash
docker exec oficialdata-app-1 cat storage/<json-certidao> > docker/rpa-onr/testes/fixtures/ridigital-certidao-listagem.json
docker exec oficialdata-app-1 cat storage/<json-vm> > docker/rpa-onr/testes/fixtures/ridigital-vm-listagem.json
```
Abrir as duas fixtures e **conferir à mão** que não sobrou nome de pessoa física, CPF ou e-mail (a redação cobre CPF/CNPJ/e-mail; nome de pessoa, se houver, trocar por `FULANO`). Registrar na spec, com data:
- §5.6 / §5.1: `duracao_ms` de cada espiada.
- §4.5: todos os textos distintos da coluna Status das duas grades.
- §3.1: onde o id do anexo aparece nos atributos do link de Download (ex.: `href`, `onclick`), e se a página padrão mostra só pedidos recentes ou tem filtro/paginação.
- Para o plano F2b: se a grade (ou o "Detalhes") traz matrícula e data por pedido.

- [x] **Step 8: commit**
```bash
git commit -o docker/rpa-onr/src/onr/ridigital docker/rpa-onr/src/servidor.js docker/rpa-onr/Dockerfile \
  docker/rpa-onr/testes docker-compose.yml app/Services/Rpa/RpaClient.php \
  tests/Feature/Advocacia/RiDigitalConferenciaTest.php docs/provedores/onr/robos-matricula-certidao.md \
  -m "feat(onr): F0 dos robôs do RI Digital — espiar listagens e fixtures

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```
(`git commit -o` com arquivo novo exige `git add` dele antes — `git add` só dos caminhos acima.)

---

## Task 2 (F1): listagem da certidão — todos os anexos, por pedido

**Files:**
- Create: `docker/rpa-onr/src/onr/ridigital/listagem.js`
- Create: `docker/rpa-onr/testes/ridigital-listagem.test.js`
- Modify: `docker/rpa-onr/src/servidor.js` (rota `/onr/certidao/listagem`)

**Interfaces:**
- Consumes: `extrairTabelas()`, `urlDaPagina()`, `caiuNoLogin()` (Task 1); fixture `ridigital-certidao-listagem.json`.
- Produces (puras): `normalizarListagem(servico, tabelas): Array<{numero_pedido: string|null, itens: Array<{protocolo, cartorio, tipo, status_origem, mensagem, anexo_id: string|null, anexo_ids_candidatos: string[]}>}>`; `anexosDoPedido(pedidos, numeroPedido): string[]` (ordenado, sem repetição).
- Produces (robô): `POST /onr/certidao/listagem {protocolo?}` → `{estado: 'SUCESSO'|'VAZIO', servico, pedidos, duracao_ms}`.

- [x] **Step 1: teste que falha**

`docker/rpa-onr/testes/ridigital-listagem.test.js`:
```js
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

import { anexosDoPedido, normalizarListagem } from '../src/onr/ridigital/listagem.js';

const fixture = (nome) => JSON.parse(readFileSync(new URL(`./fixtures/${nome}`, import.meta.url), 'utf8'));
const certidao = fixture('ridigital-certidao-listagem.json');

test('a listagem da certidão traz os DOIS anexos do pedido #85', () => {
  const pedidos = normalizarListagem('certidao', certidao);
  const p = pedidos.find((x) => x.numero_pedido === 'P26100250427D');
  assert.ok(p, 'o pedido P26100250427D precisa estar na fixture colhida na Task 1');
  assert.deepEqual(anexosDoPedido(pedidos, 'P26100250427D'), ['52444573', '52444574']);
  for (const item of p.itens) {
    assert.equal(item.protocolo, 'S26100270024D');
    assert.match(item.cartorio, /DOURADOS/);
    assert.equal(item.status_origem, 'Respondido');
  }
});

test('a ordem da tela não muda os anexos do pedido', () => {
  const invertida = structuredClone(certidao).map((t) => ({ ...t, linhas: [t.linhas[0], ...t.linhas.slice(1).reverse()] }));
  assert.deepEqual(anexosDoPedido(normalizarListagem('certidao', invertida), 'P26100250427D'), ['52444573', '52444574']);
});

test('tabela que não é a grade de pedidos é ignorada', () => {
  const menu = [{ indice: 0, id: null, contexto: '', linhas: [{ celulas: [{ texto: 'Menu', acoes: [] }] }] }];
  assert.deepEqual(normalizarListagem('certidao', menu), []);
});

test('pedido que não está na listagem não tem anexos (vira "em aberto", nunca falha)', () => {
  assert.deepEqual(anexosDoPedido(normalizarListagem('certidao', certidao), 'P00000000000X'), []);
});
```
Se o #85 não estiver na fixture (a página padrão pode mostrar só pedidos recentes), trocar os valores esperados pelos do pedido de certidão mais recente da fixture, conferidos no portal.

- [x] **Step 2: rodar e ver falhar** — esperado `ERR_MODULE_NOT_FOUND` em `listagem.js`.

- [x] **Step 3: implementar**

`docker/rpa-onr/src/onr/ridigital/listagem.js`:
```js
import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin, urlDaPagina } from './paginas.js';
import { extrairTabelas } from './tabelas.js';

const limpo = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
const chaveDe = (s) => limpo(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

/**
 * Rótulos das colunas, sem acento e minúsculos. Certidão: colados do portal em 2026-10-08
 * (pedido #85): Detalhes · Protocolo · Cartório · Tipo de Pesquisa · Status · Visualizar ·
 * Download · Mensagem. A visualização entra na Task 8, com os rótulos da fixture dela.
 */
export const CABECALHOS = {
  certidao: {
    protocolo: 'protocolo',
    cartorio: 'cartorio',
    tipo: 'tipo de pesquisa',
    status: 'status',
    download: 'download',
    mensagem: 'mensagem',
  },
};

const NUMERO_PEDIDO = /N\s*[º°o.]*\s*Pedido\s*:?\s*([A-Z]{1,2}\d{6,}[A-Z]?)/i;

/** Uma linha da grade = um anexo. O id dele está nos atributos da ação da coluna Download. */
export const normalizarListagem = (servico, tabelas) => {
  const rotulos = CABECALHOS[servico];
  if (!rotulos) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `serviço sem cabeçalhos: ${String(servico)}`);

  const pedidos = new Map();
  for (const tabela of tabelas ?? []) {
    const [cabecalho, ...dados] = tabela.linhas ?? [];
    if (!cabecalho) continue;

    const nomes = cabecalho.celulas.map((c) => chaveDe(c.texto));
    const col = Object.fromEntries(Object.entries(rotulos).map(([campo, rotulo]) => [campo, nomes.indexOf(rotulo)]));
    if (col.protocolo < 0 || col.download < 0) continue;

    const numero = (limpo(tabela.contexto).match(NUMERO_PEDIDO) ?? [])[1] ?? null;
    const pedido = pedidos.get(numero) ?? { numero_pedido: numero, itens: [] };

    for (const { celulas: c = [] } of dados) {
      if (c.length < nomes.length) continue;
      const ids = [
        ...new Set((c[col.download]?.acoes ?? []).flatMap((a) => Object.values(a.atributos ?? {}).join(' ').match(/\d{7,}/g) ?? [])),
      ];
      const campo = (k) => (col[k] >= 0 ? limpo(c[col[k]]?.texto) || null : null);
      pedido.itens.push({
        protocolo: campo('protocolo'),
        cartorio: campo('cartorio'),
        tipo: campo('tipo'),
        status_origem: campo('status'),
        mensagem: campo('mensagem'),
        anexo_id: ids.length === 1 ? ids[0] : null,
        anexo_ids_candidatos: ids,
      });
    }
    pedidos.set(numero, pedido);
  }

  return [...pedidos.values()].filter((p) => p.itens.length > 0);
};

/** Ids dos anexos de UM pedido, ordenados e sem repetição — a ordem da tela não significa nada. */
export const anexosDoPedido = (pedidos, numeroPedido) => {
  const p = (pedidos ?? []).find((x) => x.numero_pedido === numeroPedido);
  return p ? [...new Set(p.itens.map((i) => i.anexo_id).filter(Boolean))].sort() : [];
};

export const listar = async (page, { servico, protocolo }) => {
  const inicio = Date.now();
  await page.goto(urlDaPagina(servico), { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) {
    throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'a listagem do RI Digital mandou para o login');
  }

  const todos = normalizarListagem(servico, await page.evaluate(extrairTabelas));
  const pedidos = protocolo ? todos.filter((p) => p.numero_pedido === protocolo) : todos;

  return { estado: pedidos.length ? ESTADO.SUCESSO : ESTADO.VAZIO, servico, pedidos, duracao_ms: Date.now() - inicio };
};
```
Se a fixture mostrar mais de um número de 7+ dígitos nos atributos do Download (ex.: id do pedido E do anexo), `anexo_id` sai `null` e o teste do #85 falha: ajustar a extração para o atributo/forma registrada na Task 1 — o teste é que não muda.

- [x] **Step 4: rodar e ver passar** — 4 testes `ok`.

- [x] **Step 5: rota** em `docker/rpa-onr/src/servidor.js`:
```js
import { listar as listarRiDigital } from './onr/ridigital/listagem.js';
```
```js
  'POST /onr/certidao/listagem': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'ri-listagem', () =>
      comPagina(async (page) => {
        await garantirSessao(page);
        return listarRiDigital(page, { servico: 'certidao', protocolo: String(corpo.protocolo ?? '').trim() || null });
      }),
    );
  },
```

- [x] **Step 6: commit** (`git add` + `git commit -o` de `docker/rpa-onr/src/onr/ridigital/listagem.js docker/rpa-onr/testes/ridigital-listagem.test.js docker/rpa-onr/src/servidor.js`, mensagem `feat(onr): listagem da certidão com todos os anexos`).

---

## Task 3 (F1): documento por anexo + prova no nó

**Files:**
- Create: `docker/rpa-onr/src/onr/ridigital/prova.js`, `docker/rpa-onr/src/onr/ridigital/download.js`
- Create: `docker/rpa-onr/testes/ridigital-prova.test.js`
- Modify: `docker/rpa-onr/src/servidor.js` (rota `/onr/certidao/documento`)

**Interfaces:**
- Produces (puras): `provaDoTexto(servico, texto): {achado: boolean, tipo: 'validador_onr'|'carimbo_visualizacao'|'recibo_cartorio'|'print_portal'|'desconhecido', codigo: string|null}`; `ehPdf(bytes): boolean`.
- Produces (robô): `POST /onr/certidao/documento {protocolo, anexo_id}` → `{estado, servico, protocolo, anexo_id, arquivo, bytes, sha256, prova, duracao_ms}` com `arquivo` relativo ao disco `local` do Laravel (`storage/app/private`): `rpa/ridigital/{servico}/{protocolo}/{anexo_id}.pdf`. Anexo fora da listagem → `{estado: 'VAZIO'}`.

- [x] **Step 1: teste que falha**

`docker/rpa-onr/testes/ridigital-prova.test.js` (textos reais, redigidos, dos PDFs do #85 e das visualizações já entregues):
```js
import assert from 'node:assert/strict';
import test from 'node:test';

import { ehPdf, provaDoTexto } from '../src/onr/ridigital/prova.js';

const CERTIDAO = 'Valide aqui\nValide este documento clicando no link a seguir: https://assinador-web.onr.org.br/docs/86X33-P6XAX-ADGT5-VLF95\neste documento';
const RECIBO = '1º Registro de Imóveis de Dourados\nVisite nosso site\nPedido de Certidão\nVerifique a situação do seu pedido';
const VM_INFOSIMPLES = 'SOLICITADO POR: F. LTDA - CPF/CNPJ: ***.129.700-** DATA: 30/09/2026 11:30:56';
const VM_PORTAL = 'Visualização disponibilizada pelo RI Digital (ridigital.org.br)-Visualizado em:21/08/2026 22:21:49';
const PRINT_PORTAL = 'Visualização de Matrícula Serviços VISUALIZAR PEDIDOS Cartórios e Valores MANUAL Ajuda';

test('certidão prova pelo link do validador do ONR', () => {
  assert.deepEqual(provaDoTexto('certidao', CERTIDAO), { achado: true, tipo: 'validador_onr', codigo: '86X33-P6XAX-ADGT5-VLF95' });
});

test('o recibo do cartório não prova certidão (pedido #85)', () => {
  assert.deepEqual(provaDoTexto('certidao', RECIBO), { achado: false, tipo: 'recibo_cartorio', codigo: null });
});

test('visualização prova pelo carimbo, nas duas formas medidas', () => {
  assert.equal(provaDoTexto('vm', VM_INFOSIMPLES).achado, true);
  assert.equal(provaDoTexto('vm', VM_PORTAL).achado, true);
  assert.equal(provaDoTexto('vm', VM_PORTAL).tipo, 'carimbo_visualizacao');
});

test('print da tela do portal não prova visualização (lote #774)', () => {
  assert.deepEqual(provaDoTexto('vm', PRINT_PORTAL), { achado: false, tipo: 'print_portal', codigo: null });
});

test('texto vazio não prova nada', () => {
  assert.deepEqual(provaDoTexto('certidao', ''), { achado: false, tipo: 'desconhecido', codigo: null });
});

test('só PDF de verdade passa — HTML de sessão caída no lugar do arquivo não', () => {
  assert.equal(ehPdf(Buffer.from('%PDF-1.4 x')), true);
  assert.equal(ehPdf(Buffer.from('<!DOCTYPE html><html>login</html>')), false);
  assert.equal(ehPdf(null), false);
});
```

- [x] **Step 2: rodar e ver falhar** — `ERR_MODULE_NOT_FOUND` em `prova.js`.

- [x] **Step 3: implementar**

`docker/rpa-onr/src/onr/ridigital/prova.js`:
```js
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';

const exec = promisify(execFile);

/** Igual a `RegistradoresCertidaoFonte::REGEX_VALIDADOR` — mudou lá, muda aqui. */
export const VALIDADOR_ONR = /assinador-web\.onr\.org\.br\/docs\/([A-Z0-9]{4,6}(?:-[A-Z0-9]{4,6}){2,4})/i;

const CARIMBOS_VM = [/SOLICITADO\s+POR\s*:/i, /Visualiza[çc][ãa]o\s+disponibilizada\s+pelo\s+RI\s+Digital/i];

/** Papéis que já vimos no lugar do documento: dizem POR QUE não é, para o aviso à equipe. */
const PROVISORIOS = [
  { tipo: 'recibo_cartorio', re: /Pedido\s+de\s+Certid[ãa]o/i },
  { tipo: 'print_portal', re: /VISUALIZAR\s+PEDIDOS/i },
];

export const provaDoTexto = (servico, texto) => {
  const t = String(texto ?? '');
  if (servico === 'certidao') {
    const m = t.match(VALIDADOR_ONR);
    if (m) return { achado: true, tipo: 'validador_onr', codigo: m[1].toUpperCase() };
  }
  if (servico === 'vm' && CARIMBOS_VM.some((re) => re.test(t))) {
    return { achado: true, tipo: 'carimbo_visualizacao', codigo: null };
  }
  const provisorio = PROVISORIOS.find((p) => p.re.test(t));
  return { achado: false, tipo: provisorio ? provisorio.tipo : 'desconhecido', codigo: null };
};

export const ehPdf = (bytes) => Buffer.isBuffer(bytes) && bytes.subarray(0, 4).toString('latin1') === '%PDF';

/** Texto LEGÍVEL do PDF (o carimbo da visualização só sai assim). Falha vira '' — e '' não prova nada. */
export const textoDoPdf = async (caminho) => {
  try {
    const { stdout } = await exec('pdftotext', ['-q', caminho, '-'], { timeout: 20000, maxBuffer: 20 * 1024 * 1024 });
    return stdout;
  } catch {
    return '';
  }
};
```

`docker/rpa-onr/src/onr/ridigital/download.js`:
```js
import { createHash } from 'node:crypto';
import { mkdtempSync, readdirSync, readFileSync, rmSync } from 'node:fs';
import { mkdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin, urlDaPagina } from './paginas.js';
import { ehPdf, provaDoTexto, textoDoPdf } from './prova.js';

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

/**
 * Copiada de `docker/rpa/src/ceat/comum.js` — o `rpa-onr` é imagem DELTA sobre outra base, e o
 * `ceat/comum.js` dela não é garantido igual ao da árvore.
 */
export const pastaDeDownload = async (page) => {
  const pasta = mkdtempSync('/tmp/ri-dl-');
  const cdp = await page.createCDPSession();
  await cdp.send('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: pasta }).catch(() => {});
  const vistos = new Set();

  const esperarNovo = async (ms) => {
    const limite = Date.now() + ms;
    while (Date.now() < limite) {
      const pdf = readdirSync(pasta).find((n) => /\.pdf$/i.test(n) && !vistos.has(n));
      if (pdf) {
        await dormir(500);
        const b = readFileSync(join(pasta, pdf));
        if (ehPdf(b)) { vistos.add(pdf); return b; }
      }
      await dormir(500);
    }
    return null;
  };

  return { esperarNovo, limpar: () => { try { rmSync(pasta, { recursive: true, force: true }); } catch { /* /tmp */ } } };
};

/** O link/botão de download cujo atributo carrega o id do anexo. Null = anexo não está na tela. */
const acaoDoAnexo = async (page, anexoId) => {
  for (const h of await page.$$('a, input[type="image"], input[type="submit"], input[type="button"], button')) {
    const atributos = await h.evaluate((el) =>
      ['href', 'onclick', 'id', 'name', 'value', 'title'].map((a) => el.getAttribute(a) ?? '').join(' '),
    );
    if (atributos.includes(anexoId)) return h;
  }
  return null;
};

export const baixarAnexo = async (page, { servico, protocolo, anexoId }) => {
  if (!/^\d{7,}$/.test(String(anexoId ?? ''))) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'anexo_id inválido');
  if (!/^[A-Z0-9]{6,20}$/i.test(String(protocolo ?? ''))) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'protocolo inválido');

  const inicio = Date.now();
  await page.goto(urlDaPagina(servico), { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'a listagem do RI Digital mandou para o login');

  const pasta = await pastaDeDownload(page);
  try {
    const acao = await acaoDoAnexo(page, String(anexoId));
    if (!acao) return { estado: ESTADO.VAZIO, servico, protocolo, anexo_id: anexoId, motivo: 'anexo fora da listagem' };

    await acao.click();
    const bytes = await pasta.esperarNovo(60000);
    if (!bytes) throw new FalhaRpa(CODIGO.TIMEOUT, 'o download do anexo não terminou em 60 s');

    const arquivo = `rpa/ridigital/${servico}/${protocolo}/${anexoId}.pdf`;
    const absoluto = `/dados/app/private/${arquivo}`;
    await mkdir(absoluto.slice(0, absoluto.lastIndexOf('/')), { recursive: true });
    await writeFile(absoluto, bytes);

    return {
      estado: ESTADO.SUCESSO,
      servico,
      protocolo,
      anexo_id: String(anexoId),
      arquivo,
      bytes: bytes.length,
      sha256: createHash('sha256').update(bytes).digest('hex'),
      prova: provaDoTexto(servico, await textoDoPdf(absoluto)),
      duracao_ms: Date.now() - inicio,
    };
  } finally {
    pasta.limpar();
  }
};
```
Se a Task 1 tiver mostrado que o Download abre o PDF numa ABA (sem evento de download), trocar o par `acao.click()`/`esperarNovo` por: esperar o alvo novo (`page.browser().waitForTarget((t) => t.opener() === page.target())`), ler a URL dele e baixar os bytes DENTRO da página (`page.evaluate(async (u) => [...new Uint8Array(await (await fetch(u)).arrayBuffer())], url)` → `Buffer.from(...)`), mantendo o `ehPdf`.

- [x] **Step 4: rodar e ver passar** — 6 testes `ok`.

- [x] **Step 5: rota**:
```js
import { baixarAnexo } from './onr/ridigital/download.js';
```
```js
  'POST /onr/certidao/documento': async (corpo) => {
    const conta = contaOnr();
    return emFila(conta, 'ri-documento', () =>
      comPagina(async (page) => {
        await garantirSessao(page);
        return baixarAnexo(page, { servico: 'certidao', protocolo: String(corpo.protocolo ?? ''), anexoId: String(corpo.anexo_id ?? '') });
      }),
    );
  },
```

- [x] **Step 6: commit** (`prova.js`, `download.js`, `ridigital-prova.test.js`, `servidor.js`; mensagem `feat(onr): download de anexo por id com prova no nó`).

---

## Task 4 (F1): cliente Laravel + publicar o nó + provar no #85 — R$ 0

**Files:**
- Modify: `app/Services/Rpa/RpaClient.php`, `config/rpa.php`
- Modify: `tests/Feature/Advocacia/RiDigitalConferenciaTest.php`
- Modify: `docker-compose.yml` (tag), `docs/provedores/onr/smokes.md`, `docs/provedores/onr/robos-matricula-certidao.md`

**Interfaces:**
- Produces: `RpaClient::riListagem(string $servico, ?string $protocolo = null): array`, `RpaClient::riDocumento(string $servico, string $protocolo, string $anexoId): array` — mesmos campos das rotas, normalizados pelo `chamar()` (`estado` SUCESSO/VAZIO/FALHA, `codigo` na falha).

- [x] **Step 1: testes que falham** (acrescentar ao arquivo da Task 1):
```php
it('a listagem e o documento vão ao nó do ONR com protocolo e anexo', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO', 'pedidos' => []], 200)]);

    $c = app(RpaClient::class);
    $c->riListagem('certidao', 'P26100250427D');
    $c->riDocumento('certidao', 'P26100250427D', '52444574');

    Http::assertSent(fn ($r) => $r->url() === 'http://rpa-onr:3000/onr/certidao/listagem' && $r['protocolo'] === 'P26100250427D');
    Http::assertSent(fn ($r) => $r->url() === 'http://rpa-onr:3000/onr/certidao/documento' && $r['anexo_id'] === '52444574');
});

it('falha na listagem ou no documento não abre o disjuntor da pesquisa prévia', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'SELETOR_AUSENTE'], 200)]);

    foreach (range(1, 3) as $_) {
        app(RpaClient::class)->riListagem('certidao', 'P26100250427D');
        app(RpaClient::class)->riDocumento('certidao', 'P26100250427D', '52444574');
    }

    expect(app(RpaDisponibilidade::class)->disponivel())->toBeTrue();
});
```
Rodar → FAIL (métodos não existem).

- [x] **Step 2: implementar.** Em `config/rpa.php`, dentro de `'onr' => [`:
```php
        // Robôs de matrícula/certidão (docs/provedores/onr/robos-matricula-certidao.md). Leitura:
        // listagem abre "Meus pedidos"; documento lista + baixa UM anexo. Job (600 s do worker) >
        // listagem + ri_max_anexos × documento — recalibrar com a duração medida na Task 4.
        'ri_listagem_timeout' => (int) env('RPA_ONR_RI_LISTAGEM_TIMEOUT', 90),
        'ri_documento_timeout' => (int) env('RPA_ONR_RI_DOCUMENTO_TIMEOUT', 150),
        'ri_max_anexos' => (int) env('RPA_ONR_RI_MAX_ANEXOS', 3),
```
Em `app/Services/Rpa/RpaClient.php`:
```php
    /**
     * "Meus pedidos" do RI Digital (`certidao` ou `vm`) pela conta do nó `rpa-onr`, com TODOS os
     * anexos de cada pedido. Leitura: não protocola, não gasta.
     *
     * @return array<string, mixed>
     */
    public function riListagem(string $servico, ?string $protocolo = null): array
    {
        return $this->chamar('post', "/onr/{$servico}/listagem", array_filter(['protocolo' => $protocolo]),
            (int) config('rpa.onr.ri_listagem_timeout', 90));
    }

    /**
     * Baixa UM anexo pelo id para o volume compartilhado e diz se ele PROVA ser o documento.
     * `arquivo` volta relativo ao disco `local`. Leitura: não gasta.
     *
     * @return array<string, mixed>
     */
    public function riDocumento(string $servico, string $protocolo, string $anexoId): array
    {
        return $this->chamar('post', "/onr/{$servico}/documento", ['protocolo' => $protocolo, 'anexo_id' => $anexoId],
            (int) config('rpa.onr.ri_documento_timeout', 150));
    }
```
Rodar → PASS. Pint.

- [x] **Step 3: publicar o nó** (Tasks 2–3 dentro da imagem; o build roda os testes do robô). Seguir "Build e publicação do nó"; conferir a sessão.

- [x] **Step 4: provar no #85, ao vivo**
```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute='
$c=app(\App\Services\Rpa\RpaClient::class);
print_r($c->riListagem("certidao","P26100250427D"));
foreach (["52444573","52444574"] as $a) print_r($c->riDocumento("certidao","P26100250427D",$a));'
docker exec oficialdata-app-1 sha256sum storage/app/private/rpa/ridigital/certidao/P26100250427D/52444574.pdf
```
Esperado: listagem com os dois anexos; `52444573` com `prova.achado = false`, `tipo = recibo_cartorio`; `52444574` com `prova.achado = true`, `codigo = 86X33-P6XAX-ADGT5-VLF95`; sha256 `f4adb203edee6d9968a9c00d2320e4fcada9ddf0882b9c75086802f8c1374fb7` (o mesmo do PDF baixado à mão).
Divergiu → parar e entender antes de seguir (é a prova de que o robô entrega O documento).

- [x] **Step 5: registrar** — em `docs/provedores/onr/smokes.md` (append): data, protocolo, as 3 chamadas, `duracao_ms` de cada, sha256 conferido, R$ 0. Na spec §5.1/§5.6: duração medida de listagem e documento. Se `listagem + 3 × documento` passar de ~450 s, baixar `RPA_ONR_RI_MAX_ANEXOS` ou os timeouts e anotar.

- [x] **Step 6: commit** (`RpaClient.php`, `config/rpa.php`, o teste, `docker-compose.yml`, `smokes.md`, a spec; mensagem `feat(onr): cliente da listagem/documento do RI Digital + prova no #85`).

---

## Task 5 (F1): provider `rpa_ridigital`

**Files:**
- Create: `app/Services/Consultas/Providers/RpaRiDigitalProvider.php`
- Modify: `app/Services/Consultas/ProviderResolver.php`, `config/provedores.php`
- Modify: `tests/Feature/Advocacia/RiDigitalConferenciaTest.php`

**Interfaces:**
- Consumes: `RpaClient::riListagem()`, `RpaClient::riDocumento()` (Task 4).
- Produces: `RpaRiDigitalProvider` (`nome() = 'rpa_ridigital'`), constantes `SLUG_CONFERIR_CERTIDAO = 'ri/certidao/conferir'`, `SLUG_CONFERIR_VM = 'ri/vm/conferir'`, `EM_ABERTO = 'RI_EM_ABERTO'`. `consultar($slug, ['protocolo' => …])` devolve:
  - `sucesso` com `raw['data'][0] = ['arquivo', 'anexo_id', 'sha256', 'prova', 'anexos' => [['anexo_id','prova']...], 'numero_pedido']`;
  - `nao_encontrado` com `raw['errors'][0]` começando por `RI_EM_ABERTO`;
  - `retry` (falha do robô/sessão/tela); `fatal` (slug ou protocolo inválido).
  - Certidão sem anexo que prove → `sucesso` com o anexo de MAIOR id (o motor retém e avisa — `FonteExigeCodigoNoPdf`). Visualização sem anexo que prove → `nao_encontrado` (a matrícula não tem a trava do motor).

- [x] **Step 1: testes que falham** (acrescentar ao arquivo; os `use` vão para o TOPO dele, junto dos da Task 1; helper com nome único):
```php
use App\Services\Consultas\Providers\RpaRiDigitalProvider;

/** O nó fake: listagem com os anexos dados; documento devolve a prova de cada um. */
function riNoFake(array $anexos, array $provas, array $falha = []): void
{
    Http::fake(function ($req) use ($anexos, $provas, $falha) {
        // Só o nó é simulado; o resto (ex.: a conferência do código no `assinador-web`) fica fora do ar.
        if (! str_contains($req->url(), 'rpa-onr:3000')) {
            return Http::response('', 503);
        }
        $rota = parse_url($req->url(), PHP_URL_PATH);
        if (isset($falha[$rota])) {
            return Http::response(['estado' => 'FALHA', 'codigo' => $falha[$rota]], 200);
        }
        if (str_ends_with($rota, '/listagem')) {
            return Http::response(['estado' => $anexos ? 'SUCESSO' : 'VAZIO', 'pedidos' => $anexos ? [[
                'numero_pedido' => 'P26100250427D',
                'itens' => array_map(fn ($id) => ['protocolo' => 'S26100270024D', 'status_origem' => 'Respondido', 'anexo_id' => $id], $anexos),
            ]] : []], 200);
        }
        $id = (string) $req['anexo_id'];
        $servico = str_contains($rota, '/vm/') ? 'vm' : 'certidao';

        return Http::response([
            'estado' => 'SUCESSO', 'anexo_id' => $id, 'arquivo' => "rpa/ridigital/{$servico}/P26100250427D/{$id}.pdf",
            'sha256' => str_repeat('a', 64), 'prova' => $provas[$id],
        ], 200);
    });
}

$prova = fn (bool $ok, string $tipo, ?string $codigo = null) => ['achado' => $ok, 'tipo' => $tipo, 'codigo' => $codigo];

it('escolhe o anexo que PROVA ser a certidão, não o primeiro (pedido #85)', function () use ($prova) {
    riNoFake(['52444573', '52444574'], [
        '52444573' => $prova(false, 'recibo_cartorio'),
        '52444574' => $prova(true, 'validador_onr', '86X33-P6XAX-ADGT5-VLF95'),
    ]);

    $r = app(RpaRiDigitalProvider::class)->consultar(RpaRiDigitalProvider::SLUG_CONFERIR_CERTIDAO, ['protocolo' => 'P26100250427D']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['anexo_id'])->toBe('52444574')
        ->and($r->raw['data'][0]['prova']['codigo'])->toBe('86X33-P6XAX-ADGT5-VLF95')
        ->and($r->billable)->toBeFalse();
});

it('a certidão com id MENOR que o recibo continua sendo a escolhida', function () use ($prova) {
    riNoFake(['50000001', '59999999'], [
        '50000001' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN'),
        '59999999' => $prova(false, 'recibo_cartorio'),
    ]);

    $r = app(RpaRiDigitalProvider::class)->consultar(RpaRiDigitalProvider::SLUG_CONFERIR_CERTIDAO, ['protocolo' => 'P26100250427D']);

    expect($r->raw['data'][0]['anexo_id'])->toBe('50000001');
});

it('só o recibo: entrega o de maior id para o motor RETER e avisar', function () use ($prova) {
    riNoFake(['52444573'], ['52444573' => $prova(false, 'recibo_cartorio')]);

    $r = app(RpaRiDigitalProvider::class)->consultar(RpaRiDigitalProvider::SLUG_CONFERIR_CERTIDAO, ['protocolo' => 'P26100250427D']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['prova']['achado'])->toBeFalse();
});

it('visualização sem carimbo segue em aberto — não vai para o motor', function () use ($prova) {
    riNoFake(['60000001'], ['60000001' => $prova(false, 'print_portal')]);

    $r = app(RpaRiDigitalProvider::class)->consultar(RpaRiDigitalProvider::SLUG_CONFERIR_VM, ['protocolo' => 'P26100250427D']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->raw['errors'][0])->toStartWith(RpaRiDigitalProvider::EM_ABERTO);
});

it('pedido fora da listagem ou sem anexo é EM ABERTO, nunca falha', function () {
    riNoFake([], []);

    $r = app(RpaRiDigitalProvider::class)->consultar(RpaRiDigitalProvider::SLUG_CONFERIR_CERTIDAO, ['protocolo' => 'P26100250427D']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->raw['errors'][0])->toStartWith(RpaRiDigitalProvider::EM_ABERTO);
});

it('sessão caída ou tela mudada é retry — o pedido pago nunca morre por isso', function (string $rota, string $codigo) use ($prova) {
    riNoFake(['52444574'], ['52444574' => $prova(true, 'validador_onr', 'X')], [$rota => $codigo]);

    $r = app(RpaRiDigitalProvider::class)->consultar(RpaRiDigitalProvider::SLUG_CONFERIR_CERTIDAO, ['protocolo' => 'P26100250427D']);

    expect($r->status)->toBe('retry');
})->with([
    ['/onr/certidao/listagem', 'SESSAO_EXPIRADA'],
    ['/onr/certidao/listagem', 'SELETOR_AUSENTE'],
    ['/onr/certidao/documento', 'TIMEOUT'],
]);

it('examina no máximo os ri_max_anexos de maior id', function () use ($prova) {
    config(['rpa.onr.ri_max_anexos' => 3]);
    $ids = ['10000001', '10000002', '10000003', '10000004', '10000005'];
    riNoFake($ids, array_fill_keys($ids, $prova(false, 'desconhecido')));

    app(RpaRiDigitalProvider::class)->consultar(RpaRiDigitalProvider::SLUG_CONFERIR_CERTIDAO, ['protocolo' => 'P26100250427D']);

    Http::assertSentCount(1 + 3);
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/documento') && in_array($r['anexo_id'], ['10000001', '10000002'], true));
});

it('slug desconhecido ou protocolo vazio é fatal sem cobrar', function () {
    $p = app(RpaRiDigitalProvider::class);

    expect($p->consultar('registradores/certid/pedido', ['protocolo' => 'P1'])->status)->toBe('fatal')
        ->and($p->consultar(RpaRiDigitalProvider::SLUG_CONFERIR_CERTIDAO, ['protocolo' => ''])->status)->toBe('fatal');
});
```
Rodar → FAIL (classe não existe).

- [x] **Step 2: implementar** — `app/Services/Consultas/Providers/RpaRiDigitalProvider.php`:
```php
<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * Conferência própria do RI Digital (visualização de matrícula e certidão de inteiro teor), pelo nó
 * `rpa-onr` e a conta PJ. docs/provedores/onr/robos-matricula-certidao.md
 *
 * 🔴 A escolha do documento é pela PROVA, nunca pela ordem da tela. Pedido #85 (2026-10-08): o
 * cartório anexou o recibo do pedido antes da certidão e a revenda, que baixa só o 1º anexo,
 * entregou o recibo como certidão.
 *
 * Só LÊ: não protocola, não gasta. Falha do robô, da sessão ou da tela é `retry` — o motor nunca
 * mata um pedido pago por isso.
 */
class RpaRiDigitalProvider implements ConsultaProvider
{
    public const SLUG_CONFERIR_CERTIDAO = 'ri/certidao/conferir';

    public const SLUG_CONFERIR_VM = 'ri/vm/conferir';

    /** Prefixo do "ainda não há documento" — as fontes diretas o reconhecem em `etapa2AindaProcessando()`. */
    public const EM_ABERTO = 'RI_EM_ABERTO';

    public function __construct(private readonly RpaClient $rpa) {}

    public function nome(): string
    {
        return 'rpa_ridigital';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $servico = match ($slug) {
            self::SLUG_CONFERIR_CERTIDAO => 'certidao',
            self::SLUG_CONFERIR_VM => 'vm',
            default => null,
        };
        $protocolo = trim((string) ($params['protocolo'] ?? ''));

        if ($servico === null || $protocolo === '') {
            return new RespostaProvider('fatal', 422, [], "Conferência do RI Digital sem serviço ou protocolo ({$slug}).",
                billable: false, price: 0.0);
        }

        $lista = $this->rpa->riListagem($servico, $protocolo);
        if (($lista['estado'] ?? '') === 'FALHA') {
            return $this->transitoria($lista, 'listagem');
        }

        $anexos = $this->anexosDe($lista, $protocolo);
        if ($anexos === []) {
            return $this->emAberto("o pedido {$protocolo} ainda não tem documento na listagem do RI Digital");
        }

        $baixados = [];
        foreach ($anexos as $anexoId) {
            $doc = $this->rpa->riDocumento($servico, $protocolo, $anexoId);
            if (($doc['estado'] ?? '') === 'FALHA') {
                return $this->transitoria($doc, 'documento');
            }
            if (($doc['estado'] ?? '') === 'SUCESSO' && filled($doc['arquivo'] ?? null)) {
                $baixados[] = $doc;
            }
        }

        $escolhido = collect($baixados)->first(fn (array $d) => (bool) data_get($d, 'prova.achado'));

        Log::info('RI Digital conferência', [
            'servico' => $servico, 'protocolo' => $protocolo, 'anexos' => $anexos,
            'escolhido' => $escolhido['anexo_id'] ?? null,
            'listagem_ms' => $lista['duracao_ms'] ?? null,
        ]);

        if ($escolhido === null) {
            // Certidão: o motor tem a trava (`FonteExigeCodigoNoPdf`) — entrega o mais novo para ele
            // RETER e avisar a equipe. Visualização não tem: segue em aberto.
            if ($servico === 'vm' || $baixados === []) {
                return $this->emAberto("nenhum anexo do pedido {$protocolo} prova ser o documento ainda");
            }
            $escolhido = $baixados[0];
        }

        return new RespostaProvider('sucesso', 200, ['data' => [[
            'arquivo' => (string) $escolhido['arquivo'],
            'anexo_id' => (string) $escolhido['anexo_id'],
            'sha256' => $escolhido['sha256'] ?? null,
            'prova' => $escolhido['prova'] ?? null,
            'anexos' => array_map(fn (array $d) => ['anexo_id' => (string) $d['anexo_id'], 'prova' => $d['prova'] ?? null], $baixados),
            'numero_pedido' => $protocolo,
        ]]], null, billable: false, price: 0.0);
    }

    /** @return list<string> ids de maior para menor, no máximo `ri_max_anexos` */
    private function anexosDe(array $lista, string $protocolo): array
    {
        $ids = collect((array) ($lista['pedidos'] ?? []))
            ->filter(fn ($p) => ($p['numero_pedido'] ?? null) === $protocolo)
            ->flatMap(fn ($p) => array_column((array) ($p['itens'] ?? []), 'anexo_id'))
            ->filter(fn ($id) => is_string($id) && preg_match('/^\d{7,}$/', $id) === 1)
            ->unique()
            ->sortDesc(SORT_NATURAL)
            ->values();

        return $ids->take(max(1, (int) config('rpa.onr.ri_max_anexos', 3)))->all();
    }

    private function emAberto(string $motivo): RespostaProvider
    {
        return new RespostaProvider('nao_encontrado', 200, ['errors' => [self::EM_ABERTO.': '.$motivo]], $motivo,
            billable: false, price: 0.0);
    }

    private function transitoria(array $r, string $etapa): RespostaProvider
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');

        return new RespostaProvider('retry', 503, ['codigo' => $codigo, 'etapa' => $etapa],
            "RI Digital ({$etapa}): {$codigo}".(filled($r['mensagem'] ?? null) ? ' — '.$r['mensagem'] : ''),
            billable: false, price: 0.0);
    }
}
```
Conferir a assinatura real do construtor de `RespostaProvider` (`app/Services/Consultas/Dto/RespostaProvider.php`) e ajustar os nomeados (`billable:`, `price:`) se diferirem.

Registrar em `app/Services/Consultas/ProviderResolver.php`, ao lado de `'rpa_onr' => …`:
```php
            // Conferência própria de matrícula/certidão — só lê (docs/provedores/onr/robos-matricula-certidao.md).
            'rpa_ridigital' => app(\App\Services\Consultas\Providers\RpaRiDigitalProvider::class),
```
E em `config/provedores.php`, ao lado de `'rpa_onr'`: `'rpa_ridigital' => 'RI Digital — robô próprio (conferência)',`.

- [x] **Step 3: rodar e ver passar.** Pint nos três PHP.

- [x] **Step 4: commit** (provider, resolver, config, teste; mensagem `feat(consultas): provider rpa_ridigital escolhe o anexo pela prova`).

---

## Task 6 (F1): fonte direta da certidão como conferente + `ri:conferir`

**Files:**
- Create: `app/Services/Consultas/Fontes/Advocacia/RegistradoresCertidaoDiretaFonte.php`
- Modify: `app/Services/Consultas/Fontes/Advocacia/RegistradoresCertidaoFonte.php` (`prazoInicialMinutos`)
- Modify: `app/Providers/AppServiceProvider.php`, `app/Services/Consultas/CaminhoDiretoResolver.php`
- Modify: `config/consultas.php` (rótulo/categoria/créditos da chave nova)
- Create: `app/Console/Commands/RiConferirCommand.php`
- Modify: `tests/Feature/Advocacia/RiDigitalConferenciaTest.php`

**Interfaces:**
- Consumes: `RpaRiDigitalProvider` e constantes (Task 5).
- Produces: `RegistradoresCertidaoDiretaFonte extends RegistradoresCertidaoFonte implements FonteCertidaoDireta` — `chave() = 'registradores_certidao_direta'`, `provider() = 'rpa_ridigital'`, `pronta()` = robô configurado + chave liberada, `protocoloPronto() = false`, `mapearObter(array $data)` lê `storage` local e devolve `comprovante_bytes_base64`. Par `'registradores_certidao' => 'registradores_certidao_direta'` em `CAMINHOS_DIRETOS`. Comando `ri:conferir {protocolo} {--servico=certidao}`.

- [x] **Step 1: testes que falham** (acrescentar; `use` no topo do arquivo; helpers com nome único; `pdfComValidador()` e `montarLoteParticipante()` vêm de `tests/Pest.php`):
```php
use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Notifications\CertidaoProntaNotification;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Contracts\FonteExigeCodigoNoPdf;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoDiretaFonte;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

function liberarDiretaRi(string $chave): void
{
    config(['advocacia.fontes_publicas_liberadas' => array_merge((array) config('advocacia.fontes_publicas_liberadas', []), [$chave])]);
}

/** Pedido de certidão PROTOCOLADO PELA REVENDA (slug da InfoSimples) — a conferência própria tem de ler mesmo assim. */
function pedidoRiDaRevenda(): CertidaoPedido
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ConsultaResultado::create([
        'consulta_lote_id' => $loteId, 'participante_id' => $participanteId,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['registradores_certidao' => ['status_consulta' => 'EM_EMISSAO', 'identificadores' => ['numero_pedido' => 'P26100250427D']]],
    ]);

    return CertidaoPedido::create([
        'user_id' => $userId, 'participante_id' => $participanteId, 'alvo_tipo' => 'participante',
        'alvo_documento' => '19131243000197', 'tipo' => 'registradores_certidao',
        'slug_obter' => 'registradores/certid/download', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => 'P26100250427D'],
        'alvo_contexto' => ['matricula' => '19097', 'cartorio' => '1', 'municipio' => 'DOURADOS', 'uf' => 'MS'],
        'tentativas' => 0, 'consulta_lote_id' => $loteId,
        'solicitado_em' => now()->subMinutes(31), 'proxima_verificacao_em' => now()->subMinute(),
    ]);
}

it('a direta é conferente da certidão e não protocola', function () {
    $direta = app(FonteRegistry::class)->get('registradores_certidao_direta');

    expect($direta)->toBeInstanceOf(RegistradoresCertidaoDiretaFonte::class)
        ->toBeInstanceOf(FonteCertidaoDireta::class)
        ->toBeInstanceOf(FonteExigeCodigoNoPdf::class)
        ->and($direta->provider())->toBe('rpa_ridigital')
        ->and($direta->protocoloPronto())->toBeFalse()
        ->and($direta->pronta())->toBeFalse();

    liberarDiretaRi('registradores_certidao_direta');
    expect($direta->pronta())->toBeTrue();

    $vendida = app(FonteRegistry::class)->get('registradores_certidao');
    $resolver = app(CaminhoDiretoResolver::class);
    expect($resolver->conferenteDaEtapa2($vendida))->toBe($direta)
        ->and($resolver->efetiva($vendida, ['documento' => '19131243000197']))->toBe($vendida);
});

it('a direta não vira card próprio na vitrine e tem o rótulo da vendida', function () {
    $vitrine = collect(config('advocacia.catalogo_grupos', []))->flatMap(fn ($g) => $g['fontes'] ?? []);

    expect($vitrine)->not->toContain('registradores_certidao_direta')
        ->and(config('consultas.rotulos_fontes.registradores_certidao_direta'))
        ->toBe(config('consultas.rotulos_fontes.registradores_certidao'));
});

it('com a conferência própria, a 1ª conferência da certidão sai em minutos', function () {
    $vendida = app(FonteRegistry::class)->get('registradores_certidao');
    expect($vendida->prazoInicialMinutos())->toBe((int) config('consultas.registradores.certidao_prazo_inicial_minutos', 30));

    liberarDiretaRi('registradores_certidao_direta');
    expect($vendida->prazoInicialMinutos())->toBe(2);
});

it('pedido da REVENDA é conferido pelo robô e entrega a certidão, não o recibo', function () use ($prova) {
    Notification::fake();
    Storage::fake('local');
    liberarDiretaRi('registradores_certidao_direta');
    Storage::disk('local')->put('rpa/ridigital/certidao/P26100250427D/52444573.pdf', "%PDF-1.4\nPedido de Certidao\n%%EOF");
    Storage::disk('local')->put('rpa/ridigital/certidao/P26100250427D/52444574.pdf', pdfComValidador('GP4MD-3MDPV-HEDY6-L6XHN'));
    riNoFake(['52444573', '52444574'], [
        '52444573' => $prova(false, 'recibo_cartorio'),
        '52444574' => $prova(true, 'validador_onr', 'GP4MD-3MDPV-HEDY6-L6XHN'),
    ]);
    $pedido = pedidoRiDaRevenda();

    app(CertidaoPedidoService::class)->verificar($pedido);

    $pedido->refresh();
    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->certidao_codigo)->toBe('GP4MD-3MDPV-HEDY6-L6XHN');
    Notification::assertSentTo(User::find($pedido->user_id), CertidaoProntaNotification::class);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples'));
});

it('pedido ainda em aberto segue conferindo; sessão caída não gasta conferência', function () {
    Storage::fake('local');
    liberarDiretaRi('registradores_certidao_direta');

    riNoFake([], []);
    $pedido = pedidoRiDaRevenda();
    app(CertidaoPedidoService::class)->verificar($pedido);
    expect($pedido->refresh()->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and($pedido->tentativas)->toBe(1);

    riNoFake([], [], ['/onr/certidao/listagem' => 'SESSAO_EXPIRADA']);
    $pedido->update(['proxima_verificacao_em' => now()->subMinute()]);
    app(CertidaoPedidoService::class)->verificar($pedido->refresh());
    expect($pedido->refresh()->tentativas)->toBe(1)
        ->and($pedido->tentativas_tecnicas)->toBe(1);
});

it('ri:conferir mostra os anexos e o escolhido, sem entregar nada', function () use ($prova) {
    riNoFake(['52444573', '52444574'], [
        '52444573' => $prova(false, 'recibo_cartorio'),
        '52444574' => $prova(true, 'validador_onr', '86X33-P6XAX-ADGT5-VLF95'),
    ]);

    $this->artisan('ri:conferir', ['protocolo' => 'P26100250427D'])
        ->expectsOutputToContain('escolhido: 52444574')
        ->assertSuccessful();
});
```
Rodar → FAIL.

- [x] **Step 2: implementar a fonte** — `app/Services/Consultas/Fontes/Advocacia/RegistradoresCertidaoDiretaFonte.php`:
```php
<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Providers\RpaRiDigitalProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Storage;

/**
 * Caminho próprio da certidão de inteiro teor do RI Digital — HOJE só a CONFERÊNCIA (etapa 2).
 *
 * O `CaminhoDiretoResolver` usa `pronta()` para escolher quem CONFERE e `protocoloPronto()` para
 * quem PROTOCOLA. Liberada, esta fonte confere todo pedido de certidão — inclusive os protocolados
 * pela revenda (mesma conta PJ) — e escolhe o anexo pela prova. O protocolo segue na revenda até o
 * plano F4. docs/provedores/onr/robos-matricula-certidao.md
 *
 * Estende a vendida para herdar mapeamento, prazo do cartório, expediente, validador e a trava
 * `FonteExigeCodigoNoPdf` do motor. Nada testa `instanceof RegistradoresCertidaoFonte` (conferido
 * em 2026-10-08).
 */
class RegistradoresCertidaoDiretaFonte extends RegistradoresCertidaoFonte implements FonteCertidaoDireta
{
    /** Conferir é grátis no robô: denso no começo — no #85 o cartório emitiu 1,5 min depois do protocolo. */
    private const CADENCIA = [2, 5, 10, 15, 30];

    public function chave(): string
    {
        return 'registradores_certidao_direta';
    }

    public function provider(): string
    {
        return 'rpa_ridigital';
    }

    public function pronta(): bool
    {
        return app(RpaClient::class)->configurado()
            && (string) config('rpa.onr.base_url', '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /** O pedido próprio é o plano F4. Até lá quem protocola é a revenda. */
    public function protocoloPronto(): bool
    {
        return false;
    }

    public function slugObter(array $alvo): string
    {
        return RpaRiDigitalProvider::SLUG_CONFERIR_CERTIDAO;
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        return ['protocolo' => (string) ($correlacao['numero_pedido'] ?? '')];
    }

    public function prazoInicialMinutos(): int
    {
        return self::CADENCIA[0];
    }

    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        return self::CADENCIA[$tentativa] ?? parent::intervaloVerificacaoMinutos($tentativa);
    }

    /** A janela continua a da revenda; as conferências densas do começo são a mais. */
    public function maxVerificacoes(): int
    {
        return parent::maxVerificacoes() + count(self::CADENCIA);
    }

    public function mapearObter(array $data): array
    {
        $arquivo = (string) ($data['arquivo'] ?? '');

        if ($arquivo === '' || ! Storage::disk('local')->exists($arquivo)) {
            return ['pronta' => false, 'bloco' => []];
        }

        $bloco = $this->mapearSucesso(['numero_pedido' => $data['numero_pedido'] ?? null]);
        unset($bloco['comprovante']);
        $bloco['comprovante_bytes_base64'] = base64_encode((string) Storage::disk('local')->get($arquivo));

        return ['pronta' => true, 'bloco' => $bloco];
    }

    public function etapa2AindaProcessando(array $raw): bool
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));

        return str_contains($erros, RpaRiDigitalProvider::EM_ABERTO) || parent::etapa2AindaProcessando($raw);
    }
}
```
Conferir as assinaturas herdadas antes (`RegistradoresCertidaoFonte`: `slugObter(array $alvo): string` linha ~401, `paramsObter(array $alvo, array $correlacao): array` linha ~417, `prazoInicialMinutos`, `intervaloVerificacaoMinutos`, `maxVerificacoes`, `mapearSucesso` protegido) e manter idênticas.

Em `RegistradoresCertidaoFonte::prazoInicialMinutos()` (linha ~547):
```php
    public function prazoInicialMinutos(): int
    {
        // Conferência própria (robô) é grátis: com ela ligada, a primeira olhada sai em minutos — no
        // #85 a certidão existia 1,5 min depois do protocolo e foi vista 31 min depois.
        $direta = \App\Services\Consultas\CaminhoDiretoResolver::certidaoDiretaDe($this->chave());
        if ($direta !== null && $direta->pronta()) {
            return $direta->prazoInicialMinutos();
        }

        return (int) config('consultas.registradores.certidao_prazo_inicial_minutos', 30);
    }
```
(A direta sobrescreve `prazoInicialMinutos()`, então não há recursão; e `certidaoDiretaDe('registradores_certidao_direta')` é `null`.)

Registrar em `app/Providers/AppServiceProvider.php`, logo abaixo de `new \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte,`:
```php
            new \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoDiretaFonte,
```
Em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`:
```php
        // RI Digital: conferência própria (robô no `rpa-onr`); protocolo segue na revenda até a F4.
        'registradores_certidao' => 'registradores_certidao_direta',
```
Config: para cada array de `config/consultas.php` que tenha linha da vendida `'registradores_certidao' => …` (rótulos, categorias, créditos — `grep -n "'registradores_certidao' =>" config/consultas.php`), acrescentar `'registradores_certidao_direta' => <o MESMO valor da vendida>`. Não acrescentar em `config/advocacia.php` nada além da liberação (Task 7).

- [x] **Step 3: implementar o comando** — `app/Console/Commands/RiConferirCommand.php`:
```php
<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\RpaRiDigitalProvider;
use Illuminate\Console\Command;

/**
 * Diagnóstico da conferência própria do RI Digital: lista os anexos de um pedido e a prova de cada
 * um, e diz qual seria entregue. R$ 0 — só lê, não entrega nada a ninguém.
 */
class RiConferirCommand extends Command
{
    protected $signature = 'ri:conferir {protocolo : número do pedido no RI Digital (ex.: P26100250427D)} {--servico=certidao : certidao ou vm}';

    protected $description = 'Confere um pedido do RI Digital pelo robô próprio, sem entregar (R$ 0)';

    public function handle(RpaRiDigitalProvider $provider): int
    {
        $vm = $this->option('servico') === 'vm';
        $r = $provider->consultar(
            $vm ? RpaRiDigitalProvider::SLUG_CONFERIR_VM : RpaRiDigitalProvider::SLUG_CONFERIR_CERTIDAO,
            ['protocolo' => (string) $this->argument('protocolo')],
        );

        $this->line("status: {$r->status}".($r->mensagem ? " — {$r->mensagem}" : ''));
        $dados = $r->raw['data'][0] ?? null;

        if (is_array($dados)) {
            $this->table(['anexo', 'prova', 'tipo', 'código'], array_map(fn (array $a) => [
                $a['anexo_id'],
                data_get($a, 'prova.achado') ? 'sim' : 'não',
                data_get($a, 'prova.tipo') ?? '—',
                data_get($a, 'prova.codigo') ?? '—',
            ], (array) ($dados['anexos'] ?? [])));
            $this->info("escolhido: {$dados['anexo_id']} → {$dados['arquivo']}");
        }

        return $r->status === 'sucesso' ? self::SUCCESS : self::FAILURE;
    }
}
```

- [x] **Step 4: rodar e ver passar** o arquivo de teste. Depois, as suítes que leem o mapa de caminhos diretos e o motor:
```bash
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Advocacia/CertidaoDocumentoProvisorioTest.php tests/Feature/Advocacia/CodigoValidadorCertidaoTest.php tests/Feature/Advocacia/CertidaoInteiroTeorMotorTest.php tests/Feature/Advocacia/EntregaAposEstornoTest.php tests/Feature/Advocacia/AcompanhamentoPedidoTest.php tests/Feature/Consultas tests/Unit/Consultas tests/Unit/Advocacia'
```
Falha nova que envolva `registradores_certidao`/caminho direto = corrigir. Falhas que já existiam antes (preço/catálogo de outra sessão, `reagenda…` no horário do expediente — ver o Log da spec) = anotar, não corrigir aqui. Pint em tudo.

- [x] **Step 5: commit** (fonte nova, vendida, AppServiceProvider, resolver, config/consultas.php, comando, teste; mensagem `feat(consultas): conferência própria da certidão do RI Digital (direta)`).

---

## Task 7 (F1): ligar a conferência própria da certidão em produção

**Files:**
- Modify: `config/advocacia.php` (`$fontesPublicasValidadas`)
- Modify: `docs/provedores/onr/catalogo-operacional.md`, `docs/provedores/onr/README.md`, `docs/provedores/onr/robos-matricula-certidao.md`, `docs/provedores/onr/smokes.md`, `docs/backlog.md`

- [x] **Step 1: diagnóstico antes de ligar (R$ 0)**
```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan ri:conferir P26100250427D
```
Esperado: `52444573` prova não (recibo_cartorio), `52444574` prova sim (`86X33-P6XAX-ADGT5-VLF95`), `escolhido: 52444574`.

- [x] **Step 2: liberar** — em `config/advocacia.php`, dentro de `$fontesPublicasValidadas`, junto das diretas do SAJ:
```php
    // RI Digital — certidão de inteiro teor: conferência PRÓPRIA (robô no `rpa-onr`, conta PJ), ligada
    // em <data>. Escolhe o anexo pela prova (pedido #85: o 1º anexo era o recibo). Confere também os
    // pedidos protocolados pela revenda. O protocolo NÃO liga por aqui (`protocoloPronto()` = false).
    // Desligar = tirar esta linha + config:cache + queue:restart (a conferência volta à revenda).
    'registradores_certidao_direta',
```
Aplicar o "Config em produção" (config:cache ×5, queue:restart, PIDs).

- [x] **Step 3: conferir ao vivo** — `ri:conferir` de novo; se houver pedido de certidão aberto (`estado` solicitada/processando), acompanhar a próxima conferência no log (`grep "RI Digital conferência" storage/logs/laravel.log`) até `baixada`, e conferir o PDF entregue (`certidao_codigo` preenchido).

- [x] **Step 4: registrar** — catálogo operacional (linha `registradores_certidao`: caminho direto = conferência própria no ar desde <data>); README do ONR (Documentos + Log); spec (Log + §5.1 com os tempos medidos); `smokes.md` (o `ri:conferir` de antes e depois); backlog (atualizar a linha dos robôs).

- [x] **Step 5: commit** (`config/advocacia.php` + docs; mensagem `feat(onr): liga a conferência própria da certidão do RI Digital`).

---

## Task 8 (F2a): visualização de matrícula — conferente próprio

**Files:**
- Modify: `docker/rpa-onr/src/onr/ridigital/listagem.js` (`CABECALHOS.vm`), `docker/rpa-onr/src/servidor.js` (rotas `/onr/vm/*`)
- Modify: `docker/rpa-onr/testes/ridigital-listagem.test.js`
- Create: `app/Services/Consultas/Fontes/Advocacia/RegistradoresMatriculaDiretaFonte.php`
- Modify: `app/Providers/AppServiceProvider.php`, `app/Services/Consultas/CaminhoDiretoResolver.php`, `config/consultas.php`, `config/advocacia.php`
- Modify: `tests/Feature/Advocacia/RiDigitalConferenciaTest.php`

**Interfaces:**
- Consumes: `normalizarListagem`, `baixarAnexo`, `RpaRiDigitalProvider::SLUG_CONFERIR_VM` (Tasks 2, 3, 5).
- Produces: rotas `POST /onr/vm/listagem` e `/onr/vm/documento`; `RegistradoresMatriculaDiretaFonte extends RegistradoresMatriculaFonte implements FonteCertidaoDireta, FonteEtapa2Processando` (`chave() = 'registradores_matricula_direta'`); par `'registradores_matricula' => 'registradores_matricula_direta'`.

- [ ] **Step 1: teste do robô que falha** — em `ridigital-listagem.test.js`:
```js
const vm = fixture('ridigital-vm-listagem.json');

test('a listagem da visualização traz os pedidos com anexo', () => {
  const pedidos = normalizarListagem('vm', vm);
  assert.ok(pedidos.length > 0, 'a fixture da VM precisa ter pedidos');
  for (const p of pedidos) {
    assert.match(String(p.numero_pedido), /^VM\d{6,}$/);
    assert.ok(p.itens.some((i) => i.anexo_id), `pedido ${p.numero_pedido} sem anexo`);
  }
});
```
Rodar → FAIL (`serviço sem cabeçalhos: vm`).

- [ ] **Step 2: implementar** — em `listagem.js`, acrescentar `CABECALHOS.vm` com os rótulos da 1ª linha da grade de pedidos de `ridigital-vm-listagem.json`, sem acento e minúsculos, nos mesmos campos (`protocolo`, `cartorio`, `tipo`, `status`, `download`, `mensagem`; os que a grade não tiver, omitir). Se o número `VM…` estiver numa COLUNA em vez de acima da grade, tirar `numero_pedido` da coluna `protocolo` para `vm` (o teste acima é o contrato). Rotas em `servidor.js`, iguais às da certidão com `servico: 'vm'` e rótulos de fila `ri-listagem`/`ri-documento`. Rodar → PASS.

- [ ] **Step 3: testes Laravel que falham** (acrescentar; `use` no topo do arquivo):
```php
use App\Services\Consultas\Contracts\FonteEtapa2Processando;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaDiretaFonte;

it('a direta da visualização confere, não protocola, e "em aberto" não estorna', function () {
    $direta = app(FonteRegistry::class)->get('registradores_matricula_direta');

    expect($direta)->toBeInstanceOf(RegistradoresMatriculaDiretaFonte::class)
        ->toBeInstanceOf(FonteEtapa2Processando::class)
        ->and($direta->provider())->toBe('rpa_ridigital')
        ->and($direta->protocoloPronto())->toBeFalse()
        ->and($direta->etapa2AindaProcessando(['errors' => [RpaRiDigitalProvider::EM_ABERTO.': x']]))->toBeTrue();

    liberarDiretaRi('registradores_matricula_direta');
    $vendida = app(FonteRegistry::class)->get('registradores_matricula');
    expect(app(CaminhoDiretoResolver::class)->conferenteDaEtapa2($vendida))->toBe($direta);
});

it('a direta da visualização não vira card próprio e tem o rótulo da vendida', function () {
    $vitrine = collect(config('advocacia.catalogo_grupos', []))->flatMap(fn ($g) => $g['fontes'] ?? []);

    expect($vitrine)->not->toContain('registradores_matricula_direta')
        ->and(config('consultas.rotulos_fontes.registradores_matricula_direta'))
        ->toBe(config('consultas.rotulos_fontes.registradores_matricula'));
});
```
Rodar → FAIL.

- [ ] **Step 4: implementar** — `RegistradoresMatriculaDiretaFonte.php`:
```php
<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Contracts\FonteEtapa2Processando;
use App\Services\Consultas\Providers\RpaRiDigitalProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Storage;

/**
 * Caminho próprio da visualização de matrícula do RI Digital — HOJE só a CONFERÊNCIA (etapa 2).
 * Mesmo desenho da `RegistradoresCertidaoDiretaFonte`. docs/provedores/onr/robos-matricula-certidao.md
 *
 * 🔴 Implementa `FonteEtapa2Processando`, que a vendida NÃO implementa: sem isso, o "ainda não há
 * documento" do provider cairia no `falhar()` do motor e estornaria um pedido que está a caminho.
 */
class RegistradoresMatriculaDiretaFonte extends RegistradoresMatriculaFonte implements FonteCertidaoDireta, FonteEtapa2Processando
{
    public function chave(): string
    {
        return 'registradores_matricula_direta';
    }

    public function provider(): string
    {
        return 'rpa_ridigital';
    }

    public function pronta(): bool
    {
        return app(RpaClient::class)->configurado()
            && (string) config('rpa.onr.base_url', '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function protocoloPronto(): bool
    {
        return false;
    }

    public function slugObter(array $alvo): string
    {
        return RpaRiDigitalProvider::SLUG_CONFERIR_VM;
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        return ['protocolo' => (string) ($correlacao['numero_pedido'] ?? '')];
    }

    public function mapearObter(array $data): array
    {
        $arquivo = (string) ($data['arquivo'] ?? '');

        // O provider só devolve visualização que PROVOU (carimbo); arquivo ausente = ainda não.
        if ($arquivo === '' || ! data_get($data, 'prova.achado') || ! Storage::disk('local')->exists($arquivo)) {
            return ['pronta' => false, 'bloco' => []];
        }

        $bloco = $this->mapearSucesso(['numero_pedido' => $data['numero_pedido'] ?? null]);
        unset($bloco['comprovante']);
        $bloco['comprovante_bytes_base64'] = base64_encode((string) Storage::disk('local')->get($arquivo));

        return ['pronta' => true, 'bloco' => $bloco];
    }

    public function etapa2AindaProcessando(array $raw): bool
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));

        return str_contains($erros, RpaRiDigitalProvider::EM_ABERTO);
    }
}
```
Conferir as assinaturas herdadas de `RegistradoresMatriculaFonte` (`slugObter` linha ~513, `paramsObter` ~527, `mapearSucesso` protegido) e manter. Registrar no `AppServiceProvider` abaixo da vendida; par `'registradores_matricula' => 'registradores_matricula_direta'` em `CAMINHOS_DIRETOS`; replicar em `config/consultas.php` as linhas que a vendida `registradores_matricula` tem (mesmo valor). Rodar → PASS; rodar as suítes do Step 4 da Task 6. Pint.

- [ ] **Step 5: publicar o nó** (build + up + sessão) e provar: `ri:conferir <protocolo VM recente> --servico=vm` → anexo com `prova sim (carimbo_visualizacao)`; sha256 igual ao do PDF já entregue por esse pedido em `comprovantes/` (se houver).

- [ ] **Step 6: ligar** — `'registradores_matricula_direta'` em `$fontesPublicasValidadas` com comentário no padrão da Task 7; "Config em produção"; registrar nos mesmos docs da Task 7.

- [ ] **Step 7: commit** (robô, fonte, registro, resolver, config, teste, docs; mensagem `feat(onr): conferência própria da visualização de matrícula`).

---

## Retomar daqui (estado em 2026-10-10)

- Atualização 09/10: F0 commitada (`3f63da74`, sessão sem login corrigida em `33de3a01`);
  visualização implementada com provider `rpa_ridigital_vm`, comando `ri:vm-conferir`,
  leitura/prova/sha256 homologadas gratuitamente sobre VM031239928, lote 901. Pedido próprio
  homologado na única prova paga autorizada: VM031262861, matrícula 4593, Aiuruoca/MG,
  pedido #88/lote 915, PDF arquivado e emolumento R$ 9,45 registrado; um captcha com tarifa
  nominal US$ 0,0008. Portões Node/Laravel ativos após autorização de rollout, resolver
  confirmado na emissão e conferência próprias, sem fallback automático. Nenhum gasto na
  ativação. Pendente somente nesta frente: varredura geral de órfãos; sessão expirada exige
  restauração assistida. Inteiro teor continua sob outra frente. Contrato atual no [README](README.md).
- Já no ar e relacionado (sessão de 2026-10-08): a trava `FonteExigeCodigoNoPdf` no motor (certidão sem
  link do validador é retida em `retidos/{pedido}/` e avisa a equipe, com 2º aviso no prazo vencido) e
  `certidoes:entregar-manual`. O pedido #85 foi entregue à mão às 17h33.
- Última imagem publicada nesta frente: `rpa-20261009-onr-l-amd64`, conta PJ por sessão importada de login
  humano. A Pesquisa Prévia depende dele: não deixar a sessão cair sem combinar com o Felipe.
- Não reiniciar a implementação nem repetir prova paga para retomar. Conferir runtime e
  commits `9fe2b731`, `e159cf86`, `527a00f7` e `39603a5a`; a regra de custo continua R$ 0
  para debug, salvo nova autorização específica de cartório, matrícula e valor.

### Fechamento de inteiro teor — 10/10/2026

- [x] Tasks 1–7 entregues com os ajustes de contrato medidos na F0: chave opaca no detalhe,
  sessão restaurada sem login, provider específico, caminho/pdftotext/hash e redirect do assinador.
- [x] #85: recibo recusado e certidão com validador/sha original; leitura R$ 0, sem novo pedido.
- [x] Gate/versionamento/caches seletivos e workers renovados; emissão na revenda, conferência própria.
- [x] Build 179 testes; 83 Laravel/302 asserts com gate ligado; regressão ampla sem falhas novas.
- Task 8 pertence à implementação independente da VM, já ativa; não foi refeita nesta frente.
- F2b/F3/F4/F5, órfãos e novo protocolo próprio de inteiro teor não pertencem a este fechamento.

Snippets de 08/10 permanecem como histórico: execução real usa `ri:certidao-conferir`,
`RpaRiDigitalCertidaoProvider`, lista→detalhe→chave, fetch Node com redirect oficial permitido
sem compartilhar cookies e cache seletivo para não publicar WIP alheio. Autoridade no README/ledger.
