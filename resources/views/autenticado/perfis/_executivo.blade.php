<div data-perfil-cnpj-flow class="pe-details">
    @switch($executivo['secao'])
        @case('consultas')
            @include('autenticado.perfis._executivo-consultas')
            @break
        @case('cadastro')
            <div id="perfil-alertas">@include('autenticado.perfis._alertas-operacionais', ['alertasPerfil' => $perfilCnpj['alertas'] ?? []])</div>
            @include('autenticado.perfis._dados-cadastrais', ['cadastroPerfil' => $perfilCnpj['cadastro'] ?? [], 'cadastroAberto' => true])
            <div id="perfil-score"><x-cockpit.secao titulo="Score de risco" :retratil="true" :aberto="true">@include('autenticado.partials._score-detalhamento', ['detalhamento' => $perfilCnpj['score_detalhamento'] ?? [], 'scoreTotal' => $perfilCnpj['score_total'] ?? null, 'classificacao' => $perfilCnpj['score_classificacao'] ?? 'nao_avaliado', 'comHeadline' => true, 'cobertura' => $perfilCnpj['score_cobertura'] ?? []])</x-cockpit.secao></div>
            @break
        @case('historico')
            @include('autenticado.partials._historico-consultas-perfil', ['historicoConsultasPerfil' => $perfilCnpj['historico'] ?? collect(), 'documentoPerfil' => $perfilCnpj['documento'] ?? '', 'historicoAberto' => true])
            @break
        @default
            @include('autenticado.perfis._executivo-resumo')
    @endswitch
</div>
