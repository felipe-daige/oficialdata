---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [tjto, certidoes, spec, integracao]
---

# TJTO — especificação de implementação das certidões

[Memória do tribunal](README.md) · [Fontes atuais](fontes.md)

## Objetivo e autorização

Entregar as certidões judiciais do TJTO no catálogo do OficialData, com documento oficial,
abrangência explícita, cobrança correta e acompanhamento quando a emissão não for imediata.
O usuário pediu esta especificação para executar em uma sessão nova após limpar o contexto.
Este arquivo é o plano executável; sua criação não homologa nem ativa qualquer fonte.

A próxima sessão deve medir primeiro, implementar, testar, habilitar por ambiente e fazer
smoke de produção das modalidades comprovadas. Não parar apenas no plano. Se algum fluxo
exigir intervenção humana, registrar o ponto exato e continuar os trabalhos independentes.
Não assumir autorização de custas sem valor conhecido: preparar pedido/orçamento concreto
antes de solicitar autorização de pagamento. Nenhuma chamada paga de descoberta.

## Escopo e ordem

1. Cível, criminal e falência, medindo 1º e 2º graus e PF/PJ conforme o formulário permitir.
2. Execuções fiscais, geral e tutela/curatela, com a mesma matriz de medição.
3. Completar o fluxo de requerimento manual para os tipos anteriores: protocolo,
   acompanhamento, eventual guia e obtenção do PDF. Investigar este fluxo desde a Fase 1;
   não declarar a entrega completa enquanto ele estiver sem tratamento.

Não presumir 24 combinações disponíveis: grau × tipo × PF/PJ é uma matriz a provar.
Não inventar recuperação judicial como modalidade separada sem verificar o formulário/PDF.
Certidão narrativa por processo e militância ficam fora desta entrega inicial. Também ficam
fora Sefaz-TO e prefeituras: são projetos de outros órgãos, com diretórios próprios.
Conectores processuais diretos de SEEU e SICAP permanecem pendentes; não reabrir essa frente.
Consultar esses acervos por uma certidão oficial não equivale a entregar busca ou monitoramento.

## Leitura obrigatória e realidade local

Começar por `docs/README.md`, `docs/provedores/README.md` e instruções locais AGENTS/CLAUDE.
Depois ler, verificando frontmatter e existência dos artefatos citados:

- [TJTO eproc](eproc.md) e [smokes](eproc-smokes.md): sessão e atendente já existentes.
- [TJTO SPROC](sproc.md): histórico cível PJ já entregue.
- [Manual de advocacia](../../verticais/advocacia/README.md),
  [certidões](../../verticais/advocacia/certidoes.md) e
  [fontes](../../verticais/advocacia/fontes.md): integração comercial e duas etapas.
- [Camada de consultas](../../plataforma/camada-consultas/README.md) e
  [contrato comercial de RPA](../../plataforma/rpa/contrato-fonte-comercial.md).

Em 07/10, há classes `TjtoEprocPrimeiroGrauFonte`, `TjtoEprocSegundoGrauFonte` e
`TjtoSprocHistoricoFonte` em `app/Services/Consultas/Fontes/Advocacia/`. Não foi identificada
fonte de certidão TJTO nessa leitura. Conferir novamente antes de construir.
O catálogo documental InfoSimples lista `tribunal/tjto/cert-judicial`; isso não comprova
contrato, modalidades, preço vigente ou integração. Priorizar origem própria, sem fallback pago implícito.

Artefatos existentes a inspecionar, sem copiar contratos de outros tribunais às cegas:

- `app/Console/Commands/VerificarCertidaoPedidos.php`.
- `app/Jobs/VerificarCertidaoPedidoJob.php`.
- `tests/Unit/Advocacia/EprocCertidaoDiretaFonteTest.php`.
- `tests/Unit/Advocacia/TjspPedidoCertidaoFonteTest.php`.
- `tests/Unit/Advocacia/EprocTjtoTest.php` e `tests/Unit/Advocacia/TjtoSprocTest.php`.
- `tests/phpunit-eproc.xml`.

## Evidência pública disponível — não é smoke de emissão

