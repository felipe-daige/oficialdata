{{-- Ficha cadastral do alvo na tela de seleção de consultas (/app/consultas).
     Mostra o que o sistema JÁ sabe do documento — cadastro em `participantes`/`clientes`,
     zero custo de consulta. É a contraparte, para CNPJ, do formulário de dados do CPF:
     antes o card do CNPJ abria direto no mosaico de certidões, sem identidade à vista.

     Layout DANFE: header com razão social + documento + badges de estado (situação cadastral,
     regime), corpo em grade de rótulo/valor. Badge SEMPRE com background-color inline (hex) —
     classe Tailwind de cor não renderiza em todos os browsers (docs/plataforma/design-system/README.md).

     Espera: $ficha (ConsultaController::fichaCadastralAlvo). --}}
@php
    $ficha = $ficha ?? [];
    $itens = $ficha['itens'] ?? [];
    $monoLabels = ['Início de atividade', 'Capital social', 'Inscrição estadual', 'Inscrição municipal', 'Telefone', 'CNAE principal'];

    $situacao = trim((string) ($ficha['situacao'] ?? ''));
    $situacaoHex = match (mb_strtoupper($situacao)) {
        'ATIVA', '02' => '#047857',
        'SUSPENSA' => '#ea580c',
        'INAPTA', 'BAIXADA', 'NULA' => '#b91c1c',
        default => '#6b7280',
    };

    // Regime cai em "Não consultado" (nunca some): a ausência é informação — diz que ainda
    // falta a consulta cadastral, não que o CNPJ não tenha regime.
    $regime = trim((string) ($ficha['regime'] ?? ''));
    $regimeLabel = $regime !== '' ? $regime : 'Não consultado';
    $regimeHex = \App\Support\Reports\ReportTheme::regimeHex($regimeLabel);
    $regimeNota = trim((string) ($ficha['regime_nota'] ?? ''));
    // Estimativa do sistema nunca passa por regime da RFB: a marca vai no rótulo, não só no title.
    if (! empty($ficha['regime_estimado']) && $regime !== '') {
        $regimeLabel .= ' (estimado)';
    }
@endphp

