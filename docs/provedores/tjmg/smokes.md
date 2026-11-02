---
status: em-andamento
atualizado: 2026-11-02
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

## 2026-10-27 — varredura dos três `5…` do PJe e alertas falsos na migração (correção de dado, sem consulta externa)

- **Varredura:** os três pela `tjmg_pje_processos`, sem `sem_resposta`, R$ 0 de origem, R$ 0,40 cada ao
  cliente. `5001651-15.2026` (11405) sem novidade, segue no PJe. `5001619-10.2026` (11404) e
  `5000997-28.2026` (11403) **migraram para o eproc em 24/10**: frase lida, `migrado_para = eproc`,
  `migrado_em = 2026-10-24`. 11403 levou 163 s (os outros, 14 s e 1,8 s); causa não investigada.
- **Achado:** 04:01, a busca por documento no eproc do grupo 11389/11394 trouxe 11403 e 11404 de carona
  (já estavam no eproc); 04:02 e 06:03, a leitura por número os leu no PJe. A ficha de cada sistema
  difere só na escrita (vara com "Juízo da", classe com "[CÍVEL] … (1116)", assunto, polos), e cada
  troca gerou "Mudança de vara" (alta, **e-mail imediato**): 4 e-mails falsos ao dono da conta. O eproc
  reescreve os atos do PJe como "Juntado(a) - … - ID no PJe", e 79 atos de março a outubro entraram como
  novidade (alertas informativos 1505 e 1507, a caminho do digest das 18h).
- **Correção do dado:** os 79 atos com data até a última conhecida antes de 27/10 (44 do 11403 até
  19/08, 35 do 11404 até 16/10) marcados `historica = true`; alertas 1505 e 1507 com `notificado_em`
  preenchido (fora do digest, seguem ativos). Ficaram como novidade só os atos posteriores (4 do eproc e
  5–6 do PJe em cada um).
- **Correção do código:** troca de sistema não gera alteração cadastral, não devolve ato antigo como
  novo e não declara lacuna (`PersistenciaProcessos`, teste em `TjmgPjeEprocTest`). Sem ela, a leitura
  de 28/10 pelo eproc mandaria mais dois "Mudança de vara".
- **Aviso ao cliente:** e-mail ao operador que usa o monitoramento da conta (27/10, texto aprovado pelo
  Felipe): avisos de vara errados e já corrigidos, e o processo do TJMT em segredo de justiça fora da
  consulta pública, com a oferta de estudar acesso por credencial ou retirá-lo do monitoramento.
- Custo de origem/solver/cliente: R$ 0.

## 2026-10-27 — lentidão do PJe às 06:00 (medição gratuita, sem cobrança)

- **Achado:** às 06:00:30 a chamada ao PJe do 11403 levou 162,8 s e a seguinte (17089, mesmo lote),
  90,6 s (`fonte_chamadas` 5140 e 5141). No mesmo intervalo eproc, e-SAJ, DCP e o PJe do TJDFT
  responderam no tempo normal (0,3 a 8 s). No resto do dia o PJe do TJMG levou 1,7 a 20 s.
- **Medição (07:40, R$ 0, direto no provider, sem varredura nem gravação):** a mesma leitura do
  `5000997-28.2026` fez 7 requisições (formulário, busca, ficha e 4 páginas) em 1,8 s, nenhuma acima de
  0,6 s. Egresso direto, sem proxy.
- **Leitura:** o atraso foi do portal naquela janela. Os tempos batem com requisições presas até o
  limite de 60 s (`TJMG_PJE_TIMEOUT`) e repetidas após 3 s e 6 s: 162,8 s ≈ duas esperas de 60 s e o
  resto lento; 90,6 s ≈ uma. Inferência: o provider não registra repetição, então não há como confirmar.
- **Margem:** o lote de 4 levou 271 s, abaixo do teto de 900 s do `VarrerLoteMonitoradoJob`
  (`retry_after` 1000 s, sem reentrega). Com o portal parado de vez, uma leitura pode chegar a ~10 min
  (3 tentativas × 3 repetições × 60 s) e um lote de dois já passaria do teto.
- **Seguimento:** cada queda de conexão passou a ir ao log (`pje.transporte.queda`, com os segundos da
  tentativa e o código cURL; 28 = tempo esgotado). O limite de 60 s fica como está até o log dizer se
  o portal trava (quedas perto de 60 s) ou só demora; baixá-lo sem isso troca leitura lenta por falha.
- Custo de origem/solver/cliente: R$ 0.

## 2026-11-02 — positivo por CPF no eproc de 1º grau, em laço fechado

Supera o registro anterior deste ledger ("não localizado positivo CPF nesses graus"): agora existe.

Alvo escolhido entre as PARTES de processos que já estavam no nosso acervo — parte PF com 8 autos de
Juizado Especial na comarca 0024. O nome foi resolvido em CPF pela nossa própria fonte
`busca_cpf_por_nome`; o bot devolveu três homônimas e a primeira testada deu vazio, o que por si já
mostra que homônimo não se promove por nome. A segunda devolveu **8 de 8**, os mesmos CNJs que o
acervo tinha: 1094920-29, 1094923-81, 1094924-66, 1094931-58, 1094933-28, 1094937-65, 1094939-35 e
1094941-05, todos `2026.8.13.0024`. Prova em laço fechado — a busca por documento reencontrou o que
já havíamos lido por outro caminho, então não é vazio nem é homônimo.

🔴 **O 2º grau continua FORA de PF.** Rodado com o mesmo CPF, devolveu vazio: isso não é prova
nenhuma, nem contra nem a favor, e grau não herda positivo do outro. `tjmg_eproc_segundo_grau`
segue só CNPJ.

Custo: R$ 0,015 por corrida de captcha, três corridas (duas no 1º grau, uma no 2º), em
`provedor_custos` com origem `cli:consulta:conferir-tribunal`. Nenhuma emissão, protocolo ou débito
de cliente. CPF e nome ficam na evidência privada `assets-privados/varredura-pf-20261102/`.
Autorização do Felipe em 02/11/2026 para usar CPF de parte do acervo e o custo de captcha.
