@if(!empty($coberturaEntrega['parcial']))
<div style="border:1px solid #b45309; background-color:#fffbeb; padding:3mm; margin-bottom:4mm; font-size:10pt; color:#78350f;">
    <strong>Entrega parcial</strong><br>
    Blocos sem resposta útil: {{ implode(' · ', array_column(array_filter($coberturaEntrega['blocos'], fn ($bloco) => !$bloco['entregue']), 'rotulo')) }}.
    A falta de resposta não significa resultado negativo. {{ ($marcaPdf ?? null)?->ficha ? 'Nossa equipe vai tratar a compensação proporcional do serviço pelo e-mail do seu pedido' : 'A compensação proporcional do serviço será conciliada em saldo' }}, preservando custos externos comprovadamente pagos.
</div>
@endif
