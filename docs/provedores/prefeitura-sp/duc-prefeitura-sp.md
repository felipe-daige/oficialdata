---
status: em-andamento
atualizado: 2026-12-08
owner: Felipe
tags: [plataforma, rpa, prefeitura-sp, duc, iptu, itbi, certidoes, imobiliaria]
---

# DUC — Demonstrativo Unificado do Contribuinte (Prefeitura de SP)

**Secretaria Municipal da Fazenda**, `duc.prefeitura.sp.gov.br`. Recon fechado em 2026-09-14 sobre o
**HTML salvo das telas logadas** — não sobre screenshot. Antes disso o inventário era de print, e
print é instrumento ruim: subestimou o portal.

> 🟢 **A trava de acesso caiu antes deste doc existir** — o login é **identificação, não
> titularidade**. Prova e método em
> [`../../verticais/imobiliaria/anexo-imovel-sp.md`](../../verticais/imobiliaria/anexo-imovel-sp.md)
> §"O BLOCO DO DUC CAIU".

---

## 1. As telas, e só existem cinco

| Tela | URL | Como se chega |
|---|---|---|
| Home | `portal/forms/frm01_Inicio.aspx?ac=HOME` (ou `?ac=ENTRAR`) | login |
| **Débitos do imóvel** | `portal/forms/frm014_ConsultaSQL.aspx?doc=<SQL 11 díg>` | 🔴 **GET puro, SQL na query string** |
| Central de Certidões | `portal/forms/frm017_CentralCertidao.aspx` | `btnCentralCertidoes` |
| Certidões e solicitações | `portal/forms/frm019_CertidaoSolicitacao.aspx` | `btnConsultaCertidoesSolicitacoes` |
| **Autenticidade** | `certidoes/forms_anonimo/frmConsultaAutenticacao.aspx` | 🟢 **`forms_anonimo` — SEM LOGIN** |

⚠️ **`frm014` é a exceção, não a regra.** Todo o resto é **ASP.NET WebForms**: navegação por
`__doPostBack` com `__VIEWSTATE` **fragmentado em até 10 campos** (`__VIEWSTATE`…`__VIEWSTATE9`,
~9 KB) mais `__EVENTVALIDATION`. Reproduzir isso em HTTP puro é frágil por desenho —
**este alvo pede NAVEGADOR**, como ONR e JUCESP.

## 2. O que cada tela oferece — pelos nomes reais dos controles

### Home (`frm01_Inicio`)

| Campo | Botão | Consulta |
|---|---|---|
| `txtCCM` | `btnOKDAMSP` | Débitos mobiliários + **guia DAMSP** (TFA/TFE/ISS-SUP/TRSS) |
| `txtSQL` | `btnOKIPTU` | Débitos imobiliários + **2ª via do IPTU** → leva ao `frm014` |
| `txtCCM2` | `btnPagamentos` | Consulta de **pagamentos** de tributos mobiliários |
| `txtCCM3` | `btnOKContrMob` | **Cadastro** de Contribuintes Mobiliários (CCM) |
| — | `btnCentralCertidoes` | vai para a Central |
| — | 🔴 `Button2` — **"Revalidar Sessão"** | a sessão EXPIRA e o portal oferece renovar |

Mais dois links `__doPostBack`: `lnkCCM` (lista de CCMs vinculados ao CPF/CNPJ) e `lnkSQL` (lista de
SQLs vinculados).

### Central de Certidões (`frm017_CentralCertidao`)

| Campo | Botão | Certidão |
|---|---|---|
| — | `btnEmitirCertidaoTributosMobiliarios` · `btnSolicitarCertidao` | Conjunta de Débitos **Mobiliários** (CPF/CNPJ raiz) |
| `txtSQL` | `btnOkSQL` | carrega o imóvel; **então** aparecem Emitir/Solicitar da imobiliária e a informativa |
| — | `btnEmitirCerdiaoImobiliariaRolNominal` *(sic, typo da origem)* | **Rol Nominal** — todos os imóveis do CPF/CNPJ |
| `txtSqlITBI` | `BtnValidaITBi` | **Recolhimento de ITBI** |

⚠️ Os botões do bloco imobiliário (`Emitir Certidão` / `Solicitar Certidão` / `Emitir certidão
informativa`) **não estão no HTML inicial** — nascem do postback do `btnOkSQL`. Quem automatizar tem
de esperar o re-render, não procurar seletor na primeira carga.

### Certidões e solicitações (`frm019_CertidaoSolicitacao`)

`txtSQL` + `cboNatureza` + `btnConsultar` / `btnLimpar`. É o **acompanhamento das assíncronas**:
valida, mostra status do pedido e permite reimpressão.

