---
status: em-andamento
atualizado: 2026-12-22
owner: OficialData
tags: [provedor, evidencias, tjsp]
---

# TJSP — provas e smokes

## 2026-12-01 (noite): um captcha por grau, e a fonte separada por grau (pago, autorizado)

- Um Turnstile resolvido para o host do 1º grau: `validar_captcha` no 1º grau `{"Status":"Ok"}`; o MESMO token no
  host do 2º grau (mesmo sitekey `0x4AAAAAABC6galUOytMs1K-`) devolveu `<erro descricao="Captcha Inválido">`. Cada grau
  custa um captcha (R$ 0,01).
- Fonte por grau com o código da branch `claude/eproc-sp-por-grau`: USP 1º grau 43 (SP 24, EF 19, CR 0) em 20,8 s;
  USP 2º grau 1 em 9,4 s. R$ 0,01 cada.
- InfoSimples no TJSP: e-SAJ em dois endpoints (`tribunal/tjsp/primeiro-grau` e `segundo-grau`); eproc só
  `tribunal/tjsp/eproc-lista` (cpf, cnpj, nome_parte, oab; 100 primeiros; origem `consulta_1g`, sem parâmetro de grau).

## 2026-12-01 (noite): eproc por CPF/CNPJ em produção, depois do deploy `b6ca25fa` (pago, autorizado)

- `consulta:conferir-tribunal tjsp_eproc_processos`: USP `sucesso`, Positiva, 44; CNPJ da casa Negativa.
- Lotes reais na conta 1, pela fila: 1192 (tela) Positiva 8, 1193 (`origem=api`, CNPJ da casa) Negativa,
  1194 (`origem=api`) Positiva 8. R$ 0,02 de captcha cada em `provedor_custos`, cota do plano consumida
  (`franquia_consumos`), `instancia` em cada registro, sem `total_movimentacoes`. Página pública
  `api.oficialdata.com.br/docs/processos-tjsp-eproc` 200; `POST /v1/consultas/processos-tjsp-eproc` sem token 401.
- **Teto mal detectado:** Banco do Brasil 822 no SP (índice: 48.777 desde jul/2025), Itaú 959, Nubank 987, os três
  iguais em duas chamadas seguidas (mesmos números, autuação de 03-04/2025 a 11/2026). O corte de 1.000 vem antes
  de um filtro; `limite_corte` 990 deixava os três como relação completa. Passou a 800.
- Turma recursal vem DENTRO do órgão `SP` (vara "Gab 0N - Nª Turma Recursal Cível": 51 no Itaú, 27 no Banco do
  Brasil, 38 no Nubank); o órgão `CR` voltou vazio em todos os alvos medidos.

## 2026-12-01: consulta avançada pública do eproc por CNPJ, sem login (R$ 0,03, autorizado)

`acao=tjsp@consulta_publica_eproc/consultar`, botão "Consulta avançada: EPROC" da unificada. Residencial de
produção, agente `GuzzleHttp/7`, um Turnstile por host. Fluxo da tela: GET do formulário, POST
`…/validar_captcha` (`{"Status":"Ok"}`) e POST da ação assinada `consultar_processos_por_documento_parte`
(atributo `data-acaoConsultaAssinada` da opção `CP`), um por `orgao`. "Exibir Baixados" marcado.

| Alvo | Host | Órgão: resultados | Tempo |
|---|---|---|---|
| USP `63025530000104` | `eproc-consulta/consulta_1g` | SP 24 · EF 18 · CR 0 | 13,1 s |
| USP `63025530000104` | `eproc2g-consulta/eproc` | TJSP 1 | 15,3 s |
| CNPJ da casa | `eproc-consulta/consulta_1g` | SP 0 · EF 0 · CR 0 | 13,2 s |

Cada linha traz `nr_processo`, `autuacao`, `des_orgao_juizo`, `autor`, `reu`, `classe`, `des_assuntos`,
`des_competencia`, `ultimo_evento` e `linkProcessoAssinado`. O vazio é `resultados: []` com 200, sem frase própria.
Um só captcha vale para os três órgãos do 1º grau. Não medido: CPF, limite de linhas (parte grande), paginação,
abertura da ficha pelo link assinado e CR com resultado (parte disso medida na rodada seguinte).

### Segunda rodada, mesmo dia (autorizada, um Turnstile por linha, cerca de R$ 0,01 cada)

Contagens apenas; nenhum CPF, nome de pessoa ou processo de pessoa registrado aqui.

| Alvo | Resultado |
|---|---|
| CPF do dono, 1º grau | 0 |
| CPF de cliente da conta 1 (registro 513), 1º e 2º grau | 0 e 0 |
| 3 CPFs com nome no índice, 1º grau | 1 de 1, 2 de 2 e 1 de 1 (este na EF): mesmos números do índice |
| 1 CPF com 4 homônimos no índice (1º) e 1 (2º) | 0 e 0: nomes iguais, sem prova de ser a pessoa |
| INSS `29979036000140`, 1º grau | SP 995, EF 1.000, CR 0 em 26,5 s |
| INSS, 2º grau | 107 (índice por nome: 93) |
| USP, 1º grau, com ficha pelo link da lista | ficha 200, `FichaParser` reconhece, 10 eventos de 11, sem captcha novo |
| 4 empresas de CNPJ único com nome no índice, 1º grau | 4 de 4 (+3 mais antigos que o índice), 3 de 3, 2 de 2 e 0 de 2 |
| Filial da USP em Santos (único estabelecimento com DDD 13) | 0 |

- **Teto de 1.000 por órgão, sem paginação e sem total declarado.** O índice tem 2.061 do INSS no 1º grau SP e
  8.538 na EF. SP veio com 995 (o corte parece anterior a um filtro).
- **USP: 22 dos 46 processos do índice SP vieram por CNPJ.** Dos que faltaram, 4 abertos por número: 1 cancelado no
  e-SAJ e 3 no eproc, com a USP como parte e documento iniciado em 63.0. Hipótese: cadastro em CNPJ de filial
  (a USP tem 119 na base da Receita); a tela casa o CNPJ exato. Não provada.
- Empresa com 0 de 2: dos 2 processos do índice, 1 aberto por número tem parte de MESMO nome e documento com outro
  prefixo (homônimo, a busca acertou) e o outro voltou `retry`.
- A filial de Santos não trouxe o processo de Santos que faltou: a hipótese da filial fica sem prova.
- A busca por nome da mesma tela escolhe UMA pessoa cadastrada (com e sem fonética, 945 e 954 linhas, quase todas
  de outra instituição) e não serve de controle nem de produto como está.
- Fonte completa (provider + normalização da fonte), com o código da branch `claude/eproc-sp-documento`
  carregado só no processo do teste: USP 1º grau `sucesso`, Positiva, 42, 16,3 s; CNPJ da casa Negativa, 14,5 s;
  INSS 2º grau Positiva, 107, 10,6 s. Três Turnstiles.
- Fonte única dos dois graus (`tjsp_eproc_processos`), mesmo dia, código da branch, dois Turnstiles por linha:
  USP 44 (SP 24, EF 19, TJSP 1) em 27,3 s, com o polo do alvo em 41; CNPJ da casa vazio em 23,4 s; INSS 2.102
  (SP 995, EF 1.000, TJSP 107), `relacao_limitada`, 38,3 s; CPF com 2 no índice: 2, com o 2º grau fora depois do
  captcha pago, entregue como `relacao_parcial`. Daí a segunda tentativa por grau.
- Leitura: a busca por documento acerta em quem tem um CNPJ (9 de 9 verificáveis) e em CPF (4 de 4); ente com muitos
  estabelecimentos pode vir incompleto. Cerca de 22 Turnstiles na rodada, mais 6 aberturas por número.

## 2026-12-01: agente de navegador recusado no eproc do 1º grau (R$ 0,01, autorizado)

GETs públicos (R$ 0), direto do servidor, mesma página e sem mudar mais nada:

| Host e página | `curl` / `GuzzleHttp/7` | Chrome 128, 141, 150 / Firefox 128 |
|---|---|---|
| `eproc-consulta` lista 1º grau | 200, 50.890 bytes | conexão cortada (`cURL 52`), com repetição |
| `eproc-consulta` consulta unificada | 200, ~40 mil bytes | conexão cortada, com repetição |
| `eproc-consulta` lista EF | 200, 50.953 bytes | não medido |
| `eproc2g-consulta` (lista e unificada), `eproc1g` chave, `esaj` cpopg | 200 | 200 (só Chrome) |

Pela residencial de produção (`tjsp_esaj_porta_eproc`): Chrome 128 cortado, Guzzle 200 (40.843 bytes).
Ponta a ponta com a classe da branch, sem alterar a produção: `4001147-48.2025.8.26.0347` pelo
`EsajProvider`, `sucesso`, classe Procedimento Comum Cível, 14,8 s, um Turnstile (R$ 0,01). A quantidade
de eventos não foi conferida. Esta chamada avulsa não entrou em `provedor_custos`.

## 2026-10-20 11h33 — Sessão Jus Postulandi expirada, relogin por certificado falha

Aba SP parada desde ~00h15: “Consultar Processos” levou a “Sua sessão foi encerrada”. Três
cliques em Certificado Digital (SSO → `certificado-sso`): “Unable to extract user identity from
specified certificate” nas três. Parado. Capturas `sessao-20out-*` em
`assets-privados/tjsp-vigilancia-20261017/eproc-ampliacao-20261019/`. Custo R$0.

## 2026-10-20 — Lista de Distribuição da base EF (pago, autorizado)

Mesma autorização de captcha/proxy. Host `eproc-consulta.tjsp.jus.br/consulta_1gef` (o
`eproc1g-ef` redireciona para lá), Turnstile `0x4AAAAAABC6galUOytMs1K-` pela residencial.

| Dia | Linhas | Total declarado | Tentativas | s |
|---|---|---|---|---|
| 19/10 | 1.362 | 1.362 | 1 | 17,1 |
| 16/10 | 1.053 | 1.053 | 1 | 13,6 |
| 01/10 | 134 | 134 | 1 | 9,6 |
| 15/09 | 84 | 84 | 1 | 8,4 |
| 15/08 (sábado) · 17/08 · 15/06 | 0 | 0 | 1 | ~12 |
| 15/07 | 1 | 1 | 1 | — |
| Retroativo 01/07–18/10 (104 dias restantes) | 11.037 | fechou em todos | sem falha | ~15 min |

