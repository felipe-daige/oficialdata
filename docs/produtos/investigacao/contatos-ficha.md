---
title: Contatos na ficha do Estúdio
status: em-andamento
owner: Felipe
---

# Contatos na ficha do Estúdio

Caminho escolhido por Felipe em 02/01/2027. Ele aprovou o desenho no mesmo dia.

## Por quê

A aba mostra só cinco contatos somando telefone, e-mail e endereço. Quem tem dez telefones vê três, e o resto fica numa lista sem ligar nem ver imagem. Ela passa a responder "como falo com a pessoa e onde acho?", com poucos ou muitos contatos.

## Casos reais

Contagens lidas em 02/01/2027, sem abrir dados de ninguém.

| Caso | O que aparece |
|---|---|
| Pessoa com muito | Até 10 telefones, 8 endereços e 7 e-mails na busca de localização. Até 10 endereços e 6 telefones na Quod |
| Pessoa com pouco | 1 endereço, sem telefone nem e-mail, é um dos casos mais comuns |
| Duas fontes | 15 cadastros têm as duas. Só a Quod informa a data. Ela não traz e-mail |
| Endereços próximos | Quem tem 10 endereços na Quod fica em 2 a 6 CEPs |
| Empresa | No máximo 2 telefones, 1 e-mail e 1 endereço, pelo cadastro |

## Abordagens

1. **Melhor contato primeiro (escolhida):** diz por onde começar, separado em Para Falar e Para Encontrar, e mantém as listas logo abaixo.
2. **Três listas por tipo:** mais simples, mas não diz por onde começar.
3. **Mapa primeiro:** bom para visita, fraco para quem só tem telefone.

## Tela

Dois objetivos lado a lado, com a mesma altura, um embaixo do outro no celular. Só aparece o lado que tem contato, e sozinho ele ocupa a largura toda, com a vista do alto grande.

**Sem pedaço vazio:** abaixo dos dois cartões, cada grupo ocupa a largura toda e as linhas esticam até fechar a fileira: três por fileira, duas ao meio, uma inteira. Nunca duas listas de alturas diferentes lado a lado. O teste mede os vãos em 1440, 1024, 768, 390 e 320 px, com muitos, poucos, um só e empresa.

Com até 4 contatos, os motivos da gaveta já aparecem no cartão.

1. **Título:** `10 Telefones, 8 Endereços, 3 E-mails`. Sem nada, `Contatos Não Consultados`; fonte vazia, `Nenhum Contato Encontrado`; falha, `Contatos Sem Resposta`.
2. **Para Falar:** o melhor telefone ou e-mail, com `Visto há 1 mês, em 2 fontes`. **Para Encontrar:** o melhor endereço, com a vista do alto em miniatura.
3. **Progresso:** aparece depois da primeira tentativa, por objetivo: `1 de 13 tentados`, `1 de 8 visitados`.
4. **Desfecho:** ao confirmar, o cartão fica verde, vira **Contato Confirmado** ou **Endereço Confirmado** e os outros recolhem em **Ver Outros**.
5. **Outros:** o melhor não se repete. Telefones e e-mails em até 3 linhas; endereços por cidade, com o mais recente à frente, e **Ver Mais** no título do grupo. Quando sobra só um, ele já aparece. Até 3 telefones e e-mails restantes viram um grupo só, **Outros Contatos**. Uma ação discreta por linha. Azul cheio só nos dois cartões do topo e no pé da gaveta.
6. **Descartados:** saem da lista e ficam em **Ver Descartados**.
7. **Data:** tempo decorrido na tela, data exata na gaveta. A falta de data é dita uma vez, no fim.
8. **Falta Consultar:** a barra que já existe é a única oferta no fim da tela.

### Ordem

- Confirmado, não tentado, sem resposta, descartado. Contato também usado por outra pessoa vai para depois dos outros.
- Telefone e e-mail: telefone antes, mais fontes, data mais nova, celular antes do fixo.
- Endereço: data mais nova, depois mais fontes. Sem data nenhuma, a tela não chama endereço algum de recente, a mesma regra de `EnderecoMaisProvavel`.

### Ação por aparelho

No celular, Ligar e WhatsApp. No computador, WhatsApp e Copiar; no telefone fixo, Copiar e Ligar.

**Como Foi?** não interrompe: uma barra no pé espera a pessoa voltar à tela e então pergunta. Dá para deixar para depois. A resposta troca o melhor contato, com Desfazer por seis segundos.

