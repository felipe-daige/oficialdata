@php
    /*
     * Serve as TRÊS APIs do registro de imóveis desde 13/11/2026 (o nome do arquivo ficou da
     * primeira; fixtures de `tests/Frontend` o incluem por esse nome). O que muda entre elas é o
     * corpo do pedido e o que se lê no resultado — a ordem dos quatro passos é a mesma.
     */
    $previa = $spec->chaveFonte() === 'pesquisa_previa_bens';
    $certidao = $spec->chaveFonte() === 'registradores_certidao';
    $corpoExemplo = $previa ? ['cpf_cnpj' => '12345678000190', 'uf' => 'SP', 'imovel_finalidade' => 2] : $spec->exemploRequisicao();
@endphp
<section id="passo-a-passo" class="border border-gray-300 rounded bg-white scroll-mt-[72px]">
    <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-5 py-3 rounded-t">
        <h2 class="{{ $tituloSecao }}">Testar no Postman, passo a passo</h2>
    </div>
    <div class="p-4 sm:p-5 space-y-4 text-sm text-gray-700 leading-relaxed">
        <p><strong>Você faz um pedido e depois busca o resultado pelo protocolo.</strong> {{ $previa ? 'A pesquisa' : 'O pedido' }} continua rodando mesmo depois que a primeira resposta chega. Seu sistema pode fazer esse acompanhamento automaticamente.</p>
        <div>
            <h3 class="font-semibold text-gray-900">1. Configure seu token</h3>
            <p>Use uma conta com acesso à API liberado e assinatura ativa. Crie um token em <a href="{{ rtrim(config('app.url'), '/') }}/app/apis/tokens" class="underline">Meus tokens</a>, com acesso à {{ $spec->nome() }}.</p>
            <p>No Postman, abra <strong>Authorization → Bearer Token</strong> e cole o token. Use essa configuração em todas as requisições abaixo.</p>
            <p>Primeiro envie <code class="font-mono">GET {{ $baseApi }}/v1/token</code>. Uma resposta <code>200</code> confirma o acesso. Esse teste não cobra.</p>
        </div>
        <div>
            <h3 class="font-semibold text-gray-900">2. Confira o preço</h3>
            <p>Envie <code class="font-mono" style="overflow-wrap: anywhere">POST {{ $baseApi }}/v1/orcamento/{{ $spec->slug() }}</code>.</p>
            @if ($previa)
                <p>Em <strong>Body → raw → JSON</strong>, informe os dados abaixo. Troque o documento de exemplo pelo CPF ou CNPJ que deseja pesquisar.</p>
            @else
                <p>Em <strong>Body → raw → JSON</strong>, informe os dados abaixo. Troque os dados de exemplo pelos do imóvel que deseja consultar. O campo <code>cpf_cnpj</code> identifica quem consulta, não o dono do imóvel.</p>
            @endif
            <pre class="font-mono text-xs overflow-x-auto border border-gray-200 rounded p-3">{{ $json($corpoExemplo) }}</pre>
            <p>O orçamento não cobra. Confira <code>data[0].disponivel</code> e <code>data[0].preco.total</code>. Se estiver indisponível, leia <code>motivo</code> e <code>campos_faltando</code> antes de continuar.</p>
            @if ($previa)
                <p>Para cadastrar um CPF novo, inclua também <code>finalidade</code> com um texto que descreva o motivo real da pesquisa. Esse texto é diferente de <code>imovel_finalidade</code>, que informa a finalidade ao cartório.</p>
            @else
                <p>O emolumento muda conforme o cartório. A seção Preço por UF traz a referência de cada estado; o valor do seu pedido é o que o orçamento devolve.</p>
            @endif
        </div>
        <div>
            <h3 class="font-semibold text-gray-900">3. {{ $previa ? 'Inicie a pesquisa' : 'Faça o pedido' }} — este passo cobra</h3>
            <p>Não precisa de script ou identificador extra no Postman. Mantenha o Bearer Token e envie os dados em <strong>Body → raw → JSON</strong>.</p>
            <p>Envie <code class="font-mono" style="overflow-wrap: anywhere">POST {{ $baseApi }}{{ $spec->caminho() }}</code> com o mesmo JSON do orçamento.</p>
            @if ($previa)
                <p>Cada POST inicia uma nova consulta, mesmo com os mesmos dados. Se a resposta se perder, confira o histórico antes de reenviar. Recebeu o protocolo? Use o GET abaixo para acompanhar sem nova cobrança.</p>
            @else
                <p>Envie o POST uma única vez por imóvel. Se a resposta se perder, confira o histórico antes de reenviar: um segundo pedido do mesmo imóvel, com o anterior ainda vigente, é recusado sem cobrança. Recebeu o protocolo? Use o GET abaixo para acompanhar sem nova cobrança.</p>
            @endif
            <p>A resposta <code>202</code> significa que o pedido foi aceito. Dentro de <code>data[0]</code>, você recebe:</p>
            <pre class="font-mono text-xs overflow-x-auto border border-gray-200 rounded p-3">{{ $json($spec->exemploResposta()['data'][0]) }}</pre>
            <ul class="list-disc pl-5 space-y-1">
                <li><code>protocolo</code>: guarde esse número para acompanhar o pedido.</li>
                <li><code>consultar_em</code>: caminho que você deve usar no próximo GET.</li>
                <li><code>intervalo_consulta_segundos</code>: quantos segundos aguardar antes do próximo GET. É uma orientação de espera, não um prazo garantido de entrega. Você não precisa reenviar esse campo.</li>
            </ul>
        </div>
        <div>
            <h3 class="font-semibold text-gray-900">4. Busque o resultado — sem nova cobrança</h3>
            <p>Depois do intervalo indicado, envie o GET abaixo com o mesmo token. Troque <code>4713</code> pelo protocolo recebido no passo 3. O GET não precisa de Body.</p>
            <pre class="font-mono text-xs overflow-x-auto border border-gray-200 rounded p-3">GET {{ $baseApi }}/v1/consultas/4713
