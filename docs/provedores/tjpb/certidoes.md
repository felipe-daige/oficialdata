---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [judicial, tribunal, tjpb, certidao]
---

# TJPB — distribuição cível para PF e PJ

[Visão geral](README.md) · [Estados](../tribunais/estados.md)

## Medido em 31/12/2026

- **Portal e bloqueio.** A [abertura do portal institucional](https://www.tjpb.jus.br/) às 20h18 BRT devolveu **HTTP 403**. O índice público identificou o [CERTO — Certidões Online](https://app.tjpb.jus.br/certo/paginas/publico/areaPublica.jsf) em host próprio, e esse serviço devolveu **403** às 20h20 BRT. A abertura da página de [normas judiciais da Corregedoria](https://corregedoria.tjpb.jus.br/web/corregedoria/legislacao/codigo-de-normas-cgjpb-judicial) devolveu **403** às 20h21 BRT. As três respostas tinham `cf-mitigated: challenge`. O acesso foi interrompido em cada host ao primeiro 403. O tipo de captcha do formulário permanece desconhecido.
- **Formato da API.** Os endereços públicos indexados são rotas `.jsf`. A resposta 403 impediu a leitura do formulário e do JavaScript do CERTO. Método de envio, parâmetros, sessão e retorno da emissão ficaram sem evidência. [Entrada CERTO](https://app.tjpb.jus.br/certo/paginas/publico/areaPublica.jsf) · [Solicitação publicada pela Corregedoria](https://corregedoria.tjpb.jus.br/categoria/comunicado-extrajudicial/)

## Documentação oficial indexada, consultada em 31/12/2026

- **PF e PJ.** O aviso indexado do CERTO orienta PF e PJ a usar os dados do comprovante de inscrição da Receita Federal. A notícia sobre o Ato 16/2010 cita finalidade, nome, endereço, filiação, CPF e data de nascimento para PF. Essa lista é histórica. O formulário vigente e os campos específicos de PJ não puderam ser lidos. [Aviso CERTO](https://app.tjpb.jus.br/certo/paginas/publico/areaPublica.jsf) · [Notícia do Ato 16/2010](https://www.tjpb.jus.br/w/di%C3%A1rio-da-justi%C3%A7a-publica-ato-que-disciplina-a-gratuidade-de-certid%C3%B5es-2)
- **Custo, entrega e positiva.** O TJPB anunciou gratuidade para o nada consta cível no Ato 16/2010. A notícia sobre os primeiros meses do CERTO descreve negativa de download imediato e análise pelo Telejudiciário em caso de positiva, homonímia ou segredo de justiça. A notícia do TJPB Cidadão descreve recuperação no app por protocolo e CPF. Prazo, custo atual e entrega nos casos analisados não puderam ser confirmados. [Ato 16/2010](https://www.tjpb.jus.br/w/di%C3%A1rio-da-justi%C3%A7a-publica-ato-que-disciplina-a-gratuidade-de-certid%C3%B5es-2) · [Notícia sobre o CERTO](https://www.tjpb.jus.br/w/telejudici%C3%A1rio-emite-15.265-certid%C3%B5es-online-pelo-sistema-certo-em-quatro-meses-de-funcionamento-1) · [Notícia do app oficial](https://www.tjpb.jus.br/w/veja-como-%C3%A9-f%C3%A1cil-obter-certid%C3%B5es-e-outros-servi%C3%A7os-da-justi%C3%A7a-estadual-no-aplicativo-tjpb-cidad%C3%A3o-1)
- **Território.** O Telejudiciário divulga um serviço de certidão estadual e a notícia do CERTO descreve unificação das bases processuais. O alcance de cada certidão cível por comarca e a inclusão de 1º e 2º graus ficaram sem confirmação. A referência do Telejudiciário a informações processuais dos dois graus é de outro serviço da mesma página. [Telejudiciário](https://corregedoria.tjpb.jus.br/web/guest/servicos/telejudiciario) · [Anúncio da unificação](https://www.tjpb.jus.br/w/certid%C3%B5es-de-natureza-c%C3%ADvel-j%C3%A1-podem-ser-acessadas-de-forma-online-1)

## Não medido

Login, captcha do formulário, campos obrigatórios vigentes de PF e PJ, cobertura cível por grau e comarca, validade e mecanismo de autenticação da certidão, entrega por e-mail, prazo de análise da positiva e termos específicos de uso por robô ou terceiro. A [rota divulgada para recuperação](https://app.tjpb.jus.br/certo/paginas/publico/recuperarCertidao.jsf) indica recuperação de documento. Os requisitos próprios da conferência de autenticidade ficaram sem evidência.

**Viabilidade PF/PJ: depende.** O CERTO bloqueou a abertura na medição. Para reavaliar, obter do Telejudiciário a documentação atual de emissão e conferência e a indicação de um canal permitido para integração.
