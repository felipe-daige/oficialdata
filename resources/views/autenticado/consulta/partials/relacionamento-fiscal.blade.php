{{-- Panorama fiscal do CNPJ (cliente OU participante) no acervo EFD. Espera `$fiscal`: o shape
     único de ParticipanteFiscalResumoService / ClienteFiscalResumoService, ou vazio.

     Não pede a identidade do alvo: razão social, documento e UF são o cabeçalho da ficha que
     embrulha este card (`_resultado-card`), e repeti-los aqui dizia a mesma coisa duas vezes na
     mesma tela. (`$cabecalho` era usado só para detectar CPF; hoje a regra de silêncio abaixo
     vale para PF e PJ, então o parâmetro não é mais lido — chamador pode parar de passá-lo.)

     🔴 O envelope é o `<x-card-retratil>` do DS, o MESMO das fontes/certidões que ficam logo
     acima no mosaico — não um `<details>` próprio. Enquanto era `<details>` com "Ver movimentação ⌄"
     (seta em caractere, sem `.detalhe-chevron`), este card era a 5ª cópia do padrão retrátil e a
     única fora do contrato de toggle documentado em `docs/plataforma/design-system/README.md`. --}}
@php($fiscal = $fiscal ?? null)

{{-- 🔴 SEM MOVIMENTAÇÃO, SEM CARD — a regra mora AQUI, não no chamador. "Não há nota deste
     documento no seu acervo" não é achado nenhum: é um card vazio ocupando a dobra logo abaixo
     da fonte que o cliente acabou de pagar, e num alvo PF (vertical de advocacia) ele ainda
     dizia "deste CNPJ" sobre um CPF. Antes o silêncio só valia para PF; agora vale sempre.

     Os dois serviços que alimentam `$fiscal` devolvem `[]` quando não existe nota
     (`ParticipanteFiscalResumoService`, `ClienteFiscalResumoService`), então `$fiscal` vazio é
     exatamente "sem movimentação" — não é estado de erro nem de carregamento. O `@if` do
     `_resultado-card` continua lá como defesa, mas quem decide é esta linha: chamador novo não
     precisa lembrar da regra. --}}
@unless(empty($fiscal))
@php($papelHex = ['fornecedor' => '#2563eb', 'cliente' => '#0f766e', 'ambos' => '#7c3aed'])
@php($papelLabel = ['fornecedor' => 'Fornecedor', 'cliente' => 'Cliente', 'ambos' => 'Fornecedor e cliente'])
{{-- Duas paletas para o mesmo papel, porque são dois trabalhos diferentes: `$papelHex` é FUNDO de
     badge (texto branco por cima, hex inline é regra dura do DS) e `$papelTexto` é TEXTO colorido.
     Hex fixo em texto não passa pelo remapeamento do tema escuro: o teal do "Cliente" caía para
     ~2,4:1 sobre a superfície escura. Os tokens `--ui-tint-*-text` já viram os dois temas. --}}
@php($papelTexto = ['fornecedor' => 'var(--ui-tint-action-text)', 'cliente' => 'var(--ui-tint-green-text)', 'ambos' => 'var(--ui-tint-purple-text)'])

{{-- Acento na borda esquerda, como o carimbo de status dos cards de fonte: a cor diz o PAPEL da
     contraparte no acervo, nunca regularidade jurídica. --}}
@php($pfAcento = $papelHex[$fiscal['papel'] ?? ''] ?? '#475569')
@php($pfNotas = fn (int $n) => $n.' '.($n === 1 ? 'nota' : 'notas'))

{{-- Nasce FECHADO: o painel é longo (totais, crédito, produtos, CFOPs, maiores notas) e empurrava
     para fora da tela o card da fonte que o usuário acabou de pagar. É acervo próprio, consulta
     nenhuma — quem quer ver, abre. --}}
