@php
    $assistenteLiberado = \App\Services\Assistente\AcessoAssistente::permitido(request());
    $assistenteAtivo = \App\Services\Assistente\AcessoAssistente::ativo();
    // Selo: "Beta" na abertura geral (21/11/2026); no piloto, distingue a prévia do admin da conta liberada.
    $assistenteAtor = app()->bound(\App\Support\AccountContext::class) ? app(\App\Support\AccountContext::class)->actor() : auth()->user();
    $assistenteSelo = match (true) {
        ! $assistenteLiberado => 'Em breve',
        (bool) config('assistente.aberto_para_todos') => 'Beta',
        (bool) $assistenteAtor?->is_admin => 'Prévia administrativa',
        default => 'Piloto',
    };
@endphp
<link rel="stylesheet" href="{{ asset('css/inicio-assistente.css') }}?v={{ filemtime(public_path('css/inicio-assistente.css')) }}">
<section class="inicio-assistente {{ ! $assistenteLiberado || ! $assistenteAtivo ? 'inicio-assistente--previa' : '' }}" aria-labelledby="inicio-assistente-titulo" data-inicio-assistente>
    <div class="inicio-assistente__identidade">
        <svg class="inicio-assistente__marca" width="28" height="28" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.5 13.9 8 19.5 9.9 13.9 11.8 12 17.3 10.1 11.8 4.5 9.9 10.1 8zM18 15l.9 2.6 2.6.9-2.6.9L18 22l-.9-2.6-2.6-.9 2.6-.9z"/></svg>
        <span>Clara · Assistente IA</span>
        <span class="inicio-assistente__selo" style="background-color:var(--ui-surface-raised)">{{ $assistenteSelo }}</span>
    </div>
    <h2 id="inicio-assistente-titulo" class="inicio-assistente__titulo">{{ $assistenteLiberado ? 'O que você precisa resolver hoje?' : 'Uma pergunta. Mais clareza para decidir.' }}</h2>
    <p class="inicio-assistente__descricao">A Clara ajuda você a encontrar fontes, preparar consultas e acompanhar seu acervo. Conte o que precisa, com suas palavras.</p>
    @if($assistenteLiberado && $assistenteAtivo)
        <form method="POST" action="{{ route('app.assistente.iniciar') }}" class="inicio-assistente__form">
            @csrf
            <label for="inicio-assistente-pedido">Descreva o que você precisa</label>
            <div class="inicio-assistente__campo">
                <textarea id="inicio-assistente-pedido" name="mensagem" rows="1" maxlength="3000" required placeholder="Quero avaliar uma empresa antes de contratar…">{{ old('mensagem') }}</textarea>
                <button type="submit" class="inicio-assistente__acao">Abrir conversa <span aria-hidden="true">↗</span></button>
            </div>
            @error('mensagem')<p class="inicio-assistente__nota" role="alert">{{ $message }}</p>@enderror
        </form>
        <div class="inicio-assistente__sugestoes" aria-label="Sugestões de pedidos">
            <button type="button" data-pedido="Quero avaliar uma empresa antes de contratar. Por onde começo?">Avaliar uma empresa <span aria-hidden="true">↗</span></button>
            <button type="button" data-pedido="Quais processos do meu acervo tiveram movimentações nos últimos 7 dias?">Ver movimentações <span aria-hidden="true">↗</span></button>
            <button type="button" data-pedido="Quero calcular o custo de um processo. Quais dados você precisa?">Calcular custos <span aria-hidden="true">↗</span></button>
        </div>
        <div class="inicio-assistente__rodape">
            <p class="inicio-assistente__nota">Seu pedido abre uma conversa nova e já vai para a Clara.</p>
            <a href="{{ route('app.assistente.index') }}" data-link>Continuar conversa <span aria-hidden="true">→</span></a>
        </div>
    @else
        <div class="inicio-assistente__previa" aria-label="Exemplos do que você poderá pedir">
            <span class="inicio-assistente__previa-titulo">COMECE COM O SEU OBJETIVO</span>
            <div class="inicio-assistente__caso"><span class="inicio-assistente__caso-numero" aria-hidden="true">01</span><div><strong>Avaliar uma empresa</strong><p>“O que preciso conferir antes de contratar?”</p></div></div>
            <div class="inicio-assistente__caso"><span class="inicio-assistente__caso-numero" aria-hidden="true">02</span><div><strong>Acompanhar processos</strong><p>“O que mudou no meu acervo nesta semana?”</p></div></div>
            <div class="inicio-assistente__previa-pe"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>Você confere. Você confirma.</div>
        </div>
        <div class="inicio-assistente__rodape">
            <a class="inicio-assistente__acao" href="{{ route('app.assistente.conhecer') }}" data-link>Conhecer a Clara <span aria-hidden="true">↗</span></a>
            <p class="inicio-assistente__nota">{{ $assistenteLiberado ? 'A Clara está temporariamente pausada.' : 'Em testes internos. Disponível em breve.' }}</p>
        </div>
    @endif
</section>
@if($assistenteLiberado && $assistenteAtivo)
    <script src="{{ asset('js/inicio-assistente.js') }}?v={{ filemtime(public_path('js/inicio-assistente.js')) }}" data-spa-init="initInicioAssistente"></script>
@endif
