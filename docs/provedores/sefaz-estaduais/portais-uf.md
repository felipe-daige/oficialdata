---
status: em-andamento
atualizado: 2026-10-29
owner: OficialData
tags: [provedor, origem, sefaz-estaduais, cnd-estadual, caminho-proprio]
---

# CND estadual — portais de emissão por UF

[Visão geral](README.md) · [Catálogo operacional](catalogo-operacional.md) · [Ledger](smokes.md) · [Contrato InfoSimples](../infosimples/README.md)

Levantamento para a pendência **CND Estadual própria por UF** (pedido do Felipe, 2026-10-14). As 27
URLs foram coletadas pelo operador nas páginas públicas da InfoSimples em 29/10/2026 e são a
**origem institucional** de cada UF — não substituem o contrato da revenda, que segue em
[`../infosimples/README.md`](../infosimples/README.md) §4.1 (slug `sefaz/{uf}/certidao-debitos`).

Sondagem de 29/10/2026: **GET público, sem login, sem emissão, R$ 0**. Mede apenas alcance do nosso
egresso e pistas de captcha/SSO no HTML — **não** homologa formulário, emissão para terceiro nem
documento. `pronta()` de nenhuma fonte muda por este arquivo.

| UF | Portal de emissão | GET 29/10 | Pista no HTML |
|---|---|---|---|
| AC | `http://sefazonline.ac.gov.br/sefazonline/app.cndprincipal` | 200 | — (título "Emissão/Reimpressão de CND"); **HTTP sem TLS** |
| AL | `https://contribuinte.sefaz.al.gov.br/certidao/#/emitir-certidao` | 200 | **hCaptcha** |
| AM | `http://sistemas.sefaz.am.gov.br/GAE/mnt/dividaAtiva/certidaoNegativa/emitirCertidaoNegativaNaoContPortal.do` | 200 | — (GAE, rota "NaoCont" = não contribuinte); **HTTP sem TLS** |
| AP | `https://www.sefaz.ap.gov.br/sate/seg/SEGf_AcessarFuncao.jsp?cdFuncao=DIA_060` | ❌ TLS | cadeia incompleta (emissor Soluti V2 GR46 OV TLS CA 2025); falta o intermediário no nosso bundle |
| BA | `https://servicos.sefaz.ba.gov.br/sistemas/DSCRE/Modulos/Publico/EmissaoCertidao.aspx` | 200 | — (módulo "Publico") |
| CE | `https://consultapublica.sefaz.ce.gov.br/certidaonegativa/preparar-consultar` | 200 | **reCAPTCHA** |
| DF | `https://ww1.receita.fazenda.df.gov.br/cidadao/certidoes/Certidao` | 200 | — |
| ES | `https://s2-internet.sefaz.es.gov.br/certidao/cnd` | ❌ timeout 60 s | sem resposta ao nosso egresso |
| GO | `http://www.sefaz.go.gov.br/Certidao/Emissao/` | 200 | —; **HTTP sem TLS** |
| MA | `https://sistemas1.sefaz.ma.gov.br/certidoes/jsp/emissaoCertidaoNegativa/emissaoCertidaoNegativa.jsf` | ❌ TLS | cadeia incompleta (emissor GlobalSign GCC R3 DV TLS CA 2020) |
| MG | `https://cdt.fazenda.mg.gov.br/` | 200 | **já é caminho próprio** — [sefaz-mg](../sefaz-mg/README.md), A1/mTLS + OAuth |
| MS | `https://servicos.efazenda.ms.gov.br/pndfis/Home/Emissao` | 200 | menciona captcha (provedor não identificado no HTML) |
| MT | `https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto?origem=60` | 200 | título é literalmente "SEFAZ-MT \| Captcha" |
| PA | `https://app.sefa.pa.gov.br/emissao-certidao/template.action` | ❌ resposta vazia, depois timeout | sem resposta ao nosso egresso |
| PB | `https://www.sefaz.pb.gov.br/servirtual/certidoes/emissao-de-certidao-de-debitos-cidadao` | 200 | **reCAPTCHA** + menção a certificado digital |
| PE | `https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal` | redireciona | **SSO `sso.sefaz.pe.gov.br` → broker gov.br** (confirma o levantamento de 19/10) |
| PI | `https://siatweb.sefaz.pi.gov.br/portal-publico/` | 200 | portal aberto, mas a **emissão exige login SIAT** e credenciamento negado em 19/10 — segue InfoSimples em duas etapas |
| PR | `https://cdwfazenda.paas.pr.gov.br/cdwportal/certidao/automatica` | 200 | shell SPA de 455 bytes; formulário carrega por JS |
| RJ | `https://crf-unificada-web.fazenda.rj.gov.br/crf-unificada-web/#/` | 200 | menciona captcha; SPA |
| RN | `https://uvt2.set.rn.gov.br/#/services/certidao-negativa/emitir` | ❌ timeout 60 s | sem resposta ao nosso egresso |
| RO | `https://portalcontribuinte.sefin.ro.gov.br/Publico/certidaoNegativa.jsp` | 200 | — (rota "Publico") |
| RR | `https://www.sefaz.rr.gov.br/empresa/certidao-negativa-de-debitos` | **404** | URL inválida; a home responde 200 — achar a rota certa antes de usar |
| RS | `https://www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic.aspx` | 200 | menciona captcha; **já é caminho próprio** — [CSF RS](../sefaz-rs/certidao-situacao-fiscal.md), no ar desde 19/10 |
| SC | `https://tributario.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/SolicitacaoCnd.aspx` | 200 | **reCAPTCHA**; redireciona para `sat.sef.sc.gov.br/...` (host final ≠ host da lista) |
| SE | `https://www.sefaz.se.gov.br/SitePages/emissao_certidao_negativa.aspx` | 200 | **reCAPTCHA** |
| SP | `https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND` | redireciona | **SSO `idp.sp.gov.br` → broker gov.br** |
| TO | `https://www.to.gov.br/sefaz/cnd-certidao-negativa-de-debitos/7h3xx8lr88vg` | 200 | página institucional, não o formulário — o link de emissão fica dentro dela |

