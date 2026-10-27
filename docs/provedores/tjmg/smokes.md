---
status: em-andamento
atualizado: 2026-10-27
owner: OficialData
tags: [provedor, evidencias, tjmg]
---

# TJMG — provas e smokes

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

## 2026-10-23 — PJe 1.x por número, 1º grau (gratuito)

- **Operação:** consulta pública `pje-consulta-publica.tjmg.jus.br/pje`, do IP de produção, sem proxy,
  sem captcha (reCaptcha com `if (false)`). Custo de origem e de solver: R$ 0.
- **Achados:** `5000997-28.2026.8.13.0460`, `5001619-10.2026.8.13.0460`, `5001651-15.2026.8.13.0460`
  (Ouro Fino; 1 resultado cada, último ato 19/08, 16/10 e 19/10/2026), `5003496-19.2025.8.13.0460`
  e `5007521-64.2019.8.13.0079` (migrados, trilha congelada em 16/07 e 05/08/2026, com a frase
  "Migrada a tramitação do processo do sistema eletrônico originário para o outro sistema eletrônico").
- **Vazio:** `9999999-99.2026.8.13.0460` → tabela vazia, rótulo sem número, nenhuma mensagem.
- **Ficha:** `5003496-19.2025` com 32 atos (3 páginas), 2 partes no ativo e 7 no passivo; 0,8 s.
- **Evidência:** HTML real em `tests/Fixtures/TjmgPje/` (nomes trocados por fictícios).
- **Limites:** 2º grau do PJe e busca por documento não medidos.

## 2026-10-23 — eproc 1º grau por número de um `5…` migrado (pago, autorizado)

- **Operação:** `eproc/tjmg/primeiro-grau` com `processo = 50034961920258130460`, uma chamada,
  autorizada pelo Felipe antes de marcar o processo como migrado.
- **Resultado:** `sucesso` em 7,3 s, 47 eventos (último 15/10/2026, evento 47). Custo: R$ 0,015 (1 captcha).
- **Consequência:** `5003496-19.2025` (id 11391) e `5007521-64.2019.8.13.0079` (id 11393) marcados
  `extras.migrado_para = eproc` (`migrado_em` 2026-07-06 e 2026-07-24), lidos pelo número no eproc.

## 2026-10-23 — primeira leitura dos `5…` só no PJe (gratuita, sem cobrança ao cliente)

- **Operação:** `VarreduraProcessos::executar` direto nos ids 11403, 11404 e 11405, fora do fluxo de
  cobrança. 3 chamadas, 9 s, R$ 0 de origem, `valor_cobrado` nulo.
- **Resultado:** `sem_novidade` nos três; 37, 32 e 35 atos gravados como histórico (sem alerta);
  últimos atos 19/08, 16/10 e 19/10/2026. Próxima varredura agendada: 27/10/2026.
- **Limite observado:** a ficha do `5001651-15.2026` tem 43 atos e ficaram 35: a gravação guarda só a
  data e junta atos de texto igual no mesmo dia (5 "Expedição de carta via correio" de 21/07). Vale
  para toda a família PJe 1.x; segundo ato igual no mesmo dia não vira alerta.

## 2026-10-25 — conferência local das partes e da localização (sem consulta externa)

- Leitura dos 18 processos TJMG ativos no banco: todos tinham polos; 8 com `ativo/passivo` não eram reconhecidos na lista. Após a correção de `PolosProcesso`, os 18 têm parte ativa/passiva reconhecida. Sem regravação ou reconsulta.
- Ficha com logo TJMG, PJe/eproc, grau, foro/vara e portal do sistema; migração declarada para eproc tem precedência.
- Testes focados de partes/localização e tabela: 16 aprovados/212 asserções em banco exclusivo. Chromium: 24 cenários (TJMG PJe/eproc, TJCE e TRF1 × 1440/390/320 × claro/escuro), contraste mínimo 8,16:1 no bloco novo, foco/hover/alternância, sem overflow/erro JS. HTML sintético e rede interceptada, sem navegação ao tribunal; evidências em `assets-privados/partes-localizacao-20261025/`.
- Custo de origem/solver/cliente: R$ 0. Esta conferência não amplia a homologação judicial.

## 2026-10-27 — marca de migrado apagada pela leitura no eproc (correção de dado, sem consulta externa)

- **Achado:** a varredura de 26/10 08:00 leu o `5003496-19.2025` (id 11391) no eproc e regravou
  `extras` sem `migrado_para`/`migrado_em` (marcados em 23/10, entrada acima). Sem a marca, a varredura
  seguinte (30/10) voltaria ao PJe, de trilha congelada.
- **Correção:** `PersistenciaProcessos` passa a preservar a marca na leitura; teste em
  `TjmgPjeEprocTest`. Marca devolvida à mão no 11391 (`migrado_para = eproc`, `migrado_em = 2026-07-06`,
  só essas duas chaves); roteador conferido em produção: `tjmg_eproc_primeiro_grau`. Workers reciclados
  (PIDs novos conferidos).
- Custo de origem/solver/cliente: R$ 0.
