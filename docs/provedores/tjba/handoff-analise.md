---
status: em-andamento
atualizado: 2026-10-05
owner: OficialData
tags: [tjba, handoff, consulta-publica, monitoramento, homologacao]
---

# Handoff — revisão independente da integração TJBA

## Pedido do usuário e resultado esperado

O usuário quer entregar a integração TJBA o mais completa possível para advogados: encontrar processos por número, CPF/CNPJ, nome e OAB/UF e acompanhar suas movimentações. Autoriza investigação e implementação por API pública, HTTP, webservice ou RPA, com solver/proxy se necessário. Pediu expressamente encontrar vias públicas confiáveis sem depender de credenciamento oficial. Este documento entrega contexto a outro agente; não declara a tarefa concluída.

**Missão do próximo agente:** revisar criticamente as conclusões, procurar caminhos públicos ainda não explorados e implementar somente o que tiver contrato e evidência reais. Não considerar a lista de tentativas abaixo prova de impossibilidade. Não substituir o objetivo por mais testes de uma amostra já conhecida.

O usuário não tem conta de advogado disponível, CPF positivo com processo conhecido ou carteira independente completa para comparação. Um CPF próprio autorizado foi testado e retornou vazio; não copiá-lo para este documento nem procurar CPF de terceiros para suprir a lacuna. CNPJs e OABs públicos foram autorizados para investigação. Consulta nominal gera candidatos, não confirmação automática de identidade.

## Resumo para começar

1. Ler [README do projeto de docs](../../README.md), [bucket de provedores](../README.md), [contrato TJBA](sistemas.md), [catálogo](catalogo.md) e [ledger](smokes.md). Ler frontmatter e verificar artefatos antes de confiar em afirmações datadas.
2. A integração pública já funciona em vários acervos, mas **carteira integral e todos os movimentos do TJBA não estão comprovados**.
3. O maior problema é descoberta: PJe perde filtros ao paginar; Projudi público força ATIVO; certidões têm exclusões; Militância não entrega movimentos nem origem/grau.
4. Há código e evidência suficientes para investigar sem refazer toda a homologação. Não reenviar o e-mail à SETIM: já enviado e aceito pelo SMTP.
5. O repositório tem muitas alterações de outros trabalhos: 378 linhas em `git status --short` nesta conferência. Não resetar, limpar, fazer stash, commit ou publicar mudanças alheias.

## Ambiente e regras operacionais

- Workspace `/var/www/html`; Laravel 12/PHP 8.3/PostgreSQL/Docker. Fonte de verdade: código e runtime atuais.
- App `oficialdata-app-1`; testes `oficialdata-app-test-1`; workers `oficialdata-worker-1`, `-2`, `-3`; scheduler `oficialdata-scheduler-1`.
- Artisan sempre em container. Nunca editar `vendor/` nem criar migration nova. Respeitar AGENTS.md/CLAUDE.md.
- Código montado seletivamente, OPcache valida timestamps. Alteração de configuração exige publicar cache no app/workers/scheduler; código de worker requer reinício gracioso da fila.
- `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest <arquivos>'` e Pint no mesmo container.
- Evidências privadas/binários/scripts em `assets-privados/`; documentação somente Markdown. Não imprimir CPF, credenciais, cookies ou corpos completos de fichas em saídas públicas.
- Nenhum processo/sessão de ferramenta desta investigação ficou aguardando execução. Não interpretar o handoff como job vivo.

## Fontes entregues e limites

Conferência **runtime do app em 2026-10-04, durante a escrita deste handoff**: as oito fontes abaixo existem no registry e retornam `pronta()=true`; `monitoramento_oab.tjba_militancia=1`. Isso verifica habilitação, não disponibilidade permanente nem cobertura integral.

