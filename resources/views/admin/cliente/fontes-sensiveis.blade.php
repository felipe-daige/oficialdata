{{--
    Gaveta fontes-sensiveis (app.admin.usuarios.fontes-sensiveis): o formulário manda o estado final
    das caixas, então desmarcar revoga no mesmo ato. As caixas são as fontes com liberação por conta
    (FonteSensivel::chavesDoEixo); as marcadas são as de accounts.fontes_sensiveis_liberadas.
--}}
@php
    $marcadas = old('_gaveta') === 'fontes-sensiveis' ? (array) old('fontes', []) : $fontes_sensiveis;
@endphp
@component('admin.partials.gaveta', ['id' => 'fontes-sensiveis', 'titulo' => 'Fontes sensíveis', 'icone' => 'escudo'])
    <form class="adm-form" id="form-fontes-sensiveis" method="post" action="{{ route('app.admin.usuarios.fontes-sensiveis', $dono->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="fontes-sensiveis">
        <p class="adm-nota">Dado pessoal de terceiro. O que ficar desmarcado é revogado no mesmo ato; a equipe da conta herda a liberação.</p>
        <div class="adm-caixas">
            @forelse ($fontes_opcoes as $opcao)
                <label class="adm-caixa">
                    <input type="checkbox" name="fontes[]" value="{{ $opcao['chave'] }}" @checked(in_array($opcao['chave'], $marcadas, true))>
                    <span>{{ $opcao['nome'] }}<span class="adm-ajuda">{{ $opcao['chave'] }}@if ($opcao['liberada_em']) · liberada em {{ \App\Support\HoraBr::de($opcao['liberada_em'], 'd/m/Y') }}@endif</span></span>
                </label>
            @empty
                <p class="adm-nota">Nenhuma fonte sensível ligada no ambiente.</p>
            @endforelse
        </div>
        @include('admin.cliente.motivo', ['gaveta' => 'fontes-sensiveis', 'dica' => 'Termo assinado, contrato ou caso. Fica na trilha do admin.'])
    </form>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Cancelar</button>
        <button type="submit" class="odBotao principal" form="form-fontes-sensiveis">Salvar fontes sensíveis</button>
    @endslot
@endcomponent
