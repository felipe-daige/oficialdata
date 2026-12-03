---
status: em-andamento
atualizado: 2026-12-02
owner: OficialData
tags: [judicial, tribunal, tjes]
---

# TJES — memória de cobertura

**Processos por CNPJ, 18/11/2026:** pelo PDPJ do CNJ (`pdpj_processos_tjes`), base nacional filtrada por este
tribunal, R$ 0, na varredura PJ e na busca nacional. Capa e último ato, sem a trilha; CPF sem prova.
Contrato e prova: [CNJ](../cnj/README.md#pdpj-fonte-por-tribunal--18112026).

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **ES**.

## Onde retomar

🟢 **05/11/2026 (tarde) — a certidão do TJES ESTÁ VENDENDO.** Três chaves liberadas
(`certidao_tjes` 1ª instância · `certidao_tjes_civel_2g` · `certidao_tjes_criminal_2g`), R$ 1,00 de
tabela cada, custo de provedor R$ 0,00, PF e PJ no catálogo, e o ES passou a aparecer no **dossiê
judicial** (`relatorios.certidoes_dossie.ES`), que até hoje não pintava nada no estado.

O caminho é robô próprio no nó **`rpa-tjes`** (`docker/rpa/Dockerfile.tjes`, `src/tjes/`), separado
do `rpa-1` porque exige credencial de proxy no `environment` — e dar env ao `rpa-1` custaria os
Chromes de login gov.br. Provas de ponta a ponta pelo nó, com o nosso CNPJ: certidões **2026626473**
(1ª instância, 67 s) e **2026626504** (2ª cível, 16 s), ambas `NADA CONSTA`, PDF adotado em
`comprovantes/`. Consumo do proxy: **53–66 KB por emissão** (a home crua tem 5,9 MB — o filtro de
tráfego de fundo e o aborto de imagem/CSS/fonte são o que fazem a diferença).

🟢 **PF HOMOLOGADO em 05/11 (noite): certidão 2026626560, NADA CONSTA, 13,5 s.** Só passou na
segunda grafia do nome da mãe — o cadastro aceita a forma curta e recusa a longa. Confirma que a
origem **compara com o cadastro oficial**, e é por isso que a recusa é `fatal` com a frase dela.

🔴 **Os TRÊS desfechos do ES, medidos:** (1) negativa com PDF; (2) **IMPEDIMENTO** — o positivo do
tribunal, sem PDF, com a contagem de processos ("identificou registros em 26 processos"), que vira
`Positiva` com contagem e `INDETERMINADO` sem ela; (3) **queda da origem** em alvo de milhares de
registros (`ERR_CONNECTION_CLOSED` após ~4 min), tratada como `TIMEOUT` sem cobrança.

⚠️ **"NADA CONSTA" não prova ausência histórica.** Medido no mesmo dia: CNPJ com processo de 2016
recebeu negativa; CNPJ com processo de 2026 recebeu impedimento. O corte parece ser registro ATIVO.

🔴 **Histórico do dado de PF (resolvido):** A origem **confere o nome da mãe contra o
cadastro** e recusa divergência com texto próprio: *"O nome da mãe informado não corresponde ao
cadastro. Verifique a grafia e tente novamente."* (medido com o CPF do dono em 05/11). Isso virou
código `CADASTRO_DIVERGENTE`, **`fatal` e sem cobrança**, com a frase da origem indo à tela — repetir
com o mesmo dado falharia para sempre. Homologar PF depende da grafia exata do cadastro.

### 🔴 Dois defeitos reais que a primeira emissão encontrou

1. **A ponte do proxy não fechava com túnel vivo.** `servidor.close()` não chama o callback enquanto
   existe conexão de pé (o residencial mantém keep-alive), então o `finally` do pedido nunca
   terminava e o nó ficou **`TJES_OCUPADO` para sempre**, recusando tudo com o portal no ar.
   Conserto: registrar e destruir os sockets, `closeAllConnections()`, `unref()` e corrida de 1 s.
   Teste de regressão com falso proxy que aceita e segura (`testes/tjes.test.mjs`) — ele PRENDE a
   suíte na versão antiga, que é o sintoma certo.
2. **A imagem do `rpa-1` não tem `src/navegador-honesto.js`** — o arquivo existe no CONTÊINER (posto
   em voo por alguma sessão) e não na imagem. O delta do TJES nasce da imagem do `rpa-ceat`, que o
   tem de verdade. Conferir `ls` na IMAGEM, nunca no contêiner, antes de escolher a base.

🟢 **05/11/2026 — a 4ª combinação foi MEDIDA e ABRE. O ES não é lista de rede, é rota.** Chrome
honesto (Chrome 153 real, `spawn` + `connect`, zero stealth) saindo pelo **residencial BR** devolveu
**200** nos dois hosts que davam 403: `www.tjes.jus.br` (título `TJES »`, 15,9 s, 5,9 MB com
sub-recursos) e `sistemas.tjes.jus.br`. Controle neutro ANTES de concluir qualquer coisa:
`api.ipify.org` deu `200` com IP residencial brasileiro — então a ferramenta funcionou, ao contrário
da tentativa de 03/11.

**O par que abre é navegador real + IP residencial JUNTOS.** Cada metade sozinha continua em 403
(medições de 02/11): curl do datacenter, curl do residencial e Chrome honesto do datacenter. Custo
da medição: **R$ 0,00 de provedor**; só banda do proxy residencial, e abortar `image`/`stylesheet`/
`font`/`media` derruba a página de 5,9 MB para **768 KB** — a conta de GB do IPRoyal é o único custo
real desta frente.

🔴 **Ferramenta: a imagem do `rpa-1` não tinha `src/proxy-local.js`** — era isso, e não o tribunal,
que travava a medição em 03/11. Resolvido em 05/11 por **delta** (`docker/rpa/Dockerfile.proxy-local`
→ `rpa-20261105-proxylocal-amd64`, 21 → 22 arquivos em `/app/src`), com o arquivo entrando no
contêiner EM VOO por `docker cp` (`/app` não é bind-mount) para não recriar o `rpa-1` e não custar
volta de 2FA nos Chromes gov.br `:90`/`:92`. ⚠️ O nó `rpa-ceat` já tinha ponte própria em
`src/ceat/comum.js` (`abrirPonte`/`comPonte`, com o filtro de tráfego de fundo do Chrome) — quem
precisar economizar GB deve preferir aquela.

### O que o ES entrega, por caminho

| Caminho | Estado medido em 05/11 |
|---|---|
| **Certidão negativa** (`sistemas.tjes.jus.br/certidao-negativa/`) | 🟢 **ABERTA, gratuita, SEM captcha, PF e PJ.** 3 emissões reais provadas (abaixo) |
| **Consulta processual pública** (`pje.tjes.jus.br/pje/ConsultaPublica/listView.seam`) | 🔴 `300` → *"Nesse momento a consulta deve ser realizada na base nacional do CNJ"* → `portaldeservicos.pdpj.jus.br/consulta` → `sso.cloud.pje.jus.br` (**JUSBR**, login gov.br). O TJES **não tem** consulta pública própria |
| **PJe logado** (`pje.tjes.jus.br/pje/login.seam`) | 🔴 parede `Human Verification` antes do login |
| **e-Jud** (`sistemas.tjes.jus.br/ejud/`) | 🔴 `200`, mas redireciona para `autenticacao02.tjes.jus.br` (CPF + senha) |

🟢 **Descoberta por NOME não precisa de gov.br (medido 05/11):** a API pública do DJEN aceita
`nomeParte` — `?siglaTribunal=TJES&nomeParte=<razão social>` devolveu 486 publicações do alvo
testado, sem login e sem custo. ⚠️ `numeroDocumento` e `cpfCnpjParte` são **ignorados** (devolvem o
total sem filtro), então busca por CPF/CNPJ continua fora: ou se cruza nome→documento no nosso
cadastro, ou se usa o JUSBR logado.

**Consequência para a varredura processual:** descoberta por CPF/CNPJ no estadual do ES **não existe
em portal do próprio tribunal** — ela mora no PDPJ/JUSBR, que exige sessão gov.br. Já temos esse
tipo de sessão viva (keep-alive PDPJ/SEEU no Chrome `govbr-recuperacao`), então o próximo passo é
medir a busca por documento DENTRO do JUSBR, não insistir no `pje.tjes.jus.br`.

## Como o produto chama

`RpaClient::tjesCertidao()` → `POST /tjes/certidao` no nó `rpa-tjes` (`rpa.tjes.base_url`), provider
`rpa_tjes`, fontes `CertidaoTjes*Fonte`. Uma emissão por vez no nó (`TJES_OCUPADO` no 409): a origem
leva 12–67 s e rajada só chama atenção. Sem `base_url` a chamada cairia no nó comum, que não tem a
rota — por isso `pronta()` exige a configuração, e a fonte fica indisponível **sem cobrar**.

## Contrato — certidão negativa de nada consta

`GET https://sistemas.tjes.jus.br/certidao-negativa/emitir` → `POST` para a mesma URL.
Sem captcha de nenhum tipo (reCAPTCHA, hCaptcha, Turnstile e captcha de imagem conferidos: nenhum).

| Campo | Observação |
|---|---|
| `rbPessoa` | radio; `J` = Pessoa Jurídica (o 2º do par) |
| `edCpf` · `edPrimeiroNome` · `edMae` · `edPai` | PF. `edPai` é o único opcional |
| `edCnpj` · `edRazaoSocial` | PJ |
| `cbInstancia` | `1` = 1ª Instância (Fóruns) · `2` = 2ª Instância (Tribunal) |
| `cbNatureza` + `cbNaturezaAux` | 🔴 **são os campos que o POST leva.** `#cbNatureza1`/`#cbNatureza2` têm só `id`, vivem em `div` com `display:none` e são copiados para os `hidden` pelo JS da página |

Natureza por grau — **1ª instância:** `99` Todas (exceto família) · `1` Cível · `5` Criminal ·
`6` Auditoria Militar · `98` Execuções Fiscais · `3` Família · `11` Recuperação Judicial e
Extrajudicial. **2ª instância:** `1` Cível · `5` Criminal (não há "todas").

Resultado em `/certidao-negativa/resultado`, **HTML**: o portal não serve PDF, só
`window.print()` — o PDF é nosso (`page.pdf`). A certidão declara as bases consultadas
(**E-Jud, SIEP, PROJUDI e PJe-1G**), traz número próprio, validade de **30 dias** e tem conferência
de autenticidade em `/certidao-negativa/autenticidade`.

⚠️ Só o **negativo** foi provado (alvo nosso, sem processo no ES). Que o positivo venha com classe,
data de distribuição e cartório distribuidor segue sendo **declaração do tribunal**, não medição.
Pendência de PF: o formulário exige **Nome da Mãe**, dado que não está na mão — emitir com o CPF do
dono depende dele.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Smokes](smokes.md): ledger das emissões reais, com número de certidão e custo.

