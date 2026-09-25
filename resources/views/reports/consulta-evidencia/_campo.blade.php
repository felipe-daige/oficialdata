<div class="evidencia-legenda">{{ $item['rotulo'] }}</div>
<div class="evidencia-valor {{ !empty($item['mono']) ? 'mono' : '' }}">{{ $item['valor'] }}</div>
@if(trim((string) ($item['nota'] ?? '')) !== '')
    <div class="evidencia-nota">{{ $item['nota'] }}</div>
@endif
