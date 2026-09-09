---
status: em-andamento
atualizado: 2026-09-09
owner: Felipe
tags: [verticais, imobiliaria, due-diligence, imovel, sao-paulo, geosampa]
---

# Anexo I — DO IMÓVEL: o checklist do cliente, linha a linha

> **O que é:** um cliente mandou a planilha `Lista Padrão Imóvel Urbano SP.xlsx` — o checklist real
> que o escritório dele preenche numa due diligence de imóvel urbano na capital. Este doc rastreia
> **cada linha do Anexo I contra o que a plataforma entrega**, e é a lista de trabalho da frente.
> **Onde mora o contrato das origens:** [`../../plataforma/rpa/geosampa.md`](../../plataforma/rpa/geosampa.md).
> **Onde mora o ICP e os kits:** [`README.md`](README.md).
> **Irmã:** a planilha `Lista Padrão Antecessor(es) SP.xlsx`, sobre o VENDEDOR, já é coberta quase
> inteira pelas fontes do kit de advocacia — ver `../../backlog.md` (2026-09-08).

## Placar

**9 das 18 linhas** de "Certidão / Documento" do Anexo I, mais **2 itens da seção de registro**
(matrícula e inteiro teor) e o valor de referência do ITBI.

⚠️ **Contagem honesta:** durante a sessão de 2026-09-09 o placar foi dito como "11 de 18", somando
matrícula e inteiro teor às 18 linhas de certidão — o que mistura duas seções da planilha. O número
correto é **9/18 nas certidões**, e as outras duas entregas são da seção *DADOS DO REGISTRO*.

## O quadro

| # | O que a planilha pede | Estado | Fonte / motivo |
|---|---|---|---|
| A8–A10 | Matrícula (visualização) | ✅ | `registradores_matricula` — R$ 12,84 |
| A8–A10 | Certidão de inteiro teor | ✅ | `registradores_certidao` — R$ 96,83 |
| A26 | Certidão de Histórico de Contribuinte | ❌ | portal **DUC**, com login gov.br/Senhaweb |
| A27 | Valor Venal (IPTU) | ❌ | DUC com login — **não confundir com A28**, que é o ITBI |
| A28 | Valor Venal de Referência (ITBI) | ✅ | `pref_sp_valor_referencia` — R$ 1,00 |
| A29 | Certidão de Débitos de Tributos Imobiliários | 🟡 | contrato **fechado**; a origem não responde a ninguém — ver §pendências |
| A30 | Extrato de Débitos de Tributos Imobiliários | 🟡 | idem A29 |
| A31 | Multas Administrativas / UNAI | ❌ | sem caminho medido |
| A35 | IPHAN (tombamento federal) | ✅ | `geosampa_tombamento` |
| A36 | CONPRESP + CONDEPHAAT | ✅ | `geosampa_tombamento` — contorna o Imperva do portal estadual |
| A37 | Desapropriação (DESAP) | ✅ | `geosampa_desapropriacao` |
| A38 | Melhoramento Viário | ✅ | `geosampa_melhoramento_viario` |
| A39 | Desapropriação pelo Metrô | ✅¹ | `geosampa_metro_cptm` |
| A40 | Desapropriação pela CPTM | ✅¹ | `geosampa_metro_cptm` |
| A44 | GeoSampa (restrições do terreno) | ✅ | `geosampa_geotecnico` |
| A45 | CETESB (áreas contaminadas) | ✅ | `geosampa_areas_contaminadas` — **por imóvel**, não por nome |
| A46 | SVMA — autos de infração e denúncias | ❌ | camada de contaminação ≠ auto de infração; sem caminho |
| A50 | Certidão de Histórico de Edificação | ❌ | documento é do DUC (login) |
| A51 | Habite-se / Regularidade da Edificação | ❌ | idem A50 |
| A52 | CND do INSS da obra (CNO) | 🟢 | **PRÓXIMA A CONSTRUIR** — mesma SPA da `cnd_federal`, rota `#/home/cno`; recon feito |

¹ **A39/A40 entregam TRIAGEM, não o ofício.** A planilha pede *"protocolo nº"* do Metrô e da CPTM;
a camada municipal diz se vale abrir o requerimento. A ressalva vai em toda resposta, inclusive na
negativa. Ver `geosampa.md` §4f.

