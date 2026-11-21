---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, evidencias, sefaz-go]
---

# SEFAZ-GO — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## 2026-10-30 — 1º ato: certidão NEGATIVA emitida, R$ 0

Autorizado pelo Felipe na sessão, um ato, alvo o nosso próprio CNPJ.

| Campo | Valor |
|---|---|
| Alvo | CNPJ `63112970000107` (OficialData) |
| Chamada | `POST certidao.asp` com `Certidao.Tipo=01`, `TipoDocumento=2`, `NumeroDocumentoCNPJ`, `Espolio=N` |
| Desfecho | **`application/pdf` no PRIMEIRO POST** — o portal não pediu confirmação de nome |
| Documento | `CERTIDAO DE DEBITO INSCRITO EM DIVIDA ATIVA - NEGATIVA`, nº **77359855**, despacho `NAO CONSTA DEBITO` |
| Validador | `5.555.528.534.862` · `EMITIDA VIA INTERNET` |
| Emissão / validade | 30/10/2026 · **120 dias** → 27/02/2027 |
| Tempo | **1,14 s** ponta a ponta (1 amostra) |
| Custo | **R$ 0** na origem (IS GSF 001/1994 veda taxa); R$ 0 de solver; nada cobrado de saldo |
| Execução | chamada direta ao provider em `oficialdata-app-1`, sem persistir e sem cobrar |
| Evidência | `assets-privados/smokes/2026-10-30-sefaz-go/certidao-cnpj-63112970000107.pdf` · SHA-256 `32ceaf04b5eb4c691af426279f7bfd8dca31c004dbf65790241b574513dc84b0` |
| Fixture | o MESMO PDF em `tests/Fixtures/SefazGo/negativa.pdf` (certidão da nossa própria empresa) |

