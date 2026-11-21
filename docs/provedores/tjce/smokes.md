---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [provedor, evidencias, tjce]
---

# TJCE — provas e smokes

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

## 2026-10-23/24 — PJe 1.x por número, 1º e 2º grau (gratuito)

- **Operação:** consulta pública `pje-consulta.tjce.jus.br` (`/pje1grau`, `/pje2grau`), do IP de
  produção, sem proxy, sem captcha (`if (false)`). Custo: R$ 0.
- **Achados:** `3036376-49.2024.8.06.0001` no 1º grau (89 atos, último 29/09/2026 "Remetidos os Autos
  (em grau de recurso) para Instância Superior") e no 2º grau (apelação, 8 atos, último 13/10/2026
  "Conclusos para decisão"); `0251402-28.2022.8.06.0001` (`0…` migrado do e-SAJ, 126 atos, 10 páginas);
  `3032662-16.2026.8.06.0000` (originário do 2º grau).
- **Vazio:** `3099991-00.2024.8.06.0001` → tabela vazia, rótulo sem número, nenhuma mensagem.
- **Censo DJEN (20–21/10):** PJe `3…` 141 (1º) + 3 (2º), PJe `0…` 108; e-SAJ `0…` 47.
- **Proteção contra rajada:** após dezenas de requisições seguidas, `cURL 56 unexpected eof` em 14 de 15
  GETs (24/10 04:4x); 5 minutos parado e a leitura completa do `0251402` voltou (126 atos, 5,2 s).
- **Evidência:** HTML real em `tests/Fixtures/TjcePje/` (nomes trocados por fictícios).
- **Espaçamento (24/10 04:54–04:56):** com 1,5 s entre requisições, 1º grau (89 atos), 2º grau (8) e
  `0251402` (126) passaram em sequência; sem ele, a varredura das 04:53 leu o 1º grau e o 2º caiu.
- **Primeira leitura do `3036376` (id 11395), 24/10 04:53, sem cobrança:** 81 atos do 1º grau gravados
  como histórico (os 89 da ficha menos atos de texto igual no mesmo dia); o 2º grau caiu na proteção e
  fica para a varredura agendada (28/10).
- **Limites:** busca por documento não medida; lote grande na mesma hora não medido.

## 2026-10-25 — conferência local das partes e da localização (sem consulta externa)

- Leitura dos 6 processos TJCE ativos no banco: todos tinham polos; 2 com `ativo/passivo` não eram reconhecidos na lista. Após a correção de `PolosProcesso`, os 6 têm parte ativa/passiva reconhecida. Sem regravação ou reconsulta.
- Ficha com logo TJCE, sistema, grau, foro/vara e portal público do grau salvo. Testes de PJe nos dois graus integram as 16 regressões aprovadas/212 asserções de partes/localização e tabela.
- Chromium com HTML sintético/rede interceptada: TJCE em 1440/390/320, claro/escuro, foco/hover/alternância e sem overflow/erro JS; evidências em `assets-privados/partes-localizacao-20261025/`.
- Custo de origem/solver/cliente: R$ 0. Esta conferência não amplia a homologação judicial.

## 2026-11-01 — auditoria documental do kit CNPJ

CNPJ positivo e-SAJ 1º (665) e 2º (431).
Prova histórica em [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md),
seções da expansão de 02/09 e revalidação de 10/09. Contagens são das medições, não expectativa
atual. Consulta documental não prova cobertura criminal, identidade de cada registro ou
completude do tribunal; outros sistemas, sigilo e paginação mantêm limites próprios.
Sem consulta externa, gasto ou alteração de oferta nesta revisão. CPF fica para etapa posterior.

## 2026-11-01 — classificação documental PF do kit

Revisão das duas filhas e-SAJ e das provas referenciadas encontrou positivos CNPJ e leitura por número, sem positivo CPF localizado nesta rodada. Capacidade compartilhada PF não é homologação do filtro nesse grau. Não confundir a fonte PJe com e-SAJ nem positiva cível com criminal integral.

Referências: [e-SAJ direto](../../produtos/monitoramento-processos/esaj-direto.md) e classes por grau. Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — positivo por CPF no 2º grau; 1º grau segue sem prova

2º grau devolveu **1 auto** (`0621481-54.2025.8.06.0000`), de parte publicada na ata de sessão do
próprio tribunal: `tjce_esaj_segundo_grau` passou a atender CPF.

🔴 **`tjce_esaj_primeiro_grau` continua só CNPJ.** Dois alvos distintos deram vazio, um deles com
processo ativo em Vara Cível de Fortaleza publicado no DJEN sob numeração de Núcleo de Justiça 4.0 —
indício de que aquele acervo não responde pelo índice do e-SAJ de 1º grau. Vazio não libera grau.

Método: parte PF de processo cível publicado no **DJEN do CNJ** (`comunicaapi.pje.jus.br`, campo
`destinatarios` com o número CNJ), nome raro escolhido à mão e resolvido em CPF pela nossa fonte
`busca_cpf_por_nome`. Classe criminal, família, infância e interdição ficaram fora do sorteio. CPF e
nome ficam na evidência privada `assets-privados/varredura-pf-20261102/`; aqui só o CNJ, que é
público. Autorização do Felipe em 02/11/2026, inclusive para o custo de captcha.

