{{--
    A janela "Gerar com a minha marca" da tela do pedido (16/12/2026). Com a marca salva: a prévia do topo, o preço (grátis
    no plano) e o botão que gera. Sem marca: o dono salva ali mesmo e volta para cá; colega de equipe pede ao dono.
    `$m` vem de App\Services\Ficha\PdfComMarca::estado(). js/ficha-visor.js abre, gera e mostra o resultado.
--}}
@php
    use App\Support\Ficha\MarcaFicha;
    // O valor nunca se parte na linha.
    $preco = str_replace('R$ ', "R$\u{00A0}", $m['preco']);
@endphp
<dialog class="t-marca" data-marca data-gerar="{{ MarcaFicha::url('/app/pedido/'.$c['codigo'].'/marca') }}" aria-labelledby="t-marca-titulo">
    <form method="dialog" class="t-marca__fechar"><button type="submit" aria-label="Fechar">@include('ficha.partials.icone', ['nome' => 'x'])</button></form>
    <p class="t-marca__rotulo">Relatório com a sua marca</p>
    <h2 id="t-marca-titulo">{{ $m['marca'] ? 'Sua logo no topo, a Ficha conferindo' : 'Coloque a sua marca no relatório' }}</h2>
    @if ($m['marca'])
        <div class="t-marca__previa" aria-label="Prévia do topo do relatório">
            @if ($m['marca']['logo'])
                <img src="{{ MarcaFicha::url('/app/plano/marca/logo') }}?v={{ $m['marca']['versao'] }}" alt="{{ $m['marca']['nome'] }}">
            @else
                <strong>{{ $m['marca']['nome'] }}</strong>
            @endif
            <span><small>Conferido pela</small> Ficha do Imóvel</span>
        </div>
        <p class="t-marca__fim">No fim do PDF: "Preparado para você por {{ $m['marca']['nome'] }}.@if ($m['marca']['contato']) {{ $m['marca']['contato'] }}@endif"</p>
        <p class="t-marca__preco">@if ($m['gratis'])<strong>Sem custo</strong> {{ $m['pronto'] ? 'para gerar de novo.' : 'neste pedido.' }}@else<strong>{{ $preco }}</strong>, pago com o saldo da conta, uma vez por pedido. No plano, sai sem custo.@endif</p>
        <div class="t-marca__acoes" data-marca-acoes>
            @if ($m['pronto'])
                <a class="a-btn" href="{{ $m['pronto'] }}" target="_blank" rel="noopener">Abrir o PDF com a minha marca</a>
                <a class="a-btn a-btn--linha" href="{{ $m['pronto'] }}?baixar=1">Baixar</a>
            @else
                <button type="button" class="a-btn" data-marca-gerar>Gerar o PDF com a minha marca</button>
            @endif
        </div>
        <p class="t-marca__aviso" data-marca-aviso role="status"></p>
        @if ($m['dono'])<a class="t-marca__trocar" href="{{ MarcaFicha::url('/app/perfil#marca') }}">Trocar a logo ou o contato</a>@endif
    @elseif ($m['dono'])
        <p class="t-marca__texto">A logo vai no topo de cada página e o seu contato no fim. Fica salva para os próximos pedidos.
            @if ($m['gratis']) No seu plano, sai sem custo.@else Cada PDF com a sua marca custa {{ $preco }}, pago com o saldo da conta. No plano, sai sem custo.@endif</p>
        <form class="t-marca__form" method="POST" action="{{ MarcaFicha::url('/app/plano/marca') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="pedido" value="{{ $c['codigo'] }}">
            <label class="a-campo">Nome da empresa<input type="text" name="nome" maxlength="80" value="{{ old('nome') }}" placeholder="Como aparece para o seu cliente" required></label>
            <label class="a-campo"><span>Contato <small>(opcional)</small></span><input type="text" name="contato" maxlength="120" placeholder="CRECI 1234-J · (67) 99999-0000" value="{{ old('contato') }}"></label>
            <label class="a-campo"><span>Logo <small>(PNG, JPG ou WebP, até 4 MB)</small></span><input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>
            @error('logo')<p class="a-erro" role="alert">{{ $message }}</p>@enderror
            @error('nome')<p class="a-erro" role="alert">{{ $message }}</p>@enderror
            <button class="a-btn" type="submit">Salvar a marca</button>
        </form>
    @else
        <p class="t-marca__texto">Quem salva a marca é o dono da conta, em Plano e crédito. Depois disso, o botão gera o PDF aqui.</p>
    @endif
</dialog>
