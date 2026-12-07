{{-- Certidões avulsas da ONR, de dentro da conta: cada cartão abre o pedido do documento, que já usa o crédito, o saldo e o desconto do plano. --}}
@extends('ficha.layout', ['area' => 'documentos'])
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    $icones = ['matricula' => 'livro', 'inteiro-teor' => 'certificado', 'certidao-onus' => 'balanca',
        'certidao-propriedade' => 'casa', 'quem-foi-dono' => 'perfil', 'outras-certidoes' => 'pasta',
        'pesquisa-previa' => 'lupa', 'pesquisa-qualificada' => 'lupa-lista'];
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
    <div class="a-doc-catalogo">
    <div>
    @foreach ([['Do imóvel', $doImovel, 'documento'], ['Por CPF ou CNPJ', $porPessoa, 'lupa']] as [$grupo, $lista, $icone])
        @if ($lista->isNotEmpty())
            <section class="a-docs-grupo" aria-labelledby="docs-{{ $loop->index }}">
                <h2 id="docs-{{ $loop->index }}">{{ $grupo }}</h2>
                <ul class="a-docs">
                    @foreach ($lista as $d)
                        <li>
                            <a data-resumo="resumo-{{ $d['slug'] }}" class="a-vazio__item" href="{{ MarcaFicha::url('/documentos/'.$d['slug'].'/pedir') }}">
                                @include('ficha.partials.icone', ['nome' => $icones[$d['slug']] ?? $icone])
                                <span><strong>{{ $d['nome'] }}</strong><span>{{ $d['descricao'] }}</span></span>
                            </a>
                            <template id="resumo-{{ $d['slug'] }}">
                                <section class="a-doc-resumo">
                                    @include('ficha.partials.icone', ['nome' => $icones[$d['slug']] ?? $icone, 'classe' => 'a-doc-emblema'])
                                    <h2 class="a-doc-nome">{{ $d['nome'] }}</h2>
                                    @if ($d['slug'] === 'inteiro-teor')<strong class="a-doc-fe">Com fé pública</strong>@endif
                                    <p>{{ $d['descricao'] }}</p>
                                    <h3>O que você recebe</h3>
                                    @if ($d['slug'] === 'inteiro-teor')
                                        <ul class="a-doc-beneficios">
                                            <li>Reprodução completa da matrícula</li>
                                            <li>Certidão emitida pelo cartório, com fé pública</li>
                                        </ul>
                                        <div class="a-doc-comparacao">
                                            @include('ficha.partials.icone', ['nome' => 'livro'])
                                            <div><strong>Diferença para a matrícula de consulta</strong>
                                            <p>A matrícula de consulta serve para leitura. O inteiro teor é a certidão completa emitida pelo cartório, com fé pública.</p></div>
                                        </div>
                                    @else
                                        <p>{{ $d['nome'] }}</p>
                                    @endif
                                    <p><strong>Prazo</strong><br>{{ $d['prazo'] }}</p>
                                    @if ($d['taxa'] !== null)<p><strong>Valor</strong><br>{{ AreaFicha::brl((float) $d['taxa']) }} + cartório. Confira o total antes de confirmar.</p>@endif
                                    <button type="button" class="a-btn a-btn--cheio" data-solicitar>{{ str_starts_with($d['slug'], 'pesquisa') ? 'Solicitar pesquisa' : ($d['slug'] === 'inteiro-teor' || str_starts_with($d['slug'], 'certidao') ? 'Solicitar certidão' : 'Solicitar documento') }}</button>
                                </section>
                            </template>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach
    </div>
    <div class="a-doc-detalhe" data-doc-detalhe></div>
    </div>
    <dialog data-form-painel class="pedido-painel" aria-labelledby="pedido-titulo">
        <header><button type="button" autofocus>Voltar às certidões</button><h2 id="pedido-titulo"></h2></header>
    </dialog>
@endsection
@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
@endpush
