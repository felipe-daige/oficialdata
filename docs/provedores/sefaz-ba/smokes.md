---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, evidencias, sefaz-ba]
---

# SEFAZ-BA — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## 2026-10-30 — 1º ato: certidão NEGATIVA emitida, R$ 0

Autorizado pelo Felipe na sessão, alvo o nosso próprio CNPJ.

| Campo | Valor |
|---|---|
| Alvo | CNPJ `63112970000107` (OficialData), sem inscrição estadual na BA |
| Chamada | `GET` do formulário → `POST` do postback (`__EVENTTARGET=ctl00$PHConteudo$btnImprimir`, CNPJ mascarado) → `GET ../../Relatorios/Relatorio.aspx` |
| Desfecho | **`application/pdf` no 3º passo**, 99.715 bytes |
| Documento | `Certidão Negativa de Débitos Tributários`, nº **20265414051**, "não constam … pendências" |
| Razão social | **mascarada pela origem** (fileira de `X`) — alvo sem inscrição na BA |
| Emissão / validade | 30/10/2026 16:05 · **60 dias** (Portaria 918/99) → 29/12/2026 |
| Tempo | **2,32 s** nos três passos (1 amostra) |
| Custo | **R$ 0** na origem; R$ 0 de solver; nada cobrado de saldo |
| Execução | chamada direta ao provider em `oficialdata-app-1`, sem persistir e sem cobrar |
| Evidência | `assets-privados/smokes/2026-10-30-sefaz-ba/certidao-cnpj-63112970000107.pdf` · SHA-256 `b3e3ca79ce1f3a9d061f9fda7ebb3198eed4ff8ee31008a90f545c31813545c7` |
| Fixture | o TEXTO do documento real em `tests/Fixtures/SefazBa/negativa-real.txt` (o PDF real não é legível sem poppler, que o contêiner de teste não tem) |

🔴 **Dois achados do ato, os dois invisíveis por GET:**

1. **O postback NÃO entrega o documento.** Ele responde a página de novo, com
   `PHConteudo_div_mensagem` VAZIO, e manda `window.open('../../Relatorios/Relatorio.aspx')`. É esse
   `GET`, na mesma sessão, que devolve o PDF. A primeira tentativa do ato devolveu `retry`
   ("formato não reconhecido") justamente por parar no postback — com a certidão já emitida do outro
   lado. O postback **completo** (sem `__ASYNCPOST`) funciona; o delta assíncrono do UpdatePanel traz
   o mesmo script em `scriptBlock|ScriptContentNoTags`.
2. **O PDF do Crystal Reports não é legível pelo leitor nativo**: `TextoPdf::identityH` leu **0**
   caracteres e o `pdftotext -layout` leu 2.026. Virou `TextoPdf::melhorEsforco()`, que tenta o
   nativo e cai no poppler — sem ele, toda certidão da BA sairia INDETERMINADA com o documento
   anexado.

### O que AINDA não foi medido

- desfecho **Positiva** e **Positiva com efeito de negativa** (alvo com débito na BA);
- o **restritivo** (`restrita_regex` segue hipótese);
- emissão por **Inscrição Estadual** e por **CPF**;
- a conferência pública de autenticidade.

## Medições por GET — 2026-10-30 (R$ 0, sem emissão)

| O que foi medido | Resultado |
|---|---|
| `GET .../Modulos/Publico/EmissaoCertidao.aspx` | `200`, `server: SEFAZ-BA`, ASP.NET 4.0.30319; cookie `ASP.NET_SessionId` |
| Estado do WebForms | `__VIEWSTATE`, `__VIEWSTATEGENERATOR=33CE3C12`, `__EVENTVALIDATION` presentes |
| Captcha / login | nenhum no HTML; o viewstate traz "Usuário não autenticado" e o módulo é `/Publico/` |
| Submit | `<a>` com `__doPostBack('ctl00$PHConteudo$btnImprimir','')` — exige `__EVENTTARGET`, não há botão submit |
| Máscara | `MascaraCNPJ` (`00.000.000/0000-00`) e `MascaraCPF`; `maxlength` 18/14 = tamanho COM máscara |
| CNPJ alfanumérico | o campo aceita letras (`somenteNumerosLetras`) |

## Documento de referência — certidão pública de terceiro (não é nosso ato)

Para conhecer o layout do PDF antes de emitir, foi lida uma **certidão já publicada por um órgão
público** (UNEB, emitida em 27/01/2025, obtida no site da própria instituição). Serviu só para
mapear o texto: "Certidão Negativa de Débitos Tributários", `Certidão Nº:`, razão social, CNPJ,
"Emitida em dd/mm/aaaa, conforme Portaria nº 918/99, sendo válida por 60 dias" e o gerador
`RelCertidaoNegativa.rpt` (Crystal Reports). **Não houve consulta, emissão nem custo**, e a fixture
do repositório reproduz esse texto com dados NOSSOS.

## 02/11/2026,22h — cadeiaAPI,documento,identidade e equivalência

Autorização ampla vigente e plano concreto anunciado: CNPJ próprio63112970000107,
uma submissão porUF/rodada,sem repetição automática;novos gates fechados.
Um ato próprio63.112.970/0001-07 concluiu KernelHTTP privado → fila database/worker real →
provider/origem → PDF arquivado → download200. Controle**20265468274**,
99057bytes,SHA256`aa7def248ecabbe3953b1da9372b113e8dd7be328a0cdba0bd23bf0385833b89`. Identidade/texto/visual
conferidos. Outro dono404,replay202/mesmo protocolo,conflito422,sem job extra/reemissão.

Tributos estaduais e dívida ativa/PGE, todos os estabelecimentos; razão social mascarada, identidade peloCNPJ completo; prazo60dias e cartãoCPF/CNPJ conjunto.

Gasto externo real da operação:R$0,sem solver/proxy pago ou chamada à revenda.

Acervo pago foi lido localmente,sem nova chamada: Dois eventos200; PDFs994/1002 localizados, inclusive título positivo com efeitos de negativa
no acervo. Texto de abrangência/ressalvas da negativa1002 coincide com a família própria;
CPEN do executor ainda não teve ato real nesta rodada.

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

## 10/11 — ato real, BA ABERTA

Primeiro `POST` de emissão no DSCRE, alvo o CNPJ da casa (63112970000107), autorizado pelo Felipe
junto da decisão de abrir a API a todas as fontes. **R$ 0,00 de origem**, sem solver e sem chamada à
revenda.

Desfecho **negativa**: certidão `20265672231`, emissão 10/11/2026, validade 09/01/2027 (60 dias), PDF
de 99.528 bytes, SHA256 `328be8e2904118e6af82640f8aa532cabf0e4b2bdc0e30d3cde39077cb1acca6`, **2,68 s**
de ponta a ponta — a mais rápida das três UFs abertas hoje. O documento declara que engloba todos os
estabelecimentos, inclusive os débitos inscritos na Dívida Ativa da PGE.

Com o PDF em mãos o gate `cnd_estadual_direta_ba` foi descomentado: a BA deixou a InfoSimples na tela
e na API, e `POST /v1/consultas/cnd-estadual-ba` passou a responder a cliente (401 sem token,
conferido). O que ESTE ato não prova: alvo de terceiro, CPF, desfecho positivo e volume sustentado.
Evidência privada: `assets-privados/cnd-estadual/ba-63112970000107-20261110-215208.pdf`.
