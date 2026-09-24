{{-- Avisos de sucesso e de erro do painel de marketing.

     Uma peça só: a marcação estava copiada na lista e na ficha, e faltava no funil — três cópias
     do mesmo bloco divergem na primeira vez que alguém mexe numa delas. Os tokens `--ui-tint-*`
     são os do design system; não trocar por classe Tailwind de cor (v4 compila para `oklch()` e
     não renderiza em todo browser). --}}
@if(session('status'))
    <div class="mb-4 rounded border p-3 text-sm" role="status"
         style="border-color:var(--ui-tint-green-border); background-color:var(--ui-tint-green-bg); color:var(--ui-tint-green-text)">
        {{ session('status') }}
    </div>
@endif

@if(session('aviso'))
    <div class="mb-4 rounded border p-3 text-sm" role="status"
         style="border-color:var(--ui-tint-amber-border); background-color:var(--ui-tint-amber-bg); color:var(--ui-tint-amber-text)">
        {{ session('aviso') }}
    </div>
@endif

@if($errors->any())
    <div class="mb-4 rounded border p-3 text-sm" role="alert"
         style="border-color:var(--ui-tint-red-border); background-color:var(--ui-tint-red-bg); color:var(--ui-tint-red-text)">
        <p class="font-semibold">O contato não foi registrado.</p>
        <ul class="mt-1 list-disc pl-5 space-y-0.5">
            @foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach
        </ul>
    </div>
@endif
