<div class="home-live" data-home-live>

@include('landing_page.partials.home.consultas')
@include('landing_page.partials.home.para-quem')
@include('landing_page.partials.home.demonstracao')
@include('landing_page.partials.home.ferramentas')
<section class="sec sec--catalog" id="fontes-home"><div class="wrap">
  <div class="sec__head"><h2>Encontre a fonte que precisa.</h2><p>300+ fontes. Preço informado antes de consultar.</p></div>
  <div class="cat2" data-cat2>
    <label class="cat2__campo" for="cat2-busca"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><span class="sr-only">Buscar no catálogo</span><input id="cat2-busca" type="search" autocomplete="off" placeholder="Buscar fonte, órgão ou assunto"></label>
    <div class="cat2__dicas"><span>Tente</span><button type="button" class="chip" data-termo="TJSP">TJSP</button><button type="button" class="chip" data-termo="protesto">Protesto</button><button type="button" class="chip" data-termo="matrícula">Matrícula</button><button type="button" class="chip" data-termo="CND">CND</button><button type="button" class="chip" data-termo="IBAMA">IBAMA</button></div>
    <div class="cat2__res" data-cat2-res hidden aria-live="polite"></div>
  </div>
<div class="catalog-tools"><a class="btn btn--ghost" href="{{ route('consulta') }}#catalogo" data-abrir="modal-catalogo">Ver catálogo completo, com preços</a><a class="link" href="{{ route('agendar') }}">Falar com especialista</a></div>
  <script id="catalogo-dados" type="application/json">{!! json_encode($homeAoVivo['catalogo'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
</div></section>
@include('landing_page.partials.home.planos')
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
@include('landing_page.partials.home.fechamento')

@include('landing_page.partials.modal-catalogo', ['id' => 'modal-catalogo', 'fontes' => $catalogoFontes, 'totalPj' => $catalogoFontesPj, 'totalPf' => $catalogoFontesPf])
</div>
