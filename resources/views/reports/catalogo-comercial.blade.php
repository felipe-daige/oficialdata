{{--
    Catálogo comercial de consultas — a peça que o comercial manda para o cliente.

    🔴 NÃO usa `reports/layout.blade.php`, e isso é escolha, não esquecimento. Aquele layout é de
    relatório: Inter embutida, cabeçalho navy, tabelas e referências de procedência,
    rodapé com QR de conferência. Está certo para o dossiê, que é lido com lupa e precisa provar
    procedência. Esta peça é lida por quem ainda não comprou — tem outro trabalho, então tem outra
    tipografia, outra cor e outro ritmo.

    A outra diferença é o motor: o resto dos PDFs sai pelo dompdf, que não tem flex, nem grid, nem
    face embutida. Esta sai pelo Chrome do contêiner de RPA (`catalogo:pdf`), que imprime CSS de
    verdade. Por isso o mesmo arquivo serve de página na tela e de A4 na impressora.

    Dados: `App\Services\Advocacia\CatalogoPecaComercial::montar()`.
--}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Catálogo de Consultas OficialData</title>
<style>{!! file_get_contents(resource_path('views/reports/catalogo-comercial-fontes.css')) !!}</style>
<style>
:root{
  /* A tinta é mais escura que o navy da marca de propósito: texto corrido no navy cansa, e o navy
     precisa continuar significando "estrutura" (faixa, régua, marca) para não virar cor de corpo. */
  --tinta:#12233D;
  --navy:#1E4679;
  /* O navy da CAPA é mais fundo que o da marca: numa área de 600 cm² o tom da logo fica lavado e
     puxa para azul de apresentação corporativa. Mesmo matiz, escurecido. */
  --navy-fundo:#102A4C;
  --suave:#5A6B82;
  /* O ocre existe para UMA coisa: preço. Se aparecer em qualquer outro lugar, a página perde o
     único ponto que ela pede para o olho procurar. */
  --ocre:#B4832C;
  /* Sobre o navy o ocre de tabela some; este é o mesmo matiz puxado para a luz, só na capa. */
  --ocre-claro:#E3AC43;
  --papel:#FBFAF7;
  --fio:#E8EDF4;
  --folha-largura:210mm;
  --folha-margem:15mm;
}

*{box-sizing:border-box}
body{
  margin:0;
  background:#EDEFF3;
  color:var(--tinta);
  font-family:"IBM Plex Sans","Segoe UI",system-ui,sans-serif;
  font-size:11pt;
  line-height:1.45;
  -webkit-font-smoothing:antialiased;
}
h1,h2,h3{margin:0;font-weight:inherit}

/* ── A folha ─────────────────────────────────────────────────────────────────────────────────
   Na tela é um cartão sobre fundo cinza; na impressora é a própria página. Um bloco só, dois
   contextos — o que o cliente vê no link é literalmente o que sai no papel. */
.folha{
  width:var(--folha-largura);
  min-height:297mm;
  margin:0 auto 10mm;
  padding:var(--folha-margem);
  background:var(--papel);
  box-shadow:0 1px 3px rgba(18,35,61,.10),0 12px 32px rgba(18,35,61,.10);
  position:relative;
  display:flex;
  flex-direction:column;
}

/* ── Capa ────────────────────────────────────────────────────────────────────────────────────
   Capa ESCURA, miolo claro — o corte que separa "peça" de "relatório com folha de rosto".

   A primeira versão era um gráfico de barras com uma lista ao lado: informação certa, presença
   zero, e a página fazia dois trabalhos (capa e sumário). O sumário mudou para a folha seguinte e
   a capa ficou com três coisas — o que é, quanto custa, e quem assina o dado. */
.capa{padding:0;background:var(--navy-fundo);color:#fff;overflow:hidden}

.capa__topo{
  padding:14mm var(--folha-margem) 0;
  display:flex;align-items:center;justify-content:space-between;gap:8mm;
}
.marca{display:flex;align-items:center;gap:3.2mm}
.marca img{width:8.5mm;height:8.5mm;display:block}
.marca b{font-family:"Bricolage Grotesque","IBM Plex Sans",sans-serif;font-weight:700;font-size:14pt;letter-spacing:-.015em}
.capa__data{font-size:9pt;color:#9FB7D4;text-align:right;line-height:1.35}

.capa__meio{padding:0 var(--folha-margem);flex:1;display:flex;flex-direction:column;justify-content:center}

.capa__titulo{
  font-family:"Bricolage Grotesque","IBM Plex Sans",sans-serif;
  font-weight:700;font-size:38pt;line-height:1.04;letter-spacing:-.028em;
  max-width:152mm;text-wrap:balance;
}
.capa__sub{margin-top:6mm;font-size:11pt;color:#9FB7D4;line-height:1.55;max-width:124mm}
.capa__sub b{color:#fff;font-weight:600}

/* O preço modal entra como AFIRMAÇÃO, não como rótulo de gráfico. */
.capa__preco{
  margin-top:14mm;padding-top:9mm;
  border-top:1px solid rgba(255,255,255,.20);
  display:flex;align-items:baseline;gap:7mm;
}
.capa__preco-n{
  font-family:"Bricolage Grotesque","IBM Plex Sans",sans-serif;
  font-weight:800;font-size:78pt;line-height:.78;letter-spacing:-.045em;
  color:var(--ocre-claro);font-variant-numeric:tabular-nums;
}
.capa__preco-t{font-size:13pt;line-height:1.34;max-width:84mm}
.capa__preco-t b{color:var(--ocre-claro);font-weight:600;white-space:nowrap}

/* ── A parede de brasões ─────────────────────────────────────────────────────────────────────
   O pé da capa é uma prateleira de PAPEL com as marcas de quem emite o dado. É o ativo que
   ninguém copia de graça, e diz amplitude sem gastar mais um número.

   Fica sobre papel e não sobre o navy porque metade dos brasões é PNG de fundo branco: sobre o
   escuro cada um apareceria dentro do próprio retângulo claro. Na prateleira clara a placa some e
   sobra o brasão. */
.capa__marcas{
  background:var(--papel);
  padding:9mm var(--folha-margem) 10mm;
  color:var(--tinta);
}
.capa__marcas-t{font-size:9pt;color:var(--suave);margin-bottom:6mm}
/* Grade FIXA e não `flex-wrap`: com quebra livre a última fila vinha com um brasão sozinho
   (36 marcas em filas de 7), e um órfão numa parede de marcas lê como erro de diagramação. A view
   corta a lista no múltiplo do número de colunas — ver `$marcasGrade`. */
.marcas-grade{display:grid;grid-template-columns:repeat(6,1fr);gap:8mm 6mm;align-items:center}
.marcas-grade span{height:16mm;display:flex;align-items:center;justify-content:center}
.marcas-grade img{max-width:100%;max-height:100%;object-fit:contain;display:block}

/* ── Índice ──────────────────────────────────────────────────────────────────────────────────
   Os DOIS eixos do catálogo, agora numa folha só deles. Esfera responde "quem manda nisso?";
   categoria responde "que assunto?". Separá-los é o que deixa montar uma due diligence por esfera
   sem decorar nome de fonte. */
.indice-folha{page-break-before:always;break-before:page}
.indice-folha__t{
  font-family:"Bricolage Grotesque","IBM Plex Sans",sans-serif;
  font-weight:700;font-size:24pt;letter-spacing:-.02em;color:var(--navy);
  padding-bottom:4mm;border-bottom:2px solid var(--navy);margin-bottom:11mm;
}
.eixos{display:grid;grid-template-columns:1.15fr 1fr;gap:0 12mm;align-content:start}
.eixo__t{
  font-size:9pt;color:var(--suave);font-weight:500;
  padding-bottom:2mm;margin-bottom:6mm;border-bottom:1px solid var(--fio);
}

.esferas{display:grid;grid-template-columns:auto 1fr auto;gap:8.2mm 3.5mm;align-items:center}
.esferas__rot{font-size:9pt;white-space:nowrap}
.esferas__trilho{height:4mm;background:#E3E9F1}
.esferas__barra{height:100%;background:var(--navy)}
.esferas__n{
  font-size:10pt;font-weight:600;font-variant-numeric:tabular-nums;
  text-align:right;min-width:8mm;
}

/* O índice das categorias: lista de razão, com o número puxado para a margem direita pelo fio
   pontilhado. É como um sumário se lê — e a peça não tem número de página para oferecer. */
.indice{display:flex;flex-direction:column;gap:4.1mm}
.indice__l{display:flex;align-items:baseline;gap:2mm;font-size:9pt}
.indice__nome{white-space:nowrap}
.indice__fio{flex:1;border-bottom:1px dotted #C7D3E2;transform:translateY(-1mm)}
.indice__n{font-size:9.5pt;font-weight:600;font-variant-numeric:tabular-nums}

/* O terceiro bloco do índice. Sem ele a folha terminava as duas colunas na metade da altura e
   abria um vazio de 40% — e "quanto custa" é a pergunta que vem logo depois de "o que tem". */
.faixas{
  margin-top:13mm;padding-top:8mm;border-top:1px solid var(--fio);
}
.faixas__t{font-size:9pt;color:var(--suave);font-weight:500;margin-bottom:6mm}
.faixas__grade{display:grid;grid-template-columns:repeat(3,1fr);gap:8mm}
.faixa__n{
  font-family:"Bricolage Grotesque","IBM Plex Sans",sans-serif;
  font-weight:800;font-size:30pt;line-height:.9;letter-spacing:-.035em;
  color:var(--navy);font-variant-numeric:tabular-nums;
}
.faixa__l{font-size:10pt;font-weight:600;color:var(--ocre);margin-top:2.6mm;font-variant-numeric:tabular-nums}
.faixa__nota{font-size:9pt;color:var(--suave);line-height:1.45;margin-top:1.6mm}

.indice-folha__nota{
  margin-top:auto;padding-top:7mm;border-top:1px solid var(--fio);
  display:grid;grid-template-columns:1fr 1fr;gap:9mm;
  font-size:9pt;line-height:1.5;color:var(--suave);
}
.indice-folha__nota p{margin:0}
.indice-folha__nota strong{color:var(--tinta);font-weight:600}

/* ── Seção ───────────────────────────────────────────────────────────────────────────────────
   Cada grupo abre em folha própria — 11 grupos, e o leitor nunca encontra duas categorias na
   mesma dobra.

   🔴 É uma `<table>` por um motivo só, e não por serem dados tabulares: **o Chrome repete o
   `<thead>` em toda página que a tabela ocupa**, e é a única forma de ter cabeçalho corrente sem
   polyfill. Sem isso, a segunda página de uma categoria longa (judiciais tem 25 fontes, processual
   15) começava com uma lista de certidões sem dizer de que categoria — foi o defeito da primeira
   prova. A alternativa era vendorizar o Paged.js; 40 linhas de tabela custam menos que uma
   dependência de layout. */
.secao{page-break-before:always;break-before:page;display:table;width:100%;border-collapse:collapse}
.secao thead{display:table-header-group}
.secao th{padding:0;font-weight:inherit;text-align:left}
.secao__cab{
  display:flex;align-items:baseline;justify-content:space-between;gap:6mm;
  border-bottom:2px solid var(--navy);
  padding-bottom:2.4mm;margin-bottom:1mm;
}
.secao__titulo{
  font-family:"Bricolage Grotesque","IBM Plex Sans",sans-serif;
  font-weight:700;font-size:15pt;letter-spacing:-.01em;color:var(--navy);
}
.secao__n{font-size:9pt;color:var(--suave);white-space:nowrap}

/* ── A linha ─────────────────────────────────────────────────────────────────────────────────
   Linha de razão, não cartão: sem caixa, sem sombra, sem canto arredondado. O que separa é o fio,
   e o que organiza a página é a coluna de preço à direita — a única vertical forte do miolo. */
.linha{page-break-inside:avoid;break-inside:avoid}
.linha > td{
  padding:3.1mm 0;
  border-bottom:1px solid var(--fio);
  vertical-align:top;
}
.linha:last-child > td{border-bottom:0}

.linha__marca{width:11mm;padding-right:4mm !important}
.linha__marca > *{
  width:11mm;height:11mm;
  display:flex;align-items:center;justify-content:center;
  overflow:hidden;
}
.linha__marca img{max-width:100%;max-height:100%;object-fit:contain;display:block}
/* Sem brasão: a sigla curada da fonte, a mesma que o card usa na tela. */
.linha__sigla{
  width:100%;height:100%;
  display:flex;align-items:center;justify-content:center;
  background:var(--navy);color:#fff;
  font-size:9pt;font-weight:600;letter-spacing:.02em;
}

.linha__nome{font-size:10pt;font-weight:600;line-height:1.25}
.linha__meta{font-size:9pt;color:var(--suave);margin-top:.6mm}
.linha__desc{font-size:10pt;color:#38495F;margin-top:1.1mm;max-width:105mm}

.linha__venda{text-align:right;width:36mm;padding-left:5mm !important}
.linha__apartir{font-size:9pt;color:var(--suave);line-height:1}
.linha__preco{
  font-size:14pt;font-weight:700;color:var(--ocre);
  font-variant-numeric:tabular-nums;line-height:1.1;white-space:nowrap;
}
/* O slug fica sob o preço porque a coluna da direita responde uma pergunta só: como eu compro
   isto? O preço é a resposta comercial; o slug é a resposta técnica — é o identificador que o
   cliente escreve na chamada de API. Só aparece nas fontes com API ABERTA (27/10/2026): antes a
   peça imprimia a chave interna em todas e prometia API para o catálogo inteiro. */
.linha__slug{
  font-family:"IBM Plex Mono",ui-monospace,monospace;
  font-size:9pt;color:var(--suave);margin-top:.9mm;
  line-height:1.3;white-space:nowrap;
}

/* As fontes A CAMINHO, dentro da mesma seção. Não ganham caixa nem cor própria: perdem peso. A
   diferença entre "isto roda hoje" e "isto vai rodar" tem de ser legível de relance, e o jeito
   mais barato de dizer isso numa lista impressa é tirar tinta, não acrescentar enfeite. */
.subcab > td{
  padding:7mm 0 2.4mm !important;
  border-bottom:1px solid var(--fio) !important;
}
.subcab__t{
  display:flex;align-items:baseline;justify-content:space-between;gap:6mm;
  font-size:9pt;color:var(--suave);
}
.linha--breve .linha__nome{color:#41546E;font-weight:500}
.linha--breve .linha__marca img{opacity:.42}
.linha--breve .linha__sigla{background:#9FAEC2}
.linha--breve .linha__desc{color:#6A7C93}
/* 🔴 Sem preço em ocre. O ocre é a coluna do que se compra, e uma fonte a caminho não se compra —
   pôr o número lá convidaria o leitor a somá-la no orçamento. O que vai no lugar é o estado. */
.linha--breve .linha__estado{
  font-size:9pt;color:var(--suave);line-height:1.3;
  border:1px solid #D4DDE8;padding:1mm 2mm;display:inline-block;
}
.linha--breve .linha__preco-breve{
  font-size:9pt;color:var(--suave);margin-top:1.4mm;
  font-variant-numeric:tabular-nums;white-space:nowrap;
}

/* ── Fecho ───────────────────────────────────────────────────────────────────────────────────
   Contracapa NAVY, espelhando a capa — o catálogo abre e fecha no mesmo escuro, e a peça ganha
   as duas tampas de um documento em vez de terminar numa folha de texto.

   Duas versões ficaram pelo caminho e valem como aviso:
     1ª — quatro parágrafos num grid 2×2 com o domínio de legenda. Não era CTA: nenhuma ação,
          nenhum próximo passo.
     2ª — virou CTA, mas com `justify-content:center` numa folha de altura livre: o bloco flutuava
          no meio, com branco em cima e embaixo, e parecia que a página tinha acabado antes da
          hora. Centrar só funciona quando há altura contra a qual centrar.

   Agora a folha tem TRÊS zonas (topo, meio, pé) distribuídas por `space-between`, que é o que a
   faz ocupar o papel inteiro em vez de empilhar do topo e parar. */
.cta{
  page-break-before:always;break-before:page;
  padding:0;background:var(--navy-fundo);color:#fff;overflow:hidden;
  justify-content:space-between;
}
.cta__topo{
  padding:14mm var(--folha-margem) 0;
  display:flex;align-items:center;justify-content:space-between;gap:8mm;
}
.cta__meio{padding:0 var(--folha-margem);flex:1;display:flex;flex-direction:column;justify-content:center}

.cta__t{
  font-family:"Bricolage Grotesque","IBM Plex Sans",sans-serif;
  font-weight:700;font-size:33pt;line-height:1.07;letter-spacing:-.025em;
  max-width:150mm;text-wrap:balance;
}
.cta__lead{margin-top:6mm;font-size:12.5pt;line-height:1.5;max-width:124mm;color:#9FB7D4}
.cta__lead b{color:#fff;font-weight:600;white-space:nowrap}

/* 🔴 O bloco de ação INVERTE sobre o navy: papel com tinta navy. Um bloco navy sobre fundo navy
   seria invisível, e é a mesma regra que o design system já aplica no cabeçalho de tela — sobre o
   escuro, a ação principal é branca. */
.cta__acao{
  margin-top:12mm;
  background:var(--papel);color:var(--navy);
  padding:9mm 10mm;
  display:flex;align-items:center;justify-content:space-between;gap:8mm;
}
.cta__acao-rot{font-size:9pt;color:var(--suave);margin-bottom:2mm}
.cta__acao-end{
  font-family:"Bricolage Grotesque","IBM Plex Sans",sans-serif;
  font-weight:700;font-size:23pt;letter-spacing:-.015em;line-height:1;
}
.cta__acao-nota{font-size:9pt;color:var(--suave);text-align:right;line-height:1.5;max-width:54mm}

/* O pé é a zona das razões: apoio, não assunto — por isso mora abaixo da ação e num corpo menor. */
.cta__pe{padding:0 var(--folha-margem) 13mm}
.cta__razoes{
  padding-top:9mm;border-top:1px solid rgba(255,255,255,.18);
  display:grid;grid-template-columns:1fr 1fr;gap:7mm 10mm;
}
.cta__razao h3{font-size:9.6pt;font-weight:600;margin-bottom:1.4mm;color:#fff}
.cta__razao p{margin:0;font-size:9pt;color:#9FB7D4;line-height:1.5}

.cta__assinatura{
  margin-top:10mm;padding-top:6mm;border-top:1px solid rgba(255,255,255,.18);
  display:flex;justify-content:space-between;align-items:baseline;gap:8mm;
  font-size:9pt;color:#9FB7D4;
}
.cta__assinatura b{
  font-family:"Bricolage Grotesque","IBM Plex Sans",sans-serif;
  font-weight:700;font-size:12pt;color:#fff;letter-spacing:-.01em;
}

/* ── Impressão ───────────────────────────────────────────────────────────────────────────────
   🔴 A capa usa PÁGINA NOMEADA, e é a única forma de sangrar no Chrome. Margem negativa não
   resolve: o que cai na faixa de margem do `@page` é RECORTADO, então a faixa navy saía com
   branco em volta e o texto dela cortado no topo. Com `@page sangria{margin:0}` a folha da capa não
   tem margem nenhuma e quem afasta o conteúdo da borda é o padding dos blocos internos.

   O miolo mantém margem no `@page` (e não em padding da folha) porque seção longa quebra em duas
   páginas: padding só é desenhado no início e no fim da CAIXA, então a segunda página começaria
   colada na borda do papel. Margem de `@page` se repete em toda página — padding não. */
@page{size:A4 portrait;margin:15mm 15mm 16mm}
@page sangria{margin:0}
@media print{
  body{background:#fff}
  .folha{
    width:auto;min-height:0;margin:0;padding:0;
    box-shadow:none;background:transparent;
  }
  .capa,.cta{page:sangria;height:297mm;overflow:hidden;background:var(--navy-fundo)}
  .secao,.indice-folha{padding-top:0}
  /* A regra de `.folha` acima zera a largura para `auto`, e numa `<table>` isso vira
     shrink-to-fit: a seção encolhia ~25mm e a página ficava com margem direita torta. */
  .secao{width:100%}
  /* `.folha` zera o `min-height` na impressão, e sem altura a nota do rodapé do índice (que usa
     `margin-top:auto`) sobe e cola no conteúdo. 297mm menos a margem de `@page` (15 em cima, 16
     embaixo) é a altura útil da folha. A contracapa não precisa disto: ela sangra, como a capa. */
  .indice-folha{min-height:calc(297mm - 31mm)}
}

/* ── Tela estreita ───────────────────────────────────────────────────────────────────────────
   A peça é desenhada em A4, mas o link chega no celular. A folha deixa de ter largura de papel e
   a linha vira duas faixas: identificação em cima, preço embaixo — nunca uma tabela rolando. */
@media screen and (max-width:230mm){
  :root{--folha-largura:100%;--folha-margem:16px}
  body{font-size:14px}
  .folha{min-height:0;margin-bottom:12px}

  .capa__topo{padding:22px 16px 0}
  .capa__meio{padding:28px 16px 32px}
  .capa__titulo{font-size:32px;max-width:none}
  .capa__sub{font-size:16px;max-width:none;margin-top:14px}
  .capa__preco{margin-top:28px;padding-top:20px;flex-direction:column;gap:6px}
  .capa__preco-n{font-size:68px}
  .capa__preco-t{font-size:17px;max-width:none}
  .capa__marcas{padding:20px 16px 24px}
  .marcas-grade{gap:18px 16px}
  .marcas-grade span{height:40px}

  .indice-folha__t{font-size:24px;margin-bottom:22px}
  .eixos{grid-template-columns:1fr;gap:26px}
  .esferas{grid-template-columns:auto 1fr auto;gap:12px 10px}
  .esferas__rot,.esferas__n{font-size:13px}
  .esferas__trilho{height:10px}
  .indice__l{font-size:13px}
  .faixas{margin-top:24px;padding-top:18px}
  .faixas__grade{grid-template-columns:1fr;gap:16px}
  .faixa__n{font-size:34px}
  .faixa__l{font-size:15px}
  .faixa__nota{font-size:13px}
  .indice-folha__nota{grid-template-columns:1fr;gap:12px}

  /* Tabela não cabe em 400px: vira bloco, e a linha vira um cartão de duas faixas. O `<thead>`
     perde o papel de cabeçalho corrente (não há página), então volta a ser só um título. */
  .secao,.secao thead,.secao tbody,.secao tr,.secao th,.secao td{display:block;width:auto}
  .linha{display:grid;grid-template-columns:34px 1fr;gap:0 12px;
         padding:14px 0;border-bottom:1px solid var(--fio)}
  .linha > td{padding:0;border-bottom:0}
  .linha__marca{width:34px;padding-right:0 !important}
  .linha__marca > *{width:34px;height:34px}
  .linha__nome{font-size:15px}
  .linha__meta,.linha__desc{font-size:13px;max-width:none}
  .linha__venda{grid-column:2;width:auto;padding-left:0 !important;
                text-align:left;margin-top:6px;display:flex;align-items:baseline;gap:8px}
  .linha__slug{font-size:9pt;margin-top:0;white-space:normal;word-break:break-all}
  .secao__titulo{font-size:19px}
  .subcab > td{padding:18px 0 8px !important}
  .subcab__t{font-size:13px}
  .linha__estado{font-size:12px}
  .linha__preco-breve{font-size:13px}

  .cta__topo{padding:22px 16px 0}
  .cta__meio{padding:28px 16px 32px}
  .cta__pe{padding:0 16px 24px}
  .cta__t{font-size:26px;max-width:none}
  .cta__lead{font-size:16px;max-width:none}
  .cta__acao{flex-direction:column;align-items:flex-start;gap:14px;padding:20px}
  .cta__acao-end{font-size:20px;word-break:break-all}
  .cta__acao-nota{text-align:left;max-width:none}
  .cta__razoes{grid-template-columns:1fr;gap:18px}
  .cta__pe{flex-direction:column;gap:8px}
}
@media screen {
  body{font-size:16px}
  .capa__data,.capa__sobre,.capa__nota,.capa__escopo,.eixo__t,.esferas__rot,.esferas__n,.indice__l,.faixas__t,.faixa__nota,.indice-folha__nota,.secao__n,.linha__meta,.linha__desc,.linha__apartir,.linha__slug,.linha__sigla,.subcab__t,.linha__estado,.linha__preco-breve,.cta__acao-rot,.cta__acao-nota,.cta__razao,.cta__assinatura{font-size:14px}
  .linha__nome{font-size:16px}
  .faixa__l{font-size:14px}
  .capa__marcas-t,.indice__n,.cta__razao h3,.cta__razao p,.linha--breve .linha__estado,.linha--breve .linha__preco-breve{font-size:14px}
}

</style>
</head>
<body>

@php
    $brl = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');

    // Mês por extenso escrito aqui, e não por `translatedFormat`: o locale do app é `en`, e a capa
    // saiu com "September de 2026" na primeira prova. Carregar tradução de data para uma linha de
    // capa custa mais do que a linha vale.
    $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
        'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $mes = $meses[((int) $peca['gerado_em']->format('n')) - 1];
    $ano = $peca['gerado_em']->format('Y');
    $dia = (int) $peca['gerado_em']->format('j');

    // A parede da capa é uma grade de 6 colunas por 4 filas. O rótulo diz "alguns", então mostrar
    // parte não mente — e o corte exato em 6×4 evita a última fila com um brasão solto, que numa
    // parede de marcas lê como erro de diagramação.
    $colunasMarcas = 6;
    $filasMarcas = 4;
    $marcasGrade = array_slice($peca['marcas'], 0, $colunasMarcas * $filasMarcas);
@endphp

{{-- ── CAPA ────────────────────────────────────────────────────────────────────────────── --}}
<section class="folha capa">
    <div class="capa__topo">
        <div class="marca">
            <img src="{{ \App\Support\PdfReport::simboloDataUri() }}" alt="">
            <b>OficialData</b>
        </div>
        <div class="capa__data">
            Catálogo de consultas<br>
            {{ $mes }} de {{ $ano }}
        </div>
    </div>

    <div class="capa__meio">
        <h1 class="capa__titulo">Consulte a fonte oficial, não o que dizem sobre ela.</h1>

        <p class="capa__sub">
            <b>{{ $peca['total'] }} fontes</b> em {{ count($peca['grupos']) }} categorias —
            tribunais, receitas, cartórios, órgãos ambientais e cadastros de sanção. Toda consulta
            parte de um CPF ou CNPJ e devolve o comprovante da origem.
        </p>

        @if($peca['com_preco'])
            <div class="capa__preco">
                <div class="capa__preco-n">{{ $peca['manchete']['total'] }}</div>
                <div class="capa__preco-t">
                    delas custam <b>{{ $brl($peca['manchete']['preco']) }}</b> por consulta.
                    Sem mensalidade obrigatória e sem pacote fechado.
                </div>
            </div>
        @else
            {{-- Versão sem preço: o número da capa passa a ser quem assina o dado. --}}
            <div class="capa__preco">
                <div class="capa__preco-n">{{ $peca['orgaos'] }}</div>
                <div class="capa__preco-t">
                    <b>órgãos públicos</b> consultados direto na origem, numa plataforma só.
                </div>
            </div>
        @endif
    </div>

    <div class="capa__marcas">
        <div class="capa__marcas-t">Alguns dos órgãos que assinam o dado deste catálogo</div>
        <div class="marcas-grade">
            @foreach($marcasGrade as $marca)
                <span><img src="{{ $marca }}" alt=""></span>
            @endforeach
        </div>
    </div>
</section>

{{-- ── ÍNDICE ──────────────────────────────────────────────────────────────────────────── --}}
<section class="folha indice-folha">
    <h2 class="indice-folha__t">O que há aqui dentro</h2>

    <div class="eixos">
        <div>
            <div class="eixo__t">Quem emite o dado</div>
            <div class="esferas">
                @foreach($peca['esferas'] as $esfera)
                    <div class="esferas__rot">{{ $esfera['label'] }}</div>
                    <div class="esferas__trilho">
                        <div class="esferas__barra" style="width: {{ $esfera['pct'] }}%"></div>
                    </div>
                    <div class="esferas__n">{{ $esfera['total'] }}</div>
                @endforeach
            </div>
        </div>

        <div>
            <div class="eixo__t">O que você procura</div>
            <div class="indice">
                @foreach($peca['grupos'] as $grupo)
                    <div class="indice__l">
                        <span class="indice__nome">{{ $grupo['label'] }}</span>
                        <span class="indice__fio"></span>
                        <span class="indice__n">{{ count($grupo['fontes']) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    @if($peca['com_preco'])
    <div class="faixas">
        <div class="faixas__t">Quanto custa a consulta</div>
        <div class="faixas__grade">
            @foreach($peca['faixas'] as $faixa)
                <div>
                    <div class="faixa__n">{{ $faixa['total'] }}</div>
                    <div class="faixa__l">{{ $faixa['label'] }}</div>
                    @if($faixa['nota'])
                        <div class="faixa__nota">{{ $faixa['nota'] }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
    @endif

    <div class="indice-folha__nota">
        <p>
            Uma due diligence precisa das <strong>três esferas</strong>. Federal, estadual e
            municipal são certidões independentes, emitidas por órgãos diferentes — faltar uma é o
            furo mais comum de um dossiê.
        </p>
        @if($peca['total_api'] > 0)
            <p>
                {{ $peca['total_api'] }} {{ $peca['total_api'] === 1 ? 'fonte também responde' : 'fontes também respondem' }} por <strong>API</strong>, para integrar ao
                seu sistema: vêm marcadas com o identificador da chamada {{ $peca['com_preco'] ? 'ao lado do preço' : 'à direita do nome' }}. As demais
                rodam na plataforma.
            </p>
        @endif
    </div>
</section>

{{-- ── CATEGORIAS ──────────────────────────────────────────────────────────────────────── --}}
@foreach($peca['grupos'] as $grupo)
    <table class="folha secao">
        <thead>
            <tr><th colspan="3">
                <div class="secao__cab">
                    <h2 class="secao__titulo">{{ $grupo['label'] }}</h2>
                    <div class="secao__n">
                        {{ count($grupo['fontes']) }} {{ count($grupo['fontes']) === 1 ? 'fonte' : 'fontes' }}
                        @if($grupo['em_breve'])
                            · {{ count($grupo['em_breve']) }} a caminho
                        @endif
                    </div>
                </div>
            </th></tr>
        </thead>
        <tbody>
        @foreach($grupo['fontes'] as $fonte)
            <tr class="linha">
                <td class="linha__marca">
                    @if($fonte['orgao_logo'])
                        <img src="{{ $fonte['orgao_logo'] }}" alt="">
                    @else
                        <div class="linha__sigla">{{ $fonte['monograma'] }}</div>
                    @endif
                </td>

                <td>
                    <h3 class="linha__nome">{{ $fonte['nome'] }}</h3>
                    <div class="linha__meta">
                        @php
                            $meta = array_filter([
                                $fonte['orgao_nome'],
                                $fonte['esfera_label'],
                                implode('/', $fonte['tipos_pessoa']) ?: null,
                            ]);
                        @endphp
                        {{ implode(' · ', $meta) }}
                    </div>
                    @if($fonte['descricao'])
                        <p class="linha__desc">{{ $fonte['descricao'] }}</p>
                    @endif
                </td>

                <td class="linha__venda">
                    @if($peca['com_preco'])
                        @if($fonte['a_partir_de'])
                            <div class="linha__apartir">a partir de</div>
                        @endif
                        <div class="linha__preco">{{ $brl($fonte['preco']) }}</div>
                    @endif
                    @if($fonte['api_slug'])
                        <div class="linha__slug">API · {{ $fonte['api_slug'] }}</div>
                    @endif
                </td>
            </tr>
        @endforeach

        @if($grupo['em_breve'])
            <tr class="subcab"><td colspan="3">
                <div class="subcab__t">
                    <span>A caminho</span>
                    <span>{{ count($grupo['em_breve']) }} {{ count($grupo['em_breve']) === 1 ? 'fonte' : 'fontes' }}</span>
                </div>
            </td></tr>

            @foreach($grupo['em_breve'] as $fonte)
                <tr class="linha linha--breve">
                    <td class="linha__marca">
                        @if($fonte['orgao_logo'])
                            <img src="{{ $fonte['orgao_logo'] }}" alt="">
                        @else
                            <div class="linha__sigla">{{ $fonte['monograma'] }}</div>
                        @endif
                    </td>

                    <td>
                        <h3 class="linha__nome">{{ $fonte['nome'] }}</h3>
                        <div class="linha__meta">
                            @php
                                $meta = array_filter([
                                    $fonte['orgao_nome'],
                                    $fonte['esfera_label'],
                                    implode('/', $fonte['tipos_pessoa']) ?: null,
                                ]);
                            @endphp
                            {{ implode(' · ', $meta) }}
                        </div>
                        @if($fonte['descricao'])
                            <p class="linha__desc">{{ $fonte['descricao'] }}</p>
                        @endif
                    </td>

                    <td class="linha__venda">
                        <span class="linha__estado">{{ $fonte['estado_label'] }}</span>
                        @if($peca['com_preco'])
                            <div class="linha__preco-breve">
                                {{ $fonte['a_partir_de'] ? 'a partir de ' : '' }}{{ $brl($fonte['preco']) }}
                            </div>
                        @endif
                        @if($fonte['api_slug'])
                        <div class="linha__slug">API · {{ $fonte['api_slug'] }}</div>
                    @endif
                    </td>
                </tr>
            @endforeach
        @endif
        </tbody>
    </table>
@endforeach

{{-- ── CONTRACAPA ──────────────────────────────────────────────────────────────────────── --}}
<section class="folha cta">
    <div class="cta__topo">
        <div class="marca">
            <img src="{{ \App\Support\PdfReport::simboloDataUri() }}" alt="">
            <b>OficialData</b>
        </div>
        <div class="capa__data">
            {{ $peca['total'] }} fontes disponíveis
            @if($peca['total_em_breve'])
                <br>{{ $peca['total_em_breve'] }} a caminho
            @endif
        </div>
    </div>

    <div class="cta__meio">
        <h2 class="cta__t">Comece por um CNPJ que já está na sua carteira.</h2>

        <p class="cta__lead">
            Crie a conta grátis e solicite <b>{{ $peca['oferta']['dias'] }} dias do {{ $peca['oferta']['plano'] }}</b>.
            @if($peca['oferta']['aprovacao_manual'])
                Responda o formulário e aguarde a aprovação manual do administrador.
            @endif
        </p>

        <div class="cta__acao">
            <div>
                <div class="cta__acao-rot">Criar conta</div>
                <div class="cta__acao-end">{{ \App\Support\PdfReport::emissor() }}</div>
            </div>
            <div class="cta__acao-nota">
                Sem cartão para começar.@if($peca['com_preco']) O saldo é debitado por consulta entregue.@endif
            </div>
        </div>
    </div>

    <div class="cta__pe">
        <div class="cta__razoes">
            @if($peca['com_preco'])
                <div class="cta__razao">
                    <h3>Você paga por consulta</h3>
                    <p>Escolhe as fontes, vê o total antes de executar e o saldo sai do que foi
                       entregue. Sem pacote fechado.</p>
                </div>
                <div class="cta__razao">
                    <h3>Fonte que falha não cobra</h3>
                    <p>Origem fora do ar devolve a consulta como indisponível e estorna o valor daquela
                       fonte — não o lote inteiro, e não depois de reclamar.</p>
                </div>
            @else
                <div class="cta__razao">
                    <h3>Investigação numa tela só</h3>
                    <p>Parta de um CPF ou CNPJ e abra as empresas, os sócios e os bens ligados a ele,
                       com cada resultado guardado no mesmo lugar.</p>
                </div>
                <div class="cta__razao">
                    <h3>Rotina do escritório</h3>
                    <p>Intimações pela OAB com os prazos numa agenda, aviso quando surge processo
                       novo contra um cliente ou devedor e cálculos de atualização de débito.</p>
                </div>
            @endif
            <div class="cta__razao">
                <h3>O documento fica com você</h3>
                <p>O comprovante emitido pela origem é arquivado junto do resultado e continua
                   acessível depois, inclusive no PDF do dossiê.</p>
            </div>
            @if($peca['total_api'] > 0)
                <div class="cta__razao">
                    <h3>Também por API</h3>
                    <p>{{ $peca['total_api'] }} {{ $peca['total_api'] === 1 ? 'fonte responde' : 'fontes respondem' }} por token, com escopo por fonte e webhook de
                       conclusão para as que levam horas. Vêm marcadas com API na lista.</p>
                </div>
            @endif
        </div>

        <div class="cta__assinatura">
            <span>@if($peca['com_preco'])Preços de tabela, sem desconto de plano ou acordo.<br>
                  @endif Catálogo de {{ $dia }} de {{ $mes }} de {{ $ano }}.</span>
            <b>{{ \App\Support\PdfReport::emissor() }}</b>
        </div>
    </div>
</section>

</body>
</html>
