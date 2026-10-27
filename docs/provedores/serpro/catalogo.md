---
status: em-andamento
atualizado: 2026-10-27
owner: OficialData
tags: [provedor, serpro, catalogo, preco, cnd, divida-ativa, cpf]
---

# SERPRO — catálogo e precificação

Serve para **localizar o produto e precificar**. Contrato (auth, params, códigos) só em
[`README.md`](README.md) — nunca inferir daqui.

## Modelo de cobrança (vale para todos os produtos abaixo)

- **Pós-pago**, **sem franquia mínima** — paga só o que consumiu.
- **Faixa por volume MENSAL**: apura-se o total do mês, acha-se a faixa, e o total é
  `quantidade × valor unitário da faixa` (a faixa atingida vale para TODAS as consultas do mês).
- **Um boleto por produto** — cada API tem tabela e cobrança próprias.
- Reajuste anual pelo IPCA (em 21/06/2024 foi +4,62%). Tabela nova vale para contrato antigo.
- Contratação na Loja com **e-CNPJ** (só PJ ou órgão público). Credencial sai em ~10 min.

⚠️ A Loja (`loja.serpro.gov.br`) devolve **403** para acesso automatizado (WebFetch, curl do
servidor). As tabelas abaixo foram **coladas pelo Felipe do navegador em 2026-09-25**.

## Produtos

