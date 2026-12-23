---
status: em-andamento
atualizado: 2026-12-23
owner: OficialData
tags: [provedor, origem, receita-federal]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# Receita Federal — fontes e integrações

[Índice de origens](../origens.md) · [Catálogo operacional completo](../catalogo-operacional.md)

## Documentos neste diretório

- [Catálogo operacional](catalogo-operacional.md): chaves comerciais, execução, disponibilidade local e caminhos diretos.
- [Smokes](smokes.md): referência às provas existentes e regra para novas medições.
- [cadastro-pf](cadastro-pf.md): contrato/contexto técnico existente; observar sua data.
- [cnd-federal](cnd-federal.md): contrato/contexto técnico existente; observar sua data.
- A avulsa `empresas-socio` da Ficha usa `participacao_societaria` no provider próprio `rfb_dump`. [Contrato do parceiro](../../plataforma/api/relatorios.md).
- [dump-rfb](dump-rfb.md): contrato/contexto técnico existente; observar sua data.
- [cib](cib.md): CIB do imóvel pela tela da Receita, atendente no Chrome `:98` (22/12/2026).

## Portal de serviços: o que serve para consultar terceiros (recon de 22/12/2026, R$ 0)

Catálogo público do portal (`GET https://servicos.receitafederal.gov.br/multiplos-portais/api/v2/portal`,
JSON com 12 categorias; responde vazio sem `Accept` e `Referer` de navegador). Pedido do Felipe: olhar só
**Imóveis** e **Certidões e Validações**. Quase tudo ali é "Meu/Minhas ..." e exige o gov.br do próprio
contribuinte: não serve para consultar outra pessoa. Os públicos foram abertos com um GET cada, do nosso
egresso (todos `200`), sem enviar formulário com captcha.

| Serviço | Acesso | O que entrega | Leitura |
|---|---|---|---|
| Certidões de Regularidade Fiscal Federais, portal novo (`/servico/certidoes/`) | hCaptcha (chave `4a65992d-58fc-4812-8b87-789f7e7c4c4b`) em `POST api/consulta/validar-contribuinte` (`X-Captcha-Token`); depois `POST api/consulta`, `GET api/consulta/seg-via/{id}` e `api/consulta/info-adicional/{id}` | CND de **PF**, **PJ**, **obra (CNO)**, **imóvel rural (ITR, pelo CIB)** e ente federativo | Vale: a CND federal é a maior linha de custo da InfoSimples, e obra e ITR completam os relatórios de imóvel. Mesmo domínio do CIB, cujo hCaptcha passa do nosso egresso pelo 2Captcha. O robô antigo (`cnd_federal_direta`) usava o portal velho, que recusa o egresso com `023` |
| Representações Fiscais para Fins Penais (`/servico/rffp/`) | **sem captcha**. `GET servico/rffp/rffp?cpf=` / `?cnpj=` (14 ou raiz de 8) / `?nome=&nomeCompleto=` com o cookie que a página entrega (sem ele: tempo esgotado ou `504`) | PDF oficial com as representações, ou `text/plain` `nenhum_registro_encontrado` | Vale para investigação: crime contra a ordem tributária enviado ao MPF, por CPF, CNPJ ou nome. Prova: CNPJ da casa, `200` em 0,3 s, nenhum registro; raiz da Petrobras, PDF com 7 representações. **Fonte no ar:** [rffp.md](rffp.md) |
| Comprovante de Inscrição no CAFIR (imóvel rural) | hCaptcha | comprovante do NIRF | Não agora: o CIB rural substitui, e a revenda (`cafir_imovel`) nunca deu `200` |
| Comprovante de Inscrição no CNPJ (Redesim) | hCaptcha | PDF oficial do cartão CNPJ | Depois: o dado já vem grátis do `cadastro`; só o PDF da fonte é novo |
| eEditais e ADE (SERPRO) | hCaptcha | atos declaratórios (inaptidão, baixa de ofício) | Baixo valor |
| Validar Cópia de Declaração, Validar Comprovante de Pagamento, RADAR | hCaptcha | autenticidade de IRPF/DARF, habilitação no comércio exterior | Nicho (fiador, comex) |
| Optantes pelo Simples, consulta de CNPJ | página própria | já vem do `cadastro` (`minhareceita`) | Não |

## Contrato e autoridade

Este diretório reúne a origem institucional. Cada integração tem contrato próprio; o catálogo
não substitui parâmetros, autenticação, escopo ou desfechos medidos. O provider da classe pode
ser revenda, caminho próprio ou serviço assistido. Confira as substituições por alvo antes de
concluir quem executa a consulta.

Providers declarados no registry: `infosimples`, `minhareceita`, `rfb_certidoes`, `rfb_dump`.

## Próximos passos e manutenção

- [x] Origem, chaves e referências localizadas no inventário de 07/10/2026.
- [ ] Revalidar contrato e smoke da operação antes de ampliar ou alterar o conector.
- [ ] Consolidar eventuais parâmetros ainda dispersos na implementação, somente após medição.

## Log

- [x] 23/12/2026 | O [CIB](cib.md) aguarda a vez por até 30 min e ocupa o worker por até 20 s na primeira espera. [Teste com atendente simulado](smokes.md).

- 2026-10-07 — Organização institucional baseada no registry e catálogo reais; sem consulta externa ou mudança de gates.

- 19/12/2026 — A consulta de participação societária usa a tabela de assinantes da Ficha. [Regras comerciais](../../produtos/ficha-do-imovel.md). A integração e a cobrança da API permanecem iguais.

- 22/12/2026 — Recon grátis do portal de serviços (Imóveis e Certidões e Validações): CND do portal novo cobre PF, PJ, obra e ITR atrás de hCaptcha; RFFP abre sem captcha. Tabela acima.

- 22/12/2026 — CIB do imóvel: atendente próprio no rpa-1 (Chrome `:98`, login com hCaptcha pelo 2Captcha). [Contrato](cib.md).

- 22/12/2026 — Representações fiscais para fins penais (`rfb_representacao_penal`), portal público sem captcha, aberta ao público. [Contrato](rffp.md).

- 22/12/2026 — CND Federal direta (`cnd_federal_direta`) religada para PF e PJ: a porta do portal novo abre sem desafio no Chrome do atendente do CIB. [Contrato](cnd-federal.md), [provas](smokes.md).
