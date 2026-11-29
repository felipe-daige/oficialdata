---
status: em-andamento
atualizado: 2026-11-29
owner: OficialData
tags: [provedor, origem, prefeituras]
---

> **Seletor multi-origem:** este diretório descreve fontes que escolhem município, UF ou regional. Não representa um órgão único; contratos locais específicos ficam na instituição correspondente.

# Prefeituras — seletor municipal — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [Tributos Web](tributos-web.md): contrato da certidão de débitos do imóvel (IPTU) pela inscrição, sistema Smarapd/SIL.
- [São Paulo, certidão de IPTU](sp-certidao-imovel.md): formulário anônimo do DUC por SQL, robô com Chrome honesto e dois captchas de imagem (formulário e F5).
- [Belo Horizonte, CNDOnline](pbh-cnd-online.md): certidão de IPTU por índice cadastral, HTTP puro com reCAPTCHA v3 Enterprise.

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `webcidadao`, `tributos_web` e o roteador `prefeitura_imovel` (certidão do imóvel; delega a `tributos_web`, `pbh_cnd_online` e `sp_certidao_anonima` pelo `sistema` do município).

Contrato específico consolidado ainda pendente: a implementação e as referências compartilhadas
estão no catálogo operacional. Nenhuma homologação foi inventada por esta organização.

## Certidão de IPTU do imóvel: estado em 29/11/2026

No ar em produção (`d4aa5707`). Chave comercial `cnd_imovel_municipal`, roteador `prefeitura_imovel`.

| Onde | Estado |
|---|---|
| Vitrine (tela) | Card em Registro de imóveis. R$ 4,90 no Gratuito; **ordinária** (gasta cota do plano). Cidade numa lista fechada (`imovel_prefeitura` = chave do mapa `consultas.cnd_imovel_municipal.municipios`) e inscrição do carnê (`inscricao_imobiliaria`). |
| R2 (compra de imóvel) | Campos opcionais de cidade e inscrição; certidão no bloco da prefeitura, PDF anexo, sem acréscimo no preço. Débito ou inscrição não encontrada: amarelo. O item de IPTU sai do checklist só com Negativa. |
| API | `certidao-iptu` (geral, cidade em `imovel_prefeitura`) e `certidao-iptu-{cidade}` (cidade na rota) para cada cidade aberta. Faixa própria + R$ 0,10 do PDF. **Fechada**: cada cidade abre com a chave em `api.cnd_imovel_cidades_provadas`. |

| Cidade | Sistema | Estado |
|---|---|---|
| Belo Horizonte/MG | `pbh_cnd_online` | aberta (regular, índice com letra, positiva e autenticação emitidas) |
| Vila Velha/ES | `tributos_web` | aberta (certidão nº 273801/2026) |
| Cariacica/ES | `tributos_web` | fechada (`CND_IMOVEL_CARIACICA_ATIVO`): falta emissão real com inscrição de lá |
| São Paulo/SP | `sp_certidao_anonima` | fechada (`CND_IMOVEL_SP_ATIVO`): robô medido, sem serviço no ar |
| Serra/ES | `tributos_web` | fechada: TLS com cadeia incompleta |

Custo próprio por emissão: até R$ 0,04 em BH (dois tokens de reCAPTCHA), menos de R$ 0,01 em Vila
Velha (captcha de imagem), ~R$ 0,02 em SP (dois captchas de imagem). A prefeitura não cobra.

### Próximos passos da certidão de IPTU (em ordem)

1. **Abrir a API por cidade.** Uma emissão real por cidade montando o alvo como o endpoint monta
   (`App\Support\Api\CamposDeAlvo` com a spec `certidao-iptu-{cidade}` e o CNPJ da casa), ~R$ 0,05
   de captcha, só com OK do Felipe. Registrar em [smokes](smokes.md) e, em PR, pôr a chave da
   cidade em `api.cnd_imovel_cidades_provadas`. O teste "abertas são exatamente as provadas"
   (`CatalogoApisPropriasTest`) passa a listar os slugs abertos.
2. **São Paulo.** O robô (`docker/rpa/src/sp-iptu/`) precisa de serviço próprio por imagem DELTA
   (`FROM` a imagem do `rpa-1` + `src/sp-iptu/` + o `servidor.js` dela com as rotas), roteado por
   `RpaClient::baseUrlDe`, como o `rpa-cjf`. 🔴 Não reconstruir nem recriar o `rpa-1`. Depois,
   `CND_IMOVEL_SP_ATIVO=true`. O R2 já usa o SQL como inscrição quando SP abrir.
3. **Cariacica.** Uma emissão real com inscrição pública de lá (edital de leilão), depois
   `CND_IMOVEL_CARIACICA_ATIVO=true`.
