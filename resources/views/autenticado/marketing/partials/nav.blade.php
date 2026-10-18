{{--
    Navegação do painel de marketing. Dois níveis desde o começo, para a tela de clientes não
    virar raiz de tudo: a lista é a FILA de trabalho, o funil é a leitura do período. Quando
    entrar campanha ou disparo, o lugar já está definido. Contrato igual ao do admin: a view
    passa `tab`.
--}}
@php
    $_tab = $tab ?? 'clientes';
    $_abas = [];
    foreach ((\App\Support\AdminNav::gruposPara($actorUser ?? auth()->user())['mensageria']['filhos'] ?? []) as $_chave => $_folha) {
        $_abas[match ($_chave) { 'marketing' => 'clientes', 'mensageria' => 'whatsapp', default => $_chave }] = $_folha;
    }
@endphp
<nav class="mb-4 flex flex-wrap gap-1 border-b border-gray-300" aria-label="Seções do marketing">
    @foreach($_abas as $chave => [$rotulo, $href])
        @php($ativa = $_tab === $chave)
        <a href="{{ $href }}" data-link
           class="px-3 py-2 text-sm font-semibold rounded-t border border-b-0 {{ $ativa ? 'text-white' : 'text-gray-500 bg-white border-gray-300 hover:text-gray-800' }}"
           @if($ativa) style="background-color:#0b1f3a; border-color:#0b1f3a" aria-current="page" @endif>
            {{ $rotulo }}
        </a>
    @endforeach
</nav>
<button type="button" class="ac-search" onclick="window.dispatchEvent(new CustomEvent('admin:buscar'))">{{ ($actorUser ?? auth()->user())?->is_admin ? 'Buscar conta, pessoa, pedido ou tela…' : 'Buscar tela…' }}</button>
