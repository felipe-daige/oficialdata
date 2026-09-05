@if(session()->has('impersonator_id'))
<div style="background-color:var(--ui-tint-amber-bg);border-bottom:1px solid var(--ui-tint-amber-border)" class="px-4 py-2 text-[13px] text-amber-900 flex items-center justify-between">
    <span>Você está vendo como <strong>{{ auth()->user()->name }}</strong> (modo leitura).</span>
    <form method="POST" action="{{ route('app.admin.impersonar.sair') }}">
        @csrf
        <button class="underline font-semibold">Voltar ao admin</button>
    </form>
</div>
@endif
