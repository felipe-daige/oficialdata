    <section id="planos" class="od-section od-home-plans od-public-plans" aria-labelledby="od-precos-title">
        <div class="od-shell">
            @include('components.planos.public-styles')
            <div class="od-simple-head">
                <h2 id="od-precos-title">Sua rotina, com a cota certa.</h2>
                <p>Consultas, certidões e acompanhamento em um só lugar. Escolha o volume que sua equipe precisa.</p>
            </div>
            <div class="od-public-plans__intro"><span>Uma cota para consultas e certidões</span><span>Preço do seu plano após o limite</span><span>Extraordinárias cobradas à parte</span></div>
            <div class="od-plan-grid">
                @php $planosMatriz = \App\Support\Planos\MatrizPlanos::colunas($planosLanding); @endphp
                @foreach(collect($planosMatriz)->sortBy(fn ($col) => $col['codigo'] === 'free' ? 1 : 0) as $codigo => $coluna)
                    <x-planos.card :coluna="$coluna" :vitrine="true">
                        <a href="{{ ($codigo === 'free' ? route('signup') : route('signup', ['plano' => $codigo])) }}" class="od-plan-card__cta" aria-label="{{ $codigo === 'free' ? 'Criar conta grátis' : 'Assine agora o plano '.$coluna['nome'] }}">{{ $codigo === 'free' ? 'Criar conta grátis' : 'Assine agora' }}</a>
                    </x-planos.card>
                @endforeach
            </div>
            @include('landing_page.partials.plano-empresarial', ['vitrinePlanos' => true])
            <x-planos.regras-consultas :compacto="true" class="od-public-plans__rules" />
            <div class="od-public-plans__compare"><a href="{{ route('precos') }}#precos-comparativo">Comparar todos os recursos <span aria-hidden="true">→</span></a><span>Cadastro gratuito, sem cartão.</span></div>
            <p class="od-home-plans__note">Partes: cliente × tribunal × grau, com verificação semanal nos destinos elegíveis. Relatórios incluídos: uma UF, sem adicionais. <a href="{{ route('precos') }}">Comparar planos e condições →</a></p>
            <p class="od-home-plans__note"><strong>Em desenvolvimento:</strong> IA jurídica de jurisprudência, sites e atendimento. Busca de Bens e Inquilino mantêm acesso restrito; Essencial e Completo seguem os benefícios do plano.</p>
        </div>
    </section>

