{{--
    Gaveta de uma pessoa da equipe (pessoa-<id>): as ações de acesso dela compartilham um
    motivo e um botão por ação; cada botão posta na sua rota (formaction) e a ação volta para a ficha
    do dono. Recebe $pessoa (item de equipe, com o User em 'usuario').
--}}
@php
    $u = $pessoa['usuario'];
    $idGaveta = 'pessoa-'.$pessoa['id'];
    $souEu = auth()->id() === $u->id;
    $ehMarketing = $u->ehMarketing();
    $marketingTravado = $u->is_admin && ! $ehMarketing;
    $entraComo = ! $u->is_admin && ! $souEu && ! $u->bloqueado_em;
    $telefone = \App\Support\TelefoneBr::formatar($u->telefone);
    $ehDono = $pessoa['id'] === $dono->id;
    // Bloquear tira o acesso na hora: pergunta antes (data-confirmar, no admin.js). Desbloquear não.
    $confirmaBloqueio = $u->bloqueado_em ? null : ($ehDono
        ? 'Bloquear a conta de '.$pessoa['nome'].'? O dono e toda a equipe deixam de entrar e consultar.'
        : 'Bloquear '.$pessoa['nome'].'? A pessoa deixa de entrar e consultar.');
@endphp
@component('admin.partials.gaveta', ['id' => $idGaveta, 'titulo' => $pessoa['nome'], 'icone' => 'equipe'])
    <div class="adm-estado">
        <span class="dd">{{ $pessoa['papel'] }}</span>
        <span class="rt">{!! str_replace('@', '<wbr>@', e($u->email)) !!} <span class="nq">{{ $telefone !== '' ? $telefone : 'Sem telefone' }}</span></span>
        <div class="ficha-chips">
            @if ($u->telefone_verificado_em)
                <span class="chip ok">Celular Confirmado em {{ \App\Support\HoraBr::de($u->telefone_verificado_em, 'd/m/Y') }}</span>
            @else
                <span class="chip at">Celular Não Confirmado</span>
            @endif
            @if ($u->exige_celular_em)
                <span class="chip az">Celular Exigido</span>
            @endif
            @if ($u->suspeita_em)
                <span class="chip rs">Suspeita</span>
            @endif
            @if ($u->bloqueado_em)
                <span class="chip rs">Bloqueada desde {{ \App\Support\HoraBr::de($u->bloqueado_em, 'd/m/Y') }}</span>
            @else
                <span class="chip ok">Ativa</span>
            @endif
            @if (! $ehDono && $dono->bloqueado_em)
                <span class="chip rs">Responsável da Conta Bloqueado</span>
            @endif
            @if ($u->is_admin)
                <span class="chip ci">Admin</span>
            @endif
            @if ($ehMarketing)
                <span class="chip ci">Marketing</span>
            @endif
        </div>
        @if ($u->suspeita_em)
            <span class="rt">Suspeita desde {{ \App\Support\HoraBr::de($u->suspeita_em, 'd/m/Y') }}: {{ $u->suspeita_motivo }}</span>
        @endif
    </div>
    <form class="adm-form" id="form-{{ $idGaveta }}" method="post" action="{{ route('app.admin.usuarios.exigir-celular', $u->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="{{ $idGaveta }}">
        @include('admin.cliente.motivo', ['gaveta' => $idGaveta, 'dica' => 'Por que, em uma frase. Vale para o botão que você apertar.'])
        <div class="adm-lista-acoes">
            <button type="submit" class="odBotao" formaction="{{ route('app.admin.usuarios.exigir-celular', $u->id) }}">{{ $u->exige_celular_em ? 'Dispensar a Confirmação de Celular' : 'Exigir Confirmação de Celular' }}</button>
            @unless ($u->telefone_verificado_em)
                <button type="submit" class="odBotao" formaction="{{ route('app.admin.usuarios.confirmar-celular', $u->id) }}">Marcar Celular como Confirmado</button>
            @endunless
            <button type="submit" class="odBotao" formaction="{{ route('app.admin.usuarios.suspeita', $u->id) }}" @disabled($souEu)>{{ $u->suspeita_em ? 'Remover Suspeita' : 'Marcar como Suspeita' }}</button>
            <span class="adm-ajuda">Suspeita exige celular e e-mail confirmados antes de usar o sistema.</span>
            <button type="submit" class="odBotao" formaction="{{ route('app.admin.usuarios.marketing', $u->id) }}" @disabled($marketingTravado)>{{ $ehMarketing ? 'Remover Perfil de Marketing' : 'Definir como Marketing' }}</button>
            @if ($marketingTravado)
                <span class="adm-ajuda">Remova o admin antes: o admin já vê o painel de marketing.</span>
            @endif
            <button type="submit" class="odBotao" formaction="{{ route('app.admin.usuarios.admin', $u->id) }}" @disabled($souEu)>{{ $u->is_admin ? 'Remover Admin' : 'Tornar Admin' }}</button>
            @if ($entraComo)
                <button type="submit" class="odBotao" formaction="{{ route('app.admin.usuarios.impersonar', $u->id) }}">Entrar como {{ trim($u->name) ?: $u->email }}</button>
            @endif
            @if ($souEu)
                <span class="adm-ajuda">Você não pode bloquear, marcar nem mudar a permissão da própria conta.</span>
            @endif
        </div>
        {{-- Separado das alternâncias inofensivas acima: é o único botão que tira o acesso. --}}
        <div class="adm-zona-perigo">
            <span class="rt">Cuidado</span>
            <button type="submit" class="odBotao perigo" formaction="{{ route('app.admin.usuarios.bloquear', $u->id) }}" @if ($confirmaBloqueio) data-confirmar="{{ $confirmaBloqueio }}" @endif @disabled($souEu)>{{ $u->bloqueado_em ? 'Desbloquear' : 'Bloquear' }} {{ $ehDono ? 'a conta' : 'esta pessoa' }}</button>
        </div>
    </form>
    @if (! $souEu && ! $u->is_admin && ! $u->anonimizado_em)
        <button type="button" class="odBotao perigo" data-abrir="anonimizar-{{ $u->id }}">Anonimizar Usuário</button>
    @endif
    @slot('rodape')
        <a class="odBotao" href="{{ route('app.admin.consultas', ['gaveta' => 'trilha', 'user' => $u->id, 'escopo' => 'pessoa']) }}">Ver Trilha da Pessoa</a>
        <a class="odBotao" href="{{ route('app.admin.cliente', ['user' => $u->id, 'editar' => $u->id]) }}">Editar Cadastro</a>
        <button type="button" class="odBotao" data-fechar>Fechar</button>
    @endslot
@endcomponent

@if (! $souEu && ! $u->is_admin && ! $u->anonimizado_em)
    @component('admin.partials.gaveta', ['id' => 'anonimizar-'.$u->id, 'titulo' => 'Anonimizar '.$pessoa['nome'], 'icone' => 'equipe'])
        <form class="adm-form" method="post" action="{{ route('app.admin.usuarios.destroy', $u->id) }}"
              data-confirmar="Anonimizar {{ $pessoa['nome'] }} permanentemente?">
            @csrf
            @method('DELETE')
            <input type="hidden" name="_gaveta" value="anonimizar-{{ $u->id }}">
            <p class="adm-aviso at">Esta ação irreversível anonimiza dados pessoais, bloqueia o acesso e cancela a assinatura local. Os registros fiscais ficam preservados.</p>
            <p class="rt">{{ $u->email }}</p>
            @include('admin.cliente.motivo', ['gaveta' => 'anonimizar-'.$u->id])
            <label>Digite ANONIMIZAR para Confirmar
                <input name="confirmacao" required pattern="ANONIMIZAR" autocomplete="off">
            </label>
            <button class="odBotao perigo" type="submit">Anonimizar Usuário</button>
        </form>
    @endcomponent
@endif
