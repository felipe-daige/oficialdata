<div class="home-live" data-home-live>

<section class="hero">
  <svg class="rosette" viewBox="0 0 860 860" data-rosette aria-hidden="true"></svg>
  <div class="wrap hero__in">
    <div class="hero__copy">
      <h1 class="entra">Cada órgão responde. Você decide.</h1>
      <p class="hero__sub entra entra--2">Consulte CPF e CNPJ em certidões, processos, protestos e bens, direto nas fontes oficiais. Você vê o preço de cada fonte antes, o resultado de cada uma depois, e recebe o dossiê em PDF.</p>
      <div class="hero__acts entra entra--3"><a class="btn btn--primary" href="{{ route('signup') }}">Criar conta grátis</a><a class="link" href="#consultar">Consultar CNPJ grátis, sem cadastro</a></div>
      <p class="hero__nota entra entra--3">Conta grátis, sem cartão. 170+ fontes no catálogo.</p>
      @if($homeAoVivo['status'])<p class="entra entra--3"><span class="status-pill"><i class="st__pulso" aria-hidden="true"></i>{{ $homeAoVivo['status']['operacionais'] }} de {{ $homeAoVivo['status']['total'] }} integrações operando agora</span></p>@endif
    </div>
    <div class="entra entra--4"><div class="live live--v2" data-live role="group" aria-label="Demonstração de uma consulta de CNPJ com dados fictícios">
  <div class="live__head">
    <div class="live__alvo"><span class="live__tipo">CNPJ</span><strong>11.222.333/0001-81</strong><span>Atlas Tecnologia Demo</span></div>
    <span class="live__demo">Demonstração</span>
  </div>
  <ol class="live__fontes" aria-label="Resultados da demonstração">
@foreach($homeAoVivo['fontes'] as $fonte)
<li data-estado="pronto" data-tom="{{ $fonte['tom'] }}" data-resultado="{{ $fonte['resultado'] }}" data-prova="{{ $fonte['prova'] }}" data-preco="{{ $fonte['preco'] }}" data-tempo="{{ $fonte['tempo'] }}" data-logo="{{ $fonte['logo'] }}" data-nome="{{ $fonte['nome'] }}" data-orgao="{{ $fonte['orgao'] }}" data-chave="{{ $fonte['chave'] }}">
<img src="{{ $fonte['logo'] }}" alt="" width="30" height="30"><div class="live__fonte"><strong>{{ $fonte['nome'] }}</strong><small>{{ $fonte['orgao'] }}</small></div><span class="live__res"><span class="live__status"><span class="live__txt">{{ $fonte['resultado'] }}</span></span><span class="live__prova">{{ $fonte['prova'] }}</span></span><span class="live__preco">{{ $fonte['preco_label'] }}</span>
</li>
@endforeach
</ol>
  <div class="live__foot">
    <div class="live__barra" aria-hidden="true"><i></i></div>
    <p class="live__resumo"><span><strong data-live-contagem>{{ count($homeAoVivo['fontes']) }} de {{ count($homeAoVivo['fontes']) }} fontes</strong> responderam</span><span><strong data-live-achados>{{ collect($homeAoVivo['fontes'])->where('tom', 'pos')->count() }}</strong> com apontamento</span><span>Cobrado <strong data-live-total>{{ $homeAoVivo['total_label'] }}</strong></span></p>
    <button class="live__repetir" type="button" data-live-repetir>Repetir</button>
  </div>
  <div class="live__dossie">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5"/><rect x="14" y="15" width="4" height="4" rx=".5"/></svg>
    <div><strong>Relatório pronto</strong><small>PDF com {{ count($homeAoVivo['fontes']) }} resultados, os comprovantes e QR de conferência.</small></div>
    <span class="carimbo" aria-hidden="true">CONSULTA<br>CONCLUÍDA<span>{{ now()->format('d/m/Y') }}</span></span>
  </div>
</div></div>
  </div>
