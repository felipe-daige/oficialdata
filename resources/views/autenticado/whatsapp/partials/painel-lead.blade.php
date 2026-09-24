{{-- Ficha do lead da conversa ATUAL — fonte única para `index.blade.php` (full load) e para
     `WhatsappController::mensagens()` (troca de conversa via AJAX). As duas chamadoras já
     garantem `$painelLead` não nulo antes de incluir este parcial; ele não repete o gate. --}}
{{-- Volta para a conversa: no mobile a ficha é painel inteiro e esconde a thread, então sem este
     botão não há saída. Em `lg+` a thread está do lado e ele seria ruído. --}}
<button type="button" data-wa-voltar="thread"
        class="lg:hidden mb-3 inline-flex items-center gap-1.5 text-sm font-semibold px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
    &larr; Conversa
</button>

<x-marketing.painel-lead
    :cliente="$painelLead['cliente']"
    :perfil-declarado="$painelLead['perfilDeclarado']"
    :historico="$painelLead['historico']"
    :modelos="$painelLead['modelos']"
    origem="whatsapp"
    :conversa-id="$conversa->id" />
