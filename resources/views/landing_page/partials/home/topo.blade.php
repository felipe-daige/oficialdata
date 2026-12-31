<section id="topo" class="home-topo" data-home-topo tabindex="-1" aria-labelledby="topo-titulo">
  <div class="wrap home-topo__in">
    <div class="home-topo__texto">
      <p class="home-topo__olho">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="6" cy="12" r="3"/><circle cx="18" cy="5" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.5 10.5 7-4m-7 7 7 4"/></svg>
        Pessoas, empresas e patrimônio
      </p>
      <h1 id="topo-titulo">Quem você quer <span>investigar?</span></h1>
      <p class="home-topo__apoio">Comece com um nome, CPF ou CNPJ. Siga os vínculos entre sócios e empresas, localize bens e consulte processos.</p>
      <div class="home-topo__acoes">
        <a class="btn home-cta" href="{{ route('signup') }}" aria-describedby="topo-nota">
          Iniciar investigação
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
        </a>
        <x-landing-contato />
      </div>
      <p id="topo-nota" class="home-topo__nota">Conta grátis, sem cartão. Você vê o preço antes de confirmar cada consulta.</p>
      <a class="home-topo__cnpj" href="{{ route('consulta') }}">CNPJ grátis, sem cadastro <span aria-hidden="true">→</span></a>
    </div>

    <figure class="rede" data-rede aria-labelledby="rede-titulo rede-nome">
      <figcaption class="rede__cab">
        <strong id="rede-titulo">{{ $ficha['historia'] }}</strong>
        <span>Dados fictícios</span>
        @if ($ficha['pdf'])
          <a class="rede__pdf" href="{{ $ficha['pdf'] }}" target="_blank" rel="noopener" aria-label="Ver em PDF">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg>
            <span>Ver em PDF</span>
          </a>
        @endif
      </figcaption>
      <div class="rede__corpo">
        <div class="rede__identidade">
          <span class="rede__avatar" aria-hidden="true">{{ $ficha['iniciais'] }}</span>
          <strong id="rede-nome">{{ $ficha['nome'] }}</strong>
          <span class="rede__aviso">Dados fictícios</span>
          <span class="rede__documento">{{ $ficha['documento'] }}</span>
          <span class="rede__selo rede__cpf"><span>CPF </span>{{ strtolower($ficha['linhas']['cpf']['valor']) }}</span>
          <span class="rede__data">{{ $ficha['consultado_em'] }}</span>
        </div>
        <ul class="rede__achados" role="list">
          @foreach ($ficha['achados'] as $assunto => $achado)
            <li>
              <button type="button" class="rede__linha" data-rede-card disabled aria-expanded="false" aria-controls="rede-{{ $assunto }}">
                @if ($assunto === 'nada-consta')
                  <svg class="rede__icone rede__escudo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 2 8 3v6c0 5-3.5 9-8 11-4.5-2-8-6-8-11V5ZM8.5 12l2.5 2.5 5-5"/></svg>
                @else
                  <svg class="rede__icone" aria-hidden="true"><use href="#od-cat-{{ $assunto }}"/></svg>
                @endif
                <span class="rede__rotulo">
                  {{ $achado['rotulo'] }}
                  @isset($achado['mais'])
                    <span>e mais {{ $achado['mais'] }}</span>
                  @endisset
                </span>
                @isset($achado['valor'])
                  <strong class="rede__valor">{{ $achado['valor'] }}</strong>
                @else
                  <strong class="rede__valor rede__negativas">
                    @foreach ($ficha['sem_ocorrencias'] as $item)
                      <span><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 8 4 4 8-9"/></svg>{{ $item }}</span>
                    @endforeach
                  </strong>
                @endisset
                <span class="rede__fonte">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h9l4 4v14H6ZM14 3v5h5M9 12h7M9 16h5"/></svg>
                  {{ $achado['origem'] }}
                </span>
                @isset($achado['selo'])
                  <span @class(['rede__selo', 'rede__selo--alerta' => $achado['alerta'] ?? false])>{{ $achado['selo'] }}</span>
                @endisset
                <svg class="rede__seta" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m7 4 6 6-6 6"/></svg>
              </button>
              <div class="rede__detalhe" id="rede-{{ $assunto }}" hidden>
                <dl>
                  @foreach ($achado['campos'] as $rotulo => $valor)
                    <div>
                      <dt>{{ $rotulo }}</dt>
                      <dd>{{ $valor }}</dd>
                    </div>
                  @endforeach
                </dl>
                @if ($ficha['pdf'])
                  <a class="rede__pdf" href="{{ $ficha['pdf'] }}" target="_blank" rel="noopener">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg>
                    {{ $achado['comprovante'] }}
                  </a>
                @endif
                @if ($assunto === 'imoveis')
                  <x-convite-ficha origem="caso" />
                @endif
              </div>
            </li>
          @endforeach
        </ul>
      </div>
      {{-- Esconde a ficha antes da primeira pintura, para a abertura em partículas (home-ao-vivo.js) não
           piscar. Se aquele script não assumir em 4 s, a ficha volta sozinha. --}}
      <script>
        (corpo => {
          if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
          corpo.classList.add('rede__corpo--espera');
          setTimeout(() => { if (!corpo.dataset.abertura) corpo.classList.remove('rede__corpo--espera'); }, 4000);
        })(document.currentScript.previousElementSibling);
      </script>
    </figure>
  </div>
</section>