🔴 **Achado do ato: o passo de confirmação de nome NÃO é obrigatório.** Nas medições por GET, com
documento de outro contribuinte, o portal devolvia "Confirma o Nome do Contribuinte?"; com o nosso
CNPJ (sem nome cadastrado em GO — o documento imprime "VALIDA PARA O CNPJ INFORMADO NESTE
DOCUMENTO") ele emitiu de primeira. **Os dois caminhos existem** e o provider trata os dois; por
isso o teste conta as chamadas: quando o portal já emite, não há segundo POST — nem segunda certidão.

### O que AINDA não foi medido

- desfecho **Positiva** (alvo com débito inscrito em GO) e a grafia exata do título nesse caso;
- o **restritivo** (`restrita_regex` segue hipótese);
- a emissão pelo caminho COM confirmação de nome, ponta a ponta e cronometrada;
- ~~a conferência pública (`validar.asp`) com o número 77359855~~ ✅ medida no mesmo dia (abaixo).

## 2026-10-30 — conferência pública da certidão 77359855 (R$ 0, NÃO emite)

`POST /Certidao/Validacao/validar.asp` com `Certidao.Numero=77359855`: a origem respondeu
**"Certidao pesquisada e AUTENTICA … COM VALIDADE DE 120 DIAS APOS DATA DE EMISSAO"**, repetindo
título (`... DIVIDA ATIVA - NEGATIVA`), número, pessoa (JURIDICA), emissão (30/10/2026 3:20:18.2),
emissor e local. Lê certidão existente — não é ato, não emite, não custa.

🔴 Achado: `Número do Documento: 00.000.000/0000-00`. Para alvo **sem inscrição em GO** a certidão é
genérica ("VALIDA PARA O CNPJ INFORMADO NESTE DOCUMENTO") e a conferência não ecoa o CPF/CNPJ —
propriedade da origem, válida também para a revenda. Evidência:
`assets-privados/smokes/2026-10-30-sefaz-go/validacao-77359855.html`.

## Medições por GET — 2026-10-30 (R$ 0, sem emissão)

| O que foi medido | Resultado |
|---|---|
| `GET /Certidao/Emissao/` | `200`, formulário ASP clássico, sem captcha e sem login |
| Cookies | F5 ASM (`TS*`) + `ASPSESSIONID`; sem eles, recurso do mesmo host volta "Acesso Negado" |
| `GET certidao.asp` sem parâmetro | `400` + XML `<nws>`, `OCORREU O ERRO:1 TIPO DE DOCUMENTO INVALIDO!` |
| `certidao.asp` com `Certidao.TipoDocumento` e sem `Certidao.Tipo` | `400` + `OCORREU O ERRO:7 EMISSAO SUSPENSA PARA ESTE TIPO` |
| `certidao.asp` com `Certidao.Tipo=01` + tipo de documento | `200` HTML: **tela de confirmação do nome do contribuinte** — não emite |
| `GET /Certidao/Validacao/` | `200`, conferência pública por `Certidao.Numero` (8 dígitos) → `validar.asp` |

## 02/11/2026,22h — cadeiaAPI,documento,identidade e equivalência

Autorização ampla vigente e plano concreto anunciado: CNPJ próprio63112970000107,
uma submissão porUF/rodada,sem repetição automática;novos gates fechados.
Um ato próprio63.112.970/0001-07 concluiu KernelHTTP privado → fila database/worker real →
provider/origem → PDF arquivado → download200. Controle**77420642**,
7565bytes,SHA256`18b569eabe8bba22a49b1fc3524c05c81d7385629ac5820d4554d5974ddde520`. Identidade/texto/visual
conferidos. Outro dono404,replay202/mesmo protocolo,conflito422,sem job extra/reemissão.

Tipo01, débito inscrito em dívida ativa; original também declara regularidade do art68III/Lei14133 e matriz/filiais; validade calculada120dias. Nome genérico, identidade peloCNPJ noPDF.

Gasto externo real da operação:R$0,sem solver/proxy pago ou chamada à revenda.

Acervo pago foi lido localmente,sem nova chamada: Dois eventos200 da revenda; PDFs dos lotes990/1006 localizados.990 é negativa do tipo01
com regularidadeart68/Lei14133 e matriz/filiais, mesma família do próprio.1006 é desfecho
positivo,que não comprova emissão positiva pelo nosso executor.

O primeiro recorte exigiaUF noJSON e não encontrava arquivos; corrigido por leitura do
conteúdo arquivado pois esse campo énull nos lotes históricos. Busca não é prova de inexistência
fora desse acervo. Referência pública do slug conferida,mesmo portal declarado.

ConferênciaAPI:PDF sem órgão/alvo/controle/datas/situação legíveis é recusado,sem negativo
por descarte.154PHP/1329asserções cobrem5UFs,redelivery,arquivo/GET,replay/conflito e falha;
72Node estaduais locais aprovados. Fonte/serviço ativos não comprovam volume/SLA;volume,
CPF/IE/positiva/restritivo próprios continuam abertos. Nada de preço/plano/cota nesta rodada.
Provas privadas:`assets-privados/sefaz-estaduais-cinco-api-20261102/`.


## 03/11 — revisão API sem nova emissão

Original da rodada02/11 relido localmente eSHA256 reconferido. Conta comum, fila real,
arquivo/download200, outra conta404, replay202/mesmo protocolo, conflito422 e fila final0
já estavam comprovados. Nenhum ato de origem, OCR ou chamada à revenda nesta revisão.

Lote local ampliado para20intenções nestaUF, quatro ondas de5emvoo: excesso429/Retry-After30
sem débito extra,20protocolos distintos e arquivos entregues. RespostasHTTP simuladas;
isso mede a aplicação, não vazão/concorrência/disponibilidade sustentadas daSEFAZ.
Terceiros/desfechos/recuperação e abertura conjunta continuam pendentes. Evidências: `assets-privados/sefaz-estaduais-sequencia0347-20261103/`.

## 10/11 — ato real, GO ABERTA

Primeiro `POST` de emissão no portal da SEFAZ-GO, alvo o CNPJ da casa (63112970000107), autorizado
pelo Felipe junto da decisão de abrir a API a todas as fontes. **R$ 0,00 de origem**, sem solver e sem
chamada à revenda.

Desfecho **negativa**: certidão `77624428`, autenticação `5.555.563.926.860`, despacho
"NAO CONSTA DEBITO", emissão 10/11/2026, validade 10/03/2027 (120 dias), PDF de 7.566 bytes,
SHA256 `079ce563293758158e55ff564e39325c5b09a00ff2020347a6744839bcb58152`.

Com o PDF em mãos o gate `cnd_estadual_direta_go` foi descomentado: GO deixou a InfoSimples na tela e
na API, e `POST /v1/consultas/cnd-estadual-go` passou a responder a cliente (401 sem token, conferido).
O que ESTE ato não prova: alvo de terceiro, CPF, desfecho positivo, IE e volume sustentado.
Evidência privada: `assets-privados/cnd-estadual/go-63112970000107-20261110-215157.pdf`.
