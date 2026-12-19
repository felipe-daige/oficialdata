@php
    use App\Support\Ficha\MarcaFicha;
    $valorMarca = static function ($campo) use ($marca, $noPerfil) {
        $salvo = $marca[$campo] ?? '';
        $valor = ! $noPerfil || old('origem') === 'perfil' ? old($campo, $salvo) : $salvo;

        return is_string($valor) ? $valor : '';
    };
@endphp
<section class="a-sua-marca" id="marca" aria-labelledby="a-marca-titulo">
    <div class="a-sua-marca__topo">
        <span class="a-saldo-cartao__icone">@include('ficha.partials.icone', ['nome' => 'predio'])</span>
        <div>
            <h2 id="a-marca-titulo">Sua marca no PDF</h2>
            <p class="a-fina">A logo aparece no topo dos relatórios e das consultas de pessoas. O contato vai no rodapé. Documentos oficiais ficam sem marca.</p>
        </div>
    </div>
    {{-- Liberada para todos desde 16/12/2026: no plano o PDF com a marca sai sem custo; sem plano, cada um é pago com o saldo. --}}
    @if ($marcaLiberada)
        <p class="a-fina">No seu plano, o PDF com a sua marca sai sem custo: nos resultados, use "Gerar com a minha marca".</p>
    @else
        <p class="a-sua-marca__fora">@include('ficha.partials.icone', ['nome' => 'cadeado'])Sem plano, cada PDF com a sua marca custa {{ str_replace('R$ ', "R$\u{00A0}", \App\Support\Ficha\AreaFicha::brl(\App\Services\Ficha\PdfComMarca::preco())) }}, pago com o saldo da conta. No plano, sai sem custo.</p>
    @endif
    @if ($noPerfil && session('statusMarca'))<p class="a-aviso" role="status">{{ session('statusMarca') }}</p>@endif
    <div class="a-marca-grade">
        <div class="a-marca-papel">
            <p class="a-rotulo">Prévia do PDF</p>
            <div class="a-sua-marca__previa" aria-label="Prévia do topo do relatório">
                <div class="a-sua-marca__esq">
                    @if ($marca && $marca['logo'])
                        <img src="{{ MarcaFicha::url('/app/plano/marca/logo') }}?v={{ $marca['versao'] }}" alt="{{ $marca['nome'] }}">
                    @elseif ($marca)
                        <strong>{{ $marca['nome'] }}</strong>
                    @else
                        <span class="a-sua-marca__vaga">Sua logo aqui</span>
                    @endif
                </div>
                <div class="a-sua-marca__dir"><small>Conferido pela</small> <b>Ficha do Imóvel</b><span>Matrícula 12.345</span></div>
            </div>
            @if ($marca)
                <p class="a-sua-marca__fim">Preparado para você por {{ $marca['nome'] }}.@if ($marca['contato']) {{ $marca['contato'] }}@endif</p>
            @endif
        </div>
        <div>
            @if ($dono)
                <p class="a-fina">Só o dono da conta muda a marca.</p>
            @else
                <form class="a-sua-marca__form" method="POST" action="{{ MarcaFicha::url('/app/plano/marca') }}" enctype="multipart/form-data">
                    @csrf
                    @if ($noPerfil)<input type="hidden" name="origem" value="perfil">@endif

                    <label class="a-campo">Nome da imobiliária<input type="text" name="nome" maxlength="80" value="{{ $valorMarca('nome') }}" required></label>
                    <label class="a-campo"><span>Contato <small>(opcional)</small></span><input type="text" name="contato" maxlength="120" placeholder="CRECI 1234-J · (67) 99999-0000" value="{{ $valorMarca('contato') }}"></label>
                    <label class="a-campo"><span>Logo <small>(PNG, JPG ou WebP, até 4 MB)</small></span><input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>
                    @error('logo', $noPerfil ? 'marca' : 'default')<p class="a-erro" role="alert">{{ $message }}</p>@enderror
                    @error('nome', $noPerfil ? 'marca' : 'default')<p class="a-erro" role="alert">{{ $message }}</p>@enderror
                    @error('contato', $noPerfil ? 'marca' : 'default')<p class="a-erro" role="alert">{{ $message }}</p>@enderror
                    <button class="a-btn" type="submit">Salvar a marca</button>
                </form>
                @if ($marca)
                    <form method="POST" action="{{ MarcaFicha::url('/app/plano/marca/remover') }}">@csrf
                    @if ($noPerfil)<input type="hidden" name="origem" value="perfil">@endif
                    <button class="a-link" type="submit">Tirar a marca dos próximos relatórios</button></form>
                @endif
            @endif
        </div>
    </div>
</section>