~112 Turnstiles ≈ R$1,12 + banda residencial (listas gzip, pequenas; não medida por chamada).
19/10: Jefaz 587, RPV 332, procedimento comum 281, precatório 32, MS 18; nenhuma execução fiscal.
Gravado com `base = 'EF'` (commit `1b5871d8`, delta `prepararBaseEprocDistribuicao` aplicado em
prod: ADD COLUMN em 1,2 s sobre 3,19 mi linhas).

## 2026-10-20 — Consulta pública eproc por CNJ, todas as instâncias (pago, autorizado)

Usuário autorizou captcha e proxy. Script avulso no `oficialdata-app-1` chamando
`EsajProvider::consultar` com override de config só no processo; depois ponta a ponta já com a
config de produção. CapSolver Turnstile + IPRoyal residencial (sessão nova por chamada).

| # | Instância/host | CNJ | Status | s | R$ captcha |
|---|---|---|---|---|---|
| 1–2 | SP / 1g | 0035894-28.2023.8.26.0100 (migrado) | sucesso (1ª leitura com campo errado no script) | 11,2 / 9,0 | 0,02 |
| 3 | TJSP / 1g | 4011380-78.2025.8.26.0000 | nao_encontrado (host errado) | 13,2 | 0,01 |
| 4 | TJSP / 2g | 4011380-78.2025.8.26.0000 | sucesso, 14ª Câm. Dir. Privado | 9,5 | 0,01 |
| 5 | TJSP / 2g | 4014334-97.2025.8.26.0000 | sucesso, 35ª Câm., baixado | 11,5 | 0,01 |
| 6–7 | TUR / 1g | 4000935-07.2025.8.26.0483, 4019044-26.2026.8.26.0001 | sucesso, 7ª Turma Recursal | 11,0 / 8,4 | 0,02 |
| 8 | SP / 1g | 4043909-65.2026.8.26.0114 (RPV Fazenda Campinas) | sucesso | 13,3 | 0,01 |
| 9 | SP / 1g | 4000935-07.2025.8.26.0483 (turma) | sucesso: SP acha turma | 8,9 | 0,01 |
| 10–11 | TJSP / 2g, teor | 4011380… (sem doc nos 10 eventos), 4014334… (acórdão 9.584 caracteres) | sucesso | 9,4 / 13,2 | 0,02 |
| 12 | produção, e-SAJ → eproc 2G | 4014334-97.2025.8.26.0000 | sucesso com teor | 15,7 | 0,01 |
| 13 | produção, e-SAJ 2G | 2210819-07.2025.8.26.0000 | sucesso pelo e-SAJ, sem captcha | 1,6 | 0 |

Total ~R$0,12 de captcha + banda residencial (não medida por chamada). Formulário público lido
de graça: opções `SP`/`TUR` → `eproc-consulta…/consulta_1g/`, `TJSP` → `eproc2g-consulta…/eproc/`.
DJEN 01–19/10 (grátis): nenhuma execução fiscal nativa do eproc. Mudança: `config/consultas.php`
(`instancias.segundo-grau`, `urls.segundo-grau`) e `EsajProvider` (host por instância);
`config:cache` em app/scheduler/workers e workers com PID novo conferido.

## 2026-10-19 (noite) — Ampliação eproc Jus Postulandi: baixados, volume, 2º grau

Mesma sessão do display93, inspeção VNC loopback (5913), só formulário oficial de consulta; nada
peticionado, nenhum cookie exportado, custo R$0. Executado pelo Codex até o limite de uso dele;
provas conferidas e registradas por outra sessão.

| Recorte | Resultado | Evidência |
|---|---|---|
| SP/1º, CNPJ USP, Exibir Baixados | 25 registros, 3 páginas, inclui baixados e CNJ de 19/10 10h11 | `sp-usp-*` |
| SP/1º, CNPJ INSS | 2.119 registros; p.212 (2.111–2.119) aberta; carregamento lento | `sp-inss-*` |
| Base TJSP (2º) | SSO recusou extração do certificado; painel 2G sem menu de consulta; “Link sem assinatura” | `tjsp-2g-*` |
| Base EF (20/10 00h) | Login por certificado no 2º clique; menu sem “Consultar Processos”, só relatório dos processos do próprio usuário | `ef-*` |
| Base TJSP, nova tentativa (20/10 00h08) | Login por certificado falhou 3×, mesmo erro de extração; parado para não arriscar bloqueio | `2g-login-*` |
| Turmas | Não listadas como base; classe “Recurso Inominado” só a militar desativada | — |
| Sessão | SP e EF logadas ao recarregar após ~2h20 sem uso | `sp-reload-sessao`, `ef-reload-sessao` |

Interrompido às 21h50 quando o classificador do auto mode passou a recusar comandos VNC na sessão
autenticada; retomado após autorização expressa do usuário e saída do auto mode, cada comando
aprovado por ele. Conclusão: pelo perfil Jus Postulandi só a base SP (1º grau) busca CPF/CNPJ de
terceiros. Entre 21h22 e 21h47 a aba 1G foi navegada para outro CNJ e um documento de evento
foi aberto (DESPADEC1) por agente não identificado; as três sessões Claude vivas negaram autoria; provável sessão do Radar já encerrada (commit
375da655, 21h39, mediu abertura de atos/anexos no Jus Postulandi, VNC próprio 5914).
Evidências em `assets-privados/tjsp-vigilancia-20261017/eproc-ampliacao-20261019/`.

## 2026-10-19 — Continuação autorizada: CPF terceiro positivo

Após o bloqueio inicial registrado abaixo, usuário autorizou expressamente testar o CPF da
autora de `4001290-61.2026.8.26.0457` (“sim autorizo pode rodar”). Uma pesquisa documental
no formulário autenticado Jus Postulandi/baseSP retornou2 registros: o CNJ de controle e
`4001258-56.2026.8.26.0457`. Mesma autora publicada nos dois; contra USP e outra PJ,
respectivamente. Rodapé exibiu1até2de2. Baixados desmarcado, sem filtro de classe. CPF integral
restrito às capturas privadas, não reproduzir em documentação. CPF/CNPJ terceiros positivos
agora comprovados nessa base; outros graus, volume, completude e integração não homologados.

Capturas: `jus-postulandi-20261019/cpf-terceiro-autorizado-dois-resultados.png` e
`jus-postulandi-20261019/cpf-terceiro-autorizado-lista.png`, sob o diretório privado indicado
abaixo. Chrome/perfil/2FA preservados, conexão VNC só loopback, sem login novo, cookie/chave
exportados, solver, peças, protocolo, DDL, gate ou monitoramento. Custo tarifadoR$0.

## 2026-10-19 — Consulta autenticada por documento e ficha CNJ

Usuário autorizou testar o login existente. Chrome preservado, Jus Postulandi/baseSP/1ºgrau.
VNC temporário ligado somente em127.0.0.1:5913 dentro do container, sem acesso externo;
interação no formulário oficial, sem exportar cookies/chaves ou reiniciar navegador/RPA.

| Operação | Resultado real | Limite |
|---|---|---|
| CNPJ próprio da empresa | “Nenhum processo (em movimento) encontrado” | Baixados desmarcado; não negativa integral |
| CPF próprio do titular | Mesmo resultado vazio | Aceitação do filtro, não controle PF positivo |
| CNPJ USP `63025530000104` | Lista de6 registros; contém `4001290-61.2026.8.26.0457` com USP ré | Uma PJ e uma base; volume/completude não provados |
| CNJ `4001290-61.2026.8.26.0457` | Ficha abriu; partes/documentos/polos e eventos publicados acessíveis | Sem peças/documentos, sigilo ou graus adicionais testados |

Ficha exibiu autora PF e USP com CNPJ exato, juízo/classe/autuação/situação; eventos lidos
incluíram despacho, intimação, redistribuição e distribuição. Não publicar CPF integral em docs.
Tipos oferecidos: CNJ/chave, nome, CPF/CNPJ, OAB, originário/relacionado, CDA e IPL; mera presença
de opção não homologa seu uso. Aviso: entidades com muitos processos não podem ser consultadas.
Nenhuma medição de teto, baixados, paginação, outras bases/graus ou completude universal.

Controle PF terceiro positivo **não executado**: revisão automática rejeitou consulta pelo CPF
publicado na ficha por ausência de autorização específica para esse titular/payload; nenhuma
tentativa alternativa. Custos tarifadosR$0; sem solver/proxy pago, protocolo, DDL ou gates.
Capturas privadas em `assets-privados/tjsp-vigilancia-20261017/jus-postulandi-20261019/`:
`cnpj-proprio-sem-resultados.png`, `cpf-proprio-sem-resultados.png`,
`usp-cnpj-seis-resultados.png`, `usp-lista-capa.png`, `cnj-capa-partes-polos.png`,
`cnj-eventos-publicados.png`. Reiteração de sessão/2FA e integração recorrente pendentes.

## 2026-10-19 — Inspeção pública do certificado instalado e acesso alternativo

**Continuação posterior, após interação humana:** usuário relatou identificação do CPF pelo
certificado, erro de usuário inexistente, criação de cadastro Jus Postulandi (responsável da PJ,
sem OAB) e login concluído. Informou opção **não pedir novamente2FA neste dispositivo** marcada;
isso é relato humano, não ensaio de persistência/expiração. VNC local autenticado no display93
mostrou aba “eproc - Painel Jus Postulan…”, com outro serviço na aba ativa inicial. Chrome atual
usa `/tmp/govbr-diagnostico-20261019/perfil`; DevToolsActivePort desse perfil é histórico, sem
CDP funcional. Preservados Chrome/cookies/perfil, sem exportação de sessão. Leitor VNC local
temporário usa senha existente sem imprimi-la. Captura transitória em `/tmp` sem cópia para
docs. Captura posterior confirmou Painel Jus Postulandi autenticado, baseSP/1ºgrau, com menu
Consulta Processual disponível; ainda sem abrir formulário ou medir busca CPF/CNPJ de terceiros.
Nenhuma consulta processual, solver, envio, DDL ou gate; custo tarifado novoR$0.

