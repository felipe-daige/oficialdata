---
title: Contatos na ficha do Estúdio
status: em-andamento
owner: Felipe
---

# Contatos na ficha do Estúdio

Caminho escolhido por Felipe em 02/01/2027. Esta especificação aguarda a aprovação dele antes do código.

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

1. **Melhor contato primeiro (escolhida):** diz por onde começar e mantém as listas logo abaixo.
2. **Três listas por tipo:** mais simples, mas não diz por onde começar.
3. **Mapa primeiro:** bom para visita, fraco para quem só tem telefone.

## Tela

1. **Título:** `10 Telefones, 8 Endereços, 3 E-mails`. Tipo sem contato não aparece. Sem nada, `Contatos Não Consultados`; se a fonte respondeu vazia, `Nenhum Contato Encontrado`; se falhou, `Contatos Sem Resposta`.
2. **Comece por Aqui:** um contato, com o valor grande, o motivo em uma linha (`Confirmado`, `2 Fontes, visto em 03/03/2026`) e os botões com nome: Ligar, WhatsApp, E-mail ou Rota.
   Abaixo, **3 de 21 já tentados**, com uma barra de um pedaço por contato: confirmado, sem resposta, descartado e não tentado. Ao responder Não Atendeu, o próximo contato entra sozinho, com Desfazer por seis segundos.
3. **Telefones** (esquerda) e **Endereços** (direita), **E-mails** abaixo dos telefones. Até 3 linhas por tipo e **Ver Todos**. O primeiro endereço mostra a imagem do alto. Um lado vazio cede a largura ao outro.
4. **Falta Consultar:** a barra que já existe é a única oferta no fim da tela.

**Poucos:** com até 4 contatos no total, o máximo de uma empresa, cada um vira um cartão grande com os botões, sem Comece por Aqui e sem Ver Todos.

### Ordem

- Confirmado primeiro e descartado por último, riscado. Sem Resposta vai para depois dos não tentados.
- Telefone e e-mail: mais fontes, depois a data mais nova.
- Endereço: data mais nova, depois mais fontes. Sem data nenhuma, a tela não chama endereço algum de recente, a mesma regra de `EnderecoMaisProvavel`.
- Comece por Aqui escolhe o primeiro telefone que dá para ligar; sem ele, o primeiro e-mail; sem ele, o primeiro endereço. Descartado nunca entra. Contato também usado por outra pessoa só entra se não houver outro, com o aviso à vista.

## Movimento

Cada efeito informa algo: o contato novo desliza ao trocar, a barra cresce ao responder, o alfinete cai no endereço, a gaveta anda para o lado da seta tocada. Com movimento reduzido, tudo aparece parado.

Desenho clicável: https://claude.ai/artifact/LXAChf6T7F8nuCWdHP4zm1

## Gavetas

- **Telefone ou e-mail:** Anterior e Próximo dentro do tipo. Valor e situação no topo; **Quem Informou**, com a logo, o nome e a data de cada fonte; **Também Usado por**, uma linha por pessoa, com Abrir Ficha quando houver; **Tentativas**, com a situação e a data. Ações: WhatsApp, Copiar, Como Foi?, Criar Tarefa e Limpar Marcação. Botão azul: Ligar ou Escrever E-mail.
- **Endereço:** tudo acima, com a vista do alto e a da rua no topo, e a data da foto. **Na Mesma Região** lista os outros endereços do mesmo CEP ou, sem ele, do mesmo bairro e cidade. **Ver se o Imóvel É Próprio** leva a Bens. Botão azul: Abrir Rota.
- **Ver Todos:** uma gaveta por tipo, com ligar e WhatsApp em cada linha. Filtros Todos, Não Tentados, Confirmados, Sem Resposta e Descartados, só os que têm contato. Busca acima de 8. Endereços agrupados por cidade e bairro. Voltar da gaveta do contato mantém filtro, busca e posição.
- **Como Foi?** continua igual. Ao responder a partir da gaveta ou de Ver Todos, volta para onde a pessoa estava, com o selo novo.

## Regras

- Reusar `EstudioGaveta`, `partes`, `tarefaEstudio`, `categoriasEstudio`, `seloResultado` e a prévia do lugar. Nenhum componente novo de venda.
- Nada consulta nem cobra ao abrir. A vista do alto carrega só nos endereços à vista; a da rua, só na gaveta.
- Aparecer na fonte não prova titularidade nem residência. A tela diz `visto em`, nunca `mora em`, salvo marcação do usuário.
- Número inválido ou mascarado aparece sem botão de ligar. WhatsApp só em celular.
- As tentativas guardam situação e data, não o meio. A gaveta mostra só isso e não deduz se foi ligação ou WhatsApp.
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