4. **Rio de Janeiro.** O serviço oficial estava em manutenção em 27 e 28/11/2026. Formato
   conhecido: certidão de situação fiscal e enfitêutica, 4 quadros, validade de 90 dias, traz o CIB.
5. **Próximos sistemas compartilhados** (censo de 26/11/2026): Betha, IPM, E&L.
6. Pequenos, adiados: R2 repetido com outra inscrição devolve o pedido já aberto; `imovel_prefeitura`
   em maiúsculas cai na validação da tela.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.
- [ ] **CND Municipal própria (pedido do Felipe, 2026-10-14).** Hoje sai pela InfoSimples, um endpoint por cidade (`pref/{uf}/{cidade}/cnd`): o mapa versionado tem 72 municípios distintos e 77 grafias/aliases (conferido em 15/10); própria só Piumhi/MG (WebCidadão). Fora disso a fonte fica fora de cobertura. Volume em 30 dias: Betim 2, Rio de Janeiro 2, Belo Horizonte 1, São Bernardo 1, Ribeirão Preto 1. Priorizar sistemas compartilhados por muitas prefeituras (ex.: WebCidadão) antes de cidade a cidade.
- [ ] **Certidão de débitos do imóvel (IPTU) (26 e 27/11/2026).** `cnd_imovel_municipal` roteada por sistema municipal (`prefeitura_imovel`): Tributos Web (Vila Velha, Cariacica), São Paulo (DUC anônimo) e Belo Horizonte (CNDOnline). Fonte aberta em 28/11 para as cidades com emissão real, **Vila Velha e Belo Horizonte**; Cariacica (sem emissão real) e São Paulo (robô sem serviço próprio, prova de SQL inexistente e positiva) seguem `ativo=false`. Vendida avulsa na vitrine desde 28/11 (Registro de imóveis; cidade escolhida numa lista com só as abertas, campo `imovel_prefeitura` = chave do mapa, e inscrição do carnê). API: `certidao-iptu` (geral) e `certidao-iptu-{cidade}` (cidade na rota), fechados até a prova por cidade (`api.cnd_imovel_cidades_provadas`). No R2 (compra de imóvel) desde 28/11: campos opcionais de cidade e inscrição, certidão no bloco da prefeitura e PDF anexo. Contratos em [tributos-web.md](tributos-web.md), [sp-certidao-imovel.md](sp-certidao-imovel.md) e [pbh-cnd-online.md](pbh-cnd-online.md).
- [x] Marca local dos 73 municípios distintos dos dois caminhos, resolvida por cidade + UF no resultado compartilhado; [acervo, precedência e validação](../../produtos/consulta-cnpj/README.md#marcas-oficiais-nas-cnds--15102026). Inventário de imagens não prova disponibilidade ou emissão da CND.

## Log

- 2026-11-29: `cnd_imovel_municipal` passa a ser ORDINÁRIA (`planos.ordinarias`): gasta cota do plano. Custo próprio até R$ 0,04 por emissão (BH, dois tokens; Vila Velha menos de R$ 0,01), dentro da `planos.reserva_ordinaria` (R$ 0,05). Decisão do Felipe.

- 2026-11-28: certidão de IPTU do imóvel na vitrine (Registro de imóveis), R$ 4,90, cidade por lista fechada (`imovel_prefeitura`) e inscrição do carnê; cidade fechada é recusada na validação, antes de cobrar.

- 2026-11-28: `cnd_imovel_municipal` aberta (gate em `advocacia.fontes_publicas_liberadas`) para Vila Velha e Belo Horizonte, as cidades com emissão real; Cariacica passa a `ativo=false` até a sua. PR #32 no ar (Laravel); o robô de SP não entrou no `rpa-1` de propósito.

- 2026-11-27: certidão do imóvel roteada por sistema municipal (`prefeitura_imovel`), com drivers novos de São Paulo (DUC anônimo, robô) e Belo Horizonte (CNDOnline), os dois desligados até as provas da fase 2. Emissões reais de medição em SP e BH; PR #32.
- 2026-11-26 — `cnd_imovel_municipal` a R$ 4,90 no Gratuito (decisão do Felipe), via `advocacia.precos`; a tela mostrava R$ 2,99 pela categoria `simples`. Fonte segue desligada.
- 2026-11-26 — Tributos Web (Smarapd/SIL): provider `tributos_web` e fonte `cnd_imovel_municipal` (certidão do imóvel pela inscrição), desligada; pedido sem login e captcha de imagem medidos em Vila Velha.
- 2026-10-15 — Marcas municipais nos resultados, com procedência/resolução/hash no acervo e revisão desktop/celular claro/escuro; corrigida a contagem de municípios versus aliases. Sem consulta fiscal externa ou alteração do contrato/conector; registro no ledger.
- 2026-10-14 — Pendência registrada: CND Municipal própria, começando por sistemas compartilhados.
- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.