### Saída

`optDownload` com valor **`PDF`** em todas as telas de certidão. O documento sai em PDF.

## 3. 🔴 O achado que não estava em print nenhum: DELEGAÇÃO

O cabeçalho SenhaWeb, presente nas três telas, tem menu próprio:

```
Dados cadastrais · Restrição de acesso · Alteração de senha
🔴 Delegação de acesso · Permissão para delegação de acesso · Minhas permissões
```

mais o botão de imagem `SwebBtnRepresentacoes` — **"Representações"**.

**O SenhaWeb tem mecanismo FORMAL de representação.** Isso importa porque:

1. é o caminho legítimo para um cliente autorizar a OficialData **sem compartilhar senha** — o
   contrário do que se cogitou quando o bloqueio parecia ser de credencial;
2. é a saída provável para o **Rol Nominal**, a única consulta presa à titularidade (ele não tem
   campo de CPF/CNPJ: usa o do logado);
3. ⚠️ **nada disso foi testado.** Está aqui como porta mapeada, não como caminho provado.

## 4. O que NÃO é consulta nova

Os `SAIBA MAIS` são todos `__doPostBack` que expandem texto **na própria página**
(`lnkSaibaMaisOne`, `lnkSaibaMaisTwo`, `lnkCertITBI`). Não abrem tela nem serviço. A dúvida era
legítima e a resposta é não.

## 5. Inventário fechado — 11 consultas + 2 transversais

| # | Consulta | Chave | Tela |
|---|---|---|---|
| 1 | Débitos do imóvel (IPTU, contrib. melhoria, ISS constr. civil) | SQL | `frm014` |
| 2 | 2ª via do IPTU | SQL | Home |
| 3 | Certidão Conjunta de Débitos **Imobiliários** | SQL | `frm017` |
| 4 | Certidão Imobiliária Informativa / **Dados Cadastrais do Imóvel** | SQL | `frm017` |
| 5 | Certidão de **Recolhimento de ITBI** | SQL | `frm017` |
| 6 | Débitos mobiliários + guia **DAMSP** | CCM | Home |
| 7 | Pagamentos de tributos mobiliários | CCM | Home |
| 8 | Cadastro de Contribuintes Mobiliários | CCM | Home |
| 9 | Certidão Conjunta de Débitos **Mobiliários** | CPF/CNPJ | `frm017` |
| 10 | Certidão Imobiliária de **Rol Nominal** | CPF/CNPJ do LOGADO | `frm017` |
| 11 | Listas de SQLs / CCMs vinculados | CPF/CNPJ do LOGADO | Home |
| T1 | **Autenticidade de certidão** | nº da certidão | 🟢 anônima |
| T2 | Consulta de certidões e solicitações (status) | SQL + natureza | `frm019` |

**Regime:** `Emitir` = síncrono (imóvel regular). `Solicitar` = análise de pendências, assíncrono com
protocolo — acompanhada pelo `frm019`.

## 6. Pendências do recon

> **08/12/2026, teste único autorizado pelo Felipe** (detalhe no [ledger](smokes.md)): login por
> e-CNPJ pelo proxy ISP **brasileiro** (`200.234.132.153`), Chrome honesto, em contêiner descartável.
> O login PASSOU (SenhaWeb leu o certificado, sessão gravada). A leitura do `frm014` com SQL de
> TERCEIRO (`073.021.0210-4`, edital de leilão) derrubou a sessão: navegação de 45 s esgotada e volta
> a `frm01_Inicio.aspx?ac=EXPIRADO`, sem desafio de imagem nem reset. Mesmo sintoma de outubro, agora
> com IP brasileiro: cai a hipótese (a) do IP estrangeiro; sobra a (b), **SQL que não é do
> logado**. Valores de débito por SQL de terceiro não saem do DUC por este caminho. Caminho legítimo
> ainda não testado: a **delegação de acesso** do SenhaWeb (§3), em que o dono do imóvel autoriza
> o nosso CNPJ.

- **A26 (Certidão de Histórico de Contribuinte) ainda não casou** com nada daqui. A Informativa
  certifica *cadastro*, não *histórico*. Falta ler o `SAIBA MAIS` dela e a Certidão de Dados
  Cadastrais.
- **Nada foi EMITIDO ainda.** Porta confirmada, emissão não provada — e este repo já tem um caso
  (`pge_sp_cndt`, A16) que *"vende sem nunca ter emitido"*. Não repetir.
- **Delegação/representação não testada.**
- **Tempo de sessão não medido** (existe "Revalidar Sessão", então expira).
