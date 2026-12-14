{{-- A ficha "Sem trava" desenhada, subindo da base de um bloco escuro, com duas folhas atrás e o selo "PDF pronto".
     Fechamento do início e lado das telas de conta (13/12/2026, no lugar das imagens 3D, que destoavam da página
     feita de fichas desenhadas). Decorativa: quem inclui põe o bloco em `position: relative` e corta o que passa
     da base. Dados de TopoFicha::folhaSemTrava(), os mesmos do palco do topo. --}}
@php($folhaPilha = \App\Support\Ficha\TopoFicha::folhaSemTrava())
<div class="fi-pilha" aria-hidden="true">
    <span class="fi-pilha__tras fi-pilha__tras--2"></span>
    <span class="fi-pilha__tras fi-pilha__tras--1"></span>
    <div class="fi-pilha__folha">
        <p class="fi-pilha__cab"><strong>{{ \App\Support\Ficha\MarcaFicha::NOME }}</strong><span>PDF</span></p>
        <p class="fi-pilha__titulo">{{ $folhaPilha['titulo'] }}</p>
        <p class="fi-pilha__meta fi-datilo">{{ $folhaPilha['meta'] }}</p>
        <ul>
            @foreach ($folhaPilha['linhas'] as [$tomPilha, $nomePilha, $achadoPilha])
                <li class="fi-tom--{{ $tomPilha }}">@include('ficha.partials.icone', ['nome' => \App\Support\Ficha\EscolhaFicha::ICONE_TOM[$tomPilha], 'traco' => '2'])<strong>{{ $nomePilha }}</strong><em>{{ $achadoPilha }}</em></li>
            @endforeach
        </ul>
        <p class="fi-pilha__carimbo fi-tom--{{ $folhaPilha['tom'] }} fi-datilo"><strong>{{ $folhaPilha['carimbo'] }}</strong>03/12/2026</p>
    </div>
    <p class="fi-pilha__pronto">@include('ficha.partials.icone', ['nome' => 'certo', 'traco' => '2.6'])PDF pronto</p>
</div>
