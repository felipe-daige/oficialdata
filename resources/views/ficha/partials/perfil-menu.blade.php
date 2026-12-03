<a class="a-perfil-link" href="{{ \App\Support\Ficha\MarcaFicha::url('/conta/perfil') }}"
   @if ($aba === 'perfil') aria-current="page" @endif>
    <span class="a-avatar" aria-hidden="true">{{ $m['iniciais'] }}</span>
    <span class="a-perfil-link__texto">
        <span class="a-sr">Meu perfil, </span><strong>{{ $m['nome'] }}</strong>
        <small>{{ $m['plano'] ? 'Plano '.$m['plano'] : 'Sem assinatura' }}</small>
    </span>
</a>
