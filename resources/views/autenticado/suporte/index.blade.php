@php
    $supportCategories = $supportCategories ?? [];
    $prefillContext = $prefillContext ?? [];

    $hasErrorContext = filled($prefillContext['contexto'] ?? null)
        || filled($prefillContext['url_origem'] ?? null)
        || filled($prefillContext['mensagem_erro'] ?? null);

    $fieldClass = 'block w-full rounded border bg-white px-3 py-2.5 text-sm text-gray-900 shadow-sm outline-none transition placeholder:text-gray-400 focus:border-blue-700 focus:ring-2 focus:ring-blue-100';
@endphp

<link rel="stylesheet" href="/css/estudio-conta.css?v={{ filemtime(public_path('css/estudio-conta.css')) }}">
<script defer src="/js/suporte-atendimentos.js?v={{ filemtime(public_path('js/suporte-atendimentos.js')) }}"></script>
<div class="min-h-screen bg-gray-100" id="suporte-container">
    <div class="w-full px-4 py-4 sm:px-6 sm:py-8 lg:px-8">
        <section class="mb-5 rounded bg-white p-4 text-gray-900">
            <h2 class="mb-3 text-lg font-semibold">Seus Atendimentos</h2>
            <div data-sup-legado data-base="{{ request()->routeIs('portal.api.*') ? '/suporte/atendimentos' : '/app/suporte/atendimentos' }}" data-inicial="{{ request()->integer('atendimento') }}"></div>
        </section>
        {{-- A faixa dá à tela uma âncora clara e concentra o canal imediato sem competir com o formulário. --}}
        <header class="mb-5 overflow-hidden rounded" style="background-color: var(--ui-action)">
            <div class="flex flex-col gap-4 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded border"
                          style="background-color: rgba(255,255,255,0.12); border-color: rgba(255,255,255,0.2)">
                        <svg aria-hidden="true" class="h-5 w-5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 13v-1a8 8 0 0 1 16 0v1M4 13a2 2 0 0 1 2-2h1v7H6a2 2 0 0 1-2-2v-3Zm16 0a2 2 0 0 0-2-2h-1v7h1a2 2 0 0 0 2-2v-3Zm0 3v1a3 3 0 0 1-3 3h-3" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <h1 class="text-lg font-bold text-white sm:text-xl">Central de suporte</h1>
                        <p class="mt-0.5 max-w-2xl text-sm leading-relaxed" style="color: #bfd4ec">
                            Conte o que aconteceu e envie o contexto para nossa equipe analisar.
                        </p>
                    </div>
                </div>

                {{-- Link externo não usa data-link: o interceptor da SPA só navega rotas /app/*. --}}
                <a href="{{ config('support.whatsapp_url') }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="auth-control inline-flex items-center justify-center gap-2 whitespace-nowrap rounded text-sm transition-opacity hover:opacity-90"
                   style="background-color: var(--ui-surface); color: var(--ui-action); font-weight: 700">
                    <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.5 11.8a8.5 8.5 0 0 1-12.6 7.4L3.5 20.5l1.3-4.3A8.5 8.5 0 1 1 20.5 11.8Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.3 8.1c.2-.5.4-.5.7-.5h.5l.8 2c.1.3.1.5-.1.7l-.6.7c-.2.2-.1.4 0 .6.6 1.1 1.4 1.9 2.5 2.5.2.1.4.2.6 0l.8-1c.2-.2.4-.3.7-.2l1.9.9c.3.1.5.2.5.4 0 .3-.2 1.4-.8 1.9-.5.5-1.2.8-2 .7-1.1-.1-2.7-.6-4.5-2.2-1.5-1.3-2.5-3-2.8-4.1-.3-1 .1-1.8.4-2.2.2-.2.3-.3.4-.5Z" />
                    </svg>
                    Conversar no WhatsApp
                </a>
            </div>
        </header>

        @if(session('support_success'))
            <div class="mb-5 flex items-start gap-3 rounded border px-4 py-3"
                 style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border)" role="status">
                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-white"
                      style="background-color: #059669">
                    <svg aria-hidden="true" class="h-3 w-3" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m5 10 3 3 7-7" />
                    </svg>
                </span>
                <div>
                    <p class="text-sm font-semibold" style="color: var(--ui-tint-green-text)">Atendimento registrado</p>
                    <p class="mt-0.5 text-sm" style="color: var(--ui-tint-green-text)">{{ session('support_success') }}</p>
                </div>
            </div>
        @endif

        @if($hasErrorContext)
            <section class="mb-5 overflow-hidden rounded border border-gray-300 bg-white border-l-4"
                     style="border-left-color: var(--ui-tint-amber-text)" aria-labelledby="contexto-erro-titulo">
                <div class="flex items-start gap-3 border-b border-gray-200 bg-gray-50 px-4 py-3">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded"
                          style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">
                        <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 4.3 2.6 18a2 2 0 0 0 1.8 3h15.2a2 2 0 0 0 1.8-3L13.7 4.3a2 2 0 0 0-3.4 0Z" />
                        </svg>
                    </span>
                    <div>
                        <h2 id="contexto-erro-titulo" class="text-sm font-semibold text-gray-900">Contexto anexado automaticamente</h2>
                        <p class="mt-0.5 text-sm leading-relaxed text-gray-500">Você veio de uma tela com erro. Estes dados seguirão junto com a solicitação.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 divide-y divide-gray-200 lg:grid-cols-3 lg:divide-x lg:divide-y-0">
                    <div class="min-w-0 px-4 py-3">
                        <p class="text-base font-semibold text-gray-900">Tela ou operação</p>
                        <p class="mt-1 text-sm text-gray-700">{{ $prefillContext['contexto'] ?: 'Não informado' }}</p>
                    </div>
                    <div class="min-w-0 px-4 py-3 lg:col-span-2">
                        <p class="text-base font-semibold text-gray-900">Endereço de origem</p>
                        <p class="mt-1 break-all font-mono text-sm text-gray-600">{{ $prefillContext['url_origem'] ?: 'Não informado' }}</p>
                    </div>
                </div>

                @if(!empty($prefillContext['mensagem_erro']))
                    <div class="border-t border-gray-200 px-4 py-3">
                        <p class="text-base font-semibold text-gray-900">Mensagem recebida</p>
                        <p class="mt-1.5 text-sm leading-relaxed text-gray-700">{{ $prefillContext['mensagem_erro'] }}</p>
                    </div>
                @endif
            </section>
        @endif

        <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-12">
            <main class="xl:col-span-8">
                <form method="POST" action="{{ \App\Support\Api\PortalApi::rota('app.suporte.store') }}"
                      class="overflow-hidden rounded border border-gray-300 bg-white" aria-labelledby="abrir-atendimento-titulo">
                    @csrf

                    <input type="hidden" name="contexto" value="{{ $prefillContext['contexto'] }}">
                    <input type="hidden" name="url_origem" value="{{ $prefillContext['url_origem'] }}">
                    <input type="hidden" name="mensagem_erro" value="{{ $prefillContext['mensagem_erro'] }}">

                    <div class="flex items-start justify-between gap-4 border-b border-gray-200 bg-gray-50 px-4 py-3 sm:px-5">
                        <div>
                            <h2 id="abrir-atendimento-titulo" class="text-sm font-semibold text-gray-900">Abrir atendimento</h2>
                            <p class="mt-0.5 text-sm text-gray-500">Os campos marcados com <span aria-hidden="true" style="color: var(--ui-tint-red-text)">*</span><span class="sr-only">asterisco</span> são obrigatórios.</p>
                        </div>
                        <span class="hidden rounded border px-2 py-1 text-sm font-semibold sm:inline-flex"
                              style="background-color: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                            Sem custo
                        </span>
                    </div>

                    <div class="space-y-5 p-4 sm:p-5">
                        <div>
                            <label for="categoria" class="mb-1.5 block text-sm font-semibold text-gray-700">
                                Categoria <span aria-hidden="true" style="color: var(--ui-tint-red-text)">*</span>
                            </label>
                            <select id="categoria" name="categoria" required aria-describedby="categoria-ajuda"
                                    class="{{ $fieldClass }} {{ $errors->has('categoria') ? 'border-red-500 focus:border-red-600 focus:ring-red-100' : 'border-gray-300' }}">
                                @foreach($supportCategories as $value => $label)
                                    <option value="{{ $value }}" @selected(($prefillContext['categoria'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p id="categoria-ajuda" class="mt-1.5 text-sm text-gray-500">Ajuda a encaminhar sua solicitação para o atendimento certo.</p>
                            @error('categoria')
                                <p class="mt-1.5 flex items-center gap-1.5 text-sm font-medium text-red-700" role="alert">
                                    <span aria-hidden="true">●</span> {{ $message }}
                                </p>
                            @enderror
                        </div>

                        <div>
                            <label for="assunto" class="mb-1.5 block text-sm font-semibold text-gray-700">
                                Assunto <span aria-hidden="true" style="color: var(--ui-tint-red-text)">*</span>
                            </label>
                            <input id="assunto" name="assunto" type="text" required maxlength="150"
                                   value="{{ $prefillContext['assunto'] }}"
                                   placeholder="Resuma em uma frase o que você precisa"
                                   autocomplete="off"
                                   class="{{ $fieldClass }} {{ $errors->has('assunto') ? 'border-red-500 focus:border-red-600 focus:ring-red-100' : 'border-gray-300' }}">
                            @error('assunto')
                                <p class="mt-1.5 flex items-center gap-1.5 text-sm font-medium text-red-700" role="alert">
                                    <span aria-hidden="true">●</span> {{ $message }}
                                </p>
                            @enderror
                        </div>

                        <div>
                            <div class="mb-1.5 flex items-end justify-between gap-3">
                                <label for="mensagem" class="block text-sm font-semibold text-gray-700">
                                    Descrição <span aria-hidden="true" style="color: var(--ui-tint-red-text)">*</span>
                                </label>
                                <span class="text-sm text-gray-500">Até 2.000 caracteres</span>
                            </div>
                            <textarea id="mensagem" name="mensagem" rows="9" required maxlength="2000"
                                      aria-describedby="mensagem-ajuda"
                                      placeholder="Explique o que tentou fazer, o que esperava acontecer e o que apareceu na tela."
                                      class="{{ $fieldClass }} min-h-48 resize-y leading-relaxed {{ $errors->has('mensagem') ? 'border-red-500 focus:border-red-600 focus:ring-red-100' : 'border-gray-300' }}">{{ $prefillContext['mensagem'] }}</textarea>
                            <p id="mensagem-ajuda" class="mt-1.5 text-sm leading-relaxed text-gray-500">Não inclua senhas, tokens ou dados bancários na mensagem.</p>
                            @error('mensagem')
                                <p class="mt-1.5 flex items-center gap-1.5 text-sm font-medium text-red-700" role="alert">
                                    <span aria-hidden="true">●</span> {{ $message }}
                                </p>
                            @enderror
                        </div>
                    </div>

                    <div class="flex flex-col gap-3 border-t border-gray-200 bg-gray-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <p class="flex items-center gap-2 text-sm text-gray-500">
                            <svg aria-hidden="true" class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20Zm0-14v4m0 4h.01" />
                            </svg>
                            Você receberá o retorno no e-mail da sua conta.
                        </p>
                        <button type="submit"
                                class="auth-control inline-flex w-full items-center justify-center gap-2 rounded text-sm text-white transition-opacity hover:opacity-90 sm:w-auto"
                                style="background-color: var(--ui-action); font-weight: 700">
                            Enviar solicitação
                            <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6" />
                            </svg>
                        </button>
                    </div>
                </form>
            </main>

            <aside class="space-y-5 xl:col-span-4" aria-label="Informações de atendimento">
                <section class="overflow-hidden rounded border border-gray-300 bg-white">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-2.5">
                        <h2 class="text-base font-semibold text-gray-900">Canais de atendimento</h2>
                    </div>
                    <div class="divide-y divide-gray-200">
                        <a href="{{ config('support.whatsapp_url') }}" target="_blank" rel="noopener noreferrer"
                           class="group flex items-center gap-3 px-4 py-4 transition-colors hover:bg-gray-50">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded"
                                  style="background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text)">
                                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.5 11.8a8.5 8.5 0 0 1-12.6 7.4L3.5 20.5l1.3-4.3A8.5 8.5 0 1 1 20.5 11.8Z" />
                                </svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-gray-900">WhatsApp</span>
                                <span class="block text-sm text-gray-500">{{ config('support.telefone') }}</span>
                            </span>
                            <svg aria-hidden="true" class="h-4 w-4 text-gray-400 transition-transform group-hover:translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6" />
                            </svg>
                        </a>

                        <a href="mailto:{{ \App\Support\Marca::emailSuporte() }}"
                           class="group flex items-center gap-3 px-4 py-4 transition-colors hover:bg-gray-50">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded"
                                  style="background-color: var(--ui-tint-action-bg); color: var(--ui-action)">
                                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 6.5h18v11H3v-11Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4 7.5 8 6 8-6" />
                                </svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-gray-900">E-mail</span>
                                <span class="block truncate text-sm text-gray-500">{{ \App\Support\Marca::emailSuporte() }}</span>
                            </span>
                            <svg aria-hidden="true" class="h-4 w-4 text-gray-400 transition-transform group-hover:translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6" />
                            </svg>
                        </a>
                    </div>
                </section>

                <section class="overflow-hidden rounded border border-gray-300 bg-white">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-2.5">
                        <h2 class="text-base font-semibold text-gray-900">Para resolver mais rápido</h2>
                    </div>
                    <div class="px-4 py-4">
                        <ol class="space-y-4">
                            @foreach([
                                ['Diga o que tentou fazer', 'Informe a tela e a ação que iniciou o problema.'],
                                ['Descreva o resultado', 'Conte o que apareceu e se acontece novamente.'],
                                ['Anexe o contexto', 'Inclua horário, documento ou protocolo quando houver.'],
                            ] as $index => [$title, $description])
                                <li class="flex items-start gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-sm font-bold"
                                          style="background-color: var(--ui-tint-action-bg); color: var(--ui-action)">
                                        {{ $index + 1 }}
                                    </span>
                                    <span>
                                        <span class="block text-sm font-semibold text-gray-800">{{ $title }}</span>
                                        <span class="mt-0.5 block text-sm leading-relaxed text-gray-500">{{ $description }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </section>

                <div class="rounded border border-gray-300 bg-white px-4 py-3 border-l-4"
                     style="border-left-color: var(--ui-action)">
                    <p class="text-sm font-semibold text-gray-800">Seus dados ficam protegidos</p>
                    <p class="mt-1 text-sm leading-relaxed text-gray-500">Usamos as informações somente para investigar e responder sua solicitação.</p>
                </div>
            </aside>
        </div>
    </div>
</div>

<script>window.iniciarSuporteLegado?.();</script>
