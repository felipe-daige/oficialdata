---
status: em-andamento
atualizado: 2026-11-26
owner: OficialData
tags: [provedor, evidencias, prefeituras]
---

# Prefeituras — seletor municipal — provas e smokes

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

## 2026-10-15 — identidade visual municipal, sem smoke fiscal

Acervo de 73 municípios distintos (InfoSimples + Piumhi/WebCidadão) associado por cidade + UF no resultado. Originais públicos de brasões/marcas baixados do Commons e de portais oficiais; URLs, dimensões e hashes em `resources/data/marcas-cnd.json`. Validação compartilhada: 72 testes/630 asserções, Chromium desktop/celular claro/escuro e decodificação das 100 imagens estaduais/municipais; evidências privadas em `assets-privados/marcas-cnd-20261015/`. Custo de consulta fiscal/origem/solver: R$ 0; nenhuma CND emitida, chamada InfoSimples ou WebCidadão executada. Cobertura operacional, gates e contratos preservados; essa revisão não homologa o serviço.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/marcas-cnd-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/marcas-cnd-20261015`.

## 2026-11-26 — Tributos Web, Vila Velha: certidão negativa de imóvel (pedido, sem emissão)

Operação: aba `tabCertNegImovel` de `https://tributacao.vilavelha.es.gov.br/tbw`, com inscrição
inexistente de propósito (`000000000`), para não consultar imóvel de terceiro. Captcha de imagem
resolvido pelo CapSolver (`ImageToTextTask`) na primeira tentativa; POST `fastSubmit` ao servlet
respondeu `false¬Nenhum cadastro foi encontrado.` Com captcha errado de propósito, a resposta foi
`false¬Texto da imagem incorreto.`, o que prova que o captcha foi conferido. Tempos: página 0,3 s,
captcha 0,9 s, envio 0,3 s. Custo: um captcha, ~US$ 0,0008; origem gratuita. Cariacica e Serra
conferidas só por GET da aba (R$ 0): mesma aba e campos; o HTTPS de Serra falhou na verificação
da cadeia de certificado. Limitação: sem inscrição real, não houve `true¬{id}`, PDF nem recusa por
débito. Evidência privada: scratchpad da sessão, não versionada. Contrato: [tributos-web.md](tributos-web.md).