## Movimento

O contato novo desliza, o visto da confirmação se desenha, o alfinete cai no endereço e a gaveta anda para o lado da seta tocada. Com movimento reduzido, tudo aparece parado.

Desenho clicável: https://claude.ai/artifact/LXAChf6T7F8nuCWdHP4zm1

## Gavetas

- **Contato:** abre com a conclusão e os motivos: **Vale Tentar Primeiro** (visto há menos de um ano, em mais de uma fonte e sem outra pessoa usando) ou **Deixe por Último** (valor incompleto). Antes dela vem o aviso de quem mais usa o contato. Depois, Tentativas, De Onde Veio e as ações, com Criar Tarefa e Limpar Marcação. Anterior e Próximo dentro do tipo. O pé repete a ação principal.
- **Endereço:** o mesmo, com Do Alto e Da Rua no topo, outros da mesma cidade e **Ver se o Imóvel É Próprio**, que leva a Bens.
- **Ver Todos os Telefones:** filtros por situação, busca acima de 8 e ação em cada linha. Voltar mantém filtro, busca e posição.

## Regras

- Reusar `EstudioGaveta`, `partes`, `tarefaEstudio`, `categoriasEstudio`, `seloResultado` e a prévia do lugar. Nenhum componente novo de venda.
- Nada consulta nem cobra ao abrir. A vista do alto carrega só nos endereços à vista; a da rua, só na gaveta.
- Aparecer na fonte não prova titularidade nem residência. A tela diz `visto em`, nunca `mora em`, salvo marcação do usuário.
- Fonte sem órgão aparece pelo nome da consulta, como **Contatos e Parentes**. A chave técnica nunca aparece.
- Endereço com traços e `CEP` por extenso é separado só na leitura (`EnderecoTexto::partesDeLeitura`), sem mudar a identidade dele nem soltar marcações.
- Cada grupo leva o ícone do tipo no título. No grupo misto, o ícone fica na linha.
- Contato de mais alguém mostra a faixa **Mesmo Telefone da Empresa** (ou E-mail, Endereço, de Outra Pessoa) com o nome. Um toque abre a outra ficha. Sem ficha na conta, a gaveta oferece **Adicionar Como Alvo**. É só atalho: não cria ficha nem vínculo.
- O que a fonte não informou não vira aviso. Sem nada útil a dizer, o bloco de conclusão some.
- Telefone e e-mail que constam na base da Receita mostram **Base de MM/AAAA**. Sem isso, **Consultado em**. Nenhuma das duas conta como "visto" nem muda a ordem.
- Número inválido ou mascarado aparece sem botão de ligar e nunca é o melhor contato. WhatsApp só em celular.
- As tentativas guardam situação e data, não o meio. A gaveta mostra Confirmado, Sem Resposta ou Descartado e a data, e não deduz se foi ligação ou WhatsApp.
- Valores da fonte entram como texto, nunca como HTML.
- Letra mínima de 14 px, toque mínimo de 44 px, títulos em Maiúsculas de Título.
- Claro e escuro, 1366, 1024, 390 e 320 px, teclado e movimento reduzido.

## Construção

- Módulo `public/js/estudio-ficha-contatos.js` e estilo `public/css/estudio-ficha-contatos.css`. A parte de contatos sai de `estudio-ficha-pessoa.js`, que já tem 784 linhas; a capa usa o módulo novo.
- Os dados já chegam à tela: sem migration e sem mudança de contrato no servidor.
- Testes: `tests/Browser/estudio-ficha-contatos.mjs`, com muitos, poucos, um só, empresa, sem data, compartilhado, número inválido, vazio e falha. Ajustar `estudio-ficha-por-dentro.mjs` só no que mudou.

## Fora desta entrega

Mapa com todos os endereços, juntar grafias diferentes do mesmo endereço além do que a ficha já junta, e guardar o meio da tentativa.

## Log de Progresso

- [x] 02/01/2027 | Especificação.
- [x] 02/01/2027 | Desenho aprovado e [plano](contatos-ficha-plano.md).
- [x] 02/01/2027 | Tela, gavetas, barra Como Foi? e teste. No ar pelo PR 1047.
- [x] 02/01/2027 | Endereço com traços separado, ícones nos grupos e nome das fontes.
- [x] 02/01/2027 | Aviso de contato de outra empresa ou pessoa com atalho, gaveta sem repetição e mês da base da Receita.