</section>
<section class="rail"><div class="wrap">
  <p>Consultas direto em órgãos como</p>
  <ul>
    <li><img src="{{ asset('images/orgaos/receita-federal.svg') }}" alt="">Receita Federal</li><li><img src="{{ asset('images/orgaos/pgfn.png') }}" alt="" width="240" height="215">PGFN</li><li><img src="{{ asset('images/orgaos/caixa.png') }}" alt="" width="256" height="256">Caixa</li><li><img src="{{ asset('images/orgaos/tst.png') }}" alt="" width="48" height="48">TST</li><li><img src="{{ asset('images/orgaos/cnj.svg') }}" alt="">CNJ</li><li><img src="{{ asset('images/orgaos/tcu.png') }}" alt="" width="256" height="256">TCU</li><li><img src="{{ asset('images/orgaos/onr.svg') }}" alt="">Registro de imóveis</li><li><img src="{{ asset('images/orgaos/cenprot.png') }}" alt="" width="240" height="240">Cartórios de protesto</li>
  </ul>
</div></section>
<section class="story"><div class="wrap story__in">
  <div class="story__head"><h2>Do resultado ao dossiê.</h2><p>O que a consulta encontra vira um caso que você investiga, acompanha e entrega.</p></div>
  <ol class="passos"><li class="passo is-ativo" data-passo="1"><h3>Leia o veredito de cada fonte</h3><p>A mesa de análise reúne o veredito, os detalhes e a primeira página do comprovante. Dívida ativa, certidão positiva e protestos aparecem com valores, datas e cartórios.</p><a class="link" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'consultas']) }}">Conhecer Consultas</a>
      <picture class="passo__img passo__img--mesa so-claro"><source media="(max-width: 760px)" srcset="{{ asset('images/landing/home/mesa-analise-mobile-light-74f95ef260.webp') }}" width="776" height="2032"><img class="" src="{{ asset('images/landing/home/mesa-analise-light-9530aecfd9.webp') }}" alt="Mesa de análise: CND Federal positiva com débitos, informações detalhadas e primeira página do comprovante fictício" loading="lazy" width="1888" height="1328"></picture><picture class="passo__img passo__img--mesa so-escuro"><source media="(max-width: 760px)" srcset="{{ asset('images/landing/home/mesa-analise-mobile-dark-a51c272c14.webp') }}" width="776" height="2032"><img class="" src="{{ asset('images/landing/home/mesa-analise-dark-05663c1e35.webp') }}" alt="Mesa de análise: CND Federal positiva com débitos, informações detalhadas e primeira página do comprovante fictício" loading="lazy" width="1888" height="1328"></picture></li><li class="passo" data-passo="2"><h3>Siga os vínculos</h3><p>Sócios, empresas, possíveis parentes, telefones e bens em um mapa. Quando dois caminhos chegam à mesma empresa, a ligação mostra os dois.</p><a class="link" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'investigacao']) }}">Conhecer Investigação</a>
      <img class="passo__img so-claro" src="{{ asset('images/landing/home/rede2-light-97ffe46588.webp') }}" alt="Canvas de investigação com 16 pessoas, empresas, veículos e imóveis ligados" loading="lazy" width="1800" height="1121"><img class="passo__img so-escuro" src="{{ asset('images/landing/home/rede2-dark-4a41cdcea7.webp') }}" alt="Canvas de investigação com 16 pessoas, empresas, veículos e imóveis ligados" loading="lazy" width="1800" height="1121"></li><li class="passo" data-passo="3"><h3>Acompanhe os processos</h3><p>Monitore movimentações por número, CPF, CNPJ ou OAB, vigie novas ações de uma parte e leve os prazos para a agenda.</p><a class="link" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'monitoramento']) }}">Conhecer Processos</a>
      <img class="passo__img so-claro" src="{{ asset('images/landing/home/processo-light-fa2920b3e6.webp') }}" alt="Processo monitorado com prazo para amanhã e uma movimentação nova" loading="lazy" width="1888" height="804"><img class="passo__img so-escuro" src="{{ asset('images/landing/home/processo-dark-fd14a5cd07.webp') }}" alt="Processo monitorado com prazo para amanhã e uma movimentação nova" loading="lazy" width="1888" height="804"></li><li class="passo" data-passo="4"><h3>Entregue o dossiê</h3><p>O PDF traz cada resultado com a origem, os apontamentos em destaque e o QR que permite a qualquer pessoa conferir a autenticidade.</p><a class="link" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'relatorios']) }}">Conhecer Relatórios</a>
      <img class="passo__img passo__img--papel" src="{{ asset('images/landing/home/dossie-p5-41448f27a8.webp') }}" alt="Página do relatório em PDF com a dívida ativa da União e a CND Federal positivas" loading="lazy" width="1100" height="1555"></li></ol>
  <div class="palco" aria-hidden="true"><figure data-quadro="1" class="is-ativo quadro--mesa"><img class="so-claro" src="{{ asset('images/landing/home/mesa-analise-light-9530aecfd9.webp') }}" alt="Mesa de análise: CND Federal positiva com débitos, informações detalhadas e primeira página do comprovante fictício" loading="lazy" width="1888" height="1328"><img class="so-escuro" src="{{ asset('images/landing/home/mesa-analise-dark-05663c1e35.webp') }}" alt="" loading="lazy" width="1888" height="1328"></figure><figure data-quadro="2" class=""><img class="so-claro" src="{{ asset('images/landing/home/rede2-light-97ffe46588.webp') }}" alt="Canvas de investigação com 16 pessoas, empresas, veículos e imóveis ligados" loading="lazy" width="1800" height="1121"><img class="so-escuro" src="{{ asset('images/landing/home/rede2-dark-4a41cdcea7.webp') }}" alt="" loading="lazy" width="1800" height="1121"></figure><figure data-quadro="3" class=""><img class="so-claro" src="{{ asset('images/landing/home/processo-light-fa2920b3e6.webp') }}" alt="Processo monitorado com prazo para amanhã e uma movimentação nova" loading="lazy" width="1888" height="804"><img class="so-escuro" src="{{ asset('images/landing/home/processo-dark-fd14a5cd07.webp') }}" alt="" loading="lazy" width="1888" height="804"></figure><figure data-quadro="4" class="quadro--papel"><img class="papel papel--tras" src="{{ asset('images/landing/home/dossie-p1-8e299ade44.webp') }}" alt="" loading="lazy" width="1100" height="1555"><img class="papel papel--frente" src="{{ asset('images/landing/home/dossie-p5-41448f27a8.webp') }}" alt="Página do relatório em PDF com a dívida ativa da União e a CND Federal positivas" loading="lazy" width="1100" height="1555"></figure><figcaption>Telas reais, dados fictícios</figcaption></div>
