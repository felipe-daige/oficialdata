# F4 — anotar, localizar e exportar o quadro

## Escopo

F4 fecha o trabalho local no canvas, sem criar uma segunda fonte de dados nem uma segunda rota de
consulta:

- **Nota livre:** cria `man_…` no centro da vista. Título e linha de apoio são editáveis no painel;
  excluir remove somente a anotação.
- **Imagem:** JPG/PNG privado vira `img_…`, conta na quota da conta e pode participar das mesmas
  relações do restante da rede.
- **Vínculo manual:** conectores visíveis nas duas laterais de cada card permitem arrastar uma
  linha provisória e soltá-la sobre qualquer outro elemento, no padrão de editor de fluxo; depois
  o usuário nomeia a relação. A linha persistida é tracejada e nunca inventa fonte ou confiança
  oficial. `Enter`/`Espaço` no conector mantém a mesma operação acessível por teclado.
- **Remover do quadro:** remove nota/imagem/vínculo manual do layout; para nó/linha derivados grava
  uma lápide local, sem apagar cadastro, consulta ou fato de origem. `Ctrl/Cmd+Z` desfaz qualquer
  remoção no gesto; **Itens removidos** restaura somente fatos derivados depois de recarregar.
  Reconsulta não ressuscita o item em silêncio: avisa no card quando o vínculo reencontrado
  continua removido.
- **Busca:** normaliza acentos e compara título, apoio, documento, nota e identificador do bem. O
  não encontrado fica apagado no lugar; a rede continua legível. `Enter` enquadra o primeiro achado.
- **Exportar PNG:** baixa apenas o quadro visível de fatos/anotações não ocultados, com cards e
  arestas redesenhados num SVG antes da rasterização.

O estado de orientação (“Nada consultado”) só aparece quando a derivação não trouxe nenhum nó. A
raiz é sempre clicável: o card abre o dossiê e a lupa abre a relação principal consultável.
Documento que ainda não está no cadastro passa pelo fluxo canônico de guardar como investigado,
com finalidade LGPD para PF, antes de liberar a execução.

## Persistência e limites

`POST /app/investigacao/{id}/salvar` aceita apresentação do nó, conteúdo manual (`rotulo`, `sub`,
`nota`, `tipo_manual`, `arquivo_id`), `arestas_manuais`, `nos_removidos` e
`arestas_removidas`. O `GrafoService::mesclar()` reincorpora essas declarações ao grafo derivado;
campos de fato enviados pelo browser continuam descartados. Os testes de round-trip cobrem a
fronteira. O retorno inclui a apresentação rederivada das lápides para a lista de restauração, mas
o jsonb continua guardando somente seus IDs. IDs de vínculo manual são reservados ao prefixo
`lnk_…`, impedindo colisão com arestas derivadas. O autosave mantém apenas um POST em voo; remover
nó/aresta dispara persistência imediata, e qualquer alteração feita durante a requisição entra
numa segunda gravação serializada.

## Decisão: SVG antes de PNG

Não foi adicionada dependência como `html2canvas`, nem usado `foreignObject`. O SVG é construído de
forma determinística com as arestas e cards que o canvas já conhece; imagens privadas são lidas com
a sessão atual e incorporadas como data URL. Depois tudo é desenhado num `<canvas>` em escala 2 e
baixado como PNG. Isso evita aumentar o bundle e as diferenças de rasterização de DOM
entre navegadores. O link temporário de download não recebe `data-link`, pois o SPA não deve tentar
navegar para um binário.