Página oficial consultada em 07/10/2026:
[Certidões do TJTO](https://www.tjto.jus.br/servicos/certidoes).
A [apresentação do sistema](https://www.tjto.jus.br/comunicacao/noticias/novo-programa-para-emissao-de-certidao-entra-no-ar-nesta-segunda-feira-25-3-no-site-do-tjto)
anuncia cível, criminal, falência, execuções fiscais, tutela/curatela e geral, nos dois graus.
Revalidar os formulários e regras na execução; nenhuma emissão foi feita para escrever a spec.

Segundo a página de certidões:

- Emissão automática pesquisa apenas eproc. Processos no polo passivo ou homônimos podem
  encaminhar ao requerimento manual, acessado com gov.br.
- Emissão manual pesquisa eproc, SPROC e SEEU; SICAP integra a pesquisa de 2º grau.
- 1º grau abrange todas as comarcas; 2º grau, os órgãos julgadores do tribunal.
- Certidões manuais são disponibilizadas no sistema e encaminhadas ao e-mail informado.
- Há gratuidade condicionada para PF em defesa de direitos/situações pessoais; terceiros,
  pessoas jurídicas e advogado sem procuração podem gerar custas. Não anunciar tudo gratuito.
- Autenticidade pode ser aferida por 60 dias. Isso NÃO define automaticamente validade jurídica
  ou prazo de atualização comercial do documento; conferir o PDF e a política do produto.

## Fase 1 — medir antes de código

- [ ] Abrir os links oficiais, localizar os formulários reais e registrar endpoints, métodos,
  parâmetros exatos, graus, tipos, documentos aceitos e dependências de autenticação/CAPTCHA.
- [ ] Preencher matriz tipo/grau/PF-PJ: disponível, emissão automática, requerimento manual,
  custo oficial, documentos adicionais, prazo informado, PDF e verificador. Usar “não medido”
  quando faltar evidência; separar recusa, não aplicável e indisponibilidade temporária.
- [ ] Medir casos reais autorizados: negativa automática, encaminhamento manual e obtenção do
  documento manual quando possível. Não inventar positivo nem usar terceiros aleatórios para
  forçar resultados. Caso não obtido deve permanecer lacuna explícita e modalidade fechada
  quando impedir segurança operacional.
- [ ] Distinguir login da consulta processual e login do emissor de certidões. Reutilização da
  sessão gov.br é hipótese a verificar, não garantia de que o mesmo cookie/host funciona.
- [ ] Medir expiração/reentrada, keep-alive e concorrência com consultas processuais; registrar
  horários absolutos e janela observada, sem extrapolar a duração total.
- [ ] Registrar protocolos, estados, custo, prazo e identidade do solicitante exigida pelo portal.
  Não declarar procuração, representação ou finalidade inexistente.
- [ ] Capturar respostas/PDFs reais em armazenamento privado; preparar fixtures sanitizadas,
  preservando os campos que sustentam o parser. Nunca versionar cookies, senhas ou tokens.
- [ ] Atualizar contrato e ledger com prova antes de iniciar a implementação correspondente.

## Fase 2 — implementação

Reusar os contratos reais da camada de consultas, certidões e pedidos assíncronos. Inspecionar
interfaces/modelos existentes antes de escolher classes, campos ou novas chaves.

- Provider próprio TJTO, fontes registradas, normalização e catálogo PF/PJ por capacidade provada.
  Proposta de configuração: família `consultas.providers.tjto_certidoes` e gates
  `TJTO_CERTIDOES_*_HABILITADO`, todos default false. Ajustar nomes aos padrões existentes.
- Gates independentes por capacidade homologada; sessão ausente/expirada fecha a disponibilidade.
  Não usar os gates de processos como prova de prontidão de certidões.
- Diferenciar resultado oficial negativo, positivo e **negativo com rol**, além de pendente,
  homônimo/análise manual, sessão expirada, CAPTCHA, timeout e documento indisponível.
  Encaminhamento manual, página vazia ou erro nunca viram “nada consta”.
- Criminal: presença de processo não autoriza classificar a certidão como positiva. Respeitar
  o veredito do documento e preservar a lista de processos sem condenação inferida.
- Pedido manual deve persistir protocolo e estado; permitir retomada após restart e impedir
  duplicação em retry. Polling/recebimento deve seguir infraestrutura existente e não reenviar
  pedido pago. Se a entrega depender de e-mail, correlacionar protocolo/alvo e usar a trilha
  já existente; não implementar leitura indiscriminada de caixa postal.
- Persistir PDF privado e metadados: tribunal, tipo, grau, alvo, data de emissão, identificador,
  verificador, acervos declarados e validade apenas quando fundamentada. Não fabricar documento
  oficial a partir de uma lista de processos. Validar PDF, alvo e modalidade antes de concluir.
- Preservar modelo comercial de saldo em reais, orçamento de custas, custo variável e estorno.
  Conferência/retry não podem provocar cobrança duplicada. Política de cobrança por etapa deve
  seguir o contrato existente e ficar documentada antes de ligar a fonte.
- Exibir abrangência automática/manual, pendência, prazo e custo conhecido no catálogo/card/API.
  Evitar rótulo “TJTO completo” quando a modalidade entregue cobrir apenas eproc.
- Se armazenamento existente não comportar o fluxo, documentar a lacuna; **não criar migration**.
  Qualquer alteração de schema precisa ser indispensável, revisada e usar migration existente.

## Fase 3 — testes e homologação

- [ ] Fixtures reais para os formatos disponíveis: PDF/resposta negativa, protocolo manual,
  documento manual e estados de erro; exemplos não capturados ficam explicitamente pendentes.
- [ ] Testar tipo/grau/alvo, veredito negativo com rol, homônimo, ausência de documento, HTML de
  login com HTTP 200, sessão expirada, CAPTCHA/timeout e validação do PDF.
- [ ] Testar idempotência do protocolo, retomada, concorrência, correlação do documento,
  cobrança/estorno e gate fechado, sem chamadas externas pagas nos testes.
- [ ] Executar testes direcionados com `tests/phpunit-eproc.xml`, no banco já configurado.
  Inspecionar isolamento antes de rodar; não usar refresh/migrate:fresh ou limpeza destrutiva
  do banco de produção. Pint apenas nos arquivos próprios.
- [ ] Regressão dos dois graus processuais TJTO e do SPROC; sessão/Chrome continuam funcionando.
- [ ] Se alterar interface, validar claro/escuro em desktop e celular no navegador.
- [ ] Habilitar por env somente modalidades comprovadas; atualizar cache de config conforme
  runbook. Fonte nova exige `queue:restart` e prova dos PIDs dos workers antes/depois.
  Rota nova exige `route:cache` e conferência de registro.
- [ ] Smoke real no fluxo do produto em produção: pedido → cobrança correta → protocolo/resultado
  → PDF → verificação. Provar automaticidade e retomada manual sem prometer prazo não medido.

## Restrições de produção e sessão

A working tree é produção, com sessões concorrentes. Nunca resetar/stashar alterações alheias.
Commitar só os próprios hunks com índice temporário. Nunca criar migration nova nem editar vendor.
Artisan roda dentro de `oficialdata-app-1`; testes no container de testes quando disponível.

**Nunca fechar o Chrome `tjsp-eproc-processos`, nem recriar o rpa-1.** Localizar o script existente
`login-humano-vnc.sh` e ler sua ajuda/receita antes de usar
`encadear --rotulo tjsp-eproc-processos`. Não abrir instância concorrente com o mesmo perfil.
Não interromper o keep-alive ou navegar abas reservadas por pedidos em execução.
Não usar a OAB pessoal do Felipe para buscas do sistema. Não gravar identidade/cookies em docs.
Consentimento/login que o portal exigir do humano deve ser solicitado de forma objetiva;
continuar o restante da implementação que não dependa dele.

## Documentação e critério de entrega

Tudo do tribunal fica em `docs/provedores/tjto/`. Criar, durante a implementação:
`certidoes.md` (contrato medido), `certidoes-catalogo.md` (modalidades e precificação) e
`certidoes-smokes.md` (ledger append-only com provas, custo e limites).
Atualizar README, fontes/catalogo operacional e uma linha no backlog no mesmo commit.
Binários e evidências privadas ficam fora de docs, em `assets-privados/` ou armazenamento privado
já usado pelo sistema; fixtures de teste sanitizadas seguem `tests/Fixtures/`.

Uma modalidade só está entregue com contrato real, fixture, testes, gate de produção,
worker atualizado e smoke com documento verificável. A entrega global exige matriz dos seis
tipos concluída: entregue, não aplicável com evidência ou bloqueada com prova e próximo passo.
Bloqueado não conta como entregue. Publicar as capacidades comprovadas sem ocultar lacunas.

## Log

- 2026-10-07 — Spec preparada para retomada após clear; pesquisa oficial e artefatos locais
  conferidos, sem emissão, pagamento, implementação ou mudança de gates.

## Execução em 07/10/2026

- [x] Fase 1 automática: formulários, métodos/parâmetros, consulta local com 302, matriz real,
  PDF/verificador, vigência e custo observado documentados antes da implementação correspondente.
- [x] Fase 2 automática: provider próprio, nove fontes/catálogo/PDF privado/CertidaoRegistro;
  gates independentes por grau/tipo/PF-PJ, sem fallback pago, Chrome ou identidade fixa de solicitante.
- [x] Fase 3 automática: 37 testes, 320 asserções e Pint próprio; lotes reais 868/869 com
  16 PDFs e verificador, vigência, saldo R$ 0 sob a regra real da conta; lote 870 sem falso veredito.
- [ ] Fase 1/2/3 manual: formulário/SSO/matriz/estados inspecionados, mas faltam dados do
  solicitante real, protocolo salvo, cotação oficial, idempotência/retomada e documento emitido.
  Não há autorização para assumir identidade do operador por todos os clientes ou pagar valor desconhecido.

A execução permanece **em andamento** por causa do manual. Tipos sem formulário de 2º grau e
custas PJ não foram publicados como entregues. [Contrato](certidoes.md), [catálogo](certidoes-catalogo.md),
[ledger de homologação](certidoes-smokes.md) guardam prova e próximos passos.
