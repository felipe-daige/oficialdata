<footer class="od-home-footer">
    <div class="od-rodape">
        <div class="od-rodape__grade">
            <div class="od-rodape__marca">
                <x-brand-lockup :href="route('home')" size="lg" tone="inverse" />
                @if($navegacao['consultaCnpj'])
                    <p>A OficialData é uma plataforma de consulta. Não encaminhamos mensagens às empresas listadas.</p>
                @else
                    <p>Investigue pessoas, empresas e patrimônio em fontes oficiais.</p>
                    <address>
                        <a href="mailto:{{ \App\Support\Marca::emailContato() }}">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="15" x="2" y="4.5" rx="3"/><path d="m3 6 9 7 9-7"/></svg>
                            {{ \App\Support\Marca::emailContato() }}
                        </a>
                        <a href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener" aria-label="Contato pelo WhatsApp: {{ config('support.comercial_telefone') }}">
                            <x-landing.icone-whatsapp width="18" height="18" />
                            {{ config('support.comercial_telefone') }}
                        </a>
                    </address>
                @endif
            </div>
            <nav class="od-rodape__nav" aria-label="Links do rodapé">
                @foreach($navegacao['rodape'] as $titulo => $itens)
                    <div class="od-rodape__grupo">
                        <h2>
                            <span>{{ $titulo }}</span>
                            <button type="button" aria-expanded="false" aria-controls="grupo-rodape-{{ $loop->index }}" hidden>
                                {{ $titulo }}
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 12h16"/><path d="M12 4v16"/></svg>
                            </button>
                        </h2>
                        <ul id="grupo-rodape-{{ $loop->index }}">
                            @foreach($itens as $item)
                                <li><a href="{{ $item['url'] }}" @if($item['ativo']) aria-current="page" @endif>{{ $item['rotulo'] }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>
        </div>
        <div class="od-rodape__base">
            <p>
                © {{ date('Y') }} {{ $brandName }}
                @unless($navegacao['consultaCnpj'])
                    <span>CNPJ {{ \App\Support\Marca::cnpj() }}</span>
                @endunless
            </p>
            <a href="{{ route('termos') }}">Termos de uso</a>
            <a href="{{ route('privacidade') }}">Privacidade</a>
        </div>
        <a class="od-rodape__topo" href="#inicio-pagina" aria-label="Voltar ao topo">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20V4m-7 7 7-7 7 7"/></svg>
        </a>
    </div>
</footer>
