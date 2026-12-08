@props(['compacto' => false])
@once
    <style>
        .od-consultas-rule { border: 1px solid #d6e1ef; border-radius: 16px; padding: 24px; background: #fff; color: #132d50; font-family: var(--font-sans); }
        .od-consultas-rule h2 { margin: 0 0 8px; font-size: 20px; font-weight: 700; line-height: 1.4; }
        .od-consultas-rule p { margin: 0; font-size: 16px; line-height: 1.6; color: #526175; }
        .od-consultas-rule__steps { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 24px; margin-top: 20px; }
        .od-consultas-rule__steps strong { display: block; margin-bottom: 6px; font-size: 16px; }
        .od-consultas-rule__note { margin-top: 18px !important; font-size: 14px !important; }
        .od-consultas-rule--compact { padding: 16px; }
        .od-consultas-rule summary { cursor: pointer; font-size: 16px; font-weight: 600; }
        .od-consultas-rule summary:focus-visible { outline: 3px solid #4787d4; outline-offset: 4px; }
        .od-consultas-rule details[open] summary { margin-bottom: 12px; }
        [data-theme="dark"] .od-consultas-rule { background: #17253a; border-color: #344760; color: #eef3fb; }
        [data-theme="dark"] .od-consultas-rule p { color: #bdcce0; }
        @media(max-width: 640px) { .od-consultas-rule { padding: 20px; } .od-consultas-rule__steps { grid-template-columns: 1fr; gap: 18px; } }
    </style>
@endonce
<section {{ $attributes->class(['od-consultas-rule', 'od-consultas-rule--compact' => $compacto]) }} data-regras-consultas aria-label="Como funciona a cota de consultas">
    @if($compacto)
        <details>
            <summary>Como funciona a cota de consultas?</summary>
    @else
        <h2>Uma regra para todos os planos</h2>
        @if(\App\Support\Planos\EscadaPlanos::cotaDiaria())
        <p>Escolha sua cota por dia. Ela renova todo dia à meia-noite; depois do limite, continue consultando pelo saldo.</p>
        @else
        <p>Escolha sua cota mensal. Depois do limite, continue consultando pelo saldo, com a condição do seu plano.</p>
        @endif
    @endif
    @if(\App\Support\Planos\EscadaPlanos::cotaDiaria())
    @php($excedente = number_format((float) config('planos.cota_diaria.excedente', 0.5), 2, ',', '.'))
    <div class="od-consultas-rule__steps">
        <div><strong>Dentro da cota do dia</strong><p>Consultas e certidões elegíveis compartilham a mesma cota. Cada fonte consultada para um alvo usa uma unidade.</p></div>
        <div><strong>Depois da cota</strong><p>Cada consulta sai a R$ {{ $excedente }} pelo saldo, com o preço exibido antes de confirmar.</p></div>
        <div><strong>Fontes de terceiros e cartório</strong><p>Algumas fontes têm preço próprio, igual para todos os planos, exibido antes do clique. No Escritório e no Comercial, alguns atos de cartório por dia saem sem taxa.</p></div>
    </div>
    <p class="od-consultas-rule__note">300+ fontes no catálogo. Emolumentos são sempre cobrados à parte. No Gratuito, consultas pagas usam saldo, sem cota. A API tem cobrança própria.</p>
    @else
    <div class="od-consultas-rule__steps">
        <div><strong>Ordinárias dentro da cota</strong><p>Consultas e certidões elegíveis compartilham a mesma cota. Cada fonte consultada para um alvo usa uma unidade.</p></div>
        <div><strong>Depois de usar a cota</strong><p>As ordinárias excedentes são pagas pelo saldo. Cada plano tem sua condição de preço, exibida antes de confirmar.</p></div>
        <div><strong>Consultas extraordinárias</strong><p>Ficam fora da cota e são cobradas pelo saldo desde a primeira consulta, com a condição do seu plano.</p></div>
    </div>
    <p class="od-consultas-rule__note">300+ fontes no catálogo. A cota vale para as ordinárias elegíveis; pedidos de cartório são extraordinários e ficam fora dela. Emolumentos são sempre cobrados à parte. Descontos respeitam os pisos de cobrança. No Gratuito, consultas pagas usam saldo, sem franquia mensal. A API tem cobrança própria.</p>
    @endif
    <p class="od-consultas-rule__note">As buscas automáticas descobrem processos em nome da pessoa ou empresa, mesmo que você ainda não saiba que eles existem. Cada busca acompanha um CPF/CNPJ em um tribunal e grau elegíveis, com verificação semanal.</p>
    <p class="od-consultas-rule__note"><strong>Serviços de registro de imóveis:</strong>
        no Gratuito, pesquisa prévia R$ {{ number_format(config('planos.onr.taxas.pesquisa_previa_bens'), 2, ',', '.') }},
        visualização R$ {{ number_format(config('planos.onr.taxas.registradores_matricula'), 2, ',', '.') }} e
        inteiro teor R$ {{ number_format(config('planos.onr.taxas.registradores_certidao'), 2, ',', '.') }} de taxa por pedido,
        mais emolumentos e execução aplicável. @if(\App\Support\Planos\EscadaPlanos::cotaDiaria())Pedidos de cartório não gastam a cota de consultas; nos planos, paga-se
        o emolumento mais a taxa do plano, sem custo de execução:@else Pedidos de cartório não gastam cota; nos planos, paga-se
        o emolumento mais a taxa do degrau, sem custo de execução:@endif
        @php($faixaCota = fn (string $d) => collect(\App\Support\Planos\EscadaPlanos::taxasPorDegrau()[$d] ?? [])->only(\App\Support\Consultas\PrecoOnr::FONTES)->map(fn ($v) => str_replace(',00', '', number_format((float) $v, 2, ',', '.'))))
        R$ {{ $faixaCota('essencial')->min() }} a R$ {{ $faixaCota('essencial')->max() }} no Essencial,
        R$ {{ $faixaCota('profissional')->min() }} a R$ {{ $faixaCota('profissional')->max() }} no Profissional e
        @if(\App\Support\Planos\EscadaPlanos::cotaDiaria())
        R$ {{ $faixaCota('escritorio')->min() }} a R$ {{ $faixaCota('escritorio')->max() }} no Escritório e
        R$ {{ $faixaCota('corporativo')->min() }} a R$ {{ $faixaCota('corporativo')->max() }} no Comercial.
        Escritório e Comercial têm atos por dia sem taxa, só o emolumento.
        @else
        R$ {{ $faixaCota('escritorio')->min() }} a R$ {{ $faixaCota('escritorio')->max() }} no Escritório e acima.
        @endif
        A API usa tabela própria; acordos explícitos da conta prevalecem.
    </p>
    @if($compacto)
        </details>
    @endif
</section>
