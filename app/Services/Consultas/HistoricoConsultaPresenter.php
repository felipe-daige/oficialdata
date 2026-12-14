<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\EstadoFonteConsulta;

class HistoricoConsultaPresenter
{
    public function __construct(private DesfechoLoteResolver $desfecho) {}

    /**
     * Monta o resumo visual de um lote sem disparar queries adicionais.
     *
     * @param  array{fontes_ok:int, fontes_falha:int}|null  $contagemFontes  agregado de
     *                                                                       `DesfechoLoteResolver::contagemPorLote()`
     * @param  array<string, mixed>|null  $painelNacional  `PainelBuscaNacional::montar()` quando o lote
     *                                                     é a busca processual nacional
     * @return array<string, mixed>
     */
    public function paraLote(ConsultaLote $lote, ?array $contagemFontes = null, array $estadosFontes = [], ?array $painelNacional = null): array
    {
        $desfecho = $this->desfecho->paraLote($lote, $contagemFontes);

        // 🔴 O status da COLUNA é o desfecho por fonte, não `consulta_lotes.status`. Aquele campo
        // vale CONCLUIDO em todo fechamento — inclusive no lote que estornou tudo por não ter
        // entregue nada — então "Finalizado" ali só quer dizer "o batch terminou".
        $previsaoEmissao = $this->previsaoEmEmissao($lote);
        $status = $this->selo($desfecho['codigo'], $previsaoEmissao);

        $alvosDosResultados = $lote->relationLoaded('resultados')
            ? $lote->resultados->map(function ($resultado) {
                $entidade = $resultado->participante ?: $resultado->cliente;
                $payload = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
                $contexto = is_array($payload['_alvo_contexto'] ?? null) ? $payload['_alvo_contexto'] : [];

                // 🔴 `razao_social` do payload é de quem a FONTE respondeu, e nem sempre é o alvo
                // da linha: na busca direta por telefone o cadastro grátis rodou no solicitante
                // (PJ) enquanto a linha já pertence ao titular (PF), então o histórico do lote
                // #1081 rotulava o CPF da pessoa com a razão social do escritório. Pessoa física
                // não tem razão social — num alvo PF o payload não opina. Vale para a linha
                // legada, anterior à quarentena do `PayloadSolicitanteTelefone`.
                $documentoDaLinha = (string) ($entidade?->documento ?: ($contexto['documento'] ?? ''));
                $razaoDoPayload = Documento::ehCpf($documentoDaLinha) ? null : ($payload['razao_social'] ?? null);

                return [
                    'nome' => $this->primeiroNome([
                        $razaoDoPayload,
                        $entidade?->razao_social,
                        $entidade?->nome_fantasia,
                        // 🔴 PF guarda o nome em `clientes.nome`; `razao_social` fica NULO. Sem
                        // esta linha todo alvo pessoa física caía no rótulo "Consulta de 1 alvo".
                        $entidade?->nome ?? null,
                        // Alvo avulso digitado na hora: o nome pode existir só no contexto que o
                        // job gravou, antes de qualquer fonte responder.
                        $contexto['nome'] ?? null,
                        $payload['nome'] ?? null,
                    ]),
                    'documento' => $entidade?->documento
                        ?? $contexto['documento']
                        ?? $payload['cnpj']
                        ?? $payload['documento']
                        ?? null,
                ];
            })->filter(fn (array $alvo) => $alvo['nome'] !== '' || ! empty($alvo['documento']))
            : collect();

        $alvosDoVinculo = $lote->relationLoaded('participantes')
            ? $lote->participantes->map(fn ($participante) => [
                'nome' => $this->primeiroNome([$participante->razao_social, $participante->nome_fantasia]),
                'documento' => $participante->documento,
            ])
            : collect();

        $alvos = ($alvosDosResultados->isNotEmpty() ? $alvosDosResultados : $alvosDoVinculo)
            ->unique(fn (array $alvo) => $alvo['documento'] ?: $alvo['nome'])
            ->values();

        $alvoPrincipal = $alvos->first();
        $documentoPrincipal = (string) ($alvoPrincipal['documento'] ?? '');
        $tipoAlvo = match (true) {
            Documento::ehCpf($documentoPrincipal) => 'PF',
            Documento::ehCnpj($documentoPrincipal) => 'PJ',
            default => null,
        };

        $nomePrincipal = trim((string) ($alvoPrincipal['nome'] ?? ''));
        if ($nomePrincipal === '') {
            // Sem nome em lugar nenhum, o documento ainda identifica o alvo melhor que uma
            // contagem — "Consulta de 1 alvo" é o último recurso, não o penúltimo.
            $nomePrincipal = $documentoPrincipal !== ''
                ? ($tipoAlvo === 'PF' ? Cpf::formatar($documentoPrincipal) : Cnpj::formatar($documentoPrincipal))
                : 'Consulta de '.number_format($lote->total_participantes, 0, ',', '.').' alvo'
                    .($lote->total_participantes === 1 ? '' : 's');
        }

        $resultadosTotal = (int) ($lote->resultados_count ?? 0);
        $resultadosSucesso = (int) ($lote->resultados_sucesso_count ?? 0);
        $resultadosFalha = (int) ($lote->resultados_falha_count ?? 0);
        $resultadosPendentes = max(0, $resultadosTotal - $resultadosSucesso - $resultadosFalha);

        $fontesOk = $desfecho['fontes_ok'];
        $fontesFalha = $desfecho['fontes_falha'];
        $fontesTotal = $fontesOk + $fontesFalha;

        // A coluna Resultado conta FONTES, não linhas: o lote de um alvo com cinco fontes onde
        // quatro saíram e uma falhou dizia "1 disponível" e nada mais.
        [$resultadoTitulo, $resultadoHex] = match ($desfecho['codigo']) {
            DesfechoLoteResolver::FINALIZADO => [
                $fontesOk > 0
                    ? number_format($fontesOk, 0, ',', '.').' '.($fontesOk === 1 ? 'resposta recebida' : 'respostas recebidas')
                    : 'Sem resultado',
                '#047857',
            ],
            DesfechoLoteResolver::PARCIAL => [
                number_format($fontesOk, 0, ',', '.').' de '.number_format($fontesTotal, 0, ',', '.').' fontes',
                '#b45309',
            ],
            DesfechoLoteResolver::ERRO => [
                $desfecho['expirado'] ? 'Expirou sem resposta' : 'Não concluída',
                '#b45309',
            ],
            default => ['Aguardando resultados', '#b45309'],
        };

        if ($previsaoEmissao !== false) {
            [$resultadoTitulo, $resultadoHex] = ['Aguardando a origem', '#b45309'];
        }

        $resultadoDetalhe = match (true) {
            $previsaoEmissao !== false => $previsaoEmissao !== null
                ? 'Previsão: '.$previsaoEmissao
                : 'Documento em emissão',
            $fontesFalha > 0 => number_format($fontesFalha, 0, ',', '.').' '
                .($fontesFalha === 1 ? 'fonte com falha' : 'fontes com falha'),
            $resultadosFalha > 0 => number_format($resultadosFalha, 0, ',', '.').' com falha',
            $desfecho['expirado'] => 'Sem retorno em '.$this->desfecho->janelaMinutos().' min',
            $resultadosPendentes > 0 => number_format($resultadosPendentes, 0, ',', '.').' em processamento',
            $lote->processado_em !== null => 'Concluída às '.$lote->processado_em->format('H:i'),
            default => null,
        };

        $resultadoEstados = [];
        if ($estadosFontes !== []) {
            $partes = [];
            foreach (['regular' => ['regular', 'regulares'], 'irregular' => ['irregular', 'irregulares'], 'indeterminado' => ['indeterminada', 'indeterminadas'], 'indisponivel' => ['indisponível', 'indisponíveis'], 'falha' => ['falha de integração', 'falhas de integração'], 'erro' => ['erro na fonte', 'erros na fonte'], 'pendente' => ['pendente', 'pendentes'], 'nao_encontrado' => ['não encontrado', 'não encontrados'], 'documento' => ['com documento disponível', 'com documento disponível'], 'informativo' => ['resposta informativa', 'respostas informativas']] as $estado => $rotulos) {
                $total = $estadosFontes[$estado] ?? 0;
                if ($total > 0) {
                    $rotulo = $total.' '.$rotulos[$total === 1 ? 0 : 1];
                    $partes[] = $rotulo;
                    $resultadoEstados[] = ['label' => $rotulo, 'estado' => $estado, 'hex' => EstadoFonteConsulta::hex($estado)];
                }
            }
            if ($previsaoEmissao === false && in_array($desfecho['codigo'], [DesfechoLoteResolver::FINALIZADO, DesfechoLoteResolver::PARCIAL], true)) {
                $resultadoTitulo = array_sum($estadosFontes).' '.(array_sum($estadosFontes) === 1 ? 'fonte analisada' : 'fontes analisadas');
                $resultadoDetalhe = implode(' · ', $partes) ?: $resultadoDetalhe;
                $resultadoHex = ($estadosFontes['irregular'] ?? 0) > 0 ? '#dc2626'
                    : (array_sum(array_intersect_key($estadosFontes, array_flip(['indeterminado', 'indisponivel', 'falha', 'erro', 'pendente']))) > 0 ? '#b45309'
                        : (($estadosFontes['regular'] ?? 0) === array_sum($estadosFontes) ? '#047857' : '#64748b'));
                $status['hex'] = $resultadoHex;
            }
        }

        // O rótulo do produto é BADGE de coluna estreita: fica curto e o volume vai para a linha
        // de apoio. Antes o lote à la carte jogava "Consulta avulsa · 17 fontes" numa célula de
        // 15% com `nowrap` e o texto invadia a coluna Resultado.
        $fontes = is_array($lote->fontes_selecionadas)
            ? array_values(array_filter($lote->fontes_selecionadas, fn ($chave) => is_string($chave) && $chave !== ''))
            : [];
        $totalFontes = count($fontes);
        $nomesFontes = array_map(
            fn (string $chave) => \App\Support\NomeFonte::de($chave),
            $fontes,
        );

        $resumo = is_array($lote->resultado_resumo) ? $lote->resultado_resumo : [];
        $tela = \App\Support\TelaOrigemConsulta::rotulo($lote->origem, [
            'monitoramento' => (bool) ($lote->eh_monitoramento ?? false),
            'modo' => $resumo['modo'] ?? null,
            'tier' => $resumo['tier'] ?? null,
        ]);

        $linha = [
            'busca_nacional' => $painelNacional !== null,
            'status' => $status,
            'desfecho' => $desfecho['codigo'],
            'produto' => [
                'nome' => $lote->plano?->nome ?? ($totalFontes > 0 ? 'Avulsa' : 'Consulta'),
                'hex' => match (true) {
                    $lote->plano?->codigo === 'validacao' => '#1d4ed8',
                    $lote->plano?->codigo === 'licitacao' => '#7c3aed',
                    $lote->plano?->codigo === 'compliance' => '#0f766e',
                    $lote->plano?->codigo === 'due_diligence' => '#b45309',
                    $lote->plano === null && $totalFontes > 0 => '#334155',
                    default => '#4b5563',
                },
                'detalhe' => $totalFontes > 0
                    ? $totalFontes.' '.($totalFontes === 1 ? 'fonte' : 'fontes')
                    : null,
                // Tooltip com a seleção completa — a célula mostra só a contagem.
                'detalhe_titulo' => implode(' · ', $nomesFontes),
                // A TELA que pediu (Consultas, Investigação, Processos...). Lote anterior ao
                // registro da tela cai no "Manual/Automática" de antes.
                'origem' => $tela ?? (($lote->eh_monitoramento ?? false) ? 'Automática' : 'Manual'),
                'origem_titulo' => $tela !== null
                    ? 'Pedida em: '.$tela
                    : (($lote->eh_monitoramento ?? false) ? 'Consulta automática' : 'Consulta manual'),
            ],
            'alvo' => [
                'nome' => $nomePrincipal,
                'tipo' => $tipoAlvo,
                'documento' => $documentoPrincipal !== ''
                    ? ($tipoAlvo === 'PF'
                        ? Cpf::formatar($documentoPrincipal)
                        : Cnpj::formatar($documentoPrincipal))
                    : null,
                'outros_total' => max(0, (int) $lote->total_participantes - 1),
                'outros_nomes' => $alvos->skip(1)
                    ->pluck('nome')
                    ->filter()
                    ->take(2)
                    ->implode(' · '),
            ],
            'resultado' => [
                'titulo' => $resultadoTitulo,
                'estados' => $resultadoEstados,
                'hex' => $resultadoHex,
                'detalhe' => $resultadoDetalhe,
                'sucessos' => $fontesOk,
                'falhas' => $fontesFalha,
            ],
            'data_label' => $lote->created_at->isToday()
                ? 'Hoje'
                : ($lote->created_at->isYesterday() ? 'Ontem' : $lote->created_at->format('d/m')),
        ];

        return $painelNacional === null ? $linha : $this->comBuscaNacional($linha, $painelNacional, $desfecho);
    }

