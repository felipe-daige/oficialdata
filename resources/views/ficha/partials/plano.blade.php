{{-- A mesma oferta no início, em Plano e crédito e na contratação. --}}
@php
    use App\Support\Ficha\ConsultasAssinante;
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\PrecosVitrine;

    $ofertas = $planos->isNotEmpty() ? ConsultasAssinante::ofertas() : [];
    $perfis = [
        'ficha_entrada' => 'Para quem consulta imóveis de vez em quando.',
        'ficha_corretor' => 'Para quem negocia imóveis todos os meses.',
        'ficha_imobiliaria' => 'Para equipes que trabalham juntas.',
        'ficha_rede' => 'Para operações com muitas consultas.',
    ];
    $nivel = $contexto === 'contratacao' ? 'h2' : 'h3';
@endphp
<div class="fi-vitrine">
    <ul class="fi-assinaturas">
        @foreach ($planos as $opcao)
            @php
                $mensal = $opcao->preco_mensal_centavos / 100;
                $credito = (float) $opcao->creditos_inclusos;
                $usuarios = (int) $opcao->assentos_inclusos;
                $desconto = (int) ($opcao->margemRelatorios()['valor'] ?? 0);
                $destaque = $opcao->codigo === 'ficha_corretor';
            @endphp
            <li @class(['fi-assinatura', 'fi-assinatura--destaque' => $destaque])>
                @if ($destaque)
                    <span class="fi-assinatura__selo">Recomendado</span>
                @endif
                <div class="fi-assinatura__perfil">
                    <{{ $nivel }}>{{ $opcao->nome }}</{{ $nivel }}>
                    <p>{{ $perfis[$opcao->codigo] ?? '' }}</p>
                </div>
                <p class="fi-assinatura__preco"><strong>{{ PrecosVitrine::brl($mensal) }}</strong> /mês</p>
                <p class="fi-assinatura__credito">Crédito mensal total<strong>{{ PrecosVitrine::brl($credito) }}</strong></p>
                <ul>
                    @if ($desconto > 0)
                        <li>@include('ficha.partials.icone', ['nome' => 'porcento']){{ $desconto }}% de desconto nos relatórios</li>
                    @endif
                    @if ($ofertas)
                        <li>@include('ficha.partials.icone', ['nome' => 'lupa'])<span>Consultas a partir de <strong class="fi-nowrap">{{ PrecosVitrine::brl(min($ofertas)) }}</strong></span></li>
                    @endif
                    <li>@include('ficha.partials.icone', ['nome' => 'documento'])PDF com sua marca</li>
                    <li>@include('ficha.partials.icone', ['nome' => 'equipe']){{ $usuarios }} {{ $usuarios === 1 ? 'usuário' : 'usuários' }}</li>
                </ul>
                @if ($contexto !== 'contratacao')
                    <a class="fi-botao" href="{{ MarcaFicha::url(($contexto === 'area' ? '/app/planos' : '/planos').'?plano='.$opcao->codigo) }}">Assinar {{ $opcao->nome }}</a>
                @elseif ($atual === $opcao->codigo)
                    <span class="fi-assinatura__atual">Seu plano</span>
                @elseif (! $dono)
                    <button class="fi-botao" type="button" data-plano="{{ $opcao->codigo }}" data-nome="{{ $opcao->nome }}">{{ $atual ? 'Trocar para' : 'Assinar' }} {{ $opcao->nome }}</button>
                @endif
            </li>
        @endforeach
    </ul>
    @if ($ofertas)
        <p class="fi-vitrine__ofertas">
            @foreach ($ofertas as $consulta => $valor)
                <span>{{ $consulta }} por <strong class="fi-nowrap">{{ PrecosVitrine::brl($valor) }}</strong></span>
            @endforeach
        </p>
    @endif
    <p class="fi-vitrine__nota"><strong>Sem fidelidade.</strong> Use o crédito em consultas e relatórios. O que sobrar vale até o fim do próximo ciclo. Emolumentos do cartório à parte.</p>
</div>
