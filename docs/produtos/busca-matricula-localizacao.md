---
status: em-andamento
atualizado: 2026-10-17
owner: OficialData
tags: [imoveis, matricula, mapa, onr, desenho]
---

# Busca de matrícula por localização — integração e desenho

## Estado e pedido

**Situação vigente — 17/10/2026:** conector I1 e núcleo I2 implementados atrás de
`ONR_MAPA_ATIVO=false`, com testes locais de transporte, geometria, cursores e saúde.
Nenhuma rota/tela publicada; endereço/geocoder, fichas protegidas e piloto continuam pendentes.
Homologação independente de imóveis/endereço não foi substituída por fixtures.

**Mapeamento de 16/10/2026:** Felipe confirmou acesso **público/autenticado**, autorização
ONR e que esta será uma integração nova, além das já existentes. Mapeamento técnico concluído
para iniciar a implementação: oito schemas prioritários conferidos como visitante; 17 consultas
gratuitas provaram recorte, ponto/raio, páginas e controle vazio em quatro camadas, mais
circunscrição. Fichas protegidas, sessão SIG-RI, endereço e catálogo contextual ainda exigem
homologação própria. **Não gastar saldo:** nenhuma emissão, solver, revenda, geocoding, tiles ou
Street View faturáveis. Naquela data não havia conector/tela operacional desta integração.

