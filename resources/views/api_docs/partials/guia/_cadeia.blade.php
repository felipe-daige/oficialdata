{{-- A cadeia do registro de imóveis em três passos; verde = fé pública. Usa $temCadeia. --}}
    <table class="g-trilho">
        <tr class="num"><td class="est">1</td><td class="lig"></td><td class="est">2</td><td class="lig"></td><td class="est fe">3</td></tr>
        <tr class="corpo">
        <td class="est">
            <div class="g-est-nome">Pesquisa Prévia</div>
            <div class="g-est-txt">Descobre em quais cartórios de um estado um CPF ou CNPJ aparece em matrícula.</div>
            <div class="g-est-sai">Devolve cartório, município e número da matrícula.</div>
        </td>
        <td class="lig"></td>
        <td class="est">
            <div class="g-est-nome">Visualização de Matrícula</div>
            <div class="g-est-txt">Traz o conteúdo da matrícula: titular, ônus, penhoras, hipotecas e atos.</div>
            <div class="g-est-sai">Para análise e decisão. Sem fé pública.</div>
        </td>
        <td class="lig"></td>
        <td class="est fe">
            <div class="g-est-nome">Certidão de Inteiro Teor</div>
            <div class="g-est-txt">O mesmo conteúdo, emitido e assinado digitalmente pelo cartório.</div>
            <div class="g-est-sai fe">Com fé pública: vale perante terceiros.</div>
        </td>
        </tr>
    </table>
    <p class="g-nota">Os passos são independentes: quem já sabe o cartório e a matrícula começa no passo 2 ou no 3.@if($temCadeia) A Certidão de Cadeia Dominial, com a sequência de proprietários, completa o conjunto.@endif</p>
