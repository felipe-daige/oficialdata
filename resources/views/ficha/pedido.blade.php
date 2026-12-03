{{-- Pedido aberto pelo link do e-mail, sem conta (ou por quem não é da conta do pedido): a mesma ficha da área, sem o menu. --}}
@extends('ficha.layout', ['telaCheia' => true, 'estiloArea' => true])
@php use App\Support\Ficha\MarcaFicha; @endphp

@section('conteudo')
    <div class="a a--avulso">
        <header class="a-topo-av">
            <a class="a-marca" href="{{ MarcaFicha::url('/') }}">@include('ficha.partials.icone', ['nome' => 'marca', 'traco' => '1.5', 'classe' => 'a-marca__icone'])<span><strong>{{ MarcaFicha::NOME }}</strong><small>{{ MarcaFicha::ASSINATURA }}</small></span></a>
            @include('ficha.partials.tema')
            @if (config('app.ficha_compra'))
                <a class="a-topo-av__entrar" href="{{ MarcaFicha::url($logado ? '/conta/pedidos' : '/entrar') }}">{{ $logado ? 'Minha conta' : 'Entrar' }}</a>
            @endif
        </header>
        <div class="a-avulso__miolo">
            @include('ficha.area.ficha', ['c' => $c, 'mostrarQuem' => false])
            @if (config('app.ficha_compra') && ! $logado)
                <aside class="a-convite">
                    <div>
                        <h2>Guarde seus pedidos num lugar só</h2>
                        <p>Crie uma senha com o e-mail deste pedido. O link que você abriu continua valendo.</p>
                    </div>
                    <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/senha') }}">Criar a senha</a>
                </aside>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-compra.js') }}?v={{ filemtime(public_path('js/ficha-compra.js')) }}" defer></script>
    <script src="{{ MarcaFicha::url('js/ficha-area.js') }}?v={{ filemtime(public_path('js/ficha-area.js')) }}" defer></script>
@endpush