<x-card-retratil titulo="Relacionamento & Movimentação Fiscal" :acento="$pfAcento" class="mt-3">
    <x-slot:badges>
        @if(!empty($fiscal['papel']))
            <span class="whitespace-nowrap px-2 py-1 rounded text-sm font-semibold text-white"
                  style="background-color: {{ $papelHex[$fiscal['papel']] ?? '#374151' }}">{{ $papelLabel[$fiscal['papel']] ?? '—' }}</span>
        @else
            <span class="whitespace-nowrap px-2 py-1 rounded text-sm font-semibold text-white"
                  style="background-color: #475569">Acervo próprio</span>
        @endif
    </x-slot:badges>

    {{-- Fechado precisa dizer o que guarda: base leiga não abre caixa sem rótulo. --}}
    <x-slot:subheader>
        <span class="block text-sm text-gray-500">
            Entradas {{ \App\Support\Dinheiro::brl((float) $fiscal['total_comprado']) }} ·
            Saídas {{ \App\Support\Dinheiro::brl((float) $fiscal['total_vendido']) }} ·
            produtos, CFOPs e maiores notas
            @if(!empty($fiscal['primeira_nota']) && !empty($fiscal['ultima_nota']))
                <span class="whitespace-nowrap">· {{ \Carbon\Carbon::parse($fiscal['primeira_nota'])->format('m/Y') }} a {{ \Carbon\Carbon::parse($fiscal['ultima_nota'])->format('m/Y') }}</span>
            @endif
        </span>
    </x-slot:subheader>

