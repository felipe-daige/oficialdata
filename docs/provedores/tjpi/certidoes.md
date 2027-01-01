---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [judicial, tribunal, tjpi, certidao, distribuicao]
---

# TJPI — certidão cível de distribuição

[Memória do tribunal](README.md)

## Medido em 31/12/2026

- **Portal, graus e abrangência.** Os links institucionais de 1º grau, 2º grau e certidão unificada apontam para a Plataforma Europa. O formulário público oferece `PRIMEIRO_GRAU`, `SEGUNDO_GRAU` e `AMBAS` e filtra os tipos pela instância. O Provimento Conjunto 147/2025 institui a certidão unificada com dados dos dois graus. O portal declara que o 1º grau abrange todas as comarcas do estado, sem seleção de comarca de pesquisa. O formulário pede o município do endereço do requerente. A validade territorial do documento é nacional. [Página institucional](https://www.tjpi.jus.br/portaltjpi/) · [Formulário](https://europa.tjpi.jus.br/certidao/unificada) · [JavaScript público](https://europa.tjpi.jus.br/main.060e20095920414a.js) · [Provimento 147/2025, arts. 1 e 5](https://www.tjpi.jus.br/portaltjpi/wp-content/uploads/2025/08/SEI_TJPI-6971078-Provimento-Conjunto-147.pdf)
- **Login e captcha.** O fluxo cível PF/PJ está em rota pública, com login apresentado para o fluxo de advogado. O formulário cível prevê **Google reCAPTCHA v2** obrigatório (`ngx-recaptcha2`). [Formulário](https://europa.tjpi.jus.br/certidao/unificada) · [JavaScript público](https://europa.tjpi.jus.br/main.060e20095920414a.js)
- **Campos PF e PJ.** O cliente exige tipo de certidão, grau, tipo de pessoa e CEP, logradouro, bairro, UF e município para ambos. **PF** exige nome completo, CPF, RG, órgão expedidor, estado civil e nome da mãe. Nome do pai, número e complemento do endereço aparecem sem validação obrigatória no cliente. O art. 4º da norma também enumera nacionalidade e filiação para PF. **PJ** exige razão social, CNPJ, nome do representante legal e endereço da sede. [JavaScript público](https://europa.tjpi.jus.br/main.060e20095920414a.js) · [Provimento 147/2025, arts. 2 e 4](https://www.tjpi.jus.br/portaltjpi/wp-content/uploads/2025/08/SEI_TJPI-6971078-Provimento-Conjunto-147.pdf)
- **Custo, prazo e entrega.** Gratuita on-line e presencialmente. O fluxo de sucesso abre a visualização do PDF após a resposta, sem etapa de e-mail ou protocolo no cliente. Para pedido presencial, a norma prevê até 5 dias úteis. [JavaScript público](https://europa.tjpi.jus.br/main.060e20095920414a.js) · [Provimento 147/2025, arts. 2 e 9](https://www.tjpi.jus.br/portaltjpi/wp-content/uploads/2025/08/SEI_TJPI-6971078-Provimento-Conjunto-147.pdf)
- **Quando há processo.** Pela internet sai somente a negativa, com resultado “NADA CONSTA”. Pendência judicial, segredo de justiça ou ocorrência de homônimo nas condições da norma impedem a emissão on-line. O aviso de dados insuficientes também pode indicar homonímia, de modo que ele sozinho não comprova a existência de processo. O portal orienta procurar o setor de distribuição do fórum. [JavaScript público](https://europa.tjpi.jus.br/main.060e20095920414a.js) · [Provimento 147/2025, arts. 2, 5 e 8](https://www.tjpi.jus.br/portaltjpi/wp-content/uploads/2025/08/SEI_TJPI-6971078-Provimento-Conjunto-147.pdf)
- **Validade e conferência.** 60 dias a partir da emissão, inclusive para validação eletrônica. A tela solicita número da certidão e código alfanumérico validador. [Buscar ou validar certidão](https://europa.tjpi.jus.br/certidao/buscar) · [Provimento 147/2025, arts. 3 e 6](https://www.tjpi.jus.br/portaltjpi/wp-content/uploads/2025/08/SEI_TJPI-6971078-Provimento-Conjunto-147.pdf)
- **Uso por terceiros e robôs.** Os termos do portal institucional vedam usos comerciais do conteúdo hospedado salvo permissão expressa do TJPI, e exigem autorização para uso de conteúdo restrito. O texto consultado deixa sem regra específica o acesso de robôs ao Europa. Para emissão presencial por procurador, a norma exige procuração. [Termos de uso do TJPI](https://www.tjpi.jus.br/portaltjpi/termos-de-uso/) · [Provimento 147/2025, art. 8](https://www.tjpi.jus.br/portaltjpi/wp-content/uploads/2025/08/SEI_TJPI-6971078-Provimento-Conjunto-147.pdf)

### API vista no JavaScript público

Base `https://europa.tjpi.jus.br/europa/`, cliente Angular. `GET public/certidao` carrega o catálogo (`tiposCertidaoDTO`, com `instancia`, além de `estadosCivisDTO` e `ufsDTO`). `POST public/certidao/certidao/novaCertidao` usa JSON com `tipoCertidao.id`, `tipoParte.id` (PF `1`, PJ `2`), `instancia`, `requerente`, endereço e dados cadastrais. O sucesso usa `id` e `hash`. O cliente trata `msg.mensagem` igual a `CONSTA` ou `CPJ_NEGATIVA` com avisos próprios. A conferência usa `GET public/certidao/certidao/get?idCertidao={id}&hash={hash}` e a visualização usa `POST public/document-templates/gerar-pdf` com resposta binária. [JavaScript público](https://europa.tjpi.jus.br/main.060e20095920414a.js)

## Não medido

Tipos efetivamente retornados pelo catálogo para cada grau, validações do servidor, tempo real até o PDF, emissão PF/PJ e conferência com documento real. Permissão específica para integração automatizada ou uso comercial de certidões do Europa ainda precisa de confirmação do TJPI. O Provimento 147/2025 revogou expressamente o Provimento 53/2015, que ainda aparece na Carta de Serviços. [Carta de Serviços](https://www.tjpi.jus.br/portaltjpi/wp-content/uploads/2023/04/Carta-de-Servicos-ao-Cidadao-A4.pdf) · [Provimento 147/2025, art. 11](https://www.tjpi.jus.br/portaltjpi/wp-content/uploads/2025/08/SEI_TJPI-6971078-Provimento-Conjunto-147.pdf)

**Viabilidade para PF e PJ — não pelo fluxo web medido, para emissão autônoma.** O formulário exige reCAPTCHA e o canal público emite somente negativas. O próximo passo é verificar com o TJPI se existe canal autorizado para integração com o Europa e quais tipos e graus ele cobre.
