---
status: em-andamento
atualizado: 2026-10-27
owner: OficialData
tags: [judicial, tjgo, proad, administrativo]
---

# PROAD TJGO — metadados administrativos públicos

[Ficha](README.md) · [Oferta](catalogo-operacional.md) · [Ledger](projudi-smokes.md#2026-10-08--proad-publico-metadados-validados)

## Contrato e evidência

Acervo administrativo independente do Projudi judicial. O
[anúncio institucional de 04/04/2025](https://www.tjgo.jus.br/index.php/agencia-de-noticias/noticias-ccs/20-destaque/32420-tjgo-libera-consulta-publica-ao-proad-sem-necessidade-de-login)
libera consulta sem login/código para procedimentos não protegidos por sigilo. O
[formulário](https://proad-v2.tjgo.jus.br/proad/publico/consultaCodigoProcesso?semtopo=1)
separa andamentos/datas por número de inteiro teor por código. A Carta de Serviços que pede
código não substitui esse acesso público limitado, comprovado ao vivo.

GET `https://proad-v2.tjgo.jus.br/proad/publico/detalhesProcessoCodigoNumero`, parâmetros
`numeroProcesso=<15 dígitos>` e `codigoAcesso=` vazio. Controle `202402000485357`, indicado na
[Portaria 185/2024](https://www.tjgo.jus.br/images/docs/CCS/portaria.pdf): assunto PORTARIA (CGJ),
Arquivado, 21 andamentos com data/unidade, 25 metadados tipo/data de documento e um marcador
de arquivamento sem data. A captura inicial de 22 blocos incluía esse marcador; não inventar
uma 22ª movimentação datada. Documento mencionado não é original obtido. Sem login, solver,
proxy, código privado ou persistência de clientes. Sem conversão de fuso.

## Artefatos e limites

- [x] `ProadPublicoTjgoParser`/`ProadPublicoTjgoTransporte` em `app/Services/Consultas/Tjgo/`.
- [x] CLI `tjgo:proad-publico-smoke <numero>` confirmada na origem; 28 testes/443 asserções
  com egresso, Pint cinco arquivos.
- [x] Ferramenta autenticada gratuita em `/app/processos/proad-tjgo`; desde 27/10/2026 entra pela caixa única do acervo e do painel
  (15 dígitos → "Consultar PROAD", que abre `?numero_proad=` já consultando),
  consulta sob demanda sem cadastro judicial ou débito; 34 testes/474 asserções, controller
  real 21/25, revisão visual desktop/celular em claro/escuro com alternância.
- [ ] API comercial, inteiro teor e fonte/card avulso não implementados.
- [ ] Inteiro teor/código, ativos, outros assuntos, sigilo e negativas não homologados.
- [ ] Integralidade, paginação/descoberta por CPF/CNPJ/OAB/nome não comprovadas.

Egresso auxiliar `tjgo_proad_publico` direto; bloqueio/proxy recusados sem rede ou fallback.
Formulário, número divergente, assunto/autuação ausentes, data inválida, marco sem ícone de
arquivo ou link de documento desconhecido retornam inconclusivo, sem negativa ou lista após
erro. Retorno usa `numero_proad`, nunca CNJ. Datas literais mantêm frações; badge ausente não
vira Ativo; `marco_arquivamento_origem` não recebe data inventada. Flags de positivo técnico:
`originais_obtidos=false` e `integralidade_comprovada=false`. HTML bruto só em prova privada.

CLI e ferramenta autenticada não são Fonte/provider comercial registrado/card avulso.
Controller `ProadTjgoConsultaController`, rota GET limitada a 20 requisições/minuto e views
`processos/proad-tjgo`/`_proad-tjgo-resultado`; número validado antes da origem, abertura sem
consulta, código sempre vazio, prova bruta removida, HTML escapado e resposta private/no-store.
A ferramenta não persiste resultados, altera saldo ou cria processo judicial. Erro e acesso
inconclusivo não comprovam ausência. Sem API comercial, preço avulso novo ou migration.
Não solicitar documentos por URLs/códigos descobertos nem prometer cobertura integral.

## Log

- 2026-10-27 — Acesso pela caixa única de processos (acervo e painel): número de 15 dígitos
  é reconhecido como PROAD e abre a consulta. O link solto do cabeçalho do acervo saiu.

- 2026-10-08 — Coletor administrativo gratuito validado no arquivado institucional, com
  identidade e metadados defensivos; marco separado, entrega comercial pendente.

- 2026-10-08 — Ferramenta autenticada de metadados entregue sem cobrança adicional;
  controller/origem real e revisão visual nos dois temas/tamanhos comprovados no
  [ledger de entrega](projudi-smokes.md#2026-10-08--proad-entrega-autenticada-gratuita).
