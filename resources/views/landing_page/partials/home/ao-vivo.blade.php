<div class="home-live" data-home-live>

@include('landing_page.partials.home.consultas')
@include('landing_page.partials.home.para-quem')
@include('landing_page.partials.home.ferramentas')
@include('landing_page.partials.home.demonstracao')
@include('landing_page.partials.home.planos')
<section class="sec sec--faq" id="duvidas" aria-labelledby="duvidas-titulo"><div class="wrap">
  <div class="sec__head"><h2 id="duvidas-titulo">Perguntas frequentes</h2></div>
  <div class="faq">
    <details><summary>Preciso ser advogado para usar?</summary><p>Não. Qualquer pessoa pode fazer consultas avulsas. A plataforma também organiza a rotina de advogados, imobiliárias e contadores.</p></details>
    <details><summary>Como pago pelas consultas?</summary><p>A conta é gratuita. Sem assinatura, você usa saldo em reais e vê o preço de cada fonte antes de confirmar. {{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'Assinaturas incluem uma cota de consultas e certidões por dia.' : 'Assinaturas incluem uma cota mensal de consultas e certidões.' }}</p></details>
    <details><summary>De onde vêm os resultados?</summary><p>De órgãos públicos, tribunais, cartórios e bases privadas identificadas no catálogo. Cada resultado mostra a origem e, quando a fonte fornece, o comprovante.</p></details>
    <details><summary>O que ainda está em desenvolvimento?</summary><p>IA jurídica de jurisprudência, sites para escritórios e atendimento pelo WhatsApp. Alguns formatos de relatório seguem com acesso restrito.</p></details>
    <details><summary>Posso testar o plano {{ \App\Support\TrialOferta::plano() }}?</summary><p>Sim. Crie a conta e responda o formulário para solicitar {{ (int) config('trial.validade_dias') }} dias do plano {{ \App\Support\TrialOferta::plano() }}. A liberação é manual e não inclui bônus de saldo.</p></details>
  </div>
</div></section>
@include('landing_page.partials.home.fechamento')

@include('landing_page.partials.modal-catalogo', ['id' => 'modal-catalogo', 'fontes' => $catalogoFontes, 'totalPj' => $catalogoFontesPj, 'totalPf' => $catalogoFontesPf])
</div>
