---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, trf5]
---

# TRF5 — provas e smokes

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

## 2026-11-01 — revisão local da relação documental por revenda

`Trf5ProcessosFonte` usa `lista_processos_encontrados` e drill `primeiro_processo_listado`,
fora de `FonteProcessual`. Prova positiva CNPJ não localizada nos ledgers examinados nesta
rodada; ausência desta referência não prova que nunca foi testada. Localizar artefato pago
existente antes de propor novo smoke com operação, alvo autorizado e orçamento. Sem consulta,
gasto, ativação ou nova promessa de cobertura.

## 2026-11-15 — PJe consulta pública por documento, egresso de produção (R$ 0,00)

Frente: lacuna federal da busca processual nacional. Medido pelo núcleo `PjeLegadoPortaisProvider`
com config injetada em memória (nenhuma fonte criada ou ligada), mais um Chrome honesto no `rpa-1`.

- **Os dois graus mudaram de caminho:** `pje{1,2}g.trf5.jus.br/pje/…` responde `302` para
  `/pjeconsulta/ConsultaPublica/listView.seam`, com `executarReCaptcha(){ if (false) …}` — a mesma tela
  do TJCE/AP/MA/RO. Corrige o "TRF5 sem `executarReCaptcha()`" de `plataforma/rpa/pje-consulta-publica.md`.
- 🟢 **2º grau:** CNPJ do Banco do Brasil → `sucesso`, 30 linhas com o aviso de corte, partição por data
  funcionando, ficha com trilha; CEF idem (30, 4 buscas). Datacenter direto, ~4–16 s.
- 🔴 **1º grau:** a relação declara "30 resultados encontrados" e **renderiza só a 1ª linha**, cortada
  no título (sem partes nem última movimentação). Igual pelo HTTP e pelo **navegador real** — defeito da
  origem, não do transporte. Por número abre normal (3,1 s, ficha com polos). CNPJ próprio → vazio legível.
- **Terceiro host** `pje.trf5.jus.br/pjeconsulta`: PJe antigo, só a opção "TRF 5ª Região", captcha de
  imagem — não medido além do GET.
- **`cp.trf5.jus.br/cp/`** (consulta clássica): `200` do datacenter, sem captcha, rádio CPF/CNPJ e abas
  TRF5 · JFAL · JFCE · JFPB · JFPE · JFRN · JFSE. O POST montado à mão devolveu "Erro ao efetuar a
  consulta" e o clique no navegador não submeteu; contrato do POST ainda não capturado.

## 2026-11-15 — 2º grau ligado: CPF em laço fechado (R$ 0,00)

Fonte `trf5_pje_segundo_grau` (portal `pje_legado.portais.trf5`, só `segundo-grau`). Relação do Banco do
Brasil no 2º grau (30 linhas, 45 s com fichas) → 19 partes PF não advogadas com CPF impresso na ficha →
três buscas por esses CPFs no mesmo grau devolveram o processo de origem (1, 2 e 1 processos; ~3 s cada).
CPFs não registrados aqui. O 1º grau segue fora (relação de uma linha só, ver entrada anterior).

## 2026-11-16 — 1º grau: consulta clássica, divisão por data e número (R$ 0,00)

- **`cp.trf5.jus.br/cp/` (consulta clássica, sem captcha):** só o acervo ANTIGO por número (um `0…` de 2007
  abriu, 71 KB; um PJe `08…` deu "inexistente"). Busca por CPF/CNPJ e por nome devolve "Erro ao efetuar a
  consulta"/"Erro ao consultar***" em todas as variações de campo testadas. O JS do formulário vem de
  `http://portal.trf5.jus.br`, que não responde do nosso egresso nem carrega em página `https`.
- **PJe 1º grau, filtro de data:** funciona — o total do BB muda com a janela (30+ sem filtro, 25 em 10–14/11/2026,
  16 em 1990–2015). Mas a relação segue renderizando UMA linha, e ela **não é a mais antiga**: a janela a
  partir de 2015 trouxe primeiro um processo distribuído em 04/2026. "Descascar" (ler a 1ª, avançar a janela)
  pularia processos; dividir ao meio fecha só para quem tem 1–2 processos dentro do tempo de uma consulta.
- **Decisão:** `trf5_pje_primeiro_grau` só por NÚMERO (3,3 s com ficha, vara e movimentos), no motor/monitoramento,
  fora da vitrine e da varredura. O roteador leva número de vara ao 1º grau e o originário `0000` ao 2º, e o
  monitoramento acompanha entre os graus.