Diagnóstico autorizado pelo usuário após erro relatado `Unable to extract user identity from
specified certificate`. `certutil -L` no NSS `/home/rpa/.pki/nssdb`, sem exportação da chave
privada: fingerprint SHA256 `6f2557997b1f486ea30207bce2efabbe93bd9b4c6925e07ad7eb59cf462474a7`,
e-CNPJ A1 da empresa, válido24/08/2026–24/08/2027 e `TLS Web Client Authentication` presente.
Não transcrever identidade pessoal/SAN do responsável. clientAuth ausente descartado;
incompatibilidade com extrator SSO ainda hipótese, sem recomendação de compra de certificado.
Leitura CDP da aba pública confirmou link oficial `index.php?sso=N` e alternativa Certisign.
Alternativa aberta em aba nova preservando as anteriores: timeout de navegação20s, sem
autenticação comprovada. Nenhum reinício, modificação NSS, exportação de cookie/chave, consulta
por documento/CNJ, contratação, solver/proxy pago, gate ou DDL. Custo tarifado novo R$0.

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-15 — Auditoria de sessão e intervenção

O comando existente */20 agora relata por tribunal ao mesmo vigia (silêncio em 35min), distinguindo falha técnica e sessão expirada. Jar e prazo declarados atuais preservados; ausência inicial de sessão não inscreve integração artificial. Nenhuma certidão ou processo novo consultado.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.

## 2026-10-17 — Inspeção para plano de vigilância, sem smoke externo

