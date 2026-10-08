---
status: handoff
atualizado: 2026-09-14
owner: Felipe
tags: [plataforma, rpa, prefeitura-sp, duc, due-diligence, imobiliaria]
---

# Handoff — DUC da Prefeitura de SP: integrar TODAS as consultas

**Objetivo do Felipe:** *"quero oferecer TUDO que tiver disponível no DUC — construir integrações
para TODAS as possíveis consultas e certidões."*

Este doc existe para a próxima sessão começar do zero de contexto e não repetir nada.

> **Leia junto:** [`rpa/duc-prefeitura-sp.md`](../provedores/prefeitura-sp/duc-prefeitura-sp.md) é o recon técnico (telas,
> nomes de controle, campos). Este handoff é **estado + decisões + o que fazer agora**.

---

## 1. Em três frases

O DUC (`duc.prefeitura.sp.gov.br`) é o portal da Secretaria Municipal da Fazenda de SP. Ele guarda
**11 consultas + 2 transversais** sobre imóvel (chave `SQL`), empresa (chave `CCM`) e pessoa
(`CPF/CNPJ`) — incluindo certidões com fé pública.

🟢 **A trava que parecia existir NÃO existe:** o login gov.br **identifica quem consultou, não
restringe o que pode ser consultado**. SQL de terceiro passa.

**Impacto:** destrava linhas da due diligence de imóvel urbano que estavam marcadas como perdidas, e
abre consultas que o checklist do cliente nem pede.

## 2. 🟢 O que está PROVADO (não re-medir)

| Fato | Evidência |
|---|---|
| 🔴 **O login é identificação, não titularidade** | CPF do Felipe logado + SQL `00904606074` (AV PAULISTA 1111, sem vínculo) → detalhamento completo devolvido |
| A Central de Certidões também aceita SQL avulso | texto da própria tela: *"selecione um dos imóveis vinculados ao seu CPF/CNPJ **ou informe o nº do SQL**"* |
| Imóvel de terceiro fica **apto a emitir** | *"Situação regular para emissão da certidão tributária imobiliária"* com SQL `00904701662` |
| **`frm014` é GET puro** | `frm014_ConsultaSQL.aspx?doc=<SQL 11 díg>` — SQL na query string, sem POST e sem captcha |
| A autenticidade é **anônima** | `certidoes/forms_anonimo/frmConsultaAutenticacao.aspx`, sem login |
| Saída é **PDF** | `optDownload` com valor `PDF` em todas as telas de certidão |
| Os `SAIBA MAIS` **não são consultas** | são `__doPostBack` que expandem texto na própria página |

## 3. 🔴 O que ainda NÃO está provado (e não pode ser vendido como se estivesse)

| Pendência | Como resolver | Custo |
|---|---|---|
| **Nada foi EMITIDO** | clicar `Emitir Certidão` num imóvel regular e guardar o PDF | 1 clique |
| **A26 (Histórico de Contribuinte) não casa com nada** | ler o `SAIBA MAIS` da Imobiliária Informativa + abrir a *Certidão de Dados Cadastrais do Imóvel* | 2 cliques |
| **Rol Nominal sobre terceiro** | não tem campo de CPF/CNPJ — usa o do logado. Testar via Representações | — |
| **Delegação / Representação** | menu existe (`Delegação de acesso`, `Minhas permissões`, `SwebBtnRepresentacoes`); nunca aberto | — |
| **Tempo de sessão** | existe botão "Revalidar Sessão", então expira. Não medido | cronômetro |
| **Taxa** | nenhuma tela mostrou cobrança, mas ninguém emitiu | sai junto do 1º `Emitir` |

🔴 **Este repo já tem o caso `pge_sp_cndt` (A16), que "vende sem nunca ter emitido".** Não repetir:
**porta confirmada ≠ emissão provada.**

## 4. O inventário — 11 consultas + 2 transversais

| # | Consulta | Chave | Tela | Serve a |
|---|---|---|---|---|
| 1 | Débitos do imóvel (IPTU · contrib. melhoria · autos e notificação do **ISS da Construção Civil**) | SQL | `frm014` | **A29/A30** |
| 2 | 2ª via do IPTU | SQL | Home | **A27** |
| 3 | Certidão Conjunta de Débitos **Imobiliários** (inscritos + não inscritos em DA) | SQL | `frm017` | **A29** |
| 4 | Imobiliária Informativa → **Certidão de Dados Cadastrais do Imóvel** | SQL | `frm017` | **A27**, candidata a A26 |
| 5 | Certidão de **Recolhimento de ITBI** | SQL | `frm017` | 🟢 fora do checklist |
| 6 | Débitos mobiliários + guia **DAMSP** (TFA/TFE/ISS-SUP/TRSS) | CCM | Home | Anexo III |
| 7 | Pagamentos de tributos mobiliários | CCM | Home | Anexo III |
| 8 | Cadastro de Contribuintes Mobiliários | CCM | Home | Anexo III (ver A14/A78 — hoje `pref_sp_ccm`) |
| 9 | Certidão Conjunta de Débitos **Mobiliários** | CPF/CNPJ raiz | `frm017` | Anexo III |
| 10 | **Rol Nominal** — todos os imóveis de um CPF/CNPJ | CPF/CNPJ do LOGADO | `frm017` | 🟢 busca de bens |
| 11 | Listas de SQLs / CCMs vinculados | CPF/CNPJ do LOGADO | Home | — |
| T1 | **Autenticidade de certidão** | nº da certidão | anônima | prova de integridade |
| T2 | Status de certidões e solicitações | SQL + natureza | `frm019` | acompanhar as assíncronas |

