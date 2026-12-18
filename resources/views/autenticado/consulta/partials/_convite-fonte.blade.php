{{-- Convite para a fonte que completa a busca de endereço (17/12/2026): a localização chama o
     bureau (endereço com data) e o bureau chama a localização (mais endereços e contatos). Fica no
     topo do card, antes das listas, com botão cheio: no pé ninguém o via. Só pré-marca a consulta;
     o preço aparece na tela antes de confirmar. --}}
@include('autenticado.consulta.partials._endereco-estilo')
<div class="ep-convite" data-convite-fonte="{{ $convite['fonte'] }}">
    <span class="ep-icone ep-icone--acao">@include('autenticado.consulta.partials._endereco-icone', ['nome' => $convite['icone'] ?? 'calendario', 'px' => 18])</span>
    <div class="ep-convite__texto">
        <p class="ep-convite__titulo">{{ $convite['titulo'] }}</p>
        <p class="ep-convite__apoio">{{ $convite['texto'] }}</p>
    </div>
    <a href="{{ $convite['url'] }}" data-link class="ep-acao">@include('autenticado.consulta.partials._endereco-icone', ['nome' => 'lupa', 'px' => 18, 'traco' => '2.2']){{ $convite['rotulo'] }}</a>
</div>
