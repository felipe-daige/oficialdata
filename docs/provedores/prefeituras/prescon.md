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
- Página 3: relatório clássico com `td headers="EXERCICIO|DES_TRIBUTO|...|TOTAL"` (IPTU em aberto),
  na região de título "Selecione o(s) Débito(s)...". O leitor lê só essa região: a página tem
  outro relatório ("Parcelas") e um cabeçalho com paginação própria. Sem débito, o relatório não
  desenha cabeçalho e mostra `<span class="nodatafound">dados não encontrados</span>` (igual ao
  quadro "Parcelas" vazio da página real): lista vazia, não formato desconhecido.
- `GET f?p=1679:25:<sessão>:::25`: "Consulta Débitos em Dívida Ativa", relatório INTERATIVO
  (`a-IRR-table`); sem débito diz "Não existem débitos pendentes!". As colunas do interativo vêm
  com id interno (`C<número>`): o leitor acha exercício, tributo e total pelo título da coluna, e
  linha listada vale mais que a frase de "sem débitos". Sem coluna de exercício ou de total, ou
  formato desconhecido = `retry`, nunca "sem débitos".
- Relatório com próxima página (`apex.widget.report.paginate`, `data-pagination=`) = `retry`: ler
  só a primeira daria total pela metade.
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

- 🔴 Imóvel sem IPTU em aberto ainda NÃO visto na origem: só a fixture derivada `iptu-sem.html`
  (o quadro de débitos vazio igual ao "Parcelas" vazio da página real). Se vier diferente, a
  consulta dá `retry`, nunca "sem débitos".
- ✅ Dívida ativa com débito vista em 08/12/2026 (imóvel da Caixa em leilão): relatório interativo
  com ids fixos `EXER_ANO_BASE` (Exercício), `LANT_NOM_LANCTO` (Descrição), `VALOR_PRINCIPAL`,
  `CORRECAO`, `MULTA`, `JUROS`, `HONORARIOS`, `TOTAL` e `FASE`; o total lido é a coluna "Total".
  Página higienizada em `tests/Fixtures/Prescon/divida-real.html`. A coluna `FASE` ("Divida
  Ativa" no caso visto) ainda não vai na resposta.
- Certidão de verdade em Itapecerica não existe online (pedido manual com documento).
