        @php
            $prefillMatricula = array_filter([
                'documento' => \App\Support\Documento::normalizar((string) ($bem['documento'] ?? $pedido->documento ?? '')),
                'imovel_matricula' => $matriculaBem,
                'imovel_uf' => $bem['uf'] ?? null,
                'imovel_municipio' => $bem['municipio'] ?? null,
                'imovel_cartorio' => preg_match('/^\s*0*(\d+)\s*º/u', $cartorioBem, $numCartorio) === 1 ? $numCartorio[1] : null,
            ], fn ($v) => $v !== null && $v !== '');
            $urlVisualizacao = url('/app/consultas').'?'.http_build_query(['fonte' => 'registradores_matricula'] + $prefillMatricula);
            $urlInteiroTeor = url('/app/consultas').'?'.http_build_query(['fonte' => 'registradores_certidao'] + $prefillMatricula);
        @endphp
<a href="{{ $urlVisualizacao }}">Visualização</a> ·
<a href="{{ $urlInteiroTeor }}">Certidão</a>