<div class="min-w-0 rounded border border-gray-300 bg-white overflow-hidden" style="border-top: 2px solid var(--ui-action)">
    <div class="px-3 py-2 bg-gray-50 border-b border-gray-200">
        <p class="text-sm font-semibold text-gray-600">Ficha cadastral</p>
        <p class="text-sm text-gray-800 font-medium truncate mt-0.5">
            {{ $ficha['razao'] ?? '' }}
            <span class="text-gray-300 font-normal">·</span>
            <span class="font-mono text-sm text-gray-500">{{ $ficha['documento'] ?? '' }}</span>
        </p>
        <div class="flex flex-wrap items-center gap-1.5 mt-1">
            @if($situacao !== '')
                <span class="inline-flex items-center rounded px-1.5 py-0.5 text-sm font-semibold text-white"
                      style="background-color: {{ $situacaoHex }}"
                      title="Situação cadastral: {{ $situacao }}">
                    Situação cadastral: {{ $situacao }}
                </span>
            @endif
            @if(($ficha['tipo_pessoa'] ?? 'PJ') === 'PJ')
                <span class="inline-flex items-center rounded px-1.5 py-0.5 text-sm font-semibold text-white"
                      style="background-color: {{ $regimeHex }}"
                      title="{{ $regime !== '' ? trim('Regime tributário: '.$regimeLabel.($regimeNota !== '' ? "\n".$regimeNota : '')) : 'Regime tributário ainda não consultado para este documento.' }}">
                    Regime tributário: {{ $regimeLabel }}
                </span>
            @endif
        </div>
    </div>

    <div class="px-3 py-2.5">
        @if(empty($itens))
            {{-- Nunca consultado: o caminho certo NÃO é digitar à mão, é consultar — a fonte
                 `cadastro` custa R$ 0,00 (config/advocacia.php). O `consulta-fontes.js` busca
                 sozinho ao abrir a ficha (`POST /app/consulta/alvo/{tipo}/{id}/cadastro`) e troca
                 este bloco pela ficha preenchida; o botão fica como "tentar de novo". --}}
            <p class="text-sm text-gray-500 leading-snug">
                Cadastro ainda sem dados da Receita para este documento.
            </p>
            {{-- 🔴 O botão vive atrás do MESMO `editavel` do bloco de inscrições, e pelo mesmo
                 motivo: quem o liga é o `consulta-fontes.js`, que só carrega no painel de
                 consultas. Desde 2026-08-25 este parcial também é a abertura do dossiê da Busca de
                 Bens, onde aquele bundle não existe — sem o gate, a tela ganhava um "Consultar
                 cadastro · GRÁTIS" que não fazia absolutamente nada ao ser clicado. Lá o caminho é
                 o painel "Ampliar a busca", logo abaixo da ficha. --}}
            @if(!empty($ficha['editavel']))
            <button type="button" data-ficha-consultar-cadastro
                    class="mt-2 inline-flex items-center gap-1.5 rounded border border-gray-300 bg-white px-2.5 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"/></svg>
                Consultar cadastro
                <span class="rounded px-1 py-0.5 text-sm font-semibold text-white" style="background-color: #047857">Grátis</span>
            </button>
            @endif
        @else
            <dl class="grid grid-cols-2 sm:grid-cols-3 gap-x-4 gap-y-2">
                @foreach($itens as $item)
                    <div class="min-w-0">
                        <dt class="text-sm text-gray-500">{{ $item['label'] }}</dt>
                        <dd @class(['text-sm text-gray-800 font-medium break-words mt-0.5', 'font-mono tabular-nums' => in_array($item['label'], $monoLabels, true)])>{{ $item['valor'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        {{-- ── Inscrições: o ÚNICO trecho editável da ficha ─────────────────────────
             IE e IM não vêm da minhareceita (não estão no $map do AtualizarFichaCadastralService)
             — só de EFD 0000, XML, colheita da CND ou digitação. A IM aqui resolve o beco sem
             saída do CndMunicipalFonte::motivoIndisponivel(), que manda "cadastre a IM no perfil
             do consultado" sem dar onde. Grava no blur; o resolver lê do perfil e nunca reconsulta.
             Em CPF só a IM aparece: o autônomo inscrito no cadastro mobiliário tem inscrição
             municipal (e Ribeirão Preto a EXIGE, provado em smoke pago), mas inscrição estadual
             é cadastro de contribuinte de ICMS, que não se aplica. --}}
        @if(!empty($ficha['editavel']))
            <div class="mt-2.5 pt-2.5 border-t border-gray-100"
                 data-ficha-inscricoes
                 data-salvar-url="{{ $ficha['salvar_url'] }}">
                <p class="text-sm text-gray-500">{{ empty($ficha['edita_inscricao_estadual']) ? 'Inscrição municipal' : 'Inscrições' }}
                    <span class="normal-case tracking-normal text-gray-500">· a Receita não publica; preencha se souber</span>
                </p>
                <div class="mt-1.5 grid grid-cols-1 gap-2 @if(!empty($ficha['edita_inscricao_estadual'])) sm:grid-cols-2 @endif">
                    @if(!empty($ficha['edita_inscricao_estadual']))
                        <label class="block">
                            <span class="mb-0.5 block text-sm text-gray-500">Inscrição estadual</span>
                            <span class="flex gap-1.5">
                                <input type="text" maxlength="30" data-ficha-inscricao="inscricao_estadual"
                                       value="{{ $ficha['inscricao_estadual'] }}" placeholder="ex.: 283456789 ou ISENTO"
                                       class="w-full min-w-0 rounded border border-gray-300 bg-white px-2 py-1.5 text-sm focus:border-gray-500 focus:outline-none">
                                {{-- IE pelo CCC (todas as UFs, R$ 0). Janela fechada: só admin clica; os
                                     demais veem o botão apagado com "Em breve" (`ConsultaIeCcc`). --}}
                                @if(!empty($ficha['ie_ccc_liberada']))
                                    <button type="button" data-ficha-consultar-ie data-url="{{ $ficha['ie_ccc_url'] }}"
                                            class="shrink-0 whitespace-nowrap rounded border border-gray-300 bg-white px-2 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                                        Consultar IE
                                    </button>
                                @else
                                    <button type="button" disabled aria-disabled="true" title="Consulta de IE em breve"
                                            class="shrink-0 whitespace-nowrap rounded border border-dashed border-gray-300 bg-white px-2 py-1.5 text-sm font-semibold text-gray-400 cursor-not-allowed">
                                        Consultar IE
                                        <span class="ml-1 rounded px-1 py-0.5 text-sm font-semibold text-white" style="background-color: #6b7280">Em breve</span>
                                    </button>
                                @endif
                            </span>
                        </label>
                    @endif
                    <label class="block">
                        <span class="mb-0.5 block text-sm text-gray-500">Inscrição municipal</span>
                        <input type="text" maxlength="30" data-ficha-inscricao="inscricao_municipal"
                               value="{{ $ficha['inscricao_municipal'] }}" placeholder="exigida pela CND de alguns municípios"
                               class="w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-sm focus:border-gray-500 focus:outline-none">
                    </label>
                </div>
                <p data-ficha-inscricoes-status class="mt-1 hidden text-sm"></p>
            </div>
        @endif

        <div class="mt-2 pt-2 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-gray-500">
                @if(!empty($ficha['ultima_consulta']))
                    Última consulta em {{ $ficha['ultima_consulta'] }}
                @else
                    Dados da Receita são read-only aqui — atualizam pela consulta cadastral.
                @endif
            </p>
            @if(!empty($ficha['editar_url']))
                {{-- Nova aba (sem data-link): navegar no SPA descartaria a seleção de alvos/fontes
                     que o usuário montou no painel. --}}
                <a href="{{ $ficha['editar_url'] }}" target="_blank" rel="noopener"
                   class="text-sm font-semibold text-gray-500 hover:text-gray-900 hover:underline">Editar cadastro completo ↗</a>
            @endif
        </div>
    </div>
</div>
