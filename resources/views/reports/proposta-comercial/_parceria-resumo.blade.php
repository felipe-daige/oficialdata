<div class="port-kicker">CONDIÇÕES EXCLUSIVAS · BRASIL SALOMÃO</div>
<h1 class="port-title" id="parceria-resumo">Sua economia.<br>As vantagens da parceria.</h1>
<p class="port-lead">O Empresarial com mensalidade reduzida ou o Escritório com mais benefícios pelo mesmo valor. Veja o ganho de cada opção.</p>

<table class="partner-summary"><tbody><tr>
    <td>
        <div class="pc-eyebrow">MESMOS BENEFÍCIOS DO EMPRESARIAL</div>
        <h2>Plano Parceiro</h2>
        <div class="partner-price">{{ $reais($parceiro['mensalidade']) }}<span> /mês</span></div>
        <div class="partner-caption">Referência: Empresarial de {{ $reais($empresarial['mensalidade']) }}/mês.</div>
        <div class="partner-economy">
            <div class="pc-discount-label" style="color:#e2edf8;">ECONOMIA NA MENSALIDADE</div>
            <div class="partner-economy-value">{{ $reais($economiaParceria['mensal']) }}</div>
            <div class="partner-caption">a menos por mês · {{ number_format($economiaParceria['percentual'], 1, ',', '.') }}% de redução</div>
            <div class="partner-caption"><b>{{ $reais($economiaParceria['doze_meses']) }}</b> em 12 mensalidades.</div>
        </div>
        <p><b>{{ $parceiro['consultas'] }} ordinárias/mês</b>, {{ $parceiro['oabs'] }} OABs e {{ $parceiro['partes'] }} combinações de partes semanais.</p>
        <p>Usuários e armazenamento <b>ilimitados</b>. {{ $parceiro['essencial'] }} Essencial + {{ $parceiro['completo'] }} Completo por mês.</p>
        <div class="partner-major">{{ $parceiro['desconto_relatorios'] }}%</div>
        <div class="pc-discount-label">de desconto nos demais relatórios elegíveis.</div>
        <p>Extras: custo + {{ $reais($parceiro['extraordinarias_margem_centavos']/100) }} + impostos.</p>
    </td>
    <td>
        <div class="pc-eyebrow">MESMO VALOR DO ESCRITÓRIO</div>
        <h2>Escritório Especial</h2>
        <div class="partner-price">{{ $reais($especial['mensalidade']) }}<span> /mês</span></div>
        <div class="partner-caption">Mais capacidade e descontos ampliados.</div>
        <div class="pc-saving"><strong>+{{ $economiaParceria['consultas_extras_percentual'] }}% de consultas</strong><br>{{ $especial['consultas'] }} em vez de {{ $economiaParceria['consultas_escritorio'] }} ordinárias/mês: mais {{ $economiaParceria['consultas_extras'] }} pelo mesmo valor.</div>
        <table class="pc-discounts"><tr>
            <td><div class="pc-discount-number">{{ $especial['desconto_extras'] }}%</div><div class="pc-discount-label">de desconto em extras e excedentes elegíveis</div></td>
            <td><div class="pc-discount-number">{{ $especial['desconto_relatorios'] }}%</div><div class="pc-discount-label">de desconto nos relatórios elegíveis</div></td>
        </tr></table>
        <p>Referência Escritório: {{ $economiaParceria['desconto_extras_escritorio'] }}% em extras e {{ $economiaParceria['desconto_relatorios_escritorio'] }}% nos relatórios.</p>
        <p><b>Usuários ilimitados</b>, {{ $especial['oabs'] }} OABs e {{ $especial['partes'] }} combinações de partes semanais.</p>
        <p>Relatórios contratados à parte, com o desconto da parceria.</p>
    </td>
</tr></tbody></table>

<p class="port-note">Economia frente ao Empresarial, em 12 mensalidades constantes; não é condição anual de pagamento. Descontos de tabela sujeitos aos pisos e às regras da fonte. Relatórios incluídos: uma UF, sem adicionais. Cartórios à parte. Ativação conforme acordo vigente.</p>
