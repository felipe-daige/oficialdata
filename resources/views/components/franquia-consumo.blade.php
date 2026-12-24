@props(['variante' => 'painel', 'contexto' => null, 'usuario' => null])

@php
    // Todas as superfícies leem a mesma contagem usada pela cobrança.
    $usuarioCota = $usuario ?? auth()->user();
    $franquia = \App\Support\Consultas\FranquiaConsumo::paraUsuario($usuarioCota->id);

    $ordinarias = \App\Support\Planos\EscadaPlanos::ativa($usuarioCota);
    // Cota diária (08/12/2026): o medidor é do dia e o texto não fala em "ordinárias".
    $diaria = (bool) ($franquia['consultas']['diaria'] ?? false);
    $especiais = $franquia['especiais'];
    $eixos = array_values(array_filter([
        $franquia['consultas']['limite'] !== null ? $franquia['consultas'] + ['chave' => 'consultas'] + ($diaria ? [
            'rotulo' => 'consultas hoje (inclui certidões)', 'sufixo' => 'hoje', 'rotulo_estudio' => 'Consultas Hoje', 'palavra' => 'Consultas',
        ] : [
            'rotulo' => $ordinarias ? 'consultas ordinárias (inclui certidões)' : 'consultas', 'sufixo' => 'no ciclo', 'rotulo_estudio' => 'Consultas no Ciclo', 'palavra' => 'Consultas',
        ]) : null,
        ($franquia['cartorio']['limite'] ?? null) !== null ? $franquia['cartorio'] + [
            'chave' => 'cartorio',
            'rotulo' => 'atos de cartório sem taxa hoje', 'sufixo' => 'hoje', 'rotulo_estudio' => 'Cartório Hoje', 'palavra' => 'Cartório',
        ] : null,
        $franquia['localizacao']['limite'] !== null ? $franquia['localizacao'] + [
            'chave' => 'localizacao', 'rotulo_estudio' => (($franquia['localizacao']['diaria'] ?? false) ? 'Localizações Hoje' : 'Localizações no Ciclo'), 'palavra' => 'Localizações',
            'rotulo' => app(\App\Services\Entitlements\EntitlementService::class)->localizacaoIlimitada($usuarioCota) ? 'localizações hoje (uso justo)' : (($franquia['localizacao']['diaria'] ?? false) ? 'localizações hoje' : 'localizações'),
            'sufixo' => ($franquia['localizacao']['diaria'] ?? false) ? 'hoje' : 'no ciclo',
        ] : null,
        $franquia['credito']['limite'] !== null ? $franquia['credito'] + [
            'chave' => 'credito', 'rotulo_estudio' => 'Crédito no Ciclo', 'palavra' => 'Crédito',
            'rotulo' => 'consultas de crédito', 'sufixo' => 'no ciclo',
        ] : null,
        ! $ordinarias && $franquia['certidoes']['limite'] !== null ? $franquia['certidoes'] + [
            'chave' => 'certidoes', 'rotulo_estudio' => 'Certidões no Ciclo', 'palavra' => 'Certidões',
            'rotulo' => 'certidões de tribunais', 'sufixo' => 'no ciclo',
        ] : null,
        ! $ordinarias && $franquia['protesto_divida']['limite'] !== null ? $franquia['protesto_divida'] + [
            'chave' => 'protesto_divida', 'rotulo_estudio' => 'CADIN Nacional no Ciclo', 'palavra' => 'CADIN',
            'rotulo' => 'pesquisas no CADIN Nacional', 'sufixo' => 'no ciclo',
        ] : null,
        ! $ordinarias && $franquia['processos']['limite'] !== null ? $franquia['processos'] + [
            'chave' => 'processos', 'rotulo_estudio' => 'Vagas para Processos', 'palavra' => 'Vagas',
            'rotulo' => 'vagas para processos', 'sufixo' => 'para processos',
        ] : null,
        $especiais !== null ? $especiais + [
            'chave' => 'especiais', 'rotulo_estudio' => ($especiais['teste'] ? 'Especiais no Teste' : 'Especiais no Mês'), 'palavra' => 'Especiais',
            'rotulo' => $especiais['teste'] ? 'consultas especiais no teste' : 'consultas especiais no mês',
            'sufixo' => $especiais['teste'] ? 'no teste' : 'no mês',
        ] : null,
    ]));
    $eixosResumo = array_values(array_filter($eixos, fn ($e) => $contexto === null
        || ($contexto === 'processos' ? $e['rotulo'] === 'vagas para processos' : $e['rotulo'] !== 'vagas para processos')));

    // O selo de cada eixo (24/12/2026): usadas sobre o total, com a mesma peça das consultas.
    $selo = static fn (array $e) => array_merge($e, [
        'diaria' => $e['sufixo'] === 'hoje',
        'usado' => $e['limite'] - ($e['livres'] ?? max(0, $e['limite'] - $e['usado'])),
    ]);