## As 6 fontes construídas em 2026-09-08/09

Todas sobre o **WFS aberto do GeoSampa**, todas por **SQL do imóvel**, todas **R$ 0 de provedor**,
todas fontes de DADO (sem veredito) com a ressalva de que não substituem a certidão:

`geosampa_melhoramento_viario` · `geosampa_tombamento` · `geosampa_areas_contaminadas` ·
`geosampa_geotecnico` · `geosampa_desapropriacao` · `geosampa_metro_cptm`

Uma peça de infraestrutura (`GeoSampaProvider`) paga as seis; fonte nova na família é **1 linha no
mapa `CAMADAS` + 1 classe `Fonte` + o rito**.

## O que falta — 9 linhas, 4 bloqueios

Nem toda linha aberta está aberta pelo mesmo motivo, e a diferença decide o que fazer com cada uma.

| Bloqueio | Linhas | O que é | Sai um dia? |
|---|---|---|---|
| **Origem não responde** | A29, A30 | Débitos e extrato de tributos imobiliários | ✅ contrato e OCR prontos; sai no dia em que o portal voltar |
| **Login gov.br / Senhaweb (DUC)** | A26, A27, A50, A51 | Histórico de contribuinte, valor venal do IPTU, histórico de edificação, Habite-se | ⚠️ só com credencial DO CLIENTE, ou atendimento assistido |
| **Sem caminho medido** | A31, A46 | Multas administrativas (UNAI), autos de infração da SVMA | ❓ nunca foram medidos — recon pendente, R$ 0 |
| **Nenhum — recon feito, é construir** | A52 | CND do INSS da obra (CNO) | 🟢 **escolhida para atacar**; muda rota + `tipoContribuinte:'OBRA'` + campo `afericao` |

🔴 **`iptu.prefeitura.sp.gov.br/login` NÃO exige login** — o nome da rota engana. A tela pede só o
número do IPTU e um captcha de 4 dígitos, e foi isso que reclassificou A29/A30 de "precisa de
credencial" para "só falta a origem responder". Quem exige credencial é o **DUC**
(`duc.prefeitura.sp.gov.br`), que é outro portal e responde por A26, A27, A50 e A51.

⚠️ **A27 (valor venal do IPTU) é a mais confundida com A28**, que já está ✅. São coisas diferentes:
A28 é o **valor de referência do ITBI** (`pref_sp_valor_referencia`, R$ 1,00, no ar); A27 é o valor
venal da planta genérica, que sai do DUC com login.

**Ordem sugerida quando a frente voltar:** **A52 primeiro** (recon feito em 2026-09-09, robô existente) → A31 e A46 (recon
grátis, nunca medidos) → A29/A30 (esperar a origem) → o bloco do DUC (depende de decisão de produto
sobre credencial do cliente, não de engenharia).

## Pendências, por dificuldade

**1. O bloco do portal de IPTU (A26, A27, A29, A30, A31)** — o mais valioso do que resta, porque
débito de IPTU é dívida *propter rem*: acompanha o imóvel e cai no colo do comprador.

- ✅ O portal de débitos (A29/A30) **não exige login**, o contrato está fechado em `geosampa.md`
  §6b (`Code` é o `CaptchaToken`) e o OCR acertou 5 de 5 em 2026-09-09.
- 🔴 **A consulta não responde a ninguém — nem a IP limpo com navegador real.** O dono do produto
  abriu o portal na conexão residencial dele e recebeu **"Tente novamente"**; do WSL da mesma máquina
  o `POST` resetou 5 de 5 e o `GET` trouxe o desafio TSPD de 47 KB. **Não é o nosso egresso.**
- ⛔ **Nada a comprar.** A leitura da manhã dizia que faltava "uma saída limpa" e estava errada:
  proxy, VPS ou instância nova **não resolveriam**. Ficam medidos e descartados — Webshare (10 IPs
  free, 6 países, todos recebem o desafio), IPRoyal (`403` do próprio proxy para `.gov.br`),
  Proxyrack e Bright Data (bloqueiam domínio governamental por política).
- 📋 **Derrubadas por medição:** método, cookie `TSPD_101`, corpo/token, perfil do navegador,
  HTTP/2, User-Agent, sorteio probabilístico e reputação de IP. A tabela completa está em
  `geosampa.md` §6b, para ninguém refazer.
