---
status: em-andamento
atualizado: 2026-11-02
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
