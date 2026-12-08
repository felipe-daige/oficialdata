<div data-contrato-orcamento class="space-y-4 text-sm text-gray-600 leading-relaxed">
    <p>
        Leia <code>data[0].preco.total</code> para saber o valor previsto da consulta.
        <code>header.price</code> é zero porque orçar não cobra.
        <code>preco.motivo</code> é um slug estável para sua integração;
        <code>preco.justificativa</code> é o texto para exibir ao usuário e pode evoluir.
    </p>
    <dl class="space-y-3">
        @foreach ([
            'coberto_pela_cota' => 'A cota cobre a consulta, sem débito de saldo. A execução consumirá as unidades previstas.',
            'fonte_gratuita' => 'A regra de preço aplicada considera a fonte gratuita. Confira se o piso do canal permanece cobrado.',
            'cortesia' => 'Aplica-se uma cortesia comercial. Ela pode continuar sujeita ao piso mínimo da API.',
            'cobranca_avulsa' => 'Aplica-se o preço avulso da consulta no canal API.',
            'preco_negociado' => 'Aplica-se uma condição negociada para a conta.',
            'preco_ao_custo' => 'Aplica-se a condição de preço ao custo da conta, com o piso do canal quando indicado.',
            'somente_emolumentos' => 'A cota cobre o serviço; permanece o emolumento do cartório.',
            'taxa_na_cota' => 'A cota cobre o pedido com a taxa reduzida do plano; soma-se o emolumento do cartório.',
            'taxa_do_plano' => 'Aplica-se a taxa de cartório do plano, com a execução por nossa conta; soma-se o emolumento. O pedido não consome cota.',
            'taxa_integrador' => 'Aplica-se a taxa de cartório de uma assinatura antiga da conta; soma-se o emolumento do cartório.',
            'emolumentos_e_servico' => 'O valor inclui emolumentos do cartório e a cobrança pelo serviço.',
            'faixa_volume' => 'Aplica-se a taxa de cartório da faixa de volume do mês da conta (Padrão, Volume ou Atacado); soma-se o emolumento do cartório. O campo volume_mensal diz em que faixa a conta está.',
        ] as $motivoPreco => $descricaoPreco)
            <div>
                <dt class="font-semibold text-gray-900"><code>{{ $motivoPreco }}</code></dt>
                <dd>{{ $descricaoPreco }}</dd>
            </div>
        @endforeach
    </dl>
    <p>
        Quando <code>preco.piso_minimo_aplicado</code> é <code>true</code>, o mínimo da API
        permanece cobrado. Use sempre <code>preco.total</code>: cortesia, custo zero da origem
        ou plano Gratuito não garantem uma consulta a R$ 0.
    </p>
    <p>
        <code>cota.status</code> informa <code>disponivel</code>, <code>esgotada</code>,
        <code>insuficiente</code> (restam unidades, mas não bastam para a operação),
        <code>fonte_fora_da_cota</code> ou <code>plano_sem_cota</code>.
        <code>cota.restante</code> é a quantidade livre agora; <code>unidades_necessarias</code>
        é o peso da operação e <code>unidades_previstas</code> é o consumo previsto na execução.
        Uma consulta gratuita por outra regra pode ter cota disponível e prever consumo zero.
    </p>
    <p>
        <code>cota.eixo</code> identifica a franquia e <code>cota.limite</code> o limite do ciclo.
        <code>cota.origem</code> distingue <code>plano</code> de <code>trial</code>.
        <code>cota.reservada</code> é sempre <code>false</code>: o orçamento não reserva nem
        consome unidades. Preço, cota e disponibilidade serão revalidados ao executar.
    </p>
    <p>
        Se <code>disponivel</code> for <code>false</code>, leia o <code>motivo_codigo</code>
        e a mensagem <code>motivo</code> da resposta. Nesse caso, <code>preco.total</code>,
        <code>preco.motivo</code>, <code>preco.justificativa</code> e <code>cota</code> vêm
        <code>null</code>. Preço desconhecido não significa gratuidade. Disponibilidade e preço
        também não dispensam saldo ou os demais requisitos da execução.
    </p>
</div>
