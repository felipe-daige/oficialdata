{{-- Uma linha normalizada pode chegar como "Nome: X · Matrícula: Y · Área: Z". Em parágrafo,
     isso vira caça-palavras no desktop e uma linha interminável no celular. Esta leitura é
     deliberadamente genérica: beneficia todas as fontes sem ensinar a view sobre cada endpoint. --}}
@php
    $textoRegistro = trim((string) $linha);
    $varianteRegistro = $varianteRegistro ?? 'padrao';
    $ehResultadoEncontrado = $varianteRegistro === 'resultado';
    $segmentosRegistro = preg_split('/\s+[·;]\s+/u', $textoRegistro) ?: [$textoRegistro];
    $camposRegistro = [];
    $resumosRegistro = [];

    foreach ($segmentosRegistro as $segmentoRegistro) {
        $segmentoRegistro = trim($segmentoRegistro);
        if (preg_match('/^([^:]{1,60}):\s*(.+)$/u', $segmentoRegistro, $partesRegistro)) {
            $camposRegistro[] = [
                'rotulo' => trim($partesRegistro[1]),
                'valor' => trim($partesRegistro[2]),
            ];
        } elseif ($segmentoRegistro !== '') {
            $resumosRegistro[] = $segmentoRegistro;
        }
    }

    // Uma única ocorrência de dois-pontos pode ser uma frase ou URL. A grade só entra quando a
    // linha realmente tem estrutura tabular; as demais continuam como texto corrido legível.
    $registroTemEstrutura = count($camposRegistro) >= 2;
    $campoPrincipal = $registroTemEstrutura && $ehResultadoEncontrado
        ? array_shift($camposRegistro)
        : null;

    if ($ehResultadoEncontrado) {
        // Valores técnicos longos (UUID, URLs, descrições extensas) fecham o registro em largura
        // total. Os dados curtos e mais fáceis de comparar ficam primeiro na varredura visual.
        $camposCurtos = array_values(array_filter(
            $camposRegistro,
            fn (array $campo): bool => mb_strlen($campo['valor']) <= 30,
        ));
        $camposLongos = array_values(array_filter(
            $camposRegistro,
            fn (array $campo): bool => mb_strlen($campo['valor']) > 30,
        ));
        $camposRegistro = array_merge($camposCurtos, $camposLongos);
    }
@endphp

@if($registroTemEstrutura)
    <li @class([
            'min-w-0',
            'py-3' => $ehResultadoEncontrado,
            'rounded border border-gray-200 bg-white px-3 py-3' => ! $ehResultadoEncontrado,
        ])
        @if($ehResultadoEncontrado)
            data-registro-resultado
            data-registro-layout="minimalista"
        @endif>
        @if($resumosRegistro !== [])
            <p class="mb-1 text-sm leading-relaxed text-gray-600">
                {{ implode(' · ', $resumosRegistro) }}
            </p>
        @endif

        @if($campoPrincipal)
            <div class="min-w-0">
                {{-- O primeiro campo funciona como título do registro. Seu rótulo permanece para
                     leitores de tela, mas não compete visualmente com o conteúdo principal. --}}
                <h4 data-registro-principal data-registro-titulo class="break-words text-sm font-semibold leading-snug text-gray-800 select-text">
                    <span class="sr-only">{{ $campoPrincipal['rotulo'] }}: </span>
                    {{ $campoPrincipal['valor'] }}
                </h4>
            </div>
        @endif

        <dl @class([
            'mt-2.5 grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2' => $ehResultadoEncontrado,
            'grid grid-cols-1 gap-x-5 gap-y-3 sm:grid-cols-2 xl:grid-cols-3' => ! $ehResultadoEncontrado,
        ]) @if($ehResultadoEncontrado) data-registro-metadados @endif>
            @foreach($camposRegistro as $campoRegistro)
                @php
                    $campoLongo = $ehResultadoEncontrado && mb_strlen($campoRegistro['valor']) > 30;
                    $campoLarguraTotal = $ehResultadoEncontrado
                        && ($campoLongo || count($camposRegistro) === 1);
                    $campoTecnico = $ehResultadoEncontrado && preg_match(
                        '/^(parcela|processo|matrícula|registro|cns|cnpj|cpf|chassi|placa|nire|nº)/iu',
                        $campoRegistro['rotulo'],
                    );
                @endphp
                {{-- No celular, cada informação ocupa sua própria linha. As duas colunas só entram
                     em telas maiores, onde há largura para comparar dados sem quebrar o valor. --}}
                <div @class([
                    'min-w-0',
                    'sm:col-span-2' => $campoLarguraTotal,
                ]) @if($campoLongo) data-registro-campo-longo @endif>
                    {{-- Rótulo em 14px nas duas variantes: o piso de legibilidade do design
                         system não muda com o resultado. A diferença entre elas vive no VALOR
                         (`dd`), que ganha peso e cor quando o registro foi encontrado. --}}
                    <dt class="text-sm font-medium leading-snug text-gray-600">
                        {{ $campoRegistro['rotulo'] }}
                    </dt>
                    <dd @class([
                        'min-w-0 break-words text-sm select-text',
                        'mt-0.5 font-medium leading-relaxed text-gray-800' => $ehResultadoEncontrado,
                        'font-mono text-sm tabular-nums' => $campoTecnico,
                        'mt-0.5 font-medium leading-relaxed text-gray-900' => ! $ehResultadoEncontrado,
                    ])>
                        {{ $campoRegistro['valor'] }}
                    </dd>
                </div>
            @endforeach
        </dl>
        @include('autenticado.consulta.partials._registro-acoes', ['acoesRegistro' => $acoesRegistro ?? []])
    </li>
@else
    <li @class([
            'text-sm leading-relaxed text-gray-700',
            'py-3' => $ehResultadoEncontrado,
            'flex gap-2' => ! $ehResultadoEncontrado,
        ])
        @if($ehResultadoEncontrado)
            data-registro-resultado
            data-registro-layout="minimalista"
        @endif>
        @if(! $ehResultadoEncontrado)
            <span class="text-gray-500 select-none" aria-hidden="true">▪</span>
        @endif
        <span class="break-words select-text">{{ $textoRegistro }}</span>
        @include('autenticado.consulta.partials._registro-acoes', ['acoesRegistro' => $acoesRegistro ?? []])
    </li>
@endif