@php($pfMax = max((float) $fiscal['total_comprado'], (float) $fiscal['total_vendido'], 0.01))

    {{-- Quadro de totais: os dois números que respondem "quanto girou" antes de qualquer lista. --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 rounded border border-gray-200 divide-y sm:divide-y-0 sm:divide-x divide-gray-200 overflow-hidden">
        <div class="bg-gray-50 px-4 py-3">
            <p class="text-sm font-semibold text-gray-600">Entradas (comprado)</p>
            <p class="mt-0.5 text-lg font-bold text-gray-900 font-mono tabular-nums leading-tight whitespace-nowrap">R$&nbsp;{{ number_format($fiscal['total_comprado'], 2, ',', '.') }}</p>
            <div class="mt-2 h-1.5 w-full rounded-full bg-gray-200 overflow-hidden">
                <div class="h-full rounded-full" style="width: {{ round(100 * (float) $fiscal['total_comprado'] / $pfMax) }}%; background-color: #2563eb"></div>
            </div>
            <p class="mt-1.5 text-sm text-gray-500">{{ $pfNotas((int) $fiscal['qtd_entrada']) }}</p>
        </div>
        <div class="bg-gray-50 px-4 py-3">
            <p class="text-sm font-semibold text-gray-600">Saídas (vendido)</p>
            <p class="mt-0.5 text-lg font-bold text-gray-900 font-mono tabular-nums leading-tight whitespace-nowrap">R$&nbsp;{{ number_format($fiscal['total_vendido'], 2, ',', '.') }}</p>
            <div class="mt-2 h-1.5 w-full rounded-full bg-gray-200 overflow-hidden">
                <div class="h-full rounded-full" style="width: {{ round(100 * (float) $fiscal['total_vendido'] / $pfMax) }}%; background-color: #0f766e"></div>
            </div>
            <p class="mt-1.5 text-sm text-gray-500">{{ $pfNotas((int) $fiscal['qtd_saida']) }}</p>
        </div>
    </div>

    @if(!empty($fiscal['credito_reforma']))
        @php($cr = $fiscal['credito_reforma'])
        @php($crHex = ['verde' => '#047857', 'amarelo' => '#b45309', 'vermelho' => '#b91c1c', 'cinza' => '#6b7280'])
        {{-- Bloco de leitura (não é KPI): fundo branco dentro do corpo cinza-claro do card,
             borda de 1px como qualquer bloco do DS. Antes ficava SEM recuo lateral nenhum,
             encostado na borda do card, porque nascia fora do container com padding. --}}
        <div class="rounded border border-gray-200 bg-white px-4 py-3" data-credito-reforma>
            <p class="text-sm font-semibold text-gray-600 mb-2">Crédito tributário (IBS/CBS · pleno)</p>

            @if(!empty($cr['fornecedor']))
                @php($f = $cr['fornecedor'])
                <div class="flex items-start gap-2 mb-1.5">
                    <span class="mt-1.5 inline-block w-2 h-2 shrink-0 rounded-full" style="background-color: {{ $crHex[$f['flag']] ?? '#6b7280' }}"></span>
                    <span class="text-sm text-gray-700 leading-relaxed">
                        Fornecedor: {{ $f['gera_credito'] }}.
                        @if($f['credito_em_risco'] !== null)
                            <strong class="font-mono tabular-nums text-gray-900">R$&nbsp;{{ number_format($f['credito_em_risco'], 2, ',', '.') }}</strong> em risco
                        @else
                            <span class="text-gray-500">Regime do fornecedor não consultado — rode a consulta pra estimar o crédito.</span>
                        @endif
                    </span>
                </div>
            @endif

            @if(!empty($cr['cliente_b2b']))
                @php($b = $cr['cliente_b2b'])
                <div class="flex items-start gap-2 mb-1.5">
                    <span class="mt-1.5 inline-block w-2 h-2 shrink-0 rounded-full" style="background-color: {{ $crHex[$b['flag']] ?? '#6b7280' }}"></span>
                    <span class="text-sm text-gray-700 leading-relaxed">
                        Você transfere <strong class="font-mono tabular-nums text-gray-900">R$&nbsp;{{ number_format($b['credito_transferido'], 2, ',', '.') }}</strong> de crédito a este comprador (B2B).
                    </span>
                </div>
            @endif

            @php($crTemRisco = !empty($cr['fornecedor']) && $cr['fornecedor']['credito_em_risco'] !== null)
            @php($crTemLegado = !empty($cr['legado']))
            @if(!empty($cr['fornecedor']) || !empty($cr['cliente_b2b']))
            @once
                {{-- Seta do disclosure: gira 90° para dizer o estado, como o `.detalhe-chevron`
                     do card retrátil. `<style>` no próprio partial (e não classe utilitária)
                     porque classe inédita só existe no bundle depois de `npm run build`. --}}
                <style>
                    .pf-disclosure > summary::-webkit-details-marker { display: none }
                    .pf-disclosure[open] > summary .pf-disclosure-chevron { transform: rotate(90deg) }
                </style>
            @endonce
            <details class="pf-disclosure mt-1">
                {{-- Mesmo vocabulário do card retrátil do DS: verbo + seta que gira para dizer o
                     estado. `list-style:none` inline porque classe utilitária inédita não sai no
                     CSS compilado sem `npm run build`, e a seta nativa apareceria em produção. --}}
                <summary class="inline-flex items-center gap-1.5 cursor-pointer select-none text-sm font-semibold" style="list-style: none; color: var(--ui-action)">
                    Como calculamos
                    <svg class="pf-disclosure-chevron w-4 h-4 shrink-0 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </summary>
                @if($crTemRisco)
                    <p class="text-sm text-gray-600 mt-2 font-mono tabular-nums">Potencial pleno: R$&nbsp;{{ number_format($cr['fornecedor']['credito_potencial'], 2, ',', '.') }} · alíquota {{ number_format($cr['fornecedor']['aliquota'] * 100, 1, ',', '.') }}%</p>
                @endif
                @if($crTemLegado)
                    <p class="text-sm text-gray-600 mt-1">Regime atual: <strong class="font-mono tabular-nums text-gray-900">R$&nbsp;{{ number_format($cr['legado']['destacado'], 2, ',', '.') }}</strong> destacado nas entradas (ICMS+PIS+COFINS+IPI).</p>
                @endif
                @include('autenticado.consulta.partials._credito-reforma-metodologia')
            </details>
            @endif
        </div>
    @endif

    @php($pfVisivel = (int) config('consultas.panorama_fiscal.visivel', 10))

    @if(!empty($fiscal['top_produtos']))
        @php($pfProds = collect($fiscal['top_produtos']))
        <div data-pf-list>
            <div class="flex items-center justify-between gap-2 mb-1.5">
                <p class="text-sm font-semibold text-gray-600">Principais produtos negociados</p>
                @include('autenticado.consulta.partials._panorama-seletor', ['count' => $pfProds->count(), 'default' => $pfVisivel])
            </div>
            <div class="rounded border border-gray-200 overflow-hidden">
                <table class="w-full text-sm border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600">
                            <th class="text-left text-sm font-semibold px-3 py-2">Descrição</th>
                            <th class="text-right text-sm font-semibold px-3 py-2 whitespace-nowrap">Valor</th>
                            <th class="text-right text-sm font-semibold px-3 py-2 whitespace-nowrap">Qtd</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($pfProds as $i => $p)
                            <tr data-pf-row @class(['hidden' => $i >= $pfVisivel, 'hover:bg-gray-50/50 transition-colors'])>
                                @include('autenticado.consulta.partials._panorama-produto-linha', ['p' => $p])
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if(!empty($fiscal['relacionamentos']))
        @php($pfRels = collect($fiscal['relacionamentos']))
        <div data-pf-list>
            <div class="flex items-center justify-between gap-2 mb-1.5">
                <p class="text-sm font-semibold text-gray-600">{{ $fiscal['relacionamentos_titulo'] ?? 'Por empresa' }}</p>
                @include('autenticado.consulta.partials._panorama-seletor', ['count' => $pfRels->count(), 'default' => $pfVisivel])
            </div>
            <div class="rounded border border-gray-200 overflow-hidden divide-y divide-gray-100">
                @foreach($pfRels as $i => $rel)
                    <div data-pf-row @class(['hidden' => $i >= $pfVisivel, 'hover:bg-gray-50/50 transition-colors'])>
                        @include('autenticado.consulta.partials._panorama-contraparte-linha', ['rel' => $rel, 'papelTexto' => $papelTexto, 'papelLabel' => $papelLabel])
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if(!empty($fiscal['top_cfops']))
        @php($pfCfops = collect($fiscal['top_cfops']))
        <div data-pf-list>
            <div class="flex items-center justify-between gap-2 mb-1.5">
                <p class="text-sm font-semibold text-gray-600">Principais CFOPs</p>
                @include('autenticado.consulta.partials._panorama-seletor', ['count' => $pfCfops->count(), 'default' => $pfVisivel])
            </div>
            <div class="rounded border border-gray-200 overflow-hidden">
                <table class="w-full text-sm border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600">
                            <th class="text-left text-sm font-semibold px-3 py-2 whitespace-nowrap">CFOP</th>
                            <th class="text-left text-sm font-semibold px-3 py-2">Descrição</th>
                            <th class="text-right text-sm font-semibold px-3 py-2 whitespace-nowrap">Valor</th>
                            <th class="text-right text-sm font-semibold px-3 py-2 whitespace-nowrap">Qtd</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($pfCfops as $i => $c)
                            <tr data-pf-row @class(['hidden' => $i >= $pfVisivel, 'hover:bg-gray-50/50 transition-colors'])>
                                @include('autenticado.consulta.partials._panorama-cfop-linha', ['c' => $c])
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if(!empty($fiscal['top_notas_entrada']) || !empty($fiscal['top_notas_saida']))
        @php($pfNotasVisivel = (int) config('consultas.panorama_fiscal.notas_visivel', 10))
        <div>
            <p class="text-sm font-semibold text-gray-600 mb-1.5">Maiores notas</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @foreach(['entrada' => 'Entradas (comprado)', 'saida' => 'Saídas (vendido)'] as $tipo => $titulo)
                    @php($lista = collect($fiscal['top_notas_' . $tipo] ?? []))
                    <div data-pf-list class="rounded border border-gray-200 overflow-hidden">
                        <div class="flex items-center justify-between gap-2 bg-gray-50 border-b border-gray-200 px-3 py-2">
                            <p class="text-sm font-semibold text-gray-600">{{ $titulo }}</p>
                            @include('autenticado.consulta.partials._panorama-seletor', ['count' => $lista->count(), 'default' => $pfNotasVisivel])
                        </div>
                        @if($lista->isEmpty())
                            <p class="px-3 py-2 text-sm text-gray-500">Nenhuma nota no período.</p>
                        @else
                            <table class="w-full text-sm border-collapse">
                                <tbody class="divide-y divide-gray-100">
                                    @foreach($lista as $i => $n)
                                        <tr data-pf-row @class(['hidden' => $i >= $pfNotasVisivel, 'hover:bg-gray-50/50 transition-colors']) @if(!empty($n['chave'])) title="{{ $n['chave'] }}" @endif>
                                            @include('autenticado.consulta.partials._panorama-nota-linha', ['n' => $n])
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</x-card-retratil>
@endunless
