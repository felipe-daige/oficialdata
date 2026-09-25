{{-- Thread de uma conversa que AINDA NÃO EXISTE — a abordagem vinda do painel de marketing.

     Nada aqui está no banco: a conversa nasce no submit, com o jid que a Evolution devolver.
     Por isso o formulário aponta para `iniciar-lead` e não para `enviar`. --}}
@php
    $leadNome = trim($rascunho['lead']->name.' '.$rascunho['lead']->sobrenome) ?: 'Sem nome';
    $leadTelefone = \App\Support\TelefoneBr::formatar($rascunho['lead']->telefone);
@endphp
<div class="flex flex-col h-full min-h-0">
    <div class="px-4 py-3 border-b border-gray-200 flex items-center gap-3">
        {{-- Mesma volta da thread real: no mobile o rascunho ocupa a tela e esconde a lista. --}}
        <button type="button" data-wa-voltar="lista" title="Voltar às conversas"
                class="lg:hidden shrink-0 text-sm font-semibold px-2 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50">
            &larr;
        </button>
        <div class="min-w-0">
            <p class="font-bold text-gray-900 truncate">{{ $leadNome }}</p>
            <p class="text-sm text-gray-500">{{ $leadTelefone }} · primeira mensagem</p>
        </div>
        <span class="ml-auto shrink-0 px-2 py-0.5 rounded text-sm font-bold uppercase text-white"
              style="background-color:#b45309">nunca conversado</span>
    </div>

    <div class="flex-1 min-h-0 overflow-y-auto p-4 flex items-center justify-center">
        <p class="text-sm text-gray-500 text-center max-w-sm">
            Ninguém falou com {{ $rascunho['lead']->name ?: 'esta pessoa' }} por aqui ainda.
            A conversa começa quando você enviar a mensagem abaixo — dá para editar antes.
        </p>
    </div>

    {{-- 🔴 `id` para o `whatsapp.js` travar o botão no submit. O envio leva ~1,4s (chamada à
         Evolution antes do redirect), e um formulário HTML puro não dá sinal nenhum nesse tempo:
         em 2026-09-24 o lead 582 recebeu a mesma boas-vindas duas vezes porque quem clicou achou
         que não tinha ido. A trava é conforto — quem garante o não-duplicado é a guarda de estado
         em `IniciarConversaService::conversaJaExiste()`, no servidor. --}}
    <form method="POST" id="wa-form-rascunho"
          action="{{ route('app.whatsapp.iniciar-lead', ['lead' => $rascunho['lead']->id]) }}"
          class="border-t border-gray-200 p-3">
        @csrf
        @error('corpo')
            <p class="mb-2 text-sm font-semibold" style="color:#b91c1c">{{ $message }}</p>
        @enderror
        <textarea name="corpo" rows="4" required
                  class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded focus:border-gray-800 focus:ring-0 focus:outline-none"
                  placeholder="Escreva a primeira mensagem">{{ old('corpo', $rascunho['texto']) }}</textarea>
        <div class="mt-2 flex items-center justify-between gap-3">
            <span class="text-sm text-gray-500">Sai pelo número da OficialData.</span>
            <button type="submit"
                    class="admin-action inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-md text-sm font-semibold text-white hover:opacity-90"
                    style="background-color:#15803d">Enviar e abrir conversa</button>
        </div>
    </form>
</div>
