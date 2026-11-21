<details class="ac-usage-breakdown">
<summary>Detalhar uso</summary>
<div>
@foreach(['consultas' => 'Consultas por origem', 'verificacoes' => 'Monitoramento executado', 'criados' => 'Itens criados ou pedidos'] as $grupo => $titulo)
<details>
<summary>{{ $titulo }} · {{ array_sum($uso[$grupo]) }}</summary>
<dl>
@foreach($uso[$grupo] as $rotulo => $quantidade)
<div><dt>{{ $rotulo }}</dt><dd>{{ $quantidade }}</dd></div>
@endforeach
</dl>
</details>
@endforeach
</div>
</details>
