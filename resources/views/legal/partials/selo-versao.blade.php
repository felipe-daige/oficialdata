{{--
    Faixa de identificação do documento: versão + vigência.
    A versão é o que a trilha de consentimento carimba (`consent_logs.versao`), então
    ela precisa estar VISÍVEL no texto — sem isso o titular não tem como saber qual
    versão ele aceitou. Usada na página pública e no cabeçalho do leitor em modal.

    @param string $documento  slug de App\Support\DocumentoLegal
--}}
@php
    $selo_versao = \App\Support\DocumentoLegal::versao($documento);
    $selo_vigencia = \App\Support\DocumentoLegal::vigenteDesde($documento);
@endphp
<div class="px-4 sm:px-6 py-2 border-b border-gray-200 flex flex-wrap items-center gap-x-3 gap-y-1 bg-white">
    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold tracking-wide text-white" style="background-color: #0b1f3a">
        VERSÃO {{ $selo_versao }}
    </span>
    @if($selo_vigencia)
        <span class="text-[11px] text-gray-500">Vigente desde {{ $selo_vigencia->format('d/m/Y') }}</span>
    @endif
</div>
