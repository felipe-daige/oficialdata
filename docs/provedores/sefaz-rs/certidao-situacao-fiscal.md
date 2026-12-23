---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, sefaz-rs, cnd-estadual, csf, altcha, caminho-proprio]
---

# CND estadual do RS — Certidão de Situação Fiscal (CSF) no portal público

[Visão geral](README.md) · [Smokes](smokes.md)

O caminho próprioRS da chave`cnd_estadual` está ativo na web desde a implementação19/10.
Os usos anteriores pela InfoSimples (`sefaz/rs/certidao-debitos`,lotes1018/1028,18/10)
voltaram`620` cobrado sem veredito;isso descreve o incidente anterior, não o executor atual.
Medido em 19/10/2026: o portal é simples o bastante para um caminho próprio no molde da
`cnd_municipal_direta` de MG ([WebCidadão](../../plataforma/camada-consultas/webcidadao.md)):
HTTP puro, sem login, sem navegador e sem custo de solver.

**02/11,API em manutenção:**1070 própria/1072 Brasil Salomão emitiram negativas42671374/
42671382,originais92129/91968bytes,4,215/3,287s atédownloadHTTPS,R$0 externo/uma unidade da
cota cada. CNPJ base/ressalvas/validade explícita31/12/2026 conferidos;sem nome impresso.
O canalAPI limita uma tentativa na origem e reserva intenção fora do cache; não repetePOST
em processamento nem cria pendência emissora. A política web existente de processamento foi
preservada. API comercial nova fechada;capacidade/disponibilidade/CADDI ainda pendentes.
Provas e hashes no[ledger](smokes.md), contratos do canal em
[CNDAPI](../../plataforma/api/cnd-estadual.md).

## Contrato medido (19/10/2026)

| Passo | Chamada | Observação |
|---|---|---|
| 1. Desafio | `GET https://api2.sefaz.rs.gov.br/captcha/api/altcha/challenge` | JSON `{algorithm: "SHA-256", challenge, salt, signature, maxnumber: 100000}`; o `salt` traz `?expires=<unix>` |
| 2. Resolver | achar `n` em `0..maxnumber` com `sha256(salt + n) == challenge` | ALTCHA é prova de trabalho, não captcha de imagem: resolve localmente em milissegundos, sem solver pago |
| 3. Pedido | `POST https://www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic_result.aspx` (form) | campos `campoCpf`, `campoCnpj` (um dos dois, só dígitos) e `altcha` = base64 do JSON `{algorithm, challenge, number, salt, signature}`. Sem `__VIEWSTATE` |

Página do formulário: `https://www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic.aspx` (o JS dela
monta o POST acima num formulário "fantasma").

## Desfechos observados

| Texto no resultado | Significado | Tratamento proposto |
|---|---|---|
| `CERTIDÃO EM PROCESSAMENTO. Consulte novamente em alguns minutos. No período noturno o processamento poderá demorar algumas horas.` | Pedido aceito, ainda sem resultado | Repetir o mesmo POST mais tarde (o pedido seguinte devolve o desfecho). Não é erro nem veredito |
| `Certidões positivas ou positivas com efeito de negativa disponíveis apenas para o sujeito da certidão. Para obtê-la, acesse: …` (links do e-CAC) | **Não é Negativa.** O PDF só sai para o próprio contribuinte, logado | Veredito "não negativa, restrita ao contribuinte". Não dá para separar Positiva de Positiva com efeito de negativa sem o acesso do contribuinte |
| Resposta `application/pdf` (sem HTML) | **Certidão emitida na hora.** O PDF traz `CERTIDAO NEGATIVA`, "Esta certidão é válida até d/m/aaaa" (zeros à esquerda opcionais), `Certidão nº` e `Autenticação` | Veredito Negativa com o PDF da própria SEFAZ como comprovante. Validade medida: 59 dias. Vale para o CNPJ base inteiro (8 dígitos), todas as filiais |

O leitor usa o trecho logo depois de “seguinte situação” para distinguir negativa, positiva
e positiva com efeito ou efeitos de negativa. “Obs.” pode vir no topo e o rodapé pode citar
“Certidão Negativa” em uma explicação. Uma situação desconhecida continua indeterminada.
A validade vem do documento. O leitor confere o calendário e formata a data em `dd/mm/aaaa`.

Conferência pública da autenticidade: `https://www.sefaz.rs.gov.br/SAT/CertidaoSitFiscalConsulta.aspx`
(número da certidão + autenticação).

🔴 **O `620` da InfoSimples é a página "em processamento".** O texto gravado nos lotes 1018/1028
traz "Decisão Judicial" no singular, que é o rodapé dessa página (a página "restrita ao sujeito"
usa "Decisões Judiciais"). O lote rodou às 22h e o portal avisa que à noite leva horas. A
InfoSimples não volta para buscar o resultado e devolve `620` cobrado.

## Próximos passos

- [x] Desfecho Negativa medido com o CNPJ da própria OficialData (`63112970000107`): PDF na resposta, certidão nº 42461051, válida até 17/12/2026.
- [x] Caminho próprio no código (19/10/2026): `SefazRsCsfProvider` (ALTCHA + POST + 3 desfechos;
  "em processamento" repete o pedido até `consultas.providers.sefaz_rs.tentativas_processamento`
  vezes e depois devolve `retry`) e `CndEstadualDiretaRsFonte`, que roda **sob a própria chave
  `cnd_estadual`** e só troca o provider. Por isso não está no `FonteRegistry` nem em
  `CaminhoDiretoResolver::CAMINHOS_DIRETOS` (par 1:1 já ocupado pela de MG); quem a escolhe é o
  `CaminhoDiretoResolver::efetiva()` para alvo RS. "Restrita ao sujeito" vira o status canônico
  `Restrita ao contribuinte` (âmbar, sem PDF, fora de `certidoes`). Testes:
  `tests/Feature/Consultas/CndEstadualDiretaRsTest.php`, com fixtures reais em `tests/Fixtures/SefazRs/`.
- [x] Gate: `cnd_estadual_direta_rs` em `advocacia.fontes_publicas_liberadas` (lista validada do
  config). Tirar de lá devolve o RS à InfoSimples sem deploy.

## Log

- 2026-10-19 — Contrato e dois desfechos medidos nos 2 CNPJs do incidente Gabriel (matriz
  `04648053000174` e filial `04648053000689`): às 14h10 ainda "em processamento"; minutos depois,
  "restrita ao sujeito". Custo R$ 0, sem solver pago e sem cobrança.
