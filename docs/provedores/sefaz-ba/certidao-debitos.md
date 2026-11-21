---
status: concluido
atualizado: 2026-11-10
owner: OficialData
tags: [provedor, sefaz-ba, cnd-estadual, caminho-proprio, contrato]
---

# CND estadual da BA — Certidão Negativa de Débitos Tributários no DSCRE público

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Hoje a chave `cnd_estadual` com `uf=BA` sai pela InfoSimples (`sefaz/ba/certidao-debitos`, ~R$ 0,24).
O DSCRE é **ASP.NET WebForms público, sem login e sem captcha** — o mesmo fornecedor de desenho que
o RS já provou. Contrato medido em 30/10/2026 **só por `GET` público** — R$ 0, sem POST e sem emissão.

🔴 **ABERTA em 10/11/2026** (decisão do Felipe: abrir a API a todas as fontes, com smoke antes). O
ato real saiu: certidão **20265672231**, **negativa**, emitida 10/11/2026, válida até 09/01/2027, PDF
de 99.528 bytes, **2,68 s**, **R$ 0,00 de origem**, no CNPJ da casa — a mais rápida das três abertas
hoje. O gate `cnd_estadual_direta_ba` está descomentado em `advocacia.fontes_publicas_liberadas`, então
a BA saiu da InfoSimples **na tela e na API**, e `POST /v1/consultas/cnd-estadual-ba` responde a
cliente. Ledger: [smokes](smokes.md).

✅ **Homologado no desfecho NEGATIVO em 30/10/2026**, com ato autorizado no nosso próprio CNPJ:
certidão **20265414051**, PDF de 99.715 bytes, **2,32 s** nos três passos, R$ 0
([ledger](smokes.md)). Seguem por medir a **Positiva** e o **restritivo**.

## Contrato medido (30/10/2026, por GET)

| Passo | Chamada | Observação |
|---|---|---|
| 1. Sessão + estado | `GET https://servicos.sefaz.ba.gov.br/sistemas/DSCRE/Modulos/Publico/EmissaoCertidao.aspx` | `200`; cookie `ASP.NET_SessionId`; devolve `__VIEWSTATE`, `__VIEWSTATEGENERATOR`, `__EVENTVALIDATION` |
| 2. Emissão | `POST` no MESMO endereço (form) | **É A EMISSÃO**. `__EVENTTARGET=ctl00$PHConteudo$btnImprimir`. 🔴 **Não devolve o documento**: responde a página de novo, com `PHConteudo_div_mensagem` vazio, e manda `window.open('../../Relatorios/Relatorio.aspx')` |
| 3. Download | `GET .../sistemas/DSCRE/Relatorios/Relatorio.aspx`, **mesma sessão** | É aqui que vem o `application/pdf`. Sem este passo a leitura conclui "formato não reconhecido" com a certidão já emitida do outro lado |

### Campos, com a grafia EXATA

| Campo | Valor |
|---|---|
| `__EVENTTARGET` | `ctl00$PHConteudo$btnImprimir` — 🔴 o botão é um `<a>` com `__doPostBack`, não um submit: sem este alvo o postback não emite |
| `__EVENTARGUMENT` | vazio |
| `__VIEWSTATE` · `__VIEWSTATEGENERATOR` · `__EVENTVALIDATION` | ecoados do GET da MESMA sessão |
| `ctl00$nomeUsuario` | vazio (oculto da master page) |
| `ctl00$PHConteudo$TxtNumInscricaoEstadual` | IE, 11 dígitos — opcional |
| `ctl00$PHConteudo$TxtNumCNPJ` | **com máscara**: `00.000.000/0000-00` |
| `ctl00$PHConteudo$TxtNumCPF` | **com máscara**: `000.000.000-00` |

🔴 **Mascarado, não só dígitos.** `MascaraCNPJ`/`MascaraCPF` formatam o campo na digitação e no
`onBlur`, e os `maxlength` 18/14 são o tamanho COM máscara — é isso que o navegador envia. O campo
de CNPJ aceita LETRA (`somenteNumerosLetras`), o que acomoda o CNPJ alfanumérico.

⚠️ A página tem `ScriptManager` e um `UpdatePanel` (`updPanel`) com o botão entre os filhos, então o
navegador faz postback **assíncrono**. Mandamos o postback **completo** (sem `__ASYNCPOST`) e está
provado que funciona (30/10/2026). O delta assíncrono também funciona e traz o MESMO script em
`scriptBlock|ScriptContentNoTags` — nenhum dos dois carrega o PDF, que sempre vem no passo 3.

🔴 **O caminho do `window.open` é relativo ao diretório do formulário**, e contar os `../` errado
manda o GET para uma pasta que não existe: o desfecho vira `retry` **com a certidão emitida**. O
provider resolve a partir de `dirname()` da URL do formulário, e há teste para isso — foi assim que
o erro de um nível apareceu antes de ir para produção.

## O documento (medido na nossa certidão 20265414051, 30/10/2026)

