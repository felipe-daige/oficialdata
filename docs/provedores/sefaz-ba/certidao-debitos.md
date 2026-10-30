---
status: em-andamento
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, sefaz-ba, cnd-estadual, caminho-proprio, contrato]
---

# CND estadual da BA — Certidão Negativa de Débitos Tributários no DSCRE público

[Visão geral](README.md) · [Smokes](smokes.md) · [Spec por UF](../sefaz-estaduais/caminho-proprio.md) · [Portais por UF](../sefaz-estaduais/portais-uf.md)

Hoje a chave `cnd_estadual` com `uf=BA` sai pela InfoSimples (`sefaz/ba/certidao-debitos`, ~R$ 0,24).
O DSCRE é **ASP.NET WebForms público, sem login e sem captcha** — o mesmo fornecedor de desenho que
o RS já provou. Contrato medido em 30/10/2026 **só por `GET` público** — R$ 0, sem POST e sem emissão.

🔴 **Nada aqui homologa emissão.** No portal o postback do botão **é** a emissão, e ele não foi
dado ([smokes](smokes.md)).

## Contrato medido (30/10/2026, por GET)

| Passo | Chamada | Observação |
|---|---|---|
| 1. Sessão + estado | `GET https://servicos.sefaz.ba.gov.br/sistemas/DSCRE/Modulos/Publico/EmissaoCertidao.aspx` | `200`; cookie `ASP.NET_SessionId`; devolve `__VIEWSTATE`, `__VIEWSTATEGENERATOR`, `__EVENTVALIDATION` |
| 2. Emissão | `POST` no MESMO endereço (form) | **É A EMISSÃO**. `__EVENTTARGET=ctl00$PHConteudo$btnImprimir` |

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
navegador faz postback **assíncrono**. Mandamos um postback **completo** (sem `__ASYNCPOST`): o
mesmo handler roda e a resposta vem inteira — e é o único jeito de receber um PDF, que não cabe no
delta do UpdatePanel. Por confirmar no primeiro ato.

## O documento

PDF gerado pelo Crystal Reports (`RelCertidaoNegativa.rpt`). Texto medido num documento público de
27/01/2025 ([smokes](smokes.md)):

- título: `Certidão Negativa de Débitos Tributários` (arts. 113 e 114 da Lei 3.956/1981);
- `Certidão Nº: 20250511611`; `RAZÃO SOCIAL`; `INSCRIÇÃO ESTADUAL`; `CNPJ` mascarado;
- `Emitida em 27/01/2025, conforme Portaria nº 918/99, sendo válida por 60 dias`;
- abrangência impressa: **todos os estabelecimentos, inclusive o inscrito em Dívida Ativa da PGE**.

🔴 **A validade não vem como data.** `data_validade` é calculada: emissão **+ os dias que o próprio
documento declara**. Não há prazo fixo no código — se a SEFAZ mudar de 60 para outro número, o
documento manda.

## Os três desfechos

| Desfecho | Como se reconhece | Tratamento |
|---|---|---|
| Documento | resposta `application/pdf` (ou corpo em `%PDF`) | veredito lido do PDF (`Negativa` · `Positiva com Efeito de Negativa` · `Positiva`); ilegível → `INDETERMINADO`, documento anexado |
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
| Testes | `tests/Feature/Consultas/CndEstadualDiretaBaTest.php` + fixtures em `tests/Fixtures/SefazBa/` (sem rede) |

Preço: `consultas.fontes.cnd_estadual` (R$ 0,40) — **do produto, não do caminho**.

## Log

- 2026-10-30 — Contrato medido por GET público (R$ 0, sem POST). Achados: o submit é `__doPostBack`
  e exige `__EVENTTARGET`; o documento vai mascarado (maxlength 18/14 é o tamanho com máscara); o
  campo de CNPJ aceita letra; o PDF é Crystal Reports e declara a validade em DIAS, não em data.
  Código escrito com gate FECHADO; nenhuma emissão, preço ou cota alterados.
