<link rel="stylesheet" href="{{ asset('css/inicio-assistente.css') }}?v={{ filemtime(public_path('css/inicio-assistente.css')) }}">
<div class="assistente-apresentacao">
    <a href="/app/dashboard" data-link class="assistente-apresentacao__voltar">← Voltar ao início</a>
    <section class="inicio-assistente" aria-labelledby="conhecer-assistente-titulo">
        <div class="inicio-assistente__identidade"><span>Clara · Assistente IA</span><span class="inicio-assistente__selo" style="background-color:var(--ui-surface-raised)">Em breve</span></div>
        <h1 id="conhecer-assistente-titulo">Comece pela pergunta.<br>Encontre o próximo passo.</h1>
        <p class="inicio-assistente__descricao">Conheça a Clara, a assistente de IA da OficialData. Conte o que precisa e ela ajuda você a encontrar fontes, preparar consultas e acompanhar seu acervo. Mais clareza para decidir, com você no comando.</p>
        <div class="inicio-assistente__exemplos"><p>“Quero avaliar uma empresa antes de contratar.”</p><p>“Quais processos tiveram movimentações nesta semana?”</p></div>
        <p class="inicio-assistente__nota" style="margin-top:24px">A Clara está em testes internos. O acesso ainda não está disponível para clientes, independentemente do plano.</p>
        @if(\App\Services\Assistente\AcessoAssistente::permitido(request()))
            <div class="inicio-assistente__rodape"><a href="{{ route('app.assistente.index') }}" data-link class="inicio-assistente__acao">Conversar com a Clara ↗</a></div>
        @endif
    </section>
    <div class="assistente-apresentacao__passos">
        <section><h2>1. Conte seu objetivo</h2><p>Escreva com suas palavras. A Clara ajuda a definir o caminho e pede os dados que faltam.</p></section>
        <section><h2>2. Confira a proposta</h2><p>Veja as fontes e o preço antes de consultar. Para cálculos, confira as premissas e a memória.</p></section>
        <section><h2>3. Você decide</h2><p>Consultas pagas dependem da sua confirmação. Os resultados ficam nas telas do OficialData para você conferir.</p></section>
    </div>
</div>
