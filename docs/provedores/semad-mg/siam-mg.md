---
status: concluido
atualizado: 2026-10-16
owner: OficialData
tags: [origem-gratuita, mg, ambiental, semad, ief, feam, siam]
---

# SIAM/MG — processos ambientais de Minas (SEMAD · FEAM · IEF)

> **Não é RPA.** Mora neste diretório só por vizinhança com [`cetesb.md`](../cetesb/cetesb.md), que tem a
> mesma natureza: formulário legado que responde a HTTP direto. Sem login, sem captcha, sem WAF,
> sem chromium. **Custo de provedor R$ 0** — é o `SiamProvider`, gêmeo do `CetesbProvider` e do
> `MinhaReceitaProvider`.

**NO AR desde 2026-08-24** como fonte `siam_processos` — `SiamProvider` +
`App\Services\Consultas\Siam\ProcessoParser` + `SiamProcessosFonte`, testes em
`tests/Unit/Advocacia/SiamProcessosFonteTest.php`. Na revisão de 15/10/2026, a configuração
de produção já a declara pronta; a antiga pendência de ligar o gate não representa o runtime
atual. Isso não comprova nova consulta à origem nesta data.

Medido em **2026-08-24**, custo total R$ 0,00. Gatilho: item 5 da lista da UTAM
([`../../verticais/utam.md`](../../verticais/utam.md)), que estava marcado `❌ falta` presumindo RPA.

## O que é

`siam.mg.gov.br` é o Sistema Integrado de Informação Ambiental de Minas. Indexa os **processos**
(licenciamento, outorga, FOBI) dos órgãos ambientais estaduais — SEMAD, FEAM e IEF. É a porta que
faltava para o item "Certidões IEF/SEMAD" do pedido.

⚠️ **Processo ≠ certidão.** Aqui sai a RELAÇÃO de processos do empreendedor, não um documento
autenticável. Taxonomia igual à da CETESB: é fonte de **DADO**, não de veredito — ter processo
ambiental é o normal de quem opera atividade regulada, e badge Positiva acusaria de irregular quem
está em dia. A Certidão de Regularidade Florestal continua sendo outro produto (F6 do plano UTAM),
com SLA em dias.

## ✅ Aceita CPF nativamente — ao contrário da CETESB

A validação do próprio formulário separa os dois documentos:

```js
if (clen > 11) { return validaCNPJ(cpfcnpj); }
else           { if (!validaCPF(cpfcnpj)) alert("Este CPF não é válido!") ... }
```

Isso é a diferença dura contra a CETESB, cujo formulário só tem `cgc` rotulado CNPJ com
`maxlength="14"` e **nenhum campo de CPF**. Aqui PF é entrada de primeira classe, não tolerância.

> **HTTPS funciona** (medido 2026-08-24), e é o que `consultas.providers.siam.base_url` usa. O
> portal também atende em `http://`, mas consulta que carrega CPF não trafega em claro.

## Etapa 1 — busca do empreendedor

`POST https://www.siam.mg.gov.br/siam/processo/index.jsp` (`application/x-www-form-urlencoded`,
resposta em **ISO-8859-1**, não UTF-8).

| Campo | Valor | Observação |
|---|---|---|
| `act` | `PESQ` | **obrigatório** — é o gatilho. Sem ele a página só re-renderiza o formulário (foi o que enganou a primeira tentativa) |
| `validate` | `1` | fixo |
| `pageheader` | `null` | fixo, string literal |
| `cpf_cnpj` | documento do **empreendedor** | 11 ou 14 dígitos, só números |
| `cpf_cnpj_emp` | documento do **empreendimento** | ⚠️ o sufixo `_emp` é de *empreendimento*, não de *empresa* — os dois nomes são quase idênticos e trocá-los busca a coisa errada |
| `nome_empreendedor` / `nome_empreendimento` | busca por NOME | caminho alternativo, sem documento |
| `tipo_pesquisa` | vazio na busca por documento | `3` FOBI · `4` Processo Técnico · `5` Outorga — só quando se busca por número/ano |
| `num_fob`/`ano_fob`, `num_pt`/`ano_pt`, `num_apefoutorga`/`ano_apefoutorga` | vazios | pares número+ano de cada tipo |
| `cod_outros_municipios`, `cod_atividades` | vazios | filtros por município e atividade |

**Resposta:** tabela `CPF\CNPJ Empreendedor | Empreendedor | Município` + a contagem
`Total de Registros: N`. Sem resultado devolve `Registros: 0` e `Nenhum registro selecionado` —
**`200` limpo, não erro**, então o normalizador precisa ler a contagem, não o status HTTP.

