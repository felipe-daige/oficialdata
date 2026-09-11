@if(session()->has('impersonator_id'))
<div style="background-color:var(--ui-tint-amber-bg);border-bottom:1px solid var(--ui-tint-amber-border)" class="px-4 py-2 text-sm text-amber-900 flex flex-wrap items-center justify-between gap-3">
    <span class="min-w-0 [overflow-wrap:anywhere]">Você está vendo como <strong>{{ auth()->user()->name }}</strong> (modo leitura).</span>
    <form method="POST" action="{{ route('app.admin.impersonar.sair') }}">
        @csrf
        <button class="min-h-[44px] underline font-semibold">Voltar ao admin</button>
    </form>
</div>
@endif
