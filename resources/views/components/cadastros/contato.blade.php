@props(['registro'])
<div>
    @if($registro->telefone || $registro->email)
        @if($registro->telefone)<div class="text-base text-gray-900">{{ $registro->telefone }}</div>@endif
        @if($registro->email)<div class="text-sm text-gray-600 break-all">{{ $registro->email }}</div>@endif
    @else
        <span class="text-sm text-gray-500">Não informado</span>
    @endif
</div>
