<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Documento;

class HistoricoConsultaPresenter
{
    public function __construct(private DesfechoLoteResolver $desfecho) {}

    /**
     * Monta o resumo visual de um lote sem disparar queries adicionais.
     *
     * @param  array{fontes_ok:int, fontes_falha:int}|null  $contagemFontes  agregado de
     *                                                                       `DesfechoLoteResolver::contagemPorLote()`
     * @return array<string, mixed>
     */
    public function paraLote(ConsultaLote $lote, ?array $contagemFontes = null): array
    {
        $desfecho = $this->desfecho->paraLote($lote, $contagemFontes);

        // 🔴 O status da COLUNA é o desfecho por fonte, não `consulta_lotes.status`. Aquele campo
        // vale CONCLUIDO em todo fechamento — inclusive no lote que estornou tudo por não ter
        // entregue nada — então "Finalizado" ali só quer dizer "o batch terminou".
        $status = match ($desfecho['codigo']) {
            DesfechoLoteResolver::FINALIZADO => ['label' => 'Finalizado', 'hex' => '#047857'],
            DesfechoLoteResolver::PARCIAL => ['label' => 'Parcial', 'hex' => '#b45309'],
            DesfechoLoteResolver::ERRO => ['label' => 'Erro', 'hex' => '#dc2626'],
            DesfechoLoteResolver::PROCESSANDO => ['label' => 'Processando', 'hex' => '#b45309'],
            default => ['label' => 'Pendente', 'hex' => '#9ca3af'],
        };

        // 🔴 Documento pago e ainda em fila na origem (inteiro teor, certidão por e-mail): o lote
        // fecha na etapa 1 e o desfecho conta a fonte como entregue, então a linha dizia
        // "Finalizado · Concluída às 11h35" com o cartório ainda emitindo (lote 888, 2026-10-08).
        $previsaoEmissao = $this->previsaoEmEmissao($lote);
        if ($previsaoEmissao !== false) {
            $status = ['label' => 'Em emissão', 'hex' => '#b45309'];
        }

        $alvosDosResultados = $lote->relationLoaded('resultados')
            ? $lote->resultados->map(function ($resultado) {
                $entidade = $resultado->participante ?: $resultado->cliente;
                $payload = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
                $contexto = is_array($payload['_alvo_contexto'] ?? null) ? $payload['_alvo_contexto'] : [];

                return [
                    'nome' => $this->primeiroNome([
                        $payload['razao_social'] ?? null,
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
                    ? number_format($fontesOk, 0, ',', '.').' '.($fontesOk === 1 ? 'disponível' : 'disponíveis')
                    : 'Sem resultado',
                '#047857',
            ],
            DesfechoLoteResolver::PARCIAL => [
                number_format($fontesOk, 0, ',', '.').' de '.number_format($fontesTotal, 0, ',', '.').' fontes',
                '#b45309',
            ],
            DesfechoLoteResolver::ERRO => [
                $desfecho['expirado'] ? 'Expirou sem resposta' : 'Não concluída',
                '#dc2626',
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

        return [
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
                'hex' => $resultadoHex,
                'detalhe' => $resultadoDetalhe,
                'sucessos' => $fontesOk,
                'falhas' => $fontesFalha,
            ],
            'data_label' => $lote->created_at->isToday()
                ? 'Hoje'
                : ($lote->created_at->isYesterday() ? 'Ontem' : $lote->created_at->format('d/m')),
        ];
    }

    /**
     * Primeiro candidato não vazio de uma cadeia de nomes.
     *
     * @param  array<int, mixed>  $candidatos
     */
    /**
     * Previsão de entrega do primeiro documento em emissão do lote, já formatada em Brasília;
     * `null` quando está em emissão sem previsão; `false` quando nada está em emissão. Lê só os
     * resultados já carregados — o histórico é paginado e não pode virar N+1.
     */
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
