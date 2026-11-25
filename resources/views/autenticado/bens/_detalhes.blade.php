{{-- A ficha que a FONTE trouxe sobre um bem, em três pesos — não numa grade plana de 12 células
     iguais (docs/produtos/busca-de-bens/estado-atual.md §6.13).

     🔴 Grade plana é grade não lida. Numa participação societária o capital social decide o
     tamanho da penhora da cota, a situação cadastral decide se a cota vale alguma coisa e a data
     de entrada é o que se compara com a data da dívida (art. 792 CPC) — e os três saíam em
     cinza-400, do mesmo tamanho de "MEI: Não". Os pesos vêm prontos de `App\Support\DetalhesBem`
     (`tipo`, `destaque`, `largura`): quem desenha não repete a decisão, e o cabeçalho do grupo e a
     linha usam este MESMO parcial — dois markups divergiriam no primeiro campo novo.

     Espera:
       $itens     — list de App\Support\DetalhesBem
       $nomeAlvo  — (opcional) nome do dono do dossiê, para marcar o próprio alvo no quadro --}}
@php
    $itens = $itens ?? [];
    $nomeAlvo = trim((string) ($nomeAlvo ?? ''));

    $selos = array_values(array_filter($itens, fn ($i) => $i['tipo'] === 'selo'));
    $destaques = array_values(array_filter($itens, fn ($i) => $i['destaque'] && $i['tipo'] !== 'selo'));
    $resto = array_values(array_filter(
        $itens,
        fn ($i) => $i['tipo'] !== 'selo' && ! $i['destaque'],
    ));

    // ⚠️ Campo largo (endereço, CNAE, quadro societário) sai da grade e vira bloco embaixo dela,
    // em vez de "ocupar 3 colunas": `sm:col-span-3` não existe no CSS servido, e classe inédita
    // numa blade só nasce depois de `npm run build` ([[project-tailwind-classe-nova-exige-build]]).
    // O resultado é o mesmo — e não depende de rebuild para não quebrar em produção.
    $grade = array_values(array_filter($resto, fn ($i) => $i['largura'] !== 'full'));
    $largos = array_values(array_filter($resto, fn ($i) => $i['largura'] === 'full'));

    // Mono só onde o alinhamento significa alguma coisa: dinheiro, data e contagem se comparam
    // entre linhas, texto não.
    $mono = fn ($i) => in_array($i['tipo'], ['moeda', 'data'], true) || $i['chave'] === 'total_socios';

    /**
     * O sócio que É o alvo do dossiê.
     *
     * ⚠️ Marca só no nome IDÊNTICO (sem acento, sem caixa). A RFB publica o CPF do sócio
     * mascarado, e o produto já decidiu que nome não é chave ([[project-identidade-socio-mascarado-canvas]]):
     * aqui a marca é uma ajuda de leitura dentro de um quadro que a própria fonte disse conter o
     * alvo — não uma afirmação de identidade. Homônimo no MESMO quadro societário é o único falso
     * positivo possível, e ele não muda nenhuma conclusão da tela.
     */
    $normaliza = fn (string $t) => mb_strtoupper(preg_replace('/\s+/u', ' ', trim(
        iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: $t
    )) ?? '');
    $ehAlvo = function (string $chip) use ($nomeAlvo, $normaliza) {
        if ($nomeAlvo === '') {
            return false;
        }

        $nome = trim(preg_split('/\s+[—-]\s+|:\s+/u', $chip, 2)[0]);

        return $normaliza($nome) === $normaliza($nomeAlvo);
    };
@endphp

@if($itens !== [])
    <div class="mt-4 space-y-5">
        @if($selos !== [])
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach($selos as $item)
                    {{-- Hex inline: classe Tailwind de cor em background de badge não renderiza em
                         todo browser (v4 compila `oklch()`) — regra dura do design system. --}}
                    <span class="inline-flex items-center rounded px-1.5 py-0.5 text-sm font-semibold text-white"
                          style="background-color: {{ $item['hex'] }}"
                          title="{{ $item['label'] }}: {{ $item['valor'] }}">
                        {{ $item['label'] }}: {{ $item['valor'] }}
                    </span>
                @endforeach
            </div>
        @endif

        @if($destaques !== [])
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
                @foreach($destaques as $item)
                    <div class="min-w-0 rounded border border-gray-200 bg-gray-50 p-4">
                        <p class="text-sm text-gray-600 font-medium">{{ $item['label'] }}</p>
                        <p class="text-xl font-semibold text-gray-900 tabular-nums break-words leading-normal mt-1">{{ $item['valor'] }}</p>
                    </div>
                @endforeach
            </div>
        @endif

        @if($grade !== [])
            <dl class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-x-6 gap-y-4">
                @foreach($grade as $item)
                    <div class="min-w-0">
                        <dt class="text-sm text-gray-600 font-medium">{{ $item['label'] }}</dt>
                        <dd @class([
                            'text-base text-gray-900 break-words leading-relaxed mt-1',
                            'font-mono tabular-nums' => $mono($item),
                        ])>{{ $item['valor'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @if($largos !== [])
            <dl class="space-y-4 border-t border-gray-200 pt-4">
                @foreach($largos as $item)
                    <div class="min-w-0">
                        <dt class="text-sm text-gray-600 font-medium">{{ $item['label'] }}</dt>
                        @if($item['tipo'] === 'lista' && $item['itens'] !== [])
                            {{-- Chip por item: o quadro societário é uma LISTA DE PESSOAS (sócio
                                 oculto, cônjuge, laranja repetido entre empresas do mesmo alvo).
                                 Numa string separada por " · " os nomes se leem como um parágrafo
                                 e ninguém acha o que procura. --}}
                            <dd class="grid grid-cols-1 lg:grid-cols-2 gap-2 mt-2">
                                @foreach($item['itens'] as $parte)
                                    @php $alvo = $ehAlvo($parte); @endphp
                                    <span class="flex flex-wrap items-center gap-2 rounded px-3 py-2 text-sm break-words"
                                          style="background-color: {{ $alvo ? 'var(--ui-tint-action-bg)' : 'var(--ui-surface-muted)' }};
                                                 border: 1px solid {{ $alvo ? 'var(--ui-tint-action-border)' : 'var(--ui-border-soft)' }};
                                                 color: {{ $alvo ? 'var(--ui-tint-action-text)' : 'var(--ui-text-soft)' }}">
                                        {{ $parte }}
                                        @if($alvo)
                                            <span class="text-sm font-bold">alvo</span>
                                        @endif
                                    </span>
                                @endforeach
                            </dd>
                        @else
                            <dd @class([
                                'text-base text-gray-900 break-words leading-relaxed mt-1',
                                'font-mono tabular-nums' => $mono($item),
                            ])>{{ $item['valor'] }}</dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        @endif
    </div>
@endif
