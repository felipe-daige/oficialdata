{{--
    Gaveta trial (app.admin.usuarios.trial). Mostra a data de fim e a marca de trial usado; o resto do
    trial (início, origem, saldos do trial legado) vai oculto com o valor atual, porque a ação grava
    todos os campos e o que faltasse no envio seria zerado.
--}}
@component('admin.partials.gaveta', ['id' => 'trial', 'titulo' => 'Trial', 'icone' => 'estrela'])
    <form class="adm-form" id="form-trial" method="post" action="{{ route('app.admin.usuarios.trial', $dono->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="trial">
        <p class="adm-nota">O trial nasce na aprovação do pedido, em Hoje: {{ (int) config('trial.validade_dias') }} dias do {{ \App\Support\TrialOferta::plano() }}, sem saldo. Aqui você estende, encurta ou encerra um trial já aprovado.</p>
        <input type="hidden" name="trial_used" value="0">
        <label class="adm-caixa">
            <input type="checkbox" name="trial_used" value="1" @checked($velho('trial', 'trial_used', $dono->trial_used))>
            <span>Trial Usado ou Ativo<span class="adm-ajuda">Desmarcado, a conta sai do trial e pode pedir outro.</span></span>
        </label>
        <label>Expira em, Horário UTC
            <input type="datetime-local" name="trial_expires_at" value="{{ $velho('trial', 'trial_expires_at', $campoData($dono->trial_expires_at)) }}">
            <span class="adm-ajuda">@if ($dono->trial_expires_at)Em Brasília: {{ \App\Support\HoraBr::de($dono->trial_expires_at, 'd/m/Y \à\s H:i') }}. @endif Vazio tira a data de fim.</span>
        </label>
        <input type="hidden" name="trial_started_at" value="{{ $oculto($dono->trial_started_at) }}">
        <input type="hidden" name="trial_credits_granted" value="{{ $dono->trial_credits_granted }}">
        <input type="hidden" name="trial_credits_remaining" value="{{ $dono->trial_credits_remaining }}">
        <input type="hidden" name="trial_credits_expired" value="{{ $dono->trial_credits_expired }}">
        <input type="hidden" name="trial_source" value="{{ $dono->trial_source }}">
        @include('admin.cliente.motivo', ['gaveta' => 'trial'])
    </form>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Cancelar</button>
        <button type="submit" class="odBotao principal" form="form-trial">Salvar Trial</button>
    @endslot
@endcomponent
