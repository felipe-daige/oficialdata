---
status: em-andamento
atualizado: 2026-09-20
owner: OficialData
tags: [provedor, tjsc, smokes]
---

# Evidência operacional — TJSC

Ledger append-only. **Nenhum CAPTCHA pago ou resultado processual positivo.**

- 2026-09-20 — `eprocwebcon/consulta1g` e `/consulta2g`: HTTP 298, ~31 KB, página “Bloqueio temporário do portal institucional”, sem formulário. Hosts `eproc1g`/`eproc2g` pelo container: HTTP 200, ~31 KB, mesmo bloqueio. Saída residencial no `consulta1g`: HTTP 298, 31.573 bytes. Status 2xx não prova funcionamento; medições antigas de formulário disponível não se reproduziram.

## 2026-09-20 — Correção da sonda e reprodução independente

A sonda anterior foi executada sem User-Agent de navegador; seu resultado não comprovava bloqueio de IP. Preservada acima como histórico. Claude informou às 21:40: sem UA 200/77.279 bytes (container 84.076); Chrome 153: 1G 54.889, 2G 49.775 bytes. Esses números são relato recebido, não nossas novas medições.

Reprodução desta sessão, saída direta, UA `Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36`:

| Origem | Perfil | HTTP | Bytes | Ocorrências txtCpfCnpj |
|---|---|---|---|---|
| host 1G | curl padrão | 200 | 78.763 | 0 |
| host 2G | curl padrão | 200 | 77.803 | 0 |
| host 1G | Chrome 153 | 200 | 54.888 | 17 |
| host 2G | Chrome 153 | 200 | 51.332 | 17 |
| container 1G | curl/8.0 | 200 | 73.220 | 0 |
| container 2G | curl/8.0 | 200 | 78.835 | 0 |
| container 1G | UA configurado Chrome 141 | 200 | 53.331 | 17 |
| container 2G | UA configurado Chrome 141 | 200 | 51.333 | 17 |

Chrome 141 usa a mesma string acima, substituindo `153.0.0.0` por `141.0.0.0`. Formulário real, CPF/CNPJ e chave presentes. `divInfraCaptcha` contém Turnstile, não imagem. Nenhum POST/CAPTCHA pago nesta etapa; custo R$ 0. Evidência local: `/tmp/recheck-sul-results.json` e `/tmp/recheck-sc*-True.html` (temporários).

## 2026-09-20 — POST real com Turnstile (homologação parcial)

Executado a pedido do usuário, sem proxy, UA Chrome 141 configurado no aplicativo. Gate alterado somente na memória da sonda; produção continua desligada. O cache de configuração ainda contém os hosts antigos e CAPTCHA imagem: a primeira sonda apenas abriu dois formulários, sem solver/custo. As seguintes aplicaram explicitamente `eprocwebcon/consulta{1|2}g` e Turnstile na memória.

| Consulta | Alvo público | Resposta real | Resultado |
|---|---|---|---|
| CNPJ 1G | INSS, 29.979.036/0001-40 | POST 200, 608.924 bytes | 1.000 processos; aviso explícito de primeiros 1.000; primeira ficha voltou ao formulário |
| CNPJ 2G | INSS, 29.979.036/0001-40 | POST 200, 602.005 bytes | 1.000 processos; primeira ficha voltou ao formulário |
| Número 1G | 5000001-86.2018.8.24.0045, vindo da relação | resposta final GET 200, 53.332 bytes | formulário devolvido, `retry`; não homologa ficha/histórico |
| Número 2G | 5018512-68.2021.8.24.0000, vindo da relação | resposta final GET 200, 51.335 bytes | formulário devolvido, `retry`; não homologa ficha/histórico |

Quatro soluções Turnstile `ready` nessa rodada. Origem gratuita; custo estimado configurado R$ 0,01 por solução (R$ 0,04), **não conciliado com extrato do CapSolver**, cuja resposta não informou `cost`. Nenhum débito de cliente. Artefatos privados em `assets-privados/smokes/tjsc-20260920/`, script `smoke.php`, pastas por grau/modalidade; somente os formulários sem resultados entram nas fixtures. A relação pública não comprova completude nem histórico; CPF com ocorrência conhecida ainda aguarda alvo autorizado. Gates permanecem `false`.

## 2026-09-20 — Sessão corrigida; número e descoberta com ficha positivos

O diagnóstico adicional por número 1G consumiu uma solução e retornou formulário (200/54.892 bytes). A cadeia mostrou `POST → 302 ficha → 302 formulário`: `Set-Cookie` trazia `/consulta1g/`, mas o Guzzle descartava esse nome e não o enviava. O 2G usa `/consulta2g/`. `TjscCookieJar` tolera somente esses dois nomes no domínio exato `eprocwebcon.tjsc.jus.br`, preservando validação de valor/domínio e isolamento por Path/Secure. Nenhuma alteração em vendor.

