{{--
    Gaveta do admin: um dialog renderizado no servidor que o admin.js abre com showModal().
    Uso com a diretiva de componente (o corpo é o slot; o rodapé é o slot nomeado "rodape"):
        component('admin.partials.gaveta', ['id' => 'fila-qualificacoes', 'titulo' => 'Pedidos de trial',
                  'icone' => 'estrela', 'larga' => true])  ... corpo ...  slot('rodape') botões  endslot
        endcomponent
    Abre por botão com data-abrir="<id>", por ?gaveta=<id> na URL ou pela variável $gavetaAberta
    da página (o layout grava data-gaveta-aberta no body). Fecha por [data-fechar], Esc ou clique fora.
    Botão de envio no rodapé aponta para o formulário do corpo com o atributo form="<id do form>".
    'parametros' => ['plano'] lista as chaves da URL que abrem ou recortam a gaveta: ao fechar, o
    admin.js as tira do endereço (com ?gaveta=<id>), para um back() depois não reabrir a gaveta.
--}}
@php
    $iconeGaveta = $icone ?? null;
    $gavetaLarga = (bool) ($larga ?? false);
    $rodapeGaveta = isset($rodape) ? trim((string) $rodape) : '';
    $parametrosGaveta = implode(' ', (array) ($parametros ?? []));
@endphp
<dialog class="adm-gaveta{{ $gavetaLarga ? ' larga' : '' }}" id="{{ $id }}" aria-labelledby="{{ $id }}-titulo"@if ($parametrosGaveta !== '') data-parametros="{{ $parametrosGaveta }}"@endif>
    <div class="adm-gaveta-topo">
        @if ($iconeGaveta)
            <span class="ib">@include('admin.partials.icone', ['nome' => $iconeGaveta, 'tamanho' => 20])</span>
        @endif
        <h2 id="{{ $id }}-titulo" tabindex="-1">{{ $titulo }}</h2>
        <button type="button" class="adm-quadrado" data-fechar aria-label="Fechar">
            @include('admin.partials.icone', ['nome' => 'x', 'tamanho' => 20])
        </button>
    </div>
    <div class="adm-gaveta-corpo" data-mp-corpo>{{ $slot }}</div>
    @if ($rodapeGaveta !== '')
        <div class="adm-gaveta-pe">{!! $rodapeGaveta !!}</div>
    @endif
</dialog>
