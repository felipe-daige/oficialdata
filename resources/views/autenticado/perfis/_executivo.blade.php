<div data-perfil-cnpj-flow class="pe-details">
    @switch($executivo['secao'])
        @case('consultas')
            @include('autenticado.perfis._executivo-consultas')
            @break
        @case('cadastro')
            <div id="perfil-alertas">@include('autenticado.perfis._alertas-operacionais', ['alertasPerfil' => $perfilCnpj['alertas'] ?? []])</div>
            @include('autenticado.perfis._dados-cadastrais', ['cadastroPerfil' => $perfilCnpj['cadastro'] ?? [], 'cadastroAberto' => true])
            <div id="perfil-score"><x-cockpit.secao titulo="Score de risco" :retratil="true" :aberto="true">@include('autenticado.partials._score-detalhamento', ['detalhamento' => $perfilCnpj['score_detalhamento'] ?? [], 'scoreTotal' => $perfilCnpj['score_total'] ?? null, 'classificacao' => $perfilCnpj['score_classificacao'] ?? 'nao_avaliado', 'comHeadline' => true, 'isCpf' => $perfilCnpj['is_cpf'] ?? false, 'mensagemCpf' => $perfilCnpj['mensagem_cpf'] ?? null])</x-cockpit.secao></div>
            @break
        @case('historico')
            @include('autenticado.partials._historico-consultas-perfil', ['historicoConsultasPerfil' => $perfilCnpj['historico'] ?? collect(), 'documentoPerfil' => $perfilCnpj['documento'] ?? '', 'historicoAberto' => true])
            @break
        @case('fiscal')
            @include('autenticado.perfis._relacionamento-fiscal', ['fiscalPerfil' => $perfilCnpj['fiscal'] ?? []])
            @include('autenticado.partials._consolidado-fiscal')
            @include('autenticado.perfis._principais-produtos', ['produtosPerfil' => $perfilCnpj['produtos'] ?? []])
            @include('autenticado.perfis._principais-cfops', ['cfopsPerfil' => $perfilCnpj['cfops'] ?? []])
            @include('autenticado.partials.notas-fiscais-card', ['notas' => $perfilCnpj['notas'], 'totalNotas' => $perfilCnpj['total_notas'], 'ajaxUrl' => $perfilCnpj['notas_ajax_url'], 'contexto' => $perfilCnpj['notas_contexto'], 'entityId' => $perfilCnpj['entity_id']])
            @break
        @default
            @include('autenticado.perfis._executivo-resumo')
    @endswitch
</div>