    /**
     * Busca processual nacional (23/11/2026, lote #1170): a linha dizia "Avulsa · 103 fontes" e
     * contava as pesquisas no vocabulário de certidão ("4 irregulares"). Agora o badge diz o que é,
     * e o resultado usa os números da tela do lote (`PainelBuscaNacional`, o mesmo desfecho da API):
     * duas leituras do mesmo lote não podem discordar.
     *
     * 🔴 Nenhuma pesquisa some do resumo: os contadores juntos somam TODAS as pesquisas da busca
     * (com processo + sem processo + inconclusivas + sem resposta + na fila). O detalhe de cada uma
     * fica na tela do lote e em `?visao=completa` (atalho "Ver cada pesquisa" no menu da linha).
     *
     * @param  array<string, mixed>  $linha
     * @param  array<string, mixed>  $painel
     * @param  array<string, mixed>  $desfecho
     * @return array<string, mixed>
     */
    private function comBuscaNacional(array $linha, array $painel, array $desfecho): array
    {
        $num = fn (int $n): string => number_format($n, 0, ',', '.');
        $previstas = (int) $painel['previstas'];
        $grupos = $painel['grupos'];
        $comProcesso = (int) $painel['resumo']['com_processo'];
        $processos = (int) $painel['resumo']['processos'];

        $linha['produto']['nome'] = 'Busca nacional';
        $linha['produto']['hex'] = '#1e3a8a';
        $linha['produto']['detalhe'] = $num($previstas).' '.($previstas === 1 ? 'pesquisa' : 'pesquisas');
        $linha['produto']['detalhe_titulo'] = 'Busca processual nacional: '.$num($previstas)
            .($previstas === 1 ? ' pesquisa' : ' pesquisas').' em '.$num((int) $painel['distintos']).' tribunais'
            // A célula corta a origem no desktop ("103 pesquisas · Co…"): o tooltip a repete inteira.
            .' · '.$linha['produto']['origem_titulo'];

        $estados = [];
        foreach ([
            ['processo', $comProcesso, 'com processo', 'com processo', '#1d4ed8'],
            ['nada', (int) $grupos['sem_processo'], 'sem processo', 'sem processo', '#64748b'],
            ['inconclusivo', (int) $grupos['inconclusivos'], 'inconclusiva', 'inconclusivas', '#b45309'],
            ['falhou', (int) $grupos['falhas'], 'não respondeu', 'não responderam', '#dc2626'],
            ['fila', (int) $grupos['na_fila'], 'na fila', 'na fila', '#94a3b8'],
        ] as [$estado, $total, $singular, $plural, $hex]) {
            if ($total > 0) {
                $estados[] = ['label' => $num($total).' '.($total === 1 ? $singular : $plural), 'estado' => $estado, 'hex' => $hex];
            }
        }

        $terminal = (bool) $painel['terminal'];
        // "Não concluída" também sai do painel: nenhuma pesquisa com desfecho. O `$desfecho` genérico
        // conta `_fontes_meta`, e a tela do lote conta a projeção; a linha segue a tela do lote.
        $erro = $terminal && $comProcesso + (int) $grupos['sem_processo'] + (int) $grupos['inconclusivos'] === 0;

        // Lote que fechou sem entregar nada mantém o título de falha ("Expirou sem resposta").
        if (! $terminal) {
            $titulo = $num((int) $painel['feitas']).' de '.$num($previstas).' pesquisas';
        } elseif ($erro) {
            $titulo = $desfecho['codigo'] === DesfechoLoteResolver::ERRO ? $linha['resultado']['titulo'] : 'Não concluída';
        } else {
            $titulo = $comProcesso > 0
                ? $num($processos).' '.($processos === 1 ? 'processo achado' : 'processos achados')
                : 'Nenhum processo';
        }

        $linha['resultado']['titulo'] = $titulo;
        $linha['resultado']['estados'] = $estados;
        $linha['resultado']['detalhe'] = ! $terminal && $painel['agora'] !== []
            ? 'Pesquisando agora: '.implode(', ', $painel['agora'])
            : ($terminal ? $linha['resultado']['detalhe'] : null);
        $linha['resultado']['hex'] = match (true) {
            ! $terminal, $erro, (int) $grupos['falhas'] > 0, (int) $grupos['inconclusivos'] > 0 => '#b45309',
            $comProcesso > 0 => '#1d4ed8',
            default => '#047857',
        };
        // Mesmo critério das demais linhas: concluída, o filete e o selo seguem a cor do resultado.
        if ($terminal && ! $erro) {
            $linha['status']['hex'] = $linha['resultado']['hex'];
        }

        return $linha;
    }

