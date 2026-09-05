{{-- Modal: chave de acesso do eproc — o processo INTEIRO, autorizado pelo cliente.

     🔴 Por que existe. A consulta pública do eproc mostra os 10 eventos mais recentes e para.
     Medido em 2026-09-02 no `4001147-48.2025.8.26.0347`: 10 de 71 eventos, com oito meses
     invisíveis entre a distribuição e o ato mais antigo visível. O link "listar todos os eventos"
     leva à tela de login, e o hash dele é derivado do processo (não da sessão) — foi testado com
     hash fresco, mesma sessão e captcha resolvido. Não há brecha técnica, e procurar uma seria a
     coisa errada.

     O caminho legítimo é o que o próprio tribunal oferece: quem é PARTE recebe uma chave que abre
     o feito na consulta pública. O cliente a fornece e passamos a ler o que ele já podia ler.

     ⚠️ BETA declarado na tela, e não por cautela decorativa: o caminho de SUCESSO nunca foi
     medido. Não temos chave válida em mãos e ninguém aqui é parte em processo do eproc. A primeira
     chave real de um cliente É o nosso smoke — por isso o salvamento TESTA na hora e conta o
     resultado, em vez de deixar a descoberta para uma varredura silenciosa.

     Chrome do componente canônico; o `id` do X é o que o `processos.js` já liga, e o clique no
     fundo fica desligado — a caixa recebe uma credencial colada, e fechar sem querer significa
     colar tudo de novo. --}}
