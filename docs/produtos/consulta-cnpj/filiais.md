---
status: concluido
atualizado: 2026-11-28
owner: Felipe + Claude
tags: [produtos, consulta-cnpj, filiais, busca-nacional]
---

# Buscar filiais: do radical do CNPJ aos alvos da consulta

Pedido do Caio (WhatsApp, 24/11/2026): a busca nacional só olha o CNPJ digitado. Aprovado pelo Felipe em
25/11/2026 para TODAS as consultas, com botão na empresa que já está no sistema.

## Decisões

- **Radical vira lista de alvos, não fonte nova.** O cliente vê matriz e filiais, marca e elas entram na
  relação. Nada é consultado nem cobrado sem ele marcar. Listar é grátis.
- **Portas:** item PJ da etapa Alvos, radical digitado (8 posições), cartão de empresa na carteira da etapa
  Alvos, ficha de Cliente e de Participante, resultado da consulta (leva as mesmas fontes). Com o campo
  vazio, uma linha abaixo dele avisa que os 8 primeiros números trazem matriz e filiais.
- **Cartão da carteira mostra um piso, nunca "sem filial".** Botão em toda empresa ("Ver filiais" na matriz,
  "Ver matriz e filiais" numa filial); o número dentro dele (4 filiais na matriz, 8 estabelecimentos numa
  filial, "999+" no teto de 1.000) vem só da base local, que não tem quem não publica contato. Sem número não
  quer dizer sem filial; a janela completa a lista.
- **Cada filial cobra como um CNPJ normal.** Na busca nacional, 1 busca cada.
- **Filial entra como Participante ligado à empresa**, não como Cliente novo (o teto de clientes do plano
  não é gasto). Sem ninguém do radical na carteira, a matriz (ou a primeira marcada) vira o Cliente, como já
  acontece com CNPJ digitado; no teto do plano, o vínculo é a empresa própria.
- **Até 10 estabelecimentos, todos vêm marcados; acima, só a matriz.** Quem já está na carteira não vem marcado
  (selo "Na carteira", marca-se à mão) e quem já está na relação vem travado. Teto de 50 alvos por consulta mantido.
- **Fonte que já cobre a raiz roda uma vez** (`consultas.fontes_da_raiz`): as irmãs saem na matriz fonte x alvo
  com `coberta_pela_raiz`, sem cobrança. Só quando a irmã está no MESMO pedido; filial sozinha roda normal.
- **Busca nacional em sequência por conta:** cada busca espera a anterior da mesma conta fechar.

## Approaches

1. **Lista de alvos na etapa Alvos (escolhida).** Reusa matriz, cota, cobrança, cadastro; vale para toda fonte.
2. Expandir sozinho no servidor: gasta sem o cliente ver; uma empresa tem 8.535 estabelecimentos.
3. Mandar 8 dígitos ao tribunal: não testado e não é uniforme entre os sistemas.

## Origem dos dados

- `rfb.estabelecimentos_contatos` (60,5 M): só estabelecimento com telefone ou e-mail. Medido em 24/11/2026 nas
  96 raízes já consultadas: 41 com filial, cerca de 89% das ordens presentes, 7 raízes ausentes.
- Lacunas até a ordem 60: CNPJ calculado (`Cnpj::daOrdem`) e confirmado no cadastro grátis (até 20 idas por
  pedido, cache de 12 h). Origem fora do ar = lista marcada como incompleta, nunca "não existe".

## Plano

