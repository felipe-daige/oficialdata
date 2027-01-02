<?php

namespace App\Support\Pdf;

use App\Support\CertidaoBadge;
use Illuminate\Support\Str;

/** Leitura da resposta normalizada, independente de HTML, Blade e do motor de PDF. */
final readonly class ResultadoFonte
{
    /** @param list<array{icone:string, rotulo:string, valor:string}> $linhas */
    private function __construct(
        public string $estado,
        public string $tom,
        public string $fato,
        public string $frase,
        public array $linhas,
    ) {}

    public static function de(string $chave, array $bloco): self
    {
        $chave = match (true) {
            str_starts_with($chave, 'cnd_estadual_direta_') => 'cnd_estadual',
            $chave === 'cnd_federal_direta' => 'cnd_federal',
            default => $chave,
        };
        $itens = self::itens($chave, $bloco);
        $total = max(count($itens), (int) ($bloco['total_registros'] ?? 0));
        $qtd = number_format($total, 0, ',', '.');
        $processual = self::processual($chave, $itens[0] ?? []);
        $protesto = str_contains($chave, 'protesto') || isset($itens[0]['data_protesto']);
        $estado = self::estado($chave, $bloco, $total, $processual, $protesto);
        $tom = match ($estado) {
            'Consta' => 'restricao',
            'Nada Consta' => 'ok',
            'Sem Emissão' => 'alerta',
            'Encontrado', 'Em Andamento' => 'info',
            'Não Encontrado', 'Fora do Ar' => 'neutro',
        };
        $frase = FrasesResultado::de($chave, $estado);
        $fato = FrasesResultado::rotulo($estado);
        $linhas = [];
        $linha = static function (string $icone, string $rotulo, mixed $valor) use (&$linhas) {
            if (filled($valor) && is_scalar($valor) && count($linhas) < 4) {
                $valor = is_int($valor) ? number_format($valor, 0, ',', '.') : (string) $valor;
                $linhas[] = compact('icone', 'rotulo', 'valor');
            }
        };

        if (in_array($estado, ['Em Andamento', 'Sem Emissão', 'Fora do Ar'], true)) {
            $linha('recibo', 'Protocolo', $bloco['protocolo'] ?? null);
        } elseif ($protesto && $total) {
            $ultimo = self::maisRecente($itens, ['data_protesto', 'data']);
            $data = TextoComprovante::data($ultimo['data_protesto'] ?? $ultimo['data'] ?? $bloco['data_protesto'] ?? null);
            $valor = TextoComprovante::reais($ultimo['valor_protestado'] ?? $ultimo['valor'] ?? $bloco['valor_protestado'] ?? null);
            $fato = 'Protesto'.($valor ? " de {$valor}" : '').($data ? ", em {$data}" : '');
            $frase = $qtd.($total === 1 ? ' protesto' : ' protestos').($data ? ", o Mais Recente em {$data}" : '').'.';
            $linha('lista', 'Protestos', $total);
            $linha('predio', 'Cartórios', self::distintos($itens, 'cartorio'));
            $linha('dinheiro', 'Valor Somado', TextoComprovante::reais($bloco['valor_total'] ?? null));
        } elseif ($processual && $total) {
            $fato = $qtd.($total === 1 ? ' Processo' : ' Processos');
            $ativos = array_filter($itens, self::ativo(...));
            $reus = array_filter($itens, self::reu(...));
            $ultimo = self::maisRecente($itens, ['distribuicao', 'data_distribuicao', 'data']);
            if (self::distintos($itens, 'tribunal') > 1) {
                $frase = 'Processos localizados em '.self::distintos($itens, 'tribunal').' tribunais.';
            }
            $linha('pasta', 'Ativos', $bloco['ativos'] ?? (array_column($itens, 'situacao') ? count($ativos) : null));
            $linha('balanca', 'Como Parte Ré', $bloco['como_reu'] ?? ($reus ? count($reus) : null));
            $linha('relogio', 'Mais Recente', TextoComprovante::data($ultimo['distribuicao'] ?? $ultimo['data_distribuicao'] ?? $ultimo['data'] ?? null));
        } elseif ($chave === 'pgfn_devedores' && $estado === 'Consta') {
            $fato = 'Há Dívida Ativa';
            $linha('lista', isset($itens[0]['inscricao']) ? 'Inscrições' : 'Naturezas', $total ?: null);
            $situacoes = array_column($itens, 'situacao');
            $linha('balanca', 'Já na Justiça', $situacoes ? count(preg_grep('/ajuiz/iu', $situacoes)) : null);
            $valores = array_map(static fn ($i) => TextoComprovante::centavos($i['valor'] ?? $i['total'] ?? null), $itens);
            $linha('dinheiro', 'Valor Somado', TextoComprovante::reais($bloco['total_divida'] ?? self::soma($valores, $total)));
            $datas = array_filter(array_map(static fn ($i) => TextoComprovante::ordemData($i['inscrita_em'] ?? $i['data_inscricao'] ?? null), $itens));
            $linha('relogio', 'Mais Antiga', $datas ? date_create_from_format('Ymd', min($datas))->format('d/m/Y') : null);
        } elseif ($chave === 'pesquisa_previa_bens') {
            $fato = $total ? $qtd.($total === 1 ? ' Imóvel' : ' Imóveis') : 'Nenhuma matrícula localizada';
            $linha('casa', 'Matrículas', $total);
            $linha('predio', 'Cartórios Consultados', $bloco['cobertura']['cartorios_consultados'] ?? self::distintos($itens, 'cartorio'));
            $linha('mapa', 'Cidades Consultadas', $bloco['cobertura']['cidades_consultadas'] ?? self::distintos($itens, 'cidade'));
            $linha('alfinete', 'Estados Pesquisados', count((array) ($bloco['ufs_pesquisadas'] ?? [])) ?: null);
        } elseif ($chave === 'participacao_societaria' && $total) {
            $fato = $qtd.($total === 1 ? ' Participação' : ' Participações');
            $linha('predio', 'Atuais', count($bloco['participacoes'] ?? []));
            $linha('historico', 'Encerradas', count($bloco['encerradas'] ?? []));
            $linha('relogio', 'Competência', $bloco['competencia_br'] ?? null);
        } elseif ($chave === 'cadastro' && $estado === 'Encontrado') {
            $situacao = $bloco['situacao_cadastral'] ?? null;
            if (is_string($situacao) && filled($situacao)) {
                $fato = 'Empresa '.TextoComprovante::nome(mb_strtoupper($situacao));
            }
            $linha('pessoas', 'Sócios', isset($bloco['qsa']) ? count((array) $bloco['qsa']) : null);
            $linha('relogio', 'Abertura', TextoComprovante::data($bloco['data_inicio_atividade'] ?? $bloco['abertura'] ?? null));
        } elseif (self::veicular($chave) && $total) {
            $fato = $qtd.($total === 1 ? ' Veículo' : ' Veículos');
            if (array_column($itens, 'restricoes') || array_column($itens, 'renajud')) {
                $linha('lista', 'Com Restrição', count(array_filter($itens, static fn ($i) => self::restricoes($i) !== '')));
            }
            $valores = array_map(static fn ($i) => TextoComprovante::centavos($i['valor_fipe'] ?? $i['fipe'] ?? null), $itens);
            $linha('dinheiro', 'FIPE Total', TextoComprovante::reais($bloco['valor_fipe_total'] ?? self::soma($valores, $total)));
        } elseif ($total) {
            $fato = $qtd.($total === 1 ? ' Registro' : ' Registros');
        } else {
            $tipo = $bloco['tipo_certidao'] ?? null;
            if (is_string($tipo) && mb_strlen($tipo) <= 19) {
                $linha('certificado', 'Certidão', $tipo);
            }
            $linha('relogio', 'Válida até', TextoComprovante::data($bloco['validade'] ?? $bloco['validade_ate'] ?? $bloco['data_validade'] ?? null));
        }

        return new self($estado, $tom, $fato, $frase, $linhas);
    }

    /** Os itens da resposta (registros, imóveis, processos, veículos ou participações), na ordem da fonte. */
    public static function itens(string $chave, array $bloco): array
    {
        $itens = $bloco['registros'] ?? $bloco['imoveis'] ?? $bloco['processos'] ?? $bloco['veiculos']
            ?? array_merge((array) ($bloco['participacoes'] ?? []), (array) ($bloco['encerradas'] ?? []));
        $itens = array_values(array_filter((array) $itens, 'is_array'));
        if (! $itens && str_contains($chave, 'protesto') && filled($bloco['data_protesto'] ?? null)) {
            $itens[] = $bloco;
        }

        return $itens;
    }

    private static function estado(string $chave, array $bloco, int $total, bool $processual, bool $protesto): string
    {
        $status = Str::slug((string) ($bloco['status_consulta'] ?? ''), '_');
        $situacao = Str::slug((string) ($bloco['status'] ?? ''), '_');
        $pendentes = ['em_emissao', 'em_andamento', 'pendente', 'processando'];
        $indisponiveis = ['indisponivel', 'fora_do_ar', 'erro', 'timeout', 'fatal', 'retry'];
        if (in_array($status, $pendentes, true) || in_array($situacao, $pendentes, true)) {
            return 'Em Andamento';
        }
        if (in_array($status, $indisponiveis, true) || in_array($situacao, $indisponiveis, true)) {
            return 'Fora do Ar';
        }
        if (! empty($bloco['sem_emissao']) || in_array($status, ['indeterminado', 'sem_emissao'], true) || in_array($situacao, ['indeterminado', 'indeterminada', 'sem_emissao', 'restrita_ao_contribuinte'], true)) {
            return 'Sem Emissão';
        }
        if ($chave === 'bcb_valores_receber') {
            return ($bloco['possui_valores_receber'] ?? ($situacao === 'positiva')) ? 'Encontrado' : 'Não Encontrado';
        }
        $temDados = $total > 0 || ! empty($bloco['ocorrencia']) || ! empty($bloco['fichas']) || ! empty($bloco['enderecos'])
            || ! empty($bloco['situacao_cadastral']) || ! empty($bloco['razao_social']) || $status === 'sucesso';
        // A ficha de cobertura e o critério de busca existem também quando a lista está vazia.
        if (in_array($chave, ['pesquisa_previa_bens', 'participacao_societaria'], true)) {
            return $total || ! empty($bloco['ocorrencia']) ? 'Encontrado' : 'Não Encontrado';
        }
        if ($processual && (isset($bloco['registros']) || isset($bloco['processos']) || isset($bloco['total_registros']))) {
            return $total ? 'Encontrado' : 'Não Encontrado';
        }
        // PEP é cargo público, não ocorrência: por isso está entre as fontes de fato.
        if ($processual || self::veicular($chave) || in_array($chave, ['pep_cgu', 'cadastro', 'investigativa_cpf', 'titular_telefone', 'titular_email', 'busca_cpf_por_nome', 'enderecos'], true)) {
            return ($temDados || $situacao === 'positiva') && $status !== 'nao_encontrado' && $situacao !== 'negativa' && empty($bloco['nada_consta']) ? 'Encontrado' : 'Não Encontrado';
        }
        if ($protesto || $chave === 'pgfn_devedores') {
            return $total || $situacao === 'positiva' || ($bloco['nada_consta'] ?? null) === false ? 'Consta' : 'Nada Consta';
        }
        if (! empty($bloco['nada_consta']) || $situacao === 'negativa') {
            return 'Nada Consta';
        }
        if (in_array($situacao, ['positiva', 'consta'], true)) {
            return 'Consta';
        }
        if (preg_match('/^(cnd|certidao|crf_)/', $chave) || str_contains($situacao, 'negativa')) {
            $badge = CertidaoBadge::classificar($bloco);

            return match ($badge['hex']) {
                CertidaoBadge::HEX_REGULAR => 'Nada Consta',
                CertidaoBadge::HEX_IRREGULAR => 'Consta',
                CertidaoBadge::HEX_INDETERMINADO => 'Sem Emissão',
                default => 'Não Encontrado',
            };
        }

        return match (true) {
            $status === 'nao_encontrado' => 'Não Encontrado',
            $temDados => 'Encontrado',
            default => 'Nada Consta',
        };
    }

    public static function restricoes(array $item): string
    {
        $motivos = [];
        $restricao = TextoComprovante::valor('restricoes', $item['restricoes'] ?? null);
        $renajud = self::renajud($item);
        if (! self::semRestricao($restricao) && ! ($renajud && Str::slug($restricao) === 'renajud')) {
            $motivos[] = $restricao;
        }
        if ($renajud) {
            $motivos[] = $renajud;
        }
        if (! empty($item['indisponivel'])) {
            $motivos[] = 'Indisponível';
        }

        return implode(', ', array_unique($motivos));
    }

    public static function renajud(array $item): string
    {
        $texto = TextoComprovante::valor('renajud', $item['renajud'] ?? null);
        if (self::semRestricao($texto)) {
            return '';
        }

        return match (true) {
            Str::slug($texto) === 'sim' => 'Renajud',
            str_starts_with(Str::slug($texto), 'renajud') => $texto,
            default => 'Renajud, '.$texto,
        };
    }

    private static function semRestricao(string $texto): bool
    {
        return in_array(Str::slug($texto), ['', '0', 'sem-restricao', 'sem-restricoes', 'nenhuma', 'nao', 'nada-consta', 'nao-consta'], true);
    }

    public static function veicular(string $chave): bool
    {
        return (bool) preg_match('/veicul|renajud|renavam|placa/', $chave);
    }

    public static function processual(string $chave, array $item): bool
    {
        if (str_contains($chave, 'certidao')) {
            return false;
        }

        return isset($item['cnj']) || isset($item['numero_cnj']) || isset($item['tribunal'], $item['processo'])
            || (bool) preg_match('/^(tj[a-z]{2,3}|tr[ft]\d*|stf|stj|tst|pdpj|cnj|processos)(_|$)/', $chave);
    }

    public static function ativo(array $item): bool
    {
        // O eproc do TJMG escreve "MOVIMENTO" e "MOVIMENTO-AGUARDA DESPACHO" para o processo que corre.
        return preg_match('/^(ativ[oa]|em-andamento|em-tramitacao(-ultimo-ato.*)?|tramitacao-prioritaria|movimento(-aguarda.*)?)$/',
            Str::slug($item['situacao'] ?? $item['status'] ?? '')) === 1;
    }

    public static function papel(array $item): string
    {
        return trim((string) ($item['polo'] ?? $item['papel'] ?? $item['parte'] ?? (str_contains($item['parte_consultada'] ?? '', ':') ? Str::before($item['parte_consultada'], ':') : '')));
    }

    public static function reu(array $item): bool
    {
        return in_array(Str::slug(self::papel($item)), ['re', 'reu', 'passivo', 'executada', 'executado', 'requerido', 'requerida'], true);
    }

    /** Só somar em centavos quando a fonte detalhou todos os valores. */
    private static function soma(array $valores, int $total): ?float
    {
        return $valores && count($valores) === $total && ! in_array(null, $valores, true) ? array_sum($valores) / 100 : null;
    }

    private static function distintos(array $itens, string $campo): ?int
    {
        return count(array_unique(array_filter(array_column($itens, $campo)))) ?: null;
    }

    private static function maisRecente(array $itens, array $campos): array
    {
        $ultimo = [];
        $maior = null;
        foreach ($itens as $item) {
            $data = '';
            foreach ($campos as $campo) {
                if (filled($item[$campo] ?? null)) {
                    $data = TextoComprovante::ordemData($item[$campo]);
                    break;
                }
            }
            if ($maior === null || $data > $maior) {
                $ultimo = $item;
                $maior = $data;
            }
        }

        return $ultimo;
    }
}