## Contratos, provas e contexto

- Contrato da certidão acima, medido em 05/11/2026. Nada de consulta processual está contratado.
- A InfoSimples **não tem nenhum slug de ES**: o caminho é robô próprio ou nada.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [x] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo — **PJ feito** (1ª instância "todas exceto família", 2ª cível e 2ª criminal); PF pendente por falta do nome da mãe.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-02 — PDPJ vendido por grau na tela: `pdpj_processos_tjes_g1` e `_g2` (a origem não filtra grau; a relação é varrida até 2.000 e ficam os do grau). A combinada `pdpj_processos_tjes` saiu da vitrine e segue na busca nacional, numa chamada. [CNJ](../cnj/README.md#2026-12-02--pdpj-vendido-por-grau-na-vitrine).
- 2026-11-05 — **4ª combinação medida: Chrome honesto + residencial = `200`.** Certidão negativa aberta e sem captcha; **3 emissões reais** com o nosso CNPJ (1ª instância todas-exceto-família, 2ª cível, 2ª criminal), todas `NADA CONSTA`, R$ 0,00. Consulta pública própria **não existe**: `300` para o PDPJ/JUSBR com login gov.br. Ferramenta corrigida por imagem delta com `proxy-local.js`, sem recriar o `rpa-1`.
- 2026-11-03 — Tentativa pelo residencial com Chrome honesto FALHOU por defeito da ponte local escrita à mão (`ERR_SSL_PROTOCOL_ERROR` inclusive no alvo de controle). Nada se conclui; a 4ª combinação segue não medida.
- 2026-11-02 — 403 em TRÊS transportes: curl do datacenter, curl do residencial e **Chrome honesto do datacenter** (título `403 Forbidden`). Falta só navegador honesto pelo residencial. Custo R$ 0,00.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
