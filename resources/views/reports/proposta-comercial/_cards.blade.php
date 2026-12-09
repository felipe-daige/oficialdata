@php
    $cards = [];
    if ($familia === 'juridico') {
        foreach ($juridicos as $p) {
            if ($p['codigo'] === 'free') continue;
            $caps = $p['caps'];
            $diaria = \App\Support\Planos\EscadaPlanos::diaria((array) $caps);
            $cards[] = [
                'nome' => $p['nome'], 'preco' => $p['mensal'],
                'destaque' => $p['codigo'] === 'escritorio',
                'etiqueta' => $p['codigo'] === 'escritorio' ? 'PARA EQUIPES' : 'PLATAFORMA WEB',
                'cota' => $diaria ? $caps['consultas_inclusas_dia'] : $caps['consultas_inclusas_mes'], 'unidade' => $diaria ? 'consultas gratuitas por dia' : 'consultas ordinárias por mês',
                'beneficios' => [
                    $caps['oabs_monitoradas'].' '.($caps['oabs_monitoradas'] === 1 ? 'OAB monitorada' : 'OABs monitoradas'),
                    $caps['partes_inclusas'].' '.($caps['partes_inclusas'] === 1 ? 'combinação' : 'combinações').' de partes · semanal',
                    $p['assentos'] === 'Ilimitados' ? 'Usuários ilimitados' : $p['assentos'].' '.((string)$p['assentos']==='1' ? 'usuário' : 'usuários'),
                    $diaria ? \App\Support\Planos\MatrizPlanos::cobrancaConsultas((array) $caps).' além da cota' : $caps['desconto_relatorios_pct'].'% em extras e relatórios elegíveis',
                    ...($diaria && (int) ($caps['cartorio_inclusos_dia'] ?? 0) > 0 ? [$caps['cartorio_inclusos_dia'].' atos de cartório por dia sem taxa'] : []),
                    ...($diaria ? [$caps['desconto_relatorios_pct'].'% de desconto em relatórios'] : []),
                ],
                'nota' => ($caps['relatorios_essencial_inclusos_mes'] ?? 0) > 0 ? $caps['relatorios_essencial_inclusos_mes'].' relatório Essencial incluído por mês.' : 'Consultas e certidões na mesma cota.',
            ];
        }
    } elseif ($familia === 'empresarial') {
        $cards[] = [
            'nome' => 'Empresarial', 'preco' => $empresarial['mensalidade'],
            'destaque' => true, 'etiqueta' => 'OPERAÇÃO EMPRESARIAL · SOB CONSULTA',
            'cota' => $empresarial['consultas'], 'unidade' => 'consultas gratuitas por mês',
            'beneficios' => [
                $empresarial['oabs'].' OABs monitoradas',
                $empresarial['partes'].' combinações de partes · semanal',
                'Usuários e armazenamento ilimitados',
                $empresarial['essencial'].' Essencial + '.$empresarial['completo'].' Completo por mês',
                $empresarial['desconto_relatorios'].'% nos demais relatórios elegíveis',
            ],
            'nota' => 'Extras a custo + '.$reais($empresarial['extraordinarias_margem_centavos']/100).' + impostos.',
        ];
    } elseif ($familia === 'investigativo') {
        foreach ($investigativos as $p) {
            $caps = $p['caps']; $ilimitado = (bool) ($caps['localizacao_ilimitada'] ?? false);
            $cards[] = [
                'nome' => $p['nome'], 'preco' => $p['mensal'], 'destaque' => $ilimitado,
                'etiqueta' => $ilimitado ? 'MAIS CAPACIDADE' : 'INVESTIGAÇÃO',
                'cota' => $ilimitado ? 'Ilimitadas' : (($caps['localizacao_inclusas_dia'] ?? null) ?: $caps['localizacao_inclusas_mes']),
                'unidade' => $ilimitado ? 'localizações · uso justo de '.$caps['localizacao_teto_dia'].' por dia' : (($caps['localizacao_inclusas_dia'] ?? null) ? 'localizações por dia' : 'localizações por mês'),
                'beneficios' => [
                    $caps['credito_inclusas_mes'].' consultas de crédito por mês',
                    $p['assentos'].' '.((string)$p['assentos']==='1' ? 'usuário' : 'usuários'),
                    $caps['desconto_relatorios_pct'].'% em extras e relatórios elegíveis',
                    'Ferramenta de investigação incluída',
                ],
                'nota' => 'Contratação anual: '.$reais($p['anual']).'/ano.',
            ];
        }
    } else {
        $cards = [
            ['nome'=>'Escritório Especial', 'preco'=>$especial['mensalidade'], 'destaque'=>false, 'etiqueta'=>'BRASIL SALOMÃO', 'cota'=>$especial['consultas'], 'unidade'=>'consultas ordinárias por mês',
                'economia'=>'+'.$economiaParceria['consultas_extras_percentual'].'% de consultas pelo mesmo valor',
                'descontos'=>[['valor'=>$especial['desconto_extras'].'%', 'rotulo'=>'de desconto em extras e excedentes elegíveis'], ['valor'=>$especial['desconto_relatorios'].'%', 'rotulo'=>'de desconto nos relatórios elegíveis']],
                'beneficios'=>[$especial['oabs'].' OABs monitoradas', $especial['partes'].' combinações de partes · semanal', 'Usuários ilimitados'], 'nota'=>'Alternativa comercial apresentada ao escritório.'],
            ['nome'=>'Plano Parceiro', 'preco'=>$parceiro['mensalidade'], 'destaque'=>true, 'etiqueta'=>'BRASIL SALOMÃO', 'cota'=>$parceiro['consultas'], 'unidade'=>'consultas ordinárias por mês',
                'economia'=>$reais($economiaParceria['mensal']).'/mês a menos', 'economia_detalhe'=>'Frente ao Empresarial: '.$reais($economiaParceria['doze_meses']).' em 12 mensalidades.',
                'descontos'=>[['valor'=>$parceiro['desconto_relatorios'].'%', 'rotulo'=>'de desconto nos demais relatórios elegíveis']],
                'beneficios'=>[$parceiro['oabs'].' OABs monitoradas', $parceiro['partes'].' combinações de partes · semanal', 'Usuários e armazenamento ilimitados', $parceiro['essencial'].' Essencial + '.$parceiro['completo'].' Completo por mês'], 'nota'=>'Extras a custo + '.$reais($parceiro['extraordinarias_margem_centavos']/100).' + impostos.'],
        ];
    }
