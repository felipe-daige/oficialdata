@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Equipe'])

@section('acao')
    <a class="primary" id="add" href="{{ route('app.equipe.index', ['convidar' => 1]) }}#team-invite-email" aria-label="Convidar membro"><span data-icon="plus"></span>Convidar<span class="studioWide">membro</span></a>
@endsection

@section('resumo')
    <b>{{ $members->count() }}</b> {{ $members->count() === 1 ? 'membro' : 'membros' }}
    <a href="{{ route('app.equipe.index') }}" class="link">Gerenciar equipe</a>
@endsection

@section('painel')
    <div class="reportList">
        @foreach($members as $member)
            <article>
                <div class="reportTarget">
                    <span class="ico">{{ mb_strtoupper(mb_substr($member->user->name, 0, 1)) }}</span>
                    <div>
                        <h2 data-titulo-estudio>{{ $member->user->name }} {{ $member->user->sobrenome }}</h2>
                        <small>{{ $member->user->email }}</small>
                    </div>
                </div>
                <div>{{ $roles[$member->papel] ?? $member->papel }}</div>
                <a class="secondary" href="{{ route('app.equipe.membro', $member->id) }}">Ver atividade</a>
            </article>
        @endforeach
    </div>
    @if($invitations->isNotEmpty())
        <h2>Convites pendentes</h2>
        <div class="reportList">
            @foreach($invitations as $convite)
                <article>
                    <b>{{ $convite->email }}</b>
                    <div>{{ $roles[$convite->papel] ?? $convite->papel }}</div>
                    <small>Expira {{ $convite->expira_em->locale('pt_BR')->diffForHumans() }}</small>
                </article>
            @endforeach
        </div>
    @endif
@endsection
