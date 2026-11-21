@props(['recorte' => []])
{{-- Seletor "Adicionar à pasta" canônico (27/10/2026): incluir em toda tela que mostra a tabela de
     processos (`_tabela-processos`), que traz o botão Pasta em cada linha. Entrega as pastas da
     conta e, no Sem pasta, o recorte da tela para o "Adicionar os N". O JS delega no documento.
     Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md --}}
@auth
    <link rel="stylesheet" href="{{ asset('css/processos-pasta-seletor.css') }}?v={{ filemtime(public_path('css/processos-pasta-seletor.css')) }}">
    @php
        $pastasDoSeletor = \App\Models\ProcessoPasta::where('user_id', auth()->id())
            ->withCount('processos')->orderBy('nome')->get(['id', 'nome'])
            ->map(fn ($x) => ['id' => $x->id, 'nome' => $x->nome, 'processos' => (int) $x->processos_count])->values();
    @endphp
    <div hidden data-pasta-seletor
         data-url-adicionar="{{ route('app.processos.pastas.adicionar') }}"
         data-url-pastas="{{ url('app/processos/pastas') }}"
         data-pastas="{{ json_encode($pastasDoSeletor) }}"
         data-recorte="{{ json_encode((object) $recorte) }}"></div>
    <script src="{{ asset('js/processos-pasta-seletor.js') }}?v={{ filemtime(public_path('js/processos-pasta-seletor.js')) }}" data-spa-init="iniciarSeletorPasta"></script>
@endauth
