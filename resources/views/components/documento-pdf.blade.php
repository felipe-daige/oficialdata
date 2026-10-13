@props(['valor' => null])

<span {{ $attributes->class(['pdf-documento']) }}>{{ \App\Support\Documento::formatar($valor === null ? null : (string) $valor) ?: '—' }}</span>
