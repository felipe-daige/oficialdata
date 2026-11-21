---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [provedor, tjpr, scmpp, projudi, processos]
---

> **Memória do tribunal:** [TJPR](README.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TJPR — SCMPP/Projudi oficial

## Correção da paginação em 2026-09-23

- [x] A relação chegava cortada na página 1 sem aviso: o provider entregava `total`/`tem_mais_paginas`, e a base e-SAJ (`EsajProcessosFonteBase::mapearSucesso`) lê `total_encontrado`/`paginas`/`pagina_atual`. Copel no 1º grau (30.467 processos, 1.524 páginas) aparecia como "17 processos", sem oferta de páginas. Hoje o parser lê a página atual (`<b>N</b>` do `#navigator`) e a última (maior link do navegador), a fonte declara 20 por página e a oferta de `ExpansaoPaginasService` aparece. Página pedida ≠ devolvida vira `retry`, nunca página coletada. Testes: `tests/Unit/Advocacia/ProjudiPublicoProviderTest.php`.
- [x] 2026-09-24 — O parser descartava as linhas `<em class="attention">` (3 de 20 na Copel): cada página saía com 17 processos. Hoje aceita `normal|attention`.
- [x] 2026-09-24 — Página N medida ao vivo: a busca nova respeita `processoPageNumber`, ~15 s por página ([smokes](scmpp-smokes.md)).
- [x] 2026-09-24 — Página N>1 reaproveita a sessão da busca, como no TJGO: POST no `_tj` do `#navigator` com os cookies e o IP residencial guardados (`projudi:sessao:*`, `consultas.providers.projudi.sessao_ttl_min`, 15 min). Sem captcha, ~5 s e R$ 0 de provedor por página, contra ~19 s, R$ 0,03 e ~1 recusa por score em 3. Sessão vencida cai na busca completa, que guarda uma nova. Só a busca completa ainda pode perder o captcha; a página perdida é estornada ([smokes](scmpp-smokes.md)).

## Correção da integração em 2026-09-21

- [x] Lote 700: ambos os graus falharam antes da chamada externa porque `ProjudiPublicoProvider` não implementava `ConsultaProvider`. Interface e `nome()` adicionados; teste de regressão cobre `ProviderResolver` → `ProviderObservado`, caminho usado pelos jobs. Lote original sem cobrança e sem consulta ao TJPR.

## Documentos neste diretório

- [Catálogo](scmpp-catalogo.md): serviços e custo.
- [Smokes](scmpp-smokes.md): evidência operacional.

## 🟢 Duas frentes do TJPR — leia isto primeiro

O TJPR tem DOIS caminhos, e eles não se confundem:

| | **SCMPP / Projudi oficial** (abaixo) | **Consulta PÚBLICA do Projudi** (esta seção) |
|---|---|---|
| Transporte | SOAP MNI (`consultarProcesso`) | HTTP web (`consultaPublica.do`) |
| Descobre por CPF/CNPJ? | ❌ **só por número CNJ** | ✅ **sim** (é o que vende) |
| Credencial | exige `idConsultante`/senha (§5º descumprido) | **nenhuma** — só o reCAPTCHA |
| Estado | construído, **bloqueado** em credencial | provas históricas positivas; disponibilidade governada pelo canário/catálogo, conforme go-live abaixo |

### A consulta pública — construída e homologada em 2026-09-21

Revisão de 01/11/2026 para o kit CNPJ: a prova por grau abaixo autoriza apenas a relação pública,
com limites de paginação e sem movimentações. Não é homologação de carteira integral nem
revalidação da disponibilidade atual. Seleção depende do catálogo da conta; CPF fica adiado.

Provider `ProjudiPublicoProvider`; fontes `TjprProjudi{Primeiro,Segundo}GrauFonte` (`projudi/tjpr/{grau}`,
CNJ `8.16`); parser `App\Services\Consultas\Projudi\ProjudiResultadoParser`. Reusa o contrato
`data[0].processos[]` (persistência/teto/cobrança/estorno) como a família eproc.

🔴 **O muro é o reCAPTCHA Enterprise por SCORE.** Do datacenter, todo token é recusado
(`"Verificação do Captcha inválida"`); pela **saída residencial** passa. Por isso a fonte **só fica
`pronta()` com `rpa.proxy_residencial.ativo`** (trava no `ProjudiProcessosFonteBase::pronta()` e no
provider), e form+captcha+POST correm na MESMA sessão residencial pegajosa. Captcha resolvido por
`CapSolver::resolverRecaptchaV2Enterprise()` (task `ReCaptchaV2EnterpriseTask`, `isInvisible`,
`pageAction=actre_consulta_publica`, proxy residencial). Custo: 1 token (~R$ 0,03) por consulta.

**Homologação ao vivo (via `php artisan projudi:smoke`, sem cobrar/persistir):** CNPJ da Copel,
1º grau → 17 processos, `total=30467`; 2º grau → 17, `total=13826`; `parte_consultada` resolvida
inclusive com os rótulos do 2º grau (Recorrente/Recorrido/Terceiro). Taxa ~2/3 por tentativa (variância
de score — o auto-retry do job absorve). ⚠️ **Os 3 retries que essa conta pressupõe só passaram a
existir em 2026-09-21**: o teto do auto-retry era o GLOBAL de 2, e com ele o Projudi entregava
~89%, não ~96%. Hoje as duas fontes têm teto próprio em `consultas.retry.auto.por_fonte` —
mexer nisso exige ler [`../../plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md`](../../plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md)
§"Teto por fonte", que explica por que subir o global seria desperdício. Testes: `tests/Unit/Advocacia/ProjudiPublicoParserTest.php`
(fixtures reais 1g/2g) e `tests/Feature/Advocacia/ProjudiFonteTest.php` (trava do residencial). Ver
[smokes](scmpp-smokes.md).

**Limite conhecido:** a lista traz número, classe, assunto, distribuição, ficha (`_tj`) e as partes
QUE O PORTAL LISTA; movimentos e partes faltantes moram na ficha — completação é passo à parte (como
no eproc, `FonteFichaCompletavel`), ainda não implementada.

### 🟢 GO-LIVE feito em 2026-09-21 — NO AR sob governo do canário

Gate ligado (`PROJUDI_TJPR_1G/2G_HABILITADO=true`, nas 2 listas de venda) + config:cache nos 5 +
queue:restart. A disponibilidade DIÁRIA é do **canário** (`consulta:canario-projudi`, a cada 6h, só sonda quando down):
religa quando o pool BR passa, tira quando queima (breaker/`FonteSaudeService`). Egresso residencial
BR (o mobile 1GB comprado não é usado). Linhas `integracao_status` criadas (pré-requisito do breaker).
⚠️ **Conferência formal (fidelidade campo a campo, CPF, positivo×negativo) ainda recomendada** —
smoke/e2e exercitam o pipeline, não substituem a conferência. Ver [smokes](scmpp-smokes.md).

<details><summary>Checklist original (cumprido)</summary>

1. **Conferência** no padrão [`conferencia-tribunais.md`](../../verticais/advocacia/conferencia-tribunais.md):
   cobertura, fidelidade campo a campo contra a ficha, desfecho; um POSITIVO por CPF e a distinção
   positivo/negativo. Rodar smoke **não** é conferir.
2. `.env`: `PROJUDI_TJPR_1G_HABILITADO=true` e `PROJUDI_TJPR_2G_HABILITADO=true` (append via `sudo tee -a`).
3. `config:cache` como www-data em **app, worker(s) e scheduler** + `queue:restart` (o worker carrega
   o `FonteRegistry` na memória — sem reciclar, `pronta()` fica falso e o lote cobra sem entregar).
4. Adicionar `tjpr_projudi_primeiro_grau`/`_segundo_grau` a **`$fontesPublicasValidadas`** E
   **`$fontesPesquisaProcessual`** em `config/advocacia.php` (as duas listas de VENDA — hoje o TJPR
   está fora delas, como o TJRS). Metadados (esfera, escada, sinônimos) já estão lá.
5. Confirmar `pronta()===true` DENTRO do worker novo e a vitrine por `CatalogoFontesAvulsas::grupos()`.
</details>

## Contrato verificado

[Manual oficial](https://www.tjpr.jus.br/documents/d/planejamento/servico-de-consulta-as-movimentacoes-processuais-publicas-automatizado-scmpp-pdf) e [WSDL de produção](https://projudi.tjpr.jus.br/projudi_consulta/webservices/projudiIntercomunicacaoWebService222?wsdl), lidos em 2026-09-20. MNI 2.2.2, SOAP 1.1, operação `consultarProcesso`. Não usa DataJud ou DJEN.

O WSDL exige `idConsultante` e `senhaConsultante`, apesar de o manual dizer “Manifestante”. Senha = MD5(código privado + data `yyyyMMdd` de São Paulo). Enviados: `numeroProcesso`, `movimentos=true`, `incluirCabecalho=true`, `incluirDocumentos=false`. Esse é o contrato técnico legado; não é fundamento para exigir novo cadastro do usuário.

Namespaces: operação `http://www.cnj.jus.br/servico-intercomunicacao-2.2.2/`; parâmetros `http://www.cnj.jus.br/tipos-servico-intercomunicacao-2.2.2`; dados `http://www.cnj.jus.br/intercomunicacao-2.2.2`.

## Norma e comportamento de produção (2026-09-20)

A [Resolução 532-OE, de 23/03/2026](https://portal.tjpr.jus.br/pesquisa_athos/anexo/7150778), art. 5º §5º, determina que o acesso “prescindirá de prévio cadastramento ou do uso de login e senha”. Entretanto, os dois endpoints de produção testados retornam `sucesso=false`:

- Sem elementos de credenciais: `Usuário web service ou login não informado.`
- Credenciais vazias: `Usuário web service ou login não informado.`
- Credenciais inventadas: `Usuário não encontrado.`

O WSDL exige ambos os campos. Não foi localizada página pública de cadastro; não solicitar senha pessoal do Projudi. O contato com SETI deve pedir cumprimento do §5º e indicação do endpoint/configuração de acesso anônimo, anexando essas respostas como evidência. Não afirmar que nenhum endpoint anônimo existe apenas com base nesses testes. O §6º determina ocultar complementos de movimentações nas consultas públicas automatizadas.

## Implementação e limites

`TjprScmppProvider`, `Scmpp/ProcessoParser` e duas fontes `TjprScmpp*GrauFonte` adaptam o retorno para `data[0].processos[]`, reaproveitando persistência, acompanhamento, cobrança e estorno existentes.

Só por número CNJ: **não oferece descoberta por CPF/CNPJ** e não entra na vitrine dessa busca. Capa, nomes das partes/advogados, valor da causa, órgão, assuntos e movimentos públicos passam por allowlist. Classe/assunto nacionais sem descrição chegam como códigos. Não persiste sexo, raça, parentesco, e-mail ou endereços pessoais. Ordena movimentos do mais recente ao mais antigo. Complementos são descartados pelo parser conforme §6º da Resolução 532-OE, mesmo se recebidos no SOAP.

Sigilo, `sucesso=false`, Fault, HTML, XML inválido e número divergente geram `retry`, jamais “nada consta”. DTD/entidades externas recusados. Não retorna envelope ou mensagem de autenticação nos erros.

Peças binárias não são baixadas. No 2º grau, sem `#sequencial`, o serviço retorna o recurso raiz de maior sequencial; **não enumeramos todos os recursos da árvore**. Não anunciar integralidade das peças ou de todos os recursos associados.

## Operação

- `TJPR_SCMPP_HABILITADO=false` por padrão.
- `TJPR_SCMPP_ID_CONSULTANTE` e `TJPR_SCMPP_CODIGO`: segredos do credenciamento; nunca registrar em doc/log.
- `TJPR_SCMPP_TIMEOUT=40`; endpoints por grau em `config/consultas.php`.
- Sem credencial a fonte não fica pronta, impedindo venda antes do débito.
- O [portal público](https://consulta.tjpr.jus.br/projudi_consulta/) (reCAPTCHA Enterprise) **já foi medido e AUTOMATIZADO** — é a "Consulta PÚBLICA do Projudi" no topo deste doc (`ProjudiPublicoProvider`), que descobre por CPF/CNPJ. O fallback assistido do SCMPP deixou de ser a única saída.

## Fases e testes

- [x] Contrato, adaptador, registro, gates e testes sem rede.
- [ ] Esclarecimento da SETI sobre acesso anônimo (§5º) e consulta real positiva nos dois graus.
- [ ] Homologar captura inicial, reconsulta e diferença de movimentos antes de ativar.

`TjprScmppTest` e `ProcessosSulTest`: XML **sintético derivado do WSDL**, não fixture de produção.

## Log

- 2026-09-24 — Página N reaproveita a sessão da busca (sem captcha, ~5 s, R$ 0); conferido ao vivo.
- 2026-09-24 — Parser lê as 20 linhas da página (linhas `attention` eram descartadas); página N medida ao vivo, ~15 s.
- 2026-09-20 — SCMPP integrado ao motor com habilitação condicionada a credenciamento/homologação; fallback assistido e limites documentados.

- 2026-09-20 — Norma confrontada com SOAP real: dois endpoints ainda exigem identificação; gates mantidos desligados, contato passa a solicitar cumprimento do §5º.
