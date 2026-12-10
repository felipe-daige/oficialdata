<footer class="od-home-footer">
    <div class="od-shell">
        <div class="od-home-footer__top">
            <x-brand-lockup :href="route('home')" size="lg" tone="inverse" />
            <div class="od-home-footer__contact">
                <a href="mailto:{{ \App\Support\Marca::emailContato() }}">{{ \App\Support\Marca::emailContato() }}</a>
                <a href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener" aria-label="Contato pelo WhatsApp: {{ config('support.comercial_telefone') }}">{{ config('support.comercial_telefone') }}</a>
                <span>CNPJ {{ \App\Support\Marca::cnpj() }}</span>
            </div>
        </div>
        <nav class="od-home-footer__links" aria-label="Links do rodapé">
            <a href="/sobre">Sobre a OficialData</a>
            @foreach(\App\Support\Landing\PaginasPublico::all() as $publicoRodape)
                <a href="{{ route('publico', ['publico' => $publicoRodape['slug']]) }}">{{ $publicoRodape['nav'] }}</a>
            @endforeach
            @foreach(\App\Support\Landing\FerramentasPublicas::all() as $slugFerramenta => $ferramenta)
                <a href="{{ route('solucoes.ferramenta', ['ferramenta' => $slugFerramenta]) }}">{{ $ferramenta['nome'] }}</a>
            @endforeach
            <a href="/precos">Preços</a>
            <a href="/conteudos">Conteúdos</a>
            <a href="{{ route('agendar') }}">Falar com especialista</a>
        </nav>
        <div class="od-home-footer__legal">
            <p>© {{ date('Y') }} {{ $brandName }}. Todos os direitos reservados.</p>
            <div><a href="{{ route('termos') }}">Termos de uso</a><a href="{{ route('privacidade') }}">Privacidade</a></div>
        </div>
    </div>
</footer>