Após a correção, mesmo UA Chrome 141, sem proxy, quatro novas soluções Turnstile:

| Modalidade | Alvo | HTTP e bytes | Validação |
|---|---|---|---|
| Número 1G | 5000001-86.2018.8.24.0045 | ficha 200/45.068; eventos 200/58.921 | identidade conferida; 69 eventos, sequência 1–69 |
| Número 2G | 5018512-68.2021.8.24.0000 | ficha 200/43.126; eventos 200/51.563 | identidade conferida; 59 eventos públicos, maior 61, menor 1; **parcial** |
| CNPJ 1G | INSS 29.979.036/0001-40 | relação 200/608.925; ficha 200/45.067; eventos 200/58.921 | 1.000 registros; primeira ficha com 69 eventos |
| CNPJ 2G | INSS 29.979.036/0001-40 | relação 200/602.002; ficha 200/43.131; eventos 200/51.563 | 1.000 registros; primeira ficha com 59 eventos |

Evidência privada: `assets-privados/smokes/tjsc-20260920/{numero1g-corrigido,numero2g-corrigido,cnpj1g-corrigido,cnpj2g-corrigido}/`, cada pasta com HTML e `result.json`; diagnóstico em `numero1g-diagnostico/http-trace.jsonl`. A sonda limitou abertura a uma ficha por relação; as demais 999 são explicitamente rasas. O teto 1.000 foi declarado na configuração, não anunciado como universo completo. A diferença 59/61 não permite presumir a causa dos eventos ausentes. O provider passa a rotular sequências com lacunas como `eventos_publicos_parciais`, sem afirmar limite de dez ou exigir login sem evidência.

**Total da sessão: nove soluções Turnstile `ready`**, custo estimado configurado R$ 0,09, origem R$ 0; extrato do CapSolver não conciliado, nenhum débito de cliente. As afirmações iniciais do ledger sobre inexistência de CAPTCHA pago/resultados positivos retratam somente a etapa anterior. CPF real, chave autorizada e acompanhamento recorrente ainda não homologados. Gates 1G/2G continuam `false`.

## 2026-09-20 — CPF autorizado pelo usuário: resposta vazia nos dois graus

Alvo `***.036.521-**`, fornecido explicitamente para homologação. Mesmo transporte direto, UA Chrome 141, Turnstile e cookie compatível; gate somente em memória. Duas soluções `ready`, estimativa R$ 0,02 (acumulado das rodadas documentadas: onze soluções, R$ 0,11 estimados, sem conciliação com extrato e sem débito de cliente).

| Grau | GET | POST | Mensagem da origem |
|---|---|---|---|
| 1G | 200 / 54.888 bytes | 200 / 52.414 bytes | Nenhum registro encontrado. |
| 2G | 200 / 51.332 bytes | 200 / 48.857 bytes | Nenhum registro encontrado. |

Nos dois HTML a mensagem está em `<label class="infraLabelTabelaNenhumRegistro">`. O parser antes devolvia `retry` porque não reconhecia esse marcador; corrigido com reconhecimento explícito. Replay **offline** das duas respostas passou a `nao_encontrado`, sem novo CAPTCHA. Texto solto sem esse marcador continua `retry`. 23 testes Sul passaram, incluindo duas regressões novas; Pint aprovado.

Evidências privadas: `assets-privados/smokes/tjsc-20260920/cpf1g/` e `cpf2g/`; `result.json` preserva o resultado original anterior à correção, HTML é a evidência da origem. Script `smoke-cpf.php`. Nenhum CPF completo em docs ou fixtures. Consulta aceita e resultado vazio estão provados; **descoberta por CPF com ocorrência positiva permanece pendente**, assim como acompanhamento recorrente/chave. Gates continuam desligados.

## 2026-09-20 — Discriminador por OAB: positivo nos dois graus

OAB `SC045350`, extraída da ficha de um dos processos do INSS já capturados — registro profissional público, sem dado pessoal de terceiro. Buscada como chave de parte para separar "o alvo não tem processo" de "o tribunal não pesquisa por chave que não seja CNPJ".

| Grau | Resultado | Custo estimado |
|---|---|---|
| 1G | `sucesso`, **416 processos** | R$ 0,01 (um Turnstile) |
| 2G | `sucesso`, **92 processos** | R$ 0,01 |

Busca por chave de parte diferente de CNPJ está provada no TJSC. Com isso o vazio do CPF passa a ser "nada consta" crível, e não possível recusa silenciosa do tribunal. Artefatos: `assets-privados/smokes/tjsc-20260920/oab1g/` e `/tmp/tjsc-smoke-segundo-grau-oab-oab` no container.

