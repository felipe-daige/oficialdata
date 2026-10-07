---
status: em-andamento
atualizado: 2026-09-20
owner: OficialData
tags: [provedor, tjsc, eproc, processos]
---

> **Memória do tribunal:** [TJSC](README.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TJSC — eproc oficial

## Documentos neste diretório

- [Catálogo](eproc-catalogo.md): fontes, portais e custo.
- [Smokes](eproc-smokes.md): medições operacionais.

## Contrato e implementação

`TjscEprocPrimeiroGrauFonte`/`TjscEprocSegundoGrauFonte`, CNJ `8.24`, reutilizam HTTP, cookies e CAPTCHA do `EprocProvider`. Destino HTTP padrão: `eprocwebcon.tjsc.jus.br/consulta{1|2}g` (os antigos hosts `eproc{1|2}g.tjsc.jus.br/eproc` redirecionam para ele); fallback configurado para a mesma origem é deduplicado, ação `externo_controlador.php?acao=processo_consulta_publica`.

Campos observados no formulário com User-Agent de navegador: `txtNumProcesso`, `txtCpfCnpj`, `rdoTipo`, chave opcional `txtNumChave`. [Orientação oficial de acesso por chave](https://www.tjsc.jus.br/documents/3061010/6001733/Acesso%2Ba%2Bproc%2Be%2Bdoc%2Bcom%2Bchave/6e8a35ab-785b-e4a1-cabb-cbae864bc4cc?version=1.0). A chave pode ampliar acesso conforme permissões; não garante atos restritos. **POST por CNPJ e número, ficha e eventos positivos nos dois graus; CPF com resposta vazia real nos dois graus; ocorrência positiva ainda pendente.** O formulário medido usa Cloudflare Turnstile (`cf-turnstile`, sitekey `0x4AAAAAAA9zgl8AcFbokEy4`), `cf-turnstile-response` e `hdnInfraCaptcha=1`; as menções JavaScript a `txtInfraCaptcha` não provam CAPTCHA de imagem.

Fallback cria sessão nova e não encaminha chave a outro host. A completação posterior retorna ao portal que forneceu a ficha, aceitando somente endereços das origens configuradas. Não substitui resultado válido. Bloqueios, formulário devolvido e HTML desconhecido são falha, jamais “nada consta”. Teto medido de 1.000 processos por relação; janela declarada enquanto não houver sequência integral. Nenhum PJe, DataJud ou DJEN neste fluxo.

## Medição corrigida em 2026-09-20

Sem User-Agent de navegador, ambos os graus devolvem HTTP 200 com bloqueio; com Chrome 153 no host e Chrome 141 efetivo do aplicativo no container, entregam formulário real com `rdoTipo=CPF/CNPJ` e 17 ocorrências de `txtCpfCnpj`. O `EprocProvider::cliente()` já envia User-Agent tanto direto quanto pelo proxy. O erro foi na sonda anterior sem esse perfil, não evidência de bloqueio do egresso. Abrir formulário não homologa busca ou completude. Valores exatos no ledger.

## Operação e fases

- `EPROC_TJSC_1G_HABILITADO`/`EPROC_TJSC_2G_HABILITADO`: **`true` desde 2026-09-20** — ligados após a conferência. 🔴 Mexer nesses gates exige `config:cache` em app, os TRÊS workers e o scheduler, e depois `queue:restart`: o worker carrega o `FonteRegistry` na memória ao subir, e sem o restart `fontesDe()` devolve vazio, o batch fecha em 0s e o lote **cobra sem entregar** (foi o lote #423).
- `EPROC_TJSC_1G_URL`/`EPROC_TJSC_2G_URL`: host público `https://eprocwebcon.tjsc.jus.br`, aplicações `consulta1g`/`consulta2g`. Configuração cacheada deve ser atualizada no deploy; não foi limpa nesta sessão.
- `EPROC_TJSC_VIA_PROXY_RESIDENCIAL`: opcional; não necessário para abrir os formulários medidos. A comparação anterior sem User-Agent de navegador não isolava egresso e não fundamenta bloqueio de IP.
- Portal assistido também disponível na prévia de cobertura, em nova aba.
- [x] Fontes, duas portas HTTP, chave opcional, roteamento e testes compartilhados.
- [x] POST Turnstile por CNPJ nos dois graus: 1.000 processos do INSS em cada; teto explicitamente indicado na relação.
- [x] Homologar ficha e número nos dois graus após compatibilizar cookies `/consulta1g/` e `/consulta2g/`; 69 eventos 1G e 59 eventos 2G (sequência parcial até 61).
- [x] Consultar CPF autorizado nos dois graus: origem informou nenhum registro; marcador real de resposta vazia reconhecido e validado offline.
- [x] Discriminador por OAB (`SC045350`): 416 processos no 1º grau, 92 no 2º. Busca por chave de parte que não é CNPJ está provada, então o vazio do CPF é "nada consta" crível e não recusa silenciosa do tribunal.
- [x] Conferência de cobertura, fidelidade e desfecho nos dois graus: 1000 = 1000 linhas, 0 divergência em `processo`/`classe`/`vara`/`situacao`/`valor_acao`, teto anunciado também no HTML do relatório. Ver [smokes](eproc-smokes.md).
- [ ] Positivo por CPF com ocorrência conhecida — **deixou de ser trava de ativação**: as cinco fontes eproc já em produção (TRF6, TJMG 1º/2º, TJRJ 1º/2º) também não têm esse positivo medido, e segurar o TJSC nesse padrão o prende num critério que o resto do produto não cumpre.
- [ ] Homologar chave autorizada, completude e nova movimentação no acompanhamento.

Fixtures compartilhadas **não são respostas positivas do TJSC**. [Motor](../../produtos/monitoramento-processos/eproc-direto.md).

## Log

- 2026-09-20 — Integração com fallback público e gates por grau; ativação aguarda resposta real do TJSC.

- 2026-09-20 — Reproduzida diferença por User-Agent; retirada hipótese de bloqueio de IP e identificado Turnstile real. POST permanece pendente.

- 2026-09-20 — CNPJ positivo nos dois graus; configurados destino público, Turnstile e teto 1.000. Número/ficha ainda devolvem formulário; fonte mantida desligada.

- 2026-09-20 — Sessão corrigida com `Eproc/TjscCookieJar`; número e CNPJ com ficha/eventos positivos nos dois graus. Sequência parcial não é anunciada como completa. CPF, chave e acompanhamento recorrente pendentes; gates desligados.

## Validação de código desta correção

74 testes passaram (Sul, SCMPP, TJRJ e TRF6); Pint aplicado nos sete arquivos PHP alterados. Fixtures novas contêm somente formulários reais do TJSC. Os resultados positivos estão nos artefatos privados referenciados no ledger, não nas fixtures compartilhadas.

- 2026-09-20 — CPF autorizado consultado: resposta vazia nos dois graus. Corrigido marcador de resultado vazio, replay real sem custo e 23 testes aprovados; gates mantidos desligados.

- 2026-09-20 — Conferência aprovada nos três eixos, sem chamada nova à origem nem CAPTCHA novo. O falso negativo de fidelidade das auditorias anteriores era do instrumento (`<meta charset=iso-8859-1>` sobrevivente re-decodificando UTF-8), não da entrega. `parte_consultada` vazia é lacuna da família eproc — só o parser e-SAJ produz o campo —, não regressão do TJSC. Gates desligados aguardando decisão de ativação.

- 2026-09-20 — 🟢 **NO AR.** Gates ligados após a conferência, na ordem `.env` → `config:cache` (app + worker 1/2/3 + scheduler) → `queue:restart`. Verificado dentro do worker recém-subido: `fontesDe()` devolve a fonte e `pronta()` é `true` nos dois graus; os dois cards aparecem em `CatalogoFontesAvulsas::grupos()`. TJRS e TJPR seguem registradas com `pronta() = false`, fora da venda.
