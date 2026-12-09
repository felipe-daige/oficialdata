<div class="port-kicker">CONDIÇÕES EXCLUSIVAS · BRASIL SALOMÃO</div>
<h1 class="port-title" id="parceria-resumo">Sua economia.<br>As vantagens da parceria.</h1>
<p class="port-lead">O Comercial, o plano mais completo da vitrine, com {{ $parceiro['desconto_parceria'] }}% de desconto de parceria. Mesmas cotas, mesmas condições.</p>

<table class="partner-summary"><tbody><tr>
    <td>
        <div class="pc-eyebrow">O COMERCIAL, COM DESCONTO DE PARCERIA</div>
        <h2>Plano Parceiro</h2>
        <div class="partner-price">{{ $reais($parceiro['mensalidade']) }}<span> /mês</span></div>
        <div class="partner-caption">Referência: Comercial de {{ $reais($comercial['mensal']) }}/mês.</div>
        <div class="partner-economy">
            <div class="pc-discount-label" style="color:#e2edf8;">ECONOMIA NA MENSALIDADE</div>
            <div class="partner-economy-value">{{ $reais($economiaParceria['mensal']) }}</div>
            <div class="partner-caption">a menos por mês · {{ number_format($economiaParceria['percentual'], 1, ',', '.') }}% de redução</div>
            <div class="partner-caption"><b>{{ $reais($economiaParceria['doze_meses']) }}</b> em 12 mensalidades.</div>
        </div>
    </td>
    <td>
        <div class="pc-eyebrow">O QUE VEM NO PLANO</div>
        <h2>Cota todo dia</h2>
        <div class="partner-major">{{ $parceiro['consultas_dia'] }}</div>
        <div class="pc-discount-label">consultas gratuitas por dia, certidões incluídas.</div>
        @if($parceiro['cartorio_dia'] > 0)
            <p><b>{{ $parceiro['cartorio_dia'] }} atos de cartório por dia</b> sem taxa, só o emolumento.</p>
        @endif
        <p>Além da cota: {{ $parceiro['alem_da_cota'] }}.</p>
        <p>{{ $parceiro['oabs'] }} OABs, {{ $parceiro['partes'] }} combinações de partes semanais. Usuários: {{ mb_strtolower((string) $parceiro['usuarios']) }}.</p>
        <p>{{ $parceiro['desconto_relatorios'] }}% de desconto em relatórios.</p>
    </td>
</tr></tbody></table>

<p class="port-note">Economia frente ao Comercial, em 12 mensalidades constantes; não é condição anual de pagamento. A cota renova à meia-noite de São Paulo e não acumula de um dia para o outro. Descontos sujeitos aos pisos e às regras da fonte. Ativação conforme acordo vigente.</p>
