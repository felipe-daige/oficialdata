@php
    use App\Models\SubscriptionPlan;

    $ehPersonalizado = $assinatura?->plan?->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO;
    $nomeDono = $alvo->empresa ?: trim($alvo->name.' '.$alvo->sobrenome);
    $inicio = $assinatura && $ehPersonalizado && $assinatura->iniciada_em
        ? $assinatura->iniciada_em
        : ($alvo->created_at ?? now());
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $ehPersonalizado ? 'Editar acordo' : 'Conceder acordo' }} — {{ $nomeDono }}</h1>
            <p class="text-sm text-gray-500 mt-0.5">
                {{ $alvo->email }} · {{ $assentos['usados'] }} de {{ $assentos['inclusos'] }} {{ $assentos['inclusos'] === 1 ? 'assento ocupado' : 'assentos ocupados' }} — todos herdam estas condições.
            </p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'acordos'])

        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: #b91c1c">
                <ul class="list-disc pl-4">
                    @foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach
                </ul>
            </div>
        @endif

        @if(session('status'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-green-text)">
                {{ session('status') }}
            </div>
        @endif

        @if($assinatura && ! $ehPersonalizado)
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-600" style="border-left-color: var(--ui-tint-amber-text)">
                Esta conta tem hoje a assinatura <strong>{{ $assinatura->plan?->nome ?? '—' }}</strong>. Salvar aqui a <strong>substitui</strong> pelo acordo personalizado; ao fim do prazo a conta cai no Gratuito, não volta ao plano anterior.
                @if($assinatura->mp_preapproval_id)
                    <br><strong>Há cobrança recorrente ativa no Mercado Pago</strong> — encerre a assinatura antes, ou a concessão será recusada.
                @endif
            </div>
        @endif

        <form method="POST" action="{{ route('app.admin.usuarios.assinatura', $alvo->id) }}" class="space-y-4">
            @csrf
            <input type="hidden" name="subscription_plan_id" value="{{ $planoPersonalizado->id }}">
            <input type="hidden" name="ciclo" value="mensal">

            <div class="bg-white rounded border border-gray-300 p-3 sm:p-4 space-y-3">
                <h2 class="text-base font-semibold text-gray-900">Vigência</h2>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <label class="block text-sm font-medium text-gray-600">
                        Situação
                        <select name="status" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                            @foreach(['ativa' => 'Ativa', 'cancelada' => 'Encerrada', 'pendente' => 'Pendente'] as $valor => $rotulo)
                                <option value="{{ $valor }}" @selected(old('status', $ehPersonalizado ? $assinatura->status : 'ativa') === $valor)>{{ $rotulo }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-gray-600">
                        Início
                        <input type="datetime-local" name="iniciada_em" value="{{ old('iniciada_em', $inicio->format('Y-m-d\TH:i')) }}" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                        <span class="block text-sm text-gray-500 mt-1">Conta criada em {{ optional($alvo->created_at)->format('d/m/Y H:i') ?? '—' }}.</span>
                    </label>
                    <label class="block text-sm font-medium text-gray-600">
                        Assentos extras cobrados
                        <input type="number" min="0" step="1" name="assentos_extras" value="{{ old('assentos_extras', $ehPersonalizado ? (int) $assinatura->assentos_extras : 0) }}" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                    </label>
                </div>
            </div>

            <div class="rounded border border-gray-300 p-3">
                <p class="text-sm font-semibold text-gray-900">Preencher com uma oferta</p>
                <p class="mt-1 text-sm text-gray-500">O modelo preenche preço, cobrança e cotas. Revise e salve para aplicar.</p>
                <div class="mt-3 flex flex-wrap gap-3">
                    @foreach(config('ofertas', []) as $chave => $oferta)
                        <a href="{{ route('app.admin.acordos.edit', ['id' => $alvo->id, 'oferta' => $chave]) }}" data-link class="text-sm font-semibold underline text-gray-700">{{ $oferta['rotulo'] }} · R$ {{ number_format($oferta['mensalidade'], 0, ',', '.') }}</a>
                    @endforeach
                </div>
            </div>
            @include('autenticado.admin.usuarios._acordo-personalizado', ['acordoPersonalizado' => $acordoPersonalizado])

            <div class="bg-white rounded border border-gray-300 p-3 sm:p-4 space-y-3">
                <label class="block text-sm font-medium text-gray-600">
                    Motivo (fica na trilha administrativa)
                    <input type="text" name="motivo" required minlength="3" maxlength="500" value="{{ old('motivo') }}" placeholder="Ex.: piloto comercial de 30 dias" class="mt-1 w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
                </label>
                <div class="flex flex-col sm:flex-row gap-2">
                    <button type="submit" class="admin-action inline-flex items-center justify-center px-4 py-2.5 rounded text-sm font-semibold text-white hover:opacity-90 cursor-pointer" style="background-color: #0b1f3a">
                        {{ $ehPersonalizado ? 'Salvar acordo' : 'Conceder acordo' }}
                    </button>
                    <a href="{{ route('app.admin.acordos.index') }}" data-link class="inline-flex items-center justify-center px-4 py-2.5 rounded text-sm font-semibold text-gray-700 border border-gray-300 bg-white hover:bg-gray-50">Voltar</a>
                    <a href="{{ route('app.admin.usuarios.show', $alvo->id) }}" data-link class="inline-flex items-center justify-center px-4 py-2.5 rounded text-sm font-semibold text-gray-700 border border-gray-300 bg-white hover:bg-gray-50">Abrir a ficha da conta</a>
                </div>
            </div>
        </form>

    </div>
</div>
