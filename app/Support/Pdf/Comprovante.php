<?php

namespace App\Support\Pdf;

use App\Services\Investigacao\CreditoEstudio;
use App\Services\Investigacao\CreditoReunido;
use App\Support\Documento as Identificador;
use App\Support\HoraBr;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\TextoOficial;
use App\Support\Uf;
use Carbon\CarbonImmutable;

class Comprovante
{
    // O limite é de trabalho de cada DOM, nunca de registros no comprovante.
    private const LINHAS_POR_PARTE = 84;

    /** O eventual anexo já passou pela autorização de AnexosPdf::caminho. */
    public function gerar(int $userId, string $chave, array $contexto, ?string $anexo = null): string
    {
        $paginas = $this->paginas($userId, $chave, $contexto, $anexo);

        return Documento::render('pdf.comprovante.index', ['paginas' => $paginas, 'emitidoEm' => $paginas[0]['emitidoEm']]);
    }

    /**
     * As folhas do comprovante, cada uma com os dados que a view lê. O Resultado junta as de várias fontes
     * num documento só, com um teto de linhas menor. O original do órgão vai na última folha.
     */
    public function paginas(int $userId, string $chave, array $contexto, ?string $anexo = null, ?int $teto = null): array
    {
        $bloco = (array) ($contexto['bloco'] ?? []);
        $creditoReunido = match ($chave) {
            'serasa' => $contexto['credito_reunido'] ?? CreditoReunido::montar([
                $chave => ['bloco' => $bloco ?: $contexto, 'data' => $contexto['consultado_em'] ?? null],
            ]),
            // Sozinha, a Quod é do KYC e mantém o comprovante dele.
            'quod_restritivo_acoes' => $contexto['credito_reunido'] ?? null,
            default => null,
        };
        unset($contexto['bloco'], $contexto['credito_reunido']);
        $dados = $contexto + $bloco;
        $comercial = OrigemComprovante::comercial($chave, $dados);
        if ($comercial) {
            $anexo = null;
        }
        $fonte = OrigemComprovante::identificar($chave, $comercial);
        // Quanto vale: o consultado é o prédio, não quem pediu, e o órgão é a prefeitura da cidade dele.
        $estimativa = $chave === 'valor_imovel_vendas' ? ($dados['estimativa'] ?? null) : null;
        if ($estimativa) {
            $fonte = ['orgao' => $estimativa['orgao'], 'logo' => $estimativa['predio']['cidade'] === 'São Paulo' ? $fonte['logo'] : null] + $fonte;
            $dados['url_consultada'] = $estimativa['origem'];
        }
        $prova = self::procedencia($dados, $fonte, $bloco, $anexo, $comercial);
        // O filtro esconde quem nos fornece o dado. O credor é o resultado e não passa por ele.
        $negativacoes = CreditoEstudio::ehFonte($chave) ? CreditoEstudio::ler($dados)['negativacoes'] : null;
        $dados = OrigemComprovante::paraExibicao($chave, $dados, $comercial);
        $documento = (string) ($dados['documento'] ?? $dados['pesquisado_documento'] ?? '');
        $hash = $dados['hash_documento'] ?? PdfReport::hashDocumento($userId, 'evidencia', $chave, $documento, $prova['sha256']);
        $prova['hashDocumento'] = $hash;
        $numero = 'OD-'.implode('-', str_split($hash, 4));
        $alvo = self::alvo($dados, $documento);
        if ($estimativa) {
            $predio = $estimativa['predio'];
            $alvo = ['nome' => "{$predio['logradouro']}, {$predio['numero']}", 'identificador' => "{$predio['cidade']}/{$predio['uf']}", 'icone' => 'predio'];
        }
        $registros = array_values(array_filter((array) ($dados['registros'] ?? $dados['imoveis'] ?? $dados['veiculos'] ?? $dados['processos'] ?? []),
            static fn ($r) => is_array($r) && $r !== []));
        if (! $registros && str_contains($chave, 'protesto') && filled($dados['data_protesto'] ?? null)) {
            $registros[] = $dados;
        }
        if ($creditoReunido) {
            $titulo = 'Crédito Completo';
            $alvo['nome'] = trim((string) ($dados['alvo_nome'] ?? '')) ?: $alvo['nome'];
            $fonte['nome'] = $titulo;
            $lembrete = implode(', ', array_filter([$alvo['nome'], $alvo['identificador']]));
            $emitidoEm = $dados['emitido_em'] ?? CarbonImmutable::now(HoraBr::FUSO);
            $consta = $creditoReunido['quantidade'] > 0 || ($creditoReunido['protestos']['quantidade'] ?? 0) > 0
                || ($creditoReunido['protestos']['valor'] ?? 0) > 0;
            $resultado = ResultadoFonte::de($chave, [
                'status' => $consta ? 'Positiva' : ($creditoReunido['nada'] ? 'Negativa' : 'Indeterminado'),
                'total_registros' => $creditoReunido['quantidade'],
            ]);

            return [compact('creditoReunido', 'titulo', 'numero', 'lembrete', 'emitidoEm', 'alvo', 'fonte', 'resultado') + [
                'vista' => 'pdf.comprovante.index', 'estilos' => 'pdf.comprovante._estilos', 'abertura' => true, 'fluxo' => true,
                'alertas' => [], 'tipo' => 'credito', 'longo' => false, 'fichas' => [], 'enderecos' => [], 'total' => 0,
            ]];
        }
        $fichas = FichasComprovante::de($chave, $dados, $anexo !== null);
        $resultado = ResultadoFonte::de($chave, ['registros' => $registros, 'fichas' => $fichas] + $dados);
        $credito = CreditoEstudio::ehFonte($chave);
        if ($credito) {
            $registros = $negativacoes['registros'] ?? [];
        }
        $lista = ListaComprovante::de($chave, $registros, $credito ? [] : (array) ($dados['colunas'] ?? []),
            max(1, $teto ?? (int) config('consultas.comprovantes.max_registros', 500)));
        $tipo = $lista['tipo'] ?? '';
        $total = count($registros);
        $anunciado = (int) ($dados['total_registros'] ?? 0);
        $mapa = self::cobertura($registros, $dados);
        $longo = $total > 8 || count($lista['grupos'] ?? []) > 3;
        $resumo = $longo ? self::resumo($registros, $tipo) : [];
        $atencao = $lista['atencao'] ?? [];
        $alertas = self::destaques($atencao, $alvo['nome'], $tipo, $resumo);
        $totalAlertas = count($atencao);
        $avisos = [];
        if ($chave === 'pesquisa_previa_bens') {
            $avisos[] = 'Não é certidão nem matrícula. Confirme a titularidade no registro atualizado.';
            if (! empty($dados['provisorio']) || ! empty($dados['cobertura']['leitura_parcial'])) {
                $avisos[] = 'Resultado provisório ou incompleto. Consulte a cobertura da pesquisa.';
            }
        }
        $exibidos = count($lista['linhas'] ?? []);
        $recorte = $exibidos < $total ? ['exibidos' => $exibidos, 'total' => $total] : null;
        if ($recorte) {
            // Vem antes dos outros avisos: muda a leitura da lista inteira.
            array_unshift($avisos, ['rotuloRessalva' => 'Recortado', 'texto' => 'Exibindo '.number_format($exibidos, 0, ',', '.')
                .' de '.number_format($total, 0, ',', '.').'. A lista inteira fica na consulta, na plataforma.']);
        }
        if ($anunciado > $total) {
            $avisos[] = "Exibindo {$total} de {$anunciado} registros. A fonte não detalhou os demais nesta resposta.";
        }
        if ($total && $chave === 'participacao_societaria' && ($dados['detalhadas'] ?? $total) < $total) {
            $avisos[] = "Empresas com ficha completa na origem, {$dados['detalhadas']} de {$total}.";
        }
        $paginas = [['fluxo' => true, 'abertura' => true, 'grupos' => []]];
        $linhas = $lista['linhas'] ?? [];
        // Distribuir por igual evita uma última parte com um único registro.
        $partes = max(1, (int) ceil($exibidos / self::LINHAS_POR_PARTE));
        foreach (array_chunk($linhas, max(1, (int) ceil($exibidos / $partes))) as $parte) {
            $grupos = [];
            foreach ($parte as $linha) {
                $grupos[$linha['grupo']][] = $linha;
            }
            if ($longo) {
                $paginas[] = ['fluxo' => true, 'abertura' => false, 'grupos' => $grupos];
            } else {
                $paginas[0]['grupos'] = $grupos;
            }
        }
        $paginas[array_key_last($paginas)]['fimDaLista'] = true;
        unset($linhas, $atencao, $lista['linhas'], $lista['atencao']);
        $capturas = self::imagens($dados);
        $mensagem = trim((string) ($dados['mensagem'] ?? ''));
        $nota = trim((string) ($dados['nota'] ?? ''));
        $emitidoEm = $dados['emitido_em'] ?? CarbonImmutable::now(HoraBr::FUSO);
        $enderecos = $fichas && $chave === 'investigativa_cpf' ? [] : self::enderecos((array) ($dados['enderecos'] ?? []));
        $titulo = 'Comprovante de Consulta';
        $lembrete = implode(', ', array_filter([$alvo['nome'], $alvo['identificador'], $fonte['nome']]));
        if (mb_strlen($lembrete) > 100 && $alvo['identificador']) {
            $lembrete = $alvo['identificador'].', '.$fonte['nome'];
        }
        $comum = compact('creditoReunido', 'titulo', 'numero', 'lembrete', 'emitidoEm', 'alvo', 'fonte', 'resultado', 'comercial', 'lista', 'tipo',
            'total', 'fichas', 'mapa', 'longo', 'resumo', 'alertas', 'avisos', 'capturas', 'mensagem', 'nota', 'prova', 'enderecos',
            'totalAlertas', 'recorte') + ['vista' => 'pdf.comprovante.index', 'estilos' => 'pdf.comprovante._estilos',
                'anexas' => $anexo ? (int) AnexosPdf::paginas($anexo) : 0];
        $paginas = array_map(static fn (array $pagina) => $pagina + $comum, $paginas);
        if ($anexo) {
            $paginas[array_key_last($paginas)]['anexos'] = [$anexo];
        }

        return $paginas;
    }

