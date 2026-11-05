---
status: em-andamento
atualizado: 2026-11-05
owner: OficialData
tags: [judicial, tribunal, tjes]
---

# TJES — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **ES**.

## Onde retomar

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

**Consequência para a varredura processual:** descoberta por CPF/CNPJ no estadual do ES **não existe
em portal do próprio tribunal** — ela mora no PDPJ/JUSBR, que exige sessão gov.br. Já temos esse
tipo de sessão viva (keep-alive PDPJ/SEEU no Chrome `govbr-recuperacao`), então o próximo passo é
medir a busca por documento DENTRO do JUSBR, não insistir no `pje.tjes.jus.br`.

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

- 2026-11-05 — **4ª combinação medida: Chrome honesto + residencial = `200`.** Certidão negativa aberta e sem captcha; **3 emissões reais** com o nosso CNPJ (1ª instância todas-exceto-família, 2ª cível, 2ª criminal), todas `NADA CONSTA`, R$ 0,00. Consulta pública própria **não existe**: `300` para o PDPJ/JUSBR com login gov.br. Ferramenta corrigida por imagem delta com `proxy-local.js`, sem recriar o `rpa-1`.
- 2026-11-03 — Tentativa pelo residencial com Chrome honesto FALHOU por defeito da ponte local escrita à mão (`ERR_SSL_PROTOCOL_ERROR` inclusive no alvo de controle). Nada se conclui; a 4ª combinação segue não medida.
- 2026-11-02 — 403 em TRÊS transportes: curl do datacenter, curl do residencial e **Chrome honesto do datacenter** (título `403 Forbidden`). Falta só navegador honesto pelo residencial. Custo R$ 0,00.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
