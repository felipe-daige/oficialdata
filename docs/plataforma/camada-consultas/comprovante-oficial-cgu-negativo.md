---
status: congelado
atualizado: 2026-09-09
owner: OficialData
tags: [plataforma, camada-consultas, sancao, cgu, portal-transparencia, comprovante, rpa]
---

> ⛔ **CONGELADO em 2026-09-09 — não vai avançar.** Decisão de produto (Felipe): o comprovante só
> interessa quando é **PDF oficial da fonte** ou **print de um resultado POSITIVO**. Um print da
> busca vazia ("nada consta") não tem valor para o cliente, e o PDF sintético já cobre o registro
> mínimo. Portanto o desfecho NEGATIVO das fontes da CGU **fica no comprovante sintético** e não
> haverá print da tela nesse caso. Este documento permanece como registro da análise e do desenho,
> caso a decisão mude.

# Comprovante oficial da CGU no desfecho NEGATIVO (Parte 2 — congelada)

Spec para estender o comprovante impresso do Portal da Transparência (hoje só no POSITIVO —
[`fontes-sancao-caminho-proprio.md`](fontes-sancao-caminho-proprio.md) §7.1) ao desfecho **NEGATIVO**
de CEIS, CNEP, CEPIM e leniência. O CEAF fica de fora, por construção (§ "CEAF").

## Contexto

Regra do produto (Felipe, 2026-09-09): o comprovante de consulta é, nesta ordem,

1. **o PDF oficial da fonte**, quando o órgão emite um (TCU, CND Federal/Estadual/Municipal…);
2. **o print via RPA da tela de resultado da origem**, quando não há PDF oficial;
3. **o PDF sintético nosso** — só como rede de segurança, quando 1 e 2 falham.

A família CGU não tem (1): a API de dados abertos devolve JSON e não existe certidão por ela. Então
o alvo é (2). No **positivo** isso já vale para as 5 fontes desde 2026-09-09 (`ComprovanteOficialCgu`
+ trait `AdotaComprovanteOficialCgu`): o RPA imprime a **página de detalhe da sanção**.

No **negativo**, hoje, sai (3): `ProcessarConsultaJob` monta o PDF sintético com a procedência da
chamada de API (URL + SHA-256). Falta o print da tela da origem — que no negativo não pode ser a
página de detalhe (não existe sanção), e sim a **página de resultado da busca por documento**,
mostrando "Nenhum registro encontrado". Para CEIS/CNEP/CEPIM/leniência o CPF/CNPJ **não é
mascarado** no portal, então a busca por documento é possível e honesta.

## Objetivo

No desfecho `nao_encontrado` das 4 fontes não-CEAF (ramo `provider() === 'portal_transparencia'`),
entregar como comprovante o **print da página de busca do Portal da Transparência filtrada pelo
documento do alvo**, com o resultado vazio visível. Best-effort: se qualquer etapa falhar, cai no
sintético, sem mudar veredito nem derrubar a consulta paga.

## Estado atual / peças reaproveitáveis

| Peça | O que já faz | O que muda na Parte 2 |
|---|---|---|
| `PortalTransparenciaProvider::consultar()` | No `$itens === []` devolve `RespostaProvider('nao_encontrado', …)` sem `arquivo_rpa` | Tentar o comprovante por documento e threa­dar `arquivo_rpa` nesse retorno |
| `ComprovanteOficialCgu` | `paraSancao()` — localiza a sanção pelo par (nome, doc) e imprime a **página de detalhe** | Novo método `paraNadaConsta($cadastro, $documento, $rotulo)` — busca por documento, confirma vazio, imprime a **página de busca** |
| `PortalSancaoLocalizador` | `detalhe()` lê o endpoint JSON `/sancoes/consulta/resultado` pelo RPA e casa (nome, miolo) | Novo método que monta a **URL humana** de busca por documento e confirma que o JSON veio vazio antes de mandar imprimir |
| `docker/rpa/src/portal-transparencia.js` `imprimirPortal` | Imprime **qualquer** URL do host `portaldatransparencia.gov.br` (confinada por `alvoDoPortal`) | Sem mudança de código — recebe a URL humana de busca em vez da de detalhe |
| `AdotaComprovanteOficialCgu` (Fonte) | Carrega `$raw['arquivo_rpa']` → bloco, em qualquer `$status` | Confirmar que carrega também no bloco `Negativa` (o `isset($out[chave])` já cobre; validar em teste) |
| `ProcessarConsultaJob` ~1247 | Adota `arquivoDoRpa()` **só se `$statusFonte === 'sucesso'`** | Verificar o `$statusFonte` de um `nao_encontrado` da família (provável `sucesso`, veredito `Negativa`); se não for, alargar o gate para incluir `Negativa`/`NAO_ENCONTRADO` |

## Design

### 1. `PortalSancaoLocalizador` — busca por documento + URL humana

- **JSON (confirmação de vazio):** a mesma rota `/sancoes/consulta/resultado`, trocando o filtro
  `nomeSancionado` por `cpfCnpj={documento}` (o campo medido — `termo` a página ignora). Se voltar
  ≥ 1 linha, **abortar** (`null`): imprimir "nada consta" enquanto a origem tem registro seria
  mentira; o veredito Negativa e a linha da API já estão em conflito e isso é bug, não comprovante.
- **URL humana (o que se imprime):** medir ao vivo o endereço da SPA de resultado
  (provável `https://portaldatransparencia.gov.br/sancoes/consulta?cadastro={N}&cpfCnpj={doc}` ou
  `.../sancoes?…` — **não** o `/resultado` que devolve JSON). É o parâmetro desconhecido da spec.
