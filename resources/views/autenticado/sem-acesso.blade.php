@php
    /** @var \App\Support\AccountContext|null $accountContext */
    $__conta = isset($accountContext) ? $accountContext->account() : null;
    $__dono = isset($accountContext) ? $accountContext->owner() : null;
    $__ator = $actorUser ?? auth()->user();
@endphp

<div class="min-h-screen bg-gray-100 pb-24">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
            <div class="px-6 py-6 text-white" style="background-color:#0b1f3a">
                <p class="text-xs font-bold uppercase tracking-wider" style="color:rgba(255,255,255,0.65)">Acesso da equipe</p>
                <h1 class="text-2xl font-bold mt-1">Nenhum módulo liberado ainda</h1>
                <p class="text-sm mt-2" style="color:rgba(255,255,255,0.8)">
                    Seu login está ativo em {{ $__conta?->nome ?? 'a conta' }}, mas ainda não há nenhum módulo
                    liberado para você. Quem administra a conta define isso em Equipe e acessos.
                </p>
            </div>

            <div class="p-6 space-y-5">
                <div class="border-l-4 p-4" style="border-left-color:var(--ui-tint-amber-text);background-color:var(--ui-tint-amber-bg)">
                    <p class="text-sm font-semibold" style="color:var(--ui-tint-amber-text)">O que fazer agora</p>
                    <p class="text-sm mt-1" style="color:var(--ui-tint-amber-text)">
                        Peça a liberação para quem administra a conta. Assim que um módulo for marcado,
                        ele aparece no menu lateral automaticamente — não é preciso criar outro login.
                    </p>
                </div>

                @if($__dono)
                    <div class="border border-gray-200 rounded p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400 mb-2">Responsável pela conta</p>
                        <p class="text-sm font-semibold text-gray-900">{{ trim($__dono->name.' '.($__dono->sobrenome ?? '')) }}</p>
                        <a href="mailto:{{ $__dono->email }}" class="text-sm text-blue-700 underline">{{ $__dono->email }}</a>
                    </div>
                @endif

                <div class="flex flex-wrap gap-3">
                    <a href="/app/perfil" data-link class="rounded px-4 py-2.5 text-sm font-bold text-white" style="background-color:#0b1f3a">Minha conta</a>
                    <a href="/app/suporte" data-link class="rounded px-4 py-2.5 text-sm font-bold border border-gray-300 text-gray-700">Falar com o suporte</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="rounded px-4 py-2.5 text-sm font-bold border border-gray-300 text-gray-700">Sair</button>
                    </form>
                </div>

                @if($__ator)
                    <p class="text-[11px] text-gray-400">Conectado como {{ $__ator->email }}.</p>
                @endif
            </div>
        </div>
    </div>
</div>
