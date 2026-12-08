---
status: em-andamento
atualizado: 2026-09-29
owner: OficialData
tags: [plataforma, camada-consultas, sancao, integridade, tcu, cgu, portal-transparencia, ibama, pgfn]
---

> 🟢 **NO AR desde 2026-09-04.** Pacote TCU + CEAF implementado, testado ao vivo (§6 e §7) e
> **flipado em produção pelo Felipe** — `certidao_tcu`/`tcu_cni_inidoneo`/`tcu_cni_inabilitado` →
> `tcu_certidoes`; `ceaf` → `portal_transparencia`. Confirmado via tinker + smoke pós-flip:
> `provider()`/`pronta()` corretos nos 4, `config:cache` refeito em app+3workers+scheduler,
> `queue:restart` disparado. **Ainda não commitado** (árvore compartilhada, Felipe revisa o código
> quando quiser).
>
> 📄 **2026-09-05 — as 4 voltaram a entregar o DOCUMENTO DA ORIGEM, e as duas flags estão LIGADAS
> em produção.** As 3 do TCU emitem o PDF do próprio órgão, de graça, com código de controle
> (§6.1). O CEAF, que não tem certidão em lugar nenhum, entrega a página de detalhe do Portal da
> Transparência impressa pelo contêiner de RPA — a mesma peça que a revenda vendia como
> `site_receipt`, agora pela nossa mão (§7.1). O comprovante sintético virou rede de segurança, não
> a entrega.
>
> Estado: `TCU_CERTIDOES_EMITIR_PDF` (padrão ligado) e
> `PORTAL_TRANSPARENCIA_COMPROVANTE_OFICIAL=true` no `.env` (Felipe, 2026-09-05), com
> `config:cache` em app + 3 workers + scheduler e `queue:restart`. Imagem do RPA:
> `oficialdata-rpa:1.7.0`. **Não commitado** — árvore compartilhada.

# Fontes de sanção/integridade — caminho próprio vs revenda paga

Levantamento (2026-09-04) pra decidir onde vale trocar InfoSimples/Direct Data por integração
própria nas 26 fontes de sanção/passivo/ambiental da vertical advocacia. Motivado por pergunta direta
sobre uso real em produção — ver `consulta_resultados.resultado_dados->'consultas_realizadas'`.

## 1. As 9 que JÁ são fonte própria (não fazem parte do levantamento de dificuldade abaixo)

**5 desde antes deste doc:** `CeisFonte`, `CnepFonte`, `CepimFonte`, `LenienciaFonte` rodam via
`provider() === 'portal_transparencia'` (API oficial e gratuita da CGU) — contrato completo em
[`../../provedores/portal-transparencia/README.md`](../../provedores/cgu/portal-transparencia.md).
`ImprobidadeFonte` roda via `provider() === 'cnj_improbidade'` (RPA que resolve reCAPTCHA v2 do portal
oficial do CNJ) — contrato em
[`../../provedores/cnj-improbidade/README.md`](../../provedores/cnj/improbidade.md).

**+4 implementadas e flipadas por este doc, NO AR desde 2026-09-05:** `CertidaoTcuFonte`,
`TcuCniInidoneoFonte`, `TcuCniInabilitadoFonte` (`provider() === 'tcu_certidoes'`, API pública do TCU
sem autenticação) e `CeafFonte` (`provider() === 'portal_transparencia'`, 5ª fonte da família CGU) —
ver §6 e §7 abaixo pro detalhe de implementação, e o banner no topo pro estado do flip.
`TcuCnpFonte` (`tcu_cnp`) entrou em 2026-09-29 pelo mesmo provider — ver o Log.

🔴 **Lição que gerou este doc:** `extends FonteListaInfoSimples` na declaração da classe NÃO diz
quem serve o dado — é só o shape do envelope. O provider real só aparece rodando
`(new Fonte)->provider()` (ou lendo `config('consultas.<chave>_provider')` no worker). As 4 acima
foram inicialmente lidas como "100% InfoSimples" por um agente que só olhou a herança da classe.

**Uso real em produção (`consulta_resultados`, 236 linhas, 2026-09-04):** CEIS 22 · Improbidade 21 ·
CNEP 19 · PGFN Devedores 19 (não é fonte própria, ver §4) · CEPIM 3 · Leniência 3 · Protestos 4 · todo
o resto = **zero**.

## 2. Motores reutilizáveis hoje no projeto

| Motor | Onde | Forma | Quando serve |
|---|---|---|---|
| `PortalTransparenciaProvider` + `PortalTransparenciaTradutor` | `app/Services/Consultas/Providers/` | HTTP direto, API REST/JSON oficial, sem browser | Origem tem API pública documentada, parâmetro é CPF/CNPJ |
| `CnjImprobidade/*` (`CnjImprobidadeSessao`, `CnjCertidaoEmissor`, `CnjResultadoParser`) + `CnjImprobidadeProvider` | `app/Services/Consultas/CnjImprobidade/` | HTTP puro (SEM chromium) — `CookieJar` por consulta + `RecaptchaV2Cascata` (2Captcha+CapSolver em corrida) resolve o reCAPTCHA v2 checkbox, depois bate um endpoint sajax legado do CNJ | Origem é portal com reCAPTCHA v2 "checkbox" simples, sem SPA pesada |
| `docker/rpa` (framework compartilhado) | `docker/rpa/src/` (`navegador.js`, `perfil-humano.js`, `certificado.js`, `sessao.js`, `captura.js`) | Browser real (Puppeteer `connect`, nunca `launch`; clique via `page.mouse`) rodando como API própria atrás de fila do Laravel | Origem exige SPA/JS pesado, hCaptcha ou reCAPTCHA Enterprise, ou mTLS com A1 |
| Raspagem HTTP simples tipo CETESB (`app/Services/Consultas/Cetesb/`, `CetesbLicenciamentoFonte`, `SiamProcessosFonte`) | `app/Services/Consultas/Fontes/Advocacia/` | `Http::` direto contra portal legado sem captcha | Portal estadual antigo (ASP/webforms), formulário simples, sem anti-bot |
| Nenhum — motor NOVO necessário | — | Ingestão periódica de arquivo público (CSV/XML/PDF) + índice local + matching (exato por documento, ou fuzzy por nome) | Origem só publica lista em lote, sem consulta ao vivo por CPF/CNPJ |

## 3. Classificação das 21 fontes restantes

### 🟢 BAIXA — motor já existe, é ~endpoint novo no mesmo cliente

| Slug | Fonte oficial gratuita | Endpoint medido | Motor |
|---|---|---|---|
| `certidao_tcu` | TCU, **sem autenticação**, testado AO VIVO | `GET https://certidoes-apf.apps.tcu.gov.br/api/rest/publico/certidoes/{cnpj}` — devolve as 4 bases (TCU Inidôneos, CNIA/CNJ, CEIS, CNEP) com status por base, mesmo shape que `CertidaoTcuFonte`/`Concerns\BasesConsultadas` já esperam | Provider novo, molde `PortalTransparenciaProvider` |
| `tcu_cni_inidoneo` | TCU, sem autenticação | `POST https://certidoes.apps.tcu.gov.br/api/publico/responsaveis-inidoneos` (filtro nome/CPF/CNPJ/UF/município) | Mesmo provider novo do item acima |
| `tcu_cni_inabilitado` | TCU, sem autenticação | `POST https://certidoes.apps.tcu.gov.br/api/publico/responsaveis-inabilitados` (PF only — bate com `aceitaPessoa()` atual) | Mesmo provider novo |
| `ceaf` | Portal da Transparência, mesma API/chave já em uso | `GET /api-de-dados/ceaf` (param `codigoSancionado`, PF-only) — confirmado no OpenAPI oficial | `PortalTransparenciaProvider` (reaproveita cliente/chave existente) |