- [x] T1 `Rfb\EstabelecimentosDaRaiz` + `Consultas\Filiais\LocalizarFiliais` (`Cnpj::daOrdem` calcula a ordem que falta)
- [x] T2 `Actions\Consultas\GuardarFiliais` + `GET|POST /app/consultas/filiais` (`ConsultaFiliaisController`, gate `ConsultaPorAlvo`)
- [x] T3 `Support\Consultas\FontesDaRaiz` na `AplicabilidadeMatriz::umaVezPorRaiz` (motivo `Matriz::COBERTA_PELA_RAIZ`); a cotação recebe o CNPJ do cadastro em `escopoDeCadastroDosAlvos`
- [x] T4 sequência: `ProcessarConsultaJob::$aguardaLote`/`$posicaoFila` (middleware devolve à fila por 60 s; prazo e janela de expirar multiplicam pela posição); total por `PrecoBuscaNacional::totalPara` (cortesia, cota, preço); conta só com cortesia recusa pedido acima do que sobra (`User::buscasNacionaisPermitidas`)
- [x] T5 modal `#ca-filiais-modal` (`public/js/consulta-filiais.js`), radical digitado, "Ver matriz e filiais" na prévia, "Ver filiais" no item da relação, `?filiais=CNPJ` (fichas de Cliente e Participante, resultado da busca nacional com `fonte=busca_processual_nacional`)
- [x] T6 `Api\BuscaNacional\EmpresaBuscaNacional` + `partials/busca-nacional-empresa`: buscas da mesma empresa lado a lado e total sem repetir CNJ
- [x] T7 headless claro/escuro, 1440/390 px; fluxo clicado com respostas simuladas (radical → lista → 5 marcados → 5 na relação → reabrir mostra todos já dentro)
- [x] T8 cartões da carteira: botão "Ver filiais" com o número pela `GET /app/consultas/filiais/contagem` (`ConsultaFiliaisController::contagem`, até 50 raízes, só as com 2+, 503 com a base fora do ar) sobre `EstabelecimentosDaRaiz::totaisDe` (uma subconsulta por raiz, `TETO_CONTAGEM` 1.000); a tela pede só as raízes visíveis e guarda o que já sabe; dica no campo vazio (`#ca-dica-filiais`)

## O que ficou de fora

- PDF único da empresa: hoje cada estabelecimento tem o seu; o total sem repetição aparece na tela.
- Classificar o resto do catálogo como "vale para a raiz" (só entra com prova; ver `FontesDaRaiz`).
- Ordem alfanumérica (IN 2.229/2024) não se enumera: só aparece se estiver na base da Receita.
- Botão na tela genérica do lote (fora da busca nacional): usar a ficha do cliente.

## Log

- 25/11/2026: spec e plano.
- 26/11/2026: os links das fichas e da busca nacional apontam para `/app/consultas?filiais=…` (a etapa de alvos saiu de `/consultas`; ver [fluxo-por-alvo](fluxo-por-alvo.md)).
- 28/11/2026: textos da janela no vocabulário da tela ("selecionados"): botão "Usar N CNPJs na consulta" (era "Adicionar
  N CNPJs à relação", que soava como cadastrar de novo quem já está na carteira) e selo "Já selecionado" (era "Já na
  relação"). Pedido do Felipe: "deve ser algo tipo usar para consulta".
- 28/11/2026: a janela deixou de marcar quem já está na carteira. Aberta pelo cartão de uma empresa sem filial, vinha
  com ela marcada e "Adicionar 1 CNPJ à relação" (Felipe: "mesmo que a empresa já esteja adicionada fica pra adicionar
  ela"). Reproduzido em headless com a carteira real da conta 1 (DEVECCHI & CAMPOS, 1 estabelecimento).
- 28/11/2026: no cartão, selo + link viraram um botão só ("Ver filiais" na matriz, "Ver matriz e filiais" numa filial), com ícone de prédio, borda e o número dentro quando a base acha 2+ (`.ca-btn-filiais`, `.ca-fil-n`; 36 px, 44 px no celular). Pedido do Felipe: "melhore o botão de ver filiais", antes do vídeo do Caio.
- 25/11/2026: cartões da carteira e dica no campo vazio (pedido do Felipe: "não tem nada na tela de consultas que me ajude"). Contagem real com 50 raízes: `OR` de faixas 279 ms (5,1 s frio), subconsultas unidas 15 ms; 6 raízes 23 ms. Headless claro/escuro, 1440/390 px, com carteira e contagem simuladas: clique em "Ver filiais" abre a janela sem selecionar o cartão; CPF sem link.
- 25/11/2026: no ar. Medido com a Produman (raiz 00.860.705): 5 estabelecimentos (matriz ativa, 4 filiais baixadas) em 0,8 s; Banco do Brasil: 5.148, página de 20 em 1,0 s. Testes em `tests/Feature/Consulta/Filiais*Test.php` e `tests/Feature/BuscaNacional/{BuscaNacionalEmSequencia,EmpresaBuscaNacional}Test.php`, banco `oficialdata_test_filiais` (`tests/phpunit-filiais.xml`). `route:cache` feito.
