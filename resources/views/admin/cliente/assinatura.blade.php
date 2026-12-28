{{--
    Gaveta assinatura (app.admin.usuarios.assinatura). Mostra plano, situação, ciclo, renovação e a
    mensalidade do acordo; início, grants, saldo incluso, teto automático e assentos extras vão ocultos
    com o valor atual, porque a ação grava todos e o campo ausente viraria zero. As condições do acordo
    (cotas, prazo, preço por fonte) NÃO vão: sem elas no envio a ação preserva o que está gravado, e
    quem as edita é a tela do acordo.
--}}
@php
    $acordoGravado = (array) ($assinatura?->acordo_personalizado ?? []);
    $mensalidadeAtual = isset($acordoGravado['mensalidade_centavos']) ? number_format($acordoGravado['mensalidade_centavos'] / 100, 2, '.', '') : '';
    $planoAtual = (string) $velho('assinatura', 'subscription_plan_id', $assinatura?->subscription_plan_id);
    $statusAtual = $velho('assinatura', 'status', $assinatura?->status ?? \App\Models\AccountSubscription::STATUS_ATIVA);
    $cicloAtual = $velho('assinatura', 'ciclo', $assinatura?->ciclo ?? 'mensal');
    $rotulosStatus = [
        \App\Models\AccountSubscription::STATUS_PENDENTE => 'Pendente',
        \App\Models\AccountSubscription::STATUS_ATIVA => 'Ativa',
        \App\Models\AccountSubscription::STATUS_INADIMPLENTE => 'Inadimplente',
        \App\Models\AccountSubscription::STATUS_CANCELADA => 'Cancelada',
    ];
@endphp
@component('admin.partials.gaveta', ['id' => 'assinatura', 'titulo' => 'Plano', 'icone' => 'carteira'])
    <form class="adm-form" id="form-assinatura" method="post" action="{{ route('app.admin.usuarios.assinatura', $dono->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="assinatura">
        <label>Plano
            <select name="subscription_plan_id">
                <option value="">Sem assinatura (cai no Gratuito)</option>
                @foreach ($planos as $opcaoPlano)
                    <option value="{{ $opcaoPlano->id }}" @selected($planoAtual === (string) $opcaoPlano->id)>{{ $opcaoPlano->nome }} ({{ $opcaoPlano->codigo }})</option>
                @endforeach
            </select>
        </label>
        <div class="adm-dois">
            <label>Situação
                <select name="status">
                    @foreach (\App\Services\Admin\AdminAcaoService::STATUS_ASSINATURA as $opcaoStatus)
                        <option value="{{ $opcaoStatus }}" @selected($statusAtual === $opcaoStatus)>{{ $rotulosStatus[$opcaoStatus] ?? ucfirst($opcaoStatus) }}</option>
                    @endforeach
                </select>
            </label>
            <label>Ciclo
                <select name="ciclo">
                    <option value="mensal" @selected($cicloAtual === 'mensal')>Mensal</option>
                    <option value="anual" @selected($cicloAtual === 'anual')>Anual</option>
                </select>
            </label>
        </div>
        <label>Renova em, horário UTC
            <input type="datetime-local" name="renova_em" value="{{ $velho('assinatura', 'renova_em', $campoData($assinatura?->renova_em)) }}">
        </label>
        <label>Mensalidade do acordo em R$
            <input type="number" name="mensalidade_reais" step="0.01" min="0" inputmode="decimal" placeholder="Indeterminada" value="{{ $velho('assinatura', 'mensalidade_reais', $mensalidadeAtual) }}">
            <span class="adm-ajuda">Só vale no plano Personalizado: 0 concede sem cobrança, vazio deixa indeterminada. Cotas, prazo e preço por fonte ficam em Editar acordo.</span>
        </label>
        <input type="hidden" name="iniciada_em" value="{{ $oculto($assinatura?->iniciada_em) }}">
        <input type="hidden" name="proximo_grant_em" value="{{ $oculto($assinatura?->proximo_grant_em) }}">
        <input type="hidden" name="ultimo_grant_em" value="{{ $oculto($assinatura?->ultimo_grant_em) }}">
        <input type="hidden" name="creditos_inclusos_saldo" value="{{ $assinatura?->creditos_inclusos_saldo ?? 0 }}">
        <input type="hidden" name="limite_consumo_automatico" value="{{ $assinatura?->limite_consumo_automatico }}">
        <input type="hidden" name="assentos_extras" value="{{ $assinatura?->assentos_extras ?? 0 }}">
        <p class="adm-nota">Situação diferente de Ativa não libera os benefícios pagos. Salvar não mexe na cobrança do Asaas.</p>
        @include('admin.cliente.motivo', ['gaveta' => 'assinatura'])
    </form>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Cancelar</button>
        <button type="submit" class="odBotao principal" form="form-assinatura">Salvar plano</button>
    @endslot
@endcomponent