Cada linha traz o link do drill com o **`cod_empreendedor`**, que é a chave da etapa 2.

## Etapa 2 — processos do empreendedor

`GET https://www.siam.mg.gov.br/siam/processo/processo_emprto_emprdor.jsp`

| Param | Origem |
|---|---|
| `cod_empreendedor` | do link da etapa 1 — **é a chave real** |
| `nome_empreendedor`, `cpf_cnpj_emprdor`, `nom_municipio` | ecoados da etapa 1 (rotulagem) |
| `pageheader` | `null` |

**Resposta:** tabela `Processo Tecnico | Empreendedor | Empreendimento | Total de Processos` +
`Total de Registros: N`.

## Medição de referência (2026-08-24)

- CPF sem processo → etapa 1 `200`, `Registros: 0`.
- CNPJ `33592510000154` (VALE S.A) → etapa 1 `200`, 1 empreendedor (`cod_empreendedor=503736`,
  NOVA LIMA); etapa 2 `200`, **44 processos**, de `10807/2012` com 40 processos-filhos até vários
  com `0`.

## 🔴 São DOIS caminhos, e eles trazem conjuntos DIFERENTES

Descoberto na implementação (2026-08-24), depois que o contrato acima já estava escrito. O mesmo
documento aparece no SIAM em dois papéis, e perguntar só um entrega menos do que a origem tem:

| Caminho | Como | VALE (33592510000154) |
|---|---|---|
| **Empreendedor** — quem responde pelo empreendimento | `POST index.jsp` com `cpf_cnpj` → etapa 1 → etapa 2 por `cod_empreendedor` | **44** processos |
| **Empreendimento** — a unidade licenciada | `cpf_cnpj_emp` **pula a etapa 1**: o JSP responde `302` direto para `processo_emprto_emprdor.jsp` | **50** processos |
| União (o que a fonte entrega) | | **54** — 40 comuns aos dois |

Por isso `SiamProvider` faz as duas perguntas e a fonte achata numa tabela só, com a coluna
**`papel`** dizendo em qual (ou nos dois) o documento aparece. Com `cpf_cnpj_emp` a chamada vai
DIRETO ao destino: seguir o `302` seria uma requisição a mais para chegar no mesmo lugar.

## 🔴 A busca casa documento por SUBSTRING, não por igualdade

Medido: `359251000015` (o CNPJ da VALE truncado dos dois lados) devolve o mesmo empreendedor que o
número inteiro, e `11111111111` traz de quebra um cadastro de **14** dígitos e outro de **13**. É
`LIKE '%…%'`, não `=`.

Consequência dura: **o caminho do empreendedor filtra por documento exato antes de abrir a etapa
2** — atribuir ao alvo o processo ambiental de um terceiro é pior do que não achar nada. O filtro
tolera zero à esquerda (parte dos cadastros está em campo numérico, daí os de 13 dígitos) e conta
quantos descartou, porque "achei 0" e "achei só de terceiro" são notícias diferentes.

O caminho do empreendimento não tem coluna de documento para conferir; como sempre mandamos o
documento INTEIRO, o excesso só apareceria se a base guardasse um número que CONTÉM o do alvo.

## 🔴 Duas armadilhas de parsing que somem com a página inteira na mão

As duas transformavam consulta com 44 processos em `retry` — origem viva, resposta correta, fonte
declarando indisponibilidade:

1. **`strip_tags()` engole o documento a partir do JavaScript.** O JSP serve `for (var i=0; i<clen;
   i++)` antes da tabela, e `strip_tags` lê o `<clen` como abertura de tag, comendo tudo até o
   próximo `>` — junto com o `Total de Registros`. Por isso `totalRegistros()` casa nos **bytes
   crus**.
2. **`preg_match` com o modificador `/u` devolve `false` em silêncio sobre ISO-8859-1.** Não é
   erro, é ausência de casamento — indistinguível de "a frase não está lá".

## ⚠️ Em rajada o portal trunca

Medido: os dois caminhos falharam na MESMA execução (`retry`) e a consulta refeita segundos depois
trouxe os 54 processos. O provider respira `pausa_ms` (350 ms) entre requisições — inclusive entre
os dois caminhos, não só dentro da etapa 2.

## Nível 3 — existe, e NÃO é aberto hoje

