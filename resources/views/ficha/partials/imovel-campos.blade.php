{{--
    Os quatro campos do imóvel, com o nome do formulário em `$prefixo` (`imovel` no Posso comprar?,
    `fiador[imovel]` no Posso alugar?). `$aovivo` liga o espelho da matrícula de exemplo (data-doc).
    `$semUf`: o estado vem de outro lugar (o mapa do kit da escritura).
--}}
@php($aovivo = $aovivo ?? false)
@php($semUf = $semUf ?? false)
<label class="a-campo">Número da matrícula<input name="{{ $prefixo }}[matricula]" data-mascara="matricula" inputmode="numeric" @if ($aovivo) data-doc="mat" @endif required></label>
<label class="a-campo">Número do cartório<input name="{{ $prefixo }}[cartorio]" data-mascara="cartorio" inputmode="numeric" placeholder="Ex.: 2" @if ($aovivo) data-doc="cart" @endif required></label>
<label class="a-campo">Cidade do cartório<input name="{{ $prefixo }}[municipio]" @if ($aovivo) data-doc="cid" @endif required></label>
@unless ($semUf)<label class="a-campo">Estado<select name="{{ $prefixo }}[uf]" @if ($aovivo) data-doc="uf" @endif required><option value="">Escolha</option>@foreach ($ufs as $uf)<option @selected($uf === ($ufInicial ?? ''))>{{ $uf }}</option>@endforeach</select></label>@endunless