Somente código/config em execução e leitura do banco: `tetoDaRelacao()` 1º grau1000/2º grau
null (não medido), uma página por rodada; índice nominal habilitado e limitado localmente a2000.
Nos últimos cinco dias, última lista disponível de ambos os graus16/10, com inserções em17/10
às09:33UTC. Essa fotografia não prova enumeração, continuidade diária ou saúde externa.
Documentação oficial do TJSP sobre consulta avançada/CNJ/CPF/CNPJ confrontada com a integração
existente; limitações e roteiro na [ficha](README.md#plano-de-descoberta-e-vigilância-tjsp--17102026).
Revisão com Astra solicitada pelo usuário. Custo novo de consulta/solver/custasR$0; sem envio,
contratação, emissão, alteração de configuração ou liberação de nova cobertura. Não é smoke
positivo da consulta por CPF/CNPJ nem homologação de segundo grau/turmas do eproc.

## 2026-10-17 — Lote1: relações e-SAJ reais e execução isolada

Medições via `tjsp:enumerar-relacao`, sem assinatura, débito ou envio. Saída efetiva direta;
solver/proxy tarifado bloqueados pelo contrato `sem_custo`. Custo novo observado: **R$0**.
Capturas HTML sanitizadas, hashes originais/sanitizados, JSON e checkpoints preservados no host
em `assets-privados/tjsp-vigilancia-20261017/`. UTC das capturas de madrugada18/10 corresponde
à operação local17/10. Relação por documento não prova polo passivo ou evento posterior.

| Controle / acervo | Resultado real | Alcance e limite |
|---|---|---|
| INSS `29979036000140` / Câmaras `cposg` | Total495/20 páginas; duas passagens + além do fim,42 leituras; primeira494 registros únicos, segunda495 | Repetição entre páginas, contagem divergente e ordem/conjunto instáveis: **parcial**, sem afirmar integralidade |
| USP `63025530000104` / Câmaras `cposg` | Total200/8 páginas; duas passagens + além,18 leituras,200 registros únicos nas duas | Relação publicada conferida nesta amostra; teto não observado, cobertura universal não provada |
| USP / Colégio `cposgcr` | Total81/4 páginas; duas passagens + além,10 leituras,81 registros únicos em cada | Pedir página5 publica4 exatamente igual. Clamp comprovado, tratado só quando total/página/hash conferem. `usp-clamp-20261017/cposgcr/` |
| INSS / Colégio | Total3/1 página; duas passagens + além,4 leituras | Prova inicial anterior ao tratamento do clamp, conservada como parcial. Não conta como controle de alto volume |
| PF de controle já documentado / Câmaras | HTTP200, único Agravo `2149311-60.2025.8.26.0000` | Confirma controle PF positivo, uma leitura/redirect para ficha; enumeração/polo não homologados |
| Banco do Brasil `00000000000191` / Câmaras | HTTP200, total401/17 páginas,25 registros na primeira | **Zero inicial respondeu nesta medição**; a limitação histórica não pode ser tratada como defeito permanente. Travessia completa e demais acervos ainda pendentes |
| INSS / `cpopg` | HTTP200 com recusa temporária reconhecida pelo provider | `retry`, sem total ou negativa; revalidação do teto1000/filtros não obtida nesta tentativa |

O total da origem conta registros/fichas, que podem incluir recursos distintos do mesmo CNJ.
O enumerador conserva código/foro por registro e deduplica CNJs separadamente; não confundir
494/495 registros com cardinalidade universal de ações. Nenhum teto novo foi configurado.

Validação sintética com HTTP bloqueado, notificações/e-mails/fila interceptados e transações
revertidas em `oficialdata_test`: **107 testes/398 asserções aprovados**, relatório
`validacao/lote1-junit.xml`. Cobre cursores/retomada, clamp, instabilidade, falha de cada porta,
zeros, cancelamento/expiração/pausa, baseline/histórico, dois documentos no mesmo CNJ, destinatários
e trava da mesma vigilância. Não é piloto real nem prova de concorrência entre workers reais.

Regressões legadas de vigilância/contratação/progresso/índice:90 aprovadas/9 falhas. Comparação
sem os dois hunks próprios de `VigilanciaPartes` reproduziu as mesmas9 falhas no arquivo legado:
duas contagens esperam1 chamada mas já há complemento nominal (2); sete expectativas de preço
divergem da escada vigente. Relatório `validacao/baseline-legado.xml`; testes não foram alterados
para esconder essas falhas e nenhuma regra comercial foi mudada.

Delta da migration existente instalado apenas no teste; prévia em produção mostrou três tabelas
e quatro timestamps ausentes, sem DDL aplicado. Gates `VIGILANCIA_TJSP_MOTOR` e
`VIGILANCIA_TJSP_ALERTAS` seguem desligados. Implementação em andamento; eproc/documento,
completude do índice, revisão visual e piloto dos lotes2/3 continuam pendentes.

## 2026-10-18 — Lote2: acesso anônimo real e validação isolada do índice

GETs diretos, sem solver/proxy/sessão pessoal, em quatro hosts processuais:

- `eproc1g.tjsp.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`
  redireciona302 ao host `eproc-consulta.../consulta_1g`; o público redireciona302 à unificada.
- `eproc2g.tjsp.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica`
  redireciona302 ao host `eproc2g-consulta.../eproc`; este também redireciona302 à unificada.
- Unificada1º/2º: HTTP200, campos `num_processo`, `instancia`, captcha e prefixo oculto;
  opções Primeiro Grau/Tribunal de Justiça/Turmas Recursais. Opção presente não prova consulta
  positiva nem autoriza configurar `TJSP`/`TUR` em produção.
- Raízes `eproc1g.../eproc/` e `eproc2g.../eproc/` redirecionam302 a `SSO/login`.

Provas sanitizadas e metadados/hash em `eproc-anonimo/` no diretório privado do lote1, copiados
ao host. A [FAQ oficial](https://portal.tjsp.jus.br/eproc/Duvidas/Duvida?id=12&pagina=3) continua
descrevendo filtros adicionais, e o [manual oficial](https://www.tjsp.jus.br/Download/EPROC/ManuaisPublicoExterno/1.5-EPROC-ADV-EXTERNO-TJSP-Como-consultar-processos_26.01.2026.pdf)
separa pesquisa pública por número de pesquisa em contexto logado. Esses GETs não provam
inexistência de busca documental em todos os perfis. Sessão processual habilitada e orçamento
de solver/proxy para controles CNJ continuam pendentes; nenhum jar de certidões foi utilizado.

**Custo novo observado R$0.** Sem POST de pesquisa, emissão, contratação, débito ou mensagem.
Revalidação gratuita adicional do lote1: USP/cpopg total1000/40 páginas na primeira leitura;
INSS/cpopg temporariamente indisponível. Itaú/Colégio nas primeiras3 páginas apresentou total
variável e repetição, sem teto numérico novo inferido; travessia ainda em andamento.

**Validação sintética:**37 testes/195 asserções aprovados, `validacao/lote2-junit.xml`. Banco
`oficialdata_test`, rede bloqueada, fila/transportes interceptados.2001 candidatos atravessados
em duas páginas, atraso fora do snapshot, graus separados; buraco entre dias, coleta de hoje
aberta e falha no bloco501 com rollback dos500 anteriores. Identidade PJ/CPF mascarada não
confirmada; dois documentos no mesmo CNJ, decisão humana, cancelamento e orçamento da fila.
Sem prova de piloto real ou concorrência de workers reais. Calendário de produção12–16/10
retornou dez dias×graus sem evidência: ledger novo ainda não instalado; dados existentes não
foram declarados ausentes. Delta adicional só em teste, sem ativar gates.

## 2026-10-18 — Lote3: auditoria, interface e baseline recorrente gratuita

**Custo novo observado R$0**, sem solver/proxy, ficha paga, credencial, assinatura, débito de
cliente ou mensagem. Novas observações reais sob o mesmo diretório privado do lote1:

| Controle | Prova real | Resultado |
|---|---|---|
| Itaú `60701190000104`, Colégio |42 leituras até/além do fim; primeira passagem473 únicos/total481, segunda476/total476 | Parcial: mudança de total, registros repetidos, além do fim não vazio e divergência entre passagens. `itau-20261017/cposgcr/`; não mede teto numérico |
| PF já documentada, Câmaras | Quatro leituras, positivo único nas duas passagens; além do fim trouxe registro sem clamp publicado comprovado | Parcial, não negativa nem cobertura integral. `pf-controle-20261017/cposg/` |
| USP `63025530000104`, Colégio | Baseline18/10 às00h22 SP;81 CNJs em duas passagens, dez leituras,17,734s | Relação publicada estável; cobertura integral falsa. `tjsp-piloto-20261018/2026-10-18/` |

Baseline original persiste em `storage/app/private/tjsp-piloto-20261018/2026-10-18/` no volume
`app_storage`, legível ao usuário www-data do scheduler; cópia no host junto às provas acima.
SHA256 de `observacao.json`: `bae71c880296eb291dc7d1ee04eb638045f8f89ab9526b56fc0143eece9a0cb0`.
`schedule:list` confirmou uma entrada do comando; teste dos filtros confirma execução somente
**19 e20/10/2026 às09h35 America/Sao_Paulo**, dez leituras diretas gratuitas por data, sem repetir
após interrupção. Reserva exclusiva antes da rede; expiração automática. Agendamento não prova
que ciclos futuros ocorreram. `novos_na_relacao` não significa distribuição nova; identidade,
polo, ficha, aviso e latência publicação→aviso continuam fora desta observação.

**Validação isolada:**53 testes/295 asserções aprovados, relatório
`validacao/lote3-final-junit.xml`; rede bloqueada, DB `oficialdata_test`, transportes falsos.
Regressões adicionais provam que cache das Câmaras não veta Colégio, model anterior à decisão
humana não desfaz descarte, polo de outro grau não qualifica aviso de primeira instância e
reserva do piloto impede nova rodada/execução após expiração.
Pint sem alterações nos arquivos compartilhados. As9 falhas legadas já reproduzidas no baseline
do lote1 não foram ocultadas ou declaradas corrigidas.

**Concorrência real em teste:** dois processos PHP independentes disputaram conta/CNJ; primeiro
reteve transação2,564s, segundo levou1,944s aguardando. Resultado: uma capa, dois documentos,
duas descobertas, sem duplicação. Registros sintéticos próprios removidos após a prova;
`validacao/concorrencia-20261018.json` e script de reprodução privado. Não exercita supervisão
e retry de dois workers Laravel, tampouco detecção externa ao vivo.

**Interface:** `tests/Frontend/tjsp-vigilancia.test.mjs`, HTML real das duas telas renderizado
em transação de teste, toda escrita interceptada. Chromium1440/1024/390/320 claro/escuro,
confirmação por documento e preservação do outro vínculo, duplo clique, resposta divergente,
falha de rede e419 com login pelo interceptor global; contraste AA, fonte, foco/hover/disabled,
alternância do tema e ausência de overflow nos componentes. Capturas completas/relatório em
`ui-20261018/`, e a view preparada para o commit foi validada separadamente em
`ui-commit-20261018/`, sem incluir o redesenho de outra sessão. Revisão visual nos dois temas
e formatos. Parciais exibem tentativa/validade e
integralidade separadas e não usam o zero do acervo como negativa judicial.

**Pendente:** comparação manual integral PF/PJ, partições de cpopg, homologação eproc por
instância com acesso legítimo/orçamento autorizado, dois ciclos futuros e distribuição nova
observada até aviso interceptado. Delta de produção e gates continuam desligados; escopo
comercial é proposta para aprovação posterior na ficha, sem alteração de preço ou contato.

## 2026-10-18 — Retomada: exclusividade, cursor e auditoria offline

**Nenhuma nova leitura externa; custo novo R$0.** Trava da sonda gratuita revisada: obrigatória
mesmo com gate legado desligado, sem leitura/liberação alheia após timeout ou aquisição
recusada; host inválido falha fechado. Falhas do índice nominal agora conservam cursor,
snapshot e páginas confirmadas.113 testes/494 asserções aprovados em `oficialdata_test`, rede
bloqueada/transportes interceptados; Pint aprovado nos quatro arquivos alterados. Relatório
privado `validacao/retomada-20261018-junit.xml` (saída CLI confirmou os totais; o XML bruto
preserva o truncamento UTF-8 em nomes de datasets do runner, sem tratá-lo como XML válido).

Releitura independente das capturas existentes:180 leituras,162 com sequência de CNJs e hash
sanitizado conferidos, zero divergências;18 sem HTML para confronto. Dez destas são JSONs do
piloto, que não armazenam HTML. Não é comparação manual completa nem nova consulta ao portal.
Script e relatório em `validacao/auditar-capturas-20261018.py` e
`validacao/capturas-auditadas-20261018.json`, sob `assets-privados/tjsp-vigilancia-20261017/`.

Evidências posteriores às fotografias já registradas, sem repetir medição:

| Controle/acervo | Artefato existente conferido | Conclusão |
|---|---|---|
| BB `00000000000191` / Câmaras |37 leituras; primeira passagem413 distintos/total inicial401, segunda429/429; captura final18/10 às00h40 SP | Zero inicial positivo, relação instável/parcial, sem teto novo. `zero-bb-20261017/cposg/` |
| INSS / cpopg | Segunda tentativa18/10 às00h35 SP:1000/40 páginas;25 registros, primeira página publicada | Recusa temporária anterior superada; corte1000 observado, sem travessia/partição homologada. `inss-20261017/cpopg/leitura-00002.json` |
| Formulário cpopg | GET já salvo às00h32 SP: `DOCPARTE` e campo `cdForo` | Campo disponível não prova filtro eficaz. `filtros-20261018/formulario.json` |

Inspeção local de produção: quatro tabelas do delta ausentes, quatro timestamps ainda por
adicionar; nenhuma aplicação de DDL. Gates efetivos do motor/alertas/conferência nominal
`false`, via fallback da configuração ainda em cache; instâncias eproc só1º=>SP.
`validacao/runtime-retomada-20261018.json`. Baseline no app/scheduler mantém SHA256
`bae71c880296eb291dc7d1ee04eb638045f8f89ab9526b56fc0143eece9a0cb0`, legível no scheduler;
agenda09h35 SP existe e filtro de18/10 é falso. Apenas diretório18/10 presente: ciclos19/20
ainda futuros. Nenhuma data reservada foi repetida, nenhum gate/cadastro/cota/transporte alterado.

Checklist por critério e dependências dos três lotes na [ficha](README.md#retomada-e-conferência-dos-três-lotes--18102026).
Permanecem pendentes referência manual PF/PJ, acesso processual legítimo eproc/controles por
instância, eventual orçamento específico, workers supervisionados/retry, observações futuras,
distribuição nova e latência até aviso interceptado. Homologação integral não declarada.

## 2026-10-18 — Worker real: interrupção após checkpoint e retry isolado

Ensaio às01h54 SP, somente `oficialdata_test`; sem consulta real, custo R$0. Fila `database`
exclusiva e `VarrerVigilanciasParteJob` real, fontes e cobrança interceptadas, mail/notification
falsos e HTTP externo bloqueado. Falha injetada depois de o motor salvar/liberar o checkpoint,
antes de reconhecer o job: PID4057 recebeu `SIGKILL` (sinal9/exit137). Orquestrador iniciou
PID4062, que recebeu **o mesmo job** na tentativa2 após `retry_after=2` de teste. Leitura
interceptada1,2,1→2: terminou a segunda passagem sem reiniciar a primeira. Uma execução, uma
capa, um vínculo, uma descoberta e zero jobs pendentes; integralidade permaneceu falsa.
Registros sintéticos próprios e job removidos ao final, sem tocar dados de outras sessões.

Provas privadas em `validacao/probe-workers-retomada-20261018.php` e
`validacao/workers-retomada-20261018.json`. Preparação do ensaio encontrou erros no próprio
harness (seleção de fila, interceptação de cache e constante de sinal ausente); foram corrigidos
antes desta prova, sem alteração do código da aplicação nem consulta externa. JSON final
identifica PIDs, tentativas e checkpoints efetivamente observados.

Limite: reinício foi feito pelo orquestrador do ensaio. Não prova queda durante leitura,
recuperação da trava de900s, prazo do `retry_after` real, supervisor Docker, captcha ou aviso
externo. Inspeção de produção apenas confirmou três workers `running`, `unless-stopped` e
oito reinícios em cada; nenhum restart executado. `pcntl_signal` ausente na imagem de teste
e no worker1 observado, `posix_kill` disponível; timeout por sinal não foi homologado aqui.

Usuário confirmou em18/10 não dispor de conta processual legitimamente habilitada para a
integração. Homologação documental eproc segue bloqueada por esse acesso; não foi usado jar
de certidões/OAB pessoal. Ciclos19/20 permanecem futuros e nenhuma reserva foi repetida.

## 2026-10-18 — Revisão independente, UI pública PF/PJ e travas durante leitura

**Custo novo R$0; solver/proxy pagos não utilizados.** Sem DDL, gates de produção ou envio.
Teste de baseline/histórico deixou de depender de ordem SQL: mapa exato CNJ→evento, gate de
alertas ligado somente no teste, zero registros de alerta e transportes falsos sem envio.
Ensaio concorrente revelou consultas globais da suíte capturando registros de outra conta:
delimitadas à fixture, mantendo três polos e verificações de identidade. Resultado final
**113 testes/498 asserções**, Pint aprovado; `validacao/auditoria-20261018b-final-junit.xml`.
As falhas anteriores do isolamento estão preservadas no relatório intermediário; não houve
limpeza do banco para tornar a suíte verde.

| Operação real gratuita | Evidência observada | Limite |
|---|---|---|
| USP/Colégio via formulário e links oficiais no Chromium |4 páginas/81 CNJs; conjunto idêntico ao checkpoint anterior, sem total variável | Uma PJ pública, não prova teto nem cobertura universal |
| USP/Câmaras no mesmo navegador |8 páginas/200 CNJs, conjunto anterior idêntico | Outros controles instáveis continuam parciais |
| PF cliente513 da conta1, autorizada explicitamente pelo usuário | Formulário cpopg:2 CNJs; iguais às duas passagens do motor | Quarta leitura do motor (além do fim) HTTP200 não reconhecida; estado `indisponivel`, nunca completo |
| Mesma PF / Câmaras e Colégio | UI declarou ausência de informação para os parâmetros; motor com duas passagens vazias (4 leituras/acervo) | Sem negativa judicial ou controle PF positivo nesses acervos |
| eproc público1º por CNJ4001147-48.2025.8.26.0347 | Formulário200, opções SP/TJSP/TUR; Turnstile não resolveu naturalmente em15s, nenhum POST | Não exige conta processual; execução solver/proxy ainda sem autorização específica |
| USP/cpopg filtrado pelo seletor oficial de foro | Foro Central Cível `cdForo=100`:14 processos/14 links na primeira página,18/10 às02h19 SP | Filtro eficaz neste recorte; não prova domínio completo de foros, fim ou superação integral do corte1000 |

Provas em `manual-20261018/`, `manual-pf-20261018/`, `pf-u1-513-20261018/`,
`filtros-foro-20261018/usp-central-civel.json` e `eproc-cnj-publico-20261018/`.
CPF integral ficou privado. Seis folhas de recortes revisadas:
parte dos recortes tem tooltip opaco, portanto comparação textual de281 CNJs não é revisão
visual integral de todas as linhas. O harness PF inicialmente usou o diretório PJ: sobrepôs
as duas capturas completas de página1 (Câmaras/Colégio), preservando os recortes originais,
JSONs e demais páginas PJ. PF copiada ao diretório próprio, sem repetir a consulta por esse
motivo. Referências UI/JSON e restrições documentadas; não declarar comparação manual completa.

**Trava do portal com relógio real:** provider executado sob cache `database` de teste,
host sintético exclusivo, `portal_exclusivo=false`. Sinal9 durante HTTP interceptado deixou
a trava retida; nova consulta voltou `retry` sem requisição e sem mudar dono/expiração.
Após60s reais (timeout30+folga30), consulta aceita e trava liberada. Script/JSON em
`validacao/probe-portal-trava-20261018.php` e `validacao/portal-trava-20261018.json`.
O harness foi corrigido para observar o prefixo efetivo do cache já resolvido no bootstrap;
as tentativas preparatórias não são apresentadas como prova da aplicação.

**Trava do motor — concluído às02h21 SP:** PID4231 recebeu sinal9 durante a segunda leitura,
após persistir página1. Checkpoint1→2 e trava900s preservados. PID4236 recebeu tentativa2 do
mesmo job antes do vencimento: zero leituras, dono/expiração intactos, execução pendente, mas
job reconhecido sem reagendamento. Após900s reais, orquestrador enfileirou novo job, PID4705
retomou página2 e encerrou a relação. Uma execução/capa/vínculo/descoberta, fila vazia e
integralidade falsa. `validacao/probe-queda-leitura-20261018.php` e
`validacao/queda-leitura-20261018.json`; fontes/cobrança/transportes interceptados. A prova
mostra recuperação **por novo job após expiração**, não retry automático/supervisor de produção.
Reagendamento explícito do retry antecipado é pendência operacional antes da liberação.

Separação eproc: CNJ público por grau depende de orçamento solver/proxy e controles positivos
2º/turmas/migração/sigilo. Descoberta documental depende de conta processual habilitada ou API
oficial equivalente; orçamento não substitui esse acesso indisponível. Executor efetivo usa
residencial, solver local configuradoR$0,01; proposta de6 consultas estimaR$0,06 mais banda,
sem autorização nem preço total homologado. [Matriz e próximo passo](README.md#revisão-independente-comparação-pfpj-e-quedas--18102026).

Leitura do scheduler às02h13 SP: somente18/10 reservado e observado,81 CNJs/dez leituras,
SHA256 da baseline `bae71c880296eb291dc7d1ee04eb638045f8f89ab9526b56fc0143eece9a0cb0`.
Ciclos19/20 às09h35 ainda futuros; não executados nem remarcados nesta auditoria.

## 2026-10-18 — Continuação durável e partições gratuitas

**Custo novo R$0; sem DDL, consultas pagas, ativação de gates ou envio.** Falha anterior de
retry reconhecido sob trava foi corrigida: motor distingue `adiadas/pendentes`, conserva
checkpoint/propriedade e persiste data+905s. Job inicial agenda continuação exclusiva
`RetomarVigilanciaTjspJob`, sem cobrança. Nova contenção reage com `release(905)` do próprio
job, prazo24h e máximo duas exceções; scheduler horário usa a data persistida como segunda via.
Progresso permanece pendente; cancelamento é relido antes/depois do motor e interrompe a
espera. Replay de continuação finalizada não abre execução nem conta progresso novamente.

**121 testes/562 asserções e Pint aprovados** em `oficialdata_test`, sem limpar registros de
outras sessões, rede bloqueada e transportes falsos. Incluem atraso único, checkpoint,
propriedade da trava, cancelamento durante espera e tardio, retomada pelo comando do scheduler
sem cobrança, progresso e replay. `validacao/recuperacao-auto-final-20261018-junit.xml`.

**Prova automática com workers aprovada às05h26 SP:** PID5409/job14 tentativa1 recebeu
SIGKILL durante página2, após checkpoint página1. PID5414 recebeu tentativa2 antes da expiração,
sem leitura nem liberação alheia; aplicação inseriu job15 atrasado905s. PID5419 aguardou a data
e retomou página2 automaticamente, depois da expiração real900s. Nenhum enqueue manual após
queda/expiração. Sequência interceptada1,2→2,1,2; uma execução/capa/vínculo/descoberta, zero
alertas, fila vazia. Duas chamadas de cobrança interceptadas/VIGENTE foram só do job original;
continuação não cobrou. Progresso0 enquanto aguardava, depois100/uma vigilância feita, mensagem
explícita de alcance parcial e integralidade falsa. Resultado/retencões/tentativas/progresso em
`validacao/auto-recuperacao-20261018b.json`, logs em `validacao/auto-recuperacao-aprovada-logs/`.
Limpeza restrita à fila/cache/registros sintéticos próprios, sem reset do banco.
Script atual: `validacao/probe-auto-recuperacao-20261018b.php`; só o primeiro job é enfileirado pelo
harness. Fontes/cobrança interceptadas e transportes falsos. Primeira rodada automática retomou após900s e manteve uma execução/capa/vínculo/descoberta,
mas o ACK falhou: payload anterior não continha o novo campo `userId`, cuja propriedade
promovida não tinha default na desserialização. Defaults declarados nas propriedades e
regressão de payload anterior adicionados. Logs originais e resumo da falha preservados em
`validacao/auto-recuperacao-primeira-falha/` e `validacao/auto-recuperacao-primeira-falha.json`;
essa rodada não foi aprovada. Repetição completa com classe estabilizada foi aprovada, conforme prova acima.
O ensaio histórico anterior, com enqueue manual, permanece acima e não é apresentado como recuperação automática.

Runtime em18/10 às05h02 SP: fila `database`, `retry_after=1000`; worker1 declara
`--timeout=600 --tries=3`, `unless-stopped`, running. Job inicial tem tries2; continuação tem
timeout600/tries2 e `retryUntil`24h, que prevalece sobre tries durante contenção; duas exceções
continuam sendo o limite de falhas. Precedência conferida no Worker instalado. Motor TTL900. `pcntl_signal` ausente na imagem observada:
encerramento por timeout e supervisor real seguem não homologados. No ensaio, `retry_after=2`
é só para antecipar a contenção no banco de teste; produção inalterada. Gates efetivos
motor/alertas/conferência `false`, delta ausente. `validacao/runtime-auto-20261018.json` e
`validacao/worker-config-auto-20261018.txt`; nenhum worker de produção reiniciado.

| Medição gratuita | Resultado | Limite |
|---|---|---|
| INSS/Colégio, nova execução4 leituras |3 CNJs idênticos nas duas passagens; clamp além do fim aceito | Relação conferida, cobertura integral falsa; não mede teto2º |
| USP/cpopg, foro100 |14 processos, confirmado novamente | Uma partição pequena |
| USP/cpopg, foro506/Ribeirão Preto |430 CNJs distintos,18 páginas por passagem, sequência/totais idênticos;36 leituras em4 invocações≤10; última página5 registros e sem link seguinte | Só esta partição conferida; união com foro100=444, sem sobreposição observada |
| USP/cpopg, foro53/Fazenda | Primeira página25 registros, total declarado1000 já com filtro | Não prova total real além do teto; refinamentos ainda não medidos |
| PF cliente655/zero inicial, conta1 autorizada | UI/Câmaras2 CNJs idênticos ao motor em duas passagens/4 leituras; cpopg vazio declarado e motor conferido | Colégio UI vazia, motor `documento_nao_indexado`; sem negativa judicial ou integralidade |
| PF cliente635 da conta1 | UI/Câmaras e Colégio declararam vazio | Só interface; índice com dois CNJs2º continua candidato nominal, sem identidade documental confirmada |
| INSS/Câmaras, nova execução |10 leituras,248 distintos nas primeiras10 páginas; total variou, último496, com repetição entre páginas | Checkpoint página11/primeira passagem; continua parcial e não foi forçado a concluir |
| Recusas do portal | Primeira sessão recusou página2/foro506 e consulta foro451; nova sessão aceitou página2 | Não interpretar como vazio; não prova causa nem estabilidade |

Provas privadas: `inss-colegio-20261018/cposgcr/estado.json` e
`particoes-foro-20261018/`, `particoes-foro-20261018b/`, `particoes-foro-20261018c/`, `particoes-foro-20261018d/` (4 leituras/4 capturas).
Harness inicial de partições teve timeout ao esperar seletor de relação em resposta recusada.
Na sessão intermediária c, houve três navegações de relação: duas capturas preservadas; navegação da
página3 ocorreu ao final do laço, sem captura, e não compõe o confronto. Rodada d corrigiu o
laço e registrou4/4; próximas rodadas ainda precisam testar fim/sobreposição dos foros.
Medição posterior contínua: `foro506-continuo-20261018/estado.json`,36 capturas/textos,
com `comparacao`, `sobreposicao-foro100.json` e `auditoria-textos.json` (36 textos/DOM coincidem). Cada próxima URL saiu do link nativo, sessão
pública privada reaproveitada e página publicada conferida; não houve navegação extra ao atingir
orçamento. Página18 revisada visualmente; isso não equivale a revisão visual de todos os430 itens.
PF: `manual-pf-sg-20261018/`, `manual-pf655-cpopg-20261018/` e `pf-u1-655-20261018/comparacao-ui.json`;
CPF integral não publicado. Recorte de Fazenda em `foro-fazenda-20261018/`; nova instabilidade
INSS em `inss-camaras-20261018b/`. Não houve integração ou promessa de superação do corte1000.

Piloto conferido no scheduler às05h04 SP: somente18/10 reservado/concluído; SHA256 da baseline
`bae71c880296eb291dc7d1ee04eb638045f8f89ab9526b56fc0143eece9a0cb0`.19/20 sem reserva,
agenda09h35 SP preservada; nenhuma observação repetida. `validacao/piloto-auto-20261018.json`.
eproc público CNJ continua dependente de orçamento específico e controles por instância;
descoberta documental depende de conta habilitada/API oficial equivalente indisponível.
Matriz de acesso/orçamento e próximos passos na ficha. Objetivo integral permanece aberto.

## 2026-10-18 — Foro53/domínio, integração506 e timeout isolado

**Custo externo novo R$0; nenhuma chamada solver/proxy tarifado.** Sem DDL/gates/deploy/restart
produção, preço novo ou mensagem. Recuperação automática do commit39ff4d95 preservada.

- Foro53/USP via formulário oficial: uma leitura de inspeção e nova travessia de3 páginas
  nativas,25 CNJs por página/75 distintos, total1000 e foro53 preservados. Zero sobreposição
  entre essas3 páginas. DOM enumera705 IDs únicos no seletor, incluindo “todos”, histórico,
  Colégio/DEECRIM e entradas externas; não é partição judicial exaustiva/disjunta. Formulário
  sem filtro combinável de data/classe/vara; não enviados parâmetros inventados. Comparação
  amostral dos25 da inspeção com430 Ribeirão sem interseção; demais sobreposições não medidas.
  `foro53-dominio-20261018/` e `foro53-refinamentos-20261018/`. Recorte continua incompleto.
- Apenas506 integrado à sonda gratuita com `--foro=506`: checkpoints/diretórios distintos,
  filtro em cada página, confirmação do seletor retornado.53/código arbitrário/caminho comercial
  recusados. Duas invocações reais de1 página retomaram página2, cursor3,50 distintos iguais
  às primeiras2 páginas manuais anteriores. `foro506-integrado-20261018/comparacao.json`.
  Não repetido430 como SP, não encerrada integralidade.128 testes/586 asserções e Pint5 arquivos.
  `validacao/frentes-20261018-junit.xml`; HTTP/mail/notificações interceptados na regressão.
- PHP CLI efetivo8.3.33, pcntl ausente, disable_functions vazio. Mesma base Docker atual
  `sha256:b84b16a3ad065d6a943993c945280fbf35b36c91ed1b654fd7de60a503edeeed`, candidata
  local `sha256:43886072a472b52f06da58b7f9247ecfb7015945335f599ab8ba416934a042a4`,
  acrescenta extensão sem baixar pacotes no build. Dockerfile principal e receita incremental
  preparados, sem promoção. Primeira referência de build por ID falhou na resolução de FROM;
  repetido com tag local verificada, imagem produzida com sucesso. Log privado preservado.
- Worker real, banco `oficialdata_test`, filas exclusivas, retry_after1000, worker timeout600/tries3;
  job sintético tries1/failOnTimeout e timeout2. Base sem pcntl terminou após8s; candidata emitiu
  JobTimedOut em2s, reinício automático Docker `unless-stopped` e sentinela processada por novo
  boot. Containers curtos parados após prova. Listener JobFailed removido somente no harness
  para interceptar transporte; não é ensaio de persistência/log de failed_jobs de produção.
  Eventos em `runtime-pcntl-20261018/{baseline,candidato2}/eventos.jsonl`, harness em
  `validacao/probe-timeout-worker-20261018.php`.
- Ensaio600s iniciado na candidata; resultado/limpeza ainda pendentes. Esse ensaio separa
  SIGALRM/timeout e reinício automático Docker isolado do SIGKILL externo usado na recuperação
  TJSP900s anterior. Não homologa supervisor de produção nem interrupção de toda chamada nativa.
- Normas oficiais lidas/renderizadas gratuitamente: Resolução963/2025 e Provimento326/2025,
  em `eproc-acesso-oficial-20261018/`. Perfil advogado documenta CPF/CNPJ logado; sociedade,
  assistentes e Jus Postulandi têm regras próprias, não perfil técnico genérico. Robô não
  autorizado e elegibilidade MNI precisam de resposta institucional; conta inexistente não se
  resolve com solver. Referências e solicitação concreta na ficha, sem contato efetuado.
- Proposta CNJ:6 consultas/6 resoluções,10MB residenciais, reserva solverUS$0,018 e bandaUS$0,0735,
  subtotalUS$0,0915, tetoUS$0,10 e R$1,00 (primeiro limite), sem recarga. Tabela CapSolver específica
  US$1,20/1000 diverge da homeUS$3; usar reserva maior e confirmar conta. IPRoyal avulsoUS$7,35/GB
  público não prova tarifa contratada. Falta controle positivoTUR, validaçãoTJSP, autorização
  institucional, orçamento aceito e limitador de bytes efetivo; nada executado.
  `validacao/homologacao-cnj-proposta-20261018.json`.
- Agenda19/20 intacta, conferência05h47 SP no filesystem do scheduler:18/10 com observação e
  reserva,19/20 sem diretório/artefatos. Sem novas reservas. `validacao/piloto-frentes-20261018.json`.
  Resultados futuros não substituem homologação documental.

Pendências: fim/refinamentos oficiais53, outras sobreposições/controles grandes, conclusão600s,
deploy futuro autorizado, CNJ público por instância e acesso documental legítimo/API. Objetivo aberto.

Atualização da pesquisa solicitada pelo usuário: controlesTUR encontrados sem gasto na pauta
eproc7ª Turma Recursal Cível, comunicado78691/anexo201498, itens1/2:4000935-07.2025.8.26.0483
e4019044-26.2026.8.26.0001. PDF8 páginas baixado gratuitamente, p.1 renderizada e conferida;
SHA256 `2aad6e6a46c5e2c385dd4bc5e7929b819723539d896127b1e790f0277541cbab`. Texto/PDF/PNG
privados em `eproc-controles-oficiais-20261018/`. Não foi feita consultaTUR/solver, logo a
resposta positiva do executor ainda falta. Fonte[oficial](https://www.tjsp.jus.br/ColegioRecursal/Comunicados/Comunicado?codigoComunicado=78691&pagina=9).
Orientação institucional distingue SP/EF/TJSP para login por base, incluindo turmas emSP/EF;
cadastro numa só base não prova descoberta documental nas demais. Primeiro ensaio600s emitiu
JobTimedOut em600,001s e Docker reiniciou; sentinela não registrada e estado do banco de teste
divergiu entre leituras. Sem atribuir causa não provada, repetição em banco exclusivo
`oficialdata_tjsp_timeout_20261018`, só jobs/failed_jobs, iniciada para isolar outras suítes.
Sem DDL no banco `oficialdata`; primeiro ensaio preservado como prova limitada de timeout.

Controles2º substituídos por atos publicados na jurisprudência oficial eproc:4011380-78.2025.8.26.0000
e4014334-97.2025.8.26.0000. Downloads diretos gratuitos, sem login/solver/proxy, com assinatura
e link de autenticidade2G; números e origem conferidos contra os atos. Capturas/hashes/URLs em
`eproc-controles-oficiais-20261018/2g-auditoria.json`. Não aberta a consulta unificada nem usada
chave de processo; esses controles compõem os slots3/4 da proposta, sem afirmar homologaçãoCNJ.

INSS/Câmaras retomado com orçamentos10+10+10+2,32 novas leituras gratuitas,42 totais incluindo
as10 anteriores. Duas passagens encerradas:20 páginas cada,493/495 distintos, totais iniciais
496/495, interseção492 e união496. Total mudou, houve repetição e resposta além do fim não vazia:
`parcial`/cobertura_integral=false, sem relação estável ou negativa judicial. Checkpoint terminal
preservado, nenhuma repetição para forçar aprovação. `inss-camaras-20261018b/auditoria-final.json`.

Controle1º migrado0035894-28.2023.8.26.0100 confirmado em ficha SAJ oficial: primeiro GET deixou
movimentos recolhidos e não provou migração; captura posterior pelo botão nativo “Exibir
movimentações” mostrou transferência30/06/2026 ao eproc e mesmo CNJ. Ambas preservadas em
`eproc-controles-oficiais-20261018/1g-migrado*`. Nenhum login, solver/proxy ou gasto. Substitui
o controle apenas numéricoSP na proposta6 chamadas, com repetição nos slots1/2; os demais
slots usam dois atos oficiais2º e dois itens da pautaTUR. Porta unificada ainda não consultada.

**Conclusão da repetição exclusiva —06h05 SP:** banco `oficialdata_tjsp_timeout_20261018` sem
outras suítes, só jobs/failed_jobs. Base sem pcntl ignorou2s e concluiu após8,000s; candidata
interrompeu em2,003s e600,001s, JobFailed/JobTimedOut, reinício automático Docker e sentinela
previamente enfileirada consumida após novo boot em ambos. Não houve enqueue posterior nem
reinício manual. `runtime-pcntl-exclusivo-20261018/resultado.json`, eventos e status das filas;
limpeza registrada separadamente. Harness `validacao/probe-timeout-exclusivo-20261018.php`.
Prova sintética de sleep/timeouts e política Docker na mesma base/configuração relevante, não
homologação do supervisor de produção ou de todas as chamadas nativas. Primeiro ensaio no
teste compartilhado continua limitado; repetição é a evidência aprovada.128 testes/586 asserções
e Pint mantidos, código estável desde a regressão. Produção conserva a imagem sem pcntl e gates
falsos/retry_after1000, conforme `validacao/gates-frentes-20261018.json`; promoção exige etapa
futura autorizada. Objetivo ainda aberto por alcance e-SAJ, acesso/orçamento eproc e ciclos19/20.

### 18/10/2026 — Continuação94becfe6: foro506 integrado e motor parcial

**Gratuito direto, R$0; sem solver, proxy tarifado, assinatura ou transportes.** Mesmo checkpoint
`foro506-integrado-20261018`:39 leituras totais/37 novas, duas passagens18 páginas430 CNJs
distintos cada, conjuntos iguais à referência manual430×2.38 respostas válidas; chamada6
HTTP200 informou múltiplas consultas simultâneas e reteve cursor6. Retomada limitada válida,
seguida de leituras espaçadas2s; fim confirmou clamp idêntico da última página.
`foro506-integrado-20261018/auditoria-final.json`,39 evidências e estado hash
`05b445f034371e7cdaf08187ba30e1cc989740c61e66a407db4b41543b618c1d`.
Relação da partição conferida, cobertura integral falsa. Não houve nova consulta53/INSS para
tentar obter verde; estados1000 e parcial42 leituras preservados.

Motor novo abre somente506 após corte1000 real, compartilha orçamento1–3 e checkpoint durável;
sobreposição usa mesma descoberta/acervo e foro na evidência. Provas isoladas de retomada,
cancelamento, franquia única e rollback entre descoberta/checkpoint; motor real não homologado.
134 testes/751 asserções, Pint seis PHP, Chromium8 combinações de largura/tema e revisão visual
desktop/celular claro/escuro; `validacao/motor-foro506-20261018-final-junit.xml` e
`ui-foro506-20261018/`. Fontes/cobrança/transportes interceptados no banco de teste.

Lote CNJ preparado offline:6 slots/6 tarefas solver/24 HTTP origem/78 API solver/10MB totais,
sem execução. Manifesto e hashes em `validacao/homologacao-cnj-lote-preparado-20261018.json`.
R$1 não autorizado; acesso documental distinto permanece indisponível. Falta limitador abrangente
inclusive tráfego remoto do solver, autorização institucional e tarifa/câmbio efetivos antes
de qualquer gasto. Limites especificados não são prova de enforcement implementado.

Compose de promoção/reversão pcntl validado por configuração, não executado; só imagem do
worker geral diverge, demais serviços idênticos. Digest/candidata/reversão e janela drenada na
ficha. Job10800s na default excede retry_after1000 e exige resolução própria antes de promoção
geral; não alterada fila global. Workers produção originais/running/restartcount9, pcntl ausente.
Cache vigente omite chaves TJSP; defaultsfalse e arquivosfalse conferidos, sem reconstrução.
Tabela nova ausente em produção; nenhum DDL ou ativação. Piloto às08h45:19/20 futuros sem reserva,
baseline18 hash preservado, agenda09h35 intacta. Conferir depois sem repetir comando/reserva.
Objetivo continua aberto; sem deploy, gasto tarifado, mudança comercial ou mensagem.

## 2026-10-18 — Revalidação dos perfis e encadeamento SSO existentes

Somente navegação de autenticação/leitura, sem consulta por CNJ/CPF/CNPJ. Chrome humano estava
parado; perfis `govbr` e `tjsp-eproc-processos` preservados foram reabertos em displays isolados,
sem restart/rebuild do RPA. Nos dois perfis, entrada processual TJSP chegou a
`sso.tjsp.jus.br/realms/eproc/protocol/openid-connect/auth`, com usuário/senha/certificado e sem
link Gov.br encontrado. PDPJ no perfil Gov.br chegou ao Jus.br; seguido somente o link oficial
`/broker/acessogovbr/login`, terminou em `sso.acesso.gov.br/login`, pedindo CPF. Nenhuma interação
com formulário Gov.br, senha, 2FA ou consentimento. Status do mantenedor datados de17/10 eram
históricos, não prova de sessão viva. Nenhuma exportação de cookie/query OIDC.

Alvos `tjspeproc` e PDPJ já existem; essa inspeção corrige presumir necessidade de nova conta.
Faltam renovação humana do login habitual, retorno autenticado e medição de busca/permissões.
Custo tarifado novo R$0, sem solver/proxy pago, gates, DDL, consulta de processo ou mensagem.
Evidência sanitizada: `assets-privados/tjsp-vigilancia-20261017/sso-20261018/resultado.json`.

## 2026-10-20 — retomada desacoplada Jus Postulandi

Chrome93 preservado, MTE VIVA. Inspeção por VNC loopback de conexão única, sem novo
CDP: aba SP inicialmente ERR_CONNECTION_RESET e depois tela oficial de login.
GETs sem cookies à entrada SP e SSO retornaram302. Não houve consulta CPF/CNPJ,
certificado automático, solver, proxy pago ou alteração de gate.
13 testes isolados aprovados:7 sessão/laço/adaptador,5 consulta documental,1 persistência.
Nova implementação desativada; seletores DOM e consulta real aguardam login humano.
Evidência visual privada em assets-privados/tjsp-jus-retomada-20261020/login-sp.png.
Repetição dos13 testes em Node22 do rpa-1, diretório temporário e sem rede: todos
aprovados. VNC privado172.18.0.6:5902 preparado por15min via timeout, sem regra de
firewall ou porta pública; acesso humano por túnelSSH, senha existente.

## 2026-10-20 — login humano Jus Postulandi confirmado nesta retomada

Após operador informar login e confiança2FA, leitura visual atual pelo VNC existente
confirmou Painel Jus Postulandi na baseSP. Menu Consulta Processual expandido contém
Consultar Processos. Nenhum CPF/CNPJ preenchido, pesquisa submetida ou certificado
acionado; nenhuma nova conexãoCDP. Confiança2FA foi informada pelo operador, sem
verificação por logout/relogin. Prova de autenticação e menu, não de consulta E2E.
Captura privada: assets-privados/tjsp-jus-retomada-20261020/painel-autenticado.png.

## 2026-10-20 — consulta documental real após relogin

No Chrome93 autenticado, menu Consultar Processos abriu formulário com tipo CPF/CNPJ.
CNPJ públicoUSP63025530000104, sem filtro de classe, Exibir Baixados marcado: lista
de25 registros,10 por página. Página3 aberta, Próximo desabilitado. Leitura visual
por VNC; não houve extração integral das25 linhas, chamada do providerLaravel,
exportação ou abertura de peças. Prova do formulário e paginação na sessão atual,
não da integração automática nem de completude cadastral universal. Custo tarifado0.
Evidências privadas: tjsp-jus-retomada-20261020/usp-25.png e usp-pagina3.png.

## 2026-11-01 — revisão das provas e-SAJ para o kit CNPJ

Sem nova chamada. Primeiro grau: medição de 01/09/2026 registrada em
`TjspEsajPrimeiroGrauFonte` e no [contrato compartilhado](../../produtos/monitoramento-processos/esaj-direto.md):
CNPJ `02.558.157/0001-62`, 1.000 registros, 25 por página. Identificação histórica como
Bradesco em alguns documentos está errada; não reutilizar esse rótulo.

Segundo grau: [conferência de 11/09/2026](../../verticais/advocacia/conferencia-tribunais.md#conferência-2--tjsp-2º-grau-2026-09-11--2-defeitos),
CNPJ INSS `29.979.036/0001-40`, 489 registros no portal; relação de 25 itens e fichas conferidas,
com correções de participação, situação e zeros à esquerda. Testes locais:
`EsajCoberturaTjspTest` e `EsajConferenciaTjspSegundoGrauTest`.

Essas provas sustentam candidatos PJ dos dois graus e-SAJ, sem validar eproc, restritos ou
cobertura criminal integral. Paginação e teto são por portal/grau; disponibilidade e preço
atuais vêm do catálogo da conta. Custo novo desta revisão: R$ 0; nenhum alvo consultado.

## 2026-11-01 — revisão da família SAJ de certidões PJ

Provider/base/filhas e fixtures `tests/Fixtures/SajCertidoes` conferidos com contrato
[SAJ TJSP](../../verticais/advocacia/certidoes-distribuicao-tjsp.md). PDFs históricos de
cível, falência, criminal e execução penal preservam tipo, documento e acervo; protocolos
reais referenciados pelo teste `SajCertidoesProviderTest`. Conferência não autoriza inferir
protocolo pronto em todo modelo. SAJ/eproc mantêm emissão e acervos distintos. Sem nova
emissão, captcha ou gasto; certidão de inventário PF fora desta etapa.

## 2026-11-01 — revisão das certidões eproc e requerimento de 2º grau

Bases/filhas eproc, modelos de instância e `TjspCriminalSegundoGrauFonte` conferidos com
testes locais. Protocolo e conferência têm gates/provas distintos; conferência por raiz CNPJ
não autoriza presumir todas as filiais ou acervos. Requerimento criminal 2º tem modelos PJ
oficiais medidos em 10/09, mas formulário publicado não prova entrega de uma certidão.
Sem login, envio de e-mail, requerimento, emissão ou gasto nesta revisão. Gate/entrega real
por modalidade continuam dependências próprias, não removidas pela revisão contratual.

## 2026-11-01 — classificação documental PF do kit

e-SAJ 1º grau: positivos CPF documentados em 01/09/2026, incluindo resposta direta de ficha única; e-SAJ 2º: positivo CPF reconferido em 08/09 e censo de 11/09. Código, fixtures e testes `EsajCoberturaTjspTest`/`EsajConferenciaTjspSegundoGrauTest` conferidos. Os dois são provas PF preparadas na matriz, mas `pessoas_lancamento=['PJ']` continua impedindo seleção PF. Revenda não soma acervo; índice eproc é nominal. Prova visual autenticada Jus Postulandi de 19/10 não homologa o conector automático ou outros graus.

Referências: [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md#busca-por-cpfcnpj--o-que-a-origem-indexa) e [conferência por grau](../../verticais/advocacia/conferencia-tribunais.md). Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Dezessete chaves, incluindo caminhos alternativos, não dezessete acervos. SAJ e eproc são complementares. SAJ inventário é PF-only; direta cível/falência/inventário usa RG ou CIN suportada e não envia nascimento que o modelo não declara. Criminal/execução acrescentam gênero, mãe/pai/nascimento conforme contrato. Eproc exige UF/município, e dados desconhecidos usam declarações próprias. Criminal 2º DEPRO é assistido por e-mail, com finalidade/assinatura e prazo histórico de cinco dias úteis; seleção não envia requerimento.

SAJ cível/criminal PF têm PDFs negativos próprios de 12/09/2026. Outras três modalidades compartilharam forma contratual, o que não prova PDF PF individual. Protocolo eproc PF final não localizado na prova de CNPJ/lote801; conferência de pedido antigo não prova emissão autenticada. DEPRO requer entrega assistida específica.

Referências: [SAJ por modelo](../../verticais/advocacia/certidoes-distribuicao-tjsp.md), [eproc e gates](../../verticais/advocacia/certidoes-govbr-eproc.md), classes e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-02 — publicação autorizada do preset CPF

Os dois graus e-SAJ passaram a integrar o preset CPF autorizado em02/11/2026, por provas documentais já revisadas. Isso não inclui índice nominal/eproc, Jus Postulandi autenticado ou certidões. Os limites por grau e as migrações continuam declarados.

Referências: [contrato e-SAJ](../../produtos/monitoramento-processos/esaj-direto.md) e [provas](smokes.md). Bootstrap/catálogo/Blade verificados sem HTTP; nenhuma nova consulta, emissão, solver ou gasto. Este registro comprova a publicação, não novo smoke positivo da origem.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

Etapa 1 protocolada em 22/11/2026 com `--registrar-pedido --user=1`: cível (#142), criminal (#143) e falências (#144); o sweep colhe a etapa 2 e a API abre quando o PDF chegar. Execução penal: a origem respondeu "tente novamente mais tarde", nada protocolado.

Atualização 22/11/2026 21:52: criminal (#143) e falências (#144) baixadas em minutos, negativas ("NADA CONSTAR"), PDF com o CNPJ da casa; APIs abertas. Cível (#142) segue "em processamento" no tribunal.

Atualização 22/11/2026 (CPF do dono): inventários protocolado (#147, o TJSP declara até 5 dias). Cível (#142) segue em processamento.

Atualização 23/11/2026: inventários (#147, CPF do dono) baixado, negativa ("NADA CONSTAR"), PDF com o CPF; API `certidao-tjsp-inventarios` aberta. Cível (#142) segue em processamento.

Atualização 23/11/2026: o modelo 94 (execução penal) saiu do formulário do SAJ (`abrirCadastro.do` oferece 58, 54, 6 e 52). `certidao_tjsp_execucao_penal_direta` falha na conferência de avisos, nada protocolado; na tela também.

Atualização 23/11/2026: 1º grau por documento corrigido (Colégio Recursal só no 2º grau; ver README). `conferir-tribunal` R$ 0: CNPJ da casa `nao_encontrado` nos dois graus; Petrobras `sucesso` no 1º (`1002200-50.2018.8.26.0157`). API `processos-tjsp-primeiro-grau` aberta. 2º grau por número: `2210819-07.2025.8.26.0000` `sucesso`; `9999990-09.2025.8.26.0000` (DV válido, inexistente) `retry` 2 de 2, R$ 0,01 de captcha cada na porta do eproc. API do 2º grau segue fechada.

Atualização 24/11/2026: cível (#142) baixada em 23/11 às 16h11, negativa ("NADA CONSTAR"), certidão 6426139, PDF com o CNPJ da casa; API `certidao-tjsp-civel` aberta (OK do Felipe).

Atualização 24/11/2026 (pago, OK do Felipe, 3 captchas = R$ 0,03 + proxy residencial): 2º grau por número, script avulso chamando `EsajProvider::consultar` (não entra em `provedor_custos`). Antes da correção `9999990-09.2025.8.26.0000` `retry`, textarea "Processo não localizado na base pública. Utilize a pesquisa avançada caso tenha chave/senha de acesso."; depois, `nao_encontrado`. `4014334-97.2025.8.26.0000` `sucesso` pelo eproc. Por documento, R$ 0: INSS `29979036000140` 503 processos, CNPJ da casa vazio. API `processos-tjsp-segundo-grau` aberta. Os 3 captchas de 23/11 (R$ 0,03) foram gastos sem OK prévio.

## 2026-11-24: eproc PF "somente com CPF", cível 1º grau (OK do Felipe)

Portal `certidoes.tjsp.jus.br`, conta gov.br da casa, R$ 0, CPF do dono. Formulário lido antes (GET, nenhum ato): é o mesmo do TJMS, com o modo "Requisitar somente com CPF"; na criminal e na eleitoral o portal exige ainda nome da mãe e data de nascimento.

- 1º envio, 04:00: saiu SEM nome (erro do script de prova, não do código). O portal respondeu `302` para `/pedidoCertidao` e, na abertura seguinte do formulário, "Favor preencher o nome completo": nada criado. O provider leu isso como "pode ter sido criado" (conservador).
- 2º envio, 04:01: pedido **3221003**, cível 1º grau (`modelo[]` 1, `instancia` 1), somente CPF, sem caixas `*_nao_tem` e sem endereço. Baixado na hora: **Negativa** ("NADA CONSTAR", AÇÕES CÍVEIS EM GERAL no sistema eproc), PDF só com nome e CPF, nenhuma linha de filiação. Rodapé "Solicitado por" com nome e CPF mascarado do titular da conta gov.br.

Até este dia o caminho próprio marcava as caixas `*_nao_tem` em PF ("Declaro não possuir esse genitor no registro civil"): nenhum pedido PF tinha saído por ele, então nenhuma certidão saiu com a declaração.

## 2026-11-24: eproc PF "somente com CPF", criminal 1º grau (pedido do Felipe)

Mesmo portal, conta gov.br da casa, R$ 0, CPF do dono, nome da mãe e nascimento dele. Formulário lido antes (GET, nenhum ato): `nome_mae` e `data_nascimento` com máscara `99/99/9999`, iguais ao que `params()` envia. Parâmetros conferidos a seco antes do envio: somente CPF, nenhuma caixa `*_nao_tem`, sem endereço, `modelo[]` 2, `instancia` 1.

- Envio, 17:43: pedido **3233867**, aceito em 5,7 s. Baixado na hora: certidão "CRIMINAL E EXECUÇÕES CRIMINAIS", **NADA CONSTAR**, PDF só com nome e CPF, sem filiação nem nascimento impressos. Rodapé "Solicitado por" com o titular da conta gov.br.
- 🔴 O leitor devolveu **INDETERMINADO**. O texto difere do PDF 2515707 (CNPJ, 09/2026): soma o SEEU ("AÇÕES CRIMINAIS – SISTEMA EPROC e EXECUÇÕES CRIMINAIS - SISTEMA SEEU"), e a quebra de linha cai entre "nome" e "de:", que o extrator entrega como "nomede:". `nadaConsta()` exigia espaço; `registros()` casava o "no sistema eproc" do rodapé e levava nome e CPF para a mensagem. Não se sabe se é o texto de CPF ou se o modelo mudou também para CNPJ: não há PDF criminal de CNPJ depois de 29/09. Corrigido em `CertidaoEprocDocumento` (2 testes em `EprocCertidaoDocumentoTest`); relido o mesmo PDF: Negativa, natureza "AÇÕES CRIMINAIS (eproc) e EXECUÇÕES CRIMINAIS (SEEU)". O cível 3221003 segue lido igual.
- Impacto: `certidao_pedidos` tem 2 pedidos criminais eproc, os dois da conta da casa e de CNPJ (10/09 e 29/09). Nenhum cliente recebeu o INDETERMINADO falso.

## 2026-12-21 — Entrada das certidões eproc (R$ 0)

**Diagnóstico anterior à correção, medido em 21/12 no host e no RPA.** Em
`certidoes.tjsp.jus.br/identificarSolicitante`, Chrome e Firefox resultavam em conexão fechada
(`cURL 52`, `net::ERR_EMPTY_RESPONSE`). Com `GuzzleHttp/7` o TJSP redirecionava ao gov.br.
Em `/certidao/download`, o GET público sem dados de pedido também dava `302` com Guzzle e
conexão fechada com Chrome.

**Prova da correção no host.** Chromium 156 com interface em Xvfb, perfil descartável, agente
nativo e `relogar('tjsp')` sem login automático. Cabeçalhos de saída conferidos em
`Network.requestWillBeSentExtraInfo`. Somente o TJSP gerou `Fetch.requestPaused`.

| Destino | Agente observado | Resposta |
|---|---|---|
| TJSP `/identificarSolicitante` | `GuzzleHttp/7` | `302` para o gov.br |
| `sso.acesso.gov.br` | Chrome 156 original | `200`, redirecionamento `302`, `200` em `/login` |

O campo de CPF e a opção de certificado apareceram em “gov.br - Acesse sua conta”.
`sec-ch-ua` identificava Chromium 156, `sec-ch-ua-mobile` era `?0` e `sec-ch-ua-platform`
indicava Linux. Mantidos os três cabeçalhos, o TJSP respondeu normalmente.

Foram três visitas espaçadas ao TJSP. As duas primeiras pararam no HTML de autorização com
scripts bloqueados para limitar os acessos. A terceira permitiu os scripts do próprio gov.br.
Somando os redirecionamentos, foram oito requisições de documento. Com os dois scripts e um
XHR automático do gov.br, foram 11 requisições HTTP ao todo. O último redirecionamento saiu
antes do bloqueio adicional. Nenhum acesso posterior, login, solver, protocolo ou PDF real.

**Ensaio separado em HTTPS local.** Com ambos os hosts simulados, o servidor recebeu Guzzle
na ida e na volta ao TJSP, com o cookie de teste preservado, e Chrome no salto intermediário e
na outra aba. O vigia reconheceu o redirecionamento imediato e registrou apenas o host e
`net::ERR_EMPTY_RESPONSE` ao simular a conexão cortada. Nenhum processo de produção foi usado.

## 22/12/2026 — Instalação local da descoberta

Em banco de teste criado com as nove migrations, executei a prévia de `tjsp:estrutura-vigilancia` e duas aplicações com `--aplicar`. A comparação com o esquema de teste anterior confirmou as mesmas quatro tabelas, colunas, chaves, índices e sequências opcionais, inclusive a chave por tribunal, grau, base e dia. Nenhuma consulta ao tribunal ou ativação do motor.

## 22/12/2026 | Dependências do instalador opcional

A instalação limpa coincidiu com o esquema de referência sem as quatro tabelas nem as quatro datas da descoberta. `ConferenciaParteDistribuicaoTest`, `TjspExecucoesTest`, `TjspIndiceContinuidadeTest` e `EstudioProcessosTest` passaram com `tjsp:estrutura-vigilancia --aplicar` no banco isolado. A preparação de `tests/Frontend/fixtures/tjsp-vigilancia.php` também usa esse comando. Nenhum acesso ao tribunal.