**As 4 saem com 1 provider novo (`TcuCertidoesProvider`) + 1 endpoint a mais no cliente que já existe
(Portal da Transparência).** Prioridade nº 1.

### 🟡 MÉDIA — precisa de recon/Fase-0, ou motor novo mas tecnicamente simples

| Slug | Achado | Pendência |
|---|---|---|
| `tcu_cnp` | ✅ **Implementada 2026-09-29** — `POST certidoes.apps.tcu.gov.br/api/publico/certidoes/processos/{pessoa-juridica\|pessoa-fisica}` + Altcha, R$ 0 | Ver Log de 2026-09-29 |
| `pgfn_devedores` | **Recon feito em 2026-09-25 — ver §8.** Portal ao vivo tem hCaptcha validado no servidor; **dados abertos trimestrais da PGFN** entregam a base inteira de graça (CNPJ completo, CPF mascarado) | Decidir entre ingestão trimestral (§8, recomendada) e robô com hCaptcha |
| `cenprot_sp_protestos` | `protestosp.com.br/consulta-gratuita-de-protesto`, público, sem captcha aparente | Confirmar se o payload grátis tem a mesma profundidade (endereço/telefone/cartório) que a InfoSimples paga |
| `sefaz_mg_protesto` | ✅ **NO AR 2026-10-01** pelo SIARE (`siare_mg`), sem captcha: [`rpa/siare-mg-protesto.md`](../../provedores/sefaz-mg/siare-mg-protesto.md) | O alerta de `CAPTCHA=1` era da tela irmã (NCM). A do protesto vem com o bloco de captcha vazio |
| `ibama_debitos` (SICAFI) | Sem reCAPTCHA nas páginas estáticas checadas | Confirmar no POST real — checagem estática não roda JS |
| `ibama_regularidade` (CTF) | Idem | Idem |
| `sit_trabalho_escravo` | **Não é API/portal de consulta** — é PDF/XLS/CSV do MTE, ~2×/ano | ✅ Código pronto em 07/12/2026: provider `listas_publicas`, ligar por `.env` ([listas-publicas.md](listas-publicas.md)) |
| `tce_sp_apenados` | Portal público (`tce.sp.gov.br/pesquisa-relacao-apenados`), sem indício de captcha na doc | Não confirmado ao vivo (bloqueio de rede do ambiente de teste) |
| `mandado_prisao` (BNMP/CNJ) | Infra CARA já existe e roda em produção (`RecaptchaV2Cascata` + sessão + arquivamento, do motor de Improbidade) | Contrato do BNMP é outro (SPA Angular + API JSON, busca por estado/município/órgão, não claramente por CPF) — precisa de Fase 0 dedicada, igual à que gerou `cnj-improbidade.md` |

### 🔴 ALTA

| Slug | Por quê |
|---|---|
| `ibama_autuacoes` / `ibama_embargos` | Portal NOVO (lançado 2026) com **reCAPTCHA Enterprise confirmado no HTML** — exige RPA de browser completo (`docker/rpa`, molde `cnd-federal`) |
| `ofac_sancoes` | Sem API de consulta viva — só arquivo em lote (SDN list), match por NOME (fuzzy), não CPF/CNPJ. ✅ Código pronto em 07/12/2026 com a busca por nome no mesmo modelo da revenda ([listas-publicas.md](listas-publicas.md)) |
| `onu_sancoes` | Mesma classe de problema, pior: atualização irregular (por resolução do Conselho, sem cronograma fixo). ✅ Código pronto em 07/12/2026, carga diária no-op quando não muda ([listas-publicas.md](listas-publicas.md)) |
| `icij_offshore_leaks` | Mesmo problema + dado relacional maior (entities/officers/intermediaries) + licença **CC BY-SA/ODbL** com cláusula share-alike — precisa parecer jurídico antes de indexar num produto pago. Código e carga prontos em 07/12/2026; o Felipe decidiu ligar em 08/12/2026, com atribuição em cada resultado ([listas-publicas.md](listas-publicas.md)) |

### ⛔ NÃO VIÁVEL AGORA

| Slug | Por quê |
|---|---|
| `cgu_cnc` / `cgu_cnc_agente_publico` | A Certidão Consolidada da CGU tem 5 bases; 3 (CEIS/CNEP/CEPIM) já são fonte própria, mas ePAD e CGU-PJ/Banco de Sanções são **acesso restrito por norma** (Portaria CGU 75/2023, dado correicional de agente público) — não dá pra montar "consolidado" sem elas sem vender documento incompleto como completo |
| `protestos` (nacional) | Protesto é serviço notarial delegado por ESTADO no Brasil — não existe base gratuita unificada. `cenprot_sp_protestos` (só SP) é viável isoladamente, mas não escala pro nacional sem replicar por estado |

## 4. Prioridade de implementação

1. **Pacote TCU + CEAF** (4 fontes, todas BAIXA) — 1 provider novo resolve 3, e CEAF reaproveita o
   cliente do Portal da Transparência. **Primeiro alvo de implementação.**
2. `mandado_prisao` — infra cara já paga (resolver de captcha CNJ), falta só medir o contrato do BNMP.
3. `sit_trabalho_escravo` — engine de ingestão novo, mas simples (sem captcha).

## 5. Teste e2e planejado (antes de codar)

Pra cada fonte do pacote BAIXA, rodar a consulta PAGA via InfoSimples (ground truth) e comparar depois
com o resultado do provider nativo, no mesmo alvo. Ver tabela de documentos de teste na task de
implementação (`docs/backlog.md` + este doc, atualizar ao rodar).

| Slug (catálogo) | Endpoint InfoSimples (ground truth) | Documento exigido | Preço/chamada |
|---|---|---|---|
| `certidao_tcu` | `tcu/consolidada-pj` | `cnpj` (PJ only) | ~R$ 0,20 |
| `tcu_cni_inidoneo` | `tcu/cni` + `tipo_relacao=1` | `cpf` ou `cnpj` | ~R$ 0,24 |
| `tcu_cni_inabilitado` | `tcu/cni` + `tipo_relacao=2` | **somente `cpf`** | ~R$ 0,24 |
| `ceaf` | `portal-transparencia/ceaf` | **somente `cpf`** (base é de agente público, PF-only por natureza) | ~R$ 1,00 (preço de venda; origem já é gratuita) |

Alvo sugerido pra baseline "limpo" (já usado e testado nesta investigação): CNPJ `63112970000107`
(F.D.D. Serviços, dono da conta — deu "Nada Consta" em `cgu/cnc-tipo1`/`tipo2` no smoke de
2026-07-29, bases adjacentes às do TCU). Pra `tcu_cni_inabilitado`/`ceaf` (CPF-only), falta um CPF
autorizado pra teste — pedir ao Felipe (não inventar nem usar CPF de terceiro sem autorização).