PDF gerado pelo Crystal Reports (`RelCertidaoNegativa.rpt`), 99.715 bytes:

- título: `Certidão Negativa de Débitos Tributários` (arts. 113 e 114 da Lei 3.956/1981);
- `Certidão Nº: 20265414051`; `Emissão: 30/10/2026 16:05`; `CNPJ` mascarado;
- `Emitida em 30/10/2026, conforme Portaria nº 918/99, sendo válida por 60 dias`;
- abrangência impressa: **todos os estabelecimentos, inclusive o inscrito em Dívida Ativa da PGE**;
- autenticidade: "nas Inspetorias Fazendárias ou via internet".

🔴 **O leitor nativo de PDF não abre este documento.** `TextoPdf::identityH` leu **0** caracteres
(fluxo de objetos) e o `pdftotext -layout` leu 2.026. Por isso o provider usa
`TextoPdf::melhorEsforco()`, que tenta o nativo e cai no poppler — presente na imagem de produção,
ausente no contêiner de teste. Sem isso, **toda** certidão da BA sairia INDETERMINADA com o
documento certinho anexado.

🔴 **A razão social pode vir MASCARADA.** Para alvo sem inscrição estadual na BA — o nosso caso — o
campo imprime uma fileira de `X`. O provider descarta: devolver isso como nome do consultado seria
pior que não ter nome.

🔴 **A validade não vem como data.** `data_validade` é calculada: emissão **+ os dias que o próprio
documento declara**. Não há prazo fixo no código — se a SEFAZ mudar de 60 para outro número, o
documento manda.

## Os três desfechos

| Desfecho | Como se reconhece | Tratamento |
|---|---|---|
| Documento | `application/pdf` no passo 3 | ✅ **medido**: veredito lido do PDF (`Negativa` · `Positiva com Efeito de Negativa` · `Positiva`); ilegível → `INDETERMINADO`, documento anexado. Janela aberta e arquivo que não vem → `retry` |
| **Restrita ao contribuinte** | ⚠️ **HIPÓTESE** — `consultas.providers.sefaz_ba.restrita_regex` sobre a mensagem da tela (`PHConteudo_div_mensagem`, modal de erro) | `sucesso` com status `Restrita ao contribuinte`. **Nunca débito nem veredito negativo** |
| Repetir | mensagem não reconhecida, ou tela sem mensagem | `retry` (estorna e volta depois) |

A SEFAZ-BA emite três espécies (negativa, positiva e positiva com efeito de negativa, a "especial");
qual delas sai para TERCEIRO, e o que o portal faz quando não pode entregar, é o que o primeiro ato
vai dizer.

## Estado no código

| Peça | Onde |
|---|---|
| Provider | [`SefazBaDscreProvider`](../../../app/Services/Consultas/Providers/SefazBaDscreProvider.php) (`sefaz_ba_dscre`, em `consultas.providers_gratuitos`) |
| Fonte | [`CndEstadualDiretaBaFonte`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaBaFonte.php), sobre [`CndEstadualDiretaPortalFonteBase`](../../../app/Services/Consultas/Fontes/Advocacia/CndEstadualDiretaPortalFonteBase.php) |
| Troca de instância | `CaminhoDiretoResolver::efetiva()`, alvo `uf=BA` + `pronta()` |
| Gate | `cnd_estadual_direta_ba` — **comentado** em `config/advocacia.php` |
| Config | `consultas.providers.sefaz_ba` (URL, `restrita_regex`, timeout) |
| Testes | `tests/Feature/Consultas/CndEstadualDiretaBaTest.php` (14 casos, sem rede) + `tests/Unit/Advocacia/TextoPdfMelhorEsforcoTest.php`; fixtures em `tests/Fixtures/SefazBa/`, com o TEXTO da certidão real |
| Tempo | `consultas.tempos_fontes.cnd_estadual.sefaz_ba_dscre` — 2,3 s nos 3 passos, 1 amostra (30/10/2026) |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

## Log

- 2026-10-30 — **1º ato autorizado: certidão NEGATIVA 20265414051 no nosso CNPJ, 2,32 s, R$ 0.** Dois
  achados que o GET não mostrava: o postback **não** entrega o documento (manda abrir
  `../../Relatorios/Relatorio.aspx`, e é esse GET que devolve o PDF), e o PDF do Crystal Reports não é
  legível pelo leitor nativo — nasceu `TextoPdf::melhorEsforco()`, com fallback no poppler. Razão
  social mascarada para alvo sem inscrição na BA passou a ser descartada. Tempo parametrizado. Gate
  segue FECHADO.
- 2026-10-30 — Contrato medido por GET público (R$ 0, sem POST). Achados: o submit é `__doPostBack`
  e exige `__EVENTTARGET`; o documento vai mascarado (maxlength 18/14 é o tamanho com máscara); o
  campo de CNPJ aceita letra; o PDF é Crystal Reports e declara a validade em DIAS, não em data.
  Código escrito com gate FECHADO; nenhuma emissão, preço ou cota alterados.
