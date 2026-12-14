@php $logosFicha = \App\Support\Ficha\OrgaosFicha::daFicha($slug); @endphp
@if ($logosFicha !== [])
    <div class="fi-orgaos-faixa">
        <span>Consulta direto em</span>
        @include('ficha.partials.orgaos', ['logos' => $logosFicha, 'tam' => 'p', 'juntos' => false, 'descrever' => true])
    </div>
@endif
