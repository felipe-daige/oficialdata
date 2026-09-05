{{--
    Botão ÚNICO "Exportar" + modal de formato (PDF · XLSX · CSV), o mesmo componente de todo
    export do app (`x-export-menu` / `x-export-option`). Antes eram dois links soltos no
    cabeçalho, um por formato — o padrão do design system é um botão só, e a escolha do formato
    vive dentro do modal, onde cabe explicar a diferença entre eles.

    Os dois formatos tabulares são capability de plano (`csv`, `excel`), como todo export do
    app; o PDF é universal e sai com marca d'água nos tiers de entrada. Quem não tem o formato
    vê a linha EXPLICANDO, não uma lista mais curta: item que some ensina que o recurso não
    existe, item que explica vira caminho de upgrade.

    O arquivo leva os MESMOS filtros da tela: o `x-export-option` lê os controles de filtro pelo
    id, ao vivo, no momento do clique. É por isso que `#filtro-grupo` continua existindo como
    hidden no `_filtros-trilha` mesmo depois de os chips virarem link — ele é a leitura do
    grupo vigente.

    ⚠️ Download NUNCA via `data-link`: o SPA injetaria o binário dentro do `#app`
    (feedback-spa-datalink-download). O componente baixa por iframe oculto + cookie, que é
    navegação de verdade.

    Variáveis: $filtros, $context, $overlay (id do x-download-overlay da tela),
               $membroUserId (opcional — fixa o export numa pessoa)
--}}
@php
    $membroUserId = $membroUserId ?? $filtros['membro'];
    $overlay = $overlay ?? 'download-overlay-trilha';

    // Na Atividade da conta o seletor de pessoa existe na tela e é lido AO VIVO, junto de
    // janela e grupo. Na ficha da pessoa ele não existe — ali o membro entra fixo na query,
    // senão o arquivo sairia com a conta inteira enquanto a tela mostra uma pessoa só.
    $temSeletorDePessoa = request()->routeIs('app.equipe.atividade');

    $extras = ['filtro-janela' => 'janela', 'filtro-grupo' => 'grupo'];
    if ($temSeletorDePessoa) {
        $extras['filtro-membro'] = 'membro';
    }

    $queryFixa = $temSeletorDePessoa || $membroUserId === null ? '' : 'membro='.$membroUserId;

    // Formato tabular é capability de plano — lido do DONO, porque assinatura e cobrança
    // pertencem a ele (o colaborador não tem plano próprio). O PDF fica sempre disponível:
    // é o que garante que nenhum tier deixe de levar a própria trilha embora.
    $entitlements = app(\App\Services\Entitlements\EntitlementService::class);
    $podeExcel = $entitlements->permitsExportFormat($context->owner(), 'excel');
    $podeCsv = $entitlements->permitsExportFormat($context->owner(), 'csv');

    $modalId = 'modal-exportar-trilha';
@endphp

<x-export-menu :id="$modalId" titulo="Exportar trilha"
               descricao="O arquivo segue exatamente os filtros aplicados nesta tela — pessoa, período e tipo de evento."
               :overlay="$overlay">
    <x-export-grupo label="Documento" />
    <x-export-option format="pdf" path="{{ route('app.equipe.atividade.exportar-pdf', [], false) }}"
        :query="$queryFixa" :extras="$extras" :modal-id="$modalId" :overlay="$overlay"
        descricao="Quem fez o quê, quando e de qual IP — pronto para anexar num processo ou responder a um titular." />

    <x-export-grupo label="Planilhas" />
    @if($podeExcel)
        <x-export-option format="xlsx" path="{{ route('app.equipe.atividade.exportar-xlsx', [], false) }}"
            :query="$queryFixa" :extras="$extras" :modal-id="$modalId" :overlay="$overlay"
            descricao="Leva também método, rota, caminho, status HTTP e dispositivo — o dado técnico que sustenta a evidência." />
    @else
        {{-- Não some da tela: o gate aqui é de PLANO, não de permissão. Item que desaparece
             ensina que o recurso não existe; item que explica vira caminho de upgrade. --}}
        <a href="{{ route('app.planos') }}" data-link
           onclick="document.getElementById('{{ $modalId }}').classList.add('hidden')"
           class="flex w-full items-start gap-3 rounded border border-dashed border-gray-300 px-4 py-3 text-left transition-colors hover:bg-gray-50">
            <span class="mt-0.5 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="#9ca3af" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 5a2 2 0 012-2h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 9h16M4 15h16M10 3v18"/>
                </svg>
            </span>
            <span class="min-w-0">
                <span class="block text-sm font-semibold text-gray-500">Planilha Excel (.xlsx) — depende do plano</span>
                <span class="block text-[12px] text-gray-500">Ver planos. O PDF acima sai em qualquer plano e cobre quem fez o quê, quando e de onde.</span>
            </span>
        </a>
    @endif

    @if($podeCsv)
        <x-export-option format="csv" path="{{ route('app.equipe.atividade.exportar-csv', [], false) }}"
            :query="$queryFixa" :extras="$extras" :modal-id="$modalId" :overlay="$overlay"
            descricao="Mesmas colunas do XLSX, em texto puro — para abrir em qualquer ferramenta." />
    @else
        <a href="{{ route('app.planos') }}" data-link
           onclick="document.getElementById('{{ $modalId }}').classList.add('hidden')"
           class="flex w-full items-start gap-3 rounded border border-dashed border-gray-300 px-4 py-3 text-left transition-colors hover:bg-gray-50">
            <span class="mt-0.5 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="#9ca3af" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 5a2 2 0 012-2h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 13h6M9 17h6"/>
                </svg>
            </span>
            <span class="min-w-0">
                <span class="block text-sm font-semibold text-gray-500">Texto separado por ponto e vírgula (.csv) — depende do plano</span>
                <span class="block text-[12px] text-gray-500">Ver planos. O PDF acima sai em qualquer plano.</span>
            </span>
        </a>
    @endif
</x-export-menu>
