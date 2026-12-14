---
status: em-andamento
atualizado: 2026-12-08
owner: OficialData
tags: [rpa, crf-fgts, caixa, certidao, caminho-direto, custo-zero, proxy]
---

# CRF FGTS por robô próprio na CAIXA

A `crf_fgts` sai da CAIXA pelo nosso robô em vez da InfoSimples `caixa/regularidade` (~R$ 0,24 por
chamada). **É a mesma fonte, com a mesma chave, o mesmo preço e o mesmo veredito**: só o provider
troca, por `consultas.crf_fgts_provider` (`infosimples` | `rpa_crf_fgts`), como na CNDT.

## Estado

- [ ] 🔴 **2026-12-08: o portal da CRF está FORA DO AR PARA TODOS desde 01/12, não é bloqueio do
  nosso IP.** Corrige a leitura de 07/12. `consulta-crf.caixa.gov.br` responde `404` na raiz e na
  página da consulta a partir de 12 nós do check-host.net (Brasil, Reino Unido, EUA, Europa, Ásia),
  e devolve o certificado padrão da Azion (`CN=azion.com`) pelo ISP BR e pelo IP da VPS; nos mesmos
  servidores da Azion, `www.caixa.gov.br` responde com o certificado certo pelos dois caminhos.
  Notícias e a resposta da Caixa no Reclame Aqui (04/12) descrevem a mesma pane desde 01/12, e a
  Caixa orienta ir à agência. Remedido em 08/12 às 9h: `404` em 11 de 12 países, e o nosso robô com
  Chrome pelo ISP BR para em `net::ERR_CERT_COMMON_NAME_INVALID`, o erro que qualquer navegador vê.
  Então nem a revenda nem IP nenhum emitem agora. **O ISP BR está reprovado, não é dúvida aberta:**
  em 06/11, com o site no ar, o Azion devolveu `403` citando o IP dele; em 08/12 o
  `canalfgts.caixa.gov.br`, outro site da Caixa na mesma Azion, devolve `403` com a página que cita
  o IP pelo ISP BR e pela VPS, enquanto o nó brasileiro do check-host passa com `302` (os nós de
  fora levam `403`: aquele site bloqueia o exterior, então não serve para medir o IP inglês). Quando
  o portal voltar, o caminho provado é 1 IP ISP do Reino Unido. Vigia no host:
  `/usr/local/bin/oficialdata-vigia-crf.sh` (timer `oficialdata-vigia-crf`) roda o robô uma vez no
  CNPJ da casa, R$ 0, quando a borda voltar a servir o domínio, avisa os admins e se desliga.
  Última CRF entregue pela revenda: 07/11.
- [ ] 🔴 **2026-11-06,21h — o Azion recusa TAMBÉM o IP direto da VPS, e isso corrige a leitura de
  19h.** Mesma varredura, par honesto, com controle direto no mesmo contêiner: pelo ISP BR o Azion
  devolveu `403` citando *"Your IP **200.234.132.153**"* e **direto** devolveu `403` citando *"Your
  IP **179.199.144.223**"* — o nosso próprio datacenter. Então não é "faixa BR do IPRoyal recusada":
  **a Caixa recusa toda saída nossa que não seja a faixa UK**, e o IP da VPS nunca foi caminho. O
  robô dependia exclusivamente do ISP inglês; sem ele não há plano B gratuito. Não tentar "rodar
  direto" como contingência: dá o mesmo `403`, sem certidão e sem diagnóstico novo.
