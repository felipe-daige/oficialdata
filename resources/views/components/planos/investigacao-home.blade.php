@php($investigacao = $coluna['investigacao_home'])
<article class="od-home-investigacao {{ $investigacao['destaque'] ? 'od-home-investigacao--destaque' : '' }}" data-home-plano="{{ $coluna['codigo'] }}">
    <div class="od-home-investigacao__topo">
        <span class="od-home-investigacao__icone" aria-hidden="true">
            <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                <circle cx="13.5" cy="13.5" r="8.5" />
                <path d="m19.6 19.6 6.9 6.9" stroke-width="2.2" />
                <path d="m11.8 13.2 4.4-2.4m-4.3 3.9 4.1 2.1" stroke-width="1.5" />
                <circle cx="10.5" cy="14" r="1.6" fill="currentColor" stroke="none" />
                <circle cx="17.5" cy="10" r="1.6" fill="currentColor" stroke="none" />
                <circle cx="17.5" cy="17.5" r="1.6" fill="currentColor" stroke="none" />
            </svg>
        </span>
        @if($investigacao['destaque'])
            <span class="od-home-investigacao__selo" style="background-color: #ece7fa;">Em destaque</span>
        @endif
    </div>
    <h4>{{ $coluna['nome'] }}</h4>
    <p class="od-home-investigacao__publico">{{ $investigacao['publico'] }}</p>
    <p class="od-home-investigacao__preco"><strong>{{ \App\Support\Dinheiro::brl($coluna['preco_mes']) }}</strong><span>/mês</span></p>
    <p class="od-home-investigacao__cobranca">Cobrança mensal</p>

    <div class="od-home-investigacao__cota">
        <p class="od-home-investigacao__quantidade">
            <strong>{{ $investigacao['ilimitada'] ? 'Até '.$investigacao['teto_dia'] : $investigacao['localizacoes'] }}</strong>
            <span>{{ $investigacao['ilimitada'] ? '/dia' : '/mês' }}</span>
        </p>
        <p class="od-home-investigacao__incluido">localizações incluídas</p>
        <p class="od-home-investigacao__limite">{{ $investigacao['ilimitada'] ? 'Uso justo · sem consultas excedentes.' : 'Incluídas na sua assinatura mensal.' }}</p>
    </div>

    <ul class="od-home-investigacao__comparacao">
        <li><span>Crédito</span><strong>{{ $investigacao['credito'] }} consultas/mês</strong></li>
        <li><span>Equipe</span><strong>{{ $investigacao['assentos'] }} {{ $investigacao['assentos'] === 1 ? 'usuário' : 'usuários' }}</strong></li>
        <li><span>Extras</span><strong>{{ $investigacao['desconto'] }}% de desconto</strong></li>
    </ul>
    <p class="od-home-investigacao__desconto-nota">{{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'Desconto em consultas pagas e relatórios.' : 'Desconto em consultas extraordinárias, excedentes e relatórios.' }}</p>
    <p class="od-home-investigacao__ferramenta"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m4 10 4 4 8-8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg> Ferramenta de investigação incluída</p>
    <a class="od-home-offer__cta" href="{{ route('signup', ['plano' => $coluna['codigo']]) }}">Assinar<span class="sr-only"> · {{ $coluna['nome'] }}</span><span aria-hidden="true">→</span></a>
</article>
