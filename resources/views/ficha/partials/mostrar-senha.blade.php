{{-- Botão Mostrar do campo de senha (.fi-senha). Sem JavaScript o botão fica escondido. --}}
@push('scripts')
    <script>
        document.querySelectorAll('.fi-senha button[aria-controls]').forEach(function (b) {
            var c = document.getElementById(b.getAttribute('aria-controls'));
            if (!c) { return; }
            b.hidden = false;
            b.addEventListener('click', function () { var ver = c.type === 'password'; c.type = ver ? 'text' : 'password'; b.textContent = ver ? 'Ocultar' : 'Mostrar'; });
        });
    </script>
@endpush