</div></section>
<section class="sec depois"><div class="wrap">
  <div class="sec__head"><h2>Consulte uma vez. Acompanhe o que muda.</h2><p>Depois da consulta, a plataforma continua olhando e avisa quando algo muda no caso.</p></div>
  <ol class="depois__trilha"><li class="evento"><time>Hoje</time><h3>Consulta concluída</h3><p>8 fontes concluídas e 3 apontamentos para analisar: dívida ativa, CND Federal positiva e protestos.</p><span class="evento__tag evento__tag--ok">Resultado salvo</span></li><li class="evento"><time>3 dias depois</time><h3>Movimentação nova</h3><p>Intimação para manifestação no processo monitorado do TJSP. O prazo vai para a agenda.</p><span class="evento__tag">Prazo na agenda</span></li><li class="evento"><time>12 dias depois</time><h3>Nova ação contra a parte</h3><p>A vigilância encontrou um processo novo com o mesmo CNPJ em outro tribunal coberto.</p><span class="evento__tag evento__tag--info">Vigilância da parte</span></li><li class="evento"><time>28 dias depois</time><h3>Certidão perto de vencer</h3><p>Uma certidão está perto de vencer. Consulte de novo a partir do mesmo resultado.</p><span class="evento__tag">Validade</span></li></ol>
