@props(['chave'])
@php
    $path = match ($chave) {
        'mensageria', 'whatsapp' => 'M21 11.5a8.5 8.5 0 0 1-12.6 7.4L3 21l1.8-5.4A8.5 8.5 0 1 1 21 11.5ZM8 9h8M8 13h5',
        'usuarios', 'pessoas', 'marketing', 'clientes' => 'M12 8a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM3 21v-3a6 6 0 0 1 12 0v3m2-16a3 3 0 0 1 0 6m2 4a5 5 0 0 1 2 4v2',
        'funil' => 'M3 4h18l-7 8v6l-4 3v-9Z',
        'novidades' => 'm4 13 12-5v11L4 14V8l12-5v5m0 1h2a3 3 0 0 1 0 6h-2M6 15l2 6h3l-2-5',
        'fontes', 'sistema-overview' => 'M4 4h6v6H4ZM14 4h6v6h-6ZM4 14h6v6H4ZM14 14h6v6h-6Z',
        'provedores', 'planos', 'acordos', 'parametros', 'fila-credito' => 'M3 7h18v14H3ZM3 7V4h14v3M16 12h5v5h-5Z',
        'tempos-fontes', 'pendencias', 'fila-trabalho' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM12 7v5l3 2',
        'armazenamento', 'bases-locais' => 'M3 6c0-4 18-4 18 0s-18 4-18 0Zm0 0v12c0 4 18 4 18 0V6M3 12c0 4 18 4 18 0',
        'mapas' => 'M20 10c0 6-8 11-8 11S4 16 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
        'bloqueios-cartorio', 'remocoes-lgpd' => 'M5 10h14v11H5ZM8 10V7a4 4 0 0 1 8 0v3m-4 5v2',
        default => 'M6 3h9l4 4v14H5V3Zm8 0v5h5M8 12h8M8 16h5',
    };
@endphp
<svg width="20" height="20" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}" /></svg>
