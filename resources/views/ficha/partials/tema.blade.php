{{-- Alterna claro e escuro. Mostra o ícone do tema para onde vai; o clique é tratado no layout. Sem JavaScript fica escondido. --}}
<button class="fi-tema" type="button" data-tema hidden>@include('ficha.partials.icone', ['nome' => 'lua', 'classe' => 'fi-tema__lua'])@include('ficha.partials.icone', ['nome' => 'sol', 'classe' => 'fi-tema__sol'])<span>Tema</span></button>
