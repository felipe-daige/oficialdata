---
status: em-andamento
atualizado: 2026-12-08
owner: claude
tags: [prefeitura, prescon, oracle-apex, iptu, divida-ativa, situacao-fiscal-imovel]
---

# Prescon, Cidadão Online (situação fiscal do imóvel)

Driver `prescon` do roteador `prefeitura_situacao`, fonte `situacao_fiscal_imovel` (IPTU em aberto
e dívida ativa, sem fé pública). Classe `App\Services\Consultas\Providers\PresconSituacaoProvider`.

| Cidade | Chave do mapa | App APEX | Base |
|---|---|---|---|
| Itapecerica da Serra/SP | `sp:itapecerica-da-serra` | 1679 | `https://itapecericadaserra.presconinformatica.com.br/ords/pmis/` |

## Contrato (medido em 07/12/2026)

- Oracle APEX 26.2, sem senha e sem captcha: o "login" é a inscrição imobiliária, máscara
  `99999.99.99.9999.99.999` (18 dígitos).
- `GET f?p=1679:1` traz o link "Segunda Via de IPTU" (`f?p=1679:3:<sessão>:...:P101_TIPO_INSCRICAO,P0_TIP_INSCRICAO:I,I`);
  o `GET` desse link cai na página 101 (login).
- `POST wwv_flow.accept?p_context=1679:101:<sessão>` com `p_request=LOGIN` e `p_json` =
  `{salt, pageItems:{itemsToSubmit, protected, rowVersion:"", formRegionChecksums:[]}}`. Os itens
  ocultos vão com o checksum do `data-for` quando houver (`P0_TIP_CANAL_CIDADAO`).
- 🔴 O rádio `P101_TIPO_INSCRICAO` chega SEM opções do servidor (a lista não carrega): no navegador
  o envio falha ("Erro no código PLSQL"). Mandar `I` direto no `p_json` funciona.
- Página 3: relatório com `td headers="EXERCICIO|DES_TRIBUTO|...|TOTAL"` (IPTU do ano em aberto).
- `GET f?p=1679:25:<sessão>:::25`: "Consulta Débitos em Dívida Ativa"; sem débito diz
  "Não existem débitos pendentes!". Formato desconhecido = `retry`, nunca "sem débitos".
- Inscrição inválida: volta à 101 com "O Nº da Inscrição Imobiliária está incorreta."
- Inscrição sem os 18 dígitos nem sai da máquina: a fonte recusa antes de cobrar
  (`SituacaoFiscalImovelFonte::recusaDefinitiva`, desde 08/12/2026; antes ia à fila e gastava cota).
- TLS: a origem serve só a folha; o intermediário GlobalSign GCC R6 AlphaSSL CA 2025 vem de
  `CadeiaIncompleta` (`prescon`), verificação estrita.
- 🔴 As páginas mostram nome, CPF e endereço de entrega do dono: o driver não devolve nada disso, e
  as fixtures (`tests/Fixtures/Prescon/`) foram sanitizadas.

## Provas

Ver [smokes](smokes.md), 07/12 e 08/12/2026. Aberta na tela e na API em 07/12/2026; provada pela
tela (lote 1331) e pelo endpoint (protocolos 1332 a 1334) em 08/12/2026.

## Pendente

- Débito em dívida ativa real ainda não visto: o leitor da tabela da página 25 usa os mesmos
  `headers` da página 3; se o formato for outro, a consulta dá `retry` até o leitor ser ajustado.
- Certidão de verdade em Itapecerica não existe online (pedido manual com documento).
