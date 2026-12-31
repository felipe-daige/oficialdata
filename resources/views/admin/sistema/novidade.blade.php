{{--
    Gaveta novidade: o editor de /app/admin/novidades, com os mesmos campos. Nova posta em
    app.admin.novidades.store; existente em app.admin.novidades.update (PUT). Com _gaveta=novidade,
    o controller de lá volta para a lista desta tela; erro de validação volta para cá.
--}}
@php
    $registroNovidade = $novidade['registro'];
@endphp
@component('admin.partials.gaveta', ['id' => 'novidade', 'parametros' => ['novidade'], 'titulo' => $registroNovidade ? 'Editar Novidade' : 'Nova Novidade', 'icone' => 'estrela'])
    <form class="adm-form" id="form-novidade" method="post" action="{{ $registroNovidade ? route('app.admin.novidades.update', $registroNovidade) : route('app.admin.novidades.store') }}">
        @csrf
        @if ($registroNovidade)
            @method('PUT')
        @endif
        <input type="hidden" name="_gaveta" value="novidade">
        @if ($registroNovidade)
            <p class="adm-nota">{{ $registroNovidade->publicada ? 'Publicada em '.\App\Support\HoraBr::de($registroNovidade->publicado_em).'. A alteração aparece na hora.' : 'Rascunho. Publique pela lista de novidades.' }}</p>
        @endif
        <label>Título
            <input type="text" name="titulo" maxlength="150" required value="{{ $velho('novidade', 'titulo', $registroNovidade?->titulo) }}">
        </label>
        <label>Tipo
            <select name="tipo">
                @foreach (\App\Models\Novidade::TIPOS as $chaveTipo => $tipoNovidade)
                    <option value="{{ $chaveTipo }}" @selected($velho('novidade', 'tipo', $registroNovidade?->tipo) === $chaveTipo)>{{ $tipoNovidade['rotulo'] }}</option>
                @endforeach
            </select>
        </label>
        <label>Resumo
            <input type="text" name="resumo" maxlength="255" required value="{{ $velho('novidade', 'resumo', $registroNovidade?->resumo) }}">
            <span class="adm-ajuda">A linha que o painel mostra.</span>
        </label>
        <label>Detalhe, Opcional
            <textarea name="conteudo" rows="4" maxlength="5000">{{ $velho('novidade', 'conteudo', $registroNovidade?->conteudo) }}</textarea>
        </label>
        <label>Link "Saiba Mais", Opcional
            <input type="text" name="url" maxlength="255" placeholder="/app/consultas" value="{{ $velho('novidade', 'url', $registroNovidade?->url) }}">
            <span class="adm-ajuda">Caminho do app ou endereço completo. Link externo abre em outra aba.</span>
        </label>
        @unless ($registroNovidade)
            <label class="adm-caixa">
                <input type="checkbox" name="publicar_agora" value="1" @checked($velho('novidade', 'publicar_agora'))>
                <span>Publicar Agora<span class="adm-ajuda">Sem marcar, fica como rascunho.</span></span>
            </label>
        @endunless
    </form>
    @slot('rodape')
        <a class="odBotao" href="{{ route('app.admin.sistema', ['gaveta' => 'novidades']) }}">Voltar à Lista</a>
        <button type="submit" class="odBotao principal" form="form-novidade">{{ $registroNovidade ? 'Salvar Alterações' : 'Salvar' }}</button>
    @endslot
@endcomponent
