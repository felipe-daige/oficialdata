---
title: Plano de Contatos na ficha do Estúdio
status: em-andamento
owner: Felipe
---

# Plano de Contatos na ficha

Especificação: [contatos-ficha.md](contatos-ficha.md). Felipe aprovou o desenho em 02/01/2027. Execução direta, sem agentes.

1. **Dados e ordem:** `estudio-ficha-contatos.js` recebe de `estudio-ficha-pessoa.js` a leitura dos contatos, os links e a ordem. Cada fonte guarda a própria data. Número inválido vai para o fim.
2. **Tela:** `localizar.html` e `localizar.ligar`, com os dois cartões, grupos na largura toda, desfecho e descartados. `localizar.titulo` responde no cabeçalho da seção.
3. **Como Foi?:** barra no pé, com espera pela volta. Sai com a ficha, pelo `ctx.sinal`.
4. **Gavetas:** contato, endereço e Ver Todos, sobre `EstudioGaveta`.
5. **Ligação:** `estudio-perfil.js` entrega `ctx.sinal` e `ctx.tentativas`, e refaz o título depois da marca.
6. **Teste:** `tests/Browser/estudio-ficha-contatos.mjs` mede os vãos e percorre muitos, poucos, um, empresa, vazio e falha. Ajuste só do que mudou em `estudio-ficha-por-dentro.mjs`.

## Conferir com atenção

- Número mascarado ou incompleto: sem ligar, nunca é o melhor contato.
- Valor da fonte com HTML: aparece como texto.
- Falha ao salvar: a tela mantém a marca anterior.
- Trocar de ficha com a pergunta aberta: a barra some.
- Imagem do lugar indisponível: o cartão fecha sem buraco.