**Regime:** `Emitir` = **síncrono** (imóvel regular, PDF na hora). `Solicitar` = **assíncrono**
(análise de pendências, com protocolo, acompanhado pelo `frm019`). As duas metades já têm máquina
nossa: fonte comum e o relógio de expediente + painel das fontes assíncronas.

## 5. Como isso muda a due diligence de imóvel urbano SP

Doc da vertical: [`../verticais/imobiliaria/anexo-imovel-sp.md`](../verticais/imobiliaria/anexo-imovel-sp.md)
· planilha convertida: [`../verticais/imobiliaria/planilha-imovel-urbano-sp.md`](../verticais/imobiliaria/planilha-imovel-urbano-sp.md)

| Linha | Estava | Fica |
|---|---|---|
| **A27** valor venal IPTU | ❌ "DUC com login" | 🟢 **Certidão de Dados Cadastrais** — a planilha do cliente NOMEIA esse documento |
| **A29** certidão de débitos imobiliários | 🟡 origem morta | 🟢 **2ª rota** pelo DUC |
| **A30** extrato de débitos | 🟡 origem morta | 🟢 `frm014` entrega |
| **A26** histórico de contribuinte | ❌ | ⚠️ sem par ainda — 2 cliques decidem |
| **A50/A51/A53** edificação e Habite-se | ❌ "DUC" | 🔴 **NUNCA foram do DUC** — são de urbanismo (SMUL), portal não mapeado |

🔴 **Correção de fato:** o DUC é da **Fazenda**. Habite-se e Histórico de Edificação são documentos de
**obra/urbanismo**. O doc da vertical afirmava que saíam daqui e estava errado.

## 6. Arquitetura — o que o recon já decide

1. 🔴 **Tem que ser NAVEGADOR, não HTTP.** O portal é ASP.NET WebForms com `__VIEWSTATE`
   **fragmentado em até 10 campos** (~9 KB) + `__EVENTVALIDATION`, e navegação por `__doPostBack`.
   Montar isso à mão é frágil por desenho. Molde: as famílias `onr` e `jucesp` do
   `docker/rpa/src/`.
2. **`frm014` é a exceção** — GET com o SQL na query string. Uma sessão autenticada + 1 GET por
   imóvel. É a consulta mais barata do portal; provavelmente a primeira a construir.
3. **Sessão é o ativo caro.** Login gov.br + "Revalidar Sessão" ⇒ o desenho é sessão longa reusada
   por muitas consultas, como o ONR já faz (`RPA_ONR_SESSAO_TTL_MIN`, `MANTER_A_CADA_MIN`).
4. **Esperar o re-render.** Os botões da certidão imobiliária **não existem** no HTML inicial —
   nascem do postback do `btnOkSQL`.
5. **Uma conta só, da OficialData.** Precedente decidido: o ONR intermedia com conta PJ própria
   (custódia por usuário morreu). ⚠️ Consequência: todo acesso fica logado como F D D.
6. **Autenticidade é anônima** ⇒ pode virar fonte separada e gratuita, sem consumir sessão.

## 7. Decisão de escopo em aberto (é o próximo passo)

As 11 consultas **não são um projeto só** — elas se separam por chave e servem produtos diferentes:

| Bloco | Itens | Produto |
|---|---|---|
| 🏠 **Imobiliário** (`SQL`) | 1–5 | due diligence de imóvel — **destrava A27/A29/A30 agora** |
| 🏢 **Mobiliário** (`CCM`) | 6–9 | regularidade de empresa — Anexo III |
| 👤 **Pessoa** (`CPF/CNPJ`) | 10–11 | busca de bens |
| 🔧 **Transversais** | T1, T2 | infraestrutura dos três |

**Recomendação:** um spec por bloco, começando pelo **imobiliário** — é o que está na mesa do
cliente e é ele que valida sessão, `Emitir`/`Solicitar` e PDF para os outros dois herdarem.
**O Felipe ainda não decidiu** entre isso e tratar os 13 como projeto único.

