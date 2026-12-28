@php
    use App\Models\SubscriptionPlan;

    $ehPersonalizado = $assinatura?->plan?->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO;
    $nomeDono = $alvo->empresa ?: trim($alvo->name.' '.$alvo->sobrenome);
    $inicio = $assinatura && $ehPersonalizado && $assinatura->iniciada_em
        ? $assinatura->iniciada_em
        : ($alvo->created_at ?? now());
@endphp
@component('admin.partials.gaveta', ['id' => 'acordo', 'parametros' => ['acordo', 'oferta'], 'titulo' => 'Acordo personalizado', 'icone' => 'estrela', 'larga' => true])
    @if ($planoPersonalizado)
        <p class="adm-nota">Assentos ocupados: {{ $assentos['usados'] }} de {{ $assentos['inclusos'] }}.</p>
        @if ($assinatura && ! $ehPersonalizado)
            <p class="adm-aviso at">Salvar substitui o plano atual. Confira a cobrança externa antes de gravar.</p>
        @endif
        <form method="POST" action="{{ route('app.admin.usuarios.assinatura', $alvo->id) }}" class="adm-form">
            @csrf
            <input type="hidden" name="_gaveta" value="acordo">
            <input type="hidden" name="subscription_plan_id" value="{{ $planoPersonalizado->id }}">
            <input type="hidden" name="ciclo" value="mensal">

            <div class="adm-form">
                <h2>Vigência</h2>
                <div class="adm-dois adm-campos">
                    <label>
                        Situação
                        <select name="status">
                            @foreach(['ativa' => 'Ativa', 'cancelada' => 'Encerrada', 'pendente' => 'Pendente'] as $valor => $rotulo)
                                <option value="{{ $valor }}" @selected(old('status', $ehPersonalizado ? $assinatura->status : 'ativa') === $valor)>{{ $rotulo }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Início
                        <input type="datetime-local" name="iniciada_em" value="{{ old('iniciada_em', $inicio->format('Y-m-d\TH:i')) }}">
                        <span class="block rt mt-1">Conta criada em {{ optional($alvo->created_at)->format('d/m/Y H:i') ?? '-' }}.</span>
                    </label>
                    <label>
                        Assentos extras cobrados
                        <input type="number" min="0" step="1" name="assentos_extras" value="{{ old('assentos_extras', $ehPersonalizado ? (int) $assinatura->assentos_extras : 0) }}">
                    </label>
                </div>
            </div>

            <div class="rounded border border-gray-300 p-3">
                <p class="text-sm font-semibold text-gray-900">Preencher com uma oferta</p>
                <p class="mt-1 rt">O modelo preenche preço, cobrança e cotas. Revise e salve para aplicar.</p>
                <div class="mt-3 flex flex-wrap gap-3">
                    @foreach(config('ofertas', []) as $chave => $oferta)
                        <a href="{{ route('app.admin.cliente', ['user' => $alvo->id, 'acordo' => 1, 'oferta' => $chave]) }}" class="odBotao">{{ $oferta['rotulo'] }} · R$ {{ number_format($oferta['mensalidade'], 0, ',', '.') }}</a>
                    @endforeach
                </div>
            </div>
            @include('admin.cliente.condicoes', ['acordoPersonalizado' => $acordoPersonalizado])

            <div class="adm-form">
                <label>
                    Motivo (fica na trilha administrativa)
                    <input type="text" name="motivo" required minlength="3" maxlength="500" value="{{ old('motivo') }}" placeholder="Ex.: piloto comercial de 30 dias">
                </label>

            </div>
            <button type="submit" class="odBotao principal">Salvar acordo</button>
        </form>
    @else
        <p class="adm-aviso at">O plano Personalizado precisa estar no catálogo para criar um acordo.</p>
    @endif
@endcomponent