</div></section>

<section class="sec sec--index"><div class="wrap">
  <div class="sec__head"><h2>Uma conta para a rotina inteira.</h2><p>Comece por uma consulta e use o resto quando fizer sentido. O que ainda está em construção aparece marcado.</p></div>
  <div class="index"><a class="index__row" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'consultas']) }}"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><h3>Consultas</h3><p>CPF e CNPJ em certidões, cadastros, protestos e processos, com comprovante.</p><span class="state state--ok">Disponível</span></a><a class="index__row" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'investigacao']) }}"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="4" cy="4" r="2"/><circle cx="20" cy="4" r="2"/><circle cx="4" cy="20" r="2"/><circle cx="20" cy="20" r="2"/><path d="m6 6 4 4m4 4 4 4M18 6l-4 4m-4 4-4 4"/></svg><h3>Investigação</h3><p>Sócios, empresas, parentes possíveis e bens em um mapa que você continua depois.</p><span class="state state--ok">Disponível</span></a><a class="index__row" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'monitoramento']) }}"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><h3>Processos</h3><p>Busca por número, CPF, CNPJ ou OAB; movimentações, novas ações e prazos.</p><span class="state state--ok">Disponível</span></a><a class="index__row" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'calculadoras']) }}"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="3"/><path d="M8 6h8M8 11h2m4 0h2M8 15h2m4 0h2M8 19h2m4 0h2"/></svg><h3>Cálculos judiciais</h3><p>Atualização de valores, cumprimento de sentença e custas, com memória em PDF.</p><span class="state state--ok">Disponível</span></a><a class="index__row" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'relatorios']) }}"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8"/></svg><h3>Relatórios e dossiês</h3><p>PDF das consultas, dossiê da investigação e relatório processual.</p><span class="state state--ok">Disponível</span></a><a class="index__row" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'escritorio']) }}"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="18" height="15" rx="2"/><path d="M8 6V3h8v3M3 12h18M10 12v3h4v-3"/></svg><h3>Rotina do escritório</h3><p>Clientes, tarefas, conversas da equipe, agenda e arquivos.</p><span class="state state--ok">Disponível</span></a><a class="index__row" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'fiscal']) }}"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 3v18h17M8 16v-4m5 4V8m5 8V5"/></svg><h3>Inteligência fiscal</h3><p>SPED, XML, clearance de notas e Score Fiscal para a carteira.</p><span class="state state--ok">Disponível</span></a><a class="index__row" href="{{ route('signup') }}"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v3m0 12v3M3 12h3m12 0h3M6 6l2 2m8 8 2 2M6 18l2-2m8-8 2-2"/><circle cx="12" cy="12" r="3"/></svg><h3>IA jurídica</h3><p>Pesquisa de jurisprudência e apoio à escrita, com revisão humana.</p><span class="state state--soon">Em desenvolvimento</span></a><a class="index__row" href="{{ route('signup') }}"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg><h3>Site e atendimento</h3><p>Página do escritório e atendimento conectado ao WhatsApp.</p><span class="state state--soon">Em desenvolvimento</span></a></div>
</div></section>
<section class="sec sec--catalog"><div class="wrap">
  <div class="sec__head"><h2>170+ fontes no catálogo, com preço por fonte.</h2><p>Consulte só o que precisa, sem assinatura. Cada fonte mostra o órgão de origem e o valor em reais antes da consulta.</p></div>
  <div class="cat2" data-cat2>
    <label class="cat2__campo" for="cat2-busca"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><span class="sr-only">Buscar no catálogo</span><input id="cat2-busca" type="search" autocomplete="off" placeholder="Buscar fonte, órgão ou assunto"></label>
    <div class="cat2__dicas"><span>Tente</span><button type="button" class="chip" data-termo="TJSP">TJSP</button><button type="button" class="chip" data-termo="protesto">Protesto</button><button type="button" class="chip" data-termo="matrícula">Matrícula</button><button type="button" class="chip" data-termo="CND">CND</button><button type="button" class="chip" data-termo="IBAMA">IBAMA</button></div>
    <div class="cat2__res" data-cat2-res hidden aria-live="polite"></div>
  </div>
  <div class="groups groups--v2" data-cat2-grupos>
