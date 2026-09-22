{{-- Ficha do lead da conversa ATUAL — fonte única para `index.blade.php` (full load) e para
     `WhatsappController::mensagens()` (troca de conversa via AJAX). As duas chamadoras já
     garantem `$painelLead` não nulo antes de incluir este parcial; ele não repete o gate. --}}
<x-marketing.painel-lead
    :cliente="$painelLead['cliente']"
    :perfil-declarado="$painelLead['perfilDeclarado']"
    :historico="$painelLead['historico']"
    :modelos="$painelLead['modelos']"
    origem="whatsapp"
    :conversa-id="$conversa->id" />
