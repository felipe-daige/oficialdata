---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [judicial, tribunal, tjrn, certidao]
---

# TJRN — distribuição cível para PF e PJ

[Visão geral](README.md) · [Estados](../tribunais/estados.md)

## Medido em 31/12/2026

- **Portal.** A [ficha Cível do TJRN](https://www.tjrn.jus.br/certidoes/certidao-de-acoes-e-execucoes-civeis-e-fiscais/) ainda aponta para o Sistema Unificado. Os links antigos em `apps.tjrn.jus.br` deram HTTP 301. Nas URLs finais, [solicitar](https://certidoes.tjrn.jus.br/f/public/form.xhtml), [acompanhar](https://certidoes.tjrn.jus.br/f/public/list.xhtml) e [validar](https://certidoes.tjrn.jus.br/f/public/index.xhtml) deram HTTP 200 com aviso de indisponibilidade. O aviso encaminha o público ao aplicativo **Justiç@RN**, para solicitar e baixar a certidão.
- **PF e PJ, conforme documentação.** A ficha web enumera nome, tipo de pessoa, RG, CPF, data de nascimento, nome da mãe, cidade e UF do endereço e e-mail válido. A Portaria Conjunta 25/2024, art. 1º, confirma o modelo **27 — Ações Cíveis e Execuções Fiscais** para PF e PJ e sua gratuidade. O anexo menciona a conferência do nome empresarial e do CNPJ. A lista de campos obrigatórios do app para cada tipo de pessoa ficou sem confirmação. [Ficha do TJRN](https://www.tjrn.jus.br/certidoes/certidao-de-acoes-e-execucoes-civeis-e-fiscais/) · [Portaria 25/2024](https://atos.tjrn.jus.br/files/original1112512024080266acbf339a4fd.pdf)
- **Prazos, entrega e positiva.** O aviso indica download no app. A ficha web descreve e-mail e acompanhamento por CPF, número do pedido ou da certidão. A Portaria 25/2024 prevê **até 10 dias corridos para análise**, com cancelamento do pedido após 30 dias. Para o modelo 27, o anexo manda incluir os processos em andamento em que os dados coincidam e a parte esteja no polo passivo, após análise. A comarca determina a unidade de análise, com Natal responsável pelos pedidos de fora do RN. O alcance territorial da pesquisa do modelo 27 ficou sem confirmação. [Aviso](https://certidoes.tjrn.jus.br/f/public/form.xhtml) · [Ficha do TJRN](https://www.tjrn.jus.br/certidoes/certidao-de-acoes-e-execucoes-civeis-e-fiscais/) · [Portaria 25/2024, art. 2º e anexo, item I](https://atos.tjrn.jus.br/files/original1112512024080266acbf339a4fd.pdf)
- **Segundo grau.** A Portaria Conjunta 26/2019 institui a certidão cível de 2º grau para PF e PJ, com feitos originários e recursais do TJRN, opções de polo, validade de **30 dias** e conferência por qualquer interessado. O art. 3º lista nome, nacionalidade, CPF ou CNPJ, RG, órgão expedidor, estado civil, filiação e endereço, sem separar os campos por tipo de pessoa. O ato prevê emissão imediata para pedido próprio comum e atendimento presencial em caso de provável homonímia, possível positiva ou inconsistência. Prevê isenção para PF e deixa o custo de PJ desse fluxo sem confirmação nesta leitura. A oferta do modelo no app ficou sem confirmação. [Portaria 26/2019, arts. 1º a 3º e 5º](https://atos.tjrn.jus.br/files/portaria%20conjunta%20n%C2%BA%20026-2019-tjrn.pdf)
- **Conferência.** A ficha web instrui usar número da certidão e código de autenticação. O link oficial de conferência exibiu o mesmo aviso do app. [Instruções do TJRN](https://www.tjrn.jus.br/certidoes/certidao-de-acoes-e-execucoes-civeis-e-fiscais/#C_wzndkR8y) · [Validador indicado](https://certidoes.tjrn.jus.br/f/public/index.xhtml)

## Não medido

Login e captcha do app, obrigatoriedade efetiva de campos PF/PJ, prazo e entrega em operação, validade do modelo 27, abrangência do 1º grau e eventual emissão conjunta com o 2º, e termos próprios do serviço sobre robô ou solicitação por terceiro. O HTML da rota de emissão continha o aviso, sem formulário ou JavaScript do emissor. Formato da API do app e validação efetiva ficaram sem evidência.

**Viabilidade PF/PJ: não pelo portal web medido.** Para reavaliar, obter documentação oficial do canal atual, com cobertura por grau, requisitos de identidade e condições para integração de terceiros.