@endphp

<table class="pc-grid"><tbody>
    @foreach(array_chunk($cards, 2) as $linha)
        <tr>
            @foreach($linha as $card)
                <td class="pc-slot"@if(count($linha)===1) colspan="2"@endif>
                    <div class="pc-card {{ $card['destaque'] ? 'pc-featured' : '' }} {{ count($linha)===1 ? 'pc-wide' : '' }}">
                        @if(count($linha)===1)<table class="pc-wide-table"><tr><td class="pc-wide-info">@endif
                        <div class="pc-eyebrow">{{ $card['etiqueta'] }}</div>
                        <h2 class="pc-name">{{ $card['nome'] }}</h2>
                        <div class="pc-price">{{ $reais($card['preco']) }}<span> /mês</span></div>
                        @if(isset($card['economia']))
                            <div class="pc-saving"><strong>{{ $card['economia'] }}</strong>@if(isset($card['economia_detalhe']))<br>{{ $card['economia_detalhe'] }}@endif</div>
                        @endif
                        @if(isset($card['descontos']))
                            <table class="pc-discounts"><tr>@foreach($card['descontos'] as $desconto)<td><div class="pc-discount-number">{{ $desconto['valor'] }}</div><div class="pc-discount-label">{{ $desconto['rotulo'] }}</div></td>@endforeach</tr></table>
                        @endif
                        <div class="pc-quota"><strong>{{ $card['cota'] }}</strong><div>{{ $card['unidade'] }}</div></div>
                        @if(count($linha)===1)</td><td class="pc-wide-benefits">@endif
                        <ul class="pc-benefits">@foreach($card['beneficios'] as $b)<li>{{ $b }}</li>@endforeach</ul>
                        <div class="pc-foot">{{ $card['nota'] }}</div>
                        @if(count($linha)===1)</td></tr></table>@endif
                    </div>
                </td>
            @endforeach
        </tr>
    @endforeach
</tbody></table>
@if($familia==='juridico')
    <p class="port-note">O Empresarial tem um card próprio na próxima página. O Gratuito aparece no comparativo. Cotas por ciclo; descontos sujeitos aos pisos e às regras da fonte. Cartórios e API têm condições próprias.</p>
@elseif($familia==='empresarial')
    <p class="port-note">Relatórios incluídos por ciclo: uma UF, sem adicionais. Descontos sujeitos aos pisos e às regras da fonte; cartórios e API têm condições próprias.</p>
@elseif($familia==='investigativo')
    <p class="port-note">Cotas compartilhadas pela conta. Crédito significa consultas de crédito incluídas, sem saldo em reais. A assinatura investigativa não inclui cota jurídica. Consulte as condições na próxima página.</p>
@else
    <p class="port-note">Condições exclusivas. Relatórios incluídos: uma UF, sem adicionais. Descontos sujeitos aos pisos; emolumentos à parte. Comparativo detalhado na próxima página.</p>
@endif