<x-modal-painel id="modal-chave-eproc"
                titulo="Chave de acesso do eproc"
                subtitulo="O processo inteiro, autorizado pelo cliente."
                largura="32rem"
                fechar-id="btn-fechar-chave"
                :esc-externo="true"
                :fundo="false">

    {{-- A tarja de BETA fica no cabeçalho, não num rodapé: quem abre o modal tem de saber o que
         está experimentando ANTES de colar uma credencial. Sólida, para sobreviver ao navy. --}}
    <x-slot:chip>
        <span class="align-middle ml-2 text-[10px] font-bold tracking-normal normal-case rounded px-2 py-0.5"
              style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text)">Beta</span>
    </x-slot:chip>

        <div class="space-y-3">
            <div class="border border-gray-200 rounded px-3 py-2 bg-gray-50">
                <p class="font-mono text-sm font-bold text-gray-900 break-all" id="chave-numero">…</p>
            </div>

            {{-- O PROBLEMA, com o número medido. "A consulta pública é limitada" não move ninguém;
                 "10 de 71 atos" explica por que vale procurar a chave na intimação. --}}
            <div class="rounded px-3 py-2 text-[11px] leading-relaxed border border-gray-200 text-gray-600">
                <p class="font-semibold uppercase tracking-wide text-[10px] text-gray-500">Por que isto existe</p>
                <p class="mt-1">
                    Processos do <strong>eproc</strong> aparecem na consulta pública só com os
                    <strong>10 atos mais recentes</strong> &mdash; num processo que medimos, eram 10
                    de 71. O tribunal só entrega o resto a quem é parte, com a chave de acesso.
                </p>
            </div>

            {{-- ── SEGURANÇA ─────────────────────────────────────────────────────────────────
                 🔴 Pedir uma credencial sem dizer o que se faz com ela é o que faz o usuário
                 desistir na hora de colar — e desistir aqui é justamente o que impede a feature de
                 sair do beta, porque a primeira chave real é a nossa medição.

                 ⚠️ O resumo promete só o que foi VERIFICADO (`config('app.cipher')` = AES-256-CBC,
                 coluna crua conferida sem o texto em claro). O detalhamento diz também o que NÃO
                 fazemos: o sistema decifra a chave para consultar o tribunal, então isto não é
                 conhecimento-zero. Omitir essa parte seria vender uma garantia que não existe, e é
                 pior que não falar de segurança nenhuma. --}}
            <div class="rounded px-3 py-2 border" style="background-color: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border)">
                <p class="text-[11px] font-semibold flex items-center gap-1.5" style="color: var(--ui-action)">
                    <span aria-hidden="true">🔒</span>
                    Guardada criptografada, só para este processo
                </p>
                <p class="text-[11px] text-gray-600 leading-relaxed mt-1">
                    A chave é cifrada antes de entrar no banco e nunca volta para a tela — nem para
                    você, depois de salva. Usamos só para consultar <strong>este</strong> processo
                    no tribunal, e apagar o campo remove de vez.
                </p>

                <details class="group mt-1.5">
                    <summary class="text-[11px] font-semibold cursor-pointer list-none hover:underline"
                             style="color: var(--ui-action)">
                        <span class="group-open:hidden">Clique aqui para ver os detalhes técnicos</span>
                        <span class="hidden group-open:inline">Recolher os detalhes técnicos</span>
                    </summary>

                    <div class="mt-2 space-y-2 text-[11px] text-gray-600 leading-relaxed">
                        <div>
                            <p class="font-semibold text-gray-700">Como é cifrada</p>
                            <p>
                                <strong>AES-256-CBC</strong> com autenticação <strong>HMAC-SHA256</strong>,
                                pelo mecanismo de criptografia do framework. Cada registro guarda um
                                vetor de inicialização próprio (<code class="font-mono">iv</code>) e um
                                selo de integridade (<code class="font-mono">mac</code>): se alguém
                                alterar um byte no banco, a leitura falha em vez de devolver lixo.
                            </p>
                        </div>
                        <div>
                            <p class="font-semibold text-gray-700">Onde a chave de criptografia mora</p>
                            <p>
                                Fora do banco de dados, numa variável de ambiente do servidor
                                (<code class="font-mono">APP_KEY</code>). Um dump do banco, sozinho,
                                não abre nada — é só texto cifrado.
                            </p>
                        </div>
                        <div>
                            <p class="font-semibold text-gray-700">Como trafega e como aparece</p>
                            <p>
                                Só por HTTPS. A resposta do servidor devolve apenas <em>se existe</em>
                                uma chave, nunca o valor — assim ela não entra em log de proxy, em
                                histórico do navegador nem em cache. O campo acima nasce vazio toda
                                vez, mesmo quando já há uma chave guardada.
                            </p>
                        </div>
                        <div>
                            <p class="font-semibold text-gray-700">Quem alcança</p>
                            <p>
                                Só a sua conta: a rota confere o dono do processo antes de gravar ou
                                ler. Processo de outro usuário responde 404, não 403 — nem a
                                existência dele vaza.
                            </p>
                        </div>
                        <div class="rounded px-2.5 py-2" style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border)">
                            <p class="font-semibold" style="color: var(--ui-tint-amber-text)">O que isto NÃO é</p>
                            <p style="color: var(--ui-tint-amber-text)">
                                Não é conhecimento-zero. Para consultar o tribunal em seu nome, o
                                sistema precisa decifrar a chave no momento da consulta — então ela é
                                legível pela aplicação, por desenho. O que a criptografia protege é o
                                dado <em>em repouso</em>: cópia de banco, backup e acesso direto à
                                tabela. Se isso não te servir, não cole a chave — a consulta pública
                                segue funcionando sem ela.
                            </p>
                        </div>
                    </div>
                </details>
            </div>

            <div>
                <label for="input-chave-eproc" class="block text-[11px] font-semibold text-gray-600 mb-1">
                    Chave de acesso
                </label>
                {{-- ⚠️ 16px (`text-base`): abaixo disso o Safari do iPhone dá zoom ao focar e não
                     desfaz — e este campo recebe um valor COLADO, então a tela sai do
                     enquadramento no meio da única ação do modal. --}}
                <input type="text" id="input-chave-eproc" autocomplete="off" spellcheck="false"
                       placeholder="Cole aqui a chave que aparece na intimação"
                       class="w-full font-mono text-base border border-gray-300 rounded py-3 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <p class="text-[11px] text-gray-500 mt-1.5 leading-relaxed">
                    Ela vem na intimação que você recebeu do processo, ou no painel do eproc.
                </p>
            </div>

            {{-- ⚠️ O aviso de BETA repetido junto do botão, com a verdade inteira: não sabemos se
                 funciona. Prometer que funciona e falhar seria pior que avisar. --}}
            <div class="rounded px-3 py-2 text-[11px] leading-relaxed"
                 style="background-color: var(--ui-tint-purple-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-tint-action-text)">
                <p class="font-semibold uppercase tracking-wide text-[10px]">Recurso em beta</p>
                <p class="mt-1">
                    Ainda não testamos com uma chave real. Ao salvar, tentamos abrir o processo na
                    hora e dizemos o que aconteceu. <strong>Se não funcionar, nada se perde</strong>
                    &mdash; seguimos com a consulta pública normal.
                </p>
            </div>

            {{-- Resultado do teste, preenchido pelo processos.js. --}}
            <div id="chave-resultado" class="hidden rounded px-3 py-2 text-[11px] leading-relaxed"></div>
        </div>

    <x-slot:rodape>
        <div class="flex items-center gap-2">
            <button type="button" id="btn-cancelar-chave"
                    class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 text-sm font-medium px-4"
                    style="min-height: 2.75rem">
                Cancelar
            </button>
            <button type="button" id="btn-salvar-chave"
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="background-color: var(--ui-action); min-height: 2.75rem">
                Salvar e testar
            </button>
        </div>
    </x-slot:rodape>
</x-modal-painel>
