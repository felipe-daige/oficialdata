{{-- Console admin — novidades do produto (o foguete da topbar).

     Rascunho e publicação são botões separados de propósito: escrever o anúncio e soltá-lo para
     a base inteira são decisões diferentes. Despublicar devolve ao rascunho sem apagar o texto —
     é o arrependimento barato para anúncio errado. --}}
@php
    $rascunhos = $novidades->filter(fn ($n) => ! $n->publicada);
    $publicadas = $novidades->filter(fn ($n) => $n->publicada);
@endphp

<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Admin — Novidades</h1>
            <p class="text-xs text-gray-500 mt-0.5">
                O que o foguete da topbar anuncia para toda a base. {{ $publicadas->count() }} publicada(s) e {{ $rascunhos->count() }} em rascunho.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'novidades'])

        @if(session('ok'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">
                {{ session('ok') }}
            </div>
        @endif

        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-red-text)">
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($errors->all() as $erro)
                        <li>{{ $erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
            <div class="xl:col-span-2 space-y-3">
                @forelse($novidades as $n)
                    <div class="bg-white border border-gray-300 border-l-4 rounded overflow-hidden" style="border-left-color: {{ $n->publicada ? $n->tipo_cor : 'var(--ui-text-faint)' }}">
                        <div class="p-4">
                            <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color:{{ $n->tipo_cor }}">{{ $n->tipo_rotulo }}</span>
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color:{{ $n->publicada ? '#047857' : '#64748b' }}">
                                            {{ $n->publicada ? 'Publicada' : 'Rascunho' }}
                                        </span>
                                        @if($n->publicada)
                                            <span class="text-[11px] text-gray-500">em {{ $n->publicado_em->format('d/m/Y H:i') }} · {{ $n->leitores_count }} leitura(s)</span>
                                        @endif
                                    </div>

                                    <p class="text-sm font-semibold text-gray-900 mt-2">{{ $n->titulo }}</p>
                                    <p class="text-xs text-gray-600 mt-1">{{ $n->resumo }}</p>
                                    @if($n->conteudo)
                                        <p class="text-xs text-gray-600 mt-1 whitespace-pre-line">{{ $n->conteudo }}</p>
                                    @endif
                                    @if($n->url)
                                        <p class="text-[11px] text-gray-400 mt-1 break-all">Saiba mais → {{ $n->url }}</p>
                                    @endif
                                    <p class="text-[11px] text-gray-400 mt-2">
                                        Escrita por {{ $n->criadoPor?->name ?? '—' }} em {{ $n->created_at->format('d/m/Y') }}
                                    </p>
                                </div>

                                <div class="shrink-0 flex md:flex-col gap-2">
                                    <form method="POST" action="{{ route('app.admin.novidades.publicar', $n) }}">
                                        @csrf
                                        <button class="w-full px-3 py-2 rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color:{{ $n->publicada ? '#64748b' : '#047857' }}">
                                            {{ $n->publicada ? 'Despublicar' : 'Publicar' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('app.admin.novidades.destroy', $n) }}"
                                          onsubmit="return confirm('Excluir esta novidade? A ação não tem volta.');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="w-full px-3 py-2 rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color:#b91c1c">
                                            Excluir
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <details class="mt-3 border-t border-gray-200 pt-3">
                                <summary class="text-[12px] font-semibold text-gray-600 cursor-pointer">Editar texto</summary>
                                <form method="POST" action="{{ route('app.admin.novidades.update', $n) }}" class="mt-3 space-y-2">
                                    @csrf
                                    @method('PUT')
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                        <label class="sm:col-span-2 block">
                                            <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Título</span>
                                            <input type="text" name="titulo" value="{{ $n->titulo }}" maxlength="150" required
                                                   class="auth-control w-full border border-gray-300 rounded px-3 py-2 text-sm">
                                        </label>
                                        <label class="block">
                                            <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Tipo</span>
                                            <select name="tipo" class="w-full border border-gray-300 rounded px-3 py-2 text-sm">
                                                @foreach($tipos as $chave => $meta)
                                                    <option value="{{ $chave }}" @selected($n->tipo === $chave)>{{ $meta['rotulo'] }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    </div>
                                    <label class="block">
                                        <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Resumo (a linha que o painel mostra)</span>
                                        <input type="text" name="resumo" value="{{ $n->resumo }}" maxlength="255" required
                                               class="auth-control w-full border border-gray-300 rounded px-3 py-2 text-sm">
                                    </label>
                                    <label class="block">
                                        <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Detalhe (opcional)</span>
                                        <textarea name="conteudo" rows="3" maxlength="5000"
                                                  class="w-full border border-gray-300 rounded px-3 py-2 text-sm">{{ $n->conteudo }}</textarea>
                                    </label>
                                    <label class="block">
                                        <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Link "Saiba mais" (opcional)</span>
                                        <input type="text" name="url" value="{{ $n->url }}" maxlength="255" placeholder="/app/consultas"
                                               class="auth-control w-full border border-gray-300 rounded px-3 py-2 text-sm">
                                    </label>
                                    <button class="px-3 py-2 rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color:#1e4fa0">
                                        Salvar alterações
                                    </button>
                                </form>
                            </details>
                        </div>
                    </div>
                @empty
                    <div class="bg-white rounded border border-gray-300 p-8 text-center">
                        <p class="text-sm font-semibold text-gray-900">Nenhuma novidade escrita ainda.</p>
                        <p class="text-xs text-gray-500 mt-1">O foguete da topbar fica sem badge até a primeira publicação.</p>
                    </div>
                @endforelse
            </div>

            <div class="space-y-4">
                <div class="bg-white border border-gray-300 rounded p-4">
                    <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Nova novidade</h2>
                    <p class="text-xs text-gray-500 mt-0.5 mb-3">
                        Publicada, ela aparece no foguete de todo mundo e conta no badge por
                        {{ \App\Models\Novidade::JANELA_BADGE_DIAS }} dias.
                    </p>

                    <form method="POST" action="{{ route('app.admin.novidades.store') }}" class="space-y-2">
                        @csrf
                        <label class="block">
                            <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Título</span>
                            <input type="text" name="titulo" value="{{ old('titulo') }}" maxlength="150" required
                                   class="auth-control w-full border border-gray-300 rounded px-3 py-2 text-sm">
                        </label>
                        <label class="block">
                            <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Tipo</span>
                            <select name="tipo" class="w-full border border-gray-300 rounded px-3 py-2 text-sm">
                                @foreach($tipos as $chave => $meta)
                                    <option value="{{ $chave }}" @selected(old('tipo') === $chave)>{{ $meta['rotulo'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">
                            <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Resumo</span>
                            <input type="text" name="resumo" value="{{ old('resumo') }}" maxlength="255" required
                                   placeholder="Uma linha: o que mudou para quem usa."
                                   class="auth-control w-full border border-gray-300 rounded px-3 py-2 text-sm">
                        </label>
                        <label class="block">
                            <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Detalhe (opcional)</span>
                            <textarea name="conteudo" rows="4" maxlength="5000"
                                      class="w-full border border-gray-300 rounded px-3 py-2 text-sm">{{ old('conteudo') }}</textarea>
                        </label>
                        <label class="block">
                            <span class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Link "Saiba mais" (opcional)</span>
                            <input type="text" name="url" value="{{ old('url') }}" maxlength="255" placeholder="/app/consultas"
                                   class="auth-control w-full border border-gray-300 rounded px-3 py-2 text-sm">
                        </label>
                        <label class="flex items-center gap-2 text-xs text-gray-700">
                            <input type="checkbox" name="publicar_agora" value="1" class="rounded border-gray-300">
                            Publicar agora (sem marcar, fica em rascunho)
                        </label>
                        <button class="w-full px-3 py-2 rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color:#1e4fa0">
                            Salvar
                        </button>
                    </form>
                </div>

                <div class="bg-white border border-gray-300 rounded p-4">
                    <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Como o usuário vê</h2>
                    <ul class="mt-2 space-y-1.5 text-xs text-gray-600 list-disc list-inside">
                        <li>Foguete na topbar, com badge do que a pessoa ainda não leu.</li>
                        <li>Abrir o painel marca tudo como lido — o badge não volta.</li>
                        <li>Novidade publicada ANTES do cadastro não entra no badge de quem acabou de chegar.</li>
                        <li>Rascunho não aparece para ninguém.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
