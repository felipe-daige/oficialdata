@props(['executivo', 'perfil', 'entidade', 'containerId', 'exportId'])
@php
    $pe = $executivo;
    $secao = $pe['secao'];
    $consultas = $secao === 'consultas';
    $isCpf = (bool) ($perfil['is_cpf'] ?? false);
    $abas = ['resumo' => ['Visão geral', 'grafico'], 'cadastro' => ['Dados cadastrais', 'empresa'], 'consultas' => ['Consultas', 'documento']];
    if (!empty($perfil['fiscal']) || ($perfil['total_notas'] ?? 0) > 0) $abas['fiscal'] = ['Movimentação fiscal', 'grafico'];
    $abas['historico'] = ['Histórico', 'relogio'];
@endphp
<link rel="stylesheet" href="{{ asset('css/perfil-executivo.css') }}?v={{ filemtime(public_path('css/perfil-executivo.css')) }}">
<div id="{{ $containerId }}" class="perfil-executivo {{ $consultas ? 'pe-dossie' : '' }}" data-perfil-executivo data-secao="{{ $secao }}">
    @if($consultas)
        <aside class="pe-indice" aria-label="Seções do perfil">
            <div class="pe-indice-identidade">
                <span class="pe-monograma">{{ mb_substr($pe['nome'], 0, 1) }}</span>
                <strong>{{ $pe['nome'] }}</strong>
                <span>{{ ucfirst($pe['tipo']) }} · {{ $isCpf ? 'PF' : 'PJ' }}</span>
                <span class="pe-documento">{{ $pe['documento'] }}</span>
                @if($entidade->municipio || $entidade->uf)<span>{{ implode('/', array_filter([$entidade->municipio, $entidade->uf])) }}</span>@endif
            </div>
            <nav>
                @foreach($abas as $chave => [$rotulo, $icone])
                    <a href="{{ $pe['base'].($chave === 'resumo' ? '' : '?secao='.$chave) }}" data-link @if($secao === $chave) aria-current="page" @endif><x-perfil.icone :nome="$icone" />{{ $rotulo }}</a>
                @endforeach
            </nav>
        </aside>
    @endif
    <main class="pe-principal" {{ $attributes }}>
        <header class="pe-cabecalho">
            @if($consultas)
                <p class="pe-breadcrumb"><a href="{{ $pe['base'] }}" data-link>{{ $pe['nome'] }}</a><span>/</span>Consultas</p>
            @endif
            <div class="pe-identidade">
                @unless($consultas)<span class="pe-avatar"><x-perfil.icone :nome="$isCpf ? 'pessoa' : 'empresa'" /></span>@endunless
                <div class="pe-identidade-texto">
                    @if($consultas)
                        <h1>Todas as consultas</h1><p>Resultados registrados para este {{ $pe['tipo'] }}.</p>
                    @else
                        <div class="pe-nome-linha"><h1>{{ $pe['nome'] }}</h1><div class="pe-badges"><span class="pe-badge" style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text)">{{ $isCpf ? 'PF' : 'PJ' }}</span><span class="pe-badge" style="background-color: var(--ui-surface-muted)">{{ ucfirst($pe['tipo']) }}</span>
                            @if($pe['tipo'] === 'cliente')<span class="pe-badge" style="background-color: {{ $entidade->ativo ? 'var(--ui-tint-green-bg)' : 'var(--ui-surface-muted)' }}; color: {{ $entidade->ativo ? 'var(--ui-tint-green-text)' : 'var(--ui-text-soft)' }}">{{ $entidade->ativo ? 'Ativo' : 'Inativo' }}</span>@endif
                        </div></div>
                        <p><span class="pe-documento">{{ $isCpf ? 'CPF' : 'CNPJ' }} {{ $pe['documento'] }}</span>@if($entidade->municipio || $entidade->uf)<span class="pe-separador">|</span>{{ implode('/', array_filter([$entidade->municipio, $entidade->uf])) }}@endif</p>
                    @endif
                </div>
                <div class="pe-cabecalho-acoes">
                    @if($consultas)<a href="{{ $pe['base'] }}" data-link class="pe-botao pe-voltar"><x-perfil.icone nome="voltar" />Voltar à visão geral</a>@endif
                    <button type="button" class="pe-botao pe-botao-primario pe-gerar-relatorio" aria-haspopup="dialog" aria-controls="{{ $exportId }}" onclick="var modal = document.getElementById('{{ $exportId }}'); modal.classList.remove('hidden'); modal.focus();"><x-perfil.icone />Gerar relatório</button>
                    <a href="#perfil-acoes" class="pe-botao pe-mais" aria-label="Ações do {{ $pe['tipo'] }}"><x-perfil.icone nome="mais" /></a>
                </div>
            </div>
            <nav class="pe-abas" aria-label="Seções do {{ $pe['tipo'] }}">
                @foreach($abas as $chave => [$rotulo, $icone])
                    <a href="{{ $pe['base'].($chave === 'resumo' ? '' : '?secao='.$chave) }}" data-link @if($secao === $chave) aria-current="page" @endif>{{ $chave === 'cadastro' ? 'Cadastro' : ($chave === 'fiscal' ? 'Fiscal' : $rotulo) }}</a>
                @endforeach
            </nav>
        </header>
        <div class="pe-conteudo">{{ $slot }}
            @isset($resumo)<details class="pe-carte pe-actions"><summary>Resumo Operacional e origem</summary><div>{{ $resumo }}</div></details>@endisset
        </div>
    </main>
</div>
