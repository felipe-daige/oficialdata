<div class="colab mensagens" data-mensagens data-pessoa="{{ $pessoa?->user_id }}" data-aberta="{{ $abrir ? '1' : '0' }}">
    @include('autenticado.colaboracao._estilos')
    <link rel="stylesheet" href="{{ asset('css/mensagens-equipe.css') }}?v={{ filemtime(public_path('css/mensagens-equipe.css')) }}">
    <header class="colab-head"><div><h1>Mensagens</h1><p class="colab-muted">Sua equipe, em uma conversa.</p></div><a class="colab-btn" href="/app/tarefas" data-link>Tarefas da equipe</a></header>
    <div class="msg-layout">
        <aside class="msg-sidebar" aria-label="Conversas da equipe">
            <div class="msg-sidebar-head"><h2>Conversas</h2><label class="sr-only" for="msg-busca">Buscar pessoa ou conversa</label><input id="msg-busca" type="search" placeholder="Buscar na equipe" autocomplete="off"></div>
            <nav data-msg-contatos aria-label="Escolher conversa"><p class="msg-state">Carregando equipe…</p></nav>
            <p class="msg-help">O Geral reúne a equipe. Conversas individuais ficam entre vocês dois.</p>
        </aside>
        <section class="msg-inicio" aria-label="Caixa de entrada da equipe">
            <div class="msg-inicio-topo"><span class="msg-eyebrow">CAIXA DE ENTRADA</span><h2>Conversas pendentes <span data-msg-total class="msg-total">0</span></h2><p class="colab-muted">Veja quem está esperando sua leitura e abra a conversa em um clique.</p></div>
            <div class="msg-inicio-acoes"><div class="msg-tabs" role="group" aria-label="Filtrar conversas"><button type="button" data-msg-filtro="pendentes" aria-pressed="true">Pendentes</button><button type="button" data-msg-filtro="todas" aria-pressed="false">Todas as conversas</button></div><a class="colab-btn" data-msg-pessoa="" href="/app/mensagens?abrir=1">Abrir Geral da equipe <span aria-hidden="true">↗</span></a></div>
            <label class="sr-only" for="msg-inicio-busca">Buscar conversa na caixa de entrada</label><input id="msg-inicio-busca" type="search" placeholder="Buscar pessoa ou conversa" autocomplete="off">
            <p class="msg-error" data-msg-inicio-erro role="alert" hidden></p>
            <nav class="msg-inicio-grid" data-msg-pendentes aria-label="Abrir conversa"><p class="msg-state">Carregando conversas…</p></nav>
            <p class="msg-inicio-nota">Pendentes são conversas com mensagens que você ainda não leu. Para iniciar uma conversa, escolha Todas as conversas.</p>
        </section>
        <section class="msg-conversa" aria-label="Conversa selecionada">
            <header class="msg-header"><button type="button" class="colab-btn msg-voltar" data-msg-voltar aria-label="Voltar às conversas"><span aria-hidden="true">←</span> Conversas</button><div class="msg-avatar" data-msg-avatar aria-hidden="true">G</div><div><h2 data-msg-titulo>{{ $pessoa ? trim($pessoa->user->name.' '.$pessoa->user->sobrenome) : 'Geral da equipe' }}</h2><p class="colab-muted" data-msg-subtitulo>{{ $pessoa ? 'Conversa individual · somente vocês dois' : 'Todos os membros ativos da equipe' }}</p></div><span class="msg-pin" data-msg-geral>Equipe</span><button type="button" class="colab-btn" data-msg-buscar>Achar mensagem</button></header>
            <section class="msg-pesquisa" data-msg-pesquisa hidden aria-label="Buscar no histórico">
                <form data-msg-busca-form><label for="msg-termo">Buscar nesta conversa</label><div class="msg-pesquisa-acoes"><input id="msg-termo" type="search" maxlength="200" autocomplete="off"><button class="colab-btn" type="submit">Buscar</button><button class="colab-btn" type="button" data-msg-fechar-busca>Fechar</button></div></form>
                <p data-msg-busca-status role="status"></p><div data-msg-resultados></div><button type="button" class="colab-btn" data-msg-busca-mais hidden>Mais resultados</button>
            </section>
            <section class="msg-contexto" data-msg-contexto hidden aria-label="Contexto da mensagem"><button type="button" class="colab-btn" data-msg-fechar-contexto>Voltar ao histórico</button><p data-msg-contexto-status role="status"></p><div data-msg-contexto-lista></div></section>
            <div class="msg-historico" data-msg-historico tabindex="0" aria-label="Histórico de mensagens">
                <button type="button" class="colab-btn msg-antigas" data-msg-antigas hidden>Carregar mensagens anteriores</button>
                <div data-msg-lista><p class="msg-state">Carregando mensagens…</p></div>
            </div>
            <p class="msg-error" data-msg-erro role="alert" hidden></p>
            @if($somenteLeitura)
                <p class="msg-help">Seu acesso permite ler as mensagens. O envio está disponível para operadores e gestores.</p>
            @else
                <form class="msg-composer" data-msg-form action="{{ route('app.mensagens.enviar') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="pessoa" value="{{ $pessoa?->user_id }}">
                    <div class="msg-citacao-rascunho" data-msg-citacao hidden><span data-msg-citacao-texto></span><button type="button" class="colab-btn" data-msg-cancelar-citacao>Cancelar resposta</button></div>
                    <label class="sr-only" for="msg-texto">Escrever mensagem</label><textarea id="msg-texto" name="texto" rows="2" maxlength="10000" placeholder="Escreva uma mensagem…" required></textarea>
                    <div class="msg-compose-actions"><div><label class="msg-anexar" for="msg-anexos">Anexar arquivos</label><input id="msg-anexos" type="file" name="anexos[]" multiple accept=".pdf,.jpg,.jpeg,.png,.txt,.csv,.doc,.docx,.xls,.xlsx"><span class="colab-muted">Até 3 arquivos de 10 MB · Enter envia, Shift+Enter quebra linha</span></div><button type="submit" class="colab-btn colab-btn-primary">Enviar <span aria-hidden="true">↗</span></button></div>
                </form>
            @endif
        </section>
    </div>
</div>
