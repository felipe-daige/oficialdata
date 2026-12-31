---
status: concluido
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, sefaz-pi, cnd-estadual, caminho-proprio]
---

# SEFAZ-PI: CND estadual própria aberta em 15/12/2026

[Origens](../origens.md) · [Catálogo operacional](catalogo-operacional.md) · [Medições](smokes.md)

A SEFAZ-PI emite a Certidão Negativa de Débitos no portal público do SIAT. A entrada é
`https://siatweb.sefaz.pi.gov.br/portal-publico/aplicacao/certido/103`. Abrir o aplicativo
`/certidao/` diretamente pode devolver 401. O caminho pela entrada pública funciona sem login,
certificado digital ou credenciamento SIAT. A negativa do CNPJ da casa foi emitida em 10/12 e
recuperada em 15/12 com o PDF original. O caminho próprio atende CNPJ e CPF na web e na API.

## Contrato

No Nuxt, navegar com o router da aplicação e chamar a API pelo cliente da página, que inclui
a autorização pública. A base é `https://siatweb.sefaz.pi.gov.br/certidao-ws/certidao/publico`.
Os desafios reCAPTCHA v2 são específicos da tela e seus tokens vão no cabeçalho `tcr`.

| Tela | Chamada | Campos e resultado |
|---|---|---|
| `/situacao-fiscal-tributaria/solicitacao-certidao` | POST `/solicitar/situacaoFiscal` | JSON com `documento` em dígitos. HTTP 201 com `id`; HTTP 409 com a mensagem de certidão vigente no [ledger](smokes.md) |
| `/consultas/consultar-solicitacao-certidao` | GET `/filtro` | `page=0`, `size=10`, `documento` em dígitos, `id` quando o POST retornou um pedido novo. A lista vem em `content` |
| `/situacao-fiscal-tributaria/validar-certidao` | GET `/validar/situacaoFiscal` | `documento` em dígitos e `codigo` de autenticação do PDF, ambos obrigatórios. Tela lida sem executar a validação |

O robô confere a sitekey antes de comprar o token. Faz um POST, espera 5 s e consulta o
filtro. Sem aprovada com PDF, espera outros 20 s e consulta uma última vez. O conflito
de certidão vigente usa um filtro sem ID e seleciona a CND aprovada mais recente, com
validade vigente e documento coincidente, na página consultada. O download usa o cliente
SIAT como blob, preserva o PDF original e verifica o prefixo `%PDF-`.

O atendente guarda a intenção antes do envio e a vincula ao responsável e documento.
Repetir a intenção recupera o resultado local. `NAO_EMITIU_AUTOMATICA` encerra o pedido
sem cobrança e informa o número que ficou em análise. O robô usa no máximo três tokens
por intenção e reserva o custo de três tokens antes da primeira tarefa no livro do mês.
O teto padrão é US$ 3 (`RPA_SEFAZ_PI_TETO_USD_MES`). A chave do 2Captcha chega ao
contêiner como `RPA_SEFAZ_PI_CAPTCHA_CHAVE` via arquivo de ambiente do atendente.

## Estado e log

- [x] 21/12/2026. O livro `autonomo-livro.jsonl` passou a conciliar o custo real: a reserva de
  US$ 0,06 por pedido (três tokens) é feita antes do primeiro token, e no fim do atendimento uma linha
  `ajuste_usd` (sempre negativa ou ausente) devolve a sobra pelo `custo_usd` medido. Com o real de
  US$ 0,031 por pedido, o teto de US$ 3/mês passa de ~50 para ~96 pedidos, sem mexer no teto.

- [x] 10 e 15/12/2026. Solicitação pública e PDF original medidos no CNPJ da casa.
- [x] 15/12/2026. Caminho próprio implementado para o nó CJF, porta 3032, com fixture real. Smoke confirmou o conflito da vigente; seleção sem ID coberta em teste.
- [x] 15/12/2026. Gate comercial `cnd_estadual_direta_pi` aberto após o provider recuperar a vigente do CNPJ da casa e emitir uma nova negativa para o CPF do dono. [Medições](smokes.md#15122026-emissão-real-pelo-provider-e-abertura)

O Laravel roteia `sefaz_pi_certidao` para `RPA_SEFAZ_PI_BASE_URL` pela rota interna
`POST /sefaz-pi/certidao`. A recuperação local usa `POST /sefaz-pi/recuperar`.
O provider verifica o hash e confere o documento pelo texto do PDF, do qual saem a espécie,
o número da certidão, o código de autenticação e as datas impressas. A leitura usa o
Poppler, pois o extrator nativo recupera a assinatura do PDF do SIAT e embaralha o corpo. As negativas para CNPJ e CPF foram medidas pelo provider. Positiva e positiva com efeitos de negativa têm cobertura de parser.
