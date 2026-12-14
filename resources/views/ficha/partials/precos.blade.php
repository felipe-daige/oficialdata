{{-- Preços da vitrine para o ficha-precos.js. Estimativa: a cobrança sai da cotação do pedido. --}}
<script type="application/json" id="ficha-precos">@json($precos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
@push('scripts')
    <script src="{{ \App\Support\Ficha\MarcaFicha::url('js/ficha-precos.js') }}?v={{ filemtime(public_path('js/ficha-precos.js')) }}"></script>
@endpush