    private static function alvo(array $dados, string $documento): array
    {
        if (filled($dados['busca']['termo'] ?? null)) {
            $busca = $dados['busca'];
            $termo = TextoComprovante::valor('termo', $busca['termo']);
            if (($busca['tipo'] ?? '') === 'NOME') {
                $termo = TextoComprovante::nome($termo);
            }
            // Um e-mail ou IP cabe na largura da página, mas pode alargar a identificação.
            $extenso = max(array_map('mb_strlen', explode(' ', $termo))) > 25;

            return [
                'nome' => $extenso ? ($busca['tipo'] ?? 'Termo da Busca') : $termo,
                'identificador' => $extenso ? '' : ($busca['tipo'] ?? ''),
                'icone' => 'lupa',
                'termo' => $extenso ? $termo : null,
                'achado' => TextoComprovante::nome($busca['achado'] ?? ''),
            ];
        }
        $empresa = Identificador::ehCnpj($documento);
        $rotulo = $empresa ? 'CNPJ' : (Identificador::ehCpf($documento) ? 'CPF' : '');
        $nome = $dados['alvo_nome'] ?? $dados['pesquisado_nome'] ?? $dados['razao_social'] ?? $dados['nome'] ?? '';

        return [
            'nome' => TextoOficial::nomeEntidade($nome, $documento) ?: ($empresa ? 'Pessoa Jurídica' : 'Alvo da Consulta'),
            'identificador' => trim($rotulo.' '.Identificador::formatar($documento)),
            'icone' => $empresa ? 'predio' : 'perfil',
        ];
    }