Cada linha da etapa 2 tem `javascript:escolheEmprto(cod)`, que faz `POST` no mesmo JSP com
`cod_empreendimento` e devolve a ficha do empreendimento: documento do empreendedor E do
empreendimento (útil para conferir o caminho 2), município, endereço, e duas tabelas —
**Órgão × Tipo de Regularização × Quantidade** (medido: `IGAM · OUTORGA · 39`) e **Auto de
Infração**. É o dado mais rico da origem e continua de graça.

Não foi implementado porque custa **uma requisição por processo** (94 na VALE) para um ganho que o
card ainda não pede. `ProcessoParser` já guarda o `cod_empreendimento` de cada linha — quando virar
prioridade, o teto entra como o `max_empreendedores` de hoje.

## Ao implementar

- **Achatar empreendedor × processo** como o `CetesbProvider` faz com unidade × solicitação:
  `blocoConsultaPublica` lê `registros[]` **plano**; shape aninhado cai no `blocoCertidao` e a
  relação inteira some do card (ver memory `project-fonte-dado-sem-veredito`).
- **`iconv` de ISO-8859-1 na entrada** — sem isso todo acento vira lixo no card.
- Etapa 1 pode devolver **N empreendedores** para o mesmo documento (filiais/municípios). Decidir se
  a fonte soma todos ou traz só o primeiro — e, se somar, isso são N chamadas da etapa 2, que aqui
  são de graça, mas não são instantâneas.
- Registrar as 4 entradas do `ResultadoDetalhePresenter` (ORDEM · SIGLAS · sujeito da frase · arm do
  `blocoConsultaPublica`) e o rótulo POR COLUNA — chave sem rótulo é descartada em silêncio.
- `consultas.providers_gratuitos` desliga allowlist/aviso/confirmação do smoke, como já vale para
  `cetesb`.

## O comprovante é NOSSO

O SIAM responde uma tela e nada mais — não há certidão, `site_receipt` nem protocolo. A fonte
implementa `FonteSemComprovanteDaOrigem` e o `ProcessarConsultaJob` emite a **evidência sintética
com a TABELA dos registros** (`reports.consulta-evidencia`), nos dois desfechos.

🔴 Sem isso o sinal ficava invertido, e foi o que o lote 372 mostrou: uma consulta que respondeu 54
processos saía sem papel nenhum, enquanto um "nada consta" de outra fonte saía com PDF — quanto
mais a consulta entregava, menos havia para arquivar. Teto de linhas impressas em
`consultas.comprovantes.max_registros` (400), com o corte declarado no rodapé da tabela.

**Não é certidão** e o documento diz isso: é evidência reproduzível de que a consulta aconteceu na
data, com código de verificação no rodapé.

### E ele carrega a PÁGINA e a TELA da origem (2026-08-25)

A tabela transcrita sozinha pede fé em quem transcreveu. O comprovante passou a levar as duas
coisas que a origem admite provar:

1. **Procedência** — uma linha por requisição: URL exata, método, parâmetros enviados, código HTTP,
   tamanho e **SHA-256 dos bytes recebidos**. O `SiamProvider` coleta pelo trait
   `Providers\Concerns\ColetaPaginasDaOrigem`, e o HTML que já passava pela nossa mão (e era
   descartado) é arquivado como veio, em `.html`, sem passar pelo dompdf — converter quebraria o
   hash que o papel imprime. Ele conta na cota e aparece em Meus Arquivos como "página da origem".
2. **Imagem da tela** — `CapturarTelaOrigemJob` (fila `rpa`) manda a página arquivada ao container
   de RPA, que a renderiza no chromium e devolve PNG; o comprovante é regerado com as imagens e
   troca o anterior, que fica rastreável em `comprovantes_anteriores`.

A ordem no papel é a de LEITURA, não a de download: **resultado + dados da consulta → as telas →
a tabela transcrita → a procedência**. A tela de BUSCA (o eco do que foi perguntado, `principal =
false` no coletor) fica por último entre as imagens — comprovante que abre num formulário vazio
parece não ter achado nada, e a tela útil ficava a três páginas de tabela de distância.

Cada imagem sai **carimbada**: uma faixa no topo com endereço, hora em que os bytes chegaram, alvo
e SHA-256, mais o documento e o nome pintados no corpo da página. Print circula recortado — a
imagem sozinha, colada num e-mail, tem de continuar dizendo de onde veio; e numa relação de 54
processos o destaque é o que evita caçar o alvo linha por linha.

