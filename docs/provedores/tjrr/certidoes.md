---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [judicial, tribunal, tjrr, certidao, distribuicao]
---

# TJRR — certidão cível de distribuição

[Memória do tribunal](README.md)

## Medido em 31/12/2026

- **Portal e abrangência.** A página institucional encaminha a cível de 1º e 2º graus ao portal de Certidões Judiciais. A busca abrange todas as comarcas e cada certidão cobre as ações originárias do grau escolhido, inclusive quando remetidas em recurso. O portal descreve o 2º grau como competência originária para detentores de foro por prerrogativa de função. A norma prevê pesquisa no polo passivo, com os recortes de classes e de tramitação aplicáveis. [Página institucional](https://www.tjrr.jus.br/index.php/certidaonegativa-tjrr) · [Portal de certidões](https://certidoes.tjrr.jus.br/) · [Portaria Conjunta 8/2025, arts. 2, 7, 11 e 18](https://diario.tjrr.jus.br/dpj/dpj-20250606.pdf#page=2)
- **Login e captcha.** O JavaScript condiciona o acesso a `/solicitar` à sessão Gov.br quando `govBrAtivo` está habilitado. O acesso interno usa Keycloak. Nas rotas públicas de solicitação e verificação, o código prevê captcha **Tencent Cloud** para visitantes sem sessão quando habilitado pela configuração do tribunal. [Solicitação](https://certidoes.tjrr.jus.br/solicitar) · [JavaScript público](https://certidoes.tjrr.jus.br/assets/index-DY3eTzaD.js) · [Política de Privacidade](https://certidoes.tjrr.jus.br/privacidade)
- **Campos PF e PJ.** Para a cível, o formulário exige tipo/grau, nome completo, CPF, nascimento, nome da mãe, nacionalidade e naturalidade para PF. Para PJ, exige nome ou razão social e CNPJ. Exige aceite da política e e-mail válido nos dois casos. No Gov.br, o pedido próprio usa dados da conta e o envio vai ao e-mail vinculado. O código prevê opção de terceiros e e-mail de destino informado nessa modalidade. A portaria também enumera estado civil, RG, órgão expedidor e filiação para PF. No JavaScript, estado civil, RG, órgão expedidor e nome do pai aparecem sem a mesma checagem obrigatória para a cível. Para PJ, a norma prevê busca pela raiz do CNPJ, abrangendo matriz e filiais. [JavaScript público](https://certidoes.tjrr.jus.br/assets/index-DY3eTzaD.js) · [Portaria 8/2025, arts. 5 e 6](https://diario.tjrr.jus.br/dpj/dpj-20250606.pdf#page=3)
- **Custo, prazo e entrega.** Gratuita pela internet para o próprio pesquisado. Para pedido de terceiro, a portaria prevê recolhimento prévio de custas. O formulário confirma o registro da solicitação e informa que o PDF será processado e enviado por e-mail. A norma prevê emissão automática e, para a via não automática, prazo de 5 dias úteis, excluído o dia do pedido e contado do deferimento quando aplicável. [JavaScript público](https://certidoes.tjrr.jus.br/assets/index-DY3eTzaD.js) · [Portaria 8/2025, arts. 3 e 8](https://diario.tjrr.jus.br/dpj/dpj-20250606.pdf#page=2)
- **Quando há processo.** A portaria prevê certidão positiva para processos das classes dos Anexos IV e V, com número, classe e juízo dos processos em trâmite. No formulário, um retorno HTTP 403 na solicitação aciona um aviso de processo em trâmite com orientação para pedir a certidão ao Distribuidor por e-mail ou presencialmente. Esse tratamento genérico do cliente deixa sem confirmação o motivo de um eventual 403 e quando a positiva sai pelo fluxo automático. [Portaria 8/2025, arts. 18–20](https://diario.tjrr.jus.br/dpj/dpj-20250606.pdf#page=6) · [JavaScript público](https://certidoes.tjrr.jus.br/assets/index-DY3eTzaD.js)
- **Validade e conferência.** O portal informa validade de 60 dias e autenticação por até 90 dias. A conferência usa o código de verificação do documento na tela pública. A norma indica validação no SEI para certidões expedidas pelos setores competentes por essa ferramenta. [Verificar certidão](https://certidoes.tjrr.jus.br/verificar) · [JavaScript público](https://certidoes.tjrr.jus.br/assets/index-DY3eTzaD.js) · [Portaria 8/2025, art. 10](https://diario.tjrr.jus.br/dpj/dpj-20250606.pdf#page=4)
- **Uso por terceiros e robôs.** A política exige aceite e veracidade, limita o uso da certidão à finalidade informada e descreve o captcha como controle para distinguir pessoas de robôs. Para o pedido ao Distribuidor por procurador, o formulário orienta anexar a procuração. A política examinada explicita esses controles, sem autorização expressa para integrar um robô. [Política de Privacidade](https://certidoes.tjrr.jus.br/privacidade) · [JavaScript público](https://certidoes.tjrr.jus.br/assets/index-DY3eTzaD.js) · [Portaria 8/2025, arts. 3 e 4](https://diario.tjrr.jus.br/dpj/dpj-20250606.pdf#page=2)

### API vista no JavaScript público

Base `https://certidoes.tjrr.jus.br/api/v1`, cliente Axios e corpo JSON. `POST /certidoes` envia `tipoCertidao` (`PRIMEIRO_GRAU_CIVEL` ou `SEGUNDO_GRAU_CIVEL`), `tipoPessoa` (`FISICA` ou `JURIDICA`), `nome`, `cpfCnpj`, `email` e os campos de PF quando preenchidos. O cliente lê `solicitacaoId` e `message`. `POST /certidoes/verificar` recebe `codigoVerificacao`. A configuração de login e dos tipos públicos vem de `GET /configuracoes-sistema`. O cliente prevê sessão autenticada e o cabeçalho `X-Captcha-Token` para o fluxo público com captcha. [JavaScript público](https://certidoes.tjrr.jus.br/assets/index-DY3eTzaD.js)

## Não medido

Configuração efetiva de Gov.br, captcha e tipos públicos, exigências adicionais do servidor, valor e forma de cobrança de terceiros, tempo real de entrega, alcance da positiva automática para PF/PJ e conferência de um documento. A leitura do contrato veio dos arquivos públicos e da norma.

**Viabilidade para PF e PJ — depende.** Antes de implementar, obter do TJRR confirmação do canal autorizado para terceiros, das custas e da rota de emissão positiva. Os dados de nascimento, filiação e naturalidade pesam no caso do vendedor PF.