## 6. Pacote TCU — implementado (2026-09-04)

`TcuCertidoesProvider` (`app/Services/Consultas/Providers/TcuCertidoesProvider.php`) cobre as 3
fontes com uma classe só, seguindo o padrão TDD/flip staged do `PortalTransparenciaProvider`.
**Não commitado** — árvore compartilhada, Felipe revisa e decide.

- `certidao_tcu` → `provider()` lê `consultas.certidao_tcu_provider` (env
  `CONSULTAS_CERTIDAO_TCU_PROVIDER`, default `infosimples`).
- `tcu_cni_inidoneo` → `consultas.tcu_cni_inidoneo_provider` (env `CONSULTAS_TCU_CNI_INIDONEO_PROVIDER`).
- `tcu_cni_inabilitado` → `consultas.tcu_cni_inabilitado_provider` (env `CONSULTAS_TCU_CNI_INABILITADO_PROVIDER`).

Cada flag é independente (reversível sem deploy, por fonte) — `chave()`/`slug()`/`custoCreditos()`
não mudam, só o `provider()`. 20 testes novos (`TcuCertidoesProviderTest.php` +
`TcuCertidoesFonteNativaTest.php`), 1422 testes da suíte inteira passando, Pint limpo.

**Testado AO VIVO em 2026-09-04** (comando `php artisan tcu:smoke {consolidada|inidoneo|inabilitado}
{documento}`, gratuito, não persiste, não cobra):

| Comando | Documento | Resultado real |
|---|---|---|
| `tcu:smoke consolidada 63112970000107` | CNPJ F.D.D. Serviços | `sucesso`, 4 bases "NADA CONSTA" |
| `tcu:smoke inidoneo 07405573000144` | CNPJ público já sancionado (lista TCU) | `sucesso`, 1 processo, `conseguiu_emitir_certidao_negativa: false` |
| `tcu:smoke inabilitado 35935162172` | CPF público já sancionado (lista TCU) | `sucesso`, 3 processos |

`config:cache` já rodado em app + 3 workers + scheduler pra pegar as chaves novas de
`config/consultas.php` (nenhum flip ligado ainda — comportamento em produção **inalterado**, os
providers continuam `infosimples` até alguém decidir ligar).

### Como rodar o e2e comparando com a InfoSimples

1. **Ground truth (paga):** já rodado por você antes desta implementação.
2. **Caminho nativo (grátis, o comando acima):** `php artisan tcu:smoke <tipo> <documento>` no
   `oficialdata-app-1`, com o MESMO documento usado na chamada paga.
3. Comparar `resultado_consulta`/veredito base a base. Achou divergência? O `TcuCertidoesTradutor`
   está embutido no provider (não é classe separada) — ajustar `consultarConsolidada()`/
   `consultarCni()` em `TcuCertidoesProvider.php`.
4. Satisfeito? Ligar o flip (`CONSULTAS_CERTIDAO_TCU_PROVIDER=tcu_certidoes` etc no `.env`) +
   `config:cache` em app/workers/scheduler + `queue:restart` nos workers (mesmo rito do Portal da
   Transparência — `FonteRegistry` vive na memória do worker).

### O que ficou por fazer (não bloqueia o e2e, mas falta pra produção)

- ~~**Comprovante:**~~ ✅ **RESOLVIDO (2026-09-04).** As 3 fontes implementam
  `FonteSemComprovanteDaOrigem` + `colunasComprovante()`; `mapearSucesso()` espelha
  `bases_consultadas`/`processos` também sob a chave `registros` (a que `ProcessarConsultaJob` lê
  pra montar a tabela do comprovante sintético) — sem isso a tabela saía vazia mesmo num Positivo.
  Testado ponta a ponta com dado real (`certidao_tcu`, CNPJ `07405573000144`): `Positiva`,
  `bases_com_apontamento: ["Licitantes Inidôneos"]`, `registros` populado. 3 testes novos, suíte
  1435 verde.
- **`entrada_cadastro`/`saida_cadastro`:** mapeados por INFERÊNCIA semântica (trânsito em julgado →
  entrada; fim da sanção → saída) — não confirmados contra um shape de referência da InfoSimples
  campo a campo. Marcado no código; revisar se aparecer divergência no e2e.

### 6.1 O DOCUMENTO OFICIAL do TCU — no ar desde 2026-09-05

O comprovante sintético resolvia "o cliente fica sem papel", não "o cliente fica sem a peça do
órgão". Enquanto o caminho nativo entregava um PDF autorado por nós, a revenda entregava a certidão
do TCU com código de controle — regressão de qualidade escondida atrás de uma economia. **O TCU
serve o documento de graça pelas duas famílias**, medido ao vivo em 2026-09-05:

| Fonte | Como sai o PDF | Custo | Tempo |
|---|---|---|---|
| `certidao_tcu` | **MESMA URL do JSON**, só com `Accept: application/pdf` (`GET .../certidoes/{cnpj}`) | R$ 0 | ~5,7 s, **em paralelo com o JSON** desde 2026-09-28 |
| `tcu_cni_inidoneo` · `tcu_cni_inabilitado` | portal SEPARADO (`certidoes.apps.tcu.gov.br/api/publico`), 3 passos com captcha | R$ 0 | ~15 s |

**Os 3 passos do CNI** (`Tcu\TcuCertidaoEmissor`):

1. `GET {base}/captcha` → desafio **Altcha**;
2. `POST {base}/certidoes/licitantes-inidoneos/{pessoa-juridica|pessoa-fisica}` (ou
   `{base}/certidoes/inabilitados`, que é **CPF only**) com `{cnpj|cpf, captcha, nome}` →
   `dadosCertidao` com `codigoControle`, `dataEmissao`, `dataValidade`, `modeloCertidao`;
3. `GET {base}/certidoes/{familia}/{codigoControle}?download=true` → o PDF
   (`application/octet-stream`; quem diz que é PDF são os bytes).

🔴 **O captcha do TCU NÃO é o de sempre.** Altcha é **prova de trabalho**: a origem escolhe um
número, publica o resultado da derivação e o cliente procura o número. Não há imagem, não há humano
e não há 2Captcha/CapSolver no meio — é PHP puro no worker (`Tcu\AltchaPow`), medido em ~2,6 mil
tentativas / ~10 s de CPU:

```
password   = hex2bin(nonce) . pack('N', counter)     ← contador uint32 BIG-ENDIAN no fim
derivedKey = PBKDF2(sha256, password, hex2bin(salt), cost, keyLength, raw)
solução    = menor counter cujo derivedKey COMEÇA com hex2bin(keyPrefix)
envelope   = base64(json({challenge: {parameters, signature}, solution: {counter, derivedKey, time}}))
```

⚠️ **Um desafio serve a UMA emissão** — repetir o payload devolve `412 captchaExpirou`. Não há
cache a fazer.

**Ganho de brinde:** o endpoint de responsáveis não tem código nem validade, então
`certidao_codigo`/`data_validade` saíam **nulos** no caminho nativo. A emissão preenche os dois com
o dado real do TCU (medido: `BWNF20260905014129`, válida até 05/10/2026).

