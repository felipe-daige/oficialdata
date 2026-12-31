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

    Variáveis: $filtros, $context, $membroUserId (opcional — fixa o export numa pessoa)
--}}
@php
    $membroUserId = $membroUserId ?? $filtros['membro'];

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

<x-export-menu :id="$modalId" titulo="Trilha" descricao="Segue os filtros da tela">
    <x-export-option format="pdf" path="{{ route('app.equipe.atividade.exportar-pdf', [], false) }}"
        :query="$queryFixa" :extras="$extras" descricao="Quem fez o quê, quando e de onde" />
    <x-export-option format="xlsx" path="{{ route('app.equipe.atividade.exportar-xlsx', [], false) }}"
        :query="$queryFixa" :extras="$extras" :bloqueado="! $podeExcel" descricao="Com rota, status e dispositivo" />
    <x-export-option format="csv" path="{{ route('app.equipe.atividade.exportar-csv', [], false) }}"
        :query="$queryFixa" :extras="$extras" :bloqueado="! $podeCsv" descricao="Mesmas colunas, texto puro" />
</x-export-menu>