**Histórico D1, antes dessa informação — 16/10/2026:** acesso direto ao mapa classificado como **restrito para
integração comercial** pelos termos específicos. A homologação não está concluída;
provas automatizadas de imóveis e D2 dependem de autorização escrita ONR. A leitura de
documentos/configuração e os contratos possíveis foram registrados abaixo e no
[contrato da origem](../provedores/onr/mapa-localizacao.md#d1--decisão-de-acesso-em-16102026).

**Histórico do desenho:** Felipe pediu uma experiência completa,
igual ou melhor que o mapa ONR, e determinou mapear/desenhar primeiro para revisão do Astra.
O rascunho operacional iniciado antes dessa orientação foi retirado por trechos próprios;
nenhuma rota desta feature foi publicada, nenhum gate alterado, nenhuma emissão ou solver executado.

- [x] Orientação documental, artefatos existentes e rotas do runtime conferidos.
- [x] Inventário do HTML/scripts públicos da ONR: 672 configurações de camadas, não 672 fontes homologadas.
- [x] Desenho de jornadas, semântica espacial, arquitetura e critérios de aceite.
- [x] Protótipo interativo com dados ilustrativos, revisão visual em 1440/390/320 px nos dois temas.
- [x] Revisão crítica pelo Astra e incorporação das observações; rechecagem sem bloqueios de desenho para D1.
- [x] D1: termos específicos, mecanismo declarado de visitante, capacidades dos snapshots e configuração/custos de mapas conferidos; solicitação institucional preparada, não enviada.
- [x] D1: autorização ONR informada pelo Felipe; instrução expressa de não gastar saldo registrada.
- [x] D1: modalidade pública/autenticada confirmada pelo Felipe; integrações existentes e oito schemas mapeados, sem reutilizar sessão paga.
- [x] D1: 17 leituras gratuitas, com ponto/raio/recorte/páginas/controle vazio em quatro camadas e circunscrição; limites da prova registrados.
- [ ] D1: sessão SIG-RI/fichas protegidas, renovação, casos independentes de endereço, fronteiras e catálogo contextual; não liberar tráfego pago.
- [x] I1: provider visitante, catálogo técnico, normalização, classificação de falhas e observação de saúde/custo; gate fechado e testes sem rede real.
- [x] I2 técnico: ponto/raio/área, fronteiras/buracos, aliases, deduplicação e cursores privados; fixtures e falhas parciais validadas.
- [ ] I2 homologação: casos urbano/rural independentes conhecidos; I3–I7 (tela, endereço/cartografia, detalhes, evidência/documento e piloto).

**Autoridades:** [contrato/inventário da origem](../provedores/onr/mapa-localizacao.md),
[ficha ONR](../provedores/onr/README.md), [ledger](../provedores/onr/smokes.md),
[design system](../plataforma/design-system/README.md).
Artefatos privados: `assets-privados/onr-localizacao-desenho-20261016/`.
[Abrir protótipo](../../assets-privados/onr-localizacao-desenho-20261016/prototipo.html)
· [desktop claro](../../assets-privados/onr-localizacao-desenho-20261016/desenho-1440-light-referencia.png)
· [celular escuro](../../assets-privados/onr-localizacao-desenho-20261016/desenho-320-dark-encontrar.png).

## O que existe hoje, verificado

| Peça | Evidência | Consequência |
|---|---|---|
| `OnrMapaProvider`, `Consultas/Onr/Mapa/`, `config/onr_mapa.php` | Implementados em 17/10; acesso visitante somente nos hosts fixos e observação técnica sem novas fontes PF/PJ | Código disponível para a próxima etapa; gate fechado, sem controller/rotas, geocoder ou emissão |
| `OnrMapaRegistroImoveisFonte` | Classe existente; `params()` envia CAR, camada opcional; `aplicavelPara()` exige CAR | Não oferece endereço/coordenada. Manter a chave comercial e seu gate |
| Runtime em 16/10 | Rotas de leitura de matrícula e consultas existentes; nenhuma de localização. Medição anterior registra `onr_mapa_registro.pronta() = false` | Criar experiência própria depois do desenho; não anunciar fonte liberada |
| `CaminhoDiretoResolver` | Sem par próprio do mapa ONR | Não transformar a busca em substituição automática da revenda |
| `Geocodificador` + `Coordenada` | BrasilAPI CEP e Google; precisão `rotulo`, `rua`, `aproximada`; cache positivo/negativo. `porGoogle()` lê somente `results.0` e `resolver()` devolve uma coordenada | Reusar precisão/custos; criar operação de candidatos para permitir escolha, preservando consumidores atuais |
| `ConsumoMapasService` | Ledger de custo e `tetoAtingido()` | Geocoding não é custo zero garantido; aplicar teto antes de chamada nova |
| `CotacaoRiDigital` | Municípios e cartórios por serviço; ordinal vem do dropdown | CNS não é ordinal do RI; competência territorial não basta para emitir |
| Emissão existente | `registradores_matricula` e `registradores_certidao`, cotação, confirmação, protocolo e acompanhamento | Reusar após escolha explícita; navegar no mapa nunca compra documento |

## Paridade ONR: inventário funcional e proposta

“Observado” significa controle/implementação presente no frontend público. Não equivale a teste
integral, cobertura nacional, contrato de redistribuição ou possibilidade de operar sem credencial.

| Recurso da ONR observado | Experiência proposta no OficialData | Dependência / estado |
|---|---|---|
| Busca por endereço com sugestões | Campo principal, sugestões de endereço e lista de alternativas; cidade/UF visíveis | Provedor próprio e custo a homologar; não copiar chave da ONR |
| Latitude/longitude | Colar par ou preencher campos; prévia e confirmação do ponto | Decimal primeiro; formatos adicionais só com testes de parser |
| Busca por CNM | Entrada em Identificadores; resultado mostra livro, CNS e número derivados | Formato conforme ONR; autenticidade só por verificação específica |
| Matrícula + filtros | Exigir cartório/CNS ou município; nunca buscar um número solto como se fosse único | Schema/índices e filtros da camada precisam de prova |
| CAR, CCIR/SNCR, hash SIGEF, certificado SNCI | Entradas avançadas com máscara e fonte explícitas | Homologar cada campo, sem usar um identificador como outro |
| Nome de imóvel/fazenda, projeto/lote/quadra/setor, RIP | Busca avançada por camada/contexto; resultados ambíguos são lista | Nem todos os municípios/camadas têm esses campos |
| Filtros UF, município, CNS | Painel com chips de filtros ativos, limpar individualmente e restaurar | Município do imóvel e do cartório ficam separados |
| Competência registral e localização de cartórios | Camada e ficha própria “Cartório competente para a região” | Não comprova matrícula nem cartório histórico de um imóvel |
| Perímetros e pontos com dados de registro | Lista sincronizada com mapa, tipo de relação e origem em cada ocorrência | Nível público obrigatório; quatro contratos iniciais medidos |
| Catálogo amplo de camadas | Grupos pesquisáveis, legenda, data da camada, disponibilidade e opacidade | 672 configs inventariadas; acesso/utilidade por camada ainda pendentes |
| Bases de mapa e imagens | Mapa/satélite, atribuição permanente, escala e geolocalização voluntária | Licença, provedor, custos e níveis de zoom precisam de escolha explícita |
| Cluster, zoom e sobreposição | Agrupar pontos; ao clicar abrir lista de feições sobrepostas | Não escolher automaticamente primeiro polígono ou CNM |
| Street View | Ação contextual separada, somente quando há posição suficiente | Reusar precisão/custo de mapas; não mostrar fachada de CEP como imóvel exato |
| UTM | Ferramenta avançada com fuso/datum explícitos | Conversão e datum a homologar; não interpretar UTM como decimal |
| Medidas/topografia | Régua de distância/área com unidade e aviso de aproximação | Desenho proposto; não homologado como ferramenta na ONR por esta auditoria |
| Impressão A4 | Mapa, legenda, referências, origem, data e ressalvas em modo claro | Corpo 11 pt, tabela 10 pt, apoio 9 pt; sem substituir certidão |
| Download de polígono | Exportar somente geometrias públicas autorizadas, com CRS/origem/limites | ONR tem ação de download; formato real não verificado; GeoJSON é proposta nossa |
| Compartilhar polígono/QR | Compartilhar ponto/camada; resultado salvo exige conta e ACL | ONR tem ação de QR; não enviar evidência privada via link público |
| Avisos e tempo de sessão | Estado de conexão, atualização, parcialidade e “tentar novamente” por camada | Não reutilizar sessão autenticada de cartório para esse mapa |

**Não reduzir o pedido a quatro camadas.** O desenho contempla catálogo/contexto e ferramentas.
A entrega pode ser faseada por homologação, mas a interface nunca deve mostrar uma camada não
medida como disponível. A divisão proposta é uma decisão de execução a revisar, não redução
silenciosa de escopo. Polígonos ambientais não são matrículas e não recebem o mesmo veredito.

## Organização da tela

Desktop: topo com título “Mapa de imóveis”, busca unificada, modo Endereço/Coordenadas/
Identificadores, filtros e tema. Mapa ocupa a área principal; painel esquerdo alterna
“Encontrar”, “Camadas” e “Resultados”. Ficha lateral/detalhe mostra a seleção sem cobrir o
imóvel. Barra do mapa: mapa/satélite, zoom, posição, escala, medir, expandir, imprimir.
Legenda e atribuição permanecem visíveis. Ação principal contextual: “Buscar nesta área” ou
“Buscar neste ponto”, nunca execução durante cada pan/zoom.

Celular: busca em cima, mapa utilizável e painel inferior recolhível com contador. Navegação
Encontrar/Camadas/Resultados mantém o ponto; detalhes abrem folha própria com voltar. Não
exigir atravessar formulário longo para alcançar o mapa. Controles de toque ≥44 px, sem
arrastar como único mecanismo; coordenadas e lista são alternativas de teclado ao mapa.

Melhorias propostas: separar relação espacial de qualidade da informação; sincronizar seleção
mapa/lista; explicar cada camada com linguagem comum; refinar sem perder contexto; distinguir
falha, ausência e limite; histórico/evidência e passagem para cotação com confirmação.

## Jornadas

1. **Endereço:** digitar → escolher sugestão (nunca o primeiro resultado automaticamente) →
   mostrar precisão/posição → ajustar ponto se necessário → escolher camadas/raio → buscar →
   selecionar referência → conferir matrícula/CNM/CNS e local → abrir cotação existente.
2. **Coordenada ou clique:** marcar ponto → validar Brasil/CRS → prévia → buscar. Pan/zoom não
   muda o ponto confirmado nem consulta origem automaticamente. Mudança de seleção torna
   resultados anteriores visualmente desatualizados.
3. **Área visível:** recorte limitado e zoom mínimo → consulta explícita → clusters/perímetros
   → refinamento/paginação. Serve para exploração; não atribui todos os registros a um endereço.
4. **Identificador:** selecionar tipo/camada → máscara/validação → filtros necessários → lista
   ou ocorrência → mapa e ficha. Número de matrícula sem cartório é ambíguo.
5. **Rural:** SIGEF/SNCI/CAR em grupos distintos → referências com data/situação publicada →
   sobreposições apresentadas em lista. CAR não é prova de domínio nem matrícula; SIGEF e
   SNCI não comprovam situação registral atual.
6. **Documento:** “Conferir e cotar” → escolha Visualização/Inteiro teor → confirmação de RI,
   município e matrícula → orçamento atual → consentimento ao preço → pedido idempotente.
   Fonte indisponível não provoca compra em outra fonte automaticamente.
7. **Guardar/exportar:** sessão local sem coordenadas em telemetria; salvar ao acervo somente
   por ação explícita. Export privado com origem, horário, filtros, parcialidade e CRS.

## Relações e resultados: contrato semântico proposto

| Relação | Regra | Texto da tela |
|---|---|---|
| `perimetro_contem_ponto` | Geometria publicada contém ponto; validar fronteira/sobreposições | “O ponto está neste perímetro publicado” |
| `proximidade_ponto` | Ponto de transferência dentro do raio medido | “Referência a X m; pode corresponder a outro imóvel” |
| `intersecao_area` | Feição cruza área selecionada | “Referência na área pesquisada” |
| `competencia_territorial` | Polígono de circunscrição publicado cobre ponto | “Circunscrição publicada que abrange este ponto” |
| `identificador_exato` | Campo corresponde ao identificador normalizado | “Identificador encontrado nesta camada” |

Nenhuma relação atribui proprietário, regularidade ou garantia de matrícula atual. Um polígono
e um ponto da mesma matrícula são evidências distintas: agrupar sob identidade confirmada, mas
preservar as fontes/feições. Sem CNS/CNM seguro, não fundir pelo número local. Edifício com
várias unidades pode ter várias matrículas; não selecionar a mais próxima como resposta única.
`qualidade_identificador` separa formato lido, formato validado e autenticidade consultada.

**Confirmação não muda precisão:** escolher ou ajustar um ponto grava `confirmado_pelo_usuario`,
mas preserva a precisão original do geocoder e `metodo_posicionamento`. Não converter um CEP
ou endereço interpolado em imóvel georreferenciado por confirmação manual.

CNM atual: `CCCCCC.L.NNNNNNN-DD`; CNS é o primeiro campo, Livro 2 permite ler o número da
matrícula; Livro 3 é registro auxiliar e não deve virar pedido de matrícula Livro 2. Ler campos
não valida DV, autenticidade ou situação do CNM. [Estrutura oficial](https://cnm.onr.org.br/institucional.php).

DTO proposto por ocorrência: `id`, `origem_institucional`, `executor`, `camada`, `feicao_id`,
`referencias[]` (valor literal, tipo, CNS/CNM/livro quando informado), `relacao_espacial`,
`distancia_metros`, `geometria` (GeoJSON EPSG:4326), `local_imovel`, `local_cartorio`,
`data_catalogo`, `data_feicao` (quando disponível), `consultado_em`, `restricoes`, `proveniencia`. Envelope: `consulta_id`,
`entrada_confirmada`, `precisao`, `camadas_solicitadas`, `camadas_concluidas`, `camadas_com_erro`,
`truncada`, `continuacoes`, `ocorrencias`, `agrupamentos`, `avisos`.

## Estados obrigatórios no desenho

Inicial; sugestões ambíguas; geocode aproximado; ponto confirmado; carregando por camada;
resultado no perímetro; várias unidades/sobreposições; somente proximidade; vazio completo;
vazio parcial; uma camada falhou; token público expirado; limite/página incompleta; dados
antigos; identificador inválido; sessão da conta expirada; cota/teto de mapas atingido;
conexão perdida; documento indisponível; cotação pendente. Vazio só é completo quando todas
as camadas solicitadas terminarem sem erro e sem truncamento.

## Arquitetura proposta (a revisar)

```mermaid
flowchart LR
    UI[Mapa e lista no SPA] --> API[Controller autenticado e validação]
    API --> GEO[Geocoding com precisão e teto]
    API --> ORQ[Orquestrador espacial]
    ORQ --> CAT[Catálogo aprovado de camadas]
    ORQ --> ONR[Adaptador do mapa ONR público]
    ORQ --> OUT[Outras origens já contratadas]
    ORQ --> NORM[Normalização e proveniência]
    NORM --> UI
    UI --> CONF[Conferência do imóvel e cartório]
    CONF --> COT[Cotação e emissão existentes]
```

- Rotas sugeridas, **não existentes**: `GET /app/imoveis/mapa`, `POST .../geocodificar`,
  `POST .../buscar`, `POST .../identificar`, `GET .../camadas`; salvar/exportar após decisão de
  persistência. Desenho não altera sidebar, cards do catálogo nem APIs comerciais.
- Camadas declaradas em catálogo controlado no servidor: origem, executor, URL fixa, campos
  permitidos, condição de acesso, geometria, filtro público, limites, atribuição e homologação.
  Não aceitar URL, SQL, `outFields`, token ou caminho de camada arbitrários do cliente.
- Adaptador específico no domínio ONR; regras reutilizáveis em mapas. Não criar contrato
  institucional em `plataforma/rpa/` nem substituir `onr_mapa_registro` sem decisão separada.
- Coordenadas WGS84 explícitas, transformação de CRS validada; considerar buracos, ilhas,
  anéis, fronteiras e múltiplos polígonos. Serializar ArcGIS para GeoJSON com testes.
- Geocoder é independente do ONR. Credenciais nossas, teto antes de chamada, cache com
  proveniência/precisão, sem aceitar silenciosamente centro do CEP como endereço exato.
  `Geocodificador::resolver()` atual NÃO oferece sugestões: criar operação separada de
  candidatos/seleção, sem mudar o comportamento de fachada/canvas. Sugestões dependem do
  contrato/licença do geocoder escolhido; não vender autocomplete antes dessa decisão.
- ONR publica credencial de visitante na própria página, sujeita a expiração/termos. Uso não
  é garantia de API pública contratada. Não copiar conta/chave privada, resolver captcha,
  forjar perfil de cartório ou elevar nível de acesso; falha restritiva desabilita o caminho.
- Cache da credencial só no servidor, curta duração, sem logs/URLs ao cliente; renovação
  limitada após expiração; jamais recursão de retry. `nivel_acesso=1` na consulta e no resultado.
- Limites propostos para revisão: 1 busca ativa por usuário, 20/min por conta, teto global,
  até 4 consultas espaciais paralelas, deadline global 25 s, páginas explícitas, área/zoom
  máximos por família, cache 15 min somente para resposta completa. Medir antes de fixar.
- Se resultado tem limite do servidor, não chamar os 50 primeiros de “mais próximos”. Distância
  se calcula em metros geodésicos; ordenar a amostra não prova ordenação global.
- Ao alterar ponto/filtro, cancelar chamada anterior e invalidar geração de resposta. Resultado
  tardio não ocupa a seleção nova. SPA destrói mapa/listeners e restaura somente estado válido.
- Acervo/persistência dependem de auditoria das tabelas existentes antes de escolher extensão.
  Não criar migration nova. Cache público só para feições públicas; associação a cliente,
  endereço e evidências da conta exigem isolamento de owner/actor e autorização em cada leitura.

## Custos, acesso e publicação

O mapa público respondeu sem emolumento, revenda ou solver nesta auditoria. Isso não fixa preço
do produto nem custo de escala. Google geocoding, imagens, tiles e infraestrutura têm regras
próprias. Plano proposto: cotar/medir teto e atribuição antes da implementação; decisão comercial
em aberto. Não criar promessa “grátis” nem liberar API comercial por consequência deste desenho.
O protótipo identifica toda informação como ilustração e não emite requisições de imóveis.

Tiles: respeitar atribuição/licença, cache e ausência de varredura; não usar tiles reais para
testes automatizados de pan/zoom. [Política OSM](https://operations.osmfoundation.org/policies/tiles/).
Provedor de satélite/Street View e direito de exportar imagens permanecem decisões pendentes.

## Fases propostas e critérios de aceite

| Fase | Entrega | Saída necessária |
|---|---|---|
| D0 (concluída) | Mapeamento, protótipo, contratos conhecidos e revisão Astra | Observações incorporadas; nenhuma entrega operacional |
| D1 | Homologar acesso público, geocoding, competência/cartórios e camadas de matrícula | Positivo urbano/rural e negativos completos/erro, sem compra de documento |
| D2 | Experiência principal completa de ponto/área, filtros, mapa/lista, identificadores medidos | Navegação, acessibilidade, limites, precisão e testes aprovados |
| D3 | Ferramentas/contexto ONR por famílias inventariadas | Contrato e homologação de cada camada/ferramenta antes de habilitar |
| D4 | Evidência, acervo, PDF e passagem para emissão | ACL por conta e cartório confirmado; sem pedido implícito |
| D5 | Piloto, observabilidade e eventual API | Escopo/preço aprovados separadamente; métricas reais e rollout explícito |

Aceite funcional: endereço ambíguo exige escolha; centro de CEP fica explícito; ponto/perímetro
e proximidade nunca se misturam; polígono restrito não aparece; CNM Livro 3 não emite Livro 2;
nenhum ato pago por mapa/filtro/pan; cartório só pelo mapeamento confirmado; limitações/páginas
visíveis. Positivos conhecidos e casos de cobertura ausente em Campinas/RMC e capitais; não
calcular taxa de cobertura sem denominador.

Aceite técnico: fakes de falha parcial, token expirado, timeout global, paginação/truncamento,
raio em metros, CRS/anéis/buracos/fronteira, geocode aproximado, isolamento owner/actor, cache,
concor­rência/cancelamento, SPA voltar/avançar; nenhum teste chama emissão/solver em produção.
Visual: 1440/390/320 px, claro/escuro, contraste 4,5:1, 14/16 px, foco/hover/desabilitado,
teclado e alternância; PDFs claros no padrão vigente.

## Contratos refinados após a revisão Astra

### Viabilidade de acesso (saída obrigatória de D1)

Antes de implementação dependente da ONR, D1 deve registrar **apto/restrito/inviável** com
evidência de: modalidade permitida de consulta, cache, armazenamento e redistribuição;
autenticação suportada, expiração/renovação, volume e indisponibilidade. O token de visitante
observado não satisfaz sozinho esse aceite. Sem caminho permitido e estável, bloquear o adaptador
e apresentar o limite ou selecionar outra integração autorizada; não adotar scraping contínuo
de token como arquitetura implícita. Até lá, só desenho e provas gratuitas estritamente permitidas.

Catálogo separa origem institucional, host executor, família FeatureServer/MapServer e capacidades
`visualizar`, `consultar_geometria`, `buscar_identificador`, `exportar`, cada uma com estado
`inventariada/contrato-conferido/homologada/indisponivel`. O snapshot contém **670 caminhos
distintos** para 672 configurações, 671 configurações FeatureServer e uma MapServer municipal
externa. Credencial ONR só segue para host ONR aprovado, nunca para serviços municipais externos.
Cada um possui seu contrato/custos/licença; origem nova não nasce automaticamente habilitada.

### Regras espaciais executáveis

- Calcular relação na geometria da consulta, não na simplificada da exibição. Preservar
  referência à versão/hash e CRS; display é derivado, sem alterar a evidência.
- Interior estrito: `perimetro_contem_ponto`; sobre a borda: `ponto_na_fronteira`, apresentando
  todas as feições adjacentes e sem escolher uma delas. Tolerância visual não transforma
  proximidade em pertencimento. Não aplicar buffer para declarar o ponto “dentro”.
- Política inicial para erros numéricos: predicado robusto no CRS validado, sem tolerância
  comercial positiva. Distância à fronteira pode ser mostrada separadamente como aproximada.
  Unidade/erro das fontes diferentes fazem parte da homologação, não de um epsilon mágico.
- Geometria inválida, CRS desconhecido, coordenada fora do domínio, anel incorreto ou feição
  sem geometria: preservar atributos públicos úteis, marcar `geometria_nao_validada` ou
  `sem_geometria`, desabilitar pertencimento/distância e enquadramento. Não corrigir silenciosamente.
- Ocorrência sem matrícula/CNM permanece contexto cadastral se útil, com `sem_referencia_registral`;
  não conta como matrícula nem permite cotação. Fontes restritas são recusadas antes disso.
- Sobreposição preserva todas as feições; condomínio/unidades, alias e acervos históricos
  exigem identidade composta. Distância zero de transferência continua sendo proximidade.
- Extensões publicadas têm anomalias (RIB até longitude positiva/latitude 84; cartórios também
  fora do Brasil). Não usar bbox de metadados para prometer cobertura nem enquadrar o mapa
  automaticamente. Validar cada geometria e mostrar falhas de qualidade explicitamente.

### Páginas, volume e consistência

Por serviço: campo de ID, ordenação estável suportada, `supportsPagination`, tamanho máximo,
suporte a IDs/conjunto, precisão/CRS e condição de término devem constar do contrato aprovado.
Se a origem não suporta continuação segura, resposta é amostra truncada e exige refinamento;
não simular página completa. Nunca ordenar 50 registros como se fossem o top 50 global.

Cursor opaco e assinado vinculado à conta/consulta, entrada, filtros, camadas e versão do
catálogo; validade curta e sem SQL/URL livre. Interface conta **ocorrências carregadas**,
**referências agrupadas confirmadas** e **total estimado da origem**, quando houver, separadamente.
Não apresentar feições sem identidade como matrículas únicas. “Carregar mais” é explícito;
marca `parcial` até todas as páginas concluírem. Deduplicar por origem/camada/ID/versão e
avisar que a origem pode mudar entre páginas; não prometer snapshot consistente sem garantia.

Limites de D2 são hipóteses a medir, com máximos combinados: 4 subconsultas simultâneas,
25 s por operação, até 50 ocorrências por página e 200 por consulta, até 5 MB de resposta e
100 mil vértices por operação, além de zoom/área. Limite atingido sinaliza truncamento,
oferece refinamento/continuação cabível e não descarta dado como “ausente”. Quotas globais e
por conta incluem continuações, bytes/vértices e chamadas ao geocoder.

### Custo e orçamento

`ConsumoMapasService` atual registra origem fixa `investigacao` e operações de geocode,
Street View/metadados e imagens estáticas. Não cobre automaticamente autocomplete, sessões,
mapa interativo ou outros provedores. Adaptar/estender a contabilidade com `feature`, conta,
operação, unidade, fornecedor e custo/franquia; preservar consumidores atuais. Nenhuma estimativa
ou franquia vira promessa de gratuidade. Endereço é resolvido somente por ação explícita.

Orçamento requer reserva atômica **antes** de chamadas concorrentes cobradas, reconciliação
depois e expiração de reserva sem dupla liberação. `tetoAtingido()` sozinho não é freio
concorrente. Sem reserva suportada, não habilitar operação paga nesta feature; coordenadas e
mapa permitido podem continuar. Não criar tabela/migration nova para isso sem auditar schema
e soluções de reserva já existentes. Tarifas de sugestões, sessões, geocode, tiles, satélite,
Street View, export/print e infra entram na decisão de fornecedor de D1.

### Acervo, dados e compartilhamento

Decisão inicial proposta: **sem acervo persistente e sem link compartilhável de resultados**
na primeira entrega funcional. Estado de navegação efêmero guarda somente filtros/ponto pelo
tempo da aba, sem anexar a pessoa/cliente automaticamente. D4 só avança depois de selecionar
no schema existente como guardar snapshot público e vínculo privado, retenção, exclusão e ACL.
Sem definição, botões de salvar/compartilhar mostram planejamento, sem gerar link público.

Compartilhar ponto/filtro também pode revelar interesse/endereço e exige ação explícita.
Compartilhamento privado futuro: ACL reavaliada a cada acesso/download, acesso removido com
a saída do membro, link revogável e expiração, sem token/credencial de origem na URL.
Retenção proposta para revisão: 15 min no cache completo de evidência pública; nenhum snapshot
privado durável nesta fase. Retenção/exclusão do acervo futuro são decisão prévia a D4.

Não incluir endereço/coordenada em URL de navegação compartilhável, analytics, log de payload
ou mensagem de erro. Fornecedores de geocode/tiles recebem posição/área necessária e o
navegador pode manter histórico/cache; isso deve ser explicado na política do produto.
Export solicitado pelo usuário é privado e contém entrada, precisão original/confirmação,
filtros, consultas/páginas concluídas, falhas/truncamento, origem, datas separadas, CRS e
proveniência. Documento exportado não vira certidão nem recebe identidade oficial indevida.

## Matriz de paridade verificável para revisão

O inventário JSON é o índice completo de configurações. Esta matriz cobre as famílias de
interação, com referência observada e destino desenhado; não declara tudo implementado.

| Recurso | Evidência ONR | Tela/estado no desenho | Aceite / dependência |
|---|---|---|---|
| Endereço e sugestões | `index-leaflet.js`, geosearch | Encontrar → alternativas → ponto | Lista/custo/provedor próprios, precisão preservada |
| Decimal/UTM | `funcoes-mapa.js`, `FerramentaZonasUtm.js` | Coordenadas + ferramenta avançada | CRS, fuso e datum explícitos; parser testado |
| CNM, matrícula, número do polígono | Providers em `index-leaflet.js` | Identificadores com campos dinâmicos | Livro 3, CNS ausente e matrícula ambígua bloqueiam cotação |
| CAR/CCIR/SIGEF/SNCI/nome rural | Providers em `index-leaflet.js` | Identificadores / Rural | Schema e busca homologados por tipo |
| RIP/projeto/lote/quadra/setor | Providers em `index-leaflet.js` | Identificadores / camada municipal | Filtros/município e schema específicos |
| UF/cidade/CNS | `GerenciadorFiltrosBuscaMapa.js` | Filtros com chips | Município do imóvel separado do cartório |
| Ponto e área visível | Camadas/gerenciador de cliques | Barra buscar ponto/área | Limites/zoom e relação espacial explícitos |
| Cartórios/competência | `layer_cartorios`, `layer_poligonos` | Camadas → ficha de circunscrição | Data/versão, sem atribuir registro automaticamente |
| SIGEF/SNCI/transferências | Schemas lidos | Resultados rural/perímetro/proximidade | Identidade, alias e fonte preservados |
| Catálogo das 672 configs | `oCamadas` completo | Camadas pesquisáveis por família | Capacidade/host/estado por configuração; não habilitar por presença |
| Sobreposição/cluster | `GerenciadorCliquesLayers.js`, cluster | Várias referências e escolha | Nunca selecionar primeiro nem “mais próximo” automaticamente |
| Página/limite | `CamadaBasePontosPaginavel.js` listado | Carregar mais, parcial, limite | Contrato e cursor aprovado por serviço |
| Satélite/Street View | Bases e `LeaftleStreetView.js` | Barra / ferramenta contextual | Custo/licença e precisão; stub claramente identificado |
| Medir/expandir | Ferramentas propostas, topografia indicada | Barra de mapa | Medida aproximada; expansão/retorno por teclado |
| A4/legenda | BrowserPrint no `index-leaflet.js` | Imprimir / exportar mapa | Preview com filtros/fontes/datas e layout claro |
| Download/QR | Gerenciadores de download/compartilhar | Export / compartilhar planejado | Formato/licença não presumidos; sem link privado público |
| Acervo/histórico privado | Integração nossa proposta | Salvar planejado em D4 | Schema/ACL/retenção resolvidos antes de habilitar |

## D1 — geocodificação, mapas e decisão de fornecedor

Leitura do runtime em 16/10/2026, sem consulta paga: mapas ativos, presença de chave web
e servidor confirmada sem exibir valores; teto da config R$0, mas **teto operacional R$50**
resolvido pelo serviço existente. A fonte `onr_mapa_registro` permanece não pronta. Rotas
`/app/imoveis*` e `/app/matriculas*` propostas não existem. Não alterar o teto vigente
ou herdar a presença de chave como habilitação de uma nova API/SKU.

Há uma correção necessária na hipótese de reuso: Google Geocoding/Places exige mapa
Google quando seus resultados são exibidos no mapa; cache/retenção têm restrições próprias.
Não juntar coordenadas do resolver Google com Leaflet/OSM/Esri só porque há chave configurada.
O cache de 180 dias do resolver atual **não é autorização contratual reutilizável** nesta
feature. Auditoria do uso existente fora do escopo; esse desenho não altera seus consumidores.
[Política Geocoding](https://developers.google.com/maps/documentation/geocoding/policies)
· [Política Places](https://developers.google.com/maps/documentation/places/web-service/policies).
Os [termos específicos §6.3](https://cloud.google.com/maps-platform/terms/maps-service-terms)
admitem cache temporário de coordenadas por 30 dias e uma exceção de retenção maior para
funcionalidade direta do usuário, com isolamento por usuário e sem substituir novas chamadas.
Não generalizar essa exceção ao cache global atual nem ao acervo compartilhado entre contas.
Places UI Kit tem exceção própria para mapas externos; não se confunde com as APIs de
Geocoding/Places propostas e requer análise separada se for escolhido.

| Caminho avaliado | Compatibilidade com o produto | Decisão D1 |
|---|---|---|
| Google Maps JavaScript + Google Geocoding/Places | Mapa/satélite/Street View, candidatos mediante API apropriada; atribuição e políticas próprias | Candidato preferencial se preservar qualidade de endereço e infraestrutura já configurada; não contratado/habilitado nesta tarefa |
| Leaflet + geocoder independente contratado | Evita acoplar endereço ao mapa Google; exige provedor de mapa/satélite e contrato/qualidade de geocoder | Alternativa em aberto, sem credenciais ou compra |
| OpenCage Geocoding | FAQ permite cache durável; cobertura/precisão de endereço precisa de casos reais | Candidato para avaliação, não integrado; Geosearch é outro serviço e não cobre endereço completo conforme o fornecedor |
| Nominatim público OSM | Máximo 1 req/s global por aplicação, identificação e atribuição; sem autocomplete | Não escolher como autocomplete ou serviço de escala comercial desta feature |
| BrasilAPI CEP | Centro aproximado do CEP, sem identificação de lote | Auxílio de posicionamento, nunca confirmação do imóvel |

[FAQ OpenCage](https://opencagedata.com/faq)
· [Escopo de Geosearch e produção](https://opencagedata.com/pricing)
· [Política do Nominatim](https://operations.osmfoundation.org/policies/nominatim/).
Nominatim público não foi integrado nem consultado: além das restrições acima, sua política
requer decisão consciente do operador e não é serviço genérico a embutir automaticamente.

Referência global Google em 16/10/2026, por SKU/mês: Dynamic Maps, Geocoding e Autocomplete
Requests têm franquia de 10.000 eventos cada; primeira faixa paga custa, respectivamente,
US$7, US$5 e US$2,83 por mil. Autocomplete pode depender de sessão/Details e não se reduz
automaticamente a esse custo por usuário. Dynamic Street View é outra SKU. Infra, câmbio,
impostos e consumo compartilhado da conta ficam fora desses valores. Sem chamada paga,
alteração de billing/quota ou contratação.
[Tabela oficial](https://developers.google.com/maps/billing-and-pricing/pricing).

Exemplo apenas de orçamento: 12.000 carregamentos Dynamic Maps e 12.000 geocodes/mês,
sem outros consumos na conta/SKU e sem autocomplete/Street View, dariam US$24 de excedente
na tabela consultada. Não é preço do produto nem gasto desta tarefa. Contagem do mapa
interativo ainda não existe no ledger atual; exige instrumentação e proteção concorrente
antes de habilitar. Atribuição e limites de imprimir/exportar mapas são verificados para
o fornecedor escolhido, separados da exportação das referências registrárias autorizadas.

**Decisão executável:** manter geocoder/base como adaptadores substituíveis; preferir conjunto
Google/Google para homologação de endereço quando seus custos forem autorizados. A autorização
ONR já foi informada, mas Felipe vedou gasto: não fazer prova paga. Precisão real e comparação
de fornecedores continuam não homologadas; os testes sintéticos do protótipo não as substituem.

Fontes diretas INCRA são alternativa a investigar para o recorte rural, sem equivalência
com a matrícula urbana ONR. A [página oficial do Acervo](https://acervofundiario.incra.gov.br/acervo/login.php)
anuncia WMS/WFS e atualmente exige gov.br para entrada; a API SIGEFGEO no
[Conecta](https://www.gov.br/conecta/catalogo/apis/sigef-geo) tem habilitação institucional.
Não assumir endpoint livre, usar conta de outra frente ou prometer cobertura substituta.

## Mapa de implementação — integração nova, pública/autenticada

Complemento ao desenho D0, após o esclarecimento do Felipe. As peças abaixo foram localizadas
no código; nomes marcados **novo/proposto** ainda não existem. O esclarecimento substitui a
pendência de modalidade, sem converter a aprovação anterior do Astra em aprovação de publicação.
Evidências sanitizadas: `assets-privados/onr-mapeamento-implementacao-20261016/`.

### Acessos e reaproveitamento real

| Peça existente | Reaproveitar | Implementação necessária / limite |
|---|---|---|
| `RpaClient`, `RpaOnrProvider`, `RpaRiDigitalVmProvider`, `RpaRiDigitalCertidaoProvider` | Contratos de sessão, emissão, acompanhamento e isolamento por conta | Não são conectores do mapa. Nenhum endpoint geográfico localizado no robô; o visitante HTTP não precisa ocupar o navegador cartorial |
| `docker/rpa-onr/src/onr/login.js` e `ridigital/sessao.js` | Padrões de jar privado, expiração e intervenção | Sessão RI Digital não demonstra acesso SIG-RI. Não chamar abertura/manutenção de sessão como parte de buscar no mapa; pode envolver captcha |
| `ProviderResolver` / `ProviderObservado` | Tempo, custo e saúde pelo ponto central | Novo provider `onr_mapa` e normalização específica. Saúde depende de slug reconhecido no `FonteRegistry`; somente passar pelo resolver não cria essa associação |
| `Support/Egresso/Catalogo` | Declaração e controle do caminho de rede | Declarar mapa como ponto próprio; provas responderam por HTTP direto. Não herdar proxy/solver pago de outro serviço |
| `CotacaoRiDigital`, `CoberturaOnr` e serviços de pedido | Municípios/cartórios por serviço, cotação, confirmação e pedido existente | Ordinal do dropdown não é CNS. Correspondência deve ser comprovada; na falta dela, usuário escolhe no fluxo já existente |
| `Geocodificador`, `Coordenada`, `ConsumoMapasService` | Semântica de precisão e estrutura de medição | Resolver atual retorna um resultado; sugestões/seleção e orçamento concorrente são trabalho novo. Não acionar `PreviaLocalizacao` para “aproveitar” fachada: pode consumir Google |
| `AccountContext`, `AccountService`, middleware das rotas `/app` e SPA | Conta responsável/ator, autorização, layout e navegação | Pesquisa espacial não exige um CPF/CNPJ alvo; não atribuir os imóveis encontrados ao cliente ou à empresa própria |
| Schema/cache existentes | Cache e métricas; nenhuma tabela nova na primeira etapa | `investigacoes` não é depósito de feições, e `bens_encontrados` pressupõe vínculo que o mapa não comprova. Acervo é uma entrega separada com ACL |
| `OnrMapaRegistroImoveisFonte` | Somente referência histórica do serviço CAR via InfoSimples | A nova integração tem identidade técnica própria; a chave comercial legada não será usada para despachar consultas espaciais |

Há três contextos distintos: usuário autenticado no OficialData, visitante do mapa ONR e
usuário autenticado no SIG-RI. Conta técnica RI Digital é um quarto contexto para pedir documento.
Token ArcGIS de visitante não é sessão SIG-RI; autenticação na aplicação não aumenta o nível
de publicidade da feição. Acesso SIG-RI foi mapeado pela entrada publicada, sem login executado.

### Contrato de consulta a implementar

Roteamento proposto em `routes/web.php`, no grupo autenticado com contexto de conta existente:

| Operação proposta | Entrada aceita | Resposta / controle |
|---|---|---|
| `GET /app/imoveis/mapa` | Sem alvo obrigatório | Tela completa ou parcial AJAX no padrão SPA |
| `GET /app/imoveis/mapa/camadas` | Filtros de família | Apenas catálogo saneado, capacidades e estados; nenhuma chave/URL de origem autenticada |
| `POST /app/imoveis/mapa/buscar` | `modo=ponto/area`, coordenadas WGS84 ou área limitada, IDs de camadas aprovadas, raio permitido, filtros UF/IBGE/CNS | Envelope de ocorrências já definido; `consulta_id`, estados por camada, parcialidade e cursores |
| `POST /app/imoveis/mapa/identificar` | Tipo/valor e contexto obrigatório do identificador | Mesma semântica/normalização da busca espacial; não confundir matrícula, CAR, CCIR e certificado |
| `POST /app/imoveis/mapa/continuar` | Cursor opaco emitido pelo servidor | Preserva consulta, filtros, conta, ordem e versão do catálogo; expira e recusa adulteração |
| `POST /app/imoveis/mapa/geocodificar` | Endereço digitado, contexto municipal e seleção quando necessária | Candidatos e precisão; gate separado, inicialmente sem chamada faturável |
| `POST /app/imoveis/mapa/detalhar` | Chave pública de ocorrência emitida pelo servidor | Só consulta complementar homologada; sem aceitar URL, token, HTML ou identificador protegido arbitrários |

Salvar, compartilhar, exportar PDF/feição e emitir documento entram nas fases próprias. Dados
da busca ficam no corpo POST; excluir coordenadas/endereço/referências dos logs de payload e
analytics. CSRF, rate limit e autorização aplicam-se a cada operação. Cursor vinculado a
`owner/actor`, hash da entrada, camada/ordem, offset/último ID, limites e vencimento; limite do
ArcGIS nunca equivale a uma autorização para percorrer toda a base.

Plano de módulos **novos/propostos**, a ajustar sem duplicar os serviços existentes:

| Caminho proposto | Responsabilidade |
|---|---|
| `app/Services/Consultas/Providers/OnrMapaProvider.php` | HTTP ArcGIS/ações aprovadas, token, classificação do envelope e custo zero explícito nas leituras homologadas; resolvido pelo `ProviderResolver` |
| `app/Services/Consultas/Onr/Mapa/` | Catálogo, acesso visitante/SIG-RI separados, consultas tipadas, normalizadores por camada, geometria e paginação. Diretório com múltiplas classes, sem motor de pedido duplicado |
| `app/Http/Controllers/Dashboard/MapaImoveisController.php` e Requests próprios | Validar contrato externo, contexto de conta e montagem da resposta; não passar parâmetros ArcGIS crus |
| `config/consultas.php` | Namespace proposto `providers.onr_mapa`: gate geral fechado, capacidades/camadas, hosts fixos, prazos, limites, modo visitante e acesso protegido independente |
| `app/Providers/AppServiceProvider.php`, `FonteRegistry`, `ProviderObservado`, `FonteSaudeService`, `IntegracaoStatusSeeder` e catálogo de egresso | Registrar provider, associação técnica separada e linhas de saúde, sem objetos `Fonte` comerciais novos. Preservar comportamento legado; testar status e catálogo vendido |
| `resources/views/autenticado/imoveis/` e `resources/js/mapa-imoveis.js` | Mapa/lista, seleção, filtros, destruição no SPA, cancelamento e estados do protótipo; renderer de mapa substituível |
| `tests/Unit/Consultas/Onr/`, `tests/Feature/Onr/` e teste frontend | Fixtures públicas mínimas/sanitizadas e fakes de rede; nenhum teste compra documento, chama solver ou carrega tiles reais |

**Observabilidade — caminho técnico definido após a revisão Astra:**

1. Adicionar mapa técnico opcional `(provider, slug) → chave de saúde` ao `FonteRegistry`,
   separado de sua coleção de objetos `Fonte`. `chavePorSlug()` consulta esse mapa antes
   do mecanismo legado, com isolamento por provider. `todas()`, `fornece()`, planos e seleção
   PF/PJ não recebem o mapa. `ConsultaProvider::consultar(string,array)` já comporta entrada
   espacial: não criar `Fonte` por participante, CPF/CNPJ ou `ProcessarConsultaJob` fictícios.
2. Cadastrar chaves técnicas explicitamente pelo `database/seeders/IntegracaoStatusSeeder.php`:
   `FonteSaudeService::publicar()` ignora chave sem linha em `integracao_statuses`. Não basta
   associar slug. Rever a exposição em `/app/status`: gate fechado não pode aparecer como
   integração comercial disponível. Usar tabela/seeder existentes, sem migration nova.
3. Passar contexto técnico opaco de observação separado dos parâmetros enviados à origem.
   Hoje `ProviderObservado::documentoDe()` retorna vazio para geografia; `hashAlvo()` remove
   não dígitos quando existem dígitos, mutilando um hash hexadecimal. Introduzir tratamento
   próprio que preserve a identidade opaca, mantendo o comportamento legado. Deduplicar pela
   entrada espacial/filtros normalizados: páginas, retries e repetição da mesma consulta não
   fabricam votos independentes. Não guardar coordenadas em claro na telemetria.
4. Orquestrador verifica gate, capacidade, saúde e cooldown **antes** da rede. O decorator
   observa depois e não faz esse bloqueio. Separar credencial expirada, acesso recusado,
   rate limit, entrada inválida e origem indisponível. `origemRespondeu=true` é sinal neutro
   no serviço de saúde atual e ignora inclusive sucesso; não preencher indiscriminadamente
   porque houve HTTP 200. Sucesso/vazio válido e falha técnica precisam de testes distintos.
5. Marcar contexto `mapa_imoveis`, conta e chave técnica por chamada, limpar com
   `RegistroCustoProvedor::esquecerContexto()` em `finally`, sem lote inventado.
   `RegistroTempoChamada` lê esse mesmo contexto. Paralelismo precisa de contextos isolados,
   sem singleton mutável compartilhado entre camadas. Resposta gratuita com preço zero não
   gera linha no ledger de custo; contagem/latência ficam na trilha de chamadas.

Testes de I1: catálogo comercial idêntico; associação técnica isolada por provider; saúde
realmente persistida; identidade espacial íntegra e páginas sem votos artificiais; bloqueio
antes da rede; limpeza/isolamento de métricas e nenhum lançamento de saldo por leitura gratuita.

### Como cada origem vira ocorrência

| Camada | Identidade e normalização | Consulta inicial / cuidados |
|---|---|---|
| RIB | `objectid` identifica feição; `id` é usado na ficha complementar; preservar matrícula/CNM/CNS publicados | `nivel_acesso=1` em entrada/saída; ponto/área provados. `url_mat/url_cert` não são ordens de compra |
| Transferências históricas | `objectid`, `cnm`, `idlinha`; ocorrência de proximidade | Raio de 50 m respondido; ausência de matrícula/CNS separados não autoriza inventá-los. Ler CNM e validar formato/livro, sem afirmar autenticidade |
| Transferências jul/2025 | `objectid`, `matricula`, `cnm`, `cns`, `municipio_cod_ibge` | Schema medido, máximo 1.000; consulta espacial e sobreposição entre séries ainda por testar. `hash` não é automaticamente identificador de endereço |
| SIGEF / mosaicos rurais | `fid`, `registro_m`, `codigo_cns`, `parcela_co`, `codigo_imo` e situação/data | Duas chaves para um endpoint, uma consulta e evidências preservadas. Ponto/área/páginas provados |
| SNCI | `fid`, valor literal `matriculas`, `codigocns`, `num_certif`, situação/ativo | Campo de matrículas pode conter composição; dividir só com parser e fixtures. Ponto/área/páginas provados |
| Competência | `fid`, `codigo_cns`, `cartorio`, `uf`, `comarca` | Ponto de Campinas respondeu uma circunscrição; limites/sobreposição e cartório histórico continuam sem prova |
| Cartórios | `fid` e `idcartorio` | Schema não tem CNS/nome. Ficha depende de AJAX protegido; nunca preencher com CNS de uma feição vizinha |
| IBGE | `fid`, `cd_mun`, `nm_mun`, `sigla_uf` | Recorte/filtro municipal; código IBGE não se confunde com ID interno do filtro da ONR |
| Restante do inventário | Catálogo inteiro preservado na matriz privada de implementação | Contrato/capacidade por camada antes de habilitar, inclusive CAR, ambiental e parcelamento. Uma feição ambiental não vira matrícula |

Oito metadados indicam paginação, ordenação e distância; isso é declaração de capacidade.
As provas de ponto/página envolveram somente as quatro camadas explicitadas no ledger.
RIB/cartórios têm extents de metadados incoerentes com o Brasil: validar cada geometria,
não usar a extensão do serviço como cobertura homologada. Página deve pedir ordenação
estável pelo ID específico (`objectid`/`fid`), `outSR=4326`, campos permitidos e tamanho
inferior ao limite da camada. A lista pode mudar entre páginas; informar essa limitação e
deduplicar por feição, sem afirmar snapshot transacional da origem.

### Fichas complementares e acesso autenticado

O portal separa geometria pública de ficha AJAX. `consultaInfoCartorio`, `consultaCidadesPorUf`,
`consultaCartorioPorCodigoIbge`, `consultaCNMBusca` e `consultaDadosImovelRibGeo` apresentam
`recaptchaToken` no frontend. Os contratos exatos conhecidos estão na ficha do provedor;
nenhuma dessas ações protegidas foi executada. Matrícula em atributo público já permite
mostrar uma referência, sem depender de resolver captcha para cada ponto.

Para paridade completa, implementar um adaptador de detalhe separado somente após provar
caminho autorizado sem gasto: sessão SIG-RI existente quando compatível, fluxo humano no
portal ou credencial específica disponibilizada pela ONR. Não afirmar que qualquer dessas
alternativas dispensa captcha antes de medir. Se faltar acesso, mostrar referência pública e
estado `detalhe_requer_acesso`, com retomada; não converter em vazio, não comprar solver e
não repetir pelo InfoSimples. Metadados acessíveis pelo token não autorizam níveis restritos.

### Ordem de execução e saídas verificáveis

| Pacote | Entrega concreta | Condição para considerar concluído |
|---|---|---|
| I1 — conector e contrato | Provider/catalogação das oito camadas, acesso visitante no servidor, normalização e classificação de falhas; gate fechado | Testes de 498/499/403/429/5xx/timeout, troca de schema, filtro público, tamanho, host/redirect, campos e renovação limitada; saúde/slugs ligados sem alterar seleção comercial |
| I2 — núcleo espacial | Ponto/raio/área, fronteira/buraco, cursores, aliases e identidade | Fixtures de casos difíceis, partes falhando/limitadas e origem mutável. Provas independentes urbano/rural conhecidas, além da amostra derivada da própria feição |
| I3 — tela real | Fluxo coordenada/ponto/área e identificadores medidos; lista/mapa sincronizados | SPA voltar/avançar, teclado, concorrência/cancelamento, todos os estados, desktop/celular e dois temas. Endereço mantém gate próprio até fechar I4 |
| I4 — endereço e cartografia | Provedor próprio escolhido, candidatos, precisão, mapa/satélite/Street View e teto concorrente por SKU | Contratos/atribuição e medição próprios. Enquanto vedado gasto, só fixtures; eventual franquia não autoriza chamada potencialmente faturável |
| I5 — paridade de contexto/detalhes | Famílias do catálogo, filtros/fichas protegidas, UTM e ferramentas | Cada capacidade tem prova própria. Não ativar 672 configurações em bloco nem usar arquivo externo com token ONR |
| I6 — evidência e documento | Export/compartilhamento privado/ACL e passagem à cotação existente | Matrícula/CNS e ordinal por serviço conferidos; sem ato pago ao abrir link/mapa. Pedido só após confirmação de preço no fluxo existente |
| I7 — piloto/publicação | Contas piloto, gates por capacidade, métricas e procedimento de desligamento | Nova revisão do resultado implementado, escopo comercial definido e piloto explícito. API pública depende de produto/escopos próprios |

Trabalho pode começar por I1/I2 com fixtures e leituras gratuitas já medidas, sem habilitar
tráfego pago. O mapeamento não muda cobrança, não publica a feature e não autoriza compra
de serviço. Permanecem decisões antes do piloto: limites contratuais de volume/renovação,
acesso protegido efetivo, geocoder/base próprios, comercial e retenção do acervo.

## Parecer Astra — 16/10/2026

Primeira revisão aprovou a direção e apontou lacunas de acesso, candidatos de endereço,
semântica espacial, paginação, mobile, custos e acervo. Foram incorporadas nos contratos
acima e estados do protótipo. Na rechecagem: **“Sem bloqueios de desenho restantes para
avançar de D0 à homologação D1.”** Condicionou fechar D0 ao registro da revisão visual.
Revisão do Astra foi documental/código, sem navegador independente. Não é aprovação para
implementar operacionalmente ou publicar: D1 ainda precisa provar acesso e contratos.

Validação concluída no Chromium: 16 cenários em 1440/390/320 px, claro/escuro, sem overflow,
erros JavaScript ou rede externa. Mapa fictício e fontes locais; correção final de sobreposição
dos controles e entrada por identificador validada nas quatro combinações mobile/tema.
Inspeção visual de leitura/contraste nos dois temas, foco dos controles, Escape, painel recolhível,
alternância de tema, bloqueios e confirmação do modal conferidos. Registros em
`validacao-visual.json`, `validacao-ajustes-mobile.json` e capturas no diretório privado.
Ferramentas avançadas que apresentam aviso de planejamento não estão implementadas no mock;
ele demonstra decisões de UX, não comprova paridade operacional com a ONR.

### Nova revisão Astra do mapeamento de implementação

Após o esclarecimento público/autenticado e as provas gratuitas, Astra revisou os contratos,
o código local de reuso e os pacotes I1–I7. **Aprovado para iniciar I1/I2 com ajustes de
observabilidade, gate fechado e sem gasto; não aprova piloto ou publicação.** Ajustes
incorporados acima: associação técnica por provider/slug sem `Fonte` comercial, seeder de
status, identidade opaca preservada, deduplicação de páginas, bloqueio pré-rede, classificação
de saúde e contexto de métricas limpo/isolado. Revisão documental/código local, sem rede nova
ou validação independente de endereço/captcha/sessão.

## Decisões em aberto para o Astra e Felipe

1. Paridade completa: ordem das famílias e critérios para dizer “igual/melhor”, sem prometer
   672 camadas prontas. A proposta preserva o inventário inteiro e explicita habilitação gradual.
2. Autorização e modalidade pública/autenticada foram confirmadas por Felipe. Falta fechar
   estabilidade/volume/renovação e o acesso às fichas protegidas; geocoding e base satélite
   sob credenciais/provedor próprios.
3. Busca por área, zoom/raio/página e controle de volume: valores acima são hipóteses a medir.
4. Modelo de preço, contas piloto, acesso de membros, ponto de entrada/sidebar e API futura.
5. Onde guardar evidências no schema existente, retenção e compartilhamento entre membros.
6. Identificação segura do cartório/ordinal na passagem para emissão; manter usuário conferindo
   até haver correspondência provada por serviço, sem inferir CNS como ordinal.

## Log

- 2026-10-17 — I1 e núcleo técnico I2 implementados/testados sem rede real ou gasto. Capacidades por operação, geometria e parcialidade, limite compartilhado de 200 feições, cursores criptografados por conta/ator/contrato e métricas isoladas. Homologação independente, tela e endereço continuam pendentes; `ONR_MAPA_ATIVO=false`.
- 2026-10-16 — Pedido refinado para paridade/melhoria ONR e desenho antes do código. Inventário
  público de 672 configurações capturado sem segredos; quatro schemas de referência conferidos;
  rascunho operacional retirado apenas pelos próprios trechos. Sem emissão, solver ou gasto pago.
- 2026-10-16 — Parecer Astra incorporado e rechecado sem bloqueios para D1. Protótipo com 16
  cenários revisado no Chromium nos dois temas e em desktop/celular; D0 concluída. Implementação
  operacional aguarda homologação de acesso/contratos e decisões comerciais ainda explícitas.
- 2026-10-16 — D1 parcial, acesso comercial/automação ONR restritos pelos termos específicos;
  solicitação preparada sem envio. Compatibilidade Google/mapa, custos/SKUs e teto operacional
  R$50 conferidos. Sem novo teste de feições ou geocoding pago; D2 ainda não liberada.
- 2026-10-16 — Autorização ONR informada pelo Felipe; proibição de gasto de saldo mantida.
  Revisão local confirmou chaves de mapas presentes e ausência de implementação do fluxo;
  confirmar acesso público autorizado versus API com credencial antes de qualquer probe.
- 2026-10-16 — Felipe confirmou público/autenticado e integração nova. Oito schemas e contratos
  de frontend mapeados, 17 consultas espaciais gratuitas documentadas; dependências/arquivos,
  reuso cartorial, acesso protegido e pacotes I1–I7 definidos. Sem solver, emissão ou saldo gasto.
- 2026-10-16 — Astra aprovou iniciar I1/I2 com gate fechado e sem gasto; refinamentos concretos
  de associação técnica/saúde, seeder, identidade, bloqueio e métricas incorporados ao plano.