| Fonte/chave | O que foi provado | Limitação material |
|---|---|---|
| `tjba_eproc_primeiro_grau` | CNJ; INSS 34 processos por CNPJ; BA040895 2 por OAB; nome com seleção de pessoa; ficha 29/29 eventos | CPF positivo não comprovado; segundo grau público não localizado; longevidade/SLA e carteira completa não provados |
| `tjba_saj_primeiro_grau` / `tjba_saj_segundo_grau` | API oficial, número/nome/OAB; OAB SP173477: 133 SAJPG + 59 SAJSG; fichas históricas | Apenas histórico: não usar para acompanhamento atual, frescor ou sobrescrever ficha atual. CNPJ positivo/CPF positivo não comprovados |
| `tjba_pje_primeiro_grau` / `tjba_pje_segundo_grau` | Consulta por número, fichas paginadas com 44/16 eventos nas amostras | Descoberta CPF/CNPJ/nome/OAB desabilitada comercialmente: segunda página perdeu filtros; teto público 50 |
| `tjba_projudi_primeiro_grau` | Número, documento, nome e OAB; INSS 5; BA60205 575/21 páginas; nome INSS 63/3; ficha do usuário 112 eventos | Busca pública força ATIVO/NÃO segredo; CPF positivo sem prova; não é descoberta integral recursal/arquivados |
| `tjba_carteira_cnpj` | Certidão modelo 1: INSS 24.439 linhas/24.412 CNJs únicos, documento exato | Descoberta PJ primeiro grau, não serve movimentos; exclui classes/baixa definitiva/sigilo/juizados conforme escopo; atraso até 48h |
| `tjba_carteira_falencias_cnpj` | Modelo 4: Friggoms 2 linhas/1 CNJ positivo | Mesmo CNJ já apareceu na certidão cível da amostra; incremento de cobertura ainda não demonstrado |

Militância OAB é serviço da carteira, não uma das oito fontes avulsas. Na BA60205, 01/01/1900–04/10/2026: **15.598 atuações/3.841 CNJs únicos/16 páginas de 1.000**. Contém todos os 575 da consulta Projudi e 3.266 adicionais. Não inventar origem/grau dos adicionais. Data de arquivamento em uma atuação não prova arquivamento atual de todo o processo.

## Caminhos públicos e o que já foi tentado

### Projudi: o caminho mais comprovado

- Origem `https://projudi.tjba.jus.br`. Inicializar sessão em `/projudi/AcessoPublico` e `/projudi/buscas/ProcessosParte`. Sem o segundo passo, uma ficha pode retornar `SessionExpired` com HTTP 200; não chamar isso de bloqueio definitivo.
- Pesquisa por CPF/CNPJ/OAB/nome usa Tencent CAPTCHA app id `189907471`, já resolvido na integração. Reutilizar token/sessão para páginas seguintes; não comprar captcha por página.
- Provider percorre todas as páginas, valida filtro/total/CNJs únicos; detalha até três fichas na descoberta e completa o resto por URL pública em fila.
- Localização por CNJ usa `https://consultaprocessualapi.tjba.jus.br/api/processos/numProcessoCnj/<CNJ>` somente para achar a ficha. Prefixo de id `340000000` + 13 dígitos mapeia origem; `330000000` é recursal e não se converte em origem. Duplicados iguais deduplicados, origens ambíguas rejeitadas, CNJ/sigilo validados. API vazia não prova ausência definitiva: há fallback da pesquisa.
- CNJ `0011261-07.2024.8.05.0001`, ficha origem código `3220240220130`: 112 eventos contínuos, manualmente confirmados pelo usuário.
- Observações HTML: 16 teores públicos nessa ficha. Enriquecer movimentos existentes não cria duplicação/novo alerta; não alterar descrição/hash para incorporar teor.
- Cinco links efetivamente publicados nessa ficha: quatro HTML + ata PDF. Reconsulta final leu os cinco, zero pendentes, mantendo 112 eventos. Outros botões de arquivos não necessariamente oferecem links públicos; não dizer que todos os autos foram baixados.
- Leitura documental: máximo 20 arquivos por consulta, 10s por arquivo, HTML/PDF; CNJ precisa conferir. PDF ilegível/insuficiente/fora de formato continua pendente. Extrator PHP corrigido para fontes simples de um byte e Type0/Identity-H de dois. Ata real: 2.178 bytes de texto e cinco caracteres não mapeados; não prometer extração perfeita.
- Recursos públicos: `DadosRecurso?codRecurso=...`. Três comparações de ficha recursal/origem: CNJs 0237224-96.2025.8.05.0001 (81 eventos), 0041008-31.2026.8.05.0001 (140) e 0036775-35.2019.8.05.0001 (126). Mesmos históricos; terceira comparou número de evento/descrição/data, zero divergências. Isso não prova todos os recursos e não habilitou fonte recursal geral.
- Pautas recursais: uma pauta de Primeira Turma forneceu 21 recursos; não é carteira completa por OAB/documento.