- [ ] 🔴 **2026-11-06,19h — fonte DE VOLTA NA REVENDA; o robô está sem egresso.** O IP ISP inglês
  (`85.120.13.46`), que era o acesso provado à origem, **expirou em 28/10** e a CRF passou 9 dias
  falhando calada: em 06/11 às 13:05 um pedido real devolveu `"O formulário da consulta do CRF não
  apareceu"`, que é a página de bloqueio do **Azion** vista pelo robô. O ISP **brasileiro** comprado
  em 06/11 (`200.234.132.153`, Rio, AS10704 ML Telecom, Scamalytics 0/100, dedicado premium) **não
  substitui**: `403` do Azion até com Chrome honesto, com a página citando o próprio IP, 0 captcha e
  0 campos. Quadro medido: **a origem aceita a faixa UK e recusa a faixa BR do IPRoyal** — não é
  fingerprint nosso. Por decisão do Felipe, `CONSULTAS_CRF_FGTS_PROVIDER=infosimples` (R$ 0,24 por
  consulta), `config:cache` nos seis contêineres e `queue:restart` com PIDs novos conferidos;
  `CrfFgtsFonte::pronta()` = `true`. **Para religar o robô:** 1 IP ISP do Reino Unido (US$ 2,70–3,65)
  e só quando o volume pagar — a CRF não teve chamada paga entre 25/09 e 06/11. Egresso:
  [`docs/plataforma/egresso-e-proxies.md`](../../plataforma/egresso-e-proxies.md).
- [x] 2026-10-17 — Acompanhamento: CRF regular renova no primeiro dia útil **após** o vencimento
  (`certidoes.renovacao.antecedencia_por_fonte.crf_fgts=-1`). Enquanto vigente, a origem pode devolver
  a mesma CRF (observação de 16/10 nos lotes de renovação; ver
  [avisos](../../produtos/consulta-cnpj/monitoramento-continuo/renovacao-avisos.md)). Alteração de
  agenda do produto, sem mexer no robô, contrato do provider, preço ou gates da fonte. Testes de
  feriado/fim de semana; nenhum smoke pago novo.
- [x] Acesso à origem destravado (2026-09-27) — proxy ISP do IPRoyal + Chrome real
- [x] Robô `crf-fgts/consulta.js` + testes (13) · provider `RpaCrfFgtsProvider` + testes (10)
- [x] Nó `rpa-crf` no ar (imagem delta, sem recriar o `rpa-1`)
- [x] Ponta a ponta pelo `app-1`: Regular com número, validade e PDF; "sem empregador" vira `SEM_REGISTRO` cobrado (estornava até 2026-10-15)
- [x] **Ligado em produção em 2026-09-28**: `CONSULTAS_CRF_FGTS_PROVIDER=rpa_crf_fgts` + `config:cache` + workers com PID novo; e2e de dentro do `worker-1`
- [ ] 1ª consulta de cliente pelo `ProcessarConsultaJob` (acompanhar a adoção do PDF e o card)
- [ ] Amostra real de IRREGULAR na tela (hoje casado só pelas palavras do `620` da revenda)
- [ ] CPF de empregador real (PF segue atrás de `advocacia.fontes_pf_liberadas`, como na revenda)
- [ ] Canário/alerta para queda do egresso (IP compartilhado pode ser queimado por vizinho)

## A porta de rede — o que foi medido

`https://consulta-crf.caixa.gov.br/consultacrf/pages/consultaEmpregador.jsf` tem duas camadas:

| Saída | Resultado |
|---|---|
| VPS SP (`179.199.144.223`) e Hetzner, curl ou Chrome real | `403` **Azion**: bloqueio de IP de datacenter |
| IPRoyal residencial e mobile (HTTP e SOCKS5, `country-br`) | o próprio IPRoyal recusa o `CONNECT` (`X-Response-Origin: proxy-server`). `.gov` é o nível 2 deles: KYC **e** US$ 500 gastos. O KYC feito liberou só bancos |
| **IPRoyal ISP (estático), 1 IP shared** | ✅ o KYC sozinho libera `.gov` nesse produto. Azion passa (`302`) |
| ISP + `curl` | cai no desafio **ShieldSquare/Radware** (`validate.perfdrive.com`, hCaptcha) |
| **ISP + Google Chrome real** | ✅ passa direto, sem desafio |

O país do IP não importou: o comprado é do Reino Unido (AS25369 Hydra). Detalhe e método de
remedição em [`../egresso-e-proxies.md`](../../plataforma/egresso-e-proxies.md) §3.4.

## O fluxo (sem captcha)

