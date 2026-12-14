{{--
    O que a ficha confere no CPF/CNPJ de cada pessoa (ConsultasPessoaFicha, entrega 1 da ficha da pessoa).
    Página do produto: seção própria, um bloco por pessoa. Cartões (início e área, `compacto`): recolhido num
    <details>, para não encher o cartão. Ficha sem lista não mostra nada.
--}}
@php
    use App\Support\Ficha\ConsultasPessoaFicha;
    $grupos = ConsultasPessoaFicha::de($slug);
    $compacto = $compacto ?? false;
@endphp
@if ($grupos !== [])
    @if ($compacto)
        <details class="fi-cpf">
            <summary>@include('ficha.partials.icone', ['nome' => 'perfil'])<span>{{ ConsultasPessoaFicha::RESUMO }}</span>@include('ficha.partials.icone', ['nome' => 'seta'])</summary>
            <div class="fi-cpf__corpo">
                @foreach ($grupos as $g)
                    <p class="fi-cpf__quem">{{ $g['quem'] }}</p>
                    <ul class="fi-cpf__itens">
                        @foreach ($g['itens'] as $item)<li>{{ $item['texto'] }}</li>@endforeach
                    </ul>
                @endforeach
                <p class="fi-cpf__nota">{{ ConsultasPessoaFicha::NOTA }}</p>
            </div>
        </details>
    @else
        <section class="fi-secao" aria-labelledby="titulo-cpf">
            <div class="fi-largura">
                <h2 id="titulo-cpf">No CPF ou CNPJ, conferimos</h2>
                @foreach ($grupos as $g)
                    <div class="fi-cpf__grupo">
                        <h3>{{ $g['quem'] }}</h3>
                        <ul class="fi-vem fi-vem--lista">
                            @foreach ($g['itens'] as $item)<li>@include('ficha.partials.icone', ['nome' => 'certo'])<span>{{ $item['texto'] }}</span></li>@endforeach
                        </ul>
                    </div>
                @endforeach
                <p class="fi-cpf__nota">{{ ConsultasPessoaFicha::NOTA }}</p>
            </div>
        </section>
    @endif
@endif