## 2026-11-02 — 1º grau partido entre e-SAJ e PJe; descoberta só no e-SAJ (medição)

Leitura por NÚMERO, R$ 0, de dois processos da **mesma vara** (1ª Vara Cível da Comarca de Fortaleza),
publicados no DJEN:

| número | sistema que respondeu | desfecho |
|---|---|---|
| 3091275-26.2026.8.06.0001 | `tjce_pje_primeiro_grau` | sucesso, ficha completa |
| 0154638-29.2012.8.06.0001 | `tjce_esaj_primeiro_grau` | sucesso, ficha completa |

O roteador troca de sistema sozinho na leitura por número (`TribunalRouter::outroSistema`), então
**por número** o tribunal está coberto. A **descoberta por documento**, não: o PJe do CE não declara
busca por documento (`sem_descoberta_documental`), e a varredura por CPF/CNPJ fala só com o e-SAJ.

Isso explica o vazio de 02/11 no 1º grau com dois alvos distintos — um deles com processo ativo
justamente sob a numeração do PJe. **Não é defeito do leitor; é alcance de base**, e agora está
declarado no `limite` do kit e no card (nota âmbar "Sem o acervo do PJe").

Pendência aberta: descoberta por documento no PJe do TJCE. Sem consulta paga nesta medição.

## 2026-11-13 — e-SAJ 1º grau não devolve pessoa física por CPF (três alvos novos, R$ 0,00)

Método laço fechado (autorização do Felipe): parte PF **requerente** de processo **cível** do e-SAJ 1º grau publicado no DJEN (link `esaj.tjce.jus.br`, comarcas do interior), nome → CPF único pelo Skynet → `consulta:conferir-tribunal tjce_esaj_primeiro_grau --cpf`.

| Alvo | Processo | Skynet | Busca por CPF |
|---|---|---|---|
| #18 | `0200297-33.2023.8.06.0112` (usucapião, Juazeiro do Norte) | nome não encontrado | — |
| #19 | `0200055-49.2022.8.06.0067` (cumprimento de sentença, Chaval) | CPF único | **vazio** |
| #20 | `0200198-25.2023.8.06.0157` (usucapião, Reriutaba) | CPF único | **vazio** |

Contraprova direta no portal (GET, sem captcha): os dois processos existem no `cpopg`, a busca pelo **nome** devolve o mesmo CNJ, a página do processo mostra a pessoa como **Requerente**, e a busca por `DOCPARTE` sai vazia com o CPF em dígitos **e** formatado. Somados aos vazios de 02/11 (dois alvos) e ao alvo de 2006, são cinco partes PF locais sem retorno; o mesmo código achou PF de primeira no e-SAJ do TJAC, TJAL, TJMS e TJSP. Conclusão: no 1º grau do TJCE o índice por documento não alcança PF (cadastro sem CPF ou busca que só indexa CNPJ, a causa não é observável de fora). PF segue fora deste grau, por limitação da origem. Custo: 3 mensagens do plano do Skynet, sem captcha e sem cobrança. Evidência privada em `assets-privados/varredura-pf-20261113/`.

Próximo caminho para CPF no 1º grau do CE: a consulta pública do **PJe** (onde está o acervo novo) tem busca por documento; para PF a lista de 30 por página costuma bastar. Ainda não medida.

## 2026-11-13 — PJe 1º grau acha PF por CPF, laço fechado (R$ 0,00)

Busca por documento na consulta pública do PJe 1º grau (GET + POST, sem captcha, egresso de produção):

- **CPF, laço fechado.** O primeiro alvo do CE de 02/11 (parte de `3091275-26.2026.8.06.0001`, publicado no DJEN e **vazio no e-SAJ**) devolveu pelo CPF esse mesmo processo e mais um (`3067045-17.2026.8.06.0001`). Outro CPF do Ceará (o alvo de 2006 vazio no e-SAJ) devolveu `0046702-34.2015.8.06.0002`. O CPF do 2º grau de 02/11 e os dois de hoje (#19, #20) voltaram vazios no PJe. Os CPFs vieram de rodadas anteriores: o plano do Skynet venceu hoje às 17:24 e as três consultas novas (#21–#23) foram recusadas antes de sair.
- **Formato.** `00000000000191` (dígitos) volta a tabela vazia, sem mensagem; `00.000.000/0001-91` volta 30. O provider sempre formata.
- **Teto e data.** Sem data, o Banco do Brasil volta 30 processos de 2000 com o aviso "somente os 30 primeiros" (`div.alert-danger`); num domingo (08/11/2026), 11 sem aviso; num dia útil (10/11), 30 com aviso. 2º grau: 30 com aviso.
- **Provider novo, ponta a ponta** (`TjcePjeProvider`, chave forçada só no script): PF 2 processos em 1 busca e 8,6 s, com fichas; Banco do Brasil 279 processos em 12 buscas e 73 s, sem queda de TLS, 13 períodos pendentes declarados no card.

Publicado como card da vitrine e fonte da varredura PF/PJ (`tjce_pje_primeiro_grau`), atrás de `consultas.providers.tjce_pje.busca_documento`. Evidência privada em `assets-privados/varredura-pf-20261113/`.