1. Tipo: `select#mainForm:tipoEstabelecimento`, com `1` = CNPJ e `3` = CPF. UF é opcional.
2. Inscrição em `#mainForm:txtInscricao1`, digitada por teclado. O select re-renderiza a máscara;
   digitar antes perde dígitos, e o robô confere o campo antes de consultar.
3. "Consultar" (RichFaces/A4J): clique por `page.mouse`.
4. Situação no `.feedback`. Com REGULAR, "Obtenha o Certificado" → "Visualizar" leva à versão de
   impressão. 🔴 Esperar o botão **Imprimir**: a tela anterior também mostra "Certificado Número", e
   esperar por esse texto fotografava a tela errada.
5. `page.pdf()` da versão de impressão, com os botões escondidos, gravado em `storage/app/rpa/crf-fgts/`.

Latência (2026-09-28, medida por etapa): com Chrome novo a cada consulta eram ~11 s, sendo 1 s
para subir o Chrome, **4,3–4,7 s para a 1ª carga da página** (38 requisições pelo proxy britânico),
1,2 s de pausa fixa, 1,1 s de digitação, 1,7 s de consulta e 1,4 s para o certificado e o PDF. Hoje:

- **navegador QUENTE**, reaproveitado entre consultas: fecha após 10 min ocioso, depois de 50 usos
  ou em qualquer falha;
- imagem/fonte/CSS bloqueados **até a consulta** e liberados antes do certificado (o PDF mantém o
  logo da CAIXA);
- pausa depois do select de 1.200 para 300 ms e digitação de 70 para 15 ms/tecla (o campo é
  conferido antes de consultar).

Resultado em produção: **~9 s na 1ª consulta** (inclui subir o Chrome) e **~3–4 s nas seguintes**.
O próximo ganho seria um IP ISP **brasileiro** no lugar do britânico, porque cada conexão nova
atravessa o Atlântico duas vezes. Não foi medido.

## Textos medidos (2026-09-28)

| Situação do robô | Texto da CAIXA | O provider devolve | Cobra? |
|---|---|---|---|
| `REGULAR` | "A empresa abaixo identificada esta REGULAR no FGTS." + certificado | `200` com `data[0]` (situação, número, validade, `arquivo_rpa`) | sim |
| `NAO_VERIFICADA` | "Não foi possível verificar a regularidade junto à CAIXA. Solicitamos tentar mais tarde…" (CNPJ inexistente e CPF não-empregador) | `620` + `errors[frase]` → `CrfFgtsFonte::blocoDedupReembolsavel` | **estorna** |
| `IRREGULAR` | ⚠️ **não medido na tela**; casado por IRREGULAR/impedimento/PGFN | `620` + `errors[frase]` → INDETERMINADO com a situação lida | sim (a CAIXA respondeu sobre o alvo, como no lote 450) |
| REGULAR sem número de certificado | — | `retry` | não |
| tela desconhecida, Azion, ShieldSquare | — | `retry` (`FORMA_INESPERADA`/`DESAFIO_ANTIBOT`) | não |
| proxy ausente no nó | — | `fatal` (`CREDENCIAL_AUSENTE`) | não |

O robô não decide veredito. Quem decide é a `CrfFgtsFonte`, a mesma do ramo InfoSimples.

## Desenho

- **RPA:** `docker/rpa/src/crf-fgts/consulta.js`, rota `POST /crf-fgts/consultar`, fila própria. Sobe
  um Chrome **honesto** por consulta (`spawn` + `puppeteer.connect`, sem stealth, a receita da CND
  Federal), com `--proxy-server` + `page.authenticate`. ⚠️ `page.authenticate` funciona com o ISP;
  com o residencial `geo.iproyal.com` não funcionaria (ele derruba o CONNECT anônimo, ver `proxy-local.js`).
- **Egresso:** `RPA_CRF_PROXY_SERVIDOR/USUARIO/SENHA` no nó, vindos de `RPA_PROXY_ISP_*` do `.env`.
  É egresso próprio da rota, não o `RPA_PROXY_*`, que vale para o navegador inteiro.
