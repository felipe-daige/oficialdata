---
status: em-andamento
atualizado: 2026-10-27
owner: OficialData
tags: [judicial, tjmg, pje, contrato]
---

# TJMG — consulta pública do PJe 1.x (contrato)

[Visão geral](README.md) · [Fontes](fontes.md) · [Smokes](smokes.md)

Medido em 2026-10-23, R$ 0 (sem captcha, sem login), do IP de produção, sem proxy.
Implementação: `TjmgPjeProvider` sobre o núcleo `App\Services\Consultas\PjeLegado\RichFacesPje`
(o mesmo do PJe 1.x do TJBA e do TRF1). Fonte: `tjmg_pje_processos` (`TjmgPjeProcessosFonte`).
Desde 2026-10-24 provider e fonte herdam de `PjeLegadoPorNumeroProvider` e `PjeLegadoNumeroFonteBase`,
a base comum com o [PJe do TJCE](../tjce/pje.md); a requisição que perde a conexão é repetida (3×) em
vez de reler a ficha inteira.

## Por que existe

O TJMG migra o PJe para o eproc comarca a comarca, **com o mesmo número** (`5…`). Até migrar, o
processo só existe no PJe: o eproc responde `retry` à busca por esse número e o monitoramento
mostrava "o tribunal não respondeu" para sempre. Caso que abriu a frente: três execuções fiscais de
Ouro Fino (`5000997-28.2026`, `5001619-10.2026`, `5001651-15.2026`) monitoradas desde 21/09/2026
sem nenhum andamento lido; no PJe, as três estavam com atos de outubro.

## Escopo

- **Só por número, só 1º grau.** Busca por CPF/CNPJ fica de fora de propósito: a relação do PJe para
  em 30 processos, os mais antigos, sem paginar — o que tirou as leituras do PJe do projeto em
  2026-09-14 (commit `ce366c97`). Isso não atinge a busca por número.
- Liberada em `advocacia.fontes_publicas_liberadas` para o motor; **fora da vitrine**
  (`advocacia.grupos.processual`) e fora da vigilância por documento.
- 2º grau do PJe do TJMG não foi medido.

## Roteamento entre PJe e eproc

- O número decide (`FonteReconheceNumero`): a fonte do PJe reconhece o sequencial `5…` e quem está
  marcado `pje`; o eproc do TJMG não declara o contrato e fica com todo o resto (`1…`, numeração
  antiga, migrados). Desligado o PJe, tudo volta ao eproc.
- Migrado: a ficha do PJe registra **"Migrada a tramitação do processo do sistema eletrônico
  originário para o outro sistema eletrônico"** (sem nomear o destino). `MigracaoDeSistema` lê a
  frase como `eproc`, a gravação marca `extras.migrado_para = eproc` e a varredura seguinte vai ao
  eproc. A marca sobrevive à leitura no eproc (`PersistenciaProcessos`, 27/10/2026): antes, a ficha do
  eproc regravava `extras` sem ela e a varredura seguinte voltava ao PJe.
  A troca também não vira alerta (27/10/2026): a primeira leitura no eproc não gera "Mudança de vara"
  por diferença de escrita e grava como histórico os atos do PJe que o eproc reescreve como
  "Juntado(a) - … - ID no PJe" ([ledger](smokes.md)).
  Medido: `5003496-19.2025` (06/07/2026) e `5007521-64.2019.8.13.0079` (24/07/2026). Também
  existe "Juntada de Petição de certidão de erro de migração" (`5001651-15.2026`, 18/09): o processo
  ficou no PJe.
- PJe sem o número devolve a vez ao eproc (`TribunalRouter::outrosSistemas`).
- Sem número (preço e cobertura por tribunal), o destino continua sendo o eproc: o PJe é registrado
  depois dele.

## Transporte

- `https://pje-consulta-publica.tjmg.jus.br`, rotas sob `/pje`. `pje.tjmg.jus.br/pje/ConsultaPublica/…`
  responde `302` para esse host.
