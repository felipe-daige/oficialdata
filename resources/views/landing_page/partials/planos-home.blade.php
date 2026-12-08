    <section id="planos" class="od-section od-home-plans od-public-plans" aria-labelledby="od-precos-title">
        <div class="od-shell">
            @include('components.planos.public-styles')
            <div class="od-simple-head">
                <h2 id="od-precos-title">Sua rotina, com a cota certa.</h2>
                <p>Consultas, certidões e acompanhamento em um só lugar. Escolha o volume que sua equipe precisa.</p>
            </div>
            @if(\App\Support\Planos\EscadaPlanos::cotaDiaria())
            <div class="od-public-plans__intro"><span>Uma cota por dia para consultas e certidões</span><span>R$ {{ number_format((float) config('planos.cota_diaria.excedente', 0.5), 2, ',', '.') }} por consulta após o limite</span><span>Cartório e fontes de terceiros à parte</span></div>
            @else
            <div class="od-public-plans__intro"><span>Uma cota para consultas e certidões</span><span>Preço do seu plano após o limite</span><span>Extraordinárias cobradas à parte</span></div>
            @endif
            <x-planos.vitrine :colunas="\App\Support\Planos\MatrizPlanos::colunas($planosLanding)" cta="components.planos.cta-publico" />
            <x-planos.regras-consultas :compacto="true" class="od-public-plans__rules" />
            <div class="od-public-plans__compare"><a href="{{ route('precos') }}#precos-comparativo">Comparar todos os recursos <span aria-hidden="true">→</span></a><span>Cadastro gratuito, sem cartão.</span></div>
            <p class="od-home-plans__note">Partes: cliente × tribunal × grau, com verificação semanal nos destinos elegíveis. Relatórios incluídos: uma UF, sem adicionais. <a href="{{ route('precos') }}">Comparar planos e condições →</a></p>
            <p class="od-home-plans__note"><strong>Em desenvolvimento:</strong> IA jurídica de jurisprudência, sites e atendimento. Busca de Bens e Inquilino mantêm acesso restrito; Essencial e Completo seguem os benefícios do plano.</p>
        </div>
    </section>