**Degradação:** a emissão roda DEPOIS do veredito e nunca o desmente. Captcha que não fecha, `412`
ou download quebrado devolvem `sucesso` **sem PDF** — o `ProcessarConsultaJob` cai no comprovante
sintético, que continua existindo justamente para isso. Kill-switch sem deploy:
`TCU_CERTIDOES_EMITIR_PDF=false` (desliga só o DOCUMENTO; o veredito segue nativo).

Ponte para o job: as fontes publicam os bytes em `comprovante_bytes_base64` (mesma chave da CND
Federal/Estadual/Municipal diretas). O job arquiva e **apaga a chave do bloco** — PDF em base64
dentro de `consulta_resultados` (jsonb) incharia a linha sem servir consulta nenhuma.

Smoke: `php artisan tcu:smoke {consolidada|inidoneo|inabilitado} {documento} --salvar=/tmp/x.pdf`
(gratuito, não persiste, não cobra). Provado em 2026-09-05:

| Comando | Resultado |
|---|---|
| `consolidada 63112970000107` | 4 bases "NADA CONSTA" + **14.825 bytes** de PDF |
| `inidoneo 63112970000107` | Negativa, `AMUJ20260905014113`, val. 05/10/2026, **10.661 bytes** |
| `inabilitado 35935162172` | **POSITIVA**, 3 processos, `BWNF20260905014129`, **12.535 bytes** |

## 7. CEAF — implementado (2026-09-04), 5ª fonte da família do Portal da Transparência

`EndpointCgu::CEAF` + `SancaoCguV1::deCeaf()` + `PortalTransparenciaTradutor` + `CeafFonte::provider()`/
`pronta()` (mesmo padrão de CEPIM/Leniência: exige chave **e** `advocacia.fontes_publicas_liberadas`).
10 testes novos (`CeafNativoTest.php`), suíte inteira 1432 verde, Pint limpo. **Não commitado.**

🔴 **Achado que muda o guard padrão da família:** a API mascara o CPF mesmo no item POSITIVO
(`pessoa.cpfFormatado` = `"***.435.151-**"`) — confirmado puxando a página pública **sem filtro**
(nunca com CPF de terceiro). O guard de "item bate com o alvo" que as outras 4 fontes usam (comparar
o documento INTEIRO) não funciona aqui; `PortalTransparenciaProvider::miolosCpfBatem()` compara só o
miolo (dígitos 4-9, os que a máscara deixa visível) — é a única verificação possível sem o CPF
completo na origem. Fixture real em `tests/Fixtures/Consultas/portal-transparencia/ceaf-positivo.json`
(dado já público, capturado do recon sem filtro — nome, órgão, punição, sem CPF de terceiro nenhum).

**Testado AO VIVO** via `php artisan portal-transparencia:smoke ceaf <cpf>`: os 2 CPFs fornecidos
durante a sessão deram `nao_encontrado` (Negativa) — nenhum dos dois está na base CEAF.

### O que falta pra CEAF em produção

- Comprovante: já resolvido desde a migração original (CEAF já implementava
  `FonteSemComprovanteDaOrigem` como "rede de segurança" antes mesmo deste pacote).
- Nunca visto um desfecho Positivo AO VIVO (só a fixture real capturada offline, sem CPF de
  terceiro) — o e2e real de Positivo só acontece quando/se aparecer um CPF de teste que esteja mesmo
  na base. Decisão registrada: não vamos ativamente reconstruir o CPF completo de alguém pra forçar
  esse teste (a origem mascara de propósito).

### 7.1 O comprovante OFICIAL do CEAF — a página do portal, impressa (no ar 2026-09-05)

**Não existe certidão de CEAF.** A API da CGU entrega JSON, e a certidão que cobriria a matéria
(CNC de agente público, `cgu/cnc-tipo2`) sai de `certidoes.cgu.gov.br`, que nos responde `403` —
mesmo beco de [[project-cnc-cgu-waf-puzzle]]. O que a revenda InfoSimples entrega por esta fonte
não é certidão: é o `site_receipt`, um print do Portal da Transparência. **É essa peça que voltou,
agora pela nossa mão e sem pagar a revenda** — e melhor: a página de DETALHE da sanção, não a lista.

#### As três paredes, e como cada uma caiu

| Parede | Sintoma | O que resolveu |
|---|---|---|
| **AWS WAF** | `curl` leva `202`/`405` de corpo vazio; no navegador, puzzle visual 3×3 ("escolha todos os chapéus") | `CapSolver::resolverAwsWaf` (`AntiAwsWafTask`) devolve o cookie `aws-waf-token` em ~3-4 s, ~US$ 0,002 |
| **Token amarrado ao IP** | `AntiAwsWafTaskProxyLess` dá cookie bem formado que morre em minutos | resolver COM o proxy BR (`config('rpa.proxy')`), o mesmo por onde o consumo sai — regra já conhecida do hCaptcha da JUCER e do Turnstile do TJSP |
| **Impressão digital do cliente** | 🔴 com o **mesmo cookie**, `Http::get` leva `405` e o chromium leva `200` | a busca TAMBÉM sai pelo navegador (`POST /portal/buscar`), por `fetch` de dentro da página |

🔴 **A terceira é a que engana.** O WAF não olha só o cookie: olha TLS e ordem de cabeçalhos. Um
token perfeitamente válido devolve a página de desafio para o cliente HTTP e a página de verdade
para o navegador — e, como o desafio vem com `405`, parece "a origem recusou a busca" em vez de
"você não parece um navegador".

#### O contrato do portal (medido espionando os pedidos da própria página)

```
GET /sancoes/consulta/resultado
    ?paginacaoSimples=true&tamanhoPagina=N&offset=0
    &direcaoOrdenacao=asc&colunaOrdenacao=nomeSancionado
    &colunasSelecionadas=linkDetalhamento,cadastro,cpfCnpj,nomeSancionado,…
    &cadastro={1..5}&nomeSancionado={texto}
```

- **`cadastro`**: `1` CEIS · `2` CNEP · `3` CEAF · `4` leniência · `5` CEPIM (de `/criterios/sancoes/cadastros`).
- ⚠️ **`colunaOrdenacao` errado devolve linha VAZIA com `200`** — sem erro, sem aviso. Foi o que fez
  um recon anterior concluir que o filtro não funcionava. E o campo livre chama-se `nomeSancionado`;
  `termo` a página ignora em silêncio.
- A página de detalhe é o `linkDetalhamento` da linha (`/sancoes/consulta/{skSancao}`).

#### A ponte: par (nome, miolo do CPF)

🔴 **A API e o portal não compartilham identificador** — a API dá `id`/`pessoa.id` (ex.: `141911`,
`5709897`), o portal usa `skSancao` (ex.: `272075`). Não há conversão. A ponte é o par (nome, CPF),
e ela é honesta justamente onde parecia impossível: o CEAF mascara o CPF dos **dois** lados
(`***.435.151-**`), e nós temos o CPF INTEIRO porque foi o que o cliente pediu — então casar nome +
os 6 dígitos do miolo é mais forte que nome sozinho, que pegaria homônimo. Mesma regra do
`PortalTransparenciaProvider::miolosCpfBatem`, que já guarda o dado que vira veredito.