@endphp

@if ($eixos !== [] || in_array($variante, ['header', 'estudio']))
    @if ($variante === 'estudio')
        @if ($usuarioCota->is(auth()->user()) && $usuarioCota->is($usuarioCota->accountOwner()))
            <x-estudio.consumo :eixos="$eixosResumo"
                :plano="\App\Support\Planos\NomePlano::de($usuarioCota)"
                :saldo="app(\App\Services\SaldoService::class)->getBalance($usuarioCota)"
                :gratis="\App\Support\Consultas\FranquiaConsumo::gratis($usuarioCota)" />
        @endif
    @elseif ($variante === 'header')
        {{-- Um selo por eixo, com o nome: "Consultas | 18/75". Com o "Hoje" nos três, os selos
             passam de duas linhas a 1280 px: o período aparece só no eixo do mês ("Especiais | 0/5
             no Mês"), e o do dia fica na dica. Vagas para processos são estoque, sem período. --}}
        <div class="topbar__plano-cotas">
            @forelse ($eixosResumo as $e)
                <x-selo-consumo tipo="cota" :cota="$selo($e)" :palavra="$e['palavra']" :periodo="$e['sufixo'] !== 'hoje' && $e['chave'] !== 'processos'" data-franquia="{{ $e['chave'] }}" data-palavra="{{ $e['palavra'] }}" />
            @empty
                <span>Sem Cotas no Plano</span>
            @endforelse
        </div>
    @else
        <section class="rounded-lg border border-gray-200 bg-white p-4" aria-label="Consumo incluído no plano">
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <h3 class="text-base font-semibold text-gray-900">Incluído no Seu Plano</h3>
                @if ($franquia['renova_em'])
                    <span class="text-sm text-gray-600">
                        Renova em {{ $franquia['renova_em']->format('d/m/Y') }}
                    </span>
                @endif
            </div>

            <div class="mt-3 grid gap-2 {{ count($eixos) >= 3 ? 'lg:grid-cols-3' : (count($eixos) === 2 ? 'md:grid-cols-2' : '') }}">
                @foreach ($eixos as $e)
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded border border-gray-200 bg-gray-50 px-3 py-2" data-franquia="{{ $e['chave'] }}">
                        <span class="text-sm font-semibold text-gray-700">{{ $e['rotulo_estudio'] }}</span>
                        {{-- O rótulo já diz o período ("Consultas Hoje"): o selo não repete. --}}
                        <x-selo-consumo tipo="cota" :cota="$selo($e)" :periodo="false" />
                    </div>
                @endforeach
            </div>
            <details class="mt-3 text-sm text-gray-600">
                <summary class="cursor-pointer">
                    @if($diaria)
                        As cotas diárias renovam à meia-noite. O saldo cobre os excedentes.
                    @else
                    O excedente é cobrado do saldo pelo preço do seu plano.
                    @endif
                    <span class="font-semibold" style="color: var(--ui-action)">Entenda as Cotas</span>
                </summary>
                @if($diaria)
                    <p class="mt-2 leading-relaxed">Consultas e certidões elegíveis compartilham a cota diária e usam uma unidade por fonte e alvo. @if ($especiais)As especiais usam uma cota separada {{ $especiais['teste'] ? 'durante o teste' : 'por ciclo mensal' }}. @endif O valor de cada excedente aparece antes da confirmação.</p>
                    @if ($franquia['cartorio']['limite'] !== null)
                        <p class="mt-2 leading-relaxed">A cota de cartório dispensa a taxa do serviço. Os emolumentos continuam devidos.</p>
                    @endif
                @elseif($ordinarias)
                    <p class="mt-2 leading-relaxed">Consultas e certidões ordinárias usam a mesma cota: uma unidade por fonte e alvo. Extraordinárias e cartórios são cobrados à parte, com preço antes de confirmar.</p>
                @else
                <p class="mt-2 leading-relaxed">Fontes mais caras podem consumir mais de uma consulta. Certidões de tribunais elegíveis têm cota própria e contam uma cada, assim como as pesquisas no CADIN Nacional. Processos são vagas de monitoramento, não varreduras.</p>
                @endif
            </details>
        </section>
    @endif
@endif
@if ($eixos === [] && ! in_array($variante, ['header', 'estudio']))
    <div class="rounded border border-gray-300 bg-white px-4 py-3 text-sm text-gray-700">
        Seu plano não define cotas mensais de consultas e certidões.
        <a href="{{ route('app.saldo') }}" data-link class="font-semibold underline" style="color: var(--ui-action)">Ver Condições e Saldo</a>
    </div>
@endif
