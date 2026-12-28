@component('admin.partials.gaveta', ['id' => $gavetaCadastro, 'parametros' => ['editar'], 'titulo' => $usuario ? 'Editar cadastro' : 'Criar conta', 'icone' => 'equipe', 'larga' => true])
@php
    $isEdit = isset($usuario) && $usuario;
    $u = $usuario;
@endphp

<form method="POST" action="{{ $isEdit ? route('app.admin.usuarios.update', $u->id) : route('app.admin.usuarios.store') }}" class="adm-form">
    @csrf
    <input type="hidden" name="_gaveta" value="{{ $gavetaCadastro }}">
    @if($isEdit)
        @method('PUT')
    @endif

    {{-- 1. Conta --}}
    <div class="bloco adm-item">
        <div class="bt">
            <h2 class="text-lg font-bold text-gray-900">Conta</h2>
            <p class="rt">Dados de acesso e identificação.</p>
        </div>
        <div class="adm-form">
            <div class="adm-dois adm-campos">
                <label>Nome
                    <input name="name" value="{{ old('name', $u->name ?? '') }}" required>
                </label>
                <label>Sobrenome
                    <input name="sobrenome" value="{{ old('sobrenome', $u->sobrenome ?? '') }}" required>
                </label>
                <label>E-mail
                    <input type="email" name="email" value="{{ old('email', $u->email ?? '') }}" required>
                </label>
                <label>Telefone
                    <input name="telefone" value="{{ old('telefone', $u->telefone ?? '') }}" required>
                </label>
                <div>
                    <label>{{ $isEdit ? 'Nova senha' : 'Senha inicial' }}</label>
                    <input type="password" name="password" {{ $isEdit ? '' : 'required' }} autocomplete="new-password">
                    @if($isEdit)
                        <p class="rt mt-1">Deixe em branco para manter a senha atual.</p>
                    @endif
                </div>
                @if(! $isEdit)
                    <label>Saldo inicial (R$)
                        <input type="number" step="0.01" min="0" name="credits" value="{{ old('credits', 0) }}" required>
                    </label>
                @endif
            </div>

            {{-- Flags de conta: as sensíveis com destaque --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 pt-1">
                @foreach([
                    'email_verified' => ['E-mail verificado', (bool) ($u->email_verified_at ?? false), false],
                    'marketing_opt_in' => ['Marketing opt-in', (bool) ($u->marketing_opt_in ?? false), false],
                    'is_admin' => ['Operador admin', (bool) ($u->is_admin ?? false), true],
                    'bloqueado' => ['Acesso bloqueado', (bool) ($u->bloqueado_em ?? false), true],
                ] as $field => [$txt, $checked, $sensivel])
                    <label class="adm-caixa">
                        <input type="hidden" name="{{ $field }}" value="0">
                        <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $checked)) class="h-4 w-4 rounded border-gray-300">
                        <span class="{{ $sensivel ? 'text-gray-900 font-medium' : 'text-gray-700' }}">{{ $txt }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    </div>

    {{-- 2. Perfil comercial --}}
    <div class="bg-white rounded border border-gray-300 border-l-2 overflow-hidden" style="border-left-color:var(--ui-action)">
        <div class="bt">
            <h2 class="text-lg font-bold text-gray-900">Perfil comercial</h2>
            <p class="rt">Dados de segmentação (não afetam entitlements).</p>
        </div>
        <div class="p-4 adm-dois">
            <label>Empresa
                <input name="empresa" value="{{ old('empresa', $u->empresa ?? '') }}">
            </label>
            <label>CNPJ
                <input name="cnpj" value="{{ old('cnpj', $u->cnpj ?? '') }}">
            </label>
            <div>
                {{-- Único lugar onde o CPF muda depois de salvo: no perfil ele trava (2026-11-20). --}}
                <label>CPF</label>
                <input name="cpf" inputmode="numeric" placeholder="000.000.000-00" value="{{ old('cpf', ($u->cpf ?? null) ? \App\Support\Cpf::formatar($u->cpf) : '') }}">
            </div>
            <label>Cargo
                <input name="cargo" value="{{ old('cargo', $u->cargo ?? '') }}">
            </label>
            <div>
                <label>Faturamento anual</label>
                <select name="faturamento_anual">
                    <option value="">Não informado</option>
                    @foreach($faturamentos as $key => $txt)
                        <option value="{{ $key }}" @selected(old('faturamento_anual', $u->faturamento_anual ?? '') === $key)>{{ $txt }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label>Consultas por mês</label>
                <select name="volume_consultas_mes">
                    <option value="">Não informado</option>
                    @foreach($volumes as $key => $txt)
                        <option value="{{ $key }}" @selected(old('volume_consultas_mes', $u->volume_consultas_mes ?? '') === $key)>{{ $txt }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label>Desafio principal</label>
                <select name="desafio_principal">
                    <option value="">Não informado</option>
                    @foreach($desafios as $key => $txt)
                        <option value="{{ $key }}" @selected(old('desafio_principal', $u->desafio_principal ?? '') === $key)>{{ $txt }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label>Desafio secundário</label>
                <select name="desafio_secundario">
                    <option value="">Não informado</option>
                    @foreach($desafios as $key => $txt)
                        <option value="{{ $key }}" @selected(old('desafio_secundario', $u->desafio_secundario ?? '') === $key)>{{ $txt }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    {{-- 3. Preferências e auditoria --}}
    <div class="bg-white rounded border border-gray-300 border-l-2 overflow-hidden" style="border-left-color:var(--ui-tint-green-text)">
        <div class="bt">
            <h2 class="text-lg font-bold text-gray-900">Preferências e auditoria</h2>
            <p class="rt">Notificações e ações administrativas.</p>
        </div>
        <div class="adm-form">
            <div class="adm-dois adm-campos">
                @foreach([
                    'alertas_operacionais' => ['Alertas operacionais', (bool) ($u->alertas_operacionais ?? true), false],
                    'alertas_monitoramento' => ['Alertas de monitoramento', (bool) ($u->alertas_monitoramento ?? true), false],
                    'resumo_periodico' => ['Resumo periódico', (bool) ($u->resumo_periodico ?? true), false],
                    'avisos_admin_email' => ['E-mails de aviso do admin (plantão)', (bool) ($u->avisos_admin_email ?? true), false],
                    'force_terms_reaccept' => ['Forçar reaceite legal no próximo acesso', false, true],
                ] as $field => [$txt, $checked, $sensivel])
                    <label class="adm-caixa">
                        <input type="hidden" name="{{ $field }}" value="0">
                        <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $checked)) class="h-4 w-4 rounded border-gray-300">
                        <span class="{{ $sensivel ? 'text-gray-900 font-medium' : 'text-gray-700' }}">{{ $txt }}</span>
                    </label>
                @endforeach
            </div>
            <div>
                <label>Motivo (trilha administrativa)</label>
                <input name="motivo" value="{{ old('motivo') }}" required maxlength="500" placeholder="Ex.: ajuste solicitado pelo suporte">
                <p class="rt mt-1">Registrado em <code>admin_action_logs</code>.</p>
            </div>
        </div>
    </div>

    <button type="submit" class="odBotao principal">{{ $isEdit ? 'Salvar usuário' : 'Criar usuário' }}</button>
</form>
@endcomponent
