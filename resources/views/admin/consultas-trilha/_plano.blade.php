{{-- Selo do plano da CONTA (Felipe, 23/10/2026). `$plano` vem de `PlanoDaConta`: o do dono, que o membro
     herda. Cor por token, nunca classe Tailwind de cor: pago azul, trial roxo, Gratuito neutro. --}}
@if($plano)
    @php($_planoCor = $plano['trial'] ? 'purple' : ($plano['nome'] === 'Gratuito' ? null : 'action'))
    <span class="inline-block px-1.5 rounded text-sm font-semibold whitespace-nowrap" data-plano-conta
          style="{{ $_planoCor ? "color:var(--ui-tint-{$_planoCor}-text);background-color:var(--ui-tint-{$_planoCor}-bg);border:1px solid var(--ui-tint-{$_planoCor}-border)" : 'color:var(--ui-text-muted);border:1px solid var(--ui-border)' }}"
          title="Plano da conta{{ $plano['expira_em'] ? ' · '.$plano['expira_rotulo'].' em '.\App\Support\HoraBr::de($plano['expira_em'], 'd/m/Y') : '' }}">{{ $plano['nome'] }}@if($plano['trial']) · trial @endif</span>
@endif
