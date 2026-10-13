---
status: em-andamento
atualizado: 2026-10-11
owner: OficialData
tags: [advocacia, certidoes, tjms, ms, saj, eproc, distribuicao]
---

> **Organização judicial (07/10/2026):** retomar pela [memória por tribunal](../../provedores/tjms/README.md). Este documento mantém o contexto do produto; disponibilidade e entrega exigem código/config e ledger atuais.

# Certidões de distribuição do TJMS — 1 das 5 vendendo

> **Correção vigente (11/10/2026):** o texto abaixo preserva o levantamento de 22/09 e contém
> afirmações superadas sobre classes inexistentes e sobre o modelo cível não aceitar PF. Os cinco
> modelos possuem implementação; cível PF está preparada com liberação específica ainda fechada,
> assim como o ramo PF dos demais modelos. A existência de certidão PF no tribunal não significa
> emissão PF homologada na plataforma. Contrato e estado atuais na [ficha TJMS](../../provedores/tjms/README.md#certidoes-para-cpf--preparacao-em-11102026).

> 📋 **Levantamento (Fase 0/1 do protocolo, sem código).** O TJMS publica **5 modelos** no mesmo
> `/sco` da família e-SAJ (TJSP, TJAL). Só o **cível (modelo 91)** foi medido e está à venda —
> revenda (`certidao_tjms`) **e** caminho próprio (`certidao_tjms_direta`), este ENTREGUE ponta a
> ponta em 2026-09-11 (pedido 10678723 → certidão 596652). Os outros 4 modelos (criminal, falências,
> crime militar, inventários) existem no portal, têm captcha e requisitos já medidos por esta
> sessão (GET grátis, R$ 0), mas **nenhum tem fonte construída nem foi pedido**. 🔴 O TJMS **também**
> roda o sistema eproc (`certidoes.tjms.jus.br`, mesma família GOV.BR do TJSP/TJSC) — e a própria
> certidão 596652 avisa que não cobre processos do EPROC. Ver §3.1.
>
> Contexto e ordem das 27 UFs: [`certidoes-distribuicao-nacional.md`](certidoes-distribuicao-nacional.md) ·
> Estado completo do caminho próprio (protocolo, PF, gates, achados de PDF):
> [`certidoes-distribuicao-tjsp.md`](certidoes-distribuicao-tjsp.md) §"TJMS — o mesmo SAJ, com três
> diferenças" e §7 (handoff) · Referência de como investigar/documentar um tribunal do zero:
> [`certidoes-distribuicao-tjrs.md`](certidoes-distribuicao-tjrs.md),
> [`certidoes-distribuicao-tjal.md`](certidoes-distribuicao-tjal.md).

## 1. A origem

`esaj.tjms.jus.br/sco` — mesmo host-pattern e mesmos endpoints/nomes de campo do TJSP e do TJAL
(`abrirCadastro.do`, `consultarCamposPorModeloSelecionado.do`, `captchaControleAcesso.do`,
`salvarCadastro.do`, `abrirDownload.do`/`realizarDownload.do`). Reconferido AO VIVO em 2026-09-22
(GET, nada enviado, R$ 0):

- **reCAPTCHA v3** no protocolo, sitekey própria `6Ld7VI4aAAAAAFv5gK5ePhA9j1sXMdAjV3_WX4Gg`, ação
  `consulta` — a MESMA chave que `tjms_esaj_primeiro_grau` (pesquisa processual em `/esaj`) já usa
  (`config/consultas.php` → `esaj.portais.tjms`). É o mesmo domínio, então é razoável que seja o
  mesmo site reCAPTCHA — não é evidência de contrato cruzado entre os dois produtos, mas vale saber
  que os dois orçamentos de captcha do TJMS batem na mesma chave.
- **Nada** de captcha na conferência (download) — mesma assimetria do TJSP/TJAL.
- Os **5 modelos** batem exatamente com o docblock já escrito em `SajDistribuicaoDiretaFonteBase` e
  com o comentário de `config/consultas.php`: `91` Ação Cível, `92` Ação Criminal, `93` Falência/
  Concordata/Recuperação Judicial e Extrajudicial, `94` Ação de Crime Militar, `95` Inventários e
  Arrolamento. Todos os 5 são **gratuitos** (`isModeloSemCusto()` do próprio JS do formulário devolve
  `true` nos 5 — nenhuma menção a custas em nenhum).

### 1.1 🔴 `entity.cdComarca` existe no formulário, mas NENHUM modelo o exige

O `abrirCadastro.do` publica um `<select name="entity.cdComarca">` com **57 comarcas** de MS
(+ a opção `600` "Justiça Itinerante do Estado de MS", 58 no total) — igual ao TJRJ, e o oposto do
que se esperaria de uma certidão "estadual". Mas o campo vem `obrigatorio=""` (vazio — o padrão dos
campos NÃO exigidos nesse template; campos exigidos vêm `obrigatorio="true"`), e a prova definitiva
é o `consultarCamposPorModeloSelecionado.do?cdModelo=N`: consultado para os 5 modelos (2026-09-22),
**nenhum** declara `cdComarca` entre os campos — nem obrigatório, nem opcional, nem presente.

Isso **confirma**, com prova nova, o que o doc do TJSP já registrava em 2026-09-11 ("o formulário do
tribunal não o pede") e o que `TjmsCivelDiretaFonte::class` já assume: a `certidao_tjms_direta` não
envia `cdComarca` — e o pedido real (10678723 → certidão 596652, entregue) prova isso ponta a ponta.
**Não há divergência a corrigir aqui**; o campo existe na tela (provavelmente herdado do mesmo
template SAJ que outros tribunais usam com comarca obrigatória) mas nenhum dos 5 modelos do TJMS o
consome.

⚠️ **Isso é diferente da revenda.** `certidao_tjms` (InfoSimples, `TjmsPedidoFonte`) EXIGE
`comarca` como parâmetro (`aplicavelPara()` recusa o alvo sem ela) — é param DELA, resolvido por
`TjmsPedidoFonte::comarca()` a partir do município do alvo (Title Case + override em
`advocacia.tjms.comarca_por_municipio`, hoje **vazio**, sem exceções cadastradas). O caminho próprio
não precisa dessa resolução — uma simplificação real, não só de código.

## 2. Os 5 modelos

Medidos em 2026-09-22 por `consultarCamposPorModeloSelecionado.do` (grátis, sem captcha, mesma
técnica já usada no TJSP/TJAL) — devolve a obrigatoriedade de campo POR modelo, a fonte de verdade
(a tela cheia do `abrirCadastro.do` mostra todo campo com `obrigatorio="true"` genérico, que é
armadilha conhecida: "campo que o modelo não declara é PROIBIDO", já provado no TJSP).

| Modelo | Documento | Chave hoje | PF exige, além de nome+CPF/CNPJ+RG+gênero | E-mail |
|---|---|---|---|---|
| `91` | Ação Cível | `certidao_tjms` / `certidao_tjms_direta` | — (mãe/pai/nascimento **não** declarados) | obrigatório |
| `92` | Ação Criminal | nenhuma | mãe, pai, nascimento (todos obrigatórios) | obrigatório |
| `93` | Falência, Concordata, Rec. Judicial e Extrajudicial | nenhuma | — (mesmo padrão do cível) | obrigatório |
| `94` | Ação de Crime Militar | nenhuma | mãe, pai, nascimento (todos obrigatórios) | obrigatório |
| `95` | Inventários e Arrolamento | nenhuma | — (mesmo padrão do cível) | obrigatório |

**Padrão idêntico ao TJSP**: os modelos "cíveis" (91, 93, 95) só exigem o básico + gênero; os dois
que envolvem antecedente pessoal (92 criminal, 94 crime militar) exigem o conjunto completo (mãe,
pai, data de nascimento) — a mesma separação que os modelos `6`/`94` do TJSP fazem contra
`58`/`54`/`52`. `nuRGDig` (dígito do RG) é opcional nos 5, e `nuCPF`/`nuCNPJ` são condicionais ao
`tpPessoa` escolhido (F ou J) em todos.

### 2.1 🟢 Achado novo: `95` (Inventários) declara CNPJ — diferente do TJSP

No TJSP, o modelo equivalente (`54`, Inventários) é **PF-only**: a direta declara
`modeloAceitaPj() = false` e a `certidao_tjsp_inventarios` nunca aceitará CNPJ. No TJMS, o
`consultarCamposPorModeloSelecionado.do?cdModelo=95` devolve `nuCNPJ` como campo válido
(`tpPessoa: "J"`, `flObrigatorio: true` quando `tpPessoa = J`) — ou seja, **o modelo 95 do TJMS
aceita pessoa jurídica**, ao contrário do gêmeo paulista. Não presumir "inventário é PF-only" ao
portar a lógica de um tribunal para outro — é a mesma lição do TJAL (§3.2 do levantamento nacional:
"os códigos são do tribunal X e não têm relação com os do tribunal Y").

⚠️ Isto é o que a **declaração do campo** mostra, não uma pessoa jurídica de teste que abriu
inventário de verdade — a aceitação real só se prova com um envio (a mesma ressalva que o TJAL fez
para `modelo 41`, nunca pedido). Fica registrado como pista para quando `93`/`95`/`92`/`94`
entrarem em construção.

## 3. O que já está construído e vendendo (só modelo 91, cível)

Detalhe completo (protocolo, PF, gates, bug do PDF) já vive em
[`certidoes-distribuicao-tjsp.md`](certidoes-distribuicao-tjsp.md) — não duplicado aqui, só
resumido:

- `TjmsCivelDiretaFonte extends SajDistribuicaoDiretaFonteBase` — `modelo() = '91'`, `natureza()`
  = `/^feitos c\S+veis/iu` (lida do PDF real da certidão 596652).
- **Protocolo real** (2026-09-11): pedido **10678723**, `CertidaoPedido #32`, CNPJ da casa,
  Dourados/MS. Token do CapSolver aceito (houve `302`).
- **PDF aberto e conferido**: certidão **596652**, NEGATIVA, validade 30 dias (`valida_ate`
  11/10/2026) — o TJMS é o único dos três tribunais da família SAJ que declara validade no próprio
  documento (TJSP e TJAL não).
- 🔴 Bug de leitura corrigido na época: o TJMS certifica em 1ª pessoa ("verifiquei", não "verificou")
  e data com "até a data de" (não "anteriores a") — o leitor do TJSP lia isso como INDETERMINADO.
  `CertidaoSajPdf` já trata as duas grafias.
- **Ambas as chaves liberadas** em `fontes_publicas_liberadas` (`certidao_tjms` +
  `certidao_tjms_direta`) desde 2026-09-11 — antes disso o TJMS nunca tinha vendido nada.
- `TjmsPedidoFonte::aceitaPessoa()` devolve só `['PJ']` — o comentário no código diz "PF entra
  quando a fase 4 tratar CPF". O catálogo (`config/advocacia.php` → `catalogo_fontes.certidao_tjms.
  tipos_pessoa = ['PF','PJ']`) já anuncia os dois tipos: **não é bug**, é o padrão documentado de
  `CatalogoFontesAvulsas::grupos()` — `tipos_pessoa` do catálogo é o **planejado** (o que a vitrine
  mostra como destino), e `aceitaPessoa()` da classe é o **operacional** (o que habilita o
  checkbox). PF aparece cinza/desabilitada até a fonte declarar.
- `certidao_tjms_direta` **não** está em `advocacia.fontes_pf_liberadas` — PF na direta também seria
  novo trabalho, não só "ligar uma env".

## 3.1 🔴 O TJMS TAMBÉM tem eproc — e a certidão que já vendemos AVISA disso, sem o card repetir

Pedido do usuário nesta sessão: conferir se existe, além do e-SAJ (`/sco`), um portal eproc para o
TJMS — como o TJSP tem (`certidoes.tjsp.jus.br`, atrás de GOV.BR, documentado em
[`certidoes-govbr-eproc.md`](certidoes-govbr-eproc.md)). **Existe.** Medido ao vivo em 2026-09-22
(GET, R$ 0, nenhum ato):

- `certidoes.tjms.jus.br` responde `200`, é o **MESMO sistema** que `certidoes.tjsp.jus.br` e
  `certidoes.tjsc.jus.br` (mesmo texto de orientação, mesma rota `/identificarSolicitante`, mesmo
  aviso "*Seu nível no gov.br deve ser ouro ou prata*") — inclusive com o **logo do TJSP** aparecendo
  na instância do TJMS (`Logotipo_TJSP_Gradient.png`), sinal de que é a mesma aplicação multi-tenant
  mal configurada para o tenant do MS.
- Tem página pública de **validação/download** (`/download` → `GET /certidao/download?numero=&
  cpfcnpj=`), como a do TJSP — mas com **Cloudflare Turnstile** no formulário
  (`cf-turnstile-response`), que o TJSP/TJSC não têm. Não testado com pedido real (seria ato).
- `eproc1g.tjms.jus.br` e `eproc2g.tjms.jus.br` resolvem (TLS ok) mas devolvem `403` do `awselb`
  direto — provavelmente exigem cabeçalho/sessão que o `curl` cru não tem; não é evidência de que
  não exista processo eletrônico lá, só que a porta não se abre por GET simples.

🔴 **A prova não é suposição por padrão — está escrita na PRÓPRIA certidão que já vendemos.** O PDF
real da certidão 596652 (pedido 10678723, `tests/Fixtures/SajCertidoes/tjms_certidao_civel_pj.pdf`,
já no repo) tem uma frase que ninguém tinha lido até agora:

> **"Esta certidão não relaciona processos do sistema EPROC, que deverão ser objeto de certidão
> complementar própria."**

Ou seja: `certidao_tjms`/`certidao_tjms_direta` (o cível que já vende, modelo 91) é **metade do
acervo**, exatamente como era o cível 1º grau do TJSP antes do eproc entrar — mesma frase-tipo que
justificou lá o chip "Sem eproc e 2º grau" (já usado no TJAL). Essa é uma lacuna de DIVULGAÇÃO ao
cliente (o produto entrega exatamente o que sempre entregou, mas o card não avisava o que o próprio
documento avisa), separada da lacuna de COBERTURA (construir a fonte eproc).

✅ **Corrigido em 2026-09-22.** `config/advocacia.php → catalogo_fontes.certidao_tjms.
especificidades` ganhou o chip `Sem eproc` (peso `PESO_REQUISITO=3`, `leitura` para o pós-compra/
e-mail via `RessalvaDeLeitura`), com o texto citando a frase do próprio PDF. O chip "Só MS, cível"
baixou para `PESO_NOTA=1` (era redundante com a `descricao` do card) para não empatar — mesmo ajuste
que o TJAL já tinha levado. `ChipUnicoVitrineTest` trava o vencedor do rodapé; suíte
`Advocacia`/`Consultas` relevante verde. `config:cache` rodado em app+3 workers+scheduler,
`queue:restart` disparado.

**O que falta para "pegar" o eproc do TJMS de verdade** (nenhum item feito, todos exigem código):

1. `docker/rpa/src/tjsp-eproc/login.js` tem `PORTAIS` **hardcoded** para `tjsp`/`tjsc` só
   (`certidoes.tjsp.jus.br`, `certidoes.tjsc.jus.br`) — TJMS entraria como 3º portal do mesmo
   family, não como sistema novo. Mesma limitação em `extrair-cookies.mjs` e nos comandos
   `TjspEprocSessaoImportarCommand`/`TjspEprocSessaoManterCommand` (`--tribunal=tjsp|tjsc`).
2. Falta descobrir o validador GOV.BR do domínio do TJMS (o TJSC usa `sso.tjsc.jus.br` como domínio
   extra aceito em `login.js:36`; TJMS provavelmente tem o equivalente `sso.tjms.jus.br` — não
   verificado).
3. A sessão gov.br já ativa (`tjsp-eproc:sessao-manter`, CPF do dono, prata) é **por tribunal**, não
   global — abrir TJMS exigiria login humano novo via VNC, igual ao que ativou TJSP.
4. Sem PDF real do eproc do TJMS, não se sabe a `natureza()` dele nem se ele emite POSITIVA — mesma
   trava que vale para os modelos 92-95 do SAJ (§4).

**Recomendação:** não vale abrir uma frente de RPA/GOV.BR só para o TJMS agora — o ganho imediato e
sem custo é a ressalva no card (item acima), que é fato já provado e documentado, não pesquisa nova.
A extensão do eproc pode entrar na fila do handoff GOV.BR existente quando fizer sentido priorizar.

## 4. O que falta medir antes de vender 92/93/94/95

✅ **As 4 fontes JÁ EXISTEM em código** (`TjmsCriminalFonte`, `TjmsFalenciaFonte`,
`TjmsCrimeMilitarFonte`, `TjmsInventariosFonte`, sobre `TjmsDistribuicaoFonteBase` nova) —
registradas, testadas (`tests/Unit/Advocacia/TjmsDistribuicaoFonteBaseTest.php`), com preço/custo/
catálogo/PF completos, em `fontes_janela_admin` (só admin executa). Falta só o protocolo real:

1. **1 protocolo real por modelo**, autorizado, alvo conhecido (CNPJ ou CPF da casa) — é o que
   provou o cível (pedido 10678723) e o que provou os 5 do TJAL. Sem isso não se sabe: (a) se o
   captcha do protocolo se comporta igual nos 4 modelos sem ato prévio nunca exercido contra eles;
   (b) a `natureza()` real do PDF de cada um (frase exata que o documento usa) — **inventar a frase
   faz TODO o modelo voltar INDETERMINADO**, a mesma trava que existe para TJMS cível até
   2026-09-11 e para TJAL até 2026-09-12.
2. **Confirmar se `92`/`94` (criminal/crime militar) emitem POSITIVA** ou só negativa — nenhum PDF
   do TJMS foi visto com apontamento ainda (só o 596652, negativo).
3. **`95` aceitar CNPJ de verdade** — a declaração do campo (§2.1) sugere que sim; só um envio real
   confirma. Se confirmado, muda o padrão que o TJSP ensinou (inventário = PF-only).
4. **Ressalva de produto da criminal/crime militar** — seguindo o padrão do TJRS/TJAL/TJDFT, é
   provável que a criminal do TJMS certifique **condenação com trânsito em julgado**, não
   distribuição em curso — mas isso só se confirma lendo o texto do PDF real, nunca por suposição
   (é a lição repetida em praticamente todo tribunal já medido).
5. ✅ **Preço/custo por modelo** — feito: `certidao_tjms_criminal`/`_falencia`/`_crime_militar`/
   `_inventarios` têm chave própria em `advocacia.precos` (R$ 1,00), `custo_provedor_ciclo`
   (R$ 0,01, captcha) e `catalogo_fontes` (descrição + especificidade "Só MS, [natureza]").

## 5. Log

- **2026-09-22** — Levantamento (Fase 0/1, sem código): confirmados os 5 modelos e sua
  obrigatoriedade de campo via `consultarCamposPorModeloSelecionado.do` (GET grátis); confirmado que
  nenhum modelo declara `cdComarca` (corrige a leitura ambígua do campo presente no HTML cru);
  achado que `95` (Inventários) aceita CNPJ, ao contrário do gêmeo `54` do TJSP (PF-only). Corrigida
  divergência em `config/consultas.php` (comentário dizia "protocolo nunca foi exercido" — o pedido
  10678723/certidão 596652 já provava o contrário desde 2026-09-11). Doc dedicado criado — antes o
  TJMS só tinha subseção dentro de `certidoes-distribuicao-tjsp.md`.
- **2026-09-22 (2)** — A pedido do usuário, conferido se o TJMS também roda eproc (como o TJSP):
  **sim** — `certidoes.tjms.jus.br` é o mesmo sistema multi-tenant do TJSP/TJSC, atrás de GOV.BR
  prata/ouro. E a PDF fixture já no repo (certidão 596652) prova, com a própria frase do tribunal,
  que a certidão SAJ que já vendemos NÃO cobre o acervo EPROC — mesmo padrão que motivou a frente
  GOV.BR do TJSP. Card do TJMS hoje não avisa essa lacuna (`especificidades` só fala de escopo
  geográfico). Nada implementado: extensão do eproc para TJMS fica registrada em
  `certidoes-govbr-eproc.md`, mas não é 1 linha — o portal está hardcoded pra tjsp/tjsc.
- **2026-09-22 (3)** — Construídas as 4 fontes que faltavam (§4): `TjmsDistribuicaoFonteBase` nova
  (compartilha `tribunal()`, `modeloAceitaPf()=true`, baseline RG+gênero) + as 4 classes por modelo
  (criminal/94 e crime militar/94 somam mãe+pai+nascimento). `TjmsCivelDiretaFonte` refatorada pra
  usar a base nova, mas MANTÉM `modeloAceitaPf()=false` por override explícito — PF do cível
  continua "entra quando a fase 4 tratar CPF" (decisão original, não afrouxada sem querer no
  refactor: `TjspDistribuicaoDiretaFonteTest::TJMS não ganha PF de carona` trava isso). Todas as 4
  registradas, `fontes_publicas_liberadas` + `fontes_janela_admin`, preço/custo/catálogo/PF
  completos. `certidao_tjms`/`certidao_tjms_direta.especificidades` ganharam `nivel: atencao`
  (âmbar) no chip "Sem eproc" — era `info` (cinza), tratamento igual a toda nota que limita
  cobertura (mecanismo novo em `CatalogoFontesAvulsas::especificidades()`, `nivel` agora lido do
  config). E, a pedido do dono do produto: `RessalvaDeLeitura` (hoje só card antes/depois da
  compra) passou a aparecer TAMBÉM durante o processamento — novo campo `fonte_ressalva` no
  payload de progresso (`ProcessarConsultaJob::progresso()`), novo slot `#progresso-ressalva` no
  strip SSE (`consulta-lote.js`), pra TODA fonte com `especificidades[].leitura`, não só TJMS.
  Timer de tempo decorrido também entrou no strip (`#progresso-timer`, conta em JS, independente
  do SSE). Suíte Unit/Advocacia + Feature/Consultas + teste novo de `fonte_ressalva` verdes.
  Protocolo real das 4 pendente — próximo passo é o usuário rodar pelo `/app/consultas` (Cliente
  #578, CNPJ 63.112.970/0001-07).