- Reaproveitar `PortalWafToken` (cookie do AWS WAF, proxy BR obrigatório) e o `buscar()` pelo
  navegador — o WAF recusa `Http::get` com o mesmo cookie.

### 2. `ComprovanteOficialCgu::paraNadaConsta()`

```
paraNadaConsta(string $cadastro, string $documento, string $rotulo): ?string
```

- Gate: `config('consultas.providers.portal_transparencia.comprovante_oficial')` (o mesmo do
  positivo) **e** um sub-gate próprio se quisermos ligar o negativo separado —
  `…comprovante_oficial_negativo`, default `false`, para faseamento sem deploy.
- Fluxo: token WAF → confirma JSON vazio por documento → imprime a URL humana → devolve o caminho
  `rpa/portal-transparencia/…pdf` ou `null`.
- `try/catch` total, `Log::warning`, nunca lança (idem `paraSancao`).

### 3. `PortalTransparenciaProvider::consultar()`

No ramo `$itens === []`, antes do `return RespostaProvider('nao_encontrado', …)`:

```php
$arquivo = $endpoint->familia() === 'ceaf'
    ? null
    : $this->comprovante()->paraNadaConsta($endpoint->chaveFonte(), $doc, $endpoint->chaveFonte().'-'.$doc);

if ($arquivo !== null) {
    $envelopeVazio['arquivo_rpa'] = $arquivo;   // hoje o retorno usa ['data' => [], 'data_count' => 0]
}
```

O `RespostaProvider` do `nao_encontrado` precisa carregar esse envelope (hoje ele passa
`['data' => [], 'data_count' => 0]` literal).

### 4. Fonte + Job

- `AdotaComprovanteOficialCgu::normalizar()` já copia `arquivo_rpa` para o bloco em qualquer status,
  desde que `$out[$this->chave()]` exista — e existe no `nao_encontrado` (`blocoFiltrado`). Cobrir
  com teste explícito.
- Se o `$statusFonte` do job para esse caso não for `sucesso`, alargar o gate de adoção
  (`ProcessarConsultaJob` ~1247) para aceitar o veredito `Negativa`. **Verificar antes de assumir.**
- Quando o print entra, o job já apaga `comprovante_sintetico` e promove o arquivo (`~1269`).

## CEAF — fora do negativo, por construção

O CEAF mascara o CPF **dos dois lados** no portal (`***.435.151-**`), então:

- não há busca por documento — o cadastro publica o CPF mascarado;
- uma busca por **nome** que volta vazia não afirma "este CPF não está no CEAF" (homônimo, e a
  origem nunca fez essa afirmação).

Logo o CEAF no negativo **continua no sintético**, que traz URL + SHA-256 da chamada de API feita
pelo CPF inteiro. Decisão registrada (já valia para o positivo).

## Recon ao vivo (antes de codar) — por fonte

Gasta ~US$ 0,002 de CapSolver por token; a CGU é gratuita. Comando:
`php artisan portal-transparencia:comprovante {cadastro} "{nome}" {documento}` (hoje só localiza/
imprime detalhe — estender com `--nada-consta` ou criar `portal-transparencia:comprovante-negativo`).

Medir, para CEIS, CNEP, CEPIM, leniência:

1. **URL humana** da página de resultado da busca (a incógnita nº 1).
2. Que o filtro `cpfCnpj` funciona na busca por documento e que resultado vazio **renderiza**
   "Nenhum registro encontrado" (a SPA precisa terminar o AJAX dentro da janela `espera` do
   `imprimirPortal`).
3. Um documento **limpo** por família (nada consta) e um **sujo** (consta) para os dois caminhos.
4. Confirmar de passagem o par (nome, documento) do POSITIVO de CEPIM e leniência — o
   `nomesSancionados()` do provider tem ramo `default`/`cepim` não verificado campo a campo; se
   estiver errado, o positivo dessas duas cai no sintético (sem dano, mas é o que resta fechar do
   positivo).

## Testes

- `PortalSancaoLocalizador`: busca por documento monta a URL com `cpfCnpj=` e `cadastro=N`; JSON com
  ≥ 1 linha → `null` (não imprime); JSON vazio → devolve a URL humana.
- `ComprovanteOficialCgu::paraNadaConsta`: gate desligado → não chama solver; JSON vazio → imprime e
  devolve o caminho; exceção do RPA → `null`, não lança.
- `PortalTransparenciaProvider`: `nao_encontrado` das 4 famílias sai com `arquivo_rpa` no envelope;
  `ceaf` no `nao_encontrado` **nunca** tenta.
- Fonte: `normalizar(..., 'nao_encontrado')` com `arquivo_rpa` → bloco `Negativa` carrega a chave e
  `arquivoDoRpa()` a devolve (parametrizado nas 4).
- Job: `nao_encontrado` com `arquivo_rpa` adota o PDF e apaga `comprovante_sintetico`.
- 🔴 Testes que exercitam o caminho POSITIVO/impressão precisam de `config([...])` — a flag é
  neutralizada no contêiner de teste (`PORTAL_TRANSPARENCIA_COMPROVANTE_OFICIAL: "false"`).

## Decisões em aberto

- Sub-gate `…comprovante_oficial_negativo` separado, ou reusar o mesmo do positivo? (Faseamento vs.
  simplicidade.)
- Estender o comando de smoke existente ou criar um irmão para o negativo.
- URL humana de resultado da busca — **bloqueia a implementação**, depende do recon.

## Log de progresso

- **2026-09-09** — Spec criada. Parte 1 (positivo das 4 irmãs) entregue e verificada; esta é a
  Parte 2. Nada implementado.
