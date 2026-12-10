@php
    $perfilCnpj = $perfilCnpj ?? [];
    $isCpf = (bool) ($perfilCnpj['is_cpf'] ?? false);
    $fiscalPerfil = $perfilCnpj['fiscal'] ?? null;
@endphp

<div class="space-y-4 sm:space-y-6 min-w-0" data-cockpit-profile-flow data-perfil-cnpj-flow>
    {{-- A resposta primeiro. Ver o comentário do próprio partial para o que ela pode e o que ela
         nunca pode afirmar. --}}
    @include('autenticado.perfis._manchete', ['perfilCnpj' => $perfilCnpj])

    @include('autenticado.perfis._alertas-operacionais', [
        'alertasPerfil' => $perfilCnpj['alertas'] ?? [],
    ])

    @include('autenticado.perfis._dados-cadastrais', [
        'cadastroPerfil' => $perfilCnpj['cadastro'] ?? [],
    ])

    <x-cockpit.secao
        :titulo="$isCpf ? 'Risco de Crédito' : 'Score de Risco'"
        subtitulo="Composição do risco a partir das fontes efetivamente avaliadas."
        data-perfil-card="score"
        :retratil="true"
    >
        <x-slot:acao>
            @if(!empty($perfilCnpj['score_atualizado_em']))
                <span class="text-sm text-gray-500">Atualizado em {{ $perfilCnpj['score_atualizado_em']->format('d/m/Y H:i') }}</span>
            @endif
        </x-slot:acao>
        @include('autenticado.partials._score-detalhamento', [
            'detalhamento' => $perfilCnpj['score_detalhamento'] ?? [],
            'scoreTotal' => $perfilCnpj['score_total'] ?? null,
            'classificacao' => $perfilCnpj['score_classificacao'] ?? 'nao_avaliado',
            'comHeadline' => true,
            'cobertura' => $perfilCnpj['score_cobertura'] ?? [],
        ])
    </x-cockpit.secao>

    @include('autenticado.perfis._certidoes', [
        'fontesPerfil' => $perfilCnpj['fontes_consulta'] ?? [],
        'certidoesPerfil' => $perfilCnpj['certidoes_consulta'] ?? [],
        'ultimaConsultaPerfil' => $perfilCnpj['ultima_consulta'] ?? null,
        'isCpf' => $isCpf,
    ])

    @include('autenticado.partials._historico-consultas-perfil', [
        'historicoConsultasPerfil' => $perfilCnpj['historico'] ?? collect(),
        'documentoPerfil' => $perfilCnpj['documento'] ?? '',
    ])
</div>