🔴 **A imagem sai do arquivo, nunca de uma segunda visita ao portal** — senão a tela impressa
poderia ser outra que não a do hash ao lado dela. O job roda FORA do caminho crítico: subir chromium
leva segundos, e quando ele executa o cliente já tem resultado e já tem comprovante.

Tetos em `consultas.comprovantes.paginas_origem`: 8 páginas **guardadas** (`max_paginas`), 64 linhas
de **procedência** (`max_procedencia`), 2 MB por página, 3 telas viram imagem, 4 fatias por tela (o
A4 não corta imagem entre folhas) e 8 MB de imagem por documento. Desligar tudo é
`CONSULTAS_CAPTURA_TELA_ATIVA=false`.

🔴 **São dois tetos, e desde 2026-08-28 são separados.** Enquanto era um só, quem passasse dele
sumia em silêncio: a CETESB abre 1 busca + até 12 fichas = 13 páginas, e as páginas 9 a 13 ficavam
sem endereço, sem hash e fora da `assinaturaDaOrigem()`, enquanto as unidades continuavam impressas
na tabela do comprovante — o papel afirmava linhas que a seção "de onde o dado veio" não cobria.
Hoje o teto de ARQUIVO limita o que pesa (o HTML guardado, que conta na cota do cliente) e o de
PROCEDÊNCIA limita só linhas de texto: passar do primeiro deixa a página com `html` nulo, do mesmo
jeito que a página gigante acima de 2 MB. O SIAM usa 8 (1 busca + 6 empreendedores + 1
empreendimento) e não muda de comportamento.

## Certidão do IEF/SEMAD — não sai por aqui

O SIAM não emite documento. A **Certidão de Regularidade Florestal** do IEF é outro produto: tem
protocolo formal, análise humana e prazo de **até 30 dias** (Portaria IEF 114/2017). É a F6b do
plano UTAM — decisão de produto (fila assíncrona com SLA declarado), não de código.

## Smokes (todos R$ 0,00)

| Data | Alvo | Resultado |
|---|---|---|
| 2026-08-24 | CNPJ `33592510000154` (VALE) | `sucesso` — 1 empreendedor, **54 processos** (4 só empreendedor · 40 nos dois papéis · 10 só empreendimento) |
| 2026-08-24 | CPF real do próprio índice do SIAM (PII, não anotado aqui) | `sucesso` — 1 empreendedor, 8 processos. **PF entrega de verdade**, não é só o formulário aceitar |
| 2026-08-24 | CNPJ `98765432109876` (inexistente) | `nao_encontrado` — `200` limpo, `Total de Registros: 0` |

O índice tem **2.158 cadastros de 11 dígitos** contra 957 de 14 num probe de prefixo — pessoa
física no SIAM não é exceção, é metade da base.

## Vigilância e contrato revalidados — 15/10/2026

Ausência só é válida com os dois caminhos reconhecidos. Zero de um caminho e falha/contrato desconhecido do outro agora devolve retry. Positivo parcial continua com ressalva. Testes de falha/recuperação simulados, sem consulta nova; monitor passivo existente não é canário de contrato.

Detalhes e pendências na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).


## Vigilância periódica sem sessão — 16/10/2026

SIAM: `GET /index.jsp`, campos `cpf_cnpj` e `cpf_cnpj_emp` presentes. Não submeteu nenhum documento; as duas buscas POST continuam fora desta prova.

Canário público integrado ao mesmo `JuntasSessaoVigia`: GET sem alvo, solver ou emissão; aprovado a cada6h, falha retestada a cada10min, silêncio após6h20min. Forma/autenticação/configuração recusadas têm motivo próprio; rede/bloqueio sem aprovação por20min gera aviso. Mesmo e-mail/Telegram, lembrete6h e recuperação. Não altera oferta, preço, gate ou status comercial; sessão/manutenção de login não se aplicam. A prova não é consulta integral de alvo.

Prova direta em16/10/2026 04:02:49–04:02:51 UTC: 24 alvos HTTP200/VIVO (21 schemas GeoSampa, schema DataGEO, formulários SIAM e SPU), cobrindo12 fontes. Espelho sanitizado em `rpa/canarios-publicos/status.json` no disco local conserva expectativa de relato após limpeza do cache. Testes de falha/recuperação, camadas independentes, silêncio, opções CPF/CNPJ, rede/contrato/401/WAF, CLI e regressão:69 cenários/268 asserções aprovados; Pint em7 arquivos. Notificações/HTTP simulados nos testes; prova real executada com `--sem-aviso`. Evidência privada: `assets-privados/saude-canarios-publicos-20261016/`.
