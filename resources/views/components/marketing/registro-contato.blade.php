{{-- Registro do desfecho de um contato.

     Uma peça, três chamadores (ficha, split da fila, thread do WhatsApp). `origem` decide para
     onde o POST volta; `MarketingContatoController::voltar()` é quem lê isso. --}}
@props([
    'cliente',
    'origem' => 'ficha',
    'conversaId' => null,
    'filtros' => [],
])
<form method="POST" action="{{ route('app.marketing.clientes.contatos.store', $cliente->id) }}" class="space-y-3">
    @csrf
    <input type="hidden" name="origem" value="{{ $origem }}">
    @if($conversaId)
        <input type="hidden" name="conversa_id" value="{{ $conversaId }}">
    @endif
    @foreach($filtros as $campo => $valor)
        <input type="hidden" name="{{ $campo }}" value="{{ $valor }}">
    @endforeach

    <div>
        <label for="reg-canal-{{ $cliente->id }}" class="block text-sm font-semibold text-gray-500 mb-1">Canal</label>
        <select id="reg-canal-{{ $cliente->id }}" name="canal" required
                class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
            @foreach(\App\Models\ContatoMarketing::CANAIS as $val => $lbl)
                <option value="{{ $val }}" @selected(old('canal', 'whatsapp') === $val)>{{ $lbl }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="reg-resultado-{{ $cliente->id }}" class="block text-sm font-semibold text-gray-500 mb-1">Resultado</label>
        <select id="reg-resultado-{{ $cliente->id }}" name="resultado" required
                class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
            @foreach(\App\Models\ContatoMarketing::RESULTADOS as $val => $lbl)
                <option value="{{ $val }}" @selected(old('resultado') === $val)>{{ $lbl }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="reg-retorno-{{ $cliente->id }}" class="block text-sm font-semibold text-gray-500 mb-1">Voltar a falar</label>
        <select id="reg-retorno-{{ $cliente->id }}" name="retorno_dias"
                class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
            @foreach([0 => 'Sem retorno marcado', 1 => 'Amanhã', 2 => 'Em 2 dias', 3 => 'Em 3 dias', 7 => 'Em 1 semana', 15 => 'Em 15 dias', 30 => 'Em 30 dias'] as $val => $lbl)
                <option value="{{ $val }}" @selected((int) old('retorno_dias', 0) === $val)>{{ $lbl }}</option>
            @endforeach
        </select>
        <p class="text-sm text-gray-500 mt-1">O retorno cai às 9h. Quem virou cliente ou foi descartado sai da fila.</p>
    </div>

    <div>
        <label for="reg-anotacao-{{ $cliente->id }}" class="block text-sm font-semibold text-gray-500 mb-1">Anotação</label>
        <textarea id="reg-anotacao-{{ $cliente->id }}" name="anotacao" rows="3" maxlength="2000"
                  class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded focus:border-gray-800 focus:ring-0 focus:outline-none"
                  placeholder="O que ficou combinado">{{ old('anotacao') }}</textarea>
    </div>

    <button type="submit"
            class="admin-action w-full inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-md text-sm font-semibold text-white hover:opacity-90"
            style="background-color:#1d4ed8">Registrar contato</button>
</form>
