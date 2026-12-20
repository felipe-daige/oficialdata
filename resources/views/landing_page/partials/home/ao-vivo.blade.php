@php($ficha = \App\Support\Landing\FichaFechamento::para('home'))
<div class="home-live" data-home-live>

@include('landing_page.partials.home.icones-assuntos')
@include('landing_page.partials.home.topo')
@include('landing_page.partials.home.para-quem')
@include('landing_page.partials.home.fontes-oficiais')

@include('landing_page.partials.home.consultas')
@include('landing_page.partials.home.como-funciona', ['casoMaria' => true])
@include('landing_page.partials.home.processos')
@include('landing_page.partials.home.planos')
@include('landing_page.partials.home.api')
<section class="sec sec--faq" id="duvidas" aria-labelledby="duvidas-titulo"><div class="wrap">
  <div class="sec__head"><h2 id="duvidas-titulo">Perguntas frequentes</h2></div>
  <div class="faq">
    <details><summary>Preciso ser advogado para usar?</summary><p>Não. Qualquer pessoa ou empresa pode consultar. Advogados, imobiliárias, financeiras e consultorias usam no dia a dia.</p></details>
    <details><summary>Como eu pago?</summary><p>A conta é grátis. Nos planos, as consultas do dia são de graça, inclusive certidões. Sem plano, você paga só o que consultar, com saldo em reais, e vê o valor antes de confirmar.</p></details>
    <details><summary>De onde vêm os dados?</summary><p>Da Receita Federal, de tribunais, cartórios e outros órgãos públicos, e de bases privadas identificadas no catálogo. Cada resultado mostra a origem e, quando existe, o comprovante.</p></details>
    <details><summary>Posso consultar qualquer pessoa?</summary><p>Dados públicos, sim. Telefone, endereço e renda exigem que você declare a finalidade a cada consulta, e tudo fica registrado.</p></details>
    <details><summary>Tem API?</summary><p>Sim. Matrícula, bens, certidões e processos podem ser chamados pelo seu sistema, com preço por chamada.</p></details>
    <details><summary>Posso testar o plano {{ \App\Support\TrialOferta::plano() }}?</summary><p>Sim. Crie a conta e responda o formulário para solicitar {{ (int) config('trial.validade_dias') }} dias do plano {{ \App\Support\TrialOferta::plano() }}. A liberação é manual e não inclui bônus de saldo.</p></details>
  </div>
</div></section>
@include('landing_page.partials.home.fechamento', ['casoInterativo' => true])

@include('landing_page.partials.home.barra-fixa')
@include('landing_page.partials.modal-catalogo', ['id' => 'modal-catalogo', 'fontes' => $catalogoFontes, 'semPreco' => true])
</div>
