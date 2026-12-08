<section class="sec sec--prices od-home-offers" id="precos" aria-labelledby="home-planos-titulo" data-home-planos>
    <div class="wrap">
        <div class="sec__head">
            <h2 id="home-planos-titulo">Comece grátis. <span>Assine quando a rotina pedir.</span></h2>
            <p>Escolha o plano para a sua rotina jurídica, investigativa ou de integração.</p>
        </div>

        @if($gratuito = $homeAoVivo['plano_gratuito'])
            <article class="od-home-free" data-home-plano="{{ $gratuito['codigo'] }}">
                <div>
                    <h3>{{ $gratuito['nome'] }} <span>{{ \App\Support\Dinheiro::brl($gratuito['preco_mes']) }}</span></h3>
                    <p>Consultas avulsas com saldo. Sem mensalidade.</p>
                    @foreach($gratuito['itens_home'] as [$antes, $destaque, $depois])
                        <p class="od-home-free__extra">{{ $antes }}<strong>{{ $destaque }}</strong>{{ $depois }}</p>
                    @endforeach
                </div>
                <a class="od-home-offer__cta" href="{{ route('signup') }}">Criar conta grátis</a>
            </article>
        @endif

        @if(count($homeAoVivo['categorias_planos']) > 1)
            <div class="od-home-offers__tabs" aria-label="Categorias de planos" data-planos-abas hidden>
                @foreach($homeAoVivo['categorias_planos'] as $categoria => $grupo)
                    <button type="button" id="home-plano-aba-{{ $categoria }}" data-plano-aba="{{ $categoria }}" aria-controls="home-planos-{{ $categoria }}">{{ $grupo['nome'] }}</button>
                @endforeach
            </div>
        @endif

        @foreach($homeAoVivo['categorias_planos'] as $categoria => $grupo)
            <div class="od-home-offers__panel" id="home-planos-{{ $categoria }}" data-plano-painel="{{ $categoria }}">
                <h3 class="od-home-offers__category">{{ $grupo['nome'] }}</h3>
                <div class="od-home-offers__grid" style="--home-plans-count: {{ count($grupo['planos']) }}">
                    @foreach($grupo['planos'] as $coluna)
                        @if($categoria === 'integrador')
                            @include('components.planos.integrador-home', ['coluna' => $coluna])
                            @continue
                        @endif
                        @if($categoria === 'investigativo')
                            @include('components.planos.investigacao-home', ['coluna' => $coluna])
                            @continue
                        @endif
                        @if($categoria === 'juridico')
                            @include('components.planos.juridico-home', ['coluna' => $coluna])
                            @continue
                        @endif
                        <article class="od-home-offer {{ $coluna['is_recomendado'] ? 'od-home-offer--featured' : '' }}" data-home-plano="{{ $coluna['codigo'] }}">
                            <div class="od-home-offer__top">
                                <h4>{{ $coluna['nome'] }}</h4>
                                @if($coluna['is_recomendado'])<span class="od-home-offer__badge" style="background-color: #e6f1ff; color: #123765">Em destaque</span>@endif
                            </div>
                            @if($coluna['publico'])<p class="od-home-offer__who">{{ $coluna['publico'] }}</p>@endif
                            <p class="od-home-offer__price"><strong>{{ \App\Support\Dinheiro::brl($coluna['preco_mes']) }}</strong><span>/mês</span></p>
                            <p class="od-home-offer__billing">Cobrança mensal</p>
                            @if($cota = $coluna['cota_home'])
                                <div class="od-home-offer__quota" data-cota-mensal="{{ $cota['data'] }}">
                                    <p><strong>{{ $cota['numero'] }}</strong>@if($cota['por'])<span>{{ $cota['por'] }}</span>@endif</p>
                                    <p class="od-home-offer__quota-label">{{ $cota['rotulo'] }}</p>
                                    <p class="od-home-offer__quota-note">{{ $cota['nota'] }}</p>
                                </div>
                            @endif
                            <ul class="od-home-offer__features">
                                @foreach($coluna['itens_home'] as [$antes, $destaque, $depois])
                                    <li><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m4 10 4 4 8-8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg><span>{{ $antes }}<strong>{{ $destaque }}</strong>{{ $depois }}</span></li>
                                @endforeach
                            </ul>
                            <a class="od-home-offer__cta" href="{{ route('signup', ['plano' => $coluna['codigo']]) }}">Assinar<span class="sr-only"> · {{ $coluna['nome'] }}</span></a>
                        </article>
                    @endforeach
                </div>
                @if($categoria === 'juridico')
                    <dl class="od-home-juridico-legenda">
                        <div><dt>Consulta por OAB</dt><dd>Localize processos vinculados às inscrições incluídas. A consulta da carteira e o acompanhamento automático têm limites distintos.</dd></div>
                        <div><dt>Acompanhamento</dt><dd>Receba atualizações dos processos que você já conhece, dentro da cota do plano.</dd></div>
                        <div><dt>Descoberta automática</dt><dd>Busque novos processos por CPF/CNPJ semanalmente. Cada busca corresponde a um documento, tribunal e grau elegíveis.</dd></div>
                    </dl>
                @endif
                <p class="od-home-offers__terms">
                    @if($categoria === 'juridico')
                        {{ \App\Support\Planos\EscadaPlanos::cotaDiaria() ? 'Consultas e certidões elegíveis compartilham a cota do dia, que renova à meia-noite. Cartórios e fontes de terceiros são cobrados à parte.' : 'Consultas e certidões elegíveis compartilham a cota mensal. Cartórios são cobrados à parte.' }} Cobertura, requisitos e condições de cada serviço são informados antes da contratação.
                    @elseif($categoria === 'integrador')
                        Taxas reduzidas na API e na plataforma. Mensalidade e pedidos são cobrados separadamente; o orçamento informa o total antes de confirmar.
                    @else
                        Localizações e consultas de crédito têm cotas próprias. O limite diário do Ilimitado não permite consultas excedentes. Outros serviços seguem as condições do plano.
                    @endif
                </p>
            </div>
        @endforeach

        <div class="prices-foot"><span>Conta grátis, sem cartão.</span><a class="link" href="{{ route('precos') }}">Comparar planos e condições <span aria-hidden="true">→</span></a></div>
    </div>
</section>
