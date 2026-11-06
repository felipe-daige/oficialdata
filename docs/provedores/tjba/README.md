---
status: em-andamento
atualizado: 2026-11-06
owner: OficialData
tags: [judicial, tribunal, tjba]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJBA — memória de cobertura

## 🟢 PF por documento HOMOLOGADA no PJe, nos dois graus — 06/11/2026

`tjba_pje_segundo_grau` devolveu o auto esperado por CPF; `tjba_pje_primeiro_grau` devolveu três
autos de um mesmo titular. Isto **supera**, para estas duas capacidades, a revisão de 01/11 que as
mantinha "sem admissão automática até prova documental específica". `provedor_custos` do dia:
R$ 0,00 em 6 chamadas `tjba_pje` e 2 `tjba_projudi`.

🟢 **O PJe do TJBA imprime o CPF das partes na relação**, e o JSON cru do `--salvar` o traz inteiro.
A identidade do alvo passa a ser confirmada pela ORIGEM, e o alvo PF do estado se colhe do próprio
acervo — sem busca de CPF por nome e sem risco de homônimo.

⚠️ **O PJe 1º responde por documento só na era PJe:** auto de 2008 abre por NÚMERO com 87
movimentações e dá 0 por documento; os três positivos são todos `8xxxxxx`. Número e documento são
índices diferentes — a mesma leitura que o TJAM produziu nesta data.

