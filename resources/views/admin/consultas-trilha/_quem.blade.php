{{-- Quem fez, e de quem é a conta (21/10/2026): o membro age na conta do dono, e a linha guarda só o dono.
     `ator` nulo = não registrado; `semAutor` diz isso (nulo = não diz nada). --}}
@php($_rota = fn ($id) => route('app.admin.consultas', ['gaveta' => 'trilha'] + array_filter(['aba' => ($aba ?? 'pedidos') === 'pedidos' ? null : $aba, 'user' => $id])))
{{-- O plano da conta (do dono) vai na segunda linha: a linha do dono não cresce. --}}
@php($_plano = ($planos ?? [])[$dono->id] ?? null)
@if($ator !== null)
    <div><a href="{{ $_rota($ator->id) }}" class="font-semibold adm-tinta hover:underline" title="{{ $ator->email }}">{{ $ator->nome }}</a></div>
    @if($ator->membro)
        <div class="text-sm adm-secundario">membro · conta de <a href="{{ $_rota($dono->id) }}" class="hover:underline" title="{{ $dono->email }}">{{ $dono->nome }}</a> @include('admin.consultas-trilha._plano', ['plano' => $_plano])</div>
    @else
        <div class="text-sm adm-secundario">dono da conta @include('admin.consultas-trilha._plano', ['plano' => $_plano])</div>
    @endif
@else
    <div><a href="{{ $_rota($dono->id) }}" class="font-semibold adm-tinta hover:underline" title="{{ $dono->email }}">{{ $dono->nome }}</a></div>
    @if($semAutor)
        <div class="text-sm adm-secundario">{{ $semAutor }} @include('admin.consultas-trilha._plano', ['plano' => $_plano])</div>
    @elseif($_plano)
        <div class="text-sm adm-secundario">@include('admin.consultas-trilha._plano', ['plano' => $_plano])</div>
    @endif
@endif
