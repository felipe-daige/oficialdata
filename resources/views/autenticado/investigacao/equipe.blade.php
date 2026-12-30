@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Equipe'])

@push('painel-head')
    <script id="equipeAssets" defer src="/js/estudio-equipe.js?v={{ filemtime(public_path('js/estudio-equipe.js')) }}"
        data-papeis="{{ json_encode($papeis) }}" data-padroes="{{ json_encode($padroes) }}"></script>
@endpush

@section('acao')
    <button type="button" class="odBotao principal principalEmbaixo" id="add" data-convidar aria-label="Convidar Pessoa" aria-haspopup="dialog"><span data-icon="plus"></span>Convidar Pessoa</button>
@endsection

@section('resumo')
    <b>{{ $vagas['usadas'] }}</b> de <b>{{ $vagas['total'] }}</b> {{ $vagas['total'] === 1 ? 'acesso usado' : 'acessos usados' }}
@endsection

@section('painel')
    <div id="listaEquipe">
        <div class="odItens">
            @foreach($members as $member)
                <article class="odItem">
                    <span data-letras="{{ $nome = trim($member->user->name.' '.$member->user->sobrenome) }}"></span>
                    <div class="odItemTexto">
                        <b>{{ $nome }}</b>
                        <small>{{ $member->user->email }}</small>
                    </div>
                    <span class="odChip">{{ $roles[$member->papel] ?? $member->papel }}</span>
                    <a class="odBotao" href="{{ route('app.equipe.membro', $member->id) }}" data-membro="{{ $member->id }}" aria-haspopup="dialog" aria-label="Abrir {{ $nome }}">Abrir</a>
                </article>
            @endforeach
        </div>
        @if($invitations->isNotEmpty())
            <h2 class="odTituloLista">Convites Enviados</h2>
            <div class="odItens">
                @foreach($invitations as $convite)
                    <article class="odItem">
                        <span class="ico" data-categoria="convite"></span>
                        <div class="odItemTexto">
                            <b>{{ $convite->email }}</b>
                            <small>Vale até {{ $convite->expira_em->timezone('America/Sao_Paulo')->format('d/m/Y') }}</small>
                        </div>
                        <span class="odChip">{{ $roles[$convite->papel] ?? $convite->papel }}</span>
                        <button type="button" class="odBotao apagar" data-cancelar-convite="{{ $convite->id }}" aria-label="Cancelar Convite de {{ $convite->email }}">Cancelar</button>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
@endsection
