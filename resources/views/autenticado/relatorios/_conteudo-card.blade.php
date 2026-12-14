@php
    $nomesConteudo = ['essencial' => 'Essencial', 'completo' => 'Completo', 'bens' => 'Busca de bens', 'inquilino' => 'Inquilino', 'imovel' => 'Compra de imóvel'];
    $nomeConteudo = $nomesConteudo[$tipoConteudo];
    $valorConteudo = fn (float $valor) => 'R$ '.number_format($valor, 2, ',', '.');
@endphp
<button type="button" class="rel-conteudo-abrir" data-rel-conteudo="{{ $tipoConteudo }}" aria-haspopup="dialog" aria-controls="rel-conteudo-modal" aria-describedby="rel-conteudo-dica-{{ $tipoConteudo }}" aria-label="Ver o que inclui o relatório {{ $nomeConteudo }}">
    Ver o que inclui
    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10v1"/></svg>
    <span class="rel-conteudo-dica" id="rel-conteudo-dica-{{ $tipoConteudo }}" role="tooltip">Ver conteúdo e cobertura do {{ $nomeConteudo }}.</span>
</button>
<template id="rel-conteudo-{{ $tipoConteudo }}" data-titulo="{{ $nomeConteudo }}">
    <div class="rel-conteudo-blocos">
        @if(in_array($tipoConteudo, ['essencial', 'completo'], true))
            <section><h3>Inclui</h3><ul class="rel-card__lista">
                <li>Cadastro e vínculos societários.</li>
                <li>Certidões fiscais, trabalhistas e judiciais.</li>
                <li>Processos, dívida ativa, CADIN, protestos e sanções.</li>
                @if($tipoConteudo === 'completo')<li>Score, negativações e cadastro em base de crédito; renda estimada para CPF.</li>@endif
            </ul></section>
            <section><h3>Cobertura</h3><p>1 CPF ou CNPJ e 1 estado. Até {{ (int) config('relatorios.paginas_max_por_tribunal', 20) }} páginas de resultados por tribunal. Certidões, processos e fontes fiscais variam conforme o estado e o documento.</p></section>
            <section class="rel-conteudo-nota"><h3>Para sua análise</h3><p>Dados privados são indícios e não substituem certidões. Fontes sem resposta ficam sinalizadas.</p>@if($tipoConteudo === 'completo')<p>Score não altera a regularidade oficial nem comprova negativação. A renda pode não estar disponível.</p>@endif</section>
            <section><h3>Condições</h3><p>Estados extras e análise de empresas vinculadas são cobrados à parte. Preço conforme seu plano.</p>@if($tipoConteudo === 'completo')<p>Exige finalidade declarada e primeiro depósito de saldo.</p>@endif</section>
        @elseif($tipoConteudo === 'bens')
            <section><h3>Inclui</h3><ul class="rel-card__lista">
                <li>Indícios de imóveis, parcelas rurais, marcas e valores a receber.</li>
                <li>Até {{ (int) config('relatorios.bens.empresas_inclusas', 5) }} empresas vinculadas.</li>
                <li>Base OficialData com data e origem.</li>
            </ul></section>
            <section><h3>Pesquisa em cartórios</h3><p>Opcional. Cada estado soma emolumento + {{ $valorConteudo((float) config('planos.onr.taxas.pesquisa_previa_bens')) }} de serviço, sem desconto do relatório.</p></section>
            <section class="rel-conteudo-nota"><h3>Para sua análise</h3><p>Os achados orientam a busca. A confirmação depende da certidão do cartório.</p></section>
            <section><h3>Condições</h3><p>1 CPF ou CNPJ. Empresa extra: {{ $valorConteudo((float) config('relatorios.bens.precos.empresa_extra', 9.90)) }}, antes do desconto do plano. Matrículas e certidões à parte.</p></section>
        @elseif($tipoConteudo === 'inquilino')
            <section><h3>Inclui</h3><ul class="rel-card__lista">
                <li>Score, negativações e renda estimada para CPF.</li>
                <li>Processos de despejo e cobrança de aluguel.</li>
                <li>Dívida ativa, CADIN e regularidade trabalhista para CNPJ.</li>
                <li>Parecer: aprovar, aprovar com garantia ou alto risco.</li>
                @if($fiadorLiberado ?? false)<li>Fiador opcional: imóvel conferido na matrícula, ônus, crédito e processos do fiador, com sugestão de garantia (+ {{ $valorConteudo((float) config('relatorios.inquilino.precos.fiador', 39)) }} + cartório).</li>@endif
            </ul></section>
            <section><h3>Cobertura</h3><p>1 pretendente (CPF ou CNPJ) e o estado do imóvel. Processos conforme a cobertura do tribunal; estados extras à parte.</p></section>
            <section class="rel-conteudo-nota"><h3>Para sua análise</h3><p>A renda é estimada e pode não estar disponível. Score baixo não comprova negativação.</p></section>
            <section><h3>Condições</h3><p>Exige autorização do pretendente e primeiro depósito de saldo. Preço conforme seu plano.</p></section>
        @elseif($tipoConteudo === 'imovel')
            <section><h3>Inclui</h3><ul class="rel-card__lista">
                <li>Leitura da matrícula por IA: proprietário, transferências e ônus.</li>
                <li>Conferência do vendedor, certidões e processos.</li>
                <li>Checklist de documentos para a compra.</li>
            </ul></section>
            <section><h3>Cobertura</h3><p>1 imóvel e 1 vendedor. Processos e protestos de até {{ (int) config('relatorios.imovel.donos_anteriores_max', 2) }} donos anteriores nos últimos {{ (int) config('relatorios.imovel.donos_anteriores_anos', 5) }} anos. Consultas municipais em São Paulo capital com cadastro do imóvel (SQL), quando disponíveis.</p></section>
            <section class="rel-conteudo-nota"><h3>Para sua análise</h3><p>Confira os apontamentos da IA na matrícula. A análise não substitui certidão atualizada.</p></section>
            <section><h3>Condições</h3><p>Vendedores extras à parte. Matrícula do acervo sem novo emolumento; desconto apenas no relatório. Matrícula nova exige primeiro depósito de saldo.</p></section>
        @endif
    </div>
</template>
