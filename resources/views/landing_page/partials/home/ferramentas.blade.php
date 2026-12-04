<section class="sec od-tarefas" id="ferramentas" aria-labelledby="tarefas-titulo">
    <div class="wrap">
        <div class="sec__head"><h2 id="tarefas-titulo">Ferramentas para o dia a dia</h2></div>
        <ul class="od-tarefas__lista">
            @foreach ([
                ['Consultas', 'Confira dados e certidões por CPF ou CNPJ.', 'buscar', 'consultas'],
                ['Investigação', 'Identifique vínculos entre pessoas e empresas.', 'pessoa', 'investigacao'],
                ['Processos', 'Acompanhe movimentações e receba alertas.', 'relogio', 'monitoramento'],
                ['Calculadoras', 'Atualize valores para cálculos judiciais.', 'grafico', 'calculadoras'],
                ['Escritório', 'Organize clientes, tarefas e arquivos.', 'empresa', 'escritorio'],
                ['Relatórios', 'Conheça os modelos de análise disponíveis.', 'documento', 'relatorios'],
                ['API', 'Leve as consultas para o seu sistema.', 'externo', null],
                ['Inteligência fiscal', 'Analise notas fiscais e arquivos SPED.', 'check', 'fiscal'],
            ] as [$nome, $descricao, $icone, $slug])
                <li><a href="{{ $slug ? route('solucoes.ferramenta', ['ferramenta' => $slug]) : route('apis') }}">
                    <x-perfil.icone :nome="$icone" />
                    <div><h3>{{ $nome }}</h3><p>{{ $descricao }}</p></div>
                    <span aria-hidden="true">→</span>
                </a></li>
            @endforeach
        </ul>
    </div>
</section>
