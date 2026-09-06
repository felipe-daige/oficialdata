@php
    $fontesPerfil = $fontesPerfil ?? [];
    $certidoesPerfil = $certidoesPerfil ?? [];
    $ultimaConsultaPerfil = $ultimaConsultaPerfil ?? null;
    $isCpf = $isCpf ?? false;
@endphp

{{-- PF tem fontes próprias (situação do CPF, processos, bens, protestos): a seção renderiza
     os blocos igual à PJ. O texto "não se aplica a pessoa física" que ficava aqui é anterior às
     fontes PF nativas e apagava consulta paga já entregue. --}}
<x-cockpit.secao
    :titulo="$isCpf ? 'Certidões e Consultas' : 'Certidões e Cadastros Fiscais'"
    :subtitulo="$isCpf
        ? 'Situação cadastral, processos e bens consolidados por fonte.'
        : 'Regularidade fiscal e situação estadual consolidadas por fonte.'"
    :contagem="count($fontesPerfil)"
    body-class="p-0"
    data-perfil-card="certidoes"
    :retratil="true"
    :aberto="true"
>
    <x-slot:acao>
        @if($ultimaConsultaPerfil?->consultado_em)
            <span class="text-sm text-gray-500">Atualizado em {{ $ultimaConsultaPerfil->consultado_em->format('d/m/Y H:i') }}</span>
        @endif
    </x-slot:acao>

    @if(!empty($fontesPerfil))
        @if($ultimaConsultaPerfil?->getMensagemExibivel())
            <div class="border-b border-gray-200 px-4 py-2 text-sm text-gray-500 sm:px-5">{{ $ultimaConsultaPerfil->getMensagemExibivel() }}</div>
        @endif
        <div class="p-3 sm:p-4" style="background-color: var(--ui-surface-muted)">
            @include('autenticado.consulta.partials.detalhe-blocos', [
                'blocos' => $fontesPerfil,
                'certidoes' => $certidoesPerfil,
                'resumo' => null,
                'cabecalho' => [],
            ])
        </div>
    @else
        <div class="px-4 py-5 text-sm text-gray-500 sm:px-5">
            {{ $isCpf ? 'Nenhuma consulta realizada ainda.' : 'Nenhuma consulta de certidões realizada ainda.' }}
            <a href="/app/consultas" data-link class="font-medium text-gray-700 underline hover:text-gray-900">Consultar agora</a>.
        </div>
    @endif
</x-cockpit.secao>
