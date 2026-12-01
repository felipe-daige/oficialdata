---
status: em-andamento
atualizado: 2026-12-01
owner: Claude
tags: [provedor, contrato, prefeituras, iptu, vitoria]
---

# Vitória, sistema tributário: certidão de débitos do imóvel pela inscrição fiscal (IPTU)

[Visão geral das prefeituras](README.md) · [Catálogo](catalogo-operacional.md) · [Smokes](smokes.md) · [Cobertura](cobertura-iptu.md)

Atende a chave `cnd_imovel_municipal` em Vitória/ES (`sistema` `vitoria_tributario` no mapa
`consultas.cnd_imovel_municipal.municipios`), pelo roteador `prefeitura_imovel`. Código:
`App\Services\Consultas\Providers\VitoriaTributarioProvider`. Sistema próprio da prefeitura.

## Origem

`https://tributario.vitoria.es.gov.br/Servicos/CertidaoNegativa/CertidaoNegativa.aspx` (ASP.NET WebForms, atrás do
F5). Gratuito ("NÃO PODERÁ SER COBRADA"), sem login e sem captcha.

## Fluxo (medido em 01/12/2026)

1. GET da tela: `__VIEWSTATE`, `__EVENTVALIDATION` e o rádio `rblTipoDocumento` (Inscrição Fiscal, CNPJ, CPF).
2. POST com os ocultos, `ctl00$conteudo$rblTipoDocumento=Inscricao Fiscal`, `ctl00$conteudo$txtTermoBusca` e
   `ctl00$conteudo$btnEnviar=Enviar`. Resposta:
   - `lblTitulo` com o tipo ("Certidão Negativa de Débitos") e o botão `btnEmitir`, cujo `onclick` abre
     `ExibirRelatorioRetPDF.aspx?qs=…`;
   - ou a caixa vermelha `lblMensagemExcluir`: "Inscrição Fiscal inválida! Favor conferí-la." → `nao_encontrado`;
     frase com débito/pendência → positiva sem documento; outra frase → `fatal` com ela.
3. GET do relatório na mesma sessão → PDF.

## Número pedido

🔴 A **inscrição fiscal** do carnê, um inteiro (o servidor responde "Value was either too large or too small for
an Int32" com 12 dígitos). A inscrição imobiliária (`07.01.103.0159.004`, a dos editais) é outro número: com pontos
o servidor dá "Input string was not in a correct format". A normalização recusa o formato imobiliário antes de
consultar; no mapa, `'identificador' => 'inscricao_fiscal'`, e a lista mostra "(inscrição fiscal do carnê, não a
imobiliária)".

## PDF

"Certidão Negativa de Débitos", "Emissão : dd/mm/aaaa", "INSCR.FISCAL", "INSCR.IMOBILIÁRIA", "Documento válido até o
dia dd/mm/aaaa" (60 dias), "Entre com a chave:" (UUID, vai em `codigo_autenticidade`). Sem número de certidão.
Trava: a inscrição fiscal do PDF tem de ser a pedida. Sem ela legível no texto nativo, o driver lê pelo `pdftotext`.

## Estado

**Aberta** em 01/12/2026: negativa pelo driver em produção, R$ 0 ([smokes](smokes.md)). Débito ainda não visto: a
frase da caixa vermelha nesse caso é suposta pelo padrão da tela.
