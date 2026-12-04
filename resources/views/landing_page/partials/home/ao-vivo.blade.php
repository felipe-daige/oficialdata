<div class="home-live" data-home-live>

@include('landing_page.partials.home.consultas')
<section class="sec sec--who"><div class="wrap">
  <div class="sec__head"><h2>Para quem a OficialData foi feita?</h2></div>
  <div class="who">
    <div class="who__item">
      <div class="who__icon" aria-hidden="true"><svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M32 12v37M17 50h30M23 55h18M14 21h36"/><circle cx="32" cy="15" r="4" fill="var(--surface)"/><path d="m15 23-7 16h14l-7-16Zm34 0-7 16h14l-7-16Z" fill="currentColor" fill-opacity=".1"/><path d="M8 39a7 7 0 0 0 14 0m20 0a7 7 0 0 0 14 0"/><path d="m12 12 2 2m38-2-2 2" opacity=".5"/></svg></div>
      <h3>Advocacia</h3><p>Acompanhe processos e organize os prazos do escritório.</p>
      <a class="link" href="{{ route('solucoes.vertical', ['vertical' => 'advogados']) }}">Explorar<span class="sr-only"> soluções para advogados</span> <span aria-hidden="true">→</span></a>
    </div>
    <div class="who__item">
      <div class="who__icon" aria-hidden="true"><svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m8 30 20-17 20 17M13 27v27h28V27"/><path d="M24 54V40h9v14M21 29h6v6h-6z" fill="currentColor" fill-opacity=".1"/><path d="M40 11h11v13M45 16h2M45 21h2" opacity=".5"/><circle cx="48" cy="39" r="7" fill="var(--surface)"/><path d="M48 46v10m0-3h5m-5-4h3"/></svg></div>
      <h3>Imobiliárias</h3><p>Confira a matrícula e as certidões antes da negociação.</p>
      <a class="link" href="{{ route('solucoes.vertical', ['vertical' => 'imobiliarias']) }}">Explorar<span class="sr-only"> soluções para imobiliárias</span> <span aria-hidden="true">→</span></a>
    </div>
    <div class="who__item">
      <div class="who__icon" aria-hidden="true"><svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M32 53H12V11h25l9 9v7M36 11v11h10M19 22h9M19 29h14M19 36h8M19 43h6"/><rect x="31" y="29" width="23" height="27" rx="4" fill="var(--surface)"/><path d="M36 35h13v5H36z" fill="currentColor" fill-opacity=".1"/><path d="M37 45h2m7 0h2m-11 5h2m7 0h2"/></svg></div>
      <h3>Contabilidade</h3><p>Confira a situação fiscal dos clientes e analise arquivos SPED e XML.</p>
      <a class="link" href="{{ route('solucoes.vertical', ['vertical' => 'contadores']) }}">Explorar<span class="sr-only"> soluções para contadores</span> <span aria-hidden="true">→</span></a>
    </div>
  </div>
</div></section>
@include('landing_page.partials.home.demonstracao')
@include('landing_page.partials.home.ferramentas')
<section class="sec sec--catalog" id="fontes-home"><div class="wrap">
  <div class="sec__head"><h2>Encontre a fonte que precisa.</h2><p>300+ fontes. Preço informado antes de consultar.</p></div>
  <div class="cat2" data-cat2>
    <label class="cat2__campo" for="cat2-busca"><svg class="" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><span class="sr-only">Buscar no catálogo</span><input id="cat2-busca" type="search" autocomplete="off" placeholder="Buscar fonte, órgão ou assunto"></label>
    <div class="cat2__dicas"><span>Tente</span><button type="button" class="chip" data-termo="TJSP">TJSP</button><button type="button" class="chip" data-termo="protesto">Protesto</button><button type="button" class="chip" data-termo="matrícula">Matrícula</button><button type="button" class="chip" data-termo="CND">CND</button><button type="button" class="chip" data-termo="IBAMA">IBAMA</button></div>
    <div class="cat2__res" data-cat2-res hidden aria-live="polite"></div>
  </div>
  <div class="od-categorias" data-cat2-grupos><div class="groups groups--v2">
@foreach($homeAoVivo['grupos'] as $grupo => $fontes)
<div class="group group--v2"><div><strong>{{ $grupo }}</strong><small>{{ $fontes->take(2)->pluck('nome')->implode(' · ') }}</small></div><span class="group__n"><b>{{ $fontes->count() }}</b> fontes</span></div>
@endforeach
</div></div>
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
