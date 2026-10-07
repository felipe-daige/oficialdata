---
status: concluido
atualizado: 2026-10-06
owner: OficialData
tags: [provedor, tjto, sproc, historico, processos]
---

> **Memória do tribunal:** [TJTO](../tribunais/tjto.md) reúne processos, certidões, próximos passos e lacunas. Este diretório mantém o contrato técnico e seu ledger.

# TJTO — SPROC histórico cível

## Documentos neste diretório

- [Catálogo](catalogo.md): fonte, escopo e custo.
- [Smokes](smokes.md): provas reais, testes e ativação.

## Contrato medido e ativo em 2026-10-06

O [Portal TIC do TJTO](https://www.tjto.jus.br/tic) aponta o SPROC. A entrada
`http://sproc.tjto.jus.br/sprocinter/paginas/logon.asp` oferece consulta pública sem login em
`/SPROCNEWCONSULTAS/sprocprincipal.htm`. HTTPS falhou no handshake nesta medição; o conector
usa HTTP, com origem fixa e sem seguir redirects. Não é e-SAJ. A herança de
`EsajProcessosFonteBase` reutiliza somente o envelope de resultados.

Base: `http://sproc.tjto.jus.br/SPROCNEWCONSULTAS/Juridico/`. HTML Windows-1252,
ASP/VBScript; parser DOM converte o texto para UTF-8 e preserva o HTML original no comprovante.

| Operação GET | Caminho | Parâmetros medidos |
|---|---|---|
| Descobrir cadastros cíveis | `ResConProcParte_Certidao.asp` | `TXT_NOMEPARTE`, `Natureza=2` |
| Continuar cadastros | mesmo caminho | anteriores + `TipoOperacao=3`, `NRAbsolutePage=<página anterior>` |
| Primeira relação de uma parte | `ResConProc01_Certidao.asp` | `TXT_PARAM1=<id>`, `TXT_PARAM2=`, `TXT_SOURCE=ResConProcParte`, `CMB_NUMMOV=99`, `CHK_PARTE=` |
| Continuar processos | `ResConProc01.asp` | anteriores + `TipoOperacao=3`, `NRAbsolutePage=<página anterior>` |
| Ficha | `ResConProc02.asp` | `TXT_PARAM1=<protocolo>`, `TXT_PARAM2=<recurso>`, `TXT_SOURCE=ResConProcNum`, `CMB_NUMMOV=99`, `CHK_PARTE=` |

`TXT_NRAbosolutePage` (grafia da origem) confirma a página atual. O próximo botão desabilitado
encerra a leitura. Total visível aparece na primeira página; comentários HTML da continuação
não são autoridade. Repetição de página, total divergente, relação incompleta, login ou erro
retornam `retry`, nunca negativa. Limites operacionais: 50 páginas de cadastros, 100 páginas por
relação e 240 segundos no conjunto; ultrapassar limite também impede concluir ausência.

Busca PJ exige **CNPJ exato e razão social entre 5 e 40 caracteres**. Nome só descobre os
cadastros; o documento publicado confirma a identidade, inclusive no cabeçalho da relação.
Filiais e cadastros sem documento não são atribuídos à matriz. Nenhum cadastro confirmado
retorna `indeterminado`; variantes nominais/documentos ausentes impedem prometer exaustividade.

Protocolo direto: `YYYY.NNNN.NNNN-D/R`, exemplo `2009.0005.5892-8/0`. Não aceita URL arbitrária
nem CNJ. A ficha deve corresponder ao protocolo solicitado. A relação traz todos os registros
confirmados, com a primeira ficha detalhada e `fichas_truncadas` explícito para as demais.

## Integração e limites

- Fonte `tjto_sproc_historico`; provider `tjto_sproc`; slug `tjto-sproc/historico`.
- Gate `TJTO_SPROC_HABILITADO`, default **false**, ligado no ambiente de produção homologado.
- Registro em `FonteRegistry`, `ProviderResolver` e catálogo PJ; depende da razão social do alvo.
- `registrosDe()` vazio preserva o histórico no resultado: não persiste no acervo operacional, não roteia CNJ, não oferece
  acompanhamento no resultado. Não implementa descoberta apenas por documento ou por OAB.
- Público medido: histórico **cível PJ**. CPF, criminal e correspondência com CNJ atual não homologados.
- Protocolo por número validado na camada do provider; a busca global por número CNJ não o oferece.
- Origem gratuita, sem solver/login. A política comercial vigente continua no catálogo.
- Sem migration, rota ou alteração no Chrome compartilhado/rpa-1.

Isso amplia o TJTO além do [eproc de 1º/2º graus](../tjto-eproc/README.md), mas **não entrega o
tribunal inteiro**. SEEU segue bloqueado pelo WAF; SICAP judicial sem consulta localizada.
Nenhuma evidência confirmou e-SAJ no inventário medido.

## Validação e log

- [x] Fase 1: contrato positivo, paginação completa e identidade documental medidos antes do código.
- [x] Fonte, parser, fixture real e testes no banco isolado eproc.
- [x] Gate ligado, smokes sem override e três workers renovados.
- [x] Resultado real renderizado em 390/1440 px, claro/escuro, sem overflow; histórico sem CTA de monitoramento.
- 2026-10-06 — Histórico SPROC publicado: INSS matriz 372 processos/19 páginas, primeira ficha 43 atos; protocolo direto 22 atos. SEEU/SICAP continuam pendentes.
