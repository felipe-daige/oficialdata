{{-- "Endereço mais provável" (17/12/2026): o que as fontes de contato já trouxeram para o mesmo
     CPF, juntado e ordenado pela data em que o bureau viu a pessoa ali. Monta-se em
     EnderecoMaisProvavel; aqui só se desenha, como ficha: cada dado com o seu rótulo
     (EnderecoMaisProvavel::campos), e os outros endereços recentes numa tabela. --}}
@include('autenticado.consulta.partials._endereco-estilo')
@php
    $ep = $enderecoProvavel;
    $p = $ep['principal'];
    $c = $p['campos'] ?? null;
    $ou = fn ($x) => $x === null || $x === '' ? '-' : $x;
    $rua = fn (array $x) => implode(', ', array_filter([$x['logradouro'], $x['numero'], $x['complemento']]));
@endphp
<section class="ep-bloco" data-endereco-provavel aria-label="Endereço mais provável">
    <div class="ep-cab">
        <span class="ep-icone">@include('autenticado.consulta.partials._endereco-icone', ['nome' => 'pino', 'px' => 22])</span>
        <p class="ep-rotulo">Endereço mais provável</p>
        <span class="ep-selo">Visto em {{ $p['visto_em'] }}</span>
    </div>

    @if($c)
        <dl class="ep-campos">
            <div class="ep-c-log"><dt>Logradouro</dt><dd>{{ $c['logradouro'] }}</dd></div>
            <div class="ep-c-num"><dt>Número</dt><dd>{{ $ou($c['numero']) }}</dd></div>
            <div class="ep-c-comp"><dt>Complemento</dt><dd>{{ $ou($c['complemento']) }}</dd></div>
            <div class="ep-c-bai"><dt>Bairro</dt><dd>{{ $ou($c['bairro']) }}</dd></div>
            <div class="ep-c-cid"><dt>Cidade</dt><dd>{{ $ou($c['cidade']) }}</dd></div>
            <div class="ep-c-uf"><dt>UF</dt><dd>{{ $ou($c['uf']) }}</dd></div>
            <div class="ep-c-cep"><dt>CEP</dt><dd>{{ $ou($c['cep']) }}</dd></div>
        </dl>
    @else
        <dl class="ep-campos ep-campos--texto">
            <div><dt>Endereço</dt><dd>{{ $p['endereco'] }}</dd></div>
        </dl>
    @endif

    <ul class="ep-bases">
        <li class="ep-bases__rotulo">Aparece em</li>
        @foreach($p['fontes'] as $fonte)
            <li>@include('autenticado.consulta.partials._endereco-icone', ['nome' => 'certo', 'px' => 14, 'traco' => '2.4']){{ ucfirst($fonte) }}</li>
        @endforeach
    </ul>

    @if(! empty($ep['tambem_recentes']))
        <div class="ep-outros">
            <p class="ep-sub">@include('autenticado.consulta.partials._endereco-icone', ['nome' => 'historico', 'px' => 16])Outros endereços recentes</p>
            <table class="ep-tabela">
                <thead>
                    <tr><th scope="col">Endereço</th><th scope="col">Bairro</th><th scope="col">Cidade</th><th scope="col">CEP</th><th scope="col">Visto em</th></tr>
                </thead>
                <tbody>
                    @foreach($ep['tambem_recentes'] as $outro)
                        @php $oc = $outro['campos'] ?? null; @endphp
                        <tr>
                            <td data-rotulo="Endereço">{{ $oc ? $rua($oc) : $outro['endereco'] }}</td>
                            <td data-rotulo="Bairro">{{ $ou($oc['bairro'] ?? null) }}</td>
                            <td data-rotulo="Cidade">{{ ! empty($oc['cidade']) ? $oc['cidade'].(! empty($oc['uf']) ? '/'.$oc['uf'] : '') : '-' }}</td>
                            <td data-rotulo="CEP">{{ $ou($oc['cep'] ?? null) }}</td>
                            <td data-rotulo="Visto em">{{ $outro['visto_em'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <p class="ep-nota">
        @include('autenticado.consulta.partials._endereco-icone', ['nome' => 'info', 'px' => 16])
        <span>{{ $ep['total'] === 1 ? '1 endereço encontrado' : $ep['total'].' endereços encontrados' }} nas fontes deste CPF. Base privada: confirme por diligência antes de citar.</span>
    </p>
</section>