## 8. Insumos prontos para testar

SQLs reais de terceiros, tirados do **GeoSampa** (WFS público, sem token — o mesmo que já usamos):

| Imóvel | SQL | 11 dígitos | Situação |
|---|---|---|---|
| AV PAULISTA, 1106 | `009.047.0166-2` | `00904701662` | **ATIVO** |
| AV PAULISTA, 2278 | `010.051.0005-5` | `01005100055` | ATIVO |
| AV PAULISTA, 1374 | `009.028.0004-3` | `00902800043` | ATIVO |
| AV PAULISTA, 1111 | `009.046.0607-4` | `00904606074` | ⚠️ **CANCELADO** — não usar para certidão |

Como pegar mais (endereço → SQL), em uma chamada:

```bash
curl -s -G "http://wfs.geosampa.prefeitura.sp.gov.br/geoserver/geoportal/wfs" \
  --data-urlencode "service=WFS" --data-urlencode "version=2.0.0" \
  --data-urlencode "request=GetFeature" --data-urlencode "typeNames=geoportal:lote_cidadao" \
  --data-urlencode "count=6" --data-urlencode "outputFormat=application/json" \
  --data-urlencode "propertyName=cd_setor_fiscal,cd_quadra_fiscal,cd_lote,cd_digito_sql,nm_logradouro_completo,cd_numero_porta,tx_situ_lote" \
  --data-urlencode "CQL_FILTER=nm_logradouro_completo LIKE '%PAULISTA%' AND qt_area_construida > 5000"
```

O SQL de 11 dígitos é `cd_setor_fiscal(3) + cd_quadra_fiscal(3) + cd_lote(4) + cd_digito_sql(1)`.

## 9. 🔴 Regras de método que este alvo já cobrou

1. **"Exige login" não é "exige credencial do cliente".** Essa conclusão entrou no doc sem teste e
   custou a frente inteira parada. O teste que decide: **logar com a própria conta e consultar coisa
   de TERCEIRO.** Dois minutos.
2. **Screenshot é instrumento ruim.** O primeiro inventário saiu de print e subestimou o portal;
   o HTML salvo (Ctrl+S) revelou a tela anônima, o `frm019`, a delegação e o ViewState fragmentado.
   **Inventário de portal se faz sobre o HTML, não sobre a imagem.**
3. **Leia o que o cliente mandou.** A A27 estava resolvida no texto-modelo da própria planilha, que
   cita *"conforme Certidão de Dados Cadastrais"* — e a linha foi marcada ❌ sem ninguém procurar.
4. **Porta confirmada ≠ emissão provada.** Ver `pge_sp_cndt` (A16).

## 10. Estado do repositório

**Nada commitado** — árvore compartilhada entre sessões. Arquivos tocados/criados:

| Arquivo | O que é |
|---|---|
| `docs/provedores/prefeitura-sp/duc-prefeitura-sp.md` | 🆕 recon técnico do portal |
| `docs/plataforma/HANDOFF-2026-09-14-duc-prefeitura-sp.md` | 🆕 este doc |
| `docs/verticais/imobiliaria/anexo-imovel-sp.md` | § "O BLOCO DO DUC CAIU" + cardápio da Central |
| `docs/verticais/imobiliaria/planilha-imovel-urbano-sp.md` | 🆕 planilha do cliente convertida (35 linhas) |
| `docs/verticais/imobiliaria/planilha-antecessores-sp.md` | 🆕 idem, Anexo III (88 linhas) |
| `Lista Padrão *.xlsx` (2) | originais do cliente, **na raiz do repo** — 🔴 **não apagar**: o .md não traz os textos-modelo da coluna "Informações" |
| `docs/verticais/imobiliaria/recon-duc/` | 🆕 **a fonte do recon**, movida da raiz em 2026-09-14 |

O `recon-duc/` guarda o material bruto de onde saiu o inventário:

| Arquivo | O que é |
|---|---|
| `duc-home.html` | HTML salvo da Home logada (`frm01_Inicio`) |
| `duc-central-certidoes.html` | HTML da Central de Certidões (`frm017`) |
| `duc-consultar-certidao-solicitante.html` | HTML do acompanhamento (`frm019`) |
| `duc-central-01-topo.png` | Central: cabeçalho + certidão mobiliária |
| `duc-central-02-certidoes-imovel.png` | Central: bloco imobiliário com SQL de terceiro carregado |
| `duc-central-03-itbi.png` | Central: informativa, Rol Nominal e ITBI |

⚠️ **O HTML é o instrumento, o PNG é só ilustração.** Foi o HTML que revelou a tela anônima, o
`frm019`, a delegação do SenhaWeb e o ViewState fragmentado — nada disso aparecia nos prints.