**O CPF do alvo nunca chega ao contêiner de RPA**: o portal é pesquisado pelo NOME, e a conferência
é feita no Laravel.

#### Só no POSITIVO — e isso é decisão, não limitação

A página de detalhe existe porque a sanção existe. Não há, no portal, tela que afirme "este CPF não
está no CEAF": o cadastro publica o CPF mascarado, então nem busca por documento é possível ali.
Imprimir uma busca por NOME que voltou vazia afirmaria sobre o alvo algo que a origem não afirmou.
**No Negativo continua valendo o comprovante sintético**, que traz URL e SHA-256 da chamada de API —
essa, sim, feita pelo CPF inteiro.

#### Peças

| Onde | O quê |
|---|---|
| `CapSolver::resolverAwsWaf()` | cookie do WAF, com proxy obrigatório |
| `PortalTransparencia\PortalWafToken` | cache do cookie (TTL curto) + `renovar()` |
| `PortalTransparencia\PortalSancaoLocalizador` | monta a busca, lê pelo RPA, casa (nome, miolo) e devolve a URL de detalhe |
| `PortalTransparencia\ComprovanteOficialCgu` | orquestra localizar → imprimir; best-effort ponta a ponta |
| `RpaClient::portalTransparenciaBuscar()` / `::portalTransparenciaImprimir()` | as duas rotas |
| `docker/rpa/src/portal-transparencia.js` + `POST /portal/{buscar,imprimir}` | navegador (confinado ao host do portal) |
| `CeafFonte::arquivoDoRpa()` | leva o PDF ao `ProcessarConsultaJob`, que o adota e ele VENCE o sintético |

**Ligar é decisão de custo — a chave nasce DESLIGADA e foi LIGADA em produção em 2026-09-05**
(`PORTAL_TRANSPARENCIA_COMPROVANTE_OFICIAL=true`). Cada positivo custa ~US$ 0,002 de CapSolver e
~25-35 s de contêiner de RPA; o negativo não gasta nada, porque nem procura. Falhar em qualquer
ponto devolve `null` e a fonte fica com o sintético — nunca muda veredito, nunca derruba consulta
paga.

⚠️ **É a única fonte que gasta CapSolver sem que a origem cobre.** Se o CEAF passar a aparecer em
volume (hoje o uso real em produção é ZERO, ver §1), reavaliar: a peça é um print, não um documento
com fé pública.

🔴 **A flag é neutralizada no contêiner de teste** (`PORTAL_TRANSPARENCIA_COMPROVANTE_OFICIAL:
"false"` e `TCU_CERTIDOES_EMITIR_PDF: "false"` no `environment` do `app-test`). O `.env` de produção
é montado lá, e o Dotenv do Laravel é imutável — sem a trava, um teste que exercitasse o caminho
POSITIVO do CEAF sem dublê compraria captcha de verdade e navegaria no portal. Quem precisa do
caminho ligado o liga no próprio teste, com `config([...])`. Mesma lição de
[[project-teste-dispara-rpa-producao]].

**Smoke:** `php artisan portal-transparencia:comprovante ceaf "<nome>" <documento>`
(`--so-localizar` para na URL). Provado em 2026-09-05 com o registro público de MARIA DE FATIMA
PEREIRA, já com a flag ligada na config de produção: token 4,5 s + busca e impressão 20 s,
**66.177 bytes** de PDF com cabeçalho "Sanção Aplicada", data da consulta, CPF mascarado, cadastro
CEAF, categoria, DOU, processo, cargo e órgão.

⚠️ O `documento` do smoke serve só à conferência LOCAL (o portal é pesquisado pelo NOME): um CPF
com o miolo certo basta, e não é preciso — nem se deve — reconstruir o CPF real de ninguém.

**Deploy:** imagem do RPA `oficialdata-rpa:1.6.0` (`docker compose build rpa` +
`up -d --force-recreate rpa`) — `docker/rpa/src/` NÃO é bind-mount.

#### As outras 4 da família — POSITIVO ligado em 2026-09-09

`PortalSancaoLocalizador::CADASTRO` já mapeava CEIS, CNEP, CEPIM e leniência, e
`PortalTransparenciaProvider::consultar()` já chamava `ComprovanteOficialCgu` para qualquer
positivo da família (`$endpoint->chaveFonte()`), pondo `arquivo_rpa` no envelope. O que faltava era
só a **ponte na Fonte**: até 2026-09-09 apenas o `CeafFonte` levava esse `arquivo_rpa` do envelope
até o bloco normalizado e expunha `arquivoDoRpa()` (o que o `ProcessarConsultaJob`, linha ~1247,
usa para adotar o PDF e apagar a marca `comprovante_sintetico`).

Extraído o trait `App\Services\Consultas\Fontes\Concerns\AdotaComprovanteOficialCgu` (o
`normalizar()` + `arquivoDoRpa()` que o `CeafFonte` carregava sozinho) e aplicado às 5 fontes da
família. **CEIS/CNEP/CEPIM/leniência no desfecho POSITIVO agora entregam a página de detalhe da
sanção impressa pelo RPA, como o CEAF.** O comprovante sintético fica de rede de segurança: só sai
se o print falhar (WAF, contêiner ocupado), e o print sempre o vence. Testes:
`tests/Unit/Consultas/ComprovanteOficialCguNaFonteTest.php` (17, parametrizados nas 5). **Não
commitado** — árvore compartilhada.

**NEGATIVO fica no comprovante sintético — por decisão, não por pendência (2026-09-09).** O
comprovante só interessa quando é PDF oficial da fonte ou print de um resultado POSITIVO; um print
da busca vazia não tem valor, e o sintético (URL + SHA-256 da chamada de API) já cobre o registro
mínimo do "nada consta". O desenho do print por documento chegou a ser especificado e foi
**congelado** — ver [`comprovante-oficial-cgu-negativo.md`](comprovante-oficial-cgu-negativo.md).

## 8. `pgfn_devedores` — recon do caminho próprio (2026-09-25, R$ 0)

Hoje a fonte é revenda InfoSimples (`receita-federal/pgfn/devedores`, custo R$ 0,30, venda R$ 1,00).
Há **três** caminhos próprios. Os três foram medidos, nada foi implementado.

### 8.1 Portal ao vivo — ❌ hCaptcha no servidor

`listadevedores.pgfn.gov.br` redireciona para **`www.dividaaberta.pgfn.gov.br`** (SPA Angular). A
API por trás é REST limpa, lida do bundle `main-*.js` + chunks:

| Chamada | Headers | Observação |
|---|---|---|
| `POST https://www.listadevedores.pgfn.gov.br/api/devedores/` corpo `{"id":"<cpf/cnpj>"}` (+ `nome`, `estado`, `codMunicipio`, `faixaValorMinimo/Maximo`, `naturezas`, `cnae`) | `recaptcha: <token hCaptcha>` | Devolve `Authorization` no header = token da sessão de consulta |
| `GET …/api/devedores/consulta?pagina=&tamanhoPagina=` | `Authorization` + `recaptcha` | Paginação |
| `POST …/api/devedores/total` | `recaptcha` | Totais |

