{{-- Dispara eventos de conversão enfileirados pelo backend.
     Duas origens, reunidas em App\Support\Tracking\EventosDeConversao::pendentes():
     - session()->flash('tracking_events', [['name' => 'trial_start'], ...]), da própria requisição;
     - a COMPRA guardada quando o webhook do Asaas confirmou o pagamento, que não tinha navegador
       para disparar nada na hora.
     Ler consome a compra da fila, então este partial só pode viver dentro do layout completo —
     resposta parcial de AJAX não o renderiza e por isso não perde o evento.
     No-op sem odTracking (tracking desligado) ou sem consentimento.
     Ver docs/comercial/instrumentacao-tracking.md --}}
@php($eventosDeConversao = \App\Support\Tracking\EventosDeConversao::pendentes())
@if($eventosDeConversao)
<script>
(function () {
    var events = @json($eventosDeConversao);
    function run() {
        if (!window.odTracking || !Array.isArray(events)) return;
        events.forEach(function (ev) {
            if (ev && ev.name) window.odTracking.track(ev.name, ev.params || {});
        });
    }
    if (document.readyState !== 'loading') run();
    else document.addEventListener('DOMContentLoaded', run);
})();
</script>
@endif
