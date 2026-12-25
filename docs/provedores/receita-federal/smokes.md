---
status: em-andamento
atualizado: 2026-12-23
owner: OficialData
tags: [provedor, evidencias, receita-federal]
---

# Receita Federal — provas e smokes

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

## 18/12/2026 | Empresas em que é sócio

Somente fixtures locais de CPF e CNPJ na API e na Ficha. Conferidos preço, retorno vazio, devolução por indisponibilidade e ausência dos demais sócios no JSON e no texto extraído do PDF. Sem chamada real ou paga e sem validação da carga em produção.

## 2026-12-19 — Preço de assinante da Ficha

A consulta de participação societária usa a tabela de assinantes da Ficha. Catálogo consultado em leitura. Cotação simulada em teste de aplicação, sem emissão nem chamada paga.

## 22/12/2026 | CIB do imóvel (`cib_imovel`), atendente próprio no rpa-1

Caminho completo em produção: `CibConsultaService::consultar` no app, pedido em arquivo, atendente
no Chrome `:98`, API da tela "Consultar e Gerir Imóveis" com os cabeçalhos da própria aba. Evidência
no log do atendente (`/estado/cib-atendente/atendente.log`, 08:23 a 08:24 UTC).

| Alvo | Resultado |
|---|---|
| CIB `VQ9GCFQ1` (Rio de Janeiro) | `sucesso`: inscrição 17212853, apartamento, Tijuca, ativa |
| Dourados/MS, inscrição `10001` | `sucesso`: CIB `XPG0S4F5`, casa, Alto das Paineiras (a lista trazia também `100010`; casou só a igual) |
| Piumhi/MG, inscrição `123` | `nao_encontrado`: a cidade está no Sinter, a inscrição não |
| CIB `ZZZZZZZ0` | `nao_encontrado`: a Receita não tem imóvel com este CIB |
| Serra da Saudade/MG, inscrição `123` | `sucesso`: CIB `1E189J5Y`; até a menor cidade de MG já tem CIB |

Custo de origem R$ 0. Login do dia: 8 tentativas pagas de captcha durante a depuração do atendente
(cerca de R$ 0,25 no livro próprio); a sessão das provas veio do login interno, sem captcha.
Limitação: o caso `cidade_sem_cib` (cidade fora da lista do Sinter) não apareceu nas cidades testadas.

## 22/12/2026 · `rfb_representacao_penal` (RFFP), R$ 0

Portal público, sem captcha. Provider e fonte da worktree contra a origem real, antes do gate:

| Alvo | Resultado |
|---|---|
| CNPJ da casa (raiz `63112970`) | `nao_encontrado`: `text/plain` `nenhum_registro_encontrado`, Negativa |
| Raiz `33000167` (Petrobras) | `sucesso`: PDF de 49 KB, 7 representações lidas com processo, unidade, data, responsáveis e tipificação |
| CPF de teste `111.444.777-35` | `text/plain` `nenhum_registro_encontrado` em 0,08 s: o parâmetro `cpf` responde. Positivo de PF não visto |

Custo R$ 0.

## 22/12/2026 | CND Federal pelo atendente do CIB

Chrome do atendente do CIB (rpa-1, `:98`), logado no portal com o e-CNPJ, pelo módulo
`docker/rpa/ferramentas/rfb-certidoes.mjs` copiado para `/estado/cnd-medicao` (fora do atendente em
produção). Alvos: CNPJ da casa e CPF do dono, com autorização do Felipe. Captcha: nenhum desafio
apareceu; R$ 0 de solver. PDFs conferidos por `pdftotext` como CND oficial.

| Alvo | Caminho | Resultado | Tempo |
|---|---|---|---|
| CNPJ da casa | 2ª via | Negativa, válida até 28/02/2027, PDF 77.916 bytes | 13 s |
| CPF do dono | 2ª via (com data de nascimento) | Negativa, válida até 20/01/2027, PDF 77.556 bytes | 15 s |
| CNPJ da casa | emissão nova (`verificar` → "Emitir Nova Certidão" → `EmProcessamento` → `Sucesso` em ~6 s, reconsulta para tipo e número) | Negativa, válida até 20/06/2027, PDF 78.028 bytes | 29 s |

Controle no mesmo dia: robô antigo do rpa-1 (Chrome novo, sem sessão do portal) → `023`.
Limitações: obra (CNO) e imóvel rural (CIB) não provados, sem alvo próprio. A emissão nova em produção
não clica "Emitir Nova Certidão": certidão válida existente sai pela 2ª via.

## 23/12/2026 | Fila do CIB

Teste local com fila `database` isolada e arquivos simulados. Resposta tardia consumida após mais
de três reservas, parada de 10 min e expiração de 30 min com devolução. Nenhuma chamada à Receita ou ao robô. Custo R$ 0.

- 23/12/2026 | Fila simulada sem resposta. O job liberou o worker após 20 s no padrão e 7 s na configuração de teste, com o arquivo preservado e nova tentativa em 30 s. A chamada avulsa esperou 150 s e removeu o arquivo. Sem chamada externa ou custo.

## 25/12/2026 | CIB de imóvel rural (`cib_imovel`), R$ 0

NIRF público de edital de leilão da JFMS. `consulta:smoke-fonte cib_imovel --cib=` antes da mudança: `nao_encontrado`
("não devolveu cadastro de imóvel urbano"), porque `cib/{cib}` trazia `cdIncra` e o atendente só lia o urbano. Sonda
numa aba própria do Chrome do CIB, com o login interno gratuito (login pago travado): `cib/{cib}` 200 com `cdIncra` de
13 dígitos; `imovel/rural/cib/{cib}` 200 com denominação, área (2.099,525 ha), situação Ativa, município da sede,
1 parcela e certificação SNCI de 2006. Sem captcha, sem dono, sem custo.