    private static function procedencia(array $dados, array $fonte, array $bloco, ?string $anexo, bool $comercial): array
    {
        $origem = $dados['procedencia'][0] ?? [];
        $sha = $anexo ? hash_file('sha256', $anexo) : ($origem['sha256'] ?? $dados['sha256_resposta'] ?? null);
        $normalizada = ! is_string($sha) || ! preg_match('/^[a-f0-9]{64}$/iD', $sha);
        if ($normalizada) {
            // Não chamar de hash da página crua o que o normalizador recebeu sem os bytes da página.
            $resposta = $bloco ?: array_diff_key($dados, array_flip(['capturas', 'localizacoes', 'emitido_em', 'hash_documento', 'consultado_em', 'alvo_nome', 'colunas']));
            $sha = hash('sha256', json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        }
        $consulta = $dados['consultado_em'] ?? $dados['data_pesquisa'] ?? $origem['recebido_em'] ?? null;
        if (is_string($consulta) && preg_match('~^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$~', $consulta)) {
            $consulta = CarbonImmutable::createFromFormat('d/m/Y H:i', $consulta, HoraBr::FUSO);
        }
        $url = $origem['url'] ?? $dados['url_consultada'] ?? null;
        $endereco = $comercial ? null : self::enderecoPublico($url ?: $fonte['site']);

        return [
            'sha256' => $sha,
            'shaNormalizado' => $normalizada,
            'consultadoEm' => $consulta,
            'endereco' => $endereco,
            'rotuloEndereco' => $url ? 'Endereço Consultado' : 'Portal do Órgão',
            'resposta' => match (true) {
                $anexo !== null => 'PDF Recebido',
                ! empty($dados['sem_emissao']) => 'Recebida, Sem Certidão',
                ! $comercial && ! empty($dados['capturas']) => 'Página Capturada',
                default => 'Recebida e Guardada',
            },
        ];
    }

    private static function enderecoPublico(?string $url): ?string
    {
        $host = parse_url($url ?? '', PHP_URL_HOST);
        if (! $host) {
            return null;
        }

        // Não divulgar query, tokens, fragmentos nem credenciais de acesso da origem.
        return rtrim($host.parse_url($url, PHP_URL_PATH), '/');
    }

    /** A primeira página repete apenas os destaques que cabem junto do resumo e do QR. */
    private static function destaques(array $atencao, string $nome, string $tipo, array $resumo): array
    {
        $linhas = $tipo === 'processo' ? 6 : 5;
        if ($resumo) {
            $linhas += 5 - max(array_map('count', $resumo));
        }
        $linhas -= max(0, (int) ceil(mb_strlen($nome) / 26) - 2);
        $destaques = [];
        foreach (array_slice($atencao, 0, 3) as $alerta) {
            $descricao = (int) ceil(mb_strlen($alerta['descricao']) / 34);
            $motivo = $tipo === 'processo' ? 1 : (int) ceil(mb_strlen($alerta['motivo']) / 18) + isset($alerta['valor']);
            $linhas -= 1 + max(1, $descricao, $motivo);
            if ($linhas < 0 && $destaques) {
                break;
            }
            $destaques[] = $alerta;
        }

        return $destaques;
    }

    private static function resumo(array $registros, string $tipo): array
    {
        $campos = match ($tipo) {
            'processo' => ['tribunal' => 'Por Tribunal', 'area' => 'Por Área'],
            'imovel' => ['uf' => 'Por Estado', 'cidade' => 'Por Cidade'],
            'veiculo' => ['tipo' => 'Por Tipo', 'ano' => 'Por Ano'],
            default => [],
        };
        $resumo = [];
        foreach ($campos as $campo => $titulo) {
            $valores = array_count_values(array_filter(array_column($registros, $campo), static fn ($v) => is_int($v) || (is_string($v) && $v !== '')));
            if (! $valores) {
                continue;
            }
            arsort($valores);
            if (count($valores) > 5) {
                $valores = array_slice($valores, 0, 4, true) + ['Outros' => array_sum(array_slice($valores, 4))];
            }
            $resumo[$titulo] = $valores;
        }

        return $resumo;
    }

    private static function cobertura(array $registros, array $dados): array
    {
        $ufs = (array) ($dados['ufs_pesquisadas'] ?? $dados['cobertura']['ufs'] ?? []);
        $valores = array_fill_keys(array_intersect(Uf::TODAS, $ufs), 0);
        foreach ($registros as $r) {
            $uf = strtoupper($r['uf'] ?? '');
            if (Uf::valida($uf)) {
                $valores[$uf] = ($valores[$uf] ?? 0) + 1;
            }
        }
        arsort($valores);

        return count($valores) > 1 ? $valores : [];
    }

    private static function imagens(array $dados): array
    {
        $capturas = [];
        foreach ($dados['capturas'] ?? [] as $captura) {
            foreach ($captura['imagens'] ?? [] as $imagem) {
                if (is_string($imagem) && preg_match('~^data:image/(png|jpeg);base64,~', $imagem)) {
                    $capturas[] = ['imagem' => $imagem, 'titulo' => $captura['titulo'] ?? '', 'cortado' => $captura['cortado'] ?? false];
                }
            }
        }
        foreach ($dados['localizacoes'] ?? [] as $local) {
            foreach ($local['imagens'] ?? [] as $img) {
                if (preg_match('~^data:image/(png|jpeg);base64,~', $img['dados'] ?? '')) {
                    $capturas[] = ['imagem' => $img['dados'], 'titulo' => $local['endereco'] ?? '', 'local' => true];
                }
            }
        }

        return $capturas;
    }

    private static function enderecos(array $itens): array
    {
        $enderecos = [];
        foreach ($itens as $e) {
            if (is_string($e)) {
                $e = ['endereco' => $e];
            }
            if (! is_array($e) || empty($e['endereco'])) {
                continue;
            }
            $inicio = (int) substr($e['desde'] ?? $e['inicio'] ?? $e['ano'] ?? '', 0, 4);
            $fim = (int) substr($e['ate'] ?? $e['fim'] ?? $inicio, 0, 4);
            $enderecos[] = ['endereco' => $e['endereco'], 'nota' => $e['nota'] ?? '', 'inicio' => $inicio, 'fim' => $fim];
        }

        return $enderecos;
    }
}