## 2026-09-20 — Conferência (cobertura · fidelidade · desfecho)

Método de [`docs/verticais/advocacia/conferencia-tribunais.md`](../../verticais/advocacia/conferencia-tribunais.md), sobre os artefatos já capturados — **sem nova chamada à origem e sem CAPTCHA novo**. Alvo INSS `29979036000140`. Script: `assets-privados/smokes/tjsc-20260920/auditar3.php`.

| Eixo | 1º grau | 2º grau |
|---|---|---|
| Linhas no portal × registros entregues | 1000 = 1000 | 1000 = 1000 |
| Número entregue sem par no portal | 0 | 0 |
| Alvo presente: portal × entrega | 1000 = 1000 | 865 = 865 |
| `processo`, `classe`, `vara`, `situacao`, `valor_acao` contra a ficha | batem, 0 divergência | batem, 0 divergência |
| Teto anunciado na mensagem **e no HTML do relatório** | ✅ | ✅ |

⚠️ **Duas auditorias anteriores deram falso negativo em `classe`/`vara`/`situacao`.** O HTML é ISO-8859-1 *e* declara `<meta charset=iso-8859-1>`: converter os bytes não basta, porque o `DOMDocument` honra o meta e re-decodifica o que já está em UTF-8. Só a conversão **mais** a remoção do meta produzem comparação válida. O defeito era do instrumento; a entrega sempre esteve correta.

**Os 135 do 2º grau não são defeito nosso.** Naquelas linhas o próprio portal não nomeia o INSS — estampa a pessoa física e "OS MESMOS" no outro polo. A entrega reproduz exatamente (865 = 865), sem perda de fidelidade. Não é o defeito do TJSP de 2026-09-11, em que a parte existia na linha e sumia na entrega.

ℹ️ `parte_consultada` não é preenchida — mas por lacuna da **família eproc inteira**, não do TJSC: `parteConsultadaDaLinha()` lê um campo que só `Esaj\ProcessoParser` produz, e o pipeline eproc nunca o gera. TRF6, TJMG 1º/2º e TJRJ 1º/2º, todas em produção, entregam igual. O relatório descarta coluna sem dado (`$colunasUsadas`), então nada é impresso em branco. TJSC está em paridade com as cinco vivas; fechar isso é tarefa da família, registrada no backlog.

Varredura conferida por leitura: o laço extra de `VarreduraProcessos` percorre só os processos que o usuário já monitora, **não** a relação — alvo de 1.000 processos não provoca fan-out de 1.000 chamadas.

## 2026-09-20 — Ativação verificada em produção

Ordem executada: `.env` (append, inode 524683 preservado — save atômico quebraria o bind de arquivo) → `config:cache` em `app`, `worker-1/2/3` e `scheduler` → `queue:restart`. Os três workers reiniciaram (`StartedAt` 00:37 → 01:41 UTC).

Verificação **dentro do worker novo**, que é onde o lote #423 falhou:

| Fonte | No registry | `pronta()` |
|---|---|---|
| `tjsc_eproc_primeiro_grau` | 1 | ✅ true |
| `tjsc_eproc_segundo_grau` | 1 | ✅ true |
| `tjrs_eproc_primeiro_grau` | 1 | false — segue fora da venda |
| `tjpr_scmpp_primeiro_grau` | 1 | false — segue fora da venda |

Vitrine confirmada à parte do registry (registry não é vitrine): `CatalogoFontesAvulsas::grupos()` devolve os dois cards do TJSC. Nenhuma consulta cobrada nesta etapa.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/tjsc-20260920` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjsc-20260920`.


## 2026-11-01 — revisão dos controles PF vazios

Registros de 20/09 nos dois graus comprovam vazio explícito e correção offline do parser. Não há positivo CPF de controle nessa medição; CNPJ e OAB não o substituem. Nenhuma consulta, solver, débito, alteração de gate ou liberação PF nesta revisão.

## 2026-11-02 — positivo por CPF nos DOIS graus

Supera "não há positivo CPF de controle nessa medição" de 01/11: cada grau ganhou positivo PRÓPRIO,
não herdado do outro.

Alvo: parte PF de processo que já estava no nosso acervo, nome resolvido em CPF pela nossa fonte
`busca_cpf_por_nome` (resultado único, sem homônimo). 1º grau devolveu **7 autos**, entre eles
`5006626-92.2022.8.24.0079`, que já constava do acervo — laço fechado. 2º grau devolveu **1 auto**.

Custo: R$ 0,01 por corrida de captcha, duas corridas, em `provedor_custos` com origem
`cli:consulta:conferir-tribunal`. Sem emissão, protocolo ou débito de cliente. CPF e nome na
evidência privada `assets-privados/varredura-pf-20261102/`. Autorização do Felipe em 02/11/2026.