- ⚠️ **Os resets são intermitentes** — medição única não vale aqui, tem de repetir.
- 🩺 **Canário barato, quando quiser reavaliar:** pedir a alguém em conexão comum que abra
  `https://iptu.prefeitura.sp.gov.br/` e faça uma consulta. Voltando os débitos, a fonte sai no mesmo
  dia: contrato, OCR e cliente já estão prontos.
- 🚫 **Não pedir liberação dos slugs 🔒 à InfoSimples** — decisão do dono do produto
  ([[feedback-construir-nunca-pedir-liberacao]]).

**2. A46 (SVMA — autos de infração)** — não medida. A camada de contaminação responde outra
pergunta; auto de infração ambiental é outro cadastro.

**3. A50/A51 (edificação) e A26 (histórico de contribuinte)** — o documento sai do DUC, que exige
gov.br/Senhaweb. Aqui credencial é obstáculo real, não suposição.

**4. A52 (CND de obra/CNO) — 🟢 ESCOLHIDA, recon feito em 2026-09-09.** Sai da **mesma SPA** que o
robô da `cnd_federal` já vence: rota `#/home/cno`, campo `niContribuinte` idêntico, mesmo hCaptcha,
mesmos botões Consultar/Emitir. Muda `tipoContribuinte:'OBRA'` e entra o campo `afericao` (3
dígitos). Contrato medido em
[`../../plataforma/rpa/cnd-federal.md`](../../plataforma/rpa/cnd-federal.md) § "A MESMA SPA emite
CERTIDÃO DE OBRA". ⚠️ A entrada é o número do CNO, que **não derivamos** do SQL nem da matrícula.

## Decisões que valem para a frente inteira

- 🔴 **Camada é DADO, nunca certidão.** A Prefeitura publica o mapa como dado aberto **e** vende a
  certidão no balcão; só a segunda tem fé pública. Todo texto afirma "consta / não consta segundo a
  base cartográfica do Município" e diz que **não substitui** a certidão. Travado em teste nas 6.
- 🔴 **Fonte de imóvel não tem veredito.** Tombamento, unidade geotécnica e área de influência não
  são irregularidade de ninguém — são atributos do bem. Todas entram em `FonteSemVeredito`.
- ⚠️ **Cobertura é do município de São Paulo.** Imóvel de outra cidade não tem SQL: a fonte fica
  INDISPONÍVEL, nunca devolve zero — zero aqui seria "nada consta" falso.

## Log de progresso

- 2026-09-09 (recon A52, R$ 0) — **a Certidão de Obra sai da MESMA SPA da `cnd_federal`.** Rota
  `#/home/cno`, campo `niContribuinte` idêntico ao que o robô já preenche, mesmo hCaptcha, mesmos
  botões Consultar/Emitir; muda só `tipoContribuinte:'OBRA'` e o campo extra `afericao` (3 dígitos).
  Contrato completo em [`../../plataforma/rpa/cnd-federal.md`](../../plataforma/rpa/cnd-federal.md)
  § "A MESMA SPA emite CERTIDÃO DE OBRA". ⚠️ A entrada é o número do CNO, que **não derivamos** —
  confirmar com o escritório que eles o têm.
- 2026-09-09 (2ª remedição) — a trava de A29/A30 **não é o nosso IP**, como a entrada anterior dizia.
  Provado pelo caminho mais barato e que faltava: o dono do produto tentou do navegador dele, em
  conexão residencial, e a consulta deu "Tente novamente". Oito hipóteses caíram por medição.
  **Nenhum gasto de infra se justifica** — o item fica parado, com contrato e OCR prontos.
- 2026-09-09 — A39/A40 (Metrô/CPTM) entregues como triagem; as 3 camadas antes servidas por `bbox`
  promovidas a `dwithin` (precisas). Recon do portal de IPTU: contrato inteiro, OCR provado, POST
  travado no `TSPD_101`. Conecta gov.br descartado (é governo-para-governo). Este doc criado, e o
  `imobiliaria.md` virou diretório para recebê-lo.
- 2026-09-08 — 5 fontes no ar (A38, A35+A36, A45, A44, A37) a partir da descoberta do WFS aberto do
  GeoSampa. Anexo saiu de 2 para 9 linhas de certidão cobertas.
