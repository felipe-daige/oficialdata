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
<x-admin.abas :abas="$_abas" :ativa="$_tab" rotulo="Seções do marketing" :comunicacao="true" class="comunicacao-nav" />
<button type="button" data-admin-control="search" class="ac-search" onclick="window.dispatchEvent(new CustomEvent('admin:buscar'))">{{ ($actorUser ?? auth()->user())?->is_admin ? 'Buscar conta, pessoa, pedido ou tela…' : 'Buscar tela…' }}</button>
