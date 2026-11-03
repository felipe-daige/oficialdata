---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, contrato, sefaz-pe, cnd-estadual, equivalencia]
---

# PE — contrato da negativa de débitos e equivalência da substituição

[Estado/operacão](README.md) · [Catálogo](catalogo-operacional.md) · [Ledger](smokes.md)

## Fonte atualmente revendida

`sefaz/pe/certidao-debitos`, POST da API InfoSimples conforme contrato global;
nenhuma chamada paga de descoberta autorizada ou executada nesta revisão.
A [página do serviço](https://infosimples.com/consultas/sefaz-pe-certidao-debitos/)
aponta oGPF `https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal`.
Declara parâmetros `cnpj`, `cpf`, `ie`, `login_cpf`, `login_senha`, `pkcs12_cert`, `pkcs12_pass`;
retorno inclui `conseguiu_emitir_certidao_negativa`, `certidao_codigo`, `emissao_data`,
`validade_data`, `mensagem`, `titulo`, campos de identificação/cadastro. Isso é o contrato
público, não uma resposta200 histórica ou prova dos desfechos de cada identificador.
Origem, executor e chave comercial `cnd_estadual` permanecem distintos.

## Formulário GPF medido

Chrome humano preservado e loginSSO/gov.br. Form `frm_principal`, POST ao próprioGPF;
`CdTpDocIdnt`/`cdTipoDocumento`:1IE,2CNPJ,3CPF. `CdOrgaoEmissorDocIdnt`/`cdOrgaoEmissor`:
1ReceitaFederal paraCNPJ. `NuDocIdntContribuinte`/`nuDocumento`, botão `btt_emitir`,
função nativa `emitirCertidaoNegativaNarrativaDebitoFiscal`. SelecionarCNPJ provoca atualização
assíncrona antes de preencher; nenhuma chamada manual da função/token de captcha.
Um cliqueEmitir e umSalvar documento entregaram o original da amostra abaixo. Provider
Laravel automatizado atual ainda usaPortal, não esse pilotoGPF porX11. Não presumir os
mesmos campos/fluxos nem cobertura de outros identificadores. Não ler credenciais/valores
ocultos como evidência pública.

### Atualização21h — substituição equivalente, sem produtoCRF novo

Usuário definiu o alvo comercial: **reproduzir `sefaz/pe/certidao-debitos` já consumido**,
preservando cobertura e ressalvas. A frase “inválida para licitação” não bloqueia, sozinha,
a substituição de um documento equivalente. Não investigar/exigirCRF para ampliar a oferta;
só fazê-lo se o serviço histórico demonstrar essa cobertura, o que não foi demonstrado.

Contrato público reconsultado sem API paga: `cnpj`/`cpf`/`ie`, credenciais opcionais de acesso,
retorno com controle/emissão/validade/mensagem e fonte declarada exatamente noGPF já medido.
A afirmação genérica de uso em licitação na página comercial não amplia o conteúdo doPDF.
O originalGPF próprio e oPortal próprio correspondem integralmente nesta **negativaCNPJ sem
IEativa** salvocontrole/instante. Portal também entregou esse desfecho aoBrasilSalomão.
Homologado tecnicamente: dívida ativa, exigibilidade suspensa excluída, cobrança futura
reservada, identidade completaCNPJ, validade explícita30/01/2027, inválida para licitação.
Não homologado:CPF/IE, narrativa/positiva, contribuinte comIEativa, regularidade fiscal geral
ouCRF. Nenhuma diferença de cobertura com umPDF histórico da revenda foi demonstrada.

Busca ampliada a **todos os alvos do banco**, além dos doisCNPJs:18eventos do slug exato
(606/615/0, nenhum200), um resultado do lote1014 sem bloco/documentoPE, zero registros
de certidãoPE. Leitura adicional de86PDFs estaduais no arquivo privado de comprovantes
não encontrouPernambuco/SEFAZ-PE. **Não foi localizado original histórico da revenda nesse
acervo para comparação direta**; não afirmar que nunca existiu fora dele. Bloqueio concreto
remanescente: localizar entrega histórica identificável do slug contratado e comparar seu
desfecho/campos/PDF, ou confirmação verificável equivalente do contrato atual. Preservado o
caminhoPortal e sua amostraGPF, sem nova chamada paga, fallback ou troca porGCC/CRF.
API continua excluindoPE nesta manutenção, gate fechado e decisão de abertura conjunta.

Monitor passivo encerrado **21:02:57BRT**, sete amostras desde20:32:56: pontePE/SP existente
nas sete, formulárioPortal reconhecido emPE, zero emissão/login/navegação/intervenção.
Não mede autenticação atual no servidor nemTTL; não é canário funcional permanente.
Evidências em`assets-privados/sefaz-estaduais-caddi-20261102/pe-historico-local.json`
e`monitor-encerrado/`. Log02/11,21h: equivalência delimitada ao serviço vigente e acervo
pesquisado; ausência de históricoPDF continua pendência específica, licitação não é veto.

### Atualização20h25 — original do GPF comparado com o Portal

- [x] Login humano no GPF preservado. O formulário oficial oferece IE/CNPJ/CPF;
  CNPJ exige órgão emissor Receita Federal e atualização assíncrona antes do preenchimento.
  Nenhum captcha visível nesta amostra. Não presumir contrato igual ao Portal.
- [x] Um cliqueEmitir autorizado para63.112.970/0001-07, R$0, sem repetição; retorno
  “Operação concluída com sucesso” e botão oficialSalvar documento entregaram o original
  **2026.000021519833-48**,50.678bytes,02/11/2026 20:18:57,validade30/01/2027,
  SHA256`0e83325360a60075a10de1fcee21137792784bb6c6dd2d4f41118607ff3f232d`.
  Identidade/texto/visual conferidos. Texto integral igual ao originalPortal do mesmo alvo
  após substituir apenas número de controle e instante do rodapé. Ambos dívida ativa,
  sem inscrição ativa, ressalva de exigibilidade suspensa/cobrança futura e
  **Inválida para Licitação Pública**. Prova privada:`assets-privados/sefaz-estaduais-pb-api-20261102/pe-gpf-propria/`.
- [ ] Equivalência geral permanece parcial: correspondência funcional medida no endereço
  publicado pela revenda para **negativa CNPJ sem IE ativa**. Não há prova da execução do
  intermediário nem de CPF/IE/narrativa/positiva/CRF. API continua excluindoPE; gate fechado.
  AtoGPF foi interaçãoX11, não integraçãoLaravel automatizada; provider atual usaPortal.


## Reuso de navegação e monitoramento —03/11/2026

Após autenticação humana por CPF/senha às23:55 de02/11 (sem captcha/2FA segundo relato),
navegação regular no mesmo perfil alcançou o formulário Certidão Negativa às00:10 de03/11.
Não houve segundo login, alvo preenchido, Pesquisar ou documento. DOM reconhecido às00:10:38
e02:42:35, intervalo2h31m57s; desde o login observado, cerca de2h46m40s. Trata-se de DOM
carregado com ponte conectada, sem teste de autorização atual no servidor ou TTL nominal.
Recuperação interativa e acesso ao formulário foram medidos; nova emissão após ela ainda não.

Monitor5min foi atualizado para separar erro da aba antiga `/logout` do formulário Portal
reconhecido. Conserva `ERRO_RETORNO_LOGOUT` em avisos; não fecha nem apaga abas. Se houver
apenas conta reconhecida/erro sem formulário, ou outro erro/login, continua diagnóstico.
Nenhum canário emissor, navegação/renovação automática ou alarme externo independente novo.
Equivalência/desfechos/API continuam nos limites anteriores; licitação sozinha não é veto.

## Reconferência sem ato —03/11,15h25

SHA256 GPF`0e83325360a60075a10de1fcee21137792784bb6c6dd2d4f41118607ff3f232d`
e Portal`04e5658f1f0b0ad20cdc2073373a47ee072f045f7e14b8a632d8d66b7b9066bc`
continuam conferindo os originais próprios50678/50677bytes. Texto idêntico após substituir
somente números de controle/horários e normalizar espaços. Não é nova emissão.
[Página do slug](https://infosimples.com/consultas/sefaz-pe-certidao-debitos/) continua
publicando GPF e os mesmos identificadores/campos; nenhuma API paga de descoberta.

Pendências concretas preservadas: PDF histórico identificável da revenda ou confirmação
verificável do contrato equivalente; desfechos fora da negativa CNPJ sem IE ativa; recuperação
para nova operação. Não exigir CRF nem ampliar cobertura por texto comercial genérico.
SondaDOM15:24–15:26 sem formulário Portal não determina autenticação atual/TTL no servidor.