## O que a sondagem muda no plano

🔴 **SP não é portal aberto.** A prioridade de 14/10 era "começar por SP e MS" pelo volume (SP 13 em
30 dias). O `EmitirECND` redireciona para `idp.sp.gov.br` (Keycloak) e de lá para o broker **gov.br**:
robô próprio de SP exige sessão gov.br em navegador, a mesma infraestrutura do MTE/juntas
([sessões logadas](../../plataforma/rpa/sessoes-logadas.md)), não um formulário com captcha. **MS, MT,
CE, SE, AL, PB, BA, RO, AC, AM, GO, DF** são os candidatos com formulário público.

**Captcha é a barreira dominante, não o login:** reCAPTCHA em CE, PB, SC, SE; hCaptcha em AL; página
de captcha dedicada em MT; menção em MS, RJ e RS. Antes de prometer UF nova, decidir o solucionador e
o custo por ato — e comparar com os ~R$ 0,24 da revenda.

**Três UFs não respondem ao nosso egresso** (ES, RN, PA) e **duas falham no TLS** (AP, MA, cadeia
incompleta do lado deles). O padrão de silêncio é o mesmo do
[CNDT/TST](../tst/cndt-tst.md) ([egresso e proxies](../../plataforma/egresso-e-proxies.md)) com datacenter, então medir por proxy BR antes de concluir que o
portal está fora do ar. AP/MA é só intermediário faltando — resolve adicionando a cadeia, sem
desligar verificação de certificado.

**RR está com URL errada** (404) — reencontrar a rota na home antes de qualquer teste.

## Pendências

- [ ] Medir formulário, captcha e documento de MS e MT (candidatos de volume com formulário público).
- [ ] Reconfirmar ES, RN e PA por egresso BR residencial antes de declarar portal inacessível.
- [ ] Completar a cadeia TLS de AP e MA no cliente HTTP, sem relaxar verificação.
- [ ] Reencontrar a URL de emissão de RR.
- [ ] Revisar a priorização: SP depende de sessão gov.br, não de captcha.

## Log

- 2026-10-29 — 27 URLs de portal coletadas pelo operador nas páginas públicas da InfoSimples e
  registradas aqui; sondagem por GET público (R$ 0, sem login, sem emissão). Nenhum contrato, gate,
  preço ou disponibilidade alterado. Achado que corrige a priorização de 14/10: SP exige gov.br.