    /** Contagens visuais por fonte e alvo, em uma leitura para a página inteira. */
    public function estadosPorLotes(array $ids): array
    {
        $out = [];
        $pares = [];
        $registry = app(FonteRegistry::class);
        $presenter = app(ResultadoDetalhePresenter::class);
        // Todos os alvos da página, não só os três carregados para os nomes do preview.
        $resultados = ConsultaResultado::query()->whereIn('consulta_lote_id', $ids)
            ->with(['participante.cliente', 'cliente', 'lote.plano'])->orderBy('id')->get();
        foreach ($resultados as $resultado) {
            $dados = (array) $resultado->resultado_dados;
            $metas = (array) ($dados['_fontes_meta'] ?? []);
            $erros = (array) ($dados['_fontes_erro'] ?? []);
            $chaves = array_unique(array_merge(array_keys($metas), array_keys($erros), (array) ($dados['consultas_realizadas'] ?? []), array_keys($dados)));
            $esperadas = [];
            foreach ($registry->todas() as $fonte) {
                if (in_array($fonte->chave(), $chaves, true) || array_intersect($fonte->fornece(), $chaves)) {
                    $esperadas[] = $fonte->chave();
                }
            }
            $documento = Documento::normalizar((string) ($resultado->alvo_documento
                ?: ($dados['_alvo_contexto']['documento'] ?? $resultado->participante?->documento
                    ?? $resultado->cliente?->documento ?? $dados['cnpj'] ?? $dados['cpf'] ?? '')));
            $alvo = $documento !== '' ? 'doc:'.$documento
                : ($resultado->participante_id ? 'participante:'.$resultado->participante_id
                    : ($resultado->cliente_id ? 'cliente:'.$resultado->cliente_id : 'resultado:'.$resultado->id));
            foreach ($presenter->blocos($resultado, array_unique($esperadas), somenteClassificacao: true) as $bloco) {
                $chave = $bloco['chave'];
                $vendida = array_search($chave, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);
                $chave = $vendida !== false ? $vendida : $chave;
                $pares[$resultado->consulta_lote_id][$alvo][$chave] = EstadoFonteConsulta::desfecho($bloco);
            }
        }
        foreach ($pares as $id => $alvos) {
            foreach ($alvos as $fontes) {
                foreach ($fontes as $estado) {
                    $out[$id][$estado] = ($out[$id][$estado] ?? 0) + 1;
                }
            }
        }

        return $out;
    }