| Produto | Loja | Doc técnica | Tabela |
|---|---|---|---|
| Consulta CND | [consultacnd](https://www.loja.serpro.gov.br/consulta-cnd/product/consultacnd) | [API Center](https://apicenter.estaleiro.serpro.gov.br/documentacao/consulta-cnd/pt/introducao/) | ✅ abaixo |
| Consulta CPF | loja → Consulta CPF | [API Center](https://apicenter.estaleiro.serpro.gov.br/documentacao/consulta-cpf/pt/) | ✅ abaixo |
| Consulta Dívida Ativa | [consulta-divida-ativa](https://loja.serpro.gov.br/consulta-divida-ativa) · [preços](https://www.loja.serpro.gov.br/pin/biblioteca/consulta-divida-ativa/precos.html) | [API Center](https://apicenter.estaleiro.serpro.gov.br/documentacao/consulta-divida-ativa/pt/) | ❌ **não localizada** (nem no navegador, 2026-09-25) |
| Consulta CNPJ v2 (Básica/QSA/Empresa) | loja → Consulta CNPJ | [API Center](https://apicenter.estaleiro.serpro.gov.br/documentacao/consulta-cnpj/pt/) | não levantada |
| Consulta NF-e | [consultanfe](https://loja.serpro.gov.br/consultanfe) | — | não levantada (contrato coletivo ABRAFESC chegou a R$ 0,03) |
| Integra Contador (~44 serviços e-CAC) | loja | [API Center](https://apicenter.estaleiro.serpro.gov.br/documentacao/api-integra-contador/pt/solucoes/integra-sitfis/) | ⚠️ só por fonte secundária — ver [SITFIS](#integra-contador--sitfis-situação-fiscal) |

### Consulta CND — preço por requisição

| Faixa | Requisições no mês | R$ / requisição |
|---|---|---|
| 1 | até 5.000 | **0,8788** |
| 2 | 5.001 – 10.000 | 0,8265 |
| 3 | 10.001 – 15.000 | 0,7951 |
| 4 | 15.001 – 30.000 | 0,7533 |
| 5 | 30.001 – 50.000 | 0,7219 |
| 6 | 50.001 – 75.000 | 0,6905 |
| 7 | 75.001 – 100.000 | 0,6486 |
| 8 | 100.001 – 500.000 | 0,6173 |
| 9 | 500.001 – 1.000.000 | 0,5336 |
| 10 | 1.000.001 – 2.000.000 | 0,4394 |
| 11 | 2.000.001 – 4.000.000 | 0,3662 |
| 12 | 4.000.001 – 10.000.000 | 0,3139 |
| 13 | acima de 10.000.000 | 0,2511 |

Só **HTTP 200/201** é bilhetado; `202` (em processamento) e erros não.

### Consulta CPF — preço por consulta

| Faixa | Consultas no mês | R$ / consulta |
|---|---|---|
| 1 | até 999 | **0,6591** |
| 2 | 1.000 – 9.999 | 0,5649 |
| 3 | 10.000 – 49.999 | 0,3557 |
| 4 | 50.000 – 99.999 | 0,2616 |
| 5 | 100.000 – 249.999 | 0,1779 |
| 6 | 250.000 – 499.999 | 0,1569 |
| 7 | 500.000 – 999.999 | 0,1465 |
| 8 | 1.000.000 – 1.499.999 | 0,1360 |
| 9 | 1.500.000 – 2.999.999 | 0,1151 |
| 10 | 3.000.000 – 4.499.999 | 0,0732 |
| 11 | 4.500.000 – 9.999.999 | 0,0523 |
| 12 | 10.000.000 – 16.999.999 | 0,0314 |
| 13 | 17.000.000 – 19.999.999 | 0,025 |
| 14 | 20.000.000 – 24.999.999 | 0,023 |
| 15 | 25.000.000 – 29.999.999 | 0,02 |
| 16 | acima de 30.000.000 | 0,017 |

## Comparação com o que já roda (2026-09-25)

| Fonte | SERPRO (faixa 1) | Hoje | Venda | Veredito |
|---|---|---|---|---|
| `cnd_federal` | **R$ 0,8788** | robô próprio R$ 0 · InfoSimples R$ 0,30 (`advocacia.php` custo medido) | R$ 0,40 (`consultas.fontes.cnd_federal`) | ❌ **custa 2,2× o preço de venda.** Só empata com a InfoSimples acima de 10 mi/mês. Volume real medido: ~100/mês |
| `cadastro_pf` | R$ 0,6591 | InfoSimples | — | ⚪ não compensa: SERPRO não traz nem o `ano_obito` que a InfoSimples traz |
| `pgfn_devedores` | ? | InfoSimples R$ 0,30 | R$ 1,00 | ⏳ sem tabela; o caminho próprio é gratuito — ver [`../../plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`](../../plataforma/camada-consultas/fontes-sancao-caminho-proprio.md) §8 |

**Uso possível da CND SERPRO:** reserva oficial para quando o robô falhar, numa fonte de preço
próprio. Como caminho padrão, não.

## Integra Contador — SITFIS (Situação Fiscal)

Levantado em 2026-10-27 para o lead CADDI (software house contábil, >500/mês). **Sem tabela
oficial:** a Loja dá 403 e os números vêm de fontes secundárias. Conferir no navegador antes de
cotar.

- Fluxo assíncrono em duas chamadas: `apoiar` (solicitar, devolve `protocoloRelatorio`) e
  `RELATORIOSITFIS92` (emitir). `200` traz `dados.pdf` em base64; `202` traz `dados.tempoEspera`.
  Sai **só PDF**, sem dado estruturado. Fonte: API Center (página do serviço emitir).
- Preço: **~R$ 0,32 por relatório na faixa 1**, categoria Emissão; o protocolo é grátis, e o
  `202` de quem pede antes da hora é cobrado. Fonte: PR público de uma integração
  (`kauanfunaki/connect-41#239`) e o exemplo da Domínio (faixa 1: declaração R$ 0,40, emissão
  R$ 0,32, consulta R$ 0,24). A tabela tem 8 faixas; o preço cai com o volume.
- Alcance: só contribuintes com procuração eletrônica ao autor do pedido, e o contratante entra
  pelo termo de autorização (XML assinado pelo procurador). Ver o README da CND federal, §Integra
  Contador.

**Veredito (2026-10-27): não revender.** Quem pede SITFIS por API é software house com certificado
dos escritórios, e ela contrata o SERPRO direto pelo mesmo preço. Pelo critério da API
(`docs/plataforma/api/`: o cliente troca a base URL e obtém o mesmo resultado?), é revenda pura.
A InfoSimples (`receita-federal/situacao`, R$ 0,28) está pausada no painel e exige login de
procurador.
