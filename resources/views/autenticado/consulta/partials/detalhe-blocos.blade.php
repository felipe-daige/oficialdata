{{-- Detalhe expansível por CNPJ — layout "DANFE profissional".
     Estrutura:
       1. Parecer da análise (faixa com acento slate)
       2. Bloco identidade (Dados cadastrais) — largura total, como a caixa do emitente
       3. Fontes/certidões — mosaico em colunas independentes: expandir um cartão move só
          os cartões abaixo dele na mesma coluna, sem esticar o vizinho lateral.
          Cada cartão leva o acento da cor do status na borda esquerda (sinal fiscal de carimbo).
     Espera: $blocos (ResultadoDetalhePresenter::blocos), $resumo (texto). --}}
@php
    $blocos = $blocos ?? [];
    $resumo = $resumo ?? null;
    $certidoes = $certidoes ?? [];
    // Renovação automática de certidão: [chave da fonte => estado]. Só a página do lote manda.
    $renovacao = $renovacao ?? [];
    $cabecalho = $cabecalho ?? [];
    $monoLabels = ['Certidão nº', 'Emissão', 'Validade', 'Início de atividade', 'Capital social', 'UF', 'Telefone'];
    $mesaEditorial = $mesaEditorial ?? false;
    $cadastro = collect($blocos)->firstWhere('chave', 'cadastro');
    $fontes = collect($blocos)->reject(fn ($b) => ($b['chave'] ?? null) === 'cadastro')->values();

    if ($mesaEditorial) {
        $fontes = collect($blocos)->values();
        $cadastro = null;
    }

    // Estados por extenso: este cabeçalho precisa ser compreendido sem decorar siglas.
    $badgeCurto = function (?string $label): string {
        $label = trim((string) $label);
        $normalizado = mb_strtolower($label);

        return match (true) {
            $label === '' => '-',
            $normalizado === 'regular' => 'Regular',
            str_contains($normalizado, 'positiva com efeitos') => 'Pendência',
            str_contains($normalizado, 'positiva') || str_contains($normalizado, 'irregular') => 'Irregular',
            str_contains($normalizado, 'indetermin') => 'Indeterminado',
            str_contains($normalizado, 'falha') || str_contains($normalizado, 'erro') => 'Não concluída',
            str_contains($normalizado, 'indispon') => 'Indisponível',
            str_contains($normalizado, 'não consultada') || str_contains($normalizado, 'nao consultada') => 'Não consultada',
            str_contains($normalizado, 'não encontrado') || str_contains($normalizado, 'nao encontrado') => 'Nenhum resultado',
            mb_strlen($label) > 20 => \Illuminate\Support\Str::limit($label, 20),
            default => $label,
        };
    };

    // O acento do card responde "a fonte entregou?", não "o alvo está regular?". Fontes de dado
    // não recebem badge jurídico e várias integrações legadas tampouco trazem status_consulta;
    // nesses casos, itens/listas preenchidos são a confirmação objetiva da entrega.
    $blocoTemConteudo = function (array $bloco): bool {
        foreach ((array) ($bloco['itens'] ?? []) as $item) {
            if (($item['valor'] ?? null) !== null && $item['valor'] !== '') {
                return true;
            }
        }

        foreach ((array) ($bloco['listas'] ?? []) as $lista) {
            if ((array) ($lista['linhas'] ?? []) !== []) {
                return true;
            }
        }

        return false;
    };

    $acentoFonte = function (array $bloco) use ($blocoTemConteudo): string {
        if (!empty($bloco['badge']['hex'])) {
            return $bloco['badge']['hex'];
        }

        $statusConsulta = strtoupper(trim((string) ($bloco['status_consulta'] ?? '')));
        $statusFonte = strtoupper(trim((string) ($bloco['status_fonte'] ?? '')));
        $naoConcluida = !empty($bloco['falha_destacada'])
            || in_array($statusConsulta, ['INDISPONIVEL', 'NAO_CONSULTADA', 'ERRO', 'FALHA', 'FATAL'], true)
            || in_array($statusFonte, ['INDISPONIVEL', 'NAO_CONSULTADA', 'ERRO', 'FALHA', 'FATAL'], true);

        if ($statusConsulta === 'EM_EMISSAO') {
            return '#d97706';
        }

        $entregue = !$naoConcluida && (
            in_array($statusConsulta, ['SUCESSO', 'NAO_ENCONTRADO', 'NAO_ENCONTRADA'], true)
            || in_array($statusFonte, ['POSITIVA', 'NEGATIVA', 'SUCESSO'], true)
            || $blocoTemConteudo($bloco)
        );

        return $entregue ? '#0f766e' : '#9ca3af';
    };
@endphp


