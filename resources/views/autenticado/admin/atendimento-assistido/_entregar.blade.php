{{-- Formulário de ENTREGA do documento. Extraído para partial porque serve a duas listas: a fila
     aberta e a dos pedidos EXPIRADOS, que ainda recebem o PDF que chega atrasado (o cliente já foi
     estornado e não é recobrado — ver AdminAtendimentoAssistidoController::entregar). --}}
{{-- 2. Entregar: PDF obrigatório — sem documento não há o que arquivar. --}}
<form method="POST" action="{{ route('app.admin.atendimento-assistido.entregar', $pedido) }}" enctype="multipart/form-data" class="border border-gray-200 rounded p-2">
    @csrf
    {{-- O passo é "2" na fila (depois de protocolar) e único no bloco dos expirados, que não tem
     formulário de protocolo — numerar "2" ali sugeriria um passo 1 que não está na tela. --}}
<p class="text-sm font-semibold text-gray-700 mb-2">{{ ($passo ?? '2 · ').'Entregar ao cliente' }}</p>

    <label class="block text-sm text-gray-600 mb-0.5" for="status-{{ $pedido->id }}">Resultado da certidão</label>
    {{-- As três modalidades do art. 5º da Portaria IEF 114/2017. A do meio é
         REGULAR (débito não vencido, suspenso, em análise) — reduzi-la a
         "Positiva" marcaria como devedor quem está em dia. --}}
    @php $tjgoAssistida = array_key_exists($pedido->tipo, \App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES); @endphp
    <select id="status-{{ $pedido->id }}" name="status" required class="w-full text-sm border border-gray-300 rounded px-2 py-1.5">
        @if($tjgoAssistida)
        <option value="Emitida">Emitida — documento descritivo, sem veredito presumido</option>
        <option value="Negativa">Negativa — conforme o documento</option>
        <option value="Positiva">Positiva — conforme o documento</option>
        @else
        <option value="Negativa">Negativa — sem débito</option>
        <option value="Positiva com efeitos de negativa">Positiva com efeitos de negativa — regular</option>
        <option value="Positiva">Positiva — consta débito</option>
        @endif
    </select>

    <div class="mt-2 grid grid-cols-2 gap-2">
        <div>
            <label class="block text-sm text-gray-600 mb-0.5" for="cod-{{ $pedido->id }}">Nº da certidão</label>
            <input id="cod-{{ $pedido->id }}" type="text" name="certidao_codigo" maxlength="120"
                   placeholder="do documento"
                   class="w-full text-sm border border-gray-300 rounded px-2 py-1.5">
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-0.5" for="val-{{ $pedido->id }}">Validade <span class="text-gray-500">{{ $tjgoAssistida ? '(somente se constar no documento)' : '(120 dias)' }}</span></label>
            <input id="val-{{ $pedido->id }}" type="date" name="valida_ate"
                   value="{{ $tjgoAssistida ? '' : now()->addDays(120)->format('Y-m-d') }}"
                   class="w-full text-sm border border-gray-300 rounded px-2 py-1.5">
        </div>
    </div>

    <label class="block text-sm text-gray-600 mt-2 mb-0.5" for="pdf-{{ $pedido->id }}">
        PDF da certidão <span class="text-red-600">*</span>
    <span class="text-gray-500">(até {{ intdiv(\App\Services\Consultas\ComprovanteArquivador::tamanhoMaximoDe($pedido->tipo), 1048576) }} MB)</span>
    </label>
    {{-- Estilizado: o controle nativo entrega "Choose File" em inglês e sem
         altura do design system. --}}
    <input id="pdf-{{ $pedido->id }}" type="file" name="arquivo" accept="application/pdf" required
           class="w-full text-sm text-gray-600 border border-gray-300 rounded px-2 py-1.5 cursor-pointer
                  file:mr-2 file:py-1 file:px-2 file:rounded file:border-0 file:text-sm
                  file:font-semibold file:bg-gray-100 file:text-gray-700 file:cursor-pointer">

    @if($tjgoAssistida)
        <label class="mt-3 block text-sm text-gray-700"><input type="checkbox" name="conferencia_tjgo" value="1" required> Conferi identidade, modalidade, grau, conteúdo e autenticidade do PDF oficial. O arquivo é a certidão, não uma guia ou boleto.</label>
    @endif
    <button type="submit" class="mt-3 text-sm font-semibold text-white px-3 py-1.5 rounded cursor-pointer" style="background-color:#047857">Entregar documento</button>
    <p class="mt-1.5 text-sm text-gray-500 leading-snug">Entrega o documento, avisa o cliente e encerra o pedido.</p>
</form>