🟢 **PF por documento no Projudi 1º passa a ser VENDÁVEL — guarda corrigida no fim de 06/11.**
Aqueles `retry` **não eram a origem**: era guarda nossa. Por documento o Projudi 1º **devolve
positivo** (1 auto, `0241834-44.2024.8.05.0001`, `status: Positiva`), o que supera o "CPF positivo
ainda sem prova" do contrato; o caminho vendido abre a ficha, e a guarda "sequência contínua desde 1"
descartava o achado inteiro (`processos: 0`) sobre **premissa falsa** — a ficha traz 130 eventos
CONTÍNUOS do 14 ao 143, e a origem simplesmente não publica os 13 primeiros. Decisão do Felipe em
06/11: exigir só **contiguidade**, deixar o menor ser > 1 e **declarar o recorte**
(`eventos_nao_publicados: 1..13`, `janela_movimentacoes`, `eventos_janela`), em vez de jogar o
positivo fora. Contrato novo em [sistemas.md](sistemas.md); isso também encerra o `retry` que virava
pendência e queimava captcha pago em loop. Nenhum gate ligado, nenhum preço mexido.
[Provas](smokes.md#2026-11-06-4ª-rodada--cpf-positivo-no-projudi-1º-e-a-guarda-da-ficha-não-entrega).

🟢 **`tjba_saj_primeiro_grau` HOMOLOGADA por documento, PJ E PF, no fim de 06/11 — R$ 0,00.** Caiu com
ela a frase "nenhum positivo por documento saiu da SAJ em data nenhuma": 2 CNPJs (4 e 1 processos) e
3 CPFs (1 cada) deram `sucesso`. A chave estava na própria ficha — `{id}/detalhes` **imprime o
`cpfCnpj` da parte**, e `TjbaSajProvider::partes()` o descartava, que é por que faltava "alvo cujo
documento a origem publique". `retry` segue sendo litigante massivo (Amil, Banco Original), não saúde.
⚠️ A origem oscila: o CNPJ de 4 processos devolveu `nao_encontrado` minutos depois — negativa da SAJ é
leitura do momento, não veredito. 🔴 Conservar o `cpfCnpj` no parser está em DECISÃO no backlog, porque
a mesma ficha traz RG, nome da mãe e endereço de terceiro.
[Provas](smokes.md#2026-11-06-7ª-rodada--a-saj-entrega-por-documento-pj-e-pf-e-a-chave-estava-na-própria-ficha).

Segue sem homologação PF, e não é veredito de ausência: `tjba_saj_segundo_grau` — o `tjba_eproc_primeiro_grau` saiu desta lista: ver abaixo.

🟢 **`tjba_eproc_primeiro_grau` HOMOLOGADO por documento (PJ) no fim de 06/11.** Duas chamadas pagas,
R$ 0,04 cada: o `retry` da 4ª rodada era o leitor de captcha, não a origem (nosso CNPJ devolveu
`nao_encontrado`/Negativa, leitura limpa), e o CNPJ INSS `29979036000140` devolveu **35 processos**,
página 1 de 1, com classe, órgão, autor e advogado por linha. ⚠️ **PF segue sem prova:** os autores
são PF baianos, mas a relação publica nome e não documento, e resolver CPF por nome está barrado.
[Provas](smokes.md#2026-11-06-6ª-rodada--eproc-1º-lê-o-retry-anterior-era-só-ocr).
Nenhum gate foi alterado. [Provas](smokes.md#2026-11-06--pf-por-documento-homologada-no-pje-nos-dois-graus).

🟢 **Remedido no fim de 06/11: a SAJ NÃO está degradada — o `retry` é teto de volume.** Alvo esparso
responde (`nao_encontrado` para dois CPFs e para o nosso CNPJ) e a relação por **OAB** devolveu
**133 processos** no 1º grau, R$ 0,00. Quem dá `retry` é litigante massivo (Bradesco, EMBASA), nos dois
graus — o que [sistemas.md](sistemas.md) já registrava. Tomar o CNPJ do Bradesco como *controle de
saúde* foi o erro de método das duas leituras anteriores. Então os zeros PF da manhã **são legíveis**:
significam documento ausente do acervo SAJ servido.

⚠️ **Mas a caixa continua aberta:** nenhum positivo **por documento** saiu da SAJ em data nenhuma —
só por OAB, nome e número. A relação por OAB traz 120 nomes PF com ocorrência conhecida, **sem
documento** (e no `normalizado` as partes vêm achatadas em string; usar o `raw`); resolver CPF pelo
nome foi barrado como dado pessoal de terceiro. Falta parte cujo documento a própria origem imprima,
ou alvo autorizado. ⚠️ `tjba_projudi_primeiro_grau` e `tjba_eproc_primeiro_grau` **cobram R$ 0,04**:
sem `--permitir-paga` o comando recusa, e com a flag a corrida foi barrada como transação real — sem
medição nova hoje.
[Provas](smokes.md#2026-11-06-3ª-rodada--o-retry-da-saj-é-teto-de-volume-não-origem-degradada).

## Certidões PF no dossiê — revisão local de 02/11/2026

Dados: `CPF`, `nome`, `endereco`, `RG`, `orgao_expedidor`, `nacionalidade`, `nome_mae`.

Nove modelos PF; inventário/interdição/eleitoral 2º/juizado criminal são exclusivos PF. Nome/endereço informados não são validação cadastral. Veredito vem de situacao, não da lista vazia; ambos os polos ou degradação passiva devem ser declarados. Modelo criminal PF de juizado não valida o ramo PJ defeituoso.

Prova revisada: Contrato registra PDFs PF dos nove modelos em 18/09/2026, sobre alvo limpo. Relações populadas de PF e completude não comprovadas; eleitoral 2º pode ser positivo sem relação de processos.

Referências: [contrato dos modelos](../../verticais/advocacia/certidoes-distribuicao-tjba.md), `TjbaDistribuicaoFonteBase` e [ledger](smokes.md). Inspeção local de parâmetros/chaves, com alvos sintéticos e HTTP bloqueado; não mede saúde externa nem libera PF no preset. Nenhuma emissão ou gasto novo.

## Revisão processual PF para o kit — 01/11/2026

Eproc 1º tem CPF autorizado com vazio explícito, sem positivo; sua competência delegada não é o acervo estadual. A resposta SAJ unificada 204 não homologa positivo por grau. PJe 1º/2º têm positivos CNPJ, e Projudi nominal não confirma identidade CPF. As seis capacidades PF ficam sem admissão automática até prova documental específica.

Referências: [sistemas e contratos](sistemas.md) e provas deste ledger. Sem nova consulta, emissão, gasto, credencial ou ativação PF.

**Certidões CNPJ — revisão 01/11/2026:** `TjbaDistribuicaoFonteBase`, provider
`tjba_certidoes`, modelos separados por natureza/instância/juizado. Portal é estadual e
pede ambos os polos; fallback passivo deve declarar o recorte. 1º/2º/juizado são acervos
distintos; `situacao` é veredito e lista vazia não o substitui. Identidade/natureza do PDF
conferidas; documento de juizado cível não valida juizado criminal. Validade medida 30 dias.
Contrato em [sistemas](sistemas.md), provas no [ledger](smokes.md). Complemento independente;
lista derivada de certidão não comprova carteira integral nem bloqueia busca quando negativa.

**Kit CNPJ, 01/11/2026:** `tjba_eproc_primeiro_grau` é candidato pelo positivo INSS de
34 processos em 03/10 (SP), com ficha 29/29 eventos. Recorte restrito ao piloto de competência
delegada previdenciária em Santo Antônio de Jesus; recursos seguem ao TRF1. Contrato em
[sistemas.md](sistemas.md#contrato-eproc-medido), prova no [ledger](smokes.md).
Não confundir com a carteira estadual nem com SAJ histórico, cujo positivo CNPJ segue pendente.
Seleção depende do catálogo/gates/preço da conta; kit desabilitado e sem nova chamada externa.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **BA**.

## Onde retomar

Há eproc, PJe, Projudi, SAJ histórico e listas derivadas de certidões; não tratar o tribunal como um sistema único. O contrato tem entregas posteriores ao antigo bloqueio da busca PJe por documento/OAB: consultar suas atualizações e o código antes de repetir a pendência. Eproc é piloto de competência delegada; SAJ é histórico. Homologação de carteira integral continua distinta da existência dessas fontes. Certidões e processos têm pendências próprias.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjba-eproc — contrato](sistemas.md) · [smokes](smokes.md)
- [certidoes-distribuicao-tjba.md](../../verticais/advocacia/certidoes-distribuicao-tjba.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-20 — Monitoramento por número: `80…` passa ao PJe (eproc só `5…`); sete processos PJe da conta u583 tinham ido ao eproc em 19/10 e terminado "sem resposta". PJe achou o primeiro no smoke pago; contrato em [sistemas](sistemas.md), prova em [smokes](smokes.md#2026-10-19--roteamento-por-número-u583).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