- IPv4 forçado (mesma cautela do TRF1; IPv6 não medido). UA de navegador + `Accept-Language: pt-BR`.
  Sessão (`JSESSIONID`) por cookie; uma sessão nova por busca e outra pela ficha.
- Tempo medido: formulário 0,2 s; busca por número 0,7–0,8 s; ficha 0,8–2,1 s com a paginação.
- Limite de 60 s por requisição (`TJMG_PJE_TIMEOUT`); queda de conexão repete a requisição até 3 vezes.
  Cada queda vai ao log como `pje.transporte.queda` (portal, caminho sem sessão, tentativa, segundos,
  código cURL; 27/10/2026, núcleo comum do PJe 1.x). Perto de 60 s = requisição presa até o limite.

## Busca

1. `GET /pje/ConsultaPublica/listView.seam` — página com `<form id="fPP">`, ISO-8859-1.
2. `POST` no `action` do `fPP` com **todos os campos do formulário** mais:
   - `fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso` — CNJ com máscara;
   - o botão lido de `executarPesquisa` (`fPP:j_id261` em 2026-10-23), `AJAXREQUEST=_viewRoot`,
     `AJAX:EVENTS_COUNT=1`.
3. Captcha: reCaptcha carregado e **desligado** (`function executarReCaptcha() { if (false) {…} executarPesquisa(); }`).
   Se o `if (false)` sumir, a busca falha (sem POST) em vez de afirmar ausência.

## Resposta

- Achado: `table#fPP:processosTable` com uma linha; rótulo `1 resultados encontrados`; o número sai da
  linha e precisa ser o pedido (outro número = `retry`).
- **Vazio: tabela vazia, rótulo `resultados encontrados` sem número e `rich-messages` VAZIO.** O TJMG
  não escreve frase de vazio (o TRF1 escreve "Sua pesquisa não encontrou nenhum processo
  disponível."). Qualquer mensagem é tratada como falha e nunca vira "não encontrado".
- Ficha: link `DetalheProcessoConsultaPublica/listView.seam?ca=<hash>`, abre fora da sessão da busca.

## Ficha

- **Apresentação (25/10/2026):** os polos persistidos são `ativo`/`passivo`. `PolosProcesso` reconhece essas chaves e separa nome, documento mascarado e advogados intercalados (`… (REQUERENTE), … (ADVOGADO)`). A ficha mostra logo TJMG, sistema, grau, foro/vara e consulta pública; migração declarada para eproc vence a fonte anterior. A correção usa dados salvos, sem nova consulta ou alteração de cobertura.
- Cabeçalho em `div.propertyView` (Número, Distribuição, Classe, Assunto, Jurisdição) e `Órgão Julgador`.
- Partes: `…processoPartesPoloAtivoResumidoList` e `…processoPartesPoloPassivoResumidoList` (ids do
  TJBA, não os `…TableBinding` do TRF1), 10 por página. Advogados vêm entre as partes; documentos
  mascarados pela origem (`02.1**.***/****-**`).
- Movimentações: `…processoEvento`, 15 por página, slider RichFaces (duas requisições a mais para 32
  atos).

## Desfechos

| Situação | Status | Observação |
|---|---|---|
| achado + ficha lida | `sucesso` | grau 1, `sistema_origem = PJe` |
| vazio confirmado | `nao_encontrado` | a varredura então pergunta ao eproc |
| mensagem, captcha religado, tabela ausente, número divergente, ficha que não fecha | `retry` | três tentativas, sem custo |
| documento, outro tribunal, slug de outro grau, desligada | `fatal` | sem sair para a rede |

## Limite conhecido

A ficha traz data e HORA de cada ato, mas a gravação guarda só a data e identifica o ato por data +
texto: atos de texto igual no mesmo dia viram um (na ficha do `5001651-15.2026`, 43 atos viram 35).
Um segundo ato igual no mesmo dia não gera alerta. Vale para toda a família PJe 1.x (TJBA, TRF1);
o eproc evita isso pelo número do evento, que o PJe não publica.

## Fora deste contrato

Busca por parte/OAB (teto de 30), 2º grau, processos sigilosos e o sistema físico/legado.