### PJe: foco da próxima investigação

- `TjbaPjeProvider`: busca/ficha JSF RichFaces, sessão + ViewState + CAPTCHA. `AJAXREQUEST=_viewRoot`, `AJAX:EVENTS_COUNT=1`, ação dinâmica do formulário; UF da OAB é ordinal do select, não sigla presumida.
- Ficha pagina movimentos por **Slider**, não Datascroller da relação/partes. Trilha por número foi validada; expansão de eventos não resolve descoberta.
- Tentativa de relação pública acima de 50: página 2 recusou captcha/perdeu filtros mesmo no navegador nativo; contraprova trouxe acervo geral de 9.985.344, não a parte solicitada. Token novo por HTTP também não comprovou paginação filtrada.
- Dividir por data não resolveu o INSS: uma única data ainda retornou teto 50. Isso não descarta subdivisão por outros filtros; exige provar que partições são exaustivas, não só retornar menos itens.
- CCM: porta pública informa limite 30; não foi solução de carteira integral.
- `consultas.providers.tjba_pje.busca_partes_habilitada=false` fixo. Não habilitar apenas porque HTTP200 trouxe tabela.

### API unificada, DataJud, certidões e Militância

- Portal Estratégia/Serviços Online aponta para a mesma API `consultaprocessualapi`, não índice independente. OAB BA60205 em duas grafias retornou204 apesar dos575 Projudi; INSS CNPJ timeout45/60s. Não usar para declarar ausência ou completude.
- API de movimentos do CNJ112:324 linhas,108 pares únicos triplicados vs112 eventos na ficha. DataJud109 e sistema Eproc divergente do Projudi. Não são substitutos comprovados de todos os eventos.
- API pública DataJud não oferece campos de CPF/CNPJ/OAB para descoberta. DJEN acompanha publicações, não todos os eventos nem processos sem publicação.
- Militância: GET `https://certidaomilitancia-api.tjba.jus.br/api/certidao-militancia/consulta`; pagina0, tamanho1000, numOAB, ufOAB, datas dd/mm/aaaa. Coleção completa antes de gravar; nenhum POST de emissão executado; grátis sem captcha/login/proxy. Origem/grau ausentes no contrato.
- Certidões: `https://portalcertidoesws.tjba.jus.br/api/pessoaJuridicaPrimeiroGrau/`, modelos1/4. Cadastro real MinhaReceita, CNPJ válido/documento exato, polos ativo/passivo. Não fabricar endereço/razão social. Modelo5 insolvência apenas vazio, não ativado como descoberta.
- INSS `29979036000140`, Friggoms/J A GOMES `17844545000187`, CNJ recuperação `8224325-27.2025.8.05.0001`. Certidão segundo grau/juizado vazia não prova ausência: existem contraprovas positivas no PJe/Projudi. Segundo grau exige tipoParticipacao; omissão foi corrigida; lista continuou vazia.
- Exclusões/atraso das certidões: conferir [Provimento11/2025](https://www7.tjba.jus.br/secao/lerPublicacao.wsp?tmp.id=40672&tmp.mostrarDiv=sim&tmp.secao=28); não inferir carteira completa de uma certidão positiva.

### Última investigação de outras portas públicas

- Menu `https://eproc1g.tjba.jus.br/eproc/` publica `pauta_audiencias` e `consulta_publica/sessao_julgamento/index`, sem login/captcha. Nenhum link de Lista de Distribuição encontrado no menu; isso não prova inexistência de outra rota publicada.
- Audiências: filtros data/competência, CNJ, vara, OAB/UF. POST BA40895,01/11/2025–04/10/2026, confirmou filtro e voltou vazio; vara80500003,01/11/2025–31/10/2026 também vazio. Select oferece duas varas piloto80500001/80500003. Falta positivo, paginação e ganho real de descoberta; não ativadas.
- Sessões: endpoint `externo_controlador.php?acao=consulta_publica%2Fsessao_julgamento%2Flistar_datatables&dto=SessaoJulgamentoDTO`, datas01/11/2025–04/10/2026: JSON200,total0,filtrado0,data[]. Verificar contrato completo antes de concluir que não há sessões.
- Link SAIPRO publicado pelo portal `http://www2.tjba.jus.br/consultaprocessual/index.wsp`:403/WAF no curl; HTTPS404 via web. Não habilitado; resultado não prova fim do acervo.

## Código que o próximo agente deve conhecer

| Área | Arquivos |
|---|---|
| Providers | `app/Services/Consultas/Providers/{EprocProvider,TjbaProjudiProvider,TjbaPjeProvider,TjbaSajProvider,TjbaCertidoesProvider}.php` |
| Fontes | `app/Services/Consultas/Fontes/Advocacia/Tjba*Fonte.php`; contratos de histórico/sem movimentos impedem uso indevido |
| Carteira OAB | `app/Services/Djen/{TjbaMilitanciaCarteira,CarteiraTribunalOab}.php`; `app/Jobs/BuscarCarteiraOabJob.php` |
| Persistência | `app/Services/Consultas/Persistencia/PersistenciaProcessos.php`; `App\Models\OabMonitorada::vincular` |
| Acompanhamento | `app/Services/Monitoramento/{TribunalRouter,VarreduraProcessos,VigilanciaPartes}.php` |
| PDF | `app/Services/Consultas/Pdf/TextoPdf.php` |
| Registro/config | `app/Providers/AppServiceProvider.php`, `config/{consultas,advocacia,monitoramento_oab}.php` |
| CLI | `app/Console/Commands/{TjbaProcessosCommand,TjbaCarteiraOabCommand,TjbaCertidoesSmokeCommand}.php` |

Invariantes implementadas: histórico SAJ não serve acompanhamento; relação sem movimentos exige nova ficha; fallback consulta outros acervos atuais após ausência confirmada; grau nulo permite testar primeiro/segundo PJe, explícito preserva restrição; exceção não reutiliza status anterior. Resultado nominal permanece hipótese mesmo após leitura por CNJ. Novos processos Militância entram `monitorado=false`, origem/grau nulos e proveniência em extras; ativação individual é escolha de produto, não automática.

**Correções mais recentes:** falha/retry Projudi na carteira OAB não carimba `carteira_buscada_em`; consulta outras fontes, preserva vínculos e lança erro ao job. Relação Projudi validada antes de gravar: não truncada, total exato, CNJs únicos,20dígitos/segmento805. Captura575/575 atende. Militância falha antes da transação e não grava carteira incompleta. Revisar também comunicação de erro/progresso na tela: teste técnico não substitui homologação visual final.

## Testes e como reproduzir

Não houve execução final da suíte inteira. Números abaixo pertencem a rodadas diferentes; **não somar** nem anunciar total geral verde.

- Última rodada carteira/jobs: **18 testes/61 asserções**, Pint aprovado: `tests/Feature/Oab/{CarteiraTribunalOabTest,JobsOabTest}.php`.
- PDF/documentos/Projudi/persistência:63/227 na rodada com ata real; uma captura de observações opcional omitida. Depois adicionada regressão PDF simples+Type0:10/36 no arquivo EprocCertidaoDocumentoTest.
- Certidões modelo4/volume/integração:71/318 com capturas privadas habilitadas.
- Suíte ampla PartesEVigilancia:72 aprovados/250 asserções, **seis expectativas comerciais antigas falhando** (preço/gates de outras fontes). Não mudar cobrança de produção para agradar teste antigo; verificar divergências atuais separadamente.
- Testes relevantes: `tests/Unit/Advocacia/{TjbaProcessosTest,TjbaProjudiTest,TjbaPjeTest,TjbaMilitanciaCarteiraTest,TjbaCertidoesProviderDocumentoTest,EprocCertidaoDocumentoTest}.php`; `tests/Feature/Monitoramento/{TjbaCarteiraCnpjTest,VarreduraProcessosTest,PersistenciaProcessosTest}.php` e OAB citados.
- Capturas privadas opcionais: `TJBA_SMOKE_ATA_PDF_FILE`, `TJBA_SMOKE_PROJUDI_OBSERVACOES_FILE`, `TJBA_SMOKE_CERTIDAO_INSS_FILE`, `TJBA_SMOKE_CERTIDAO_RECUPERACAO_FILE`. Arquivo precisa existir dentro do container. Teste skipped não equivale a validação real.

Exemplo sem gravar cliente (pode consumir captcha conforme origem; conferir contrato antes):

```bash
docker exec -u www-data oficialdata-app-1 php artisan tjba:processos --sistema=projudi --processo=00367753520198050001
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Oab/CarteiraTribunalOabTest.php tests/Feature/Oab/JobsOabTest.php'
```

Não imprimir `--json` de fichas com partes/documentos em conversa; direcionar para arquivo privado e emitir só resumo.

## Evidências privadas e rastreabilidade

Bucket principal: `/var/www/html/storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjba-completude-20261004/`; localizar outros buckets eproc anteriores pelas referências do ledger. Arquivos são privados, podem conter dados pessoais e não precisam integrar git.

- `integracao-{oab,cnpj,nome,numero,ficha,militancia}.json`: consultas integradas Projudi/Militância.
- `militancia-1900-resumo.json`, `militancia-classificacao.json`, arquivos/pastas de paginação: carteira OAB e amostras de origem/recurso.
- `carteira-cnj-00367753520198050001-final.json` e `carteira-cnj-01215637920198050001-final.json`: localização só pelo CNJ,126/120 eventos.
- `projudi-observacoes-112-{raw,utf8}.html`, `projudi-ata-161063680.pdf`, `projudi-despacho-191330005.html`: eventos/teores/documentos.
- `recursal-ficha-*.html`, `recursal-origem-*.html`, `recursal-0036775-comparacao.json`: três comparações recursais.
- `certidao-inss-*-raw.json`, `certidao-friggoms-modelo-{1,4}-raw.json`: volume/exclusões/recuperação.
- Scripts/capturas `tjba-pje-*`, `pje-ccm-*`: contratos e contraprovas de pesquisa/paginação. Scripts privados são investigação datada, não comando de produção.
- `vias-publicas-*`: últimas sondas de pautas eproc/sessões/SAIPRO.
- `solicitacao-setim-email.txt` e `solicitacao-setim-envio.json`: texto enviado e aceite SMTP.

## Contato oficial já realizado

Usuário autorizou envio. Enviado **2026-10-04,20:19 BRT**, de `contato@oficialdata.com.br` para `setim@tjba.jus.br`, assunto “Canal oficial para integração de consulta e monitoramento processual — OficialData”. SMTP Hostinger confirmou aceite, Message-ID `4hydkg0R5Xz3yrd`. Não comprova leitura/resposta; nenhuma resposta foi verificada. Não reenviar automaticamente. Resposta esperada na caixa contato@, não conectada por ferramenta de leitura de e-mail nesta sessão.

[Webservices oficiais](https://www.tjba.jus.br/portal/web-service/) publicam MNI/ConsultaPJe. WSDL segundo grau403; primeiro timeout25–30s. Não implementado contrato presumido. [Decreto367/2025,art26](https://www7.tjba.jus.br/secao/lerPublicacao.wsp?tmp.id=39619&tmp.mostrarDiv=sim&tmp.secao=9) trata novas integrações MNI de comunicações; não inferir proibição de toda consulta automatizada. E-mail pede orientação sobre API, limites, credenciamento, dois graus, arquivados e massa de homologação; também consulta existência de porta eproc2g.

## SP não é prova de que tudo esteja resolvido

[Índice TJSP por distribuição](../../produtos/monitoramento-processos/eproc-distribuicao-tjsp.md) usa nomes, não documentos completos. Ficha com prefixo CPF coincidente/região igual permanece provável; confirmação exige usuário. eproc por número pode declarar janela de eventos até expansão comprovada. Não afirmar que SP entrega todos os processos de qualquer documento, nem transportar endpoint, proxy ou comportamento do SP para Bahia sem medir.

## Próximas ações propostas e critérios de aceite

1. **PJe:** revisar a requisição real do paginador e os filtros/versão atuais; buscar outra consulta publicada, exportação ou particionamento que preserve o documento/OAB. Validar com carteira acima do teto; rejeitar páginas gerais. Captcha novo/HTTP200 não bastam.
2. **Arquivados/recursal:** investigar outras portas públicas Projudi e cruzamento Militância; comparar casos com atos exclusivamente recursais e processos arquivados conhecidos. Não atribuir todos os3841 a Projudi ou presumir histórico compartilhado universal.
3. **eproc:** procurar índice público oficialmente publicado, listas/pautas positivas e eventual segundo grau. Pautas só revelam processos com audiência/sessão; não apresentá-las como carteira exaustiva.
4. **Certidões:** investigar lacunas segundo grau/juizados/terceiros e ganhos incrementais das classes; modelo5 só após positivo. Respeitar cadastro/documento exato e escopo legal real.
5. **Entrega:** homologar busca→carteira→ativação→varredura→alerta→enriquecimento na tela; diferenciar erro, vazio comprovado, parcial e identidade provável. Não acionar grandes carteiras reais em conta de cliente sem necessidade.
6. **Conclusão:** demonstrar enumeração completa no escopo declarado, confronto com referência independente, movimentos contínuos/paginação íntegra, falhas retomáveis e alertas sem duplicação. Segredo/restrição exigem acesso autorizado; ferramentas de captcha/proxy não fornecem essa autorização.

Se uma lacuna continuar sem via pública, entregar diagnóstico com contraprovas e dependência específica. Não gastar rodadas infinitas reconferindo o mesmo processo para sustentar conclusão universal. O objetivo original permanece integração ampla, com cobertura honesta; nenhuma garantia100% foi atingida.

## Revisão independente — 2026-10-05

**Conferido e mantido:** as oito fontes existem no registry com `pronta()=true`,
`monitoramento_oab.tjba_militancia=true` e `tjba_pje.busca_partes_habilitada=false` (runtime do
app). Artefatos citados na tabela de código existem.

**Conclusões corrigidas:**

- *"Segundo grau público do eproc não localizado"* → **não existe por desenho.** Decreto
  Judiciário 835/2025: eproc só para competência delegada (previdenciário contra o INSS) nas 2ª e
  3ª Varas Cíveis de Santo Antônio de Jesus; art. 6º manda os recursos ao PJe do TRF1. A lacuna real
  é o TRF1, fora do projeto desde 2026-09-14 (`config/advocacia.php`). Parar de procurar host eproc2g.
- *"PJe: dividir por data não resolveu"* → **resolve fora de dia com teto.** Abaixo de 50 o total
  é exato; folha ≤ 30 cabe na 1ª página e não usa o paginador quebrado; a soma das folhas confere o
  pai (INSS 1900–1990: 42 = 1 + 13 + 28; 9/9 da certidão presentes; baixados incluídos).
- *"PJe OAB positiva pendente"* → **filtro OAB inutilizável** (BA40895 vazio com e sem zeros,
  com 17 CNJs PJe-1º na Militância). **`nomeAdv` funciona** (28 exatos; 20 em comum com a
  Militância). A Militância confirma a OAB; o nome gera candidatos.
- Lista da certidão: o campo real é `dataUltimaDistribuicao` (epoch ms); o provider gravava
  distribuição vazia. Corrigido com teste.

**Ainda aberto, com a dependência exata:**

1. ✅ 2026-10-05: partição implementada (documento, nome, OAB via nome + ficha; dois graus; em
   largura com captchas em lote). BA52000: 274 processos confirmados em 33 buscas/459 s. No ar desde
   2026-10-06: R$ 3,00 no Gratuito, desconto % por plano, Comercial custo próprio (R$ 0,40) + 5%.
2. Dia único acima de 30 (litigante de massa): sem partição por data; a classe judicial é o
   próximo filtro candidato, sem prova de que a lista de classes seja exaustiva. Para CNPJ, a
   certidão modelo 1 continua sendo a descoberta.
3. Raiz vazia: "resultados encontrados" sem número não prova zero. Só a soma do pai prova.
4. CPF positivo, Projudi arquivado/recursal e as certidões de 2º grau/juizado seguem sem nova
   evidência nesta rodada.

## Log

- 2026-10-04 — Handoff solicitado pelo usuário para revisão de outro agente; registry/runtime das oito fontes e Militância reconferidos, evidências e limitações consolidadas sem novo envio externo ou consulta paga.
- 2026-10-05 — Revisão independente: eproc 2º grau descartado pelo Decreto 835/2025 (recursos ao TRF1); PJe particionado por data de autuação provado no INSS 1900–1990 (16 tarefas Tencent); filtro OAB do PJe inutilizável e `nomeAdv` positivo; bug de `dataUltimaDistribuicao` corrigido.
- 2026-10-05 — PJe por partes implementado e homologado ao vivo (CNPJ 24/13 em 1 busca; OAB BA40895 28; BA52000 274 confirmados, 0 pendentes); 138 tarefas Tencent no dia, US$ 1,02.
- 2026-10-06 — Venda ligada: config publicada (app/workers/scheduler, workers reiniciados com PID novo), planos em produção com `margem_avulsa` tipo desconto 20/35/50; 24 falhas da suíte de preço são anteriores (idênticas com a margem antiga).
