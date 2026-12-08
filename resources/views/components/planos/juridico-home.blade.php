@php($juridico = $coluna['juridico_home'])
<article class="od-home-juridico {{ $coluna['is_recomendado'] ? 'od-home-juridico--destaque od-home-offer--featured' : '' }}" data-home-plano="{{ $coluna['codigo'] }}">
    <div class="od-home-juridico__topo">
        <span class="od-home-juridico__icone" aria-hidden="true">
            <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                <path d="M16 5v22m-6 0h12M6 10h20M10 10 6 19m4-9 4 9m8-9-4 9m4-9 4 9" />
                <path d="M6 19c0 5 8 5 8 0H6Zm12 0c0 5 8 5 8 0h-8Z" />
                <circle cx="16" cy="5" r="2" fill="currentColor" stroke="none" />
            </svg>
        </span>
        @if($coluna['is_recomendado'])
            <span class="od-home-juridico__selo" style="background-color: #e6f1ff;">Em destaque</span>
        @endif
    </div>
    <h4>{{ $coluna['nome'] }}</h4>
    <p class="od-home-juridico__publico">{{ $coluna['publico'] }}</p>
    <p class="od-home-juridico__preco"><strong>{{ \App\Support\Dinheiro::brl($coluna['preco_mes']) }}</strong><span>/mês</span></p>
    <p class="od-home-juridico__cobranca">Cobrança mensal</p>

    <div class="od-home-juridico__cota">
        <p class="od-home-juridico__quantidade"><strong>{{ $juridico['consultas'] === null ? 'Sob consulta' : number_format($juridico['consultas'], 0, ',', '.') }}</strong>@if($juridico['consultas'] !== null)<span>{{ $juridico['por'] ?? '/mês' }}</span>@endif</p>
        <p class="od-home-juridico__incluido">consultas incluídas</p>
        <p class="od-home-juridico__nota-cota">{{ ($juridico['diaria'] ?? false) ? 'Renova todo dia. Consultas e certidões elegíveis compartilham a cota.' : 'Consultas e certidões elegíveis compartilham a cota.' }}</p>
    </div>

    <ul class="od-home-juridico__comparacao">
        <li><span>Acompanhamento</span><strong>{{ $juridico['processos'] }} <small>processos</small></strong></li>
        <li><span>Consulta por OAB</span><strong>{{ $juridico['oabs'] }} {{ $juridico['oabs'] === 1 ? 'OAB' : 'OABs' }}</strong></li>
        <li><span>Novos processos</span><strong>{{ $juridico['buscas'] }} {{ $juridico['buscas'] === 1 ? 'busca' : 'buscas' }}<small>/semana</small></strong></li>
        <li><span>{{ $juridico['extras_label'] }}</span><strong>{{ $juridico['extras_valor'] }}</strong></li>
    </ul>
    <p class="od-home-juridico__nota-extras">{{ ($juridico['diaria'] ?? false) ? 'Fontes de terceiros têm preço próprio, exibido antes do clique.' : 'Desconto conforme o plano em consultas extraordinárias, excedentes e relatórios.' }}</p>
    <a class="od-home-offer__cta" href="{{ route('signup', ['plano' => $coluna['codigo']]) }}">Assinar<span class="sr-only"> · {{ $coluna['nome'] }}</span><span aria-hidden="true">→</span></a>
</article>
