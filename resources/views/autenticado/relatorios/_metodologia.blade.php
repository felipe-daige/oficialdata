<details id="rel-metodologia" class="rel-card" hidden>
    <summary class="rel-card__nome">Metodologia e limites</summary>
    <div class="rel-col rel-ajuda" style="margin-top:16px;">
        <p>O relatório retrata as fontes consultadas na data da emissão. Ausência de registro não comprova ausência de dívida, processo ou patrimônio. Confira identidade, homônimos e documentos originais.</p>
        <div data-metodologia-tipo="essencial completo">
            <p>A classificação oficial segue regras: sanções, falência ou recuperação judicial, cadastro irregular e certidão criminal positiva indicam alto risco. Processos, protestos, dívidas, certidões inconclusivas e fontes sem resposta indicam atenção. Dados privados não alteram essa classificação.</p>
            <p>A pesquisa processual tem limite de {{ (int) config('relatorios.paginas_max_por_tribunal', 20) }} páginas por tribunal; a cobertura efetivamente recebida consta do PDF. Score não equivale a negativação e renda presumida não comprova renda.</p>
        </div>
        <div data-metodologia-tipo="inquilino">
            <p>O parecer considera renda, aluguel, crédito, cadastro e processos de locação. A referência de renda é {{ (int) config('relatorios.inquilino.renda_minima_multiplo', 3) }} aluguéis. Renda presumida é estimativa; solicite comprovantes e avalie a garantia.</p>
            @if($fiadorLiberado ?? false)<p>Com fiador, lemos a matrícula do imóvel dele para conferir se ele é dono e se há penhora, hipoteca ou outro ônus, e aplicamos ao fiador a mesma régua de crédito e processos. A leitura é automática e sem fé pública; a matrícula vai anexa ao relatório.</p>@endif
            <p>Despejo ou cobrança de aluguel como réu, negativação de pelo menos um aluguel, score de alto risco, cadastro irregular ou falência indicam alto risco. Renda abaixo da referência, score intermediário, protestos, dívidas, outros processos como réu ou fonte sem resposta exigem atenção. Informação de bureau não substitui consulta formal ao órgão de proteção ao crédito.</p>
        </div>
        <div data-metodologia-tipo="imovel">
            <p>A leitura da matrícula é automática. Só a certidão do cartório tem fé pública; uma visualização não a substitui. Confira titularidade, ônus vigentes e baixas nos atos indicados, além dos documentos dos vendedores e das pendências municipais.</p>
        </div>
        <div data-metodologia-tipo="bens">
            <p>Endereços e vínculos não comprovam propriedade atual ou disponibilidade para penhora. Confira titularidade e ônus em certidão. A pesquisa prévia em cartórios não inclui transcrições anteriores a 1976; ausência de registros não prova ausência de patrimônio.</p>
            <p>{{ \App\Services\Relatorios\BaseProprioBens::AVISO }}</p>
        </div>
        <p>Fontes sem resposta, não consultadas ou de cobertura parcial estão identificadas no relatório. Comprovantes arquivados ficam em Meus Arquivos.</p>
    </div>
</details>
