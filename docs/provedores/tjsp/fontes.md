---
status: em-andamento
atualizado: 2026-10-17
owner: OficialData
tags: [judicial, tribunal, tjsp]
---

# TJSP — inventário de fontes

[Visão geral](README.md)

## Descoberta com cursores por acervo — 17/10/2026

`EsajProvider` aceita `acervo` somente se for o caderno principal ou o Colégio declarado no
destino. `somente_relacao=true` não abre fichas adicionais nem movimentações sob demanda.
`sem_custo=true` exige documento, relação e acervo explícito; recusa egresso tarifado, captcha
que exigiria solver e consulta implícita de controle para zero inicial. O vazio do zero no 2º
grau fica `documento_nao_indexado`, sem negativa. Não foi demonstrado teto novo de 2º grau.

Na página1 sem acervo explícito, a mescla legada traz `acervos` com status, validade, página e
total independentes; `parcial` informa falha ou páginas remanescentes. Páginas2+ legadas continuam
das Câmaras: nunca percorrem o Colégio. A enumeração nova usa uma sequência própria por caderno.
`pagina_publicada` é lida do HTML, separada da página solicitada. Clamp medido no Colégio/USP:
página além do fim repete exatamente a última; só esse caso comprovado é aceito como fim.

Comandos, dentro do container:

```bash
# Prévia sem rede/escrita; INSS é controle institucional conhecido, não documento do cliente.
php artisan tjsp:enumerar-relacao 29979036000140 --acervo=cposg --execucao=inss-20261017 --paginas=3
# Adicionar --executar autoriza até três leituras diretas gratuitas; repetir retoma o checkpoint.
php artisan tjsp:estrutura-vigilancia
# --aplicar instala apenas delta aditivo da migration 2026_07_31_000003; não liga gates.
```

Checkpoint e capturas sanitizadas: `assets-privados/tjsp-vigilancia-20261017/<execucao>/<acervo>/`.
Os arquivos criados no app estão no filesystem do container: copiar para o diretório privado do
host antes de qualquer substituição do container. JSON usa whitelist e HTML remove scripts,
inputs, metadados, URLs/atributos de credencial e conteúdo oculto de formulários; hashes original
e sanitizado são separados. Não há contratação, débito de usuário ou envio pelo comando.

Motor novo e alertas permanecem desligados por gates próprios. Seu orçamento de páginas é
`paginas_por_varredura` (máximo3), sem elevar o limite existente. Cada execução registra
descobertas por documento e grau, sem fronteira global de IDs. Nome é candidato, inclusive PJ;
o complemento nominal não homologa identidade nem continuidade histórica do índice. Acesso
documental eproc continua uma dependência, sem contrato inventado por mocks.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjsp](../../../app/Services/Consultas/Fontes/Advocacia/TjspPedidoCertidaoFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel_2grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspCertidaoCivelSegundoGrauFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_eproc](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalEprocFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_2grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalSegundoGrauFonte.php) | `requerimento_email` | Certidão | não | — | — / — / — |
| [certidao_tjsp_falencias](../../../app/Services/Consultas/Fontes/Advocacia/TjspFalenciasFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_inventarios](../../../app/Services/Consultas/Fontes/Advocacia/TjspInventariosFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelDistribuicaoFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_execucao_penal](../../../app/Services/Consultas/Fontes/Advocacia/TjspExecucaoPenalFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_falencias_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspFalenciasDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_inventarios_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspInventariosDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelDistribuicaoDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_execucao_penal_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspExecucaoPenalDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelEprocDiretaFonte.php) | `eproc_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel_2grau_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelSegundoGrauEprocDiretaFonte.php) | `eproc_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_eproc_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalEprocDiretaFonte.php) | `eproc_certidoes` | Certidão | sim | — | — / — / — |
| [tjsp_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEsajPrimeiroGrauFonte.php) | `esaj` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjsp_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEsajSegundoGrauFonte.php) | `esaj` | Processos / descoberta | sim | 2 | sim / sim / sim |
| [tjsp_eproc_distribuicao](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocDistribuicaoFonte.php) | `eproc_distribuicao` | Processos / descoberta | sim | 1, 2 | não / sim / não |
| [tjsp_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspPrimeiroGrauFonte.php) | `infosimples` | Processos / descoberta | sim | 1 | sim / sim / — |
| [tjsp_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspSegundoGrauFonte.php) | `infosimples` | Processos / descoberta | sim | 2 | sim / sim / — |
