{{-- A RESPOSTA, antes da prova.

     O perfil media 9.698px no desktop e 13.546px no celular com sete cartões de peso visual
     idêntico. A frase "esta empresa tem 3 pendências" não existia em lugar nenhum: o leitor a
     montava rolando e comparando blocos. Este bloco a escreve.

     🔴 Três estados, e a diferença entre eles é o produto:
       · NUNCA CONSULTADO — não existe pendência conhecida. Dizer "0 pendências" aqui
         transforma ausência de consulta em atestado de regularidade, e o cliente deixa de
         comprar a consulta porque a tela já respondeu (errado). A ação é Consultar.
       · SEM PENDÊNCIA — a frase nomeia o ALCANCE ("nas fontes consultadas"). Nunca "empresa
         regular": as fontes disseram o que disseram, e o que não foi consultado não é resposta.
       · COM PENDÊNCIA — número grande e até três pendências nomeadas. As demais viram "+N";
         despejar dez títulos aqui recria o muro de texto que a manchete veio desfazer.

     A idade da consulta é manchete, não rodapé: uma CND de 47 dias atrás não vale como prova
     hoje, e essa informação estava enterrada no cabeçalho de um dos sete cartões. --}}
@php
    $alertasManchete = collect($perfilCnpj['alertas'] ?? []);
    $totalPendencias = $alertasManchete->count();
    $ultimaManchete = $perfilCnpj['ultima_consulta'] ?? null;
    $consultadoEm = $ultimaManchete?->consultado_em ?? null;
    $foiConsultado = $consultadoEm !== null || ! empty($perfilCnpj['fontes_consulta'] ?? []);

    $estadoManchete = ! $foiConsultado
        ? 'nunca_consultado'
        : ($totalPendencias > 0 ? 'com_pendencia' : 'sem_pendencia');

    // Idade em dias inteiros. "hoje" em vez de "0 dias": ninguém fala "consultado há 0 dias".
    $diasDesde = $consultadoEm
        ? (int) \Illuminate\Support\Carbon::parse($consultadoEm)->startOfDay()->diffInDays(now()->startOfDay())
        : null;
    $idadeTexto = match (true) {
        $diasDesde === null => null,
        $diasDesde === 0 => 'consultado hoje',
        $diasDesde === 1 => 'consultado ontem',
        default => 'consultado há '.$diasDesde.' dias',
    };

    $nomeadas = $alertasManchete->take(3)->map(fn (array $a) => trim((string) ($a['titulo'] ?? '')))->filter()->all();
    $sobra = max(0, $totalPendencias - count($nomeadas));

    $scoreManchete = $perfilCnpj['score_total'] ?? null;
    $hexManchete = $estadoManchete === 'com_pendencia' ? 'var(--ui-tint-red-text)' : 'var(--ui-text-muted)';
@endphp

<section class="bg-white rounded border border-gray-300 overflow-hidden" data-perfil-manchete
         data-perfil-manchete-estado="{{ $estadoManchete }}"
         @if($estadoManchete === 'com_pendencia') style="border-left-width: 4px; border-left-color: var(--ui-tint-red-text)" @endif>
    <div class="px-4 py-4 sm:px-5">
        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
            @if($estadoManchete === 'nunca_consultado')
                <span class="text-2xl font-bold" style="color: var(--ui-text-muted)">Nunca consultado</span>
            @elseif($estadoManchete === 'com_pendencia')
                <span class="text-2xl font-bold" style="color: {{ $hexManchete }}">
                    {{ $totalPendencias }} {{ $totalPendencias === 1 ? 'pendência' : 'pendências' }}
                </span>
            @else
                <span class="text-2xl font-bold" style="color: var(--ui-tint-green-text)">Nenhuma pendência</span>
                <span class="text-sm text-gray-500">nas fontes consultadas</span>
            @endif

            @if($scoreManchete !== null)
                <span class="text-sm text-gray-500">· score <strong class="font-semibold text-gray-700">{{ $scoreManchete }}</strong></span>
            @endif

            @if($idadeTexto)
                <span class="text-sm text-gray-500">· {{ $idadeTexto }}</span>
            @endif
        </div>

        @if($estadoManchete === 'com_pendencia' && $nomeadas !== [])
            <p class="mt-2 text-sm text-gray-700">
                {{ implode(' · ', $nomeadas) }}@if($sobra > 0) <span class="text-gray-500">+{{ $sobra }}</span>@endif
            </p>
        @endif

        @if($estadoManchete === 'nunca_consultado')
            <p class="mt-2 text-sm text-gray-500">
                Nenhuma fonte foi consultada para este cadastro ainda — não há pendência conhecida,
                nem ausência de pendência.
            </p>
            <a href="/app/consultas" data-link
               class="mt-3 inline-flex items-center justify-center gap-2 rounded px-4 py-2 text-sm font-semibold text-white transition-opacity hover:opacity-90"
               style="background-color: var(--ui-action)">Consultar agora</a>
        @endif
    </div>
</section>