Authorization: Bearer SEU_TOKEN</pre>
            <ul class="list-disc pl-5 space-y-1">
                <li><strong><code>code: 202</code>:</strong> ainda está processando. Aguarde o novo <code>intervalo_consulta_segundos</code> e repita o GET no mesmo endereço.</li>
                @if ($certidao)
                    <li><strong><code>estado: em_emissao</code>:</strong> o cartório recebeu o pedido e ainda não emitiu a certidão. O prazo corre em horas úteis; <code>previsao_entrega_em</code> traz a estimativa. Continue repetindo o GET, sem novo POST.</li>
                @endif
                @if ($previa)
                    <li><strong><code>code: 200</code>:</strong> o resultado está em <code>data[0]</code>. Leia os campos da seção Resposta abaixo. Os comprovantes ficam em <code>site_receipts</code>, na raiz do JSON.</li>
                @else
                    <li><strong><code>code: 200</code>:</strong> o resultado está em <code>data[0]</code>. Baixe o PDF pelo endereço em <code>data[0].documento_url</code>, com o mesmo token; o download não cobra. Leia os demais campos na seção Resposta abaixo.</li>
                @endif
                <li><strong><code>code</code> entre 600 e 699:</strong> {{ $previa ? 'a pesquisa' : 'o pedido' }} terminou com uma falha ou restrição. Leia <code>code_message</code> e <code>errors</code>. Esses códigos vêm no corpo, mesmo quando o HTTP é 200.</li>
            </ul>
            <p><strong>Não repita o POST para acompanhar.</strong> Cada GET apenas lê o pedido existente. Se <code>header.billable</code> vier <code>true</code>, ele informa a cobrança do pedido original; não representa outro desconto.</p>
            @if ($previa)
                <p>Guarde o endereço recebido em <code>consultar_em</code>. O <code>protocolo</code> dentro do resultado final é o protocolo do serviço de registro de imóveis e pode ser diferente do número usado para acompanhar a API.</p>
                <p>Se <code>provisorio</code> ou <code>cobertura.leitura_parcial</code> vier <code>true</code>, a pesquisa tem limitações. A ausência de registros nessa resposta não confirma ausência de imóveis.</p>
            @else
                <p>Guarde o endereço recebido em <code>consultar_em</code> e use <code>documento_url</code> para o PDF. O link da origem expira; o nosso continua válido com o seu token.</p>
            @endif
        </div>
        <div>
            <h3 class="font-semibold text-gray-900">Se o Postman mostrar um erro</h3>
            <p><code>401</code>: confira o token. <code>403</code>: confira a liberação da conta, a assinatura e o acesso do token a esta API. <code>402</code>: confira o saldo. <code>422</code>: corrija os campos indicados em <code>errors</code>. <code>429</code>: aguarde o tempo do cabeçalho <code>Retry-After</code>.</p>
            <p>Você também pode importar <a href="{{ $baseApi }}/openapi.json" class="underline">o arquivo OpenAPI</a> no Postman usando <strong>Import → Link</strong>. Depois, configure seu token e os dados {{ $previa ? 'da pesquisa' : 'do pedido' }}.</p>
        </div>
    </div>
</section>