@once
<style>
.consulta-fonte-leitura > button { background:var(--ui-surface, #fff); }
/* Título da fonte é RÓTULO (14px, azul da marca) e o resultado é a manchete (22px preto) — cinza
   confundia com o texto do corpo:
   em cinza 500 ele sumia; em 16px preto competia com o resultado. O `span` do
   título é marcado por `data-card-titulo` no `x-card-retratil`. */
.consulta-fonte-leitura [data-card-titulo] { display:block; line-height:1.3; color:var(--ui-action, #1e4679); font-weight:600; letter-spacing:.01em; }
.consulta-fonte-leitura__resultado { display:block; margin-top:5px; font-size:22px; line-height:1.25; color:var(--ui-text, #111827); overflow-wrap:anywhere; }
.consulta-fonte-leitura__resumo { padding:0 16px 14px; }
.consulta-mensagem-longa{border-left:2px solid var(--ui-border);padding-left:12px;font-size:14px;line-height:1.6;color:var(--ui-text-soft);overflow-wrap:anywhere}
.consulta-mensagem-longa>summary{list-style:none;cursor:pointer}.consulta-mensagem-longa>summary::-webkit-details-marker{display:none}
.consulta-mensagem-longa__previa{display:block;font-style:italic}.consulta-mensagem-longa__acao{display:inline-flex;align-items:center;gap:5px;min-height:44px;font-weight:500;color:var(--ui-action)}.consulta-mensagem-longa__acao svg{width:14px;height:14px;flex-shrink:0}.consulta-mensagem-longa[open] .consulta-mensagem-longa__acao svg{transform:rotate(180deg)}
.consulta-mensagem-longa>summary:hover .consulta-mensagem-longa__acao{text-decoration:underline;text-underline-offset:3px}.consulta-mensagem-longa>summary:focus-visible{outline:none}.consulta-mensagem-longa>summary:focus-visible .consulta-mensagem-longa__acao{outline:2px solid var(--ui-action);outline-offset:3px;border-radius:2px}
.consulta-mensagem-longa__recolher,.consulta-mensagem-longa[open] .consulta-mensagem-longa__previa,.consulta-mensagem-longa[open] .consulta-mensagem-longa__ver{display:none}.consulta-mensagem-longa[open] .consulta-mensagem-longa__recolher{display:inline}.consulta-mensagem-longa>p{margin-top:10px;font-style:italic}
.consulta-fonte-leitura__datas { display:flex; flex-wrap:wrap; gap:6px 18px; margin-top:10px; font-size:14px; color:var(--ui-text-muted, #6b7280); }
.consulta-fonte-leitura__datas strong { font-weight:500; }
.consulta-fonte-leitura__acoes { display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin-top:12px; }
.consulta-fonte-leitura__acoes:empty { display:none; }
.consulta-fonte-leitura__acoes [data-comprovante-posicao], .consulta-fonte-leitura__acoes [data-comprovante-posicao] > div { width:auto; }
.consulta-fonte-leitura__acoes a { min-height:32px; height:auto; width:auto; max-width:100%; padding:6px 10px; font-size:14px; line-height:20px; }
.consulta-fonte-leitura__verificador { flex:1 1 260px; min-width:0; }
.consulta-fonte-leitura__link-linha { display:flex; align-items:center; gap:8px; min-width:0; }
.consulta-fonte-leitura__acoes a.consulta-fonte-leitura__endereco { min-width:0; min-height:0; padding:0; overflow-wrap:anywhere; color:var(--ui-action, #1e4679); text-decoration:underline; }
.consulta-fonte-leitura__link-linha .consulta-fonte-leitura__autenticidade { flex-shrink:0; }
.consulta-fonte-leitura__autenticidade { display:inline-flex; align-items:center; gap:6px; border:1px solid var(--ui-border, #d1d5db); border-radius:4px; color:var(--ui-text-muted, #4b5563); font-weight:500; text-decoration:none; }
.consulta-fonte-leitura__autenticidade:hover { background:var(--ui-surface-strong, #f3f4f6); }
.consulta-fonte-leitura__autenticidade:focus-visible { outline:2px solid var(--ui-action, #1e4679); outline-offset:3px; }
@media(pointer:coarse) { .consulta-fonte-leitura__acoes a { min-height:44px; } }
</style>
@endonce

{{-- Motor da compra de páginas adicionais (funções globais + modal de confirmação). Mora fora
     deste arquivo porque a MESMA oferta aparece no grupo por cliente de /app/processos, e duas
     cópias divergiriam justamente na conta que o usuário confere antes de aceitar o débito. --}}
@include('autenticado.consulta.partials._expansao-paginas')

{{-- Funções próprias do detalhe. Sem listener em document — só globais chamadas pelo onclick. --}}
<script>
{{-- Abre/fecha o resto de uma lista longa dentro do card. Sem isto, uma relação de 140 processos
     empurra a compra de páginas e o comprovante para muito abaixo da dobra. --}}
window.alternarListaConsulta = window.alternarListaConsulta || function (botao) {
    var lista = document.getElementById(botao.dataset.listaAlvo);
    if (!lista) { return; }

    var total = parseInt(botao.dataset.listaTotal, 10) || 0;
    var visiveis = parseInt(botao.dataset.listaVisiveis, 10) || 0;
    var abrindo = lista.classList.contains('hidden');

    lista.classList.toggle('hidden', !abrindo);
    var restantes = total - visiveis;
    botao.textContent = abrindo
        ? 'Mostrar menos'
        : 'Mostrar mais ' + restantes + (restantes === 1 ? ' registro' : ' registros');
};

{{-- JUCESP: emissão da ficha por NIRE. A consulta por CNPJ devolve os NIREs encontrados, não a
     ficha — emitir é 2ª chamada paga, e quem escolhe o registro é o usuário (um CNPJ pode ter dois
     NIREs na Junta). Confirma antes de debitar, como a compra de páginas. --}}
window.emitirFichaJucesp = window.emitirFichaJucesp || async function (botao) {
    var seletor = botao.dataset.fichaSeletor ? document.getElementById(botao.dataset.fichaSeletor) : null;
    var nire = seletor ? seletor.value : botao.dataset.fichaNire;
    if (!nire) { alert('Escolha a empresa cuja ficha deve ser emitida.'); return; }

    var preco = parseFloat(botao.dataset.fichaPreco || '0');
    var brl = function (v) { return 'R$ ' + v.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
    var rotulo = seletor && seletor.selectedOptions.length
        ? seletor.selectedOptions[0].textContent.trim()
        : ('NIRE ' + nire);

    if (!await window.confirmarAcao('Emitir a ficha cadastral de ' + rotulo + ' por ' + brl(preco) + '? '
        + 'A JUCESP cobra por emissão. Se ela não devolver a ficha, o valor é estornado.', 'Emitir Ficha, ' + brl(preco))) { return; }

    var token = document.querySelector('meta[name="csrf-token"]');
    botao.disabled = true;
    botao.textContent = 'Emitindo a ficha…';

    fetch(botao.dataset.fichaUrl, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
            'Accept': 'application/json',
            'Content-Type': 'application/json',
        },
        credentials: 'same-origin',
        body: JSON.stringify({ nire: nire }),
    }).then(function (r) { return r.json(); }).then(function (json) {
        if (!json.success) {
            botao.disabled = false;
            botao.textContent = 'Tentar novamente';
            alert(json.error || 'Não foi possível emitir a ficha.');
            return;
        }

        botao.textContent = 'Emitindo… aguarde';
        setTimeout(function () { window.location.reload(); }, 12000);
    }).catch(function () {
        botao.disabled = false;
        botao.textContent = 'Tentar novamente';
        alert('Falha de rede ao emitir a ficha.');
    });
};

{{-- Guarda no cadastro um documento que a consulta DESCOBRIU. Não consulta e não cobra: o texto
     da confirmação diz isso com todas as letras, porque todo outro botão deste card gasta dinheiro
     e o usuário aprendeu a esperar débito.
     🔴 A confirmação repete o CPF e o nome. Homônimo é o caso normal da busca por nome, e a
     lista pode ter onze linhas parecidas — confirmar "guardar?" sem dizer QUEM é como se guarda
     a pessoa errada. --}}
window.desfazerTitular = window.desfazerTitular || function (botao) {
    botao.disabled = true;
    fetch(botao.dataset.desfazerUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') || {}).content || '' },
        body: JSON.stringify({ participante_id: Number(botao.dataset.desfazerParticipante) })
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); }).then(function (res) {
        var linha = document.getElementById(botao.dataset.desfazerLinha);
        if (res.ok && res.j.removido) { if (linha) linha.textContent = 'Desfeito. A pessoa não está mais no seu cadastro.'; return; }
        botao.disabled = false;
        if (linha) {
            var aviso = document.createElement('span');
            aviso.className = 'block text-sm';
            aviso.style.color = 'var(--ui-tint-amber-text)';
            aviso.textContent = (res.j && res.j.error) || 'Não foi possível desfazer.';
            linha.appendChild(aviso);
        }
    }).catch(function () { botao.disabled = false; });
};
window.guardarDocumentoConsulta = window.guardarDocumentoConsulta || async function (botao) {
    var seletor = document.getElementById(botao.dataset.guardarSeletor);
    // Modo um clique (sem seletor): o vínculo vem pronto da regra do alvo — titular-automatico.md.
    var associacao = seletor ? seletor.value : (botao.dataset.guardarAssociacao || 'novo_cliente');
    var nome = botao.dataset.guardarNome || '';
    var rotulo = botao.dataset.guardarRotulo || botao.dataset.guardarDocumento;
    var destino = seletor && seletor.selectedOptions.length
        ? seletor.selectedOptions[0].textContent.trim()
        : (botao.dataset.guardarDestino || '');

    if (!nome) { alert('Este candidato veio sem nome da origem; cadastre-o pela tela de cadastro.'); return; }

    var detalhe = botao.dataset.guardarDetalhe || '';

    if (!await window.confirmarAcao('Guardar ' + nome + ' (' + rotulo + ') no seu cadastro? '
        + (detalhe ? detalhe + '\n' : '')
        + (destino ? destino + '\n\n' : '\n')
        + 'Guardar cria a ficha e nada mais: não executa consulta, não cobra e não afirma que '
        + 'esta é a pessoa que você procura.', 'Guardar')) { return; }

    var corpo = { documento: botao.dataset.guardarDocumento, nome: nome, associacao: associacao };
    if (associacao === 'cliente') { corpo.cliente_id = parseInt(botao.dataset.guardarCliente, 10) || null; }

    var token = document.querySelector('meta[name="csrf-token"]');
    botao.disabled = true;
    botao.textContent = 'Guardando…';

    fetch(botao.dataset.guardarUrl, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
            'Accept': 'application/json',
            'Content-Type': 'application/json',
        },
        credentials: 'same-origin',
        body: JSON.stringify(corpo),
    }).then(function (r) { return r.json(); }).then(function (json) {
        if (!json.success) {
            botao.disabled = false;
            botao.textContent = 'Tentar novamente';
            alert(json.error || 'Não foi possível guardar este documento.');
            return;
        }

        {{-- A linha some e vira a confirmação do que aconteceu. Recarregar a página inteira
             perderia o card aberto e a rolagem — e o usuário costuma guardar mais de um. --}}
        var linha = document.getElementById(botao.dataset.guardarLinha);
        if (!linha) { return; }

        var papel = json.tipo === 'cliente' ? 'Cliente' : 'Participante';
        var verbo = json.status === 'existente' ? 'já estava no seu cadastro como' : 'guardado como';
        linha.innerHTML = '';
        var aviso = document.createElement('p');
        aviso.className = 'py-2.5 text-sm text-gray-700';
        aviso.textContent = (json.nome || rotulo) + ' - ' + verbo + ' ' + papel + '.';
        linha.appendChild(aviso);
    }).catch(function () {
        botao.disabled = false;
        botao.textContent = 'Tentar novamente';
        alert('Falha de rede ao guardar este documento.');
    });
};

{{-- Informa o dado que a fonte pediu (ex.: inscrição municipal) e continua a consulta: grava no
     cadastro e roda só aquela fonte. A página recarrega para mostrar o progresso do lote. --}}
window.consultaCompletarEntrada = window.consultaCompletarEntrada || function (form, evento) {
    if (evento) { evento.preventDefault(); }
    var input = form.querySelector('input[name="valor"]');
    var erro = form.querySelector('[data-pede-entrada-erro]');
    var botao = form.querySelector('button[type="submit"]');
    var token = document.querySelector('meta[name="csrf-token"]');
    var valor = (input.value || '').trim();
    if (!valor) { input.focus(); return false; }

    erro.hidden = true;
    botao.disabled = true;
    botao.textContent = 'Enviando…';

    fetch(form.dataset.url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
            'Accept': 'application/json',
            'Content-Type': 'application/json',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            alvo_tipo: form.dataset.alvoTipo,
            alvo_id: parseInt(form.dataset.alvoId, 10),
            fonte: form.dataset.fonte,
            campo: form.dataset.campo,
            valor: valor,
        }),
    }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (json) { return { ok: r.ok, json: json }; });
    }).then(function (res) {
        if (!res.ok || !res.json.success) {
            botao.disabled = false;
            botao.textContent = 'Continuar consulta';
            erro.textContent = res.json.message || res.json.error || 'Não foi possível continuar a consulta agora.';
            erro.hidden = false;
            return;
        }
        window.location.reload();
    }).catch(function () {
        botao.disabled = false;
        botao.textContent = 'Continuar consulta';
        erro.textContent = 'Falha de rede. Tente de novo.';
        erro.hidden = false;
    });

    return false;
};
</script>

@if(!empty($resumo))
    <div class="mb-3 rounded border border-gray-200 bg-white px-3 py-2.5" style="border-left: 3px solid #1f2937">
        <p class="text-sm font-semibold text-gray-500">Leitura rápida</p>
        <p class="text-sm text-gray-700 leading-relaxed mt-1">{{ $resumo }}</p>
    </div>
@endif

@if(!empty($certidoes))
    <div class="mb-3 flex flex-wrap gap-1.5">
        @foreach($certidoes as $cert)
            {{-- Tooltip vem PRONTO do presenter: as duas telas que mostram este chip montavam o
                 próprio e divergiam (a do lote sem descrição e sem `aria-label`). --}}
            {{-- Forma em BLOCO, não a variante inline entre parênteses: o parser do Blade corta
                 essa variante no primeiro parêntese que fecha, e a expressão abaixo tem
                 parênteses aninhados — viraria PHP quebrado só no arquivo compilado.
                 NUNCA citar diretiva literal (com arroba) dentro de comentário Blade: o
                 compilador processa diretivas ANTES de descartar comentários, então a citação
                 abre um bloco PHP que o fim do bloco abaixo fecha, e todo o HTML entre os dois
                 vira código e some da página. Foi o que apagou o chip cert-chip de todas as
                 telas que incluem este parcial. --}}
            @php
                $certTooltip = $cert['tooltip'] ?? trim(($cert['titulo'] ?? '').' · '.($cert['label'] ?? ''));
            @endphp
            <span class="cert-chip inline-flex items-center gap-1 px-2 py-1 rounded text-sm font-semibold text-white cursor-default"
                  style="background-color: {{ $cert['hex'] }}"
                  title="{{ $certTooltip }}"
                  aria-label="{{ $certTooltip }}">
                {{-- Sem glifo: estado sai pela cor + tooltip (`title` aqui, balão flutuante na tela do lote). --}}
                {{ $cert['sigla'] }}
                <span class="cert-tip hidden">
                    <strong>{{ $cert['titulo'] }} · {{ $cert['label'] }}</strong>
                    @if(!empty($cert['descricao'])){{ $cert['descricao'] }}@endif
                </span>
            </span>
        @endforeach
    </div>
@endif

@if(empty($blocos))
    <p class="text-sm text-gray-500">Sem detalhes adicionais para esta consulta.</p>
@else
    {{-- ── Identidade (cadastro): largura total, retrátil ───────────────────── --}}
    @if($cadastro)
        @php
            $cadId = 'cad-'.bin2hex(random_bytes(6));
            $cadastroItens = collect($cadastro['itens'] ?? []);
            $previewItens = $cadastroItens->whereIn('label', ['Porte', 'Natureza jurídica', 'Início de atividade'])->values();
            $situacaoCadastro = trim((string) ($cabecalho['situacao'] ?? ''));
            $situacaoUpper = mb_strtoupper($situacaoCadastro);
            $situacaoHex = match ($situacaoUpper) {
                'ATIVA', '02' => '#047857',
                'SUSPENSA' => '#ea580c',
                'INAPTA', 'BAIXADA', 'NULA' => '#b91c1c',
                default => '#6b7280',
            };
            $regimeItem = $cadastroItens->firstWhere('label', 'Regime tributário');
            $regimeValor = trim((string) ($regimeItem['valor'] ?? ''));
            $regimeConsultado = $regimeItem !== null && $regimeValor !== '' && $regimeValor !== '-';
            $regimeLabel = $regimeConsultado ? $regimeValor : 'Não consultado';
            $regimeHex = \App\Support\Reports\ReportTheme::regimeHex($regimeLabel);
            $regimeTooltip = $regimeConsultado
                ? trim('Regime tributário: '.$regimeLabel.(!empty($regimeItem['tooltip']) ? "\n".$regimeItem['tooltip'] : ''))
                : 'Regime tributário não consultado neste plano ou ausente no resultado.';
        @endphp
        {{-- Componente DS do card retrátil (toggle onclick inline, cache-robusto): o parcial
             roda em páginas sem o handler delegado do lote (participante, clearance). --}}
        {{-- 🔴 Usa o ACENTO do DS (borda esquerda = carimbo de status), como todo cartão de fonte.
             Antes tinha só um `border-top` de 2px: era o único card sem o carimbo, e num lote com
             quatro fontes coloridas ele lia como cabeçalho, não como cartão — "passava batido".
             O acento é a cor da SITUAÇÃO CADASTRAL, então a borda carrega informação, não enfeite. --}}
        <x-card-retratil :titulo="$cadastro['titulo']" :id="$cadId" class="mb-3" :acento="$situacaoHex ?: '#1e4679'">
            <x-slot:subheader>
                {{-- Regime tributário sempre presente (cai em "Não consultado") — wrapper incondicional. --}}
                <span class="flex min-w-0 flex-col items-start gap-2 mt-1 sm:flex-row sm:flex-nowrap sm:items-center">
                        @if($situacaoCadastro !== '')
                            <span class="inline-flex min-h-7 flex-none items-center gap-1 whitespace-nowrap rounded px-2 py-1 text-sm font-semibold leading-none text-white"
                                  style="background-color: {{ $situacaoHex }}"
                                  title="Situação cadastral: {{ $situacaoCadastro }}">
                                Situação cadastral: {{ $situacaoCadastro }}
                            </span>
                        @endif
                        <span class="inline-flex min-h-7 flex-none items-center gap-1 whitespace-nowrap rounded px-2 py-1 text-sm font-semibold leading-none text-white"
                              style="background-color: {{ $regimeHex }}"
                              title="{{ $regimeTooltip }}">
                            Regime tributário: {{ $regimeLabel }}
                        </span>
                    </span>
                @if(!empty($cabecalho['razao']) || !empty($cabecalho['documento']))
                    <span class="block text-sm text-gray-800 font-medium truncate mt-1">
                        @if(!empty($cabecalho['razao'])){{ $cabecalho['razao'] }}@endif
                        @if(!empty($cabecalho['documento'])) <span class="text-gray-300 font-normal">·</span> <span class="font-mono text-sm text-gray-500">{{ $cabecalho['documento'] }}</span>@endif
                    </span>
                @endif
                @if($previewItens->isNotEmpty())
                    <span class="flex flex-wrap gap-x-3 gap-y-0.5 mt-1.5">
                        @foreach($previewItens as $p)
                            {{-- Contraste subido (500/400 → 700/500): esta linha resume o alvo e vinha
                                 no cinza mais fraco da tela, abaixo do mínimo confortável de leitura. --}}
                            <span class="text-sm text-gray-700"><span class="text-gray-500">{{ $p['label'] }}:</span> {{ $p['valor'] }}</span>
                        @endforeach
                    </span>
                @endif
            </x-slot:subheader>

            <div class="space-y-3">
                @if(!empty($cadastro['itens']))
                    <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-4 gap-y-3">
                        @foreach($cadastro['itens'] as $item)
                            <div class="min-w-0">
                                <dt class="text-sm font-medium text-gray-500">{{ $item['label'] }}</dt>
                                <dd @class(['text-sm text-gray-800 font-medium break-words mt-0.5', 'font-mono tabular-nums' => in_array($item['label'], $monoLabels, true)])>
                                    @if(!empty($item['tooltip']))
                                        <span class="underline decoration-dotted cursor-default" title="{{ $item['tooltip'] }}">{{ $item['valor'] }}</span>
                                    @else
                                        {{ $item['valor'] }}
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                @foreach(($cadastro['listas'] ?? []) as $lista)
                    <div class="rounded border border-gray-100 bg-gray-50 px-3 py-2.5">
                        <p class="text-sm font-medium text-gray-500 mb-1.5">{{ $lista['titulo'] }}</p>
                        <ul class="space-y-1">
                            @foreach($lista['linhas'] as $linha)
                                @include('autenticado.consulta.partials._registro-estruturado', ['linha' => $linha])
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </x-card-retratil>
    @endif

    {{-- ── Fontes / certidões: mosaico com colunas independentes ───────────── --}}
    @if($fontes->isNotEmpty())
        @once
            <style>
                .consulta-fontes-mosaic {
                    display: flex;
                    flex-direction: column;
                    gap: .75rem;
                }
                .consulta-fontes-mosaic-column {
                    display: contents;
                }
                .consulta-fontes-mosaic-card {
                    min-width: 0;
                    order: var(--consulta-mosaic-order, 0);
                }
                @media (min-width: 1024px) {
                    .consulta-fontes-mosaic {
                        display: grid;
                        grid-template-columns: repeat(2, minmax(0, 1fr));
                        align-items: start;
                        gap: .75rem;
                    }
                    .consulta-fontes-mosaic-column {
                        display: flex;
                        min-width: 0;
                        flex-direction: column;
                        gap: .75rem;
                    }
                    .consulta-fontes-mosaic-card {
                        order: 0;
                    }
                    /* Um card só não divide nada: com duas trilhas ele ficava espremido em
                       metade da largura e a outra metade sobrava vazia. */
                    .consulta-fontes-mosaic--unico {
                        grid-template-columns: minmax(0, 1fr);
                    }
                }
            </style>
        @endonce
        @php
            // Colunas vazias viram item de grid fantasma quando há poucas fontes — filtra.
            $fontesColunas = array_values(array_filter([
                $fontes->filter(fn ($_, $index) => $index % 2 === 0),
                $fontes->filter(fn ($_, $index) => $index % 2 === 1),
            ], fn ($coluna) => $coluna->isNotEmpty()));
        @endphp
        <div @class(['consulta-fontes-mosaic', 'consulta-fontes-mosaic--unico' => count($fontesColunas) < 2])>
            @foreach($fontesColunas as $coluna)
                <div class="consulta-fontes-mosaic-column">
                    @foreach($coluna as $ordem => $bloco)
                        @php
                            // Teal comunica "fonte entregue" sem prometer regularidade jurídica.
                            // Verde/vermelho de certidão continua vindo exclusivamente do badge.
                            $acento = $mesaEditorial ? \App\Support\EstadoFonteConsulta::hex(\App\Support\EstadoFonteConsulta::classificar($bloco)) : $acentoFonte($bloco);
                            if (($bloco['chave'] ?? null) === 'mapa_propriedade') {
                                $acento = '#9ca3af';
                            }
                            $itensResumo = collect($bloco['itens'] ?? []);
                            $autenticidadeUrl = $itensResumo->firstWhere('label', 'Conferir autenticidade')['valor'] ?? null;
                            if (!filter_var($autenticidadeUrl, FILTER_VALIDATE_URL)
                                || !in_array(strtolower(parse_url($autenticidadeUrl ?? '', PHP_URL_SCHEME) ?? ''), ['https', 'http'], true)) {
                                $autenticidadeUrl = null;
                            }
                            $resultadoVisual = \App\Support\EstadoFonteConsulta::resultado($bloco);
                            $resultadoEmDestaque = $mesaEditorial ? $resultadoVisual['label'] : trim((string) ($bloco['badge']['label'] ?? ''));
                            if (in_array($resultadoEmDestaque, ['', '—', '-'], true)) {
                                $resultadoEmDestaque = match (strtoupper($bloco['status_consulta'] ?? '')) {
                                    'EM_EMISSAO' => 'Em emissão',
                                    'ERRO', 'FALHA', 'FATAL' => 'Consulta não concluída',
                                    'INDISPONIVEL' => 'Fonte indisponível',
                                    'NAO_CONSULTADA' => 'Não consultada',
                                    'NAO_ENCONTRADO', 'NAO_ENCONTRADA' => 'Nenhum resultado encontrado',
                                    'SUCESSO' => 'Consulta concluída',
                                    default => 'Resposta da fonte',
                                };
                            }
                            $datasResumo = $itensResumo->filter(fn ($item) => in_array($item['label'] ?? '', ['Emissão', 'Validade'], true));
                            // Todo card que TROUXE resposta nasce aberto (2026-09-29): o usuário abria um
                            // por um para ler o que já tinha pago. Fecha só o que não concluiu — ali o
                            // motivo já aparece no resumo, e o corpo não tem o que mostrar.
                            $semResposta = in_array(strtoupper($bloco['status_consulta'] ?? ''), ['EM_EMISSAO', 'ERRO', 'FALHA', 'FATAL', 'INDISPONIVEL', 'NAO_CONSULTADA'], true);
                            // Documento pago em fila com painel de acompanhamento também abre: o contador
                            // e a trilha SÃO a resposta que o cliente veio ver (lote 888, 2026-10-08).
                            $cardAberto = ! $semResposta
                                || ! empty($bloco['acompanhamento'])
                                || ($bloco['chave'] ?? null) === ($fonteDestaque ?? null);
                        @endphp
                        {{-- `data-fonte-chave` (e não `id`) porque a partial se repete uma vez por alvo do
                             lote: id duplicado quebraria o âncora. O JS rola até a PRIMEIRA ocorrência. --}}
                        <div class="consulta-fontes-mosaic-card" data-fonte-chave="{{ $bloco['chave'] ?? '' }}" data-estado-fonte="{{ \App\Support\EstadoFonteConsulta::classificar($bloco) }}" style="--consulta-mosaic-order: {{ $ordem }}">
                            <x-card-retratil :titulo="$bloco['titulo']" :acento="$acento" class="consulta-fonte-leitura"
                                             :aberto="$cardAberto">
                                <x-slot:icone>
                                    <x-icone-fonte :chave="$bloco['chave'] ?? ''" :nome="$bloco['titulo']" :px="$mesaEditorial ? 52 : 32"
                                                   :marca-institucional="$bloco['marca_institucional'] ?? null" />
                                </x-slot:icone>
                                <x-slot:subheader>
                                    @if($mesaEditorial)
                                        @php
                                            $origemEditorial = $bloco['marca_institucional']['nome'] ?? \App\Support\Consultas\MetadadosFonte::origem($bloco['chave'] ?? '')
                                                ?? (\App\Services\Consultas\ResultadoDetalhePresenter::ORGAO[$bloco['chave'] ?? ''] ?? null);
                                        @endphp
                                        @if($origemEditorial)<span class="consulta-fonte-leitura__origem">{{ $origemEditorial }}</span>@endif
                                    @endif
                                    <strong class="consulta-fonte-leitura__resultado" aria-label="{{ $bloco['titulo'] }} · {{ $resultadoEmDestaque }}">{{ $resultadoEmDestaque }}</strong>
                                </x-slot:subheader>
                                <x-slot:resumo>
                                    <div class="consulta-fonte-leitura__resumo">
                                        @if(!empty($bloco['mensagem']))
                                            <p class="text-sm text-gray-600" style="line-height:1.5;overflow-wrap:anywhere">{{ Illuminate\Support\Str::limit($bloco['mensagem'], 160) }}</p>
                                        @endif
                                        @if(!empty($bloco['pede_entrada']))
                                            @php $pe = $bloco['pede_entrada']; $peId = 'pede-entrada-'.$pe['fonte'].'-'.$pe['alvo_id']; @endphp
                                            {{-- Falta um dado do alvo para a fonte rodar: informa aqui e a consulta continua
                                                 (CompletarEntradaFonteService). Dado vai para o cadastro. --}}
                                            <form class="mt-2 rounded border border-gray-300 bg-white p-3" data-pede-entrada
                                                  onsubmit="return window.consultaCompletarEntrada ? window.consultaCompletarEntrada(this, event) : false"
                                                  data-url="{{ $pe['url'] }}" data-alvo-tipo="{{ $pe['alvo_tipo'] }}" data-alvo-id="{{ $pe['alvo_id'] }}"
                                                  data-fonte="{{ $pe['fonte'] }}" data-campo="{{ $pe['campo'] }}">
                                                <label for="{{ $peId }}" class="block text-sm font-semibold text-gray-800">{{ $pe['rotulo'] }}</label>
                                                <p class="mt-1 text-sm text-gray-600" style="line-height:1.5">{{ $pe['ajuda'] }}</p>
                                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                                    <input id="{{ $peId }}" name="valor" type="text" maxlength="30" required autocomplete="off"
                                                           class="auth-control rounded border border-gray-300 bg-white px-2 py-1 text-sm text-gray-900">
                                                    <button type="submit" class="rounded px-3 py-1 text-sm font-semibold text-white" style="background-color:#1e4679">Continuar consulta</button>
                                                </div>
                                                <p class="mt-1 text-sm" data-pede-entrada-erro style="color:#b91c1c" hidden></p>
                                            </form>
                                        @endif
                                        @if($datasResumo->isNotEmpty())
                                            <div class="consulta-fonte-leitura__datas">
                                                @foreach($datasResumo as $dataResumo)
                                                    <span>{{ $dataResumo['label'] }}: <strong>{{ $dataResumo['valor'] }}</strong></span>
                                                @endforeach
                                            </div>
                                        @endif
                                        <div class="consulta-fonte-leitura__acoes" @if($mesaEditorial) data-comprovante-posicao="resumo-fonte" @endif>
                                    @if(empty($bloco['expansao_paginas']) && !empty($bloco['comprovante_url']) && ($ocultarComprovantes ?? false) && empty($bloco['comprovante_pendente']) && empty($bloco['comprovante_excluido']) && empty($bloco['comprovante_indisponivel']))
                                        @include('autenticado.consulta.partials._comprovante-acoes', [
                                            'comprovantes' => [[
                                                'comprovante_url' => $bloco['comprovante_url'],
                                                'titulo' => $bloco['titulo'],
                                            ]],
                                            'posicao' => 'resumo-fonte',
                                        ])
                                    @endif

                                    {{-- Invólucro que a tela troca quando o PDF oficial chega depois do
                                         veredito (TJBA). `display:contents` para não mexer no layout
                                         do card; só existe onde há slot — ver comDocumentoOficial(). --}}
                                    @if(!empty($bloco['comprovante_slot']))
                                        <div data-comprovante-slot="{{ $bloco['comprovante_slot'] }}" style="display:contents">
                                    @endif
                                    @if(!empty($bloco['comprovante_excluido']))
                                        {{-- Lápide: o arquivo foi apagado na central de arquivos.
                                             Fica no lugar do botão porque a pergunta que ele
                                             responde é "cadê o documento que estava aqui?" — e numa
                                             conta com equipe quem não apagou também pergunta. --}}
                                        <p class="inline-flex items-center gap-1.5 text-sm text-gray-500">
                                            <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 7h12m-10 0l1 12h6l1-12m-6 0V4h4v3"/>
                                            </svg>
                                            {{ $bloco['comprovante_excluido'] }}
                                        </p>
                                    @elseif(!empty($bloco['comprovante_pendente']))
                                        {{-- O veredito já saiu; o PDF é gerado pelo portal do TRIBUNAL e
                                             chega pelo BaixarDocumentoTjbaJob. Pedido do dono do produto:
                                             o botão fica ali, OPACO e sem clique, até o arquivo chegar —
                                             e esta tela o troca sozinha (script no fim da partial). --}}
                                        <span data-comprovante-pendente aria-disabled="true"
                                              title="O tribunal ainda está gerando o documento. Esta tela se atualiza sozinha."
                                              class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded px-3 text-sm font-semibold text-white sm:w-auto"
                                              style="background-color:var(--ui-action);opacity:.45;cursor:not-allowed">
                                            <svg class="w-3 h-3 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25"/>
                                                <path fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" opacity=".9"/>
                                            </svg>
                                            Documento do tribunal a caminho…
                                        </span>
                                    @elseif(!empty($bloco['comprovante_indisponivel']))
                                        {{-- O PDF oficial não vai chegar: grande demais para o portal
                                             montar, não conferiu com a API, ou esgotou as tentativas. O
                                             veredito e o número ficam; o texto diz por quê. --}}
                                        <p class="flex items-start gap-1.5 text-sm text-gray-500">
                                            <svg class="mt-0.5 w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                            </svg>
                                            <span>{{ $bloco['comprovante_indisponivel'] }}</span>
                                        </p>
                                    @elseif(!empty($bloco['comprovante_url']) && !($ocultarComprovantes ?? false) && (!$mesaEditorial || empty($bloco['expansao_paginas'])))
                                        {{-- Comprovante arquivado localmente (rota app.consulta.comprovante):
                                             `<a>` para a visualização, e a peça `x-preview-arquivo`
                                             decide a superfície — modal no desktop, aba nativa no
                                             celular (nenhum navegador de celular pinta PDF em
                                             iframe). URL externa do órgão não é embutível: segue
                                             direto em nova aba. Sem `data-link` nos dois casos: o
                                             SPA não pode injetar arquivo dentro do `#app`. --}}
                                        @php
                                            $comprovantePath = parse_url($bloco['comprovante_url'], PHP_URL_PATH) ?: '';
                                            $comprovanteLocal = str_starts_with($comprovantePath, '/app/consulta/resultado/');
                                        @endphp
                                        @if($comprovanteLocal)
                                            {{-- Documento que o cliente COMPROU mostra os dois caminhos
                                                 lado a lado; comprovante comum fica só com o "ver".
                                                 O motivo é o celular: o "ver" abre o PDF na aba nativa,
                                                 e de lá salvar exige achar o menu do visualizador —
                                                 caro demais para o arquivo que motivou o pedido. --}}
                                            <span class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                                                <a href="{{ $bloco['comprovante_url'] }}?preview=1" target="_blank" rel="noopener noreferrer"
                                                   data-preview-url="{{ $bloco['comprovante_url'] }}?preview=1"
                                                   data-download-url="{{ $bloco['comprovante_url'] }}"
                                                   data-preview-nome="{{ $bloco['titulo'] }}"
                                                   onclick="return window.abrirPreviewArquivo ? window.abrirPreviewArquivo(event, this) : true"
                                                   class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded px-3 text-sm font-semibold text-white transition-opacity hover:opacity-90 sm:w-auto"
                                                   style="background-color:var(--ui-action)">
                                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                                    </svg>
                                                    {{ $bloco['comprovante_rotulo'] ?? 'Ver comprovante oficial' }}
                                                </a>
                                                @if(!empty($bloco['comprovante_entrega']))
                                                    {{-- Sem `data-link`: o SPA não pode injetar um PDF
                                                         dentro do `#app`. A rota sem `?preview=1` já
                                                         responde com `Content-Disposition: attachment`. --}}
                                                    <a href="{{ $bloco['comprovante_url'] }}"
                                                       class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 sm:w-auto">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v12m0 0l-4-4m4 4l4-4M5 20h14"/>
                                                        </svg>
                                                        Baixar
                                                    </a>
                                                @endif
                                            </span>
                                            @include('autenticado.consulta.partials._matricula-copia-leitura', [
                                                'fonteMatricula' => $bloco['chave'],
                                                'urlMatricula' => $bloco['comprovante_url'],
                                            ])
                                        @else
                                            <a href="{{ $bloco['comprovante_url'] }}" target="_blank" rel="noopener noreferrer"
                                               class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded px-3 text-sm font-semibold text-white transition-opacity hover:opacity-90 sm:w-auto"
                                               style="background-color:var(--ui-action)">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                                </svg>
                                                {{ $bloco['comprovante_rotulo'] ?? 'Ver comprovante oficial' }}
                                            </a>
                                        @endif
                                    @endif
                                    @if(!empty($bloco['comprovante_slot']))
                                        </div>
                                    @endif

                                            @if($autenticidadeUrl)
                                                <div class="consulta-fonte-leitura__verificador">
                                                    <span class="text-sm text-gray-500">Conferir autenticidade</span>
                                                    <span class="consulta-fonte-leitura__link-linha">
                                                        <a href="{{ $autenticidadeUrl }}" target="_blank" rel="noopener noreferrer"
                                                           class="consulta-fonte-leitura__endereco">{{ $autenticidadeUrl }}</a>
                                                        <a href="{{ $autenticidadeUrl }}" target="_blank" rel="noopener noreferrer"
                                                           class="consulta-fonte-leitura__autenticidade"
                                                           aria-label="Conferir autenticidade de {{ $bloco['titulo'] }} (abre em nova aba)">
                                                            Abrir <span aria-hidden="true">↗</span>
                                                        </a>
                                                    </span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </x-slot:resumo>
                                    {{-- Renovação automática no CORPO do card, não no resumo: a vista "mesa de
                                         análise" do resultado descarta o resumo e preserva o corpo. Inelegível não
                                         aparece aqui (spec): o motivo fica na aba Vencimentos. --}}
                                    @php $rnc = $renovacao[$bloco['chave'] ?? ''] ?? null; @endphp
                                    @if($rnc && ($rnc['elegivel'] || $rnc['ativa']))
                                        <div class="mb-3">
                                            @include('autenticado.consulta.partials._renovacao-controle', ['estado' => $rnc])
                                        </div>
                                    @endif
                                    {{-- Documento pago e ainda em fila: a linha do tempo vem ANTES dos
                                         campos. É a única pergunta que o cliente tem neste estado. --}}
                                    @if(!empty($bloco['acompanhamento']) && !($temEsperaDocumental ?? false))
                                        @include('autenticado.consulta.partials._acompanhamento-pedido', ['a' => $bloco['acompanhamento']])
                                    @endif

                                    {{-- AVISO DE INTERPRETAÇÃO — antes de qualquer número do card.
                                         A leitura errada acontece na primeira olhada ("18 matrículas"
                                         vira "18 imóveis"), então o aviso não pode morar no rodapé,
                                         onde ficava a nota azul. Fechado ele custa três linhas; o
                                         detalhe inteiro — os papéis possíveis, a base legal, a
                                         ausência de data e a saída — abre em um clique.
                                         Fonte única: ResultadoDetalhePresenter::ALERTA_INTERPRETACAO. --}}
                                    @if(!empty($bloco['alerta_interpretacao']))
                                        @php $al = $bloco['alerta_interpretacao']; @endphp
                                        {{-- Duas superfícies, dois trabalhos diferentes.
                                             FAIXA (sempre à vista): trabalho dela é PARAR o olho, então
                                             pode ser chamativa — fundo âmbar, barra e ícone. O texto
                                             dela é cinza escuro, não marrom: âmbar sobre âmbar foi o
                                             que deixou a primeira versão ilegível.
                                             MIOLO (só ao expandir): trabalho dele é ser LIDO, então é
                                             branco, sem cor nenhuma, um ponto maior e com a medida
                                             travada em 68ch — a 1440px o card tem ~1330px de largura,
                                             o que dava ~180 caracteres por linha, o dobro do que se lê
                                             sem perder a linha de volta.
                                             Hex inline, não `border-amber-*`/`bg-amber-*`: cor do
                                             Tailwind v4 compila oklch e não pinta em todo browser. --}}
                                        <div data-alerta class="rounded overflow-hidden border border-gray-200">
                                            <div class="px-2.5 py-2" style="background-color:var(--ui-tint-amber-bg);border-left:3px solid var(--ui-tint-amber-border)">
                                                <div class="flex items-start gap-2">
                                                    <svg class="h-4 w-4 mt-[1px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="#b45309" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 17h.01"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>
                                                    </svg>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="text-sm font-bold leading-snug text-gray-900">{{ $al['titulo'] }}</p>
                                                        <p class="text-sm leading-relaxed mt-1 text-gray-700" style="max-width:42rem">{{ $al['resumo'] }}</p>

                                                        {{-- `closest('[data-alerta]')` em vez de id: o partial repete
                                                             por participante e por fonte, e id colidindo abriria o
                                                             detalhe do card errado. --}}
                                                        <button type="button"
                                                                aria-expanded="false"
                                                                class="mt-2 text-sm font-semibold text-gray-700 hover:text-gray-900 underline decoration-dotted underline-offset-2"
                                                                onclick="var d=this.closest('[data-alerta]').querySelector('[data-alerta-detalhe]');var fechado=d.classList.toggle('hidden');this.setAttribute('aria-expanded',fechado?'false':'true');this.textContent=fechado?'Entender por que isso acontece':'Ocultar explicação';">
                                                            Entender por que isso acontece
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>

                                            <div data-alerta-detalhe class="hidden bg-white border-t border-gray-200 px-3 py-3">
                                                <div class="space-y-3" style="max-width:42rem">
                                                    @if(!empty($al['papeis']))
                                                        <div>
                                                            <p class="text-sm font-medium text-gray-500">{{ $al['papeis_titulo'] }}</p>
                                                            <div class="mt-1 flex flex-wrap gap-1">
                                                                @foreach($al['papeis'] as $papel)
                                                                    <span class="rounded px-2 py-1 text-sm text-gray-700" style="background-color:var(--ui-canvas)">{{ $papel }}</span>
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endif

                                                    @foreach(($al['detalhes'] ?? []) as $det)
                                                        <div>
                                                            <p class="text-sm font-semibold leading-snug text-gray-900">{{ $det['titulo'] }}</p>
                                                            <p class="text-sm leading-relaxed mt-1 text-gray-700">{{ $det['texto'] }}</p>
                                                        </div>
                                                    @endforeach

                                                    @if(!empty($al['saida']))
                                                        <div class="border-t border-gray-200 pt-2.5">
                                                            <p class="text-sm font-medium text-gray-500">{{ $al['saida_titulo'] }}</p>
                                                            <ul class="mt-1.5 space-y-1.5">
                                                                @foreach($al['saida'] as $caminho)
                                                                    <li class="text-sm leading-relaxed flex gap-2 text-gray-700">
                                                                        <span class="select-none text-gray-500 flex-shrink-0">&rarr;</span>
                                                                        <span>{{ $caminho }}</span>
                                                                    </li>
                                                                @endforeach
                                                            </ul>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    {{-- COMO LER ESTA CERTIDÃO — o alcance do documento, antes dos itens.
                                         "Negativa" lida sem isto vira "não tem processo" onde a certidão
                                         cobre uma comarca, só o 2º grau ou só o polo passivo. Mesma faixa
                                         âmbar do aviso de interpretação, e pela mesma razão (a leitura
                                         errada acontece na primeira olhada), mas sem "abrir": cada frase já
                                         é a explicação inteira. Fonte única: App\Support\RessalvaDeLeitura,
                                         a mesma dos e-mails de entrega. --}}
                                    @if(!empty($bloco['ressalvas_leitura']))
                                        <div data-ressalvas class="rounded overflow-hidden border border-gray-200">
                                            <div class="px-2.5 py-2" style="background-color:var(--ui-tint-amber-bg);border-left:3px solid var(--ui-tint-amber-border)">
                                                <div class="flex items-start gap-2">
                                                    <svg class="h-4 w-4 mt-[1px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="#b45309" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 17h.01"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>
                                                    </svg>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="text-sm font-bold leading-snug text-gray-900">Como ler esta certidão</p>
                                                        <ul class="mt-1.5 space-y-1.5" style="max-width:42rem">
                                                            @foreach($bloco['ressalvas_leitura'] as $ressalva)
                                                                <li class="text-sm leading-relaxed flex gap-2 text-gray-700">
                                                                    <span class="select-none text-gray-500 flex-shrink-0">&rarr;</span>
                                                                    <span>
                                                                        {{ is_array($ressalva) ? $ressalva['texto'] : $ressalva }}
                                                                        {{-- O atalho para a fonte que cobre a lacuna. PRÉ-SELECIONA na tela de
                                                                             consulta (mesmo caminho do alerta de vencimento): o preço e a
                                                                             confirmação continuam com o cliente. `data-link` porque é rota
                                                                             /app/*, logo navegação SPA. --}}
                                                                        @if(!empty($ressalva['acao']))
                                                                            {{-- O sublinhado fica só no RÓTULO: preço e ressalva de tipo são
                                                                                 legenda, e sublinhá-los junto dobrava o peso da linha. --}}
                                                                            <a href="{{ $ressalva['acao']['url'] }}" data-link data-no-active
                                                                               class="mt-1.5 inline-flex flex-wrap items-center gap-x-2 gap-y-0.5 text-sm font-semibold no-underline text-gray-800 hover:text-gray-900">
                                                                                <span class="underline decoration-dotted underline-offset-2">{{ $ressalva['acao']['rotulo'] }}</span>
                                                                                @if(!is_null($ressalva['acao']['preco']))
                                                                                    <span class="font-normal text-gray-600">R$ {{ number_format($ressalva['acao']['preco'], 2, ',', '.') }}</span>
                                                                                @endif
                                                                                {{-- 🔴 Pesquisa processual NUNCA se anuncia como certidão (lote 324). --}}
                                                                                @if(!empty($ressalva['acao']['nao_e_certidao']))
                                                                                    <span class="font-normal text-gray-600">· não é certidão</span>
                                                                                @endif
                                                                            </a>
                                                                        @endif
                                                                    </span>
                                                                </li>
                                                            @endforeach
                                                        </ul>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    @if(!empty($bloco['itens']))
                                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-3">
                                            @foreach($bloco['itens'] as $item)
                                                @continue($autenticidadeUrl && ($item['label'] ?? '') === 'Conferir autenticidade')
                                                <div class="min-w-0">
                                                    <dt class="text-sm font-medium text-gray-500">{{ $item['label'] }}</dt>
                                                    <dd @class(['text-sm text-gray-800 font-medium break-words mt-0.5', 'font-mono tabular-nums' => in_array($item['label'], $monoLabels, true)])>
                                                        @if(!empty($item['tooltip']))
                                                            <span class="underline decoration-dotted cursor-default" title="{{ $item['tooltip'] }}">{{ $item['valor'] }}</span>
                                                        @else
                                                            {{ $item['valor'] }}
                                                        @endif
                                                    </dd>
                                                </div>
                                            @endforeach
                                        </dl>
                                    @endif

                                    {{-- O QUE FOI PEDIDO. Fica junto do resultado porque as três perguntas
                                         que ele responde só existem aqui: "saiu com o dado certo?",
                                         "de qual imóvel/pessoa é esta falha?" e "o que redigito para
                                         pedir de novo?". Antes só o banco respondia.
                                         🔴 Vem de `advocacia.requisitos_alvo/_pf` + `_alvo_contexto`,
                                         NUNCA de `params()` — aquele array leva credencial do portal
                                         (ONR, GOV.BR) e este card também vira export e PDF. --}}
                                    @if(!empty($bloco['parametros']))
                                        @if($mesaEditorial)<details class="consulta-mesa__parametros"><summary>Dados usados na consulta</summary>
                                        @else<div><p class="text-sm font-medium text-gray-500 mb-1.5">Dados usados na consulta</p>@endif
                                            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-3">
                                                @foreach($bloco['parametros'] as $par)
                                                    <div class="min-w-0">
                                                        <dt class="text-sm font-medium text-gray-500">{{ $par['label'] }}</dt>
                                                        <dd class="text-sm text-gray-700 font-medium break-words mt-0.5 font-mono tabular-nums">{{ $par['valor'] }}</dd>
                                                    </div>
                                                @endforeach
                                            </dl>
                                        @if($mesaEditorial)</details>@else</div>@endif
                                    @elseif(!empty($bloco['parametros_ausentes']))
                                        {{-- Ausência EXPLICADA. Sem esta linha o bloco simplesmente some e
                                             quem olha não distingue "a tela quebrou" de "o dado não existe"
                                             — dúvida que vai direto para o suporte. --}}
                                        @if($mesaEditorial)<details class="consulta-mesa__parametros"><summary>Dados usados na consulta</summary>
                                        @else<div><p class="text-sm font-medium text-gray-500 mb-1.5">Dados usados na consulta</p>@endif
                                            <p class="text-sm text-gray-500 italic leading-relaxed">{{ $bloco['parametros_ausentes'] }}</p>
                                        @if($mesaEditorial)</details>@else</div>@endif
                                    @endif

                                    @if(!empty($bloco['regioes_trf']))
                                        {{-- Certidão Unificada do CJF: o resultado de CADA TRF. Sem esta tabela o
                                             card dizia só "Indeterminada" quando 3 de 5 regiões já tinham dito
                                             "nada consta" (lote 782). --}}
                                        <div class="mt-3 rounded border border-gray-200">
                                            <div class="border-b border-gray-200 px-3 py-2 text-xs font-semibold uppercase tracking-wide text-gray-500">
                                                Resultado por tribunal
                                            </div>
                                            <ul class="divide-y divide-gray-200">
                                                @foreach($bloco['regioes_trf'] as $regiao)
                                                    <li class="flex flex-wrap items-start gap-x-3 gap-y-1 px-3 py-2">
                                                        <span class="w-12 shrink-0 font-mono text-sm font-semibold text-gray-900">{{ $regiao['sigla'] }}</span>
                                                        <span class="w-36 shrink-0 text-center"><span class="inline-flex items-center rounded px-2 py-0.5 text-xs font-semibold text-white"
                                                              style="background-color: {{ $regiao['hex'] }}">{{ $regiao['rotulo'] }}</span></span>
                                                        <span class="min-w-0 flex-1 text-sm text-gray-600">
                                                            <span class="block text-xs text-gray-500">{{ $regiao['ufs'] }}</span>
                                                            @if(!empty($regiao['detalhe']))
                                                                <span class="block">{{ $regiao['detalhe'] }}</span>
                                                            @endif
                                                            @if(!empty($regiao['link']))
                                                                <a href="{{ $regiao['link'] }}" target="_blank" rel="noopener"
                                                                   class="text-sm font-semibold hover:underline" style="color:var(--ui-action)">Pedir no site do {{ $regiao['sigla'] }}</a>
                                                            @endif
                                                        </span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif

                                    @if(!empty($bloco['endereco_provavel']['principal']))
                                        @include('autenticado.consulta.partials._endereco-provavel', ['enderecoProvavel' => $bloco['endereco_provavel']])
                                    @endif

                                    {{-- O convite vem antes das listas: no pé do card, depois de dezenas de
                                         endereços e telefones, ninguém o via (Felipe, 17/12/2026). --}}
                                    @if(!empty($bloco['convite']))
                                        @include('autenticado.consulta.partials._convite-fonte', ['convite' => $bloco['convite']])
                                    @endif

                                    @foreach(($bloco['listas'] ?? []) as $lista)
                                        {{-- Lista longa (relação processual passa de 100 linhas) empurra tudo o que
                                             vem depois — inclusive a compra de páginas — para fora da tela. Acima do
                                             limite ela nasce cortada, com contador e toggle; aberta, rola dentro de
                                             si mesma em vez de esticar o card. --}}
                                        @php
                                            $linhas = $lista['linhas'] ?? [];
                                            $totalLinhas = count($linhas);
                                            $limiteLinhas = 5;
                                            $longa = $totalLinhas > $limiteLinhas;
                                            $listaId = 'lista-'.$bloco['chave'].'-'.$loop->index.($mesaEditorial ? '-'.$detalheId : '');
                                        @endphp
                                        {{-- Mesma superfície cinza das relações em Dados cadastrais (CNAEs/QSA):
                                             dá profundidade ao conjunto sem transformar cada registro em card. --}}
                                        <div class="rounded border border-gray-100 bg-gray-50 px-3 py-2.5"
                                             data-registros-encontrados>
                                            <div class="mb-1.5 flex items-baseline justify-between gap-3">
                                                <p class="text-sm font-medium text-gray-500">
                                                    {{ $lista['titulo'] }}
                                                </p>
                                                <span class="flex-none text-sm text-gray-500"
                                                      aria-label="{{ $totalLinhas }} {{ $totalLinhas === 1 ? 'registro' : 'registros' }}">
                                                    {{ $totalLinhas }} {{ $totalLinhas === 1 ? 'registro' : 'registros' }}
                                                </span>
                                            </div>
                                            <ul class="divide-y divide-gray-200">
                                                @foreach(($longa ? array_slice($linhas, 0, $limiteLinhas) : $linhas) as $linha)
                                                    @include('autenticado.consulta.partials._registro-estruturado', [
                                                        'linha' => $linha,
                                                        'varianteRegistro' => 'resultado',
                                                        'acoesRegistro' => $lista['acoes'][$loop->index] ?? [],
                                                        'processoRegistro' => $lista['processos'][$loop->index] ?? null,
                                                    ])
                                                @endforeach
                                            </ul>
                                            @if($longa)
                                                <ul id="{{ $listaId }}" class="hidden divide-y divide-gray-200 overflow-y-auto border-t border-gray-200" style="max-height: 30rem">
                                                    @foreach(array_slice($linhas, $limiteLinhas) as $linha)
                                                        @include('autenticado.consulta.partials._registro-estruturado', [
                                                            'linha' => $linha,
                                                            'varianteRegistro' => 'resultado',
                                                            'acoesRegistro' => $lista['acoes'][$limiteLinhas + $loop->index] ?? [],
                                                            'processoRegistro' => $lista['processos'][$limiteLinhas + $loop->index] ?? null,
                                                        ])
                                                    @endforeach
                                                </ul>
                                                <button type="button"
                                                        data-lista-alvo="{{ $listaId }}"
                                                        data-lista-total="{{ $totalLinhas }}"
                                                        data-lista-visiveis="{{ $limiteLinhas }}"
                                                        class="inline-flex min-h-11 items-center text-sm font-semibold hover:underline"
                                                        style="color:var(--ui-action)"
                                                        onclick="window.alternarListaConsulta && window.alternarListaConsulta(this)">
                                                    @php $registrosRestantes = $totalLinhas - $limiteLinhas; @endphp
                                                    Mostrar mais {{ $registrosRestantes }} {{ $registrosRestantes === 1 ? 'registro' : 'registros' }}
                                                </button>
                                            @endif
                                            @if(! empty($lista['planilha']))
                                                <div class="mt-2 border-t border-gray-200 pt-2.5">
                                                    <a href="{{ $lista['planilha']['url'] }}" download data-planilha-completa
                                                       class="inline-flex min-h-11 items-center rounded border px-3 py-1.5 text-sm font-semibold hover:underline"
                                                       style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); color: var(--ui-action)">
                                                        Baixar planilha com as {{ number_format($lista['planilha']['total'], 0, ',', '.') }} matrículas
                                                    </a>
                                                </div>
                                            @endif
                                            @if(! empty($lista['vigilancia_resultado_id']))
                                                {{-- A vigilância é do ALVO, não do processo: um atalho por lista. Abre
                                                     a escolha do tribunal (todos os que vigiam por CPF/CNPJ, com o preço
                                                     de cada um). Spec: docs/produtos/monitoramento-processos/monitorar-a-partir-do-card.md --}}
                                                @php $primeiroCnj = collect($lista['processos'] ?? [])->firstWhere('cnj', true); @endphp
                                                <div class="mt-2 border-t border-gray-200 pt-2.5">
                                                    <button type="button"
                                                            data-monitorar-card
                                                            data-foco="vigilancia"
                                                            data-resultado-id="{{ $lista['vigilancia_resultado_id'] }}"
                                                            @if($primeiroCnj) data-numero="{{ $primeiroCnj['numero'] }}" @endif
                                                            onclick="window.monitorarDoCard ? window.monitorarDoCard(this) : (window.location.href = '/app/vigilancia')"
                                                            class="inline-flex min-h-10 items-center gap-1.5 rounded border px-3 py-1.5 text-sm font-semibold hover:underline"
                                                            style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); color: var(--ui-action)">
                                                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                                                        </svg>
                                                        Cotar monitoramento de partes
                                                    </button>
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach

                                    @if(!empty($bloco['acoes_cadastro']))
                                        {{-- A SAÍDA do documento descoberto. Sem ela o CPF que a consulta produziu
                                             morria na tela: o usuário o recadastrava à mão em outra aba, redigitando
                                             o nome que a origem já tinha devolvido — e CPF digitado à mão é como
                                             nasce ficha sobre documento errado.
                                             🔴 Um botão por candidato, nunca "guardar todos": homônimo é o caso
                                             NORMAL desta fonte, e guardar a lista inteira encheria o cadastro de
                                             pessoas que não têm relação com o caso. --}}
                                        @php
                                            $acoesCad = $bloco['acoes_cadastro'];
                                            $cadPrefixo = 'guardar-'.$bloco['chave'].'-'.$acoesCad['resultado_id'];
                                            // Um clique: empresa própria (ou sem cliente) vai como "propria"; o resto, para o cliente do alvo.
                                            $umCliqueAssoc = !empty($acoesCad['cliente_propria']) || empty($acoesCad['cliente_id']) ? 'propria' : 'cliente';
                                        @endphp
                                        <div class="rounded border border-gray-200 bg-white px-3 py-2.5">
                                            @foreach($acoesCad['guardados'] ?? [] as $g)
                                                {{-- Titular salvo sozinho pelo job (pacote D): diz o que foi feito e deixa desfazer. --}}
                                                <p class="mb-2 text-sm leading-snug text-gray-700" id="{{ $cadPrefixo }}-g-{{ $g['participante_id'] }}">
                                                    Guardamos <span class="font-semibold text-gray-800">{{ $g['nome'] }}</span> ({{ $g['documento_rotulo'] }}) como parte relacionada a {{ $g['vinculo_rotulo'] }} ·
                                                    <a href="{{ $g['ficha_url'] }}" data-link class="underline">Abrir ficha</a> ·
                                                    <button type="button" class="min-h-10 cursor-pointer underline"
                                                            data-desfazer-url="{{ route('app.consulta.resultado.desfazer-titular', ['resultado' => $acoesCad['resultado_id']]) }}"
                                                            data-desfazer-participante="{{ $g['participante_id'] }}"
                                                            data-desfazer-linha="{{ $cadPrefixo }}-g-{{ $g['participante_id'] }}"
                                                            onclick="window.desfazerTitular && window.desfazerTitular(this)">Desfazer</button>
                                                </p>
                                            @endforeach
                                            @if(!empty($acoesCad['itens']))
                                            <p class="text-sm font-semibold text-gray-700">{{ $acoesCad['titulo'] }}</p>
                                            <p class="mt-1 text-sm leading-relaxed text-gray-600">{{ $acoesCad['ajuda'] }}</p>
                                            <ul class="mt-2 divide-y divide-gray-200">
                                                @foreach($acoesCad['itens'] as $itemCad)
                                                    @php $cadId = $cadPrefixo.'-'.$loop->index; @endphp
                                                    {{-- Uma LINHA por candidato, e só nome + CPF: nascimento e sexo já estão na relação
                                                         logo acima, e repeti-los aqui gastava três linhas por pessoa para dizer o que o
                                                         olho tinha acabado de ler. Eles seguem no payload e reaparecem na confirmação,
                                                         que é onde a escolha de fato acontece. --}}
                                                    <li class="py-2.5 min-w-0" id="{{ $cadId }}">
                                                        <p class="break-words text-sm leading-snug text-gray-700">
                                                            <span class="font-semibold text-gray-800">{{ $itemCad['nome'] ?? $itemCad['documento_formatado'] }}</span>
                                                            <span class="text-gray-600"> · {{ $itemCad['documento_rotulo'] ?? 'CPF '.$itemCad['documento_formatado'] }}</span>
                                                        </p>
                                                        <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                                            @if(empty($acoesCad['um_clique']))
                                                            <label for="{{ $cadId }}-sel" class="sr-only">{{ \App\Support\VinculoParticipante::tituloCampo() }}</label>
                                                            <select id="{{ $cadId }}-sel" class="max-w-full rounded border border-gray-300 px-2.5 py-2 text-sm">
                                                                @if(!empty($acoesCad['cliente_id']))
                                                                    <option value="cliente">Parte relacionada a {{ $acoesCad['cliente_rotulo'] }}</option>
                                                                @endif
                                                                <option value="propria">Parte relacionada à minha empresa</option>
                                                                <option value="novo_cliente">Cadastrar como Cliente</option>
                                                            </select>
                                                            @endif
                                                            <button type="button"
                                                                    class="inline-flex min-h-10 cursor-pointer items-center rounded px-3 py-2 text-sm font-semibold text-white"
                                                                    style="background-color:var(--ui-action)"
                                                                    data-guardar-url="{{ route('app.consulta.resultado.guardar-documento', ['resultado' => $acoesCad['resultado_id']]) }}"
                                                                    data-guardar-documento="{{ $itemCad['documento'] }}"
                                                                    data-guardar-nome="{{ $itemCad['nome'] }}"
                                                                    data-guardar-rotulo="{{ $itemCad['documento_rotulo'] ?? 'CPF '.$itemCad['documento_formatado'] }}"
                                                                    data-guardar-detalhe="{{ $itemCad['detalhe'] }}"
                                                                    @if(empty($acoesCad['um_clique'])) data-guardar-seletor="{{ $cadId }}-sel" @else data-guardar-associacao="{{ $umCliqueAssoc }}" data-guardar-destino="{{ $umCliqueAssoc === 'propria' ? 'Parte relacionada à sua empresa' : 'Parte relacionada a '.$acoesCad['cliente_rotulo'] }}" @endif
                                                                    data-guardar-linha="{{ $cadId }}"
                                                                    @if(!empty($acoesCad['cliente_id'])) data-guardar-cliente="{{ $acoesCad['cliente_id'] }}" @endif
                                                                    onclick="window.guardarDocumentoConsulta && window.guardarDocumentoConsulta(this)">
                                                                Guardar
                                                            </button>
                                                        </div>
                                                    </li>
                                                @endforeach
                                            </ul>
                                            @endif
                                        </div>
                                    @endif

                                    @php
                                        $emAndamento = ($bloco['badge']['label'] ?? '') === \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO;
                                        // "Em emissão" é o documento PAGO esperando o cartório — inclusive o pedido
                                        // represado por falta de crédito nosso no portal. Sem isto, esse estado caía no
                                        // ramo da mensagem cinza-itálico: nenhum aviso, nenhum motivo, nenhuma saída.
                                        // 🔴 Pelo `status_consulta`, não pelo badge: as fontes de DADO (matrícula,
                                        // certidão de inteiro teor) não recebem badge nenhum — `badge` vem null. Foi
                                        // por isso que o pedido represado do lote 305 apareceu sem aviso, sem motivo e
                                        // sem saída, com a mensagem em cinza-itálico.
                                        $emAndamento = $emAndamento || ($bloco['status_consulta'] ?? '') === 'EM_EMISSAO';
                                    @endphp
                                    @if($emAndamento)
                                        {{-- Estado ASSÍNCRONO (certidão de 2 etapas / entrega por e-mail): a consulta virou
                                             um pedido em processamento. Deixa EXPLÍCITO que não é veredito final — a emissão
                                             chega depois e o usuário é avisado. Não deixar como italic discreto. --}}
                                        <div class="rounded border px-2.5 py-2 flex items-start gap-2" style="background-color:var(--ui-tint-amber-bg); border-color:var(--ui-tint-amber-border);">
                                            <svg class="h-3.5 w-3.5 mt-[1px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="#b45309" stroke-width="2"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold leading-snug" style="color:var(--ui-tint-amber-text)">Pedido em andamento: aguardando emissão</p>
                                                @if(!empty($bloco['mensagem']))
                                                    <p class="text-sm leading-relaxed mt-1" style="color:var(--ui-tint-amber-text); overflow-wrap: anywhere">{{ $bloco['mensagem'] }}</p>
                                                @endif
                                                {{-- A garantia aparece durante a ESPERA, não só quando dá errado: é aqui
                                                     que a ansiedade existe. Sem ela o usuário leigo passa dias sem saber
                                                     se perdeu o dinheiro — e, se falhar, vê um crédito sem explicação no
                                                     extrato. Verdadeiro por construção: `CertidaoPedidoService::falhar()`
                                                     estorna em todo caminho de morte do pedido. --}}
                                                {{-- 🔴 Só quando NÃO há painel de acompanhamento no card. Onde ele
                                                     existe, a mesma promessa aparece com DATA na trilha ("Prazo do
                                                     IEF-MG — se não chegar até lá, o valor volta ao seu saldo"), e a
                                                     versão sem data aqui embaixo apenas repetia, mais fraca, o que já
                                                     estava dito melhor dois blocos acima. --}}
                                                @if(empty($bloco['acompanhamento']))
                                                    <p class="text-sm leading-relaxed mt-1 font-medium" style="color:var(--ui-tint-amber-text)">
                                                        {{-- "o documento", não "o tribunal": esta caixa serve as certidões
                                                             judiciais E as de cartório. Quem emite a certidão de inteiro
                                                             teor é o REGISTRO DE IMÓVEIS — chamar de tribunal na tela de um
                                                             documento de fé pública é o mesmo erro que o e-mail já teve
                                                             (corrigido em 2cd446fc), e aqui aparece bem embaixo do valor
                                                             pago, onde o cliente está mais atento. --}}
                                                        Você não perde o valor: se o documento não for emitido, devolvemos ao seu saldo automaticamente.
                                                    </p>
                                                @endif

                                                @include('autenticado.consulta.partials._contato-espera', [
                                                    'assunto' => $bloco['titulo'] ?? 'documento',
                                                ])
                                            </div>
                                        </div>
                                    @elseif(!empty($bloco['falha_destacada']))
                                        {{-- 🔴 Falha de fonte que COBROU e ESTORNOU (cartório). Mesma razão da caixa
                                             de "Em emissão" acima: em cinza-itálico o texto que explica o que houve
                                             com o dinheiro ficava com a tipografia mais apagada do card, e a tela
                                             inteira não tinha uma saída — o cliente lia "não repetimos sozinho" e
                                             parava ali. A ação some quando não há como refazer daqui. --}}
                                        <div class="rounded border px-2.5 py-2 flex items-start gap-2" style="background-color:var(--ui-tint-amber-bg); border-color:var(--ui-tint-amber-border);">
                                            <svg class="h-3.5 w-3.5 mt-[1px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="#b45309" stroke-width="2"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 8v5"/><path stroke-linecap="round" d="M12 16h.01"/></svg>
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold leading-snug" style="color:var(--ui-tint-amber-text)">{{ $bloco['falha_destacada']['titulo'] }}</p>
                                                @if(!empty($bloco['mensagem']))
                                                    <p class="text-sm leading-relaxed mt-1" style="color:var(--ui-tint-amber-text); overflow-wrap: anywhere">{{ $bloco['mensagem'] }}</p>
                                                @endif
                                                {{-- Falha que o cliente não resolve repetindo (origem fora do ar para todo
                                                     mundo): a saída é falar com quem consegue destravar. O canal é o
                                                     suporte TÉCNICO — origem nossa parada é defeito de plataforma, não
                                                     dúvida comercial. --}}
                                                @if(!empty($bloco['falha_destacada']['contato_suporte']))
                                                    @include('autenticado.consulta.partials._contato-admin', [
                                                        'assunto' => $bloco['titulo'] ?? 'consulta',
                                                    ])
                                                @endif
                                            </div>
                                        </div>
                                    @elseif(!empty($bloco['mensagem']))
                                        {{-- overflow-wrap:anywhere — mensagens oficiais trazem URLs longas sem espaço,
                                             que sem quebra alargam a coluna do grid e cortam o card à direita. --}}
                                        @if(mb_strlen($bloco['mensagem']) > 320)
                                            <details class="consulta-mensagem-longa">
                                                <summary><span class="consulta-mensagem-longa__previa">{{ Illuminate\Support\Str::limit($bloco['mensagem'], 220) }}</span><span class="consulta-mensagem-longa__acao"><span class="consulta-mensagem-longa__ver">Ver tudo</span><span class="consulta-mensagem-longa__recolher">Recolher</span><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg></span></summary>
                                                <p>{{ $bloco['mensagem'] }}</p>
                                            </details>
                                        @else
                                        <p class="text-sm text-gray-600 italic leading-relaxed border-l-2 border-gray-200 pl-3" style="overflow-wrap: anywhere">{{ $bloco['mensagem'] }}</p>
                                        @endif
                                    @endif

                                    {{-- A nota azul some quando o alerta âmbar já cobriu o assunto no topo:
                                         dizer a mesma coisa duas vezes no mesmo card treina o olho a
                                         pular as duas. Ela continua no PDF do lote e na API, onde não
                                         existe "abrir". --}}
                                    @if(!empty($bloco['nota']) && empty($bloco['alerta_interpretacao']))
                                        {{-- Nota didática (presenter): traduz a mensagem oficial — o que significa,
                                             onde o contribuinte verifica e o que a recusa NÃO prova. --}}
                                        <div class="rounded border border-blue-100 px-2.5 py-2" style="background-color: var(--ui-tint-action-bg)">
                                            <p class="text-sm leading-relaxed" style="color: var(--ui-tint-action-text); overflow-wrap: anywhere">{{ $bloco['nota'] }}</p>
                                        </div>
                                    @endif

                                    @if(!empty($bloco['leitura_matricula']))
                                        {{-- Leitura da matrícula por IA, logo abaixo do PDF (docs/produtos/leitura-matricula.md). --}}
                                        @include('autenticado.consulta.partials._leitura-matricula', [
                                            'leitura' => $bloco['leitura_matricula']['leitura'],
                                            'resultadoId' => $bloco['leitura_matricula']['resultado_id'],
                                        ])
                                    @endif

                                    @if ($origemFicha = \App\Support\ConviteFicha::origemResultado($bloco))
                                        <x-convite-ficha :origem="$origemFicha" />
                                    @endif

                                    @if(!empty($bloco['expansao_paginas']))
                                        @if(!empty($bloco['comprovante_url']) && (($ocultarComprovantes ?? false) || $mesaEditorial))
                                            @include('autenticado.consulta.partials._comprovante-acoes', [
                                                'comprovantes' => [[
                                                    'comprovante_url' => $bloco['comprovante_url'],
                                                    'titulo' => $bloco['titulo'],
                                                ]],
                                                'posicao' => 'expansao',
                                            ])
                                        @endif
                                        @include('autenticado.consulta.partials._expansao-paginas-oferta', [
                                            'exp' => $bloco['expansao_paginas'],
                                            'expId' => 'exp-'.$bloco['chave'].'-'.substr(md5($bloco['expansao_paginas']['url'] ?? $bloco['expansao_paginas']['contato_url'] ?? $bloco['chave']), 0, 6),
                                            'expFonte' => $bloco['titulo'],
                                            'expIntro' => null,
                                        ])
                                    @endif

                                    @if(!empty($bloco['complemento_periodos']))
                                        @include('autenticado.consulta.partials._complemento-periodos-oferta', ['comp' => $bloco['complemento_periodos']])
                                    @endif

                                    @if(!empty($bloco['emissao_ficha']))
                                        {{-- JUCESP: por CNPJ a origem só BUSCA e devolve os NIREs; a ficha
                                             (capital, objeto social, quadro societário) sai apenas quando a
                                             consulta é endereçada por NIRE — e isso é uma 2ª chamada paga.
                                             Quem escolhe o registro é o usuário: um CNPJ pode ter dois NIREs
                                             na Junta, e emitir o errado é pior que pedir um clique. --}}
                                        @php
                                            $fic = $bloco['emissao_ficha'];
                                            $ficId = 'ficha-'.$bloco['chave'].'-'.substr(md5($fic['url']), 0, 6);
                                        @endphp
                                        <div class="rounded border px-2.5 py-2" style="border-color:var(--ui-tint-amber-border);background-color:var(--ui-tint-amber-bg)">
                                            <p class="text-sm leading-relaxed" style="color:var(--ui-tint-amber-text)">
                                                @php $totalNires = count($fic['nires']); @endphp
                                                A JUCESP devolveu {{ $totalNires }} {{ $totalNires === 1 ? 'registro' : 'registros' }} para este CNPJ,
                                                mas a <strong>ficha cadastral</strong> (capital, objeto social e quadro
                                                societário) só é emitida por NIRE.
                                            </p>
                                            <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                                @if(count($fic['nires']) > 1)
                                                    <label for="{{ $ficId }}" class="text-sm font-medium" style="color:var(--ui-tint-amber-text)">Empresa</label>
                                                    <select id="{{ $ficId }}"
                                                            class="max-w-full rounded border px-2.5 py-2 text-sm"
                                                            style="border-color:var(--ui-tint-red-border)">
                                                        @foreach($fic['nires'] as $opcao)
                                                            <option value="{{ $opcao['nire'] }}">
                                                                {{ $opcao['nire'] }}@if(!empty($opcao['nome'])): {{ $opcao['nome'] }}@endif
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @endif
                                                <button type="button" id="{{ $ficId }}-btn"
                                                        data-ficha-url="{{ $fic['url'] }}"
                                                        data-ficha-preco="{{ $fic['preco'] }}"
                                                        data-ficha-nire="{{ $fic['nires'][0]['nire'] }}"
                                                        @if(count($fic['nires']) > 1) data-ficha-seletor="{{ $ficId }}" @endif
                                                        class="inline-flex min-h-10 items-center gap-1 rounded px-3 py-2 text-sm font-semibold text-white"
                                                        style="background-color:#b45309"
                                                        onclick="window.emitirFichaJucesp && window.emitirFichaJucesp(this)">
                                                    Ver a ficha desta empresa: {{ $fic['preco_label'] }}
                                                </button>
                                            </div>
                                            <p class="mt-1.5 text-sm leading-relaxed" style="color:var(--ui-tint-amber-text)">
                                                Se a JUCESP não devolver a ficha, o valor é estornado.
                                            </p>
                                        </div>
                                    @endif

                                    @if(!empty($bloco['svr']))
                                        @include('autenticado.consulta.partials._svr-tela', ['svr' => $bloco['svr']])
                                    @endif

                            </x-card-retratil>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
@endif


{{-- Documento oficial "a caminho" (TJBA): a tela se atualiza sozinha quando o PDF chega.
     Relê a PRÓPRIA página por AJAX (a mesma URL devolve o fragmento — ver o SPA) e troca só o
     invólucro `[data-comprovante-slot]` cujo botão deixou de estar pendente. Nada de rota nova:
     quem decide o que o card mostra continua sendo o presenter, numa fonte só.
     ⚠️ Timer GLOBAL e limpo a cada execução: o SPA re-executa este script a cada render, e sem
     isso cada navegação deixaria uma sondagem viva batendo numa página que já saiu da tela. --}}
@once
<script>
(function () {
    clearInterval(window.__comprovanteATempo);
    if (!document.querySelector('[data-comprovante-slot] [data-comprovante-pendente]')) return;

    var voltas = 0;
    var MAX_VOLTAS = 60; // 5 min a cada 5 s — o job insiste por horas; a tela não precisa.

    window.__comprovanteATempo = setInterval(function () {
        var pendentes = document.querySelectorAll('[data-comprovante-slot] [data-comprovante-pendente]');
        if (!pendentes.length || ++voltas > MAX_VOLTAS) {
            clearInterval(window.__comprovanteATempo);
            if (pendentes.length) {
                pendentes.forEach(function (el) { el.lastChild.textContent = ' Documento ainda a caminho: recarregue a página mais tarde'; });
            }
            return;
        }

        fetch(location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.text() : ''; })
            .then(function (html) {
                if (!html) return;
                var novo = new DOMParser().parseFromString(html, 'text/html');
                pendentes.forEach(function (el) {
                    var slot = el.closest('[data-comprovante-slot]');
                    var chave = slot && slot.getAttribute('data-comprovante-slot');
                    if (!chave) return;
                    var fresco = novo.querySelector('[data-comprovante-slot="' + CSS.escape(chave) + '"]');
                    if (fresco && !fresco.querySelector('[data-comprovante-pendente]')) {
                        slot.innerHTML = fresco.innerHTML;
                    }
                });
            })
            .catch(function () { /* a próxima volta tenta de novo */ });
    }, 5000);
})();
</script>
@endonce

{{-- Visualizador do comprovante — peça única, compartilhada com /app/arquivos.
     No desktop abre em modal; no celular o próprio `<a target="_blank"` do gatilho leva
     ao visualizador nativo (iframe de PDF não pinta em navegador de celular). --}}
<x-preview-arquivo />
