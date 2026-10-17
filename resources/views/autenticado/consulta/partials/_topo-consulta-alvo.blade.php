{{-- Topo comum às duas etapas da consulta pelo alvo (/consultas e
     /app/consultas?fluxo=alvos): trilha à esquerda, Suas consultas à direita.
     Uma peça só para as duas telas não divergirem. docs/produtos/consulta-cnpj/fluxo-por-alvo.md

     Parâmetro: `etapaAtual` (1 alvos, 2 fontes).
     Na etapa de fontes, os passos são `.etapa-passo[data-ir-etapa]` (o consulta-fontes.js liga o
     clique e o "1" volta aos alvos). Na de alvos, o "2" aciona o mesmo "Escolher fontes" da tela
     (`data-cfa-ir-fontes`, ligado pelo consulta-alvos.js), que já aplica o gate. --}}
@php $etapaAtual = (int) ($etapaAtual ?? 1); @endphp
<link rel="stylesheet" href="/css/consulta-fontes-alvos.css?v={{ filemtime(public_path('css/consulta-fontes-alvos.css')) }}">
<link rel="stylesheet" href="/css/consulta-catalogo-categorias.css?v={{ filemtime(public_path('css/consulta-catalogo-categorias.css')) }}">
<div class="cfa-topo">
    <ol class="cfa-trilha" aria-label="Etapas da consulta">
        @foreach([1 => 'Alvos', 2 => 'Fontes'] as $numero => $rotulo)
            <li>
                <button type="button" class="etapa-passo"
                        @if($etapaAtual === 2) data-ir-etapa="{{ $numero }}" @elseif($numero === 2) data-cfa-ir-fontes @endif
                        aria-label="Etapa {{ $numero }}: {{ $rotulo }}" title="{{ $rotulo }}"
                        @if($numero === $etapaAtual) aria-current="step" @endif>
                    <span class="etapa-passo-numero">{{ $numero }}</span>
                    <span class="cfa-passo-rotulo">{{ $rotulo }}</span>
                </button>
            </li>
        @endforeach
    </ol>
    <nav class="cfa-atalhos" aria-label="Atalhos da consulta">
        <a href="{{ route('app.consulta.historico') }}" class="cfa-atalho" data-link>
            <span>Suas consultas</span><span aria-hidden="true">→</span>
        </a>
    </nav>
</div>