- **Laravel:** `RpaClient::crfFgtsConsultar()` → `RpaCrfFgtsProvider` (`rpa_crf_fgts`, envelope no
  formato da InfoSimples) → `CrfFgtsFonte` (mesma chave, `arquivoDoRpa()` para o job adotar o PDF).
  `pronta()` no ramo do robô exige só o RPA configurado, não o token da InfoSimples.
- **Por que não uma `crf_fgts_direta` no `CaminhoDiretoResolver`:** a chave `crf_fgts` é lida por
  ~20 consumidores (score, alertas, relatório, Minha Empresa, monitoramento). Uma chave nova os
  deixaria cegos para o que o robô entregou. Trocar só o provider mantém todos funcionando.

## Deploy (2026-09-28)

Mesma receita do CJF ([`cjf-certidao-unificada.md`](../cjf/cjf-certidao-unificada.md) §Deploy): a imagem do
`rpa-1` não foi construída deste working tree, e recriá-lo mata o login humano gov.br.

Imagem **delta** `rpa-20260928-crf-c-amd64` = `FROM rpa-20260928-cjf-amd64` + `src/crf-fgts/` + o
`servidor.js` DELA com a rota + `testes/crf-fgts.test.js`. Nó próprio `rpa-crf` no compose. O
Laravel roteia `/crf-fgts/*` para ele por `rpa.crf_fgts.base_url` (`RpaClient::baseUrlDe`).

```bash
# rebuild: extrair o servidor.js da imagem-base, reaplicar a rota, copiar o módulo; SUBIR A TAG
docker run --rm --entrypoint cat felipedaige/oficialdata:rpa-20260928-cjf-amd64 /app/src/servidor.js > servidor.js
docker build -t felipedaige/oficialdata:rpa-<data>-crf-<letra>-amd64 .
docker compose --profile rpa up -d --no-deps rpa-crf
docker exec oficialdata-rpa-crf-1 sh -c 'cd /app && node --test testes/crf-fgts.test.js'
```

Quando o `rpa` for reconstruído com as rotas do CJF e do CRF, apagar `rpa-crf` e zerar
`RPA_CRF_FGTS_BASE_URL`.

## Log

- 2026-10-15 — "Sem empregador" (`620` "Não foi possível verificar a regularidade junto à CAIXA", sem PGFN) deixa de estornar: decisão do dono, a CAIXA respondeu sobre o alvo e a resposta basta. `CrfFgtsFonte::normalizar()` devolve `SEM_REGISTRO` (badge neutro "Sem registro", como o CTF do IBAMA; score não avalia); o bloco não vazio conta como resposta entregue, então fica fora de `_fontes_erro`, sem estorno e sem reconsulta. Vale para robô e revenda. Visto em CPF (lotes 748–951) e no CNPJ da casa (lote 853).

- 2026-10-15 — `NAO_VERIFICADA`/`IRREGULAR` passam a devolver `httpCode` `620` (era `200` com `620` só no corpo). A trilha do admin lê o `httpCode`: o lote #951 (CPF sem empregador, estornado) aparecia "falha permanente · 200". Breaker não muda (`erro_participante` + `origemRespondeu` já saíam antes).

- 2026-09-28 — Velocidade: navegador quente + bloqueio até a consulta + pausas curtas → de ~11 s para ~3–4 s (a partir da 2ª consulta), imagem `rpa-20260928-crf-c-amd64`.

- 2026-09-28 — **LIGADO em produção.** Worker resolve `crf_fgts` → `rpa_crf_fgts` (Magazine Luiza Regular, 13 s). CPF do dono sem empregador → estorno. ⚠️ O `scheduler-1` está preso a um inode antigo do `.env` (549909 × 524712 do host) e segue lendo `infosimples`: não executa consulta (quem executa são os workers), e recriá-lo derruba a sessão gov.br do eproc — fica para a próxima janela.

- 2026-09-28 — Robô, provider e nó `rpa-crf` no ar; e2e pelo `app-1` (Banco do Brasil Regular com
  PDF; CNPJ inexistente estornado). 
- 2026-09-27 — Acesso destravado pelo proxy ISP do IPRoyal (KYC feito); residencial/mobile seguem barrados em `.gov`.
