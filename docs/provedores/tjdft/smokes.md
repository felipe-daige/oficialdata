---
status: em-andamento
atualizado: 2026-11-13
owner: OficialData
tags: [provedor, evidencias, tjdft]
---

# TJDFT — provas e smokes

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

## 2026-10-15 — Auditoria de sessão e intervenção

`PjeConsultaPublicaProvider` agora exige `result` como lista de linhas com `numeroProcesso`: null, texto, objeto e linhas de erro viram retry, nunca ausência de processos. Negativa explícita de lista vazia preservada. Testes simulados, sem consultar processo ou alterar cobertura/gates dos dois graus.

Infraestrutura e testes simulados na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026). Evidência sanitizada em `assets-privados/auditoria-fontes-proprias-20261015/`. Custo novo de consulta/solver/custas: R$ 0; sem emissão, envio externo de teste ou alteração comercial. Observação de sinais não é homologação integral.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/auditoria-fontes-proprias-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/auditoria-fontes-proprias-20261015`.

## 2026-11-01 — revisão das provas históricas CNPJ por grau

Sem chamada nova. [Contrato anterior §9](../../plataforma/rpa/pje-consulta-publica-v2.md#9-log-de-progresso)
registra cadeia real fonte→provider→normalizador em 19/09/2026, primeiro grau:
Brasil Salomão 2, CEMIG 12 e Banco do Brasil (`00.000.000/0001-91`) 7.180 registros após
janelas por data. Ausência de `parte_consultada` explicitamente reconhecida naquela medição.

Segundo grau: contrato §3 e `TjdftPjeSegundoGrauFonte` registram positivo Banco do Brasil,
2.000 itens na passagem limitada e recursos com o mesmo número da origem (320 sobrepostos
na comparação histórica). Não transportar esse total como expectativa atual nem deduzir
grau pela terminação `0000`. Corte/janelas e participação continuam ressalvas do dossiê.

Código e testes locais conferidos nesta revisão; ambos candidatos PJ do kit, sujeitos ao
catálogo/gates vigentes. Custo novo R$ 0; sem validação CPF ou criminal integral.

## 2026-11-01 — revisão local das quatro certidões NUCER

`TjdftDistribuicaoFonteBase`, filhas, provider e leitor documental conferidos. Contrato medido
de 15/09 e fixtures reais em `tests/Fixtures/Tjdft` referenciados pelos testes de provider e
documento. Escopo PJ, polo passivo, 1ª/2ª instâncias do DF; não representa carteira completa.
Identidade/natureza e três vereditos preservados. Testes locais com rede simulada, sem nova
emissão, CPF, custo ou prova de disponibilidade atual. Provas não liberam PF por inferência.

## 2026-11-01 — classificação documental PF do kit

PJe 1º/2º declaram entrada CPF/CNPJ, mas os positivos de prova examinados são PJ; PF positivo permanece por localizar. Teto e janelas da relação não autorizam inferir carteira integral. Certidões NUCER PJ/passivo são contratos separados e não liberam PF por inferência.

Referências: classes `TjdftPjePrimeiroGrauFonte`/`TjdftPjeSegundoGrauFonte` e [ledger](smokes.md). Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-02 — positivo por CPF no PJe de 1º grau, em laço fechado

A busca por CPF devolveu **o mesmo auto** publicado no DJEN (`0702488-89.2026.8.07.0005`, Vara Cível
de Planaltina): `tjdft_pje_primeiro_grau` passou a atender CPF. O 2º grau deu **vazio** com o mesmo
CPF e segue só CNPJ.

Método: parte PF de processo cível publicado no **DJEN do CNJ** (`comunicaapi.pje.jus.br`, campo
`destinatarios` com o número CNJ), nome raro escolhido à mão e resolvido em CPF pela nossa fonte
`busca_cpf_por_nome`. Classe criminal, família, infância e interdição ficaram fora do sorteio. CPF e
nome ficam na evidência privada `assets-privados/varredura-pf-20261102/`; aqui só o CNJ, que é
público. Autorização do Felipe em 02/11/2026, inclusive para o custo de captcha.

## 2026-11-13 — positivo por CPF no PJe de 2º grau, em laço fechado

A busca pelo CPF devolveu **1 auto, o mesmo** que a 1ª Turma Cível publicou no DJEN
(`0707293-35.2024.8.07.0012`, apelação cível): `tjdft_pje_segundo_grau` passou a atender CPF. O vazio
de 02/11 neste grau era de amostragem — o CPF daquela rodada não tinha recurso. R$ 0,00.

Método (13/11/2026, autorização do Felipe): parte PF de processo publicado no **DJEN do CNJ** por órgão de **2º grau** (câmara, turma ou gabinete de desembargador) e no **sistema** desta fonte (lido do host do `link`), classe cível; nome raro resolvido em CPF pela nossa `busca_cpf_por_nome` e busca pelo CPF com `consulta:conferir-tribunal`. Nome e CPF ficam em `assets-privados/varredura-pf-20261113/`; aqui só o CNJ.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

| Chave | Resultado |
|---|---|
| `certidao_tjdft_civel` | negativa, `2026.CTD.AEAV.EVIT.2IB6.B73E.WYKT` |
| `certidao_tjdft_criminal` | negativa, `2026.CTD.1B85.J8ME.RT29.HQAU.N3QV` |
| `certidao_tjdft_especial` | negativa, `2026.CTD.PJCL.6QEJ.YDTY.3TTW.M0MH` |
| `certidao_tjdft_falencia` | negativa, `2026.CTD.RO09.9N2Q.ZTWI.EECL.EBV6` |

R$ 0 de origem (API pública do NUCER); o civil reaproveitou documento vigente emitido em 21/11.
