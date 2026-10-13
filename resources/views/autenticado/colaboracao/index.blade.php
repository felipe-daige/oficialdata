@if(!empty($novaModalUrl))<span hidden data-colaboracao-abrir="{{ $novaModalUrl }}"></span>@endif
@php
    $base = $origem ? ['origem_tipo' => $origem['tipo'], 'origem_id' => $origem['id']] : [];
    $linkAba = fn ($nome) => '/app/tarefas?'.http_build_query($base + ['aba' => $nome]);
@endphp
<div class="colab" data-colaboracao-lista>
    @include('autenticado.colaboracao._estilos')
    <div data-colaboracao-cabecalho>
    <header class="colab-head"><div><h1>Tarefas e equipe</h1><p class="colab-muted">Organize entregas e mantenha as conversas junto do trabalho.</p></div>
        <div class="colab-actions"><a href="/app/mensagens" data-link class="colab-btn">Mensagens da equipe</a>@if($accountContext->canManageTeam())<a href="/app/perfil/equipe" data-link class="colab-btn">Equipe e acessos</a>@endif @unless($accountContext->isReadOnly())<a href="/app/tarefas/nova?{{ http_build_query($base + ['tipo' => 'conversa']) }}" data-link class="colab-btn">Nova conversa</a><a href="/app/tarefas/nova?{{ http_build_query($base) }}" data-link class="colab-btn colab-btn-primary">Criar tarefa</a>@endunless</div>
    </header>
    @if($origem)<div class="colab-notice colab-source"><span>Assuntos de <strong>{{ $origem['titulo'] }}</strong></span><a href="{{ $origem['url'] }}" data-link class="colab-btn">Ver origem</a><a href="/app/tarefas" data-link class="colab-muted">Remover filtro</a></div>@endif
    </div>
    <div data-colaboracao-listagem>
    <div class="colab-stats">
        @foreach(['minhas' => 'Minhas pendências', 'abertas' => 'Abertas na equipe', 'atrasadas' => 'Atrasadas', 'revisao' => 'Em revisão'] as $chave => $rotulo)<div class="colab-stat"><span class="colab-muted">{{ $rotulo }}</span><strong>{{ $resumo[$chave] }}</strong></div>@endforeach
    </div>
    <nav class="colab-tabs" aria-label="Visões do trabalho">
        @foreach(['minhas' => 'Minhas tarefas', 'equipe' => 'Tarefas da equipe', 'conversas' => 'Conversas', 'avisos' => 'Meus avisos'] as $chave => $rotulo)<a href="{{ $linkAba($chave) }}" data-link class="colab-btn" @if($aba === $chave) aria-current="page" @endif>{{ $rotulo }}@if($chave === 'avisos' && $avisos) <span class="colab-badge" style="background-color:#b45309;color:#fff">{{ $avisos }}</span>@endif</a>@endforeach
    </nav>
    <form method="GET" action="/app/tarefas" class="colab-filter" data-colaboracao-filtro>
        <input type="hidden" name="aba" value="{{ $aba }}">@foreach($base as $chave => $valor)<input type="hidden" name="{{ $chave }}" value="{{ $valor }}">@endforeach
        <div class="colab-field"><label for="colab-busca">Buscar assunto</label><input name="busca" id="colab-busca" value="{{ $filtros['busca'] ?? '' }}" maxlength="150" placeholder="Título da tarefa ou conversa"></div>
        @if(in_array($aba, ['minhas', 'equipe']))
            <div class="colab-field"><label for="colab-status">Situação</label><select id="colab-status" name="status">@foreach(['abertas' => 'Abertas', 'atrasadas' => 'Atrasadas', 'todas' => 'Todas'] + \App\Models\ColaboracaoAssunto::STATUS as $chave => $rotulo)<option value="{{ $chave }}" @selected($status === $chave)>{{ $rotulo }}</option>@endforeach</select></div>
            @if($aba === 'equipe')<div class="colab-field"><label for="colab-pessoa">Responsável</label><select id="colab-pessoa" name="responsavel"><option value="">Toda a equipe</option>@foreach($membros as $membro)<option value="{{ $membro->user_id }}" @selected(($filtros['responsavel'] ?? null) == $membro->user_id)>{{ $membro->user->name }}</option>@endforeach</select></div>@endif
        @endif
        <button id="colab-filtrar" class="colab-btn" type="submit">Filtrar</button>
    </form>
    <div class="colab-list">
        @forelse($assuntos as $assunto)
            <a href="{{ route('app.tarefas.show', $assunto->id) }}" data-link class="colab-item">
                <div class="colab-item-top"><span class="colab-item-title">{{ $assunto->titulo }}</span><span class="colab-badge" style="background-color:var(--ui-tint-action-bg);color:var(--ui-action)">{{ $assunto->tipo === 'conversa' ? 'Conversa' : \App\Models\ColaboracaoAssunto::STATUS[$assunto->status] }}</span></div>
                <div class="colab-meta">
                    @if($assunto->tipo === 'tarefa')<span>Responsável: {{ $assunto->responsavel?->name ?? 'Pessoa removida' }}</span>@if($assunto->prazo)<span>Entrega: {{ $assunto->prazo->format('d/m/Y') }}</span>@endif<span>Prioridade {{ mb_strtolower(\App\Models\ColaboracaoAssunto::PRIORIDADES[$assunto->prioridade]) }}</span>@endif
                    <span>Por {{ $assunto->criador?->name ?? 'Pessoa removida' }}</span>
                    @if($assunto->origem_tipo)<span>Vinculado a {{ ['lote' => 'consulta', 'resultado' => 'resultado', 'processo' => 'processo', 'cliente' => 'cliente', 'investigacao' => 'investigação'][$assunto->origem_tipo] }} #{{ $assunto->origem_id }}</span>@endif
                    @if($assunto->atrasada())<span class="font-semibold" style="color:var(--ui-tint-amber-text)">Entrega atrasada</span>@endif
                </div>
            </a>
        @empty
            <div class="colab-card colab-empty"><h2>{{ $aba === 'avisos' ? 'Nenhum aviso pendente' : 'Nenhum assunto nesta visão' }}</h2><p class="colab-muted">{{ $aba === 'avisos' ? 'Avisos de tarefas e menções aparecem aqui. Abrir o assunto marca seus avisos como lidos.' : 'Você pode continuar usando consultas e investigações normalmente. Crie uma tarefa ou conversa quando precisar.' }}</p></div>
        @endforelse
    </div>
    <div class="mt-6">{{ $assuntos->links() }}</div>
    </div>
</div>