Medido sem navegador:
- sem header `recaptcha` → `400 Required header 'recaptcha' is not present`
- corpo com campo errado → `400 Nenhum campo da consulta foi informado` (valida corpo ANTES do captcha)
- `recaptcha: x` + `{"id": cnpj}` → **`401 hCaptcha não foi validado com sucesso`** — o token é
  verificado no servidor, não é enfeite de front.

hCaptcha **invisível** (`hcaptcha.execute` no clique), sitekey `f8c1756d-a455-498f-94d4-05b16d8ad6b1`.

**Viável só como robô de navegador**, o mesmo motor da `cnd_federal_direta` (`docker/rpa`, Google
Chrome amd64 honesto): a página roda o hCaptcha, o robô lê o XHR `/api/devedores`. Herda o
risco inteiro daquela fonte — o hCaptcha da Receita já oscilou entre 8/10 e 0/60 (`../rpa/cnd-federal.md`).
Resolver hCaptcha por serviço terceiro não foi testado.

### 8.2 Dados abertos da PGFN — 🟢 recomendado

A PGFN publica a **base inteira de inscrições ativas**, trimestral, sem login, sem captcha:

```
https://dadosabertos.pgfn.gov.br/2026_trimestre_02/Dados_abertos_Nao_Previdenciario.zip   1,34 GB
https://dadosabertos.pgfn.gov.br/2026_trimestre_02/Dados_abertos_Previdenciario.zip          83 MB
https://dadosabertos.pgfn.gov.br/2026_trimestre_02/Dados_abertos_FGTS.zip                    18 MB
```

Posição de 06/2026 publicada em **23/07/2026** (~1 mês de defasagem, até ~4 no fim do ciclo).
Página: `gov.br/pgfn/pt-br/assuntos/divida-ativa-da-uniao/transparencia-fiscal-1/dados-abertos`.

Conferido no FGTS (7 CSVs, 541.698 linhas, `latin-1`, separador `;`):

```
CPF_CNPJ;TIPO_PESSOA;TIPO_DEVEDOR;NOME_DEVEDOR;UF_DEVEDOR;UNIDADE_RESPONSAVEL;ENTIDADE_RESPONSAVEL;
UNIDADE_INSCRICAO;NUMERO_INSCRICAO;TIPO_SITUACAO_INSCRICAO;SITUACAO_INSCRICAO;RECEITA_PRINCIPAL;
DATA_INSCRICAO;INDICADOR_AJUIZADO;VALOR_CONSOLIDADO
```

- **CNPJ completo** e formatado → match exato. ⚠️ decidir se casa por CNPJ inteiro ou por raiz
  (a inscrição cai no estabelecimento; a dívida é da empresa).
