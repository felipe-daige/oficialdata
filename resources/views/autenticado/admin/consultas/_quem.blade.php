{{-- Quem fez, e de quem é a conta (21/10/2026): o membro age na conta do dono, e a linha guarda só o dono.
     `ator` nulo = não registrado; `semAutor` diz isso (nulo = não diz nada). --}}
@php($_rota = fn ($id) => route('app.admin.consultas.trilha', array_filter(['aba' => ($aba ?? 'pedidos') === 'pedidos' ? null : $aba, 'user' => $id])))
{{-- O plano da conta (do dono) vai na segunda linha: a linha do dono não cresce. --}}
@php($_plano = ($planos ?? [])[$dono->id] ?? null)
@if($ator !== null)
    <div><a href="{{ $_rota($ator->id) }}" class="font-semibold text-gray-900 hover:underline" title="{{ $ator->email }}">{{ $ator->nome }}</a></div>
    @if($ator->membro)
        <div class="text-sm text-gray-500">membro · conta de <a href="{{ $_rota($dono->id) }}" class="hover:underline" title="{{ $dono->email }}">{{ $dono->nome }}</a> @include('autenticado.admin.consultas._plano', ['plano' => $_plano])</div>
    @else
        <div class="text-sm text-gray-500">dono da conta @include('autenticado.admin.consultas._plano', ['plano' => $_plano])</div>
    @endif
@else
    <div><a href="{{ $_rota($dono->id) }}" class="font-semibold text-gray-900 hover:underline" title="{{ $dono->email }}">{{ $dono->nome }}</a></div>
    @if($semAutor)
        <div class="text-sm text-gray-500">{{ $semAutor }} @include('autenticado.admin.consultas._plano', ['plano' => $_plano])</div>
    @elseif($_plano)
        <div class="text-sm text-gray-500">@include('autenticado.admin.consultas._plano', ['plano' => $_plano])</div>
    @endif
@endif
