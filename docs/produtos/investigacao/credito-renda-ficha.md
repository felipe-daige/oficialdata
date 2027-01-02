---
title: Crédito e Renda na ficha do Estúdio
status: em andamento
owner: Felipe
---

# Crédito e Renda na ficha do Estúdio

Desenho aprovado por Felipe em 02/01/2027. Depende da gaveta de processo (PR #1028).

## Por quê

A aba mostrava números soltos em dois cartões e terminava em Ver Consulta. Ela passa a responder se dá para confiar crédito à pessoa e a levar ao passo seguinte.

## Abordagens

1. **Completa (escolhida):** tela, gavetas e continuação, com os dados e componentes que já existem.
2. **Só visual:** sai antes, mas não resolve a continuação.
3. **Assistente por objetivo:** guia mais e esconde os dados de quem só quer consultar.

## Tela

1. **Título:** `Score Médio, 3 Negativações`. Sem score, só as negativações. Sem nada, `Crédito Não Consultado`.
2. **Score:** logo e nome da base, `Faixa {nome original}, de 0 a 1.000`, barra sempre com vermelho, amarelo e verde e o número marcado na zona. Zonas: Baixo até 300, Médio até 500, Bom acima, os cortes de `ParecerLocacao`. A zona segue o número; a faixa da base aparece com o nome dela. A Boa Vista devolve só o número, e vale a escala dela, de 0 a 1.000. Outra base sem escala, ou com escala diferente: o número aparece sem barra. O toque abre Score por Base.
3. **Renda:** `Renda Presumida`, valor e `Cabe até {30%} por mês`. Ao lado, campo **Testar Aluguel ou Parcela** com a resposta no botão, que abre o teste. Empresa mostra Faturamento Presumido, sem teste. Sem renda, o cartão não aparece.
4. **Negativações** (esquerda): total, e por linha credor, há quanto tempo e valor. Até 3 linhas e **Ver Todas**. **Próximos Passos** (direita): até 3 atalhos grátis, só quando há dado na ficha: Achar um Fiador, Ver Quem Já Cobra na Justiça, Ver Bens em Garantia. Um lado vazio cede a largura ao outro.
5. **Falta Consultar:** a barra que já existe é a única entrada de venda no fim da tela.

Sem crédito consultado: o cartão Próximo Passo **Ver Score e Negativações** e, abaixo, **O Que a Ficha Já Mostra** (dívidas, processos e bens, só os que existem).

## Gavetas

- **Negativação:** Anterior e Próxima; valor; **Tempo no Cadastro** do vencimento até cinco anos depois, com Hoje marcado; bases com Consta, Não Consta, Sem Resposta ou Consultar; Consultar Protestos (só se falta), Criar Tarefa e Ver Consulta Completa. Botão azul: **Ver Processo Deste Credor** quando o nome bate com segurança; senão, Criar Tarefa, que então sai da lista.
- **Teste:** resposta e motivo, **Quanto da Renda** (verde até 30%, vermelho acima), o que pesa contra, Ver Bens em Garantia e Criar Tarefa. Botão azul: Achar um Fiador, se houver pessoa ligada. Com score ou negativação sem resposta, a conclusão é Falta Conferir, nunca positiva.
- **Achar um Fiador:** só pessoas físicas ligadas, nunca empresas nem a própria pessoa. Ao escolher, lê a ficha dela: crédito já consultado mostra o resumo e Abrir Ficha; sem crédito, mostra o cartão Próximo Passo. Abrir a gaveta ou escolher não consulta nada. A consulta pede motivo próprio.
- **Score por Base:** uma barra por base, com data e Ver Consulta.

## Regras

- Reusar `EstudioGaveta`, `proximoPasso`, `partes.falta`, `processoGaveta`, `tarefaEstudio`, `seloResultado`, `categoriasEstudio` e `basesCreditoEstudio`. Nenhum componente novo de venda.
- Um cartão de oferta por vez. Preço, cota, Agora Não e medição são os do Próximo Passo.
- Serasa e Quod seguem `FonteSensivel::visivelNoEstudio`. Base restrita não aparece.
- O que a fonte não informou nunca vira "nada consta". Fonte que falhou não conta como limpa.
- Texto em português, títulos em Maiúsculas de Título, sem reticências decorativas. Letra mínima de 14 px. Toque mínimo de 44 px.
- Claro e escuro, 1366, 1024, 390 e 320 px, teclado e movimento reduzido.

## Fora desta entrega

Renda comprovada no lugar da estimada e evolução do score.

## Contrato `leitura.credito`

Os campos atuais continuam. Entram:

```jsonc
{
  "zona": "medio",            // baixo | medio | bom | null (sem score ou escala que não é de 0 a 1000)
  "scores": [{ "base": "boavista", "nome": "Boa Vista", "fonte": "credito_score_pf", "valor": 412,
    "minimo": 0, "maximo": 1000, "faixa": "Regular", "motivo": null, "zona": "medio",
    "data": "30/12/2026", "url": "/app/consulta/lote/5?fonte=credito_score_pf" }],
  "bases": [{ "base": "boavista", "nome": "Boa Vista", "fonte": "credito_score_pf",
    "estado": "respondeu",     // respondeu | falha | falta
    "url": "/app/consulta/lote/5?fonte=credito_score_pf" }],
  "itens": [{ "id": "neg-0", "credor": "Banco Modelo", "valor": 1840.2, "data": "12/08/2025",
    "sai_em": "12/08/2030",    // data + 5 anos, ou null sem data
    "bases": ["boavista", "serasa"],
    "processos": 1 }],         // processos como ré contra este credor, nome igual após normalizar
  "protestos": "falta"         // falta | respondeu | falha
}
```

`itens` vem do maior para o menor valor. O recorte da lista de processos ganha `contra` (texto, até 160), comparado pela mesma regra de `itens[].processos`.

## Log de Progresso

- [x] 02/01/2027 | Especificação e [plano](credito-renda-ficha-plano.md).
- [x] 02/01/2027 | Servidor, tela e gavetas, com testes em 1366, 1024, 390 e 320 px, claro e escuro.
- [x] 02/01/2027 | No ar (#1032).
- [x] 02/01/2027 | A barra passa a aparecer com a resposta real da Boa Vista, que não traz a escala, e a faixa Ruim pede atenção.