- **CPF mascarado** `XXX878.325XX` (6 dígitos do meio) → PF só casa por **meio do CPF + nome**,
  com match único obrigatório — o mesmo desenho do `CnpjMascaradoResolver` (colisão = "não
  identificado", nunca chuta).
- `TIPO_SITUACAO_INSCRICAO`: `Em cobrança`, `Benefício Fiscal`, `Garantia` (e suspensas) — traz
  **mais** que a lista de devedores pública, então a tela tem de mostrar a situação e não
  chamar tudo de "devedor".
- Uma linha por inscrição, com valor, data, receita e se está ajuizada.

Motor: ingestão periódica + índice local — o precedente é o dump da Receita
(`../dump-rfb.md`). Custo R$ 0 por consulta, resposta instantânea. Contra: é **retrato
trimestral** → serve de triagem/descoberta, **nunca de prova de regularidade** (prova é a CND).
Tamanho do não previdenciário descompactado não medido (1,34 GB zip).

### 8.3 SERPRO Consulta Dívida Ativa — ⏳ sem preço

Pago, ao vivo, CPF/CNPJ/inscrição, `404` provavelmente grátis. Tabela não localizada. Contrato e
decisão em [`../../provedores/serpro/`](../../provedores/serpro/README.md). Pela régua da CND
(R$ 0,88 na faixa 1), deve sair acima dos R$ 0,30 da InfoSimples.

### 8.4 Implementado e NO AR (2026-09-25) — `CONSULTAS_PGFN_DEVEDORES_PROVIDER=pgfn_dados_abertos`

| Peça | Onde |
|---|---|
| Origem (descobre trimestre por `HEAD`, baixa) | `app/Services/Pgfn/OrigemDadosAbertosPgfn.php` |
| Zip → `COPY` (lê pelo NOME da coluna; CPF vira `***DDDDDD**`) | `app/Services/Pgfn/ImportadorInscricoesPgfn.php` |
| Carga, diff, publicação da view `pgfn_inscricoes` | `app/Services/Pgfn/SincronizacaoDevedoresPgfn.php` |
| Busca (CNPJ exato; PF máscara + nome; UF desempata) | `app/Services/Pgfn/DevedoresPgfn.php` |
| Provider `pgfn_dados_abertos` (envelope IGUAL ao da InfoSimples) | `app/Services/Consultas/Providers/PgfnDadosAbertosProvider.php` |
| Troca na fonte + comprovante próprio | `PgfnDevedoresFonte` (`provider()`, `params()`, `aplicavelPara()`, `colunasComprovante()`) |
| Comando / agenda | `pgfn:devedores-sync` — dia 28, 05:00, no-op se o trimestre já está publicado |
| Config | `config/pgfn.php` · `consultas.pgfn_devedores_provider` (`CONSULTAS_PGFN_DEVEDORES_PROVIDER`) |
| Tabelas | `pgfn_carga`, `pgfn_inscricao_evento` no banco `rfb` (migration `criar_base_rfb` editada; delta aplicado à mão em prod) |
| Testes | `tests/Unit/Pgfn/` (layout), `tests/Unit/Consultas/PgfnDadosAbertosProviderTest.php`, `tests/Feature/Pgfn/` (Postgres real em schema descartável — a conexão `rfb` do app-test aponta para PROD) |

- **Natureza** ("Tributário - Demais débitos", "Previdenciário", "Simples Nacional", "Não
  tributário", "FGTS") é DERIVADA por nós do sistema + texto da receita — pode divergir da revenda
  no agrupamento sem divergir nas inscrições. Comparar por número de inscrição.
- **Ambíguo** (homônimo em UFs diferentes, sem UF do alvo) sai como `erro_participante`: não cobra
  e pede a UF.
**1ª carga real (2026-09-25):** `2026_trimestre_02`, **49.702.198 inscrições, 0 descartadas**,
1.371 MB baixados, **17,5 min**, snapshot `pgfn_inscricoes_c1` = **11 GB** com índice.

**Comparação com a InfoSimples (2026-09-25, R$ 0 — releitura de 31 consultas reais já pagas, caminho
completo fonte → provider → normalização):** veredito igual em **29 de 31**; as 2 restantes são PF
sem nome no cadastro (a fonte fica indisponível e não cobra).

| Alvo | InfoSimples | Base local | Por quê |
|---|---|---|---|
| FAGUNDES ALUMIBON (PJ) | 32 | **32/32 iguais** | — |
| J.A. FAGUNDES (PJ) | 72 | 72/72 iguais + 1 nossa | a nossa provavelmente saiu depois de 06/2026 |
| WESLEY DOS SANTOS MAIA (PF, cadastro "Werley Santos Maia") | 1 | **1/1** | casou por nome aproximado |
| M&TAM / LWIZ (PJ) | 30 / 129 | 27 / 126 | 3 inscrições **previdenciárias** em que são CORRESPONSÁVEIS: o arquivo PREV só traz o devedor principal |
| MEGA ADESIVOS (PJ) | 15 | 2 | as 13 que faltam são de **2026**, inscritas depois da posição 06/2026 |
| JOSE ANTONIO FAGUNDES (PF corresponsável) | 32 | 1 | o arquivo só o vincula a 1 das 32 inscrições da empresa; o portal vincula todas |
| 22 negativas | Negativa | Negativa | inclusive BRANDÃO E TORRES, cuja única inscrição está parcelada (vai em `outras_inscricoes`) |

Três correções saíram desta comparação (todas com teste): inscrição do SIDA em 11 dígitos como no
portal (o arquivo traz 13, com DV); só "Em cobrança" faz constar; nome aproximado com candidato
único na máscara. **Limites que ficam:** retrato de até ~4 meses, e corresponsabilidade INCOMPLETA
nos dados abertos (PREV nenhuma, SIDA parcial) — PF corresponsável tende a sair com menos
inscrições que no portal.

**1º teste do Felipe pela tela (lotes 770/771 InfoSimples × 772 base própria, 2026-09-25):**
IMOBILIARIA FORTALEZA 45 de 48 inscrições iguais; JOSE GERALDO FERREIRA (PF) 2 de 2. Faltaram 2
**"Estados/Distrito Federal"** — dívida ESTADUAL que o portal exibe por convênio e que não está nos
dados abertos da União (limite novo) — e a `22224000855`, que no retrato de 06/2026 estava parcelada
no SISPAR e na revenda aparece em cobrança (parcelamento rescindido depois?). Sobrou 1 FGTS nosso que
a revenda não listou. A natureza divergiu em 10 → regra corrigida (`R D Ativa - …` = previdenciário;
custas judiciais = demais débitos).

**Card da Dívida Ativa (`ResultadoDetalhePresenter::blocoPgfnDevedores`):** antes, o renderizador
genérico descartava `debitos` e `total` (sem rótulo) e o card mostrava só o NOME de cada natureza —
nos DOIS provedores, desde sempre. Agora: totais, posição da base, nome da PGFN quando o casamento
foi aproximado, uma lista por natureza com TODAS as inscrições e a lista das parceladas/garantidas/
suspensas. Vale na hora para resultados já gravados.

⚠️ Consulta na base é SEMPRE pelo índice `(doc, nome)`. Um `LIKE` por inscrição varre 11 GB no
Postgres da produção (aconteceu na análise acima e foi cancelado em segundos).

- **Ligar:** `CONSULTAS_PGFN_DEVEDORES_PROVIDER=pgfn_dados_abertos` no `.env` → `config:cache` em
  app/worker×3/scheduler → `queue:restart` → conferir PID novo nos workers. Desligar = mesma coisa
  com `infosimples`.

### 8.5 Desenho da carga — molde `rfb:socios-sync`

Mesmo modelo do [dump da RFB](../../provedores/receita-federal/dump-rfb.md), que já resolve CPF mascarado
(`ParticipacaoSocietaria` + `NomeCanonico`, máscara `***DDDDDD**` + nome obrigatório).

1. **Descobrir** o trimestre novo: tarefa mensal testa `dadosabertos.pgfn.gov.br/AAAA_trimestre_NN/`
   (a PGFN publica ~1 mês depois do fim do trimestre).
2. **Guardar disco** antes de começar, como o dump da RFB.
3. Os 3 zips, **um por vez, lidos em stream** → `COPY` para snapshot `unlogged` novo, só as colunas
   úteis (documento, raiz CNPJ, máscara, nome canônico, UF, inscrição, situação, receita, data,
   ajuizado, valor). **Zip apagado ao terminar de ler.**
4. **Indexar no fim**: CNPJ, raiz, (máscara, nome canônico).
5. **Diff por `NUMERO_INSCRICAO`** contra o snapshot publicado → tabela de eventos (entrou/saiu).
   Dá de graça o alerta "este CNPJ entrou na dívida ativa" no monitoramento.
6. **Publicar** trocando a view em transação — a consulta responde o trimestre velho durante a carga.
7. **Descartar** o snapshot antigo e órfãos.

Banco **`rfb`** (fora do `pg_dump` diário: dado público que se reconstrói da origem).

**Volume medido (não previdenciário, posição 06/2026, 2026-09-25):** 6 CSVs, **9,04 GB
descompactados** (1,34 GB zip), **45,5 mi de inscrições**: 28,3 mi PJ (6,43 mi CNPJs distintos) e
17,2 mi PF (~6,77 mi pessoas distintas por máscara+nome). Ler o zip inteiro em stream levou ~5 min em
Python. Snapshot com só as colunas úteis deve ficar na casa de 5–8 GB com índices — o dobro na troca
de trimestre (há 131 GB livres no volume de `storage`, 2026-09-25).

**Colisão do CPF mascarado — medida no arquivo inteiro:**

| Chave | Resultado |
|---|---|
| só máscara | 993.837 máscaras usadas (quase todo o espaço de 1 mi); **97,2% têm mais de um nome**, até 40 |
| máscara + nome canônico | 6,77 mi pares; só **12** aparecem em mais de uma UF (limite inferior de homônimos na mesma máscara — os da mesma UF não dá para separar, porque viram a mesma linha) |

Conclusão: **nome é obrigatório** (sem ele a PF não casa com nada), e com nome o empate é exceção de
ordem de dezenas em 6,8 mi. A escolha manual existe, mas quase ninguém vai vê-la.

**Busca:**
- **PJ**: CNPJ exato; raiz opcional para pegar dívida de filial.
- **PF com CPF completo**: 6 do meio + nome canônico → match único = "consta"; empate → UF desempata;
  sobrou mais de um → "possível correspondência", nunca "consta".
- **PF só por nome** (investigação): a fonte sensível devolve os CPFs dos homônimos e a MÁQUINA
  confere cada um contra a máscara — confirmação determinística. Escolha manual só para o resto,
  gravada com quem/quando e selo "confirmado pelo usuário"; não alimenta Score, alerta nem
  monitoramento. Sem fonte sensível liberada, o usuário vê só o CPF mascarado.
- Tela sempre mostra a **posição do retrato** ("posição de 06/2026") — triagem, não prova.

### Recomendação

**8.2 como caminho padrão** (R$ 0, sem captcha, sem risco de bloqueio, PJ exato), mantendo a
InfoSimples como caminho ao vivo para quem precisar do dado do dia. Robô 8.1 não vale o risco
enquanto o hCaptcha da CND não estiver estável.

## Referências

- [`../../provedores/portal-transparencia/README.md`](../../provedores/cgu/portal-transparencia.md) — contrato do caminho nativo já em produção (CEIS/CNEP/CEPIM/Leniência)
- [`../../provedores/cnj-improbidade/README.md`](../../provedores/cnj/improbidade.md) — contrato do RPA de Improbidade
- [`../../provedores/infosimples/README.md`](../../provedores/infosimples/README.md) — catálogo/preço/params de todas as fontes ainda em revenda
- memory `project-fontes-sancao-caminho-proprio` — versão local desta investigação, com os achados brutos dos 4 agentes de pesquisa

## Log de progresso

- **2026-09-04** — Levantamento inicial: 5 fontes já nativas identificadas (correção de leitura
  anterior errada), 21 restantes classificadas em 4 tiers de dificuldade via pesquisa paralela.
  Nada implementado ainda.
- **2026-09-09** — Comprovante oficial no POSITIVO estendido às 4 irmãs do CEAF: trait
  `AdotaComprovanteOficialCgu` nas 5 fontes da família CGU, `CeafFonte` deixa de carregar a cópia
  manual. 17 testes novos; regressão `Unit/Consultas` + `Unit/Advocacia` + `Feature/Consultas`
  verde (2023). Não commitado (árvore compartilhada).
- **2026-09-09** — Parte 2 (comprovante no NEGATIVO) **congelada** por decisão de produto: só
  interessa PDF oficial ou print de POSITIVO; negativo fica no sintético. Spec congelada em
  [`comprovante-oficial-cgu-negativo.md`](comprovante-oficial-cgu-negativo.md).
- **2026-09-25** — Recon de `pgfn_devedores` (§8, R$ 0): portal ao vivo tem hCaptcha validado no
  servidor (401 com token falso); dados abertos trimestrais da PGFN entregam a base inteira
  (CNPJ completo, CPF mascarado) — recomendados. SERPRO registrado em `provedores/serpro/`.
  Desenho da carga (§8.5, molde `rfb:socios-sync`) e volume medido: 45,5 mi inscrições, 9 GB;
  máscara sozinha colide em 97%, máscara+nome em ~dezenas de 6,8 mi.
- **2026-09-25** — Implementado (§8.4), 1ª carga real (49,7 mi inscrições, 17,5 min), comparado com
  31 consultas pagas da InfoSimples e com os lotes 770/771 × 772 do Felipe. **LIGADO em produção**
  por decisão do Felipe (`CONSULTAS_PGFN_DEVEDORES_PROVIDER=pgfn_dados_abertos`). Card da Dívida
  Ativa passa a listar as inscrições (valia também para a revenda).
- **2026-09-28** — Consolidada: JSON e PDF saem em PARALELO (`Http::pool`). Medido: a origem gasta
  ~5,7 s em cada um e só às vezes serve o 2º do cache, então em série a consulta oscilava entre
  5,8 e 11,4 s; em paralelo, 5,7–5,8 s em 3 CNPJs frios, com o PDF. Testes da consolidada passam
  a responder pelo `Accept` (ordem de requisição concorrente não é garantida).
- **2026-09-29** — E2E real (lote 792, CNPJ + CPF): `certidao_tcu`, `tcu_cni_inidoneo` e
  `tcu_cni_inabilitado` entregaram Negativa com o PDF OFICIAL (14,8 KB / ~10,7 KB) e código de
  controle nas CNI, R$ 0. 🔴 **A família TCU NÃO está fechada:** `tcu_cnp` (`tcu/cnp`) segue na
  InfoSimples e cobrou 2 chamadas no mesmo lote (R$ 0,38) — é a única do TCU sem caminho próprio
  (linha da §3: o WAF barrou o teste ao vivo; conferir de dentro da rede antes de codar).
- **2026-09-29** — **`tcu_cnp` NO AR pelo caminho próprio — as 4 do TCU fechadas.** O bundle do
  portal (`certidoes.apps.tcu.gov.br/assets/index-*.js`) publica `POST /api/publico/certidoes/
  processos/{pessoa-juridica|pessoa-fisica}`, o mesmo contrato do inidôneo (`{cnpj|cpf, captcha,
  nome}` → `dadosCertidao`). `TcuCertidaoEmissor` ganhou a família 3 (`processos`) e o provider o
  slug `tcu/cnp`. Aqui a EMISSÃO é o veredito (não há lista de responsáveis): falha = `retry` sem
  cobrança. Medido ao vivo, R$ 0, 7–12 s (quase tudo o PoW): `NEGATIVA` no nosso CNPJ/CPF,
  `POSITIVA_COM_EFEITO_NEGATIVA` na Petrobras ("consta … em processos, nos quais não constam
  pendências", 965 processos, PDF de 12 páginas) → status "Positiva com efeitos de negativa"
  (badge Regular). `consultas.tcu_cnp_provider` nasce `tcu_certidoes`; revenda volta com
  `CONSULTAS_TCU_CNP_PROVIDER=infosimples`. 11 testes (`TcuCnpNativoTest`, incluindo o motor).
- **2026-09-29** — E2E real do `tcu_cnp` (lote 793, CNPJ + CPF): Negativa nos dois, código de
  controle, PDF oficial (~9,9 KB), 10 s, ZERO linha em `provedor_custos`. As 5 slugs `tcu/*` do
  catálogo InfoSimples estão cobertas. Sem par na revenda e ainda não vendidas: certidão de
  **contas julgadas irregulares** (`/certidoes/contas-julgadas-irregulares/{pessoa-*}` e a versão
  eleitoral) — mesmo portal, candidata a fonte NOVA.
- **2026-09-29** — **Catálogo do TCU completo: +2 fontes NOVAS**, sem par na revenda —
  `tcu_contas_irregulares` (contas julgadas irregulares, PF/PJ) e `tcu_contas_irregulares_eleitoral`
  (recorte enviado à Justiça Eleitoral, só CPF). Mesmo portal/Altcha; a emissão é o veredito.
  🔴 Emissão e download têm nomes DIFERENTES (`contas-julgadas-irregulares…` emite,
  `contas-irregulares/{codigo}` baixa) — `TcuCertidaoEmissor` virou tabela de famílias. Base comum
  `TcuCertidaoEmitidaFonteBase` (CNP também). Ao vivo, R$ 0, 8–10 s: SISTAL (na lista pública)
  `POSITIVA` → Irregular; nosso CPF/CNPJ `NEGATIVA` nas duas. Preço R$ 1,00 (padrão das irmãs),
  grupo Integridade, liberadas em `$fontesPublicasValidadas`. Fora: certidões AVULSAS (emitidas
  por servidor do TCU, rota autenticada — não é consulta). 8 testes (`TcuContasIrregularesTest`).
- **2026-09-29** — Positiva das contas irregulares mostra OS PROCESSOS (pedido do lote 795): a
  lista pública `responsaveis-contas-irregulares-com-paginacao` (e a `…fins-eleitorais…`, com
  `anoEleicao` de `/eleicoes/ultimoAno`) filtra pelo `{cnpj|cpf}` em dígitos — SISTAL = 1, alvo
  limpo = 0. 🔴 Sem filtro ela devolve a lista NACIONAL (47.886): item de outro documento é
  descartado. Best-effort (falha = sem lista, veredito intacto). Card: processo, acórdão,
  trânsito em julgado, município/UF e, na eleitoral, "Efeito eleitoral até". A CNP não tem lista
  pública — os processos dela seguem só no PDF oficial.