    /** Previsão da origem: false quando nada está em emissão, null sem prazo informado. */
    /**
     * Selo de status do lote, o mesmo da coluna Status do histórico (a tela inicial também usa).
     * Para o "Em emissão" aparecer, o lote precisa vir com `resultados.resultado_dados` carregado.
     *
     * @return array{label: string, hex: string}
     */
    public function seloDoLote(ConsultaLote $lote, ?array $contagemFontes = null): array
    {
        return $this->selo($this->desfecho->paraLote($lote, $contagemFontes)['codigo'], $this->previsaoEmEmissao($lote));
    }

    /** @return array{label: string, hex: string} */
    private function selo(string $codigo, string|false|null $previsaoEmissao): array
    {
        // 🔴 Documento pago e ainda em fila na origem (inteiro teor, certidão por e-mail): o lote
        // fecha na etapa 1 e o desfecho conta a fonte como entregue, então a linha dizia
        // "Finalizado · Concluída às 11h35" com o cartório ainda emitindo (lote 888, 2026-10-08).
        if ($previsaoEmissao !== false) {
            return ['label' => 'Em emissão', 'hex' => '#b45309'];
        }

        return match ($codigo) {
            DesfechoLoteResolver::FINALIZADO => ['label' => 'Finalizado', 'hex' => '#047857'],
            DesfechoLoteResolver::PARCIAL => ['label' => 'Parcial', 'hex' => '#b45309'],
            DesfechoLoteResolver::ERRO => ['label' => 'Erro', 'hex' => '#b45309'],
            DesfechoLoteResolver::PROCESSANDO => ['label' => 'Processando', 'hex' => '#b45309'],
            default => ['label' => 'Pendente', 'hex' => '#9ca3af'],
        };
    }

    private function previsaoEmEmissao(ConsultaLote $lote): string|false|null
    {
        if (! $lote->relationLoaded('resultados')) {
            return false;
        }

        foreach ($lote->resultados as $resultado) {
            foreach ((array) $resultado->resultado_dados as $bloco) {
                if (! is_array($bloco) || ($bloco['status_consulta'] ?? null) !== 'EM_EMISSAO') {
                    continue;
                }

                try {
                    $iso = trim((string) ($bloco['previsao_entrega_em'] ?? ''));

                    return $iso === ''
                        ? null
                        : \Carbon\CarbonImmutable::parse($iso)->setTimezone('America/Sao_Paulo')->format('d/m \\à\\s H\\hi');
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        return false;
    }

    private function primeiroNome(array $candidatos): string
    {
        foreach ($candidatos as $candidato) {
            $nome = trim((string) ($candidato ?? ''));
            if ($nome !== '') {
                return $nome;
            }
        }

        return '';
    }
}