@foreach($homeAoVivo['grupos'] as $grupo => $fontes)
<div class="group group--v2"><div><strong>{{ $grupo }}</strong><small>{{ $fontes->take(2)->pluck('nome')->implode(' · ') }}</small></div><span class="group__n"><b>{{ $fontes->count() }}</b> fontes</span></div>
@endforeach
</div>
<div class="catalog-tools"><a class="btn btn--ghost" href="{{ route('consulta') }}#catalogo" data-abrir="modal-catalogo">Ver catálogo completo, com preços</a></div>
  <script id="catalogo-dados" type="application/json">{!! json_encode($homeAoVivo['catalogo'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
</div></section>
<section class="sec sec--who"><div class="wrap">
  <div class="sec__head"><h2>Feito para quem decide com documento na mão.</h2></div>
  <div class="who">
    <div class="who__item"><h3>Advocacia</h3><p>Diligência das partes, processos por OAB, prazos na agenda e cálculos para o caso.</p><a class="link" href="{{ route('solucoes.vertical', ['vertical' => 'advogados']) }}">Soluções para advogados</a></div>
    <div class="who__item"><h3>Imobiliárias</h3><p>Certidões do vendedor e do imóvel, matrícula e pesquisa de bens antes da compra e venda.</p><a class="link" href="{{ route('solucoes.vertical', ['vertical' => 'imobiliarias']) }}">Soluções para imobiliárias</a></div>
    <div class="who__item"><h3>Contabilidade</h3><p>Regularidade fiscal da carteira, SPED e XML, clearance de notas e Score Fiscal.</p><a class="link" href="{{ route('solucoes.vertical', ['vertical' => 'contadores']) }}">Soluções para contadores</a></div>
  </div>
</div></section>
<div id="precos"></div><section class="sec sec--prices"><div class="wrap">
  <div class="sec__head"><h2>Comece grátis. Assine quando a rotina pedir.</h2><p>Consultas e certidões dividem a mesma cota. Acima dela, cada plano tem desconto próprio; cartórios são cobrados à parte.</p></div>
  <div class="prices">
@foreach($homeAoVivo['planos'] as $coluna)
<div class="price {{ $coluna['is_recomendado'] ? 'price--rec' : '' }}" data-home-plano="{{ $coluna['codigo'] }}">
<div><h3>{{ $coluna['nome'] }}@if($coluna['is_recomendado'])<span class="price__tag">Mais escolhido</span>@endif</h3><p class="price__who">{{ $coluna['publico'] }}</p></div>
<p class="price__quota">@if($coluna['is_free'])Consultas avulsas com saldo @else<strong>{{ $coluna['plano']->capabilities['consultas_inclusas_mes'] ?? 0 }}</strong> consultas por mês @endif</p>
<p class="price__val">{{ \App\Support\Dinheiro::brl($coluna['preco_mes']) }}@unless($coluna['is_free'])<small>/mês</small>@endunless</p>
<a class="btn {{ $coluna['is_recomendado'] ? 'btn--primary' : 'btn--ghost' }} btn--sm" href="{{ $coluna['is_free'] ? route('signup') : route('signup', ['plano' => $coluna['codigo']]) }}">{{ $coluna['is_free'] ? 'Criar conta' : 'Assinar' }}<span class="sr-only"> · {{ $coluna['nome'] }}</span></a>
</div>
@endforeach
</div>
<div class="prices-foot"><span>@if($homeAoVivo['investigacao_desde'] !== null)Planos de investigação a partir de {{ \App\Support\Dinheiro::brl($homeAoVivo['investigacao_desde']) }}/mês. @endif Conta grátis, sem cartão.</span><a class="link" href="{{ route('precos') }}">Comparar planos e condições</a></div>
</div></section>
<section class="sec sec--faq" id="duvidas"><div class="wrap">
  <div class="sec__head sec__head--center"><h2>Perguntas frequentes</h2></div>
  <div class="faq">
    <details><summary>Preciso ser advogado para usar?</summary><p>Não. Qualquer pessoa pode fazer consultas avulsas. A plataforma também organiza a rotina de advogados, imobiliárias e contadores.</p></details>
    <details><summary>Como pago pelas consultas?</summary><p>A conta é gratuita. Sem assinatura, você usa saldo em reais e vê o preço de cada fonte antes de confirmar. Assinaturas incluem uma cota mensal de consultas e certidões.</p></details>
    <details><summary>De onde vêm os resultados?</summary><p>De órgãos públicos, tribunais, cartórios e bases privadas identificadas no catálogo. Cada resultado mostra a origem e, quando a fonte fornece, o comprovante.</p></details>
    <details><summary>O que ainda está em desenvolvimento?</summary><p>IA jurídica de jurisprudência, sites para escritórios e atendimento pelo WhatsApp. Alguns formatos de relatório seguem com acesso restrito.</p></details>
    <details><summary>Posso testar o plano {{ \App\Support\TrialOferta::plano() }}?</summary><p>Sim. Crie a conta e responda o formulário para solicitar {{ (int) config('trial.validade_dias') }} dias do plano {{ \App\Support\TrialOferta::plano() }}. A liberação é manual e não inclui bônus de saldo.</p></details>
  </div>
</div></section>
<section class="sec final" id="consultar"><div class="wrap"><div class="certidao">
  <svg class="certidao__ondas" data-ondas aria-hidden="true" preserveAspectRatio="none"></svg>
  <div class="certidao__miolo">
    <h2>Sua primeira consulta começa aqui.</h2>
    <p>Digite um CNPJ para ver a ficha grátis agora, ou um CPF, processo ou OAB para saber o que dá para consultar.</p>
    <div class="certidao__busca"><form action="{{ route('consulta') }}" method="GET" data-signup="{{ route('signup') }}" class="search" role="search" aria-label="Consultar um documento" data-busca>
  <label class="search__field" for="busca-final">
    <svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
    <span class="sr-only">CNPJ, CPF, número do processo ou OAB</span>
    <input id="busca-final" name="cnpj" data-mascara="documento-livre" required aria-describedby="busca-final-hint" autocomplete="off" inputmode="text" placeholder="Digite um CNPJ, CPF, processo ou OAB">
    <span class="search__badge"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg> <span>CNPJ válido</span></span>
  </label>
  <div class="search__foot">
    <p id="busca-final-hint" class="search__hint" aria-live="polite">Consulta CNPJ grátis, sem cadastro. CPF, processo e OAB com a sua conta.</p>
    <button class="btn btn--primary" type="submit">Consultar grátis</button>
  </div>
</form>
<div class="chips"><span>Experimente:</span><button type="button" class="chip" data-exemplo="11.222.333/0001-81" aria-pressed="false">Empresa</button><button type="button" class="chip" data-exemplo="529.982.247-25" aria-pressed="false">Pessoa</button><button type="button" class="chip" data-exemplo="1012345-98.2025.8.26.0100" aria-pressed="false">Processo</button><button type="button" class="chip" data-exemplo="SP 123456" aria-pressed="false">OAB</button></div></div><p class="certidao__alt">Prefere conversar antes? <a class="link" href="{{ route('agendar') }}">Fale com um especialista</a></p>
    <div class="certidao__rodape"><span>Emitido por OficialData</span><span>Confira relatórios em oficialdata.com.br/v</span></div>
  </div>
</div></div></section>

@include('landing_page.partials.modal-catalogo', ['id' => 'modal-catalogo', 'fontes' => $catalogoFontes, 'totalPj' => $catalogoFontesPj, 'totalPf' => $catalogoFontesPf])
</div>
