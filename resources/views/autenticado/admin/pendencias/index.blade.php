@php
    $etapas = \App\Models\AdminPendencia::ETAPAS;
    $tarefas = $abertas->concat($resolvidas);
    $cores = ['aberta' => '#64748b', 'em_desenvolvimento' => '#1e4679', 'em_revisao' => '#b45309', 'resolvida' => '#047857'];
@endphp
<div class="min-h-screen bg-gray-100" id="pendencias-kanban">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Desenvolvimento — Kanban</h1>
            <p class="text-sm text-gray-600 mt-2">Organize melhorias, acompanhe a execução e revise as entregas. Quadro compartilhado entre admins.</p>
        </div>
        @include('autenticado.admin.partials.nav', ['tab' => 'pendencias'])
        @if(session('ok'))
            <p class="bg-white border border-gray-300 rounded p-3 mb-4 text-sm">{{ session('ok') }}</p>
        @endif
        @if($errors->any())
            <div role="alert" class="bg-white border border-red-300 rounded p-3 mb-4 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <details class="bg-white border border-gray-300 rounded mb-4" @if($errors->any()) open @endif>
            <summary class="p-4 cursor-pointer font-semibold text-base text-gray-900">+ Nova tarefa</summary>
            <form method="POST" action="{{ route('app.admin.pendencias.store') }}" class="p-4 pt-0 space-y-3">
                @csrf
                <label class="block text-sm font-semibold">Título
                    <input name="titulo" required maxlength="255" value="{{ old('titulo') }}" placeholder="Ex.: melhorar a importação de documentos" class="mt-1 w-full border border-gray-300 rounded px-3 py-2 text-base">
                </label>
                <label class="block text-sm font-semibold">Contexto e critérios de aceite
                    <textarea name="nota" rows="3" class="mt-1 w-full border border-gray-300 rounded px-3 py-2 text-base" placeholder="O que precisa mudar? Como verificar que está pronto?">{{ old('nota') }}</textarea>
                </label>
                <label class="block text-sm font-semibold">Lembrar em
                    <input type="date" name="lembrar_em" value="{{ old('lembrar_em') }}" class="mt-1 block border border-gray-300 rounded px-3 py-2 text-base">
                </label>
                <button class="px-4 py-3 rounded text-white font-semibold" style="background-color:#1e4679">Adicionar ao backlog</button>
            </form>
        </details>
        <div class="flex flex-wrap items-end gap-4 mb-4">
            <label class="flex-1 min-w-0 text-sm font-semibold">Buscar no quadro
                <input data-search type="search" placeholder="Título ou contexto da tarefa" class="mt-1 block w-full border border-gray-300 rounded px-3 py-3 text-base">
            </label>
            <label class="flex items-center gap-2 py-3 text-sm"><input data-overdue type="checkbox"> Somente vencidas</label>
        </div>
        <p class="text-sm text-gray-600 mb-3">Arraste os cartões entre etapas ou use “Mover para”. Vencidas aparecem primeiro em cada etapa.</p>
        <p data-feedback role="status" aria-live="polite" class="text-sm mb-3"></p>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 items-start">
            @foreach($etapas as $etapa => $label)
                <section data-column="{{ $etapa }}" class="min-w-0 bg-gray-50 border border-gray-300 rounded overflow-hidden">
                    <header class="p-4 border-b border-gray-300 border-t-4" style="border-top-color:{{ $cores[$etapa] }}">
                        <h2 class="text-lg font-semibold text-gray-900">{{ $label }} <span data-count class="text-sm text-gray-600">{{ $tarefas->where('status', $etapa)->count() }}</span></h2>
                    </header>
                    <div data-cards class="p-3 space-y-3" style="min-height:160px">
                        @foreach($tarefas->where('status', $etapa) as $p)
                            <article draggable="true" data-card data-url="{{ route('app.admin.pendencias.update', $p) }}" data-status="{{ $p->status }}" data-overdue="{{ $p->esta_vencida ? '1' : '0' }}" class="bg-white border border-gray-300 rounded p-4 shadow-sm">
                                <p class="text-sm text-gray-500 mb-2">#{{ $p->id }} · {{ $p->criadoPor?->name ?? '—' }}</p>
                                <h3 data-title class="text-base font-semibold text-gray-900 break-words">{{ $p->titulo }}</h3>
                                <p data-note class="text-sm text-gray-600 whitespace-pre-line break-words mt-2">{{ $p->nota }}</p>
                                @if($p->lembrar_em)
                                    <p class="text-sm mt-3" data-date="{{ $p->lembrar_em->format('Y-m-d') }}">
                                        {{ $p->esta_vencida ? 'vencida em' : 'Lembrar em' }} {{ $p->lembrar_em->format('d/m/Y') }}
                                    </p>
                                @endif
                                <label class="block mt-4 text-sm font-semibold">Mover para
                                    <select data-move class="mt-1 w-full border border-gray-300 rounded px-2 py-2 text-sm">
                                        @foreach($etapas as $valor => $nome)
                                            <option value="{{ $valor }}" @selected($p->status === $valor)>{{ $nome }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <details class="mt-3">
                                    <summary class="cursor-pointer text-sm font-semibold text-gray-700 py-2">Editar tarefa</summary>
                                    <form method="POST" action="{{ route('app.admin.pendencias.update', $p) }}" class="space-y-3 mt-2">
                                        @csrf
                                        @method('PATCH')
                                        <label class="block text-sm">Título<input name="titulo" value="{{ $p->titulo }}" required maxlength="255" class="w-full border border-gray-300 rounded p-2 text-base"></label>
                                        <label class="block text-sm">Contexto e critérios de aceite<textarea name="nota" rows="5" maxlength="20000" class="w-full border border-gray-300 rounded p-2 text-base">{{ $p->nota }}</textarea></label>
                                        <label class="block text-sm">Lembrar em<input type="date" name="lembrar_em" value="{{ $p->lembrar_em?->format('Y-m-d') }}" class="w-full border border-gray-300 rounded p-2 text-base"></label>
                                        <button class="px-3 py-2 rounded text-white text-sm" style="background-color:#1e4679">Salvar alterações</button>
                                    </form>
                                    <form method="POST" action="{{ route('app.admin.pendencias.destroy', $p) }}" onsubmit="return confirm('Excluir esta tarefa definitivamente?')" class="mt-3">
                                        @csrf
                                        @method('DELETE')
                                        <button class="text-red-700 text-sm py-2">Excluir tarefa</button>
                                    </form>
                                </details>
                            </article>
                        @endforeach
                        <p data-empty class="text-sm text-gray-500 text-center py-6" hidden>Nenhuma tarefa nesta etapa com os filtros atuais.</p>
                    </div>
                </section>
            @endforeach
        </div>
    </div>
</div>
<script>
(() => {
    const root = document.getElementById('pendencias-kanban');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = '1';
    let dragged = null;
    const feedback = root.querySelector('[data-feedback]');
    const filter = () => {
        const term = root.querySelector('[data-search]').value.toLocaleLowerCase('pt-BR');
        const overdue = root.querySelector('[data-overdue][type=checkbox]').checked;
        root.querySelectorAll('[data-card]').forEach(card => {
            const text = card.querySelector('[data-title]').textContent + ' ' + card.querySelector('[data-note]').textContent;
            card.hidden = !text.toLocaleLowerCase('pt-BR').includes(term) || (overdue && card.dataset.overdue !== '1');
        });
        root.querySelectorAll('[data-column]').forEach(column => {
            const visible = [...column.querySelectorAll('[data-card]')].filter(card => !card.hidden).length;
            column.querySelector('[data-count]').textContent = visible;
            column.querySelector('[data-empty]').hidden = visible !== 0;
        });
    };
    async function move(card, status) {
        if (card.dataset.busy || status === card.dataset.status) return;
        const select = card.querySelector('[data-move]');
        card.dataset.busy = '1';
        card.setAttribute('aria-busy', 'true');
        card.draggable = false;
        select.disabled = true;
        feedback.textContent = 'Salvando etapa…';
        try {
            const response = await fetch(card.dataset.url, {
                method: 'PATCH',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
                body: JSON.stringify({status})
            });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error();
            await response.json();
            card.dataset.status = status;
            select.value = status;
            const date = card.querySelector('[data-date]');
            const today = new Date();
            const localDate = today.getFullYear() + '-' + String(today.getMonth()+1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');
            card.dataset.overdue = date && status !== 'resolvida' && date.dataset.date <= localDate ? '1' : '0';
            if (date) date.textContent = (card.dataset.overdue === '1' ? 'vencida em ' : 'Lembrar em ') + date.dataset.date.split('-').reverse().join('/');
            root.querySelector('[data-column="' + status + '"] [data-cards]').prepend(card);
            feedback.textContent = 'Etapa salva.';
            filter();
        } catch {
            select.value = card.dataset.status;
            feedback.textContent = 'Não foi possível salvar. Verifique a conexão e tente novamente.';
        } finally {
            delete card.dataset.busy;
            card.removeAttribute('aria-busy');
            card.draggable = true;
            select.disabled = false;
        }
    }
    root.querySelector('[data-search]').addEventListener('input', filter);
    root.querySelector('[data-overdue][type=checkbox]').addEventListener('change', filter);
    root.addEventListener('change', event => {
        if (event.target.matches('[data-move]')) move(event.target.closest('[data-card]'), event.target.value);
    });
    root.addEventListener('dragstart', event => {
        const card = event.target.closest('[data-card]');
        if (!card || card.dataset.busy || event.target.closest('form')) { event.preventDefault(); return; }
        dragged = card;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', card.dataset.url);
    });
    root.addEventListener('dragend', () => { dragged = null; });
    root.querySelectorAll('[data-column]').forEach(column => {
        column.addEventListener('dragover', event => { if (dragged) event.preventDefault(); });
        column.addEventListener('drop', event => {
            event.preventDefault();
            if (dragged) move(dragged, column.dataset.column);
            dragged = null;
        });
    });
    filter();
})();
</script>
