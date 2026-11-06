---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [judicial, tribunal, tjes, rpa, sessao]
---

# TJES — cobertura processual (perfil preparado, login do Felipe pendente)

[Visão geral](README.md) · [Fontes](fontes.md) · [Smokes](smokes.md) ·
[DJEN por número e nome](../../produtos/monitoramento-processos/djen-por-numero-e-nome.md)

## Por que o ES precisa de sessão, e os outros PJe não

Nos outros tribunais o PJe entra por **caminho público**: `PjeConsultaPublicaProvider` (TJDFT,
TJBA, TJMG — a Consulta Pública do tribunal, sem login) ou a **API `pjekz`** (os TRTs, leitura por
número). O TJES fechou os dois:

- `ConsultaPublica/listView.seam` → **`300`**: *"a consulta deve ser realizada na base nacional do
  CNJ"* → `portaldeservicos.pdpj.jus.br` (gov.br);
- `login.seam` e `ConsultaProcesso` → **`405` + verificação humana** (CloudFront);
- PJe é **2.6.1 clássico** (Seam): `pjekz` → `404`, `/pje/api/v1/...` → `404`;
- não existe host separado de 2º grau (`pje2g`, `pjesg`, `pje1g`, `eproc`, `projudi` do TJES **não
  resolvem** no DNS — medido em 05/11/2026).

Logo, no ES o acervo por documento só existe **logado**.

## O que já cobre o ES sem sessão nenhuma

| Caminho | Entrega | Estado |
|---|---|---|
| **Certidões** (3 chaves) | nada consta / impedimento com contagem | 🟢 vendendo |
| **DJEN por número** | intimações com data (o que move prazo) | 🟢 `djen:varrer-numeros` |
| **DJEN por nome** | processos onde o nome foi intimado, com `confianca` | 🟢 `djen:descobrir-por-nome` |
| **DataJud por número** | andamentos oficiais | 🟡 índice `api_publica_tjes` existe; 429/timeout em 05/11 |

## Perfil preparado em 05/11/2026 — falta só o login humano

Decisão do Felipe no mesmo dia: **login por certificado A1** (não gov.br) e **solver autorizado**
para a verificação de entrada.

| Peça | Onde |
|---|---|
| Chrome dedicado | `oficialdata-rpa-1`, display **`:94`**, VNC **5906** (porta de entrada é passo humano no host) |
| Perfil | **`/estado/chromes/pje-tjes/perfil`** — em VOLUME, sobrevive a recreate (ao contrário do `:92`, que vive em `/tmp`) |
| Certificado | A1 da PJ já importado no NSS DB do contêiner; política `AutoSelectCertificateForUrls` ganhou `pje.tjes.jus.br` e `[*.]tjes.jus.br` (no `Dockerfile` **e** no arquivo do contêiner, sem recreate) |
| CDP | **WebSocket consentido**: lançado SEM `--remote-debugging-port`, com a pref `devtools.remote_debugging.user-enabled` no perfil — lição de 04/11, a flag na linha de comando é o que faz portal recusar login humano |
| Catálogo | `CatalogoSessoes`: Chrome `pje_tjes` + sessão `pje_tjes` (sinal `pjetjes`), já visíveis no painel de sessões |

**Ritual do primeiro login:** VNC no `:94` → passar a verificação humana → entrar por certificado
digital (a política escolhe o A1 sozinha, sem modal nativo).

⚠️ Divergência anotada no caminho: o arquivo de política do CONTÊINER tinha **6** padrões e a receita
do `Dockerfile` tem **11** (faltam ali os de RI Digital, ONR e Prefeitura de SP). Não mexi nos
outros; quem for rebuildar o `rpa-1` ganha a lista completa.

## Pendências

- [ ] **Primeiro login do Felipe** no VNC `:94` (verificação humana + certificado).
- [ ] Alvo do PJe no keep-alive (`login-humano-vnc.sh manter`) — a sessão Seam cai por inatividade
      (~30 min); o certificado **não** impõe teto de janela como o gov.br.
- [ ] `pje-tjes-relogar.mjs`: relogin por A1 sem humano, espelhando o `govbr-relogar.mjs`. Com o
      solver autorizado, a verificação de entrada deixa de exigir pessoa.
- [ ] Atendente de leitura: por número (capa, partes, movimentos) e a busca por documento do PJe
      logado — é o que fecha o processual do ES.
