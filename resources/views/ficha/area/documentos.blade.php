{{-- Certidões avulsas da ONR, de dentro da conta: cada cartão abre o pedido do documento, que já usa o crédito, o saldo e o desconto do plano. --}}
@extends('ficha.layout', ['area' => 'documentos'])
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    [$porPessoa, $doImovel] = collect($documentos)->partition(fn (array $d) => in_array($d['campos'], ['pessoa', 'qualificada'], true));
@endphp

@section('conteudo')
    <header class="a-cab"><div><h1>Certidões avulsas</h1><p class="a-cab__apoio">Confira o valor do cartório e o desconto do seu plano antes de pagar.</p></div></header>
    @if ($doImovel->isNotEmpty() && $porPessoa->isNotEmpty())
        <nav class="a-docs-atalhos" aria-label="Grupos de certidões">
            <a href="#docs-0">Do imóvel</a>
            <a href="#docs-1">Por CPF ou CNPJ</a>
        </nav>
    @endif
    @foreach ([['Do imóvel', $doImovel, 'documento'], ['Por CPF ou CNPJ', $porPessoa, 'lupa']] as [$grupo, $lista, $icone])
        @if ($lista->isNotEmpty())
            <section class="a-docs-grupo" aria-labelledby="docs-{{ $loop->index }}">
                <h2 id="docs-{{ $loop->index }}">{{ $grupo }}</h2>
                <ul class="a-docs">
                    @foreach ($lista as $d)
                        <li>
                            <a class="a-vazio__item" href="{{ MarcaFicha::url('/documentos/'.$d['slug'].'/pedir') }}">
                                @include('ficha.partials.icone', ['nome' => $icone])
                                <span><strong>{{ $d['nome'] }}</strong><span>{{ $d['descricao'] }}</span></span>
                                @if ($d['taxa'] !== null)<em>{{ AreaFicha::brl((float) $d['taxa']) }} + cartório</em>@endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach
    <dialog class="pedido-painel" aria-labelledby="pedido-titulo">
        <header><button type="button" autofocus>Voltar às certidões</button><h2 id="pedido-titulo"></h2></header>
    </dialog>
@endsection
@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
@endpush
